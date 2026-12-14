<?php

namespace Tests\Feature\Network;

use App\Enums\SerialStatus;
use App\Models\InventorySerial;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\NetworkNode;
use App\Models\NetworkNodeType;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use App\Services\EffectiveAccessService;
use App\Services\InfrastructurePositionService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\NetworkNodeTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Permintaan user 2026-12-08: ODP tanpa kolom Nama, Server Utama tidak
 * ditambahkan lagi, klik Region menampilkan info Master Region + barang terpasang,
 * dan Tambah Node mengikuti node yang sedang dipilih.
 */
class MasterNodeKonteksPilihanDanPanelPopTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pusat;

    private Pop $cabang;

    private Pop $cabangLain;

    private NetworkNode $olt;

    private NetworkNode $slot;

    private NetworkNode $pon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([FeatureSeeder::class, ActionSeeder::class, RoleSeeder::class,
            PermissionSeeder::class, NetworkNodeTypeSeeder::class, RolePermissionSeeder::class]);

        $this->pusat = Pop::factory()->create(['type' => 'pusat']);
        $this->cabang = Pop::factory()->create(['type' => 'cabang', 'parent_id' => $this->pusat->id,
            'name' => 'Region Caruban', 'pic_name' => 'Budi PIC', 'address' => 'Jalan Caruban 1']);
        $this->cabangLain = Pop::factory()->create(['type' => 'cabang', 'parent_id' => $this->pusat->id, 'name' => 'Region Lain']);

        $positions = app(InfrastructurePositionService::class);
        $this->olt = $this->node('olt_chassis', ['anchor_pop_id' => $this->cabang->id, 'code' => 'OLT-CRB-1']);
        $this->slot = $positions->createSlot($this->olt, 1);
        $this->pon = $positions->createPort($this->slot, 1);
    }

    private function node(string $type, array $attributes): NetworkNode
    {
        return NetworkNode::factory()->create([
            'node_type_id' => NetworkNodeType::where('code', $type)->value('id'),
            'parent_id' => null,
            'name' => $attributes['code'],
            ...$attributes,
        ]);
    }

    /** @return array<string, mixed> */
    private function createContext(string $html): array
    {
        $this->assertSame(1, preg_match('/data-create-context="([^"]*)"/', $html, $match), 'Konteks tambah node tidak dirender.');

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true);
    }

    #[Test]
    public function odp_dibuat_tanpa_nama_dan_kode_dobel_ditolak(): void
    {
        $this->loginAsAdmin();
        $payload = ['node_type_id' => NetworkNodeType::where('code', 'odp')->value('id'),
            'parent_id' => $this->pon->id, 'code' => 'odp-crb-01', 'capacity' => 8];

        $this->post(route('network.nodes.store'), $payload)->assertSessionHasNoErrors();

        $odp = NetworkNode::where('code', 'ODP-CRB-01')->firstOrFail();
        $this->assertSame('ODP-CRB-01', $odp->name);

        // Kode unik se-sistem: dipakai lagi (di mana pun) ditolak.
        $this->post(route('network.nodes.store'), $payload)->assertSessionHasErrors('code');

        $this->patch(route('network.nodes.update', $odp), ['code' => 'ODP-CRB-02'])->assertSessionHasNoErrors();
        $this->assertSame('ODP-CRB-02', $odp->fresh()->name);
    }

    #[Test]
    public function server_utama_tidak_bisa_ditambahkan(): void
    {
        $this->loginAsAdmin();
        $serverTypeId = NetworkNodeType::where('code', 'server')->value('id');

        $this->post(route('network.nodes.store'), ['node_type_id' => $serverTypeId,
            'anchor_pop_id' => $this->pusat->id, 'code' => 'SRV-BARU', 'name' => 'Server Baru'])
            ->assertSessionHasErrors('node_type_id');

        $this->assertDatabaseMissing('network_nodes', ['code' => 'SRV-BARU']);
        $this->get(route('network.nodes.index'))->assertOk()
            ->assertDontSee('data-device-type="server"', false);
    }

    #[Test]
    public function klik_pop_menampilkan_info_master_pop_dan_barang_terpasang_di_lokasi_itu(): void
    {
        $item = Item::create(['code' => 'MOD-10G', 'name' => 'Modul Uplink 10G', 'unit' => 'pcs',
            'item_category_id' => ItemCategory::create(['code' => 'MOD', 'name' => 'Modul'])->id]);
        InventorySerial::create(['item_id' => $item->id, 'serial_number' => 'SN-DI-OLT',
            'status' => SerialStatus::DEPLOYED, 'current_network_node_id' => $this->olt->id]);
        InventorySerial::create(['item_id' => $item->id, 'serial_number' => 'SN-DI-POP',
            'status' => SerialStatus::DEPLOYED, 'current_infrastructure_pop_id' => $this->cabang->id]);
        // ODP lapangan bukan "di lokasi itu".
        $odp = $this->node('odp', ['code' => 'ODP-LAPANGAN', 'parent_id' => $this->pon->id, 'anchor_pop_id' => null]);
        InventorySerial::create(['item_id' => $item->id, 'serial_number' => 'SN-DI-ODP',
            'status' => SerialStatus::DEPLOYED, 'current_network_node_id' => $odp->id]);
        $this->loginAsAdmin();

        $this->get(route('network.nodes.index'))->assertOk()
            ->assertSee('data-pop-panel-url="'.route('network.pops.panel', $this->cabang).'"', false);

        $html = $this->get(route('network.pops.panel', $this->cabang))->assertOk()
            ->assertSee('Region Caruban')
            ->assertSee('Budi PIC')
            ->assertSee('Jalan Caruban 1')
            ->assertSee('Modul Uplink 10G')
            ->assertSee('SN-DI-OLT')
            ->assertSee('SN-DI-POP')
            ->assertDontSee('SN-DI-ODP')
            ->getContent();

        $this->assertSame($this->cabang->id, $this->createContext($html)['popId']);
    }

    #[Test]
    public function panel_pop_di_luar_scope_ditolak(): void
    {
        $user = User::factory()->create(['role_id' => Role::where('code', 'fop')->firstOrFail()->id]);
        $scope = UserRoleScope::create(['user_id' => $user->id, 'role_id' => $user->role_id, 'scope_type' => 'selected_pop']);
        UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $this->cabang->id]);
        app(EffectiveAccessService::class)->clearCache($user);

        $this->actingAs($user)->get(route('network.pops.panel', $this->cabangLain))->assertForbidden();
        $this->get(route('network.pops.panel', $this->cabang))->assertOk();
    }

    #[Test]
    public function panel_node_terpilih_membawa_konteks_untuk_tambah_node(): void
    {
        $this->loginAsAdmin();

        $device = $this->createContext($this->get(route('network.nodes.inspector', $this->olt))->assertOk()->getContent());
        $this->assertSame($this->olt->id, $device['deviceId']);
        $this->assertSame($this->cabang->id, $device['popId']);
        $this->assertSame($this->olt->id, $device['within']);

        $slot = $this->createContext($this->get(route('network.nodes.panel', $this->slot))->assertOk()->getContent());
        $this->assertSame([$this->olt->id, $this->slot->id], [$slot['deviceId'], $slot['slotId']]);

        $pon = $this->createContext($this->get(route('network.nodes.panel', $this->pon))->assertOk()->getContent());
        $this->assertSame([$this->olt->id, $this->slot->id, $this->pon->id],
            [$pon['deviceId'], $pon['slotId'], $pon['odpParentId']]);
        $this->assertSame($this->cabang->id, $pon['popId']);
    }

    #[Test]
    public function pencarian_pon_dibatasi_ke_pilihan(): void
    {
        $positions = app(InfrastructurePositionService::class);
        $other = $this->node('olt_chassis', ['anchor_pop_id' => $this->cabangLain->id, 'code' => 'OLT-LAIN']);
        $otherPon = $positions->createPort($positions->createSlot($other, 1), 1);
        $this->loginAsAdmin();

        $ids = fn (array $query): array => $this->getJson(route('network.nodes.pon-search', $query))
            ->assertOk()->json('options.*.id');

        $this->assertSame([$this->pon->id], $ids(['within' => $this->olt->id]));
        $this->assertSame([$this->pon->id], $ids(['within' => $this->slot->id]));
        $this->assertSame([$this->pon->id], $ids(['pop' => $this->cabang->id]));
        $this->assertEqualsCanonicalizing([$this->pon->id, $otherPon->id], $ids(['pop' => $this->pusat->id]));
    }

    #[Test]
    public function tambah_dari_modal_tetap_di_master_node_bukan_ke_detail(): void
    {
        $this->loginAsAdmin();

        // Ketiga form modal (titik, Slot, PON) wajib mengirim penandanya.
        $html = $this->get(route('network.nodes.index'))->assertOk()->getContent();
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'name="master_node" :value="selectedNodeId"'));

        $odp = ['node_type_id' => NetworkNodeType::where('code', 'odp')->value('id'),
            'parent_id' => $this->pon->id, 'capacity' => 8];

        // Pilihan sebelumnya dipertahankan supaya bisa menambah beruntun.
        $this->post(route('network.nodes.store'), [...$odp, 'code' => 'ODP-A', 'master_node' => $this->pon->id])
            ->assertRedirect(route('network.nodes.index', ['node' => $this->pon->id]));
        $this->post(route('network.nodes.infrastructure-slots.store', $this->olt), ['number' => 2, 'master_node' => $this->olt->id])
            ->assertRedirect(route('network.nodes.index', ['node' => $this->olt->id]));

        // Yang dipilih Region (tidak ada node terpilih): tetap di Master Node, node baru yang dibuka.
        $this->post(route('network.nodes.store'), [...$odp, 'code' => 'ODP-B', 'master_node' => ''])
            ->assertRedirect(route('network.nodes.index', ['node' => NetworkNode::where('code', 'ODP-B')->value('id')]));
        $this->post(route('network.nodes.infrastructure-slots.store', $this->olt), ['number' => 3, 'master_node' => ''])
            ->assertRedirect(route('network.nodes.index', ['node' => $this->olt->id]));
        $this->post(route('network.infrastructure-slots.ports.store', $this->slot), ['number' => 2, 'master_node' => ''])
            ->assertRedirect(route('network.nodes.index', ['node' => $this->slot->id]));
    }

    #[Test]
    public function edit_dari_modal_tetap_di_master_node_bukan_ke_detail(): void
    {
        $this->loginAsAdmin();

        // 3 form Tambah + 1 form Edit.
        $html = $this->get(route('network.nodes.index'))->assertOk()->getContent();
        $this->assertSame(4, substr_count($html, 'name="master_node" :value="selectedNodeId"'));

        $this->patch(route('network.nodes.update', $this->olt), ['name' => 'OLT Baru', 'master_node' => $this->olt->id])
            ->assertRedirect(route('network.nodes.index', ['node' => $this->olt->id]));
        $this->patch(route('network.nodes.update', $this->olt), ['name' => 'OLT Lagi', 'master_node' => ''])
            ->assertRedirect(route('network.nodes.index', ['node' => $this->olt->id]));

        // Form di halaman Detail tidak mengirim penanda: tetap di Detail.
        $this->patch(route('network.nodes.update', $this->olt), ['name' => 'OLT Detail'])
            ->assertRedirect(route('network.nodes.show', $this->olt));
    }
}
