<?php

namespace Tests\Feature;

use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Halaman Manajemen User & Region dulu tiga card bertumpuk + tabel 6 kolom
 * yang harus digeser di HP. Kini Type A (Design.md §1.3): header & filter
 * naked, ringkasan flat strip, satu panel tabel yang melipat kolom lewat
 * container query dan jadi kartu grid di bawah 52rem. Visual dicek Playwright;
 * test ini menjaga kerangka markup-nya.
 */
class ManajemenUserResponsifTanpaGeserTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->user = User::factory()->create([
            'name' => 'User Responsif',
            'email' => 'user.responsif@example.com',
            'status' => 'active',
            'role_id' => Role::firstOrFail()->id,
        ]);

        $pop = Pop::create([
            'code' => 'POP-USR-RSP',
            'pop_code' => 'URS',
            'registration_prefix' => 'C',
            'cid_prefix' => 'U',
            'name' => 'Region User Responsif',
            'type' => 'cabang',
            'status' => 'active',
        ]);
        $this->user->pops()->sync([$pop->id]);
    }

    #[Test]
    public function panel_tabel_memakai_container_query_dan_contain_paint(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('users.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<div class="@container[^"]*rounded-xl#', $html);
        $this->assertStringContainsString('overflow-x-auto overscroll-x-contain [contain:paint]', $html);
        $this->assertStringContainsString('<thead class="@max-[52rem]:hidden">', $html);
    }

    #[Test]
    public function baris_user_jadi_kartu_grid_di_hp_dan_tablet(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('users.index'))->assertOk()->getContent();

        $this->assertStringContainsString("@max-[40rem]:[grid-template-areas:'nama_aksi'_'peran_status'_'region_region']", $html);
        $this->assertStringContainsString("@min-[40rem]:[grid-template-areas:'nama_region_region_aksi'_'nama_peran_status_aksi']", $html);
        foreach (['nama', 'peran', 'region', 'status', 'aksi'] as $area) {
            $this->assertStringContainsString("@max-[52rem]:[grid-area:{$area}]", $html, "Sel area {$area} harus ada.");
        }
    }

    #[Test]
    public function email_tetap_terbaca_saat_kolomnya_dilipat(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('users.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '#<div class="@min-\[60rem\]:hidden[^"]*">user\.responsif@example\.com</div>#',
            $html,
        );
    }

    #[Test]
    public function satu_card_saja_header_dan_filter_naked(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('users.index'))->assertOk()->getContent();

        // Dulu header+ringkasan dan filter masing-masing dibungkus card p-5.
        $this->assertStringNotContainsString('rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 p-5 shadow-sm', $html);
        $this->assertStringContainsString('<h1 class="text-xl sm:text-[22px]', $html);
    }

    #[Test]
    public function filter_hp_di_bottom_sheet_tanpa_field_ganda(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('users.index', ['status' => 'active']))->assertOk()->getContent();

        $this->assertStringContainsString('id="user-filter-sheet"', $html);
        $this->assertStringContainsString('aria-controls="user-filter-sheet"', $html);
        $this->assertMatchesRegularExpression('#rounded-full bg-sky-600 text-white text-\[11px\] font-semibold tabular-nums">1</span>#', $html);
        $this->assertSame(1, preg_match('#<form action="'.preg_quote(route('users.index'), '#').'" method="GET"\s+x-data="\{ sheetOpen: false \}".*?</form>#s', $html, $form));
        foreach (['search', 'role_id', 'status', 'pop_id'] as $field) {
            $this->assertSame(1, substr_count($form[0], 'name="'.$field.'"'), "Field {$field} harus tepat satu.");
        }
    }

    #[Test]
    public function tambah_user_di_hp_jadi_fab(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('users.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#aria-label="Tambah user"\s+class="md:hidden fixed right-4#', $html);
        // Panel diberi ruang bawah supaya FAB tak menutup tombol Edit baris terakhir.
        $this->assertMatchesRegularExpression('#<div class="@container[^"]*shadow-xs\s+max-md:mb-20#', $html);
    }

    #[Test]
    public function tombol_edit_punya_label_dan_target_sentuh_di_kartu(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('users.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '#<a href="'.preg_quote(route('users.edit', $this->user), '#').'"\s+aria-label="Edit user User Responsif"\s+class="[^"]*@max-\[52rem\]:h-10[^"]*bg-sky-50#',
            $html,
        );
    }
}
