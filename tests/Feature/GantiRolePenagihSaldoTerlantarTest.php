<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Models\CollectorDeposit;
use App\Services\CollectorBalanceService;
use App\Services\CollectorDepositService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\Concerns\GantiRoleUser;
use Tests\TestCase;

/**
 * ADHOC-386: saldo dihitung dari `payments.collected_by` (bukan role). Kalau
 * penagih diganti ke role yang bukan penagih DAN bukan teknisi, tak ada satu
 * halaman pun yang menampilkan saldonya lagi — uang perusahaan "lenyap".
 * Ke role teknisi boleh: saldonya muncul di Worksheet Teknisi (simetris dengan
 * pic_gudang → pic_gudang_kolektor, keputusan user opsi b).
 */
class GantiRolePenagihSaldoTerlantarTest extends TestCase
{
    use BuildsAgentScenario;
    use GantiRoleUser;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
    }

    #[Test]
    public function kolektor_ke_sales_ditolak_kalau_saldo_belum_disetor(): void
    {
        $pop = $this->makePop('GRS1');
        $kolektor = $this->makeUser('kolektor', $pop);
        $invoice = $this->makeInvoice($this->makeCustomer($pop, 'C-SLD-001'), 150000);
        $this->makeCollectedPayment($kolektor, $invoice, 150000);

        $this->gantiRole($kolektor, 'sales', $pop)->assertRedirect(route('users.edit', $kolektor));

        $this->assertRoleTetap($kolektor, 'kolektor');
        $this->get(route('users.edit', $kolektor))->assertSee('uang tagihan yang belum beres');
    }

    #[Test]
    public function ditolak_kalau_setoran_menunggu_verifikasi(): void
    {
        $pop = $this->makePop('GRS2');
        $kolektor = $this->makeUser('kolektor', $pop);
        $invoice = $this->makeInvoice($this->makeCustomer($pop, 'C-SLD-002'), 150000);
        $this->makeCollectedPayment($kolektor, $invoice, 150000);
        app(CollectorDepositService::class)->submit($kolektor);

        $this->assertSame(0.0, (float) app(CollectorBalanceService::class)->balance($kolektor));

        $this->gantiRole($kolektor, 'sales', $pop);

        $this->assertRoleTetap($kolektor, 'kolektor');
    }

    #[Test]
    public function ditolak_kalau_setoran_selisih_masih_terbuka(): void
    {
        $pop = $this->makePop('GRS3');
        $kolektor = $this->makeUser('kolektor', $pop);
        $invoice = $this->makeInvoice($this->makeCustomer($pop, 'C-SLD-003'), 150000);
        $this->makeCollectedPayment($kolektor, $invoice, 150000);
        $deposit = app(CollectorDepositService::class)->submit($kolektor);

        // Selisih nyata lewat verifikasi admin (uang fisik kurang 50.000) —
        // bukan status dipaksa, supaya kekurangannya benar-benar terbuka.
        $this->loginAsAdmin();
        $this->post(route('collector-deposits.verify', $deposit->id), [
            'declared_amount' => 100000,
            'note' => 'Kurang setor saat dihitung.',
        ])->assertRedirect();
        $this->assertSame(DepositStatus::SELISIH, $deposit->fresh()->status);
        $this->assertSame(0.0, (float) app(CollectorBalanceService::class)->balance($kolektor));

        $this->gantiRole($kolektor, 'sales', $pop);

        $this->assertRoleTetap($kolektor, 'kolektor');
    }

    #[Test]
    public function ke_teknisi_saldo_ikut_ke_worksheet_teknisi(): void
    {
        $pop = $this->makePop('GRS4');
        $gabungan = $this->makeUser('pic_gudang_kolektor', $pop);
        $invoice = $this->makeInvoice($this->makeCustomer($pop, 'C-SLD-004'), 150000);
        $this->makeCollectedPayment($gabungan, $invoice, 150000);

        $this->gantiRole($gabungan, 'pic_gudang', $pop)->assertRedirect(route('users.index'));

        $this->assertRoleTetap($gabungan, 'pic_gudang');
        $this->get(route('collector-worksheet.technicians.show', $gabungan->id))
            ->assertOk()
            ->assertSee('150.000');
    }

    #[Test]
    public function pic_gudang_ke_gabungan_dengan_saldo_diizinkan(): void
    {
        $pop = $this->makePop('GRS5');
        $pic = $this->makeUser('pic_gudang', $pop);
        $invoice = $this->makeInvoice($this->makeCustomer($pop, 'C-SLD-005'), 150000);
        $this->makeCollectedPayment($pic, $invoice, 150000);

        $this->gantiRole($pic, 'pic_gudang_kolektor', $pop)->assertRedirect(route('users.index'));

        $this->assertRoleTetap($pic, 'pic_gudang_kolektor');
    }

    /**
     * Review final: setoran agent yang masih MENUNGGU dihitung kolektor ini
     * (recipient_id) — kalau dia bukan kolektor lagi, tak ada yang bisa
     * menghitungnya. Agent sudah nonaktif → guard "agent aktif" tak menahan.
     */
    #[Test]
    public function ke_teknisi_ditolak_kalau_setoran_agent_menunggu_dia_hitung(): void
    {
        $pop = $this->makePop('GRS7');
        $gabungan = $this->makeUser('pic_gudang_kolektor', $pop);
        $agent = $this->makeAgent($gabungan, $pop);
        $invoice = $this->makeInvoice($this->makeCustomer($pop, 'C-SLD-007'), 150000);
        $this->makeCollectedPayment($agent, $invoice, 150000);
        app(CollectorDepositService::class)->submit($agent);
        $agent->forceFill(['status' => 'inactive'])->saveQuietly();

        $this->gantiRole($gabungan, 'pic_gudang', $pop);

        $this->assertRoleTetap($gabungan, 'pic_gudang_kolektor');
    }

    /**
     * Review final: setoran agent yang SUDAH dihitung tapi belum diteruskan
     * masuk saldo kolektor (`balance()`), tapi Worksheet Teknisi cuma
     * menjumlah payments.collected_by — ke role teknisi pun uang itu lenyap.
     */
    #[Test]
    public function ke_teknisi_ditolak_kalau_setoran_agent_belum_diteruskan(): void
    {
        $pop = $this->makePop('GRS8');
        $gabungan = $this->makeUser('pic_gudang_kolektor', $pop);
        $agent = $this->makeAgent($gabungan, $pop);
        $invoice = $this->makeInvoice($this->makeCustomer($pop, 'C-SLD-008'), 150000);
        $this->makeCollectedPayment($agent, $invoice, 150000);
        $deposit = app(CollectorDepositService::class)->submit($agent);
        $this->actingAs($gabungan)->post(route('collector-deposits.verify', $deposit->id), ['declared_amount' => 150000])
            ->assertRedirect();
        $agent->forceFill(['status' => 'inactive'])->saveQuietly();
        $this->assertTrue(app(CollectorBalanceService::class)->unforwardedAgentDepositsQuery($gabungan)->exists());

        $this->gantiRole($gabungan, 'pic_gudang', $pop);

        $this->assertRoleTetap($gabungan, 'pic_gudang_kolektor');
    }

    #[Test]
    public function bersih_boleh_ganti(): void
    {
        $pop = $this->makePop('GRS6');
        $kolektor = $this->makeUser('kolektor', $pop);

        $this->gantiRole($kolektor, 'sales', $pop)->assertRedirect(route('users.index'));

        $this->assertRoleTetap($kolektor, 'sales');
        $this->assertSame(0, CollectorDeposit::where('collector_id', $kolektor->id)->count());
    }
}
