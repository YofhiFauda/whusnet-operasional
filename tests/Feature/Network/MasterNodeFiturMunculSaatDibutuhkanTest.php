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
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Permintaan user 2026-12-08: Kapasitas perangkat, Registrasi Aset, dan
 * Generate Slot & PON selalu tampil di jalur utama sehingga Master Node terasa
 * rumit. Ketiganya sekarang hanya muncul saat dibutuhkan.
 */
class MasterNodeFiturMunculSaatDibutuhkanTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabang;

    private NetworkNode $olt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([FeatureSeeder::class, ActionSeeder::class, RoleSeeder::class,
            PermissionSeeder::class, NetworkNodeTypeSeeder::class, RolePermissionSeeder::class]);

        $this->cabang = Pop::factory()->create(['type' => 'cabang']);
        $this->olt = NetworkNode::factory()->create(['node_type_id' => NetworkNodeType::where('code', 'olt_chassis')->value('id'),
            'anchor_pop_id' => $this->cabang->id, 'parent_id' => null, 'code' => 'OLT-RINGKAS', 'name' => 'OLT Ringkas']);
    }

    #[Test]
    public function kapasitas_perangkat_disimpan_lewat_edit_detail(): void
    {
        $this->loginAsAdmin();

        $this->patch(route('network.nodes.update', $this->olt), ['name' => 'OLT Baru', 'capacity' => 4])
            ->assertSessionHasNoErrors();

        $this->assertSame(4, $this->olt->fresh()->capacity);

        // Dikosongkan = tidak diubah, bukan dihapus.
        $this->patch(route('network.nodes.update', $this->olt), ['name' => 'OLT Baru', 'capacity' => ''])
            ->assertSessionHasNoErrors();

        $this->assertSame(4, $this->olt->fresh()->capacity);
    }

    #[Test]
    public function kapasitas_di_bawah_slot_terisi_ditolak_tanpa_menyimpan_sebagian(): void
    {
        app(InfrastructurePositionService::class)->createSlot($this->olt, 3);
        $this->loginAsAdmin();

        $this->patch(route('network.nodes.update', $this->olt), ['name' => 'Nama Gagal', 'capacity' => 2])
            ->assertSessionHasErrors('capacity');

        $this->assertSame('OLT Ringkas', $this->olt->fresh()->name);
        $this->assertNull($this->olt->fresh()->capacity);
    }

    #[Test]
    public function form_edit_detail_perangkat_punya_isian_kapasitas_dan_panel_tidak_lagi(): void
    {
        $this->loginAsAdmin();

        $this->get(route('network.nodes.show', $this->olt))->assertOk()
            ->assertSee('Kapasitas perangkat (slot)')
            ->assertDontSee('action="'.route('network.nodes.capacity', $this->olt).'"', false);

        $this->get(route('network.nodes.panel', $this->olt))->assertOk()
            ->assertDontSee('action="'.route('network.nodes.capacity', $this->olt).'"', false)
            ->assertDontSee('Kapasitas perangkat (slot)');
    }

    #[Test]
    public function buat_otomatis_hanya_muncul_saat_perangkat_belum_punya_slot(): void
    {
        $this->loginAsAdmin();
        $generate = route('network.nodes.generate-structure.create', $this->olt);

        $this->get(route('network.nodes.panel', $this->olt))->assertOk()
            ->assertSee($generate, false)
            ->assertSee('Buat otomatis Slot &amp; PON', false);
        // Tombol permanen di header inspector sudah tidak ada.
        $this->get(route('network.nodes.index', ['node' => $this->olt->id]))->assertOk()
            ->assertDontSee($generate, false);

        app(InfrastructurePositionService::class)->createSlot($this->olt, 1);

        $this->get(route('network.nodes.panel', $this->olt))->assertOk()->assertDontSee($generate, false);
        $this->get(route('network.nodes.show', $this->olt))->assertOk()->assertDontSee($generate, false);
    }

    #[Test]
    public function registrasi_aset_ada_di_tab_aset_walau_belum_ada_aset(): void
    {
        $this->loginAsAdmin();
        $register = route('network.nodes.register-asset.create', $this->olt);

        $html = $this->get(route('network.nodes.inspector', $this->olt))->assertOk()->getContent();

        $this->assertStringContainsString('Aset Terpasang', $html);
        $this->assertSame(1, substr_count($html, $register));
        $this->assertGreaterThan(strpos($html, "x-show=\"inspectorTab === 'assets'\""), strpos($html, $register));
        $this->get(route('network.nodes.show', $this->olt))->assertOk()->assertSee($register, false);
    }

    #[Test]
    public function tanpa_izin_registrasi_aset_tombol_dan_tab_kosong_tidak_tampil(): void
    {
        $user = User::factory()->create(['role_id' => Role::where('code', 'atasan')->firstOrFail()->id]);
        $scope = UserRoleScope::create(['user_id' => $user->id, 'role_id' => $user->role_id, 'scope_type' => 'selected_pop']);
        UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $this->cabang->id]);
        app(EffectiveAccessService::class)->clearCache($user);
        $register = route('network.nodes.register-asset.create', $this->olt);

        $this->actingAs($user)->get(route('network.nodes.inspector', $this->olt))->assertOk()
            ->assertDontSee($register, false)
            ->assertDontSee('Aset Terpasang');
        $this->get(route('network.nodes.show', $this->olt))->assertOk()->assertDontSee($register, false);
    }
}
