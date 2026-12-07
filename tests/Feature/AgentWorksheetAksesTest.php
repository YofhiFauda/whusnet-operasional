<?php

namespace Tests\Feature;

use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Worksheet Agent — halaman kolektor atas agent-agentnya, plus jalur admin
 * sebagai cadangan (rancangan-agent-penagih.md §6.2–6.3, keputusan user U5).
 */
class AgentWorksheetAksesTest extends TestCase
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
        $this->pop = $this->makePop('AWS1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
    }

    #[Test]
    public function kolektor_melihat_daftar_agent_miliknya(): void
    {
        $agentLain = $this->makeAgent($this->makeUser('kolektor', $this->pop), $this->pop);

        $this->actingAs($this->kolektor)->get(route('agent-worksheet.index'))
            ->assertOk()
            ->assertSee('Worksheet Agent')
            ->assertSee(route('agent-worksheet.index'), false)
            ->assertSee($this->agent->name)
            ->assertDontSee($agentLain->name);
    }

    #[Test]
    public function kolektor_tidak_bisa_buka_agent_kolektor_lain(): void
    {
        $agentLain = $this->makeAgent($this->makeUser('kolektor', $this->pop), $this->pop);

        $this->actingAs($this->kolektor)->get(route('agent-worksheet.show', $agentLain))->assertNotFound();
    }

    #[Test]
    public function kolektor_assign_pelanggan_ke_agent_lewat_halaman(): void
    {
        $customer = $this->makeCustomer($this->pop, 'AWS1-A', $this->kolektor);
        $this->makeInvoice($customer, 100000);

        $this->actingAs($this->kolektor)
            ->get(route('agent-worksheet.show', ['agent' => $this->agent, 'tab' => 'assign']))
            ->assertOk()
            ->assertSee('Pelanggan AWS1-A');

        $this->actingAs($this->kolektor)
            ->post(route('agent-worksheet.assign', $this->agent), ['customer_ids' => [$customer->id]])
            ->assertRedirect(route('agent-worksheet.show', ['agent' => $this->agent->id, 'tab' => 'assign']));

        $this->assertSame($this->agent->id, $customer->fresh()->collecting_agent_id);

        $this->actingAs($this->kolektor)
            ->post(route('agent-worksheet.release', ['agent' => $this->agent, 'customer' => $customer]))
            ->assertRedirect();
        $this->assertNull($customer->fresh()->collecting_agent_id);
    }

    #[Test]
    public function assign_ditolak_tampil_sebagai_error(): void
    {
        $bukanMilik = $this->makeCustomer($this->pop, 'AWS1-B', $this->makeUser('kolektor', $this->pop));

        $this->actingAs($this->kolektor)
            ->from(route('agent-worksheet.show', ['agent' => $this->agent, 'tab' => 'assign']))
            ->post(route('agent-worksheet.assign', $this->agent), ['customer_ids' => [$bukanMilik->id]])
            ->assertSessionHasErrors('customer_ids');
    }

    #[Test]
    public function admin_assign_ke_agent_dari_detail_kolektor(): void
    {
        $admin = $this->makeUser('pop_admin', $this->pop);
        $customer = $this->makeCustomer($this->pop, 'AWS1-C', $this->kolektor);

        // Detail Kolektor menautkan ke halaman agent-agentnya.
        $this->actingAs($admin)
            ->get(route('collector-worksheet.show', ['collector' => $this->kolektor, 'tab' => 'assign']))
            ->assertOk()
            ->assertSee(route('agent-worksheet.show', ['agent' => $this->agent->id, 'tab' => 'assign']), false);

        $this->actingAs($admin)->get(route('agent-worksheet.show', $this->agent))->assertOk();

        $this->actingAs($admin)
            ->post(route('agent-worksheet.assign', $this->agent), ['customer_ids' => [$customer->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->agent->id, $customer->fresh()->collecting_agent_id);
    }

    #[Test]
    public function admin_cabang_lain_tidak_bisa_buka_agent(): void
    {
        $customer = $this->makeCustomer($this->pop, 'AWS1-D', $this->kolektor, $this->agent);
        $this->makeCollectedPayment($this->agent, $this->makeInvoice($customer, 50000), 50000);
        $adminLain = $this->makeUser('pop_admin', $this->makePop('AWS2'));

        $this->actingAs($adminLain)->get(route('agent-worksheet.show', $this->agent))->assertForbidden();
    }

    #[Test]
    public function agent_tidak_bisa_buka_worksheet_agent(): void
    {
        $this->actingAs($this->agent)->get(route('agent-worksheet.index'))->assertForbidden();
        $this->actingAs($this->agent)->get(route('agent-worksheet.show', $this->agent))->assertForbidden();
    }

    #[Test]
    public function tab_pembayaran_dan_kunjungan_berisi_pelanggan_agent(): void
    {
        $customer = $this->makeCustomer($this->pop, 'AWS1-E', $this->kolektor, $this->agent);
        $this->makeInvoice($customer, 100000);

        $this->actingAs($this->kolektor)->get(route('agent-worksheet.show', $this->agent))
            ->assertOk()->assertSee('Pelanggan AWS1-E');
        $this->actingAs($this->kolektor)->get(route('agent-worksheet.show', ['agent' => $this->agent, 'tab' => 'kunjungan']))
            ->assertOk()->assertSee('Pelanggan AWS1-E');
    }

    #[Test]
    public function target_form_assign_dirender_server(): void
    {
        $this->makeCustomer($this->pop, 'AWS1-F', $this->kolektor);

        $this->actingAs($this->kolektor)
            ->get(route('agent-worksheet.show', ['agent' => $this->agent, 'tab' => 'assign']))
            ->assertSee('action="'.route('agent-worksheet.assign', $this->agent->id).'"', false);
    }
}
