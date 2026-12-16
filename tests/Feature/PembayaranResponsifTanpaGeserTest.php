<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Halaman Riwayat Pembayaran dulu tabel 10 kolom polos di dalam
 * overflow-x-auto: di HP & tablet harus digeser ke samping. Sekarang satu
 * markup tabel yang melipat kolom lewat container query panel, dan di bawah
 * 52rem tiap baris jadi kartu grid. Visualnya dicek Playwright; test ini
 * menjaga kerangka markup-nya supaya tidak diam-diam balik ke tabel geser.
 */
class PembayaranResponsifTanpaGeserTest extends TestCase
{
    use RefreshDatabase;

    private Payment $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $pop = Pop::create([
            'code' => 'POP-PRS',
            'pop_code' => 'PRS',
            'registration_prefix' => 'C',
            'cid_prefix' => 'P',
            'name' => 'Region Bayar Responsif',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'customer_code' => 'C-PRS-0001',
            'full_name' => 'Pelanggan Bayar Responsif',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'pop_id' => $pop->id,
            'address' => 'Jl. Responsif',
        ]);

        $package = InternetPackage::query()->firstOrFail();

        $service = CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $package->id,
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
            'invoice_number' => 'INV-PRS-0001',
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $package->id,
            'billing_period' => '2026-06',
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

        $this->payment = Payment::create([
            'payment_number' => 'PAY-PRS-0001',
            'invoice_id' => $invoice->id,
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'payment_date' => '2026-06-13',
            'payment_method' => 'cash',
            'amount' => 150000,
            'received_by' => User::query()->value('id'),
            'payment_status' => 'valid',
            'note' => 'Pembayaran test.',
        ]);
    }

    #[Test]
    public function panel_tabel_memakai_container_query_dan_contain_paint(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('payments.index'))->assertOk()->getContent();

        // Ambang lipat kolom dihitung dari lebar PANEL, bukan viewport.
        $this->assertMatchesRegularExpression('#<div class="[^"]*@container[^"]*rounded-xl[^"]*">#', $html);
        // Tanpa contain:paint, Chrome Android zoom-out seluruh halaman.
        $this->assertStringContainsString('overflow-x-auto overscroll-x-contain [contain:paint]', $html);
        $this->assertStringContainsString('<thead class="@max-[52rem]:hidden">', $html);
    }

    #[Test]
    public function baris_pembayaran_jadi_kartu_grid_di_hp_dan_tablet(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('payments.index'))->assertOk()->getContent();

        $this->assertStringContainsString("@max-[40rem]:[grid-template-areas:'trx_aksi'_'cust_cust'_'metode_nominal']", $html);
        $this->assertStringContainsString("@min-[40rem]:[grid-template-areas:'trx_cust_nominal_aksi'_'trx_cust_metode_aksi']", $html);
        foreach (['trx', 'cust', 'metode', 'nominal', 'aksi'] as $area) {
            $this->assertStringContainsString("@max-[52rem]:[grid-area:{$area}]", $html, "Sel area {$area} harus ada.");
        }
    }

    #[Test]
    public function kolom_yang_dilipat_tetap_terbaca_sebagai_sub_teks(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('payments.index'))->assertOk()->getContent();

        // No. Invoice & Tanggal disembunyikan sebagai kolom di panel < 72rem,
        // jadi wajib muncul lagi di bawah No. Transaksi.
        $this->assertMatchesRegularExpression(
            '#<div class="@min-\[72rem\]:hidden[^"]*">\s*<a href="[^"]+"[^>]*>INV-PRS-0001</a>\s*<div class="font-mono">13/06/2026</div>#',
            $html,
        );
        // Region → sub-teks Pelanggan, Penerima → sub-teks Metode (panel < 90rem).
        $this->assertMatchesRegularExpression('#<div class="@min-\[90rem\]:hidden text-xs text-text-muted">Region Bayar Responsif</div>#', $html);
        $this->assertMatchesRegularExpression('#<div class="@min-\[90rem\]:hidden mt-1 text-xs text-text-muted">\s*Bayar Langsung\s*</div>#', $html);
    }

    #[Test]
    public function tombol_aksi_di_kartu_punya_label_dan_ukuran_sentuh(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('payments.index'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Aksi pembayaran PAY-PRS-0001"', $html);
        $this->assertStringContainsString('@max-[52rem]:h-10', $html);
        $this->assertStringContainsString('<span class="hidden @max-[52rem]:inline">Aksi</span>', $html);
    }

    #[Test]
    public function tombol_aksi_seragam_dengan_halaman_tagihan(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('payments.index'))->assertOk()->getContent();

        // Ikon ⋯ mendatar — sama dengan tombol [Aksi] di halaman Tagihan.
        // Dulu Pembayaran pakai ⋮ tegak 28px: dua halaman, dua bentuk.
        $this->assertStringContainsString('d="M5 12h.01M12 12h.01M19 12h.01"', $html);
        $this->assertStringNotContainsString('M12 6.75a1.5 1.5 0 110-3', $html);
        // Tabel: ikon saja 32px; kartu: "Aksi ⋯" 40px.
        $this->assertStringContainsString('w-8 h-8 @max-[52rem]:w-auto @max-[52rem]:h-10 @max-[52rem]:px-3', $html);
    }

    #[Test]
    public function tombol_aksi_berwarna_sky_dan_berpanah_di_tagihan_maupun_pembayaran(): void
    {
        $this->loginAsAdmin();

        // Dulu putih-abu: user lapor tombol Aksi "seperti tidak terlihat".
        // Kedua halaman wajib sama: sky lembut + panah bawah (berputar saat terbuka) di kartu.
        $style = 'bg-sky-50 dark:bg-sky-500/10';
        $chevron = 'group-aria-expanded:rotate-180';

        foreach ([route('payments.index'), route('invoices.index')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('#aria-haspopup="menu"[^>]*class="[^"]*group border border-sky-300[^"]*'.preg_quote($style, '#').'#', $html, $url);
            $this->assertStringContainsString($chevron, $html, $url);
        }
    }

    #[Test]
    public function filter_hp_di_bottom_sheet_tanpa_field_ganda(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('payments.index', ['method' => 'cash']))->assertOk()->getContent();

        // HP: kotak cari + tombol [Filter] (badge 1 filter aktif) → bottom sheet.
        // Field tetap satu salinan dalam satu <form> — field ganda = dua nilai terkirim.
        $this->assertStringContainsString('id="payment-filter-sheet"', $html);
        $this->assertStringContainsString('aria-controls="payment-filter-sheet"', $html);
        $this->assertMatchesRegularExpression('#rounded-full bg-sky-600 text-white text-\[11px\] font-semibold tabular-nums">1</span>#', $html);
        // Hitung di dalam form filter saja: form "Baris per halaman" di bawah
        // tabel sengaja membawa filter aktif sebagai input hidden.
        $this->assertSame(1, preg_match('#<form action="'.preg_quote(route('payments.index'), '#').'" method="GET"\s+x-data="\{ sheetOpen: false \}".*?</form>#s', $html, $form));
        foreach (['search', 'date_from', 'date_to', 'pop_id', 'method'] as $field) {
            $this->assertSame(1, substr_count($form[0], 'name="'.$field.'"'), "Field {$field} harus tepat satu.");
        }
    }

    #[Test]
    public function ringkasan_di_hp_dua_kolom(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('payments.index'))->assertOk()->getContent();

        // Dulu grid-cols-1 di HP: 4 baris bertumpuk sebelum tabel terlihat.
        $this->assertStringContainsString('<div class="grid grid-cols-2 lg:grid-cols-4 gap-px bg-border', $html);
    }

    #[Test]
    public function menu_aksi_berupa_pop_up_melayang_seperti_tagihan(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('payments.index'))->assertOk()->getContent();

        // Satu pop-up untuk seluruh daftar, di-teleport ke <body> (kalau di dalam
        // panel ia terpotong overflow + contain:paint). Dulu action sheet modal.
        $this->assertSame(1, substr_count($html, 'id="payment-aksi-popover"'));
        $this->assertStringContainsString('x-teleport="body"', $html);
        $this->assertStringContainsString('aria-haspopup="menu"', $html);
        $this->assertStringNotContainsString('modalVisible', $html);
        // URL tujuan menu dari route() server, bukan dirakit klien.
        $this->assertStringContainsString("showUrl: '".route('payments.show', $this->payment->id)."'", $html);
        $this->assertStringContainsString("receiptUrl: '".route('payments.receipt', $this->payment->id)."'", $html);
    }
}
