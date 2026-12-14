<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerPackageChange;
use App\Models\CustomerService;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\PackageChangeCategory;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Village;
use Carbon\Carbon;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Laporan user 2026-12-01 (I1X13ARQ000001, TAG-20261201-001461): upgrade
 * Net150 → Dedicated1G 23.000.000 tgl 01/12 menghasilkan tagihan
 * 22.262.903,23 — sen dari harga harian /31 yang tidak dibulatkan. Kasir
 * harus mengetik ",23", dan salah ketik desimal ditolak 422. Keputusan user:
 * prorata ganti paket DIBULATKAN ke rupiah per segmen — sama dengan Tagihan
 * Awal (`InitialInvoiceService`, `round()`).
 */
class TagihanGantiPaketTanpaSenTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private InternetPackage $net150;

    private InternetPackage $dedicated;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00'));

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Babadan']);
        Village::create(['district_id' => $district->id, 'name' => 'Babadan']);

        $pop = Pop::create([
            'name' => 'Region Sen',
            'type' => 'cabang',
            'code' => 'SEN',
            'cid_prefix' => 'SEN',
            'registration_prefix' => 'REG-SEN',
        ]);

        $this->net150 = InternetPackage::create([
            'name' => 'Net150', 'package_code' => 'NET150', 'category' => 'Home', 'package_group' => 'Basic',
            'bandwidth_label' => '10 Mbps', 'download_speed_mbps' => 10, 'upload_speed_mbps' => 10,
            'monthly_price' => 150000,
        ]);
        $this->dedicated = InternetPackage::create([
            'name' => 'Dedicated1G', 'package_code' => 'DED1G', 'category' => 'Home', 'package_group' => 'Basic',
            'bandwidth_label' => '1 Gbps', 'download_speed_mbps' => 1000, 'upload_speed_mbps' => 1000,
            'monthly_price' => 23000000,
        ]);

        $this->customer = Customer::create([
            'full_name' => 'Pelanggan Dedicated',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-09-01',
            'pop_id' => $pop->id,
            'internet_package_id' => $this->net150->id,
            'status' => 'active',
            'customer_code' => 'REG-SEN-1',
        ]);

        CustomerService::create([
            'customer_id' => $this->customer->id,
            'internet_package_id' => $this->net150->id,
            'package_name_snapshot' => 'Net150',
            'monthly_price' => 150000,
            'discount' => 0,
            'ppn' => 0,
            'total_monthly_bill' => 150000,
            'activation_date' => '2026-09-01',
            'due_date' => '2026-10-01',
            'billing_cycle' => 'monthly',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);
        $this->customer = $this->customer->fresh();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeDecemberInvoice(): Invoice
    {
        return Invoice::create([
            'invoice_number' => 'TAG-SEN-1',
            'invoice_type' => 'bulanan',
            'customer_id' => $this->customer->id,
            'pop_id' => $this->customer->pop_id,
            'customer_service_id' => $this->customer->customerService->id,
            'internet_package_id' => $this->net150->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-01',
            'due_date' => '2026-12-10',
            'subtotal' => 150000,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => 150000,
            'paid_amount' => 0,
            'remaining_amount' => 150000,
            'invoice_status' => 'belum_dibayar',
        ]);
    }

    private function upgrade(): void
    {
        $this->put(route('customers.package.update', $this->customer), [
            'category_id' => PackageChangeCategory::firstWhere('name', 'Klaim Promo')->id,
            'internet_package_id' => $this->dedicated->id,
        ])->assertSessionHasNoErrors();
    }

    /** Pascabayar: 1 hr × 4.838,71 → 4.839 + 30 hr × 741.935,48 → 22.258.065. */
    public function test_pascabayar_prorata_dibulatkan_ke_rupiah_per_segmen(): void
    {
        $this->loginAsAdmin();
        $invoice = $this->makeDecemberInvoice();

        $this->upgrade();

        $invoice->refresh();
        $this->assertSame('22262904.00', (string) $invoice->total_amount);
        $this->assertSame('22262904.00', (string) $invoice->remaining_amount);
        $this->assertEqualsWithDelta(22262904, (float) $invoice->items()->sum('amount'), 0.001);

        $change = CustomerPackageChange::firstOrFail();
        $this->assertSame('4839.00', (string) $change->prorate_old_amount);
        $this->assertSame('22258065.00', (string) $change->prorate_new_amount);
    }

    /** Prabayar: selisih Tagihan Upgrade Paket juga tanpa sen. */
    public function test_prabayar_selisih_tagihan_upgrade_paket_tanpa_sen(): void
    {
        $this->loginAsAdmin();
        $invoice = $this->makeDecemberInvoice();
        Payment::create([
            'payment_number' => 'PAY-SEN-1',
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'pop_id' => $invoice->pop_id,
            'payment_date' => '2026-12-01',
            'payment_method' => PaymentMethod::CASH->value,
            'amount' => 150000,
            'payment_status' => PaymentStatus::VALID->value,
        ]);
        $invoice->recalculateFromPayments();

        $this->upgrade();

        $surcharge = Invoice::where('manual_subtype_name', 'Upgrade Paket')->firstOrFail();
        // 22.262.904 − 150.000 (sudah dibayar, 31 hari Net150 utuh).
        $this->assertSame('22112904.00', (string) $surcharge->total_amount);
    }

    /**
     * List Tagihan Belum Lunas menampilkan nominal dibulatkan ke rupiah
     * (permintaan user 2026-12-01) — tapi nominal untuk modal bayar tetap asli.
     */
    public function test_list_belum_lunas_menampilkan_nominal_dibulatkan(): void
    {
        $this->loginAsAdmin();
        $invoice = $this->makeDecemberInvoice();
        $invoice->update(['subtotal' => 22262903.23, 'total_amount' => 22262903.23, 'remaining_amount' => 22262903.23]);

        $this->get(route('invoices.belum-lunas'))
            ->assertOk()
            ->assertSee('Rp 22.262.903')
            ->assertDontSee('22.262.903,23')
            ->assertSee('data-remaining="22262903.23"', false);
    }

    /**
     * Halaman uang lainnya ikut dibulatkan (permintaan user 2026-12-01):
     * Laporan Tagihan, Laporan Pembayaran, Detail Pelanggan, form Catat
     * Pembayaran. Form tetap menyimpan nominal asli di kolom input.
     */
    public function test_halaman_uang_lain_menampilkan_nominal_dibulatkan(): void
    {
        $this->loginAsAdmin();
        $invoice = $this->makeDecemberInvoice();
        $invoice->update(['subtotal' => 22262903.23, 'total_amount' => 22262903.23, 'remaining_amount' => 22262903.23]);
        Payment::create([
            'payment_number' => 'PAY-SEN-2',
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'pop_id' => $invoice->pop_id,
            'payment_date' => '2026-12-01',
            'payment_method' => PaymentMethod::CASH->value,
            'amount' => 1000.5,
            'payment_status' => PaymentStatus::VALID->value,
        ]);
        $invoice->recalculateFromPayments();

        // [url, nilai bulat yang WAJIB tampil] — memastikan datanya memang
        // ada di halaman, jadi assertDontSee tidak lolos karena halaman kosong.
        foreach ([
            [route('reports.invoices.index', ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']), 'Rp 22.262.903'],
            [route('reports.payments.index', ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']), 'Rp 1.001'],
            [route('customers.show', $this->customer), 'Rp 22.262.903'],
            [route('customers.show', $this->customer), 'Rp 1.001'],
        ] as [$url, $bulat]) {
            $this->get($url)->assertOk()->assertSee($bulat)->assertDontSee('22.262.903,23')->assertDontSee('1.000,50');
        }

        $this->get(route('invoices.payments.create', $invoice))
            ->assertOk()
            ->assertSee('Rp 22.261.903')
            ->assertDontSee('Rp 22.261.902,73');
    }

    public function test_pratinjau_segmen_tanpa_sen(): void
    {
        $this->loginAsAdmin();
        $this->makeDecemberInvoice();

        $data = $this->getJson(route('customers.package.preview', $this->customer).'?internet_package_id='.$this->dedicated->id)
            ->assertOk()
            ->json();

        $this->assertEquals([4839, 22258065], array_column($data['segments'], 'amount'));
        $this->assertEquals(22262904, $data['total_invoice_periode']);
    }
}
