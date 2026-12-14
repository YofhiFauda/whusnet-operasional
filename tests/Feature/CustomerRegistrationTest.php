<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private City $city;

    private District $district;

    private Village $village;

    private Pop $pop;

    private InternetPackage $package;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // Setup initial data required for validation
        $this->city = City::create(['name' => 'Ponorogo']);
        $this->district = District::create(['city_id' => $this->city->id, 'name' => 'Babadan']);
        $this->village = Village::create(['district_id' => $this->district->id, 'name' => 'Babadan']);
        $this->pop = Pop::create([
            'name' => 'Region Babadan',
            'type' => 'cabang',
            'code' => 'BBD',
            'cid_prefix' => 'BBD-01',
            'registration_prefix' => 'REG-BBD',
        ]);
        $this->package = InternetPackage::create([
            'name' => 'Paket 1',
            'package_code' => 'PKT1',
            'category' => 'Home',
            'package_group' => 'Basic',
            'bandwidth_label' => '10 Mbps',
            'monthly_price' => 150000,
        ]);

        $role = Role::firstOrCreate(['code' => 'owner'], ['name' => 'Owner']);
        $this->admin = User::factory()->create(['role_id' => $role->id]);
    }

    public function test_registration_requires_nik_16_digits()
    {
        Storage::fake('public');

        // NIK cuma 10 digit
        $response = $this->actingAs($this->admin)->post('/customers', [
            'full_name' => 'John Doe',
            'identity_number' => '1234567890', // 10 digits
            'gender' => 'Laki-laki',
            'primary_phone' => '081234567890',
            'registration_date' => now()->format('Y-m-d'),
            'pop_id' => $this->pop->id,
            'address' => 'Jl. Test No. 1',
            'city_id' => $this->city->id,
            'district_id' => $this->district->id,
            'village_id' => $this->village->id,
            'internet_package_id' => $this->package->id,
            'contract_period_months' => 12,
            'status' => 'registered', // frontend will send this
        ]);

        $response->assertSessionHasErrors(['identity_number']);
    }

    public function test_registration_success_with_valid_data()
    {
        Storage::fake('public');

        $response = $this->actingAs($this->admin)->post('/customers', [
            'full_name' => 'John Doe',
            'identity_number' => '1234567890123456', // 16 digits
            'gender' => 'Laki-laki',
            'primary_phone' => '081234567890',
            'registration_date' => now()->format('Y-m-d'),
            'pop_id' => $this->pop->id,
            'address' => 'Jl. Test No. 1',
            'city_id' => $this->city->id,
            'district_id' => $this->district->id,
            'village_id' => $this->village->id,
            'internet_package_id' => $this->package->id,
            'contract_period_months' => 12,
            'status' => 'registered', // from hidden field
        ]);

        $this->assertDatabaseHas('customers', [
            'full_name' => 'John Doe',
            'identity_number' => '1234567890123456',
            // ADHOC-73 — controller sekarang paksa `registered` (bukan lagi
            // `waiting_survey`) sampai disetujui di Verifikasi Registrasi.
            'status' => 'registered', // Enforced by controller
        ]);

        $customer = Customer::first();
        // Registrasi mengarahkan ke halaman detail pelanggan baru (bukan list).
        $response->assertRedirect("/customers/{$customer->id}");
        $this->assertDatabaseHas('customer_addresses', [
            'customer_id' => $customer->id,
            'full_address' => 'Jl. Test No. 1',
        ]);
    }

    public function test_registration_cleans_formatted_nik()
    {
        Storage::fake('public');

        $response = $this->actingAs($this->admin)->post('/customers', [
            'full_name' => 'Jane Doe',
            'identity_number' => '3502-1820-3920-0001 ', // Formatted with hyphens and space
            'gender' => 'Perempuan',
            'primary_phone' => '081234567891',
            'registration_date' => now()->format('Y-m-d'),
            'pop_id' => $this->pop->id,
            'address' => 'Jl. Test No. 2',
            'city_id' => $this->city->id,
            'district_id' => $this->district->id,
            'village_id' => $this->village->id,
            'internet_package_id' => $this->package->id,
            'contract_period_months' => 12,
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('customers', [
            'full_name' => 'Jane Doe',
            'identity_number' => '3502182039200001',
        ]);
    }

    /**
     * Regresi: npwp & jenis_kontrak sudah ada di form Registrasi (create.blade.php)
     * sejak awal tapi TIDAK PERNAH divalidasi di CustomerRegistrationRequest —
     * keduanya kekirim percuma (npwp silent-drop, jenis_kontrak gak pernah nyampe
     * customer_services.contract_type). Ditemukan &amp; diperbaiki 2026-09-12.
     */
    public function test_registration_saves_npwp_and_jenis_kontrak()
    {
        Storage::fake('public');

        $response = $this->actingAs($this->admin)->post('/customers', [
            'full_name' => 'Npwp Test',
            'identity_number' => '1234567890123456',
            'gender' => 'Laki-laki',
            'primary_phone' => '081234567890',
            'npwp' => '12.345.678.9-012.000',
            'registration_date' => now()->format('Y-m-d'),
            'pop_id' => $this->pop->id,
            'address' => 'Jl. Test No. 3',
            'city_id' => $this->city->id,
            'district_id' => $this->district->id,
            'village_id' => $this->village->id,
            'internet_package_id' => $this->package->id,
            'jenis_kontrak' => 'beli',
            'contract_period_months' => 12,
        ]);

        $response->assertSessionHasNoErrors();

        $customer = Customer::where('full_name', 'Npwp Test')->firstOrFail();
        $this->assertSame('12.345.678.9-012.000', $customer->npwp);
        $this->assertSame('beli', $customer->customerService->contract_type);
    }
}
