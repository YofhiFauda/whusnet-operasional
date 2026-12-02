<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\IsolationCaseStatus;
use App\Enums\IsolationPaymentClaimStatus;
use App\Enums\PaymentMethod;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerStatusLog;
use App\Models\Invoice;
use App\Models\IsolationCase;
use App\Models\IsolationPaymentClaim;
use App\Models\User;
use App\Support\BookPeriod;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Klaim bayar NOC untuk pelanggan isolir
 * (docs/superpowers/specs/2026-11-30-klaim-bayar-noc-isolir-design.md).
 *
 * Kasus nyata: pelanggan terisolir bayar di luar jam kerja admin, NOC yang
 * menerima (tunai/transfer) dan langsung mengaktifkan layanan. Uang itu
 * BELUM SAH sampai admin approve — klaim SENGAJA bukan baris `payments`
 * (status `pending` di payments dulu sengaja dihapus; semua laporan membaca
 * payments sebagai uang sah). Approve membuat payment VALID lewat
 * `PaymentService::record()`, jadi nomor PAY, kwitansi, saldo, status
 * invoice dan penutupan kasus jalan lewat jalur yang sudah ada.
 */
class IsolationPaymentClaimService
{
    public const PROOF_DISK = 'local';

    public const PROOF_FOLDER = 'isolation-payment-claims';

    public function __construct(
        private readonly IsolationCaseService $cases,
        private readonly PaymentService $payments,
    ) {}

    /**
     * NOC mencatat klaim + mengaktifkan layanan dalam SATU transaksi — kalau
     * salah satunya gagal, dua-duanya batal (beda dari `toggleSuspend()` yang
     * memisahkan tracking kasus: di sini klaim & status kasus adalah inti
     * aksinya, bukan sekadar pemantauan).
     *
     * @param  array{amount: float|int|string, payment_method: string, bank_account_id?: int|null, sender_name?: string|null, received_at: string, notes?: string|null}  $data
     */
    /**
     * Tagihan kasus yang masih harus dilunasi klaim. Satu sumber untuk form
     * (`create`) dan simpan (`claim`) — kalau dua tempat punya filter sendiri,
     * form menampilkan nominal yang ditolak server (bug 2026-12-01: invoice
     * BATAL/tak tertagih ikut ditampilkan tapi diabaikan saat simpan).
     *
     * @return Collection<int, Invoice>
     */
    public function openInvoices(IsolationCase $case)
    {
        // Semua tagihan layanan, bukan cuma yang sudah tertaut ke kasus: tagihan
        // periode berjalan yang belum jatuh tempo belum tertaut (syncInvoices()
        // hanya menaut yang sudah lewat tgl jatuh tempo), tapi tetap wajib dibayar
        // supaya layanan tidak aktif lalu langsung tertunggak lagi.
        return Invoice::query()
            ->where('customer_service_id', $case->service_id)
            ->whereNotIn('invoice_status', [InvoiceStatus::BATAL->value, InvoiceStatus::TAK_TERTAGIH->value])
            ->where('remaining_amount', '>', 0)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();
    }

    public function claim(IsolationCase $case, array $data, ?UploadedFile $proof, User $actor): IsolationPaymentClaim
    {
        $proofPath = $proof?->store(self::PROOF_FOLDER, self::PROOF_DISK);

        try {
            return DB::transaction(function () use ($case, $data, $proofPath, $actor) {
                $case = IsolationCase::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();

                if ($case->status !== IsolationCaseStatus::SUSPENDED) {
                    throw ValidationException::withMessages([
                        'amount' => 'Klaim bayar hanya untuk kasus berstatus "Sudah Diisolir".',
                    ]);
                }

                $customer = Customer::query()->whereKey($case->customer_id)->lockForUpdate()->firstOrFail();

                if ($customer->status !== 'suspended') {
                    throw ValidationException::withMessages([
                        'amount' => 'Layanan pelanggan ini sudah tidak terisolir.',
                    ]);
                }

                $this->cases->refreshInvoices($case);

                $openInvoices = $this->openInvoices($case);

                $outstanding = Money::of($openInvoices->sum('remaining_amount'));

                if (Money::isZero($outstanding)) {
                    throw ValidationException::withMessages([
                        'amount' => 'Tagihan kasus ini sudah lunas — tidak perlu klaim bayar.',
                    ]);
                }

                // Keputusan desain 2026-11-30: klaim = pelunasan PENUH piutang
                // kasus. Pelanggan diaktifkan karena lunas; bayar sebagian
                // tetap lewat "Aktifkan Kembali" biasa (tercatat pengecualian).
                if (Money::compare($data['amount'], $outstanding) !== 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal klaim harus sama dengan sisa tagihan kasus: Rp '.number_format((float) $outstanding, 0, ',', '.').'.',
                    ]);
                }

                $method = PaymentMethod::from($data['payment_method']);

                $claim = new IsolationPaymentClaim([
                    'isolation_case_id' => $case->id,
                    'customer_id' => $case->customer_id,
                    'service_id' => $case->service_id,
                    'pop_id' => $case->pop_id,
                    'amount' => $outstanding,
                    'payment_method' => $method,
                    'bank_account_id' => $method->requiresBankDetails() ? ($data['bank_account_id'] ?? null) : null,
                    'sender_name' => $method->requiresSenderName() ? ($data['sender_name'] ?? null) : null,
                    'received_at' => $data['received_at'],
                    'proof_path' => $proofPath,
                    'notes' => $data['notes'] ?? null,
                    'invoice_ids' => $openInvoices->pluck('id')->all(),
                    'status' => IsolationPaymentClaimStatus::MENUNGGU_VERIFIKASI,
                    'claimed_by' => $actor->id,
                    'claimed_at' => now(),
                ]);
                $claim->syncPendingSlot();
                $claim->save();

                $this->activateService($customer, $actor, $claim);

                $this->cases->markRestoredUnverified($case, $actor, $claim);

                return $claim;
            });
        } catch (\Throwable $e) {
            if ($proofPath) {
                Storage::disk(self::PROOF_DISK)->delete($proofPath);
            }

            throw $e;
        }
    }

    /**
     * Admin approve ⇒ payment VALID per invoice snapshot (tertua dulu).
     *
     * Urutan PENTING: status klaim diubah ke DISETUJUI SEBELUM payment dibuat.
     * `PaymentService::record()` memicu `InvoiceStatusUpdated` → listener
     * `handlePaymentVerified()` SINKRON di transaksi yang sama; kalau klaim
     * masih "menunggu" saat itu, listener menganggapnya "lunas lewat jalur
     * lain" dan membatalkannya sendiri.
     */
    public function approve(IsolationPaymentClaim $claim, User $actor): IsolationPaymentClaim
    {
        return DB::transaction(function () use ($claim, $actor) {
            $claim = IsolationPaymentClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();

            $this->assertPending($claim);

            $claim->status = IsolationPaymentClaimStatus::DISETUJUI;
            $claim->verified_by = $actor->id;
            $claim->verified_at = now();
            $claim->syncPendingSlot();
            $claim->save();

            $this->cases->recordClaimApproved($claim->isolationCase, $actor, $claim);

            $allocations = $this->allocate($claim);

            if ($allocations === []) {
                throw ValidationException::withMessages([
                    'claim' => 'Semua tagihan klaim ini sudah lunas atau dibatalkan — tidak ada yang bisa dibayar.',
                ]);
            }

            $paymentIds = [];

            foreach ($allocations as [$invoice, $amount]) {
                $payment = $this->payments->record($invoice, [
                    'payment_date' => $this->paymentDate($claim),
                    'payment_method' => $claim->payment_method->value,
                    'bank_account_id' => $claim->bank_account_id,
                    'sender_name' => $claim->sender_name,
                    'amount' => $amount,
                    'note' => "Klaim bayar NOC #{$claim->id} — diterima ".$claim->claimer?->name.', diverifikasi '.$actor->name,
                    // Guard kedua selain lock klaim: payment per (klaim, invoice)
                    // tidak mungkin tercipta dua kali (unique index).
                    'idempotency_key' => "noc-claim-{$claim->id}-{$invoice->id}",
                ], null, $claim->claimed_by);

                $paymentIds[] = $payment->id;
            }

            $claim->payment_ids = $paymentIds;
            $claim->save();

            return $claim;
        });
    }

    /**
     * Admin menolak ⇒ tidak ada payment; kasus kembali ke antrean eksekusi
     * NOC (lihat `IsolationCaseService::reopenAfterClaimRejected()`).
     */
    public function reject(IsolationPaymentClaim $claim, User $actor, string $reason): IsolationPaymentClaim
    {
        return DB::transaction(function () use ($claim, $actor, $reason) {
            $claim = IsolationPaymentClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();

            $this->assertPending($claim);

            $claim->status = IsolationPaymentClaimStatus::DITOLAK;
            $claim->verified_by = $actor->id;
            $claim->verified_at = now();
            $claim->rejection_reason = $reason;
            $claim->syncPendingSlot();
            $claim->save();

            $case = IsolationCase::query()->whereKey($claim->isolation_case_id)->lockForUpdate()->firstOrFail();
            $this->cases->reopenAfterClaimRejected($case, $actor, $claim, $reason);

            return $claim;
        });
    }

    /**
     * Tanggal bayar = tanggal NOC menerima uang, KECUALI bulannya sudah tutup
     * buku (kasus nyata: diterima tgl 30 malam, admin approve tgl 1) — tanpa
     * ini approve selalu ditolak `PaymentService::record()`. Digeser ke hari
     * pertama periode terbuka, sama dengan aturan form Tagihan ("uang yang
     * baru diinput sekarang dicatat di periode berjalan"). Waktu terima asli
     * tetap tersimpan di `received_at` klaim untuk audit.
     */
    private function paymentDate(IsolationPaymentClaim $claim): string
    {
        $receivedDate = $claim->received_at->toDateString();

        return BookPeriod::isLocked($claim->received_at->format('Y-m'))
            ? BookPeriod::firstOpenDate()
            : $receivedDate;
    }

    private function assertPending(IsolationPaymentClaim $claim): void
    {
        if (! $claim->isPending()) {
            throw ValidationException::withMessages([
                'claim' => 'Klaim ini sudah diproses ('.$claim->status->label().').',
            ]);
        }
    }

    /**
     * Bagi nominal klaim ke invoice snapshot yang masih terbuka, tertua dulu.
     * Kalau sebagian invoice keburu dicicil lewat jalur lain, sisa nominal
     * ditumpuk ke invoice terakhir → jadi lebih bayar (saldo pelanggan) lewat
     * auto-split `PaymentService::record()`, bukan hilang.
     *
     * @return list<array{0: Invoice, 1: float}>
     */
    private function allocate(IsolationPaymentClaim $claim): array
    {
        $invoices = Invoice::query()
            ->whereIn('id', $claim->invoice_ids ?? [])
            ->whereNotIn('invoice_status', [InvoiceStatus::BATAL->value, InvoiceStatus::TAK_TERTAGIH->value])
            ->where('remaining_amount', '>', 0)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        $left = Money::of($claim->amount);
        $allocations = [];

        foreach ($invoices as $invoice) {
            if (! Money::greaterThan($left, 0)) {
                break;
            }

            $portion = Money::min($left, $invoice->remaining_amount);
            $allocations[] = [$invoice, $portion];
            $left = Money::sub($left, $portion);
        }

        if ($allocations !== [] && Money::greaterThan($left, 0)) {
            $last = array_key_last($allocations);
            $allocations[$last][1] = Money::add($allocations[$last][1], $left);
        }

        return $allocations;
    }

    /**
     * Aktifkan kembali layanan — langkah yang SAMA dengan arah aktivasi
     * `CustomerController::toggleSuspend()` (status customer + service,
     * AuditLog, CustomerStatusLog). Tidak memanggil controller itu karena
     * di sana tracking kasus sengaja dipisah transaksinya, sedangkan di
     * sini harus satu transaksi dengan klaim.
     */
    private function activateService(Customer $customer, User $actor, IsolationPaymentClaim $claim): void
    {
        $oldStatus = $customer->status;
        $note = "Aktivasi Kembali — klaim bayar NOC #{$claim->id} (menunggu verifikasi admin)";

        $customer->update(['status' => 'active']);
        $customer->customerService?->update(['service_status' => 'aktif']);

        AuditLog::create([
            'user_id' => $actor->id,
            'module' => 'customers',
            'action' => 'aktivasi_kembali',
            'auditable_type' => Customer::class,
            'auditable_id' => $customer->id,
            'old_values' => ['status' => $oldStatus],
            'new_values' => ['status' => 'active', 'note' => $note, 'isolation_payment_claim_id' => $claim->id],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);

        CustomerStatusLog::create([
            'customer_id' => $customer->id,
            'from_status' => $oldStatus,
            'to_status' => 'active',
            'changed_by' => $actor->id,
            'note' => $note,
        ]);
    }
}
