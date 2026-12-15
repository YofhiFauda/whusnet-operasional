<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\PackageCategory;
use App\Models\Pop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Dropdown "Pilih Paket Internet" dulu menampilkan
 * "Net138 — Net138 (Rp 138.000/bln)": nama dobel (kode = nama di master
 * paket), TANPA kecepatan, dan diurut alfabetis sehingga paket rumah,
 * bisnis, UKM, dan dedicated tercampur. User bingung memilih (keluhan
 * 2026-12-15). Sekarang: "Net138 · 35 Mbps · Rp 138.000/bln", dikelompokkan
 * per kategori (<optgroup>), urut harga termurah — di keenam titik
 * dropdown paket (Registrasi, Edit, Laporan Survey, Laporan Pemasangan,
 * Verifikasi, modal Ganti Paket).
 */
class DropdownPaketTampilkanKecepatanTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private InternetPackage $net138;

    protected function setUp(): void
    {
        parent::setUp();

        // Kategori bawaan sudah ditanam migrasi; pastikan urutannya.
        PackageCategory::updateOrCreate(['name' => 'Paket Home Broadband'], ['is_active' => true, 'sort_order' => 10]);
        PackageCategory::updateOrCreate(['name' => 'Paket Bisnis Dedicated'], ['is_active' => true, 'sort_order' => 40]);

        // Sengaja dibuat urutan acak & mahal dulu — urutan tampil harus
        // ditentukan kategori + harga, bukan urutan insert / nama.
        $this->makePackage('Dedicated1G', 'Paket Bisnis Dedicated', 1000, 23000000);
        $this->makePackage('Net198', 'Paket Home Broadband', 200, 198000);
        $this->net138 = $this->makePackage('Net138', 'Paket Home Broadband', 35, 138000);

        $this->pop = Pop::create([
            'code' => 'SMN-PKT',
            'pop_code' => 'PKT',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Dropdown Paket',
            'type' => 'cabang',
            'status' => 'active',
        ]);
    }

    private function makePackage(string $code, string $category, ?float $mbps, float $price, ?string $bandwidthLabel = null, ?string $name = null): InternetPackage
    {
        return InternetPackage::create([
            'package_code' => $code,
            'name' => $name ?? $code,
            'category' => $category,
            'package_group' => 'Reguler',
            'bandwidth_label' => $bandwidthLabel ?? ($mbps ? "{$mbps} Mbps" : '-'),
            'download_speed_mbps' => $mbps,
            'monthly_price' => $price,
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, array{0: float|null, 1: string, 2: string|null}>
     */
    public static function speedProvider(): array
    {
        return [
            'mbps bulat' => [35, '35 Mbps', '35 Mbps'],
            'mbps desimal' => [12.5, '12.5 Mbps', '12,5 Mbps'],
            'tepat 1 Gbps' => [1000, '1 Gbps', '1 Gbps'],
            'gbps desimal' => [1500, '1500 Mbps', '1,5 Gbps'],
            'angka kosong, label legacy berisi kecepatan' => [null, 'Up To 55 Mbps', '55 Mbps'],
            'angka kosong, label legacy "-"' => [null, '-', null],
            'angka nol, label "Custom"' => [0, 'Custom', null],
            // Impor legacy salah satuan: "Corporate 100 Mbps" tersimpan 0,10.
            'di bawah 1 Mbps dianggap salah satuan' => [0.1, '0.1 Mbps', null],
        ];
    }

    #[Test]
    #[DataProvider('speedProvider')]
    public function label_kecepatan_diformat_dari_angka_mbps_dengan_fallback_label_legacy(?float $mbps, string $bandwidthLabel, ?string $expected): void
    {
        $package = new InternetPackage([
            'download_speed_mbps' => $mbps,
            'bandwidth_label' => $bandwidthLabel,
        ]);

        $this->assertSame($expected, $package->speed_label);
    }

    #[Test]
    public function label_opsi_tidak_dobel_nama_dan_memuat_kecepatan(): void
    {
        $this->assertSame('Net138 · 35 Mbps · Rp 138.000/bln', $this->net138->option_label);

        // Nama yang sudah memuat kecepatannya sendiri tidak ditulis dua kali.
        $named = $this->makePackage('PKG-A', 'Paket Home Broadband', 50, 150000, null, 'Home 50 Mbps');
        $this->assertSame('PKG-A - Home 50 Mbps · Rp 150.000/bln', $named->option_label);

        // Paket tanpa data kecepatan: kecepatan dilewati, bukan "0 Mbps".
        $noSpeed = $this->makePackage('Custom1', 'Paket Home Broadband', null, 100000);
        $this->assertSame('Custom1 · Rp 100.000/bln', $noSpeed->option_label);
    }

    #[Test]
    public function paket_dikelompokkan_per_urutan_kategori_lalu_harga_termurah(): void
    {
        $this->makePackage('Legacy1', '', null, 50000);

        $grouped = InternetPackage::groupForSelect(InternetPackage::orderBy('name')->get());

        $this->assertSame(['Home Broadband', 'Bisnis Dedicated', 'Lainnya'], $grouped->keys()->all());
        $this->assertSame(['Net138', 'Net198'], $grouped['Home Broadband']->pluck('package_code')->all());
    }

    private function makeCustomer(string $status): Customer
    {
        $customer = Customer::create([
            'customer_code' => 'PKT-'.random_int(10000, 99999),
            'full_name' => 'Pelanggan Dropdown Paket',
            'primary_phone' => '081234500000',
            'status' => $status,
            'pop_id' => $this->pop->id,
            'data_completeness_status' => 'draft',
            'registration_date' => now(),
            'internet_package_id' => $this->net138->id,
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $this->net138->id,
            'package_name_snapshot' => $this->net138->name,
            'monthly_price' => $this->net138->monthly_price,
            'discount' => 0,
            'ppn' => 0,
            'total_monthly_bill' => $this->net138->monthly_price,
            'service_status' => 'menunggu_pemasangan',
            'billing_status' => 'pending',
        ]);

        return $customer;
    }

    private function assertDropdownBaru(TestResponse $response): void
    {
        $response->assertOk();
        $response->assertSee('<optgroup label="Home Broadband">', false);
        $response->assertSee('<optgroup label="Bisnis Dedicated">', false);
        $response->assertSee('Net138 · 35 Mbps · Rp 138.000/bln', false);
        $response->assertSee('Dedicated1G · 1 Gbps · Rp 23.000.000/bln', false);
        $response->assertDontSee('Net138 — Net138', false);
        // Termurah dulu di dalam kategori.
        $response->assertSeeInOrder(['Net138 · 35 Mbps', 'Net198 · 200 Mbps'], false);
        // Bisa diklik & dicari: <select> paket dibungkus x-select-search
        // (select tetap ada sebagai nilai form — lihat select-search.js).
        $response->assertSeeInOrder(['x-data="selectSearch(', 'name="internet_package_id"', '<optgroup label="Home Broadband">'], false);
    }

    #[Test]
    public function halaman_registrasi_memakai_dropdown_baru_dan_kartu_ringkasan(): void
    {
        $this->loginAsAdmin();

        $response = $this->get(route('customers.create'));

        $this->assertDropdownBaru($response);
        $response->assertSee('data-package-summary="internet_package_id"', false);
    }

    #[Test]
    public function halaman_edit_memakai_dropdown_baru_dan_kartu_ringkasan(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer('registered');

        $response = $this->get(route('customers.edit', $customer->id));

        $this->assertDropdownBaru($response);
        $response->assertSee('data-package-summary="internet_package_id"', false);
        // Paket pelanggan saat ini tetap terpilih.
        $response->assertSee('value="'.$this->net138->id.'"', false);
        $this->assertMatchesRegularExpression(
            '/<option value="'.$this->net138->id.'"[^>]*selected/',
            $response->getContent()
        );
    }

    #[Test]
    public function halaman_laporan_survey_memakai_dropdown_baru(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer('survey_in_progress');
        $customer->surveys()->create(['survey_status' => 'pending', 'started_at' => now()]);

        $this->assertDropdownBaru($this->get(route('customers.survey.report', $customer->id)));
    }

    #[Test]
    public function halaman_laporan_pemasangan_memakai_dropdown_baru(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer('installation_in_progress');
        $customer->installations()->create([
            'installation_status' => 'in_progress',
            'started_at' => now(),
            'start_time' => now()->toTimeString(),
            'scheduled_date' => now()->format('Y-m-d'),
            'scheduled_time' => '09:00',
        ]);

        $this->assertDropdownBaru($this->get(route('customers.installation.report', $customer->id)));
    }

    #[Test]
    public function halaman_verifikasi_memakai_dropdown_baru(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer('installed');

        $this->assertDropdownBaru($this->get(route('customers.verification.admin', $customer->id)));
    }

    #[Test]
    public function ganti_paket_di_detail_pelanggan_memakai_dropdown_baru(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer('active');

        $response = $this->get(route('customers.show', $customer->id));

        $this->assertDropdownBaru($response);
        // Format lama "Nama — 35.00/35.00 Mbps — Rp …" sudah tidak dipakai.
        $response->assertDontSee('35.00/35.00 Mbps', false);
    }

    #[Test]
    public function pengajuan_upgrade_downgrade_memakai_dropdown_baru(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer('active');

        $response = $this->get(route('package-change-requests.create', $customer->id));

        $response->assertOk();
        $response->assertSeeInOrder(['x-data="selectSearch(', 'name="internet_package_id"', '<optgroup label="Home Broadband">'], false);
        $response->assertSee('Net198 · 200 Mbps · Rp 198.000/bln', false);
        $response->assertSee('Dedicated1G · 1 Gbps · Rp 23.000.000/bln', false);
        // Paket yang sedang dipakai tidak ditawarkan (perilaku lama).
        $response->assertDontSee('Net138 · 35 Mbps', false);
    }

    #[Test]
    public function modal_ganti_paket_di_list_pelanggan_memakai_dropdown_baru_dan_kartu_ringkasan(): void
    {
        $this->loginAsAdmin();

        $response = $this->get(route('customers.index'));

        $this->assertDropdownBaru($response);
        $response->assertSee('data-package-summary="pkg-select"', false);
    }
}
