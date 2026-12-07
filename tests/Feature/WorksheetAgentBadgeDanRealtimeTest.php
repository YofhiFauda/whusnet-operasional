<?php

namespace Tests\Feature;

use App\Events\CollectorActivityUpdated;
use App\Models\CollectorDeposit;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Worksheet Agent tadinya statis & tanpa badge: kolektor baru tahu ada setoran
 * agent menunggu dihitung kalau membuka halamannya sendiri.
 */
class WorksheetAgentBadgeDanRealtimeTest extends TestCase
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
        $this->pop = $this->makePop('WAB1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
    }

    private function agentDeposits(): void
    {
        $customer = $this->makeCustomer($this->pop, 'WAB1-'.uniqid(), $this->kolektor, $this->agent);
        $this->makeCollectedPayment($this->agent, $this->makeInvoice($customer, 50000), 50000);
        $this->actingAs($this->agent)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
    }

    #[Test]
    public function badge_sidebar_menghitung_setoran_agent_menunggu_dihitung(): void
    {
        $this->agentDeposits();

        $this->actingAs($this->kolektor)->get(route('agent-worksheet.index'))
            ->assertOk()
            ->assertSee('data-badge="agent-deposit"', false)
            ->assertSee('px-1.5 py-0.5 text-[10px] font-semibold leading-none">1</span>', false);

        // Sudah dihitung → antrean kosong.
        $deposit = CollectorDeposit::where('collector_id', $this->agent->id)->firstOrFail();
        $this->actingAs($this->kolektor)->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '50000', 'note' => 'ok']);

        $this->actingAs($this->kolektor)->get(route('agent-worksheet.index'))
            ->assertOk()
            ->assertDontSee('data-badge="agent-deposit"', false);
    }

    #[Test]
    public function badge_tidak_menghitung_setoran_untuk_kolektor_lain(): void
    {
        $this->agentDeposits();
        $kolektorLain = $this->makeUser('kolektor', $this->pop);

        $this->actingAs($kolektorLain)->get(route('agent-worksheet.index'))
            ->assertOk()
            ->assertDontSee('data-badge="agent-deposit"', false);
    }

    #[Test]
    public function daftar_agent_menampilkan_setoran_menunggu_per_agent(): void
    {
        $this->agentDeposits();

        $this->actingAs($this->kolektor)->get(route('agent-worksheet.index'))
            ->assertOk()
            ->assertSee('1 setoran menunggu dihitung');
    }

    #[Test]
    public function halaman_agent_mendengarkan_kanal_realtime(): void
    {
        $this->actingAs($this->kolektor)->get(route('agent-worksheet.show', $this->agent))
            ->assertOk()
            ->assertViewHas('activityChannels', ['App.Models.User.'.$this->kolektor->id]);

        $admin = $this->makeUser('admin', $this->pop);
        $this->actingAs($admin)->get(route('agent-worksheet.show', $this->agent))
            ->assertOk()
            ->assertViewHas('activityChannels', fn (array $channels) => in_array('collector-activity.'.$this->pop->id, $channels, true)
                && in_array('App.Models.User.'.$admin->id, $channels, true));
    }

    #[Test]
    public function aktivitas_agent_ikut_dikabarkan_ke_kolektor_induk(): void
    {
        $event = new CollectorActivityUpdated($this->agent, $this->pop->id, 'pembayaran_dicatat', 1, 50000);

        $names = array_map(fn ($channel) => $channel->name, $event->broadcastOn());

        $this->assertContains('private-App.Models.User.'.$this->kolektor->id, $names);
        $this->assertContains('private-App.Models.User.'.$this->agent->id, $names);
    }
}
