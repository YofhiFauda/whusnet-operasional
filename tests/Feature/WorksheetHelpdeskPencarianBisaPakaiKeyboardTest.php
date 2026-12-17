<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Worksheet Helpdesk: hasil cari Data Pelanggan dulu cuma bisa diklik atau
 * Enter (selalu baris pertama) — ↑/↓ tidak menggerakkan apa pun. Dan tidak
 * ada pintasan ke kotak "Cari tiket..." antrean; Ctrl+F membuka Find browser.
 *
 * Test ini cuma memastikan pengikatnya ter-render; perilaku ↑/↓ (termasuk
 * putar balik atas↔bawah), Enter memilih baris tersorot, dan Ctrl+F fokus ke
 * kotak antrean dari mana pun sudah diuji di browser atas HTML halaman ini.
 */
class WorksheetHelpdeskPencarianBisaPakaiKeyboardTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function hasil_cari_pelanggan_bisa_dinavigasi_panah_atas_bawah(): void
    {
        $this->loginAsAdmin();

        $response = $this->get(route('tickets.create'));

        $response->assertOk();
        $response->assertSeeInOrder([
            'x-ref="searchInput"',
            '@keydown.down.prevent="moveResult(1)"',
            '@keydown.up.prevent="moveResult(-1)"',
            'pick(results[resultIndex] ?? results[0])',
            'x-ref="customerResults"',
            'x-for="(r, i) in results"',
            ':data-active="(i === resultIndex).toString()"',
        ], false);
    }

    #[Test]
    public function ctrl_f_mengarah_ke_kotak_cari_tiket_antrean(): void
    {
        $this->loginAsAdmin();

        $response = $this->get(route('tickets.create'));

        $response->assertOk();
        $response->assertSee('x-ref="queueSearch"', false);
        $response->assertSee('Cari tiket... (Ctrl+F)', false);
        $response->assertSee("e.key.toLowerCase() === 'f'", false);
    }
}
