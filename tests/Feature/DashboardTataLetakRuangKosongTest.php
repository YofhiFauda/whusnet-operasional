<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Keluhan user 2026-12-01 (screenshot Dashboard Utama): banyak ruang kosong
 * dan card "Menu Cepat" tidak berguna. Menjaga tata letak yang disepakati
 * supaya tidak balik diam-diam.
 */
class DashboardTataLetakRuangKosongTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function card_menu_cepat_sudah_dihapus(): void
    {
        $this->loginAsAdmin();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Menu Cepat');
    }

    #[Test]
    public function panel_keuangan_tetap_lengkap_setelah_ditata_ulang(): void
    {
        $this->loginAsAdmin();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder([
                'Tagihan vs Uang Masuk per Bulan',
                'Perlu Segera Ditindak',
                'Cara Pelanggan Membayar',
                'Lama Tagihan Belum Dibayar',
                'Posisi Uang Tunai Saat Ini',
            ]);
    }

    #[Test]
    public function gangguan_tanpa_tiket_menampilkan_pesan_bukan_kotak_chart_kosong(): void
    {
        $this->loginAsAdmin();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Belum ada tiket gangguan di periode ini.')
            ->assertDontSee('id="chart-top-issues"', false);
    }
}
