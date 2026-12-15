<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\IsolationAdminDecision;
use App\Enums\IsolationCaseStatus;
use App\Enums\IsolationPaymentClaimStatus;
use App\Enums\IsolationTriggerType;
use App\Events\IsolationCaseReadyForExecution;
use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerService;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\IsolationCase;
use App\Models\IsolationPaymentClaim;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use App\Models\Village;
use App\Services\IsolationCaseService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\InternetPackageSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PonorogoRegionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SubscriptionStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Klaim Bayar NOC (docs/superpowers/specs/2026-11-30-klaim-bayar-noc-isolir-design.md):
 * pelanggan isolir bayar di luar jam kerja admin → NOC catat + aktifkan,
 * uang baru sah setelah admin approve; tolak → isolir lagi.
 */
class NocPaymentClaimTest extends TestCase
{
    use RefreshDatabase;

    protected Pop $pop;

    protected InternetPackage $package;

    protected User $adminUser;

    protected User $nocUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(SubscriptionStatusSeeder::class);
        $this->seed(InternetPackageSeeder::class);
        $this->seed(PonorogoRegionSeeder::class);

        $this->travelTo(now()->parse('2026-09-25 21:00'));

        $this->pop = $this->makePop('PNO');
        $this->package = InternetPackage::first();
        $this->adminUser = $this->makeRoleUser('Admin');
        $this->nocUser = $this->makeRoleUser('NOC');
    }

    protected function makePop(string $code): Pop
    {
        return Pop::create([
            'name' => 'Region '.$code,
            'code' => $code.'-01',
            'pop_code' => $code,
            'cid_prefix' => substr($code, 0, 1),
            'type' => 'branch',
            'status' => 'active',
        ]);
    }

    protected function makeRoleUser(string $roleName, ?Pop $onlyPop = null): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);

        $scope = UserRoleScope::create([
            'user_id' => $user->id,
            'role_id' => $user->role_id,
            'scope_type' => $onlyPop ? 'selected_pop' : 'all_pop',
        ]);

        if ($onlyPop) {
            UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $onlyPop->id]);
        }

        return $user;
    }

    /**
     * Pelanggan terisolir dengan satu tagihan Rp100.000 jatuh tempo + kasus SUSPENDED.
     *
     * @return array{0: Customer, 1: Invoice, 2: IsolationCase}
     */
    protected function suspendedCustomer(): array
    {
        $city = City::query()->where('name', 'Ponorogo')->firstOrFail();
        $district = District::query()->where('city_id', $city->id)->firstOrFail();
        $village = Village::query()->where('district_id', $district->id)->firstOrFail();

        static $seq = 0;
        $seq++;

        $customer = Customer::create([
            'customer_code' => 'NC'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT),
            'cid' => 'P00NC'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT),
            'full_name' => 'Pelanggan Klaim '.$seq,
            'gender' => 'Laki-laki',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'pop_id' => $this->pop->id,
            'city_id' => $city->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'internet_package_id' => $this->package->id,
            'address' => 'Jl. Diponegoro No. 10',
            'data_completeness_status' => 'siap_billing',
        ]);

        CustomerAddress::create([
            'customer_id' => $customer->id,
            'full_address' => 'Jl. Diponegoro No. 10',
            'city_id' => $city->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
        ]);

        $service = CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $this->package->id,
            'package_name_snapshot' => $this->package->name,
            'service_status' => 'aktif',
            'billing_status' => 'active',
            'monthly_price' => $this->package->monthly_price,
            'total_monthly_bill' => $this->package->monthly_price,
            'billing_cycle' => 'monthly',
        ]);

        $invoice = Invoice::create([
            'invoice_number' => 'INV-NC-'.$customer->id,
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $this->package->id,
            'billing_period' => '2026-08',
            'issue_date' => '2026-08-01',
            'due_date' => '2026-08-10',
            'subtotal' => 100000,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
            'invoice_status' => InvoiceStatus::BELUM_DIBAYAR->value,
        ]);

        $cases = app(IsolationCaseService::class);
        $case = $cases->createOrSyncCase($service, IsolationTriggerType::OVERDUE_BILLING);
        $cases->setAdminDecision($case, IsolationAdminDecision::EXECUTE, $this->adminUser, null);

        $customer->update(['status' => 'suspended']);
        $service->update(['service_status' => 'isolir']);
        $case = $cases->markIsolationSucceeded($service->fresh(), $this->nocUser);

        return [$customer->fresh(), $invoice->fresh(), $case->fresh()];
    }

    /** @return array<string, mixed> */
    protected function claimPayload(array $overrides = []): array
    {
        return array_merge([
            'amount' => 100000,
            'payment_method' => 'cash',
            'received_at' => '2026-09-25 20:30',
            'notes' => 'Bayar tunai ke NOC malam hari',
        ], $overrides);
    }

    protected function claimAsNoc(IsolationCase $case, array $overrides = []): IsolationPaymentClaim
    {
        $this->actingAs($this->nocUser)
            ->post(route('isolir-payment-claims.store', $case->id), $this->claimPayload($overrides))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        return IsolationPaymentClaim::where('isolation_case_id', $case->id)->latest('id')->firstOrFail();
    }

    #[Test]
    public function klaim_noc_mengaktifkan_layanan_tanpa_mencatat_pembayaran_sah(): void
    {
        [$customer, $invoice, $case] = $this->suspendedCustomer();

        $claim = $this->claimAsNoc($case);

        $this->assertSame('active', $customer->fresh()->status);
        $this->assertSame('aktif', $customer->customerService->fresh()->service_status);
        $this->assertSame(IsolationPaymentClaimStatus::MENUNGGU_VERIFIKASI, $claim->status);
        $this->assertSame(IsolationCaseStatus::RESTORED_UNVERIFIED, $case->fresh()->status);

        // Uang belum sah: tidak ada baris payments, tagihan utuh.
        $this->assertSame(0, Payment::count());
        $this->assertSame(InvoiceStatus::BELUM_DIBAYAR, $invoice->fresh()->invoice_status);
        $this->assertEquals(100000, (float) $invoice->fresh()->remaining_amount);
    }

    #[Test]
    public function klaim_noc_ditolak_kalau_nominal_tidak_sama_sisa_tagihan(): void
    {
        [$customer, , $case] = $this->suspendedCustomer();

        $this->actingAs($this->nocUser)
            ->post(route('isolir-payment-claims.store', $case->id), $this->claimPayload(['amount' => 50000]))
            ->assertSessionHasErrors('amount');

        $this->assertSame('suspended', $customer->fresh()->status);
        $this->assertSame(0, IsolationPaymentClaim::count());
    }

    #[Test]
    public function form_nominal_diterima_tampil_format_rupiah_dan_wajib_diisi(): void
    {
        [, , $case] = $this->suspendedCustomer();

        $this->actingAs($this->nocUser)
            ->get(route('isolir-payment-claims.create', $case->id))
            ->assertOk()
            ->assertSee('data-rupiah', false)
            ->assertSee('value="100.000"', false)
            ->assertSee('Nominal Diterima <span class="text-rose-600">*</span>', false);
    }

    #[Test]
    public function form_dan_detail_klaim_menampilkan_periode_mm_yyyy(): void
    {
        // Permintaan user 2026-12-15: periode tampil "08/2026", bukan "2026-08".
        // billing_period di DB tetap Y-m — yang berubah cuma teks tampilan.
        [, , $case] = $this->suspendedCustomer();

        $this->actingAs($this->nocUser)
            ->get(route('isolir-payment-claims.create', $case->id))
            ->assertOk()
            ->assertSee('Periode 08/2026')
            ->assertDontSee('Periode 2026-08');

        $claim = $this->claimAsNoc($case);

        $this->actingAs($this->nocUser)
            ->get(route('isolir-payment-claims.show', $claim->id))
            ->assertOk()
            ->assertSee('08/2026 ·')
            ->assertDontSee('2026-08 ·');
    }

    #[Test]
    public function form_klaim_dan_simpan_memakai_daftar_tagihan_yang_sama(): void
    {
        // Regresi: form menampilkan sisa 100.000 dari invoice BATAL, tapi simpan
        // ditolak "sudah lunas" karena server mengabaikan invoice BATAL.
        [, $invoice, $case] = $this->suspendedCustomer();
        $invoice->update(['invoice_status' => InvoiceStatus::BATAL->value]);

        $this->actingAs($this->nocUser)
            ->get(route('isolir-payment-claims.create', $case->id))
            ->assertDontSee('value="100.000"', false);

        $this->actingAs($this->nocUser)
            ->post(route('isolir-payment-claims.store', $case->id), $this->claimPayload(['amount' => 100000]))
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, IsolationPaymentClaim::count());
    }

    #[Test]
    public function klaim_mencakup_tagihan_layanan_yang_belum_tertaut_kasus(): void
    {
        // Regresi: tagihan bulan berjalan yang BELUM jatuh tempo belum tertaut ke
        // kasus (syncInvoices() cuma menaut yang sudah jatuh tempo). Tagihan
        // kasus lama sudah lunas → klaim salah bilang "sudah lunas" padahal
        // tagihan baru masih terbuka di Tagihan.
        [, $invoice, $case] = $this->suspendedCustomer();
        $invoice->update(['remaining_amount' => 0, 'paid_amount' => 100000, 'invoice_status' => InvoiceStatus::LUNAS->value]);

        Invoice::create([
            'invoice_number' => 'INV-NC-BARU-'.$case->customer_id,
            'invoice_type' => 'bulanan',
            'customer_id' => $case->customer_id,
            'pop_id' => $case->pop_id,
            'customer_service_id' => $case->service_id,
            'internet_package_id' => $this->package->id,
            'billing_period' => '2026-09',
            'issue_date' => '2026-09-01',
            'due_date' => now()->addMonth()->toDateString(),
            'subtotal' => 100000,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
            'invoice_status' => InvoiceStatus::BELUM_DIBAYAR->value,
        ]);

        $this->actingAs($this->nocUser)
            ->post(route('isolir-payment-claims.store', $case->id), $this->claimPayload(['amount' => 100000]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, IsolationPaymentClaim::count());
    }

    #[Test]
    public function klaim_menerima_nominal_bermasking_rupiah(): void
    {
        [$customer, , $case] = $this->suspendedCustomer();

        $this->actingAs($this->nocUser)
            ->post(route('isolir-payment-claims.store', $case->id), $this->claimPayload(['amount' => '100.000']))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, IsolationPaymentClaim::count());
        $this->assertSame('100000.00', IsolationPaymentClaim::first()->amount);
    }

    #[Test]
    public function klaim_transfer_wajib_rekening_dan_bukti(): void
    {
        [, , $case] = $this->suspendedCustomer();

        $this->actingAs($this->nocUser)
            ->post(route('isolir-payment-claims.store', $case->id), $this->claimPayload(['payment_method' => 'transfer']))
            ->assertSessionHasErrors(['bank_account_id', 'proof']);

        $this->assertSame(0, IsolationPaymentClaim::count());
    }

    #[Test]
    public function bukti_klaim_disimpan_privat_dan_bisa_diunduh_lewat_controller(): void
    {
        Storage::fake('local');
        [, , $case] = $this->suspendedCustomer();

        $claim = $this->claimAsNoc($case, ['proof' => UploadedFile::fake()->image('bukti.jpg')]);

        Storage::disk('local')->assertExists($claim->proof_path);
        $this->actingAs($this->adminUser)->get(route('isolir-payment-claims.proof', $claim->id))->assertOk();
    }

    #[Test]
    public function approve_admin_mencatat_pembayaran_sah_melunasi_tagihan_dan_menutup_kasus(): void
    {
        [, $invoice, $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case);

        $this->actingAs($this->adminUser)
            ->post(route('isolir-payment-claims.approve', $claim->id))
            ->assertRedirect(route('isolir-payment-claims.show', $claim->id))
            ->assertSessionHasNoErrors();

        $payment = Payment::sole();
        $this->assertSame('valid', $payment->payment_status->value);
        $this->assertEquals(100000, (float) $payment->amount);
        // Penerima uang = NOC, bukan admin yang approve (tunai NOC tidak jadi utang setor admin).
        $this->assertSame($this->nocUser->id, $payment->received_by);
        $this->assertSame('2026-09-25', $payment->payment_date->toDateString());

        $this->assertSame(InvoiceStatus::LUNAS, $invoice->fresh()->invoice_status);
        $this->assertSame(IsolationCaseStatus::COMPLETED, $case->fresh()->status);

        $claim->refresh();
        $this->assertSame(IsolationPaymentClaimStatus::DISETUJUI, $claim->status);
        $this->assertSame($this->adminUser->id, $claim->verified_by);
        $this->assertSame([$payment->id], $claim->payment_ids);
    }

    #[Test]
    public function approve_dua_kali_tidak_membuat_pembayaran_dobel(): void
    {
        [, , $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case);

        $this->actingAs($this->adminUser)->post(route('isolir-payment-claims.approve', $claim->id))->assertSessionHasNoErrors();
        $this->actingAs($this->adminUser)->post(route('isolir-payment-claims.approve', $claim->id))->assertSessionHasErrors('claim');

        $this->assertSame(1, Payment::count());
    }

    #[Test]
    public function approve_setelah_tutup_buku_mencatat_tanggal_bayar_di_periode_terbuka(): void
    {
        [, $invoice, $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case, ['received_at' => '2026-09-25 20:30']);

        // Diterima 25 Sep, admin baru approve 1 Okt — September sudah tutup buku.
        $this->travelTo(now()->parse('2026-10-01 08:00'));

        $this->actingAs($this->adminUser)->post(route('isolir-payment-claims.approve', $claim->id))->assertSessionHasNoErrors();

        $this->assertSame('2026-10-01', Payment::sole()->payment_date->toDateString());
        $this->assertSame(InvoiceStatus::LUNAS, $invoice->fresh()->invoice_status);
        $this->assertSame('2026-09-25 20:30', $claim->fresh()->received_at->format('Y-m-d H:i'));
    }

    #[Test]
    public function tolak_admin_membiarkan_tagihan_dan_mengembalikan_kasus_ke_siap_isolir(): void
    {
        Event::fake([IsolationCaseReadyForExecution::class]);
        [, $invoice, $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case);

        $this->actingAs($this->adminUser)
            ->post(route('isolir-payment-claims.reject', $claim->id), ['rejection_reason' => 'Transfer tidak ada di mutasi'])
            ->assertRedirect(route('isolir-payment-claims.show', $claim->id))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, Payment::count());
        $this->assertSame(InvoiceStatus::BELUM_DIBAYAR, $invoice->fresh()->invoice_status);
        $this->assertSame(IsolationPaymentClaimStatus::DITOLAK, $claim->fresh()->status);

        $case->refresh();
        $this->assertSame(IsolationCaseStatus::READY_FOR_ISOLATION, $case->status);
        $this->assertSame(IsolationAdminDecision::EXECUTE, $case->admin_decision);
        Event::assertDispatched(IsolationCaseReadyForExecution::class);
    }

    #[Test]
    public function setelah_ditolak_noc_bisa_mengisolir_lagi_lewat_jalur_biasa(): void
    {
        [$customer, , $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case);
        $this->actingAs($this->adminUser)->post(route('isolir-payment-claims.reject', $claim->id), ['rejection_reason' => 'Transfer tidak masuk']);

        $this->actingAs($this->nocUser)->post(route('customers.toggle-suspend', $customer->id))->assertSessionHasNoErrors();

        $this->assertSame('suspended', $customer->fresh()->status);
        $this->assertSame(IsolationCaseStatus::SUSPENDED, $case->fresh()->status);
    }

    #[Test]
    public function tolak_wajib_alasan(): void
    {
        [, , $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case);

        $this->actingAs($this->adminUser)
            ->post(route('isolir-payment-claims.reject', $claim->id), ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');

        $this->assertSame(IsolationPaymentClaimStatus::MENUNGGU_VERIFIKASI, $claim->fresh()->status);
    }

    #[Test]
    public function tagihan_lunas_lewat_jalur_lain_membatalkan_klaim_dan_menutup_kasus(): void
    {
        [, $invoice, $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case);

        // Admin besok paginya input pembayaran yang sama lewat form Tagihan.
        Payment::create([
            'payment_number' => 'PAY-'.$invoice->invoice_number,
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'pop_id' => $invoice->pop_id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'amount' => 100000,
            'received_by' => $this->adminUser->id,
            'payment_status' => 'valid',
        ]);
        $invoice->refresh()->recalculateFromPayments();

        $this->assertSame(IsolationPaymentClaimStatus::DIBATALKAN, $claim->fresh()->status);
        $this->assertSame(IsolationCaseStatus::COMPLETED, $case->fresh()->status);

        $this->actingAs($this->adminUser)->post(route('isolir-payment-claims.approve', $claim->id))->assertSessionHasErrors('claim');
        $this->assertSame(1, Payment::count());
    }

    #[Test]
    public function tagihan_baru_selama_klaim_menunggu_tidak_menahan_penutupan_kasus(): void
    {
        [$customer, , $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case);

        // Tagihan September jatuh tempo tgl 10 — sudah lewat, ikut tertaut ke kasus.
        Invoice::create([
            'invoice_number' => 'INV-NC-SEP-'.$customer->id,
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $customer->customerService->id,
            'internet_package_id' => $this->package->id,
            'billing_period' => '2026-09',
            'issue_date' => '2026-09-01',
            'due_date' => '2026-09-10',
            'subtotal' => 100000, 'discount' => 0, 'ppn' => 0,
            'total_amount' => 100000, 'paid_amount' => 0, 'remaining_amount' => 100000,
            'invoice_status' => InvoiceStatus::BELUM_DIBAYAR->value,
        ]);
        app(IsolationCaseService::class)->refreshInvoices($case->fresh());

        $this->actingAs($this->adminUser)->post(route('isolir-payment-claims.approve', $claim->id))->assertSessionHasNoErrors();

        $this->assertSame(1, Payment::count());
        $this->assertSame(IsolationCaseStatus::COMPLETED, $case->fresh()->status);
    }

    #[Test]
    public function klaim_hanya_untuk_kasus_yang_sudah_diisolir(): void
    {
        [, , $case] = $this->suspendedCustomer();
        $this->claimAsNoc($case);

        // Kasus sudah RESTORED_UNVERIFIED — klaim kedua ditolak.
        $this->actingAs($this->nocUser)
            ->post(route('isolir-payment-claims.store', $case->id), $this->claimPayload())
            ->assertSessionHasErrors('amount');

        $this->assertSame(1, IsolationPaymentClaim::count());
    }

    #[Test]
    public function noc_tidak_bisa_approve_dan_admin_tidak_bisa_mencatat_klaim(): void
    {
        [, , $case] = $this->suspendedCustomer();

        $this->actingAs($this->adminUser)
            ->post(route('isolir-payment-claims.store', $case->id), $this->claimPayload())
            ->assertForbidden();

        $claim = $this->claimAsNoc($case);

        $this->actingAs($this->nocUser)->post(route('isolir-payment-claims.approve', $claim->id))->assertForbidden();
        $this->actingAs($this->nocUser)->post(route('isolir-payment-claims.reject', $claim->id), ['rejection_reason' => 'coba coba'])->assertForbidden();

        $this->assertSame(IsolationPaymentClaimStatus::MENUNGGU_VERIFIKASI, $claim->fresh()->status);
    }

    #[Test]
    public function admin_pop_lain_tidak_bisa_melihat_maupun_approve_klaim(): void
    {
        [, , $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case);

        $otherAdmin = $this->makeRoleUser('Admin', $this->makePop('SMN'));

        $this->actingAs($otherAdmin)->get(route('isolir-payment-claims.show', $claim->id))->assertNotFound();
        $this->actingAs($otherAdmin)->post(route('isolir-payment-claims.approve', $claim->id))->assertNotFound();
        $this->actingAs($otherAdmin)->get(route('isolir-payment-claims.index'))->assertOk()->assertDontSee($claim->customer->full_name);

        $this->assertSame(0, Payment::count());
    }

    #[Test]
    public function tab_pemulihan_menampilkan_tombol_lihat_klaim_selama_klaim_menunggu(): void
    {
        [, , $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case);
        $showUrl = route('isolir-payment-claims.show', $claim->id);

        $this->actingAs($this->adminUser)
            ->get(route('customers.isolir-queue.index', ['tab' => 'pemulihan']))
            ->assertOk()
            ->assertSee('Aktif — Bayar Belum Diverifikasi')
            ->assertSee($showUrl);

        $this->actingAs($this->adminUser)->post(route('isolir-payment-claims.approve', $claim->id));

        // Setelah disetujui kasus pindah ke Riwayat, tombolnya hilang.
        $this->actingAs($this->adminUser)
            ->get(route('customers.isolir-queue.index', ['tab' => 'riwayat']))
            ->assertOk()
            ->assertDontSee($showUrl);
    }

    /**
     * Bug user 2026-11-30: tombol "Simpan & Aktifkan Layanan" didisable Alpine
     * di @submit, lalu dialog konfirmasi global mencegat submit — tekan "Batal"
     * ⇒ tombol mati sampai refresh. Form klaim cukup memakai dialog global
     * (pesan khusus lewat data-confirm); form Setujui/Tolak sudah punya langkah
     * konfirmasi inline sendiri ⇒ `no-confirm`.
     */
    #[Test]
    public function tombol_simpan_klaim_tidak_mati_setelah_konfirmasi_dibatalkan(): void
    {
        [, , $case] = $this->suspendedCustomer();

        $this->actingAs($this->nocUser)
            ->get(route('isolir-payment-claims.create', $case->id))
            ->assertOk()
            ->assertDontSee('submitting', false)
            ->assertSee('data-confirm=', false);

        $claim = $this->claimAsNoc($case);

        $this->actingAs($this->adminUser)
            ->get(route('isolir-payment-claims.show', $claim->id))
            ->assertOk()
            ->assertDontSee('submitting', false)
            ->assertSee('space-y-3 no-confirm', false);
    }

    #[Test]
    public function list_verifikasi_punya_tombol_setujui_dan_tolak_untuk_admin_saja(): void
    {
        [, , $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case);
        $approveUrl = route('isolir-payment-claims.approve', $claim->id);
        $rejectUrl = route('isolir-payment-claims.show', ['claim' => $claim->id, 'aksi' => 'tolak']);

        $this->actingAs($this->adminUser)->get(route('isolir-payment-claims.index'))
            ->assertOk()
            ->assertSee($approveUrl, false)
            ->assertSee(e($rejectUrl), false);

        $this->actingAs($this->nocUser)->get(route('isolir-payment-claims.index'))
            ->assertOk()
            ->assertDontSee($approveUrl, false);
    }

    #[Test]
    public function setujui_dari_list_kembali_ke_list_dan_melunasi_tagihan(): void
    {
        [, $invoice, $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case);

        $this->actingAs($this->adminUser)
            ->post(route('isolir-payment-claims.approve', $claim->id), ['kembali' => 'index'])
            ->assertRedirect(route('isolir-payment-claims.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(InvoiceStatus::LUNAS, $invoice->fresh()->invoice_status);
        $this->assertSame(IsolationPaymentClaimStatus::DISETUJUI, $claim->fresh()->status);
    }

    #[Test]
    public function tolak_dari_list_membuka_detail_dengan_form_tolak_terbuka(): void
    {
        [, , $case] = $this->suspendedCustomer();
        $claim = $this->claimAsNoc($case);

        $this->actingAs($this->adminUser)
            ->get(route('isolir-payment-claims.show', ['claim' => $claim->id, 'aksi' => 'tolak']))
            ->assertOk()
            ->assertSee("mode: 'reject'", false);
    }

    #[Test]
    public function aksi_monitoring_isolir_dan_verifikasi_bayar_berupa_menu_dropdown(): void
    {
        [, , $case] = $this->suspendedCustomer();

        // Satu tombol "Aksi ▾" per baris (desktop + kartu mobile), aksi di dalam menu.
        $this->actingAs($this->nocUser)
            ->get(route('customers.isolir-queue.index', ['tab' => 'diisolir']))
            ->assertOk()
            ->assertSee('aria-haspopup="menu"', false)
            ->assertSee('Terima Bayar & Aktifkan', false)
            ->assertSee('Aktifkan Kembali');

        $this->claimAsNoc($case);

        $this->actingAs($this->adminUser)
            ->get(route('isolir-payment-claims.index'))
            ->assertOk()
            ->assertSee('aria-haspopup="menu"', false)
            ->assertSee('Detail & Bukti', false);
    }

    #[Test]
    public function halaman_form_list_dan_detail_bisa_dibuka(): void
    {
        [$customer, , $case] = $this->suspendedCustomer();

        $this->actingAs($this->nocUser)->get(route('isolir-payment-claims.create', $case->id))->assertOk()->assertSee('Terima Bayar');
        $this->actingAs($this->nocUser)->get(route('customers.isolir-queue.index', ['tab' => 'diisolir']))->assertOk()->assertSee(route('isolir-payment-claims.create', $case->id));

        $claim = $this->claimAsNoc($case);

        $this->actingAs($this->adminUser)->get(route('isolir-payment-claims.index'))->assertOk()->assertSee($customer->full_name);
        $this->actingAs($this->adminUser)->get(route('isolir-payment-claims.show', $claim->id))->assertOk()->assertSee('Setujui');
    }
}
