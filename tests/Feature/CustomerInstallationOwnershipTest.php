<?php

namespace Tests\Feature;

use App\Enums\CustodyStatus;
use App\Enums\DeviceAcquisitionSource;
use App\Enums\DeviceOwnership;
use App\Enums\OwnershipMode;
use App\Enums\ScopeType;
use App\Enums\SerialStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\WorkflowTransition;
use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerService;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\InventorySerial;
use App\Models\InventorySerialSale;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PackageCategory;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\TechnicianCustody;
use App\Models\User;
use App\Models\Village;
use App\Services\InventoryIssueService;
use App\Services\InventoryReceiveService;
use App\Services\InventoryTransferService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\BusinessDevelopmentVerificationFeatureSeeder;
use Database\Seeders\CustomerAcquisitionFeatureSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\InternetPackageSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PonorogoRegionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SubscriptionStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Gate `contract_type` sewa/beli di Laporan Pemasangan (PSB) — rancangan
 * ownership modem sewa/beli, 2026-10-09, task 4. Pola setup gabungan
 * `InstallationSerialDropdownAuthorityTest` (custody SN/Task PEMASANGAN) +
 * `CustomerFinalVerificationTest` (alamat lengkap + CustomerService, dibutuhkan
 * `finalVerify()` buat test Invoice AWAL).
 */
class CustomerInstallationOwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(CustomerAcquisitionFeatureSeeder::class);
        $this->seed(BusinessDevelopmentVerificationFeatureSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(SubscriptionStatusSeeder::class);
        $this->seed(InternetPackageSeeder::class);
        $this->seed(PonorogoRegionSeeder::class);
    }

    /**
     * @return array{0: Customer, 1: User, 2: Task, 3: Pop, 4: Pop}
     */
    private function setupInstallingCustomer(string $contractType, ?InternetPackage $package = null): array
    {
        $pusat = Pop::create(['code' => 'PUSAT-OWN', 'pop_code' => 'PST', 'registration_prefix' => 'C', 'cid_prefix' => 'D', 'name' => 'Pusat Ownership Test', 'type' => 'pusat', 'status' => 'active']);
        $pop = Pop::create(['code' => 'CABANG-OWN', 'pop_code' => 'CBG', 'registration_prefix' => 'C', 'cid_prefix' => 'E', 'name' => 'Cabang Ownership Test', 'type' => 'cabang', 'status' => 'active']);

        $role = Role::where('code', 'teknisi')->firstOrFail();
        $technician = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $technician->load('role');
        $technician->roleScopes()->create(['role_id' => $role->id, 'scope_type' => ScopeType::ALL_POP]);

        $city = City::query()->where('name', 'Ponorogo')->firstOrFail();
        $district = District::query()->where('city_id', $city->id)->firstOrFail();
        $village = Village::query()->where('district_id', $district->id)->firstOrFail();
        $package ??= InternetPackage::query()->firstOrFail();

        $customer = Customer::create([
            'customer_code' => 'TEST-OWN-'.strtoupper($contractType).'-001',
            'full_name' => 'Ownership Installation Customer '.$contractType,
            'primary_phone' => '0812340005',
            'status' => 'installation_in_progress',
            'pop_id' => $pop->id,
            'city_id' => $city->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'internet_package_id' => $package->id,
            'data_completeness_status' => 'draft',
            'registration_date' => now(),
            'address' => 'Jl. Ownership Test No. 1',
        ]);

        CustomerAddress::create([
            'customer_id' => $customer->id,
            'full_address' => 'Jl. Ownership Test No. 1',
            'city_id' => $city->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'province' => 'Jawa Timur',
            'city' => 'Ponorogo',
            'district' => $district->name,
            'village' => $village->name,
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $package->id,
            'package_name_snapshot' => $package->name,
            'download_speed_snapshot' => '20 Mbps',
            'upload_speed_snapshot' => '20 Mbps',
            'monthly_price' => $package->monthly_price,
            'discount' => 0.00,
            'ppn' => 11.00,
            'total_monthly_bill' => $package->monthly_price * 1.11,
            'contract_type' => $contractType,
            'service_status' => 'menunggu_pemasangan',
            'billing_status' => 'pending',
        ]);

        $customer->installations()->create([
            'installation_status' => 'in_progress',
            'started_at' => now(),
            'start_time' => now()->toTimeString(),
            'scheduled_date' => now()->format('Y-m-d'),
            'scheduled_time' => '09:00',
            'technician_id' => $technician->id,
        ]);

        $task = Task::create([
            'task_number' => 'TASK-OWN-'.strtoupper($contractType).'-001',
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'task_type' => TaskType::PEMASANGAN->value,
            'title' => 'Pemasangan Ownership Test '.$contractType,
            'status' => TaskStatus::IN_PROGRESS->value,
            'started_at' => now(),
            'created_by' => $technician->id,
            'updated_by' => $technician->id,
        ]);
        $task->teamMembers()->create(['user_id' => $technician->id, 'role_in_task' => 'lead']);

        return [$customer, $technician, $task, $pusat, $pop];
    }

    /**
     * Custody SN di tangan $technician, lewat chain Receive → Transfer → Issue
     * (pola sama InstallationSerialDropdownAuthorityTest).
     */
    private function issueSerialToTechnician(Pop $pusat, Pop $cabang, User $technician, string $serialNumber): InventorySerial
    {
        $catAktif = ItemCategory::where('equipment_class', 'aktif')->firstOrFail();
        $ont = Item::create([
            'code' => 'ONT-OWN-'.$serialNumber, 'name' => 'ONT Ownership Test', 'item_category_id' => $catAktif->id,
            'unit' => 'unit', 'tracking_type' => 'serialized', 'ownership_mode' => OwnershipMode::INSTALLABLE->value,
        ]);

        $admin = User::factory()->create();
        [$serial] = app(InventoryReceiveService::class)->receiveSerialized($pusat, $ont, [$serialNumber], 250000, $admin);
        $transfer = app(InventoryTransferService::class)->createTransfer($pusat, $cabang, [['item_id' => $ont->id, 'serial_numbers' => [$serialNumber]]], $admin);
        app(InventoryTransferService::class)->receiveTransfer($transfer, [$serialNumber], [], $admin);
        app(InventoryIssueService::class)->issue($cabang, $technician, [['item_id' => $ont->id, 'serial_numbers' => [$serialNumber]]], $admin);

        return $serial->refresh();
    }

    /**
     * Item PASIF (tracking quantity, bukan SERIALIZED) buat baris Material
     * Terpakai — syarat buka Fase 6, lihat komentar di `basePemasanganPayload()`.
     */
    private function passiveMaterialItemId(User $technician, Pop $cabang): int
    {
        $category = ItemCategory::firstOrCreate(
            ['code' => 'kabel_dropcore'],
            ['name' => 'Kabel Dropcore', 'default_unit' => 'meter', 'equipment_class' => 'pasif']
        );

        $item = Item::firstOrCreate(
            ['code' => 'KABEL-OWN-TEST'],
            ['name' => 'Kabel Dropcore Ownership Test', 'unit' => 'meter', 'item_category_id' => $category->id, 'tracking_type' => 'quantity']
        );

        // Custody langsung lewat model, bukan chain Receive→Transfer→Issue —
        // test ini fokus ke ownership modem, bukan jalur Gudang barang pasif.
        // reconcileMaterialsAgainstCustody() (storeSpeedtest()) menegakkan
        // custody SUNGGUHAN, jadi baris ini wajib ada atau speedtest ditolak
        // "Sisa custody tim ... tidak cukup".
        TechnicianCustody::create([
            'technician_id' => $technician->id,
            'issued_from_pop_id' => $cabang->id,
            'item_id' => $item->id,
            'qty_remaining' => 10,
            'unit_price_snapshot' => 5000,
            'status' => CustodyStatus::ISSUED,
            'issued_at' => now(),
        ]);

        return $item->id;
    }

    private function basePemasanganPayload(User $technician, Pop $cabang): array
    {
        return [
            'device_type' => 'ont',
            'connection_mode' => 'pppoe',
            'wifi_ssid' => 'WHUSNET_OWN_TEST',
            'wifi_password' => 'password123',
            'odp_number' => 'ODP-01',
            'odp_port' => '1',
            'installation_photo' => UploadedFile::fake()->image('installation.jpg'),
            'contract_photo' => UploadedFile::fake()->image('contract.jpg'),
            'signature_photo' => UploadedFile::fake()->image('signature.jpg'),
            // Material Terpakai (minimal 1 baris, jumlah > 0) — syarat buka
            // Fase 6 (lihat gerbang $pemasanganComplete di report() dan
            // abort_unless di storeSpeedtest()). Custody SUNGGUHAN disiapkan
            // di `passiveMaterialItemId()` — reconcileMaterialsAgainstCustody()
            // menolak submit kalau custody-nya gak cukup.
            'materials' => [
                ['item_id' => $this->passiveMaterialItemId($technician, $cabang), 'item_name' => 'Kabel Dropcore', 'item_type' => 'kabel_dropcore', 'qty' => 2, 'unit' => 'meter'],
            ],
        ];
    }

    private function baseSpeedtestPayload(): array
    {
        return [
            'test_upload' => 10,
            'test_download' => 20,
            'speedtest_photo' => UploadedFile::fake()->image('speedtest.jpg'),
        ];
    }

    #[Test]
    public function contract_type_sewa_flow_installasi_tidak_berubah(): void
    {
        Storage::fake('public');
        [$customer, $technician, , $pusat, $cabang] = $this->setupInstallingCustomer('sewa');
        $serial = $this->issueSerialToTechnician($pusat, $cabang, $technician, 'SN-OWN-SEWA-001');

        $pemasanganResponse = $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'selected_inventory_serial_id' => $serial->id,
        ]);
        $pemasanganResponse->assertSessionHasNoErrors();

        $installation = $customer->installations()->latest()->first();
        $this->assertNull($installation->modem_acquisition_choice);

        $speedtestResponse = $this->actingAs($technician)->post(route('customers.installation.speedtest', $customer->id), $this->baseSpeedtestPayload());
        $speedtestResponse->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertEquals('verification_admin', $customer->status);

        $serial->refresh();
        $this->assertEquals(SerialStatus::INSTALLED, $serial->status);
        $this->assertEquals(DeviceOwnership::COMPANY, $serial->ownership, 'contract_type sewa wajib byte-identik: ownership tetap COMPANY.');

        $this->assertSame(0, InventorySerialSale::count(), 'contract_type sewa tidak pernah membuat InventorySerialSale.');

        $device = $customer->customerDevice()->first();
        $this->assertEquals(DeviceAcquisitionSource::SEWA, $device->acquisition_source);

        $this->withoutVite();
        $this->actingAs($this->loginAsAdmin())
            ->get(route('customers.verification.admin', $customer))
            ->assertOk()
            ->assertSeeInOrder(['Jenis Kontrak', 'Sewa', 'Modem', 'Sewa Gudang'])
            ->assertDontSee('name="modem_sale_amount"', false)
            ->assertDontSee('id="kwitansi_modem"', false);

        // Invoice AWAL tidak ada baris Jual Modem (amount 0 di-skip builder).
        $this->finalVerifyAsAdmin($customer);
        $invoice = Invoice::where('customer_id', $customer->id)->firstOrFail();
        $this->assertFalse(
            $invoice->items()->whereHas('subcategory', fn ($q) => $q->where('code', 'jual_modem'))->exists(),
            'Invoice AWAL contract_type sewa tidak boleh punya baris Jual Modem.'
        );
    }

    #[Test]
    public function contract_type_beli_wajib_pilih_modem_acquisition_choice(): void
    {
        Storage::fake('public');
        [$customer, $technician, , $pusat, $cabang] = $this->setupInstallingCustomer('beli');
        $serial = $this->issueSerialToTechnician($pusat, $cabang, $technician, 'SN-OWN-BELI-WAJIB-001');

        $response = $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'selected_inventory_serial_id' => $serial->id,
        ]);

        $response->assertSessionHasErrors('modem_acquisition_choice');

        $installation = $customer->installations()->latest()->first();
        $this->assertNotEquals('completed', $installation->installation_status);
    }

    #[Test]
    public function contract_type_beli_beli_sendiri_tidak_panggil_installserial(): void
    {
        Storage::fake('public');
        [$customer, $technician, , , $cabang] = $this->setupInstallingCustomer('beli');

        $pemasanganResponse = $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'modem_acquisition_choice' => 'beli_sendiri',
            'manual_device_brand' => 'TP-Link',
            'manual_device_model' => 'Archer C6',
            'manual_device_serial_number' => 'MANUAL-OWN-SN-001',
        ]);
        $pemasanganResponse->assertSessionHasNoErrors();

        $installation = $customer->installations()->latest()->first();
        $this->assertNull($installation->selected_inventory_serial_id, 'beli_sendiri tidak wajib SN sama sekali.');

        $speedtestResponse = $this->actingAs($technician)->post(route('customers.installation.speedtest', $customer->id), $this->baseSpeedtestPayload());
        $speedtestResponse->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertEquals('verification_admin', $customer->status);

        $device = $customer->customerDevice()->first();
        $this->assertNotNull($device);
        $this->assertSame('TP-Link', $device->brand);
        $this->assertSame('Archer C6', $device->model);
        $this->assertSame('MANUAL-OWN-SN-001', $device->serial_number);
        $this->assertEquals(DeviceAcquisitionSource::BELI_SENDIRI, $device->acquisition_source);

        // Beli Sendiri TIDAK PERNAH lewat gudang — tidak ada InventorySerial
        // yang terinstall sama sekali.
        $this->assertSame(0, InventorySerial::where('status', SerialStatus::INSTALLED->value)->count());
        $this->assertSame(0, InventorySerialSale::count());
    }

    #[Test]
    public function contract_type_beli_beli_dari_gudang_installserial_ownership_customer_dan_invoice_dapat_baris_jual_modem(): void
    {
        Storage::fake('public');
        [$customer, $technician, , $pusat, $cabang] = $this->setupInstallingCustomer('beli');
        $serial = $this->issueSerialToTechnician($pusat, $cabang, $technician, 'SN-OWN-BELI-GUDANG-001');

        $pemasanganResponse = $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'selected_inventory_serial_id' => $serial->id,
            'modem_acquisition_choice' => 'beli_gudang',
            'modem_sale_price' => 150000,
        ]);
        $pemasanganResponse->assertSessionHasNoErrors();

        $speedtestResponse = $this->actingAs($technician)->post(route('customers.installation.speedtest', $customer->id), $this->baseSpeedtestPayload());
        $speedtestResponse->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertEquals('verification_admin', $customer->status);

        $serial->refresh();
        $this->assertEquals(SerialStatus::INSTALLED, $serial->status);
        $this->assertEquals(DeviceOwnership::CUSTOMER, $serial->ownership);
        $this->assertEquals($customer->id, $serial->customer_id);

        $sale = InventorySerialSale::where('inventory_serial_id', $serial->id)->firstOrFail();
        $this->assertEquals($customer->id, $sale->customer_id);
        $this->assertEquals(150000.00, (float) $sale->price);

        $device = $customer->customerDevice()->first();
        $this->assertEquals(DeviceAcquisitionSource::BELI_GUDANG, $device->acquisition_source);

        // Laporan user 2026-11-14: halaman Verifikasi Admin dulu tidak
        // menyebut kontrak Beli/Sewa maupun harga modem — admin gak tahu
        // modemnya dijual sebelum menyetujui. Harga wajib tampil di Ringkasan
        // Layanan & kwitansi pratinjau (JS ikut menjumlahkannya).
        $this->withoutVite();
        $this->actingAs($this->loginAsAdmin())
            ->get(route('customers.verification.admin', $customer))
            ->assertOk()
            ->assertSeeInOrder(['Jenis Kontrak', 'Beli Putus', 'Modem', 'Beli dari Gudang', 'Rp 150.000'])
            ->assertSee('SN-OWN-BELI-GUDANG-001')
            ->assertSee('name="modem_sale_amount"', false)
            ->assertSee('value="150.000"', false)
            ->assertSee('id="kwitansi_modem"', false);

        // finalVerify() (CS) menerbitkan Invoice AWAL — modem_sale_price
        // dibaca dari draft pointer CustomerInstallation, bukan dari request
        // finalVerify (form itu tidak pernah mengirim field ini).
        $this->finalVerifyAsAdmin($customer);

        $invoice = Invoice::where('customer_id', $customer->id)->firstOrFail();
        $jualModemItem = $invoice->items()->whereHas('subcategory', fn ($q) => $q->where('code', 'jual_modem'))->first();
        $this->assertNotNull($jualModemItem, 'Invoice AWAL wajib punya baris Jual Modem.');
        $this->assertEquals(150000.00, (float) $jualModemItem->amount);
        // Rancangan 2026-10-31 §3 — baris Jual Modem wajib punya keterangan
        // SN, bukan cuma nominal polos.
        $this->assertStringContainsString('SN-OWN-BELI-GUDANG-001', $jualModemItem->description);
        // §5 — penaut pasti ke inventory_serial_sales, dipakai laporan
        // rekonsiliasi "SN terjual belum ditagih".
        $this->assertEquals($sale->id, $jualModemItem->inventory_serial_sale_id);

        // Laporan user 2026-11-14: Detail Tagihan & Detail Pembayaran dulu
        // cuma menampilkan total — baris Pembelian Modem cuma ada di versi
        // cetak. Urutan memastikan barisnya ada di tab Rincian LAYAR.
        $admin = $this->loginAsAdmin();
        $this->withoutVite();
        $this->actingAs($admin)->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSeeInOrder(['Rincian Komponen Invoice', 'SN-OWN-BELI-GUDANG-001', 'Subtotal', 'TOTAL TAGIHAN']);

        $payment = Payment::create([
            'payment_number' => 'PAY-'.$invoice->invoice_number,
            'invoice_id' => $invoice->id,
            'customer_id' => $customer->id,
            'pop_id' => $invoice->pop_id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'amount' => 50000,
            'received_by' => $admin->id,
            'payment_status' => 'valid',
        ]);
        $this->actingAs($admin)->get(route('payments.show', $payment))
            ->assertOk()
            ->assertSeeInOrder(['Rincian Tagihan', 'SN-OWN-BELI-GUDANG-001', 'Rp 150.000']);
    }

    /**
     * Kategori Bisnis — BD-routing (`Customer::needsBusdevInstallationFeeVerification()`)
     * ditentukan dari `internet_packages.category`/`package_categories`,
     * INDEPENDEN dari `contract_type`. Nothing di storePemasangan()/
     * storeSpeedtest() membedakan kategori paket, jadi pelanggan Bisnis bisa
     * juga pilih 'beli_gudang' — Invoice AWAL-nya cuma terbit lewat jalur BD
     * (`BusinessDevelopmentVerificationController::verify()`), bukan
     * `finalVerify()` langsung. `CustomerAcquisitionFeatureSeeder` (lihat
     * setUp()) memetakan kategori apa pun bernama "...Bisnis..." ke role
     * Business Development — nama ini HARUS match persis kategori yang sudah
     * disiapkan migration (`PackageCategory::firstOrCreate()` di bawah
     * nemu baris yang sudah ada, bukan bikin baru tanpa role).
     */
    #[Test]
    public function contract_type_beli_beli_dari_gudang_kategori_bisnis_invoice_dapat_baris_jual_modem_lewat_bd(): void
    {
        Storage::fake('public');

        PackageCategory::firstOrCreate(['name' => 'Paket Bisnis Broadband']);
        $bisnisPackage = InternetPackage::create([
            'package_code' => 'PKG-OWN-BISNIS-001',
            'name' => 'Paket Bisnis Broadband 50 Mbps',
            'category' => 'Paket Bisnis Broadband',
            'package_group' => 'Paket Bisnis Broadband',
            'bandwidth_label' => '50 Mbps',
            'monthly_price' => 500000,
            'is_active' => true,
        ]);

        [$customer, $technician, , $pusat, $cabang] = $this->setupInstallingCustomer('beli', $bisnisPackage);
        $serial = $this->issueSerialToTechnician($pusat, $cabang, $technician, 'SN-OWN-BISNIS-001');

        $pemasanganResponse = $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'selected_inventory_serial_id' => $serial->id,
            'modem_acquisition_choice' => 'beli_gudang',
            'modem_sale_price' => 150000,
        ]);
        $pemasanganResponse->assertSessionHasNoErrors();

        $speedtestResponse = $this->actingAs($technician)->post(route('customers.installation.speedtest', $customer->id), $this->baseSpeedtestPayload());
        $speedtestResponse->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertEquals('verification_admin', $customer->status);

        // CS finalVerify() — kategori Bisnis TIDAK langsung ACTIVE, Invoice
        // AWAL ditunda ke pending_initial_invoice sampai BD verifikasi.
        $admin = $this->loginAsAdmin();
        $finalVerifyResponse = $this->actingAs($admin)->post(route('customers.verification.final', $customer->id), [
            'issue_date' => now()->format('Y-m-d'),
        ]);
        $finalVerifyResponse->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertEquals(WorkflowTransition::WAITING_BUSINESS_DEVELOPMENT_VERIFICATION->value, $customer->status);
        $this->assertDatabaseMissing('invoices', ['customer_id' => $customer->id, 'invoice_type' => 'awal']);
        $this->assertEqualsWithDelta(150000.00, (float) $customer->pending_initial_invoice['billing']['modem_sale_amount'], 0.01);

        // Rancangan 2026-10-31 §4 — antrean & halaman BD menampilkan modem
        // yang sudah terjual, biar BD tahu invoice yang akan terbit bukan
        // cuma Biaya Instalasi.
        $this->actingAs($admin)->get(route('business-development-verifications.index'))
            ->assertOk()->assertSee('Modem terjual');
        $this->actingAs($admin)->get(route('business-development-verifications.show', $customer))
            ->assertOk()->assertSee('Modem terjual')->assertSee('SN-OWN-BISNIS-001');

        // BD verify() — menerbitkan SATU invoice AWAL yang menyatukan biaya
        // CS + BD. modem_sale_amount harus ikut nyampe ke invoice_items di
        // sini juga, bukan cuma di jalur finalVerify() langsung.
        $bdResponse = $this->actingAs($admin)->put(route('business-development-verifications.verify', $customer), [
            'installation_fee' => 300000,
        ]);
        $bdResponse->assertSessionHasNoErrors();

        $invoice = Invoice::where('customer_id', $customer->id)->where('invoice_type', 'awal')->firstOrFail();
        $jualModemItem = $invoice->items()->whereHas('subcategory', fn ($q) => $q->where('code', 'jual_modem'))->first();
        $this->assertNotNull($jualModemItem, 'Invoice AWAL kategori Bisnis wajib tetap punya baris Jual Modem lewat jalur BD.');
        $this->assertEquals(150000.00, (float) $jualModemItem->amount);
        // Rancangan 2026-10-31 §3 — keterangan ikut nyampe lewat snapshot
        // pending_initial_invoice sampai jalur BD, bukan cuma nominal.
        $this->assertStringContainsString('SN-OWN-BISNIS-001', $jualModemItem->description);

        // Laporan user 2026-11-14: Detail Pelanggan menampilkan bahasa teknis
        // tagihan — kolom "Kolom di Sistem" (prorate_amount, …) di Rincian
        // Tagihan Awal dan snapshot pending_initial_invoice sebagai JSON
        // mentah di Riwayat Perubahan.
        $this->withoutVite();
        $customerPage = $this->actingAs($admin)->get(route('customers.show', $customer))->assertOk();
        $customerPage->assertSeeInOrder(['RINCIAN TAGIHAN AWAL', 'Pembelian modem', 'SN-OWN-BISNIS-001', 'TOTAL PEMBAYARAN REGISTRASI AWAL'])
            ->assertDontSee('Kolom di Sistem')
            ->assertSee('Rincian Tagihan Awal (Menunggu Verifikasi BD)')
            ->assertDontSee('&quot;billing&quot;', false)
            ->assertDontSee('"billing"', false);

        // Modem beneran kejual di sisi Gudang juga — regresi sisi Task 4
        // tidak berubah hanya karena kategori paketnya Bisnis.
        $serial->refresh();
        $this->assertEquals(DeviceOwnership::CUSTOMER, $serial->ownership);
        InventorySerialSale::where('inventory_serial_id', $serial->id)->firstOrFail();
    }

    /**
     * Combobox SN cuma disembunyikan x-show saat 'Beli Sendiri' dipilih —
     * nilai lama tetap ter-POST. Kalau lolos, SN ke-install sebagai Sewa
     * SEKALIGUS customer_devices ditimpa BELI_SENDIRI (dua flag bertentangan).
     */
    #[Test]
    public function beli_sendiri_dengan_sn_sisa_draft_ditolak(): void
    {
        Storage::fake('public');
        [$customer, $technician, , $pusat, $cabang] = $this->setupInstallingCustomer('beli');
        $serial = $this->issueSerialToTechnician($pusat, $cabang, $technician, 'SN-OWN-STALE-001');

        $response = $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'modem_acquisition_choice' => 'beli_sendiri',
            'manual_device_brand' => 'TP-Link',
            'manual_device_model' => 'Archer C6',
            'manual_device_serial_number' => 'MANUAL-STALE-001',
            'selected_inventory_serial_id' => $serial->id,
        ]);

        $response->assertSessionHasErrors('selected_inventory_serial_id');
        $this->assertNull($customer->installations()->latest()->first()->modem_acquisition_choice);
    }

    #[Test]
    public function draft_beli_gudang_lalu_pindah_beli_sendiri_mengosongkan_pointer_sn_dan_sn_tidak_terinstall(): void
    {
        Storage::fake('public');
        [$customer, $technician, , $pusat, $cabang] = $this->setupInstallingCustomer('beli');
        $serial = $this->issueSerialToTechnician($pusat, $cabang, $technician, 'SN-OWN-SWITCH-001');

        $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'selected_inventory_serial_id' => $serial->id,
            'modem_acquisition_choice' => 'beli_gudang',
            'modem_sale_price' => 150000,
        ])->assertSessionHasNoErrors();

        $this->assertSame($serial->id, $customer->installations()->latest()->first()->selected_inventory_serial_id);

        $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'modem_acquisition_choice' => 'beli_sendiri',
            'manual_device_brand' => 'TP-Link',
            'manual_device_model' => 'Archer C6',
            'manual_device_serial_number' => 'MANUAL-SWITCH-001',
        ])->assertSessionHasNoErrors();

        $installation = $customer->installations()->latest()->first();
        $this->assertNull($installation->selected_inventory_serial_id, 'Draft SN lama wajib dikosongkan begitu pindah ke Beli Sendiri.');

        $this->actingAs($technician)->post(route('customers.installation.speedtest', $customer->id), $this->baseSpeedtestPayload())
            ->assertSessionHasNoErrors();

        $serial->refresh();
        $this->assertEquals(SerialStatus::ISSUED, $serial->status, 'SN draft lama tidak boleh ikut ter-install.');
        $this->assertSame(0, InventorySerialSale::count());
        $this->assertEquals(DeviceAcquisitionSource::BELI_SENDIRI, $customer->customerDevice()->first()->acquisition_source);
    }

    /**
     * Teknisi mengetik `200.000` (format Indonesia). Tanpa normalisasi server
     * nilai itu lolos `numeric` sebagai 200 rupiah.
     */
    #[Test]
    public function harga_jual_modem_format_indonesia_disimpan_sebagai_ribuan(): void
    {
        Storage::fake('public');
        [$customer, $technician, , $pusat, $cabang] = $this->setupInstallingCustomer('beli');
        $serial = $this->issueSerialToTechnician($pusat, $cabang, $technician, 'SN-OWN-RUPIAH-001');

        $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'selected_inventory_serial_id' => $serial->id,
            'modem_acquisition_choice' => 'beli_gudang',
            'modem_sale_price' => '200.000',
        ])->assertSessionHasNoErrors();

        $this->assertEquals(200000.00, (float) $customer->installations()->latest()->first()->modem_sale_price);
    }

    #[Test]
    public function beli_gudang_tanpa_sn_ditolak(): void
    {
        Storage::fake('public');
        [$customer, $technician, , $pusat, $cabang] = $this->setupInstallingCustomer('beli');
        $this->issueSerialToTechnician($pusat, $cabang, $technician, 'SN-OWN-NOSN-001');

        $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'modem_acquisition_choice' => 'beli_gudang',
            'modem_sale_price' => 150000,
        ])->assertSessionHasErrors('selected_inventory_serial_id');
    }

    /**
     * Pelanggan kontrak Sewa tidak pernah dirender radio-nya — POST rakitan
     * 'beli_gudang' tidak boleh bikin SN-nya terjual.
     */
    #[Test]
    public function contract_type_sewa_kirim_modem_acquisition_choice_rakitan_ditolak(): void
    {
        Storage::fake('public');
        [$customer, $technician, , $pusat, $cabang] = $this->setupInstallingCustomer('sewa');
        $serial = $this->issueSerialToTechnician($pusat, $cabang, $technician, 'SN-OWN-CRAFT-001');

        $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'selected_inventory_serial_id' => $serial->id,
            'modem_acquisition_choice' => 'beli_gudang',
            'modem_sale_price' => 150000,
        ])->assertSessionHasErrors('modem_acquisition_choice');

        $installation = $customer->installations()->latest()->first();
        $this->assertNull($installation->modem_acquisition_choice);
        $this->assertNull($installation->selected_inventory_serial_id);
    }

    /**
     * Permintaan user 2026-11-14: harga "Pembelian modem" di Verifikasi
     * Admin berupa input yang bisa dikoreksi admin. Nilai koreksi yang
     * ditagih, dan ledger penjualan SN + draft instalasi ikut disamakan
     * supaya laporan gudang tidak menyimpan harga lama.
     */
    #[Test]
    public function admin_bisa_mengoreksi_harga_modem_beli_dari_gudang_saat_verifikasi(): void
    {
        Storage::fake('public');
        [$customer, $technician, , $pusat, $cabang] = $this->setupInstallingCustomer('beli');
        $serial = $this->issueSerialToTechnician($pusat, $cabang, $technician, 'SN-OWN-KOREKSI-001');

        $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'selected_inventory_serial_id' => $serial->id,
            'modem_acquisition_choice' => 'beli_gudang',
            'modem_sale_price' => 150000,
        ])->assertSessionHasNoErrors();
        $this->actingAs($technician)->post(route('customers.installation.speedtest', $customer->id), $this->baseSpeedtestPayload())
            ->assertSessionHasNoErrors();

        $this->actingAs($this->loginAsAdmin())->post(route('customers.verification.final', $customer->id), [
            'issue_date' => now()->format('Y-m-d'),
            'modem_sale_amount' => '175.000',
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::where('customer_id', $customer->id)->firstOrFail();
        $jualModemItem = $invoice->items()->whereHas('subcategory', fn ($q) => $q->where('code', 'jual_modem'))->firstOrFail();
        $this->assertEquals(175000.00, (float) $jualModemItem->amount);
        $this->assertEquals(175000.00, (float) InventorySerialSale::where('inventory_serial_id', $serial->id)->sole()->price);
        $this->assertEquals(175000.00, (float) $customer->installations()->latest()->first()->modem_sale_price);
    }

    #[Test]
    public function harga_modem_dari_form_verifikasi_diabaikan_untuk_pelanggan_sewa(): void
    {
        Storage::fake('public');
        [$customer, $technician, , $pusat, $cabang] = $this->setupInstallingCustomer('sewa');
        $serial = $this->issueSerialToTechnician($pusat, $cabang, $technician, 'SN-OWN-SEWA-RAKIT-001');

        $this->actingAs($technician)->post(route('customers.installation.pemasangan', $customer->id), $this->basePemasanganPayload($technician, $cabang) + [
            'selected_inventory_serial_id' => $serial->id,
        ])->assertSessionHasNoErrors();
        $this->actingAs($technician)->post(route('customers.installation.speedtest', $customer->id), $this->baseSpeedtestPayload())
            ->assertSessionHasNoErrors();

        $this->actingAs($this->loginAsAdmin())->post(route('customers.verification.final', $customer->id), [
            'issue_date' => now()->format('Y-m-d'),
            'modem_sale_amount' => '500.000',
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::where('customer_id', $customer->id)->firstOrFail();
        $this->assertFalse($invoice->items()->whereHas('subcategory', fn ($q) => $q->where('code', 'jual_modem'))->exists());
        $this->assertSame(0, InventorySerialSale::count());
    }

    private function finalVerifyAsAdmin(Customer $customer): void
    {
        $admin = $this->loginAsAdmin();

        $response = $this->actingAs($admin)->post(route('customers.verification.final', $customer->id), [
            'issue_date' => now()->format('Y-m-d'),
        ]);

        $response->assertSessionHasNoErrors();
    }
}
