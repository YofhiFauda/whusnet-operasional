<?php

namespace Tests\Feature;

use App\Models\CollectorDeposit;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Saldo kolektor sudah memuat setoran agent yang ia hitung, tapi konfirmasi
 * "Setor ke Admin" cuma menyebut jumlah pembayarannya sendiri — kolektor
 * yang menyetor Rp300rb dari "1 pembayaran" bingung uang sisanya dari mana.
 */
class KonfirmasiSetorKolektorMenyebutSetoranAgentTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $kolektor;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->travelTo('2026-06-20 10:00:00');
        $this->pop = $this->makePop('KSA1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
    }

    #[Test]
    public function konfirmasi_menyebut_setoran_agent_yang_ikut_disetor(): void
    {
        $agentCustomer = $this->makeCustomer($this->pop, 'KSA1-A', $this->kolektor, $this->agent);
        $this->makeCollectedPayment($this->agent, $this->makeInvoice($agentCustomer, 200000), 200000);
        $this->actingAs($this->agent)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
        $deposit = CollectorDeposit::where('collector_id', $this->agent->id)->firstOrFail();
        $this->actingAs($this->kolektor)->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '200000', 'note' => 'ok']);

        $ownCustomer = $this->makeCustomer($this->pop, 'KSA1-K', $this->kolektor);
        $this->makeCollectedPayment($this->kolektor, $this->makeInvoice($ownCustomer, 100000), 100000);

        $this->actingAs($this->kolektor)->get(route('collector-worklist.index'))
            ->assertOk()
            ->assertSee('Setorkan seluruh saldo Rp300.000 (1 pembayaran + 1 setoran agent)', false);
    }

    #[Test]
    public function tanpa_setoran_agent_teks_lama_tetap(): void
    {
        $ownCustomer = $this->makeCustomer($this->pop, 'KSA1-K', $this->kolektor);
        $this->makeCollectedPayment($this->kolektor, $this->makeInvoice($ownCustomer, 100000), 100000);

        $this->actingAs($this->kolektor)->get(route('collector-worklist.index'))
            ->assertOk()
            ->assertSee('Setorkan seluruh saldo Rp100.000 (1 pembayaran)', false);
    }
}
