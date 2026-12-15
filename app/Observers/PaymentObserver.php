<?php

namespace App\Observers;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Payment;
use App\Notifications\AppPushNotification;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PaymentObserver
{
    /**
     * Ingat Nama Pengirim terakhir pelanggan (permintaan user 2026-12-15) —
     * form bayar Transfer/Kolektor berikutnya terisi otomatis dari sini.
     *
     * Dipanggil dari `created()` DAN `updated()` (bukan `saved()` +
     * `wasRecentlyCreated` — flag itu tetap true untuk instance yang sama,
     * jadi penolakan di request yang sama terbaca sebagai create): pembayaran selalu dibuat VALID
     * dan baru ditolak/direvisi belakangan lewat `update()` (`PaymentService::
     * revise()` mengubah baris di tempat) — dua jalur itu juga harus
     * menggeser ingatan. Ditaruh di observer (bukan service) supaya semua
     * jalur masuk — form admin, bayar cepat, batch kolektor/teknisi, klaim
     * isolir — tak ada yang terlewat.
     */
    public function updated(Payment $payment): void
    {
        if ($payment->wasChanged(['sender_name', 'payment_method', 'payment_status', 'payment_date', 'customer_id'])) {
            $this->rememberSenderName($payment);
        }
    }

    /**
     * Ingatan = sender dari pembayaran SAH terbaru pelanggan (payment_date,
     * lalu id). Dihitung ulang, bukan "tulis kalau lebih baru", karena:
     * - pembayaran yang belakangan ditolak harus mengembalikan nama pengirim
     *   valid sebelumnya — kalau cuma "tulis", nama transfer palsu menempel
     *   jadi prefill selamanya (temuan review 2026-12-15);
     * - edit pembayaran bulan lalu otomatis tak menimpa nama yang lebih baru;
     * - urutan via ORDER BY, bukan perbandingan `payment_date > ?` — cast
     *   `date` menyimpan 'Y-m-d 00:00:00' di sqlite sehingga perbandingan
     *   string dengan 'Y-m-d' salah untuk hari yang sama (test ≠ MySQL prod).
     *
     * Sah = Transfer/Kolektor, valid, sender terisi. Kalau tak ada satu pun,
     * ingatan dibiarkan — sender kosong TIDAK menghapus (kolom kosong
     * biasanya lupa diisi, bukan "pengirimnya tidak ada").
     *
     * Ditulis lewat query builder, bukan `$customer->update()`, supaya
     * `CustomerObserver::updating()` (penjaga pindah Region dkk.) tidak ikut
     * terpicu oleh efek samping pembayaran.
     */
    private function rememberSenderName(Payment $payment): void
    {
        if (! $payment->customer_id) {
            return;
        }

        $latestSender = self::senderCandidates()
            ->where('customer_id', $payment->customer_id)
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->value('sender_name');

        if ($latestSender === null) {
            return;
        }

        Customer::query()->whereKey($payment->customer_id)->update(['last_sender_name' => trim($latestSender)]);
    }

    /**
     * Pembayaran yang sah jadi sumber ingatan Nama Pengirim — satu definisi
     * untuk observer & backfill migration.
     */
    private static function senderCandidates()
    {
        $methods = array_map(
            fn (PaymentMethod $method) => $method->value,
            array_filter(PaymentMethod::cases(), fn (PaymentMethod $method) => $method->requiresSenderName()),
        );

        return Payment::query()
            ->where('payment_status', PaymentStatus::VALID->value)
            ->whereIn('payment_method', $methods)
            ->whereNotNull('sender_name')
            ->whereRaw("TRIM(sender_name) <> ''");
    }

    /**
     * Isi ingatan Nama Pengirim dari pembayaran valid terbaru tiap pelanggan —
     * dipanggil sekali oleh migration penambah kolom. Ditimpa apa adanya:
     * sebelum fitur ini kolomnya belum ada, jadi tak ada isian manual yang
     * bisa hilang.
     */
    public static function backfillLastSenderNames(): void
    {
        self::senderCandidates()
            ->whereNotNull('customer_id')
            ->orderBy('customer_id')
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->select(['id', 'customer_id', 'sender_name'])
            ->lazy(1000)
            ->unique('customer_id')
            ->chunk(500)
            ->each(function ($chunk): void {
                DB::transaction(function () use ($chunk): void {
                    foreach ($chunk as $payment) {
                        Customer::query()->whereKey($payment->customer_id)
                            ->update(['last_sender_name' => trim((string) $payment->sender_name)]);
                    }
                });
            });
    }

    /**
     * Push device pelanggan (ADHOC-288 Tahap 7, event disetujui "Pembayaran
     * berhasil"). `old_payment_id` dilewati — replay data legacy bukan
     * pembayaran BARU yang perlu diberitahukan ke pelanggan.
     */
    public function created(Payment $payment): void
    {
        // Pembayaran baru tanpa sender sah tak mungkin menggeser ingatan Nama
        // Pengirim — dilewati tanpa query (impor legacy massal lewat sini).
        // Dicek sebelum early-return push di bawah, yang tak berkaitan.
        if (trim((string) $payment->sender_name) !== ''
            && PaymentMethod::tryFrom((string) $payment->payment_method)?->requiresSenderName()
            && $payment->payment_status === PaymentStatus::VALID) {
            $this->rememberSenderName($payment);
        }

        if (! empty($payment->old_payment_id)) {
            return;
        }

        $customer = $payment->customer;

        if (! $customer) {
            return;
        }

        // Mayoritas pelanggan tidak pernah mengaktifkan push — tanpa cek ini
        // generate ~15 ribu tagihan bulanan = ~15 ribu job antrean kosong
        // (review ADHOC-297 #7).
        if (! $customer->pushSubscriptions()->exists()) {
            return;
        }

        $customer->notify(new AppPushNotification(
            'Pembayaran Diterima: Rp'.number_format((float) $payment->amount, 0, ',', '.'),
            "Pembayaran {$payment->payment_number} berhasil kami terima. Terima kasih!"
        ));
    }

    /**
     * Reject zero/negative-amount payments regardless of caller (controller,
     * artisan command, import script, tinker). PaymentController::store already
     * validates this at the request layer, but that guard only protects one
     * entry point — the legacy migration had "payment" rows with BAYAR=0 that
     * were really activation log placeholders, not real payments. Enforcing it
     * here closes that gap for every future insert path too.
     */
    public function creating(Payment $payment): void
    {
        if ((float) $payment->amount <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }

        $this->rejectBurstDuplicate($payment);
    }

    /**
     * Tolak insert identik (invoice + amount + payment_date) dalam jendela
     * pendek — pola sama InvoiceObserver (§A-4). Ini menggantikan unique index
     * `payments_invoice_date_amount_unique` yang di-drop karena memblokir
     * cicilan sah (nominal sama, hari sama) — lihat docs/plan/analisa-billing-
     * tagihan-pembayaran-kolektor.md §A-7 #6 & #8, §C-2(a), §D-9 no. 2.
     *
     * Bukan cuma proteksi jalur batch: index lama adalah SATU-SATUNYA guard
     * dobel-submit di PaymentController::store (single-payment, non-batch).
     * Tanpa guard ini, admin yang klik dobel tombol "Bayar" akan membuat dua
     * payment identik tanpa penjagaan apa pun — invoice ter-update dua kali.
     *
     * Burst window (300 detik) = heuristik dobel-klik/retry, BUKAN jaminan
     * integritas mutlak — cicilan sah dengan nominal sama di hari yang sama
     * tapi berjarak lebih dari 300 detik (mis. pagi vs sore) tetap lolos,
     * sesuai maksud aturan bisnis (cicilan boleh, dobel-submit tidak).
     */
    private function rejectBurstDuplicate(Payment $payment): void
    {
        $burstWindowSeconds = 300;

        $duplicate = Payment::where('invoice_id', $payment->invoice_id)
            ->where('customer_id', $payment->customer_id)
            ->where('amount', $payment->amount)
            ->where('payment_date', $payment->payment_date)
            ->where('created_at', '>=', now()->subSeconds($burstWindowSeconds))
            ->exists();

        if ($duplicate) {
            throw new InvalidArgumentException('Duplicate payment detected: same invoice, amount, and date was just recorded.');
        }
    }
}
