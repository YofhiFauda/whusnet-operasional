<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Pop;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresi audit Lighthouse List Pelanggan (2026-11-24): ±50 KB skrip Quick
 * Hub/keyboard/realtime dulu inline di HTML tiap load & tiap navigasi boost.
 * Sekarang modul Vite `resources/js/customer-list.js` (ter-cache), HTML cuma
 * membawa konfigurasi + loader yang memanggil CustomerList.init().
 */
class ListPelangganSkripDimuatSebagaiModulTest extends TestCase
{
    use RefreshDatabase;

    private function pop(): Pop
    {
        return Pop::firstOrCreate(['pop_code' => 'C'], [
            'code' => 'C', 'name' => 'Jetis', 'type' => 'cabang', 'status' => 'active',
            'registration_prefix' => 'RQ', 'cid_prefix' => 'C',
        ]);
    }

    public function test_badan_skrip_tidak_lagi_inline_dan_modul_dimuat(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $html = $this->get(route('customers.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('function openActionsModal(', $html, 'Badan skrip List Pelanggan kembali inline di HTML.');
        $this->assertMatchesRegularExpression('#<script type="module" src="[^"]*/build/assets/customer-list-[^"]+\.js"#', $html);
        $this->assertStringContainsString('window.CustomerList.init(document.getElementById(\'customer-list-config\'))', $html);
        // Modal Atur Jaringan tetap inline (dipakai bersama Antrean Verifikasi).
        $this->assertStringContainsString('function openNetworkAssignmentModal(', $html);
    }

    public function test_konfigurasi_dari_server_dirender_lewat_route(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();
        $pop = $this->pop();
        Customer::factory()->create(['pop_id' => $pop->id, 'status' => 'suspended']);

        $this->get(route('customers.index', ['status' => 'suspended']))
            ->assertOk()
            ->assertSee('data-status-filter="suspended"', false)
            ->assertSee('data-status-counts-url="'.route('customers.status-counts').'"', false)
            ->assertSee('data-isolir-queue-store-url="'.route('customers.isolir-queue.store').'"', false)
            ->assertSee('data-pop-ids="['.$pop->id.']"', false);
    }

    public function test_modul_mengekspos_fungsi_yang_dipanggil_dari_markup(): void
    {
        $module = file_get_contents(resource_path('js/customer-list.js'));
        $partials = ['_list_table', '_quick_hub_modal', '_package_change_modal', '_termination_modal', '_additional_device_modal', 'columns/_aksi'];
        $markup = implode("\n", array_map(
            fn (string $partial) => file_get_contents(resource_path("views/customers/partials/{$partial}.blade.php")),
            $partials,
        ));

        preg_match('/Object\.assign\(window, \{(.*?)\}\);/s', $module, $match);
        $exposed = array_filter(array_map('trim', explode(',', $match[1] ?? '')));

        // Fungsi modul yang disebut dari atribut onclick/onchange/onsubmit/@click
        // di markup wajib diekspos ke window — modul tidak global otomatis.
        preg_match_all('/^function (\w+)\(/m', $module, $declared);
        foreach ($declared[1] as $function) {
            if (preg_match('/(on\w+|@\w+(\.\w+)*)="[^"]*\b'.$function.'\(/', $markup)) {
                $this->assertContains($function, $exposed, "{$function}() dipanggil dari markup tapi tidak diekspos ke window.");
            }
        }
        $this->assertContains('openActionsModal', $exposed);
    }
}
