<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\Concerns\GantiRoleUser;
use Tests\TestCase;

/**
 * ADHOC-386 (celah lama): kolektor yang masih membawahi agent aktif bisa
 * diganti role — agent-agentnya kehilangan satu-satunya tujuan setor.
 * Guard yang sama sudah ada untuk menonaktifkan kolektor, belum untuk ganti role.
 */
class GantiRoleKolektorAgentTanpaIndukTest extends TestCase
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
    public function kolektor_ke_sales_ditolak_kalau_masih_membawahi_agent_aktif(): void
    {
        $pop = $this->makePop('GRA1');
        $kolektor = $this->makeUser('kolektor', $pop);
        $this->makeAgent($kolektor, $pop);

        $this->gantiRole($kolektor, 'sales', $pop)->assertRedirect(route('users.edit', $kolektor));

        $this->assertRoleTetap($kolektor, 'kolektor');
        $this->get(route('users.edit', $kolektor))->assertSee('masih membawahi 1 agent aktif');
    }
}
