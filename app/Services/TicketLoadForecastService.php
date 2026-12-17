<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Pop;
use App\Models\Task;
use App\Models\Ticket;
use App\Support\WeeklyLoadForecaster;
use Carbon\Carbon;
use Throwable;

/**
 * Prakiraan Beban 7 hari ke depan per Region di FOP Dashboard
 * (rancangan-algoritma-bantu-gelombang-4.md §4).
 *
 * Read-only. Dua angka yang SENGAJA dipisah tegas:
 *  - "tiket masuk" = PERKIRAAN (rentang, dari pola 8 minggu);
 *  - "PSB sudah terjadwal" = FAKTA (hitungan task terjadwal).
 *
 * Region dengan riwayat tiket < N minggu (config `algoritma_bantu.load_forecast.weeks`, bawaan 8) tidak diberi angka (prinsip "data
 * cukup atau tidak tampil") — tiket tertua Region itu harus sudah ≥ 56 hari.
 *
 * Scope: pola yang sama dengan `FopDashboardController::index()`
 * (`hasAllPopAccess` + `getAllowedPopIds` dari `EffectiveAccessService`).
 * Tiket TIDAK punya jalur impor legacy (dicek 2026-12-17: tidak ada
 * importer/seeder yang membuat tiket), jadi tidak ada `created_at` massal
 * palsu yang perlu dikecualikan.
 */
class TicketLoadForecastService
{
    public function __construct(private WeeklyLoadForecaster $forecaster) {}

    /**
     * @param  array<int, int>  $allowedPopIds
     * @return array<int, array{
     *     region: string,
     *     enough_data: bool,
     *     low: int|null,
     *     high: int|null,
     *     busiest_day: string|null,
     *     psb_scheduled: int
     * }>|null null = kartu diam (error)
     */
    public function forRegions(bool $hasAllPopAccess, array $allowedPopIds, ?Carbon $today = null): ?array
    {
        try {
            return $this->build($hasAllPopAccess, $allowedPopIds, ($today ?? today())->copy()->startOfDay());
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private function build(bool $hasAllPopAccess, array $allowedPopIds, Carbon $today): array
    {
        $regions = Pop::query()
            ->where('type', 'cabang')
            ->when(! $hasAllPopAccess, fn ($q) => $q->whereIn('id', $allowedPopIds))
            ->orderBy('name')
            ->pluck('name', 'id');

        if ($regions->isEmpty()) {
            return [];
        }

        $regionIds = $regions->keys()->all();
        $weeks = max(1, (int) config('algoritma_bantu.load_forecast.weeks', WeeklyLoadForecaster::WEEKS));
        $historyStart = $today->copy()->subDays($weeks * 7);

        $oldestByRegion = Ticket::query()
            ->whereIn('pop_id', $regionIds)
            ->groupBy('pop_id')
            ->selectRaw('pop_id, MIN(created_at) as oldest')
            ->pluck('oldest', 'pop_id');

        $dailyRows = Ticket::query()
            ->whereIn('pop_id', $regionIds)
            ->where('created_at', '>=', $historyStart)
            ->where('created_at', '<', $today)
            ->groupBy('pop_id', 'day')
            ->selectRaw('pop_id, DATE(created_at) as day, COUNT(*) as total')
            ->get();

        $psbScheduled = Task::query()
            ->whereIn('pop_id', $regionIds)
            ->where('task_type', TaskType::PEMASANGAN->value)
            ->where('status', TaskStatus::TERJADWAL->value)
            ->whereBetween('scheduled_at', [$today->copy()->addDay(), $today->copy()->addDays(7)->endOfDay()])
            ->groupBy('pop_id')
            ->selectRaw('pop_id, COUNT(*) as total')
            ->pluck('total', 'pop_id');

        $rows = [];
        foreach ($regions as $regionId => $name) {
            $oldest = $oldestByRegion[$regionId] ?? null;
            $enoughData = $oldest !== null && Carbon::parse($oldest)->startOfDay()->lessThanOrEqualTo($historyStart);
            $forecast = null;

            if ($enoughData) {
                $counts = $dailyRows->where('pop_id', $regionId)
                    ->mapWithKeys(fn ($row) => [(string) $row->day => (int) $row->total])
                    ->all();
                $forecast = $this->forecaster->forecast(
                    $counts,
                    $today,
                    $weeks,
                    (int) config('algoritma_bantu.load_forecast.low_percentile', 25),
                    (int) config('algoritma_bantu.load_forecast.high_percentile', 75),
                );
            }

            $rows[] = [
                'region' => $name,
                'enough_data' => $enoughData,
                'low' => $forecast['low'] ?? null,
                'high' => $forecast['high'] ?? null,
                'busiest_day' => $forecast['busiest_day'] ?? null,
                'psb_scheduled' => (int) ($psbScheduled[$regionId] ?? 0),
            ];
        }

        return $rows;
    }
}
