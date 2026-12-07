<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\Distribution;
use App\Models\InternetPackage;
use App\Models\Pop;
use App\Models\User;
use Database\Seeders\PacitanRegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Tests\TestCase;

class CustomerOnboardFromVerifikasiExcelCommandTest extends TestCase
{
    use RefreshDatabase;

    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (file_exists($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    private function writeExcelFixture(array $rows): string
    {
        $path = storage_path('framework/testing/verifikasi-'.uniqid().'.xlsx');
        $this->tempFiles[] = $path;

        $writer = SimpleExcelWriter::create($path);
        $writer->nameCurrentSheet('ALL DATA 2026');
        $writer->addRows($rows);
        $writer->close();

        return $path;
    }

    private function writeConfigFixture(array $config): string
    {
        $path = storage_path('framework/testing/verifikasi-config-'.uniqid().'.json');
        $this->tempFiles[] = $path;
        file_put_contents($path, json_encode($config));

        return $path;
    }

    private function baseRow(array $overrides = []): array
    {
        return array_merge([
            'TANGGAL' => 46223,
            'CABANG' => 'Pacitan Kota',
            'POP' => 'K1 Pacitan Kota',
            'PROMO' => '',
            'NAMA' => 'didik-febriono',
            'CID' => 'K1X19ARQ000001',
            'DID' => 'K11807260001',
            'SN PELANGGAN' => 'HWTC10099C20',
            'ALAMAT' => 'Dsn. Jambu RT. 005/RW. 001, Bangunsari, Kec. Pacitan, Kabupaten Pacitan',
            'RT/RW' => 'RT 005 RW 001',
            'DUKUH' => 'Jambu',
            'DESA ATAU KELUARAHAN' => 'Bangunsari',
            'KECAMATAN' => 'Pacitan',
            'TANGGAL AKTIVASI' => 46221,
            'BULAN' => 'JULI',
            'TAGIHAN' => 110000,
            'PPN' => 0,
            'TOTAL TAGIHAN' => 110000,
            'KAPASITAS (Mbps)' => 35,
            'ALAT' => 'Sewa',
            'NOMOR TELP' => '6281803433605',
            'BIAYA PASANG' => 'Gratis',
            'PRORATE' => 46000,
            'MATERAI' => 11000,
            'BIAYA TAMBAHAN' => 0,
            'TOTAL' => 57000,
            'METODE PEMBAYARAN' => 'Cash',
            'PIC' => 'Hendri',
            'OVER KABEL' => '',
            'CATATAN' => '',
            'DIVERIFIKASI OLEH' => '',
            'TIANG TAMBAHAN' => '',
            'JENIS JARINGAN' => '',
            'TANGGAL LAHIR' => '',
        ], $overrides);
    }

    private function runCommand(string $file, array $options = []): int
    {
        return $this->artisan('app:customer-onboard-verifikasi-excel', array_merge([
            'file' => $file,
            '--sheet' => 'ALL DATA 2026',
            '--pop-name' => 'Pacitan Kota',
            '--pop-code' => 'K',
            '--cid-prefix' => 'K',
            '--pusat-code' => 'WHUSNET',
            '--mini-pop-code' => 'K1',
        ], $options))->run();
    }

    private function makePusat(): Pop
    {
        // Command kini wajib memakai master wilayah (tidak membuat wilayah sendiri).
        $this->seed(PacitanRegionSeeder::class);

        return Pop::create([
            'code' => 'WHUSNET', 'pop_code' => 'WHUSNET', 'registration_prefix' => 'RQ',
            'cid_prefix' => 'W', 'name' => 'Pusat', 'type' => 'pusat', 'status' => 'active',
        ]);
    }

    public function test_dry_run_tidak_menulis_apapun(): void
    {
        $this->makePusat();
        InternetPackage::create([
            'package_code' => 'NetP110', 'name' => 'NetP110', 'category' => 'Paket Home Broadband',
            'package_group' => 'Basic', 'bandwidth_label' => '35 Mbps',
            'download_speed_mbps' => 35, 'upload_speed_mbps' => 35, 'monthly_price' => 110000,
        ]);

        $file = $this->writeExcelFixture([$this->baseRow()]);

        $this->runCommand($file);

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseMissing('pops', ['name' => 'Pacitan Kota']);
    }

    public function test_apply_membuat_pop_customer_service_dan_device(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        InternetPackage::create([
            'package_code' => 'NetP110', 'name' => 'NetP110', 'category' => 'Paket Home Broadband',
            'package_group' => 'Basic', 'bandwidth_label' => '35 Mbps',
            'download_speed_mbps' => 35, 'upload_speed_mbps' => 35, 'monthly_price' => 110000,
        ]);

        $file = $this->writeExcelFixture([$this->baseRow()]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);

        $cabang = Pop::where('name', 'Pacitan Kota')->where('type', 'cabang')->first();
        $this->assertNotNull($cabang);
        $this->assertSame('K', $cabang->cid_prefix);
        $this->assertSame('WHUSNET', Pop::find($cabang->parent_id)?->pop_code);

        $miniPop = Pop::where('pop_code', 'K1')->where('type', 'mini_pop')->first();
        $this->assertNotNull($miniPop);
        $this->assertSame($cabang->id, $miniPop->parent_id);

        $customer = Customer::where('cid', 'K1X19ARQ000001')->first();
        $this->assertNotNull($customer);
        $this->assertSame('Didik Febriono', $customer->full_name);
        $this->assertSame('active', $customer->status);
        $this->assertNotNull($customer->customerService);
        $this->assertSame(110000.0, (float) $customer->customerService->monthly_price);

        $device = CustomerDevice::where('customer_id', $customer->id)->first();
        $this->assertNotNull($device);
        $this->assertSame('HWTC10099C20', $device->serial_number);
        $this->assertSame(CustomerDevice::LEGACY_DEVICE_TYPE, $device->device_type);

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_cid_duplikat_dilewati_idempoten_saat_dijalankan_ulang(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        InternetPackage::create([
            'package_code' => 'NetP110', 'name' => 'NetP110', 'category' => 'Paket Home Broadband',
            'package_group' => 'Basic', 'bandwidth_label' => '35 Mbps',
            'download_speed_mbps' => 35, 'upload_speed_mbps' => 35, 'monthly_price' => 110000,
        ]);

        $file = $this->writeExcelFixture([$this->baseRow()]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);
        $this->assertDatabaseCount('customers', 1);

        // Jalankan ulang file yang sama — baris dengan CID yang sudah ada dilewati.
        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_konflik_cid_dua_nama_berbeda_dikoreksi_lewat_config(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        InternetPackage::create([
            'package_code' => 'NetP110', 'name' => 'NetP110', 'category' => 'Paket Home Broadband',
            'package_group' => 'Basic', 'bandwidth_label' => '35 Mbps',
            'download_speed_mbps' => 35, 'upload_speed_mbps' => 35, 'monthly_price' => 110000,
        ]);

        $file = $this->writeExcelFixture([
            $this->baseRow(['NAMA' => 'wawan-setiarji', 'CID' => 'K1X19ARQ000007']),
            $this->baseRow(['NAMA' => 'diki-lukman-setyawan', 'CID' => 'K1X19ARQ000007']),
        ]);

        $config = $this->writeConfigFixture([
            'name_cid_overrides' => [
                'diki-lukman-setyawan' => 'K1X19ARQ000006',
            ],
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id, '--config' => $config]);

        $this->assertDatabaseHas('customers', ['cid' => 'K1X19ARQ000007', 'full_name' => 'Wawan Setiarji']);
        $this->assertDatabaseHas('customers', ['cid' => 'K1X19ARQ000006', 'full_name' => 'Diki Lukman Setyawan']);
        $this->assertDatabaseCount('customers', 2);
    }

    public function test_cid_bentrok_tanpa_koreksi_config_dilewati_dan_dilaporkan(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        InternetPackage::create([
            'package_code' => 'NetP110', 'name' => 'NetP110', 'category' => 'Paket Home Broadband',
            'package_group' => 'Basic', 'bandwidth_label' => '35 Mbps',
            'download_speed_mbps' => 35, 'upload_speed_mbps' => 35, 'monthly_price' => 110000,
        ]);

        $file = $this->writeExcelFixture([
            $this->baseRow(['NAMA' => 'wawan-setiarji', 'CID' => 'K1X19ARQ000007']),
            $this->baseRow(['NAMA' => 'diki-lukman-setyawan', 'CID' => 'K1X19ARQ000007']),
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);

        // Baris pertama masuk, baris kedua (CID sama, nama beda) dilewati.
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseHas('customers', ['cid' => 'K1X19ARQ000007', 'full_name' => 'Wawan Setiarji']);
    }

    public function test_pop_name_tanpa_pusat_code_gagal_kalau_cabang_belum_ada(): void
    {
        $actor = User::factory()->create();
        InternetPackage::create([
            'package_code' => 'NetP110', 'name' => 'NetP110', 'category' => 'Paket Home Broadband',
            'package_group' => 'Basic', 'bandwidth_label' => '35 Mbps',
            'download_speed_mbps' => 35, 'upload_speed_mbps' => 35, 'monthly_price' => 110000,
        ]);

        $file = $this->writeExcelFixture([$this->baseRow()]);

        // Tanpa makePusat() — --pusat-code='WHUSNET' tidak ditemukan.
        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseMissing('pops', ['name' => 'Pacitan Kota']);
    }

    public function test_exclude_names_mengeluarkan_baris_yang_bukan_pelanggan_cabang_ini(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        InternetPackage::create([
            'package_code' => 'NetP110', 'name' => 'NetP110', 'category' => 'Paket Home Broadband',
            'package_group' => 'Basic', 'bandwidth_label' => '35 Mbps',
            'download_speed_mbps' => 35, 'upload_speed_mbps' => 35, 'monthly_price' => 110000,
        ]);

        $file = $this->writeExcelFixture([
            $this->baseRow(['NAMA' => 'didik-febriono', 'CID' => 'K1X19ARQ000001']),
            $this->baseRow(['NAMA' => 'rajif-zaky-mubarok', 'CID' => 'H3X8ARQ001072']),
        ]);

        $config = $this->writeConfigFixture([
            'exclude_names' => ['rajif-zaky-mubarok'],
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id, '--config' => $config]);

        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseHas('customers', ['cid' => 'K1X19ARQ000001']);
        $this->assertDatabaseMissing('customers', ['cid' => 'H3X8ARQ001072']);
    }

    private function makeHomePackage(string $code, float $harga, int $speed): InternetPackage
    {
        return InternetPackage::create([
            'package_code' => $code, 'name' => $code, 'category' => 'Paket Home Broadband',
            'package_group' => 'Reguler Broadband Home Internet Only', 'bandwidth_label' => $speed.' Mbps',
            'download_speed_mbps' => $speed, 'upload_speed_mbps' => null, 'monthly_price' => $harga,
        ]);
    }

    #[Test]
    public function test_paket_ditentukan_dari_harga_dan_kapasitas_bukan_satu_paket_untuk_semua_baris(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        $netp110 = $this->makeHomePackage('NetP110', 110000, 35);
        $net150b = $this->makeHomePackage('Net150B', 150000, 100);
        $this->makeHomePackage('Net150', 150000, 45);

        $file = $this->writeExcelFixture([
            $this->baseRow(['NAMA' => 'didik-febriono', 'CID' => 'K1X19ARQ000001', 'TAGIHAN' => 110000, 'TOTAL TAGIHAN' => 110000, 'KAPASITAS (Mbps)' => 35]),
            $this->baseRow(['NAMA' => 'wawan-setiarji', 'CID' => 'K1X19ARQ000002', 'TAGIHAN' => 150000, 'TOTAL TAGIHAN' => 150000, 'KAPASITAS (Mbps)' => 100]),
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);

        $this->assertSame($netp110->id, Customer::where('cid', 'K1X19ARQ000001')->first()->internet_package_id);
        $this->assertSame($net150b->id, Customer::where('cid', 'K1X19ARQ000002')->first()->internet_package_id);
    }

    #[Test]
    public function test_harga_tanpa_paket_katalog_dilewati_dan_tidak_ditebak(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        $this->makeHomePackage('NetP110', 110000, 35);

        $file = $this->writeExcelFixture([
            $this->baseRow(['CID' => 'K1X19ARQ000001', 'TAGIHAN' => 999000, 'TOTAL TAGIHAN' => 999000]),
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);

        $this->assertDatabaseCount('customers', 0);
    }

    #[Test]
    public function test_harga_ganda_dengan_speed_tidak_membedakan_dilewati_sebagai_ambigu(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        $this->makeHomePackage('Net150', 150000, 45);
        $this->makeHomePackage('Net150B', 150000, 60);

        $file = $this->writeExcelFixture([
            $this->baseRow(['CID' => 'K1X19ARQ000001', 'TAGIHAN' => 150000, 'TOTAL TAGIHAN' => 150000, 'KAPASITAS (Mbps)' => 100]),
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);

        $this->assertDatabaseCount('customers', 0);
    }

    #[Test]
    public function test_biaya_tambahan_masuk_other_fee_dan_tidak_ikut_tagihan_bulanan(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        $this->makeHomePackage('NetP110', 110000, 35);

        $file = $this->writeExcelFixture([
            $this->baseRow(['CID' => 'K1X19ARQ000001', 'BIAYA TAMBAHAN' => 50000]),
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);

        $service = Customer::where('cid', 'K1X19ARQ000001')->first()->customerService;
        $this->assertSame(50000.0, (float) $service->other_fee);
        $this->assertSame(110000.0, (float) $service->total_monthly_bill);
    }

    #[Test]
    public function test_biaya_tambahan_nol_tidak_menulis_other_fee(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        $this->makeHomePackage('NetP110', 110000, 35);

        $file = $this->writeExcelFixture([$this->baseRow(['CID' => 'K1X19ARQ000001', 'BIAYA TAMBAHAN' => 0])]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);

        $this->assertNull(Customer::where('cid', 'K1X19ARQ000001')->first()->customerService->other_fee);
    }

    #[Test]
    public function test_wilayah_fix_dari_config_dipakai_dan_tulisan_excel_tidak_dibuat_wilayah_baru(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        $this->makeHomePackage('NetP110', 110000, 35);

        $file = $this->writeExcelFixture([
            $this->baseRow(['CID' => 'K1X19ARQ000001', 'DESA ATAU KELUARAHAN' => 'Sedang', 'KECAMATAN' => 'Pacitan']),
            $this->baseRow(['CID' => 'K1X19ARQ000002', 'DESA ATAU KELUARAHAN' => 'Sidoarjo', 'KECAMATAN' => 'Pacitan']),
        ]);

        $config = $this->writeConfigFixture([
            'wilayah_fixes' => [
                'Pacitan|Sedang' => 'Pacitan|Sedeng',
                'Pacitan|Sidoarjo' => 'Pacitan|Sidoharjo',
            ],
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id, '--config' => $config]);

        $this->assertSame('Sedeng', Customer::where('cid', 'K1X19ARQ000001')->first()->village->name);
        $this->assertSame('Sidoharjo', Customer::where('cid', 'K1X19ARQ000002')->first()->village->name);
        $this->assertDatabaseMissing('villages', ['name' => 'Sedang']);
        $this->assertDatabaseMissing('villages', ['name' => 'Sidoarjo']);
    }

    #[Test]
    public function test_nama_dusun_slagi_di_kolom_desa_dikoreksi_ke_desa_tanjungsari(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        $this->makeHomePackage('NetP110', 110000, 35);

        $file = $this->writeExcelFixture([
            $this->baseRow(['CID' => 'K1X19ARQ000001', 'KECAMATAN' => 'Pacitan', 'DESA ATAU KELUARAHAN' => 'Slagi', 'DUKUH' => 'Slagi']),
        ]);

        $config = $this->writeConfigFixture([
            'wilayah_fixes' => ['Pacitan|Slagi' => 'Pacitan|Tanjungsari'],
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id, '--config' => $config]);

        $customer = Customer::where('cid', 'K1X19ARQ000001')->first();
        $this->assertSame('Tanjungsari', $customer->village->name);
        $this->assertDatabaseMissing('villages', ['name' => 'Slagi']);
    }

    #[Test]
    public function test_kabupaten_di_alamat_yang_salah_dikoreksi_lewat_kabupaten_fixes_di_config(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        $this->makeHomePackage('NetP110', 110000, 35);

        // Alamat Excel menulis "Kabupaten Ponorogo", padahal kolom KECAMATAN/DESA
        // menunjuk Pacitan. Tanpa koreksi, baris ini dilewati sebagai wilayah tidak cocok.
        $file = $this->writeExcelFixture([
            $this->baseRow([
                'CID' => 'K1X19ARQ000005',
                'NAMA' => 'widya-setyowati',
                'ALAMAT' => 'Jl. Singo Lemboro No.15, Krajan, Siman, Kec. Siman, Kabupaten Ponorogo',
                'DESA ATAU KELUARAHAN' => 'Sedeng',
                'KECAMATAN' => 'Pacitan',
            ]),
        ]);

        $config = $this->writeConfigFixture([
            'kabupaten_fixes' => ['widya-setyowati' => 'Pacitan'],
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id, '--config' => $config]);

        $customer = Customer::where('cid', 'K1X19ARQ000005')->first();
        $this->assertNotNull($customer);
        $this->assertSame('Sedeng', $customer->village->name);
        $this->assertSame('Pacitan', $customer->district->name);
        $this->assertSame('Pacitan', $customer->city->name);
    }

    #[Test]
    public function test_kode_distribusi_diambil_dari_cid_dan_dibuat_di_bawah_cabang(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        $this->makeHomePackage('NetP110', 110000, 35);

        // CID K1X19ARQ000001 = prefix K + segmen Mini POP 1 + Distribusi X19A + REQ RQ000001.
        $file = $this->writeExcelFixture([
            $this->baseRow(['CID' => 'K1X19ARQ000001']),
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);

        $customer = Customer::where('cid', 'K1X19ARQ000001')->first();
        $this->assertNotNull($customer->distribution_id);
        $this->assertSame('X19A', $customer->distribution->code);
        $this->assertSame($customer->pop_id, $customer->distribution->pop_id);
    }

    #[Test]
    public function test_distribusi_yang_sudah_milik_cabang_lain_menggagalkan_baris_tanpa_dipindah(): void
    {
        $pusat = $this->makePusat();
        $actor = User::factory()->create();
        $this->makeHomePackage('NetP110', 110000, 35);

        $cabangLain = Pop::create([
            'code' => 'JETIS', 'pop_code' => 'C1', 'registration_prefix' => 'RQ',
            'cid_prefix' => 'C', 'name' => 'Jetis', 'type' => 'cabang', 'status' => 'active',
            'parent_id' => $pusat->id,
        ]);
        $milikLain = Distribution::create(['pop_id' => $cabangLain->id, 'code' => 'X19A', 'name' => 'X19A']);

        $file = $this->writeExcelFixture([
            $this->baseRow(['CID' => 'K1X19ARQ000001']),
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);

        $this->assertDatabaseMissing('customers', ['cid' => 'K1X19ARQ000001']);
        $this->assertSame($cabangLain->id, $milikLain->fresh()->pop_id);
    }

    #[Test]
    public function test_kecamatan_atau_desa_di_luar_master_dilewati_dan_tidak_dibuatkan_wilayah(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        $this->makeHomePackage('NetP110', 110000, 35);

        $file = $this->writeExcelFixture([
            $this->baseRow(['CID' => 'K1X19ARQ000001', 'KECAMATAN' => 'Ponorogo', 'DESA ATAU KELUARAHAN' => 'Purbosuman']),
            $this->baseRow(['CID' => 'K1X19ARQ000002', 'KECAMATAN' => 'Pacitan', 'DESA ATAU KELUARAHAN' => 'Sedang']),
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseMissing('districts', ['name' => 'Ponorogo']);
        $this->assertDatabaseMissing('villages', ['name' => 'Purbosuman']);
        $this->assertDatabaseMissing('villages', ['name' => 'Sedang']);
    }

    #[Test]
    public function test_biaya_tambahan_tampil_di_detail_pelanggan(): void
    {
        $this->makePusat();
        $actor = User::factory()->create();
        $this->makeHomePackage('NetP110', 110000, 35);

        $file = $this->writeExcelFixture([
            $this->baseRow(['CID' => 'K1X19ARQ000001', 'BIAYA TAMBAHAN' => 50000]),
        ]);

        $this->runCommand($file, ['--apply' => true, '--actor-id' => (string) $actor->id]);

        $customer = Customer::where('cid', 'K1X19ARQ000001')->first();
        $this->loginAsAdmin();

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Biaya Lain')
            ->assertSee('50.000');
    }
}
