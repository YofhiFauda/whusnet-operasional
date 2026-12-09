<?php

namespace Tests\Feature;

use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Tab Atur Pelanggan agent memaksa mencentang pelanggan satu per satu — dengan
 * 50 baris per halaman, bulk assign praktis tak terpakai.
 */
class AturPelangganAgentPilihSemuaTest extends TestCase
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
        $this->pop = $this->makePop('APS1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
    }

    #[Test]
    public function daftar_kandidat_punya_pilih_semua_dan_tombol_menyebut_jumlah_terpilih(): void
    {
        $this->makeCustomer($this->pop, 'APS1-001', $this->kolektor);
        $this->makeCustomer($this->pop, 'APS1-002', $this->kolektor);

        $this->actingAs($this->kolektor)->get(route('agent-worksheet.show', ['agent' => $this->agent->id, 'tab' => 'assign']))
            ->assertOk()
            ->assertSee('Pilih semua di halaman ini')
            ->assertSee('data-candidate', false)
            ->assertSee('x-text="jumlah"', false);
    }

    #[Test]
    public function tanpa_kandidat_tidak_ada_pilih_semua(): void
    {
        $this->actingAs($this->kolektor)->get(route('agent-worksheet.show', ['agent' => $this->agent->id, 'tab' => 'assign']))
            ->assertOk()
            ->assertDontSee('Pilih semua di halaman ini');
    }
}
