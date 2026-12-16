<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Sidebar ringkas (72px) otomatis di tablet/laptop 768–1279px (Design.md
 * §16.1, permintaan user 2026-12-16). Perilaku visualnya (lebar, buka-tutup,
 * ringkas lagi setelah navigasi) dibuktikan lewat Playwright; test ini
 * menjaga dua keputusan yang gampang "dirapikan" orang dan bikin regresi:
 *
 * 1. Kelas dipasang di <html> oleh script di <head> — bukan oleh JS setelah
 *    sidebar dirender. Kalau dipindah, sidebar kedutan 256→72px di SETIAP
 *    navigasi hx-boost.
 * 2. Buka sidebar di rentang itu tidak menulis localStorage — kalau menulis,
 *    pilihan collapse desktop ikut tertimpa dan "selalu ringkas tiap halaman"
 *    (keputusan user) hilang.
 */
class SidebarRingkasOtomatisTabletLaptopTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function kelas_ringkas_dipasang_di_head_sebelum_body_dirender(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('invoices.index'))->assertOk()->getContent();

        $head = strstr($html, '</head>', true);
        $this->assertNotFalse($head);
        $this->assertStringContainsString("matchMedia('(min-width: 768px) and (max-width: 1279.98px)')", $head);
        $this->assertStringContainsString("classList.toggle('sidebar-compact', mq.matches)", $head);
    }

    #[Test]
    public function membuka_sidebar_di_mode_ringkas_tidak_menyimpan_pilihan(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('invoices.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            "/if \(isCompactSidebar\(\)\) \{\s*sidebar\.classList\.toggle\('expanded'\);\s*return;\s*\}/",
            $html,
        );
    }

    #[Test]
    public function css_ringkas_berlaku_untuk_mode_otomatis_dan_bisa_dibatalkan_expanded(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString(
            ':is(#sidebar.collapsed:not(.expanded), .sidebar-compact #sidebar:not(.expanded)) {
    width: 4.5rem !important;',
            $css,
        );
    }
}
