<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Services\EffectiveAccessService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Kelola Role & Permission berbasis izin (roles.view/create/update/delete), bukan daftar
 * role per jabatan. Satu-satunya guard keras: role Owner hanya dikelola Owner.
 */
class RoleManagementPermissionTest extends TestCase
{
    use RefreshDatabase;

    private User $fop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $fopRole = Role::where('code', 'fop')->firstOrFail();
        $fopRole->permissions()->syncWithoutDetaching(
            Permission::whereIn('code', ['roles.view', 'roles.create', 'roles.update', 'roles.delete'])->pluck('id')->all()
        );

        $this->fop = User::factory()->create(['role_id' => $fopRole->id, 'status' => 'active']);
        UserRoleScope::create(['user_id' => $this->fop->id, 'role_id' => $fopRole->id, 'scope_type' => ScopeType::ALL_POP]);
        app(EffectiveAccessService::class)->clearCache($this->fop);

        $this->assertTrue($this->fop->fresh()->hasPermission('roles.update'), 'Prasyarat: FOP harus punya roles.update.');
    }

    private function ownerUser(): User
    {
        $owner = Role::where('code', 'owner')->firstOrFail();

        return User::factory()->create(['role_id' => $owner->id, 'status' => 'active']);
    }

    #[Test]
    public function role_with_roles_create_can_create_role(): void
    {
        $this->actingAs($this->fop)
            ->post(route('roles.store'), ['name' => 'Gudang Baru', 'code' => 'gudang_baru'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('roles', ['code' => 'gudang_baru']);
    }

    #[Test]
    public function role_without_roles_create_cannot_create_role(): void
    {
        $fopRole = $this->fop->role;
        $fopRole->permissions()->detach(Permission::where('code', 'roles.create')->value('id'));
        app(EffectiveAccessService::class)->clearCache($this->fop);

        $this->actingAs($this->fop)
            ->post(route('roles.store'), ['name' => 'Gudang Ditolak', 'code' => 'gudang_ditolak'])
            ->assertForbidden();

        $this->assertDatabaseMissing('roles', ['code' => 'gudang_ditolak']);
    }

    #[Test]
    public function role_with_roles_update_can_open_matrix_of_non_owner_role(): void
    {
        $teknisi = Role::where('code', 'teknisi')->firstOrFail();

        $this->actingAs($this->fop)
            ->get(route('roles.matrix', $teknisi))
            ->assertOk();
    }

    #[Test]
    public function non_owner_cannot_open_matrix_of_owner_role(): void
    {
        $owner = Role::where('code', 'owner')->firstOrFail();

        $this->actingAs($this->fop)
            ->get(route('roles.matrix', $owner))
            ->assertForbidden();
    }

    #[Test]
    public function non_owner_cannot_rename_owner_role(): void
    {
        $owner = Role::where('code', 'owner')->firstOrFail();

        $this->actingAs($this->fop)
            ->put(route('roles.update_role', $owner), ['name' => 'Owner Diganti', 'code' => 'owner'])
            ->assertForbidden();

        $this->assertSame('Owner', $owner->fresh()->name);
    }

    #[Test]
    public function non_owner_cannot_delete_owner_role(): void
    {
        $owner = Role::where('code', 'owner')->firstOrFail();

        $this->actingAs($this->fop)
            ->delete(route('roles.destroy', $owner))
            ->assertForbidden();

        $this->assertDatabaseHas('roles', ['id' => $owner->id]);
    }

    #[Test]
    public function role_with_roles_delete_can_delete_unused_custom_role(): void
    {
        $custom = Role::create(['name' => 'Sementara', 'code' => 'sementara', 'is_system' => false]);

        $this->actingAs($this->fop)
            ->delete(route('roles.destroy', $custom))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('roles', ['id' => $custom->id]);
    }

    #[Test]
    public function owner_can_still_manage_owner_role(): void
    {
        $owner = $this->ownerUser();

        $this->assertTrue(Role::where('code', 'owner')->firstOrFail()->canBeManagedBy($owner));
    }

    #[Test]
    public function user_without_roles_update_cannot_manage_any_role(): void
    {
        $noRoleUser = User::factory()->create([
            'role_id' => Role::where('code', 'sales')->firstOrFail()->id,
            'status' => 'active',
        ]);

        $this->assertFalse(Role::where('code', 'teknisi')->firstOrFail()->canBeManagedBy($noRoleUser));
    }

    private function permissionFopDoesNotHold(): Permission
    {
        $permission = Permission::whereNotNull('code')->get()
            ->first(fn (Permission $p) => ! $this->fop->fresh()->hasPermission($p->code));
        $this->assertNotNull($permission, 'Prasyarat: harus ada izin yang tidak dipegang FOP.');

        return $permission;
    }

    /**
     * Matrix hanya menampilkan izin yang dipegang actor, bukan semua izin di sistem.
     */
    #[Test]
    public function matrix_hides_permissions_the_actor_does_not_hold(): void
    {
        $teknisi = Role::where('code', 'teknisi')->firstOrFail();
        $notHeld = $this->permissionFopDoesNotHold();

        $this->actingAs($this->fop)
            ->get(route('roles.matrix', $teknisi))
            ->assertOk()
            ->assertDontSee('data-perm-code="'.$notHeld->code.'"', false);
    }

    /**
     * Izin role di luar hak actor tidak ditampilkan, tapi tetap dikirim sebagai input
     * tersembunyi — kalau tidak, Simpan diam-diam menghapusnya dari role.
     */
    #[Test]
    public function matrix_keeps_role_permissions_hidden_from_actor_on_save(): void
    {
        $teknisi = Role::where('code', 'teknisi')->firstOrFail();
        $notHeld = $this->permissionFopDoesNotHold();
        $teknisi->permissions()->syncWithoutDetaching([$notHeld->id]);

        $this->actingAs($this->fop)
            ->get(route('roles.matrix', $teknisi))
            ->assertOk()
            ->assertSee('<input type="hidden" name="permissions[]" value="'.$notHeld->id.'">', false);

        // Simulasi Simpan: input tersembunyi ikut terkirim, tidak ada error.
        $this->actingAs($this->fop)
            ->put(route('roles.update', $teknisi), ['permissions' => [$notHeld->id]])
            ->assertSessionMissing('error');

        $this->assertTrue($teknisi->fresh()->permissions()->where('permissions.id', $notHeld->id)->exists());
    }

    #[Test]
    public function owner_still_sees_all_permissions_in_matrix(): void
    {
        $teknisi = Role::where('code', 'teknisi')->firstOrFail();
        $notHeld = $this->permissionFopDoesNotHold();

        $this->actingAs($this->ownerUser())
            ->get(route('roles.matrix', $teknisi))
            ->assertOk()
            ->assertSee('data-perm-code="'.$notHeld->code.'"', false);
    }
}
