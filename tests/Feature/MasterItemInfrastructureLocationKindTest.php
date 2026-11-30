<?php

namespace Tests\Feature;

use App\Enums\InfrastructureLocationKind;
use App\Enums\SerialStatus;
use App\Models\InventorySerial;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\NetworkNodeType;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\ItemCategorySeeder;
use Database\Seeders\NetworkNodeTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * "Posisi Pemasangan" di Master Barang (§10.4 poin 3): kecocokan SKU ↔
 * posisi akhir. Hanya aset infrastruktur bernomor seri yang boleh punya posisi.
 */
class MasterItemInfrastructureLocationKindTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(ItemCategorySeeder::class);
        $this->owner = User::factory()->create(['role_id' => Role::where('code', 'owner')->firstOrFail()->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(string $code, string $categoryCode, string $ownership, array $overrides = []): array
    {
        return array_merge([
            'code' => $code, 'name' => "Barang {$code}", 'item_category_id' => ItemCategory::where('code', $categoryCode)->firstOrFail()->id,
            'unit' => 'pcs', 'is_active' => 1, 'tracking_type' => 'serialized', 'auto_generate_serial' => 0,
            'ownership_mode' => $ownership,
        ], $overrides);
    }

    #[Test]
    public function kartu_olt_disimpan_dengan_posisi_slot(): void
    {
        $this->actingAs($this->owner)->post(route('master.items.store'), $this->payload('CARD-A', 'olt_module', 'infrastructure_asset', ['infrastructure_location_kind' => 'slot']))
            ->assertSessionHasNoErrors();

        $this->assertSame(InfrastructureLocationKind::SLOT, Item::where('code', 'CARD-A')->firstOrFail()->infrastructure_location_kind);
    }

    #[Test]
    public function sfp_aset_infrastruktur_boleh_menyatakan_posisi_port(): void
    {
        $this->actingAs($this->owner)->post(route('master.items.store'), $this->payload('SFP-A', 'sfp_transceiver', 'infrastructure_asset', ['infrastructure_location_kind' => 'port']))
            ->assertSessionHasNoErrors();

        $this->assertSame(InfrastructureLocationKind::PORT, Item::where('code', 'SFP-A')->firstOrFail()->infrastructure_location_kind);
    }

    #[Test]
    public function barang_infrastruktur_boleh_dinyatakan_terpasang_langsung_di_pop_cabang(): void
    {
        $this->actingAs($this->owner)->post(route('master.items.store'), $this->payload('RACK-CABANG', 'olt_module', 'infrastructure_asset', ['infrastructure_location_kind' => 'pop']))
            ->assertSessionHasNoErrors();

        $this->assertSame(InfrastructureLocationKind::POP, Item::where('code', 'RACK-CABANG')->firstOrFail()->infrastructure_location_kind);

        $this->actingAs($this->owner)->get(route('master.items.create'))
            ->assertOk()
            ->assertSee('POP Cabang');
    }

    #[Test]
    public function barang_pelanggan_tidak_boleh_punya_posisi_infrastruktur(): void
    {
        $this->actingAs($this->owner)->post(route('master.items.store'), $this->payload('MDM-A', 'modem_ont', 'installable', ['infrastructure_location_kind' => 'mini_pop']))
            ->assertSessionHasErrors('infrastructure_location_kind');
    }

    #[Test]
    public function posisi_tidak_bisa_diganti_selama_ada_sn_terpasang(): void
    {
        $item = Item::create(['code' => 'RACK-A', 'name' => 'Rack', 'unit' => 'pcs', 'item_category_id' => ItemCategory::where('code', 'olt_module')->value('id'),
            'tracking_type' => 'serialized', 'ownership_mode' => 'infrastructure_asset', 'infrastructure_location_kind' => 'mini_pop']);
        InventorySerial::create(['item_id' => $item->id, 'serial_number' => 'SN-RACK', 'status' => SerialStatus::DEPLOYED->value,
            'current_mini_pop_id' => Pop::factory()->create(['type' => 'mini_pop'])->id]);

        $this->actingAs($this->owner)->put(route('master.items.update', $item), [
            'code' => 'RACK-A', 'name' => 'Rack', 'item_category_id' => $item->item_category_id, 'unit' => 'pcs', 'is_active' => 1,
            'tracking_type' => 'serialized', 'auto_generate_serial' => 0, 'ownership_mode' => 'infrastructure_asset',
            'infrastructure_location_kind' => 'slot',
        ])->assertSessionHasErrors('infrastructure_location_kind');

        $this->assertSame(InfrastructureLocationKind::MINI_POP, $item->fresh()->infrastructure_location_kind);
    }

    #[Test]
    public function form_tambah_menampilkan_pilihan_posisi_pemasangan(): void
    {
        $this->actingAs($this->owner)->get(route('master.items.create'))
            ->assertOk()
            ->assertSee('name="infrastructure_location_kind"', false)
            ->assertSee('Mini POP');
    }

    // ADHOC-331 (keputusan user 2026-11-26): "Tipe Node Tujuan" + "Posisi
    // Pemasangan" = satu fungsi, jadi satu dropdown "Dipasang di". OLT ditulis
    // "OLT" saja (bukan "Chassis OLT"/"kecuali OLT"); tipe Slot/PON tidak
    // muncul ganda sebagai tipe karena sudah ada opsi Slot dan PON.
    #[Test]
    public function satu_dropdown_dipasang_di_tanpa_label_ambigu(): void
    {
        $this->seed(NetworkNodeTypeSeeder::class);

        $html = $this->actingAs($this->owner)->get(route('master.items.create'))->assertOk()
            ->assertSee('Dipasang di')
            ->assertSee('Semua node (OLT, ODP, Switch, Slot, PON, …)')
            ->assertSee('>OLT<', false)
            ->assertSee('>ODP<', false)
            ->assertSee('Slot (kartu/modul)')
            ->assertSee('PON / Port (SFP/transceiver)')
            ->assertDontSee('Tipe Node Tujuan')
            ->assertDontSee('Jenis node')
            ->assertDontSee('kecuali OLT')
            ->assertDontSee('Chassis OLT')
            ->assertDontSee('Fleksibel (selain komponen OLT)')
            ->getContent();

        $this->assertSame(1, substr_count($html, 'id="infrastructure_placement"'), 'cukup satu dropdown');
        foreach (['olt_slot', 'olt_pon', 'switch_slot', 'switch_port'] as $code) {
            $name = NetworkNodeType::where('code', $code)->value('name');
            $this->assertStringNotContainsString('>'.$name.'<', $html, "tipe {$code} tidak ditawarkan ganda");
        }
    }

    #[Test]
    public function form_ubah_memberi_tahu_tempat_pemasangan_terkunci_dan_simpan_tanpa_perubahan_tetap_lolos(): void
    {
        // Item lama menyimpan posisi 'node' eksplisit (bukan null) + SN terpasang:
        // dulu opsi "bawaan" bernilai kosong → simpan tanpa mengubah apa pun
        // bisa dianggap mengganti posisi. Select terkunci tidak terkirim,
        // controller memakai nilai lama.
        $item = Item::create(['code' => 'SW-A', 'name' => 'Switch A', 'unit' => 'pcs', 'item_category_id' => ItemCategory::where('code', 'olt_module')->value('id'),
            'tracking_type' => 'serialized', 'ownership_mode' => 'infrastructure_asset', 'infrastructure_location_kind' => 'node']);
        InventorySerial::create(['item_id' => $item->id, 'serial_number' => 'SN-SW-A', 'status' => SerialStatus::DEPLOYED->value]);

        $this->actingAs($this->owner)->get(route('master.items.edit', $item))->assertOk()
            ->assertSee('Terkunci: 1 SN barang ini sedang terpasang');

        $this->actingAs($this->owner)->put(route('master.items.update', $item), $this->payload('SW-A', 'olt_module', 'infrastructure_asset', ['name' => 'Switch A baru']))
            ->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame('Switch A baru', $item->name);
        $this->assertSame(InfrastructureLocationKind::NODE, $item->infrastructure_location_kind);
    }

    #[Test]
    public function posisi_bukan_node_mengosongkan_jenis_node(): void
    {
        $this->seed(NetworkNodeTypeSeeder::class);
        $odp = NetworkNodeType::where('code', 'odp')->value('id');
        $item = Item::create(['code' => 'SFP-X', 'name' => 'SFP X', 'unit' => 'pcs', 'item_category_id' => ItemCategory::where('code', 'olt_module')->value('id'),
            'tracking_type' => 'serialized', 'ownership_mode' => 'infrastructure_asset', 'infrastructure_node_type_id' => $odp]);

        // Yang dikirim browser saat "Dipasang di" = PON / Port: tipe node kosong.
        $this->actingAs($this->owner)->put(route('master.items.update', $item), $this->payload('SFP-X', 'olt_module', 'infrastructure_asset', [
            'infrastructure_location_kind' => 'port', 'infrastructure_node_type_id' => '',
        ]))->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame(InfrastructureLocationKind::PORT, $item->infrastructure_location_kind);
        $this->assertNull($item->infrastructure_node_type_id);
    }
}
