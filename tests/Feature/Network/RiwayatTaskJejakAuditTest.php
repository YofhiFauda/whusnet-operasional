<?php

namespace Tests\Feature\Network;

use App\Enums\FopTaskPriority;
use App\Enums\InventoryTransactionType;
use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\AuditLog;
use App\Models\FopTask;
use App\Models\InfrastructureCable;
use App\Models\InventoryTransaction;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\NetworkNode;
use App\Models\NetworkNodeType;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskInfrastructureAction;
use App\Models\User;
use App\Models\UserRoleScopeTarget;
use App\Services\EffectiveAccessService;
use App\Services\TaskService;
use App\Services\TaskWorkTrailExporter;
use App\Services\TaskWorkTrailService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\NetworkNodeTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ADHOC-336 (permintaan user 2026-11-30): Riwayat Task FOP tidak sesuai
 * laporan teknisi — tindakan infra tidak tampil sama sekali, Detail Task
 * cuma kenal 6 jenis tindakan & lokasi node, penolakan FOP tidak terlihat.
 * Sekarang dua halaman memakai satu "Jejak Pekerjaan" + export PDF,
 * supaya audit satu task bisa di-breakdown.
 */
class RiwayatTaskJejakAuditTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabang;

    private User $owner;

    private User $technician;

    private NetworkNode $odpA;

    private InfrastructureCable $cable;

    private Item $roll;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([FeatureSeeder::class, ActionSeeder::class, RoleSeeder::class, PermissionSeeder::class,
            NetworkNodeTypeSeeder::class, RolePermissionSeeder::class]);
        $this->withoutVite();

        $this->cabang = Pop::factory()->create(['type' => 'cabang', 'name' => 'Cabang Jejak']);
        $this->owner = User::factory()->create(['role_id' => Role::where('code', 'owner')->firstOrFail()->id, 'name' => 'Owner Uji']);
        $this->technician = User::factory()->create(['role_id' => Role::where('code', 'teknisi')->firstOrFail()->id, 'name' => 'Teknisi Uji']);
        $odp = NetworkNodeType::where('code', 'odp')->firstOrFail()->id;
        $this->odpA = NetworkNode::factory()->create(['node_type_id' => $odp, 'anchor_pop_id' => $this->cabang->id, 'code' => 'ODP-A', 'name' => 'ODP A']);
        $odpB = NetworkNode::factory()->create(['node_type_id' => $odp, 'anchor_pop_id' => $this->cabang->id, 'code' => 'ODP-B', 'name' => 'ODP B']);
        $this->cable = InfrastructureCable::create(['pop_id' => $this->cabang->id, 'code' => 'DC-A-B',
            'end_a_node_id' => $this->odpA->id, 'end_b_node_id' => $odpB->id, 'status' => 'aktif']);
        $category = ItemCategory::create(['code' => 'jejak', 'name' => 'Jejak', 'default_unit' => 'meter']);
        $this->roll = Item::create(['code' => 'KBL-J', 'name' => 'Kabel DC 12 Core', 'unit' => 'meter', 'item_category_id' => $category->id,
            'tracking_type' => 'roll', 'ownership_mode' => 'infrastructure_asset']);
    }

    /** @return array{0: FopTask, 1: Task} */
    private function infraTask(?string $planned = 'cable_install', TaskType $type = TaskType::INFR): array
    {
        $task = Task::create([
            'task_number' => 'TASK-JEJAK-'.Str::random(6), 'pop_id' => $this->cabang->id, 'task_type' => $type->value,
            'title' => 'Uji jejak', 'status' => TaskStatus::SELESAI->value, 'started_at' => now()->subHour(), 'completed_at' => now(),
            'completed_by' => $this->technician->id, 'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]);
        $task->teamMembers()->create(['user_id' => $this->technician->id, 'role_in_task' => 'lead']);
        $fopTask = FopTask::create([
            'task_number' => 'TFOP-JEJAK-'.Str::random(6), 'task_date' => now(), 'category' => $type->value, 'tugas' => 'Uji jejak',
            'pop_id' => $this->cabang->id, 'task_id' => $task->id, 'issue' => 'Uji', 'status' => TaskStatus::SELESAI->value,
            'priority' => FopTaskPriority::MEDIUM->value,
            'infra_plan_action_type' => $type === TaskType::INFR ? $planned : null,
            'scope_infrastructure_cable_id' => $planned === 'cable_install' ? $this->cable->id : null,
            'scope_snapshot' => ['breadcrumb' => 'Cabang Jejak → ODP-A', 'ancestors' => []],
        ]);
        $task->maintenanceReport()->create(['kendala_teknis' => 'Kabel ditarik, redaman normal.']);

        return [$fopTask, $task];
    }

    private function action(FopTask $fopTask, Task $task, string $type, array $extra = []): TaskInfrastructureAction
    {
        return TaskInfrastructureAction::create([
            'task_id' => $task->id, 'fop_task_id' => $fopTask->id, 'action_key' => (string) Str::uuid(), 'action_type' => $type,
            'network_node_id' => $this->odpA->id, 'mutation_hash' => hash('sha256', (string) Str::uuid()), 'mutation' => ['action_type' => $type],
            'performed_by' => $this->technician->id, 'performed_at' => now()->subMinutes(30), ...$extra,
        ]);
    }

    private function cableInstall(FopTask $fopTask, Task $task): TaskInfrastructureAction
    {
        $action = $this->action($fopTask, $task, 'cable_install', [
            'infrastructure_cable_id' => $this->cable->id,
            'work_location_snapshot' => ['breadcrumb' => 'Cabang Jejak → ODP-A', 'kind' => 'node', 'id' => $this->odpA->id],
            'work_latitude' => -7.1234567, 'work_longitude' => 111.7654321, 'result_note' => 'Tarik lewat tiang.',
        ]);
        foreach (['DC-12C-20261107' => 60, 'DC-12C-20261110' => 25] as $lot => $meters) {
            $tx = InventoryTransaction::create(['type' => InventoryTransactionType::DEPLOY, 'item_id' => $this->roll->id, 'lot_no' => $lot,
                'qty' => $meters, 'reference_number' => 'REF-'.$lot, 'fop_task_id' => $fopTask->id, 'created_by' => $this->technician->id,
                'infrastructure_cable_id' => $this->cable->id]);
            $action->transactions()->attach($tx->id);
        }
        AuditLog::create(['user_id' => $this->technician->id, 'module' => 'Master Kabel', 'action' => 'status',
            'auditable_type' => InfrastructureCable::class, 'auditable_id' => $this->cable->id,
            'old_values' => ['status' => 'rencana'], 'new_values' => ['status' => 'aktif', 'note' => 'Laporan Pasang kabel'],
            'created_at' => $action->performed_at]);

        return $action;
    }

    #[Test]
    public function riwayat_fop_dan_detail_task_menampilkan_jejak_tindakan_yang_sama(): void
    {
        [$fopTask, $task] = $this->infraTask();
        $this->cableInstall($fopTask, $task);

        foreach ([route('fop-tasks.history.show', $fopTask), route('tasks.show', $task)] as $url) {
            $this->actingAs($this->owner)->get($url)->assertOk()
                ->assertSee('Jejak Pekerjaan')
                ->assertSee('Rencana FOP')
                ->assertSee('Pasang kabel')
                ->assertSee('Kabel DC-A-B (ODP-A → ODP-B)')
                ->assertSee('Cabang Jejak → ODP-A')
                ->assertSee('Kabel DC 12 Core · DC-12C-20261107 · 60 meter')
                ->assertSee('Kabel DC 12 Core · DC-12C-20261110 · 25 meter')
                ->assertSee('REF-DC-12C-20261107')
                ->assertSee('Rencana → Aktif')
                ->assertSee('-7.1234567')
                ->assertSee('Tarik lewat tiang.')
                ->assertSee('Export PDF')
                // Tanpa ini htmx boost menempel PDF mentah ke halaman.
                ->assertSee('hx-boost="false" download', false)
                ->assertDontSee('Berbeda dari rencana FOP');
        }
    }

    #[Test]
    public function realisasi_berbeda_dari_rencana_diberi_penanda_netral(): void
    {
        [$fopTask, $task] = $this->infraTask('cable_install');
        $this->action($fopTask, $task, 'inspect');

        $this->actingAs($this->owner)->get(route('fop-tasks.history.show', $fopTask))->assertOk()
            ->assertSee('Berbeda dari rencana FOP: Rencana «Pasang kabel» tidak ada di laporan.')
            ->assertSee('Periksa lokasi')
            ->assertSee('(lokasi versi lama)');
    }

    #[Test]
    public function setiap_penolakan_fop_tampil_dengan_alasannya_dan_koreksi_barang_ikut_tercatat(): void
    {
        [$fopTask, $task] = $this->infraTask();
        $this->actingAs($this->owner);
        $task->update(['fop_review_status' => 'rejected', 'reject_reason' => 'Foto OPM kurang']);
        $task->update(['fop_review_status' => 'rejected', 'reject_reason' => 'Meter roll tidak cocok']);
        InventoryTransaction::create(['type' => InventoryTransactionType::DEPLOY, 'item_id' => $this->roll->id, 'lot_no' => 'DC-KOREKSI',
            'qty' => 5, 'reference_number' => 'REF-KOREKSI', 'fop_task_id' => $fopTask->id, 'created_by' => $this->owner->id,
            'notes' => 'Koreksi meter salah catat']);

        $html = $this->get(route('fop-tasks.history.show', $fopTask))->assertOk()
            ->assertSee('Alasan: Foto OPM kurang')
            ->assertSee('Alasan: Meter roll tidak cocok')
            ->assertSee('Barang lain di task ini')
            ->assertSee('Koreksi meter salah catat')
            ->getContent();
        $this->assertSame(2, substr_count($html, '>Ditolak FOP<'));
    }

    #[Test]
    public function export_pdf_berisi_ringkasan_tindakan_barang_dan_timeline(): void
    {
        [$fopTask, $task] = $this->infraTask();
        $this->cableInstall($fopTask, $task);

        $response = $this->actingAs($this->owner)->get(route('fop-tasks.history.pdf', $fopTask))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('.pdf', (string) $response->headers->get('Content-Disposition'));

        // Teks di dalam PDF terkompresi — isi dokumen diperiksa dari view
        // yang sama yang dirender DomPDF.
        $html = view('tasks.work-trail-pdf', app(TaskWorkTrailExporter::class)->viewData($fopTask, $task))->render();
        foreach (['JEJAK PEKERJAAN TASK', $fopTask->task_number, 'Rencana FOP vs Realisasi Laporan', 'Pasang kabel',
            'Kabel DC-A-B (ODP-A → ODP-B)', 'DC-12C-20261107 · 60 meter', 'REF-DC-12C-20261110', 'Rencana → Aktif',
            'GPS -7.1234567', 'Timeline Audit', 'Tindakan: Pasang kabel', 'Kabel ditarik, redaman normal.', 'Dicetak'] as $text) {
            $this->assertStringContainsString(e($text), $html, $text);
        }

        $this->actingAs($this->technician)->get(route('tasks.work-trail.pdf', $task))->assertOk();
    }

    #[Test]
    public function pending_mencatat_siapa_yang_dilepas_dari_tim_di_jejak_dan_pdf(): void
    {
        [$fopTask, $task] = $this->infraTask();
        $task->update(['status' => TaskStatus::IN_PROGRESS->value]);

        app(TaskService::class)->releaseTeamAndSetPending($task->fresh(), 'Hujan deras, lanjut besok', 'reschedule', $this->technician->id, notifyTeam: false);

        $this->actingAs($this->owner)->get(route('fop-tasks.history.show', $fopTask))->assertOk()
            ->assertSee('Tim dilepas')
            ->assertSee('Teknisi Uji (lead) — Hujan deras, lanjut besok');
        $html = view('tasks.work-trail-pdf', app(TaskWorkTrailExporter::class)->viewData($fopTask, $task->fresh()))->render();
        $this->assertStringContainsString('Tim dilepas', $html);
    }

    #[Test]
    public function modal_pending_memperingatkan_pekerjaan_setengah_jalan_tidak_tercatat(): void
    {
        [, $task] = $this->infraTask();
        $task->update(['status' => TaskStatus::IN_PROGRESS->value]);

        // Sisi teknisi (Reschedule) dan sisi FOP sama-sama diperingatkan.
        $this->actingAs($this->technician)->get(route('tasks.show', $task))->assertOk()
            ->assertSee('data-pending-partial-warning', false)
            ->assertSee('Pending tidak mencatat apa pun yang sudah Anda kerjakan.');
        $this->actingAs($this->owner)->get(route('tasks.show', $task))->assertOk()
            ->assertSee('Pending tidak mencatat pekerjaan yang sudah dilakukan teknisi')
            ->assertSee('tim teknisi <span class="font-semibold text-text-main">dilepas</span>', false)
            ->assertDontSee('Tim teknisi yang sudah di-assign tidak akan terhapus');

        // Belum mulai kerja = tidak ada yang bisa hilang, tidak perlu peringatan.
        $task->update(['status' => TaskStatus::TERJADWAL->value]);
        $this->actingAs($this->owner)->get(route('tasks.show', $task))->assertOk()
            ->assertDontSee('data-pending-partial-warning', false);
    }

    #[Test]
    public function jumlah_query_jejak_tidak_bertambah_mengikuti_jumlah_tindakan(): void
    {
        $count = function (int $actions): int {
            [$fopTask, $task] = $this->infraTask();
            for ($i = 0; $i < $actions; $i++) {
                $this->cableInstall($fopTask, $task);
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(TaskWorkTrailService::class)->build($fopTask->fresh(), null);
            $total = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $total;
        };

        $this->assertSame($count(1), $count(6), 'jejak tidak boleh N+1 per tindakan');
    }

    #[Test]
    public function semua_tipe_task_punya_timeline_dan_export_tetap_ikut_scope(): void
    {
        [$fopTask] = $this->infraTask(null, TaskType::MAINTENANCE);

        $this->actingAs($this->owner)->get(route('fop-tasks.history.show', $fopTask))->assertOk()
            ->assertSee('Timeline audit')
            ->assertDontSee('Rencana FOP');

        $fop = Role::where('code', 'fop')->firstOrFail();
        $outsider = User::factory()->create(['role_id' => $fop->id]);
        $scope = $outsider->roleScopes()->create(['role_id' => $fop->id, 'scope_type' => ScopeType::SELECTED_POP->value]);
        UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => Pop::factory()->create(['type' => 'cabang'])->id]);
        app(EffectiveAccessService::class)->clearCache($outsider);

        $status = $this->actingAs($outsider)->get(route('fop-tasks.history.pdf', $fopTask))->getStatusCode();
        $this->assertContains($status, [403, 404]);
    }
}
