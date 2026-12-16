<?php

namespace Tests\Concerns;

use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Ganti role user lewat form Edit User yang asli (PUT users.update) sebagai
 * Owner — jalur nyata, bukan update model langsung, supaya guard validator
 * ikut teruji. Dipakai test ADHOC-386 soal ganti role penagih.
 */
trait GantiRoleUser
{
    protected function gantiRole(User $user, string $roleCode, Pop $pop): TestResponse
    {
        $this->loginAsAdmin();

        return $this->from(route('users.edit', $user))->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'status' => 'active',
            'role_id' => Role::where('code', $roleCode)->value('id'),
            'scope_type' => 'selected_pop',
            'pop_ids' => [$pop->id],
            'parent_collector_id' => $user->parent_collector_id,
        ]);
    }

    protected function assertRoleTetap(User $user, string $roleCode): void
    {
        $this->assertSame($roleCode, $user->fresh()->role->code, 'Role tak boleh berubah selama guard menolak.');
    }
}
