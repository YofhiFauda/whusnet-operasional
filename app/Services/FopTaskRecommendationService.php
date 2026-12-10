<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Enums\TaskStatus;
use App\Enums\TechnicianRecommendationStatus;
use App\Events\FopTaskUpdated;
use App\Models\AuditLog;
use App\Models\FopTask;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rekomendasi teknisi dari NOC saat Assign FOP
 * (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md).
 *
 * Rekomendasi = SARAN. Selama MENUNGGU, FopTask tetap Draft tanpa teknisi
 * (pivot kosong) — teknisi usulan hidup di kolom `recommended_*` saja, supaya
 * tidak ikut tim harian / ketersediaan / layar teknisi sebelum FOP setuju.
 * Setujui menjadwalkan lewat FopTaskAssignmentService, jalur yang sama
 * dengan assign manual.
 *
 * Penutupan otomatis (FOP assign manual / batal saat masih menunggu) ada di
 * FopTaskObserver::updating(), bukan di sini — supaya semua jalur keluar dari
 * Draft ikut tertutup tanpa tiap controller harus ingat.
 */
class FopTaskRecommendationService
{
    public const PERMISSION_RECOMMEND = 'tickets.recommend';

    public const PERMISSION_REVIEW = 'fop_tasks.review';

    public const AUTO_REASON_MANUAL = 'Dijadwalkan manual oleh FOP';

    public const AUTO_REASON_CANCELLED = 'Task FOP dibatalkan';

    /**
     * Normalisasi + validasi input rekomendasi dari form Assign FOP.
     * Null = tanpa rekomendasi (perilaku lama).
     *
     * @param  array{technician_ids?: array<int|string>|null, task_date?: string|null}|null  $input
     * @return array{technician_ids: list<int>, task_date: string}|null
     *
     * @throws ValidationException
     */
    public function normalize(?array $input, User $actor): ?array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($input['technician_ids'] ?? []))));
        $date = $input['task_date'] ?? null;

        if ($ids === [] && blank($date)) {
            return null;
        }

        // Ditolak tegas, bukan dibuang diam-diam: request rakitan dari role tanpa
        // izin tidak boleh mengira rekomendasinya terkirim.
        if (! $actor->hasPermission(self::PERMISSION_RECOMMEND)) {
            throw ValidationException::withMessages([
                'recommended_technicians' => 'Anda tidak memiliki hak akses untuk merekomendasikan teknisi.',
            ]);
        }

        if ($ids === []) {
            throw ValidationException::withMessages([
                'recommended_technicians' => 'Pilih minimal satu teknisi untuk rekomendasi.',
            ]);
        }

        if (blank($date)) {
            throw ValidationException::withMessages([
                'recommended_task_date' => 'Tanggal usulan wajib diisi bila merekomendasikan teknisi.',
            ]);
        }

        $parsedDate = Carbon::parse($date)->startOfDay();
        if ($parsedDate->lt(now()->startOfDay())) {
            throw ValidationException::withMessages([
                'recommended_task_date' => 'Tanggal usulan tidak boleh sebelum hari ini.',
            ]);
        }

        $this->assertEligibleTechnicians($ids, 'recommended_technicians');

        return ['technician_ids' => $ids, 'task_date' => $parsedDate->toDateString()];
    }

    /**
     * Tempel rekomendasi ke FopTask yang baru lahir dari escalateToFop().
     * Dipanggil di dalam transaksi escalateToFop().
     *
     * @param  array{technician_ids: list<int>, task_date: string}  $recommendation
     */
    public function attach(FopTask $fopTask, array $recommendation, User $actor): void
    {
        $fopTask->forceFill([
            'recommendation_status' => TechnicianRecommendationStatus::MENUNGGU,
            'recommended_technician_ids' => $recommendation['technician_ids'],
            'recommended_task_date' => $recommendation['task_date'],
            'recommended_by' => $actor->id,
            'recommended_at' => now(),
        ])->save();

        AuditLog::log($fopTask, 'recommend_technician', null, [
            'recommended_technician_ids' => $recommendation['technician_ids'],
            'recommended_task_date' => $recommendation['task_date'],
        ]);
    }

    /**
     * Setujui → FopTask Terjadwal untuk teknisi usulan pada $taskDate
     * (default usulan NOC, boleh dikoreksi FOP).
     *
     * @return list<mixed> konflik tim harian (sama dengan assign manual)
     *
     * @throws ValidationException
     */
    public function approve(FopTask $fopTask, User $actor, string $taskDate): array
    {
        $parsedDate = Carbon::parse($taskDate)->startOfDay();
        if ($parsedDate->lt(now()->startOfDay())) {
            throw ValidationException::withMessages([
                'task_date' => 'Tanggal jadwal tidak boleh sebelum hari ini.',
            ]);
        }

        $fopTask = DB::transaction(function () use ($fopTask, $actor, $parsedDate) {
            // Kunci baris: dua FOP menyetujui bersamaan → yang kedua melihat
            // status sudah bukan MENUNGGU dan ditolak di assertReviewable().
            $fopTask = FopTask::whereKey($fopTask->id)->lockForUpdate()->firstOrFail();
            $this->assertReviewable($fopTask);

            $technicianIds = array_map('intval', $fopTask->recommended_technician_ids ?? []);
            $this->assertEligibleTechnicians($technicianIds, 'recommendation');

            $oldValues = $fopTask->toArray();

            // Status rekomendasi diset DULU sebelum FopTask keluar dari Draft,
            // supaya FopTaskObserver::updating() tidak mengira ini assign manual
            // dan menutupnya sebagai "ditolak".
            $fopTask->forceFill([
                'recommendation_status' => TechnicianRecommendationStatus::DISETUJUI,
                'recommendation_reviewed_by' => $actor->id,
                'recommendation_reviewed_at' => now(),
                'task_date' => $parsedDate,
            ])->save();

            app(FopTaskAssignmentService::class)->syncTechnicians(
                $fopTask,
                $technicianIds,
                [],
                TaskStatus::DRAFT->value,
                $actor,
            );

            AuditLog::log($fopTask, 'approve_recommendation', $oldValues, $fopTask->fresh()->toArray());

            return $fopTask;
        });

        $teamResult = app(FopTaskTeamService::class)->rebuildTeamsForDate(Carbon::parse($fopTask->task_date));
        $conflicts = count($fopTask->recommended_technician_ids ?? []) > 1 ? $teamResult['conflicts'] : [];

        FopTaskUpdated::dispatch($fopTask->fresh());

        $this->notifyRecommender($fopTask, $actor,
            'Rekomendasi Teknisi Disetujui: '.$fopTask->task_number,
            "{$actor->name} menyetujui rekomendasi teknisi Anda. Dijadwalkan ".Carbon::parse($fopTask->task_date)->translatedFormat('d M Y').'.',
            NotificationType::SUCCESS,
        );

        return $conflicts;
    }

    /**
     * Tolak → FopTask tetap Draft tanpa teknisi; FOP assign lewat alur biasa.
     *
     * @throws ValidationException
     */
    public function reject(FopTask $fopTask, User $actor, string $reason): void
    {
        $fopTask = DB::transaction(function () use ($fopTask, $actor, $reason) {
            $fopTask = FopTask::whereKey($fopTask->id)->lockForUpdate()->firstOrFail();
            $this->assertReviewable($fopTask);

            $fopTask->forceFill([
                'recommendation_status' => TechnicianRecommendationStatus::DITOLAK,
                'recommendation_reviewed_by' => $actor->id,
                'recommendation_reviewed_at' => now(),
                'recommendation_reject_reason' => $reason,
            ])->save();

            AuditLog::log($fopTask, 'reject_recommendation', null, ['recommendation_reject_reason' => $reason]);

            return $fopTask;
        });

        FopTaskUpdated::dispatch($fopTask->fresh());

        $this->notifyRecommender($fopTask, $actor,
            'Rekomendasi Teknisi Ditolak: '.$fopTask->task_number,
            "{$actor->name} menolak rekomendasi teknisi Anda. Alasan: {$reason}",
            NotificationType::WARNING,
        );
    }

    /**
     * Teknisi aktif + beban task aktifnya pada $date — dipakai picker NOC dan
     * halaman tinjau FOP. Kriteria teknisi sama dengan
     * FopTaskController::techniciansAvailability() (User::technicians() aktif).
     *
     * @return Collection<int, array{id: int, name: string, task_count: int, task_numbers: list<string>}>
     */
    public function technicianWorkload(string $date, ?int $excludeFopTaskId = null): Collection
    {
        $technicians = User::technicians()->where('status', 'active')->orderBy('name')->get(['users.id', 'users.name']);

        // applyUserScope(): nomor task cabang lain tidak boleh bocor ke picker
        // (sama dengan techniciansAvailability()).
        $tasks = FopTask::with('technicians:id')
            ->applyUserScope()
            ->whereDate('task_date', Carbon::parse($date)->toDateString())
            ->whereNotIn('status', [TaskStatus::SELESAI->value, TaskStatus::DIBATALKAN->value])
            ->when($excludeFopTaskId, fn ($q) => $q->whereKeyNot($excludeFopTaskId))
            ->get(['id', 'task_number']);

        $byTechnician = [];
        foreach ($tasks as $task) {
            foreach ($task->technicians as $technician) {
                $byTechnician[$technician->id][] = $task->task_number;
            }
        }

        return $technicians->map(fn (User $technician) => [
            'id' => $technician->id,
            'name' => $technician->name,
            'task_count' => count($byTechnician[$technician->id] ?? []),
            'task_numbers' => $byTechnician[$technician->id] ?? [],
        ])->values();
    }

    /**
     * @throws ValidationException
     */
    private function assertReviewable(FopTask $fopTask): void
    {
        if (! $fopTask->hasPendingRecommendation()) {
            throw ValidationException::withMessages([
                'recommendation' => 'Rekomendasi ini sudah ditinjau atau tidak ada lagi.',
            ]);
        }

        if ($fopTask->status !== TaskStatus::DRAFT || $fopTask->task_id || $fopTask->technicians()->exists()) {
            throw ValidationException::withMessages([
                'recommendation' => 'Task FOP sudah tidak Draft / sudah punya teknisi — rekomendasi tidak bisa ditinjau lagi.',
            ]);
        }
    }

    /**
     * @param  list<int>  $ids
     *
     * @throws ValidationException
     */
    private function assertEligibleTechnicians(array $ids, string $errorKey): void
    {
        $eligible = User::technicians()->where('status', 'active')->whereIn('users.id', $ids)->pluck('users.id')->all();
        $invalid = array_values(array_diff($ids, array_map('intval', $eligible)));

        if ($invalid !== []) {
            $names = User::whereIn('id', $invalid)->pluck('name')->implode(', ');

            throw ValidationException::withMessages([
                $errorKey => 'Teknisi tidak valid atau sudah tidak aktif: '.($names !== '' ? $names : 'tidak ditemukan').'.',
            ]);
        }
    }

    private function notifyRecommender(FopTask $fopTask, User $actor, string $title, string $message, NotificationType $type): void
    {
        $recommender = $fopTask->recommender;
        if (! $recommender || $recommender->id === $actor->id) {
            return;
        }

        $recommender->notify(new AppNotification(
            title: $title,
            message: $message,
            actionUrl: route('fop-tasks.recommendation.show', $fopTask, false),
            type: $type,
        ));
    }
}
