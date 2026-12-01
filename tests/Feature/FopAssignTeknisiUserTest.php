<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Services\EffectiveAccessService;
use App\Services\RoleAssignmentFeatureService;
use App\Services\RoleManagementService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * FOP dengan users.create/update hanya boleh menetapkan role yang izin
 * "Tetapkan Role"-nya sudah diberikan lewat matrix (users_assign_role.{kode}.assign).
 * Role tanpa izin itu tetap ditolak guard eskalasi.
 */
class FopAssignTeknisiUserTest extends TestCase
{
    use RefreshDatabase;

    private User $fop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $fopRole = Role::where('code', 'fop')->firstOrFail();
        $fopRole->permissions()->syncWithoutDetaching(
            Permission::whereIn('code', ['users.create', 'users.update'])->pluck('id')->all()
        );
        $this->grantAssignRole($fopRole, 'teknisi');

        $this->fop = User::factory()->create(['role_id' => $fopRole->id, 'status' => 'active']);
        UserRoleScope::create([
            'user_id' => $this->fop->id,
            'role_id' => $fopRole->id,
            'scope_type' => ScopeType::ALL_POP,
        ]);

        $this->assertTrue($this->fop->fresh()->hasPermission('users.create'), 'Prasyarat: FOP harus punya users.create.');
        $this->assertFalse($this->fop->fresh()->hasPermission('roles.update'), 'Prasyarat: FOP tidak boleh punya roles.update.');
    }

    private function grantAssignRole(Role $grantee, string $targetRoleCode): void
    {
        $target = Role::where('code', $targetRoleCode)->firstOrFail();
        $permission = Permission::where('code', RoleAssignmentFeatureService::permissionCodeFor($target))->firstOrFail();
        $grantee->permissions()->syncWithoutDetaching([$permission->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(int $roleId, array $overrides = []): array
    {
        return array_merge([
            'name' => 'User Baru',
            'email' => 'user-'.uniqid().'@example.test',
            'status' => 'active',
            'role_id' => $roleId,
            'scope_type' => 'all_pop',
            'password' => 'Rahasia!123',
            'password_confirmation' => 'Rahasia!123',
        ], $overrides);
    }

    #[Test]
    public function fop_with_assign_teknisi_permission_can_create_teknisi_user(): void
    {
        $teknisi = Role::where('code', 'teknisi')->firstOrFail();

        $this->actingAs($this->fop)
            ->post(route('users.store'), $this->userPayload($teknisi->id, ['email' => 'teknisi-fop@example.test']))
            ->assertSessionDoesntHaveErrors('role_id');

        $this->assertDatabaseHas('users', ['email' => 'teknisi-fop@example.test', 'role_id' => $teknisi->id]);
    }

    #[Test]
    public function fop_can_edit_user_and_set_teknisi_role(): void
    {
        $teknisi = Role::where('code', 'teknisi')->firstOrFail();
        $target = User::factory()->create(['role_id' => $teknisi->id, 'status' => 'active']);
        UserRoleScope::create(['user_id' => $target->id, 'role_id' => $teknisi->id, 'scope_type' => ScopeType::ALL_POP]);

        $this->actingAs($this->fop)
            ->put(route('users.update', $target), [
                'name' => $target->name,
                'email' => $target->email,
                'status' => 'active',
                'role_id' => $teknisi->id,
                'scope_type' => 'all_pop',
            ])
            ->assertSessionDoesntHaveErrors('role_id');

        $this->assertSame('teknisi', $target->fresh()->role->code);
    }

    #[Test]
    public function fop_without_assign_permission_cannot_create_helpdesk_user(): void
    {
        $helpdesk = Role::where('code', 'helpdesk')->firstOrFail();

        $response = $this->actingAs($this->fop)
            ->post(route('users.store'), $this->userPayload($helpdesk->id, ['email' => 'helpdesk-fop@example.test']))
            ->assertSessionHasErrors('role_id');

        // Pesan harus menyebut izin yang kurang, supaya admin tahu apa yang dicentang.
        $this->assertStringContainsString(
            'Butuh izin: users_assign_role.helpdesk.assign',
            $response->getSession()->get('errors')->first('role_id')
        );
        $this->assertDatabaseMissing('users', ['email' => 'helpdesk-fop@example.test']);
    }

    #[Test]
    public function fop_with_assign_helpdesk_permission_can_create_helpdesk_user(): void
    {
        $this->grantAssignRole($this->fop->role, 'helpdesk');
        // Izin user di-cache (EffectiveAccessService); grant langsung ke DB perlu clear cache.
        app(EffectiveAccessService::class)->clearCache($this->fop);
        $helpdesk = Role::where('code', 'helpdesk')->firstOrFail();

        $this->actingAs($this->fop)
            ->post(route('users.store'), $this->userPayload($helpdesk->id, ['email' => 'helpdesk-ok@example.test']))
            ->assertSessionDoesntHaveErrors('role_id');

        $this->assertDatabaseHas('users', ['email' => 'helpdesk-ok@example.test', 'role_id' => $helpdesk->id]);
    }

    #[Test]
    public function fop_cannot_create_user_with_owner_role(): void
    {
        $owner = Role::where('code', 'owner')->firstOrFail();

        $this->actingAs($this->fop)
            ->post(route('users.store'), $this->userPayload($owner->id, ['email' => 'owner-fop@example.test']))
            ->assertSessionHasErrors('role_id');

        $this->assertDatabaseMissing('users', ['email' => 'owner-fop@example.test']);
    }

    #[Test]
    public function fop_cannot_edit_user_whose_current_role_it_may_not_assign(): void
    {
        $teknisi = Role::where('code', 'teknisi')->firstOrFail();
        $admin = Role::where('code', 'admin')->firstOrFail();
        $target = User::factory()->create(['role_id' => $admin->id, 'status' => 'active']);
        UserRoleScope::create(['user_id' => $target->id, 'role_id' => $admin->id, 'scope_type' => ScopeType::ALL_POP]);

        $this->actingAs($this->fop)
            ->put(route('users.update', $target), [
                'name' => 'Admin Diubah',
                'email' => $target->email,
                'status' => 'active',
                'role_id' => $teknisi->id,
                'scope_type' => 'all_pop',
            ])
            ->assertSessionHasErrors('role_id');

        $this->assertSame('admin', $target->fresh()->role->code);
    }

    #[Test]
    public function fop_cannot_grant_itself_assign_permission_through_matrix(): void
    {
        $fopRole = $this->fop->role;
        $before = $fopRole->permissions()->pluck('permissions.id')->sort()->values()->all();
        $extra = Permission::where('code', RoleAssignmentFeatureService::permissionCodeFor(Role::where('code', 'helpdesk')->firstOrFail()))->firstOrFail();

        $this->actingAs($this->fop)
            ->put(route('roles.update', $fopRole), ['permissions' => array_merge($before, [$extra->id])])
            ->assertForbidden();

        $this->assertSame($before, $fopRole->permissions()->pluck('permissions.id')->sort()->values()->all());
    }

    /**
     * Mencentang "Tetapkan Role" tidak boleh diam-diam ikut mencentang `users.view`.
     */
    #[Test]
    public function assign_role_permission_does_not_auto_grant_users_view(): void
    {
        $permission = Permission::where('code', RoleAssignmentFeatureService::permissionCodeFor(Role::where('code', 'teknisi')->firstOrFail()))->firstOrFail();

        $ids = app(RoleManagementService::class)->withAutoViewGrants([$permission->id]);

        $this->assertSame([$permission->id], $ids);
    }

    /**
     * Kode role berubah → izin "Tetapkan Role" ikut berganti kode, bukan jadi yatim.
     */
    #[Test]
    public function assign_role_permission_follows_role_code_rename(): void
    {
        $role = Role::create(['name' => 'Gudang Lama', 'code' => 'gudang_lama', 'is_system' => false]);
        app(RoleAssignmentFeatureService::class)->syncRole($role);
        $this->assertNotNull(Permission::where('code', 'users_assign_role.gudang_lama.assign')->first());

        $role->update(['code' => 'gudang_baru']);
        app(RoleAssignmentFeatureService::class)->syncRole($role->fresh(), 'gudang_lama');

        $this->assertNull(Permission::where('code', 'users_assign_role.gudang_lama.assign')->first());
        $this->assertNotNull(Permission::where('code', 'users_assign_role.gudang_baru.assign')->first());
    }
}
