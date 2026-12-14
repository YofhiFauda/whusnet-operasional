<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Services\PaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ADHOC-351 — aturan K1/K3/K5/K8 + rollback & audit diskon tagihan saat
 * pembayaran. Satu file, beberapa gejala — semuanya berputar di
 * `InvoiceDiscountService` + jalur `PaymentService::record()`.
 */
class DiskonTagihanAturanTest extends TestCase
{
    use RefreshDatabase;

    protected InternetPackage $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-20 10:00:00'));
        $this->seed(DatabaseSeeder::class);
        $this->package = InternetPackage::query()->firstOrFail();
    }

    public function test_diskon_ditolak_setelah_ada_pembayaran_valid(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->createPop('POP-K1');
        $invoice = $this->createInvoice($pop, 'INV-202606-K1', 'bulanan', '2026-06');

        Payment::create([
            'payment_number' => 'PAY-INV-202606-K1',
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'pop_id' => $pop->id,
            'payment_date' => '2026-06-13',
            'payment_method' => 'cash',
            'amount' => 50000,
            'received_by' => $admin->id,
            'payment_status' => 'valid',
        ]);
        $invoice->recalculateFromPayments();

        $response = $this->actingAs($admin)->post(route('invoices.payments.store', $invoice->id), [
            'payment_date' => '2026-06-14',
            'payment_method' => 'cash',
            'amount' => 50000,
            'discount' => 10000,
            'discount_reason' => 'Coba setelah dicicil',
        ]);

        $response->assertSessionHasErrors('discount');
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'discount' => 0]);
        $this->assertEquals(1, Payment::count());
    }

    public function test_diskon_ditolak_selain_tagihan_bulanan(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->createPop('POP-K3');
        $invoice = $this->createInvoice($pop, 'INV-202606-K3', 'awal', '2026-06');

        $response = $this->actingAs($admin)->post(route('invoices.payments.store', $invoice->id), [
            'payment_date' => '2026-06-13',
            'payment_method' => 'cash',
            'amount' => 140000,
            'discount' => 10000,
            'discount_reason' => 'Coba di tagihan awal',
        ]);

        $response->assertSessionHasErrors('discount');
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'discount' => 0]);
    }

    public function test_diskon_tanpa_permission_invoices_update_ditolak_403(): void
    {
        // Pop Admin sengaja dipilih: punya `payments.create` (lolos gerbang
        // route, jadi request sampai ke guard K5 di controller) TAPI TIDAK
        // punya `invoices.update` — Helpdesk juga tidak punya `invoices.update`,
        // tapi juga tidak punya `payments.create` sama sekali, sehingga
        // ditolak lebih dulu oleh middleware route dan guard K5 di
        // controller tidak pernah tereksekusi (test lolos walau guard K5
        // dimatikan — kosmetik, ketahuan lewat mutation test ADHOC-351).
        $role = Role::where('name', 'Region Admin')->firstOrFail();
        $popAdmin = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $this->giveAllPopScope($popAdmin);
        $pop = $this->createPop('POP-K5');
        $invoice = $this->createInvoice($pop, 'INV-202606-K5', 'bulanan', '2026-06');

        $response = $this->actingAs($popAdmin)->post(route('invoices.payments.store', $invoice->id), [
            'payment_date' => '2026-06-13',
            'payment_method' => 'cash',
            'amount' => 140000,
            'discount' => 10000,
            'discount_reason' => 'Helpdesk coba kasih diskon',
        ]);

        $response->assertForbidden();
        $this->assertEquals(0, Payment::count());
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'discount' => 0]);
    }

    public function test_diskon_seratus_persen_ditolak_arahkan_ke_bebaskan_tagihan_periode(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->createPop('POP-K8');
        $invoice = $this->createInvoice($pop, 'INV-202606-K8', 'bulanan', '2026-06');

        // amount sengaja > 0 (nominal valid) — supaya error yang muncul
        // murni dari guard K8 (discount == subtotal), bukan tertolong
        // guard lain (`PaymentObserver` menolak nominal <= 0 duluan, yang
        // dulu bikin test ini lolos walau guard K8 dimatikan — kosmetik).
        $response = $this->actingAs($admin)->post(route('invoices.payments.store', $invoice->id), [
            'payment_date' => '2026-06-13',
            'payment_method' => 'cash',
            'amount' => 1,
            'discount' => 150000,
            'discount_reason' => 'Coba bebas 100%',
        ]);

        $response->assertSessionHasErrors('discount');
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'discount' => 0]);
        $this->assertEquals(0, Payment::count());
    }

    public function test_diskon_di_rollback_saat_payment_gagal_disimpan(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->createPop('POP-ROLLBACK');
        $invoice = $this->createInvoice($pop, 'INV-202606-RB', 'bulanan', '2026-06');

        // Nominal <= 0 ditolak PaymentObserver — diskon yang sudah diterapkan
        // di dalam transaksi yang sama harus ikut batal (tidak ada payment
        // yatim atau diskon yang "nyangkut" tanpa payment-nya).
        $this->expectException(\InvalidArgumentException::class);

        app(PaymentService::class)->record($invoice, [
            'payment_date' => '2026-06-13',
            'amount' => 0,
            'use_balance_amount' => 0,
            'payment_method' => 'cash',
            'discount' => 10000,
            'discount_reason' => 'Akan gagal',
        ], null);

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'discount' => 0]);
        $this->assertEquals(0, Payment::count());
    }

    public function test_diskon_tercatat_di_audit_log_dengan_nilai_lama_baru_dan_pelaku(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->createPop('POP-AUDIT');
        $invoice = $this->createInvoice($pop, 'INV-202606-AUDIT', 'bulanan', '2026-06');

        $this->actingAs($admin)->post(route('invoices.payments.store', $invoice->id), [
            'payment_date' => '2026-06-13',
            'payment_method' => 'cash',
            'amount' => 140000,
            'discount' => 10000,
            'discount_reason' => 'Promo audit',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Invoice::class,
            'auditable_id' => $invoice->id,
            'action' => 'update',
            'user_id' => $admin->id,
        ]);

        // recalculateFromPayments() sesudahnya menulis baris 'update' KEDUA
        // (paid_amount/remaining_amount/invoice_status) — bukan baris yang
        // mengubah diskon. Cari baris yang field berubahnya memuat 'discount'.
        $log = AuditLog::where('auditable_type', Invoice::class)
            ->where('auditable_id', $invoice->id)
            ->where('action', 'update')
            ->get()
            ->first(fn ($row) => array_key_exists('discount', $row->new_values ?? []));

        $this->assertNotNull($log);
        $this->assertEquals(0, (float) $log->old_values['discount']);
        $this->assertEquals(10000, (float) $log->new_values['discount']);
    }

    protected function createPop(string $suffix): Pop
    {
        return Pop::create([
            'code' => "Region-{$suffix}", 'pop_code' => substr($suffix, 0, 4),
            'registration_prefix' => 'C', 'cid_prefix' => 'D',
            'name' => "Region {$suffix}", 'type' => 'cabang', 'status' => 'active',
        ]);
    }

    protected function createInvoice(Pop $pop, string $invoiceNumber, string $invoiceType, string $billingPeriod): Invoice
    {
        $customer = Customer::create([
            'customer_code' => str_replace('INV', 'C', $invoiceNumber),
            'full_name' => 'Pelanggan Diskon Aturan',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'data_completeness_status' => 'siap_billing',
            'pop_id' => $pop->id,
            'internet_package_id' => $this->package->id,
            'address' => 'Jl. Diskon Aturan',
        ]);

        CustomerAddress::create([
            'customer_id' => $customer->id,
            'full_address' => 'Jl. Diskon Aturan',
            'village' => 'Desa Test',
            'district' => 'Kecamatan Test',
            'city' => 'Kota Test',
            'province' => 'Jawa Timur',
        ]);

        $service = CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $this->package->id,
            'package_name_snapshot' => $this->package->name,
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

        return Invoice::create([
            'invoice_number' => $invoiceNumber,
            'invoice_type' => $invoiceType,
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $this->package->id,
            'billing_period' => $billingPeriod,
            'issue_date' => '2026-06-01',
            'due_date' => '2026-06-15',
            'subtotal' => 150000,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => 150000,
            'paid_amount' => 0,
            'remaining_amount' => 150000,
            'invoice_status' => 'belum_dibayar',
        ]);
    }
}
