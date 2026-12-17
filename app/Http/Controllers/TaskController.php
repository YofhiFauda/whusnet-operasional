<?php

namespace App\Http\Controllers;

use App\Enums\NotificationType;
use App\Enums\RollStatus;
use App\Enums\SerialStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\WorkflowTransition;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FopTask;
use App\Models\InventoryRoll;
use App\Models\InventorySerial;
use App\Models\Pop;
use App\Models\Task;
use App\Models\TaskMemberRelease;
use App\Models\TechnicianCustody;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\CustomerWorkflowService;
use App\Services\EffectiveAccessService;
use App\Services\TaskService;
use App\Services\TaskWorkTrailExporter;
use App\Services\TaskWorkTrailService;
use App\Support\PhoneSearch;
use App\Support\ReasonValidationRule;
use App\Support\TaskAuditTimeline;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TaskController extends Controller
{
    public function __construct(private readonly TaskService $taskService) {}

    /**
     * Dashboard Teknisi — hanya task di mana user terdaftar sebagai anggota.
     * Guard: task.view.own
     */
    public function indexOwn(Request $request): View
    {
        $this->authorize('viewOwn', Task::class);

        $user = auth()->user();
        $today = Carbon::today();
        $startOfToday = $today->copy()->startOfDay();
        $endOfToday = $today->copy()->endOfDay();

        // village/district/city untuk `clean_address` yang dirender per kartu
        // (tasks/own.blade.php:133 & partials/own-card.blade.php:61).
        $tasks = Task::with([
            'customer.village', 'customer.district', 'customer.city', 'customer.customerAddress', 'pop', 'fop', 'teamMembers', 'fopTask',
            // Batch (mis. ODP LOS) — badge "N Pelanggan" di kartu Task Saya,
            // lihat partials/own-card.blade.php.
            'fopTask.ticket.batchMembers', 'fopTask.ticket.issueCategory',
        ])
            ->whereHas('teamMembers', fn ($q) => $q->where('user_id', $user->id))
            ->where('status', '!=', TaskStatus::DIBATALKAN->value)
            // scheduled_at bertipe timestamp, jadi perbandingan tanggal ditulis
            // sebagai rentang eksplisit. whereDate() membungkusnya jadi
            // DATE(scheduled_at) sehingga index tanggal tidak pernah terpakai.
            ->where(function ($q) use ($startOfToday, $endOfToday) {
                $q->whereBetween('scheduled_at', [$startOfToday, $endOfToday])
                    ->orWhereIn('status', [TaskStatus::IN_PROGRESS->value, TaskStatus::LAPOR_NANTI->value, TaskStatus::PENDING->value])
                  // Overdue: terjadwal tapi scheduled_at udah lewat hari ini — jangan sampe ilang dari list
                    ->orWhere(function ($q2) use ($startOfToday) {
                        $q2->where('status', TaskStatus::TERJADWAL->value)
                            ->where('scheduled_at', '<', $startOfToday);
                    });
            })
            ->get()
            ->sort(function (Task $a, Task $b) {
                // 1. Group weight: In Progress (1) > Lapor Nanti (2) > Terjadwal/Other (3)
                $weightA = match (true) {
                    $a->status === TaskStatus::IN_PROGRESS => 1,
                    $a->status === TaskStatus::LAPOR_NANTI => 2,
                    default => 3,
                };
                $weightB = match (true) {
                    $b->status === TaskStatus::IN_PROGRESS => 1,
                    $b->status === TaskStatus::LAPOR_NANTI => 2,
                    default => 3,
                };

                if ($weightA !== $weightB) {
                    return $weightA <=> $weightB;
                }

                // 2. Priority: Urgent (1) > High (2) > Medium (3) > Low (4) > null (5)
                $priorityA = $a->fopTask?->priority?->sortOrder() ?? 5;
                $priorityB = $b->fopTask?->priority?->sortOrder() ?? 5;

                if ($priorityA !== $priorityB) {
                    return $priorityA <=> $priorityB;
                }

                // 3. SLA / Scheduled at ASC (earlier scheduled_at comes first)
                $timeA = $a->scheduled_at?->timestamp ?? 0;
                $timeB = $b->scheduled_at?->timestamp ?? 0;

                if ($timeA !== $timeB) {
                    return $timeA <=> $timeB;
                }

                return $a->id <=> $b->id;
            })
            ->values();

        $upcomingTasks = Task::with(['customer.customerAddress', 'pop', 'fopTask'])
            ->whereHas('teamMembers', fn ($q) => $q->where('user_id', $user->id))
            ->where('scheduled_at', '>', $endOfToday)
            ->whereIn('status', [TaskStatus::TERJADWAL->value])
            ->whereNotIn('id', $tasks->pluck('id'))
            ->get()
            ->sort(function (Task $a, Task $b) {
                $priorityA = $a->fopTask?->priority?->sortOrder() ?? 5;
                $priorityB = $b->fopTask?->priority?->sortOrder() ?? 5;

                if ($priorityA !== $priorityB) {
                    return $priorityA <=> $priorityB;
                }

                $timeA = $a->scheduled_at?->timestamp ?? 0;
                $timeB = $b->scheduled_at?->timestamp ?? 0;

                if ($timeA !== $timeB) {
                    return $timeA <=> $timeB;
                }

                return $a->id <=> $b->id;
            })
            ->take(5)
            ->values();

        // "Stok Saya" (ADHOC-54, rancangan-ui.md §2.5) — SENGAJA embedded di
        // sini, BUKAN halaman/permission terpisah: teknisi cuma boleh liat
        // punya SENDIRI, discope `technician_id = auth()->id()` langsung di
        // query, gak ada gerbang permission `warehouse_custody.view_own` yang
        // dilewatin (keputusan eksplisit, lihat WarehouseFeatureSeeder).
        $myCustodies = TechnicianCustody::query()
            ->where('technician_id', $user->id)
            ->active()
            ->with('item')
            ->orderBy('issued_at')
            ->get();

        $mySerials = InventorySerial::query()
            ->where('current_technician_id', $user->id)
            ->status(SerialStatus::ISSUED)
            ->with('item')
            ->get();

        // Roll kabel (tracking_type ROLL) — entitas KETIGA selain custody
        // qty & SN, dulu kelewat di sini (bug 2026-11-20, laporan user): roll
        // yang lagi dipegang teknisi tidak pernah masuk "Stok Saya". ISSUED =
        // baru diambil utuh, IN_USE = sudah mulai dipotong tapi belum habis —
        // keduanya sama-sama "masih di tangan teknisi" (lihat RollStatus).
        $myRolls = InventoryRoll::query()
            ->where('current_technician_id', $user->id)
            ->whereIn('status', [RollStatus::ISSUED->value, RollStatus::IN_USE->value])
            ->active()
            ->with('item')
            ->get();

        return view('tasks.own', compact('tasks', 'upcomingTasks', 'myCustodies', 'mySerials', 'myRolls'));
    }

    /**
     * Partial HTML satu task card — digunakan oleh Echo listener di Teknisi Dashboard.
     * Fetch GET /tasks-saya/partial/{task} → inject card ke DOM tanpa page reload.
     * Guard: task.view.own + teknisi harus terdaftar sebagai member task.
     */
    public function cardPartial(Task $task): View
    {
        $this->authorize('viewOwn', Task::class);

        // Pastikan teknisi yang request memang member dari task ini
        $isMember = $task->teamMembers()
            ->where('user_id', auth()->id())
            ->exists();

        abort_if(! $isMember, 403, 'Anda bukan anggota task ini.');

        $task->load(['customer.customerAddress', 'pop', 'teamMembers']);

        return view('tasks.partials.own-card', compact('task'));
    }

    /**
     * Riwayat Task Saya — arsip lintas waktu milik teknisi login: task yang
     * dia SELESAIKAN + tiap kali dia DILEPAS dari task karena Pending.
     * Beda dari indexOwn(): itu papan kerja hari ini (difilter tanggal +
     * status aktif).
     *
     * Entri Pending dari `task_member_releases`, bukan dari status task:
     * Pending menghapus `task_teams`, jadi task-nya sendiri sudah tak punya
     * jejak ke teknisi ini — dan sesudah dijadwal ulang/selesai statusnya pun
     * berubah. Satu task bisa muncul >1 kali (Pending lalu Selesai) karena
     * Riwayat = jejak kunjungan, bukan cerminan status terkini (ADHOC-298).
     * Guard: task.view.own
     */
    public function historyOwn(Request $request): View
    {
        $this->authorize('viewOwn', Task::class);

        $userId = auth()->id();

        $selesai = DB::table('tasks')
            ->join('task_teams', 'task_teams.task_id', '=', 'tasks.id')
            ->where('task_teams.user_id', $userId)
            ->where('tasks.status', TaskStatus::SELESAI->value)
            ->selectRaw("tasks.id as task_id, 'selesai' as kind, tasks.completed_at as occurred_at, NULL as release_id");

        $pending = DB::table('task_member_releases')
            ->where('user_id', $userId)
            ->selectRaw("task_id, 'pending' as kind, released_at as occurred_at, id as release_id");

        $entries = DB::query()
            ->fromSub($selesai->unionAll($pending), 'riwayat')
            ->orderByDesc('occurred_at')
            ->orderByDesc('release_id')
            ->paginate(15)
            ->withQueryString();

        $tasks = Task::with(['customer.village', 'customer.district', 'customer.city', 'customer.customerAddress', 'pop'])
            ->whereIn('id', $entries->pluck('task_id')->unique())
            ->get()
            ->keyBy('id');

        $releases = TaskMemberRelease::with('releasedBy')
            ->whereIn('id', $entries->pluck('release_id')->filter())
            ->get()
            ->keyBy('id');

        $entries->through(fn (object $row) => (object) [
            'kind' => $row->kind,
            'task' => $tasks->get($row->task_id),
            'release' => $row->release_id ? $releases->get($row->release_id) : null,
            'occurred_at' => $row->occurred_at ? Carbon::parse($row->occurred_at) : null,
        ]);

        return view('tasks.own-history', compact('entries'));
    }

    /**
     * Partial status badge buat live-refresh tanpa reload (dengar event
     * TaskStarted/TaskCompleted di tasks/show.blade.php, channel fop.{pop_id}
     * sudah ada). Query ulang dari DB ($task->fresh()), bukan percaya payload
     * event — status bisa berubah lagi antara event terkirim & fetch ini jalan.
     */
    public function statusPanel(Task $task): View
    {
        $this->authorize('view', $task);

        return view('tasks.partials._status-panel', ['task' => $task->fresh()]);
    }

    /**
     * Detail task.
     */
    public function show(Task $task): View
    {
        $this->authorize('view', $task);

        $task->load([
            'customer.village',
            'customer.district',
            'customer.city',
            'customer.customerAddress',
            'customer.customerService.internetPackage',
            'customer.latestSurvey',
            'customer.customerDevice',
            'customer.customerTechnicalDetail',
            'pop',
            'fop',
            'teamMembers.user',
            'completedBy',
            'auditLogs.user',
            'maintenanceReport',
            'creqDetail',
            // fopTask.notes (pointer/catatan FOP) & fopTask.ticket->catatan_teknis
            // (asesmen NOC) SENGAJA gak pernah digabung ke task->description
            // (lihat FopTaskController::store()/update() & TicketService::
            // assignTechnicians()) — ditampilkan di sini di box terpisah sendiri
            // biar teknisi tetap bisa baca, bukan hilang gara-gara dipisah.
            'fopTask.ticket',
            // Pelanggan terdampak (tiket batch, mis. ODP LOS) — teknisi WAJIB
            // lihat daftar ini di Task-nya sendiri, satu FopTask/Task cuma
            // dibuat SEKALI buat semua pelanggan terdampak (lihat
            // Ticket::isBatch()/batchMembers(), CLAUDE.md § Sinkronisasi
            // Ticket ↔ FopTask ↔ Task).
            'fopTask.ticket.batchMembers',
            'fopTask.ticket.issueCategory',
        ]);

        $recentMaintenanceTasks = collect();
        if ($task->customer_id) {
            $recentMaintenanceTasks = Task::where('customer_id', $task->customer_id)
                ->where('id', '!=', $task->id)
                ->where('task_type', TaskType::MAINTENANCE->value)
                ->latest('scheduled_at')
                ->take(3)
                ->get();
        }

        // Riwayat Perubahan Status disaring dulu — audit_logs punya dua lapis
        // pencatat (trait model + log bisnis bernama), jadi kalau dirender apa
        // adanya satu klik user tampil dua baris. Lihat App\Support\TaskAuditTimeline.
        $statusTimeline = TaskAuditTimeline::for($task);

        // ADHOC-336: Jejak Pekerjaan — penyusun yang sama dengan Riwayat Task
        // FOP (dulu partial infra-action-review: 6 jenis tindakan, lokasi node saja).
        $workTrail = app(TaskWorkTrailService::class)->build(null, $task);
        $canSeeTrailTimeline = $this->canSeeWorkTrailTimeline($task);

        return view('tasks.show', compact('task', 'recentMaintenanceTasks', 'statusTimeline', 'workTrail', 'canSeeTrailTimeline'));
    }

    /**
     * PDF Jejak Pekerjaan (ADHOC-336 K7). Berisi timeline audit, jadi
     * aturannya sama dengan timeline di Detail Task.
     */
    public function workTrailPdf(Task $task)
    {
        $this->authorize('view', $task);
        abort_unless($this->canSeeWorkTrailTimeline($task), 403);

        return app(TaskWorkTrailExporter::class)->download(null, $task);
    }

    /** Sama dengan penjaga blok riwayat lama di tasks/show.blade.php. */
    private function canSeeWorkTrailTimeline(Task $task): bool
    {
        $user = auth()->user();

        return $user->hasRole(['owner', 'admin', 'fop']) || $task->isMember($user->id);
    }

    /**
     * Form edit task.
     * Guard: task.edit
     */
    public function edit(Task $task): View
    {
        $this->authorize('edit', $task);

        $user = auth()->user();
        $pops = Pop::forUser($user)->where('status', 'active')->orderBy('name')->get();
        $teknisiList = $this->getTeknisiForUser($user);
        $types = TaskType::manualOptions();

        $task->load(['customer', 'teamMembers.user']);

        return view('tasks.edit', compact('task', 'pops', 'teknisiList', 'types'));
    }

    /**
     * Update task.
     * Guard: task.edit + (task.schedule jika jadwal berubah)
     */
    public function update(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('edit', $task);

        // Tipe auto-only (Survey/Pemasangan/Ambil Modem) tetap dikirim balik oleh
        // form lewat hidden input (lihat tasks/edit.blade.php) meski dropdown-nya
        // disabled — kunci validasi harus honor nilai existing itu, sama pola-nya
        // dengan FopTaskController::update().
        $lockedExistingType = $task->task_type->value;
        $typeAllowedValues = in_array($lockedExistingType, TaskType::autoOnlyValues(), true)
            ? array_unique(array_merge(TaskType::manualValues(), [$lockedExistingType]))
            : TaskType::manualValues();

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'task_type' => 'sometimes|required|in:'.implode(',', $typeAllowedValues),
            'scheduled_at' => 'sometimes|required|date',
            'team_member_ids' => 'sometimes|array|min:1',
            'team_member_ids.*' => 'exists:users,id',
            'conflict_override' => 'nullable|boolean',
        ]);

        // Jika tipe task berubah, perlu izin editType
        if (isset($validated['task_type']) && $validated['task_type'] !== $task->task_type->value) {
            $this->authorize('editType', $task);
        } else {
            unset($validated['task_type']);
        }

        // Jika jadwal berubah, perlu izin schedule
        if (isset($validated['scheduled_at'])) {
            $this->authorize('schedule', $task);

            $memberIds = $validated['team_member_ids'] ?? $task->teamMembers()->pluck('user_id')->toArray();
            $conflicts = $this->taskService->detectConflicts(
                $memberIds,
                $validated['scheduled_at'],
                $task->task_type->scheduleMinutes(),
                $task->id
            );

            if ($conflicts->isNotEmpty() && ! ($validated['conflict_override'] ?? false)) {
                $messages = $conflicts->map(function ($team) {
                    $endStr = Carbon::parse($team->task->scheduled_at)->addMinutes($team->task->task_type->scheduleMinutes())->format('H:i');

                    return "• {$team->user->name}: Task \"{$team->task->task_number} {$team->task->task_type->label()}\" jam {$team->task->scheduled_at->format('H:i')}-{$endStr}";
                })->implode('<br>');

                return back()->withInput()->withErrors([
                    'conflict' => 'Konflik jadwal terdeteksi:<br>'.$messages.'<br><br>Tick "Override konflik" jika ingin lanjut.',
                ])->with('conflict_user_ids', $conflicts->pluck('user_id')->unique()->toArray());
            }

            if ($conflicts->isNotEmpty() && ($validated['conflict_override'] ?? false)) {
                $this->authorize('conflictOverride', Task::class);
            }
        }

        $this->taskService->update($task, $validated, auth()->user());

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Task berhasil diperbarui.');
    }

    /**
     * Cancel task.
     * Guard: task.cancel
     */
    public function cancel(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('cancel', $task);

        $validated = $request->validate([
            // Task.cancel_reason varchar(255) — max harus samain kapasitas kolom.
            'cancel_reason' => ReasonValidationRule::required(255),
        ]);

        $this->taskService->cancel($task, auth()->user(), $validated['cancel_reason']);

        return redirect()
            ->route('fop.dashboard')
            ->with('success', "Task [{$task->task_number}] berhasil dibatalkan.");
    }

    /**
     * Teknisi: Pending top-level — lepas assignment teknisi, balik task ke
     * antrian Task FOP untuk dijadwalkan ulang. BEDA dari
     * `TaskStatusController::reportLater()` (Lapor Nanti, assignment tetap).
     * SAMA PERSIS perilakunya dengan `pending()` FOP di bawah — "Pending"
     * cuma 1 logic di sistem ini, siapapun yang trigger (lihat
     * `TaskService::releaseTeamAndSetPending()` dan docs/project_status_label_unifikasi.md).
     * Guard: task.status.reschedule — hanya anggota tim, status terjadwal/in_progress.
     */
    public function reschedule(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('statusReschedule', $task);

        $validated = $request->validate([
            // Task.pending_reason varchar(255) — max harus samain kapasitas kolom.
            'pending_reason' => ReasonValidationRule::required(255),
        ]);

        $this->taskService->releaseTeamAndSetPending($task, $validated['pending_reason'], 'reschedule', auth()->id(), notifyTeam: false);

        return redirect()
            ->route('tasks.own')
            ->with('success', "Task [{$task->task_number}] di-reschedule, kembali ke antrian FOP.");
    }

    // ─── API Endpoints ───────────────────────────────────────────

    /**
     * JSON: cari pelanggan by CID/nama untuk autocomplete (dipakai modal /fop-tasks).
     * Guard: task.lookup
     */
    public function searchCustomers(Request $request): JsonResponse
    {
        $this->authorize('lookup', Task::class);

        $q = $request->query('q', '');
        $user = auth()->user();

        $customers = Customer::with(['village', 'pop', 'internetPackage', 'customerDevice'])->applyUserScope($user)
            ->where(function ($query) use ($q) {
                $query->where('full_name', 'like', "%{$q}%")
                    ->orWhere('cid', 'like', "%{$q}%")
                    ->orWhere('customer_code', 'like', "%{$q}%")
                    ->orWhere('primary_phone', 'like', "%{$q}%")
                    ->orWhere('alternative_phone', 'like', "%{$q}%")
                    // HP tersimpan tidak seragam (62…/0…/+62…) — cocokkan inti nomor.
                    ->when(PhoneSearch::core((string) $q), fn ($phoneQuery, string $core) => $phoneQuery
                        ->orWhere('primary_phone', 'like', "%{$core}%")
                        ->orWhere('alternative_phone', 'like', "%{$core}%"));
            })
            ->whereIn('status', [
                'active',
                'siap_billing',
                'registered',
                'waiting_survey',
                'survey_in_progress',
                'surveyed',
                'waiting_acc',
                'waiting_installation',
                'installation_in_progress',
                'installed',
                'verification_admin',
                'revision_installation',
            ])
            ->limit(10)
            ->get();

        // Dua konsumen dengan kebutuhan beda: autocomplete `tugas` lama cuma
        // pakai label/id/pop_id/village_id, sedangkan pencarian pelanggan
        // mode Ticketing (MTN/C-REQ) di modal /fop-tasks butuh field lengkap
        // buat ngisi panel "Data Pelanggan" — lihat
        // TicketController::customerPayload() yang bentuknya persis ini.
        // FOP sengaja gak pegang `tickets.create`, jadi gak bisa lewat
        // `tickets.lookup-customer`; endpoint ini (`task.lookup`) dipakai
        // berdua supaya gak ada jalur ketiga yang mesti disinkronkan manual.
        return response()->json($customers->map(function (Customer $c) {
            $desa = $c->village ? strtoupper($c->village->name) : 'NODESA';
            $cid = $c->display_id ?: ($c->cid ?: $c->customer_code);
            $nama = strtoupper($c->full_name);
            $device = $c->customerDevice;

            return [
                'id' => $c->id,
                'label' => "{$cid}_{$desa}_{$nama}",
                'pop_id' => $c->pop_id,
                'village_id' => $c->village_id,
                'cid' => $cid,
                'nama' => $c->full_name,
                'alamat' => $c->address,
                'no_hp' => $c->primary_phone,
                'pop' => $c->pop?->name,
                'odp' => $c->odp_code ?: $device?->odp,
                'paket' => $c->internetPackage?->name,
                'perangkat' => $device?->serial_number ?: null,
                'koordinat' => ($c->latitude && $c->longitude)
                    ? "{$c->latitude}, {$c->longitude}"
                    : null,
                'maps_url' => ($c->latitude && $c->longitude)
                    ? "https://www.google.com/maps/search/?api=1&query={$c->latitude},{$c->longitude}"
                    : null,
            ];
        }));
    }

    /**
     * JSON: cek konflik jadwal (dipakai form edit task).
     * Guard: task.lookup
     */
    public function checkConflict(Request $request): JsonResponse
    {
        $this->authorize('lookup', Task::class);

        $validated = $request->validate([
            'user_ids' => 'required|array',
            'scheduled_at' => 'required|date',
            'task_type' => 'required',
            'exclude_task_id' => 'nullable|integer',
        ]);

        $slaMinutes = TaskType::tryFrom($validated['task_type'])?->scheduleMinutes() ?? 120;

        $conflictIds = $this->taskService->detectConflicts(
            $validated['user_ids'],
            $validated['scheduled_at'],
            $slaMinutes,
            $validated['exclude_task_id'] ?? null
        );

        $conflictUsers = User::whereIn('id', $conflictIds)->select('id', 'name')->get();

        return response()->json([
            'has_conflict' => ! empty($conflictIds),
            'conflict_users' => $conflictUsers,
        ]);
    }

    // ─── FOP Review Actions ──────────────────────────────────────

    /**
     * FOP: Reject pending task (belum dijadwal)
     */
    public function reject(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('fopReject', $task);

        $validated = $request->validate([
            // Task.reject_reason varchar(1000).
            'reject_reason' => ReasonValidationRule::required(1000),
        ]);

        $task->update([
            'reject_reason' => $validated['reject_reason'],
            'fop_review_status' => 'rejected',
        ]);

        $this->notifyTeamMembers(
            $task,
            'Task Ditolak: '.$task->task_number,
            'Task pending ditolak oleh FOP: '.$validated['reject_reason'],
            NotificationType::ERROR
        );

        return back()->with('success', "Task [{$task->task_number}] ditolak (reject).");
    }

    /**
     * FOP: Pending scheduled/in_progress task — lepas tim + rebuild jadwal,
     * perilaku SAMA PERSIS kayak `reschedule()` teknisi di atas (lihat
     * `TaskService::releaseTeamAndSetPending()`). Notifikasi ke tim dikirim
     * SEBELUM tim dilepas (method itu men-detach pivot-nya, jadi query tim
     * sesudahnya bakal kosong) — makanya service dipanggil dengan notifyTeam: false.
     */
    public function pending(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('fopPending', $task);

        $validated = $request->validate([
            // Task.pending_reason varchar(255) — max harus samain kapasitas kolom.
            'pending_reason' => ReasonValidationRule::required(255),
        ]);

        $this->notifyTeamMembers(
            $task,
            'Task Di-pending: '.$task->task_number,
            'Task ditangguhkan oleh FOP: '.$validated['pending_reason'],
            NotificationType::WARNING
        );

        $this->taskService->releaseTeamAndSetPending($task, $validated['pending_reason'], 'pending', auth()->id(), notifyTeam: false);

        return back()->with('success', "Task [{$task->task_number}] di-pending.");
    }

    public function review(Request $request, Task $task, CustomerWorkflowService $workflowService): RedirectResponse
    {
        $this->authorize('review', $task);

        // Laporan DEAC GAGAL yang sudah masuk Review Penarikan Alat hanya
        // boleh diputuskan di halaman itu. Reject/pending generik di sini
        // mengembalikan task yang SAMA ke teknisi — laporan ditimpa di task
        // itu juga dan percobaannya tidak terhitung (D4/Q6
        // analisa-review-penarikan-deac.md). Tombolnya sudah disembunyikan
        // di tasks/show; ini penjaga server-nya. Laporan gagal lama (tanpa
        // review_status, sebelum fitur ini) tetap lewat jalur lama.
        if ($task->task_type === TaskType::AMBIL_MODEM && $task->deviceRetrieval?->review_status !== null) {
            return back()->with('error', 'Laporan penarikan alat yang gagal diputuskan di halaman Review Penarikan Alat, bukan dari sini.');
        }

        $validated = $request->validate([
            'action' => 'required|in:approve,reject,pending',
            // 'reason' ditulis ke reject_reason (varchar 1000) ATAU pending_reason
            // (varchar 255) tergantung $action — dicap ke yg lebih kecil (255)
            // biar gak pernah overflow kolom manapun tujuannya.
            'reason' => 'required_if:action,reject,pending|nullable|string|max:255',
        ]);

        $action = $validated['action'];
        $reason = $validated['reason'] ?? null;
        $oldValues = $task->toArray();
        $msg = '';

        if ($action === 'approve') {
            // Approve Pemasangan wajib lewat Verifikasi Admin (finalVerify) — jalur itu
            // yang generate CID & Invoice AWAL. Approve dari sini dulu langsung
            // men-transisi customer ke ACTIVE tanpa CID/Invoice, bikin pelanggan
            // "aktif" tapi gak pernah ditagih dan gak punya CID.
            if ($task->task_type === TaskType::PEMASANGAN) {
                return back()->with('error', 'Approve pemasangan wajib dilakukan lewat halaman Verifikasi Admin (generate CID & tagihan awal).');
            }

            // Approve Survey wajib lewat Verifikasi Admin / CS (processToTeam) — jalur
            // itu yang memverifikasi hasil survey dan meneruskannya ke TIM Pemasangan.
            if ($task->task_type === TaskType::SURVEY) {
                return back()->with('error', 'Approve survey wajib dilakukan lewat halaman Verifikasi & Pemasangan oleh Admin/CS.');
            }

            $task->update(['fop_review_status' => 'approved']);
            AuditLog::log($task, 'approved', $oldValues, $task->toArray());
            $this->notifyTeamMembers(
                $task,
                'Laporan Disetujui: '.$task->task_number,
                'Laporan task Anda telah disetujui oleh FOP.',
                NotificationType::SUCCESS
            );
            $msg = 'disetujui';
        } elseif ($action === 'reject') {
            $task->update([
                'status' => TaskStatus::IN_PROGRESS,
                'fop_review_status' => 'rejected',
                'reject_reason' => $reason,
            ]);
            AuditLog::log($task, 'rejected', $oldValues, $task->toArray());

            // DEAC ditolak → task kembali In Progress, jadi "alat sudah diambil"
            // harus ikut dicabut (ADHOC-86, G7). SN yang sudah RETURNED
            // SENGAJA tidak dibalik: modem itu benar-benar ada di tangan
            // teknisi, dan pengiriman ulang laporan idempoten untuk SN yang
            // sama (InventoryReassignService::pickupSerialFromCustomer()).
            // Membalik ledger append-only dari sini justru menambah jejak palsu.
            if ($task->task_type === TaskType::AMBIL_MODEM) {
                $task->customer?->customerDevice?->update(['device_retrieved_at' => null]);
            }

            // Revert customer status
            if ($task->customer) {
                if ($task->task_type === TaskType::SURVEY) {
                    $workflowService->transition($task->customer, WorkflowTransition::SURVEY_IN_PROGRESS, 'Survey Rejected by FOP: '.$reason);
                } elseif ($task->task_type === TaskType::PEMASANGAN) {
                    $workflowService->transition($task->customer, WorkflowTransition::INSTALLATION_IN_PROGRESS, 'Installation Rejected by FOP: '.$reason);
                }
            }
            $this->notifyTeamMembers(
                $task,
                'Laporan Ditolak: '.$task->task_number,
                'Laporan task Anda ditolak oleh FOP: '.$reason,
                NotificationType::ERROR
            );
            $msg = 'ditolak dan dikembalikan ke In Progress';
        } elseif ($action === 'pending') {
            // Review "Pending" = Pending ASLI (keputusan user 2026-09-28):
            // tim dilepas, task balik ke antrian /fop-tasks untuk dijadwal
            // ulang — sama seperti Pending di tempat lain. Dulu cuma ganti
            // status dengan tim tetap nempel: teknisi gak bisa kirim ulang
            // laporan (Pending tidak menerima laporan) dan gak bisa Mulai
            // (start() butuh Terjadwal) — task tertahan. Kalau yang salah
            // cuma laporannya, FOP pakai "Reject" (kembali Sedang Dikerjakan).
            //
            // Survey/Pemasangan: pelanggan dikembalikan ke antrean tahapnya,
            // supaya task yang dijadwal ulang bisa di-"Mulai" lagi (start()
            // survey/pemasangan mensyaratkan waiting_survey/waiting_installation).
            $customerTarget = match ($task->task_type) {
                TaskType::SURVEY => WorkflowTransition::WAITING_SURVEY,
                TaskType::PEMASANGAN => WorkflowTransition::WAITING_INSTALLATION,
                default => null,
            };
            $customerCurrent = $task->customer ? WorkflowTransition::tryFrom((string) $task->customer->status) : null;

            if ($customerTarget && $customerCurrent && $customerCurrent !== $customerTarget && ! $customerCurrent->canTransitionTo($customerTarget)) {
                return back()->with('error', "Task tidak bisa di-pending: status pelanggan \"{$task->customer->status}\" tidak bisa dikembalikan ke antrean {$customerTarget->value}.");
            }

            // Notif dikirim SEBELUM tim dilepas (query tim sesudahnya kosong).
            $this->notifyTeamMembers(
                $task,
                'Task Di-pending: '.$task->task_number,
                'Task di-pending FOP dan kembali ke antrian untuk dijadwal ulang: '.$reason,
                NotificationType::WARNING
            );

            DB::transaction(function () use ($task, $reason, $customerTarget, $customerCurrent, $workflowService) {
                $task->update(['fop_review_status' => 'pending']);
                $this->taskService->releaseTeamAndSetPending($task, $reason, 'pending', auth()->id(), notifyTeam: false);

                // Setelah task Pending — transition() tidak membuat Task
                // survey/pemasangan baru karena task Pending ini masih terbuka.
                if ($customerTarget && $customerCurrent && $customerCurrent !== $customerTarget) {
                    $workflowService->transition($task->customer, $customerTarget, 'FOP Review: di-pending untuk dijadwal ulang — '.$reason);
                }
            });
            $msg = 'di-pending dan kembali ke antrian FOP untuk dijadwal ulang';
        }

        return back()->with('success', "Review FOP selesai. Task [{$task->task_number}] {$msg}.");
    }

    // ─── Private Helpers ─────────────────────────────────────────

    private function initials(string $name): string
    {
        $words = explode(' ', trim($name));

        return strtoupper(
            implode('', array_map(fn ($w) => substr($w, 0, 1), array_slice($words, 0, 2)))
        );
    }

    private function getTeknisiForUser(User $user): Collection
    {
        /** @var EffectiveAccessService $accessService */
        $accessService = app(EffectiveAccessService::class);

        $query = User::with('role')
            ->technicians()
            ->orderBy('name');

        // Pakai hasAllPopAccess(), bukan `! empty($allowedPopIds)`: getAllowedPopIds()
        // mengembalikan array kosong untuk ALL_POP *dan* untuk user yang scope-nya
        // belum di-setup. Menafsirkan kosong = "jangan filter" bikin user tanpa
        // scope malah lihat SEMUA teknisi lintas region di dropdown assign task
        // (lihat CLAUDE.md § Region Scope, docs/plan/analisa-celah-scope-pop.md).
        if (! $accessService->hasAllPopAccess($user)) {
            $allowedPopIds = $accessService->getAllowedPopIds($user);
            $query->whereHas('roleScopes.targets', fn ($q) => $q->whereIn('pop_id', $allowedPopIds));
        }

        return $query->get();
    }

    private function buildTeamStats(Collection $todayTasks): array
    {
        // Kumpulkan semua user unik dari semua task hari ini
        $teamsMap = [];

        foreach ($todayTasks as $task) {
            $members = $task->teamMembers ?? collect();
            // Buat key dari sorted user IDs untuk grouping
            $memberIds = $members->pluck('user_id')->sort()->values()->implode(',');
            if (! $memberIds) {
                continue;
            }

            if (! isset($teamsMap[$memberIds])) {
                $teamsMap[$memberIds] = [
                    'name' => 'Tim '.(count($teamsMap) + 1), // Will be replaced
                    'members' => [],
                    'task_count' => 0,
                    'selesai_count' => 0,
                    'color' => collect(['bg-sky-500', 'bg-green-500', 'bg-amber-500', 'bg-purple-500'])->get(count($teamsMap), 'bg-slate-500'),
                    'extra_count' => 0,
                ];

                $maxShow = 2;
                foreach ($members->take($maxShow) as $member) {
                    $teamsMap[$memberIds]['members'][] = [
                        'name' => $member->user?->name ?? '?',
                        'initials' => $this->initials($member->user?->name ?? '?'),
                    ];
                }
                if ($members->count() > $maxShow) {
                    $teamsMap[$memberIds]['extra_count'] = $members->count() - $maxShow;
                }
            }

            $teamsMap[$memberIds]['task_count']++;
            if ($task->status === TaskStatus::SELESAI) {
                $teamsMap[$memberIds]['selesai_count']++;
            }
        }

        return array_values($teamsMap);
    }

    private function notifyTeamMembers(Task $task, string $title, string $message, NotificationType $type = NotificationType::INFO): void
    {
        $task->loadMissing('teamMembers.user');
        $url = route('tasks.show', $task->id, false);
        foreach ($task->teamMembers as $member) {
            if ($member->user) {
                /** @var User $user */
                $user = $member->user;
                $user->notify(new AppNotification(
                    title: $title,
                    message: $message,
                    actionUrl: $url,
                    type: $type
                ));
            }
        }
    }
}
