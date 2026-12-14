<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\Pop;
use App\Models\Village;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerEditTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Set up the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();
        // Laravel 11 specific CSRF bypass for tests if actingAs doesn't cover it
        $this->withoutMiddleware([ValidateCsrfToken::class]);
    }

    public function test_customer_edit_view_loads_successfully(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $pop = Pop::first() ?? Pop::create([
            'code' => 'POP-TEST',
            'pop_code' => 'TST',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Test',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'customer_code' => 'C-TST-000001',
            'full_name' => 'Budi Santoso',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
        ]);

        $response = $this->get("/customers/{$customer->id}/edit");

        $response->assertStatus(200);
        $response->assertSee('Budi Santoso');
        $response->assertSee('IDENTITAS PELANGGAN');
        $response->assertSee('UPLOAD DOKUMEN LAMPIRAN');
    }

    public function test_submitting_valid_edit_data_updates_customer_and_redirects(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $pop = Pop::create([
            'code' => 'SMN',
            'pop_code' => 'SMN',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Sooko',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'customer_code' => 'C-SMN-000001',
            'full_name' => 'Original Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
        ]);

        $city = City::firstOrFail();
        $district = District::where('city_id', $city->id)->firstOrFail();
        $village = Village::where('district_id', $district->id)->firstOrFail();
        $package = InternetPackage::firstOrFail();

        $updatedData = [
            'full_name' => 'Updated Name',
            'identity_number' => '3502181010900003',
            'gender' => 'Perempuan',
            'primary_phone' => '08987654321',
            'alternative_phone' => '089988776655',
            'email' => 'updated@gmail.com',
            'registration_date' => '2026-06-09',
            'pop_id' => $pop->id,
            'address' => 'Updated Address',
            'latitude' => '-7.12345',
            'longitude' => '111.12345',
            'city_id' => $city->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'internet_package_id' => $package->id,
            'contract_period_months' => 24,
            'discount_amount' => 15000,
            'tax_percent' => 11,
            'sales_code' => 'SLS-UPD',
            'agent_code' => 'AGT-UPD',
            'referral_customer_code' => 'CID-UPD',
            'status' => 'active',
        ];

        $response = $this->put("/customers/{$customer->id}", $updatedData);

        $response->assertRedirect("/customers/{$customer->id}");
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'full_name' => 'Updated Name',
            'identity_number' => '3502181010900003',
            'primary_phone' => '08987654321',
            'pop_id' => $pop->id,
            'status' => 'active',
        ]);
    }

    /**
     * Finding 2 (final review perangkat-tambahan-paket, 2026-10-15): Edit
     * Pelanggan mengubah `customer_services.internet_package_id` LANGSUNG
     * di luar `CustomerPackageService::change()`, jadi guard
     * `assertAdditionalDevicesWithinLimit()` wajib dicek ulang di sini juga
     * — tanpa ini, downgrade paket lewat Edit Pelanggan bisa membypass
     * limit perangkat tambahan yang sama yang ditegakkan di tombol "Ganti
     * Paket" (CustomerPackageController).
     */
    public function test_customer_edit_rejects_package_downgrade_when_additional_devices_exceed_new_limit(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $pop = Pop::create([
            'code' => 'SMN8',
            'pop_code' => 'SMN8',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Sooko 8',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $oldPackage = InternetPackage::create([
            'package_code' => 'EDIT-PKT-OLD',
            'name' => 'Paket Lama Limit Besar',
            'category' => 'Home',
            'package_group' => 'Basic',
            'bandwidth_label' => '20 Mbps',
            'download_speed_mbps' => 20,
            'upload_speed_mbps' => 20,
            'monthly_price' => 200000,
            'max_additional_devices' => 5,
        ]);
        $newPackage = InternetPackage::create([
            'package_code' => 'EDIT-PKT-NEW',
            'name' => 'Paket Baru Limit Kecil',
            'category' => 'Home',
            'package_group' => 'Basic',
            'bandwidth_label' => '10 Mbps',
            'download_speed_mbps' => 10,
            'upload_speed_mbps' => 10,
            'monthly_price' => 100000,
            'max_additional_devices' => 1,
        ]);

        $customer = Customer::create([
            'customer_code' => 'C-SMN-000008',
            'full_name' => 'Pelanggan Perangkat Lebih',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'active',
            'internet_package_id' => $oldPackage->id,
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $oldPackage->id,
            'package_name_snapshot' => $oldPackage->name,
            'monthly_price' => $oldPackage->monthly_price,
            'discount' => 0,
            'ppn' => 0,
            'total_monthly_bill' => $oldPackage->monthly_price,
            'activation_date' => now()->toDateString(),
            'due_date' => now()->addMonth()->toDateString(),
            'billing_cycle' => 'monthly',
            'service_status' => 'aktif',
            'billing_status' => 'active',
            'contract_type' => 'beli',
        ]);

        // Dua perangkat tambahan — melebihi limit paket baru (1).
        $customer->additionalDevices()->create(['device_type' => 'AP']);
        $customer->additionalDevices()->create(['device_type' => 'STB']);

        $updatedData = [
            'full_name' => $customer->full_name,
            'primary_phone' => $customer->primary_phone,
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'active',
            'internet_package_id' => $newPackage->id,
        ];

        $response = $this->put("/customers/{$customer->id}", $updatedData);

        $response->assertSessionHasErrors('internet_package_id');
        $this->assertDatabaseCount('customer_additional_devices', 2);
        $this->assertSame($oldPackage->id, $customer->customerService()->first()->internet_package_id);
    }

    /**
     * Regresi: ont_sn/odp_code/olt_code/vlan_id DICABUT dari validasi update()
     * (2026-09-12, atas permintaan user — sudah digantikan Informasi Perangkat
     * Aktif + Distribusi Jaringan Detail). Pastikan mengirim key itu di request
     * TIDAK diam-diam menimpa/menghapus nilai lama yang sudah tersimpan.
     */
    public function test_customer_edit_ignores_legacy_technical_fields_without_wiping_them(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $pop = Pop::create([
            'code' => 'SMN7',
            'pop_code' => 'SMN7',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Sooko 7',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'customer_code' => 'C-SMN-000004',
            'full_name' => 'Legacy Technical Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
            'ont_sn' => 'ONT-OLD',
            'odp_code' => 'ODP-OLD',
            'olt_code' => 'OLT-OLD',
            'vlan_id' => '999',
        ]);

        $data = [
            'full_name' => 'Legacy Technical Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
            // Form Edit sekarang gak pernah kirim field ini, tapi kalaupun ada
            // klien nakal yang tetap ngirim, tetap harus diabaikan (bukan cuma
            // gak ada di form) — makanya dicoba kirim di sini.
            'ont_sn' => 'ONT-SHOULD-BE-IGNORED',
            'odp_code' => 'ODP-SHOULD-BE-IGNORED',
            'olt_code' => 'OLT-SHOULD-BE-IGNORED',
            'vlan_id' => '1',
        ];

        $response = $this->put("/customers/{$customer->id}", $data);

        $response->assertRedirect("/customers/{$customer->id}");

        $customer->refresh();
        $this->assertSame('ONT-OLD', $customer->ont_sn);
        $this->assertSame('ODP-OLD', $customer->odp_code);
        $this->assertSame('OLT-OLD', $customer->olt_code);
        $this->assertSame('999', $customer->vlan_id);
    }

    public function test_customer_edit_with_valid_file_uploads_stores_them_on_disk(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();
        Storage::fake('public');

        $pop = Pop::create([
            'code' => 'SMN2',
            'pop_code' => 'SMN2',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Sooko 2',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'customer_code' => 'C-SMN-000001',
            'full_name' => 'Original Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
        ]);

        $updatedData = [
            'full_name' => 'File Upload Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
            'foto_rumah' => UploadedFile::fake()->image('rumah.jpg'),
        ];

        $response = $this->put("/customers/{$customer->id}", $updatedData);

        $response->assertRedirect("/customers/{$customer->id}");
        $response->assertSessionHas('success');

        $customer->refresh();
        $this->assertNotNull($customer->foto_rumah);
    }

    public function test_customer_edit_can_replace_existing_file(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();
        Storage::fake('public');

        $pop = Pop::create([
            'code' => 'SMN3',
            'pop_code' => 'SMN3',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Sooko 3',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $oldRumahPath = 'documents/old_rumah.jpg';
        Storage::disk('public')->put($oldRumahPath, 'old rumah');

        $customer = Customer::create([
            'customer_code' => 'C-SMN-000001',
            'full_name' => 'Replace File Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
            'foto_rumah' => $oldRumahPath,
        ]);

        $replaceData = [
            'full_name' => 'Replace File Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
            'foto_rumah' => UploadedFile::fake()->image('new_rumah_2.jpg'),
        ];

        $response = $this->put("/customers/{$customer->id}", $replaceData);

        $response->assertRedirect("/customers/{$customer->id}");
        $customer->refresh();

        $this->assertNotSame($oldRumahPath, $customer->foto_rumah);
    }

    public function test_customer_edit_can_delete_existing_file_using_delete_flags(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();
        Storage::fake('public');

        $pop = Pop::create([
            'code' => 'SMN4',
            'pop_code' => 'SMN4',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Sooko 4',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $oldRumahPath = UploadedFile::fake()->image('rumah_to_del.jpg')->store('documents', 'public');
        $oldKontrakPath = UploadedFile::fake()->image('kontrak_to_del.jpg')->store('documents', 'public');

        $customer = Customer::create([
            'customer_code' => 'C-SMN-000001',
            'full_name' => 'Delete File Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
            'foto_rumah' => $oldRumahPath,
            'foto_kontrak' => $oldKontrakPath,
        ]);

        $deleteData = [
            'full_name' => 'Delete File Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
            'delete_foto_rumah' => '1',
            'delete_foto_kontrak' => '1',
            'foto_rumah' => null,
            'foto_kontrak' => null,
        ];

        $response = $this->put("/customers/{$customer->id}", $deleteData);

        $response->assertRedirect("/customers/{$customer->id}");
        $customer->refresh();

        $this->assertNull($customer->foto_rumah);
        $this->assertNull($customer->foto_kontrak);
    }

    public function test_customer_edit_saves_structured_device_and_technical_detail(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $pop = Pop::create([
            'code' => 'SMN5',
            'pop_code' => 'SMN5',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Sooko 5',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'customer_code' => 'C-SMN-000002',
            'full_name' => 'Teknis Detail Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
        ]);

        $data = [
            'full_name' => 'Teknis Detail Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
            'device_type' => 'ont',
            'connection_mode' => 'pppoe',
            'brand' => 'ZTE',
            'model' => 'F609',
            'serial_number' => 'ZTEGC1234567',
            'mac_address' => '00:11:22:33:44:55',
            'pppoe_username' => 'user_ponorogo_01',
            'pppoe_password' => 'rahasia123',
            'wifi_ssid' => 'Whusnet-Test',
            'wifi_password' => 'wifi12345',
            'odp_number' => 'ODP-01',
            'odp_port' => 'Port 4',
            'olt_number' => '1',
            'olt_slot' => '2',
            'olt_port' => '3',
            'vlan' => '100',
            'router_number' => 'Distribusi-9',
            'initial_attenuation' => '-19.5',
        ];

        $response = $this->put("/customers/{$customer->id}", $data);

        $response->assertRedirect("/customers/{$customer->id}");

        $this->assertDatabaseHas('customer_devices', [
            'customer_id' => $customer->id,
            'device_type' => 'ont',
            'connection_mode' => 'pppoe',
            'brand' => 'ZTE',
            'model' => 'F609',
            'serial_number' => 'ZTEGC1234567',
            'mac_address' => '00:11:22:33:44:55',
            'wifi_ssid' => 'Whusnet-Test',
        ]);

        $this->assertDatabaseHas('customer_technical_details', [
            'customer_id' => $customer->id,
            'odp_number' => 'ODP-01',
            'odp_port' => 'Port 4',
            'olt_number' => '1',
            'olt_slot' => '2',
            'olt_port' => '3',
            'vlan' => '100',
            'router_number' => 'Distribusi-9',
        ]);
    }

    /**
     * Regresi: npwp & jenis_kontrak sama kasusnya dengan Registrasi — sekarang
     * juga bisa dikoreksi lewat Edit Pelanggan (2026-09-12).
     */
    public function test_customer_edit_saves_npwp_and_jenis_kontrak(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $pop = Pop::create([
            'code' => 'SMN6',
            'pop_code' => 'SMN6',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Sooko 6',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $package = InternetPackage::firstOrFail();

        $customer = Customer::create([
            'customer_code' => 'C-SMN-000003',
            'full_name' => 'Npwp Edit Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
        ]);

        $data = [
            'full_name' => 'Npwp Edit Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
            'npwp' => '98.765.432.1-098.000',
            'internet_package_id' => $package->id,
            'jenis_kontrak' => 'sewa',
            'contract_period_months' => 12,
        ];

        $response = $this->put("/customers/{$customer->id}", $data);

        $response->assertRedirect("/customers/{$customer->id}");

        $customer->refresh();
        $this->assertSame('98.765.432.1-098.000', $customer->npwp);
        $this->assertSame('sewa', $customer->customerService->contract_type);
    }

    /**
     * Regresi kasus nyata (CID C1X4ARQ000004, Ardiyanto Cahyo Nugroho,
     * 2026-09-14): customers.tax_percent bisa menyimpang dari
     * customer_services.ppn begitu pelanggan diverifikasi/diedit admin —
     * customer_services adalah sumber kebenaran billing sungguhan (dipakai
     * Detail Pelanggan, lihat show.blade.php baris 14-17), BUKAN kolom
     * customers. Step 5 Edit dulu prefill dari customers.tax_percent/
     * discount_amount, jadi buka halaman ini lalu Simpan TANPA sentuh
     * apa pun diam-diam menimpa PPN/diskon asli dengan angka basi.
     */
    public function test_customer_edit_prefills_discount_and_tax_from_customer_service_not_customers_table(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $pop = Pop::create([
            'code' => 'SMN8',
            'pop_code' => 'SMN8',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Sooko 8',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $package = InternetPackage::firstOrFail();

        // customers.discount_amount/tax_percent SENGAJA beda dari
        // customer_services — persis kondisi data Ardiyanto.
        $customer = Customer::create([
            'customer_code' => 'C-SMN-000005',
            'full_name' => 'Divergent Billing Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'internet_package_id' => $package->id,
            'discount_amount' => 0,
            'tax_percent' => 11,
            'status' => 'active',
        ]);

        $customer->customerService()->create([
            'internet_package_id' => $package->id,
            'package_name_snapshot' => $package->name,
            'monthly_price' => 165000,
            'discount' => 0,
            'ppn' => 0,
            'other_fee' => 11000,
            'total_monthly_bill' => 165000,
            'billing_cycle' => 'monthly',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        // 1. Halaman edit harus menampilkan PPN 0 (dari customer_services),
        //    bukan 11 (dari kolom customers yang sudah basi).
        $editResponse = $this->get("/customers/{$customer->id}/edit");
        $editResponse->assertStatus(200);
        $editResponse->assertSee('name="tax_percent" id="tax_percent" oninput="updateLayananBreakdown()" value="0.00"', false);

        // 2. Submit ulang APA ADANYA (simulasi "buka lalu Simpan tanpa ubah
        //    apa pun") tidak boleh menimpa ppn customer_services jadi 11.
        $data = [
            'full_name' => 'Divergent Billing Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'active',
            'internet_package_id' => $package->id,
            'contract_period_months' => 12,
            'discount_amount' => 0,
            'tax_percent' => 0,
        ];

        $response = $this->put("/customers/{$customer->id}", $data);
        $response->assertRedirect("/customers/{$customer->id}");

        $customer->refresh();
        // Inti pengujian: ppn TETAP 0, bukan diam-diam ketimpa jadi 11 dari
        // kolom customers yang basi.
        $this->assertSame('0.00', $customer->customerService->ppn);
        // total_monthly_bill ikut dihitung ulang dari harga LIVE paket
        // (bukan snapshot 165000 yang di-set manual di atas) — sengaja tidak
        // di-hardcode di sini, itu bagian terpisah dari perilaku update()
        // yang sudah ada sebelumnya, bukan yang diperbaiki task ini.
        $this->assertSame(number_format((float) $package->monthly_price, 2, '.', ''), $customer->customerService->total_monthly_bill);
    }

    /**
     * Regresi (2026-09-14): `total_monthly_bill` WAJIB murni harga+PPN,
     * TANPA `other_fee` — `GenerateMonthlyInvoicesCommand` (Tagihan Bulanan
     * sungguhan) tidak pernah baca `other_fee` sama sekali, dan
     * `InitialInvoiceService` (Tagihan Awal/Registrasi) eksplisit bilang
     * materai/other_fee "TIDAK PERNAH ikut tagihan bulanan". Dulu update()
     * malah nge-fold other_fee ke total_monthly_bill (temuan nyata: CID
     * C1X4ARQ000004).
     */
    public function test_customer_edit_total_monthly_bill_excludes_other_fee(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $pop = Pop::create([
            'code' => 'SMN9',
            'pop_code' => 'SMN9',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Sooko 9',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $package = InternetPackage::firstOrFail();

        $customer = Customer::create([
            'customer_code' => 'C-SMN-000006',
            'full_name' => 'Other Fee Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
        ]);

        $data = [
            'full_name' => 'Other Fee Name',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-15',
            'pop_id' => $pop->id,
            'status' => 'registered',
            'internet_package_id' => $package->id,
            'contract_period_months' => 12,
            'discount_amount' => 0,
            'tax_percent' => 0,
            'other_fee' => 11000,
        ];

        $response = $this->put("/customers/{$customer->id}", $data);
        $response->assertRedirect("/customers/{$customer->id}");

        $customer->refresh();
        $this->assertSame('11000.00', $customer->customerService->other_fee);
        // total_monthly_bill = harga paket murni, other_fee TIDAK ditambahkan.
        $this->assertSame(number_format((float) $package->monthly_price, 2, '.', ''), $customer->customerService->total_monthly_bill);
    }
}
