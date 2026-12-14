<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Events\TaskCompleted;
use App\Events\TaskScheduled;
use App\Events\TaskStarted;
use App\Jobs\SendTaskNotificationJob;
use App\Models\AuditLog;
use App\Models\CustomerInstallation;
use App\Models\CustomerSurvey;
use App\Models\FopTask;
use App\Models\Task;
use App\Models\TaskMemberRelease;
use App\Models\TaskTeam;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Notifications\AppPushNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TaskService
{
    // ─── Pembuatan Task ──────────────────────────────────────────

    /**
     * Buat task baru beserta tim.
     *
     * @param  array  $data  Validated data dari TaskRequest
     * @param  User  $actor  User yang membuat task (FOP)
     */
    public function create(array $data, User $actor, ?FopTask $sourceFopTask = null): Task
    {
        $task = DB::transaction(function () use ($data, $actor, $sourceFopTask) {
            $taskType = TaskType::from($data['task_type']);

            $memberIds = $data['team_member_ids'] ?? [];
            $scheduledAt = $data['scheduled_at'] ?? null;
            $status = (! empty($memberIds) && ! empty($scheduledAt))
                ? TaskStatus::TERJADWAL->value
                : TaskStatus::PENDING->value;

            $task = Task::create([
                'task_number' => app(NumberSequenceService::class)->taskNumber(),
                'customer_id' => $data['customer_id'] ?? null,
                'pop_id' => $data['pop_id'],
                'task_type' => $taskType->value,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'status' => $status,
                'scheduled_at' => $scheduledAt,
                'fop_id' => $actor->id,
                'sla_minutes' => $taskType->slaMinutes(),
                'conflict_override' => (bool) ($data['conflict_override'] ?? false),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            // Simpan tim teknisi (1–3 orang)
            foreach ($memberIds as $index => $userId) {
                TaskTeam::create([
                    'task_id' => $task->id,
                    'user_id' => $userId,
                    'role_in_task' => $index === 0 ? 'lead' : 'teknisi',
                ]);
            }

            if (in_array($taskType, [TaskType::OREQ, TaskType::INFR], true)) {
                if ($sourceFopTask !== null) {
                    $sourceFopTask->update(['task_id' => $task->id]);
                } else {
                    app(FopTaskProvisioningService::class)->ensureForTask($task);
                }
            }

            // Pencatatan pembuatan TIDAK ditulis di sini. Model Task memakai trait
            // RecordsAuditLogs (event Eloquent `created`) yang sudah menulisnya —
            // dari SEMUA jalur masuk, bukan cuma service ini. Dulu keduanya jalan
            // bersamaan dan tiap task lahir dengan dua baris audit berisi hal yang
            // sama persis (`create` module "Task Management" + `created` module
            // "Task"), yang kemudian tampil dobel di Riwayat Perubahan Status.

            $this->syncToCustomerActivity($task);

            return $task->refresh();
        });

        // Broadcast SETELAH transaction commit — TaskScheduled dipicu Reverb hampir
        // instan, dan listener frontend langsung fetch() partial task lewat request
        // HTTP baru (koneksi DB terpisah). Kalau broadcast masih di dalam transaction
        // yang belum commit, request itu gak akan pernah nemu row-nya (404 diam-diam,
        // fetchCard() cuma console.warn) — kartu gak pernah muncul tanpa reload manual.
        if (! empty($data['team_member_ids'])) {
            $this->notifyTeam($task, 'Task baru dijadwalkan untuk Anda', 'created');
        }

        return $task;
    }

    /**
     * Task eksekusi untuk FopTask yang baru pertama kali dijadwalkan.
     *
     * Survey/PSB: CustomerWorkflowService (dan registrasi) sudah membuat Task
     * `pending` tanpa tim begitu pelanggan masuk antrean — Task itu yang
     * DIPAKAI, bukan dibuatkan kembaran. Dulu FopTaskController selalu
     * `create()`, jadi tiap survey/pemasangan meninggalkan satu Task yatim
     * `pending` tanpa teknisi selamanya (bug 2026-09-29, Testing 7: TASK-17 &
     * TASK-20). Kategori lain (MTN/C-REQ/…) tidak punya Task antrean → create biasa.
     *
     * @param  array  $data  Bentuk sama dengan `create()`
     */
    public function createForFopTask(FopTask $fopTask, array $data, User $actor): Task
    {
        $queuedTask = $this->findQueuedTaskFor($fopTask);

        if (! $queuedTask) {
            return $this->create($data, $actor, $fopTask);
        }

        $task = DB::transaction(function () use ($queuedTask, $data, $actor) {
            $memberIds = $data['team_member_ids'] ?? [];
            $scheduledAt = $data['scheduled_at'] ?? null;
            $status = (! empty($memberIds) && ! empty($scheduledAt))
                ? TaskStatus::TERJADWAL->value
                : TaskStatus::PENDING->value;

            // Kolom yang di-set sama persis dengan `create()` — Task antrean
            // lahir tanpa fop_id & sla_minutes (bukan lewat service ini), dan
            // tanpa sla_minutes SLA pengerjaannya tidak pernah terhitung.
            $queuedTask->update([
                'pop_id' => $data['pop_id'],
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'status' => $status,
                'scheduled_at' => $scheduledAt,
                'fop_id' => $actor->id,
                'sla_minutes' => $queuedTask->task_type->slaMinutes(),
                'conflict_override' => (bool) ($data['conflict_override'] ?? false),
                'updated_by' => $actor->id,
            ]);

            $queuedTask->teamMembers()->delete();
            foreach ($memberIds as $index => $userId) {
                TaskTeam::create([
                    'task_id' => $queuedTask->id,
                    'user_id' => $userId,
                    'role_in_task' => $index === 0 ? 'lead' : 'teknisi',
                ]);
            }

            $this->syncToCustomerActivity($queuedTask);

            return $queuedTask->refresh();
        });

        // Bagi teknisi ini tetap penugasan BARU — pesannya sama dengan create().
        if (! empty($data['team_member_ids'])) {
            $this->notifyTeam($task, 'Task baru dijadwalkan untuk Anda', 'created');
        }

        return $task;
    }

    /**
     * Task antrean Survey/PSB milik pelanggan FopTask ini yang belum dipegang
     * FopTask mana pun. Cuma `pending` tanpa tim — Task yang sudah pernah
     * dijadwalkan/dikerjakan punya riwayatnya sendiri dan tidak diambil alih.
     */
    private function findQueuedTaskFor(FopTask $fopTask): ?Task
    {
        if (! $fopTask->customer_id
            || ! in_array($fopTask->category, [TaskType::SURVEY, TaskType::PEMASANGAN], true)
        ) {
            return null;
        }

        return Task::where('customer_id', $fopTask->customer_id)
            ->where('task_type', $fopTask->category->value)
            ->where('status', TaskStatus::PENDING->value)
            ->whereDoesntHave('teamMembers')
            ->whereNotIn('id', FopTask::whereNotNull('task_id')->select('task_id'))
            ->latest('id')
            ->lockForUpdate()
            ->first();
    }

    /**
     * Update jadwal dan/atau tim task (guard: task.edit + task.schedule).
     *
     * $notify=false dipakai caller yang meng-update BANYAK task sekaligus
     * dalam satu aksi (mis. FopTaskController::assignToTeam() ngebersihin
     * teknisi dari task lain yang bentrok jadwal) — kalau tetap true,
     * teknisi yang kena notifyTeam()/notifyDroppedMembers() bakal dapet
     * satu notif+toast TERPISAH per task yang diubah, numpuk jadi banjir
     * notifikasi buat SATU aksi admin. Caller begini wajib kirim notif
     * gabungannya sendiri setelah loop-nya selesai.
     *
     * Broadcast realtime `TaskScheduled` TETAP dikirim walau $notify=false
     * (review ADHOC-297 #6) — itu bukan notifikasi, tapi sinyal ke Tasks Saya
     * untuk mencopot/menyegarkan kartu (tanpa toast). Dulu ikut tertahan ⇒
     * kartu task yang sudah dilepas tetap tampil di HP teknisi sampai reload,
     * dan diketuk berujung 403.
     */
    public function update(Task $task, array $data, User $actor, bool $notify = true): Task
    {
        $rescheduled = false;
        $teamChanged = false;
        $droppedIds = [];
        $addedIds = [];

        $task = DB::transaction(function () use ($task, $data, $actor, &$rescheduled, &$teamChanged, &$droppedIds, &$addedIds) {
            $rescheduled = isset($data['scheduled_at'])
                && $task->scheduled_at?->ne(Carbon::parse($data['scheduled_at']));

            // Ambil roster lama SEBELUM disync ulang — dipakai buat deteksi
            // teknisi yang di-drop, yang gak akan pernah ke-notify lewat
            // notifyTeam() karena method itu iterasi tim BARU.
            $oldMemberIds = $task->teamMembers()->pluck('user_id')->all();

            $task->update(array_merge($data, ['updated_by' => $actor->id]));

            // Update tim jika dikirim
            if (isset($data['team_member_ids'])) {
                $newMemberIds = $data['team_member_ids'];
                $droppedIds = array_values(array_diff($oldMemberIds, $newMemberIds));
                $addedIds = array_values(array_diff($newMemberIds, $oldMemberIds));
                $teamChanged = count($droppedIds) > 0 || count($addedIds) > 0;

                $task->teamMembers()->delete();
                foreach ($newMemberIds as $index => $userId) {
                    TaskTeam::create([
                        'task_id' => $task->id,
                        'user_id' => $userId,
                        'role_in_task' => $index === 0 ? 'lead' : 'teknisi',
                    ]);
                }
            }

            // Idem `create()`: trait RecordsAuditLogs sudah menulis `update` berisi
            // KOLOM YANG BENAR-BENAR BERUBAH (lebih presisi dari snapshot penuh yang
            // dulu ditulis di sini), jadi tidak ditulis dua kali. Log manual di
            // service ini disisakan hanya untuk peristiwa yang tidak bisa
            // disimpulkan dari perubahan kolom: completed, cancelled, reassigned.

            $this->syncToFopTask($task);
            $this->syncToCustomerActivity($task);

            return $task->refresh();
        });

        // Broadcast SETELAH transaction commit — lihat komentar sama di create().
        // Kalau masih di dalam closure, listener frontend bisa fetch partial
        // sebelum row ke-commit dan kartu gak pernah muncul tanpa reload.
        if ($rescheduled) {
            $this->notifyTeam($task, "Jadwal task diubah ke {$task->scheduled_at->format('d M Y H:i')}", 'rescheduled', $notify);
        } elseif ($teamChanged) {
            $this->notifyTeam($task, 'Tim task Anda diperbarui.', 'team_changed', $notify);
        }

        if (! empty($droppedIds)) {
            $this->notifyDroppedMembers($task, $droppedIds, $notify);
        }

        // Teknisi yang BARU masuk tim task yang sudah ada — buat dia ini
        // penugasan baru, jadi ikut dapat push "Jadwal Baru" seperti task
        // yang baru dibuat (review ADHOC-297 #10).
        if ($notify && ! empty($addedIds)) {
            DB::afterCommit(fn () => $this->pushNewAssignment($task, $addedIds));
        }

        return $task;
    }

    // ─── Transisi Status ─────────────────────────────────────────

    /**
     * Teknisi mulai mengerjakan task.
     *
     * `$attendance` diisi cuma oleh jalur absen QR (QrAttendanceService) —
     * jejak lokasi ditulis di transisi yang SAMA, bukan update terpisah, supaya
     * task tidak pernah tercatat "in_progress" tanpa jejak asal-mulainya.
     *
     * @param  array{started_via?: string, started_latitude?: float|null, started_longitude?: float|null, started_accuracy_meters?: int|null, started_distance_meters?: int|null}  $attendance
     */
    public function start(Task $task, User $actor, array $attendance = []): Task
    {
        abort_unless(
            $task->status === TaskStatus::TERJADWAL,
            422,
            'Task hanya bisa dimulai dari status Terjadwal.'
        );

        abort_unless(
            $task->scheduled_at && ! $task->scheduled_at->startOfDay()->isFuture(),
            422,
            'Task hanya bisa dimulai pada atau setelah hari yang dijadwalkan.'
        );

        $memberIds = $task->teamMembers()->pluck('user_id')->toArray();
        if (! in_array($actor->id, $memberIds)) {
            $memberIds[] = $actor->id;
        }

        $activeTask = Task::where('id', '!=', $task->id)
            ->where('status', TaskStatus::IN_PROGRESS->value)
            ->whereHas('teamMembers', fn ($q) => $q->whereIn('user_id', $memberIds))
            ->first();

        if ($activeTask !== null) {
            abort(
                422,
                "Tidak dapat memulai task karena teknisi dalam tim sedang mengerjakan task lain [{$activeTask->task_number}]. Selesaikan atau tandai Lapor Nanti task sebelumnya terlebih dahulu."
            );
        }

        $previousStatus = $task->status->value;

        $task->update([
            'status' => TaskStatus::IN_PROGRESS->value,
            'started_at' => now(),
            // Sesi kerja baru (mis. task yang dijadwal ulang setelah Pending)
            // — waktu selesai sesi lama gak boleh kebawa jadi acuan SLA.
            'work_finished_at' => null,
            'updated_by' => $actor->id,
            ...$attendance,
        ]);

        // "Mulai Task" dikasih NAMA, sejajar completed/cancelled/reassigned.
        // Sebelumnya aksi ini cuma meninggalkan baris generik dari trait
        // (`update` berisi status+started_at), jadi di Riwayat Perubahan Status
        // ia tampil sebagai "Update" — peristiwa paling sering dilakukan teknisi
        // justru yang paling tidak terbaca. Dengan nama ini, TaskAuditTimeline
        // otomatis menyembunyikan kembaran generiknya.
        AuditLog::log(
            $task,
            'started',
            ['status' => $previousStatus],
            ['status' => TaskStatus::IN_PROGRESS->value, 'started_at' => $task->started_at?->toDateTimeString()]
        );

        $task = $task->refresh();
        broadcast(new TaskStarted($task));

        return $task;
    }

    /**
     * Teknisi menandai task selesai.
     */
    public function complete(Task $task, User $actor): Task
    {
        abort_unless(
            $task->status->acceptsReport(),
            422,
            'Task hanya bisa diselesaikan dari status Sedang Dikerjakan atau Lapor Nanti.'
        );

        abort_unless(
            $task->canComplete(),
            422,
            'Syarat penyelesaian task belum terpenuhi.'
        );

        // Task Ambil Modem (DEAC) TIDAK boleh selesai tanpa laporan DEAC
        // (ADHOC-86). Sebelumnya endpoint POST /tasks/{task}/complete
        // (TaskStatusController) bisa menutup DEAC tanpa satu pun catatan
        // alat — `device_retrieved_at` terisi tanpa bukti apa pun. Dicek
        // SEBELUM update status supaya gagalnya tidak meninggalkan task
        // setengah selesai.
        abort_if(
            $task->task_type === TaskType::AMBIL_MODEM && ! $task->deviceRetrieval()->exists(),
            422,
            'Isi laporan pengambilan alat dulu sebelum menyelesaikan task Ambil Modem.'
        );

        // Dicatat sebelum update — asalnya bisa Sedang Dikerjakan atau Lapor
        // Nanti, riwayat audit harus jujur soal mana.
        $fromStatus = $task->status->value;

        $task->update([
            'status' => TaskStatus::SELESAI->value,
            'fop_review_status' => 'pending',
            // Lapor Nanti: kerja lapangan sudah berhenti saat deferReport()
            // (work_finished_at terisi) — dipertahankan. Dilaporkan langsung:
            // kerja berhenti sekarang juga.
            'work_finished_at' => $fromStatus === TaskStatus::LAPOR_NANTI->value ? $task->work_finished_at : now(),
            'completed_at' => now(),
            'completed_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        $task = $task->refresh();

        // Task Ambil Modem (DEAC) selesai → alat ditandai diambil HANYA kalau
        // teknisi melaporkan hasil "diambil" (minimal satu SN, dijamin
        // DeviceRetrievalController::store()). "Tidak ditemukan"/"ditolak"
        // selesai tanpa mengisi `device_retrieved_at` — badge "Sudah Diambil"
        // di List Putus Langganan tidak boleh berbohong ketika alat masih di
        // pelanggan, dan tombol "Ambil Alat" muncul lagi untuk dicoba ulang.
        //
        // Gerak inventori (SN → RETURNED, transit ke gudang) sudah terjadi di
        // form laporan lewat InventoryReassignService::pickupSerialFromCustomer(),
        // bukan di sini: butuh SN yang teknisi input, bukan tebakan "semua SN
        // INSTALLED milik pelanggan" seperti sebelum ADHOC-86 (yang mengabaikan
        // modem legacy dan tidak pernah memverifikasi apa yang benar-benar dibawa).
        if ($task->task_type === TaskType::AMBIL_MODEM && $task->customer_id && $task->deviceRetrieval?->outcome->isRetrieved()) {
            $device = $task->customer?->customerDevice;
            if ($device && ! $device->device_retrieved_at) {
                $device->update(['device_retrieved_at' => $task->completed_at]);
            }
        }

        broadcast(new TaskCompleted($task));

        // Notify FOP users in the same Region
        $fopUsers = User::whereHas('role', fn ($q) => $q->where('code', 'fop'))
            ->where(function ($query) use ($task) {
                $query->whereHas('roleScopes', fn ($q) => $q->where('scope_type', ScopeType::ALL_POP->value))
                    ->orWhereHas('roleScopes', fn ($q) => $q->whereIn('scope_type', [ScopeType::SELECTED_POP->value, ScopeType::POP_TREE->value])
                        ->whereHas('targets', fn ($t) => $t->where('pop_id', $task->pop_id))
                    );
            })
            ->get();

        foreach ($fopUsers as $fop) {
            /** @var User $fop */
            $fop->notify(new AppNotification(
                title: 'Laporan Task Selesai: '.$task->task_number,
                message: "Teknisi {$actor->name} telah menyelesaikan task dan mengunggah laporan. Butuh review Anda.",
                actionUrl: route('tasks.show', $task->id, false),
                type: NotificationType::INFO
            ));
        }

        AuditLog::log($task, 'completed', ['status' => $fromStatus], ['status' => TaskStatus::SELESAI->value]);

        return $task;
    }

    /**
     * Teknisi menunda pengisian laporan — "Lapor Nanti".
     *
     * Kerja lapangan SUDAH beres, laporannya menyusul. BUKAN Pending: tim
     * tetap nempel, task gak balik ke antrian FOP, dan cuma teknisi yang
     * bisa melanjutkan (kirim laporan). Pending/reschedule punya jalurnya
     * sendiri (`TaskController::reschedule()` / `releaseTeamAndSetPending()`).
     */
    public function deferReport(Task $task, User $actor, string $reason): Task
    {
        abort_unless(
            $task->status === TaskStatus::IN_PROGRESS,
            422,
            'Lapor Nanti hanya bisa dari task yang sedang dikerjakan.'
        );

        DB::transaction(function () use ($task, $reason, $actor) {
            // Nama aksi `report_deferred` dipertahankan (bukan diganti
            // `lapor_nanti`) supaya baris audit lama & baru tampil dengan label
            // yang sama di TaskAuditTimeline.
            AuditLog::log(
                $task,
                'report_deferred',
                ['status' => $task->status->value],
                ['status' => TaskStatus::LAPOR_NANTI->value, 'pending_reason' => $reason]
            );

            $task->update([
                'status' => TaskStatus::LAPOR_NANTI->value,
                // Kerja lapangan berhenti di titik ini — acuan SLA & durasi
                // kerja (Task::slaReferenceTime()), bukan waktu laporan masuk.
                'work_finished_at' => now(),
                'pending_reason' => $reason,
                'updated_by' => $actor->id,
            ]);

            // Stop the timer on CustomerSurvey or CustomerInstallation if task type is survey or pemasangan
            if ($task->customer_id) {
                if ($task->task_type === TaskType::SURVEY) {
                    $survey = CustomerSurvey::where('customer_id', $task->customer_id)
                        ->latest()
                        ->first();
                    if ($survey && $survey->started_at && ! $survey->completed_at) {
                        $completedAt = now();
                        $survey->completed_at = $completedAt;
                        $survey->duration_minutes = $survey->started_at->diffInMinutes($completedAt);
                        $survey->end_date = $completedAt->toDateString();
                        $survey->end_time = $completedAt->toTimeString();
                        $survey->save();
                    }
                } elseif ($task->task_type === TaskType::PEMASANGAN) {
                    $installation = CustomerInstallation::where('customer_id', $task->customer_id)
                        ->latest()
                        ->first();
                    if ($installation && $installation->started_at && ! $installation->completed_at) {
                        $completedAt = now();
                        $installation->completed_at = $completedAt;
                        $installation->end_time = $completedAt->toTimeString();
                        $installation->finished_date = $completedAt->toDateString();
                        $installation->save();
                    }
                }
            }
        });

        return $task->refresh();
    }

    /**
     * FOP membatalkan task.
     */
    public function cancel(Task $task, User $actor, string $reason): Task
    {
        abort_unless(
            ! in_array($task->status, [TaskStatus::SELESAI, TaskStatus::DIBATALKAN]),
            422,
            'Task yang sudah selesai atau dibatalkan tidak bisa dibatalkan lagi.'
        );

        $task->update([
            'status' => TaskStatus::DIBATALKAN->value,
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
            'updated_by' => $actor->id,
        ]);

        AuditLog::log($task, 'cancelled', ['status' => $task->getOriginal('status')], ['status' => TaskStatus::DIBATALKAN->value, 'cancel_reason' => $reason]);

        // Teknisi harus tau begitu task-nya dibatalkan dari atas — baik yang lagi
        // in_progress maupun yang masih terjadwal belum mulai, gak cukup cuma
        // keliatan diam-diam ilang dari /tasks-saya (sebelumnya cuma di-notify
        // kalau in_progress, task terjadwal yang dibatalkan jadi kartu basi).
        $this->notifyTeam($task, "Task dibatalkan: {$reason}", 'cancelled');

        return $task->refresh();
    }

    /**
     * Sinkron status Task eksekusi jadi Pending sebagai efek ikutan dari FOP
     * mengubah status FopTask ke Pending lewat papan /fop-tasks
     * (`FopTaskController::update()`) — BUKAN dari tombol "Isi Laporan/Pending"
     * teknisi (itu jalurnya `deferReport()`, status Lapor Nanti).
     *
     * Beda dari `deferReport()`: dipicu FOP (bukan teknisi anggota tim), bisa
     * dari status Terjadwal ATAU In Progress (bukan cuma In Progress), dan
     * TIDAK melepas tim — mirror pola cascade status-only yang dipakai
     * `cancel()` di lokasi yang sama. Tanpa sinkron ini, Task tetap
     * Terjadwal/Sedang Dikerjakan walau FopTask-nya sudah Pending, dan guard
     * "teknisi lagi sibuk" di `start()` keliru nolak task LAIN yang mau
     * dimulai teknisi yang sama karena masih nemu task ini seolah IN_PROGRESS.
     */
    public function syncPendingFromFopTask(Task $task, User $actor, string $reason): Task
    {
        // Lapor Nanti terkunci ke teknisi — FopTaskController::update() sudah
        // nolak duluan, ini cuma jaring kedua kalau ada pemanggil lain.
        if (in_array($task->status, [TaskStatus::SELESAI, TaskStatus::DIBATALKAN, TaskStatus::PENDING], true)
            || $task->status->isLockedFromFop()
        ) {
            return $task;
        }

        $task->update([
            'status' => TaskStatus::PENDING->value,
            'pending_reason' => $reason,
            'updated_by' => $actor->id,
        ]);

        AuditLog::log($task, 'pending', ['status' => $task->getOriginal('status')], ['status' => TaskStatus::PENDING->value, 'pending_reason' => $reason]);

        $this->notifyTeam($task, "Task ditangguhkan (pending) oleh FOP: {$reason}", 'pending');

        return $task->refresh();
    }

    /**
     * Lepas tim + set Task jadi Pending + rebuild jadwal — SATU-SATUNYA
     * implementasi perilaku "pending" di sistem (2026-07-15). Dipakai
     * `TaskController::reschedule()` (teknisi), `TaskController::pending()`
     * (FOP), dan command `tasks:auto-pending-overdue` (sistem, tanpa login).
     * Dulu controller punya salinan private sendiri — dua implementasi yang
     * harus dirawat paralel (guard Lapor Nanti sempat ditambal di dua
     * tempat); sekarang controller cukup memanggil method ini.
     *
     * $actorId null berarti aksi sistem — `updated_by`/`AuditLog.user_id`
     * kosong menandakan bukan keputusan manusia, bukan bug.
     *
     * $notifyTeam false dipakai pemanggil yang mengirim notifikasinya
     * sendiri (FOP `pending()` pakai pesan "ditangguhkan oleh FOP") atau
     * memang tidak pernah menotifikasi (teknisi `reschedule()`).
     */
    public function releaseTeamAndSetPending(Task $task, string $reason, string $auditAction, ?int $actorId = null, bool $notifyTeam = true): Task
    {
        abort_if(
            $task->status->isLockedFromFop(),
            422,
            'Task Lapor Nanti terkunci — menunggu teknisi mengirim laporan.'
        );

        // Notif dikirim SEBELUM tim dilepas — delete pivot bikin query tim
        // sesudahnya kosong.
        $members = $notifyTeam ? $task->teamMembers()->with('user')->get() : collect();
        $url = route('tasks.show', $task->id, false);

        foreach ($members as $member) {
            if ($member->user) {
                $member->user->notify(new AppNotification(
                    title: 'Task Di-pending: '.$task->task_number,
                    message: $reason,
                    actionUrl: $url,
                    type: NotificationType::WARNING
                ));
            }
        }

        DB::transaction(function () use ($task, $reason, $auditAction, $actorId) {
            $oldValues = $task->toArray();

            $task->update([
                'status' => TaskStatus::PENDING->value,
                'pending_reason' => $reason,
                'updated_by' => $actorId,
            ]);

            // Jejak tim yang dilepas DICATAT sebelum pivot dihapus (ADHOC-298).
            // Tanpa ini task yang di-pending lenyap dari sisi teknisi — tidak
            // di Tasks Saya, tidak di Riwayat — seolah kunjungannya tak pernah
            // ada. Ditulis di sini (bukan di controller) supaya ketiga jalur
            // Pending (teknisi, FOP, review FOP) tercatat sama.
            $releasedAt = now();
            foreach ($task->teamMembers()->get() as $member) {
                TaskMemberRelease::create([
                    'task_id' => $task->id,
                    'user_id' => $member->user_id,
                    'role_in_task' => $member->role_in_task,
                    'reason' => $reason,
                    'source' => $auditAction,
                    'released_by' => $actorId,
                    'released_at' => $releasedAt,
                ]);
            }

            $task->teamMembers()->delete();

            AuditLog::log($task, $auditAction, $oldValues, $task->fresh()->toArray());

            $fopTask = FopTask::where('task_id', $task->id)->first();

            if ($fopTask) {
                $fopOldValues = $fopTask->toArray();

                $fopTask->technicians()->detach();
                $fopTask->update([
                    'status' => TaskStatus::PENDING->value,
                    'pending_reason' => $reason,
                    'team_id' => null,
                ]);
                $fopTask->manual_override_at = null;
                $fopTask->save();

                AuditLog::log($fopTask, $auditAction, $fopOldValues, $fopTask->fresh()->toArray());

                if ($fopTask->task_date) {
                    app(FopTaskTeamService::class)->rebuildTeamsForDate(Carbon::parse($fopTask->task_date));
                }
            }
        });

        return $task->refresh();
    }

    // ─── Validasi Konflik ────────────────────────────────────────

    /**
     * Reassign a technician.
     */
    public function reassignTeam(Task $task, int $oldUserId, int $newUserId, int $reassignerId, ?string $newScheduledAt = null): void
    {
        if (! in_array($task->status, [TaskStatus::TERJADWAL, TaskStatus::IN_PROGRESS], true)) {
            throw new \Exception('Hanya task terjadwal atau in progress yang bisa di-reassign.');
        }

        $scheduleChanged = false;
        $targetScheduledAt = $task->scheduled_at?->toIso8601String() ?? $task->scheduled_at;

        if ($newScheduledAt) {
            $parsedNewTime = Carbon::parse($newScheduledAt);
            if (! $task->scheduled_at || ! $parsedNewTime->eq($task->scheduled_at)) {
                $scheduleChanged = true;
                $targetScheduledAt = $parsedNewTime->toDateTimeString();
            }
        }

        // Check if old user is in the team — cek duluan sebelum conflict-detection
        // biar gak buang query conflict kalau oldUserId emang bukan member.
        $hasMember = $task->teamMembers()->where('user_id', $oldUserId)->exists();
        if (! $hasMember) {
            throw new \Exception('Teknisi lama tidak ditemukan dalam tim task ini.');
        }

        // Determine user IDs to check for conflicts
        $otherUserIds = $task->teamMembers()->where('user_id', '!=', $oldUserId)->pluck('user_id')->toArray();
        if ($scheduleChanged) {
            $userIdsToCheck = array_merge($otherUserIds, [$newUserId]);
        } else {
            $userIdsToCheck = [$newUserId];
        }

        // Check if tech is available (conflict check)
        $conflicts = $this->detectConflicts($userIdsToCheck, $targetScheduledAt, $task->task_type->scheduleMinutes(), $task->id);
        if (count($conflicts) > 0) {
            $conflict = collect($conflicts)->first();
            $taskNum = $conflict?->task?->task_number ?? 'Task';
            $sched = $conflict?->task?->scheduled_at ?? $targetScheduledAt;
            throw new \Exception("Teknisi memiliki jadwal yang bentrok: {$taskNum} pada {$sched}.");
        }

        // Update the team member ID + task, dibungkus transaction sendiri biar
        // service ini self-contained gak gantung transaction dari caller.
        DB::transaction(function () use ($task, $oldUserId, $newUserId, $reassignerId, $scheduleChanged, $targetScheduledAt) {
            $task->teamMembers()->where('user_id', $oldUserId)->update(['user_id' => $newUserId]);

            if ($scheduleChanged) {
                $task->update([
                    'scheduled_at' => $targetScheduledAt,
                    'updated_by' => $reassignerId,
                ]);
            } else {
                $task->update([
                    'updated_by' => $reassignerId,
                ]);
            }
        });

        // Log the change — batch-load all relevant users to avoid N+1
        $allUserIds = array_unique(array_filter(array_merge([$reassignerId, $oldUserId, $newUserId], $otherUserIds)));
        $usersById = User::whereIn('id', $allUserIds)->get()->keyBy('id');
        $reassigner = $usersById->get($reassignerId);
        $oldUser = $usersById->get($oldUserId);
        $newUser = $usersById->get($newUserId);

        AuditLog::log(
            $task,
            'reassigned',
            [
                'user_id' => $oldUserId,
                'name' => $oldUser?->name,
                'scheduled_at' => $task->getOriginal('scheduled_at')?->toDateTimeString(),
            ],
            [
                'user_id' => $newUserId,
                'name' => $newUser?->name,
                'scheduled_at' => $task->scheduled_at?->toDateTimeString(),
            ]
        );

        // Notify new tech
        if ($newUser) {
            $url = route('tasks.show', $task->id, false);
            $msg = "Anda telah ditugaskan menggantikan {$oldUser?->name} untuk task ini.";
            if ($scheduleChanged) {
                $msg .= ' Jadwal diubah ke '.Carbon::parse($targetScheduledAt)->format('d M Y H:i');
            }
            $newUser->notify(new AppNotification(
                title: 'Task Baru Di-assign: '.$task->task_number,
                message: $msg,
                actionUrl: $url,
                type: NotificationType::INFO
            ));

            // Teknisi pengganti = penugasan baru buat dia (review ADHOC-297 #10).
            $this->pushNewAssignment($task, [$newUser->id]);
        }

        // Notify old tech
        if ($oldUser) {
            $url = route('tasks.show', $task->id, false);
            $oldUser->notify(new AppNotification(
                title: 'Task Di-unassign: '.$task->task_number,
                message: 'Tugas ini telah dialihkan ke teknisi lain.',
                actionUrl: $url,
                type: NotificationType::ERROR
            ));
        }

        // Notify remaining team members if schedule changed
        if ($scheduleChanged && count($otherUserIds) > 0) {
            $formattedTime = Carbon::parse($targetScheduledAt)->format('d M Y H:i');
            $url = route('tasks.show', $task->id, false);
            foreach ($otherUserIds as $otherId) {
                $otherUser = $usersById->get($otherId);
                if ($otherUser) {
                    $otherUser->notify(new AppNotification(
                        title: 'Jadwal Task Diperbarui: '.$task->task_number,
                        message: "Jadwal task diubah ke {$formattedTime}.",
                        actionUrl: $url,
                        type: NotificationType::INFO
                    ));
                }
            }
        }

        // Broadcast Event to notify techs/frontend about schedule/team change
        broadcast(new TaskScheduled($task, $scheduleChanged ? 'rescheduled' : 'created'));

        $this->syncToFopTask($task);
    }

    /**
     * Deteksi apakah ada teknisi dalam daftar yang konflik jadwal pada waktu tersebut.
     *
     * @param  array<int>  $userIds
     * @param  string  $scheduledAt  ISO datetime
     * @param  int|null  $excludeTaskId  Abaikan task ini (saat edit)
     * @return Collection User IDs yang konflik
     */
    public function detectConflicts(
        array $userIds,
        string $scheduledAt,
        int $durationMinutes = 120,
        ?int $excludeTaskId = null
    ): Collection {
        $start = Carbon::parse($scheduledAt);
        $end = $start->copy()->addMinutes($durationMinutes);

        $conflictingTeams = TaskTeam::with(['user', 'task'])
            ->whereIn('user_id', $userIds)
            ->whereHas('task', function ($q) use ($start, $end, $excludeTaskId) {
                // Slot task lain dihitung dari durasi jadwal per tipe, BUKAN
                // kolom sla_minutes (itu sudah berisi kelonggaran SLA).
                // Nilainya konstanta enum, aman ditanam di SQL.
                $duration = 'CASE task_type '.collect(TaskType::cases())
                    ->map(fn (TaskType $t) => "WHEN '{$t->value}' THEN {$t->scheduleMinutes()}")
                    ->implode(' ').' ELSE 120 END';

                $q->whereIn('status', [TaskStatus::TERJADWAL->value, TaskStatus::IN_PROGRESS->value])
                    ->where('scheduled_at', '<', $end->toDateTimeString());

                if (DB::connection()->getDriverName() === 'sqlite') {
                    $q->whereRaw("datetime(scheduled_at, '+' || ({$duration}) || ' minutes') > ?", [$start->toDateTimeString()]);
                } else {
                    $q->whereRaw("DATE_ADD(scheduled_at, INTERVAL ({$duration}) MINUTE) > ?", [$start->toDateTimeString()]);
                }

                if ($excludeTaskId) {
                    $q->where('id', '!=', $excludeTaskId);
                }
            })
            ->get();

        return $conflictingTeams;
    }

    /**
     * Validasi batas task aktif per tim per hari (dihilangkan batas hariannya).
     */
    public function teamCanAddTask(array $userIds, string $date): bool
    {
        return true;
    }

    // ─── Helper ──────────────────────────────────────────────────

    /**
     * $withNotification=false ⇒ cuma broadcast realtime (kartu Tasks Saya),
     * tanpa AppNotification/Telegram/push — dipakai update(notify: false).
     */
    private function notifyTeam(Task $task, string $message, string $eventType = 'created', bool $withNotification = true): void
    {
        // afterCommit(), bukan langsung — caller di controller (mis. FopTaskController::
        // store()/update()/assignToTeam()) sering manggil method ini dari DALAM
        // transaction milik MEREKA sendiri (nested/savepoint). broadcast(TaskScheduled)
        // yang lolos sebelum COMMIT terluar bikin race: Reverb push ke frontend nyaris
        // instan, listener langsung fetch() partial task via request HTTP baru (koneksi
        // DB lain) yang belum bisa lihat row-nya — kartu gak pernah muncul tanpa reload
        // manual. afterCommit() aman dipanggil di luar transaction juga (jalan langsung).
        DB::afterCommit(function () use ($task, $message, $eventType, $withNotification) {
            $members = $withNotification ? $task->teamMembers()->with('user')->get() : collect();
            $url = route('tasks.show', $task->id, false);

            foreach ($members as $member) {
                if ($member->user) {
                    // Send in-app notification + broadcast
                    $member->user->notify(new AppNotification(
                        title: 'Update Task: '.$task->task_number,
                        message: $message,
                        actionUrl: $url,
                        type: $eventType === 'cancelled' || $eventType === 'rejected' ? NotificationType::ERROR : NotificationType::INFO
                    ));

                    // Optional: keep Telegram if already setup
                    SendTaskNotificationJob::dispatch($task->id, $member->user_id, $message);

                    // Push device (ADHOC-288 Tahap 6, event disetujui #2
                    // "New Task Assignment Survey/PSB/Ticket") — cuma task
                    // BARU dijadwalkan (bukan reschedule/cancel/pending/dll)
                    // dan cuma 3 tipe yang disetujui; C-REQ/O-REQ/INFR
                    // REQ/DEAC sengaja TIDAK push.
                    if ($eventType === 'created') {
                        $this->pushNewAssignment($task, [$member->user_id]);
                    }
                }
            }

            broadcast(new TaskScheduled($task, $eventType));
        });
    }

    /**
     * Push device "Jadwal Baru" (ADHOC-288 Tahap 6, event disetujui #2 "New
     * Task Assignment Survey/PSB/Ticket") ke teknisi yang BARU ditugaskan —
     * task baru, masuk tim task yang sudah ada, atau menggantikan teknisi lain.
     * Cuma 3 tipe yang disetujui; C-REQ/O-REQ/INFR REQ/DEAC sengaja TIDAK push.
     * Reschedule/cancel/pending juga tidak lewat sini.
     *
     * @param  list<int>  $userIds
     */
    private function pushNewAssignment(Task $task, array $userIds): void
    {
        if (! in_array($task->task_type, [TaskType::SURVEY, TaskType::PEMASANGAN, TaskType::MAINTENANCE], true)) {
            return;
        }

        $url = route('tasks.show', $task->id, false);

        foreach (User::whereIn('id', $userIds)->get() as $user) {
            $user->notify(new AppPushNotification(
                'Jadwal Baru: '.$task->task_number,
                'Anda ditugaskan ke task baru. Ketuk buat lihat lokasi & jadwal.',
                $url
            ));
        }
    }

    /**
     * Broadcast 'removed' ke teknisi yang baru saja di-drop dari tim task.
     * Gak bisa lewat notifyTeam() biasa — method itu iterasi $task->teamMembers
     * (tim BARU), sedangkan dropped user udah gak ada di situ begitu dipanggil.
     * TaskScheduled::broadcastOn() jadi butuh target user id eksplisit di sini.
     *
     * @param  array<int>  $droppedUserIds
     */
    private function notifyDroppedMembers(Task $task, array $droppedUserIds, bool $withNotification = true): void
    {
        // Sama alasan afterCommit() seperti notifyTeam() di atas.
        DB::afterCommit(function () use ($task, $droppedUserIds, $withNotification) {
            $users = $withNotification ? User::whereIn('id', $droppedUserIds)->get() : collect();
            $url = route('tasks.show', $task->id, false);

            foreach ($users as $user) {
                $user->notify(new AppNotification(
                    title: 'Task Dilepas: '.$task->task_number,
                    message: 'Anda tidak lagi ditugaskan pada task ini.',
                    actionUrl: $url,
                    type: NotificationType::INFO
                ));
            }

            broadcast(new TaskScheduled($task, 'removed', $droppedUserIds));
        });
    }

    /**
     * Synchronize Task changes (technicians and schedule) to corresponding FopTask.
     */
    private function syncToFopTask(Task $task): void
    {
        $fopTask = FopTask::where('task_id', $task->id)->first();
        if (! $fopTask) {
            return;
        }

        $oldTaskDate = $fopTask->task_date ? $fopTask->task_date->copy() : null;
        $newTaskDate = $task->scheduled_at;

        // Sync technicians
        $technicianIds = $task->teamMembers()->pluck('user_id')->toArray();
        $fopTask->technicians()->sync($technicianIds);

        // Sync task_date
        if ($newTaskDate) {
            $fopTask->task_date = $newTaskDate;
        }
        $fopTask->save();

        // Rebuild teams for old and new dates if scheduled date changed
        $fopTeamService = app(FopTaskTeamService::class);
        if ($oldTaskDate && $newTaskDate && ! $oldTaskDate->isSameDay($newTaskDate)) {
            $fopTeamService->rebuildTeamsForDate($oldTaskDate);
        }
        if ($fopTask->task_date) {
            $fopTeamService->rebuildTeamsForDate($fopTask->task_date);
        }
    }

    /**
     * Synchronize Task changes (technicians, dates, fop) to corresponding CustomerInstallation or CustomerSurvey.
     */
    private function syncToCustomerActivity(Task $task): void
    {
        if (! $task->customer_id) {
            return;
        }

        $teamMembers = $task->teamMembers()->orderBy('id')->get();
        $leadUserId = $teamMembers->first()?->user_id;
        $otherMembers = $teamMembers->slice(1)->values();

        if ($task->task_type === TaskType::PEMASANGAN) {
            $installation = CustomerInstallation::where('customer_id', $task->customer_id)->latest()->first();
            if ($installation) {
                $updateData = [];
                if (! $installation->technician_id && $leadUserId) {
                    $updateData['technician_id'] = $leadUserId;
                }
                if (! $installation->technician_2_id && $otherMembers->isNotEmpty()) {
                    $updateData['technician_2_id'] = $otherMembers[0]->user_id;
                }
                if (! $installation->technician_3_id && $otherMembers->count() > 1) {
                    $updateData['technician_3_id'] = $otherMembers[1]->user_id;
                }
                if (! $installation->fop_id) {
                    $updateData['fop_id'] = $task->fop_id ?? $task->created_by;
                }
                if (! $installation->scheduled_date && $task->scheduled_at) {
                    $updateData['scheduled_date'] = $task->scheduled_at->toDateString();
                    $updateData['scheduled_time'] = $task->scheduled_at->toTimeString();
                }
                if (! $installation->assigned_at) {
                    $updateData['assigned_at'] = $task->created_at ?? now();
                }

                if (! empty($updateData)) {
                    $installation->update($updateData);
                }
            }
        } elseif ($task->task_type === TaskType::SURVEY) {
            $survey = CustomerSurvey::where('customer_id', $task->customer_id)->latest()->first();
            if ($survey) {
                $updateData = [];
                if (! $survey->technician_id && $leadUserId) {
                    $updateData['technician_id'] = $leadUserId;
                }
                if (! $survey->surveyor_2_id && $otherMembers->isNotEmpty()) {
                    $updateData['surveyor_2_id'] = $otherMembers[0]->user_id;
                }
                if (! $survey->surveyor_3_id && $otherMembers->count() > 1) {
                    $updateData['surveyor_3_id'] = $otherMembers[1]->user_id;
                }
                if (! $survey->fop_id) {
                    $updateData['fop_id'] = $task->fop_id ?? $task->created_by;
                }
                if (! $survey->assigned_at) {
                    $updateData['assigned_at'] = $task->created_at ?? now();
                }

                if (! empty($updateData)) {
                    $survey->update($updateData);
                }
            }
        }
    }
}
