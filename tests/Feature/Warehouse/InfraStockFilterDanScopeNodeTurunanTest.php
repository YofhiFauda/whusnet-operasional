<?php

namespace Tests\Feature\Warehouse;

use App\Enums\ScopeType;
use App\Models\FopTask;
use App\Models\InventorySerial;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\NetworkNode;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScopeTarget;
use App\Services\EffectiveAccessService;
use App\Services\InventoryService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WarehouseFeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * B2 analisa skala 10k (ADHOC-318): filter Cabang / barang-SN / lokasi di
 * "Barang Terpasang di Infrastruktur", plus regresi scope: dulu user
 * ber-scope cuma melihat SN di node PUNCAK (`whereIn('anchor_pop_id')`),
 * SN di ODP/node turunan hilang dari halaman.
 */
class InfraStockFilterDanScopeNodeTurunanTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabangA;

    private Pop $cabangB;

    private NetworkNode $oltA;

    private NetworkNode $odpA;

    private NetworkNode $oltLain;

    private NetworkNode $oltB;

    private Item $modem;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([FeatureSeeder::class, ActionSeeder::class, RoleSeeder::class, PermissionSeeder::class,
            WarehouseFeatureSeeder::class, RolePermissionSeeder::class]);

        $this->cabangA = Pop::factory()->create(['name' => 'Cabang Siman', 'type' => 'cabang']);
        $this->cabangB = Pop::factory()->create(['name' => 'Cabang Jetis', 'type' => 'cabang']);
        $this->oltA = NetworkNode::factory()->create(['anchor_pop_id' => $this->cabangA->id, 'code' => 'OLT-SMN-A', 'name' => 'OLT Siman A']);
        $this->odpA = NetworkNode::factory()->child($this->oltA)->create(['code' => 'ODP-SMN-07', 'name' => 'ODP Masjid']);
        $this->oltLain = NetworkNode::factory()->create(['anchor_pop_id' => $this->cabangA->id, 'code' => 'OLT-SMN-B', 'name' => 'OLT Siman B']);
        $this->oltB = NetworkNode::factory()->create(['anchor_pop_id' => $this->cabangB->id, 'code' => 'OLT-JTS', 'name' => 'OLT Jetis']);

        $this->technician = User::factory()->create();
        $this->modem = Item::create([
            'code' => 'INFRA-MOD', 'name' => 'Modul SFP', 'unit' => 'pcs',
            'item_category_id' => ItemCategory::create(['code' => 'infra_filter', 'name' => 'Infra', 'default_unit' => 'pcs'])->id,
            'tracking_type' => 'serialized', 'ownership_mode' => 'infrastructure_asset',
        ]);

        $this->deploy('SN-DI-ODP', $this->odpA, $this->cabangA);
        $this->deploy('SN-DI-OLT-LAIN', $this->oltLain, $this->cabangA);
        $this->deploy('SN-DI-JETIS', $this->oltB, $this->cabangB);
    }

    private function deploy(string $serialNumber, NetworkNode $node, Pop $cabang): void
    {
        $serial = InventorySerial::create([
            'item_id' => $this->modem->id, 'serial_number' => $serialNumber, 'status' => 'issued',
            'current_technician_id' => $this->technician->id, 'issued_from_pop_id' => $cabang->id,
        ]);
        $fopTask = FopTask::create([
            'task_number' => 'TFOP-FLT-'.uniqid(), 'task_date' => now(), 'category' => 'INFR REQ', 'tugas' => 'Uji',
            'pop_id' => $cabang->id, 'issue' => 'Uji', 'status' => 'draft', 'priority' => 'Medium',
        ]);
        app(InventoryService::class)->deploySerial($serial, $node, $fopTask, [$this->technician], User::factory()->create());
    }

    private function adminGudang(?Pop $scopeCabang = null): User
    {
        $role = Role::where('code', 'admin_gudang')->firstOrFail();
        $user = User::factory()->create(['role_id' => $role->id]);
        $scope = $user->roleScopes()->create([
            'role_id' => $role->id,
            'scope_type' => $scopeCabang === null ? ScopeType::ALL_POP->value : ScopeType::SELECTED_POP->value,
        ]);
        if ($scopeCabang !== null) {
            UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $scopeCabang->id]);
        }
        app(EffectiveAccessService::class)->clearCache($user);

        return $user;
    }

    #[Test]
    public function user_ber_scope_cabang_melihat_sn_di_node_turunan_bukan_cuma_node_puncak(): void
    {
        $this->actingAs($this->adminGudang($this->cabangA))
            ->get(route('warehouse.infra_stock.index'))
            ->assertOk()
            ->assertSee('SN-DI-ODP')
            ->assertSee('SN-DI-OLT-LAIN')
            ->assertDontSee('SN-DI-JETIS');
    }

    #[Test]
    public function filter_kata_kunci_cabang_dan_lokasi_dijalankan_di_query(): void
    {
        $user = $this->adminGudang();

        $this->actingAs($user)->get(route('warehouse.infra_stock.index', ['q' => 'olt-lain']))
            ->assertOk()->assertSee('SN-DI-OLT-LAIN')->assertDontSee('SN-DI-ODP')->assertDontSee('SN-DI-JETIS');

        $this->actingAs($user)->get(route('warehouse.infra_stock.index', ['cabang_id' => $this->cabangB->id]))
            ->assertOk()->assertSee('SN-DI-JETIS')->assertDontSee('SN-DI-ODP');

        // Lokasi = titik itu beserta turunannya (prefix path).
        $this->actingAs($user)->get(route('warehouse.infra_stock.index', ['node_id' => $this->oltA->id]))
            ->assertOk()->assertSee('SN-DI-ODP')->assertDontSee('SN-DI-OLT-LAIN')->assertDontSee('SN-DI-JETIS');
    }

    #[Test]
    public function filter_cabang_dan_lokasi_tidak_bisa_memperluas_scope_user(): void
    {
        $user = $this->adminGudang($this->cabangA);

        $this->actingAs($user)->get(route('warehouse.infra_stock.index', ['cabang_id' => $this->cabangB->id]))
            ->assertOk()->assertDontSee('SN-DI-JETIS');
        $this->actingAs($user)->get(route('warehouse.infra_stock.index', ['node_id' => $this->oltB->id]))
            ->assertOk()->assertDontSee('SN-DI-JETIS');
    }

    #[Test]
    public function cari_titik_gudang_ter_scope_dan_tanpa_permission_network_nodes(): void
    {
        $user = $this->adminGudang($this->cabangA);
        $this->assertFalse($user->hasPermission('network_nodes.view'));

        $ids = array_column($this->actingAs($user)
            ->getJson(route('warehouse.infra_stock.node-search', ['q' => 'OLT']))
            ->assertOk()->json('options'), 'id');

        // "OLT" juga cocok `path_label` ODP di bawah OLT-A — node turunan ikut.
        $this->assertEqualsCanonicalizing([$this->oltA->id, $this->odpA->id, $this->oltLain->id], $ids);
        $this->assertNotContains($this->oltB->id, $ids);
    }
}
