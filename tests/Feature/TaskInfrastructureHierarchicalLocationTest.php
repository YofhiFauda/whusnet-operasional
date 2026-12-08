<?php

namespace Tests\Feature;

use App\Enums\CableStatus;
use App\Enums\FopTaskPriority;
use App\Enums\InfrastructureLocationKind;
use App\Enums\InventoryTransactionType;
use App\Enums\OwnershipMode;
use App\Enums\RollStatus;
use App\Enums\ScopeType;
use App\Enums\SerialStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\FopTask;
use App\Models\InfrastructureCable;
use App\Models\InfrastructureRecovery;
use App\Models\InventoryRoll;
use App\Models\InventorySerial;
use App\Models\InventoryTransaction;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\NetworkNode;
use App\Models\NetworkNodePort;
use App\Models\NetworkNodeType;
use App\Models\NetworkPortAssignment;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskInfrastructureAction;
use App\Models\User;
use App\Models\UserRoleScopeTarget;
use App\Services\FopTaskInfrastructurePlanService;
use App\Services\FopTaskInfrastructureScopeService;
use App\Services\InfrastructureCableService;
use App\Services\InfrastructureHierarchyService;
use App\Services\InfrastructureLocationOptionsService;
use App\Services\InfrastructureLocationResolver;
use App\Services\InventoryService;
use App\Services\NetworkPortAssignmentService;
use App\Services\PonCapacityService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\ItemCategorySeeder;
use Database\Seeders\ItemSeeder;
use Database\Seeders\NetworkNodeTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WorkflowTransitionPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Lokasi kerja bertingkat per baris laporan O-REQ/INFR-REQ (§10.1–10.4,
 * Task 8). Dikosongkan (`none`) = null eksplisit dan seluruh anak null;
 * Belum dipilih (kosong) BUKAN izin memasang di induk. Semua lokasi dicek
 * server: izin aktor ∩ Cabang task ∩ subtree akar scope.
 */
class TaskInfrastructureHierarchicalLocationTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabang;

    private Pop $miniA1;

    private Pop $miniA2;

    private NetworkNode $oltA;

    private NetworkNode $oltB;

    private NetworkNode $switchB;

    private NetworkNode $slotA1;

    private NetworkNode $slotA2;

    private NetworkNode $ponA11;

    private NetworkNode $switchPort;

    private NetworkNode $odpA;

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

        $this->cabang = Pop::factory()->create(['type' => 'cabang', 'name' => 'Cabang C1']);
        $this->miniA1 = Pop::factory()->create(['type' => 'mini_pop', 'parent_id' => $this->cabang->id, 'name' => 'C1-M1']);
        $this->miniA2 = Pop::factory()->create(['type' => 'mini_pop', 'parent_id' => $this->cabang->id, 'name' => 'C1-M2']);

        $teknisi = Role::where('code', 'teknisi')->firstOrFail();
        $this->technician = User::factory()->create(['role_id' => $teknisi->id]);
        $this->technician->roleScopes()->create(['role_id' => $teknisi->id, 'scope_type' => ScopeType::ALL_POP]);

        $this->oltA = $this->node('olt_chassis', $this->miniA1, 'OLT-A');
        $this->oltB = $this->node('olt_chassis', $this->miniA1, 'OLT-B');
        $this->switchB = $this->node('switch_mini_pop', $this->miniA1, 'SW-B');
        $this->slotA1 = NetworkNode::factory()->slot($this->oltA, 1)->create();
        $this->slotA2 = NetworkNode::factory()->slot($this->oltA, 2)->create();
        $this->ponA11 = NetworkNode::factory()->pon($this->slotA1, 1)->create();
        $this->switchPort = NetworkNode::factory()->switchPort(NetworkNode::factory()->slot($this->switchB, 1)->create(), 4)->create();
        $this->odpA = NetworkNode::factory()->child($this->ponA11)->create(['node_type_id' => NetworkNodeType::where('code', 'odp')->firstOrFail()->id, 'code' => 'ODP-A', 'name' => 'ODP-A']);
    }

    private function node(string $typeCode, Pop $anchor, string $code): NetworkNode
    {
        return NetworkNode::factory()->create([
            'node_type_id' => NetworkNodeType::where('code', $typeCode)->firstOrFail()->id,
            'anchor_pop_id' => $anchor->id, 'code' => $code, 'name' => $code,
        ]);
    }

    /**
     * @param  array<string, int|null>  $scope  input dropdown akar scope Task FOP
     */
    private function task(array $scope = [], TaskType $type = TaskType::INFR): Task
    {
        $task = Task::create([
            'task_number' => 'TASK-HIER-'.uniqid(), 'pop_id' => $this->cabang->id, 'task_type' => $type->value,
            'title' => 'Uji lokasi', 'status' => TaskStatus::IN_PROGRESS->value, 'started_at' => now(),
            'created_by' => $this->technician->id, 'updated_by' => $this->technician->id,
        ]);
        $task->teamMembers()->create(['user_id' => $this->technician->id, 'role_in_task' => 'lead']);
        $fopTask = FopTask::create([
            'task_number' => 'TFOP-HIER-'.uniqid(), 'task_date' => now(), 'category' => $type->value, 'tugas' => 'Uji',
            'pop_id' => $this->cabang->id, 'task_id' => $task->id, 'issue' => 'Uji',
            'status' => TaskStatus::DRAFT->value, 'priority' => FopTaskPriority::MEDIUM->value,
        ]);
        $scopes = app(FopTaskInfrastructureScopeService::class);
        $scopes->applyScope($fopTask, $scopes->resolveRequestedRoot($this->cabang, $scope), User::factory()->create(['role_id' => Role::where('code', 'owner')->firstOrFail()->id]));

        return $task;
    }

    private function item(string $code, InfrastructureLocationKind $kind, string $category = 'olt_module', string $tracking = 'serialized'): Item
    {
        return Item::create([
            'code' => $code, 'name' => "Item {$code}", 'unit' => $tracking === 'roll' ? 'meter' : 'pcs',
            'item_category_id' => ItemCategory::firstOrCreate(['code' => $category], ['name' => $category, 'default_unit' => 'pcs'])->id,
            'tracking_type' => $tracking, 'ownership_mode' => 'infrastructure_asset',
            'infrastructure_location_kind' => $tracking === 'serialized' ? $kind->value : null,
            'meter_per_roll' => $tracking === 'roll' ? 100 : null,
        ]);
    }

    private function serial(Item $item, string $number, ?User $holder = null): InventorySerial
    {
        return InventorySerial::create([
            'item_id' => $item->id, 'serial_number' => $number, 'status' => SerialStatus::ISSUED->value,
            'current_technician_id' => ($holder ?? $this->technician)->id, 'issued_from_pop_id' => $this->cabang->id,
        ]);
    }

    private function roll(): InventoryRoll
    {
        return InventoryRoll::create([
            'item_id' => $this->item('KBL-'.uniqid(), InfrastructureLocationKind::NODE, 'kabel_feeder_uji', 'roll')->id,
            'roll_code' => 'ROLL-'.uniqid(), 'status' => RollStatus::ISSUED, 'current_technician_id' => $this->technician->id,
            'issued_from_pop_id' => $this->cabang->id, 'length_total' => 100, 'length_remaining' => 100, 'unit_price_snapshot' => 1200,
        ]);
    }

    /**
     * @param  array<string, mixed>  $location
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function row(string $type, array $location, array $fields = []): array
    {
        return ['action_key' => (string) Str::uuid(), 'action_type' => $type, ...$location, ...$fields];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function submit(Task $task, array $rows): TestResponse
    {
        return $this->actingAs($this->technician)->post(route('tasks.maintenance.store', $task), [
            'kendala_teknis' => 'Laporan uji lokasi.', 'infra_actions' => $rows,
        ]);
    }

    private function assertRejected(TestResponse $response, Task $task): void
    {
        $response->assertRedirect();
        $session = $response->baseResponse->getSession();
        $this->assertTrue(
            $session->has('errors') || $session->has('error'),
            'Laporan harus ditolak dengan pesan error.'
        );
        $this->assertSame(0, TaskInfrastructureAction::count());
        $this->assertSame(0, InventoryTransaction::count());
        $this->assertSame(TaskStatus::IN_PROGRESS, $task->refresh()->status);
    }

    /**
     * @return array<string, int|string>
     */
    private function miniPath(): array
    {
        return ['loc_pop' => $this->cabang->id, 'loc_mini_pop' => $this->miniA1->id];
    }

    #[Test]
    public function mini_pop_dengan_olt_dikosongkan_memasang_aset_langsung_di_mini_pop(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $serial = $this->serial($this->item('RACK', InfrastructureLocationKind::MINI_POP), 'SN-123');

        $this->submit($task, [$this->row('install', [...$this->miniPath(), 'loc_device' => 'none'], ['serial_id' => $serial->id])])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        $serial->refresh();
        $this->assertSame(SerialStatus::DEPLOYED, $serial->status);
        $this->assertSame($this->miniA1->id, $serial->current_mini_pop_id);
        $action = TaskInfrastructureAction::sole();
        $this->assertSame($this->miniA1->id, $action->work_pop_id);
        $this->assertNull($action->network_node_id);
        $this->assertSame('mini_pop:'.$this->miniA1->id, $action->work_location_snapshot['key']);
        $this->assertSame('mini_pop:'.$this->miniA1->id, $action->scope_snapshot['key']);
    }

    #[Test]
    public function aset_berserial_bisa_dipasang_dan_dilacak_langsung_di_pop_cabang(): void
    {
        $task = $this->task();
        $serial = $this->serial($this->item('RACK-CABANG', InfrastructureLocationKind::POP), 'SN-RACK-CABANG');

        $this->submit($task, [$this->row('install', ['loc_pop' => $this->cabang->id, 'loc_mini_pop' => 'none'], ['serial_id' => $serial->id])])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame($this->cabang->id, $serial->fresh()->current_infrastructure_pop_id);
        $this->assertNull($serial->fresh()->current_pop_id);
        $this->assertSame('pop:'.$this->cabang->id, app(InventoryService::class)->currentLocationOf($serial->fresh())->key());
        $this->assertSame($this->cabang->id, InventoryTransaction::sole()->to_infrastructure_pop_id);
        $fopTask = FopTask::where('task_id', $task->id)->sole();
        $assets = app(InfrastructureLocationOptionsService::class)
            ->assetsAt($fopTask, $this->technician, 'pop', $this->cabang->id);
        $this->assertSame('SN-RACK-CABANG', $assets['direct'][0]['serial_number']);
        $projection = app(InfrastructureHierarchyService::class)->build($this->technician);
        $this->assertSame('SN-RACK-CABANG', $projection['items']['pop:'.$this->cabang->id]['direct_assets'][0]['reference']);

        app(InventoryService::class)->retrieveSerialFromLocation(
            $serial, $fopTask, $this->technician,
            expectedLocation: app(InfrastructureLocationResolver::class)->forPop($this->cabang)
        );
        $this->assertNull($serial->fresh()->current_infrastructure_pop_id);
        $this->assertSame($this->cabang->id, InventoryTransaction::where('type', InventoryTransactionType::RETRIEVE_INFRA->value)->sole()->from_infrastructure_pop_id);
    }

    #[Test]
    public function aset_pop_cabang_tidak_boleh_dipasang_di_pop_pusat(): void
    {
        $pusat = Pop::factory()->create(['type' => 'pusat']);
        $item = $this->item('RACK-PUSAT-DITOLAK', InfrastructureLocationKind::POP);

        $this->expectException(\InvalidArgumentException::class);
        app(InventoryService::class)->assertSerialItemFitsLocation(
            $item,
            app(InfrastructureLocationResolver::class)->forPop($pusat)
        );
    }

    #[Test]
    public function olt_dengan_slot_dikosongkan_memasang_aset_di_olt(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $item = $this->item('OLT-ASET', InfrastructureLocationKind::NODE);
        $item->update(['infrastructure_node_type_id' => $this->oltA->node_type_id]);
        $serial = $this->serial($item, 'SN-OLT');

        $this->submit($task, [$this->row('install', [...$this->miniPath(), 'loc_device' => $this->oltA->id, 'loc_slot' => 'none'], ['serial_id' => $serial->id])])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame($this->oltA->id, $serial->fresh()->current_network_node_id);
        $this->assertSame($this->oltA->id, TaskInfrastructureAction::sole()->network_node_id);
    }

    /**
     * Regresi ADHOC-321 (ditemukan user 2026-11-24): Switch & SFP dari
     * `ItemSeeder` dulu `company_asset` ("Alat Kerja") TANPA posisi
     * pemasangan → ditolak di Laporan Infrastruktur. Dijalankan ulang di
     * atas data lama juga harus memperbaikinya (seeder idempotent). Mode
     * `company_asset` kemudian dihapus dari enum — baris lama dibuat lewat
     * query mentah.
     */
    #[Test]
    public function switch_dan_sfp_dari_seeder_bisa_dipasang_lewat_laporan_infrastruktur(): void
    {
        DB::table('items')->insert([
            'code' => 'SFP-1G-SM', 'name' => 'SFP lama', 'unit' => 'pcs',
            'item_category_id' => ItemCategory::where('code', 'sfp_transceiver')->value('id'),
            'tracking_type' => 'serialized', 'ownership_mode' => 'company_asset',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->seed(ItemSeeder::class);

        $switchItem = Item::where('code', 'SW-TPLINK-24P')->firstOrFail();
        $sfpItem = Item::where('code', 'SFP-1G-SM')->firstOrFail();
        $this->assertSame(OwnershipMode::INFRASTRUCTURE_ASSET, $switchItem->ownership_mode);
        $this->assertSame(InfrastructureLocationKind::NODE, $switchItem->infrastructure_location_kind);
        $this->assertSame(OwnershipMode::INFRASTRUCTURE_ASSET, $sfpItem->ownership_mode);
        $this->assertSame(InfrastructureLocationKind::PORT, $sfpItem->infrastructure_location_kind);

        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $switchSerial = $this->serial($switchItem, 'SN-SWITCH-SEED');
        $sfpSerial = $this->serial($sfpItem, 'SN-SFP-SEED');
        $device = [...$this->miniPath(), 'loc_device' => $this->switchB->id];

        $this->submit($task, [
            $this->row('install', [...$device, 'loc_slot' => 'none'], ['serial_id' => $switchSerial->id]),
            $this->row('install', [...$device, 'loc_slot' => $this->switchPort->parent_id, 'loc_port' => $this->switchPort->id], ['serial_id' => $sfpSerial->id]),
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(SerialStatus::DEPLOYED, $switchSerial->fresh()->status);
        $this->assertSame($this->switchB->id, $switchSerial->fresh()->current_network_node_id);
        $this->assertSame(SerialStatus::DEPLOYED, $sfpSerial->fresh()->status);
        $this->assertSame($this->switchPort->id, $sfpSerial->fresh()->current_infrastructure_port_id);
    }

    /**
     * ADHOC-321: migrasi mengubah SEMUA barang `company_asset` (Router
     * Mikrotik, PowerBeam, Switch, SFP di data berjalan) jadi aset
     * infrastruktur — SN & posisi tidak disentuh, lalu bisa dipasang.
     */
    #[Test]
    public function migrasi_mengubah_barang_aset_perusahaan_jadi_aset_infrastruktur_yang_bisa_dipasang(): void
    {
        $categoryId = ItemCategory::where('code', 'switch_jaringan')->value('id')
            ?? ItemCategory::firstOrCreate(['code' => 'switch_jaringan'], ['name' => 'Switch', 'default_unit' => 'pcs'])->id;
        DB::table('items')->insert([
            'code' => 'SW-LAMA', 'name' => 'Switch Lama', 'unit' => 'pcs', 'item_category_id' => $categoryId,
            'tracking_type' => 'serialized', 'ownership_mode' => 'company_asset',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $legacyInstallable = $this->item('ONT-TETAP', InfrastructureLocationKind::NODE);
        DB::table('items')->where('id', $legacyInstallable->id)->update(['ownership_mode' => 'installable', 'infrastructure_location_kind' => null]);

        (require database_path('migrations/2026_11_24_143048_convert_company_asset_items_to_infrastructure_asset.php'))->up();

        $router = Item::where('code', 'SW-LAMA')->firstOrFail();
        $this->assertSame(OwnershipMode::INFRASTRUCTURE_ASSET, $router->ownership_mode);
        $this->assertNull($router->infrastructure_location_kind);
        $this->assertSame(OwnershipMode::INSTALLABLE, $legacyInstallable->refresh()->ownership_mode);
        $this->assertSame(0, DB::table('items')->where('ownership_mode', 'company_asset')->count());

        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $serial = $this->serial($router, 'SN-RTR-LAMA');
        $this->submit($task, [$this->row('install', [...$this->miniPath(), 'loc_device' => $this->switchB->id, 'loc_slot' => 'none'], ['serial_id' => $serial->id])])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame(SerialStatus::DEPLOYED, $serial->fresh()->status);
    }

    #[Test]
    public function slot_dengan_pon_dikosongkan_memasang_kartu_di_slot(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id, 'scope_device_id' => $this->oltA->id]);
        $serial = $this->serial($this->item('KARTU', InfrastructureLocationKind::SLOT), 'SN-KARTU');

        $this->submit($task, [$this->row('install', [...$this->miniPath(), 'loc_device' => $this->oltA->id, 'loc_slot' => $this->slotA1->id, 'loc_port' => 'none'], ['serial_id' => $serial->id])])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame($this->slotA1->id, $serial->fresh()->current_infrastructure_slot_id);
        $this->assertSame($this->slotA1->id, TaskInfrastructureAction::sole()->work_infrastructure_slot_id);
    }

    /**
     * ADHOC-326: meter kabel wajib punya identitas kabel. Dulu roll bisa
     * dipakai lewat "Pasang barang" tanpa tahu kabel mana — meternya cuma
     * menempel ke satu node.
     */
    #[Test]
    public function roll_kabel_lewat_pasang_barang_ditolak_wajib_lewat_pasang_kabel(): void
    {
        $task = $this->task();
        $roll = $this->roll();

        $this->assertRejected($this->submit($task, [$this->row('install', ['loc_pop' => $this->cabang->id, 'loc_mini_pop' => 'none'], [
            'roll_id' => $roll->id, 'meters' => 35,
        ])]), $task);
        $this->assertEquals(100, $roll->refresh()->length_remaining);
    }

    private function cableAB(NetworkNode $endB): InfrastructureCable
    {
        return app(InfrastructureCableService::class)->create([
            'pop_id' => $this->cabang->id, 'code' => 'DC-8C-A-'.$endB->code,
            'end_a_node_id' => $this->odpA->id, 'end_b_node_id' => $endB->id,
        ], $this->technician);
    }

    /**
     * Kasus user (TASK-20261124-000327) dengan Ruas Kabel: FOP memilih area
     * ODP A saja, teknisi melapor "Pasang kabel A → B 35 m". Kabel aktif,
     * meter milik kabel (bukan node A), ODP B jadi anak A sehingga masuk area.
     */
    #[Test]
    public function laporan_pasang_kabel_mencatat_meter_milik_kabel_dan_ujung_b_jadi_anak_a(): void
    {
        $odpB = $this->odp('ODP-B', $this->ponA11);
        $cable = $this->cableAB($odpB);
        $task = $this->task([
            'scope_mini_pop_id' => $this->miniA1->id, 'scope_device_id' => $this->oltA->id,
            'scope_slot_id' => $this->slotA1->id, 'scope_port_id' => $this->ponA11->id, 'scope_odp_id' => $this->odpA->id,
        ]);
        $roll = $this->roll();

        $this->submit($task, [$this->row('cable_install', [], [
            'infrastructure_cable_id' => $cable->id, 'roll_id' => $roll->id, 'meters' => 35,
            'work_latitude' => -7.8712345, 'work_longitude' => 111.4612345,
        ])])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertEquals(65, $roll->refresh()->length_remaining);
        $this->assertSame(CableStatus::AKTIF, $cable->refresh()->status);
        $this->assertSame($this->odpA->id, $odpB->refresh()->parent_id);

        $action = TaskInfrastructureAction::sole();
        $this->assertSame($cable->id, $action->infrastructure_cable_id);
        $this->assertSame($this->odpA->id, $action->network_node_id);
        $this->assertEquals(-7.8712345, (float) $action->work_latitude);

        $tx = InventoryTransaction::sole();
        $this->assertSame($cable->id, $tx->infrastructure_cable_id);
        $this->assertSame($this->odpA->id, $tx->to_network_node_id);
        $this->assertSame(35.0, $cable->installedMeters());
        $this->assertDatabaseHas('infrastructure_balances', ['location_key' => 'cable:'.$cable->id, 'infrastructure_cable_id' => $cable->id, 'network_node_id' => null]);
        $this->assertDatabaseMissing('infrastructure_balances', ['location_key' => 'node:'.$this->odpA->id]);
    }

    /**
     * ADHOC-332 K5: satu tarikan kabel menghabiskan dua roll → satu baris
     * "Pasang kabel" dengan dua roll. Tiap roll = transaksi & saldo sendiri
     * di kabel; perbaikan berikutnya menambah roll ketiga tanpa menghapus
     * jejak dua roll pertama.
     */
    #[Test]
    public function satu_baris_kabel_dua_roll_dan_perbaikan_tidak_menghapus_jejak_roll_lama(): void
    {
        $cable = $this->cableAB($this->odp('ODP-B', $this->ponA11));
        $task = $this->task();
        [$rollA, $rollB, $rollC] = [$this->roll(), $this->roll(), $this->roll()];

        $install = $this->row('cable_install', [], ['infrastructure_cable_id' => $cable->id, 'rolls' => [
            ['roll_id' => $rollA->id, 'meters' => 100], ['roll_id' => $rollB->id, 'meters' => 30],
        ]]);
        $this->submit($task, [$install])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertEquals(0, $rollA->refresh()->length_remaining);
        $this->assertEquals(70, $rollB->refresh()->length_remaining);
        $this->assertSame(CableStatus::AKTIF, $cable->refresh()->status);
        $action = TaskInfrastructureAction::sole();
        $this->assertCount(2, $action->transactions);
        $this->assertSame(130.0, $cable->installedMeters());

        // Kirim ulang laporan yang sama tidak memotong roll dua kali.
        $task->refresh()->update(['status' => TaskStatus::IN_PROGRESS->value]);
        $this->submit($task, [$install])->assertSessionHasNoErrors();
        $this->assertEquals(70, $rollB->refresh()->length_remaining);

        $cable->forceFill(['status' => CableStatus::GANGGUAN])->save();
        $task->refresh()->update(['status' => TaskStatus::IN_PROGRESS->value]);
        $this->submit($task, [$this->row('cable_repair', [], ['infrastructure_cable_id' => $cable->id, 'rolls' => [
            ['roll_id' => $rollC->id, 'meters' => 15],
        ]])])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(CableStatus::AKTIF, $cable->refresh()->status);
        $this->assertSame(145.0, $cable->installedMeters());
        $lots = $cable->balances()->where('qty', '>', 0)->pluck('qty', 'lot_no')->map(fn ($qty) => (float) $qty)->all();
        $this->assertEquals([$rollA->roll_code => 100.0, $rollB->roll_code => 30.0, $rollC->roll_code => 15.0], $lots);
    }

    /**
     * User 2026-12-08: pasang perangkat ber-SN sering sekalian menarik kabel.
     * Tindakan FOP "Pasang barang" menerima baris kabel tambahan — tapi kabel
     * saja (tanpa barang) tetap bukan tindakan yang ditugaskan.
     */
    #[Test]
    public function pasang_barang_boleh_sekalian_mencatat_kabel(): void
    {
        $cable = $this->cableAB($this->odp('ODP-B', $this->ponA11));
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        FopTask::where('task_id', $task->id)->update(['infra_plan_action_type' => 'install']);
        $serial = $this->serial($this->item('RACK-K', InfrastructureLocationKind::MINI_POP), 'SN-KABEL');
        $roll = $this->roll();
        $install = $this->row('install', [...$this->miniPath(), 'loc_device' => 'none'], ['serial_id' => $serial->id]);
        $pull = $this->row('cable_install', [], ['infrastructure_cable_id' => $cable->id, 'roll_id' => $roll->id, 'meters' => 20]);

        $this->submit($task, [$pull])->assertSessionHasErrors('infra_actions');
        $this->submit($task, [$install, $this->row('cable_repair', [], ['infrastructure_cable_id' => $cable->id])])
            ->assertSessionHasErrors('infra_actions');

        FopTask::where('task_id', $task->id)->update(['infra_plan_action_type' => 'replace']);
        $this->submit($task, [$pull])->assertSessionHasErrors('infra_actions');
        $this->assertSame(0, TaskInfrastructureAction::count());

        FopTask::where('task_id', $task->id)->update(['infra_plan_action_type' => 'install']);
        $this->submit($task, [$install, $pull])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(SerialStatus::DEPLOYED, $serial->refresh()->status);
        $this->assertEquals(80, $roll->refresh()->length_remaining);
        $this->assertSame(2, TaskInfrastructureAction::count());
    }

    #[Test]
    public function roll_sama_dua_kali_dalam_satu_baris_kabel_ditolak(): void
    {
        $cable = $this->cableAB($this->odp('ODP-B', $this->ponA11));
        $task = $this->task();
        $roll = $this->roll();

        $this->assertRejected($this->submit($task, [$this->row('cable_install', [], ['infrastructure_cable_id' => $cable->id, 'rolls' => [
            ['roll_id' => $roll->id, 'meters' => 10], ['roll_id' => $roll->id, 'meters' => 5],
        ]])]), $task);
        $this->assertEquals(100, $roll->refresh()->length_remaining);
    }

    #[Test]
    public function roll_kabel_tanpa_meter_ditolak(): void
    {
        $cable = $this->cableAB($this->odp('ODP-B', $this->ponA11));
        $task = $this->task();

        $this->assertRejected($this->submit($task, [$this->row('cable_install', [], ['infrastructure_cable_id' => $cable->id, 'rolls' => [
            ['roll_id' => $this->roll()->id, 'meters' => 10], ['roll_id' => $this->roll()->id, 'meters' => ''],
        ]])]), $task);
    }

    #[Test]
    public function ujung_kabel_di_luar_area_task_ditolak_tanpa_memotong_roll(): void
    {
        // OLT di Mini POP lain tidak bisa jadi anak ODP (aturan tipe) → tetap
        // di luar area Mini POP 1 → seluruh laporan rollback.
        $outside = $this->node('olt_chassis', $this->miniA2, 'OLT-M2');
        $cable = $this->cableAB($outside);
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $roll = $this->roll();

        $this->assertRejected($this->submit($task, [$this->row('cable_install', [], [
            'infrastructure_cable_id' => $cable->id, 'roll_id' => $roll->id, 'meters' => 10,
        ])]), $task);
        $this->assertEquals(100, $roll->refresh()->length_remaining);
        $this->assertSame(CableStatus::RENCANA, $cable->refresh()->status);
    }

    #[Test]
    public function akar_scope_null_ditolak(): void
    {
        $task = $this->task();

        $this->assertRejected($this->submit($task, [$this->row('install', ['loc_pop' => 'none'], [
            'roll_id' => $this->roll()->id, 'meters' => 10,
        ])]), $task);
    }

    #[Test]
    public function akar_scope_mini_pop_tidak_boleh_dikosongkan(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);

        $this->assertRejected($this->submit($task, [$this->row('install', ['loc_pop' => $this->cabang->id, 'loc_mini_pop' => 'none'], [
            'roll_id' => $this->roll()->id, 'meters' => 10,
        ])]), $task);
    }

    #[Test]
    public function anak_yang_dipaksa_setelah_dikosongkan_ditolak(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $serial = $this->serial($this->item('KARTU-P', InfrastructureLocationKind::SLOT), 'SN-PAKSA');

        $this->assertRejected($this->submit($task, [$this->row('install', [...$this->miniPath(), 'loc_device' => 'none', 'loc_slot' => $this->slotA1->id], ['serial_id' => $serial->id])]), $task);
        $this->assertSame(SerialStatus::ISSUED, $serial->fresh()->status);
    }

    #[Test]
    public function belum_dipilih_bukan_izin_memasang_di_induk(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $serial = $this->serial($this->item('RACK-B', InfrastructureLocationKind::MINI_POP), 'SN-BELUM');

        $this->assertRejected($this->submit($task, [$this->row('install', $this->miniPath(), ['serial_id' => $serial->id])]), $task);
    }

    #[Test]
    public function odp_di_bawah_switch_ditolak(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);

        $this->assertRejected($this->submit($task, [$this->row('inspect', [...$this->miniPath(),
            'loc_device' => $this->switchB->id, 'loc_slot' => $this->switchPort->parent_id,
            'loc_port' => $this->switchPort->id, 'loc_odp' => $this->odpA->id,
        ])]), $task);
    }

    #[Test]
    public function jalur_switch_berhenti_di_port(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);

        $this->submit($task, [$this->row('inspect', [...$this->miniPath(),
            'loc_device' => $this->switchB->id, 'loc_slot' => $this->switchPort->parent_id, 'loc_port' => $this->switchPort->id,
        ], ['result_note' => 'Link normal'])])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame($this->switchPort->id, TaskInfrastructureAction::sole()->work_infrastructure_port_id);
    }

    #[Test]
    public function olt_saudara_dalam_task_olt_a_ditolak(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id, 'scope_device_id' => $this->oltA->id]);

        $this->assertRejected($this->submit($task, [$this->row('inspect', [...$this->miniPath(), 'loc_device' => $this->oltB->id, 'loc_slot' => 'none'])]), $task);
        $this->assertRejected($this->submit($task, [$this->row('inspect', [...$this->miniPath(), 'loc_device' => 'none'])]), $task);
    }

    #[Test]
    public function id_global_sah_tetapi_bukan_anak_induk_terpilih_ditolak(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);

        $this->assertRejected($this->submit($task, [$this->row('inspect', [...$this->miniPath(),
            'loc_device' => $this->oltB->id, 'loc_slot' => $this->slotA1->id, 'loc_port' => 'none',
        ])]), $task);
    }

    #[Test]
    public function dua_baris_sah_pada_turunan_berbeda_tercatat_masing_masing(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $rack = $this->serial($this->item('RACK-2', InfrastructureLocationKind::MINI_POP), 'SN-RACK-2');
        $card = $this->serial($this->item('KARTU-2', InfrastructureLocationKind::SLOT), 'SN-KARTU-2');

        $this->submit($task, [
            $this->row('install', [...$this->miniPath(), 'loc_device' => 'none'], ['serial_id' => $rack->id]),
            $this->row('install', [...$this->miniPath(), 'loc_device' => $this->oltA->id, 'loc_slot' => $this->slotA2->id, 'loc_port' => 'none'], ['serial_id' => $card->id]),
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame($this->miniA1->id, $rack->fresh()->current_mini_pop_id);
        $this->assertSame($this->slotA2->id, $card->fresh()->current_infrastructure_slot_id);
        $this->assertSame(2, TaskInfrastructureAction::count());
    }

    #[Test]
    public function satu_baris_gagal_membatalkan_seluruh_laporan(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $rack = $this->serial($this->item('RACK-3', InfrastructureLocationKind::MINI_POP), 'SN-RACK-3');

        $this->assertRejected($this->submit($task, [
            $this->row('install', [...$this->miniPath(), 'loc_device' => 'none'], ['serial_id' => $rack->id]),
            $this->row('inspect', ['loc_pop' => $this->cabang->id, 'loc_mini_pop' => $this->miniA2->id, 'loc_device' => 'none']),
        ]), $task);
        $this->assertSame(SerialStatus::ISSUED, $rack->fresh()->status);
    }

    #[Test]
    public function sn_lama_milik_slot_saudara_tidak_bisa_dicabut(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $card = $this->serial($this->item('KARTU-4', InfrastructureLocationKind::SLOT), 'SN-SLOT2');
        $fopTask = FopTask::where('task_id', $task->id)->sole();
        app(InventoryService::class)->deploySerialAt($card, app(InfrastructureLocationResolver::class)->forSlot($this->slotA2), $fopTask, [$this->technician], $this->technician);
        InventoryTransaction::query()->delete();

        $this->assertRejected($this->submit($task, [$this->row('retrieve', [...$this->miniPath(), 'loc_device' => $this->oltA->id, 'loc_slot' => $this->slotA1->id, 'loc_port' => 'none'], ['old_serial_id' => $card->id])]), $task);
        $this->assertSame($this->slotA2->id, $card->fresh()->current_infrastructure_slot_id);
    }

    #[Test]
    public function sn_baru_di_luar_custody_tim_ditolak(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $serial = $this->serial($this->item('RACK-5', InfrastructureLocationKind::MINI_POP), 'SN-ORANG-LAIN', User::factory()->create());

        $this->assertRejected($this->submit($task, [$this->row('install', [...$this->miniPath(), 'loc_device' => 'none'], ['serial_id' => $serial->id])]), $task);
    }

    #[Test]
    public function item_tidak_kompatibel_dengan_lokasi_ditolak(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $card = $this->serial($this->item('KARTU-6', InfrastructureLocationKind::SLOT), 'SN-KARTU-6');

        $this->assertRejected($this->submit($task, [$this->row('install', [...$this->miniPath(), 'loc_device' => 'none'], ['serial_id' => $card->id])]), $task);
        $this->assertSame(SerialStatus::ISSUED, $card->fresh()->status);
    }

    #[Test]
    public function kirim_ulang_kunci_sama_tidak_memotong_roll_lagi(): void
    {
        $cable = $this->cableAB($this->odp('ODP-B', $this->ponA11));
        $task = $this->task();
        $roll = $this->roll();
        $row = $this->row('cable_install', [], ['infrastructure_cable_id' => $cable->id, 'roll_id' => $roll->id, 'meters' => 20]);

        $this->submit($task, [$row])->assertSessionHasNoErrors();
        $task->refresh()->update(['status' => TaskStatus::IN_PROGRESS->value]);
        $this->submit($task, [$row])->assertSessionHasNoErrors();

        $this->assertEquals(80, $roll->refresh()->length_remaining);
        $this->assertSame(1, InventoryTransaction::where('type', InventoryTransactionType::DEPLOY->value)->count());
    }

    #[Test]
    public function koreksi_material_ke_lokasi_di_luar_scope_ditolak(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $fopTask = FopTask::where('task_id', $task->id)->sole();
        $source = app(InventoryService::class)->consumeInfrastructureRoll(
            $this->roll(), 30, app(InfrastructureLocationResolver::class)->forPop($this->miniA1), [$this->technician], $fopTask, $this->technician
        );
        $outside = $this->node('odp', $this->miniA2, 'ODP-LUAR');

        $this->actingAs($this->technician)->post(route('tasks.maintenance.store', $task), [
            'kendala_teknis' => 'Koreksi lokasi.',
            'infra_material_action' => 'correct',
            'infra_material_source_transaction_id' => $source->id,
            'infra_material_qty' => 30,
            'infra_material_reason' => 'Salah lokasi',
            'infra_target_network_node_id' => $outside->id,
        ])->assertSessionHasErrors('infra_target_network_node_id');

        $this->assertSame(0, InventoryTransaction::where('type', InventoryTransactionType::ADJUSTMENT->value)->count());
    }

    #[Test]
    public function oreq_tidak_lagi_menerima_baris_aksi_walau_inspeksi_tanpa_lokasi(): void
    {
        // Dulu O-REQ boleh inspeksi tanpa lokasi lewat baris aksi. Sejak
        // 2026-11-17 laporan O-REQ cuma Ringkasan + Bukti & alat kerja.
        $task = $this->task([], TaskType::OREQ);

        $response = $this->submit($task, [$this->row('inspect', [], ['result_note' => 'Cek dokumen kantor'])]);

        $response->assertSessionHasErrors('infra_actions');
        $this->assertRejected($response, $task);
    }

    #[Test]
    public function aktor_tanpa_scope_cabang_ditolak(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $teknisi = Role::where('code', 'teknisi')->firstOrFail();
        $outsider = User::factory()->create(['role_id' => $teknisi->id]);
        $scope = $outsider->roleScopes()->create(['role_id' => $teknisi->id, 'scope_type' => ScopeType::SELECTED_POP]);
        UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => Pop::factory()->create(['type' => 'cabang'])->id]);
        $task->teamMembers()->create(['user_id' => $outsider->id, 'role_in_task' => 'member']);

        $response = $this->actingAs($outsider)->post(route('tasks.maintenance.store', $task), [
            'kendala_teknis' => 'Di luar scope.',
            'infra_actions' => [$this->row('inspect', [...$this->miniPath(), 'loc_device' => 'none'])],
        ]);

        $this->assertRejected($response, $task);
    }

    /**
     * Regresi ADHOC-302: di mode hierarki `network_node_id` baris selalu
     * kosong, jadi dulu "Node tujuan" di form kosong permanen dan sambung
     * port dari laporan tidak pernah sampai ke server. Test JS menjaga sisi
     * form; test ini menjaga jalur server end-to-end — node asal diambil dari
     * lokasi terdalam (`loc_odp`), bukan dari `network_node_id`.
     */
    #[Test]
    public function sambung_port_mode_hierarki_tersimpan_dari_lokasi_terdalam(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $child = NetworkNode::factory()->child($this->odpA)->create(['code' => 'ODP-A-ANAK', 'name' => 'ODP-A-ANAK']);
        $sourcePort = NetworkNodePort::create(['network_node_id' => $this->odpA->id, 'number' => 1, 'is_used' => false]);
        $targetPort = NetworkNodePort::create(['network_node_id' => $child->id, 'number' => 1, 'is_used' => false]);
        $location = [
            ...$this->miniPath(), 'loc_device' => $this->oltA->id, 'loc_slot' => $this->slotA1->id,
            'loc_port' => $this->ponA11->id, 'loc_odp' => $this->odpA->id,
        ];

        $this->submit($task, [$this->row('port_connect', $location, [
            'port_id' => $sourcePort->id, 'target_node_id' => $child->id, 'target_port_id' => $targetPort->id,
        ])])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertDatabaseHas('network_port_assignments', [
            'network_node_port_id' => $sourcePort->id, 'target_node_id' => $child->id,
            'target_port_id' => $targetPort->id, 'active_key' => 1,
        ]);
        $this->assertTrue($sourcePort->refresh()->is_used);
        $this->assertTrue($targetPort->refresh()->is_used);
    }

    private function odp(string $code, NetworkNode $parent): NetworkNode
    {
        return NetworkNode::factory()->child($parent)->create([
            'node_type_id' => NetworkNodeType::where('code', 'odp')->firstOrFail()->id, 'code' => $code, 'name' => $code,
        ]);
    }

    /**
     * @return array<string, int|string>
     */
    private function odpLocation(NetworkNode $odp): array
    {
        return [
            ...$this->miniPath(), 'loc_device' => $this->oltA->id, 'loc_slot' => $this->slotA1->id,
            'loc_port' => $this->ponA11->id, 'loc_odp' => $odp->id,
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function areaSambungOdp(): array
    {
        return ['area ODP asal saja' => ['odp'], 'area PON' => ['pon']];
    }

    /**
     * Temuan user 2026-11-25 (TASK-20261124-000327 s/d 331): FOP ingin
     * menyambung kabel ODP A → ODP B (bersaudara di PON 1). Ditolak di area
     * PON, Slot, OLT, Mini POP, sampai Cabang — sambung port mensyaratkan
     * tujuan = anak langsung, sementara Master Node melarang ODP di bawah ODP.
     * Sekarang ODP B diadopsi jadi anak ODP A (ODP bertingkat, ADHOC-325),
     * dan cukup area "ODP A" yang dipilih FOP.
     */
    #[Test]
    #[DataProvider('areaSambungOdp')]
    public function sambung_kabel_odp_ke_odp_satu_pon_menjadikan_tujuan_anak_odp_asal(string $area): void
    {
        $scope = [
            'scope_mini_pop_id' => $this->miniA1->id, 'scope_device_id' => $this->oltA->id,
            'scope_slot_id' => $this->slotA1->id, 'scope_port_id' => $this->ponA11->id,
        ] + ($area === 'odp' ? ['scope_odp_id' => $this->odpA->id] : []);
        $task = $this->task($scope);
        $odpB = $this->odp('ODP-B', $this->ponA11);
        $sourcePort = NetworkNodePort::create(['network_node_id' => $this->odpA->id, 'number' => 3, 'is_used' => false]);
        $targetPort = NetworkNodePort::create(['network_node_id' => $odpB->id, 'number' => 1, 'is_used' => false]);

        $this->submit($task, [$this->row('port_connect', $this->odpLocation($this->odpA), [
            'port_id' => $sourcePort->id, 'target_node_id' => $odpB->id, 'target_port_id' => $targetPort->id,
        ])])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $odpB->refresh();
        $this->assertSame($this->odpA->id, $odpB->parent_id, 'ODP B kini disuplai ODP A.');
        $this->assertStringStartsWith($this->odpA->refresh()->path, $odpB->path);
        $this->assertSame($this->ponA11->id, $odpB->uplinkPon()?->id);
        $this->assertDatabaseHas('network_port_assignments', [
            'network_node_port_id' => $sourcePort->id, 'target_node_id' => $odpB->id, 'target_port_id' => $targetPort->id, 'active_key' => 1,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'move', 'auditable_id' => $odpB->id, 'user_id' => $this->technician->id]);
    }

    #[Test]
    public function sambung_kabel_odp_ditolak_bila_odp_tujuan_sudah_disuplai_kabel_lain(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $odpC = $this->odp('ODP-C', $this->ponA11);
        $odpB = $this->odp('ODP-B', $odpC);
        app(NetworkPortAssignmentService::class)->assignNode(
            NetworkNodePort::create(['network_node_id' => $odpC->id, 'number' => 1, 'is_used' => false]), $odpB, $this->technician,
        );
        $sourcePort = NetworkNodePort::create(['network_node_id' => $this->odpA->id, 'number' => 3, 'is_used' => false]);
        $targetPort = NetworkNodePort::create(['network_node_id' => $odpB->id, 'number' => 1, 'is_used' => false]);

        $this->assertRejected($this->submit($task, [$this->row('port_connect', $this->odpLocation($this->odpA), [
            'port_id' => $sourcePort->id, 'target_node_id' => $odpB->id, 'target_port_id' => $targetPort->id,
        ])]), $task);
        $this->assertSame($odpC->id, $odpB->refresh()->parent_id);
    }

    #[Test]
    public function sambung_kabel_odp_ditolak_ke_odp_pon_lain_atau_ke_leluhurnya_sendiri(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $ponLain = NetworkNode::factory()->pon($this->slotA1, 2)->create();
        $odpLain = $this->odp('ODP-PON2', $ponLain);
        $odpAnak = $this->odp('ODP-A-1', $this->odpA);
        $portAnak = NetworkNodePort::create(['network_node_id' => $odpAnak->id, 'number' => 1, 'is_used' => false]);
        $sourcePort = NetworkNodePort::create(['network_node_id' => $this->odpA->id, 'number' => 3, 'is_used' => false]);
        $portLain = NetworkNodePort::create(['network_node_id' => $odpLain->id, 'number' => 1, 'is_used' => false]);
        $portA = NetworkNodePort::create(['network_node_id' => $this->odpA->id, 'number' => 4, 'is_used' => false]);

        $this->assertRejected($this->submit($task, [$this->row('port_connect', $this->odpLocation($this->odpA), [
            'port_id' => $sourcePort->id, 'target_node_id' => $odpLain->id, 'target_port_id' => $portLain->id,
        ])]), $task);
        $this->assertSame($ponLain->id, $odpLain->refresh()->parent_id);

        // ODP-A-1 → ODP-A (leluhurnya) = siklus.
        $this->assertRejected($this->submit($task, [$this->row('port_connect', $this->odpLocation($odpAnak), [
            'port_id' => $portAnak->id, 'target_node_id' => $this->odpA->id, 'target_port_id' => $portA->id,
        ])]), $task);
        $this->assertSame($this->ponA11->id, $this->odpA->refresh()->parent_id);
    }

    #[Test]
    public function odp_satu_pon_ditawarkan_sebagai_tujuan_sambung_dengan_tanda_pindah_induk(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $odpB = $this->odp('ODP-B', $this->ponA11);
        $ponLain = NetworkNode::factory()->pon($this->slotA1, 2)->create();
        $this->odp('ODP-PON2', $ponLain);

        $children = $this->actingAs($this->technician)
            ->getJson(route('tasks.infrastructure.location-assets', [$task, 'kind' => 'node', 'id' => $this->odpA->id]))
            ->assertOk()->json('children');

        $this->assertSame([$odpB->id], array_column($children, 'id'), 'Hanya ODP satu PON, bukan ODP PON lain.');
        $this->assertTrue($children[0]['moves']);
    }

    /**
     * ODP bertingkat tetap utuh di seluruh alur: jadi area kerja FOP, opsi
     * dropdown ODP di bawah PON, dan pelanggannya memakai kapasitas PON
     * pemasok (dulu hanya anak langsung PON yang dihitung).
     */
    #[Test]
    public function odp_bertingkat_jadi_area_kerja_opsi_odp_dan_dihitung_kapasitas_pon(): void
    {
        $odpB = $this->odp('ODP-B', $this->odpA);
        $scopes = app(FopTaskInfrastructureScopeService::class);
        $root = $scopes->resolveRequestedRoot($this->cabang, [
            'scope_mini_pop_id' => $this->miniA1->id, 'scope_device_id' => $this->oltA->id,
            'scope_slot_id' => $this->slotA1->id, 'scope_port_id' => $this->ponA11->id, 'scope_odp_id' => $odpB->id,
        ]);
        $this->assertSame($odpB->id, $root->id);

        $options = app(InfrastructureLocationOptionsService::class)->forScopeForm(
            $this->cabang, User::factory()->create(['role_id' => Role::where('code', 'owner')->firstOrFail()->id]), 'odp', $this->ponA11->id,
        );
        $this->assertEqualsCanonicalizing([$this->odpA->id, $odpB->id], array_column($options['options'], 'id'));

        $customer = Customer::factory()->create(['pop_id' => $this->cabang->id]);
        NetworkPortAssignment::create([
            'network_node_port_id' => NetworkNodePort::create(['network_node_id' => $odpB->id, 'number' => 1, 'is_used' => true])->id,
            'customer_id' => $customer->id, 'active_key' => 1, 'assigned_at' => now(), 'assigned_by' => $this->technician->id,
        ]);
        $capacity = app(PonCapacityService::class);
        $this->assertSame(1, $capacity->summary($this->ponA11->refresh())['used']);
        $this->assertSame(1, $capacity->summaries([$this->ponA11->refresh()])[$this->ponA11->id]['used']);
    }

    #[Test]
    public function sambung_port_mode_hierarki_menolak_port_milik_node_lain(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $child = NetworkNode::factory()->child($this->odpA)->create(['code' => 'ODP-A-ANAK', 'name' => 'ODP-A-ANAK']);
        $portDiOlt = NetworkNodePort::create(['network_node_id' => $this->oltA->id, 'number' => 1, 'is_used' => false]);
        $targetPort = NetworkNodePort::create(['network_node_id' => $child->id, 'number' => 1, 'is_used' => false]);
        $location = [
            ...$this->miniPath(), 'loc_device' => $this->oltA->id, 'loc_slot' => $this->slotA1->id,
            'loc_port' => $this->ponA11->id, 'loc_odp' => $this->odpA->id,
        ];

        $this->assertRejected($this->submit($task, [$this->row('port_connect', $location, [
            'port_id' => $portDiOlt->id, 'target_node_id' => $child->id, 'target_port_id' => $targetPort->id,
        ])]), $task);
        $this->assertDatabaseCount('network_port_assignments', 0);
        $this->assertFalse($portDiOlt->refresh()->is_used);
    }

    /**
     * L2 analisa skala 10k (ADHOC-318): "Cari lokasi" mengembalikan jalur
     * `loc_*` lengkap sampai ODP supaya form mengisi semua tingkat sekali
     * klik — dibatasi akar scope task, sama dengan validasi simpan.
     */
    #[Test]
    public function cari_lokasi_laporan_mengisi_jalur_lengkap_dan_dibatasi_scope_task(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);

        $options = $this->actingAs($this->technician)
            ->getJson(route('tasks.infrastructure.location-search', [$task, 'q' => 'ODP-A']))
            ->assertOk()->json('options');

        $this->assertSame([$this->odpA->id], array_column($options, 'id'));
        $path = $options[0]['path'];
        $this->assertSame(['pop', 'mini_pop', 'device', 'slot', 'port', 'odp'], array_keys($path));
        $this->assertSame($this->ponA11->id, $path['port']['id']);
        $this->assertSame($this->odpA->id, $path['odp']['id']);

        // Jalur hasil pencarian langsung diterima parser simpan.
        $location = collect($path)->mapWithKeys(fn (array $level, string $key): array => ["loc_{$key}" => $level['id']])->all();
        $this->submit($task, [$this->row('inspect', $location, ['result_note' => 'Normal'])])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        // Scope task OLT-B: ODP di bawah OLT-A tidak muncul.
        $taskOltB = $this->task(['scope_mini_pop_id' => $this->miniA1->id, 'scope_device_id' => $this->oltB->id]);
        $this->actingAs($this->technician)
            ->getJson(route('tasks.infrastructure.location-search', [$taskOltB, 'q' => 'ODP-A']))
            ->assertOk()->assertJsonPath('options', []);
    }

    /**
     * Regresi review ADHOC-318: dulu "Cari lokasi" mengambil 20 baris
     * dulu baru menyaring scope POP teknisi di PHP — teknisi ber-scope
     * sempit bisa dapat hasil kosong walau titik miliknya cocok.
     */
    #[Test]
    public function cari_lokasi_tidak_kosong_untuk_teknisi_ber_scope_sempit_walau_banyak_titik_lain_cocok(): void
    {
        $task = $this->task();
        $teknisi = Role::where('code', 'teknisi')->firstOrFail();
        $narrow = User::factory()->create(['role_id' => $teknisi->id]);
        $scope = $narrow->roleScopes()->create(['role_id' => $teknisi->id, 'scope_type' => ScopeType::SELECTED_POP]);
        UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $this->miniA2->id]);
        $task->teamMembers()->create(['user_id' => $narrow->id, 'role_in_task' => 'member']);

        foreach (range(1, 21) as $number) {
            $this->node('odp', $this->miniA1, sprintf('ODP-CARI-%02d', $number));
        }
        $mine = $this->node('odp', $this->miniA2, 'ODP-CARI-99');

        $this->actingAs($narrow)
            ->getJson(route('tasks.infrastructure.location-search', [$task, 'q' => 'ODP-CARI', 'any' => 1]))
            ->assertOk()
            ->assertJsonPath('options.0.id', $mine->id)
            ->assertJsonCount(1, 'options');
    }

    #[Test]
    public function aset_lokasi_memuat_port_dan_node_anak_untuk_sambung_port(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $child = NetworkNode::factory()->child($this->odpA)->create(['code' => 'ODP-A-ANAK', 'name' => 'Anak']);
        $sourcePort = NetworkNodePort::create(['network_node_id' => $this->odpA->id, 'number' => 1, 'is_used' => false]);
        $targetPort = NetworkNodePort::create(['network_node_id' => $child->id, 'number' => 2, 'is_used' => true]);

        $assets = $this->actingAs($this->technician)
            ->getJson(route('tasks.infrastructure.location-assets', [$task, 'kind' => 'node', 'id' => $this->odpA->id]))
            ->assertOk()->json();

        $this->assertSame([['id' => $sourcePort->id, 'label' => '1', 'used' => false]], $assets['ports']);
        $this->assertSame($child->id, $assets['children'][0]['id']);
        $this->assertSame([['id' => $targetPort->id, 'label' => '2', 'used' => true]], $assets['children'][0]['ports']);
    }

    #[Test]
    public function halaman_laporan_tidak_lagi_menanam_seluruh_node_dan_riwayat_cabang(): void
    {
        $this->withoutVite();
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $this->node('odp', $this->miniA2, 'ODP-RAHASIA-JAUH');

        $this->actingAs($this->technician)->get(route('tasks.maintenance.report', $task))
            ->assertOk()
            ->assertSee('Lokasi kerja')
            ->assertSee('Cari lokasi')
            ->assertDontSee('ODP-RAHASIA-JAUH')
            ->assertDontSee('ODP-A');
    }

    #[Test]
    public function dropdown_sn_laporan_infra_membawa_nama_kategori_barang_untuk_pengelompokan(): void
    {
        $this->withoutVite();
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $this->serial($this->item('RTR-KAT', InfrastructureLocationKind::NODE, 'kategori_router_uji'), 'SN-RTR-KAT');
        ItemCategory::where('code', 'kategori_router_uji')->update(['name' => 'KategoriRouterUji']);

        $response = $this->actingAs($this->technician)->get(route('tasks.maintenance.report', $task))
            ->assertOk()
            ->assertSee('KategoriRouterUji')
            ->assertSee('Kategori barang')
            ->assertSee('serialCategoriesFor(row)', false)
            ->assertSee('serialsInCategory(row)', false);

        $serial = $response->viewData('eligibleInfraSerials')->sole();
        $this->assertTrue($serial->item->relationLoaded('category'), 'Kategori wajib di-eager-load (hindari N+1 per SN).');
    }

    #[Test]
    public function sumber_koreksi_material_dicari_dan_dibatasi_cabang_task(): void
    {
        $task = $this->task(['scope_mini_pop_id' => $this->miniA1->id]);
        $fopTask = FopTask::where('task_id', $task->id)->sole();
        $source = app(InventoryService::class)->consumeInfrastructureRoll(
            $this->roll(), 12, app(InfrastructureLocationResolver::class)->forNode($this->odpA), [$this->technician], $fopTask, $this->technician
        );

        $url = fn (array $query) => route('tasks.infrastructure.material-sources', [$task, ...$query]);
        $this->actingAs($this->technician)->getJson($url([]))->assertOk()
            ->assertJsonPath('options.0.id', $source->id);
        $this->actingAs($this->technician)->getJson($url(['q' => 'ODP-A']))->assertOk()
            ->assertJsonPath('options.0.id', $source->id);
        $this->actingAs($this->technician)->getJson($url(['q' => 'tidak-ada-apa-apa']))->assertOk()
            ->assertJsonPath('options', []);
    }

    #[Test]
    public function bongkar_kabel_lewat_laporan_menandai_kabel_dibongkar(): void
    {
        $cable = $this->cableAB($this->odp('ODP-B', $this->ponA11));
        $task = $this->task();

        $this->submit($task, [$this->row('cable_dismantle', [], ['infrastructure_cable_id' => $cable->id])])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(CableStatus::DIBONGKAR, $cable->refresh()->status);
        $this->assertSame('cable_dismantle', TaskInfrastructureAction::sole()->action_type);
    }

    /**
     * User 2026-12-08 (opsi B): meter yang kembali dari bongkaran diisi di
     * laporan bongkar itu juga — dulu harus task "Cabut material" kedua, dan
     * kalau lupa meternya menggantung di kabel yang sudah tidak ada.
     */
    #[Test]
    public function bongkar_kabel_dengan_meter_kembali_masuk_antrian_periksa_gudang(): void
    {
        $cable = $this->cableAB($this->odp('ODP-B', $this->ponA11));
        $task = $this->task();
        [$rollA, $rollB] = [$this->roll(), $this->roll()];
        $this->submit($task, [$this->row('cable_install', [], ['infrastructure_cable_id' => $cable->id, 'rolls' => [
            ['roll_id' => $rollA->id, 'meters' => 40], ['roll_id' => $rollB->id, 'meters' => 30],
        ]])])->assertSessionHasNoErrors()->assertSessionMissing('error');
        // Roll A dipakai dua kali → dua transaksi pasang untuk satu roll.
        $task->refresh()->update(['status' => TaskStatus::IN_PROGRESS->value]);
        $this->submit($task, [$this->row('cable_repair', [], ['infrastructure_cable_id' => $cable->id, 'rolls' => [
            ['roll_id' => $rollA->id, 'meters' => 15],
        ]])])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $task->refresh()->update(['status' => TaskStatus::IN_PROGRESS->value]);
        $this->actingAs($this->technician)->get(route('tasks.maintenance.report', $task))->assertOk()
            ->assertViewHas('infraCableStock', fn ($stock) => collect($stock[$cable->id])->pluck('meters', 'roll_id')->all()
                === [$rollA->id => 55.0, $rollB->id => 30.0]);

        $dismantle = $this->row('cable_dismantle', [], ['infrastructure_cable_id' => $cable->id, 'returns' => [
            ['roll_id' => $rollA->id, 'meters' => 50], ['roll_id' => $rollB->id, 'meters' => ''],
        ]]);
        $this->submit($task, [$dismantle])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(CableStatus::DIBONGKAR, $cable->refresh()->status);
        $recoveries = InfrastructureRecovery::query()->orderBy('id')->get();
        $this->assertSame([40.0, 10.0], $recoveries->map(fn ($recovery) => (float) $recovery->qty)->all());
        $this->assertSame(['pending_inspection'], $recoveries->pluck('status')->unique()->all());
        $this->assertSame([$this->technician->id], $recoveries->pluck('technician_id')->unique()->all());
        // Sisa yang tidak dilaporkan kembali tetap tercatat di kabel.
        $this->assertSame(35.0, $cable->installedMeters());

        // Kirim ulang tidak mencabut dua kali.
        $task->refresh()->update(['status' => TaskStatus::IN_PROGRESS->value]);
        $this->submit($task, [$dismantle])->assertSessionHasNoErrors();
        $this->assertSame(2, InfrastructureRecovery::count());

        // Pilihan catatan asal hanya terbuka selama task masih bisa dilaporkan.
        $task->refresh()->update(['status' => TaskStatus::IN_PROGRESS->value]);
        $this->actingAs($this->technician)->getJson(route('tasks.infrastructure.material-sources', [$task, 'q' => $cable->code]))
            ->assertOk()->assertJsonPath('options.0.label', fn (string $label) => str_contains($label, 'Kabel '.$cable->code));
        $this->loginAsAdmin();
        $this->get(route('warehouse.infrastructure-recoveries.index'))->assertOk()->assertSee('Kabel '.$cable->code);
        $this->get(route('warehouse.infrastructure-recoveries.show', $recoveries[0]))->assertOk()->assertSee('Kabel '.$cable->code);
    }

    #[Test]
    public function meter_kembali_melebihi_catatan_kabel_atau_roll_asing_ditolak_utuh(): void
    {
        $cable = $this->cableAB($this->odp('ODP-B', $this->ponA11));
        $task = $this->task();
        [$rollA, $foreign] = [$this->roll(), $this->roll()];
        $this->submit($task, [$this->row('cable_install', [], ['infrastructure_cable_id' => $cable->id, 'roll_id' => $rollA->id, 'meters' => 20])])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        foreach ([
            [['roll_id' => $rollA->id, 'meters' => 21]],
            [['roll_id' => $foreign->id, 'meters' => 1]],
            [['roll_id' => $rollA->id, 'meters' => 5], ['roll_id' => $rollA->id, 'meters' => 5]],
        ] as $returns) {
            $task->refresh()->update(['status' => TaskStatus::IN_PROGRESS->value]);
            $response = $this->submit($task, [$this->row('cable_dismantle', [], ['infrastructure_cable_id' => $cable->id, 'returns' => $returns])]);
            $session = $response->baseResponse->getSession();
            $this->assertTrue($session->has('errors') || $session->has('error'));
            $this->assertSame(CableStatus::AKTIF, $cable->refresh()->status);
            $this->assertSame(0, InfrastructureRecovery::count());
            $session->forget(['errors', 'error']);
        }
    }

    /**
     * ADHOC-330 — alur paling sering: FO putus. Request di bawah PERSIS isian
     * yang dikirim browser untuk baris "Perbaikan kabel" hasil rencana FOP
     * (ditangkap dari Chromium): roll/meter/GPS/catatan ikut terkirim KOSONG
     * dan ringkasan disusun otomatis. Teknisi cukup Tinjau → Kirim.
     */
    #[Test]
    public function laporan_fo_putus_dari_rencana_fop_diterima_persis_seperti_isian_browser(): void
    {
        $cable = $this->cableAB($this->odp('ODP-B', $this->ponA11));
        $cable->forceFill(['status' => CableStatus::GANGGUAN])->save();
        $task = $this->task();

        $this->actingAs($this->technician)->post(route('tasks.maintenance.store', $task), [
            'kendala_teknis' => "Perbaikan kabel: Kabel {$cable->code} · ODP-A → ODP-B.",
            'infra_actions' => [[
                'action_key' => (string) Str::uuid(), 'action_type' => 'cable_repair',
                'infrastructure_cable_id' => (string) $cable->id,
                'roll_id' => '', 'meters' => '', 'work_latitude' => '', 'work_longitude' => '', 'result_note' => '',
            ]],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(CableStatus::AKTIF, $cable->refresh()->status);
        $this->assertSame('cable_repair', TaskInfrastructureAction::sole()->action_type);
        $this->assertSame(0, InventoryTransaction::count(), 'Perbaikan tanpa roll tidak memotong stok.');
        $this->assertNotSame(TaskStatus::IN_PROGRESS, $task->refresh()->status);
    }

    /**
     * Perbaikan kabel yang belum terpasang pasti ditolak saat laporan dikirim
     * — jadi FOP ditolak lebih dulu saat merencanakannya, bukan teknisi yang
     * tahu belakangan di lapangan.
     */
    #[Test]
    public function fop_tidak_bisa_merencanakan_perbaikan_kabel_yang_belum_terpasang(): void
    {
        $cable = $this->cableAB($this->odp('ODP-B', $this->ponA11));
        $this->assertFalse($cable->status->isInstalled());
        $fopTask = FopTask::where('task_id', $this->task()->id)->firstOrFail();
        $plans = app(FopTaskInfrastructurePlanService::class);

        try {
            $plans->apply($fopTask, ['infra_plan_mode' => 'single_action', 'infra_plan_action_type' => 'cable_repair', 'scope_infrastructure_cable_id' => $cable->id]);
            $this->fail('Rencana perbaikan kabel belum terpasang harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('infra_plan_action_type', $e->errors());
        }

        // Pasang kabel pada kabel yang sama boleh direncanakan.
        $plans->apply($fopTask, ['infra_plan_mode' => 'single_action', 'infra_plan_action_type' => 'cable_install', 'scope_infrastructure_cable_id' => $cable->id]);
        $this->assertSame('cable_install', $fopTask->infra_plan_action_type);
    }
}
