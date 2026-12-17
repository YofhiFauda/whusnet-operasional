<?php

namespace App\Http\Controllers;

use App\Enums\InventoryTransactionType;
use App\Enums\MaterialKind;
use App\Enums\SerialStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FopTask;
use App\Models\FopTaskTeam;
use App\Models\InventorySerial;
use App\Models\InventoryTransaction;
use App\Models\Pop;
use App\Models\Task;
use App\Models\TaskMaterial;
use App\Models\TechnicianCustody;
use App\Models\User;
use App\Services\EffectiveAccessService;
use App\Services\FopTaskTeamService;
use App\Services\FopUnifiedDashboardService;
use App\Services\TaskService;
use App\Services\TeknisiWorkloadService;
use App\Services\TicketLoadForecastService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FopDashboardController extends Controller
{
    /**
     * Sejauh mana ke belakang papan menengok untuk tim yang task-nya masih aktif.
     * Bukan tak terhingga: papan FOP alat kerja harian, bukan arsip — tim yang
     * lebih tua dari ini hanya bisa dilihat lewat /fop-tasks.
     */
    private const BOARD_MAX_PAST_DAYS = 30;

    public function __construct(
        private readonly EffectiveAccessService $accessService,
        private readonly TeknisiWorkloadService $teknisiWorkload,
        private readonly FopUnifiedDashboardService $unifiedService
    ) {}

    /**
     * FOP Dashboard utama — stat cards + antrean survey + tabel teknisi.
     * Guard: task.view.all
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAll', Task::class);

        $user = auth()->user();
        $hasAllPopAccess = $this->accessService->hasAllPopAccess($user);
        $allowedPopIds = $this->accessService->getAllowedPopIds($user);
        $today = Carbon::today();
        $startOfToday = $today->copy()->startOfDay();
        $endOfToday = $today->copy()->endOfDay();

        // ── Antrean survey: pelanggan yang belum disurvey ───────────
        // Countdown Survey: (customers.created_at + 1 hari) - sekarang
        // `registered` (Verifikasi Registrasi) tidak dihitung — belum diverifikasi
        // CS, jadi belum masuk antrean survey/Task FOP.
        $surveyQueue = Customer::with(['pop'])
            ->when(! $hasAllPopAccess, fn ($q) => $q->whereIn('pop_id', $allowedPopIds))
            ->whereIn('status', ['calon_pelanggan', 'waiting_survey'])
            ->orderBy('created_at', 'asc') // terlama di atas — paling prioritas
            ->limit(50)
            ->get()
            ->map(function (Customer $c) {
                $deadline = Carbon::parse($c->created_at)->addDay();
                $nowTs = Carbon::now();
                $secondsLeft = $deadline->diffInSeconds($nowTs, false); // negatif = belum lewat
                $totalSeconds = 86400; // 1×24 jam
                // diffInSeconds dengan false: positif = deadline sudah lewat, negatif = belum
                $remainSeconds = -$secondsLeft; // positif = sisa waktu, negatif = terlambat

                return [
                    'id' => $c->id,
                    'name' => $c->full_name,
                    'cid' => $c->display_id ?? $c->customer_code,
                    'pop_name' => $c->pop?->name ?? '—',
                    'registered_at' => $c->created_at->format('d/m/Y H:i'),
                    'deadline_iso' => $deadline->toIso8601String(),
                    'remain_seconds' => $remainSeconds,
                    'total_seconds' => $totalSeconds,
                    'is_late' => $remainSeconds < 0,
                ];
            });

        // ── Stat cards ──────────────────────────────────────────────
        // Cache 30 detik per user+tanggal — hanya angka (count), semuanya
        // skalar dan aman diserialize cache store apa pun. TTL pendek karena
        // papan FOP live (drag&drop, start/complete task langsung ubah angka
        // ini). Query listing di bawah (surveyQueue/teknisiList/activeTeams/
        // activeFopTeams/pops) SENGAJA tidak ikut di-cache — semuanya
        // Eloquent Collection, dan round-trip Collection lewat cache store
        // (file MAUPUN redis) di environment ini korup jadi
        // __PHP_Incomplete_Class (reproduksi independen di luar dashboard
        // ini: Cache::put pada collect([1,2,3]) polos pun korup). Sampai bug
        // itu ditelusuri terpisah, jangan cache Eloquent Collection/Model.
        $stats = $this->computeStats($hasAllPopAccess, $allowedPopIds, $startOfToday, $endOfToday, $user, $today);

        // ── Pemakaian Alat Gudang (ADHOC, 2026-09-10) ───────────────
        // Backend link Gudang↔Task material udah ada sejak ADHOC-54
        // (InventoryService::consumeFromCustody()/installSerial()) — ini
        // cuma nampilinnya di papan FOP biar keluar/terpakai/sisa kelihatan
        // tanpa buka modul Gudang terpisah. Cache 30 detik, pola sama $stats
        // di atas (angka skalar, aman di-cache).
        $gudangCacheKey = sprintf('dashboard:fop:gudang:%d:%s', $user->id, $today->toDateString());

        $gudangStats = Cache::remember(
            $gudangCacheKey,
            30,
            function () use ($hasAllPopAccess, $allowedPopIds, $startOfToday, $endOfToday) {
                return [
                    // Keluar dari gudang ke teknisi hari ini — scope dari gudang asal.
                    'keluar' => (float) InventoryTransaction::where('type', InventoryTransactionType::ISSUE->value)
                        ->whereBetween('created_at', [$startOfToday, $endOfToday])
                        ->when(! $hasAllPopAccess, fn ($q) => $q->whereIn('from_pop_id', $allowedPopIds))
                        ->sum('qty'),
                    // Terpakai (dipasang/dihabiskan) di laporan teknisi hari ini —
                    // gabungan material pasif (TaskMaterial) dan perangkat aktif (InventoryTransaction type INSTALL)
                    'terpakai' => (float) TaskMaterial::where('kind', MaterialKind::TERPAKAI->value)
                        ->whereBetween('task_materials.created_at', [$startOfToday, $endOfToday])
                        ->whereHas('fopTask', fn ($q) => $q->when(
                            ! $hasAllPopAccess,
                            fn ($qq) => $qq->whereIn('pop_id', $allowedPopIds)
                        ))
                        ->sum('qty')
                        + (float) InventoryTransaction::where('type', InventoryTransactionType::INSTALL->value)
                            ->whereBetween('created_at', [$startOfToday, $endOfToday])
                            ->whereHas('fopTask', fn ($q) => $q->when(
                                ! $hasAllPopAccess,
                                fn ($qq) => $qq->whereIn('pop_id', $allowedPopIds)
                            ))
                            ->sum('qty'),
                    // Masih di tangan teknisi (belum dipakai/dikembalikan) —
                    // snapshot posisi sekarang gabungan barang pasif (TechnicianCustody) & serial (InventorySerial ISSUED).
                    'sisa_di_teknisi' => (float) TechnicianCustody::active()
                        ->when(! $hasAllPopAccess, fn ($q) => $q->whereIn('issued_from_pop_id', $allowedPopIds))
                        ->sum('qty_remaining')
                        + (float) InventorySerial::status(SerialStatus::ISSUED)
                            ->when(! $hasAllPopAccess, fn ($q) => $q->whereIn('issued_from_pop_id', $allowedPopIds))
                            ->count(),
                ];
            }
        );

        // ── Teknisi di Region yang sama (static, real-time di T009) ────
        $teknisiList = $this->teknisiWorkload->summarize($hasAllPopAccess, $allowedPopIds, $today);

        // ── Tim Gabungan Aktif Hari Ini ──────────────────────────────
        // village/district/city ikut karena `clean_address` (dipakai di map di bawah)
        // membaca ketiganya — tanpa eager load ini 3 query per task.
        $activeTeams = Task::with(['customer.village', 'customer.district', 'customer.city', 'pop', 'teamMembers.user'])
            ->applyUserScope($user)
            ->whereIn('status', [TaskStatus::TERJADWAL->value, TaskStatus::IN_PROGRESS->value])
            // scheduled_at bertipe timestamp — rentang eksplisit supaya index
            // tanggal bisa dipakai (whereDate() membungkusnya jadi DATE(...)).
            ->whereBetween('scheduled_at', [$startOfToday, $endOfToday])
            ->has('teamMembers', '>', 1)
            ->orderBy('scheduled_at')
            ->get()
            ->map(function ($task) {
                $teamName = 'Tim Gabungan';
                if (preg_match('/^\[(.*?)\]/', $task->title, $matches)) {
                    $teamName = $matches[1];
                }

                return [
                    'task_id' => $task->id,
                    'team_name' => $teamName,
                    'members' => $task->teamMembers->map(fn ($m) => $m->user?->name)->filter()->toArray(),
                    'task_title' => preg_replace('/^\[.*?\]\s*/', '', $task->title),
                    'task_type' => $task->task_type->label(),
                    'address' => $task->customer?->clean_address ?? '—',
                    'status' => $task->status->label(),
                    'status_color' => $task->status->value === TaskStatus::IN_PROGRESS->value ? 'warning' : 'info',
                ];
            });

        // ── Region untuk filter (opsional) ────────────────────────────
        $pops = Pop::forUser($user)->where('status', 'active')->orderBy('name')->get();

        // ── Team FOP Aktif — card per team, list task + footer avatar ────
        //
        // Sebelumnya SELURUH team yang pernah ada dimuat lengkap dengan anak-anaknya
        // lalu difilter di PHP — FopTaskTeamService::rebuildTeamsForDate() membuat
        // team baru tiap tanggal kerja, jadi setelah setahun operasi itu 300+ team
        // per refresh dashboard. Perbaikan 2026-07-22 memangkasnya jadi "hari ini
        // saja", dan itu kebablasan ke arah sebaliknya: tim yang SUDAH dijadwalkan
        // di /fop-tasks lenyap dari papan begitu ganti hari, padahal task-nya masih
        // hidup dan teknisinya masih melihatnya (TaskController::index() punya
        // region overdue, papan ini tidak).
        //
        // Sekarang: hari ini SELALU tampil (termasuk tim yang task-nya baru
        // dijadwalkan), ditambah tim tanggal lampau yang MASIH punya task aktif.
        // Yang membuat versi lama mahal bukan rentang tanggalnya, tapi memuat
        // semua team beserta anaknya — di sini tim lampau yang task-nya sudah
        // selesai/batal disaring di SQL (whereHas), jadi tidak ikut dimuat sama
        // sekali. Ditambah pagar BOARD_MAX_PAST_DAYS supaya papan tidak pelan-pelan
        // berubah jadi arsip.
        $boardFloor = $today->copy()->subDays(self::BOARD_MAX_PAST_DAYS)->startOfDay();

        $inScope = fn (FopTask $t): bool => $hasAllPopAccess || in_array($t->pop_id, $allowedPopIds);
        $isClosed = fn (FopTask $t): bool => in_array(
            $t->status,
            [TaskStatus::SELESAI, TaskStatus::DIBATALKAN],
            true
        );

        // Task yang DIRENDER di kartu tim. Tim tanggal lampau tampil di papan
        // HANYA karena masih punya task aktif — task selesai/batal miliknya
        // sudah jadi arsip di Riwayat Task FOP (/fop-tasks/history), jadi ikut
        // ditampilkan di sini cuma bikin papan kerja harian penuh task kemarin
        // yang sudah beres. Tim hari ini tetap menampilkan semuanya. Task Region
        // lain tidak pernah dirender, walau satu tim dengan task dalam scope.
        $visibleTasks = function (FopTaskTeam $team) use ($startOfToday, $inScope, $isClosed) {
            $scopedTasks = $team->fopTasks->filter($inScope);

            return $team->work_date->lt($startOfToday)
                ? $scopedTasks->reject($isClosed)
                : $scopedTasks;
        };

        // Eager load DUA TAHAP. Tahap 1 (query ini) cuma yang dibutuhkan untuk
        // menyaring tim & menghitung progres: fopTasks + status Task-nya. Relasi
        // berat (teknisi, pelanggan + wilayah untuk clean_address) dimuat di
        // tahap 2 HANYA untuk task yang dirender. Dulu semuanya dimuat untuk
        // setiap task tim — di data 50k 1.800 task dihidrasi lengkap padahal
        // yang tampil 545 (sisanya task selesai tim lampau, cuma dihitung),
        // ±450 ms dari TTFB (audit Lighthouse 2026-11-24).
        $activeFopTeams = FopTaskTeam::with([
            'members:id,name',
            'fopTasks.task:id,status',
        ])
            // Rentang, bukan `where('work_date', $tanggal)`: MySQL menyimpan
            // work_date sebagai DATE, tapi sqlite (dipakai test) tidak punya tipe
            // DATE dan menyimpannya sebagai '2026-07-22 00:00:00'. Perbandingan
            // sama-dengan jadi tidak cocok di sqlite. Bentuk rentang benar di
            // kedua engine DAN tetap bisa memakai index.
            ->where(function ($q) use ($startOfToday, $endOfToday, $boardFloor) {
                $q->whereBetween('work_date', [$startOfToday, $endOfToday])
                    ->orWhere(function ($lampau) use ($startOfToday, $boardFloor) {
                        $lampau->whereBetween('work_date', [$boardFloor, $startOfToday])
                            ->whereHas('fopTasks', fn ($t) => $t->whereNotIn(
                                'status',
                                [TaskStatus::SELESAI->value, TaskStatus::DIBATALKAN->value]
                            ));
                    });
            })
            // Tanggal terlama di atas — tim yang harinya sudah lewat lebih perlu
            // ditangani lebih dulu daripada yang baru dijadwalkan hari ini.
            ->orderBy('work_date')
            ->get()
            // Filter koleksi yang SUDAH dimuat, bukan `->filter->isActive()`:
            // isActive() memanggil relasi fopTasks() lewat query baru, jadi
            // eager load di atas terbuang dan lahir 1 query per team.
            // Pola ini menyalin FopTaskController:153-156 yang sudah benar.
            //
            // Syarat tampil = punya task AKTIF yang DALAM SCOPE — dua syarat itu
            // wajib dicek pada task yang sama. Dulu dicek terpisah ("ada task
            // aktif" + "ada task di Region saya"), jadi tim kemarin dengan task
            // JETIS yang sudah selesai + task SANDYA yang masih terjadwal lolos
            // untuk pop_admin JETIS, lalu kartunya cuma berisi task SANDYA —
            // bocor lintas region (CLAUDE.md larangan #3).
            ->filter(fn (FopTaskTeam $team) => $team->fopTasks->contains(
                fn (FopTask $t) => $inScope($t) && ! $isClosed($t)
            ))
            // Tahap 2 eager load (lihat komentar di atas query). Kolom
            // dipersempit ke yang dibaca map di bawah: full_name, clean_address
            // (address + nama wilayah), nama teknisi. Atribut yang tak di-select
            // terbaca null, bukan error — tambah kolom di sini kalau map membaca
            // atribut baru.
            ->tap(fn ($teams) => (new EloquentCollection(
                $teams->flatMap(fn (FopTaskTeam $team) => $visibleTasks($team)->all())->all()
            ))->load([
                'technicians:id,name',
                'customer:id,full_name,address,village_id,district_id,city_id',
                'customer.village:id,name',
                'customer.district:id,name',
                'customer.city:id,name',
            ]))
            ->map(function (FopTaskTeam $team) use ($inScope, $visibleTasks) {
                $scopedTasks = $team->fopTasks->filter($inScope);
                $tasks = $visibleTasks($team);

                $mappedTasks = $tasks->map(function (FopTask $t) {
                    // FopTask.status share vocab persis TaskStatus (unifikasi 2026-07-20)
                    // — kalau ada Task eksekusi terhubung, pakai itu buat label/style;
                    // FopTask standalone (task_id null, masih 'draft') pakai punya sendiri.
                    $refStatus = $t->task?->status ?? $t->status;
                    $statusValue = $refStatus->value;
                    $status = $refStatus->label();

                    // style status & kelas badge kategori TIDAK ikut per task —
                    // keduanya murni turunan status_value/category_label dan dulu
                    // ±110 KB dari payload papan (545 task, data 50k). View
                    // membacanya dari $taskStatusStyles / $categoryBadges.
                    return [
                        'fop_task_id' => $t->id,
                        'task_id' => $t->task_id,
                        'task_number' => $t->task_number,
                        'tugas' => $t->tugas,
                        'status' => $status,
                        'status_value' => $statusValue,
                        // Lapor Nanti terkunci ke teknisi — gak boleh digeser ke team lain.
                        'draggable' => ! in_array($statusValue, ['selesai', 'dibatalkan', 'in_progress', TaskStatus::LAPOR_NANTI->value], true),
                        'category_label' => $t->category->value,
                        'customer_name' => $t->customer?->full_name ?? '—',
                        'customer_address' => $t->customer?->clean_address ?? '—',
                        'technicians' => $t->technicians->pluck('name')->values(),
                    ];
                })->values();

                // Progres dihitung dari SEMUA task tim (dalam scope), bukan dari
                // yang tampil di kartu — tim kemarin yang tinggal 1 dari 5 task
                // harus terbaca "4/5 Selesai", bukan "0/1" hanya karena 4 task
                // selesainya sudah pindah ke Riwayat.
                $totalTasks = $scopedTasks->count();
                $completedTasks = $scopedTasks->filter(
                    fn (FopTask $t) => ($t->task?->status ?? $t->status) === TaskStatus::SELESAI
                )->count();

                return [
                    'id' => $team->id,
                    'name' => $team->name,
                    'work_date' => $team->work_date->format('d/m/Y'),
                    'total_tasks' => $totalTasks,
                    'completed_tasks' => $completedTasks,
                    'progress_percent' => $totalTasks > 0 ? (int) round($completedTasks / $totalTasks * 100) : 0,
                    'members' => $team->members->map(fn (User $m) => [
                        'id' => $m->id,
                        'name' => $m->name,
                        'initials' => $this->initials($m->name),
                    ])->values(),
                    'tasks' => $mappedTasks,
                ];
            })
            ->values();

        // ── Unified Multi-Module Telemetry & Pipeline ──────────────
        $pipelineSummary = $this->unifiedService->getCustomerPipelineSummary($hasAllPopAccess, $allowedPopIds);
        $heroMetrics = $this->unifiedService->getHeroMetrics($user, $hasAllPopAccess, $allowedPopIds, $today, $stats, $teknisiList);
        $fieldTickets = $this->unifiedService->getActiveFieldTickets($hasAllPopAccess, $allowedPopIds);
        $warehouseTelemetry = $this->unifiedService->getWarehouseTelemetry($hasAllPopAccess, $allowedPopIds, $today);
        $odpSummary = $this->unifiedService->getOdpSummary($hasAllPopAccess, $allowedPopIds);
        $emergencyAlerts = $this->unifiedService->getEmergencyAlerts($hasAllPopAccess, $allowedPopIds);
        $materialUsageDetail = $this->unifiedService->getMaterialUsageDetail($hasAllPopAccess, $allowedPopIds, $today);
        $loadForecast = app(TicketLoadForecastService::class)->forRegions($hasAllPopAccess, $allowedPopIds, $today);

        $taskStatusStyles = collect(TaskStatus::cases())
            ->mapWithKeys(fn (TaskStatus $s) => [$s->value => self::taskStatusStyle($s)]);
        $categoryBadges = collect(TaskType::cases())
            ->mapWithKeys(fn (TaskType $c) => [$c->value => $c->badgeClasses()]);

        return view('fop.dashboard', compact(
            'taskStatusStyles',
            'categoryBadges',
            'surveyQueue',
            'stats',
            'gudangStats',
            'teknisiList',
            'activeTeams',
            'activeFopTeams',
            'pops',
            'pipelineSummary',
            'heroMetrics',
            'fieldTickets',
            'warehouseTelemetry',
            'odpSummary',
            'emergencyAlerts',
            'materialUsageDetail',
            'loadForecast',
        ));
    }

    /**
     * Style inline badge status task di papan & modal detail tim.
     */
    private static function taskStatusStyle(TaskStatus $status): string
    {
        return match ($status) {
            TaskStatus::TERJADWAL => 'background:var(--color-info-bg); color:var(--color-info); border-color:var(--color-info-border)',
            TaskStatus::IN_PROGRESS => 'background:var(--color-warning-bg); color:var(--color-warning); border-color:var(--color-warning-border)',
            TaskStatus::SELESAI => 'background:var(--color-success-bg); color:var(--color-success); border-color:var(--color-success-border)',
            TaskStatus::DIBATALKAN => 'background:var(--color-error-bg); color:var(--color-error); border-color:var(--color-error-border)',
            TaskStatus::LAPOR_NANTI => 'background:#f5f3ff; color:#6d28d9; border-color:#c4b5fd',
            TaskStatus::PENDING => 'background:#fefce8; color:#a16207; border-color:#fde68a',
            default => 'background:var(--color-surface-muted); color:var(--color-text-main); border-color:var(--color-border)',
        };
    }

    /**
     * Stat cards /fop — diekstrak dari `index()` biar dipanggil ulang DARI
     * `panels()` (live-refresh) pakai cache key YANG SAMA (`dashboard:fop:
     * stats:{user}:{tanggal}`, TTL 30s), bukan duplikasi logic. Request
     * live-refresh yang masuk dalam 30 detik dari load awal cuma kena cache
     * hit, gak query ulang.
     *
     * @param  array<int, int>  $allowedPopIds
     */
    private function computeStats(bool $hasAllPopAccess, array $allowedPopIds, Carbon $startOfToday, Carbon $endOfToday, User $user, Carbon $today): array
    {
        $statsCacheKey = sprintf('dashboard:fop:stats:%d:%s', $user->id, $today->toDateString());

        return Cache::remember(
            $statsCacheKey,
            30,
            function () use ($hasAllPopAccess, $allowedPopIds, $startOfToday, $endOfToday, $user) {
                $surveyStatuses = ['calon_pelanggan', 'waiting_survey'];

                return [
                    'antrian_survey' => Customer::when(! $hasAllPopAccess, fn ($q) => $q->whereIn('pop_id', $allowedPopIds))
                        ->whereIn('status', $surveyStatuses)
                        ->count(),
                    'perlu_aksi_fop' => Customer::when(! $hasAllPopAccess, fn ($q) => $q->whereIn('pop_id', $allowedPopIds))
                        ->whereIn('status', ['waiting_acc', 'surveyed'])
                        ->count(),
                    'berjalan' => Task::applyUserScope($user)
                        ->where('status', TaskStatus::IN_PROGRESS->value)
                        ->whereBetween('scheduled_at', [$startOfToday, $endOfToday])
                        ->count(),
                    'selesai_hari_ini' => Task::applyUserScope($user)
                        ->where('status', TaskStatus::SELESAI->value)
                        ->whereBetween('scheduled_at', [$startOfToday, $endOfToday])
                        ->count(),
                    // Lapor Nanti ikut dihitung: task hari ini yang kerjanya
                    // beres tapi laporannya menyusul tetap beban kerja hari
                    // ini — dulu (pending + flag) ia hilang dari total.
                    'total_hari_ini' => Task::applyUserScope($user)
                        ->whereIn('status', [TaskStatus::TERJADWAL->value, TaskStatus::IN_PROGRESS->value, TaskStatus::LAPOR_NANTI->value, TaskStatus::SELESAI->value])
                        ->whereBetween('scheduled_at', [$startOfToday, $endOfToday])
                        ->count(),
                    // Yang dihitung PELANGGAN yang menunggu, bukan Task FOP —
                    // lihat countOverdueCustomers().
                    'overdue_survey' => $this->countOverdueCustomers(TaskType::SURVEY, $surveyStatuses, $hasAllPopAccess, $allowedPopIds),
                    'overdue_installation' => $this->countOverdueCustomers(
                        TaskType::PEMASANGAN,
                        // `verification_admin` tidak ikut: pemasangannya sudah selesai.
                        ['waiting_installation', 'installation_in_progress', 'waiting_acc', 'surveyed'],
                        $hasAllPopAccess,
                        $allowedPopIds,
                    ),
                ];
            }
        );
    }

    /**
     * Pelanggan di antrean survey/pemasangan yang sudah lewat batas. Tiap
     * pelanggan dihitung sekali:
     *
     * - punya Task FOP terbuka → ikut FopTask::slaDeadline(), sama dengan papan;
     * - belum punya (pemasangan baru dibuat setelah diproses ke tim, atau task
     *   lamanya sudah selesai) → lihat isCustomerOverdueWithoutFopTask().
     *
     * Berangkat dari status pelanggan, bukan dari tabel Task FOP: task yang
     * tertinggal terbuka milik pelanggan di luar antrean tidak ikut, dan yang
     * tertahan sebelum ada task tidak hilang dari angka.
     *
     * @param  array<int, string>  $statuses
     * @param  array<int, int>  $allowedPopIds
     */
    private function countOverdueCustomers(TaskType $category, array $statuses, bool $hasAllPopAccess, array $allowedPopIds): int
    {
        return Customer::query()
            ->when(! $hasAllPopAccess, fn ($q) => $q->whereIn('pop_id', $allowedPopIds))
            ->whereIn('status', $statuses)
            ->with([
                'fopTasks' => fn ($q) => $q->where('category', $category->value)
                    ->whereNotIn('status', [TaskStatus::SELESAI->value, TaskStatus::DIBATALKAN->value])
                    ->with('task:id,scheduled_at,sla_minutes'),
                'tasks' => fn ($q) => $q->where('task_type', TaskType::SURVEY->value)
                    ->where('status', TaskStatus::SELESAI->value),
                'latestSurvey',
                'internetPackage.slaSettings',
            ])
            ->get()
            ->filter(fn (Customer $customer) => $customer->fopTasks->isEmpty()
                ? $this->isCustomerOverdueWithoutFopTask($customer, $category)
                : $customer->fopTasks->contains(
                    fn (FopTask $fopTask) => now()->greaterThan($fopTask->setRelation('customer', $customer)->slaDeadline())
                ))
            ->count();
    }

    /**
     * Aturan tanpa Task FOP: survey 1×24 jam sejak registrasi; pemasangan
     * 3×24 jam sejak survey selesai. Kalau pelanggan punya tanggal permintaan,
     * SLA pemasangan paketnya mulai di tanggal itu — rumus yang sama dengan
     * Task FOP, supaya batasnya tidak berubah begitu task dibuat.
     */
    private function isCustomerOverdueWithoutFopTask(Customer $customer, TaskType $category): bool
    {
        if ($category === TaskType::SURVEY) {
            // Tanggal permintaan yang tersimpan adalah tanggal PEMASANGAN,
            // tidak melonggarkan batas survey.
            return $customer->created_at->lessThan(now()->subDay());
        }

        $requested = $customer->latestSurvey?->requested_installation_date;

        if ($requested) {
            $slaHours = $customer->internetPackage?->getHandlingSla($category) ?? $category->defaultHandlingSlaHours();

            return now()->greaterThan(FopTask::requestDateDeadline($requested, $slaHours));
        }

        return $customer->surveyCompletedAt()?->lessThan(now()->subDays(3)) ?? false;
    }

    /**
     * Endpoint sempit buat live-refresh stat-cards/status-teknisi (dengar
     * TaskStarted/TaskCompleted dkk di fop/dashboard.blade.php) — TIDAK
     * merender seluruh index(), cuma container yang diminta `targets`.
     * `targets` cuma dukung 'stat-cards' & 'status-teknisi' — container
     * lain (antrian-survey, emergency-ticker, customer-pipeline) BELUM
     * dikonversi ke endpoint ini (di luar scope task ini), tetap lewat
     * fetch(window.location.href) seperti sebelumnya.
     */
    public function panels(Request $request): Response
    {
        $this->authorize('viewAll', Task::class);

        $user = auth()->user();
        $hasAllPopAccess = $this->accessService->hasAllPopAccess($user);
        $allowedPopIds = $this->accessService->getAllowedPopIds($user);
        $today = Carbon::today();
        $startOfToday = $today->copy()->startOfDay();
        $endOfToday = $today->copy()->endOfDay();

        $targets = array_filter(explode(',', (string) $request->query('targets', '')));
        $html = '';

        if (in_array('stat-cards', $targets, true)) {
            $stats = $this->computeStats($hasAllPopAccess, $allowedPopIds, $startOfToday, $endOfToday, $user, $today);
            $html .= view('fop.partials._hero_metrics', ['stats' => $stats])->render();
        }

        if (in_array('status-teknisi', $targets, true)) {
            $teknisiList = $this->teknisiWorkload->summarize($hasAllPopAccess, $allowedPopIds, $today);
            $html .= view('fop.partials._technician_radar', ['teknisiList' => $teknisiList])->render();
        }

        return response($html);
    }

    /**
     * Switch Task antar Team (drag & drop card di `/fop`) — sesuai kebutuhan
     * poin 3 & SOLUSI poin 3 (docs/fop-task/analisa-auto-team.md, Sprint Backlog Task 3).
     * Wajib pilih teknisi dari roster Team tujuan sebelum commit. Teknisi lama di
     * task dilepas otomatis, teknisi terpilih (bisa >1, seperti multi-select di edit
     * Task FOP) jadi assignee baru di Team tujuan. Pilihan teknisi dibatasi ke roster
     * Team tujuan saja (bukan semua teknisi) — biar gak ada konflik teknisi lain tim.
     */
    public function switchTeam(Request $request, FopTask $fopTask)
    {
        $user = auth()->user();
        if (! $user) {
            abort(401);
        }

        if (! $user->hasRole('owner') && ! $user->hasFullAccess() && ! $user->hasPermission('fop_tasks.update')) {
            abort(403, 'Anda tidak memiliki hak akses ke modul ini.');
        }

        $validated = $request->validate([
            'to_team_id' => ['required', 'integer', 'exists:fop_task_teams,id'],
            'technician_ids' => ['required', 'array', 'min:1'],
            'technician_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $fopTask->load(['technicians', 'task', 'team']);
        $toTeam = FopTaskTeam::with('members')->findOrFail($validated['to_team_id']);
        $technicianIds = collect($validated['technician_ids'])->map(fn ($id) => (int) $id)->unique()->values();

        if (in_array($fopTask->status, [TaskStatus::SELESAI, TaskStatus::DIBATALKAN], true)) {
            return $this->switchTeamError($request, 'fop_task_id', "Task {$fopTask->task_number} berstatus {$fopTask->status->value}, tidak bisa dipindah team.");
        }

        if ($fopTask->status->isLockedFromFop() || $fopTask->task?->status->isLockedFromFop()) {
            return $this->switchTeamError($request, 'fop_task_id', "Task {$fopTask->task_number} berstatus Lapor Nanti — terkunci sampai teknisi mengirim laporan.");
        }

        if ($fopTask->task && $fopTask->task->status->value === TaskStatus::IN_PROGRESS->value) {
            return $this->switchTeamError($request, 'fop_task_id', "Task {$fopTask->task_number} sedang in_progress, tidak bisa dipindah team.");
        }

        if ($fopTask->team_id === $toTeam->id) {
            return $this->switchTeamError($request, 'to_team_id', 'Task sudah berada di Team tersebut.');
        }

        if (! $fopTask->task_date || $toTeam->work_date->toDateString() !== $fopTask->task_date->toDateString()) {
            return $this->switchTeamError($request, 'to_team_id', "Team \"{$toTeam->name}\" bukan untuk tanggal task ini.");
        }

        $teamMemberIds = $toTeam->members->pluck('id');
        $outsideRoster = $technicianIds->diff($teamMemberIds);
        if ($outsideRoster->isNotEmpty()) {
            return $this->switchTeamError($request, 'technician_ids', 'Teknisi yang dipilih harus anggota Team tujuan.');
        }

        $busyOn = Task::where('status', TaskStatus::IN_PROGRESS->value)
            ->whereHas('teamMembers', fn ($q) => $q->whereIn('user_id', $technicianIds))
            ->first();

        if ($busyOn) {
            return $this->switchTeamError(
                $request,
                'technician_ids',
                "Salah satu teknisi terpilih sedang mengerjakan task lain yang in_progress [{$busyOn->task_number}]."
            );
        }

        return DB::transaction(function () use ($fopTask, $toTeam, $technicianIds, $request) {
            $oldValues = $fopTask->toArray();

            $fopTask->team_id = $toTeam->id;
            $fopTask->manual_override_at = now();
            $fopTask->save();

            $fopTask->technicians()->sync($technicianIds->all());

            if ($fopTask->task_id && $fopTask->task) {
                app(TaskService::class)->update($fopTask->task, [
                    'team_member_ids' => $technicianIds->all(),
                ], $request->user());
            }

            if (class_exists(AuditLog::class)) {
                AuditLog::log($fopTask, 'switch_team', $oldValues, $fopTask->fresh(['technicians', 'team'])->toArray());
            }

            app(FopTaskTeamService::class)->rebuildTeamsForDate($fopTask->task_date->copy());

            $toTeam->refresh();

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Task {$fopTask->task_number} berhasil dipindah ke \"{$toTeam->name}\".",
                ]);
            }

            return redirect()->route('fop.dashboard')->with('success', "Task berhasil dipindah ke \"{$toTeam->name}\".");
        });
    }

    /**
     * Response error konsisten (JSON atau redirect+errors) buat validasi switchTeam().
     */
    private function switchTeamError(Request $request, string $field, string $message)
    {
        if ($request->wantsJson()) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        return back()->withErrors([$field => $message]);
    }

    // ─── Private Helpers ─────────────────────────────────────────

    private function initials(string $name): string
    {
        $words = explode(' ', trim($name));

        return strtoupper(
            implode('', array_map(fn ($w) => substr($w, 0, 1), array_slice($words, 0, 2)))
        );
    }
}
