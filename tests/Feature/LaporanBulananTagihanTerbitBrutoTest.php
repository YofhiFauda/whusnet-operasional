<?php

namespace Tests\Feature;

use App\Services\CollectorMonthlyReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCollectorMonthlyScenario;
use Tests\TestCase;

/**
 * ADHOC-351 T1 — membuktikan bug lama: Tagihan Terbit NET (sudah dipotong
 * diskon) membuat Total Pembayaran lebih besar dari Tagihan Terbit begitu
 * invoice berdiskon dibayar lunas. Contoh persis dari
 * docs/plan/billing/rancangan-diskon-tagihan.md §2 T1.
 */
class LaporanBulananTagihanTerbitBrutoTest extends TestCase
{
    use BuildsCollectorMonthlyScenario, RefreshDatabase;

    public function test_tagihan_terbit_bruto_dan_piutang_nol_saat_diskon_melunasi_tagihan(): void
    {
        $this->seedBase();
        $branch = $this->makePop('Cabang Bruto');

        // subtotal 150.000, diskon 20.000 → total_amount 130.000.
        $invoice = $this->makeInvoice($branch, '2026-08', 130000, discount: 20000);
        $this->makePayment($invoice, 130000, '2026-08-13');

        $f = app(CollectorMonthlyReportService::class)->figures('2026-08', [$branch->id])[$branch->id]['tagihan'];

        $this->assertEquals(150000, $f['tagihan_terbit']);
        $this->assertEquals(20000, $f['diskon']);
        $this->assertEquals(130000, $f['bulanan']);
        // Total Pembayaran = bulanan(130.000) + dimuka(0) + diskon(20.000) = 150.000.
        $this->assertEquals(150000, $f['total_pembayaran']);
        $this->assertEquals(0, $f['piutang']);
        // Dengan nilai lama (net = 130.000) Total Pembayaran(150.000) akan
        // melebihi Tagihan Terbit — bug yang diperbaiki T1.
        $this->assertLessThanOrEqual($f['tagihan_terbit'], $f['total_pembayaran']);
    }
}
