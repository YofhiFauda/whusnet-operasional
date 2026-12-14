<?php

namespace Tests\Feature;

use App\Enums\BillingSegment;
use App\Enums\ScopeType;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\PackageCategory;
use App\Models\PackageChangeCategory;
use App\Models\Payment;
use App\Models\PeriodClosing;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use App\Services\CollectorMonthlyReportService;
use App\Services\CustomerPackageCorrectionService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsCollectorMonthlyScenario;
use Tests\TestCase;

/**
 * Laporan dipisah per segmen Home vs Bisnis (docs/plan/rancangan-laporan-segmen-bisnis.md).
 *
 * Semua tagihan di sini terbit lewat jalur ASLI (`billing:generate-monthly-invoices`)
 * dan pembayaran lewat form ASLI (`POST /invoices/{id}/payments`), supaya
 * segmen diuji dari titik ia benar-benar diisi, bukan disetel tangan di test.
 *
 * Skenario dasar Agustus 2026 (periode berjalan saat setUp):
 *  - Region A: homeA (paket Rumahan 100rb, lunas 100rb), bisnisA (paket Bisnis 500rb, bayar 200rb)
 *  - Region B: bisnisB (paket Bisnis 700rb, belum bayar)
 */
class LaporanSegmenBisnisTest extends TestCase
{
    use BuildsCollectorMonthlyScenario;
    use RefreshDatabase;

    private Pop $branchA;

    private Pop $branchB;

    private InternetPackage $homePackage;

    private InternetPackage $bisnisPackage;

    private PackageCategory $bisnisCategory;

    private Customer $homeA;

    private Customer $bisnisA;

    private Customer $bisnisB;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-08-20 10:00:00');
        $this->seedBase();

        $this->branchA = $this->makePop('Region A');
        $this->branchB = $this->makePop('Region B');
        $this->owner = $this->ownerUser();

        $this->bisnisCategory = PackageCategory::create([
            'name' => 'Bisnis Uji Segmen',
            'is_active' => true,
            'sort_order' => 90,
            'installation_fee_approval_role_id' => Role::where('code', 'business_development')->firstOrFail()->id,
        ]);
        PackageCategory::create([
            'name' => 'Rumahan Uji Segmen',
            'is_active' => true,
            'sort_order' => 91,
            'installation_fee_approval_role_id' => null,
        ]);

        $this->homePackage = $this->makePackage('PKT-HOME-UJI', 'Rumahan Uji Segmen', 100000);
        $this->bisnisPackage = $this->makePackage('PKT-BIS-UJI', 'Bisnis Uji Segmen', 500000);
        $bisnisMahal = $this->makePackage('PKT-BIS-UJI-2', 'Bisnis Uji Segmen', 700000);

        $this->homeA = $this->activeCustomer($this->branchA, $this->homePackage);
        $this->bisnisA = $this->activeCustomer($this->branchA, $this->bisnisPackage);
        $this->bisnisB = $this->activeCustomer($this->branchB, $bisnisMahal);

        $this->generate('2026-08');

        $this->pay($this->invoiceOf($this->homeA, '2026-08'), 100000, '2026-08-05');
        $this->pay($this->invoiceOf($this->bisnisA, '2026-08'), 200000, '2026-08-07');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Segmen tercatat di tagihan
    // ------------------------------------------------------------------

    #[Test]
    public function tagihan_dari_generator_bulanan_mencatat_segmen_sesuai_kategori_paket(): void
    {
        $this->assertSame('home', DB::table('invoices')->where('id', $this->invoiceOf($this->homeA, '2026-08')->id)->value('segment'));
        $this->assertSame('bisnis', DB::table('invoices')->where('id', $this->invoiceOf($this->bisnisA, '2026-08')->id)->value('segment'));
        $this->assertSame('bisnis', DB::table('invoices')->where('id', $this->invoiceOf($this->bisnisB, '2026-08')->id)->value('segment'));
    }

    #[Test]
    public function ganti_paket_tidak_memindah_segmen_tagihan_terbit_dan_periode_berikutnya_ikut_paket_baru(): void
    {
        // Pelanggan baru tanpa piutang supaya Ganti Paket tidak tertahan aturan lain.
        $customer = $this->activeCustomer($this->branchA, $this->bisnisPackage);
        $this->generate('2026-08');
        $august = $this->invoiceOf($customer, '2026-08');
        $this->assertSame(BillingSegment::BISNIS, $august->segment);

        $this->actingAs($this->owner)
            ->put(route('customers.package.update', $customer), [
                'category_id' => PackageChangeCategory::query()->where('is_active', true)->firstOrFail()->id,
                'internet_package_id' => $this->homePackage->id,
            ])
            ->assertSessionHasNoErrors();

        $august->refresh();
        // Tagihan Agustus ikut dihitung ulang prorata & berpindah paket...
        $this->assertSame($this->homePackage->id, $august->internet_package_id, 'Prasyarat: Ganti Paket memang menulis ulang tagihan berjalan.');
        // ...tapi segmennya tetap segmen saat terbit (keputusan user A).
        $this->assertSame(BillingSegment::BISNIS, $august->segment);

        $this->generate('2026-09');
        $this->assertSame(BillingSegment::HOME, $this->invoiceOf($customer, '2026-09')->segment);
    }

    #[Test]
    public function koreksi_paket_dari_edit_pelanggan_ikut_memindah_segmen_tagihan_yang_belum_dibayar(): void
    {
        // Urutan PERSIS CustomerController::update() langkah 3 + 3a: layanan
        // diperbarui dulu, lalu syncIssuedInvoices() di transaksi yang sama.
        DB::transaction(function () {
            foreach ([$this->bisnisA, $this->bisnisB] as $customer) {
                $customer->customerService()->update([
                    'internet_package_id' => $this->homePackage->id,
                    'monthly_price' => 100000,
                    'total_monthly_bill' => 100000,
                ]);
                app(CustomerPackageCorrectionService::class)->syncIssuedInvoices($customer->customerService()->firstOrFail());
            }
        });

        // bisnisB belum dibayar sama sekali → ditulis ulang sebagai paket
        // rumahan, segmen ikut (koreksi = "seolah paketnya benar saat terbit").
        $koreksi = $this->invoiceOf($this->bisnisB, '2026-08');
        $this->assertEquals(100000, (float) $koreksi->total_amount);
        $this->assertSame(BillingSegment::HOME, $koreksi->segment);

        // bisnisA sudah dicicil → tidak disentuh koreksi, segmen tetap.
        $dicicil = $this->invoiceOf($this->bisnisA, '2026-08');
        $this->assertEquals(500000, (float) $dicicil->total_amount);
        $this->assertSame(BillingSegment::BISNIS, $dicicil->segment);
    }

    #[Test]
    public function mengubah_master_kategori_tidak_menggeser_segmen_tagihan_yang_sudah_terbit(): void
    {
        $this->bisnisCategory->update(['installation_fee_approval_role_id' => null]);

        $this->assertSame(BillingSegment::BISNIS, $this->invoiceOf($this->bisnisA, '2026-08')->segment);

        $this->generate('2026-09');
        $this->assertSame(BillingSegment::HOME, $this->invoiceOf($this->bisnisA, '2026-09')->segment);
    }

    #[Test]
    public function tagihan_manual_ikut_segmen_paket_layanan_yang_ditagih(): void
    {
        // Jalur selain generator bulanan (form tagihan manual, denda, impor)
        // juga lewat observer — tagihan manual pelanggan Bisnis = Bisnis.
        $service = CustomerService::where('customer_id', $this->bisnisA->id)->firstOrFail();
        $invoice = Invoice::create([
            'invoice_number' => 'INV-MANUAL-UJI-1',
            'invoice_type' => 'manual',
            'customer_id' => $this->bisnisA->id,
            'pop_id' => $this->branchA->id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $service->internet_package_id,
            'billing_period' => '2026-08',
            'issue_date' => '2026-08-20',
            'due_date' => '2026-08-30',
            'subtotal' => 50000,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => 50000,
            'paid_amount' => 0,
            'remaining_amount' => 50000,
            'invoice_status' => 'belum_dibayar',
        ]);

        $this->assertSame(BillingSegment::BISNIS, $invoice->fresh()->segment);
    }

    #[Test]
    public function insert_yang_melewati_observer_gagal_keras_bukan_diam_diam_jadi_home(): void
    {
        $service = CustomerService::where('customer_id', $this->bisnisA->id)->firstOrFail();

        $this->expectException(QueryException::class);

        DB::table('invoices')->insert([
            'invoice_number' => 'INV-TANPA-OBSERVER', 'invoice_type' => 'manual', 'customer_id' => $this->bisnisA->id,
            'pop_id' => $this->branchA->id, 'customer_service_id' => $service->id, 'internet_package_id' => $service->internet_package_id,
            'billing_period' => '2026-08', 'issue_date' => '2026-08-20', 'due_date' => '2026-08-30', 'subtotal' => 1, 'discount' => 0,
            'ppn' => 0, 'total_amount' => 1, 'paid_amount' => 0, 'remaining_amount' => 1, 'invoice_status' => 'belum_dibayar',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    #[Test]
    public function migration_mengisi_segmen_tagihan_lama_dari_paket(): void
    {
        $migration = require database_path('migrations/2026_12_07_100000_add_segment_to_invoices_table.php');
        $migration->down();

        $base = [
            'invoice_type' => 'bulanan', 'pop_id' => $this->branchA->id, 'billing_period' => '2026-07',
            'issue_date' => '2026-07-01', 'due_date' => '2026-07-10', 'subtotal' => 1, 'discount' => 0, 'ppn' => 0,
            'total_amount' => 1, 'paid_amount' => 0, 'remaining_amount' => 1, 'invoice_status' => 'belum_dibayar',
            'created_at' => now(), 'updated_at' => now(),
        ];
        $lamaBisnis = DB::table('invoices')->insertGetId($base + [
            'invoice_number' => 'LAMA-1', 'customer_id' => $this->bisnisA->id, 'internet_package_id' => $this->bisnisPackage->id,
            'customer_service_id' => CustomerService::where('customer_id', $this->bisnisA->id)->value('id'),
        ]);
        $lamaHome = DB::table('invoices')->insertGetId($base + [
            'invoice_number' => 'LAMA-2', 'customer_id' => $this->homeA->id, 'internet_package_id' => $this->homePackage->id,
            'customer_service_id' => CustomerService::where('customer_id', $this->homeA->id)->value('id'),
        ]);

        $migration->up();

        $this->assertSame('bisnis', DB::table('invoices')->where('id', $lamaBisnis)->value('segment'));
        $this->assertSame('home', DB::table('invoices')->where('id', $lamaHome)->value('segment'));
        // Tagihan yang sudah ada sebelum down() juga terisi ulang dengan benar.
        $this->assertSame('bisnis', DB::table('invoices')->where('id', $this->invoiceOf($this->bisnisA, '2026-08')->id)->value('segment'));
        $this->assertSame(0, DB::table('invoices')->whereNull('segment')->count());
    }

    // ------------------------------------------------------------------
    // Laporan Tagihan
    // ------------------------------------------------------------------

    #[Test]
    public function laporan_tagihan_home_dan_bisnis_terpisah_dan_jumlahnya_sama_dengan_total(): void
    {
        $home = $this->actingAs($this->owner)->get('/reports/invoices?billing_period=2026-08')->assertOk();
        $bisnis = $this->actingAs($this->owner)->get('/business-development/reports/invoices?billing_period=2026-08')->assertOk();

        $this->assertEquals(100000, $home->viewData('totalAmountSum'));
        $this->assertEquals(1200000, $bisnis->viewData('totalAmountSum'));
        $this->assertEquals(200000, $bisnis->viewData('totalPaidSum'));

        $this->assertSame([$this->invoiceOf($this->homeA, '2026-08')->invoice_number], $home->viewData('invoices')->pluck('invoice_number')->all());
        $this->assertEqualsCanonicalizing(
            [$this->invoiceOf($this->bisnisA, '2026-08')->invoice_number, $this->invoiceOf($this->bisnisB, '2026-08')->invoice_number],
            $bisnis->viewData('invoices')->pluck('invoice_number')->all(),
        );

        $this->assertEquals(
            (float) Invoice::where('billing_period', '2026-08')->sum('total_amount'),
            $home->viewData('totalAmountSum') + $bisnis->viewData('totalAmountSum'),
            'Home + Bisnis harus = total semua tagihan (tidak ada yang hilang).',
        );
    }

    #[Test]
    public function export_laporan_tagihan_bisnis_hanya_berisi_tagihan_bisnis(): void
    {
        $homeNumber = $this->invoiceOf($this->homeA, '2026-08')->invoice_number;
        $bisnisNumber = $this->invoiceOf($this->bisnisA, '2026-08')->invoice_number;

        $csv = $this->actingAs($this->owner)->get('/business-development/reports/invoices/export?billing_period=2026-08')->assertOk()->streamedContent();
        $this->assertStringContainsString($bisnisNumber, $csv);
        $this->assertStringNotContainsString($homeNumber, $csv);

        $xlsx = $this->xlsxText($this->actingAs($this->owner)->get('/business-development/reports/invoices/export-xlsx?billing_period=2026-08')->assertOk());
        $this->assertStringContainsString($bisnisNumber, $xlsx);
        $this->assertStringNotContainsString($homeNumber, $xlsx);

        $homeCsv = $this->actingAs($this->owner)->get('/reports/invoices/export?billing_period=2026-08')->assertOk()->streamedContent();
        $this->assertStringContainsString($homeNumber, $homeCsv);
        $this->assertStringNotContainsString($bisnisNumber, $homeCsv);
    }

    // ------------------------------------------------------------------
    // Laporan Pembayaran
    // ------------------------------------------------------------------

    #[Test]
    public function laporan_pembayaran_home_dan_bisnis_terpisah_dan_jumlahnya_sama_dengan_total(): void
    {
        $home = $this->actingAs($this->owner)->get('/reports/payments')->assertOk();
        $bisnis = $this->actingAs($this->owner)->get('/business-development/reports/payments')->assertOk();

        $this->assertEquals(100000, $home->viewData('totalAmountSum'));
        $this->assertEquals(200000, $bisnis->viewData('totalAmountSum'));
        $this->assertEquals((float) Payment::sum('amount'), $home->viewData('totalAmountSum') + $bisnis->viewData('totalAmountSum'));

        $bisnisPayment = Payment::where('customer_id', $this->bisnisA->id)->firstOrFail();
        $this->assertSame([$bisnisPayment->payment_number], $bisnis->viewData('payments')->pluck('payment_number')->all());

        // Filter lain (Jenis) tetap bekerja di atas filter segmen.
        $bisnisPiutang = $this->actingAs($this->owner)->get('/business-development/reports/payments?classification=piutang')->assertOk();
        $this->assertEquals(0, $bisnisPiutang->viewData('totalAmountSum'));

        $csv = $this->actingAs($this->owner)->get('/business-development/reports/payments/export')->assertOk()->streamedContent();
        $this->assertStringContainsString($bisnisPayment->payment_number, $csv);
        $this->assertStringNotContainsString(Payment::where('customer_id', $this->homeA->id)->value('payment_number'), $csv);
    }

    // ------------------------------------------------------------------
    // Laporan Bulanan Admin
    // ------------------------------------------------------------------

    #[Test]
    public function laporan_bulanan_admin_dipisah_per_segmen(): void
    {
        $home = $this->actingAs($this->owner)->get('/reports/collector-monthly?period=2026-08')->assertOk()->viewData('totals');
        $bisnis = $this->actingAs($this->owner)->get('/business-development/reports/collector-monthly?period=2026-08')->assertOk()->viewData('totals');

        $this->assertEquals(100000, $home['tagihan']['tagihan_terbit']);
        $this->assertEquals(100000, $home['tagihan']['bulanan']);
        $this->assertEquals(0, $home['tagihan']['piutang']);
        $this->assertSame(1, $home['pelanggan']['total']);
        $this->assertEquals(100000, $home['uang_diterima']['total']);

        $this->assertEquals(1200000, $bisnis['tagihan']['tagihan_terbit']);
        $this->assertEquals(200000, $bisnis['tagihan']['bulanan']);
        $this->assertEquals(1000000, $bisnis['tagihan']['piutang']);
        $this->assertSame(2, $bisnis['pelanggan']['total']);
        $this->assertSame(2, $bisnis['pelanggan']['belum_bayar']);
        $this->assertEquals(200000, $bisnis['uang_diterima']['total']);
    }

    #[Test]
    public function piutang_bulan_lalu_dipisah_per_segmen(): void
    {
        Carbon::setTestNow('2026-09-10 10:00:00');
        $this->pay($this->invoiceOf($this->bisnisB, '2026-08'), 300000, '2026-09-05');

        $home = $this->actingAs($this->owner)->get('/reports/collector-monthly?period=2026-09')->assertOk()->viewData('totals');
        $bisnis = $this->actingAs($this->owner)->get('/business-development/reports/collector-monthly?period=2026-09')->assertOk()->viewData('totals');

        $this->assertEquals(0, $home['piutang_lalu']['pembuka']);
        $this->assertEquals(0, $home['uang_diterima']['piutang']);

        // Piutang Agustus Bisnis: bisnisA sisa 300rb + bisnisB 700rb.
        $this->assertEquals(1000000, $bisnis['piutang_lalu']['pembuka']);
        $this->assertEquals(300000, $bisnis['piutang_lalu']['sudah_dibayar']);
        $this->assertEquals(300000, $bisnis['uang_diterima']['piutang']);
    }

    #[Test]
    public function dikembalikan_tak_tertagih_dan_bayar_dimuka_dipisah_per_segmen(): void
    {
        Carbon::setTestNow('2026-09-10 10:00:00');

        // Home: pembayaran Agustus (bulan terkunci) dikembalikan di September.
        $this->actingAs($this->owner)
            ->post(route('payments.reject', Payment::where('customer_id', $this->homeA->id)->firstOrFail()), ['reject_reason' => 'Salah input kasir'])
            ->assertSessionHasNoErrors();

        // Bisnis: piutang Agustus bisnisB dihapus buku di September.
        $this->actingAs($this->owner)
            ->post(route('invoices.write-off', $this->invoiceOf($this->bisnisB, '2026-08')), ['reason' => 'Usaha tutup'])
            ->assertSessionHasNoErrors();

        // Bisnis: bisnisA melunasi sisa 300rb sekaligus bayar di muka 500rb.
        $this->actingAs($this->owner)
            ->post(route('invoices.payments.store', $this->invoiceOf($this->bisnisA, '2026-08')), [
                'payment_date' => '2026-09-05',
                'payment_method' => 'cash',
                'amount' => '800000',
                'is_advance_payment' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertTrue((bool) Payment::where('customer_id', $this->bisnisA->id)->where('payment_date', 'like', '2026-09-05%')->value('is_advance_payment'), 'Prasyarat: pembayaran tercatat sebagai bayar di muka.');

        $home = $this->actingAs($this->owner)->get('/reports/collector-monthly?period=2026-09')->assertOk()->viewData('totals');
        $bisnis = $this->actingAs($this->owner)->get('/business-development/reports/collector-monthly?period=2026-09')->assertOk()->viewData('totals');

        $this->assertEquals(100000, $home['uang_diterima']['dikembalikan']);
        $this->assertEquals(0, $bisnis['uang_diterima']['dikembalikan']);

        $this->assertEquals(700000, $bisnis['piutang_lalu']['tak_tertagih']);
        $this->assertEquals(0, $home['piutang_lalu']['tak_tertagih']);

        $this->assertEquals(800000, $bisnis['tagihan']['bayar_dimuka_diterima']);
        $this->assertSame(1, $bisnis['pelanggan']['bayar_dimuka']);
        $this->assertEquals(0, $home['tagihan']['bayar_dimuka_diterima']);
        $this->assertSame(0, $home['pelanggan']['bayar_dimuka']);

        // Rincian sel ikut segmen — angka & baris yang membentuknya sama.
        $rincian = fn (string $base, string $block, string $column) => array_column(
            $this->actingAs($this->owner)->getJson("{$base}/detail?period=2026-09&pop_id={$this->branchB->id}&block={$block}&column={$column}")->assertOk()->json('rows'),
            'referensi',
        );
        $this->assertSame([$this->invoiceOf($this->bisnisB, '2026-08')->invoice_number], $rincian('/business-development/reports/collector-monthly', 'piutang_lalu', 'tak_tertagih'));
        $this->assertSame([], $rincian('/reports/collector-monthly', 'piutang_lalu', 'tak_tertagih'));

        $homeKembali = $this->actingAs($this->owner)
            ->getJson("/reports/collector-monthly/detail?period=2026-09&pop_id={$this->branchA->id}&block=uang_diterima&column=dikembalikan")
            ->assertOk()->json('rows');
        $this->assertCount(1, $homeKembali);
        $bisnisKembali = $this->actingAs($this->owner)
            ->getJson("/business-development/reports/collector-monthly/detail?period=2026-09&pop_id={$this->branchA->id}&block=uang_diterima&column=dikembalikan")
            ->assertOk()->json('rows');
        $this->assertSame([], $bisnisKembali);
    }

    #[Test]
    public function rincian_sel_laporan_bulanan_bisnis_hanya_baris_bisnis(): void
    {
        $bisnis = $this->actingAs($this->owner)
            ->getJson('/business-development/reports/collector-monthly/detail?period=2026-08&pop_id='.$this->branchA->id.'&block=tagihan&column=tagihan_terbit')
            ->assertOk();
        $this->assertSame([$this->invoiceOf($this->bisnisA, '2026-08')->invoice_number], array_column($bisnis->json('rows'), 'referensi'));

        $home = $this->actingAs($this->owner)
            ->getJson('/reports/collector-monthly/detail?period=2026-08&pop_id='.$this->branchA->id.'&block=uang_diterima&column=total')
            ->assertOk();
        $this->assertSame([$this->invoiceOf($this->homeA, '2026-08')->invoice_number], array_column($home->json('rows'), 'referensi'));
    }

    #[Test]
    public function tutup_buku_membekukan_snapshot_per_segmen_dan_tidak_memakai_snapshot_gabungan_lama(): void
    {
        Carbon::setTestNow('2026-09-01 00:10:00');

        // Snapshot GABUNGAN dari sebelum fitur segmen (segment NULL) — angka
        // sengaja janggal supaya ketahuan kalau ada halaman yang membacanya.
        PeriodClosing::create([
            'period' => '2026-08',
            'pop_id' => $this->branchA->id,
            'figures' => ['tagihan' => ['tagihan_terbit' => 999999999]] + $this->emptyFiguresTanpaTagihan(),
            'closed_at' => now(),
        ]);

        $this->artisan('billing:close-period')->assertSuccessful();

        $this->assertSame(2, PeriodClosing::where('period', '2026-08')->where('segment', 'home')->count());
        $this->assertSame(2, PeriodClosing::where('period', '2026-08')->where('segment', 'bisnis')->count());
        $bisnisA = PeriodClosing::where(['period' => '2026-08', 'pop_id' => $this->branchA->id, 'segment' => 'bisnis'])->firstOrFail();
        $this->assertEquals(500000, $bisnisA->figures['tagihan']['tagihan_terbit']);

        // Jalan ulang tidak menimpa / menggandakan.
        $this->artisan('billing:close-period')->assertSuccessful();
        $this->assertSame(5, PeriodClosing::where('period', '2026-08')->count());

        // Susulan bertanggal Agustus masuk SETELAH tutup buku (jalur impor legacy).
        $this->makePayment($this->invoiceOf($this->bisnisA, '2026-08'), 300000, '2026-08-25');

        $bisnisPage = $this->actingAs($this->owner)->get('/business-development/reports/collector-monthly?period=2026-08&pop_id='.$this->branchA->id)->assertOk();
        $row = $bisnisPage->viewData('rows')[0];
        $this->assertSame('bisnis', $row['closing']->segment);
        $this->assertEquals(200000, $row['figures']['tagihan']['bulanan'], 'Angka beku, bukan live.');
        $this->assertTrue($row['drift']);

        $homePage = $this->actingAs($this->owner)->get('/reports/collector-monthly?period=2026-08&pop_id='.$this->branchA->id)->assertOk();
        $homeRow = $homePage->viewData('rows')[0];
        $this->assertSame('home', $homeRow['closing']->segment);
        $this->assertEquals(100000, $homeRow['figures']['tagihan']['tagihan_terbit']);
        $this->assertFalse($homeRow['drift'], 'Pembayaran Bisnis tidak boleh menggeser laporan Home.');
    }

    // ------------------------------------------------------------------
    // Hak akses & Region scope
    // ------------------------------------------------------------------

    #[Test]
    public function laporan_bisnis_butuh_permission_sendiri(): void
    {
        $hanyaHome = $this->userWithPermissions(['reports.view', 'collector_report.view'], $this->branchA);
        foreach (['/business-development/reports/invoices', '/business-development/reports/payments', '/business-development/reports/collector-monthly'] as $url) {
            $this->actingAs($hanyaHome)->get($url)->assertForbidden();
        }

        $hanyaBisnis = $this->userWithPermissions(['business_report.view'], $this->branchA);
        $this->actingAs($hanyaBisnis)->get('/business-development/reports/invoices')->assertOk();
        $this->actingAs($hanyaBisnis)->get('/business-development/reports/collector-monthly')->assertOk();
        $this->actingAs($hanyaBisnis)->get('/reports/invoices')->assertForbidden();
        $this->actingAs($hanyaBisnis)->get('/reports/collector-monthly')->assertForbidden();
        // Lihat ≠ unduh.
        $this->actingAs($hanyaBisnis)->get('/business-development/reports/invoices/export')->assertForbidden();
        $this->actingAs($hanyaBisnis)->get('/business-development/reports/collector-monthly/export')->assertForbidden();

        $bisnisExport = $this->userWithPermissions(['business_report.view', 'business_report.export'], $this->branchA);
        $this->actingAs($bisnisExport)->get('/business-development/reports/invoices/export')->assertOk();
        $this->actingAs($bisnisExport)->get('/business-development/reports/payments/export-xlsx')->assertOk();
    }

    /**
     * @return array<string, array{0: string, 1: string}> [url Home, url Bisnis]
     */
    public static function halamanLaporanBersegmen(): array
    {
        return [
            'tagihan' => ['/reports/invoices', '/business-development/reports/invoices'],
            'pembayaran' => ['/reports/payments', '/business-development/reports/payments'],
            'bulanan admin' => ['/reports/collector-monthly', '/business-development/reports/collector-monthly'],
        ];
    }

    #[Test]
    #[DataProvider('halamanLaporanBersegmen')]
    public function tab_home_dan_bisnis_saling_menaut_dan_membawa_filter(string $homeUrl, string $bisnisUrl): void
    {
        $query = '?period=2026-08&pop_id='.$this->branchA->id;

        $home = $this->actingAs($this->owner)->get($homeUrl.$query)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<a href="[^"]*'.preg_quote($bisnisUrl, '#').'\?[^"]*pop_id='.$this->branchA->id.'[^"]*"[^>]*role="tab"[^>]*aria-selected="false"#s', $home, 'Di halaman Home, tab Bisnis harus menaut ke URL Bisnis dengan filter yang sama.');
        $this->assertMatchesRegularExpression('#role="tab"\s+aria-selected="true"[^>]*>Home</a>#s', $home);

        $bisnis = $this->actingAs($this->owner)->get($bisnisUrl.$query)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<a href="[^"]*'.preg_quote($homeUrl, '#').'\?[^"]*pop_id='.$this->branchA->id.'[^"]*"[^>]*role="tab"[^>]*aria-selected="false"#s', $bisnis);
        $this->assertMatchesRegularExpression('#role="tab"\s+aria-selected="true"[^>]*>Bisnis</a>#s', $bisnis);
    }

    #[Test]
    #[DataProvider('halamanLaporanBersegmen')]
    public function tab_hanya_untuk_segmen_yang_boleh_dibuka_user(string $homeUrl, string $bisnisUrl): void
    {
        $hanyaHome = $this->userWithPermissions(['reports.view', 'collector_report.view'], $this->branchA);
        $hanyaBisnis = $this->userWithPermissions(['business_report.view'], $this->branchA);

        // Satu izin saja = tidak ada tab sama sekali (tak ada link ke halaman yang akan 403).
        $this->actingAs($hanyaHome)->get($homeUrl)->assertOk()->assertDontSee('aria-label="Segmen laporan"', false)->assertDontSee($bisnisUrl, false);
        $this->actingAs($hanyaBisnis)->get($bisnisUrl)->assertOk()->assertDontSee('aria-label="Segmen laporan"', false)->assertDontSee('href="'.url($homeUrl).'"', false);
    }

    #[Test]
    public function sidebar_satu_menu_per_laporan_dan_menu_bisnis_terpisah_hilang(): void
    {
        $html = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->getContent();

        foreach (['Laporan Tagihan', 'Laporan Pembayaran', 'Laporan Bulanan Admin'] as $label) {
            $this->assertSame(1, substr_count($html, '<span class="truncate">'.$label.'</span>'), "Menu \"{$label}\" harus tepat satu (Home|Bisnis jadi tab di halaman).");
        }
        $this->assertStringNotContainsString('Laporan Tagihan Bisnis', $html);
        $this->assertStringNotContainsString('Laporan Tagihan Home', $html);

        // Pemegang izin Bisnis saja: menu tetap muncul dan menaut ke URL Bisnis (bukan Home yang 403).
        $hanyaBisnis = $this->userWithPermissions(['business_report.view'], $this->branchA);
        // Dashboard butuh izin sendiri; sidebar ada di layout, jadi halaman laporan yang boleh dibuka dipakai.
        $bisnisHtml = $this->actingAs($hanyaBisnis)->get('/business-development/reports/invoices')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#href="[^"]*/business-development/reports/invoices"[^>]*>\s*<span class="truncate">Laporan Tagihan</span>#s', $bisnisHtml);
        $this->assertMatchesRegularExpression('#href="[^"]*/business-development/reports/collector-monthly"[^>]*>\s*<span class="truncate">Laporan Bulanan Admin</span>#s', $bisnisHtml);

        // Pemegang izin Home saja: menu menaut ke Home.
        $hanyaHome = $this->userWithPermissions(['reports.view', 'collector_report.view'], $this->branchA);
        $homeHtml = $this->actingAs($hanyaHome)->get('/reports/invoices')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#href="[^"]*/reports/invoices"[^>]*>\s*<span class="truncate">Laporan Tagihan</span>#s', $homeHtml);
        $this->assertStringNotContainsString('/business-development/reports/', $homeHtml);
    }

    #[Test]
    public function laporan_bisnis_tetap_dibatasi_pop_scope(): void
    {
        $popAdmin = $this->userWithPermissions(['business_report.view', 'business_report.export'], $this->branchA);

        $invoices = $this->actingAs($popAdmin)->get('/business-development/reports/invoices?billing_period=2026-08')->assertOk();
        $this->assertEquals(500000, $invoices->viewData('totalAmountSum'));
        $this->assertSame([$this->invoiceOf($this->bisnisA, '2026-08')->invoice_number], $invoices->viewData('invoices')->pluck('invoice_number')->all());

        $this->actingAs($popAdmin)->get('/business-development/reports/invoices/export?pop_id='.$this->branchB->id)->assertForbidden();

        $monthly = $this->actingAs($popAdmin)->get('/business-development/reports/collector-monthly?period=2026-08')->assertOk();
        $this->assertSame([$this->branchA->id], collect($monthly->viewData('rows'))->map(fn ($r) => $r['pop']->id)->all());
        $this->actingAs($popAdmin)
            ->getJson('/business-development/reports/collector-monthly/detail?period=2026-08&pop_id='.$this->branchB->id.'&block=tagihan&column=tagihan_terbit')
            ->assertForbidden();
    }

    #[Test]
    public function role_bawaan_yang_melihat_laporan_keuangan_mendapat_laporan_bisnis(): void
    {
        foreach (['atasan', 'admin', 'pop_admin'] as $code) {
            $role = Role::where('code', $code)->firstOrFail();
            $this->assertTrue($role->permissions()->where('code', 'business_report.view')->exists(), "{$code} harus punya business_report.view");
        }

        $this->assertFalse(Role::where('code', 'sales')->firstOrFail()->permissions()->where('code', 'business_report.view')->exists(), 'Sales tak boleh akses laporan keuangan.');
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

    private function makePackage(string $code, string $category, float $price): InternetPackage
    {
        return InternetPackage::create([
            'name' => "Paket {$code}",
            'package_code' => $code,
            'category' => $category,
            'package_group' => 'Uji',
            'bandwidth_label' => '20 Mbps',
            'download_speed_mbps' => 20,
            'upload_speed_mbps' => 20,
            'monthly_price' => $price,
        ]);
    }

    private function activeCustomer(Pop $pop, InternetPackage $package): Customer
    {
        $customer = $this->makeCustomer($pop);
        $customer->update(['internet_package_id' => $package->id]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $package->id,
            'package_name_snapshot' => $package->name,
            'download_speed_snapshot' => '20 Mbps',
            'upload_speed_snapshot' => '20 Mbps',
            'monthly_price' => $package->monthly_price,
            'discount' => 0,
            'ppn' => 0,
            'total_monthly_bill' => $package->monthly_price,
            'activation_date' => '2026-01-01',
            'due_date' => '2026-01-10',
            'billing_cycle' => 'monthly',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        return $customer->fresh();
    }

    private function generate(string $period): void
    {
        $this->artisan('billing:generate-monthly-invoices', ['--period' => $period])->assertSuccessful();
    }

    private function invoiceOf(Customer $customer, string $period): Invoice
    {
        return Invoice::where('customer_id', $customer->id)->where('billing_period', $period)->where('invoice_type', 'bulanan')->firstOrFail();
    }

    private function pay(Invoice $invoice, float $amount, string $date): void
    {
        $before = (float) Payment::where('invoice_id', $invoice->id)->sum('amount');

        $this->actingAs($this->owner)
            ->post(route('invoices.payments.store', $invoice), [
                'payment_date' => $date,
                'payment_method' => 'cash',
                'amount' => (string) (int) $amount,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertEquals($before + $amount, (float) Payment::where('invoice_id', $invoice->id)->sum('amount'), 'Prasyarat: pembayaran benar-benar tercatat.');
    }

    /**
     * @param  list<string>  $permissionCodes
     */
    private function userWithPermissions(array $permissionCodes, Pop $pop): User
    {
        $code = 'uji_'.uniqid();
        $role = Role::create(['code' => $code, 'name' => 'Role '.$code, 'is_system' => false]);
        $role->permissions()->attach(Permission::whereIn('code', $permissionCodes)->pluck('id'));
        $this->assertSame(count($permissionCodes), $role->permissions()->count(), 'Prasyarat: semua permission ada di tabel permissions.');

        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $scope = UserRoleScope::create(['user_id' => $user->id, 'role_id' => $role->id, 'scope_type' => ScopeType::SELECTED_POP]);
        UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $pop->id]);

        return $user;
    }

    /**
     * @return array<string, array<string, float|int>>
     */
    private function emptyFiguresTanpaTagihan(): array
    {
        $figures = CollectorMonthlyReportService::emptyFigures();
        unset($figures['tagihan']);

        return $figures;
    }

    private function xlsxText($response): string
    {
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $text = $zip->getFromName('xl/worksheets/sheet1.xml').$zip->getFromName('xl/sharedStrings.xml');
        $zip->close();

        return (string) $text;
    }
}
