<?php

namespace Tests\Feature;

use App\Enums\InvoiceType;
use App\Enums\ManualInvoiceCategory;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Helpers\FormatHelper;
use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerBalanceMutation;
use App\Models\CustomerPackageChange;
use App\Models\CustomerService;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\PackageChangeCategory;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\Village;
use App\Services\CustomerBalanceService;
use App\Services\InvoiceNumberGenerator;
use App\Services\ManualCategoryInvoiceService;
use Carbon\Carbon;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Ganti paket internet pelanggan aktif — upgrade/downgrade dengan prorate
 * (ADHOC-68, docs/plan/billing/upgrade-downgrade/analisa-upgrade-downgrade-paket.md).
 *
 * `customers.detail.packages.change` sengaja permission TERPISAH dari
 * `customers.detail.packages.update` (dipakai form edit pelanggan umum) —
 * lihat App\Enums\ActionCode::CHANGE.
 */
class CustomerPackageChangeTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private InternetPackage $paketLama;

    private InternetPackage $paketBaru;

    protected function setUp(): void
    {
        parent::setUp();

        // Tanggal tetap di tengah bulan 30 hari supaya pembagian hari prorate
        // deterministik lintas jalan test (September 2026 = 30 hari).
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
            'code' => 'BBD-PKT',
            'cid_prefix' => 'BBD-PKT',
            'registration_prefix' => 'REG-BBD-PKT',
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

    private function makeActiveCustomerWithService(float $discount = 0, float $ppn = 0, float $otherFee = 0): Customer
    {
        static $seq = 0;
        $seq++;

        $customer = Customer::create([
            'full_name' => 'Budi Santoso',
            'primary_phone' => '081234567890',
            'registration_date' => now()->subMonths(2)->toDateString(),
            'pop_id' => $this->pop->id,
            'internet_package_id' => $this->paketLama->id,
            'status' => 'active',
            'customer_code' => "REG-BBD-PKT-{$seq}",
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $this->paketLama->id,
            'package_name_snapshot' => $this->paketLama->name,
            'download_speed_snapshot' => '10 Mbps',
            'upload_speed_snapshot' => '10 Mbps',
            'monthly_price' => $this->paketLama->monthly_price,
            'discount' => $discount,
            'ppn' => $ppn,
            'other_fee' => $otherFee,
            'total_monthly_bill' => (150000 - $discount) * (1 + $ppn / 100) + $otherFee,
            'activation_date' => now()->subMonths(2)->toDateString(),
            'due_date' => now()->subMonth()->toDateString(),
            'billing_cycle' => 'monthly',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        return $customer->fresh();
    }

    private function makeCurrentPeriodInvoice(Customer $customer, float $totalAmount): Invoice
    {
        static $seq = 0;
        $seq++;

        return Invoice::create([
            'invoice_number' => "INV-TEST-{$seq}",
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $customer->customerService->id,
            'internet_package_id' => $this->paketLama->id,
            'billing_period' => now()->format('Y-m'),
            'issue_date' => now()->startOfMonth()->toDateString(),
            'due_date' => now()->startOfMonth()->day(10)->toDateString(),
            'subtotal' => $totalAmount,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => $totalAmount,
            'paid_amount' => 0,
            'remaining_amount' => $totalAmount,
            'invoice_status' => 'belum_dibayar',
        ]);
    }

    private function payInFull(Invoice $invoice): void
    {
        Payment::create([
            'payment_number' => 'PAY-TEST-'.uniqid(),
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'pop_id' => $invoice->pop_id,
            'payment_date' => now()->toDateString(),
            'payment_method' => PaymentMethod::CASH->value,
            'amount' => $invoice->total_amount,
            'payment_status' => PaymentStatus::VALID->value,
        ]);

        $invoice->recalculateFromPayments();
    }

    public function test_admin_bisa_ganti_paket_pelanggan_aktif(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService(discount: 5000, ppn: 11, otherFee: 2000);

        $response = $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ]);

        $response->assertRedirect(route('customers.show', $customer));
        $response->assertSessionHas('success');

        $service = $customer->customerService()->first();
        $this->assertSame($this->paketBaru->id, $service->internet_package_id);
        $this->assertSame('Paket B 20 Mbps', $service->package_name_snapshot);
        $this->assertSame('20.00 Mbps', $service->download_speed_snapshot);
        $this->assertEqualsWithDelta(250000.0, (float) $service->monthly_price, 0.01);

        // Diskon, PPN, biaya lain (kolom other_fee) TIDAK ikut berubah — cuma
        // harga & identitas paket.
        $this->assertEqualsWithDelta(5000.0, (float) $service->discount, 0.01);
        $this->assertEqualsWithDelta(11.0, (float) $service->ppn, 0.01);
        $this->assertEqualsWithDelta(2000.0, (float) $service->other_fee, 0.01);

        // total_monthly_bill TIDAK ikutkan other_fee (konsisten fix 2026-09-14
        // di CustomerController::store() — other_fee cuma sekali di Tagihan
        // Awal, bukan komponen tagihan bulanan berulang).
        $expectedTotal = (250000 - 5000) * 1.11;
        $this->assertEqualsWithDelta($expectedTotal, (float) $service->total_monthly_bill, 0.01);

        // customers.internet_package_id (FK legacy) ikut disinkron.
        $this->assertSame($this->paketBaru->id, $customer->fresh()->internet_package_id);
    }

    public function test_ganti_paket_ke_paket_yang_sama_ditolak(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();

        $response = $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketLama->id,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame($this->paketLama->id, $customer->fresh()->customerService->internet_package_id);
    }

    public function test_role_tanpa_permission_change_ditolak_403(): void
    {
        // Role custom yang cuma punya .view + .update (edit form umum),
        // TANPA .change — RBAC dinamis, dua permission independen.
        $role = Role::create(['name' => 'Helpdesk Tanpa Ganti Paket', 'code' => 'helpdesk-no-change-'.uniqid(), 'is_system' => false]);
        $role->permissions()->attach(Permission::whereIn('code', [
            'customers.view',
            'customers.detail.view',
            'customers.detail.packages.view',
            'customers.detail.packages.update',
        ])->get());

        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $this->actingAs($user);

        $customer = $this->makeActiveCustomerWithService();

        $response = $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ]);

        $response->assertForbidden();
        $this->assertSame($this->paketLama->id, $customer->fresh()->customerService->internet_package_id);
    }

    public function test_tidak_ada_invoice_periode_berjalan_ganti_paket_tanpa_prorate(): void
    {
        // Belum ada invoice BULANAN periode ini (mis. belum lewat tanggal
        // generate) — efeknya murni ke periode depan, sama seperti dulu.
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ]);

        $this->assertSame(0, CustomerPackageChange::count());
        $this->assertSame($this->paketBaru->id, $customer->fresh()->customerService->internet_package_id);
    }

    public function test_upgrade_invoice_belum_dibayar_total_diupdate_jumlah_dua_prorate(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $invoice = $this->makeCurrentPeriodInvoice($customer, 150000);

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ]);

        // 2026-09-15: hari ganti paket masih paket lama → lama Sep1-15 (15 hari), baru Sep16-30 (15 hari).
        $expectedSubtotal = round((150000 / 30) * 15 + (250000 / 30) * 15, 2);

        $invoice->refresh();
        $this->assertEqualsWithDelta($expectedSubtotal, (float) $invoice->total_amount, 1.0);
        $this->assertEqualsWithDelta($expectedSubtotal, (float) $invoice->remaining_amount, 1.0);
        $this->assertSame('belum_dibayar', $invoice->invoice_status->value);
        $this->assertSame($this->paketBaru->id, $invoice->internet_package_id);

        $change = CustomerPackageChange::first();
        $this->assertNotNull($change);
        $this->assertSame($invoice->id, $change->resulting_invoice_id);
        $this->assertNull($change->deposit_mutation_id);

        // invoice_items ikut diperbarui — jumlah baris harus persis sama
        // dengan subtotal baru, bukan baris lama nominal 150000.
        $items = $invoice->items()->get();
        $this->assertGreaterThan(0, $items->count());
        $this->assertEqualsWithDelta($expectedSubtotal, (float) $items->sum('amount'), 1.0);
    }

    public function test_other_fee_customer_service_tidak_ikut_ditagih_saat_ganti_paket(): void
    {
        // Regresi bug: customer_services.other_fee SENGAJA tidak jadi
        // komponen tagihan bulanan berulang (fix 2026-09-14) — jangan ikut
        // ditambahkan ke total invoice ATAU total_monthly_bill saat ganti paket.
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService(otherFee: 42000);
        $invoice = $this->makeCurrentPeriodInvoice($customer, 150000);

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ]);

        $expectedSubtotal = round((150000 / 30) * 15 + (250000 / 30) * 15, 2);

        $invoice->refresh();
        $this->assertEqualsWithDelta($expectedSubtotal, (float) $invoice->total_amount, 1.0);

        $service = $customer->fresh()->customerService;
        $this->assertEqualsWithDelta(42000.0, (float) $service->other_fee, 0.01);
        $this->assertEqualsWithDelta(250000.0, (float) $service->total_monthly_bill, 0.01);
    }

    /**
     * Tagihan "Upgrade Paket" (TAG-…) yang lahir dari ganti paket (penaut
     * `customer_package_changes.surcharge_invoice_id`).
     */
    private function surchargeInvoice(): ?Invoice
    {
        $id = CustomerPackageChange::query()->whereNotNull('surcharge_invoice_id')->latest('id')->value('surcharge_invoice_id');

        return $id ? Invoice::find($id) : null;
    }

    /**
     * Keputusan user 2026-11-28: tagihan periode ini sudah LUNAS → tagihan
     * itu TIDAK disentuh, selisih upgrade terbit sebagai tagihan "Upgrade
     * Paket" sendiri berisi keterangan paket lama → baru + harga paket.
     * Nomornya deret TAG (sama dengan Tagihan Bulanan, keputusan user
     * 2026-11-28 — awalnya OTH), tidak bentrok dengan TAG bulan itu.
     */
    public function test_upgrade_invoice_lunas_tagihan_tidak_disentuh_selisih_terbit_tagihan_upgrade_tag(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $invoice = $this->makeCurrentPeriodInvoice($customer, 150000);
        $invoice->update(['invoice_number' => app(InvoiceNumberGenerator::class)->nextFor(InvoiceType::BULANAN, null, now())]);
        $this->assertSame('TAG-20260915-000001', $invoice->invoice_number);
        $this->payInFull($invoice);

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ])->assertSessionHasNoErrors();

        $expectedSelisih = round((150000 / 30) * 15 + (250000 / 30) * 15 - 150000, 2);

        $invoice->refresh();
        $this->assertEqualsWithDelta(150000, (float) $invoice->total_amount, 0.01);
        $this->assertSame('lunas', $invoice->invoice_status->value);
        $this->assertSame($this->paketLama->id, $invoice->internet_package_id);

        $oth = $this->surchargeInvoice();
        $this->assertNotNull($oth);
        $this->assertSame('TAG-20260915-000002', $oth->invoice_number);
        $this->assertSame('manual', $oth->invoice_type->value);
        $this->assertSame('lainnya', $oth->manual_category->value);
        $this->assertSame('Upgrade Paket', $oth->manual_subtype_name);
        $this->assertSame('belum_dibayar', $oth->invoice_status->value);
        $this->assertEqualsWithDelta($expectedSelisih, (float) $oth->total_amount, 0.01);
        $this->assertEqualsWithDelta($expectedSelisih, (float) $oth->items()->sum('amount'), 0.01);

        // Keterangan paket lama → baru + harga paket.
        $this->assertStringContainsString('Paket A 10 Mbps (Rp 150.000/bln) → Paket B 20 Mbps (Rp 250.000/bln)', $oth->description);
        $this->assertStringContainsString('Paket A 10 Mbps', $oth->items()->first()->description);

        $this->assertSame($invoice->id, CustomerPackageChange::first()->resulting_invoice_id);
    }

    public function test_ganti_paket_diblok_selama_tagihan_upgrade_paket_belum_lunas(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $invoice = $this->makeCurrentPeriodInvoice($customer, 150000);
        $this->payInFull($invoice);

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ]);
        $oth = $this->surchargeInvoice();
        $this->assertNotNull($oth);

        // Downgrade balik diblok — termasuk pratinjaunya.
        $this->getJson(route('customers.package.preview', $customer).'?internet_package_id='.$this->paketLama->id)
            ->assertStatus(422)
            ->assertJsonFragment(['error' => "Ganti paket diblok — tagihan {$oth->invoice_number} (selisih upgrade paket, sisa ".FormatHelper::rupiah($oth->total_amount).') belum lunas. Lunasi dulu sebelum upgrade/downgrade lagi.']);

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketLama->id,
        ])->assertSessionHas('error');

        $this->assertSame($this->paketBaru->id, $customer->fresh()->customerService->internet_package_id);
        $this->assertSame(1, CustomerPackageChange::count());

        // Setelah tagihan Upgrade Paket lunas, ganti paket boleh lagi.
        $this->payInFull($oth);
        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketLama->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame($this->paketLama->id, $customer->fresh()->customerService->internet_package_id);
    }

    public function test_tagihan_manual_lain_buatan_admin_tidak_memblok_ganti_paket(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $this->makeCurrentPeriodInvoice($customer, 150000);

        app(ManualCategoryInvoiceService::class)->issue(
            $customer, ManualInvoiceCategory::LAINNYA, 'Upgrade Paket', 'Tagihan manual admin', 50000, null,
        );

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->paketBaru->id, $customer->fresh()->customerService->internet_package_id);
    }

    /**
     * Regresi screenshot user 2026-11-28: modal Ganti Paket menampilkan
     * "Net150 Khusus - Net150 Khusus" karena label list = `kode - nama`
     * padahal banyak paket kodenya sama dengan namanya.
     */
    public function test_label_paket_di_list_tidak_dobel_kalau_kode_sama_dengan_nama(): void
    {
        $this->loginAsAdmin();
        $this->paketLama->update(['package_code' => 'Paket A 10 Mbps']);
        $this->makeActiveCustomerWithService();

        $response = $this->get(route('customers.index'));

        $response->assertOk();
        $response->assertSee('data-package="Paket A 10 Mbps"', false);
        $response->assertDontSee('Paket A 10 Mbps - Paket A 10 Mbps', false);
    }

    public function test_label_paket_di_list_tetap_kode_dan_nama_kalau_berbeda(): void
    {
        $this->loginAsAdmin();
        $this->makeActiveCustomerWithService();

        $this->get(route('customers.index'))
            ->assertOk()
            ->assertSee('data-package="PKT-A-10 - Paket A 10 Mbps"', false);
    }

    public function test_pascabayar_baris_langganan_berisi_keterangan_paket_lama_ke_baru(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $invoice = $this->makeCurrentPeriodInvoice($customer, 150000);

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ])->assertSessionHasNoErrors();

        $description = $invoice->fresh()->items()->first()->description;
        $this->assertStringContainsString('Paket A 10 Mbps 15 hr × Rp 5.000 + Paket B 20 Mbps 15 hr × Rp 8.333', $description);
        $this->assertStringContainsString('Paket A 10 Mbps (Rp 150.000/bln) → Paket B 20 Mbps (Rp 250.000/bln), efektif 16/09/2026', $description);
        $this->assertNull($this->surchargeInvoice());
    }

    public function test_downgrade_invoice_belum_dibayar_total_lebih_kecil(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        // Mulai dari paket mahal, downgrade ke yang murah.
        $customer->customerService->update([
            'internet_package_id' => $this->paketBaru->id,
            'monthly_price' => $this->paketBaru->monthly_price,
        ]);
        $invoice = $this->makeCurrentPeriodInvoice($customer, 250000);

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketLama->id,
        ]);

        $expectedTotal = round((250000 / 30) * 15 + (150000 / 30) * 15, 2);

        $invoice->refresh();
        $this->assertEqualsWithDelta($expectedTotal, (float) $invoice->total_amount, 1.0);
        $this->assertLessThan(250000, (float) $invoice->total_amount);
    }

    public function test_downgrade_invoice_lunas_menghasilkan_deposit_saldo_pelanggan(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $customer->customerService->update([
            'internet_package_id' => $this->paketBaru->id,
            'monthly_price' => $this->paketBaru->monthly_price,
        ]);
        $invoice = $this->makeCurrentPeriodInvoice($customer, 250000);
        $this->payInFull($invoice);

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketLama->id,
        ]);

        $expectedTotal = round((250000 / 30) * 15 + (150000 / 30) * 15, 2);
        $expectedDeposit = round(250000 - $expectedTotal, 2);

        // Tagihan lunas tidak disentuh; kelebihan jadi deposit, tanpa tagihan Upgrade Paket.
        $invoice->refresh();
        $this->assertEqualsWithDelta(250000, (float) $invoice->total_amount, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $invoice->remaining_amount, 0.01);
        $this->assertSame('lunas', $invoice->invoice_status->value);
        $this->assertNull($this->surchargeInvoice());

        $mutation = CustomerBalanceMutation::where('customer_id', $customer->id)->first();
        $this->assertNotNull($mutation);
        $this->assertSame('credit', $mutation->type->value);
        $this->assertNull($mutation->payment_id);
        $this->assertEqualsWithDelta($expectedDeposit, (float) $mutation->amount, 1.0);

        $balance = app(CustomerBalanceService::class)->balance($customer);
        $this->assertEqualsWithDelta($expectedDeposit, $balance, 1.0);

        $change = CustomerPackageChange::first();
        $this->assertSame($mutation->id, $change->deposit_mutation_id);
    }

    public function test_upgrade_diblok_kalau_ada_tunggakan_periode_sebelumnya(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();

        Invoice::create([
            'invoice_number' => 'INV-TUNGGAKAN-1',
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $customer->customerService->id,
            'internet_package_id' => $this->paketLama->id,
            'billing_period' => now()->subMonth()->format('Y-m'),
            'issue_date' => now()->subMonth()->startOfMonth()->toDateString(),
            'due_date' => now()->subMonth()->startOfMonth()->day(10)->toDateString(),
            'subtotal' => 150000,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => 150000,
            'paid_amount' => 0,
            'remaining_amount' => 150000,
            'invoice_status' => 'belum_dibayar',
        ]);

        $response = $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame($this->paketLama->id, $customer->fresh()->customerService->internet_package_id);
    }

    public function test_downgrade_tetap_jalan_meski_ada_tunggakan_periode_sebelumnya(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $customer->customerService->update([
            'internet_package_id' => $this->paketBaru->id,
            'monthly_price' => $this->paketBaru->monthly_price,
        ]);

        Invoice::create([
            'invoice_number' => 'INV-TUNGGAKAN-2',
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $customer->customerService->id,
            'internet_package_id' => $this->paketBaru->id,
            'billing_period' => now()->subMonth()->format('Y-m'),
            'issue_date' => now()->subMonth()->startOfMonth()->toDateString(),
            'due_date' => now()->subMonth()->startOfMonth()->day(10)->toDateString(),
            'subtotal' => 250000,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => 250000,
            'paid_amount' => 0,
            'remaining_amount' => 250000,
            'invoice_status' => 'belum_dibayar',
        ]);

        $response = $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketLama->id,
        ]);

        $response->assertSessionHas('success');
        $this->assertSame($this->paketLama->id, $customer->fresh()->customerService->internet_package_id);
    }

    public function test_ganti_paket_dua_kali_dalam_periode_yang_sama_tiga_segmen(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $invoice = $this->makeCurrentPeriodInvoice($customer, 150000);

        $paketC = InternetPackage::create([
            'name' => 'Paket C 30 Mbps',
            'package_code' => 'PKT-C-30',
            'category' => 'Home',
            'package_group' => 'Basic',
            'bandwidth_label' => '30 Mbps',
            'download_speed_mbps' => 30,
            'upload_speed_mbps' => 30,
            'monthly_price' => 350000,
        ]);

        // Segmen 1: Sep1-15 paket lama (150k). Ganti ke paket B tgl 15 (efektif tgl 16).
        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ]);

        // Segmen 2: Sep16-20 paket B (250k). Ganti ke paket C tgl 20 (efektif tgl 21).
        Carbon::setTestNow(Carbon::parse('2026-09-20 10:00:00'));
        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $paketC->id,
        ]);

        // Segmen 3: Sep21-30 paket C (350k), 10 hari.
        $expectedSubtotal = round(
            (150000 / 30) * 15 + (250000 / 30) * 5 + (350000 / 30) * 10,
            2
        );

        $invoice->refresh();
        $this->assertEqualsWithDelta($expectedSubtotal, (float) $invoice->total_amount, 1.0);
        $this->assertSame(2, CustomerPackageChange::count());
        $this->assertSame($paketC->id, $invoice->internet_package_id);
    }

    public function test_ganti_paket_di_hari_pertama_periode_hari_itu_masih_paket_lama(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-01 08:00:00'));

        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $invoice = $this->makeCurrentPeriodInvoice($customer, 150000);

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ]);

        // Hari ganti paket (Sep1) masih paket lama, Sep2-30 paket baru.
        $expectedSubtotal = round((150000 / 30) * 1 + (250000 / 30) * 29, 2);

        $invoice->refresh();
        $this->assertEqualsWithDelta($expectedSubtotal, (float) $invoice->total_amount, 1.0);

        $change = CustomerPackageChange::first();
        $this->assertSame(1, $change->days_old_used);
        $this->assertSame(29, $change->days_new_used);
    }

    public function test_ganti_paket_di_hari_terakhir_periode_bulan_ini_utuh_paket_lama(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-30 08:00:00'));

        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $invoice = $this->makeCurrentPeriodInvoice($customer, 150000);

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ])->assertSessionHasNoErrors();

        // Tidak ada sisa hari untuk paket baru — harga baru mulai bulan depan.
        $invoice->refresh();
        $this->assertEqualsWithDelta(150000, (float) $invoice->total_amount, 0.01);

        $change = CustomerPackageChange::first();
        $this->assertSame(30, $change->days_old_used);
        $this->assertSame(0, $change->days_new_used);
        $this->assertSame(250000.0, (float) $customer->fresh()->customerService->monthly_price);
    }

    public function test_tagihan_awal_masih_berjalan_jendela_sejak_aktivasi_pembagi_hari_sebulan(): void
    {
        // Aktivasi tanggal 10 September — hari aktivasi digratiskan (konvensi
        // legacy), jadi jendela billing invoice AWAL cuma Sep11-30 (20 hari).
        // Tapi PEMBAGI harga harian tetap 30 hari kalender (2026-11-28,
        // regresi I00RQ000401) — sama dengan InitialInvoiceService.
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();

        $invoice = Invoice::create([
            'invoice_number' => 'INV-AWAL-1',
            'invoice_type' => 'awal',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $customer->customerService->id,
            'internet_package_id' => $this->paketLama->id,
            'billing_period' => '2026-09',
            'issue_date' => '2026-09-10',
            'due_date' => '2026-09-10',
            'subtotal' => 160000,
            'discount' => 0,
            'ppn' => 0,
            'extra_installation_fee' => 50000,
            'other_fee' => 10000,
            'total_amount' => 160000,
            'paid_amount' => 0,
            'remaining_amount' => 160000,
            'invoice_status' => 'belum_dibayar',
        ]);

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ]);

        $change = CustomerPackageChange::first();
        $this->assertSame(30, $change->days_in_period);
        $this->assertSame(5, $change->days_old_used);

        // Ganti paket Sep15 (efektif Sep16): lama Sep11-15 (5 hari), baru Sep16-30 (15 hari).
        $expectedProratePaket = round((150000 / 30) * 5 + (250000 / 30) * 15, 2);
        // Biaya sekali-bayar (instalasi + materai) TETAP utuh, cuma porsi
        // paket internet yang diprorate ulang.
        $expectedTotal = $expectedProratePaket + 50000 + 10000;

        $invoice->refresh();
        $this->assertEqualsWithDelta($expectedTotal, (float) $invoice->total_amount, 1.0);

        // invoice_items ikut diperbarui: baris prorata + baris instalasi +
        // baris materai, jumlahnya persis subtotal baru.
        $items = $invoice->items()->get();
        $this->assertEqualsWithDelta($expectedTotal, (float) $items->sum('amount'), 1.0);
        $this->assertGreaterThanOrEqual(2, $items->count());
    }

    /**
     * Paket Net138 (138rb) & Net150 (150rb) — angka kasus nyata
     * I00RQ000401 (laporan user 2026-11-28), dipakai test regresi di bawah.
     *
     * @return array{0: InternetPackage, 1: InternetPackage}
     */
    private function makeNetPackages(): array
    {
        $net138 = InternetPackage::create([
            'name' => 'Net138', 'package_code' => 'NET138-T', 'category' => 'Home',
            'package_group' => 'Basic', 'bandwidth_label' => '35 Mbps',
            'download_speed_mbps' => 35, 'upload_speed_mbps' => 35, 'monthly_price' => 138000,
        ]);
        $net150 = InternetPackage::create([
            'name' => 'Net150', 'package_code' => 'NET150-T', 'category' => 'Home',
            'package_group' => 'Basic', 'bandwidth_label' => '40 Mbps',
            'download_speed_mbps' => 40, 'upload_speed_mbps' => 40, 'monthly_price' => 150000,
        ]);

        return [$net138, $net150];
    }

    private function switchServiceTo(Customer $customer, InternetPackage $package): void
    {
        $customer->update(['internet_package_id' => $package->id]);
        $customer->customerService->update([
            'internet_package_id' => $package->id,
            'package_name_snapshot' => $package->name,
            'monthly_price' => $package->monthly_price,
            'total_monthly_bill' => $package->monthly_price,
        ]);
    }

    /**
     * Angka-angka docs/plan/billing/upgrade-downgrade/revisi-skema-upgrade-downgrade.md
     * (rumus final user, 2026-11-28): ganti paket tgl 27/11 (bulan 30 hari)
     * → paket lama 27 hari (1–27), paket baru 3 hari (28–30).
     *
     * @return array<string, array{0: bool, 1: bool, 2: float, 3: float, 4: float}>
     */
    public static function revisiSkemaProvider(): array
    {
        // [upgrade?, sudah bayar?, total periode, sisa tagih, deposit]
        return [
            'upgrade pascabayar 4.600x27 + 5.000x3' => [true, false, 139200, 139200, 0],
            'upgrade prabayar 139.200 - 138.000' => [true, true, 139200, 1200, 0],
            'downgrade pascabayar 5.000x27 + 4.600x3' => [false, false, 148800, 148800, 0],
            'downgrade prabayar 150.000 - 148.800 jadi deposit' => [false, true, 148800, 0, 1200],
        ];
    }

    #[DataProvider('revisiSkemaProvider')]
    public function test_rumus_revisi_skema_ganti_paket_tanggal_27_bulan_30_hari(
        bool $isUpgrade,
        bool $sudahBayar,
        float $expectedTotal,
        float $expectedSisa,
        float $expectedDeposit,
    ): void {
        Carbon::setTestNow(Carbon::parse('2026-11-27 15:47:00'));
        [$net138, $net150] = $this->makeNetPackages();
        [$lama, $baru] = $isUpgrade ? [$net138, $net150] : [$net150, $net138];

        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $this->switchServiceTo($customer, $lama);
        $customer = $customer->fresh();
        $invoice = $this->makeCurrentPeriodInvoice($customer, (float) $lama->monthly_price);
        $invoice->update(['internet_package_id' => $lama->id]);
        if ($sudahBayar) {
            $this->payInFull($invoice);
        }

        $preview = $this->get(route('customers.package.preview', $customer).'?internet_package_id='.$baru->id)->json();
        $this->assertSame(27, $preview['segments'][0]['days']);
        $this->assertSame(3, $preview['segments'][1]['days']);
        $this->assertEqualsWithDelta($expectedTotal, (float) $preview['total_invoice_periode'], 0.01);
        $this->assertEqualsWithDelta($expectedSisa, (float) $preview['sisa_tagih'], 0.01);
        $this->assertEqualsWithDelta($expectedDeposit, (float) $preview['deposit_baru'], 0.01);

        // Modal menampilkan "Sudah dibayar untuk paket periode ini" supaya asal
        // selisih jelas (138.000 → selisih 1.200; 150.000 → deposit 1.200).
        if ($sudahBayar) {
            $this->assertEqualsWithDelta((float) $lama->monthly_price, (float) $preview['paket_sudah_dibayar'], 0.01);
        } else {
            $this->assertNull($preview['paket_sudah_dibayar']);
        }

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $baru->id,
        ])->assertSessionHasNoErrors();

        $invoice->refresh();
        $oth = $this->surchargeInvoice();

        if ($sudahBayar) {
            // Prabayar: TAG lunas tidak disentuh; selisih upgrade → tagihan Upgrade Paket (TAG).
            $this->assertEqualsWithDelta((float) $lama->monthly_price, (float) $invoice->total_amount, 0.01);
            $this->assertSame('lunas', $invoice->invoice_status->value);

            if ($expectedSisa > 0) {
                $this->assertNotNull($oth);
                $this->assertEqualsWithDelta($expectedSisa, (float) $oth->total_amount, 0.01);
                $this->assertStringContainsString("{$lama->name} (", $oth->description);
                $this->assertStringContainsString("→ {$baru->name} (", $oth->description);
            } else {
                $this->assertNull($oth);
            }
        } else {
            $this->assertNull($oth);
            $this->assertEqualsWithDelta($expectedTotal, (float) $invoice->total_amount, 0.01);
            $this->assertEqualsWithDelta($expectedTotal, (float) $invoice->items()->sum('amount'), 0.01);
            $this->assertEqualsWithDelta($expectedSisa, (float) $invoice->remaining_amount, 0.01);
        }

        $this->assertEqualsWithDelta(
            $expectedDeposit,
            (float) CustomerBalanceMutation::query()->where('customer_id', $customer->id)->sum('amount'),
            0.01,
        );

        // Tagihan bulan depan ikut harga paket baru penuh.
        $this->assertEqualsWithDelta((float) $baru->monthly_price, (float) $customer->fresh()->customerService->total_monthly_bill, 0.01);
    }

    /**
     * Regresi I00RQ000401 (2026-11-27): aktivasi 27 Nov, invoice AWAL
     * prorata 3 hari (138.000/30 × 3 = 13.800) + biaya pasang 1.811.000 sudah
     * lunas. Upgrade ke Net150 hari itu juga dulu dihitung 150.000/3 × 3 =
     * 150.000 (pembagi = panjang jendela AWAL, bukan hari sebulan) → sisa
     * tagih 136.200. Yang benar: 150.000/30 × 3 = 15.000 → sisa 1.200, dan
     * biaya aktivasi (sekali bayar) tidak ikut dihitung ulang.
     */
    public function test_ganti_paket_di_bulan_aktivasi_prorate_dibagi_hari_sebulan_bukan_panjang_jendela_awal(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-27 15:47:00'));
        [$net138, $net150] = $this->makeNetPackages();

        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $this->switchServiceTo($customer, $net138);
        $customer = $customer->fresh();

        $invoice = Invoice::create([
            'invoice_number' => 'ACT-TEST-401',
            'invoice_type' => 'awal',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $customer->customerService->id,
            'internet_package_id' => $net138->id,
            'billing_period' => '2026-11',
            'issue_date' => '2026-11-27',
            'due_date' => '2026-11-27',
            'subtotal' => 1824800,
            'discount' => 0,
            'ppn' => 0,
            'extra_installation_fee' => 250000,
            'extra_cable_fee' => 50000,
            'extra_pole_fee' => 1500000,
            'other_fee' => 11000,
            'total_amount' => 1824800,
            'paid_amount' => 0,
            'remaining_amount' => 1824800,
            'invoice_status' => 'belum_dibayar',
        ]);
        $this->payInFull($invoice);

        $preview = $this->get(route('customers.package.preview', $customer).'?internet_package_id='.$net150->id)->json();
        $this->assertEqualsWithDelta(15000, (float) $preview['subtotal_paket'], 0.01);
        $this->assertEqualsWithDelta(1811000, (float) $preview['one_time_fees'], 0.01);
        $this->assertEqualsWithDelta(1200, (float) $preview['sisa_tagih'], 0.01);

        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $net150->id,
        ])->assertSessionHasNoErrors();

        // Tagihan aktivasi lunas TIDAK disentuh — biaya aktivasi tidak ditagih
        // ulang. Selisih upgrade 1.200 terbit sebagai tagihan Upgrade Paket (TAG) sendiri.
        $invoice->refresh();
        $this->assertEqualsWithDelta(1824800, (float) $invoice->total_amount, 0.01);
        $this->assertSame('lunas', $invoice->invoice_status->value);

        $oth = $this->surchargeInvoice();
        $this->assertNotNull($oth);
        $this->assertEqualsWithDelta(1200, (float) $oth->total_amount, 0.01);
        $this->assertStringContainsString('Net138 (Rp 138.000/bln) → Net150 (Rp 150.000/bln), efektif 28/11/2026', $oth->description);
        $this->assertStringContainsString('Net150 3 hr × Rp 5.000 = Rp 15.000', $oth->description);
        $this->assertStringContainsString('sudah dibayar untuk paket periode ini Rp 13.800', $oth->description);
        $this->assertStringContainsString('selisih Rp 1.200', $oth->description);

        $change = CustomerPackageChange::first();
        $this->assertSame(30, $change->days_in_period);
        $this->assertSame(0, $change->days_old_used);
        $this->assertSame(3, $change->days_new_used);
        $this->assertEqualsWithDelta(15000, (float) $change->prorate_new_amount, 0.01);
    }

    /**
     * Pratinjau breakdown prorate (`customers.package.preview`, GET view-only)
     * — laporan user 2026-11-02 "110k kok jadi 109.645" bersumber dari
     * nominal prorate yang gak kelihatan sebelum submit. Endpoint ini TIDAK
     * boleh menulis apa pun ke DB (beda dari `update()`).
     */
    public function test_preview_tidak_ada_invoice_periode_berjalan(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();

        $response = $this->getJson(route('customers.package.preview', $customer).'?internet_package_id='.$this->paketBaru->id);

        $response->assertOk();
        $response->assertJson(['has_current_invoice' => false]);

        // Read-only — paket pelanggan TIDAK berubah cuma karena preview.
        $this->assertSame($this->paketLama->id, $customer->fresh()->customerService->internet_package_id);
        $this->assertSame(0, CustomerPackageChange::count());
    }

    public function test_preview_invoice_belum_dibayar_breakdown_dua_segmen_dan_sisa_tagih(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $this->makeCurrentPeriodInvoice($customer, 150000);

        $response = $this->get(route('customers.package.preview', $customer).'?internet_package_id='.$this->paketBaru->id);

        $response->assertOk();
        $data = $response->json();

        $this->assertTrue($data['has_current_invoice']);
        $this->assertSame('2026-09', $data['billing_period']);
        $this->assertCount(2, $data['segments']);

        // 2026-09-15: hari lama Sep1-15 (15 hari, Rp150.000/bulan), hari baru
        // Sep16-30 (15 hari, Rp250.000/bulan) — sama persis skenario `update()`
        // di test_upgrade_invoice_belum_dibayar_total_diupdate_jumlah_dua_prorate.
        $this->assertSame('Paket A 10 Mbps', $data['segments'][0]['package_name']);
        $this->assertSame(15, $data['segments'][0]['days']);
        $this->assertSame('Paket B 20 Mbps', $data['segments'][1]['package_name']);
        $this->assertSame(15, $data['segments'][1]['days']);

        $expectedTotal = round((150000 / 30) * 15 + (250000 / 30) * 15, 2);
        $this->assertEqualsWithDelta($expectedTotal, (float) $data['total_invoice_periode'], 1.0);
        $this->assertEqualsWithDelta($expectedTotal, (float) $data['sisa_tagih'], 1.0);
        $this->assertEqualsWithDelta(0.0, (float) $data['deposit_baru'], 0.01);

        // Read-only — tidak ada efek samping ke DB.
        $this->assertSame($this->paketLama->id, $customer->fresh()->customerService->internet_package_id);
        $this->assertSame(0, CustomerPackageChange::count());
    }

    public function test_preview_downgrade_prepaid_lunas_tampilkan_deposit(): void
    {
        $this->loginAsAdmin();
        $customer = $this->makeActiveCustomerWithService();
        $invoice = $this->makeCurrentPeriodInvoice($customer, 150000);
        $this->payInFull($invoice);

        // Downgrade ke paket yang lebih murah dari paket lama (150000) —
        // dari fixture yang ada, pakai service dulu diganti dulu ke paketBaru
        // via update supaya $service->monthly_price sekarang 250000, lalu
        // preview downgrade balik ke paketLama (150000) sebagai target.
        $this->put(route('customers.package.update', $customer), ['category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->paketBaru->id,
        ]);
        // Upgrade di atas menerbitkan tagihan Upgrade Paket — wajib lunas dulu sebelum
        // ganti paket lagi (termasuk pratinjau).
        $this->payInFull($this->surchargeInvoice());

        $response = $this->get(route('customers.package.preview', $customer).'?internet_package_id='.$this->paketLama->id);

        $response->assertOk();
        $data = $response->json();

        $this->assertTrue($data['has_current_invoice']);
        $this->assertFalse($data['is_upgrade']);
        $this->assertGreaterThan(0.0, (float) $data['deposit_baru']);
        $this->assertEqualsWithDelta(0.0, (float) $data['sisa_tagih'], 0.01);
    }

    public function test_preview_tanpa_permission_change_ditolak_403(): void
    {
        $role = Role::create(['name' => 'Helpdesk Tanpa Ganti Paket Preview', 'code' => 'helpdesk-no-change-preview-'.uniqid(), 'is_system' => false]);
        $role->permissions()->attach(Permission::whereIn('code', [
            'customers.view',
            'customers.detail.view',
            'customers.detail.packages.view',
        ])->get());

        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $this->actingAs($user);

        $customer = $this->makeActiveCustomerWithService();

        $response = $this->get(route('customers.package.preview', $customer).'?internet_package_id='.$this->paketBaru->id);

        $response->assertForbidden();
    }
}
