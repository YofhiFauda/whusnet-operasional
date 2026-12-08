<?php

namespace Tests\Feature\Network;

use App\Enums\FopTaskPriority;
use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\City;
use App\Models\District;
use App\Models\FopTask;
use App\Models\NetworkNode;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskInfrastructureAction;
use App\Models\User;
use App\Models\Village;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\ItemCategorySeeder;
use Database\Seeders\NetworkNodeTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WorkflowTransitionPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ADHOC-330 — rencana kerja FOP → laporan teknisi. Dulu FOP cuma bisa
 * menyebut DI MANA; APA yang dikerjakan putus di teks bebas, jadi laporan
 * teknisi dibuka kosong dengan 9 jenis tindakan. Form Task FOP INFR juga
 * mewajibkan Desa & Penugasan/Pelanggan yang tidak bermakna untuk
 * pekerjaan jaringan.
 */
class RencanaKerjaFopLaporanInfraTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabang;

    private User $fop;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(WorkflowTransitionPermissionSeeder::class);
        $this->seed(NetworkNodeTypeSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(ItemCategorySeeder::class);

        $this->cabang = Pop::factory()->create(['type' => 'cabang', 'name' => 'Cabang Rencana']);
        $this->fop = $this->user('fop');
        $this->technician = $this->user('teknisi');
    }

    private function user(string $role): User
    {
        $roleModel = Role::where('code', $role)->firstOrFail();
        $user = User::factory()->create(['role_id' => $roleModel->id, 'status' => 'active']);
        $user->roleScopes()->create(['role_id' => $roleModel->id, 'scope_type' => ScopeType::ALL_POP]);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function infrPayload(array $overrides = []): array
    {
        return [
            'category' => TaskType::INFR->value,
            'task_date' => now()->format('Y-m-d H:i:s'),
            'pop_id' => $this->cabang->id,
            'issue' => 'Perluasan jaringan',
            'status' => 'terjadwal',
            'priority' => 'Medium',
            ...$overrides,
        ];
    }

    #[Test]
    public function task_infr_tanpa_desa_dan_judul_mendapat_judul_otomatis_dari_rencana_tindakan(): void
    {
        $this->actingAs($this->fop)->post(route('fop-tasks.store'), $this->infrPayload([
            'infra_plan_mode' => 'single_action',
            'infra_plan_action_type' => 'install',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('fop-tasks.index'));

        $fopTask = FopTask::firstOrFail();
        $this->assertNull($fopTask->village_id);
        $this->assertSame('install', $fopTask->infra_plan_action_type);
        $this->assertSame('Pasang barang jaringan · Cabang Rencana', $fopTask->tugas);
    }

    #[Test]
    public function tindakan_wajib_dipilih_fop_untuk_infr(): void
    {
        $this->actingAs($this->fop)->post(route('fop-tasks.store'), $this->infrPayload())
            ->assertSessionHasErrors('infra_plan_action_type');
        $this->actingAs($this->fop)->post(route('fop-tasks.store'), $this->infrPayload(['infra_plan_action_type' => '']))
            ->assertSessionHasErrors('infra_plan_action_type');
        $this->assertSame(0, FopTask::count());

        $this->actingAs($this->fop)->get(route('fop-tasks.index'))->assertOk()
            ->assertDontSee('Belum pasti');
    }

    #[Test]
    public function judul_yang_diisi_fop_tidak_ditimpa_judul_otomatis(): void
    {
        $this->actingAs($this->fop)->post(route('fop-tasks.store'), $this->infrPayload([
            'tugas' => 'Tarik kabel feeder utara',
            'infra_plan_mode' => 'single_action',
            'infra_plan_action_type' => 'cable_install',
        ]))->assertSessionHasNoErrors();

        $fopTask = FopTask::firstOrFail();
        $this->assertSame('Tarik kabel feeder utara', $fopTask->tugas);
        $this->assertSame('cable_install', $fopTask->infra_plan_action_type);
    }

    #[Test]
    public function tindakan_asing_ditolak(): void
    {
        $this->actingAs($this->fop)->post(route('fop-tasks.store'), $this->infrPayload(['infra_plan_action_type' => 'hapus_semua']))
            ->assertSessionHasErrors('infra_plan_action_type');

        $this->assertSame(0, FopTask::count());
    }

    #[Test]
    public function tipe_lain_tetap_wajib_desa_dan_judul_serta_tidak_menyimpan_rencana(): void
    {
        // MTN (task pelanggan) — aturan lama tidak berubah.
        $this->actingAs($this->fop)->post(route('fop-tasks.store'), $this->infrPayload(['category' => TaskType::MAINTENANCE->value]))
            ->assertSessionHasErrors(['village_id', 'tugas']);

        // O-REQ: tanpa Desa boleh (pekerjaan internal), judul tetap wajib,
        // dan rencana tindakan dibuang — O-REQ tidak punya baris tindakan.
        $this->actingAs($this->fop)->post(route('fop-tasks.store'), $this->infrPayload(['category' => TaskType::OREQ->value]))
            ->assertSessionHasErrors('tugas')->assertSessionDoesntHaveErrors('village_id');
        $this->actingAs($this->fop)->post(route('fop-tasks.store'), $this->infrPayload([
            'category' => TaskType::OREQ->value, 'tugas' => 'Rapikan rak',
            'infra_plan_mode' => 'single_action', 'infra_plan_action_type' => 'inspect',
        ]))->assertSessionHasNoErrors();

        $fopTask = FopTask::firstOrFail();
        $this->assertNull($fopTask->infra_plan_action_type);
    }

    #[Test]
    public function edit_tidak_bisa_mengosongkan_tindakan_dan_edit_parsial_tidak_menghapusnya(): void
    {
        $this->actingAs($this->fop)->post(route('fop-tasks.store'), $this->infrPayload([
            'infra_plan_action_type' => 'cable_repair',
        ]));
        $fopTask = FopTask::firstOrFail();
        $this->assertSame('Perbaikan kabel · Cabang Rencana', $fopTask->tugas);

        $this->actingAs($this->fop)->put(route('fop-tasks.update', $fopTask), ['infra_plan_action_type' => ''])
            ->assertSessionHasErrors('infra_plan_action_type');
        $this->actingAs($this->fop)->put(route('fop-tasks.update', $fopTask), ['tugas' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('cable_repair', $fopTask->refresh()->infra_plan_action_type);

        $this->actingAs($this->fop)->put(route('fop-tasks.update', $fopTask), ['tugas' => '', 'infra_plan_action_type' => 'inspect'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Periksa lokasi · Cabang Rencana', $fopTask->refresh()->tugas);
    }

    #[Test]
    public function laporan_teknisi_menerima_rencana_fop_dan_tanpa_rencana_tetap_seperti_dulu(): void
    {
        $task = Task::create([
            'task_number' => 'TASK-RENCANA-1', 'pop_id' => $this->cabang->id, 'task_type' => TaskType::INFR->value,
            'title' => 'Uji rencana', 'status' => TaskStatus::IN_PROGRESS->value, 'started_at' => now(),
            'created_by' => $this->technician->id, 'updated_by' => $this->technician->id,
        ]);
        $task->teamMembers()->create(['user_id' => $this->technician->id, 'role_in_task' => 'lead']);
        $fopTask = FopTask::create([
            'task_number' => 'TFOP-RENCANA-1', 'task_date' => now(), 'category' => TaskType::INFR->value, 'tugas' => 'Uji',
            'pop_id' => $this->cabang->id, 'task_id' => $task->id, 'issue' => 'Uji',
            'status' => TaskStatus::DRAFT->value, 'priority' => FopTaskPriority::MEDIUM->value,
            'infra_plan_action_type' => 'install',
        ]);

        $this->actingAs($this->technician)->get(route('tasks.maintenance.report', $task))->assertOk()
            ->assertViewHas('infraPlan', [
                'mode' => 'single_action', 'action_type' => 'install', 'label' => 'Pasang barang jaringan',
            ])
            ->assertSee('Rencana pekerjaan')
            // Fase 2: jalur jarang dipakai di balik opsi lanjutan; foto
            // pengukuran dipindah, bukan dihapus (tetap terkirim bila diisi).
            ->assertDontSee('Pilih tindakan')
            ->assertDontSee('Koreksi / cabut material')
            ->assertDontSee('Tanpa tindakan jaringan')
            ->assertDontSee('name="infra_material_action"', false)
            ->assertSee('Tindakan ini tidak dikerjakan')
            ->assertSee('name="speedtest_photo"', false)
            ->assertDontSee('Hapus tindakan')
            ->assertDontSee('Pakai paket pekerjaan');

        $fopTask->update(['infra_plan_action_type' => null]);
        $this->actingAs($this->technician)->get(route('tasks.maintenance.report', $task))->assertOk()
            ->assertViewHas('infraPlan', null)
            ->assertDontSee('Rencana pekerjaan');
    }

    #[Test]
    public function laporan_hanya_boleh_berisi_tindakan_yang_ditetapkan_fop(): void
    {
        $task = Task::create([
            'task_number' => 'TASK-RENCANA-2', 'pop_id' => $this->cabang->id, 'task_type' => TaskType::INFR->value,
            'title' => 'Uji tindakan FOP', 'status' => TaskStatus::IN_PROGRESS->value, 'started_at' => now(),
            'created_by' => $this->technician->id, 'updated_by' => $this->technician->id,
        ]);
        $task->teamMembers()->create(['user_id' => $this->technician->id, 'role_in_task' => 'lead']);
        FopTask::create([
            'task_number' => 'TFOP-RENCANA-2', 'task_date' => now(), 'category' => TaskType::INFR->value, 'tugas' => 'Uji',
            'pop_id' => $this->cabang->id, 'task_id' => $task->id, 'issue' => 'Uji',
            'status' => TaskStatus::DRAFT->value, 'priority' => FopTaskPriority::MEDIUM->value,
            'infra_plan_action_type' => 'inspect',
        ]);
        $send = fn (array $data) => $this->actingAs($this->technician)
            ->post(route('tasks.maintenance.store', $task), ['kendala_teknis' => 'Cek lapangan', ...$data]);
        $row = fn (string $type) => ['action_key' => (string) Str::uuid(), 'action_type' => $type];

        $send([])->assertSessionHasErrors('infra_actions');
        $send(['infra_actions' => [$row('cable_install')]])->assertSessionHasErrors('infra_actions');
        $send(['infra_actions' => [$row('inspect'), $row('cable_install')]])->assertSessionHasErrors('infra_actions');
        $send(['infra_not_done_reason' => 'Hujan', 'infra_actions' => [$row('inspect')]])->assertSessionHasErrors('infra_actions');
        $this->assertNull($task->maintenanceReport()->first());

        $send(['infra_not_done_reason' => 'Akses tiang ditutup warga'])->assertSessionHasNoErrors();
        $this->assertSame(
            'Cek lapangan

Tidak dikerjakan (Periksa lokasi): Akses tiang ditutup warga',
            $task->maintenanceReport()->firstOrFail()->kendala_teknis,
        );
        $this->assertSame(TaskStatus::SELESAI, $task->refresh()->status);
    }

    #[Test]
    public function beberapa_baris_dengan_tindakan_yang_sama_diterima(): void
    {
        $task = Task::create([
            'task_number' => 'TASK-RENCANA-3', 'pop_id' => $this->cabang->id, 'task_type' => TaskType::INFR->value,
            'title' => 'Uji baris jamak', 'status' => TaskStatus::IN_PROGRESS->value, 'started_at' => now(),
            'created_by' => $this->technician->id, 'updated_by' => $this->technician->id,
        ]);
        $task->teamMembers()->create(['user_id' => $this->technician->id, 'role_in_task' => 'lead']);
        FopTask::create([
            'task_number' => 'TFOP-RENCANA-3', 'task_date' => now(), 'category' => TaskType::INFR->value, 'tugas' => 'Uji',
            'pop_id' => $this->cabang->id, 'task_id' => $task->id, 'issue' => 'Uji',
            'status' => TaskStatus::DRAFT->value, 'priority' => FopTaskPriority::MEDIUM->value,
            'infra_plan_action_type' => 'inspect',
        ]);
        $node = NetworkNode::factory()->create(['anchor_pop_id' => $this->cabang->id]);
        $row = fn () => ['action_key' => (string) Str::uuid(), 'action_type' => 'inspect', 'network_node_id' => $node->id];

        $this->actingAs($this->technician)->post(route('tasks.maintenance.store', $task), [
            'kendala_teknis' => 'Dua titik diperiksa', 'infra_actions' => [$row(), $row()],
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, TaskInfrastructureAction::where('task_id', $task->id)->count());
    }

    #[Test]
    public function desa_tetap_bisa_diisi_untuk_infr_bila_dikirim(): void
    {
        $village = Village::create([
            'district_id' => District::create(['city_id' => City::create(['name' => 'Kota'])->id, 'name' => 'Kec'])->id,
            'name' => 'Desa', 'postal_code' => '63491',
        ]);

        $this->actingAs($this->fop)->post(route('fop-tasks.store'), $this->infrPayload([
            'tugas' => 'Uji desa', 'village_id' => $village->id, 'infra_plan_action_type' => 'inspect',
        ]))->assertSessionHasNoErrors();

        $this->assertSame($village->id, FopTask::firstOrFail()->village_id);
    }
}
