<?php

namespace Tests\Feature\Network;

use App\Models\NetworkNode;
use App\Models\NetworkNodeType;
use App\Models\Pop;
use App\Services\InfrastructurePositionService;
use Database\Seeders\NetworkNodeTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Hierarki Mini POP → Rak → OLT. Rak hanya di Mini POP; OLT boleh di bawah
 * Rak, dan tetap boleh langsung di POP (data lama tidak dipaksa pindah).
 */
class RakNodeAntaraMiniPopDanOltTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabang;

    private Pop $mini;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->loginAsAdmin();
        $this->seed(NetworkNodeTypeSeeder::class);
        $this->cabang = Pop::factory()->create(['type' => 'cabang']);
        $this->mini = Pop::factory()->create(['type' => 'mini_pop', 'parent_id' => $this->cabang->id]);
    }

    private function typeId(string $code): int
    {
        return (int) NetworkNodeType::where('code', $code)->value('id');
    }

    private function store(array $data)
    {
        return $this->post(route('network.nodes.store'), $data + ['name' => 'N '.$data['code']]);
    }

    #[Test]
    public function tipe_rak_ada_dan_hanya_boleh_di_mini_pop(): void
    {
        $this->assertNotSame(0, $this->typeId('rak'));

        $this->store(['code' => 'RAK-OK', 'node_type_id' => $this->typeId('rak'), 'anchor_pop_id' => $this->mini->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->mini->id, NetworkNode::where('code', 'RAK-OK')->value('anchor_pop_id'));
        // Node baru selalu Status Operasional "active" (form tambah tidak punya
        // pilihan status; Inactive hanya hasil Hapus Node yang punya relasi).
        $this->assertSame('active', NetworkNode::where('code', 'RAK-OK')->value('status'));

        $this->store(['code' => 'RAK-NO', 'node_type_id' => $this->typeId('rak'), 'anchor_pop_id' => $this->cabang->id])
            ->assertSessionHasErrors('parent_id');
        $this->assertNull(NetworkNode::where('code', 'RAK-NO')->first());
    }

    #[Test]
    public function olt_dan_switch_di_mini_pop_wajib_di_dalam_rak(): void
    {
        foreach (['olt_chassis' => 'OLT-X1', 'switch_mini_pop' => 'SW-X1'] as $type => $code) {
            $this->store(['code' => $code, 'node_type_id' => $this->typeId($type), 'anchor_pop_id' => $this->mini->id])
                ->assertSessionHasErrors(['parent_id']);
            $this->assertNull(NetworkNode::where('code', $code)->first());
        }

        $this->store(['code' => 'RAK-1', 'node_type_id' => $this->typeId('rak'), 'anchor_pop_id' => $this->mini->id]);
        $rak = NetworkNode::where('code', 'RAK-1')->firstOrFail();

        $this->store(['code' => 'OLT-DI-RAK', 'node_type_id' => $this->typeId('olt_chassis'), 'parent_id' => $rak->id])
            ->assertSessionHasNoErrors();
        $this->store(['code' => 'SW-DI-RAK', 'node_type_id' => $this->typeId('switch_mini_pop'), 'parent_id' => $rak->id])
            ->assertSessionHasNoErrors();

        $olt = NetworkNode::where('code', 'OLT-DI-RAK')->firstOrFail();
        $this->assertSame($rak->id, $olt->parent_id);
        $this->assertNull($olt->anchor_pop_id);

        $slot = app(InfrastructurePositionService::class)->createSlot($olt, 1);
        $this->assertSame('OLT-DI-RAK-S1', $slot->code);
        $this->assertSame($olt->fresh()->root_pop_id, $rak->fresh()->root_pop_id);

        // OLT di Cabang tetap tanpa Rak.
        $this->store(['code' => 'OLT-CABANG', 'node_type_id' => $this->typeId('olt_chassis'), 'anchor_pop_id' => $this->cabang->id])
            ->assertSessionHasNoErrors();
    }

    /** Perangkat di dalam Rak tidak boleh hilang dari "OLT/Switch milik Mini POP". */
    #[Test]
    public function perangkat_di_rak_tetap_terhitung_milik_mini_pop(): void
    {
        $this->store(['code' => 'RAK-P', 'node_type_id' => $this->typeId('rak'), 'anchor_pop_id' => $this->mini->id]);
        $rak = NetworkNode::where('code', 'RAK-P')->firstOrFail();
        $this->store(['code' => 'OLT-P', 'node_type_id' => $this->typeId('olt_chassis'), 'parent_id' => $rak->id]);
        $olt = NetworkNode::where('code', 'OLT-P')->firstOrFail();

        $this->assertSame($this->mini->id, $olt->placementPopId());
        $this->assertTrue(NetworkNode::query()->placedAtPops([$this->mini->id])->whereKey($olt->id)->exists());
        $this->assertFalse(NetworkNode::query()->placedAtPops([$this->cabang->id])->whereKey($olt->id)->exists());
        $this->get(route('master.pop.show', $this->mini))->assertOk()->assertSee('OLT-P');
    }

    #[Test]
    public function kapasitas_rak_hanya_keterangan_dan_tidak_mengisi_kolom_kapasitas(): void
    {
        $this->store(['code' => 'RAK-K', 'node_type_id' => $this->typeId('rak'), 'anchor_pop_id' => $this->mini->id, 'capacity_note' => '42U'])
            ->assertSessionHasNoErrors();
        $rak = NetworkNode::where('code', 'RAK-K')->firstOrFail();
        $this->assertSame('42U', $rak->notes);
        $this->assertNull($rak->capacity);

        $this->patch(route('network.nodes.update', $rak), ['name' => $rak->name, 'capacity_note' => '24U'])
            ->assertSessionHasNoErrors();
        $this->assertSame('24U', $rak->fresh()->notes);
        $this->assertNull($rak->fresh()->capacity);
        $this->get(route('network.nodes.show', $rak))->assertOk()->assertSee('value="24U"', false);
        $this->get(route('network.nodes.inspector', $rak))->assertOk()->assertSee('data-rak-capacity', false);

        // Keterangan tidak membatasi isi Rak.
        $this->store(['code' => 'OLT-K', 'node_type_id' => $this->typeId('olt_chassis'), 'parent_id' => $rak->id])
            ->assertSessionHasNoErrors();
    }

    #[Test]
    public function olt_di_rak_sekaligus_dengan_anchor_pop_ditolak(): void
    {
        $this->store(['code' => 'RAK-2', 'node_type_id' => $this->typeId('rak'), 'anchor_pop_id' => $this->mini->id]);
        $rak = NetworkNode::where('code', 'RAK-2')->firstOrFail();

        $this->store(['code' => 'OLT-X', 'node_type_id' => $this->typeId('olt_chassis'), 'parent_id' => $rak->id, 'anchor_pop_id' => $this->mini->id])
            ->assertSessionHasErrors('parent_id');
        $this->assertNull(NetworkNode::where('code', 'OLT-X')->first());
    }

    #[Test]
    public function tipe_selain_olt_dan_switch_tidak_boleh_digantung_di_rak(): void
    {
        $this->store(['code' => 'RAK-3', 'node_type_id' => $this->typeId('rak'), 'anchor_pop_id' => $this->mini->id]);
        $rak = NetworkNode::where('code', 'RAK-3')->firstOrFail();

        $this->store(['code' => 'SW-X', 'node_type_id' => $this->typeId('server'), 'parent_id' => $rak->id])
            ->assertSessionHasErrors('parent_id');
    }

    #[Test]
    public function seeder_diulang_tidak_menggandakan_tipe_atau_aturan(): void
    {
        $this->seed(NetworkNodeTypeSeeder::class);

        $this->assertSame(1, NetworkNodeType::where('code', 'rak')->count());
        $this->assertSame(1, \DB::table('network_node_type_rules')
            ->where('child_type_id', $this->typeId('olt_chassis'))->where('parent_type_id', $this->typeId('rak'))->count());
    }

    #[Test]
    public function master_node_menampilkan_tipe_rak_dan_pilihan_rak_untuk_olt(): void
    {
        $this->get(route('network.nodes.index'))
            ->assertOk()
            ->assertSee('data-device-type="rak"', false)
            ->assertSee('data-olt-rak-field', false);
    }
}
