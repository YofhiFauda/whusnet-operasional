<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\ManualInvoiceCategory;
use App\Enums\ScopeType;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Struk/kwitansi pembayaran (payments.receipt) — tombol "Cetak Struk" di Modal
 * Hub List Pelanggan sebelumnya tidak punya backend sama sekali.
 *
 * Struk memuat identitas pelanggan + nominal, jadi wajib tunduk Region scope:
 * ID pembayaran yang ketebak tidak boleh membocorkan data region lain.
 */
class PaymentReceiptPrintTest extends TestCase
{
    use RefreshDatabase;

    protected InternetPackage $package;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->package = InternetPackage::query()->firstOrFail();
    }

    public function test_receipt_shows_payment_and_customer_data(): void
    {
        $this->loginAsAdmin();
        $pop = $this->createPop('POP-RCP-1', 'RCP1', 'Region Struk 1');
        $payment = $this->createPayment($pop, 'INV-202606-9001', 'PAY-202606-9001');

        $response = $this->get(route('payments.receipt', $payment->id));

        $response->assertStatus(200);
        // No. Dokumen di kertas = CID pelanggan, bukan nomor pembayaran.
        $response->assertSee($payment->customer->customer_code, false);
        $response->assertSee('Customer Struk Test', false);
        // Nominal dibayar diformat rupiah tanpa desimal.
        $response->assertSee('Rp 75.000', false);
    }

    /**
     * Kwitansi cetak fisik staf dicetak di atas kertas NCR 2-ply blangko
     * polos (9,5×5,5 inci, bukan A4/roll thermal) — `@page` wajib mengunci
     * ukuran itu, bukan diserahkan ke default browser/printer.
     */
    public function test_struk_menggunakan_ukuran_kertas_ncr(): void
    {
        $this->loginAsAdmin();
        $pop = $this->createPop('POP-RCP-PG', 'RCPG', 'Region Struk Page');
        $payment = $this->createPayment($pop, 'INV-202606-9010', 'PAY-202606-9010');

        $response = $this->get(route('payments.receipt', $payment->id));

        $response->assertStatus(200);
        // Lebar (9.5in) > tinggi (5.5in) — persegi panjang landscape ~16:9,
        // sama seperti bentuk fisik continuous form 1/2 part-nya.
        $response->assertSee('size: 9.5in 5.5in;', false);
        // Jarak ke tepi kertas pindah ke lembarnya sendiri, bukan hilang.
        $response->assertSee('padding: 4mm 4mm', false);
    }

    public function test_receipt_blocked_for_user_outside_pop_scope(): void
    {
        $popLain = $this->createPop('POP-RCP-2', 'RCP2', 'Region Struk 2');
        $payment = $this->createPayment($popLain, 'INV-202606-9002', 'PAY-202606-9002');

        // Admin yang scope-nya cuma Region lain — punya payments.view tapi bukan Region ini.
        $role = Role::where('name', 'Admin')->firstOrFail();
        $popSendiri = $this->createPop('POP-RCP-3', 'RCP3', 'Region Struk 3');
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $user->pops()->attach($popSendiri->id);
        $scope = UserRoleScope::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::SELECTED_POP,
        ]);
        UserRoleScopeTarget::create([
            'user_role_scope_id' => $scope->id,
            'pop_id' => $popSendiri->id,
        ]);

        $response = $this->actingAs($user)->get(route('payments.receipt', $payment->id));

        $response->assertForbidden();
    }

    public function test_receipt_shows_dynamic_item_description_for_different_invoice_types(): void
    {
        $this->loginAsAdmin();
        $pop = $this->createPop('POP-DYN-1', 'DYN1', 'Region Dynamic Test');

        // 1. Bulanan
        $pBulanan = $this->createPayment($pop, 'INV-202606-B001', 'PAY-202606-B001');
        $resBulanan = $this->get(route('payments.receipt', $pBulanan->id));
        $resBulanan->assertSee('Pembayaran Layanan Internet Bulan Juni (Cicilan Ke-1)');

        // 2. Awal (Aktivasi)
        $pAwal = $this->createPayment($pop, 'INV-202606-A001', 'PAY-202606-A001');
        $invAwal = $pAwal->invoice;
        $invAwal->invoice_type = InvoiceType::AWAL;
        $invAwal->paid_amount = 150000;
        $invAwal->remaining_amount = 0;
        $invAwal->invoice_status = InvoiceStatus::LUNAS;
        $invAwal->save();
        $pAwal->amount = 150000;
        $pAwal->save();
        $resAwal = $this->get(route('payments.receipt', $pAwal->id));
        $resAwal->assertSee('Pembayaran Biaya Aktivasi Layanan (Pelunasan)');

        // 3. Manual - Perbaikan
        $pPerbaikan = $this->createPayment($pop, 'INV-202606-M001', 'PAY-202606-M001');
        $invPerbaikan = $pPerbaikan->invoice;
        $invPerbaikan->invoice_type = InvoiceType::MANUAL;
        $invPerbaikan->manual_category = ManualInvoiceCategory::PERBAIKAN;
        $invPerbaikan->description = 'Ganti Adaptor';
        $invPerbaikan->paid_amount = 150000;
        $invPerbaikan->remaining_amount = 0;
        $invPerbaikan->invoice_status = InvoiceStatus::LUNAS;
        $invPerbaikan->save();
        $pPerbaikan->amount = 150000;
        $pPerbaikan->save();
        $resPerbaikan = $this->get(route('payments.receipt', $pPerbaikan->id));
        $resPerbaikan->assertSee('Pembayaran Tagihan Perbaikan (Ganti Adaptor) (Pelunasan)');

        // 4. Manual - Lainnya (Denda Putus Langganan / Over Kabel)
        $pLainnya = $this->createPayment($pop, 'INV-202606-M002', 'PAY-202606-M002');
        $invLainnya = $pLainnya->invoice;
        $invLainnya->invoice_type = InvoiceType::MANUAL;
        $invLainnya->manual_category = ManualInvoiceCategory::LAINNYA;
        $invLainnya->manual_subtype_name = 'Denda Putus Langganan';
        $invLainnya->paid_amount = 150000;
        $invLainnya->remaining_amount = 0;
        $invLainnya->invoice_status = InvoiceStatus::LUNAS;
        $invLainnya->save();
        $pLainnya->amount = 150000;
        $pLainnya->save();
        $resLainnya = $this->get(route('payments.receipt', $pLainnya->id));
        $resLainnya->assertSee('Pembayaran Tagihan Denda Putus Langganan (Pelunasan)');
    }

    protected function createPop(string $code, string $popCode, string $name): Pop
    {
        return Pop::create([
            'code' => $code,
            'pop_code' => $popCode,
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => $name,
            'type' => 'cabang',
            'status' => 'active',
        ]);
    }

    protected function createPayment(Pop $pop, string $invoiceNumber, string $paymentNumber): Payment
    {
        $customer = Customer::create([
            'customer_code' => str_replace('INV', 'C', $invoiceNumber),
            'full_name' => 'Customer Struk Test',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'data_completeness_status' => 'siap_billing',
            'pop_id' => $pop->id,
            'internet_package_id' => $this->package->id,
            'address' => 'Jl. Struk Test',
        ]);

        $service = CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $this->package->id,
            'package_name_snapshot' => 'Paket Test 20 Mbps',
            'download_speed_snapshot' => '20 Mbps',
            'upload_speed_snapshot' => '10 Mbps',
            'monthly_price' => 150000,
            'discount' => 0,
            'ppn' => 0,
            'total_monthly_bill' => 150000,
            'activation_date' => '2026-06-01',
            'due_date' => '2026-06-15',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        $invoice = Invoice::create([
            'invoice_number' => $invoiceNumber,
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $this->package->id,
            'billing_period' => '2026-06',
            'issue_date' => '2026-06-01',
            'due_date' => '2026-06-15',
            'subtotal' => 150000,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => 150000,
            'paid_amount' => 75000,
            'remaining_amount' => 75000,
            'invoice_status' => 'sebagian',
        ]);

        return Payment::create([
            'payment_number' => $paymentNumber,
            'invoice_id' => $invoice->id,
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'payment_date' => '2026-06-13',
            'payment_method' => 'cash',
            'amount' => 75000,
            'received_by' => null,
            'payment_status' => 'valid',
        ]);
    }
}
