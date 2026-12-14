<?php

namespace Tests\Feature;

use App\Models\CableOverageRate;
use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerInstallation;
use App\Models\CustomerService;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\PackageCategory;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\Village;
use App\Services\CableOverageService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\BusinessDevelopmentVerificationFeatureSeeder;
use Database\Seeders\CableOverageFeatureSeeder;
use Database\Seeders\CustomerAcquisitionFeatureSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PonorogoRegionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SubscriptionStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Over kabel saat aktivasi (ADHOC-334, docs/plan/billing/rancangan-over-kabel-aktivasi.md).
 *
 * Gejala yang dijaga: dulu admin verifikasi menghitung over kabel sendiri di
 * luar sistem (patokan yang tampil cuma estimasi survey) dan tagihan tidak
 * menyimpan dasar hitungannya. Sekarang: meter potong roll − jatah gratis
 * (pengaturan UI), dibulatkan ke atas × tarif per meter → prefill Kabel
 * Tambahan, tetap bisa diubah admin, dasar hitungan tercatat di baris tagihan.
 */
class OverKabelAktivasiOtomatisTest extends TestCase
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
        $this->seed(CableOverageFeatureSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(SubscriptionStatusSeeder::class);
        $this->seed(PonorogoRegionSeeder::class);
    }

    private function setRate(float $freeMeters, float $pricePerMeter): CableOverageRate
    {
        return CableOverageRate::create(['free_meters' => $freeMeters, 'price_per_meter' => $pricePerMeter]);
    }

    private function createCustomer(string $categoryName, ?float $rollMetersUsed): Customer
    {
        $pop = Pop::create([
            'code' => 'POP-TEST-'.uniqid(),
            'pop_code' => 'TST'.random_int(1000, 9999),
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Test',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $category = PackageCategory::firstOrCreate(['name' => $categoryName]);
        $package = InternetPackage::create([
            'package_code' => 'PKG-'.uniqid(),
            'name' => $categoryName.' 30 Mbps',
            'category' => $category->name,
            'package_group' => $category->name,
            'bandwidth_label' => '30 Mbps',
            'monthly_price' => 300000,
            'installation_fee' => 0,
            'is_active' => true,
        ]);

        $city = City::query()->where('name', 'Ponorogo')->firstOrFail();
        $district = District::query()->where('city_id', $city->id)->firstOrFail();
        $village = Village::query()->where('district_id', $district->id)->firstOrFail();

        $customer = Customer::create([
            'customer_code' => 'D00C'.random_int(100000, 999999),
            'full_name' => 'Pelanggan Over Kabel',
            'gender' => 'Laki-laki',
            'primary_phone' => '081234500334',
            'registration_date' => '2026-06-01',
            'status' => 'installed',
            'pop_id' => $pop->id,
            'city_id' => $city->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'internet_package_id' => $package->id,
            'address' => 'Jl. Raya Ponorogo No. 34',
        ]);

        CustomerAddress::create([
            'customer_id' => $customer->id,
            'full_address' => 'Jl. Raya Ponorogo No. 34',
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
            'monthly_price' => 300000,
            'discount' => 0.00,
            'ppn' => 0,
            'total_monthly_bill' => 300000,
            'activation_date' => '2026-06-01',
            'due_date' => '2026-07-01',
            'service_status' => 'menunggu_pemasangan',
            'billing_status' => 'pending',
        ]);

        CustomerInstallation::create([
            'customer_id' => $customer->id,
            'installation_status' => 'completed',
            'roll_meters_used' => $rollMetersUsed,
        ]);

        return $customer;
    }

    /**
     * @return array<string, array{float, float, int}>
     */
    public static function meterCases(): array
    {
        return [
            'di bawah jatah' => [120.0, 150.0, 0],
            'tepat jatah' => [150.0, 150.0, 0],
            'lebih bulat' => [185.0, 150.0, 35],
            'lebih desimal dibulatkan ke atas' => [185.5, 150.0, 36],
            'lebih sedikit tetap 1 meter' => [150.01, 150.0, 1],
        ];
    }

    #[Test]
    #[DataProvider('meterCases')]
    public function over_meter_dibulatkan_ke_atas_dari_jatah_gratis(float $used, float $free, int $expectedOver): void
    {
        $rate = $this->setRate($free, 2000);
        $installation = new CustomerInstallation(['roll_meters_used' => $used]);

        $result = app(CableOverageService::class)->forInstallation($installation, $rate);

        $this->assertTrue($result['configured']);
        $this->assertSame($expectedOver, $result['over_meters']);
        $this->assertEquals($expectedOver * 2000, $result['amount']);
    }

    #[Test]
    public function tanpa_pengaturan_atau_tanpa_meter_roll_nominal_otomatis_nol(): void
    {
        $service = app(CableOverageService::class);

        $notConfigured = $service->forInstallation(new CustomerInstallation(['roll_meters_used' => 200]));
        $this->assertFalse($notConfigured['configured']);
        $this->assertEquals(0, $notConfigured['amount']);

        $this->setRate(150, 2000);
        $noMeters = $service->forInstallation(new CustomerInstallation(['roll_meters_used' => null]));
        $this->assertTrue($noMeters['configured']);
        $this->assertNull($noMeters['used_meters']);
        $this->assertEquals(0, $noMeters['amount']);
    }

    #[Test]
    public function halaman_verifikasi_menampilkan_meter_over_dan_prefill_nominal(): void
    {
        $this->loginAsAdmin();
        $this->setRate(150, 2000);
        $customer = $this->createCustomer('Paket Home Broadband', 185.5);

        $response = $this->get(route('customers.verification.admin', $customer));

        $response->assertOk();
        $response->assertSee('36 m × Rp 2.000', false);
        $response->assertSee('185,5 m', false);
        $response->assertSee('data-auto-amount="72000"', false);
        $response->assertSee('value="72.000"', false);
    }

    #[Test]
    public function nominal_otomatis_masuk_tagihan_dengan_dasar_hitungan(): void
    {
        $this->loginAsAdmin();
        $this->setRate(150, 2000);
        $customer = $this->createCustomer('Paket Home Broadband', 185.5);

        $this->post(route('customers.verification.final', $customer), [
            'issue_date' => '2026-06-16',
            'extra_cable_fee' => '72.000',
        ])->assertSessionHas('success');

        $invoice = Invoice::where('customer_id', $customer->id)->firstOrFail();
        $this->assertEquals(72000, (float) $invoice->extra_cable_fee);

        $line = $invoice->items()->whereHas('subcategory', fn ($q) => $q->where('code', 'tambah_kabel'))->firstOrFail();
        $this->assertSame('Over kabel 36 m × Rp 2.000/m (terpakai 185,5 m, jatah 150 m)', $line->description);
        $this->assertEquals(72000, (float) $line->amount);
    }

    #[Test]
    public function nominal_diubah_admin_tetap_dipakai_dan_ditandai_disesuaikan(): void
    {
        $this->loginAsAdmin();
        $this->setRate(150, 2000);
        $customer = $this->createCustomer('Paket Home Broadband', 185.5);

        $this->post(route('customers.verification.final', $customer), [
            'issue_date' => '2026-06-16',
            'extra_cable_fee' => '50.000',
        ])->assertSessionHas('success');

        $invoice = Invoice::where('customer_id', $customer->id)->firstOrFail();
        $this->assertEquals(50000, (float) $invoice->extra_cable_fee);

        $line = $invoice->items()->whereHas('subcategory', fn ($q) => $q->where('code', 'tambah_kabel'))->firstOrFail();
        $this->assertSame('Over kabel 36 m (terpakai 185,5 m, jatah 150 m) — nominal disesuaikan admin', $line->description);
    }

    #[Test]
    public function kabel_tambahan_manual_tanpa_over_pakai_deskripsi_bawaan(): void
    {
        $this->loginAsAdmin();
        $this->setRate(150, 2000);
        $customer = $this->createCustomer('Paket Home Broadband', 100);

        $this->post(route('customers.verification.final', $customer), [
            'issue_date' => '2026-06-16',
            'extra_cable_fee' => '25.000',
        ])->assertSessionHas('success');

        $line = Invoice::where('customer_id', $customer->id)->firstOrFail()
            ->items()->whereHas('subcategory', fn ($q) => $q->where('code', 'tambah_kabel'))->firstOrFail();
        $this->assertSame('Tambahan kabel saat pemasangan', $line->description);
    }

    #[Test]
    public function tarif_berubah_setelah_terbit_tidak_mengubah_tagihan_lama(): void
    {
        $this->loginAsAdmin();
        $this->setRate(150, 2000);
        $customer = $this->createCustomer('Paket Home Broadband', 185.5);

        $this->post(route('customers.verification.final', $customer), [
            'issue_date' => '2026-06-16',
            'extra_cable_fee' => '72.000',
        ])->assertSessionHas('success');

        $this->setRate(100, 5000);

        $invoice = Invoice::where('customer_id', $customer->id)->firstOrFail();
        $this->assertEquals(72000, (float) $invoice->extra_cable_fee);
        $this->assertStringContainsString('Rp 2.000/m', $invoice->items()->whereHas('subcategory', fn ($q) => $q->where('code', 'tambah_kabel'))->value('description'));
    }

    #[Test]
    public function halaman_bd_menampilkan_meter_over_dan_nominal_dari_snapshot_cs(): void
    {
        $bdRole = Role::where('code', 'business_development')->firstOrFail();
        $bdUser = User::factory()->create(['status' => 'active', 'role_id' => $bdRole->id]);
        $this->giveAllPopScope($bdUser);

        $this->loginAsAdmin();
        $this->setRate(150, 2000);
        $customer = $this->createCustomer('Paket Bisnis Broadband', 185.5);

        $this->post(route('customers.verification.final', $customer), [
            'issue_date' => '2026-06-16',
            'extra_cable_fee' => '72.000',
        ])->assertSessionHas('success');

        $pending = $customer->fresh()->pending_initial_invoice['billing'];
        $this->assertSame(36, $pending['cable_overage']['over_meters']);

        // Tarif diubah sesudah CS verifikasi: BD tetap melihat angka CS.
        $this->setRate(100, 5000);

        $this->actingAs($bdUser);
        $response = $this->get(route('business-development-verifications.show', $customer));
        $response->assertOk();
        $response->assertSee('data-testid="bd-cable-overage"', false);
        $response->assertSee('36 m', false);
        $response->assertSee('Rp 72.000', false);

        $this->put(route('business-development-verifications.verify', $customer), ['installation_fee' => 300000])
            ->assertRedirect(route('business-development-verifications.index'));

        $line = Invoice::where('customer_id', $customer->id)->firstOrFail()
            ->items()->whereHas('subcategory', fn ($q) => $q->where('code', 'tambah_kabel'))->firstOrFail();
        $this->assertSame('Over kabel 36 m × Rp 2.000/m (terpakai 185,5 m, jatah 150 m)', $line->description);
    }

    #[Test]
    public function pengaturan_disimpan_sebagai_riwayat_baru_dan_yang_terbaru_berlaku(): void
    {
        $this->loginAsAdmin();

        $this->post(route('master.over-kabel.store'), ['free_meters' => 150, 'price_per_meter' => '2.000'])
            ->assertRedirect(route('master.over-kabel.index'));
        $this->post(route('master.over-kabel.store'), ['free_meters' => 120, 'price_per_meter' => '2.500'])
            ->assertRedirect(route('master.over-kabel.index'));

        $this->assertSame(2, CableOverageRate::count());
        $current = CableOverageRate::current();
        $this->assertEquals(120, (float) $current->free_meters);
        $this->assertEquals(2500, (float) $current->price_per_meter);

        $this->get(route('master.over-kabel.index'))
            ->assertOk()
            ->assertSee('Rp 2.500', false)
            ->assertSee('Riwayat Perubahan');
    }

    #[Test]
    public function pengaturan_divalidasi_dan_dijaga_permission(): void
    {
        $this->loginAsAdmin();
        $this->post(route('master.over-kabel.store'), ['free_meters' => -1, 'price_per_meter' => ''])
            ->assertSessionHasErrors(['free_meters', 'price_per_meter']);
        $this->assertSame(0, CableOverageRate::count());

        $teknisi = User::factory()->create([
            'status' => 'active',
            'role_id' => Role::where('code', 'teknisi')->firstOrFail()->id,
        ]);
        $this->actingAs($teknisi);
        $this->get(route('master.over-kabel.index'))->assertForbidden();
        $this->post(route('master.over-kabel.store'), ['free_meters' => 150, 'price_per_meter' => '2.000'])->assertForbidden();
    }
}
