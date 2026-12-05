<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Support\BookPeriod;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

/**
 * Diskon tagihan BULANAN diberikan saat pembayaran (ADHOC-351,
 * docs/plan/billing/rancangan-diskon-tagihan.md). Beda dari diskon paket
 * (`customer_service.discount`, permanen, disalin ke invoice saat terbit):
 * ini koreksi SEKALI untuk tagihan tertentu, diisi admin di Form Pembayaran
 * sesaat sebelum pembayaran pertama tercatat (K1 — begitu sudah ada
 * pembayaran valid, tagihan ini tidak eligible lagi).
 *
 * Dua method publik, SATU sumber aturan — dipakai bersama oleh view
 * (tampil/sembunyi field) dan `apply()` (penegakan sesungguhnya di dalam
 * transaksi) supaya keduanya tidak pernah menyimpang.
 */
class InvoiceDiscountService
{
    /**
     * Sumber tunggal "boleh diberi diskon?" — dipakai Form Bayar & Modal
     * Bayar Cepat untuk menampilkan/menyembunyikan field, dan dievaluasi
     * ULANG oleh `apply()` pada invoice yang sudah dikunci (T3 — balapan
     * dengan kolektor/teknisi/portal yang membayar di sela form dibuka).
     *
     * @return array{eligible: bool, reason: ?string, periode_terkunci: bool}
     */
    public function eligibility(Invoice $invoice): array
    {
        $periodeTerkunci = BookPeriod::isLocked($invoice->billing_period);

        if ($invoice->invoice_type !== InvoiceType::BULANAN) {
            return ['eligible' => false, 'reason' => 'Diskon cuma untuk tagihan bulanan.', 'periode_terkunci' => $periodeTerkunci];
        }

        if (in_array($invoice->invoice_status, [InvoiceStatus::BATAL, InvoiceStatus::TAK_TERTAGIH, InvoiceStatus::LUNAS], true)) {
            return ['eligible' => false, 'reason' => 'Tagihan ini sudah batal/tak tertagih/lunas.', 'periode_terkunci' => $periodeTerkunci];
        }

        $sudahPernahDibayar = $invoice->payments()
            ->where('payment_status', PaymentStatus::VALID->value)
            ->exists();

        if ($sudahPernahDibayar) {
            return [
                'eligible' => false,
                'reason' => 'Tagihan ini sudah pernah dibayar; diskon hanya bisa diberikan sebelum pembayaran pertama.',
                'periode_terkunci' => $periodeTerkunci,
            ];
        }

        return ['eligible' => true, 'reason' => null, 'periode_terkunci' => $periodeTerkunci];
    }

    /**
     * Terapkan diskon baru ke invoice yang SUDAH DIKUNCI
     * (`lockForUpdate()`) — dipanggil `PaymentService::record()` tepat
     * setelah lock, sebelum `remaining_amount` dibaca, supaya sisa tagihan
     * yang dipakai auto-split sudah net diskon baru.
     *
     * Rumus identik `GenerateMonthlyInvoicesCommand`/`InitialInvoiceService`
     * (§1.1 dokumen): setelah_diskon = max(0, subtotal − discount); total =
     * setelah_diskon + (setelah_diskon × ppn%). `ppn` di sini adalah PERSEN
     * yang sudah tersimpan di invoice (kolom `ppn`), bukan nominal.
     */
    public function apply(Invoice $lockedInvoice, float $discount, ?string $reason, User $actor): void
    {
        $eligibility = $this->eligibility($lockedInvoice);

        if (! $eligibility['eligible']) {
            throw ValidationException::withMessages([
                'discount' => $eligibility['reason'],
            ]);
        }

        if (Money::lessThan($discount, 0) || Money::greaterThan($discount, $lockedInvoice->subtotal)) {
            throw ValidationException::withMessages([
                'discount' => 'Diskon tidak valid — minimal Rp 0, maksimal sebesar subtotal tagihan.',
            ]);
        }

        if (Money::equals($discount, $lockedInvoice->subtotal)) {
            throw ValidationException::withMessages([
                'discount' => 'Diskon 100% gunakan Bebaskan Tagihan Periode.',
            ]);
        }

        if (! Money::equals($discount, $lockedInvoice->discount) && trim((string) $reason) === '') {
            throw ValidationException::withMessages([
                'discount_reason' => 'Alasan wajib diisi saat mengubah diskon tagihan.',
            ]);
        }

        if (Money::equals($discount, $lockedInvoice->discount)) {
            // Nilai sama dengan diskon yang sudah tersimpan — tidak ada
            // perubahan, tidak perlu ditulis ulang (biar audit log tidak
            // mencatat "perubahan" yang sebenarnya nihil).
            return;
        }

        $setelahDiskon = Money::atLeastZero(Money::sub($lockedInvoice->subtotal, $discount));
        $ppnAmount = Money::of($setelahDiskon * ((float) $lockedInvoice->ppn / 100));
        $total = Money::add($setelahDiskon, $ppnAmount);

        // `remaining_amount` ikut ditulis di sini, bukan menunggu
        // `recalculateFromPayments()` sesudahnya — K1 menjamin belum ada
        // payment valid pada titik ini, jadi paid_amount = 0 dan remaining
        // = total baru persis. PaymentService membaca remaining_amount
        // SEGERA setelah apply() untuk auto-split tunai/saldo.
        $lockedInvoice->update([
            'discount' => $discount,
            'total_amount' => $total,
            'remaining_amount' => $total,
            'discount_reason' => $reason,
            'discount_updated_by' => $actor->id,
        ]);
    }
}
