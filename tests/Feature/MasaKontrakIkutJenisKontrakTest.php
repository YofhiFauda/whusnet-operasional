<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\Pop;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Masa Kontrak (Bulan) cuma berlaku untuk Jenis Kontrak Sewa (modem
 * dipinjamkan ISP). Beli Putus = modem milik pelanggan, gak ada masa
 * kontrak — field di-disable di form dan server menyimpan NULL, apa pun
 * yang dikirim klien (keputusan user 2026-12-15).
 */
class MasaKontrakIkutJenisKontrakTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private InternetPackage $package;

    private City $city;

    private District $district;

    private Village $village;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->loginAsAdmin();

        $this->city = City::create(['name' => 'Ponorogo']);
        $this->district = District::create(['city_id' => $this->city->id, 'name' => 'Babadan']);
        $this->village = Village::create(['district_id' => $this->district->id, 'name' => 'Babadan']);
        $this->pop = Pop::create([
            'name' => 'Region Babadan',
            'type' => 'cabang',
            'code' => 'BBD',
            'cid_prefix' => 'BBD-01',
            'registration_prefix' => 'REG-BBD',
            'status' => 'active',
        ]);
        $this->package = InternetPackage::create([
            'name' => 'Paket 1',
            'package_code' => 'PKT1',
            'category' => 'Home',
            'package_group' => 'Basic',
            'bandwidth_label' => '10 Mbps',
            'monthly_price' => 150000,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function registrationPayload(array $override = []): array
    {
        return array_merge([
            'full_name' => 'Kontrak Test',
            'identity_number' => '1234567890123456',
            'gender' => 'Laki-laki',
            'primary_phone' => '081234567890',
            'registration_date' => now()->format('Y-m-d'),
            'pop_id' => $this->pop->id,
            'address' => 'Jl. Test No. 1',
            'city_id' => $this->city->id,
            'district_id' => $this->district->id,
            'village_id' => $this->village->id,
            'internet_package_id' => $this->package->id,
        ], $override);
    }

    #[Test]
    public function registrasi_beli_tanpa_masa_kontrak_diterima_dan_tersimpan_null(): void
    {
        // Input disabled gak ikut terkirim — persis yang dikirim browser.
        $this->post('/customers', $this->registrationPayload(['jenis_kontrak' => 'beli']))
            ->assertSessionHasNoErrors();

        $this->assertNull(Customer::where('full_name', 'Kontrak Test')->value('contract_period_months'));
    }

    #[Test]
    public function registrasi_beli_mengabaikan_masa_kontrak_yang_dipaksa_klien(): void
    {
        $this->post('/customers', $this->registrationPayload([
            'jenis_kontrak' => 'beli',
            'contract_period_months' => 24,
        ]))->assertSessionHasNoErrors();

        $this->assertNull(Customer::where('full_name', 'Kontrak Test')->value('contract_period_months'));
    }

    #[Test]
    public function registrasi_sewa_tetap_wajib_masa_kontrak(): void
    {
        $this->post('/customers', $this->registrationPayload(['jenis_kontrak' => 'sewa']))
            ->assertSessionHasErrors('contract_period_months');
    }

    #[Test]
    public function registrasi_sewa_menyimpan_masa_kontrak(): void
    {
        $this->post('/customers', $this->registrationPayload([
            'jenis_kontrak' => 'sewa',
            'contract_period_months' => 24,
        ]))->assertSessionHasNoErrors();

        $this->assertSame(24, (int) Customer::where('full_name', 'Kontrak Test')->value('contract_period_months'));
    }

    private function customerWithContract(string $contractType, int $months): Customer
    {
        $customer = Customer::create([
            'customer_code' => 'C-BBD-000001',
            'full_name' => 'Edit Kontrak',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $this->pop->id,
            'status' => 'registered',
            'internet_package_id' => $this->package->id,
            'contract_period_months' => $months,
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $this->package->id,
            'contract_type' => $contractType,
            'package_name_snapshot' => 'Paket 1',
            'monthly_price' => 150000, 'discount' => 0, 'ppn' => 0, 'total_monthly_bill' => 150000,
        ]);

        return $customer->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function editPayload(Customer $customer, array $override = []): array
    {
        return array_merge([
            'full_name' => $customer->full_name,
            'primary_phone' => $customer->primary_phone,
            'registration_date' => '2026-06-15',
            'pop_id' => $this->pop->id,
            'status' => 'registered',
            'internet_package_id' => $this->package->id,
        ], $override);
    }

    #[Test]
    public function edit_ganti_ke_beli_mengosongkan_masa_kontrak(): void
    {
        $customer = $this->customerWithContract('sewa', 12);

        $this->put("/customers/{$customer->id}", $this->editPayload($customer, ['jenis_kontrak' => 'beli']))
            ->assertRedirect("/customers/{$customer->id}");

        $this->assertNull($customer->fresh()->contract_period_months);
    }

    #[Test]
    public function edit_sewa_tetap_menyimpan_masa_kontrak(): void
    {
        $customer = $this->customerWithContract('beli', 12);

        $this->put("/customers/{$customer->id}", $this->editPayload($customer, [
            'jenis_kontrak' => 'sewa',
            'contract_period_months' => 18,
        ]))->assertRedirect("/customers/{$customer->id}");

        $this->assertSame(18, (int) $customer->fresh()->contract_period_months);
    }

    #[Test]
    public function halaman_edit_pelanggan_beli_merender_masa_kontrak_disabled(): void
    {
        $customer = $this->customerWithContract('beli', 12);

        $html = $this->get("/customers/{$customer->id}/edit")->assertOk()->getContent();

        // `(?=[\s>])`: atribut `disabled` utuh, bukan kelas Tailwind `disabled:bg-…`.
        $this->assertMatchesRegularExpression('/<input[^>]*id="contract_period_months"[^>]*\sdisabled(?=[\s>])/', $html);
        $this->assertStringContainsString('onchange="toggleMasaKontrak()"', $html);
    }

    #[Test]
    public function halaman_edit_pelanggan_sewa_merender_masa_kontrak_aktif(): void
    {
        $customer = $this->customerWithContract('sewa', 12);

        $html = $this->get("/customers/{$customer->id}/edit")->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('/<input[^>]*id="contract_period_months"[^>]*\sdisabled(?=[\s>])/', $html);
    }

    #[Test]
    public function halaman_registrasi_memasang_toggle_masa_kontrak(): void
    {
        $html = $this->get('/customers/create')->assertOk()->getContent();

        $this->assertStringContainsString('onchange="toggleMasaKontrak()"', $html);
        $this->assertStringContainsString('function toggleMasaKontrak()', $html);

        // Total field di indikator progress dihitung JS (dulu hardcode "25"),
        // supaya ikut turun saat Beli melepas Masa Kontrak dari daftar wajib.
        $this->assertStringContainsString('id="total-fields-count"', $html);
        $this->assertStringNotContainsString('dari <span class="data-text font-semibold">25</span>', $html);
    }
}
