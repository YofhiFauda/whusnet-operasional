<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Agent hanya sah selama dia anak kolektor pemegang pelanggan
 * (rancangan-agent-penagih.md §5.2). Begitu kolektor/cabang berubah dari
 * jalur mana pun, agent wajib lepas — kalau tidak, agent kolektor lama tetap
 * menagih pelanggan yang sudah bukan tanggungan induknya.
 */
class PelangganPindahKolektorMelepasAgentTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private User $kolektor;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $pop = $this->makePop('PKA1');
        $this->kolektor = $this->makeUser('kolektor', $pop);
        $agent = $this->makeAgent($this->kolektor, $pop);
        $this->customer = $this->makeCustomer($pop, 'PKA1-A', $this->kolektor, $agent);
        $this->assertNotNull($this->customer->collecting_agent_id);
    }

    #[Test]
    public function ganti_kolektor_melepas_agent(): void
    {
        $lain = $this->makeUser('kolektor', null);

        $this->customer->update(['collector_id' => $lain->id]);

        $this->assertNull($this->customer->fresh()->collecting_agent_id);
    }

    #[Test]
    public function lepas_kolektor_melepas_agent(): void
    {
        $this->customer->update(['collector_id' => null]);

        $this->assertNull($this->customer->fresh()->collecting_agent_id);
    }

    #[Test]
    public function pindah_pop_melepas_agent(): void
    {
        $popBaru = $this->makePop('PKA2');

        $this->customer->update(['pop_id' => $popBaru->id]);

        $this->assertNull($this->customer->fresh()->collecting_agent_id);
    }

    #[Test]
    public function update_field_lain_tidak_melepas_agent(): void
    {
        $agentId = $this->customer->collecting_agent_id;

        $this->customer->update(['full_name' => 'Nama Baru']);

        $this->assertSame($agentId, $this->customer->fresh()->collecting_agent_id);
    }
}
