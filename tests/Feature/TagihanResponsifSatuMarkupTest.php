<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Pop;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Halaman Tagihan responsif (HP/tablet/laptop/desktop) memakai SATU markup
 * tabel dengan kolom dilipat per breakpoint — bukan tabel + daftar kartu
 * terpisah. Alasannya: patch realtime (`applyInvoiceUpdate`) mencari baris
 * lewat id. Markup ganda = id ganda, dan patch cuma kena salah satunya.
 *
 * Filter di HP pindah ke bottom sheet, tapi tetap field yang sama dalam satu
 * <form> — field ganda bakal mengirim dua nilai `pop_id`/`status` sekaligus.
 */
class TagihanResponsifSatuMarkupTest extends TestCase
{
    use RefreshDatabase;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $pop = Pop::create([
            'code' => 'POP-RSP',
            'pop_code' => 'RSP',
            'registration_prefix' => 'C',
            'cid_prefix' => 'R',
            'name' => 'Region Responsif',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'customer_code' => 'C-RSP-0001',
            'full_name' => 'Pelanggan Responsif',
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

        $this->invoice = Invoice::create([
            'invoice_number' => 'INV-RSP-0001',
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
            'paid_amount' => 50000,
            'remaining_amount' => 100000,
            'invoice_status' => 'sebagian',
        ]);
    }

    #[Test]
    public function id_target_patch_realtime_cuma_dirender_sekali_per_tagihan(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('invoices.index'))->assertOk()->getContent();
        $id = $this->invoice->id;

        foreach (['invoice-row-', 'invoice-remaining-', 'invoice-status-badge-', 'invoice-pay-btn-'] as $prefix) {
            $this->assertSame(1, substr_count($html, 'id="'.$prefix.$id.'"'), "id {$prefix}{$id} harus tepat satu.");
        }
    }

    #[Test]
    public function sisa_tagihan_yang_dipatch_realtime_terpisah_dari_sub_teks_total_di_hp(): void
    {
        $this->loginAsAdmin();

        $response = $this->get(route('invoices.index'))->assertOk();

        // patch realtime menimpa textContent elemen ber-id ini — kalau id-nya
        // di <td>, sub-teks "dari Rp …" (Total versi HP) ikut terhapus.
        $this->assertMatchesRegularExpression(
            '#<span id="invoice-remaining-'.$this->invoice->id.'"[^>]*>Rp 100\.000</span>#',
            $response->getContent(),
        );
        $response->assertSee('dari Rp 150.000');
    }

    /**
     * Regresi 2026-12-16: tanpa `contain: paint` di wadah scroll tabel, Chrome
     * HP melebarkan layout viewport (425 → 648px) dan zoom-out seluruh halaman
     * jadi ±0,65×. Gejala hanya muncul dengan emulasi mobile — dibuktikan
     * lewat Playwright `isMobile`, test ini cuma menjaga kelasnya tak hilang.
     */
    #[Test]
    public function wadah_scroll_tabel_mengurung_lebar_tabel_supaya_hp_tidak_zoom_out(): void
    {
        $this->loginAsAdmin();

        $this->get(route('invoices.index'))
            ->assertOk()
            ->assertSee('class="overflow-x-auto overscroll-x-contain [contain:paint]"', false);
    }

    /**
     * HP/tablet (panel < 52rem): tombol aksi dibungkus satu tombol [Aksi] + pop-up,
     * tapi tombol Bayar tetap dirender SEKALI (id dipatch realtime) dan
     * wadahnya tak boleh diberi kelas display — kelas display container-query
     * akan menimpa `hidden` dari patch realtime, Bayar muncul lagi di tagihan
     * lunas. Sticky dihapus (permintaan user 2026-12-16).
     */
    #[Test]
    public function aksi_di_hp_tablet_jadi_popup_tanpa_tombol_bayar_kedua(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('invoices.index'))->assertOk()->getContent();
        $id = $this->invoice->id;

        // Tombol [Aksi] membawa URL dari server & memicu satu pop-up bersama.
        $this->assertMatchesRegularExpression(
            '#<button type="button"\s+data-invoice-id="'.$id.'"[^>]*data-detail-url="'.preg_quote(route('invoices.show', $id), '#').'"[^>]*aria-haspopup="menu"#s',
            $html,
        );
        $this->assertSame(1, substr_count($html, 'id="invoice-aksi-popover"'));
        $this->assertStringContainsString('x-teleport="body"', $html);

        // Pop-up meng-klik tombol Bayar asli — tak ada tombol Bayar / target POST kedua.
        $this->assertSame(1, substr_count($html, 'id="invoice-pay-btn-'.$id.'"'));
        $this->assertSame(1, substr_count($html, 'data-payment-store-url="'.route('invoices.payments.store', $id).'"'));
        // Wadah Bayar tanpa kelas display: realtime menyembunyikannya dgn `hidden`.
        $this->assertStringContainsString('<span id="invoice-pay-btn-'.$id.'" class="">', $html);

        // Kolom sticky (dulu tambalan geser tabel) sudah dihapus.
        $this->assertStringNotContainsString('@max-[64rem]:sticky', $html);
    }

    /**
     * Modal Bayar Cepat di HP: layar penuh, form yang di-scroll; header & footer
     * harus anak LANGSUNG <form> — sticky bawah tak bisa keluar dari induknya,
     * dulu footer di kolom kanan jadi tombol baru terlihat setelah scroll habis.
     */
    #[Test]
    public function modal_bayar_cepat_hp_header_footer_sticky_di_form(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('invoices.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<form id="quick-payment-form" class="[^"]*max-md:h-dvh max-md:overflow-y-auto#', $html);
        $this->assertMatchesRegularExpression('#<form id="quick-payment-form"[^>]*>\s*<!-- Modal Header[^>]*>\s*<div class="[^"]*max-md:sticky max-md:top-0#', $html);
        // Footer: setelah kolom kanan ditutup, langsung di dalam form, lalu </form>.
        $this->assertMatchesRegularExpression('#<div class="md:col-start-2 [^"]*max-md:sticky max-md:bottom-0[^"]*">\s*<button type="button" onclick="closeQuickPaymentModal\(\)"[\s\S]*?id="qp-submit-btn"[\s\S]*?</button>\s*</div>\s*</form>#', $html);
    }

    #[Test]
    public function filter_hp_di_bottom_sheet_tanpa_field_ganda(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('invoices.index'))->assertOk()->getContent();

        $this->assertStringContainsString('id="invoice-filter-sheet"', $html);
        foreach (['search', 'pop_id', 'billing_period', 'invoice_type', 'status'] as $field) {
            $this->assertSame(1, substr_count($html, 'name="'.$field.'"'), "Field {$field} harus tepat satu.");
        }
    }
}
