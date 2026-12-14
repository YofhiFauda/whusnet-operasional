<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Asal-usul: halaman Master Agent dulu tak menampilkan akun penagih yang
 * ditautkan lewat `agents.user_id`, sehingga Busdev tak tahu agent mana yang
 * sudah menagih dan siapa kolektor induknya tanpa membuka menu Users.
 *
 * Sejak Satu Master Agent (rancangan-satu-master-agent.md) halaman itu jadi
 * "Daftar Agent" berisi akun penagih langsung — gejala yang sama tetap dijaga:
 * kolektor induk tiap agent harus kelihatan di sana.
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

        $this->actingAs($this->makeUser('owner', null))
            ->get(route('business-development.agents.index'))
            ->assertOk()
            ->assertSee('Kolektor Induk')
            ->assertSee('Akun Penagih Busdev')
            ->assertSee('Kolektor Induk Busdev');
    }
}
