<?php

namespace Tests\Feature;

use App\Enums\FeatureType;
use App\Models\Feature;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Penjaga pengelompokan Role Matrix: setiap feature root yang di-seed harus
 * masuk salah satu kategori fungsional. Feature yang lupa didaftarkan jatuh ke
 * "Modul Tambahan Lainnya" di paling bawah — berserakan dan sulit dicari.
 * Pola sama RoleMatrixPengajuanBarangDiGrupGudangTest.
 */
class RoleMatrixSemuaFiturTergrupTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function tidak_ada_feature_root_yang_jatuh_ke_modul_tambahan_lainnya(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $role = Role::where('code', 'fop')->firstOrFail();
        $html = $this->get(route('roles.matrix', $role))->assertOk()->getContent();

        $start = strpos($html, 'data-category-key="group_other"');
        $blokLainnya = $start === false ? '' : substr($html, $start);

        preg_match_all('/data-feature-name="([^"]*)"/', $blokLainnya, $matches);

        $this->assertSame([], $matches[1], 'Feature belum masuk kategori di matrix.blade.php: '.implode(', ', $matches[1]));
    }

    /**
     * Feature yang belum didaftarkan di kategori harus tetap punya tab sendiri,
     * jangan cuma muncul di "Semua Fitur".
     */
    #[Test]
    public function tab_modul_tambahan_muncul_saat_ada_feature_tanpa_kategori(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        Feature::query()->create([
            'code' => 'fitur_uji_tanpa_grup',
            'name' => 'Fitur Uji Tanpa Grup',
            'type' => FeatureType::ROOT,
            'sort_order' => 999,
            'is_active' => true,
            'parent_id' => null,
        ]);

        $role = Role::where('code', 'fop')->firstOrFail();
        $html = $this->get(route('roles.matrix', $role))->assertOk()->getContent();

        $this->assertStringContainsString("activeCategory = 'group_other'", $html);
        $this->assertStringContainsString('Fitur Uji Tanpa Grup', $html);
    }

    #[Test]
    public function aksi_retrieve_punya_label_ramah_bukan_kode_mentah(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $role = Role::where('code', 'fop')->firstOrFail();
        $html = $this->get(route('roles.matrix', $role))->assertOk()->getContent();

        $this->assertStringContainsString('Cabut Perangkat', $html);
    }
}
