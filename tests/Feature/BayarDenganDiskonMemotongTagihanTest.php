<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Pop;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ADHOC-351 — admin memberi diskon tagihan bulanan BERSAMA pembayaran
 * (docs/plan/billing/rancangan-diskon-tagihan.md). Menggantikan satu-
 * satunya jalur diskon yang ada sekarang (`customer_service.discount`,
 * permanen di paket) dengan diskon sekali pakai untuk tagihan tertentu.
 */
class BayarDenganDiskonMemotongTagihanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Tanggal dibekukan supaya billing_period '2026-06' = bulan berjalan
        // (tutup buku otomatis mengunci bulan yang sudah lewat).
        $this->travelTo(Carbon::parse('2026-06-20 10:00:00'));
        $this->seed(DatabaseSeeder::class);
        $this->package = InternetPackage::query()->firstOrFail();
    }

    protected InternetPackage $package;

    public function test_bayar_dengan_diskon_memotong_tagihan_dan_mencatat_discount_given(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = Pop::create([
            'code' => 'POP-DISKON-1', 'pop_code' => 'DSK1',
            'registration_prefix' => 'C', 'cid_prefix' => 'D',
            'name' => 'Region Diskon 1', 'type' => 'cabang', 'status' => 'active',
        ]);
        $invoice = $this->createBulananInvoice($pop, 'INV-202606-DSK1', subtotal: 150000, ppn: 0);

        $response = $this->actingAs($admin)->post(route('invoices.payments.store', $invoice->id), [
            'payment_date' => '2026-06-13',
            'payment_method' => 'cash',
            'amount' => 130000,
            'discount' => 20000,
            'discount_reason' => 'Promo akhir bulan',
        ]);

        $response->assertRedirect(route('invoices.show', $invoice->id));
        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'discount' => 20000,
            'total_amount' => 130000,
            'paid_amount' => 130000,
            'remaining_amount' => 0,
            'invoice_status' => 'lunas',
            'discount_reason' => 'Promo akhir bulan',
            'discount_updated_by' => $admin->id,
        ]);

        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'amount' => 130000,
            'discount_given' => 20000,
        ]);
    }

    public function test_bayar_dengan_diskon_dan_ppn_memakai_rumus_yang_sama_dengan_generator_bulanan(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = Pop::create([
            'code' => 'POP-DISKON-2', 'pop_code' => 'DSK2',
            'registration_prefix' => 'C', 'cid_prefix' => 'D',
            'name' => 'Region Diskon 2', 'type' => 'cabang', 'status' => 'active',
        ]);
        // subtotal 150.000, ppn 11%, diskon 20.000
        // setelah_diskon = 130.000 ; ppn_amount = 14.300 ; total = 144.300
        $invoice = $this->createBulananInvoice($pop, 'INV-202606-DSK2', subtotal: 150000, ppn: 11);

        $this->actingAs($admin)->post(route('invoices.payments.store', $invoice->id), [
            'payment_date' => '2026-06-13',
            'payment_method' => 'cash',
            'amount' => 144300,
            'discount' => 20000,
            'discount_reason' => 'Promo PPN',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'discount' => 20000,
            'total_amount' => 144300,
            'invoice_status' => 'lunas',
        ]);
    }

    protected function createBulananInvoice(Pop $pop, string $invoiceNumber, float $subtotal, float $ppn): Invoice
    {
        $package = $this->package;

        $customer = Customer::create([
            'customer_code' => str_replace('INV', 'C', $invoiceNumber),
            'full_name' => 'Pelanggan Diskon Test',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'data_completeness_status' => 'siap_billing',
            'pop_id' => $pop->id,
            'internet_package_id' => $package->id,
            'address' => 'Jl. Diskon Test',
        ]);

        CustomerAddress::create([
            'customer_id' => $customer->id,
            'full_address' => 'Jl. Diskon Test',
            'village' => 'Desa Test',
            'district' => 'Kecamatan Test',
            'city' => 'Kota Test',
            'province' => 'Jawa Timur',
        ]);

        $service = CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $package->id,
            'package_name_snapshot' => $package->name,
            'download_speed_snapshot' => '20 Mbps',
            'upload_speed_snapshot' => '10 Mbps',
            'monthly_price' => $subtotal,
            'discount' => 0,
            'ppn' => $ppn,
            'total_monthly_bill' => $subtotal,
            'activation_date' => '2026-06-01',
            'due_date' => '2026-06-15',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        $afterDiscount = $subtotal;
        $ppnAmount = round($afterDiscount * $ppn / 100, 2);

        return Invoice::create([
            'invoice_number' => $invoiceNumber,
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $package->id,
            'billing_period' => '2026-06',
            'issue_date' => '2026-06-01',
            'due_date' => '2026-06-15',
            'subtotal' => $subtotal,
            'discount' => 0,
            'ppn' => $ppn,
            'total_amount' => round($afterDiscount + $ppnAmount, 2),
            'paid_amount' => 0,
            'remaining_amount' => round($afterDiscount + $ppnAmount, 2),
            'invoice_status' => 'belum_dibayar',
        ]);
    }
}
