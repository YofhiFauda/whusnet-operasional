<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsGlobalSearchFixtures;
use Tests\TestCase;

/**
 * Grup Global Search hanya muncul — dan hanya DI-QUERY — kalau user punya izin
 * halaman tujuannya (ADHOC-395, rancangan §3, §3.1, §4 no. 11).
 */
class GlobalSearchPermissionGroupTest extends TestCase
{
    use BuildsGlobalSearchFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
    }

    #[Test]
    public function role_tanpa_izin_tagihan_tidak_mendapat_grup_dan_tabel_invoices_tidak_disentuh(): void
    {
        $region = $this->makeRegion('Region Izin');
        $customer = $this->makeCustomer($region, ['full_name' => 'Pelanggan Tagihan']);
        $this->makeInvoice($customer, 'TAG-20261201-000777');

        $tanpaTagihan = $this->userWithPermissions(['customers.detail.view'], $region);
        $this->searchAs($tanpaTagihan, 'TAG'); // panaskan cache izin & scope

        DB::enableQueryLog();
        $groups = $this->searchAs($tanpaTagihan, 'TAG-2026');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([], $groups);
        $this->assertSame([], array_filter($queries, fn (array $q): bool => str_contains($q['query'], 'invoices')));

        $denganTagihan = $this->userWithPermissions(['invoices.view'], $region);
        $this->assertSame(['TAG-20261201-000777'], $this->labelsOf($this->searchAs($denganTagihan, 'TAG-2026'), 'invoices'));
    }

    #[Test]
    public function sn_mac_pppoe_tidak_bisa_dicari_tanpa_izin_lihat_perangkat(): void
    {
        $region = $this->makeRegion('Region Perangkat');
        $customer = $this->makeCustomer($region, ['full_name' => 'Pemilik ONT']);
        $this->makeDevice($customer, [
            'serial_number' => 'ZTEGC8A1B2C3',
            'mac_address' => 'AA:BB:CC:11:22:33',
            'pppoe_username' => 'pemilik_ont01',
        ]);

        $tanpaPerangkat = $this->userWithPermissions(['customers.detail.view'], $region);
        $this->searchAs($tanpaPerangkat, 'ZTEGC8'); // panaskan cache

        DB::enableQueryLog();
        $hasil = [
            $this->searchAs($tanpaPerangkat, 'ZTEGC8'),
            $this->searchAs($tanpaPerangkat, 'AA:BB:CC'),
            $this->searchAs($tanpaPerangkat, 'pemilik_ont'),
        ];
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        foreach ($hasil as $groups) {
            $this->assertSame([], $this->labelsOf($groups, 'devices'));
        }
        $this->assertSame([], array_filter($queries, fn (array $q): bool => str_contains($q['query'], 'customer_devices')));

        $denganPerangkat = $this->userWithPermissions(['customers.detail.view', 'customers.detail.devices.view'], $region);
        $this->assertSame(['Pemilik ONT'], $this->labelsOf($this->searchAs($denganPerangkat, 'ZTEGC8'), 'devices'));
        $this->assertSame(['Pemilik ONT'], $this->labelsOf($this->searchAs($denganPerangkat, 'AA:BB:CC'), 'devices'));
        $this->assertSame(['Pemilik ONT'], $this->labelsOf($this->searchAs($denganPerangkat, 'pemilik_ont'), 'devices'));
    }

    #[Test]
    public function password_pppoe_dan_wifi_tidak_pernah_cocok(): void
    {
        $region = $this->makeRegion('Region Kredensial');
        $customer = $this->makeCustomer($region, ['full_name' => 'Pemilik Kredensial']);
        $this->makeDevice($customer, [
            'pppoe_username' => 'kred01',
            'pppoe_password' => 'sandiPPPoE123',
            'wifi_password' => 'sandiWifi456',
        ]);

        $user = $this->userWithPermissions(['customers.detail.view', 'customers.detail.devices.view'], $region);

        $this->assertSame([], $this->labelsOf($this->searchAs($user, 'sandiPPPoE123'), 'devices'));
        $this->assertSame([], $this->labelsOf($this->searchAs($user, 'sandiWifi456'), 'devices'));

        $groups = $this->searchAs($user, 'kred01');
        $this->assertStringNotContainsString('sandiPPPoE123', json_encode($groups));
        $this->assertStringNotContainsString('sandiWifi456', json_encode($groups));
    }

    #[Test]
    public function teknisi_view_own_hanya_menemukan_task_yang_ia_anggota_timnya(): void
    {
        $region = $this->makeRegion('Region Task');
        $customer = $this->makeCustomer($region, ['full_name' => 'Pelanggan Task']);
        $teknisi = $this->userWithPermissions(['task.view.own'], $region);
        $teknisiLain = User::factory()->create();

        $this->makeTask($customer, 'TASK-20261214-000101', $teknisi);
        $this->makeTask($customer, 'TASK-20261214-000102', $teknisiLain);

        $this->assertSame(['TASK-20261214-000101'], $this->labelsOf($this->searchAs($teknisi, 'TASK-2026'), 'tasks'));
    }

    #[Test]
    public function hasil_pembayaran_membuka_detail_pembayaran(): void
    {
        $region = $this->makeRegion('Region Bayar');
        $customer = $this->makeCustomer($region, ['full_name' => 'Pembayar Uji']);
        $invoiceId = $this->makeInvoice($customer, 'TAG-20261201-000888');
        $this->makePayment($customer, $invoiceId, 'PAY-TAG-20261201-000888');
        $paymentId = DB::table('payments')->where('payment_number', 'PAY-TAG-20261201-000888')->value('id');

        $user = $this->userWithPermissions(['payments.view'], $region);
        $groups = $this->searchAs($user, 'PAY-TAG-2026');

        $this->assertSame(route('payments.show', $paymentId), $groups[0]['items'][0]['url']);
        $this->assertStringContainsString('Pembayar Uji', $groups[0]['items'][0]['sublabel']);
    }

    #[Test]
    public function tamu_dialihkan_ke_login(): void
    {
        $this->get(route('global-search.index', ['q' => 'budi']))->assertRedirect();
    }

    #[Test]
    public function user_tanpa_izin_apa_pun_mendapat_hasil_kosong_tanpa_query_data(): void
    {
        $region = $this->makeRegion('Region Kosong');
        $this->makeCustomer($region, ['full_name' => 'Budi Kosong']);
        $user = $this->userWithPermissions([], $region);

        $this->actingAs($user)
            ->get(route('global-search.index', ['q' => 'budi']))
            ->assertOk()
            ->assertDontSee('Budi Kosong');
    }
}
