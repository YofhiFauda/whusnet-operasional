<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceListTest extends TestCase
{
    use RefreshDatabase;

    protected InternetPackage $package;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->package = InternetPackage::query()->firstOrFail();
    }

    public function test_invoice_list_can_be_filtered_by_pop_period_status_and_customer(): void
    {
        $owner = User::where('email', 'owner@whusnet.net')->firstOrFail();
        $popA = $this->createPop('POP-A', 'PONA', 'Region A');
        $popB = $this->createPop('POP-B', 'PONB', 'Region B');

        $invoiceA = $this->createInvoice($popA, 'Ahmad Invoice Filter', 'INV-202606-9001', '2026-06', 'belum_dibayar');
        $invoiceB = $this->createInvoice($popB, 'Budi Invoice Filter', 'INV-202607-9002', '2026-07', 'lunas');

        $response = $this->actingAs($owner)->get(route('invoices.index', [
            'pop_id' => $popA->id,
            'billing_period' => '2026-06',
            'status' => 'belum_dibayar',
            'search' => 'Ahmad',
        ]));

        $response->assertOk();
        $response->assertSee($invoiceA->invoice_number);
        $response->assertSee('Ahmad Invoice Filter');
        $response->assertDontSee($invoiceB->invoice_number);
        $response->assertDontSee('Budi Invoice Filter');
    }

    public function test_dropdown_filter_pop_hanya_menampilkan_pop_bertipe_cabang(): void
    {
        $owner = $this->loginAsAdmin();
        $cabang = $this->createPop('REGION', 'PCBG', 'Region Filter Test');
        $pusat = Pop::create([
            'code' => 'POP-PUSAT', 'pop_code' => 'PPST', 'registration_prefix' => 'E', 'cid_prefix' => 'E',
            'name' => 'Pusat Filter Test', 'type' => 'pusat', 'status' => 'active',
        ]);
        $miniPop = Pop::create([
            'code' => 'POP-MINI', 'pop_code' => 'PMNI', 'registration_prefix' => 'F', 'cid_prefix' => 'F',
            'name' => 'Mini Filter Test', 'type' => 'mini_pop', 'parent_id' => $cabang->id, 'status' => 'active',
        ]);

        $response = $this->actingAs($owner)->get(route('invoices.index'));

        $response->assertOk();
        $response->assertSee('Region Filter Test');
        $response->assertDontSee('Pusat Filter Test');
        $response->assertDontSee('Mini Filter Test');
    }

    public function test_admin_cabang_only_sees_assigned_pop_invoices(): void
    {
        $role = Role::where('name', 'Region Admin')->firstOrFail();
        $adminCabang = User::factory()->create([
            'status' => 'active',
            'role_id' => $role->id,
        ]);

        $popA = $this->createPop('POP-A', 'PONA', 'Region A');
        $popB = $this->createPop('POP-B', 'PONB', 'Region B');
        $adminCabang->pops()->attach($popA->id);

        $userScope = UserRoleScope::create([
            'user_id' => $adminCabang->id,
            'role_id' => $role->id,
            'scope_type' => 'selected_pop',
        ]);

        UserRoleScopeTarget::create([
            'user_role_scope_id' => $userScope->id,
            'pop_id' => $popA->id,
        ]);

        $invoiceA = $this->createInvoice($popA, 'Customer Region Sendiri', 'INV-202606-9101', '2026-06', 'belum_dibayar');
        $invoiceB = $this->createInvoice($popB, 'Customer Region Lain', 'INV-202606-9102', '2026-06', 'belum_dibayar');

        $response = $this->actingAs($adminCabang)->get(route('invoices.index'));

        $response->assertOk();
        $response->assertSee($invoiceA->invoice_number);
        $response->assertSee('Customer Region Sendiri');
        $response->assertDontSee($invoiceB->invoice_number);
        $response->assertDontSee('Customer Region Lain');

        $detailResponse = $this->actingAs($adminCabang)->get(route('invoices.show', $invoiceB->id));
        $detailResponse->assertForbidden();
    }

    public function test_invoice_detail_displays_customer_package_total_and_status(): void
    {
        $owner = User::where('email', 'owner@whusnet.net')->firstOrFail();
        $pop = $this->createPop('POP-C', 'PONC', 'Region C');
        $invoice = $this->createInvoice($pop, 'Detail Invoice Customer', 'INV-202608-9201', '2026-08', 'sebagian');

        $response = $this->actingAs($owner)->get(route('invoices.show', $invoice->id));

        $response->assertOk();
        $response->assertSee($invoice->invoice_number);
        $response->assertSee('Detail Invoice Customer');
        $response->assertSee($invoice->customerService->package_name_snapshot);
        $response->assertSee('Tidak dikenakan'); // ppn=0 maka tampil "Tidak dikenakan"
        $response->assertSee('150.000');
        $response->assertSee('Sebagian');

        // Type B architecture & print controls assertions
        $response->assertSee('Detail Tagihan');
        $response->assertSee('Cetak Invoice A4 (PDF)');
        $response->assertSee('window.print()', false);
        $response->assertSee('printDropdownBtn');
        $response->assertSee('FAKTUR INVOICE / KWITANSI');
        $response->assertSee('Rincian Kalkulasi Biaya');

        // Tombol kembali dan breadcrumb harus mengarah ke /invoices/belum-lunas, bukan query semua tagihan (/invoices)
        $response->assertSee(route('invoices.belum-lunas'));
        $response->assertDontSee('href="'.route('invoices.index').'"', false);
    }

    public function test_invoice_detail_back_button_defaults_to_belum_lunas_and_preserves_referrer_filter(): void
    {
        $owner = User::where('email', 'owner@whusnet.net')->firstOrFail();
        $pop = $this->createPop('POP-BACK', 'PNBK', 'Region Back');
        $invoice = $this->createInvoice($pop, 'Customer Back', 'INV-202608-9210', '2026-08', 'belum_dibayar');

        // 1. Default fallback tanpa referrer harus ke /invoices/belum-lunas
        $response = $this->actingAs($owner)->get(route('invoices.show', $invoice->id));
        $response->assertOk();
        $response->assertSee('href="'.route('invoices.belum-lunas').'"', false);
        $response->assertDontSee('href="'.route('invoices.index').'"', false);

        // 2. Jika perujuk adalah list tagihan belum lunas dengan query filter, pertahankan query tersebut
        $filteredUrl = route('invoices.belum-lunas', ['search' => 'Customer Back', 'pop_id' => $pop->id]);
        $responseWithReferer = $this->actingAs($owner)
            ->from($filteredUrl)
            ->get(route('invoices.show', $invoice->id));
        $responseWithReferer->assertOk();
        $responseWithReferer->assertSee('href="'.e($filteredUrl).'"', false);
    }

    public function test_invoice_list_lunas_shows_only_lunas(): void
    {
        $owner = User::where('email', 'owner@whusnet.net')->firstOrFail();
        $pop = $this->createPop('POP-C', 'PONC', 'Region C');
        $invoiceLunas = $this->createInvoice($pop, 'Customer Lunas', 'INV-202608-9202', '2026-08', 'lunas');
        $invoiceBelumLunas = $this->createInvoice($pop, 'Customer Belum Lunas', 'INV-202608-9203', '2026-08', 'belum_dibayar');

        $response = $this->actingAs($owner)->get(route('invoices.lunas'));

        $response->assertOk();
        $response->assertSee('Customer Lunas');
        $response->assertDontSee('Customer Belum Lunas');
    }

    public function test_invoice_list_belum_lunas_shows_only_unpaid_or_partial(): void
    {
        $owner = User::where('email', 'owner@whusnet.net')->firstOrFail();
        $pop = $this->createPop('POP-C', 'PONC', 'Region C');
        $invoiceLunas = $this->createInvoice($pop, 'Customer Lunas', 'INV-202608-9202', '2026-08', 'lunas');
        $invoiceBelumLunas = $this->createInvoice($pop, 'Customer Belum Lunas', 'INV-202608-9203', '2026-08', 'belum_dibayar');
        $invoiceSebagian = $this->createInvoice($pop, 'Customer Sebagian', 'INV-202608-9204', '2026-08', 'sebagian');

        $response = $this->actingAs($owner)->get(route('invoices.belum-lunas'));

        $response->assertOk();
        $response->assertDontSee('Customer Lunas');
        $response->assertSee('Customer Belum Lunas');
        $response->assertSee('Customer Sebagian');
    }

    public function test_invoice_number_is_colored_red_if_customer_has_piutang_and_blue_for_normal_current_month(): void
    {
        $this->travelTo(now()->parse('2026-09-25'));
        $owner = User::where('email', 'owner@whusnet.net')->firstOrFail();
        $pop = $this->createPop('POP-D', 'POND', 'Region D');

        // Customer 1: Hanya punya tagihan bulan ini (2026-09) -> No Piutang -> Biru (text-sky-700)
        $invoiceBulanIni = $this->createInvoice($pop, 'Pelanggan Normal', 'INV-202609-0001', '2026-09', 'belum_dibayar');

        // Customer 2: Punya tagihan bulan lalu (2026-08) belum lunas -> Piutang -> Merah (text-rose-600)
        $invoicePiutang = $this->createInvoice($pop, 'Pelanggan Nunggak', 'INV-202608-0002', '2026-08', 'belum_dibayar');

        $response = $this->actingAs($owner)->get(route('invoices.index'));

        $response->assertOk();
        // Cek bahwa invoice piutang (INV-202608-0002) memiliki class text-rose-600 (merah)
        $response->assertSeeInOrder([
            'text-rose-600',
            $invoicePiutang->invoice_number,
        ], false);

        // Cek bahwa invoice normal bulan ini (INV-202609-0001) memiliki class text-sky-700 (biru)
        $response->assertSeeInOrder([
            'text-sky-700',
            $invoiceBulanIni->invoice_number,
        ], false);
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

    protected function createInvoice(Pop $pop, string $customerName, string $invoiceNumber, string $period, string $status): Invoice
    {
        $customer = Customer::create([
            'customer_code' => str_replace('INV', 'C', $invoiceNumber),
            'full_name' => $customerName,
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'data_completeness_status' => 'siap_billing',
            'pop_id' => $pop->id,
            'internet_package_id' => $this->package->id,
            'address' => 'Jl. Test Invoice',
        ]);

        CustomerAddress::create([
            'customer_id' => $customer->id,
            'full_address' => 'Jl. Test Invoice',
            'village' => 'Desa Test',
            'district' => 'Kecamatan Test',
            'city' => 'Kota Test',
            'province' => 'Jawa Timur',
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

        $paidAmount = $status === 'lunas' ? 150000 : ($status === 'sebagian' ? 50000 : 0);

        return Invoice::create([
            'invoice_number' => $invoiceNumber,
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $this->package->id,
            'billing_period' => $period,
            'issue_date' => "{$period}-01",
            'due_date' => "{$period}-15",
            'subtotal' => 150000,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => 150000,
            'paid_amount' => $paidAmount,
            'remaining_amount' => 150000 - $paidAmount,
            'invoice_status' => $status,
        ]);
    }
}
