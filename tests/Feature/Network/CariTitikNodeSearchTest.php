<?php

namespace Tests\Feature\Network;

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
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * "Cari Titik" (F3 analisa skala 10k): satu pencarian node di server untuk
 * semua kedalaman, maksimal 20 hasil, query konstan, ter-scope Region.
 */
class CariTitikNodeSearchTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabangA;

    private Pop $cabangB;

    private NetworkNode $oltA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([FeatureSeeder::class, ActionSeeder::class, RoleSeeder::class,
            PermissionSeeder::class, NetworkNodeTypeSeeder::class, RolePermissionSeeder::class]);

        $this->cabangA = Pop::factory()->create(['type' => 'cabang', 'name' => 'Region Satu']);
        $this->cabangB = Pop::factory()->create(['type' => 'cabang', 'name' => 'Region Dua']);
        $this->oltA = $this->node('olt_chassis', ['anchor_pop_id' => $this->cabangA->id], 'OLT-SATU', 'Siman Utara');
    }

    /**
     * @param  array<string, mixed>  $placement
     */
    private function node(string $typeCode, array $placement, string $code, string $name): NetworkNode
    {
        return NetworkNode::create([...['parent_id' => null, 'anchor_pop_id' => null], ...$placement,
            'node_type_id' => NetworkNodeType::where('code', $typeCode)->value('id'),
            'code' => $code, 'name' => $name, 'status' => 'active']);
    }

    private function cabangUser(Pop $cabang): User
    {
        $user = User::factory()->create(['role_id' => Role::where('code', 'fop')->firstOrFail()->id]);
        $scope = UserRoleScope::create(['user_id' => $user->id, 'role_id' => $user->role_id, 'scope_type' => 'selected_pop']);
        UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $cabang->id]);
        app(EffectiveAccessService::class)->clearCache($user);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return list<array<string, mixed>>
     */
    private function search(User $user, array $params): array
    {
        return $this->actingAs($user)->getJson(route('network.nodes.search', $params))->assertOk()->json('options');
    }

    #[Test]
    public function odp_dalam_ditemukan_lewat_nama_jalur_tanpa_cascade(): void
    {
        $pon = app(InfrastructurePositionService::class)->createPort(
            app(InfrastructurePositionService::class)->createSlot($this->oltA, 1), 3);
        $odp = $this->node('odp', ['parent_id' => $pon->id], 'ODP-SMN-07', 'ODP Masjid');
        $user = $this->cabangUser($this->cabangA);

        $options = $this->search($user, ['q' => 'masjid']);

        $this->assertSame([$odp->id], array_column($options, 'id'));
        $this->assertSame('Region Satu', $options[0]['pop']);
        $this->assertStringStartsWith('Siman Utara → ', $options[0]['label']);
        $this->assertStringEndsWith('ODP Masjid', $options[0]['label']);

        // Nama OLT di jalur juga cocok — ketik nama OLT, ODP di bawahnya ikut.
        $this->assertContains($odp->id, array_column($this->search($user, ['q' => 'siman utara']), 'id'));
        // Filter tipe.
        $this->assertSame([$odp->id], array_column($this->search($user, ['q' => 'siman', 'types' => ['odp']]), 'id'));
        // Wildcard LIKE diperlakukan literal.
        $this->assertSame([], $this->search($user, ['q' => '%']));
    }

    /**
     * P4 (ADHOC-318): kotak Cari Titik di Master Node membuka hasil lewat
     * `open_url` yang dirender server — ODP di bawah PON (tidak ada di pohon
     * awal) langsung terpilih di inspector.
     */
    #[Test]
    public function hasil_cari_titik_membawa_tautan_buka_master_node_yang_memilih_node_dalam(): void
    {
        $pon = app(InfrastructurePositionService::class)->createPort(
            app(InfrastructurePositionService::class)->createSlot($this->oltA, 1), 3);
        $odp = $this->node('odp', ['parent_id' => $pon->id], 'ODP-SMN-09', 'ODP Pasar');
        $user = $this->cabangUser($this->cabangA);

        $options = $this->search($user, ['q' => 'pasar']);
        $this->assertSame(route('network.nodes.index', ['node' => $odp->id]), $options[0]['open_url']);

        $this->withoutVite();
        $this->actingAs($user)->get($options[0]['open_url'])
            ->assertOk()
            ->assertViewHas('selectedNodeId', $odp->id)
            ->assertSee('Cari titik (OLT/PON/ODP)');
    }

    #[Test]
    public function node_cabang_lain_tidak_muncul_dan_within_cabang_lain_ditolak(): void
    {
        $oltB = $this->node('olt_chassis', ['anchor_pop_id' => $this->cabangB->id], 'OLT-DUA', 'Siman Selatan');
        $user = $this->cabangUser($this->cabangA);

        $this->assertSame([$this->oltA->id], array_column($this->search($user, ['q' => 'siman']), 'id'));

        $this->actingAs($user)->getJson(route('network.nodes.search', ['within' => $oltB->id]))->assertForbidden();
    }

    #[Test]
    public function within_membatasi_ke_subtree_node(): void
    {
        $oltLain = $this->node('olt_chassis', ['anchor_pop_id' => $this->cabangA->id], 'OLT-LAIN', 'Siman Lain');
        $user = $this->cabangUser($this->cabangA);

        $this->assertSame([$this->oltA->id], array_column($this->search($user, ['q' => 'siman', 'within' => $this->oltA->id]), 'id'));
        $this->assertSame([$oltLain->id], array_column($this->search($user, ['q' => 'siman', 'within' => $oltLain->id]), 'id'));
    }

    #[Test]
    public function hasil_maksimal_20_dan_jumlah_query_tidak_tumbuh_dengan_jumlah_node(): void
    {
        $positions = app(InfrastructurePositionService::class);
        $owner = User::factory()->create(['role_id' => Role::where('code', 'owner')->firstOrFail()->id]);
        $user = $this->cabangUser($this->cabangA);
        $positions->generateStructure($this->oltA, 1, 2, null, $owner);
        $this->search($user, ['q' => 'OLT-SATU']);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->search($user, ['q' => 'OLT-SATU']);
        $small = count(DB::getQueryLog());
        DB::disableQueryLog();

        $positions->generateStructure($this->oltA, 4, 16, null, $owner);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $options = $this->search($user, ['q' => 'OLT-SATU']);
        $large = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(20, $options);
        // Kode persis di urutan pertama.
        $this->assertSame($this->oltA->id, $options[0]['id']);
        $this->assertSame($small, $large, 'Jumlah query Cari Titik tidak boleh bergantung pada jumlah node.');
    }
}
