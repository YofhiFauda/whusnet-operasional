<?php

namespace Tests\Feature;

use App\Enums\BillingWaiverSource;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Pop;
use App\Services\BillingPeriodWaiverService;
use Database\Seeders\InternetPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ADHOC-87 §4.4/§6 — `GenerateMonthlyInvoicesCommand` tidak boleh menerbitkan
 * tagihan untuk periode yang sudah dibebaskan (Cuti Berlangganan), dan
 * mencabut pembebasan mengembalikan periode itu supaya digenerate lagi.
 */
class GenerateMonthlyInvoicesSkipsWaivedPeriodTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InternetPackageSeeder::class);

        $this->pop = Pop::create([
            'code' => 'POP-GEN',
            'pop_code' => 'GEN',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Generator Test',
            'type' => 'cabang',
            'status' => 'active',
        ]);
    }

    private function customerWithService(string $code): array
    {
        $customer = Customer::create([
            'customer_code' => $code,
            'full_name' => 'Pelanggan '.$code,
            'primary_phone' => '0811'.substr($code, -7),
            'registration_date' => now()->subYears(2),
            'pop_id' => $this->pop->id,
            'status' => 'active',
        ]);

        $service = CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => InternetPackage::first()->id,
            'service_status' => 'aktif',
            'billing_cycle' => 'monthly',
            'package_name_snapshot' => 'Paket Test',
            'monthly_price' => 150000,
            'total_monthly_bill' => 150000,
            'activation_date' => now()->subYears(2),
        ]);

        return [$customer, $service];
    }

    #[Test]
    public function periode_belum_terbit_yang_dicuti_tidak_ikut_digenerate_pelanggan_lain_tetap(): void
    {
        $actor = $this->loginAsAdmin();
        [$customerCuti] = $this->customerWithService('C-GEN-000001');
        [$customerNormal] = $this->customerWithService('C-GEN-000002');

        $targetPeriod = now()->addMonth()->format('Y-m');

        app(BillingPeriodWaiverService::class)->waive(
            $customerCuti,
            [$targetPeriod],
            'Cuti bulan depan',
            BillingWaiverSource::LEAVE,
            $actor,
        );

        $this->artisan('billing:generate-monthly-invoices', ['--period' => $targetPeriod])
            ->assertExitCode(0);

        $this->assertSame(0, Invoice::where('customer_id', $customerCuti->id)->where('billing_period', $targetPeriod)->count());
        $this->assertSame(1, Invoice::where('customer_id', $customerNormal->id)->where('billing_period', $targetPeriod)->count());
    }

    #[Test]
    public function periode_sudah_terbit_yang_dibebaskan_tidak_digenerate_ulang(): void
    {
        $actor = $this->loginAsAdmin();
        [$customer, $service] = $this->customerWithService('C-GEN-000003');
        $period = now()->format('Y-m');

        Invoice::create([
            'invoice_number' => 'INV-GEN-EXIST',
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $service->internet_package_id,
            'billing_period' => $period,
            'issue_date' => now()->startOfMonth()->toDateString(),
            'due_date' => now()->startOfMonth()->addDays(9)->toDateString(),
            'subtotal' => 150000,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => 150000,
            'paid_amount' => 0,
            'remaining_amount' => 150000,
            'invoice_status' => 'belum_dibayar',
        ]);

        app(BillingPeriodWaiverService::class)->waive($customer, [$period], 'Dibebaskan', BillingWaiverSource::LEAVE, $actor);

        $this->artisan('billing:generate-monthly-invoices', ['--period' => $period])
            ->assertExitCode(0);

        $this->assertSame(1, Invoice::where('customer_id', $customer->id)->where('billing_period', $period)->count());
        $this->assertSame('batal', Invoice::where('customer_id', $customer->id)->where('billing_period', $period)->first()->invoice_status->value);
    }

    #[Test]
    public function cabut_waiver_membuat_generator_menerbitkan_lagi(): void
    {
        $actor = $this->loginAsAdmin();
        [$customer] = $this->customerWithService('C-GEN-000004');
        $targetPeriod = now()->addMonth()->format('Y-m');

        $waiver = app(BillingPeriodWaiverService::class)->waive(
            $customer,
            [$targetPeriod],
            'Cuti dulu',
            BillingWaiverSource::LEAVE,
            $actor,
        )->first();

        $this->artisan('billing:generate-monthly-invoices', ['--period' => $targetPeriod])->assertExitCode(0);
        $this->assertSame(0, Invoice::where('customer_id', $customer->id)->where('billing_period', $targetPeriod)->count());

        app(BillingPeriodWaiverService::class)->revoke($waiver, $actor, 'Batal cuti, ternyata masih pakai');

        $this->artisan('billing:generate-monthly-invoices', ['--period' => $targetPeriod])->assertExitCode(0);
        $this->assertSame(1, Invoice::where('customer_id', $customer->id)->where('billing_period', $targetPeriod)->count());
    }

    #[Test]
    public function pop_id_membatasi_generate_ke_satu_pop_pop_lain_tidak_ikut(): void
    {
        $popLain = Pop::create([
            'code' => 'POP-GEN-2',
            'pop_code' => 'GEN2',
            'registration_prefix' => 'E',
            'cid_prefix' => 'E',
            'name' => 'Region Generator Test 2',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        [$customerPopA] = $this->customerWithService('C-GEN-000005');

        $customerPopB = Customer::create([
            'customer_code' => 'C-GEN-000006',
            'full_name' => 'Pelanggan Pop B',
            'primary_phone' => '08110000006',
            'registration_date' => now()->subYears(2),
            'pop_id' => $popLain->id,
            'status' => 'active',
        ]);
        CustomerService::create([
            'customer_id' => $customerPopB->id,
            'internet_package_id' => InternetPackage::first()->id,
            'service_status' => 'aktif',
            'billing_cycle' => 'monthly',
            'package_name_snapshot' => 'Paket Test',
            'monthly_price' => 150000,
            'total_monthly_bill' => 150000,
            'activation_date' => now()->subYears(2),
        ]);

        $targetPeriod = now()->addMonth()->format('Y-m');

        $this->artisan('billing:generate-monthly-invoices', [
            '--period' => $targetPeriod,
            '--pop-id' => $this->pop->id,
        ])->assertExitCode(0);

        $this->assertSame(1, Invoice::where('customer_id', $customerPopA->id)->where('billing_period', $targetPeriod)->count());
        $this->assertSame(0, Invoice::where('customer_id', $customerPopB->id)->where('billing_period', $targetPeriod)->count());
    }

    #[Test]
    public function pop_id_tidak_ditemukan_gagal_tanpa_generate_apa_apa(): void
    {
        [$customer] = $this->customerWithService('C-GEN-000007');
        $targetPeriod = now()->addMonth()->format('Y-m');

        $this->artisan('billing:generate-monthly-invoices', [
            '--period' => $targetPeriod,
            '--pop-id' => 999999,
        ])->assertExitCode(1);

        $this->assertSame(0, Invoice::where('customer_id', $customer->id)->where('billing_period', $targetPeriod)->count());
    }

    #[Test]
    public function pop_yang_dipause_tidak_ikut_generate_penuh_lalu_ikut_lagi_setelah_diresume(): void
    {
        [$customerPaused] = $this->customerWithService('C-GEN-000008');

        $popLain = Pop::create([
            'code' => 'POP-GEN-3',
            'pop_code' => 'GEN3',
            'registration_prefix' => 'F',
            'cid_prefix' => 'F',
            'name' => 'Region Generator Test 3',
            'type' => 'cabang',
            'status' => 'active',
        ]);
        $customerNormal = Customer::create([
            'customer_code' => 'C-GEN-000009',
            'full_name' => 'Pelanggan Pop Normal',
            'primary_phone' => '08110000009',
            'registration_date' => now()->subYears(2),
            'pop_id' => $popLain->id,
            'status' => 'active',
        ]);
        CustomerService::create([
            'customer_id' => $customerNormal->id,
            'internet_package_id' => InternetPackage::first()->id,
            'service_status' => 'aktif',
            'billing_cycle' => 'monthly',
            'package_name_snapshot' => 'Paket Test',
            'monthly_price' => 150000,
            'total_monthly_bill' => 150000,
            'activation_date' => now()->subYears(2),
        ]);

        $targetPeriod = now()->addMonth()->format('Y-m');

        $this->artisan('billing:pause-pop', ['--pop-id' => $this->pop->id, '--note' => 'data belum rapi'])
            ->assertExitCode(0);

        // Run penuh (tanpa --pop-id) harus skip Pop yang dipause, Pop lain tetap jalan.
        $this->artisan('billing:generate-monthly-invoices', ['--period' => $targetPeriod])
            ->assertExitCode(0);

        $this->assertSame(0, Invoice::where('customer_id', $customerPaused->id)->where('billing_period', $targetPeriod)->count());
        $this->assertSame(1, Invoice::where('customer_id', $customerNormal->id)->where('billing_period', $targetPeriod)->count());

        // --pop-id eksplisit ke Pop yang dipause juga ditolak, bukan diam-diam lolos.
        $this->artisan('billing:generate-monthly-invoices', ['--period' => $targetPeriod, '--pop-id' => $this->pop->id])
            ->assertExitCode(1);

        $this->artisan('billing:resume-pop', ['--pop-id' => $this->pop->id])->assertExitCode(0);

        $this->artisan('billing:generate-monthly-invoices', ['--period' => $targetPeriod])
            ->assertExitCode(0);

        $this->assertSame(1, Invoice::where('customer_id', $customerPaused->id)->where('billing_period', $targetPeriod)->count());
    }
}
