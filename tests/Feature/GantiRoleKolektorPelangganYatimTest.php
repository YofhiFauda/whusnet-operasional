<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\Concerns\GantiRoleUser;
use Tests\TestCase;

/**
 * ADHOC-386 (celah lama): role kolektor/agent bisa diganti ke role lain
 * walau masih memegang pelanggan — `customers.collector_id` tetap menunjuk
 * user yang bukan penagih lagi, pelanggan itu hilang dari semua Worklist.
 */
class GantiRoleKolektorPelangganYatimTest extends TestCase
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
    public function kolektor_ke_teknisi_ditolak_kalau_masih_pegang_pelanggan(): void
    {
        $pop = $this->makePop('GRP1');
        $kolektor = $this->makeUser('kolektor', $pop);
        $this->makeCustomer($pop, 'C-YTM-001', $kolektor);

        $this->gantiRole($kolektor, 'teknisi', $pop)->assertRedirect(route('users.edit', $kolektor));

        $this->assertRoleTetap($kolektor, 'kolektor');
        $this->get(route('users.edit', $kolektor))->assertSee('masih memegang 1 pelanggan tugasan');
    }

    #[Test]
    public function agent_ke_sales_ditolak_kalau_masih_pegang_pelanggan(): void
    {
        $pop = $this->makePop('GRP2');
        $kolektor = $this->makeUser('kolektor', $pop);
        $agent = $this->makeAgent($kolektor, $pop);
        $this->makeCustomer($pop, 'C-YTM-002', $kolektor, $agent);

        $this->gantiRole($agent, 'sales', $pop);

        $this->assertRoleTetap($agent, 'agent');
    }

    #[Test]
    public function gabungan_ke_kolektor_tidak_dianggap_keluar(): void
    {
        $pop = $this->makePop('GRP3');
        $gabungan = $this->makeUser('pic_gudang_kolektor', $pop);
        $this->makeCustomer($pop, 'C-YTM-003', $gabungan);

        $this->gantiRole($gabungan, 'kolektor', $pop)->assertRedirect(route('users.index'));

        $this->assertRoleTetap($gabungan, 'kolektor');
    }
}
