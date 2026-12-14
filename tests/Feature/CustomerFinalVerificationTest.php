<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerService;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\Village;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\InternetPackageSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PonorogoRegionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SubscriptionStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerFinalVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(SubscriptionStatusSeeder::class);
        $this->seed(InternetPackageSeeder::class);
        $this->seed(PonorogoRegionSeeder::class);
    }

    protected function createCompleteCustomer(Pop $pop, InternetPackage $package): Customer
    {
        $city = City::query()->where('name', 'Ponorogo')->firstOrFail();
        $district = District::query()->where('city_id', $city->id)->firstOrFail();
        $village = Village::query()->where('district_id', $district->id)->firstOrFail();

        $customer = Customer::create([
            'customer_code' => 'D00C000001',
            'full_name' => 'Budi Santoso',
            'gender' => 'Laki-laki',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-01',
            'status' => 'installed',
            'pop_id' => $pop->id,
            'city_id' => $city->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'internet_package_id' => $package->id,
            'address' => 'Jl. Raya Ponorogo No. 12',
        ]);

        CustomerAddress::create([
            'customer_id' => $customer->id,
            'full_address' => 'Jl. Raya Ponorogo No. 12',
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
            'activation_date' => '2026-06-01',
            'due_date' => '2026-07-01',
            'service_status' => 'menunggu_pemasangan',
            'billing_status' => 'pending',
        ]);

        return $customer;
    }

    public function test_unauthorized_user_cannot_final_verify(): void
    {
        $csRole = Role::query()->where('name', 'Teknisi')->firstOrFail();
        $user = User::factory()->create([
            'role_id' => $csRole->id,
            'status' => 'active',
        ]);

        $pop = Pop::create([
            'code' => 'POP-TEST',
            'pop_code' => 'TST',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Test',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $package = InternetPackage::query()->firstOrFail();
        $customer = $this->createCompleteCustomer($pop, $package);

        $this->actingAs($user);

        $response = $this->from('/verifications/queue')->post(route('customers.verification.final', $customer->id), [
            'billing_period' => '2026-06',
            'issue_date' => '2026-06-01',
            'due_date' => '2026-06-08',
            'subtotal' => 150000,
            'discount' => 0,
            'ppn' => 16500,
            'prorate_amount' => 0,
            'total_amount' => 166500,
        ]);

        $response->assertStatus(403);

        $customer->refresh();
        $this->assertEquals('installed', $customer->status);
    }

    public function test_can_final_verify_and_generate_invoice(): void
    {
        $user = $this->loginAsAdmin();

        $pop = Pop::create([
            'code' => 'POP-TEST',
            'pop_code' => 'TST',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Test',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $package = InternetPackage::query()->firstOrFail();
        $customer = $this->createCompleteCustomer($pop, $package);

        $response = $this->from('/verifications/queue')->post(route('customers.verification.final', $customer->id), [
            'billing_period' => '2026-06',
            'issue_date' => '2026-06-01',
            'due_date' => '2026-06-08',
            'subtotal' => 150000,
            'discount' => 0,
            'ppn' => 16500,
            'prorate_amount' => 0,
            'total_amount' => 166500,
        ]);

        $response->assertRedirect('/verifications/queue');
        $response->assertSessionHas('success');

        $customer->refresh();

        // Customer assertions
        $this->assertEquals('active', $customer->status);
        $this->assertNotNull($customer->cid);

        // Service assertions
        $service = $customer->customerService;
        $this->assertEquals('aktif', $service->service_status);

        // Invoice assertions
        $invoice = Invoice::where('customer_id', $customer->id)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals('2026-06', $invoice->billing_period);
        // Nominal dihitung server (InitialInvoiceService), bukan diambil dari
        // total_amount kiriman form. Aktivasi 1 Juni: hari aktivasi digratiskan,
        // jadi 30 - 1 = 29 dari 30 hari, lalu PPN 11%.
        $expectedSubtotal = round((float) $customer->customerService->monthly_price * 29 / 30);
        $this->assertEquals($expectedSubtotal, (float) $invoice->subtotal);
        $this->assertEquals(round($expectedSubtotal * 1.11, 2), (float) $invoice->total_amount);
        $this->assertEquals('belum_dibayar', $invoice->invoice_status->value);
    }

    /**
     * Paket Bisnis custom bulanan Rp 0 (ditagih di luar sistem, 2026-12-04):
     * kalau Invoice AWAL tetap diterbitkan apa adanya, nominalnya 0 dan
     * statusnya `belum_dibayar` SELAMANYA — tidak ada mekanisme auto-lunas
     * buat nominal 0, dan PaymentObserver menolak pembayaran <=0, jadi tidak
     * akan pernah ada yang menutupnya. Pelanggan tetap harus aktif, cuma
     * invoice-nya yang tidak boleh terbit.
     */
    public function test_final_verify_tidak_menerbitkan_invoice_kalau_total_tagihan_awal_nol(): void
    {
        $this->loginAsAdmin();

        $pop = Pop::create([
            'code' => 'POP-TEST',
            'pop_code' => 'TST',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Test',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $package = InternetPackage::create([
            'package_code' => 'NetBisnis0',
            'name' => 'Bisnis Custom Gratis',
            'category' => 'Home',
            'package_group' => 'Basic',
            'bandwidth_label' => '100 Mbps',
            'download_speed_mbps' => 100,
            'upload_speed_mbps' => 100,
            'monthly_price' => 0,
        ]);
        $customer = $this->createCompleteCustomer($pop, $package);

        $response = $this->from('/verifications/queue')->post(route('customers.verification.final', $customer->id), [
            'issue_date' => '2026-06-01',
        ]);

        $response->assertRedirect('/verifications/queue');
        $response->assertSessionHas('success');

        $customer->refresh();
        $this->assertEquals('active', $customer->status);
        $this->assertEquals('aktif', $customer->customerService->service_status);

        // Invoice AWAL-nya SAMA SEKALI tidak dibuat — bukan dibuat dengan
        // total_amount 0.
        $this->assertNull(Invoice::where('customer_id', $customer->id)->first());
    }
}
