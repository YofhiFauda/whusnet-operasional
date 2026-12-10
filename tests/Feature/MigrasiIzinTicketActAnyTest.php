<?php

namespace Tests\Feature;

use App\Models\Action;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Prod hanya menjalankan `migrate` saat deploy (tanpa seeder), jadi action
 * `act_any` dan izin `tickets.act_any` tak pernah terbentuk di sana: NOC tak
 * bisa memproses tiket pra-FOP milik Helpdesk. Migration ini membuatnya tanpa
 * menyentuh matrix role yang sudah diatur manual di prod.
 */
class MigrasiIzinTicketActAnyTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = '2026_12_10_100100_add_tickets_act_any_permission.php';

    /**
     * Keadaan prod: semua RBAC lama ada, tapi action act_any & izinnya tidak.
     */
    private function keadaanProd(): void
    {
        $this->seed(DatabaseSeeder::class);

        $permissionIds = Permission::where('code', 'tickets.act_any')->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        Permission::whereIn('id', $permissionIds)->delete();
        Action::where('code', 'act_any')->delete();
    }

    private function jalankan(): void
    {
        (require database_path('migrations/'.self::FILE))->up();
    }

    private function roleMemegang(string $roleCode): bool
    {
        return Role::where('code', $roleCode)->firstOrFail()
            ->permissions()->where('permissions.code', 'tickets.act_any')->exists();
    }

    #[Test]
    public function membuat_action_dan_izin_act_any_yang_hilang_di_prod(): void
    {
        $this->keadaanProd();
        $this->assertNull(Action::where('code', 'act_any')->first());

        $this->jalankan();

        $this->assertNotNull(Action::where('code', 'act_any')->first());
        $this->assertNotNull(Permission::where('code', 'tickets.act_any')->first());
        $this->assertTrue($this->roleMemegang('noc'));
        $this->assertFalse($this->roleMemegang('helpdesk'), 'Selain NOC dicentang manual di Role Matrix.');

        $noc = User::factory()->create(['role_id' => Role::where('code', 'noc')->value('id'), 'status' => 'active']);
        $this->assertTrue($noc->fresh()->hasPermission('tickets.act_any'));
    }

    #[Test]
    public function dijalankan_ulang_tidak_mengembalikan_izin_yang_dicabut(): void
    {
        $this->keadaanProd();
        $this->jalankan();

        Role::where('code', 'noc')->firstOrFail()->permissions()
            ->detach(Permission::where('code', 'tickets.act_any')->value('id'));

        $this->jalankan();

        $this->assertFalse($this->roleMemegang('noc'));
        $this->assertSame(1, Action::where('code', 'act_any')->count());
        $this->assertSame(1, Permission::where('code', 'tickets.act_any')->count());
    }
}
