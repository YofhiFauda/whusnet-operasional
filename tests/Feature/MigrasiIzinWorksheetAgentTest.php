<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Prod hanya menjalankan `migrate` saat deploy (tanpa seeder), jadi fitur
 * `agent_worksheet`, role `agent`, dan izin "Tetapkan Role Agent" tak pernah
 * terbentuk di sana. Migration ini membuatnya — tanpa menyentuh matrix role
 * yang sudah diatur manual di prod.
 */
class MigrasiIzinWorksheetAgentTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = '2026_12_09_100000_add_agent_worksheet_permissions_and_role.php';

    /**
     * Keadaan prod: semua RBAC lama ada, tapi tak ada jejak agent sama sekali.
     */
    private function keadaanProd(): void
    {
        $this->seed(DatabaseSeeder::class);

        $permissionIds = Permission::where('code', 'like', 'agent_worksheet.%')
            ->orWhere('code', 'like', 'users_assign_role.agent.%')->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        Permission::whereIn('id', $permissionIds)->delete();
        Feature::whereIn('code', ['agent_worksheet', 'users_assign_role.agent'])->delete();

        $agent = Role::where('code', 'agent')->first();
        if ($agent) {
            DB::table('role_permissions')->where('role_id', $agent->id)->delete();
            $agent->delete();
        }
    }

    private function jalankan(): void
    {
        (require database_path('migrations/'.self::FILE))->up();
    }

    /**
     * @return list<string>
     */
    private function izinRole(string $roleCode): array
    {
        return Role::where('code', $roleCode)->firstOrFail()
            ->permissions()->pluck('code')->sort()->values()->all();
    }

    #[Test]
    public function membuat_feature_izin_dan_role_agent_yang_hilang_di_prod(): void
    {
        $this->keadaanProd();
        $this->assertNull(Role::where('code', 'agent')->first());

        $this->jalankan();

        $this->assertNotNull(Feature::where('code', 'agent_worksheet')->first());
        foreach (['view', 'assign', 'validate', 'approve'] as $aksi) {
            $this->assertNotNull(Permission::where('code', "agent_worksheet.{$aksi}")->first(), $aksi);
        }
        $this->assertNotNull(Permission::where('code', 'users_assign_role.agent.assign')->first());

        $this->assertSame(
            ['kolektor.deposit', 'kolektor.pay', 'kolektor.qr.pay', 'kolektor.view', 'kolektor.visit', 'qr_scan.view'],
            $this->izinRole('agent')
        );
        $this->assertSame(['agent_worksheet.assign', 'agent_worksheet.validate', 'agent_worksheet.view'], array_values(array_filter($this->izinRole('kolektor'), fn ($c) => str_starts_with($c, 'agent_worksheet.'))));
        $this->assertSame(['agent_worksheet.assign', 'agent_worksheet.view'], array_values(array_filter($this->izinRole('pop_admin'), fn ($c) => str_starts_with($c, 'agent_worksheet.'))));
        $this->assertSame(['agent_worksheet.approve', 'agent_worksheet.assign', 'agent_worksheet.view'], array_values(array_filter($this->izinRole('admin'), fn ($c) => str_starts_with($c, 'agent_worksheet.'))));
    }

    #[Test]
    public function tidak_mengembalikan_izin_lama_yang_sudah_dicabut_admin_prod(): void
    {
        $this->keadaanProd();

        $admin = Role::where('code', 'admin')->firstOrFail();
        $dicabut = Permission::where('code', 'payments.reject')->firstOrFail();
        $admin->permissions()->detach($dicabut->id);
        $sebelum = $this->izinRole('admin');

        $this->jalankan();

        $sesudah = array_values(array_filter($this->izinRole('admin'), fn ($c) => ! str_starts_with($c, 'agent_worksheet.')));
        $this->assertSame($sebelum, $sesudah, 'Hanya izin agent_worksheet yang boleh bertambah.');
        $this->assertNotContains('payments.reject', $sesudah);
    }

    #[Test]
    public function dijalankan_ulang_tidak_mengembalikan_izin_agent_yang_dicabut(): void
    {
        $this->keadaanProd();
        $this->jalankan();

        $kolektor = Role::where('code', 'kolektor')->firstOrFail();
        $kolektor->permissions()->detach(Permission::where('code', 'agent_worksheet.validate')->value('id'));
        $agent = Role::where('code', 'agent')->firstOrFail();
        $agent->permissions()->detach(Permission::where('code', 'kolektor.visit')->value('id'));

        $this->jalankan();

        $this->assertNotContains('agent_worksheet.validate', $this->izinRole('kolektor'));
        $this->assertNotContains('kolektor.visit', $this->izinRole('agent'));
        $this->assertSame(1, Role::where('code', 'agent')->count());
        $this->assertSame(1, Permission::where('code', 'agent_worksheet.view')->count());
    }
}
