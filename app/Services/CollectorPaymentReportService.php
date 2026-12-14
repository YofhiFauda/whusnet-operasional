<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan Bayar Kolektor (ADHOC-90) — tabel "Bayar Wifi Cash" yang dulu
 * dibuat manual di spreadsheet (`docs/plan/billing/tabel-bayar-list-kolektor.md`).
 *
 * Berbeda dari Laporan Bulanan Admin Collector: ini daftar TRANSAKSI per
 * kolektor, bukan rekap per Region. Satu kelompok = satu sesi kolektor input
 * bayar (`payment_batch_id`); "Total Sub" = jumlah kelompok itu. Pembayaran
 * tanpa batch (jalur single) jadi kelompok sendiri.
 *
 * "Jumlah" = `payments.amount` (bagian yang diterapkan ke tagihan), sama
 * dengan yang dijumlah `CollectorBalanceService::balance()` dan
 * `/reports/payments` — lebih bayar (`overpay_amount`) sengaja tidak masuk
 * supaya tiga angka itu tidak saling menyimpang.
 */
class CollectorPaymentReportService
{
    /**
     * @return array{groups: Collection<int, array{date: Carbon, subtotal: float, payments: Collection<int, Payment>}>, total: float, count: int}
     */
    public function build(User $viewer, ?int $collectorId, string $startDate, string $endDate, ?string $method, ?string $source = null): array
    {
        $start = Carbon::parse($startDate)->toDateString();
        // Batas atas setengah-terbuka pada string tanggal polos — alasan sama
        // dengan CollectorMonthlyReportService::bounds() (kolom bertipe date).
        $endExclusive = Carbon::parse($endDate)->addDay()->toDateString();

        $payments = Payment::query()
            ->applyUserScope($viewer)
            ->with(['customer', 'collector.parentCollector:id,name', 'collectorDeposit.recipient:id,name', 'invoice:id,billing_period,total_amount'])
            ->where('payment_status', PaymentStatus::VALID->value)
            // Hanya uang yang ditagih lapangan; `collected_by` null = bayar di kantor.
            // Filter kolektor ikut membawa pembayaran agent-nya (rancangan-agent-
            // penagih Fase 4): uang agent disetor ke kolektor itu, jadi rekap
            // "berapa yang lewat kolektor X" tanpa agent-nya tidak utuh. Memilih
            // agent sendiri = hanya pembayaran agent itu.
            //
            // Induk dibaca dari SETORAN (`collector_deposits.recipient_id`, snapshot
            // saat agent menyetor), bukan `parent_collector_id` sekarang — agent
            // yang pindah kolektor tak boleh menyeret riwayatnya ke kolektor baru.
            // Yang belum disetor masih dipegang agent, jadi ikut induknya sekarang.
            ->when(
                $collectorId,
                fn ($q) => $q->where(fn ($own) => $own
                    ->where('collected_by', $collectorId)
                    ->orWhereHas('collectorDeposit', fn ($d) => $d->where('recipient_id', $collectorId))
                    ->orWhere(fn ($held) => $held
                        ->whereNull('collector_deposit_id')
                        ->whereIn('collected_by', User::query()->where('parent_collector_id', $collectorId)->select('id')))),
                fn ($q) => $q->whereNotNull('collected_by')
            )
            // Sumber pencatat (ADHOC-122): kolektor atau teknisi. Null = semua.
            ->when($source, fn ($q) => $q->where('collected_by_role', $source))
            ->when($method, fn ($q) => $q->where('payment_method', $method))
            // Tanggal uang diterima di lapangan; jatuh ke `payment_date` bila kolektor tak mengisinya.
            ->whereRaw('COALESCE(collected_date, payment_date) >= ?', [$start])
            ->whereRaw('COALESCE(collected_date, payment_date) < ?', [$endExclusive])
            ->orderBy('id')
            ->get();

        // Nomor cicilan tiap baris dihitung dari pembayaran sekeluarga — muat sekali.
        Payment::preloadInstallmentContext($payments);

        $groups = $payments
            ->groupBy(fn (Payment $p) => $p->payment_batch_id ? 'batch-'.$p->payment_batch_id : 'solo-'.$p->id)
            ->map(function (Collection $rows): array {
                $first = $rows->first();

                return [
                    'date' => Carbon::parse($first->collected_date ?? $first->payment_date),
                    'subtotal' => Money::sum($rows->pluck('amount')),
                    'payments' => $rows->values(),
                ];
            })
            ->sortBy(fn (array $g) => $g['date']->format('Y-m-d').'|'.str_pad((string) $g['payments']->first()->id, 12, '0', STR_PAD_LEFT))
            ->values();

        return [
            'groups' => $groups,
            'total' => Money::sum($groups->pluck('subtotal')),
            'count' => $payments->count(),
        ];
    }
}
