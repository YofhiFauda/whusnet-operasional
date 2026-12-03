<?php

namespace Tests\Feature;

use App\Models\InternetPackage;
use App\Models\PackageCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Betulkan internet_packages.category peninggalan migrasi legacy ("01.2" dan
 * fallback "Home") jadi satu kategori master "Legacy 01.2". "Paket Rumahan"
 * (CSX-prefix, sumber migrasi lain, dummy) SENGAJA tidak disentuh.
 */
class NormalizeLegacyPk01DashKategoriTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_dry_run_lists_candidates_without_writing(): void
    {
        $pk = InternetPackage::create($this->payload(['package_code' => 'PK000015', 'category' => '01.2']));
        $home = InternetPackage::create($this->payload(['package_code' => 'PK000001', 'category' => 'Home']));
        $rumahan = InternetPackage::create($this->payload(['package_code' => 'CSX-NET110', 'category' => 'Paket Rumahan']));

        $this->artisan('packages:normalize-legacy-01-2-category')->assertSuccessful();

        $this->assertSame('01.2', $pk->fresh()->category);
        $this->assertSame('Home', $home->fresh()->category);
        $this->assertSame('Paket Rumahan', $rumahan->fresh()->category);
        $this->assertFalse(PackageCategory::where('name', 'Legacy 01.2')->exists());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'normalize_legacy_01_2_category']);
    }

    #[Test]
    public function test_force_moves_01_2_and_home_into_new_master_category(): void
    {
        $pk = InternetPackage::create($this->payload(['package_code' => 'PK000015', 'category' => '01.2']));
        $home = InternetPackage::create($this->payload(['package_code' => 'PK000001', 'category' => 'Home']));
        $rumahan = InternetPackage::create($this->payload(['package_code' => 'CSX-NET110', 'category' => 'Paket Rumahan']));

        $this->artisan('packages:normalize-legacy-01-2-category', ['--force' => true])->assertSuccessful();

        $this->assertSame('Legacy 01.2', $pk->fresh()->category);
        $this->assertSame('Legacy 01.2', $home->fresh()->category);
        // Dummy legacy lain, sumber migrasi beda — jangan ikut dipindah.
        $this->assertSame('Paket Rumahan', $rumahan->fresh()->category);

        $this->assertDatabaseHas('package_categories', ['name' => 'Legacy 01.2', 'is_active' => true]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'normalize_legacy_01_2_category',
            'auditable_type' => InternetPackage::class,
            'auditable_id' => $pk->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'normalize_legacy_01_2_category',
            'auditable_type' => InternetPackage::class,
            'auditable_id' => $home->id,
        ]);
    }

    #[Test]
    public function test_force_is_idempotent_when_run_twice(): void
    {
        InternetPackage::create($this->payload(['package_code' => 'PK000015', 'category' => '01.2']));

        $this->artisan('packages:normalize-legacy-01-2-category', ['--force' => true])->assertSuccessful();
        $this->artisan('packages:normalize-legacy-01-2-category', ['--force' => true])->assertSuccessful();

        $this->assertSame(1, PackageCategory::where('name', 'Legacy 01.2')->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'package_code' => 'PK-TEST',
            'name' => 'Paket Legacy',
            'category' => '01.2',
            'package_group' => 'Grup Legacy',
            'bandwidth_label' => '10 Mbps',
            'monthly_price' => 100000,
            'is_active' => true,
        ], $overrides);
    }
}
