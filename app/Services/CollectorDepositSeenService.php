<?php

namespace App\Services;

use App\Enums\DepositStatus;
use App\Models\CollectorDeposit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Badge "setoran baru" di tab Setoran (detail Kolektor / Agent / Teknisi) dan
 * di daftar petugas — permintaan user 2026-12-16.
 *
 * BEDA dengan badge sidebar `ActionQueueBadgeService::collectorDeposits()`:
 * itu antrean kerja (hilang setelah setoran DIVERIFIKASI), ini tanda baca
 * (hilang begitu tab Setoran DIBUKA). Jangan disatukan — admin yang sudah
 * melihat setoran tapi belum sempat menghitung tetap harus diingatkan sidebar.
 *
 * Per orang: tiap penonton punya `seen_at` sendiri per penyetor
 * (`collector_deposit_views`).
 */
class CollectorDepositSeenService
{
    /**
     * Dipanggil saat tab Setoran dirender, SEBELUM badge dihitung — supaya
     * badge di halaman yang sedang dibuka langsung nol.
     */
    public function markSeen(User $viewer, User $depositor): void
    {
        $now = now();

        DB::table('collector_deposit_views')->upsert(
            [[
                'viewer_id' => $viewer->id,
                'depositor_id' => $depositor->id,
                'seen_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['viewer_id', 'depositor_id'],
            ['seen_at', 'updated_at'],
        );
    }

    public function unseenCount(User $viewer, User $depositor): int
    {
        return $this->unseenCounts($viewer, [$depositor->id])[$depositor->id] ?? 0;
    }

    /**
     * Jumlah setoran baru per penyetor, satu query untuk seluruh daftar.
     *
     * "Baru" = disetor sesudah penonton terakhir membuka tab Setoran
     * penyetor itu. Kalau BELUM PERNAH membuka (tak ada baris), yang dihitung
     * cuma setoran yang masih menunggu verifikasi — bukan seluruh riwayat:
     * tanpa patokan ini, hari pertama fitur jalan semua petugas lama
     * mendadak berbadge ratusan setoran yang sudah beres bertahun-tahun.
     *
     * Region scope tetap diterapkan (`applyUserScope`): daftar petugas di
     * Worksheet Admin tidak disaring per Region, jadi tanpa scope angka badge
     * membocorkan aktivitas setoran Region lain.
     *
     * @param  array<int, int>  $depositorIds
     * @return array<int, int> depositor_id => jumlah
     */
    public function unseenCounts(User $viewer, array $depositorIds): array
    {
        if ($depositorIds === []) {
            return [];
        }

        return CollectorDeposit::query()
            ->applyUserScope($viewer)
            ->leftJoin('collector_deposit_views as seen', function ($join) use ($viewer) {
                $join->on('seen.depositor_id', '=', 'collector_deposits.collector_id')
                    ->where('seen.viewer_id', '=', $viewer->id);
            })
            ->whereIn('collector_deposits.collector_id', $depositorIds)
            ->where(function ($query) {
                $query->where(fn ($seen) => $seen
                    ->whereNotNull('seen.seen_at')
                    ->whereColumn('collector_deposits.submitted_at', '>', 'seen.seen_at'))
                    ->orWhere(fn ($neverSeen) => $neverSeen
                        ->whereNull('seen.seen_at')
                        ->where('collector_deposits.status', DepositStatus::MENUNGGU_VERIFIKASI->value));
            })
            ->groupBy('collector_deposits.collector_id')
            ->selectRaw('collector_deposits.collector_id, COUNT(*) as total')
            ->pluck('total', 'collector_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }
}
