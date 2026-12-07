<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\CollectorDeposit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Skema hirarki Agent Penagih (rancangan-agent-penagih.md §5).
 */
class AgentHirarkiSkemaTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
    }

    #[Test]
    public function kolom_hirarki_agent_tersedia(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'parent_collector_id'));
        $this->assertTrue(Schema::hasColumn('agents', 'user_id'));
        $this->assertTrue(Schema::hasColumn('customers', 'collecting_agent_id'));
        $this->assertTrue(Schema::hasColumns('collector_deposits', ['recipient_id', 'forwarded_deposit_id']));
    }

    #[Test]
    public function relasi_agent_ke_kolektor_induk(): void
    {
        $pop = $this->makePop('HIR1');
        $kolektor = $this->makeUser('kolektor', $pop);
        $anak = $this->makeUser('kolektor', $pop, ['parent_collector_id' => $kolektor->id]);

        $this->assertTrue($anak->parentCollector->is($kolektor));
        $this->assertTrue($kolektor->agents->contains($anak));
    }

    #[Test]
    public function customer_agent_referral_dan_penagih_terpisah(): void
    {
        $pop = $this->makePop('HIR2');
        $kolektor = $this->makeUser('kolektor', $pop);
        $penagih = $this->makeUser('kolektor', $pop, ['parent_collector_id' => $kolektor->id]);
        $referral = Agent::create(['code' => 'AG-01', 'name' => 'Referral', 'is_active' => true]);

        $customer = $this->makeCustomer($pop, 'HIR2-A', $kolektor);
        $customer->update(['agent_id' => $referral->id, 'collecting_agent_id' => $penagih->id]);
        $customer->refresh();

        $this->assertSame($referral->id, (int) $customer->agent_id);
        $this->assertTrue($customer->collectingAgent->is($penagih));

        $referral->update(['user_id' => $penagih->id]);
        $this->assertTrue($referral->fresh()->user->is($penagih));
        $this->assertTrue($penagih->agentProfile->is($referral));
    }

    #[Test]
    public function setoran_agent_dibedakan_dari_setoran_ke_admin(): void
    {
        $pop = $this->makePop('HIR3');
        $kolektor = $this->makeUser('kolektor', $pop);
        $penagih = $this->makeUser('kolektor', $pop, ['parent_collector_id' => $kolektor->id]);

        $keAdmin = CollectorDeposit::create(['deposit_number' => 'SETOR-T-1', 'collector_id' => $kolektor->id, 'status' => 'menunggu_verifikasi', 'submitted_at' => now()]);
        $dariAgent = CollectorDeposit::create(['deposit_number' => 'SETOR-T-2', 'collector_id' => $penagih->id, 'recipient_id' => $kolektor->id, 'status' => 'terverifikasi', 'submitted_at' => now()]);
        $dariAgent->update(['forwarded_deposit_id' => $keAdmin->id]);

        $this->assertFalse($keAdmin->isAgentDeposit());
        $this->assertTrue($dariAgent->fresh()->isAgentDeposit());
        $this->assertSame([$keAdmin->id], CollectorDeposit::toAdmin()->pluck('id')->all());
        $this->assertSame([$dariAgent->id], CollectorDeposit::fromAgents()->pluck('id')->all());
        $this->assertTrue($keAdmin->forwardedAgentDeposits->first()->is($dariAgent));
        $this->assertTrue($dariAgent->fresh()->recipient->is($kolektor));
    }
}
