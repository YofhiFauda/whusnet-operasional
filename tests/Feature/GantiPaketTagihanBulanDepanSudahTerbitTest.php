<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerBalanceMutation;
use App\Models\CustomerPackageChange;
use App\Models\CustomerService;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\PackageChangeCategory;
use App\Models\PackageChangeRequest;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Village;
use App\Services\CustomerBalanceService;
use App\Services\DashboardModuleStatsService;
use Carbon\Carbon;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Celah 2 ADHOC-346 (kasus TESTING 5, 2026-12-01): pelanggan sudah bayar di
 * muka tagihan bulan-bulan depan (lunas harga paket lama), lalu upgrade —
 * dulu `CustomerPackageService::change()` cuma melihat tagihan bulan
 * berjalan, jadi selisih bulan depan tidak pernah tertagih (dan downgrade
 * tidak dapat deposit). Aturan: docs/plan/billing/upgrade-downgrade/
 * revisi-skema-upgrade-downgrade.md bagian "Tagihan Bulan Depan yang Sudah
 * Terbit".
 *
 * Paket lama 150.000, paket baru 250.000, hari ini 15/09/2026 (bulan 30 hari).
 */
class GantiPaketTagihanBulanDepanSudahTerbitTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private InternetPackage $paketLama;

    private InternetPackage $paketBaru;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-09-15 10:00:00'));

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Babadan']);
        Village::create(['district_id' => $district->id, 'name' => 'Babadan']);

        $this->pop = Pop::create([
            'name' => 'Region Babadan',
            'type' => 'cabang',
            'code' => 'BBD-ADV',
            'cid_prefix' => 'BBD-ADV',
            'registration_prefix' => 'REG-BBD-ADV',
        ]);

        $this->paketLama = InternetPackage::create([
            'name' => 'Paket A 10 Mbps',
            'package_code' => 'PKT-A-10',
            'category' => 'Home',
            'package_group' => 'Basic',
            'bandwidth_label' => '10 Mbps',
            'download_speed_mbps' => 10,
            'upload_speed_mbps' => 10,
            'monthly_price' => 150000,
        ]);

        $this->paketBaru = InternetPackage::create([
            'name' => 'Paket B 20 Mbps',
            'package_code' => 'PKT-B-20',
            'category' => 'Home',
            'package_group' => 'Basic',
            'bandwidth_label' => '20 Mbps',
            'download_speed_mbps' => 20,
            'upload_speed_mbps' => 20,
            'monthly_price' => 250000,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeCustomer(InternetPackage $package): Customer
    {
        $customer = Customer::create([
            'full_name' => 'Pelanggan Bayar Di Muka',
            'primary_phone' => '081234567890',
            'registration_date' => now()->subMonths(2)->toDateString(),
            'pop_id' => $this->pop->id,
            'internet_package_id' => $package->id,
            'status' => 'active',
            'customer_code' => 'REG-BBD-ADV-'.uniqid(),
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $package->id,
            'package_name_snapshot' => $package->name,
            'monthly_price' => $package->monthly_price,
            'discount' => 0,
            'ppn' => 0,
            'total_monthly_bill' => $package->monthly_price,
            'activation_date' => now()->subMonths(2)->toDateString(),
            'due_date' => now()->subMonth()->toDateString(),
            'billing_cycle' => 'monthly',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        return $customer->fresh();
    }

    private function makeInvoice(Customer $customer, string $period, float $total, InternetPackage $package, string $status = 'belum_dibayar'): Invoice
    {
        return Invoice::create([
            'invoice_number' => 'INV-ADV-'.uniqid(),
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $customer->customerService->id,
            'internet_package_id' => $package->id,
            'billing_period' => $period,
            'issue_date' => $period.'-01',
            'due_date' => $period.'-10',
            'subtotal' => $total,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => $total,
            'paid_amount' => 0,
            'remaining_amount' => $total,
            'invoice_status' => $status,
        ]);
    }

    private function pay(Invoice $invoice, ?float $amount = null): void
    {
        Payment::create([
            'payment_number' => 'PAY-ADV-'.uniqid(),
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'pop_id' => $invoice->pop_id,
            'payment_date' => now()->toDateString(),
            'payment_method' => PaymentMethod::CASH->value,
            'amount' => $amount ?? $invoice->total_amount,
            'payment_status' => PaymentStatus::VALID->value,
        ]);

        $invoice->recalculateFromPayments();
    }

    private function changePackage(Customer $customer, InternetPackage $package): void
    {
        $this->put(route('customers.package.update', $customer), [
            'category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $package->id,
        ])->assertSessionHasNoErrors();
    }

    private function surchargeInvoice(): ?Invoice
    {
        return Invoice::where('manual_subtype_name', 'Upgrade Paket')->first();
    }

    /** Persis kasus TESTING 5: tagihan bulan berjalan belum terbit, bulan depan sudah lunas. */
    public function test_upgrade_tanpa_tagihan_bulan_ini_selisih_bulan_depan_lunas_terbit_tagihan_upgrade_paket(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer($this->paketLama);
        $oktober = $this->makeInvoice($customer, '2026-10', 150000, $this->paketLama);
        $november = $this->makeInvoice($customer, '2026-11', 150000, $this->paketLama);
        $this->pay($oktober);
        $this->pay($november);

        $this->changePackage($customer, $this->paketBaru);

        // Tagihan bulan depan yang sudah lunas tidak disentuh.
        foreach ([$oktober, $november] as $invoice) {
            $invoice->refresh();
            $this->assertEqualsWithDelta(150000, (float) $invoice->total_amount, 0.01);
            $this->assertSame('lunas', $invoice->invoice_status->value);
        }

        // Selisih 2 × 100.000 terbit sebagai SATU tagihan Upgrade Paket.
        $surcharge = $this->surchargeInvoice();
        $this->assertNotNull($surcharge, 'Selisih bulan depan yang sudah dibayar di muka harus ditagih.');
        $this->assertEqualsWithDelta(200000, (float) $surcharge->total_amount, 0.01);
        $this->assertSame(2, $surcharge->items()->count());
        $this->assertEqualsWithDelta(200000, (float) $surcharge->items()->sum('amount'), 0.01);
        $this->assertStringContainsString('2026-10', $surcharge->description);
        $this->assertStringContainsString('2026-11', $surcharge->description);

        // Jejak per periode, ditandai periode di muka, menaut ke tagihan Upgrade Paket.
        $changes = CustomerPackageChange::orderBy('billing_period')->get();
        $this->assertSame(['2026-10', '2026-11'], $changes->pluck('billing_period')->all());
        $this->assertTrue($changes->every(fn ($c) => $c->is_advance_period));
        $this->assertTrue($changes->every(fn ($c) => $c->surcharge_invoice_id === $surcharge->id));

        // Request buku besar tetap menaut ke jejak ganti paket.
        $this->assertNotNull(PackageChangeRequest::first()->customer_package_change_id);
    }

    public function test_upgrade_bulan_ini_lunas_dan_bulan_depan_lunas_digabung_satu_tagihan_upgrade_paket(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer($this->paketLama);
        $september = $this->makeInvoice($customer, '2026-09', 150000, $this->paketLama);
        $oktober = $this->makeInvoice($customer, '2026-10', 150000, $this->paketLama);
        $this->pay($september);
        $this->pay($oktober);

        $this->changePackage($customer, $this->paketBaru);

        // Bulan ini: 15 hr lama + 15 hr baru − 150.000 = 50.000; Oktober: 100.000.
        $surcharge = $this->surchargeInvoice();
        $this->assertNotNull($surcharge);
        $this->assertEqualsWithDelta(150000, (float) $surcharge->total_amount, 0.01);
        $this->assertSame(1, Invoice::where('manual_subtype_name', 'Upgrade Paket')->count());

        $this->assertSame(1, CustomerPackageChange::where('is_advance_period', false)->count());
        $this->assertSame(1, CustomerPackageChange::where('is_advance_period', true)->count());

        // Request menaut ke jejak bulan berjalan, bukan baris periode di muka.
        $linked = CustomerPackageChange::find(PackageChangeRequest::first()->customer_package_change_id);
        $this->assertSame('2026-09', $linked->billing_period);
    }

    public function test_downgrade_bulan_depan_lunas_jadi_deposit_per_periode(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer($this->paketBaru);
        $oktober = $this->makeInvoice($customer, '2026-10', 250000, $this->paketBaru);
        $november = $this->makeInvoice($customer, '2026-11', 250000, $this->paketBaru);
        $this->pay($oktober);
        $this->pay($november);

        $this->changePackage($customer, $this->paketLama);

        $this->assertNull($this->surchargeInvoice());
        $this->assertSame('lunas', $oktober->fresh()->invoice_status->value);
        $this->assertEqualsWithDelta(250000, (float) $oktober->fresh()->total_amount, 0.01);

        $mutations = CustomerBalanceMutation::where('customer_id', $customer->id)->orderBy('id')->get();
        $this->assertCount(2, $mutations);
        $this->assertEqualsWithDelta(100000, (float) $mutations[0]->amount, 0.01);
        $this->assertStringContainsString('2026-10', $mutations[0]->note);
        $this->assertEqualsWithDelta(200000, app(CustomerBalanceService::class)->balance($customer), 0.01);

        $changes = CustomerPackageChange::orderBy('billing_period')->get();
        $this->assertSame($mutations->pluck('id')->all(), $changes->pluck('deposit_mutation_id')->all());
    }

    /**
     * Data lama sebelum ADHOC-346: pelanggan sudah upgrade (layanan kini
     * 250.000) tapi tagihan Oktober yang dibayar di muka tetap 150.000 tanpa
     * jejak ganti paket. Downgrade ke 150.000 TIDAK boleh memberi deposit
     * 100.000 — pelanggan memang cuma pernah bayar 150.000 untuk Oktober.
     */
    public function test_downgrade_data_lama_tanpa_jejak_deposit_dari_uang_yang_benar_dibayar(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer($this->paketBaru);
        $oktober = $this->makeInvoice($customer, '2026-10', 150000, $this->paketLama);
        $this->pay($oktober);

        $this->changePackage($customer, $this->paketLama);

        $this->assertEqualsWithDelta(0.0, app(CustomerBalanceService::class)->balance($customer), 0.01);
        $this->assertSame(0, CustomerBalanceMutation::where('customer_id', $customer->id)->count());
    }

    /** Pasangan kasus di atas: upgrade dari data lama menagih sesuai uang yang benar-benar masuk. */
    public function test_upgrade_berulang_bulan_depan_memakai_jejak_terakhir_bukan_nominal_tagihan(): void
    {
        $this->loginAsAdmin();
        $paketTertinggi = InternetPackage::create([
            'name' => 'Paket C 50 Mbps',
            'package_code' => 'PKT-C-50',
            'category' => 'Home',
            'package_group' => 'Basic',
            'bandwidth_label' => '50 Mbps',
            'download_speed_mbps' => 50,
            'upload_speed_mbps' => 50,
            'monthly_price' => 400000,
        ]);
        $customer = $this->makeCustomer($this->paketLama);
        $oktober = $this->makeInvoice($customer, '2026-10', 150000, $this->paketLama);
        $this->pay($oktober);

        $this->changePackage($customer, $this->paketBaru);
        $this->pay($this->surchargeInvoice());

        // Sudah bayar 150.000 + 100.000 = 250.000 untuk Oktober → selisih ke 400.000 = 150.000.
        $this->changePackage($customer->fresh(), $paketTertinggi);

        $latest = Invoice::where('manual_subtype_name', 'Upgrade Paket')->latest('id')->first();
        $this->assertEqualsWithDelta(150000, (float) $latest->total_amount, 0.01);
    }

    public function test_bulan_depan_belum_dibayar_dihitung_ulang_ke_harga_paket_baru(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer($this->paketLama);
        $oktober = $this->makeInvoice($customer, '2026-10', 150000, $this->paketLama);

        $this->changePackage($customer, $this->paketBaru);

        $oktober->refresh();
        $this->assertEqualsWithDelta(250000, (float) $oktober->total_amount, 0.01);
        $this->assertEqualsWithDelta(250000, (float) $oktober->remaining_amount, 0.01);
        $this->assertSame($this->paketBaru->id, $oktober->internet_package_id);
        $this->assertEqualsWithDelta(250000, (float) $oktober->items()->sum('amount'), 0.01);
        $this->assertNull($this->surchargeInvoice());
    }

    public function test_downgrade_bulan_depan_dicicil_melebihi_total_baru_kelebihan_jadi_deposit(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer($this->paketBaru);
        $oktober = $this->makeInvoice($customer, '2026-10', 250000, $this->paketBaru);
        $this->pay($oktober, 200000);
        $this->assertSame('sebagian', $oktober->fresh()->invoice_status->value);

        $this->changePackage($customer, $this->paketLama);

        $oktober->refresh();
        $this->assertEqualsWithDelta(150000, (float) $oktober->total_amount, 0.01);
        $this->assertSame('lunas', $oktober->invoice_status->value);
        $this->assertEqualsWithDelta(50000, app(CustomerBalanceService::class)->balance($customer), 0.01);
    }

    public function test_tagihan_bulan_depan_batal_diabaikan(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer($this->paketLama);
        $this->makeInvoice($customer, '2026-10', 150000, $this->paketLama, 'batal');

        $this->changePackage($customer, $this->paketBaru);

        $this->assertNull($this->surchargeInvoice());
        $this->assertSame(0, CustomerPackageChange::count());
    }

    /**
     * Baris jejak periode di muka (tanggal efektif SEBELUM periode itu mulai)
     * tidak boleh merusak prorata saat periode itu sendiri jadi bulan berjalan
     * dan paket diganti lagi.
     */
    public function test_ganti_paket_lagi_di_bulan_yang_dulu_dibayar_di_muka_prorata_tetap_benar(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer($this->paketLama);
        $oktober = $this->makeInvoice($customer, '2026-10', 150000, $this->paketLama);
        $this->pay($oktober);

        $this->changePackage($customer, $this->paketBaru);
        $this->pay($this->surchargeInvoice());

        // 16/10 (Oktober 31 hari): downgrade. Sudah dibayar 150.000 + 100.000 = 250.000.
        Carbon::setTestNow(Carbon::parse('2026-10-16 10:00:00'));
        $this->changePackage($customer->fresh(), $this->paketLama);

        $totalOktober = round(250000 / 31 * 16 + 150000 / 31 * 15, 2);
        $expectedDeposit = round(250000 - $totalOktober, 2);

        $this->assertEqualsWithDelta($expectedDeposit, app(CustomerBalanceService::class)->balance($customer), 1.0);
    }

    public function test_pratinjau_menampilkan_bulan_depan_yang_kena_tanpa_menulis_db(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer($this->paketLama);
        $oktober = $this->makeInvoice($customer, '2026-10', 150000, $this->paketLama);
        $this->pay($oktober);
        $this->makeInvoice($customer, '2026-11', 150000, $this->paketLama);

        $data = $this->getJson(route('customers.package.preview', $customer).'?internet_package_id='.$this->paketBaru->id)
            ->assertOk()
            ->json();

        $this->assertFalse($data['has_current_invoice']);
        $this->assertCount(2, $data['advance_periods']);
        $this->assertSame('2026-10', $data['advance_periods'][0]['billing_period']);
        $this->assertTrue($data['advance_periods'][0]['is_prepaid']);
        $this->assertEqualsWithDelta(100000, $data['advance_periods'][0]['sisa_tagih'], 0.01);
        $this->assertFalse($data['advance_periods'][1]['is_prepaid']);
        $this->assertEqualsWithDelta(250000, $data['advance_periods'][1]['total_baru'], 0.01);
        $this->assertEqualsWithDelta(100000, $data['surcharge_total'], 0.01);

        $this->assertSame(0, CustomerPackageChange::count());
        $this->assertNull($this->surchargeInvoice());
        $this->assertSame($this->paketLama->id, $customer->fresh()->customerService->internet_package_id);
    }

    /**
     * Jalur kedua yang dilaporkan user: request CS → Approve (eksekusi) NOC.
     * Halaman Detail Request menampilkan bulan depan yang kena sebelum
     * dieksekusi, dan eksekusinya menerbitkan Tagihan Upgrade Paket yang sama.
     */
    public function test_eksekusi_request_noc_menagih_selisih_bulan_depan_dan_detail_request_menampilkannya(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer($this->paketLama);
        $oktober = $this->makeInvoice($customer, '2026-10', 150000, $this->paketLama);
        $this->pay($oktober);

        $this->post(route('package-change-requests.store', $customer->id), [
            'category_id' => PackageChangeCategory::firstWhere('name', 'Finansial')->id,
            'internet_package_id' => $this->paketBaru->id,
            'notes' => 'Upgrade via WA',
        ])->assertSessionHasNoErrors();
        $request = PackageChangeRequest::firstOrFail();

        $this->get(route('package-change-requests.show', $request->id))
            ->assertOk()
            ->assertSee('Tagihan bulan depan yang sudah terbit')
            ->assertSee($oktober->invoice_number)
            ->assertSee('+ Rp 100.000 (Upgrade Paket)');

        $this->post(route('package-change-requests.execute', $request->id))->assertSessionHasNoErrors();

        $surcharge = $this->surchargeInvoice();
        $this->assertNotNull($surcharge);
        $this->assertEqualsWithDelta(100000, (float) $surcharge->total_amount, 0.01);
        $this->assertNotNull($request->fresh()->customer_package_change_id);
    }

    /** Satu aksi ganti paket tetap dihitung sekali di dashboard Upgrade/Downgrade. */
    public function test_dashboard_tidak_menghitung_baris_periode_di_muka(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeCustomer($this->paketLama);
        $this->makeInvoice($customer, '2026-09', 150000, $this->paketLama);
        $this->makeInvoice($customer, '2026-10', 150000, $this->paketLama);

        $this->changePackage($customer, $this->paketBaru);

        $stats = app(DashboardModuleStatsService::class)->packageChanges(null, '2026-09', '2026-12');
        $this->assertSame(1, $stats['upgrade_count']);
    }
}
