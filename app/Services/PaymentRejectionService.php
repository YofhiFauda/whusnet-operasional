<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Enums\PaymentStatus;
use App\Events\CollectorActivityUpdated;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Mengembalikan (menolak) pembayaran yang salah input — SATU sumber aturan
 * untuk admin (halaman Pembayaran) dan kolektor (pembayaran agent anaknya,
 * rancangan-agent-penagih.md §7.1).
 *
 * Dipindah utuh dari PaymentController::reject(). Kalau kolektor diberi
 * salinan aturannya sendiri, cepat atau lambat dua salinan itu menyimpang —
 * dan "batas koreksi = titik verifikasi setoran" adalah aturan yang menjaga
 * jejak uang, bukan sekadar validasi form.
 *
 * Siapa BOLEH memanggil (Region scope admin, kolektor induk agent) diperiksa
 * pemanggilnya; service ini menegakkan kapan pembayaran masih BISA ditolak.
 */
class PaymentRejectionService
{
    /**
     * Lempar RuntimeException kalau pembayaran tak bisa lagi ditolak. Dipanggil
     * sebelum validasi alasan supaya pesan "sudah terverifikasi" tampil walau
     * alasan belum diisi (perilaku lama halaman Pembayaran).
     */
    public function assertRejectable(Payment $payment): void
    {
        if ($payment->payment_status === PaymentStatus::DITOLAK) {
            throw new RuntimeException('Pembayaran ini sudah dikembalikan sebelumnya.');
        }

        // Batas koreksi = titik verifikasi setoran. Sebelum itu payment masih
        // sekadar catatan; sesudahnya uang fisiknya sudah dihitung dan
        // diserahterimakan dua pihak, dan setoran terverifikasi adalah dokumen
        // yang mereka sepakati. Menolak payment di dalamnya = mengubah dokumen
        // itu belakangan, yaitu persis cara jejak uang bisa dihapus diam-diam.
        //
        // Berlaku sama untuk setoran agent: begitu kolektor sudah menghitung
        // uang agent, koreksinya lewat "batalkan verifikasi" (yang ber-kunci),
        // bukan menolak pembayaran di dalamnya.
        $deposit = $payment->collectorDeposit;
        if ($deposit && $deposit->status->isVerified()) {
            throw new RuntimeException("Pembayaran ini sudah masuk setoran {$deposit->deposit_number} yang berstatus {$deposit->status->label()}. Setoran terverifikasi tidak boleh diubah — pembayaran ini tidak bisa dikembalikan.");
        }
    }

    /**
     * Pembayaran bulan yang sudah tutup buku TETAP boleh dikembalikan —
     * transaksi salah harus bisa dibalik kapan pun ketahuannya. Buku lama
     * tidak disentuh: laporan menghitung pembayaran ini sah sampai
     * `rejected_at`, dan pengembaliannya jadi kolom "Dikembalikan" di bulan
     * berjalan (CollectorMonthlyReportService::countedAsOf()).
     */
    public function reject(Payment $payment, User $actor, string $reason): Payment
    {
        $this->assertRejectable($payment);

        DB::transaction(function () use ($payment, $actor, $reason) {
            // Dicek ulang di bawah kunci: dua penolak (admin & kolektor) atau
            // verifikasi setoran yang datang bersamaan tak boleh lolos dari
            // pemeriksaan di atas yang dilakukan tanpa kunci.
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $this->assertRejectable($locked);

            $payment->update([
                'payment_status' => PaymentStatus::DITOLAK->value,
                'reject_reason' => $reason,
                'rejected_at' => now(),
                'rejected_by' => $actor->id,
            ]);

            $lockedInvoice = Invoice::query()
                ->whereKey($payment->invoice_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedInvoice->recalculateFromPayments();

            // Kredit saldo pelanggan yang lahir dari lebih bayar payment ini
            // ikut dibalik — kalau tidak, pelanggan tetap punya saldo aktif
            // dari uang yang ternyata tak pernah sah tercatat.
            app(CustomerBalanceService::class)->reverseCreditForPayment($payment);

            // G5 (ADHOC-92) — payment yang MEMAKAI saldo (manual atau
            // auto-pay) juga harus kembalikan saldonya kalau ditolak. Tanpa
            // ini, saldo yang sudah "dipakai" hilang permanen padahal
            // pembayarannya sendiri dibatalkan.
            if ((float) $payment->balance_used_amount > 0) {
                app(CustomerBalanceService::class)->reverseDebitForPayment($payment);
            }
        });

        // Notif ke yang mencatat (kolektor/agent lapangan kalau ada, kalau gak
        // staf yang input langsung) — sebelumnya penolakan gak ngasih tau
        // siapa pun (docs/plan/analisa-status-implementasi-notifikasi.md §5).
        $this->notifyRecorderIfDifferentActor($payment, $actor, $reason);

        // Kalau yang ditolak adalah uang tagihan kolektor/agent, SALDONYA
        // TURUN. Worklist yang sedang terbuka harus ikut berubah — bukan
        // "angka berubah tanpa penjelasan".
        if ($payment->collected_by && $payment->pop_id) {
            $collector = User::find($payment->collected_by);

            if ($collector) {
                CollectorActivityUpdated::dispatch(
                    $collector,
                    (int) $payment->pop_id,
                    'pembayaran_ditolak',
                    1,
                    (float) $payment->amount,
                    $payment->payment_number,
                );
            }
        }

        return $payment;
    }

    private function notifyRecorderIfDifferentActor(Payment $payment, User $actor, string $reason): void
    {
        $recorderId = $payment->collected_by ?? $payment->received_by;
        $recorder = $recorderId ? User::find($recorderId) : null;

        if (! $recorder || $recorder->id === $actor->id) {
            return;
        }

        // Kolektor/agent lapangan tak memegang halaman Pembayaran — tautan ke
        // sana berakhir 403. Arahkan ke Worklist-nya, tempat saldo yang turun
        // itu terlihat.
        $actionUrl = $recorder->isFieldCollector()
            ? route('collector-worklist.index', [], false)
            : route('payments.show', $payment->id, false);

        $recorder->notify(new AppNotification(
            title: 'Pembayaran Dikembalikan: '.$payment->payment_number,
            message: "Pembayaran {$payment->payment_number} yang Anda catat dikembalikan {$actor->name}. Alasan: {$reason}",
            actionUrl: $actionUrl,
            type: NotificationType::ERROR
        ));
    }
}
