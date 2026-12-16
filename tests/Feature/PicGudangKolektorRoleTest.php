<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ADHOC-386 — satu orang teknisi + PIC gudang + kolektor penuh lewat role
 * global `pic_gudang_kolektor`, tanpa PIC gudang lain ikut jadi kolektor.
 * docs/superpowers/specs/2026-12-15-pic-gudang-kolektor-design.md
 */
class PicGudangKolektorRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function userWithRole(string $code): User
    {
        $role = Role::where('code', $code)->firstOrFail();

        return User::factory()->create(['status' => 'active', 'role_id' => $role->id]);
    }

    /** @return list<string> */
    private function permissionCodes(string $roleCode): array
    {
        return Role::where('code', $roleCode)->firstOrFail()->permissions()->pluck('code')->all();
    }

    #[Test]
    public function role_diseed_dengan_kode_terkunci(): void
    {
        $role = Role::where('code', 'pic_gudang_kolektor')->first();

        $this->assertNotNull($role);
        $this->assertTrue((bool) $role->is_system);
        $this->assertSame('PIC Gudang + Kolektor', $role->name);
    }

    #[Test]
    public function izin_role_gabungan_mencakup_semua_izin_pic_gudang_dan_kolektor(): void
    {
        $gabungan = $this->permissionCodes('pic_gudang_kolektor');

        foreach ([...$this->permissionCodes('pic_gudang'), ...$this->permissionCodes('kolektor')] as $code) {
            $this->assertContains($code, $gabungan, "Role gabungan kehilangan izin: {$code}");
        }
    }

    #[Test]
    public function user_role_gabungan_dikenali_teknisi_pic_dan_kolektor(): void
    {
        $user = $this->userWithRole('pic_gudang_kolektor');

        $this->assertTrue($user->isTechnician());
        $this->assertTrue($user->isPicGudangRole());
        $this->assertTrue($user->isCollector());
        $this->assertTrue($user->isFieldCollector());
        $this->assertFalse($user->isTechnicianPayer());
    }

    #[Test]
    public function pic_gudang_biasa_bukan_kolektor(): void
    {
        $user = $this->userWithRole('pic_gudang');

        $this->assertFalse($user->isCollector());
        $this->assertFalse($user->isFieldCollector());
        $this->assertTrue($user->isPicGudangRole());
        $this->assertTrue($user->isTechnicianPayer());
    }

    #[Test]
    public function scope_collectors_dan_technician_payers(): void
    {
        $kolektor = $this->userWithRole('kolektor');
        $gabungan = $this->userWithRole('pic_gudang_kolektor');
        $pic = $this->userWithRole('pic_gudang');
        $teknisi = $this->userWithRole('teknisi');

        $collectorIds = User::query()->collectors()->pluck('id')->all();
        $this->assertContains($kolektor->id, $collectorIds);
        $this->assertContains($gabungan->id, $collectorIds);
        $this->assertNotContains($pic->id, $collectorIds);

        $payerIds = User::query()->technicianPayers()->pluck('id')->all();
        $this->assertContains($teknisi->id, $payerIds);
        $this->assertContains($pic->id, $payerIds);
        $this->assertNotContains($gabungan->id, $payerIds);
    }

    #[Test]
    public function migration_membuat_role_di_db_berjalan_dan_idempoten(): void
    {
        // Simulasikan prod: role belum ada, matrix role lama diatur manual.
        $existing = Role::where('code', 'pic_gudang_kolektor')->first();
        if ($existing) {
            DB::table('role_permissions')->where('role_id', $existing->id)->delete();
            DB::table('roles')->where('id', $existing->id)->delete();
        }

        $migration = require database_path('migrations/2026_12_15_140000_add_pic_gudang_kolektor_role.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, Role::where('code', 'pic_gudang_kolektor')->count());

        $expected = array_values(array_unique([...$this->permissionCodes('pic_gudang'), ...$this->permissionCodes('kolektor')]));
        $actual = $this->permissionCodes('pic_gudang_kolektor');
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual);
    }

    /**
     * Review final ADHOC-386: prod tak menjalankan WorkflowTransitionPermissionSeeder.
     * Tanpa pivot `role_workflow_transition`, TaskPolicy::canTransition() menolak
     * Mulai/Selesai untuk role baru (gejala ADHOC-297) — dan tak ada UI untuk mengaturnya.
     * Tanpa syncRole(), izin "Tetapkan Role" untuk role baru tak pernah ada.
     */
    #[Test]
    public function migration_ikut_menyalin_transisi_task_dan_izin_tetapkan_role(): void
    {
        $existing = Role::where('code', 'pic_gudang_kolektor')->firstOrFail();
        DB::table('role_workflow_transition')->where('role_id', $existing->id)->delete();
        DB::table('role_permissions')->where('role_id', $existing->id)->delete();
        DB::table('roles')->where('id', $existing->id)->delete();
        DB::table('permissions')->where('code', 'users_assign_role.pic_gudang_kolektor.assign')->delete();

        $migration = require database_path('migrations/2026_12_15_140000_add_pic_gudang_kolektor_role.php');
        $migration->up();

        $newId = Role::where('code', 'pic_gudang_kolektor')->value('id');
        $picId = Role::where('code', 'pic_gudang')->value('id');

        $expected = DB::table('role_workflow_transition')->where('role_id', $picId)->pluck('workflow_transition_permission_id')->sort()->values()->all();
        $actual = DB::table('role_workflow_transition')->where('role_id', $newId)->pluck('workflow_transition_permission_id')->sort()->values()->all();
        $this->assertNotEmpty($expected);
        $this->assertSame($expected, $actual);

        $this->assertTrue(DB::table('permissions')->where('code', 'users_assign_role.pic_gudang_kolektor.assign')->exists());
    }
}
