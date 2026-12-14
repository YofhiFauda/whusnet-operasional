<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use App\Services\EffectiveAccessService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SidebarRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    #[Test]
    public function owner_sees_structured_sidebar_groups_and_no_gradients(): void
    {
        $ownerRole = Role::where('code', 'owner')->firstOrFail();
        $owner = User::factory()->create([
            'role_id' => $ownerRole->id,
            'status' => 'active',
            'name' => 'Owner Sidebar',
        ]);
        app(EffectiveAccessService::class)->clearCache($owner);

        $response = $this->actingAs($owner)->get(route('dashboard'));
        $response->assertOk();

        $response->assertSee('Pelanggan &amp; Komersial', false);
        $response->assertSee('Antrean &amp; Layanan', false);
        $response->assertSee('Keuangan &amp; Penagihan', false);
        $response->assertSee('Jaringan &amp; Lapangan', false);
        $response->assertSee('Logistik &amp; Gudang', false);
        $response->assertSee('Stok &amp; Mutasi', false);
        $response->assertSee('Transfer &amp; Permintaan', false);
        $response->assertSee('Laporan &amp; PIC Gudang', false);
        $response->assertSee('Pelaporan &amp; Audit', false);
        $response->assertSee('Laporan Operasional', false);
        $response->assertSee('Pengaturan &amp; Master', false);

        // Footer shows Role · Region Scope, solid sky avatar (no gradient)
        $response->assertSee('Owner · Semua Region');
        $response->assertDontSee('bg-gradient-to-br from-sky-500 to-indigo-600', false);
    }

    #[Test]
    public function active_route_marks_parent_expanded_and_subitem_current(): void
    {
        $ownerRole = Role::where('code', 'owner')->firstOrFail();
        $owner = User::factory()->create([
            'role_id' => $ownerRole->id,
            'status' => 'active',
        ]);
        app(EffectiveAccessService::class)->clearCache($owner);

        $response = $this->actingAs($owner)->get('/customers');
        $response->assertOk();

        $html = $response->getContent();
        $this->assertStringContainsString('aria-expanded="true"', $html);
        $this->assertStringContainsString('aria-controls="submenu-pelanggan"', $html);
        $this->assertStringContainsString('id="submenu-pelanggan"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('sidebar-nav-item-active', $html);
        $this->assertStringContainsString('sidebar-subitem-active', $html);
    }

    #[Test]
    public function scoped_user_footer_displays_role_and_pop_count(): void
    {
        $pop = Pop::create([
            'code' => 'SBR',
            'pop_code' => 'SBR',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Sidebar',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $adminRole = Role::where('code', 'admin')->firstOrFail();
        $user = User::factory()->create([
            'role_id' => $adminRole->id,
            'status' => 'active',
        ]);
        $scope = UserRoleScope::create([
            'user_id' => $user->id,
            'role_id' => $adminRole->id,
            'scope_type' => ScopeType::SELECTED_POP,
        ]);
        UserRoleScopeTarget::create([
            'user_role_scope_id' => $scope->id,
            'pop_id' => $pop->id,
        ]);
        app(EffectiveAccessService::class)->clearCache($user);

        $response = $this->actingAs($user)->get(route('customers.index'));
        $response->assertOk();
        $response->assertSee($adminRole->name.' · 1 Region');
    }

    #[Test]
    public function history_only_ticket_role_sees_jaringan_group_and_history_link(): void
    {
        $role = Role::create(['name' => 'Arsip Tiket Sidebar', 'code' => 'arsip_tiket_sb', 'is_system' => false]);
        $role->permissions()->sync([
            Permission::where('code', 'tickets.history.view')->firstOrFail()->id,
        ]);

        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        UserRoleScope::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::ALL_POP,
        ]);
        app(EffectiveAccessService::class)->clearCache($user);

        $response = $this->actingAs($user)->get(route('tickets.history'));
        $response->assertOk();
        $response->assertSee('Jaringan &amp; Lapangan', false);
        $response->assertSee('Ticketing');
        $response->assertSee('History Ticketing');
        $response->assertDontSee('Pelanggan &amp; Komersial', false);
        $response->assertDontSee('Logistik &amp; Gudang', false);
    }

    #[Test]
    public function pengajuan_barang_only_role_sees_logistik_group(): void
    {
        $role = Role::create(['name' => 'Pemohon Barang', 'code' => 'pemohon_barang_sb', 'is_system' => false]);
        $role->permissions()->sync([
            Permission::where('code', 'warehouse_pengajuan_barang.view')->firstOrFail()->id,
        ]);

        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        UserRoleScope::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::ALL_POP,
        ]);
        app(EffectiveAccessService::class)->clearCache($user);

        $response = $this->actingAs($user)->get(route('warehouse.pengajuan-barang.index'));
        $response->assertOk();
        $response->assertSee('Logistik &amp; Gudang', false);
        $response->assertSee('Transfer &amp; Permintaan', false);
        $response->assertSee('Pengajuan Barang');
        $response->assertDontSee('Stok &amp; Mutasi', false);
    }
}
