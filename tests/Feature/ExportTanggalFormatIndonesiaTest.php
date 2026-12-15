<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\SimpleExcel\SimpleExcelReader;
use Tests\Concerns\BuildsCollectorMonthlyScenario;
use Tests\TestCase;

/**
 * Keputusan user 2026-12-15 (ADHOC-381 tahap 3): kolom tanggal di export CSV
 * DAN XLSX ditulis "05/06/2026", periode "06/2026" — termasuk CSV, dengan
 * risiko yang sudah dijelaskan (Excel ber-setelan Inggris/US bisa membaca
 * tanggal ≤ 12 tertukar hari/bulan).
 *
 * Nilai mesin di JSON tetap utuh: `tanggal` di rincian Laporan Kolektor
 * Bulanan tetap mentah; label tampilan lewat `tanggal_label`.
 */
class ExportTanggalFormatIndonesiaTest extends TestCase
{
    use BuildsCollectorMonthlyScenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-20 10:00:00'));
        $this->seedBase();
    }

    public function test_export_csv_laporan_tagihan_menulis_tanggal_dan_periode_format_indonesia(): void
    {
        $admin = $this->loginAsAdmin();
        $invoice = $this->makeInvoice($this->makePop('POP-Exp-Inv'), '2026-06', 150000);
        $invoice->forceFill(['issue_date' => '2026-06-01', 'due_date' => '2026-06-10'])->saveQuietly();

        $content = $this->actingAs($admin)->get(route('reports.invoices.export'))->assertOk()->streamedContent();

        $this->assertStringContainsString('06/2026,01/06/2026,10/06/2026', $content);
        $this->assertStringNotContainsString('2026-06-01', $content);
    }

    public function test_export_xlsx_laporan_tagihan_menulis_tanggal_format_indonesia(): void
    {
        $admin = $this->loginAsAdmin();
        $invoice = $this->makeInvoice($this->makePop('POP-Exp-Xlsx'), '2026-06', 150000);
        $invoice->forceFill(['issue_date' => '2026-06-01', 'due_date' => '2026-06-10'])->saveQuietly();

        $response = $this->actingAs($admin)->get(route('reports.invoices.export-xlsx'))->assertOk();
        $row = SimpleExcelReader::create($response->getFile()->getPathname(), 'xlsx')->getRows()->first();

        $values = array_values($row);
        $this->assertContains('06/2026', $values);
        $this->assertContains('01/06/2026', $values);
        $this->assertContains('10/06/2026', $values);
    }

    public function test_export_csv_laporan_pembayaran_menulis_tanggal_bayar_format_indonesia(): void
    {
        $admin = $this->loginAsAdmin();
        $invoice = $this->makeInvoice($this->makePop('POP-Exp-Pay'), '2026-06', 150000);
        $this->makePayment($invoice, 150000, '2026-06-05');

        $content = $this->actingAs($admin)->get(route('reports.payments.export'))->assertOk()->streamedContent();

        $this->assertStringContainsString(',05/06/2026,', $content);
        $this->assertStringNotContainsString('2026-06-05', $content);
    }

    public function test_export_csv_laporan_pelanggan_menulis_tanggal_registrasi_format_indonesia(): void
    {
        $admin = $this->loginAsAdmin();
        $customer = $this->makeCustomer($this->makePop('POP-Exp-Cust'));
        $customer->forceFill(['registration_date' => '2026-06-03'])->saveQuietly();

        $content = $this->actingAs($admin)->get(route('reports.customers.export'))->assertOk()->streamedContent();

        $this->assertStringContainsString('03/06/2026', $content);
        $this->assertStringNotContainsString('2026-06-03', $content);
    }

    public function test_rincian_laporan_kolektor_membawa_label_tanggal_dan_export_format_indonesia(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->makePop('POP-Exp-Kol');
        $invoice = $this->makeInvoice($pop, '2026-06', 150000);
        $this->makePayment($invoice, 150000, '2026-06-05');

        $params = ['period' => '2026-06', 'pop_id' => $pop->id, 'block' => 'uang_diterima', 'column' => 'bulanan'];

        $json = $this->actingAs($admin)->getJson(route('reports.collector-monthly.detail', $params))->assertOk();
        $this->assertStringStartsWith('2026-06-05', (string) $json->json('rows.0.tanggal'));
        $this->assertSame('05/06/2026', $json->json('rows.0.tanggal_label'));

        $response = $this->actingAs($admin)->get(route('reports.collector-monthly.detail-export', $params))->assertOk();
        $row = SimpleExcelReader::create($response->getFile()->getPathname(), 'xlsx')->getRows()->first();
        $this->assertSame('05/06/2026', $row['Tanggal']);
    }
}
