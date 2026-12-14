<?php

namespace Tests\Feature;

use App\Models\CollectorDeposit;
use App\Models\Pop;
use App\Models\User;
use App\Services\ActionQueueBadgeService;
use App\Services\AdminCashBalanceService;
use App\Services\CollectorBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Uang setoran agent yang sudah dihitung kolektor = uang di tangan kolektor
 * (rancangan-agent-penagih.md §5.3). Saldo kolektor = pembayaran sendiri +
 * uang fisik setoran agent yang belum diteruskan ke admin.
 */
class SetoranAgentMasukSaldoKolektorTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $kolektor;

    private User $agent;

    private CollectorBalanceService $balance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->travelTo('2026-06-20 10:00:00');
        $this->pop = $this->makePop('SMK1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
        $this->balance = app(CollectorBalanceService::class);
    }

    /** Agent menagih `$recorded`, setor; bila `$physical` diisi, kolektor menghitungnya. */
    private function agentDeposit(float $recorded, ?float $physical = null): CollectorDeposit
    {
        $customer = $this->makeCustomer($this->pop, 'SMK1-'.uniqid(), $this->kolektor, $this->agent);
        $this->makeCollectedPayment($this->agent, $this->makeInvoice($customer, $recorded), $recorded);
        $this->actingAs($this->agent)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
        $deposit = CollectorDeposit::where('collector_id', $this->agent->id)->latest('id')->firstOrFail();

        if ($physical !== null) {
            $this->actingAs($this->kolektor)->post(route('collector-deposits.verify', $deposit), [
                'declared_amount' => (string) $physical,
                'note' => $physical == $recorded ? null : 'selisih hitung',
            ])->assertSessionHasNoErrors();
        }

        return $deposit->fresh();
    }

    #[Test]
    public function setoran_agent_masuk_saldo_kolektor_sebesar_uang_fisik(): void
    {
        $this->agentDeposit(300000, 270000);

        $this->assertEquals(270000, $this->balance->balance($this->kolektor));
        $this->assertEquals(30000, $this->balance->outstandingShortfall($this->agent));
        $this->assertEquals(0, $this->balance->outstandingShortfall($this->kolektor));
    }

    #[Test]
    public function setoran_agent_menunggu_tidak_masuk_saldo_kolektor(): void
    {
        $this->agentDeposit(300000);

        $this->assertEquals(0, $this->balance->balance($this->kolektor));
    }

    #[Test]
    public function setoran_kolektor_memuat_tagihan_sendiri_dan_setoran_agent(): void
    {
        $agentDeposit = $this->agentDeposit(300000, 270000);
        $own = $this->makeCustomer($this->pop, 'SMK1-OWN', $this->kolektor);
        $this->makeCollectedPayment($this->kolektor, $this->makeInvoice($own, 100000), 100000);

        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();

        $kolektorDeposit = CollectorDeposit::where('collector_id', $this->kolektor->id)->firstOrFail();
        $this->assertNull($kolektorDeposit->recipient_id);
        $this->assertEquals(370000, $kolektorDeposit->computedAmount());
        $this->assertSame($kolektorDeposit->id, (int) $agentDeposit->fresh()->forwarded_deposit_id);
        $this->assertEquals(0, $this->balance->balance($this->kolektor));
    }

    #[Test]
    public function kolektor_tanpa_tagihan_sendiri_tetap_bisa_setor_setoran_agent(): void
    {
        $agentDeposit = $this->agentDeposit(200000, 200000);

        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();

        $kolektorDeposit = CollectorDeposit::where('collector_id', $this->kolektor->id)->firstOrFail();
        $this->assertEquals(200000, $kolektorDeposit->computedAmount());
        $this->assertSame($this->pop->id, (int) $kolektorDeposit->pop_id);
        $this->assertSame($kolektorDeposit->id, (int) $agentDeposit->fresh()->forwarded_deposit_id);
    }

    #[Test]
    public function admin_cabang_lain_tidak_bisa_verifikasi_setoran_yang_isinya_setoran_agent(): void
    {
        // Setoran kolektor tanpa pembayaran sendiri: guard Region lama menghitung
        // 0 pembayaran = 0 terlihat dan meloloskan admin region mana pun.
        $this->agentDeposit(200000, 200000);
        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
        $deposit = CollectorDeposit::where('collector_id', $this->kolektor->id)->firstOrFail();

        $adminLain = $this->makeUser('admin', $this->makePop('SMK2'));
        $this->actingAs($adminLain)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '200.000'])
            ->assertSessionHasErrors('deposit');
        $this->assertNull($deposit->fresh()->verified_at);

        $admin = $this->makeUser('admin', $this->pop);
        $this->actingAs($admin)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '200.000'])
            ->assertSessionHasNoErrors();
        $this->assertEquals(200000, app(AdminCashBalanceService::class)->tunaiBelumDisetor($admin));
    }

    #[Test]
    public function kolektor_saldo_kosong_tetap_ditolak_setor(): void
    {
        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'))->assertSessionHasErrors('deposit');
        $this->assertSame(0, CollectorDeposit::where('collector_id', $this->kolektor->id)->count());
    }

    #[Test]
    public function setoran_agent_tidak_masuk_kas_admin(): void
    {
        // Kolektor yang memverifikasi setoran agent tercatat `verified_by` —
        // kolom yang sama yang dipakai kas admin. Uang itu masih uang
        // kolektor, bukan kas kantor.
        $this->agentDeposit(150000, 150000);

        $cash = app(AdminCashBalanceService::class);
        $this->assertSame(0, $cash->unsettledCollectorDepositsQuery($this->kolektor)->count());
        $this->assertEquals(0, $cash->tunaiBelumDisetor($this->kolektor));
        $this->assertSame([], $cash->popFootprint($this->kolektor));
    }

    #[Test]
    public function antrian_verifikasi_admin_tidak_memuat_setoran_agent(): void
    {
        $this->agentDeposit(150000);
        $admin = $this->makeUser('admin', $this->pop);

        $this->assertSame(0, app(ActionQueueBadgeService::class)->collectorDeposits($admin)->count());
    }
}
