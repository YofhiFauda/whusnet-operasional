<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Monitoring Isolir (juga Klaim Bayar & Ganti Paket): buka menu "Aksi" baris
 * kedua dulu membiarkan menu baris pertama tetap terbuka — menu menumpuk.
 * Tombol pakai `@click.stop`, jadi `@click.outside` menu lain tidak pernah
 * dengar kliknya. Sekarang menu yang dibuka mengumumkan
 * `row-action-menu:open` dan menu lain menutup diri.
 *
 * Perilaku nyata (3 menu → cuma 1 terbuka; klik luar/Esc/klik item tetap
 * menutup) diuji di browser atas markup komponen ini, lama vs baru.
 */
class MenuAksiBarisHanyaSatuTerbukaTest extends TestCase
{
    #[Test]
    public function menu_yang_dibuka_menutup_menu_aksi_lain(): void
    {
        $html = (string) $this->blade('<x-row-action-menu><a href="#">Detail</a></x-row-action-menu>');

        $this->assertStringContainsString("window.dispatchEvent(new CustomEvent('row-action-menu:open', { detail: this.uid }))", $html);
        $this->assertStringContainsString('@row-action-menu:open.window="if ($event.detail !== uid) open = false"', $html);
        // Klik tombol tetap tidak bocor ke handler baris/kartu.
        $this->assertStringContainsString('@click.stop="toggle($event)"', $html);
    }
}
