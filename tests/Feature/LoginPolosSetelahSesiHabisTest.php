<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regresi: sesi habis lalu klik link → halaman login tampil polos tanpa gaya.
 *
 * Navigasi link di-boost htmx (`<body hx-boost="true">`): htmx ambil halaman
 * lewat XHR lalu cuma menukar <body>. Redirect 302 ke /login diikuti XHR
 * diam-diam, jadi <body> login ditempel ke halaman lama — sementara gaya
 * login ada di <head>-nya sendiri yang tidak pernah ikut ditukar.
 */
class LoginPolosSetelahSesiHabisTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function navigasi_boost_tanpa_sesi_dapat_hx_redirect_bukan_302(): void
    {
        $response = $this->get('/customers', ['HX-Request' => 'true', 'HX-Boosted' => 'true']);

        // 302 diikuti XHR otomatis → htmx menerima HTML login & menukar body.
        // HX-Redirect memaksa htmx pindah halaman penuh (location.href).
        $this->assertNotSame(302, $response->getStatusCode());
        $response->assertHeader('HX-Redirect', route('login'));
    }

    #[Test]
    public function setelah_login_tetap_kembali_ke_halaman_yang_diklik(): void
    {
        $this->get('/customers', ['HX-Request' => 'true', 'HX-Boosted' => 'true']);

        $this->assertSame(url('/customers'), session('url.intended'));
    }

    #[Test]
    public function navigasi_biasa_tanpa_htmx_tetap_redirect_302_ke_login(): void
    {
        $this->get('/customers')
            ->assertRedirect(route('login'))
            ->assertHeaderMissing('HX-Redirect');
    }

    #[Test]
    public function request_json_tanpa_sesi_tetap_401_json(): void
    {
        $this->getJson('/customers')
            ->assertUnauthorized()
            ->assertHeaderMissing('HX-Redirect');
    }
}
