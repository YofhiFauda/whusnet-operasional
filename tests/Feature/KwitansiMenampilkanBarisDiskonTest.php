<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ADHOC-351 §4.6 — baris Diskon di kwitansi. T4: diskon per TAGIHAN, bukan
 * per pembayaran — cicilan yang belum melunasi tidak boleh mencetaknya.
 */
class KwitansiMenampilkanBarisDiskonTest extends TestCase
{
    use RefreshDatabase;

    protected InternetPackage $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->package = InternetPackage::query()->firstOrFail();
    }

    public function test_bayar_sekali_lunas_mencetak_sub_total_bruto_dan_baris_diskon(): void
    {
        $this->loginAsAdmin();
        $payment = $this->buatPembayaran(subtotal: 150000, discount: 20000, amount: 130000);

        $response = $this->get(route('payments.show', $payment->id));

        $response->assertOk();
        $response->assertSee('Rp 150.000', false); // Sub Total = bruto
        $response->assertSee('- Rp 20.000', false); // baris Diskon
        $response->assertSee('Rp 130.000', false); // Total = dibayar
    }

    public function test_cicilan_belum_lunas_tidak_mencetak_baris_diskon(): void
    {
        $this->loginAsAdmin();
        [$invoice, $cicilan1] = $this->buatCicilan(subtotal: 150000, discount: 20000, cicilanPertama: 50000);

        $response = $this->get(route('payments.show', $cicilan1->id));

        $response->assertOk();
        $response->assertDontSee('- Rp 20.000', false);
    }

    public function test_cicilan_pelunasan_mencetak_baris_diskon(): void
    {
        $this->loginAsAdmin();
        [$invoice, $cicilan1] = $this->buatCicilan(subtotal: 150000, discount: 20000, cicilanPertama: 50000);

        $pelunasan = Payment::create([
            'payment_number' => 'PAY-INV-KWDISK-02',
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'pop_id' => $invoice->pop_id,
            'payment_date' => '2026-08-20',
            'payment_method' => 'cash',
            'amount' => 80000,
            'received_by' => $this->loginAsAdmin()->id,
            'payment_status' => 'valid',
        ]);
        $invoice->refresh()->recalculateFromPayments();

        $response = $this->get(route('payments.show', $pelunasan->id));

        $response->assertOk();
        $response->assertSee('- Rp 20.000', false);
    }

    public function test_diskon_nol_kwitansi_identik_tidak_mencetak_baris_diskon(): void
    {
        $this->loginAsAdmin();
        $payment = $this->buatPembayaran(subtotal: 150000, discount: 0, amount: 150000);

        $response = $this->get(route('payments.show', $payment->id));

        $response->assertOk();
        $response->assertDontSee('>Diskon<', false);
    }

    protected function buatPembayaran(float $subtotal, float $discount, float $amount): Payment
    {
        $invoice = $this->buatInvoice($subtotal, $discount);

        $payment = Payment::create([
            'payment_number' => 'PAY-INV-KWDISK-01',
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'pop_id' => $invoice->pop_id,
            'payment_date' => '2026-08-13',
            'payment_method' => 'cash',
            'amount' => $amount,
            'received_by' => $this->loginAsAdmin()->id,
            'payment_status' => 'valid',
        ]);
        $invoice->refresh()->recalculateFromPayments();

        return $payment;
    }

    /**
     * @return array{0: Invoice, 1: Payment}
     */
    protected function buatCicilan(float $subtotal, float $discount, float $cicilanPertama): array
    {
        $invoice = $this->buatInvoice($subtotal, $discount);

        $cicilan1 = Payment::create([
            'payment_number' => 'PAY-INV-KWDISK-01',
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'pop_id' => $invoice->pop_id,
            'payment_date' => '2026-08-13',
            'payment_method' => 'cash',
            'amount' => $cicilanPertama,
            'received_by' => $this->loginAsAdmin()->id,
            'payment_status' => 'valid',
        ]);
        $invoice->refresh()->recalculateFromPayments();

        return [$invoice, $cicilan1];
    }

    protected function buatInvoice(float $subtotal, float $discount): Invoice
    {
        $pop = Pop::create([
            'code' => 'POP-KWDISK', 'pop_code' => 'KWDK',
            'registration_prefix' => 'C', 'cid_prefix' => 'D',
            'name' => 'Region Kwitansi Diskon', 'type' => 'cabang', 'status' => 'active',
        ]);

        $customer = Customer::create([
            'customer_code' => 'C-KWDISK',
            'full_name' => 'Pelanggan Kwitansi Diskon',
            'primary_phone' => '081200000823',
            'registration_date' => '2026-08-01',
            'status' => 'active',
            'data_completeness_status' => 'siap_billing',
            'pop_id' => $pop->id,
            'internet_package_id' => $this->package->id,
            'address' => 'Jl. Kwitansi Diskon No. 1',
        ]);

        $service = CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $this->package->id,
            'package_name_snapshot' => $this->package->name,
            'download_speed_snapshot' => '20 Mbps',
            'upload_speed_snapshot' => '10 Mbps',
            'monthly_price' => $subtotal,
            'discount' => 0,
            'ppn' => 0,
            'total_monthly_bill' => $subtotal,
            'activation_date' => '2026-08-01',
            'due_date' => '2026-08-10',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        return Invoice::create([
            'invoice_number' => 'INV-KWDISK',
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $this->package->id,
            'billing_period' => '2026-08',
            'issue_date' => '2026-08-01',
            'due_date' => '2026-08-10',
            'subtotal' => $subtotal,
            'discount' => $discount,
            'ppn' => 0,
            'total_amount' => $subtotal - $discount,
            'paid_amount' => 0,
            'remaining_amount' => $subtotal - $discount,
            'invoice_status' => 'belum_dibayar',
        ]);
    }
}
