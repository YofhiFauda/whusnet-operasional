<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Matrix default role `agent` & feature `agent_worksheet`
 * (rancangan-agent-penagih.md §8).
 */
class AgentRolePermissionTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
    }

    #[Test]
    public function agent_punya_hak_worklist(): void
    {
        $agent = $this->makeUser('agent', $this->makePop('RP1'));

        foreach (['kolektor.view', 'kolektor.pay', 'kolektor.deposit', 'kolektor.visit'] as $permission) {
            $this->assertTrue($agent->hasPermission($permission), $permission);
        }

        $this->assertFalse($agent->hasPermission('agent_worksheet.view'));
        $this->assertFalse($agent->hasPermission('collector_worksheet.print'));
    }

    #[Test]
    public function kolektor_bisa_verifikasi_setoran_agent_tapi_tidak_hapus_buku(): void
    {
        $kolektor = $this->makeUser('kolektor', $this->makePop('RP2'));

        $this->assertTrue($kolektor->hasPermission('agent_worksheet.view'));
        $this->assertTrue($kolektor->hasPermission('agent_worksheet.assign'));
        $this->assertTrue($kolektor->hasPermission('agent_worksheet.validate'));
        $this->assertFalse($kolektor->hasPermission('agent_worksheet.approve'));
    }

    #[Test]
    public function admin_bisa_hapus_buku_selisih_agent(): void
    {
        $pop = $this->makePop('RP3');
        $admin = $this->makeUser('admin', $pop);
        $popAdmin = $this->makeUser('pop_admin', $pop);

        $this->assertTrue($admin->hasPermission('agent_worksheet.approve'));
        $this->assertTrue($admin->hasPermission('agent_worksheet.assign'));
        $this->assertFalse($popAdmin->hasPermission('agent_worksheet.approve'));
        $this->assertTrue($popAdmin->hasPermission('agent_worksheet.assign'));
    }
}
