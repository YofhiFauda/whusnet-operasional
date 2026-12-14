<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ganti istilah tampilan 2026-12-12: Cabang / POP Cabang / POP/Cabang → Region,
 * Mini POP → POP, Pusat tetap. Kode (`pops.type` = `cabang`/`mini_pop`,
 * role code `pop_admin`) TIDAK ikut berubah — test ini menjaga dua sisi itu:
 * label baru tampil, nilai yang dikirim form tetap kode lama.
 */
class IstilahRegionDanPopTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_12_110000_rename_region_terms_in_master_labels.php';

    #[Test]
    public function form_master_region_menampilkan_pusat_region_pop_dengan_nilai_tipe_lama(): void
    {
        $this->loginAsAdmin();

        $response = $this->get(route('master.pop.create'))->assertOk();

        $response->assertSee('Master Region');
        $response->assertSee('<option value="cabang"', false);
        $response->assertSee('<option value="mini_pop"', false);
        $response->assertSeeInOrder(['>Pusat</option>', '>Region</option>', '>POP</option>'], false);
        $response->assertDontSee('Mini POP');
        $response->assertDontSee('POP/Cabang');
        $response->assertDontSee('Cabang POP');
    }

    #[Test]
    public function label_scope_memakai_istilah_region(): void
    {
        $this->assertSame('Seluruh Region', ScopeType::ALL_POP->label());
        $this->assertSame('Region', ScopeType::SELECTED_POP->label());
        $this->assertStringContainsString('beserta POP', ScopeType::SELECTED_POP->description());
    }

    #[Test]
    public function migration_mengganti_label_bawaan_lama_dan_membiarkan_label_buatan_admin(): void
    {
        $this->seed(RoleSeeder::class);

        // Kondisi prod sebelum deploy: label bawaan lama masih tersimpan.
        DB::table('roles')->where('code', 'pop_admin')->update(['name' => 'POP Admin', 'description' => 'Administrator Cabang / POP']);
        // Label yang sudah diubah admin lewat UI tidak boleh ditimpa.
        DB::table('roles')->where('code', 'pic_gudang')->update(['description' => 'Deskripsi buatan admin cabang']);
        DB::table('network_node_types')->where('code', 'switch_mini_pop')->update(['name' => 'Switch Mini POP']);

        $migration = require database_path(self::MIGRATION);
        $migration->up();

        $this->assertDatabaseHas('roles', ['code' => 'pop_admin', 'name' => 'Region Admin', 'description' => 'Administrator Region']);
        $this->assertDatabaseHas('roles', ['code' => 'pic_gudang', 'description' => 'Deskripsi buatan admin cabang']);
        $this->assertDatabaseHas('network_node_types', ['code' => 'switch_mini_pop', 'name' => 'Switch POP']);

        $migration->down();

        $this->assertDatabaseHas('roles', ['code' => 'pop_admin', 'name' => 'POP Admin', 'description' => 'Administrator Cabang / POP']);
        $this->assertDatabaseHas('network_node_types', ['code' => 'switch_mini_pop', 'name' => 'Switch Mini POP']);
    }

    #[Test]
    public function rantai_migration_db_baru_sudah_memakai_nama_tipe_node_baru(): void
    {
        // 2026_10_21 masih menyisipkan "Switch Mini POP" (migration lama tidak
        // diubah); migration rename sesudahnya yang membetulkan.
        $this->assertDatabaseHas('network_node_types', ['code' => 'switch_mini_pop', 'name' => 'Switch POP']);
    }

    #[Test]
    public function role_legacy_admin_cabang_tetap_dipetakan_ke_region_admin(): void
    {
        $legacy = Role::create(['name' => 'Admin Cabang', 'code' => 'admin_cabang_legacy', 'guard_name' => 'web']);
        $user = User::factory()->create(['role_id' => $legacy->id]);

        $this->seed(RoleSeeder::class);

        $regionAdmin = Role::where('code', 'pop_admin')->firstOrFail();
        $this->assertSame('Region Admin', $regionAdmin->name);
        $this->assertSame($regionAdmin->id, $user->fresh()->role_id);
        $this->assertDatabaseMissing('roles', ['name' => 'Admin Cabang']);
        $this->assertDatabaseMissing('roles', ['name' => 'POP Admin']);
    }
}
