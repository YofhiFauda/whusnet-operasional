<?php

namespace Tests\Feature;

use App\Models\Agent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Master Agent (referral Busdev) dan akun agent penagih adalah orang yang
 * sama, ditautkan lewat `agents.user_id` di form Users. Halaman Master Agent
 * tak menampilkan tautan itu, sehingga Busdev tak tahu agent mana yang sudah
 * menagih dan siapa kolektor induknya tanpa membuka menu Users.
 */
class MasterAgentMenampilkanAkunPenagihTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    #[Test]
    public function master_agent_menampilkan_akun_penagih_dan_kolektor_induk(): void
    {
        $this->bootAgentScenario();
        $pop = $this->makePop('MAP1');
        $kolektor = $this->makeUser('kolektor', $pop, ['name' => 'Kolektor Induk Busdev']);
        $akunPenagih = $this->makeAgent($kolektor, $pop);
        $akunPenagih->forceFill(['name' => 'Akun Penagih Busdev'])->save();

        Agent::create(['code' => 'AGT-TAUT', 'name' => 'Mitra Tertaut', 'is_active' => true, 'user_id' => $akunPenagih->id]);
        Agent::create(['code' => 'AGT-LEPAS', 'name' => 'Mitra Referral Saja', 'is_active' => true]);

        $this->actingAs($this->makeUser('owner', null))
            ->get(route('business-development.agents.index'))
            ->assertOk()
            ->assertSee('Akun Penagih')
            ->assertSee('Akun Penagih Busdev')
            ->assertSee('Kolektor Induk Busdev')
            ->assertSee('Belum punya akun penagih');
    }
}
