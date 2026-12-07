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
 * Admin cross check setoran kolektor: angka gabungan wajib bisa dirinci —
 * tagihan sendiri vs setoran tiap agent, sampai nama pelanggan
 * (rancangan-agent-penagih.md §6.5, permintaan user "siapa saja pelanggannya").
 */
class CrossCheckAdminRincianSetoranAgentTest extends TestCase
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
        $this->pop = $this->makePop('CCR1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop, ['name' => 'Kolektor Budi']);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
        $this->agent->update(['name' => 'Agent Sari']);
        $this->admin = $this->makeUser('admin', $this->pop);
    }

    private function scenario(float $agentRecorded, float $agentPhysical): CollectorDeposit
    {
        $agentCustomer = $this->makeCustomer($this->pop, 'CCR1-AG', $this->kolektor, $this->agent);
        $this->makeCollectedPayment($this->agent, $this->makeInvoice($agentCustomer, $agentRecorded), $agentRecorded);
        $this->actingAs($this->agent)->post(route('collector-worklist.deposit'));
        $agentDeposit = CollectorDeposit::where('collector_id', $this->agent->id)->firstOrFail();
        $this->actingAs($this->kolektor)->post(route('collector-deposits.verify', $agentDeposit), [
            'declared_amount' => (string) $agentPhysical,
            'note' => 'hitung agent',
        ])->assertSessionHasNoErrors();

        $own = $this->makeCustomer($this->pop, 'CCR1-OWN', $this->kolektor);
        $this->makeCollectedPayment($this->kolektor, $this->makeInvoice($own, 100000), 100000);
        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();

        return $agentDeposit->fresh();
    }

    #[Test]
    public function rincian_setoran_memisahkan_tagihan_sendiri_dan_agent(): void
    {
        $agentDeposit = $this->scenario(300000, 300000);

        $this->actingAs($this->admin)
            ->get(route('collector-worksheet.show', ['collector' => $this->kolektor, 'tab' => 'setoran']))
            ->assertOk()
            ->assertSeeInOrder([
                'Tagihan sendiri',
                'Pelanggan CCR1-OWN',
                'Agent Sari',
                $agentDeposit->deposit_number,
                'Pelanggan CCR1-AG',
            ]);
    }

    #[Test]
    public function rincian_menampilkan_kurang_setor_agent(): void
    {
        $this->scenario(300000, 270000);

        $this->actingAs($this->admin)
            ->get(route('collector-worksheet.show', ['collector' => $this->kolektor, 'tab' => 'setoran']))
            ->assertOk()
            ->assertSee('Kurang setor Rp30.000')
            // Yang dibawa ke admin = uang fisik yang diterima kolektor.
            ->assertSee('Rp270.000');
    }
}
