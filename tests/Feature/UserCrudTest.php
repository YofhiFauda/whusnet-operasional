<?php

namespace Tests\Feature;

use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $compiledPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'whusnet-test-views';
        if (! is_dir($compiledPath)) {
            @mkdir($compiledPath, 0777, true);
        }

        config()->set('view.compiled', $compiledPath);
    }

    public function test_create_user_page_loads(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $response = $this->get(route('users.create'));

        $response->assertOk();
        $response->assertSee('Tambah User');
        $response->assertSee('Konfirmasi & Simpan', false);
    }

    public function test_admin_can_create_basic_user(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $role = Role::where('name', 'Teknisi')->firstOrFail();
        $pop = Pop::create([
            'code' => 'POP-CRUD-01',
            'pop_code' => 'CR1',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region CRUD 01',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $payload = [
            'name' => 'User Baru',
            'email' => 'user.baru@example.com',
            'phone' => '081234567890',
            'status' => 'active',
            'role_id' => $role->id,
            'scope_type' => 'selected_pop',
            'pop_ids' => [$pop->id],
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ];

        $response = $this->post(route('users.store'), $payload);

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('success');

        $user = User::where('email', 'user.baru@example.com')->firstOrFail();

        $this->assertSame('User Baru', $user->name);
        $this->assertSame('081234567890', $user->phone);
        $this->assertSame('active', $user->status->value);
        $this->assertSame($role->id, $user->role_id);
        $this->assertTrue($user->pops->contains($pop));
        $this->assertTrue(Hash::check('Password123!', $user->password));
    }

    public function test_admin_can_update_basic_user_fields(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $adminRole = Role::where('name', 'Admin')->firstOrFail();
        $teknisiRole = Role::where('name', 'Teknisi')->firstOrFail();
        $popA = Pop::create([
            'code' => 'POP-CRUD-02',
            'pop_code' => 'CR2',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region CRUD 02',
            'type' => 'cabang',
            'status' => 'active',
        ]);
        $popB = Pop::create([
            'code' => 'POP-CRUD-03',
            'pop_code' => 'CR3',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region CRUD 03',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $user = User::factory()->create([
            'name' => 'User Lama',
            'email' => 'user.lama@example.com',
            'phone' => '0800000000',
            'status' => 'inactive',
            'role_id' => $teknisiRole->id,
            'password' => bcrypt('old-password123'),
        ]);
        $user->pops()->sync([$popA->id]);

        $response = $this->put(route('users.update', $user), [
            'name' => 'User Baru Diedit',
            'email' => 'user.baru.diedit@example.com',
            'phone' => '081111111111',
            'status' => 'active',
            'role_id' => $adminRole->id,
            'scope_type' => 'selected_pop',
            'pop_ids' => [$popB->id],
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('success');

        $user->refresh();

        $this->assertSame('User Baru Diedit', $user->name);
        $this->assertSame('user.baru.diedit@example.com', $user->email);
        $this->assertSame('081111111111', $user->phone);
        $this->assertSame('active', $user->status->value);
        $this->assertSame($adminRole->id, $user->role_id);
        $this->assertTrue($user->pops->contains($popB));
        $this->assertFalse($user->pops->contains($popA));
        $this->assertTrue(Hash::check('NewPassword123!', $user->password));
    }

    public function test_create_user_view_renders_password_criteria_and_toggle(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $response = $this->get(route('users.create'));

        $response->assertOk();
        $response->assertSee('Minimal 8 karakter', false);
        $response->assertSee('Huruf besar dan huruf kecil', false);
        $response->assertSee('Minimal 1 angka', false);
        $response->assertSee('Minimal 1 simbol (!@#$%dst)', false);
        $response->assertSee('Kekuatan Sandi:', false);
        $response->assertSee('showPassword', false);
        $response->assertSee('showConfirm', false);
    }

    public function test_create_user_validates_password_complexity_rules(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $role = Role::where('name', 'Teknisi')->firstOrFail();

        // Weak password: only lowercase, no symbols, no numbers, < 8 chars
        $response = $this->post(route('users.store'), [
            'name' => 'Test Password User',
            'email' => 'test.password@example.com',
            'status' => 'active',
            'role_id' => $role->id,
            'scope_type' => 'all_pop',
            'password' => 'weak',
            'password_confirmation' => 'weak',
        ]);

        $response->assertSessionHasErrors(['password']);
        $errors = session('errors')->get('password');
        $this->assertContains('Password user minimal 8 karakter.', $errors);
        $this->assertContains('Password user wajib kombinasi huruf besar dan huruf kecil.', $errors);
        $this->assertContains('Password user wajib mengandung minimal 1 angka.', $errors);
        $this->assertContains('Password user wajib mengandung minimal 1 simbol (!@#$% dst).', $errors);
    }

    public function test_admin_can_designate_single_fop_as_pengajuan_barang_approver(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $fopRole = Role::where('code', 'fop')->firstOrFail();

        $response = $this->post(route('users.store'), [
            'name' => 'FOP Approver',
            'email' => 'fop.approver@example.com',
            'status' => 'active',
            'role_id' => $fopRole->id,
            'scope_type' => 'all_pop',
            'is_pengajuan_barang_approver' => '1',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertRedirect(route('users.index'));
        $fop = User::where('email', 'fop.approver@example.com')->firstOrFail();
        $this->assertTrue($fop->is_pengajuan_barang_approver);

        // Centang dicabut (checkbox gak dikirim sama sekali kalau unchecked).
        $this->put(route('users.update', $fop), [
            'name' => $fop->name,
            'email' => $fop->email,
            'status' => 'active',
            'role_id' => $fopRole->id,
            'scope_type' => 'all_pop',
        ]);

        $this->assertFalse($fop->refresh()->is_pengajuan_barang_approver);
    }
}
