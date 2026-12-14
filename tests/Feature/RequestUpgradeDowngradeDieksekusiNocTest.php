<?php

namespace Tests\Feature;

use App\Enums\PackageChangeRequestStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\PackageChangeCategory;
use App\Models\PackageChangeRequest;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use Carbon\Carbon;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Request Upgrade/Downgrade: CS ajukan → List → NOC eksekusi → paket berubah
 * + tagihan dihitung ulang lewat CustomerPackageService::change().
 */
class RequestUpgradeDowngradeDieksekusiNocTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private InternetPackage $paketLama;

    private InternetPackage $paketBaru;

    private User $cs;

    private User $noc;

    protected function setUp(): void
    {
        parent::setUp();

        // September 2026 = 30 hari, tanggal 15 → pembagian prorata deterministik.
        Carbon::setTestNow(Carbon::parse('2026-09-15 10:00:00'));

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->pop = $this->makePop('BBD');

        $this->paketLama = InternetPackage::create([
            'name' => 'Paket A 10 Mbps', 'package_code' => 'PKT-A-10', 'category' => 'Home',
            'package_group' => 'Basic', 'bandwidth_label' => '10 Mbps',
            'download_speed_mbps' => 10, 'upload_speed_mbps' => 10, 'monthly_price' => 150000,
        ]);
        $this->paketBaru = InternetPackage::create([
            'name' => 'Paket B 20 Mbps', 'package_code' => 'PKT-B-20', 'category' => 'Home',
            'package_group' => 'Basic', 'bandwidth_label' => '20 Mbps',
            'download_speed_mbps' => 20, 'upload_speed_mbps' => 20, 'monthly_price' => 250000,
        ]);

        $this->cs = $this->makeRoleUser('customer_service');
        $this->noc = $this->makeRoleUser('noc');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makePop(string $code): Pop
    {
        return Pop::create([
            'name' => 'Region '.$code, 'type' => 'cabang', 'code' => $code.'-PCR',
            'cid_prefix' => $code.'-PCR', 'registration_prefix' => 'REG-'.$code,
        ]);
    }

    private function makeRoleUser(string $roleCode, ?Pop $onlyPop = null): User
    {
        $role = Role::where('code', $roleCode)->firstOrFail();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);

        $scope = UserRoleScope::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => $onlyPop ? 'selected_pop' : 'all_pop',
        ]);

        if ($onlyPop) {
            UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $onlyPop->id]);
        }

        return $user;
    }

    private function makeCustomer(?Pop $pop = null): Customer
    {
        static $seq = 0;
        $seq++;
        $pop ??= $this->pop;

        $customer = Customer::create([
            'full_name' => 'Budi Request '.$seq,
            'primary_phone' => '081234567890',
            'registration_date' => now()->subMonths(2)->toDateString(),
            'pop_id' => $pop->id,
            'internet_package_id' => $this->paketLama->id,
            'status' => 'active',
            'customer_code' => "REG-PCR-{$seq}",
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $this->paketLama->id,
            'package_name_snapshot' => $this->paketLama->name,
            'monthly_price' => 150000,
            'total_monthly_bill' => 150000,
            'activation_date' => now()->subMonths(2)->toDateString(),
            'due_date' => now()->subMonth()->toDateString(),
            'billing_cycle' => 'monthly',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        return $customer->fresh();
    }

    private function makeInvoice(Customer $customer, string $period, float $total = 150000): Invoice
    {
        static $seq = 0;
        $seq++;

        return Invoice::create([
            'invoice_number' => "INV-PCR-{$seq}",
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $customer->customerService->id,
            'internet_package_id' => $this->paketLama->id,
            'billing_period' => $period,
            'issue_date' => Carbon::parse($period.'-01')->toDateString(),
            'due_date' => Carbon::parse($period.'-10')->toDateString(),
            'subtotal' => $total,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => $total,
            'paid_amount' => 0,
            'remaining_amount' => $total,
            'invoice_status' => 'belum_dibayar',
        ]);
    }

    private function submitRequest(Customer $customer, ?InternetPackage $package = null): PackageChangeRequest
    {
        $this->actingAs($this->cs)->post(route('package-change-requests.store', $customer->id), [
            'category_id' => PackageChangeCategory::firstWhere('name', 'Finansial')->id,
            'internet_package_id' => ($package ?? $this->paketBaru)->id,
            'notes' => 'Pelanggan minta upgrade via WA',
        ])->assertSessionHasNoErrors();

        return PackageChangeRequest::query()->where('customer_id', $customer->id)->latest('id')->firstOrFail();
    }

    #[Test]
    public function cs_mengajukan_request_paket_belum_berubah(): void
    {
        $customer = $this->makeCustomer();

        $this->actingAs($this->cs)->get(route('package-change-requests.create', $customer->id))->assertOk();

        $request = $this->submitRequest($customer);

        $this->assertSame(PackageChangeRequestStatus::MENUNGGU, $request->status);
        $this->assertTrue($request->isUpgrade());
        $this->assertSame($this->cs->id, $request->requested_by);
        $this->assertSame($this->paketLama->id, $customer->customerService()->first()->internet_package_id);
    }

    #[Test]
    public function request_masuk_list_noc(): void
    {
        $customer = $this->makeCustomer();
        $this->submitRequest($customer);

        $this->actingAs($this->noc)->get(route('package-change-requests.index'))
            ->assertOk()
            ->assertSee($customer->full_name)
            ->assertSee(route('package-change-requests.execute', PackageChangeRequest::first()->id));
    }

    #[Test]
    public function noc_eksekusi_paket_berubah_dan_tagihan_dihitung_ulang(): void
    {
        $customer = $this->makeCustomer();
        $invoice = $this->makeInvoice($customer, '2026-09');
        $request = $this->submitRequest($customer);

        $this->actingAs($this->noc)->get(route('package-change-requests.show', $request->id))
            ->assertOk()
            ->assertSee('Rincian Tagihan');

        $this->actingAs($this->noc)->post(route('package-change-requests.execute', $request->id))
            ->assertRedirect(route('package-change-requests.show', $request->id))
            ->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame(PackageChangeRequestStatus::DIEKSEKUSI, $request->status);
        $this->assertSame($this->noc->id, $request->handled_by);
        $this->assertNotNull($request->customer_package_change_id);
        $this->assertNull($request->pending_slot);

        $service = $customer->customerService()->first();
        $this->assertSame($this->paketBaru->id, $service->internet_package_id);
        $this->assertSame($this->paketBaru->id, $customer->fresh()->internet_package_id);

        // Hari ganti (15/9) masih paket lama: 5.000×15 + 8.333,33×15 = 200.000.
        $this->assertEqualsWithDelta(200000, (float) $invoice->fresh()->total_amount, 1);
    }

    #[Test]
    public function eksekusi_upgrade_tagihan_lunas_menerbitkan_tagihan_upgrade_paket(): void
    {
        $customer = $this->makeCustomer();
        $invoice = $this->makeInvoice($customer, '2026-09');
        Payment::create([
            'payment_number' => 'PAY-PCR-'.uniqid(),
            'invoice_id' => $invoice->id,
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'payment_date' => now()->toDateString(),
            'payment_method' => PaymentMethod::CASH->value,
            'amount' => 150000,
            'payment_status' => PaymentStatus::VALID->value,
        ]);
        $invoice->recalculateFromPayments();

        $request = $this->submitRequest($customer);
        $this->actingAs($this->noc)->post(route('package-change-requests.execute', $request->id))->assertSessionHasNoErrors();

        $change = $request->fresh()->packageChange;
        $this->assertNotNull($change->surcharge_invoice_id);
        $this->assertEqualsWithDelta(50000, (float) Invoice::find($change->surcharge_invoice_id)->total_amount, 1);
    }

    #[Test]
    public function upgrade_diblok_tunggakan_request_tetap_menunggu(): void
    {
        $customer = $this->makeCustomer();
        $this->makeInvoice($customer, '2026-08');
        $request = $this->submitRequest($customer);

        $this->actingAs($this->noc)
            ->from(route('package-change-requests.show', $request->id))
            ->post(route('package-change-requests.execute', $request->id))
            ->assertRedirect(route('package-change-requests.show', $request->id))
            ->assertSessionHasErrors('request');

        $this->assertSame(PackageChangeRequestStatus::MENUNGGU, $request->fresh()->status);
        $this->assertSame($this->paketLama->id, $customer->customerService()->first()->internet_package_id);
    }

    #[Test]
    public function noc_tolak_wajib_alasan_dan_paket_tetap(): void
    {
        $customer = $this->makeCustomer();
        $request = $this->submitRequest($customer);

        $this->actingAs($this->noc)->post(route('package-change-requests.reject', $request->id), ['handling_note' => ''])
            ->assertSessionHasErrors('handling_note');

        $this->actingAs($this->noc)->post(route('package-change-requests.reject', $request->id), ['handling_note' => 'Kapasitas ODP penuh'])
            ->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame(PackageChangeRequestStatus::DITOLAK, $request->status);
        $this->assertSame('Kapasitas ODP penuh', $request->handling_note);
        $this->assertSame($this->paketLama->id, $customer->customerService()->first()->internet_package_id);
    }

    #[Test]
    public function cs_membatalkan_request_lalu_boleh_ajukan_lagi(): void
    {
        $customer = $this->makeCustomer();
        $request = $this->submitRequest($customer);

        $this->actingAs($this->cs)->post(route('package-change-requests.cancel', $request->id))->assertSessionHasNoErrors();
        $this->assertSame(PackageChangeRequestStatus::DIBATALKAN, $request->fresh()->status);

        $second = $this->submitRequest($customer);
        $this->assertNotSame($request->id, $second->id);
    }

    #[Test]
    public function request_menunggu_kedua_untuk_pelanggan_yang_sama_ditolak(): void
    {
        $customer = $this->makeCustomer();
        $this->submitRequest($customer);

        $this->actingAs($this->cs)->post(route('package-change-requests.store', $customer->id), [
            'category_id' => PackageChangeCategory::firstWhere('name', 'Finansial')->id,
            'internet_package_id' => $this->paketBaru->id,
        ])->assertSessionHasErrors('internet_package_id');

        $this->assertSame(1, PackageChangeRequest::count());
    }

    #[Test]
    public function paket_sama_ditolak(): void
    {
        $customer = $this->makeCustomer();

        $this->actingAs($this->cs)->post(route('package-change-requests.store', $customer->id), [
            'category_id' => PackageChangeCategory::firstWhere('name', 'Finansial')->id,
            'internet_package_id' => $this->paketLama->id,
        ])->assertSessionHasErrors('internet_package_id');
    }

    #[Test]
    public function eksekusi_kedua_ditolak_sudah_diproses(): void
    {
        $customer = $this->makeCustomer();
        $request = $this->submitRequest($customer);

        $this->actingAs($this->noc)->post(route('package-change-requests.execute', $request->id))->assertSessionHasNoErrors();
        $this->actingAs($this->noc)->post(route('package-change-requests.execute', $request->id))->assertSessionHasErrors('request');
    }

    #[Test]
    public function cs_tidak_bisa_eksekusi_dan_noc_tidak_bisa_mengajukan(): void
    {
        $customer = $this->makeCustomer();
        $request = $this->submitRequest($customer);

        $this->actingAs($this->cs)->post(route('package-change-requests.execute', $request->id))->assertForbidden();
        $this->actingAs($this->noc)->post(route('package-change-requests.store', $customer->id), [
            'category_id' => PackageChangeCategory::firstWhere('name', 'Finansial')->id,
            'internet_package_id' => $this->paketBaru->id,
        ])->assertForbidden();
    }

    #[Test]
    public function tombol_ajukan_request_di_list_dan_cari_pelanggan(): void
    {
        $customer = $this->makeCustomer();
        $luarScope = $this->makeCustomer($this->makePop('SMN'));
        $tanpaLayanan = Customer::create([
            'full_name' => 'Budi Request Tanpa Layanan', 'primary_phone' => '0812', 'pop_id' => $this->pop->id,
            'registration_date' => now()->toDateString(),
            'status' => 'active', 'customer_code' => 'REG-PCR-NOSVC',
        ]);

        $csPopIni = $this->makeRoleUser('customer_service', $this->pop);

        $this->actingAs($csPopIni)->get(route('package-change-requests.index'))
            ->assertOk()
            ->assertSee(route('package-change-requests.pick-customer'));

        $this->actingAs($csPopIni)->get(route('package-change-requests.pick-customer', ['q' => 'Budi Request']))
            ->assertOk()
            ->assertSee($customer->full_name)
            ->assertSee(route('package-change-requests.create', $customer->id))
            ->assertDontSee($luarScope->full_name)
            ->assertDontSee($tanpaLayanan->full_name);

        // Sudah ada request menunggu → link ke request itu, bukan tombol Pilih.
        $request = $this->submitRequest($customer);
        $this->actingAs($csPopIni)->get(route('package-change-requests.pick-customer', ['q' => $customer->full_name]))
            ->assertSee(route('package-change-requests.show', $request->id))
            ->assertDontSee(route('package-change-requests.create', $customer->id));

        // NOC (tanpa .create) tidak dapat tombol maupun halaman cari.
        $this->actingAs($this->noc)->get(route('package-change-requests.index'))
            ->assertDontSee(route('package-change-requests.pick-customer'));
        $this->actingAs($this->noc)->get(route('package-change-requests.pick-customer'))->assertForbidden();
    }

    #[Test]
    public function quick_hub_list_pelanggan_punya_tombol_request_paket(): void
    {
        $customer = $this->makeCustomer();

        $this->actingAs($this->cs)->get(route('customers.index'))
            ->assertOk()
            ->assertSee('data-package-request-url="'.route('package-change-requests.create', $customer->id).'"', false)
            ->assertSee('triggerPackageRequestFromHub()', false);

        $this->actingAs($this->noc)->get(route('customers.index'))
            ->assertOk()
            ->assertDontSee('triggerPackageRequestFromHub()', false);
    }

    #[Test]
    public function noc_luar_pop_scope_tidak_melihat_request(): void
    {
        $customer = $this->makeCustomer();
        $request = $this->submitRequest($customer);

        $nocLain = $this->makeRoleUser('noc', $this->makePop('SMN'));

        $this->actingAs($nocLain)->get(route('package-change-requests.show', $request->id))->assertNotFound();
        $this->actingAs($nocLain)->post(route('package-change-requests.execute', $request->id))->assertNotFound();
        $this->actingAs($nocLain)->get(route('package-change-requests.index'))->assertOk()->assertDontSee($customer->full_name);
    }
}
