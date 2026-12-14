<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Pop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fase 5.4b — filter Region + POP multi-pilih (dropdown, cascade).
 *
 * Menjaga: render komponen, filter pop_id[] (region → customers.pop_id) &
 * mini_pop_id[] (POP → customers.mini_pop_id) via whereIn, endpoint
 * /api/pop/mini cascade dari region, dan scope forUser di endpoint.
 */
class CustomerListPopFilterTest extends TestCase
{
    use RefreshDatabase;

    private function cabang(string $code): Pop
    {
        return Pop::create([
            'code' => $code, 'pop_code' => $code, 'registration_prefix' => 'RQ',
            'cid_prefix' => $code, 'name' => "Region {$code}", 'type' => 'cabang', 'status' => 'active',
        ]);
    }

    private function mini(Pop $cabang, string $code): Pop
    {
        return Pop::create([
            'code' => $code, 'pop_code' => $code, 'name' => "Mini {$code}",
            'type' => 'mini_pop', 'status' => 'active', 'parent_id' => $cabang->id,
        ]);
    }

    public function test_filter_cabang_dan_mini_pop_where_in(): void
    {
        $this->loginAsAdmin();
        $cA = $this->cabang('AAA');
        $cB = $this->cabang('BBB');
        $mA1 = $this->mini($cA, 'AAA1');
        $mA2 = $this->mini($cA, 'AAA2');

        Customer::factory()->create(['full_name' => 'Di Region A', 'status' => 'active', 'pop_id' => $cA->id, 'mini_pop_id' => $mA1->id]);
        Customer::factory()->create(['full_name' => 'Di Region A Mini2', 'status' => 'active', 'pop_id' => $cA->id, 'mini_pop_id' => $mA2->id]);
        Customer::factory()->create(['full_name' => 'Di Region B', 'status' => 'active', 'pop_id' => $cB->id]);

        // Render komponen tanpa error.
        $this->get('/customers')->assertStatus(200);

        // Filter Region A.
        $res = $this->get("/customers?pop_id[]={$cA->id}&status=");
        $res->assertSee('Di Region A');
        $res->assertDontSee('Di Region B');

        // Filter POP A1 saja.
        $res = $this->get("/customers?mini_pop_id[]={$mA1->id}&status=");
        $res->assertSee('Di Region A');
        $res->assertDontSee('Di Region A Mini2');
    }

    /**
     * Regresi: panel dropdown Region & Wilayah dulu `absolute` biasa di
     * dalam bar filter — section pembungkusnya (_list_filters.blade.php)
     * punya `overflow-hidden` + `x-collapse`, yang diam-diam memotong panel
     * absolute itu sampai gak kelihatan sama sekali walau tombolnya ke-klik
     * (dilaporkan user 2026-11-09). Fix: panel diteleport ke <body> + posisi
     * fixed dihitung dari bounding rect tombol — pola sama kayak dropdown
     * "Kolom". Guard ini cuma cek markup `x-teleport` masih ada, bukan
     * perilaku visual (gak bisa diuji PHPUnit) — kalau dihapus lagi,
     * clipping-nya balik.
     */
    public function test_pop_dan_wilayah_filter_panel_diteleport_ke_body(): void
    {
        $this->loginAsAdmin();

        $res = $this->get('/customers');
        $res->assertStatus(200);
        $res->assertSee('x-teleport="body"', false);
    }

    public function test_endpoint_mini_cascade_dari_cabang(): void
    {
        $this->loginAsAdmin();
        $cA = $this->cabang('AAA');
        $cB = $this->cabang('BBB');
        $this->mini($cA, 'AAA1');
        $this->mini($cB, 'BBB1');

        $res = $this->getJson("/api/pop/mini?pop_id[]={$cA->id}");
        $names = collect($res->json())->pluck('name');

        $this->assertTrue($names->contains('Mini AAA1'));
        $this->assertFalse($names->contains('Mini BBB1'), 'Mini dari region tak terpilih tidak boleh muncul.');
    }

    public function test_endpoint_mini_kosong_tanpa_cabang(): void
    {
        $this->loginAsAdmin();
        $cA = $this->cabang('AAA');
        $this->mini($cA, 'AAA1');

        $this->getJson('/api/pop/mini')->assertExactJson([]);
    }
}
