<?php

namespace Tests\Feature;

use App\Models\CashDeposit;
use App\Models\User;
use App\Services\CashDepositService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsCashLedgerScenario;
use Tests\TestCase;

/**
 * Permintaan user 2026-12-16: "Riwayat Setoran Kas Anda" di Worksheet Admin
 * dulu panel lipat 5 baris — begitu setoran banyak, menumpuk dan sulit
 * dicari saat audit. Kini tab sendiri berfilter periode; halaman Setoran Kas
 * (Owner/atasan) dibagi "Perlu Diperiksa" + "Riwayat" berfilter periode,
 * hasil periksa, penyetor, dan nomor.
 *
 * Keputusan user: riwayat admin TETAP tanpa rincian pelanggan/kolektor (§10).
 *
 * Isi daftar dicek lewat data view, bukan assertDontSee satu halaman: nomor
 * SETKAS juga muncul di lonceng notifikasi layout, jadi "tak terlihat di
 * HTML" bukan ukuran yang benar untuk "tak ada di daftar".
 */
class RiwayatSetoranKasTabDanFilterPeriodeTest extends TestCase
{
    use BuildsCashLedgerScenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-10 09:00:00');
        $this->bootCashLedgerScenario('RSK1');
    }

    /** Admin menerima uang di loket lalu menyetorkannya pada "sekarang". */
    private function setorkanKas(string $kode, float $nominal, ?User $admin = null): CashDeposit
    {
        $admin ??= $this->admin;
        $this->payAtOffice($kode, $nominal, 'cash', $admin, null, $this->kolektor);

        return app(CashDepositService::class)->submit($admin->fresh(), ['channel' => 'tunai_brankas']);
    }

    /** @return list<string> */
    private function nomorDaftar(TestResponse $response, string $key): array
    {
        return collect($response->assertOk()->viewData($key)->items())->pluck('deposit_number')->all();
    }

    private function riwayatAdmin(array $query = []): TestResponse
    {
        return $this->actingAs($this->admin)->get(route('collector-worksheet.index', ['tab' => 'riwayat_kas'] + $query));
    }

    private function riwayatOwner(array $query = []): TestResponse
    {
        return $this->actingAs($this->owner())->get(route('cash-deposits.index', ['tab' => 'riwayat'] + $query));
    }

    // ================= WORKSHEET ADMIN =================

    #[Test]
    public function riwayat_admin_pindah_ke_tab_sendiri_dan_default_bulan_berjalan(): void
    {
        $november = $this->setorkanKas('RSK-NOV', 100000);
        $this->travelTo('2026-12-05 09:00:00');
        $desember = $this->setorkanKas('RSK-DES', 50000);

        // Tab Petugas tak lagi memuat riwayat.
        $petugas = $this->actingAs($this->admin)->get(route('collector-worksheet.index'))->assertOk();
        $petugas->assertSee('Riwayat Setoran Kas')       // label tab
            ->assertDontSee('Riwayat Setoran Kas Anda');
        $this->assertSame('petugas', $petugas->viewData('tab'));

        $riwayat = $this->riwayatAdmin()->assertSee('Riwayat Setoran Kas Anda')->assertSee('Desember 2026');
        $this->assertSame([$desember->deposit_number], $this->nomorDaftar($riwayat, 'kasRiwayat'));
        $this->assertNotContains($november->deposit_number, $this->nomorDaftar($riwayat, 'kasRiwayat'));
    }

    #[Test]
    public function riwayat_admin_bisa_disaring_per_bulan_rentang_tanggal_dan_nomor(): void
    {
        $november = $this->setorkanKas('RSK-NOV', 100000);
        $this->travelTo('2026-12-05 09:00:00');
        $desember = $this->setorkanKas('RSK-DES', 50000);

        $this->assertSame([$november->deposit_number], $this->nomorDaftar($this->riwayatAdmin(['bulan' => '2026-11']), 'kasRiwayat'));

        $rentang = $this->riwayatAdmin(['dari' => '2026-11-01', 'sampai' => '2026-12-31'])->assertSee('01/11/2026 – 31/12/2026');
        $this->assertEqualsCanonicalizing(
            [$november->deposit_number, $desember->deposit_number],
            $this->nomorDaftar($rentang, 'kasRiwayat'),
        );

        $nomor = $this->riwayatAdmin(['dari' => '2026-11-01', 'sampai' => '2026-12-31', 'nomor' => $november->deposit_number]);
        $this->assertSame([$november->deposit_number], $this->nomorDaftar($nomor, 'kasRiwayat'));
    }

    #[Test]
    public function riwayat_admin_tersaring_hasil_periksa_dan_rekap_menandai_selisih(): void
    {
        $kurang = $this->setorkanKas('RSK-K', 100000);
        app(CashDepositService::class)->verify($kurang, $this->owner(), 90000, 'uang kurang');
        $pas = $this->setorkanKas('RSK-P', 40000);
        app(CashDepositService::class)->verify($pas, $this->owner(), 40000);

        $tersaring = $this->riwayatAdmin(['hasil' => 'selisih_kurang']);
        $this->assertSame([$kurang->deposit_number], $this->nomorDaftar($tersaring, 'kasRiwayat'));

        // Rekap seluruh periode (tanpa saringan hasil).
        $rekap = $this->riwayatAdmin()->viewData('kasRekap');
        $this->assertSame(2, $rekap['jumlah']);
        $this->assertSame(1, $rekap['bermasalah']);
        $this->assertSame(130000.0, $rekap['diterima']);
    }

    #[Test]
    public function riwayat_admin_tetap_tanpa_nama_pelanggan_dan_hanya_milik_sendiri(): void
    {
        $milikSendiri = $this->setorkanKas('RSK-OWN', 70000);
        $adminLain = $this->createUser('pop_admin', $this->pop);
        $this->setorkanKas('RSK-LAIN', 30000, $adminLain);

        // Parameter penyetor diabaikan untuk admin: isinya tetap miliknya sendiri.
        $response = $this->riwayatAdmin(['penyetor' => $adminLain->id])
            ->assertDontSee('Pelanggan RSK-OWN')
            ->assertDontSee('name="penyetor"', false);
        $this->assertSame([$milikSendiri->deposit_number], $this->nomorDaftar($response, 'kasRiwayat'));
    }

    // ================= SETORAN KAS (OWNER) =================

    #[Test]
    public function setoran_kas_tab_perlu_diperiksa_hanya_antrean_riwayat_bisa_disaring_hasil(): void
    {
        $sudah = $this->setorkanKas('RSK-S', 60000);
        app(CashDepositService::class)->verify($sudah, $this->owner(), 60000);
        $menunggu = $this->setorkanKas('RSK-M', 25000);

        $periksa = $this->actingAs($this->owner())->get(route('cash-deposits.index'))->assertSee('Perlu Diperiksa');
        $this->assertSame('periksa', $periksa->viewData('tab'));
        $this->assertSame([$menunggu->deposit_number], $this->nomorDaftar($periksa, 'deposits'));

        $this->assertSame([$sudah->deposit_number], $this->nomorDaftar($this->riwayatOwner(['hasil' => 'terverifikasi']), 'deposits'));
        $this->assertEqualsCanonicalizing(
            [$sudah->deposit_number, $menunggu->deposit_number],
            $this->nomorDaftar($this->riwayatOwner(), 'deposits'),
        );

        // Tautan lama `?status=selesai` (bookmark) mendarat di Riwayat.
        $this->actingAs($this->owner())->get(route('cash-deposits.index', ['status' => 'selesai']))
            ->assertOk()
            ->assertViewHas('tab', 'riwayat');
    }

    #[Test]
    public function setoran_kas_riwayat_tersaring_penyetor_dan_periode(): void
    {
        $adminLain = $this->createUser('pop_admin', $this->pop);
        $adminLain->update(['name' => 'Admin Penyetor Dua']);
        $this->setorkanKas('RSK-A1', 10000);
        $punyaLain = $this->setorkanKas('RSK-A2', 20000, $adminLain);
        $this->travelTo('2026-12-02 09:00:00');
        $this->setorkanKas('RSK-A3', 30000, $adminLain);

        $response = $this->riwayatOwner(['bulan' => '2026-11', 'penyetor' => $adminLain->id])
            ->assertSee('Admin Penyetor Dua');
        $this->assertSame([$punyaLain->deposit_number], $this->nomorDaftar($response, 'deposits'));
        // Pilihan penyetor = yang pernah menyetor dalam scope.
        $this->assertEqualsCanonicalizing(
            [$this->admin->id, $adminLain->id],
            $response->viewData('depositors')->pluck('id')->all(),
        );
    }

    #[Test]
    public function setoran_milik_pemeriksa_sendiri_tetap_terlihat_di_riwayat(): void
    {
        // Kasus dev 2026-12-16: Owner menyetor kasnya sendiri → tak pernah
        // masuk antrean (pemeriksa ≠ penyetor) dan dulu terasa "hilang".
        $owner = $this->owner();
        $this->payAtOffice('RSK-OWNER', 15000, 'cash', $owner, null, $this->kolektor);
        $milikOwner = app(CashDepositService::class)->submit($owner->fresh(), ['channel' => 'tunai_brankas']);

        $this->assertNotContains($milikOwner->deposit_number, $this->nomorDaftar($this->actingAs($owner)->get(route('cash-deposits.index')), 'deposits'));
        $this->assertContains($milikOwner->deposit_number, $this->nomorDaftar($this->riwayatOwner(), 'deposits'));
    }

    #[Test]
    public function sesudah_diperiksa_kembali_ke_riwayat_tersaring_setoran_itu(): void
    {
        $kas = $this->setorkanKas('RSK-V', 45000);
        $tujuan = route('cash-deposits.index', ['tab' => 'riwayat', 'bulan' => '2026-11', 'nomor' => $kas->deposit_number]);

        $this->actingAs($this->owner())
            ->post(route('cash-deposits.verify', $kas), ['declared_amount' => '45.000'])
            ->assertRedirect($tujuan);

        $response = $this->actingAs($this->owner())->get($tujuan)->assertSee('Terverifikasi');
        $this->assertSame([$kas->deposit_number], $this->nomorDaftar($response, 'deposits'));
    }
}
