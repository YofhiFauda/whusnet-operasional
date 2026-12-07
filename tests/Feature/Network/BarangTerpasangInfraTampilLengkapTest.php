<?php

namespace Tests\Feature\Network;

use App\Enums\ScopeType;
use App\Enums\SerialStatus;
use App\Models\InfrastructureBalance;
use App\Models\InfrastructureCable;
use App\Models\InventorySerial;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\NetworkNode;
use App\Models\NetworkNodeType;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScopeTarget;
use App\Services\EffectiveAccessService;
use App\Services\InfrastructurePositionService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\NetworkNodeTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WarehouseFeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ADHOC-332 K1 (permintaan user 2026-11-28): SEMUA barang terpasang di
 * infrastruktur — SN, Qty, dan roll kabel — wajib tampil di Peta tab
 * Terpasang dan /warehouse/infra-stock. Gejala sebelumnya:
 *
 * - Meter roll milik ruas kabel disimpan di lokasi `cable:{id}` tanpa kolom
 *   node → tidak muncul di Peta, dan hilang dari infra-stock untuk user
 *   ber-scope (filter node/POP tidak menangkapnya).
 * - SN di Slot/PON (kolom slot/port) dan SN langsung di Mini POP tidak
 *   pernah muncul di Peta tab Terpasang (union hanya kolom node).
 *
 * Kabel ditampilkan di ujung A = lokasi kerja transaksi DEPLOY-nya, jadi
 * "ODP A: DC-12C-20261107 150 m · kabel …".
 */
class BarangTerpasangInfraTampilLengkapTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabang;

    private Pop $mini;

    private NetworkNode $olt;

    private NetworkNode $slot;

    private NetworkNode $pon;

    private NetworkNode $odpA;

    private NetworkNode $odpB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([FeatureSeeder::class, ActionSeeder::class, RoleSeeder::class, PermissionSeeder::class,
            WarehouseFeatureSeeder::class, RolePermissionSeeder::class, NetworkNodeTypeSeeder::class]);

        $this->cabang = Pop::factory()->create(['name' => 'Cabang Caruban', 'type' => 'cabang']);
        $this->mini = Pop::factory()->create(['name' => 'Mini Caruban 1', 'type' => 'mini_pop', 'parent_id' => $this->cabang->id]);
        $type = fn (string $code): int => NetworkNodeType::where('code', $code)->firstOrFail()->id;

        $this->olt = NetworkNode::factory()->create(['node_type_id' => $type('olt_chassis'), 'anchor_pop_id' => $this->mini->id, 'code' => 'OLT-CRB-01']);
        $positions = app(InfrastructurePositionService::class);
        $this->slot = $positions->createSlot($this->olt, 1);
        $this->pon = $positions->createPort($this->slot, 1, ['capacity' => 8]);
        $this->odpA = NetworkNode::factory()->create(['node_type_id' => $type('odp'), 'parent_id' => $this->pon->id, 'anchor_pop_id' => null, 'code' => 'ODP-A']);
        $this->odpB = NetworkNode::factory()->create(['node_type_id' => $type('odp'), 'parent_id' => $this->odpA->id, 'anchor_pop_id' => null, 'code' => 'ODP-B']);

        $category = ItemCategory::create(['code' => 'infra_lengkap', 'name' => 'Infra Lengkap', 'default_unit' => 'pcs']);
        $item = fn (string $code, string $name, string $tracking, string $unit = 'pcs'): Item => Item::create([
            'code' => $code, 'name' => $name, 'unit' => $unit, 'item_category_id' => $category->id,
            'tracking_type' => $tracking, 'ownership_mode' => 'infrastructure_asset',
        ]);

        $cable = InfrastructureCable::create([
            'pop_id' => $this->cabang->id, 'code' => 'DC-12C-A-B', 'end_a_node_id' => $this->odpA->id,
            'end_b_node_id' => $this->odpB->id, 'status' => 'aktif',
        ]);
        $roll = $item('KBL-DC12', 'Kabel DC 12 Core', 'roll', 'meter');
        foreach (['DC-12C-20261107' => 150, 'DC-12C-20261110' => 80] as $lot => $meters) {
            InfrastructureBalance::create(['item_id' => $roll->id, 'lot_no' => $lot, 'infrastructure_cable_id' => $cable->id, 'qty' => $meters]);
        }

        InventorySerial::create(['item_id' => $item('SFP-C', 'SFP Uji', 'serialized')->id, 'serial_number' => 'SN-DI-PON',
            'status' => SerialStatus::DEPLOYED->value, 'current_infrastructure_port_id' => $this->pon->id]);
        InventorySerial::create(['item_id' => $item('RAK-C', 'Rak Uji', 'serialized')->id, 'serial_number' => 'SN-DI-MINI',
            'status' => SerialStatus::DEPLOYED->value, 'current_mini_pop_id' => $this->mini->id]);
        InfrastructureBalance::create(['item_id' => $item('PIG-C', 'Pigtail Uji', 'quantity')->id, 'lot_no' => '', 'infrastructure_port_id' => $this->pon->id, 'qty' => 2]);
    }

    private function admin(?Pop $scopeCabang = null): User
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
    public function peta_terpasang_menampilkan_roll_kabel_di_ujung_a_serta_sn_dan_qty_di_pon_dan_mini_pop(): void
    {
        $this->loginAsAdmin();

        $this->get(route('network.map.index', ['tab' => 'terpasang']))->assertOk()
            ->assertSee('DC-12C-20261107')
            ->assertSee('DC-12C-20261110')
            ->assertSee('Kabel DC-12C-A-B (ODP-A → ODP-B)')
            ->assertSee('SN-DI-PON')
            ->assertSee('Pigtail Uji')
            ->assertSee('SN-DI-MINI');

        // Filter turun sampai PON: roll di ODP-A (anak PON) & barang PON tetap
        // tampil; barang langsung di Mini POP tidak lagi.
        $this->get(route('network.map.index', ['tab' => 'terpasang', 'asset_pop_id' => $this->cabang->id, 'asset_mini_id' => $this->mini->id,
            'asset_olt_id' => $this->olt->id, 'asset_slot_id' => $this->slot->id, 'asset_pon_id' => $this->pon->id]))->assertOk()
            ->assertSee('DC-12C-20261107')
            ->assertSee('SN-DI-PON')
            ->assertDontSee('SN-DI-MINI');
    }

    /**
     * Regresi error 500 /network/peta (2026-12-07): relasi kabel saldo node
     * tidak di-eager-load. Butuh MINIMAL 2 saldo di kolom node — Laravel cuma
     * menolak lazy load pada model yang dimuat sebagai koleksi.
     */
    #[Test]
    public function peta_topologi_tidak_500_saat_node_punya_lebih_dari_satu_saldo_barang(): void
    {
        $itemId = Item::where('code', 'PIG-C')->value('id');
        foreach ([$this->odpA, $this->odpB] as $node) {
            InfrastructureBalance::create(['item_id' => $itemId, 'lot_no' => '', 'network_node_id' => $node->id, 'qty' => 1]);
        }

        $this->loginAsAdmin();

        $this->get(route('network.map.index'))->assertOk();
    }

    #[Test]
    public function infra_stock_roll_kabel_tampil_untuk_user_ber_scope_dengan_lokasi_ujung_a_dan_kabelnya(): void
    {
        $this->actingAs($this->admin($this->cabang))
            ->get(route('warehouse.infra_stock.index', ['tab' => 'roll']))->assertOk()
            ->assertSee('DC-12C-20261107')
            ->assertSee('DC-12C-20261110')
            ->assertSee('ODP-A')
            ->assertSee('Kabel DC-12C-A-B (ODP-A → ODP-B)');

        $cabangLain = Pop::factory()->create(['type' => 'cabang']);
        $this->actingAs($this->admin($cabangLain))
            ->get(route('warehouse.infra_stock.index', ['tab' => 'roll']))->assertOk()
            ->assertDontSee('DC-12C-20261107');

        // Filter lokasi = ODP-B (ujung B) → roll tercatat di ujung A, tidak ikut.
        $this->actingAs($this->admin())
            ->get(route('warehouse.infra_stock.index', ['tab' => 'roll', 'node_id' => $this->odpB->id]))->assertOk()
            ->assertDontSee('DC-12C-20261107');
        $this->actingAs($this->admin())
            ->get(route('warehouse.infra_stock.index', ['tab' => 'roll', 'node_id' => $this->odpA->id]))->assertOk()
            ->assertSee('DC-12C-20261107');
    }
}
