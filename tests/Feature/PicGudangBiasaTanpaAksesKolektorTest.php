<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * ADHOC-386 anti-tujuan: role gabungan tidak boleh membuat PIC gudang BIASA
 * ikut jadi kolektor. `pic_gudang` tetap teknisi-pembayar (jalur teknisi),
 * bukan pemegang pelanggan tugasan.
 */
class PicGudangBiasaTanpaAksesKolektorTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
    }

    #[Test]
    public function tidak_bisa_ditugaskan_pelanggan(): void
    {
        $pop = $this->makePop('HUB1');
        $admin = $this->makeUser('pop_admin', $pop);
        $pic = $this->makeUser('pic_gudang', $pop);
        $customer = $this->makeCustomer($pop, 'C-PIC-001');

        $this->actingAs($admin)->post(route('collector-worksheet.assign', $pic), [
            'customer_ids' => [$customer->id],
        ])->assertNotFound();

        $this->assertNull($customer->fresh()->collector_id);
    }

    #[Test]
    public function tidak_muncul_di_pilihan_kolektor_form_bayar_pelanggan(): void
    {
        $pop = $this->makePop('HUB1');
        $this->makeUser('pic_gudang', $pop, ['name' => 'Sari PicBiasa']);
        $customer = $this->makeCustomer($pop, 'C-PIC-002');

        $this->loginAsAdmin();
        $this->getJson(route('customers.payment-info', $customer))
            ->assertOk()
            ->assertJsonMissing(['name' => 'Sari PicBiasa']);
    }

    #[Test]
    public function halaman_kwitansi_kolektor_atas_dia_404(): void
    {
        $pop = $this->makePop('HUB1');
        $pic = $this->makeUser('pic_gudang', $pop);

        $this->loginAsAdmin();
        $this->get(route('payment-receipts.print', $pic))->assertNotFound();
    }
}
