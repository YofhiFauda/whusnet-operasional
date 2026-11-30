<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Bug (2026-11-30, laporan user "permission yang sudah saya atur dahulu
 * hilang"): halaman Role Matrix meng-uncheck + men-disable izin anak yang
 * `.view` fitur induknya tidak dipegang, begitu halaman dibuka. Checkbox
 * disabled tidak ikut submit ⇒ RoleManagementService::syncPermissions()
 * (sync()) menghapus izin itu walau admin tidak menyentuhnya.
 *
 * Logika rantai dependensi kini di resources/js/role-matrix-dependencies.js
 * (perilakunya dites di tests/role-matrix-dependencies.test.mjs); test ini
 * menjaga wiring halamannya: izin tetap dirender tercentang dan halaman
 * memakai resolver yang melindungi izin yang sudah dipegang.
 */
class RoleMatrixTidakMembuangIzinTanpaViewIndukTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    #[Test]
    public function izin_anak_tanpa_view_induk_tetap_dirender_tercentang_dan_resolver_pelindung_dimuat(): void
    {
        $role = Role::create(['code' => 'cs_uji_matrix', 'name' => 'CS Uji Matrix', 'is_system' => false]);
        $timeline = Permission::where('code', 'customers.detail.timeline.update')->firstOrFail();
        // Pasang langsung (seperti CustomerTimelineFeatureSeeder) — tanpa
        // customers.view / customers.detail.view.
        $role->permissions()->attach($timeline->id);

        $this->loginAsAdmin();
        $html = $this->get(route('roles.matrix', $role))->assertOk()->getContent();

        // Parse seperti browser, BUKAN regex teks: regex lama lolos padahal
        // produksi merender `checkeddata-feature-id="…"` (satu atribut aneh,
        // bukan `checked`) ⇒ semua checkbox tampil kosong (bug 2026-11-30).
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);
        $checkbox = $xpath->query('//input[@name="permissions[]"][@value="'.$timeline->id.'"]')->item(0);

        $this->assertNotNull($checkbox, 'Checkbox izin tidak dirender.');
        $this->assertTrue($checkbox->hasAttribute('checked'), 'Checkbox izin yang dipegang harus terbaca tercentang oleh browser.');
        $this->assertSame('customers.detail.timeline.update', $checkbox->getAttribute('data-permission-code'));
        $this->assertSame(
            $role->permissions()->count(),
            $xpath->query('//input[@name="permissions[]"][@checked]')->length,
            'Jumlah checkbox tercentang harus sama dengan jumlah izin role.'
        );
        $this->assertStringContainsString('root.resolveRoleMatrixDependencies', $html);
        $this->assertStringContainsString("cb.dataset.held = cb.checked ? 'true' : 'false'", $html);
    }
}
