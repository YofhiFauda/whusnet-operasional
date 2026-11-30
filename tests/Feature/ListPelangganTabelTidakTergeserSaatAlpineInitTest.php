<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresi audit Lighthouse List Pelanggan (2026-11-24): CLS 0.134.
 *
 * Card KPI & Card Filter memakai `x-show="isDesktop || mobileXOpen"` +
 * `x-cloak`. Di desktop keduanya pasti tampil begitu Alpine jalan, tapi
 * x-cloak biasa menyembunyikannya di paint pertama — panel muncul belakangan
 * dan mendorong tabel turun. Panel wajib memakai `x-cloak-mobile-only`
 * (app.css) supaya di desktop sudah tampil sejak paint pertama.
 */
class ListPelangganTabelTidakTergeserSaatAlpineInitTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_kpi_dan_filter_hanya_di_cloak_di_mobile(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $html = $this->get(route('customers.index'))->assertOk()->getContent();

        foreach (['customer-stats-content', 'customer-filters-content'] as $panelId) {
            $this->assertMatchesRegularExpression(
                '/<div id="'.$panelId.'"[^>]*class="[^"]*\bx-cloak-mobile-only\b/s',
                $html,
                "Panel #{$panelId} kehilangan x-cloak-mobile-only — di desktop panel muncul setelah Alpine init dan menggeser tabel (CLS)."
            );
        }
    }

    public function test_aturan_css_cloak_mobile_only_tetap_ada(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression(
            '/@media \(min-width: 768px\)\s*\{\s*\[x-cloak\]\.x-cloak-mobile-only\s*\{\s*display: revert !important;/',
            $css
        );
    }
}
