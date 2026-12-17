<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\DailySummaryNarrator;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Ringkasan Harian di Dashboard Operasional (rancangan-algoritma-bantu-gelombang-4.md §3).
 *
 * Isinya SELALU hari ini — sengaja tidak ikut filter bulan dashboard (§9),
 * tapi ikut filter Region. Read-only, tanpa warna/penilaian.
 *
 * Satu sumber definisi:
 *  - "tiket diselesaikan hari ini" = `Ticket::selesaiBetween()`, scope yang
 *    sama dengan tab Selesai Worksheet Helpdesk. Jangan tulis ulang aturan
 *    resolved_at vs tasks.completed_at di sini — dua jalur itu beda arti.
 *  - semua query lewat `applyUserScope()` (Region scope user) + filter Region.
 *
 * Gerbang per bagian = permission halaman asal angkanya (sama dengan kartu
 * dashboard): tiket → `tickets.history.view`, PSB → `task.view.all`,
 * pembayaran → `payments.view`. Tanpa izin → angkanya null → kalimatnya hilang.
 */
class DailySummaryService
{
    /** Pembanding rata-rata hanya dihitung kalau riwayat tiket area ≥ sekian hari. */
    public const AVERAGE_WINDOW_DAYS = 30;

    public function __construct(private DailySummaryNarrator $narrator) {}

    /**
     * @return array{date: string, text: string}|null null = kartu diam
     */
    public function build(User $user, string|int|null $popId, ?Carbon $now = null): ?array
    {
        try {
            $now ??= now();
            $areaLabel = $this->areaLabel($popId);

            if ($areaLabel === null) {
                return null;
            }

            $text = $this->narrator->narrate($now, $areaLabel, $this->numbers($user, $popId, $now));

            return $text === null ? null : ['date' => $now->format('d/m/Y'), 'text' => $text];
        } catch (Throwable $e) {
            // Prinsip "gagal = diam": ringkasan ini pelengkap, jangan sampai
            // error-nya menjatuhkan seluruh dashboard.
            report($e);

            return null;
        }
    }

    /**
     * @return array<string, int|float|null>
     */
    public function numbers(User $user, string|int|null $popId, Carbon $now): array
    {
        $dayStart = $now->copy()->startOfDay();
        $dayEnd = $now->copy()->endOfDay();
        $numbers = [];

        if ($user->hasPermission('tickets.history.view')) {
            $numbers['tickets_created'] = $this->ticketQuery($popId)->whereBetween('created_at', [$dayStart, $dayEnd])->count();
            $numbers['tickets_resolved'] = $this->ticketQuery($popId)->selesaiBetween($dayStart, $dayEnd)->count();
            $numbers['tickets_avg_30d'] = $this->ticketDailyAverage($popId, $dayStart);
        }

        if ($user->hasPermission('task.view.all')) {
            $numbers['psb_completed'] = $this->psbQuery($popId)
                ->where('status', TaskStatus::SELESAI->value)
                ->whereBetween('completed_at', [$dayStart, $dayEnd])
                ->count();
            $numbers['psb_in_progress'] = $this->psbQuery($popId)
                ->where('status', TaskStatus::IN_PROGRESS->value)
                ->count();
        }

        if ($user->hasPermission('payments.view')) {
            $numbers['payments_count'] = Payment::query()
                ->applyUserScope()
                ->when($this->hasPop($popId), fn (Builder $q) => $q->where('pop_id', $popId))
                ->where('payment_status', PaymentStatus::VALID->value)
                ->whereDate('payment_date', $dayStart->toDateString())
                ->count();
        }

        return $numbers;
    }

    /**
     * Rata-rata tiket masuk per hari selama 30 hari SEBELUM hari ini. null
     * kalau tiket tertua area itu belum berumur 30 hari — rata-rata dari
     * riwayat sependek itu menyesatkan (prinsip "data cukup atau tidak tampil").
     */
    private function ticketDailyAverage(string|int|null $popId, Carbon $dayStart): ?float
    {
        $windowStart = $dayStart->copy()->subDays(self::AVERAGE_WINDOW_DAYS);
        $oldest = $this->ticketQuery($popId)->min('created_at');

        if ($oldest === null || Carbon::parse($oldest)->greaterThan($windowStart)) {
            return null;
        }

        $total = $this->ticketQuery($popId)
            ->where('created_at', '>=', $windowStart)
            ->where('created_at', '<', $dayStart)
            ->count();

        return round($total / self::AVERAGE_WINDOW_DAYS, 1);
    }

    private function areaLabel(string|int|null $popId): ?string
    {
        if (! $this->hasPop($popId)) {
            return 'semua Region yang bisa Anda lihat';
        }

        // Region di luar scope → diam, bukan menyebut nama Region orang lain.
        return Pop::forUser()->whereKey($popId)->value('name');
    }

    private function ticketQuery(string|int|null $popId): Builder
    {
        return Ticket::query()
            ->applyUserScope()
            ->when($this->hasPop($popId), fn (Builder $q) => $q->where('pop_id', $popId));
    }

    private function psbQuery(string|int|null $popId): Builder
    {
        return Task::query()
            ->applyUserScope()
            ->when($this->hasPop($popId), fn (Builder $q) => $q->where('pop_id', $popId))
            ->where('task_type', TaskType::PEMASANGAN->value);
    }

    private function hasPop(string|int|null $popId): bool
    {
        return $popId !== null && $popId !== '';
    }
}
