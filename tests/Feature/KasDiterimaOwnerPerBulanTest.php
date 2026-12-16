<?php

namespace Tests\Feature;

use App\Models\CashDeposit;
use App\Services\CashDepositService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsCashLedgerScenario;
use Tests\TestCase;

/**
 * Keputusan user 2026-12-16: kartu "Kas Diterima" di Setoran Kas = arus PER
 * BULAN — Brankas (cash), Masuk Bank (transfer), Dalam Perjalanan (klaim
 * belum diperiksa) — default bulan berjalan, bisa dipilih bulan sebelumnya.
 *
 * Dulu Brankas kumulatif sejak awal waktu. Karena uang keluar dari brankas
 * tak pernah dicatat, angkanya cuma naik dan tak bisa dipakai membaca bulan
 * tertentu.
 */
class KasDiterimaOwnerPerBulanTest extends TestCase
{
    use BuildsCashLedgerScenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-10 09:00:00');
        $this->bootCashLedgerScenario('KDB1');
    }

    private function setorkanKas(string $kode, float $nominal, string $channel = 'tunai_brankas'): CashDeposit
    {
        $this->payAtOffice($kode, $nominal, 'cash', null, null, $this->kolektor);

        return app(CashDepositService::class)->submit($this->admin->fresh(), [
            'channel' => $channel,
            'bank_name' => $channel === 'transfer_bank' ? 'BCA' : null,
            'reference_no' => $channel === 'transfer_bank' ? 'TRX-'.$kode : null,
        ]);
    }

    private function periksa(CashDeposit $kas, float $nominal): void
    {
        app(CashDepositService::class)->verify($kas, $this->owner(), $nominal);
    }

    private function kartu(array $query = []): TestResponse
    {
        return $this->actingAs($this->owner())->get(route('cash-deposits.index', $query))->assertOk();
    }

    #[Test]
    public function kartu_default_bulan_berjalan_dan_bisa_pilih_bulan_lalu(): void
    {
        // November: tunai 100rb + transfer 40rb diperiksa; 15rb belum diperiksa.
        $this->periksa($this->setorkanKas('KDB-N1', 100000), 100000);
        $this->periksa($this->setorkanKas('KDB-N2', 40000, 'transfer_bank'), 40000);
        $this->setorkanKas('KDB-N3', 15000);

        // Desember: tunai 70rb diperiksa; 5rb belum diperiksa.
        $this->travelTo('2026-12-03 09:00:00');
        $this->periksa($this->setorkanKas('KDB-D1', 70000), 70000);
        $this->setorkanKas('KDB-D2', 5000);

        $desember = $this->kartu()->assertSee('Desember 2026');
        $this->assertSame(70000.0, $desember->viewData('ownerBrankas'));
        $this->assertSame(0.0, $desember->viewData('ownerBank')['total']);
        $this->assertSame(5000.0, $desember->viewData('ownerDalamPerjalanan'));

        $november = $this->kartu(['kas_bulan' => '2026-11'])->assertSee('November 2026');
        $this->assertSame(100000.0, $november->viewData('ownerBrankas'));
        $this->assertSame(40000.0, $november->viewData('ownerBank')['total']);
        $this->assertSame(15000.0, $november->viewData('ownerDalamPerjalanan'));
    }

    #[Test]
    public function brankas_berpatokan_tanggal_diperiksa_bukan_tanggal_setor(): void
    {
        // Disetor akhir November, baru dihitung Owner awal Desember → kas Desember.
        $kas = $this->setorkanKas('KDB-X', 80000);
        $this->travelTo('2026-12-01 08:00:00');
        $this->periksa($kas, 80000);

        $this->assertSame(0.0, $this->kartu(['kas_bulan' => '2026-11'])->viewData('ownerBrankas'));
        $this->assertSame(80000.0, $this->kartu(['kas_bulan' => '2026-12'])->viewData('ownerBrankas'));
    }

    #[Test]
    public function ganti_bulan_kartu_tidak_mereset_tab_dan_filter_riwayat(): void
    {
        $this->kartu(['tab' => 'riwayat', 'bulan' => '2026-10', 'kas_bulan' => '2026-11'])
            ->assertViewHas('tab', 'riwayat')
            ->assertSee('<input type="hidden" name="tab" value="riwayat">', false)
            ->assertSee('<input type="hidden" name="bulan" value="2026-10">', false);
    }

    #[Test]
    public function kas_bulan_tak_sah_jatuh_ke_bulan_berjalan(): void
    {
        $this->kartu(['kas_bulan' => '2026-13'])->assertViewHas('kasBulan', '2026-11');
        $this->kartu(['kas_bulan' => 'abc'])->assertViewHas('kasBulan', '2026-11');
    }
}
