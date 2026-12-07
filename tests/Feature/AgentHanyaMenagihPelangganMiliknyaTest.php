<?php

namespace Tests\Feature;

use App\Models\CollectorVisit;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\StaffPortalToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\Feature\Api\CustomerPortal\Concerns\InteractsWithPortalAuth;
use Tests\TestCase;

/**
 * Agent menagih HANYA pelanggan yang dipegangnya; kolektor tak lagi menagih
 * pelanggan yang sudah dipegang agent (rancangan-agent-penagih.md §6.1–6.2).
 */
class AgentHanyaMenagihPelangganMiliknyaTest extends TestCase
{
    use BuildsAgentScenario;
    use InteractsWithPortalAuth;
    use RefreshDatabase;

    private Pop $pop;

    private User $kolektor;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->travelTo('2026-06-20 10:00:00');
        $this->pop = $this->makePop('AGW1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
    }

    #[Test]
    public function agent_melihat_hanya_pelanggan_miliknya(): void
    {
        $milik = $this->makeCustomer($this->pop, 'AGW1-A', $this->kolektor, $this->agent);
        $this->makeInvoice($milik, 100000);
        $bukan = $this->makeCustomer($this->pop, 'AGW1-B', $this->kolektor);
        $this->makeInvoice($bukan, 100000);

        $this->actingAs($this->agent)->get(route('collector-worklist.index'))
            ->assertOk()
            ->assertSee('Pelanggan AGW1-A')
            ->assertDontSee('Pelanggan AGW1-B');
    }

    #[Test]
    public function agent_tidak_bisa_bayar_pelanggan_agent_lain(): void
    {
        $agentLain = $this->makeAgent($this->kolektor, $this->pop);
        $invoice = $this->makeInvoice($this->makeCustomer($this->pop, 'AGW1-C', $this->kolektor, $agentLain), 100000);

        $this->payViaWorklist($this->agent, $invoice, 100000)->assertStatus(422);

        $this->assertSame(0, Payment::count());
    }

    #[Test]
    public function kolektor_tidak_melihat_pelanggan_yang_dipegang_agent(): void
    {
        $this->makeInvoice($this->makeCustomer($this->pop, 'AGW1-D', $this->kolektor, $this->agent), 100000);
        $this->makeInvoice($this->makeCustomer($this->pop, 'AGW1-E', $this->kolektor), 100000);

        $this->actingAs($this->kolektor)->get(route('collector-worklist.index'))
            ->assertOk()
            ->assertSee('Pelanggan AGW1-E')
            ->assertDontSee('Pelanggan AGW1-D');
    }

    #[Test]
    public function kolektor_tidak_bisa_bayar_pelanggan_yang_dipegang_agent(): void
    {
        $invoice = $this->makeInvoice($this->makeCustomer($this->pop, 'AGW1-F', $this->kolektor, $this->agent), 100000);

        $this->payViaWorklist($this->kolektor, $invoice, 100000)
            ->assertStatus(422)
            ->assertJsonFragment(['reason' => "{$invoice->invoice_number}: pelanggan ini dipegang agent {$this->agent->name}."]);
    }

    #[Test]
    public function pembayaran_agent_tercatat_atas_nama_agent(): void
    {
        $invoice = $this->makeInvoice($this->makeCustomer($this->pop, 'AGW1-G', $this->kolektor, $this->agent), 100000);

        $this->payViaWorklist($this->agent, $invoice, 100000)->assertOk();

        $payment = Payment::firstOrFail();
        $this->assertSame($this->agent->id, (int) $payment->collected_by);
        $this->assertSame('agent', $payment->collected_by_role);
        // Bayar = jejak kunjungan otomatis, sama seperti kolektor.
        $this->assertTrue(CollectorVisit::where('collector_id', $this->agent->id)->where('payment_id', $payment->id)->exists());
    }

    #[Test]
    public function agent_bisa_catat_kunjungan_pelanggannya(): void
    {
        $customer = $this->makeCustomer($this->pop, 'AGW1-H', $this->kolektor, $this->agent);
        $this->makeInvoice($customer, 100000);

        $this->actingAs($this->agent)->post(route('collector-worklist.visits.store'), [
            'customer_id' => $customer->id,
            'result' => 'tidak_ada_orang',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(CollectorVisit::where('collector_id', $this->agent->id)->where('customer_id', $customer->id)->exists());
    }

    #[Test]
    public function agent_tidak_bisa_catat_kunjungan_pelanggan_bukan_miliknya(): void
    {
        $customer = $this->makeCustomer($this->pop, 'AGW1-I', $this->kolektor);
        $this->makeInvoice($customer, 100000);

        $this->actingAs($this->agent)->post(route('collector-worklist.visits.store'), [
            'customer_id' => $customer->id,
            'result' => 'tidak_ada_orang',
        ]);

        $this->assertFalse(CollectorVisit::where('customer_id', $customer->id)->exists());
    }

    #[Test]
    public function agent_bisa_bayar_lewat_portal_qr_staf(): void
    {
        $this->setUpPortalClientSecret();
        config(['qr.secret' => 'test-qr-hmac-secret-agent']);
        $customer = $this->makeCustomer($this->pop, 'AGW1-J', $this->kolektor, $this->agent);
        $invoice = $this->makeInvoice($customer, 150000);
        $plaintext = StaffPortalToken::issue($this->agent->id, $customer->id, 'kolektor', 15, '127.0.0.1')['plaintext'];

        $this->withHeaders(array_merge($this->portalClientHeaders(), ['Authorization' => "Bearer {$plaintext}"]))
            ->postJson('/api/customer-portal/kolektor/payments', [
                'idempotency_key' => 'agent-portal-1',
                'rows' => [[
                    'invoice_id' => $invoice->id,
                    'amount' => 150000,
                    'payment_method' => 'cash',
                    'collected_date' => now()->toDateString(),
                ]],
            ])->assertOk();

        $this->assertDatabaseHas('payments', ['invoice_id' => $invoice->id, 'collected_by' => $this->agent->id, 'collected_by_role' => 'agent']);
    }

    #[Test]
    public function agent_login_diarahkan_ke_worklist(): void
    {
        $this->actingAs($this->agent)->get(route('dashboard'))
            ->assertRedirect(route('collector-worklist.index'));
    }
}
