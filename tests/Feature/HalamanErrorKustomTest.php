<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * Halaman error kustom (rancangan kanvas "Rancangan halaman error Whusnet",
 * 2026-12-17). Dulu 403/404/419/500/503 memakai halaman bawaan Laravel
 * berbahasa Inggris tanpa petunjuk langkah berikutnya, dan 502/504 memakai
 * halaman polos nginx.
 */
class HalamanErrorKustomTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Halaman error kustom hanya dipakai saat debug mati (produksi).
        config(['app.debug' => false]);
    }

    #[Test]
    public function error_403_menjelaskan_izin_dan_menampilkan_identitas_serta_alasan_khusus(): void
    {
        Route::middleware(['web', 'auth'])->get('/_uji/gudang-terlarang', fn () => abort(403, 'Anda tidak memiliki akses ke Gudang Siman.'));
        $admin = $this->loginAsAdmin();

        $response = $this->get('/_uji/gudang-terlarang');

        $response->assertStatus(403);
        $response->assertSee('Halaman ini belum bisa Anda buka');
        $response->assertSee('Kembali ke Dashboard');
        $response->assertSee($admin->name);
        $response->assertSee($admin->role->name);
        $response->assertSee('/_uji/gudang-terlarang');
        $response->assertSee('Anda tidak memiliki akses ke Gudang Siman.');
    }

    #[Test]
    public function error_403_menyembunyikan_pesan_bawaan_berbahasa_inggris(): void
    {
        Route::middleware(['web', 'auth'])->get('/_uji/terlarang', fn () => abort(403, 'Unauthorized action.'));
        $this->loginAsAdmin();

        $response = $this->get('/_uji/terlarang');

        $response->assertStatus(403);
        $response->assertSee('Halaman ini belum bisa Anda buka');
        $response->assertDontSee('Unauthorized action.');
        $response->assertDontSee('Keterangan');
    }

    #[Test]
    public function error_404_untuk_tamu_tanpa_kolom_cari_dan_tautan_cepat(): void
    {
        $response = $this->get('/alamat-yang-salah-ketik');

        $response->assertStatus(404);
        $response->assertSee('Halaman yang Anda tuju tidak tersedia');
        $response->assertDontSee('name="search"', false);
        $response->assertDontSee('Halaman yang sering dibuka');
    }

    #[Test]
    public function error_404_di_dalam_aplikasi_menawarkan_cari_pelanggan_dan_tautan_sesuai_izin(): void
    {
        Route::middleware(['web', 'auth'])->get('/_uji/pelanggan-terhapus', fn () => abort(404));
        $this->loginAsAdmin();

        $response = $this->get('/_uji/pelanggan-terhapus');

        $response->assertStatus(404);
        $response->assertSee('action="'.route('customers.index').'"', false);
        $response->assertSee('name="search"', false);
        $response->assertSee('Halaman yang sering dibuka');
        $response->assertSee(route('invoices.index'), false);
    }

    #[Test]
    public function error_419_mengarahkan_muat_ulang_ke_halaman_asal_formulir_bukan_endpoint_post(): void
    {
        Route::middleware('web')->post('/_uji/simpan-laporan', fn () => abort(419));

        $response = $this->from('/tasks-saya')->post('/_uji/simpan-laporan');

        $response->assertStatus(419);
        $response->assertSee('Sesi Anda sudah berakhir');
        $response->assertSee('Isian terakhir belum tersimpan.');
        $response->assertSee('href="'.url('/tasks-saya').'"', false);
        $response->assertSee('href="'.route('login').'"', false);
    }

    #[Test]
    public function error_500_menampilkan_kode_referensi_yang_sama_dengan_di_log(): void
    {
        Route::middleware('web')->get('/_uji/rusak', fn () => throw new RuntimeException('detail internal rahasia'));

        $kodeDiLog = null;
        Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$kodeDiLog) {
            $kodeDiLog = $log->context['error_ref'] ?? $kodeDiLog;
        });

        $response = $this->get('/_uji/rusak');

        $response->assertStatus(500);
        $response->assertSee('Maaf, terjadi kendala di sistem kami');
        $response->assertDontSee('detail internal rahasia');
        $this->assertMatchesRegularExpression('/^ERR-[0-9A-F]{8}$/', (string) $kodeDiLog);
        $response->assertSee($kodeDiLog);
    }

    #[Test]
    public function error_500_dirender_tanpa_satu_pun_query_database(): void
    {
        // Proksi "tetap tampil walau DB mati": layout & view 500 tidak boleh
        // menyentuh DB (sidebar, permission, notifikasi ada di layouts.app).
        Route::middleware('web')->get('/_uji/rusak-db', fn () => throw new RuntimeException('db mati'));

        $jumlahQuery = 0;
        DB::listen(function () use (&$jumlahQuery) {
            $jumlahQuery++;
        });

        $this->get('/_uji/rusak-db')->assertStatus(500)->assertSee('Gangguan sistem');

        $this->assertSame(0, $jumlahQuery);
    }

    #[Test]
    public function abort_500_yang_tidak_masuk_log_tidak_menampilkan_kode_referensi(): void
    {
        Route::middleware('web')->get('/_uji/abort-500', fn () => abort(500));

        $response = $this->get('/_uji/abort-500');

        $response->assertStatus(500);
        $response->assertSee('Maaf, terjadi kendala di sistem kami');
        $response->assertDontSee('Kode referensi');
    }

    #[Test]
    public function error_503_pemeliharaan_menampilkan_perkiraan_selesai_dari_retry_dan_periksa_ulang_otomatis(): void
    {
        // storage dialihkan ke folder sementara: file `down` di storage asli
        // ikut dibaca aplikasi dev yang jalan di bind mount yang sama.
        $storageSementara = sys_get_temp_dir().'/uji-503-'.uniqid();
        File::ensureDirectoryExists($storageSementara.'/framework');
        $this->app->useStoragePath($storageSementara);

        try {
            $this->app->maintenanceMode()->activate(['retry' => 600, 'status' => 503, 'except' => []]);
            touch($storageSementara.'/framework/down', strtotime('2026-12-17 13:00:00 Asia/Jakarta'));

            $response = $this->get('/login');

            $response->assertStatus(503);
            $response->assertSee('Sistem sedang kami perbarui');
            $response->assertSee('Pukul 13:10 WIB');
            $response->assertSee('<meta http-equiv="refresh" content="30">', false);
        } finally {
            $this->app->maintenanceMode()->deactivate();
            File::deleteDirectory($storageSementara);
        }
    }

    #[Test]
    public function error_503_tanpa_retry_tidak_mengarang_jam_selesai(): void
    {
        Route::middleware('web')->get('/_uji/pemeliharaan', fn () => abort(503));

        $response = $this->get('/_uji/pemeliharaan');

        $response->assertStatus(503);
        $response->assertSee('Secepatnya');
        $response->assertDontSee('WIB');
    }

    #[Test]
    public function halaman_statis_nginx_502_sama_dengan_hasil_render_view_sumbernya(): void
    {
        $fileStatis = public_path('errors/50x.html');

        $this->assertFileExists($fileStatis);
        $this->assertSame(
            view('errors.nginx-50x')->render(),
            file_get_contents($fileStatis),
            'public/errors/50x.html tertinggal dari resources/views/errors/nginx-50x.blade.php — render ulang (perintah ada di kepala view).'
        );
        $this->assertStringContainsString('Sistem belum dapat dijangkau', file_get_contents($fileStatis));
    }

    #[Test]
    public function nginx_mengarahkan_502_dan_504_ke_halaman_statis(): void
    {
        foreach (['docker/nginx/default.conf', 'docker/nginx/default.prod.conf'] as $konfigurasi) {
            $isi = file_get_contents(base_path($konfigurasi));

            $this->assertStringContainsString('error_page 502 504 /errors/50x.html;', $isi, $konfigurasi);
            $this->assertStringNotContainsString('fastcgi_intercept_errors on', $isi, $konfigurasi);
        }
    }

    #[Test]
    public function error_api_tetap_json_bukan_halaman_kustom(): void
    {
        $response = $this->get('/api/tidak-ada');

        $response->assertStatus(404);
        $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
        $response->assertDontSee('Halaman yang Anda tuju tidak tersedia');
    }
}
