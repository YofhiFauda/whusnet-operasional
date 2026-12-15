<?php

namespace Tests\Feature;

use App\Enums\BillingSegment;
use App\Models\InternetPackage;
use App\Models\PackageCategory;
use App\Models\PackageGroup;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Net1200/Net1400 dipindah dari "Paket Bisnis Broadband" ke kategori baru
 * "Paket Custom by Nego" lewat migration (prod cuma `migrate`). Yang paling
 * rawan: kategori baru lupa bertipe Bisnis → tagihan berikutnya diam-diam
 * pindah ke Laporan Home.
 */
class MigrasiPaketCustomByNegoTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = '2026_12_15_120000_move_net1200_net1400_to_custom_by_nego_category.php';

    private Role $busdev;

    /**
     * Keadaan prod sebelum deploy: Net1200/Net1400 di Bisnis Broadband.
     */
    private function keadaanProd(): void
    {
        // RefreshDatabase sudah menjalankan migration ini; buang jejaknya
        // supaya keadaan awal = prod sebelum deploy.
        $baru = PackageCategory::where('name', 'Paket Custom by Nego')->first();
        if ($baru) {
            PackageGroup::where('package_category_id', $baru->id)->delete();
            $baru->delete();
        }

        $this->busdev = Role::firstOrCreate(['code' => 'business_development'], ['name' => 'Business Development']);
        $category = PackageCategory::updateOrCreate(['name' => 'Paket Bisnis Broadband'], [
            'is_active' => true,
            'sort_order' => 20,
            'installation_fee_approval_role_id' => $this->busdev->id,
        ]);
        PackageGroup::firstOrCreate(['package_category_id' => $category->id, 'name' => 'Bisnis Broadband 1:4 & 1:8'], ['is_active' => true]);

        foreach (['Net1200' => 1200000, 'Net1400' => 1400000, 'NetSo100' => 700000] as $code => $price) {
            InternetPackage::create([
                'package_code' => $code,
                'name' => $code,
                'category' => 'Paket Bisnis Broadband',
                'package_group' => 'Bisnis Broadband 1:4 & 1:8',
                'bandwidth_label' => '400 Mbps',
                'download_speed_mbps' => 400,
                'monthly_price' => $price,
                'total_price' => $price,
                'is_active' => true,
            ]);
        }
    }

    private function migration(): object
    {
        return require database_path('migrations/'.self::FILE);
    }

    private function paket(string $code): InternetPackage
    {
        return InternetPackage::where('package_code', $code)->firstOrFail();
    }

    #[Test]
    public function net1200_dan_net1400_pindah_ke_kategori_custom_by_nego_dan_tetap_segmen_bisnis(): void
    {
        $this->keadaanProd();

        $this->migration()->up();

        $category = PackageCategory::where('name', 'Paket Custom by Nego')->firstOrFail();
        $this->assertTrue($category->is_active);
        $this->assertSame(25, (int) $category->sort_order);
        $this->assertSame($this->busdev->id, $category->installation_fee_approval_role_id);
        $this->assertTrue(PackageGroup::existsForCategory('Paket Custom by Nego', 'Custom by Nego'));

        foreach (['Net1200', 'Net1400'] as $code) {
            $paket = $this->paket($code);
            $this->assertSame('Paket Custom by Nego', $paket->category, $code);
            $this->assertSame('Custom by Nego', $paket->package_group, $code);
            $this->assertSame(BillingSegment::BISNIS, BillingSegment::forPackageId($paket->id), $code);
        }

        // Paket Bisnis Broadband lain tidak ikut terseret.
        $this->assertSame('Paket Bisnis Broadband', $this->paket('NetSo100')->category);
    }

    #[Test]
    public function paket_yang_sudah_dipindah_admin_dibiarkan_dan_aman_dijalankan_ulang(): void
    {
        $this->keadaanProd();
        $this->paket('Net1400')->update(['category' => 'Paket Lain', 'package_group' => 'X']);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame('Paket Lain', $this->paket('Net1400')->category);
        $this->assertSame(1, PackageCategory::where('name', 'Paket Custom by Nego')->count());
        $this->assertSame(1, PackageGroup::where('name', 'Custom by Nego')->count());
    }

    #[Test]
    public function down_mengembalikan_paket_dan_menghapus_kategori_baru(): void
    {
        $this->keadaanProd();
        $this->migration()->up();

        $this->migration()->down();

        $this->assertSame('Paket Bisnis Broadband', $this->paket('Net1200')->category);
        $this->assertSame('Bisnis Broadband 1:4 & 1:8', $this->paket('Net1200')->package_group);
        $this->assertNull(PackageCategory::where('name', 'Paket Custom by Nego')->first());
        $this->assertSame(0, PackageGroup::where('name', 'Custom by Nego')->count());
    }
}
