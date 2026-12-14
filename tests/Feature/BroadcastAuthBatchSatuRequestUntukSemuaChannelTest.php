<?php

namespace Tests\Feature;

use App\Models\Pop;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

/**
 * Regresi audit Lighthouse List Pelanggan (2026-11-24): tiap load halaman
 * menembak 33× `POST /broadcasting/auth` (layout subscribe 4 jenis channel
 * badge × tiap Region + lonceng notifikasi), satu request PHP per channel.
 *
 * `POST /broadcasting/auth/batch` mengotorisasi banyak channel sekaligus.
 * Otorisasinya TETAP lewat callback `routes/channels.php` yang sama
 * (`Broadcast::auth()` per channel) — endpoint ini cuma membungkus, tidak
 * boleh punya aturan izin sendiri.
 */
class BroadcastAuthBatchSatuRequestUntukSemuaChannelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // phpunit.xml memaksa BROADCAST_CONNECTION=null, dan NullBroadcaster
        // ::auth() selalu kosong — tidak bisa membuktikan apa-apa. Pakai
        // driver reverb dengan kredensial palsu: tanda tangan auth dihitung
        // lokal (HMAC), tanpa koneksi ke server Reverb.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        Broadcast::purge('reverb');
        // Definisi channel terdaftar di instance broadcaster default saat
        // boot (null) — daftarkan ulang ke instance reverb yang baru.
        require base_path('routes/channels.php');
    }

    private function pop(string $code, string $name): Pop
    {
        return Pop::firstOrCreate(['pop_code' => $code], [
            'code' => $code, 'name' => $name, 'type' => 'cabang', 'status' => 'active',
            'registration_prefix' => 'R'.$code, 'cid_prefix' => $code,
        ]);
    }

    public function test_satu_request_mengotorisasi_banyak_channel_dengan_tanda_tangan_sama_seperti_endpoint_tunggal(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->loginAsAdmin();
        $pop = $this->pop('C', 'Jetis');

        $channels = [
            'private-App.Models.User.'.$admin->id,
            'private-customers-list.'.$pop->id,
            'private-invoices.'.$pop->id,
        ];

        $batch = $this->postJson(route('broadcasting.auth.batch'), [
            'socket_id' => '1234.5678',
            'channel_names' => $channels,
        ])->assertOk()->json('channels');

        $this->assertSame($channels, array_keys($batch));

        foreach ($channels as $channel) {
            $single = $this->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => $channel,
            ])->assertOk()->json();

            $this->assertSame(200, $batch[$channel]['status']);
            $this->assertSame($single['auth'], $batch[$channel]['auth'], "Tanda tangan {$channel} beda dari /broadcasting/auth.");
        }
    }

    public function test_channel_yang_ditolak_callback_channels_php_dapat_403_tanpa_menggagalkan_channel_lain(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->loginAsAdmin();
        $orangLain = User::factory()->create();

        $batch = $this->postJson(route('broadcasting.auth.batch'), [
            'socket_id' => '1234.5678',
            'channel_names' => [
                'private-App.Models.User.'.$admin->id,
                'private-App.Models.User.'.$orangLain->id,
            ],
        ])->assertOk()->json('channels');

        $this->assertSame(200, $batch['private-App.Models.User.'.$admin->id]['status']);
        $this->assertArrayHasKey('auth', $batch['private-App.Models.User.'.$admin->id]);

        $this->assertSame(403, $batch['private-App.Models.User.'.$orangLain->id]['status']);
        $this->assertArrayNotHasKey('auth', $batch['private-App.Models.User.'.$orangLain->id]);
    }

    public function test_tamu_tidak_bisa_memakai_endpoint_batch(): void
    {
        $this->postJson(route('broadcasting.auth.batch'), [
            'socket_id' => '1234.5678',
            'channel_names' => ['private-App.Models.User.1'],
        ])->assertUnauthorized();
    }

    public function test_jumlah_channel_per_request_dibatasi(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $this->postJson(route('broadcasting.auth.batch'), [
            'socket_id' => '1234.5678',
            'channel_names' => array_map(fn (int $i) => 'private-invoices.'.$i, range(1, 201)),
        ])->assertUnprocessable();
    }
}
