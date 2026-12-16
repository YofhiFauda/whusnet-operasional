<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * ADHOC-386 — user `pic_gudang_kolektor` wajib dikenali sebagai kolektor di
 * semua titik yang dulu menulis `where('code', 'kolektor')`: tanpa ini Region
 * Admin tak bisa menugaskan pelanggan ke dia, dan dia tak bisa jadi induk agent.
 */
class PicGudangKolektorMunculDiDropdownKolektorTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
    }

    #[Test]
    public function muncul_di_daftar_kolektor_worksheet_admin(): void
    {
        $pop = $this->makePop('HUB1');
        $admin = $this->makeUser('pop_admin', $pop);
        $gabungan = $this->makeUser('pic_gudang_kolektor', $pop, ['name' => 'Budi Gabungan']);

        // Nama saja tak cukup — index juga mendaftar teknisi (panel Kas).
        // Yang dibuktikan: dia ada di panel KOLEKTOR (link Worksheet kolektor).
        $this->actingAs($admin)->get(route('collector-worksheet.index'))
            ->assertOk()
            ->assertSee(route('collector-worksheet.show', $gabungan), false);
    }

    #[Test]
    public function bisa_ditugaskan_pelanggan_lewat_worksheet_admin(): void
    {
        $pop = $this->makePop('HUB1');
        $admin = $this->makeUser('pop_admin', $pop);
        $gabungan = $this->makeUser('pic_gudang_kolektor', $pop);
        $customer = $this->makeCustomer($pop, 'C-GAB-001');

        $this->actingAs($admin)->post(route('collector-worksheet.assign', $gabungan), [
            'customer_ids' => [$customer->id],
        ])->assertRedirect();

        $this->assertSame($gabungan->id, $customer->fresh()->collector_id);
    }

    #[Test]
    public function muncul_di_pilihan_kolektor_form_bayar_pelanggan(): void
    {
        $pop = $this->makePop('HUB1');
        $this->makeUser('pic_gudang_kolektor', $pop, ['name' => 'Budi Gabungan']);
        $customer = $this->makeCustomer($pop, 'C-GAB-002');

        $this->loginAsAdmin();
        $this->getJson(route('customers.payment-info', $customer))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Budi Gabungan']);
    }

    #[Test]
    public function muncul_di_filter_kolektor_laporan_pembayaran(): void
    {
        $pop = $this->makePop('HUB1');
        $this->makeUser('pic_gudang_kolektor', $pop, ['name' => 'Budi Gabungan']);

        $this->loginAsAdmin();
        $this->get(route('reports.payments.index'))
            ->assertOk()
            ->assertSee('Budi Gabungan');
    }

    #[Test]
    public function bisa_jadi_kolektor_induk_agent(): void
    {
        $pop = $this->makePop('HUB1');
        $gabungan = $this->makeUser('pic_gudang_kolektor', $pop, ['name' => 'Budi Gabungan']);

        $this->loginAsAdmin();
        $this->get(route('users.create'))
            ->assertOk()
            ->assertSee('Budi Gabungan');

        $agent = $this->makeAgent($gabungan, $pop);
        $this->assertSame($gabungan->id, $agent->parentCollector?->id);
        $this->assertTrue($agent->parentCollector->isCollector());
    }
}
