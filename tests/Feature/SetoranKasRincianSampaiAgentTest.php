<?php

namespace Tests\Feature;

use App\Models\CollectorDeposit;
use App\Models\Pop;
use App\Models\User;
use App\Services\CashDepositService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Fase 4 (rancangan-agent-penagih.md §6.3, U8): rincian sumber Setoran Kas
 * bisa ditelusuri Kolektor → Agent → Pelanggan → nominal. Sebelumnya rincian
 * hanya membaca `collectorDeposits.payments` — pembayaran agent yang diteruskan
 * kolektor tak tampil sama sekali walau uangnya ikut dihitung.
 */
class SetoranKasRincianSampaiAgentTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $kolektor;

    private User $agent;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->travelTo('2026-06-20 10:00:00');
        $this->pop = $this->makePop('SKA1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop, ['name' => 'Kolektor Budi']);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
        $this->agent->forceFill(['name' => 'Agent Sari'])->save();
        $this->admin = $this->makeUser('admin', $this->pop);
    }

    #[Test]
    public function rincian_setoran_kas_menampilkan_agent_dan_pelanggannya(): void
    {
        // Agent menagih Bu Wati 150rb, kolektor hitung kurang 10rb.
        $customerAgent = $this->makeCustomer($this->pop, 'SKA1-A', $this->kolektor, $this->agent);
        $customerAgent->forceFill(['full_name' => 'Bu Wati Pelanggan Agent'])->save();
        $this->makeCollectedPayment($this->agent, $this->makeInvoice($customerAgent, 150000), 150000);
        $this->actingAs($this->agent)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
        $agentDeposit = CollectorDeposit::where('collector_id', $this->agent->id)->firstOrFail();
        $this->actingAs($this->kolektor)->post(route('collector-deposits.verify', $agentDeposit), [
            'declared_amount' => '140000', 'note' => 'kurang 10rb',
        ])->assertSessionHasNoErrors();

        // Kolektor menagih sendiri Pak Joko 100rb, lalu setor semuanya ke admin.
        $customerSendiri = $this->makeCustomer($this->pop, 'SKA1-K', $this->kolektor);
        $customerSendiri->forceFill(['full_name' => 'Pak Joko Pelanggan Kolektor'])->save();
        $this->makeCollectedPayment($this->kolektor, $this->makeInvoice($customerSendiri, 100000), 100000);
        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
        $kolektorDeposit = CollectorDeposit::where('collector_id', $this->kolektor->id)->firstOrFail();
        $this->actingAs($this->admin)->post(route('collector-deposits.verify', $kolektorDeposit), [
            'declared_amount' => '240000', 'note' => 'pas',
        ])->assertSessionHasNoErrors();

        app(CashDepositService::class)->submit($this->admin->fresh(), ['channel' => 'tunai_brankas']);

        $owner = $this->makeUser('owner', $this->pop);
        $this->actingAs($owner)->get(route('cash-deposits.index'))
            ->assertOk()
            ->assertSee('Pak Joko Pelanggan Kolektor')
            ->assertSee('Agent Sari')
            ->assertSee($agentDeposit->deposit_number)
            ->assertSee('Bu Wati Pelanggan Agent')
            // Nominal setoran agent = uang fisik yang diterima kolektor, bukan tercatatnya.
            ->assertSee('Rp 140.000');
    }
}
