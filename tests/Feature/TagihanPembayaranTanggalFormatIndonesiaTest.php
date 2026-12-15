<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsCollectorMonthlyScenario;
use Tests\TestCase;

/**
 * Gejala (permintaan user 2026-12-15, ADHOC-381 tahap 2): halaman Tagihan &
 * Pembayaran menampilkan periode mentah "2026-05" — daftar tagihan, detail,
 * form bayar, laporan tagihan, modal Bayar Cepat (JSON), dan pesan error
 * tutup buku. Keputusan user: periode tampil "05/2026".
 *
 * Yang dijaga juga: nilai MESIN tetap "Y-m". JSON `billing_period` tetap
 * "2026-05" (dipakai klien lain); label tampilan lewat field terpisah
 * `billing_period_label`.
 */
class TagihanPembayaranTanggalFormatIndonesiaTest extends TestCase
{
    use BuildsCollectorMonthlyScenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-20 10:00:00'));
        $this->seedBase();
    }

    public function test_daftar_tagihan_menampilkan_periode_mm_yyyy(): void
    {
        $admin = $this->loginAsAdmin();
        $this->makeInvoice($this->makePop('POP-Tgl-Index'), '2026-05', 150000);

        $response = $this->actingAs($admin)->get(route('invoices.index'));

        $response->assertOk();
        $response->assertSee('font-mono">05/2026</td>', false);
        $response->assertDontSee('font-mono">2026-05</td>', false);
    }

    public function test_detail_tagihan_menampilkan_periode_mm_yyyy(): void
    {
        $admin = $this->loginAsAdmin();
        $invoice = $this->makeInvoice($this->makePop('POP-Tgl-Show'), '2026-05', 150000);

        $html = $this->actingAs($admin)->get(route('invoices.show', $invoice->id))->assertOk()->getContent();

        $this->assertStringContainsString('font-mono font-semibold">05/2026</span>', $html);
        $this->assertStringNotContainsString('>2026-05<', $html);
        $this->assertStringNotContainsString('Periode 2026-05', $html);
    }

    public function test_json_modal_bayar_cepat_membawa_label_periode_tanpa_mengubah_nilai_mesin(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->makePop('POP-Tgl-Json');
        $older = $this->makeInvoice($pop, '2026-04', 150000);
        $invoice = $this->makeInvoice($pop, '2026-05', 150000, customer: $older->customer);

        $response = $this->actingAs($admin)->getJson(route('invoices.show', $invoice->id));

        $response->assertOk();
        $response->assertJsonPath('billing_period', '2026-05');
        $response->assertJsonPath('billing_period_label', '05/2026');
        $response->assertJsonPath('older_unpaid_invoices.0.billing_period', '2026-04');
        $response->assertJsonPath('older_unpaid_invoices.0.billing_period_label', '04/2026');
    }

    public function test_form_bayar_menampilkan_periode_mm_yyyy(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->makePop('POP-Tgl-Create');
        $older = $this->makeInvoice($pop, '2026-04', 150000);
        $invoice = $this->makeInvoice($pop, '2026-05', 150000, customer: $older->customer);

        $html = $this->actingAs($admin)
            ->get(route('invoices.payments.create', $invoice->id))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('05/2026', $html);
        $this->assertStringContainsString('04/2026 — '.$older->invoice_number, $html);
        $this->assertStringNotContainsString('>2026-05<', $html);
        $this->assertStringNotContainsString('2026-04 — ', $html);
    }

    public function test_laporan_tagihan_menampilkan_periode_mm_yyyy(): void
    {
        $admin = $this->loginAsAdmin();
        $this->makeInvoice($this->makePop('POP-Tgl-Report'), '2026-06', 150000);

        $html = $this->actingAs($admin)
            ->get(route('reports.invoices.index'))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/>\s*06\/2026\s*</', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*2026-06\s*</', $html);
    }

    public function test_pesan_tutup_buku_menampilkan_periode_mm_yyyy(): void
    {
        $admin = $this->loginAsAdmin();
        $invoice = $this->makeInvoice($this->makePop('POP-Tgl-Locked'), '2026-05', 150000);

        // 20 Juni → Mei sudah tutup buku (kunci diturunkan dari kalender).
        $response = $this->actingAs($admin)->postJson(route('invoices.payments.store', $invoice->id), [
            'payment_date' => '2026-05-15',
            'payment_method' => 'cash',
            'amount' => 150000,
        ]);

        $response->assertStatus(422);
        $message = (string) $response->json('errors.payment_date.0');
        $this->assertStringContainsString('Periode 05/2026 sudah tutup buku', $message);
        $this->assertStringContainsString('01/06/2026', $message);
    }
}
