<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use App\Services\EffectiveAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Satu Master Agent (rancangan-satu-master-agent.md §5.5): menu Master Agent
 * Busdev jadi "Daftar Agent" baca-saja berisi akun agent penagih. Busdev tak
 * lagi membuat/mengubah agent — kalau jalur tulis lama tersisa, data agent
 * kembali terbelah dua tempat seperti sebelum perubahan ini.
 */
class DaftarAgentBusdevBacaSajaTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
    }

    private function busdev(?Pop $pop = null): User
    {
        $role = Role::where('code', 'business_development')->firstOrFail();
        $user = User::factory()->create(['status' => 'active', 'role_id' => $role->id]);
        $scope = UserRoleScope::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => $pop ? ScopeType::SELECTED_POP : ScopeType::ALL_POP,
        ]);
        if ($pop) {
            UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $pop->id]);
        }
        app(EffectiveAccessService::class)->clearCache($user);

        return $user;
    }

    #[Test]
    public function daftar_menampilkan_akun_agent_kolektor_dan_hitungan(): void
    {
        $pop = $this->makePop('DAB1');
        $kolektor = $this->makeUser('kolektor', $pop, ['name' => 'Kolektor Induk Dab']);
        $agent = $this->makeAgent($kolektor, $pop);
        $agent->forceFill(['name' => 'Agent Daftar Dab', 'phone' => '081299990001'])->save();

        foreach (['DAB1-01', 'DAB1-02'] as $code) {
            $this->makeCustomer($pop, $code)->forceFill(['referral_agent_user_id' => $agent->id])->saveQuietly();
        }
        $this->makeCustomer($pop, 'DAB1-03', $kolektor, $agent);

        $this->actingAs($this->busdev())
            ->get(route('business-development.agents.index'))
            ->assertOk()
            ->assertSee('Daftar Agent')
            ->assertSee('Agent Daftar Dab')
            ->assertSee('081299990001')
            ->assertSee('Kolektor Induk Dab')
            ->assertSee('Region DAB1')
            ->assertSee('data-referral-count="2"', false)
            ->assertSee('data-collected-count="1"', false);
    }

    #[Test]
    public function cari_nama_atau_hp(): void
    {
        $pop = $this->makePop('DAB2');
        $kolektor = $this->makeUser('kolektor', $pop);
        $this->makeAgent($kolektor, $pop)->forceFill(['name' => 'Agent Cari Satu', 'phone' => '0811111'])->save();
        $this->makeAgent($kolektor, $pop)->forceFill(['name' => 'Agent Cari Dua', 'phone' => '0822222'])->save();

        $this->actingAs($this->busdev())
            ->get(route('business-development.agents.index', ['search' => '0822222']))
            ->assertOk()
            ->assertSee('Agent Cari Dua')
            ->assertDontSee('Agent Cari Satu');
    }

    #[Test]
    public function rute_tulis_master_agent_sudah_tidak_ada(): void
    {
        $this->assertFalse(Route::has('business-development.agents.create'));
        $this->assertFalse(Route::has('business-development.agents.store'));
        $this->assertFalse(Route::has('business-development.agents.edit'));
        $this->assertFalse(Route::has('business-development.agents.update'));
        $this->assertFalse(Route::has('business-development.agents.toggle'));

        $this->actingAs($this->busdev())
            ->post('/business-development/agents', ['code' => 'X', 'name' => 'Y'])
            ->assertStatus(405);
    }

    #[Test]
    public function halaman_tidak_punya_tombol_tambah_atau_ubah(): void
    {
        $this->actingAs($this->busdev())
            ->get(route('business-development.agents.index'))
            ->assertOk()
            ->assertDontSee('Tambah Agent')
            ->assertDontSee('Nonaktifkan')
            ->assertSee('menu Users');
    }

    /** Fokus review 4: scope Region pengguna membatasi agent & hitungannya. */
    #[Test]
    public function pengguna_selected_pop_hanya_melihat_agent_region_sendiri(): void
    {
        $popA = $this->makePop('DAB3');
        $popB = $this->makePop('DAB4');
        $agentA = $this->makeAgent($this->makeUser('kolektor', $popA), $popA);
        $agentA->forceFill(['name' => 'Agent Region A'])->save();
        $agentB = $this->makeAgent($this->makeUser('kolektor', $popB), $popB);
        $agentB->forceFill(['name' => 'Agent Region B'])->save();

        // Agent A punya referral di Region B — tak boleh ikut terhitung
        // untuk pengguna yang cuma pegang Region A.
        $this->makeCustomer($popA, 'DAB3-01')->forceFill(['referral_agent_user_id' => $agentA->id])->saveQuietly();
        $this->makeCustomer($popB, 'DAB4-01')->forceFill(['referral_agent_user_id' => $agentA->id])->saveQuietly();

        $this->actingAs($this->busdev($popA))
            ->get(route('business-development.agents.index'))
            ->assertOk()
            ->assertSee('Agent Region A')
            ->assertDontSee('Agent Region B')
            ->assertSee('data-referral-count="1"', false);
    }

    #[Test]
    public function migrasi_membuang_permission_tulis_agents(): void
    {
        $migration = require database_path('migrations/2026_12_12_120100_remove_agents_write_permissions.php');

        $featureId = DB::table('features')->where('code', 'agents')->value('id');
        $roleId = Role::where('code', 'business_development')->value('id');
        foreach (['create', 'update'] as $action) {
            $permissionId = DB::table('permissions')->insertGetId([
                'feature_id' => $featureId,
                'action_id' => DB::table('actions')->where('code', $action)->value('id'),
                'code' => "agents.{$action}",
                'name' => "agents {$action}",
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }

        $migration->up();

        $this->assertFalse(DB::table('permissions')->whereIn('code', ['agents.create', 'agents.update'])->exists());
        $this->assertTrue(DB::table('permissions')->where('code', 'agents.view')->exists());
        $this->assertSame('Daftar Agent', DB::table('features')->where('code', 'agents')->value('name'));
    }
}
