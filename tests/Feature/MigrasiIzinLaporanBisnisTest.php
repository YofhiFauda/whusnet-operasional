<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Prod hanya menjalankan `migrate` saat deploy (tanpa seeder), jadi feature
 * `business_report` (Laporan Bisnis) tak pernah terbentuk di sana: menu
 * Laporan Bisnis tak bisa dibuka dan tak muncul di Role Matrix. Migration ini
 * membuatnya tanpa menyentuh matrix role yang sudah diatur manual di prod.
 */
class MigrasiIzinLaporanBisnisTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = '2026_12_10_100000_add_business_report_permissions.php';

    /**
     * Keadaan prod: semua RBAC lama ada, tapi tak ada jejak business_report.
     */
    private function keadaanProd(): void
    {
        $this->seed(DatabaseSeeder::class);

        $permissionIds = Permission::where('code', 'like', 'business_report.%')->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        Permission::whereIn('id', $permissionIds)->delete();
        Feature::where('code', 'business_report')->delete();
    }

    private function jalankan(): void
    {
        (require database_path('migrations/'.self::FILE))->up();
    }

    /**
     * @return list<string>
     */
    private function izinLaporanBisnis(string $roleCode): array
    {
        return Role::where('code', $roleCode)->firstOrFail()
            ->permissions()->where('permissions.code', 'like', 'business_report.%')
            ->pluck('permissions.code')->sort()->values()->all();
    }

    #[Test]
    public function membuat_feature_dan_izin_laporan_bisnis_yang_hilang_di_prod(): void
    {
        $this->keadaanProd();
        $this->assertNull(Feature::where('code', 'business_report')->first());

        $this->jalankan();

        $this->assertNotNull(Feature::where('code', 'business_report')->where('is_active', true)->first());
        foreach (['owner', 'atasan', 'admin', 'pop_admin'] as $role) {
            $this->assertSame(['business_report.export', 'business_report.view'], $this->izinLaporanBisnis($role), $role);
        }
        $this->assertSame([], $this->izinLaporanBisnis('sales'), 'Sales tak boleh akses laporan keuangan.');
    }

    #[Test]
    public function admin_bisa_buka_laporan_bisnis_setelah_migration(): void
    {
        $this->keadaanProd();
        $this->jalankan();

        $admin = User::factory()->create(['role_id' => Role::where('code', 'admin')->value('id'), 'status' => 'active']);

        $this->assertTrue($admin->fresh()->hasPermission('business_report.view'));
    }

    #[Test]
    public function dijalankan_ulang_tidak_mengembalikan_izin_yang_dicabut(): void
    {
        $this->keadaanProd();
        $this->jalankan();

        $popAdmin = Role::where('code', 'pop_admin')->firstOrFail();
        $popAdmin->permissions()->detach(Permission::where('code', 'business_report.export')->value('id'));

        $this->jalankan();

        $this->assertSame(['business_report.view'], $this->izinLaporanBisnis('pop_admin'));
        $this->assertSame(1, Permission::where('code', 'business_report.view')->count());
        $this->assertSame(1, Feature::where('code', 'business_report')->count());
    }
}
