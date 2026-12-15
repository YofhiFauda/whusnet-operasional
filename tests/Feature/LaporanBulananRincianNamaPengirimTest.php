<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\User;
use App\Services\CollectorMonthlyReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Spatie\SimpleExcel\SimpleExcelReader;
use Tests\Concerns\BuildsCollectorMonthlyScenario;
use Tests\TestCase;

/**
 * Rincian Laporan Bulanan Admin memuat Nama Pengirim tiap transaksi bayar
 * (permintaan user 2026-12-15) — supaya bisa dicocokkan dengan mutasi
 * rekening / setoran kolektor. Baris agregat tagihan (bukan transaksi
 * bayar) tak punya pengirim.
 */
class LaporanBulananRincianNamaPengirimTest extends TestCase
{
    use BuildsCollectorMonthlyScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $owner;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-15 10:00:00');
        $this->seedBase();

        $this->pop = $this->makePop('Region Jetis');
        $this->owner = $this->ownerUser();
        $this->customer = $this->makeCustomer($this->pop);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function service(): CollectorMonthlyReportService
    {
        return app(CollectorMonthlyReportService::class);
    }

    private function bayarTransfer(float $amount, float $overpay = 0, string $period = '2026-09'): Payment
    {
        $invoice = $this->makeInvoice($this->pop, $period, 150000, customer: $this->customer);
        $payment = $this->makePayment($invoice, $amount, '2026-09-10', overpay: $overpay, method: 'transfer');
        $payment->update(['sender_name' => 'Ayu Lestari']);

        return $payment;
    }

    #[Test]
    public function rincian_bulanan_memuat_nama_pengirim(): void
    {
        $this->bayarTransfer(150000);

        $rows = $this->service()->detail('2026-09', $this->pop->id, 'tagihan', 'bulanan');

        $this->assertCount(1, $rows);
        $this->assertSame('Ayu Lestari', $rows[0]['pengirim']);
    }

    #[Test]
    public function rincian_uang_diterima_total_memuat_nama_pengirim(): void
    {
        $this->bayarTransfer(150000);

        $rows = $this->service()->detail('2026-09', $this->pop->id, 'uang_diterima', 'total');

        $this->assertSame('Ayu Lestari', $rows[0]['pengirim']);
    }

    #[Test]
    public function rincian_lebih_bayar_memuat_nama_pengirim(): void
    {
        $this->bayarTransfer(150000, overpay: 20000);

        $rows = $this->service()->detail('2026-09', $this->pop->id, 'uang_diterima', 'lebih_bayar');

        $this->assertSame('Ayu Lestari', $rows[0]['pengirim']);
    }

    #[Test]
    public function rincian_tagihan_terbit_tanpa_pengirim(): void
    {
        $this->bayarTransfer(150000);

        $rows = $this->service()->detail('2026-09', $this->pop->id, 'tagihan', 'tagihan_terbit');

        $this->assertNull($rows[0]['pengirim']);
    }

    #[Test]
    public function export_rincian_punya_kolom_nama_pengirim(): void
    {
        $this->bayarTransfer(150000);

        $response = $this->actingAs($this->owner)->get(route('reports.collector-monthly.detail-export', [
            'period' => '2026-09', 'pop_id' => $this->pop->id, 'block' => 'tagihan', 'column' => 'bulanan',
        ]))->assertOk();

        $rows = SimpleExcelReader::create($response->getFile()->getPathname(), 'xlsx')->getRows()->all();

        $this->assertSame('Ayu Lestari', $rows[0]['Nama Pengirim']);
    }

    #[Test]
    public function modal_rincian_punya_kolom_nama_pengirim(): void
    {
        $this->actingAs($this->owner)
            ->get(route('reports.collector-monthly.index', ['period' => '2026-09']))
            ->assertOk()
            ->assertSee('Nama Pengirim')
            ->assertSee('row.pengirim', false);
    }
}
