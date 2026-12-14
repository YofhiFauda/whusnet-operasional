<?php

namespace Tests\Feature\Network;

use App\Models\NetworkNode;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Services\NetworkNodeService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Fase 0 analisa skala 10k node (F1/F2/F5): kolom turunan pohon
 * `path`/`depth`/`root_pop_id`/`path_label` harus selalu sama dengan hasil
 * jalan-jalan `parent_id`, dari jalur mana pun node ditulis. Kalau basi,
 * scope Region (`inPops()`) ikut salah → data bocor/hilang lintas Region.
 */
class NetworkNodeTreePathStaysConsistentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function node_baru_langsung_punya_jalur_lengkap_dari_node_puncak(): void
    {
        $cabang = Pop::factory()->create(['type' => 'cabang', 'name' => 'Region Siman']);
        $miniPop = Pop::factory()->create(['type' => 'mini_pop', 'parent_id' => $cabang->id, 'name' => 'Mini Jetis']);

        $olt = NetworkNode::factory()->create(['anchor_pop_id' => $miniPop->id, 'name' => 'OLT A']);
        $odc = NetworkNode::factory()->child($olt)->create(['name' => 'ODC 1']);
        $odp = NetworkNode::factory()->child($odc)->create(['name' => 'ODP 7']);

        $this->assertSame("/{$olt->id}/", $olt->path);
        $this->assertSame("/{$olt->id}/{$odc->id}/{$odp->id}/", $odp->path);
        $this->assertSame(2, $odp->depth);
        $this->assertSame($miniPop->id, $odp->root_pop_id);
        $this->assertSame('OLT A → ODC 1 → ODP 7', $odp->path_label);

        // Instance segar dari DB sama dengan instance yang baru dibuat.
        $fresh = NetworkNode::find($odp->id);
        $this->assertSame($odp->path, $fresh->path);
        $this->assertSame('Region Siman → Mini Jetis → OLT A → ODC 1 → ODP 7', $fresh->breadcrumbLabel());
        $this->assertSame($cabang->id, $fresh->resolvePop()?->id);
    }

    #[Test]
    public function pindah_node_ikut_memperbarui_jalur_seluruh_turunannya(): void
    {
        $this->seed(RoleSeeder::class);
        $cabang = Pop::factory()->create(['type' => 'cabang']);
        $oltA = NetworkNode::factory()->create(['anchor_pop_id' => $cabang->id, 'name' => 'OLT A']);
        $oltB = NetworkNode::factory()->create(['anchor_pop_id' => $cabang->id, 'name' => 'OLT B']);
        $odc = NetworkNode::factory()->child($oltA)->create(['name' => 'ODC 1']);
        $odp = NetworkNode::factory()->child($odc)->create(['name' => 'ODP 7']);
        $splitter = NetworkNode::factory()->child($odp)->create(['name' => 'Splitter']);

        $actor = User::factory()->create(['role_id' => Role::where('code', 'owner')->firstOrFail()->id]);
        (new NetworkNodeService)->move($odc, $oltB, null, $actor);

        $splitter = NetworkNode::find($splitter->id);
        $this->assertSame("/{$oltB->id}/{$odc->id}/{$odp->id}/{$splitter->id}/", $splitter->path);
        $this->assertSame(3, $splitter->depth);
        $this->assertSame('OLT B → ODC 1 → ODP 7 → Splitter', $splitter->path_label);
        $this->assertSame(
            [$odc->id, $odp->id, $splitter->id],
            NetworkNode::query()->inSubtree(NetworkNode::find($odc->id))->orderBy('id')->pluck('id')->all(),
        );
        $this->assertSame([$oltA->id], NetworkNode::query()->inSubtree($oltA)->pluck('id')->all());
    }

    #[Test]
    public function pindah_lintas_pop_mengganti_root_pop_turunan(): void
    {
        $this->seed(RoleSeeder::class);
        $cabang = Pop::factory()->create(['type' => 'cabang']);
        $miniA = Pop::factory()->create(['type' => 'mini_pop', 'parent_id' => $cabang->id]);
        $miniB = Pop::factory()->create(['type' => 'mini_pop', 'parent_id' => $cabang->id]);
        $odc = NetworkNode::factory()->create(['anchor_pop_id' => $miniA->id]);
        $odp = NetworkNode::factory()->child($odc)->create();

        $actor = User::factory()->create(['role_id' => Role::where('code', 'owner')->firstOrFail()->id]);
        (new NetworkNodeService)->move($odc, null, $miniB, $actor);

        $this->assertSame($miniB->id, NetworkNode::find($odp->id)->root_pop_id);
        $this->assertSame([], NetworkNode::query()->inPops([$miniA->id])->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$odc->id, $odp->id], NetworkNode::query()->inPops([$miniB->id])->pluck('id')->all());
    }

    #[Test]
    public function ganti_nama_induk_memperbarui_label_turunan(): void
    {
        $cabang = Pop::factory()->create(['type' => 'cabang']);
        $olt = NetworkNode::factory()->create(['anchor_pop_id' => $cabang->id, 'name' => 'OLT Lama']);
        $odp = NetworkNode::factory()->child($olt)->create(['name' => 'ODP 1']);

        $olt->update(['name' => 'OLT Baru']);

        $this->assertSame('OLT Baru → ODP 1', NetworkNode::find($odp->id)->path_label);
    }

    #[Test]
    public function scope_pop_hanya_memuat_node_di_bawah_pop_itu_dan_kosong_berarti_tolak(): void
    {
        $cabangA = Pop::factory()->create(['type' => 'cabang']);
        $cabangB = Pop::factory()->create(['type' => 'cabang']);
        $nodeA = NetworkNode::factory()->create(['anchor_pop_id' => $cabangA->id]);
        $childA = NetworkNode::factory()->child($nodeA)->create();
        NetworkNode::factory()->create(['anchor_pop_id' => $cabangB->id]);

        $this->assertEqualsCanonicalizing([$nodeA->id, $childA->id], NetworkNode::query()->inPops([$cabangA->id])->pluck('id')->all());
        $this->assertSame(0, NetworkNode::query()->inPops([])->count());
    }

    #[Test]
    public function rebuild_paths_memperbaiki_kolom_yang_ditulis_lewat_db_mentah(): void
    {
        $cabang = Pop::factory()->create(['type' => 'cabang']);
        $olt = NetworkNode::factory()->create(['anchor_pop_id' => $cabang->id, 'name' => 'OLT A']);
        $odp = NetworkNode::factory()->child($olt)->create(['name' => 'ODP 1']);

        // Jalur bulk (seeder/import) menulis tanpa hook model.
        DB::table('network_nodes')->where('id', $odp->id)->update(['path' => null, 'root_pop_id' => null, 'path_label' => null, 'depth' => null]);
        $orphan = NetworkNode::factory()->create(['anchor_pop_id' => $cabang->id]);
        DB::table('network_nodes')->where('id', $orphan->id)->update(['anchor_pop_id' => null]);

        // Fail-closed: node yang kolomnya kosong tidak lolos scope.
        $this->assertFalse(NetworkNode::query()->inPops([$cabang->id])->whereKey($odp->id)->exists());

        $this->artisan('network:rebuild-paths', ['--check' => true])->assertFailed();
        $this->artisan('network:rebuild-paths')->assertSuccessful();
        $this->artisan('network:rebuild-paths', ['--check' => true])->assertSuccessful();

        $odp = NetworkNode::find($odp->id);
        $this->assertSame("/{$olt->id}/{$odp->id}/", $odp->path);
        $this->assertSame('OLT A → ODP 1', $odp->path_label);
        $this->assertSame($cabang->id, $odp->root_pop_id);
        // Node tanpa parent & tanpa anchor (XOR dilanggar) dikosongkan, bukan memakai Region lama.
        $this->assertNull(NetworkNode::find($orphan->id)->root_pop_id);
    }
}
