<?php

namespace Tests\Feature;

use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Halaman Manajemen Role & Permission dulu tabel 7 kolom dalam `overflow-x-auto`
 * biasa: di HP harus digeser ke samping, tombol aksi berupa tautan teks 12px.
 * Kini satu panel `@container` yang melipat Kode/Deskripsi ke bawah Nama dan
 * jadi kartu grid di bawah 52rem, aksi jadi tombol 40px. Visual dicek
 * Playwright; test ini menjaga kerangka markup-nya.
 */
class ManajemenRoleResponsifTanpaGeserTest extends TestCase
{
    use RefreshDatabase;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        // Role custom tanpa user → ketiga aksi (Matrix, Edit, Hapus) tampil.
        $this->role = Role::create([
            'name' => 'Supervisor Responsif',
            'code' => 'supervisor_responsif',
            'description' => 'Deskripsi role responsif',
            'is_system' => false,
        ]);
    }

    #[Test]
    public function panel_tabel_memakai_container_query_dan_contain_paint(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('roles.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<div class="@container[^"]*rounded-xl#', $html);
        $this->assertStringContainsString('overflow-x-auto overscroll-x-contain [contain:paint]', $html);
        $this->assertStringContainsString('<thead class="@max-[52rem]:hidden">', $html);
    }

    #[Test]
    public function baris_jadi_kartu_grid_di_hp_dan_tablet(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('roles.index'))->assertOk()->getContent();

        $this->assertStringContainsString("@max-[40rem]:[grid-template-areas:'nama_tipe'_'users_perms'_'aksi_aksi']", $html);
        $this->assertStringContainsString("@min-[40rem]:[grid-template-areas:'nama_users_perms_tipe'_'aksi_aksi_aksi_aksi']", $html);
    }

    #[Test]
    public function kode_dan_deskripsi_dilipat_ke_bawah_nama(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('roles.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<div class="@min-\[72rem\]:hidden[^"]*">\s*<span[^>]*>supervisor_responsif</span>#', $html);
        $this->assertStringContainsString('hidden @min-[72rem]:table-cell', $html);
    }

    #[Test]
    public function aksi_berupa_tombol_berlabel_dengan_target_sentuh_di_kartu(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('roles.index'))->assertOk()->getContent();

        foreach (['Atur permission role', 'Edit role', 'Hapus role'] as $label) {
            $this->assertMatchesRegularExpression(
                '#aria-label="'.$label.' Supervisor Responsif"[^>]*class="[^"]*h-8 @max-\[52rem\]:h-10#',
                $html,
                "Tombol '{$label}' harus berlabel dan 40px di kartu."
            );
        }
    }

    #[Test]
    public function target_edit_dirender_server_bukan_dirakit_klien(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('roles.index'))->assertOk()->getContent();

        // Dulu: form.action = '{{ url("roles") }}/' + id — path dirakit di JS.
        $this->assertStringContainsString("openEditModal('".route('roles.update_role', $this->role)."'", $html);
        $this->assertStringNotContainsString("/roles/' + id", $html);
    }

    #[Test]
    public function tambah_role_di_hp_jadi_fab_dan_ringkasan_dua_kolom(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('roles.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#aria-label="Tambah role"\s+class="md:hidden fixed right-4#', $html);
        $this->assertMatchesRegularExpression('#<div class="@container[^"]*max-md:mb-20#', $html);
        $this->assertStringContainsString('grid grid-cols-2 md:grid-cols-4 gap-px', $html);
    }
}
