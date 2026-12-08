<?php

namespace Tests\Feature;

use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Admin, owner dan pop_admin punya `agent_worksheet.view`, tapi menu
 * "Worksheet Agent" cuma dirender untuk role kolektor dan index-nya 403 untuk
 * selain kolektor. Akibatnya semua halaman agent tak terlihat dari sidebar
 * admin; satu-satunya pintu adalah link kecil di Detail Kolektor.
 */
class WorksheetAgentTampilDiSidebarAdminTest extends TestCase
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
        $this->pop = $this->makePop('WSA1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop, ['name' => 'Kolektor Induk Satu']);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
        $this->agent->forceFill(['name' => 'Agent Penagih Satu'])->save();
    }

    #[Test]
    public function admin_cabang_melihat_menu_worksheet_agent_di_sidebar(): void
    {
        $admin = $this->makeUser('pop_admin', $this->pop);

        $this->actingAs($admin)->get(route('collector-worksheet.index'))
            ->assertOk()
            ->assertSee('title="Worksheet Agent"', false)
            ->assertSee(route('agent-worksheet.index'), false);
    }

    #[Test]
    public function admin_cabang_membuka_daftar_agent_beserta_kolektor_induknya(): void
    {
        $admin = $this->makeUser('pop_admin', $this->pop);

        $this->actingAs($admin)->get(route('agent-worksheet.index'))
            ->assertOk()
            ->assertSee('Agent Penagih Satu')
            ->assertSee('Kolektor Induk Satu')
            ->assertSee(route('agent-worksheet.show', $this->agent), false);
    }

    #[Test]
    public function admin_cabang_lain_tidak_melihat_agent_cabang_ini(): void
    {
        $adminLain = $this->makeUser('pop_admin', $this->makePop('WSA2'));

        $this->actingAs($adminLain)->get(route('agent-worksheet.index'))
            ->assertOk()
            ->assertDontSee('Agent Penagih Satu');
    }

    #[Test]
    public function owner_melihat_menu_dan_semua_agent(): void
    {
        $owner = $this->makeUser('owner', null);

        $this->actingAs($owner)->get(route('agent-worksheet.index'))
            ->assertOk()
            ->assertSee('title="Worksheet Agent"', false)
            ->assertSee('Agent Penagih Satu');
    }

    #[Test]
    public function agent_tetap_tidak_mendapat_menu_maupun_halaman(): void
    {
        $this->actingAs($this->agent)->get(route('collector-worklist.index'))
            ->assertOk()
            ->assertDontSee('title="Worksheet Agent"', false);

        $this->actingAs($this->agent)->get(route('agent-worksheet.index'))->assertForbidden();
    }
}
