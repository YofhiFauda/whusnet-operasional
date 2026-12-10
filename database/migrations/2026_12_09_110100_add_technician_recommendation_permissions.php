<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * RBAC rekomendasi teknisi NOC (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md):
 *   - `tickets.recommend` → role noc (sertakan rekomendasi saat Assign FOP)
 *   - `fop_tasks.review`  → role fop (setujui / tolak rekomendasi)
 *
 * Prod hanya menjalankan `migrate` saat deploy (tanpa seeder), jadi action,
 * izin, dan grant awalnya dibuat di sini. Pola sama dengan migration
 * agent_worksheet: grant HANYA untuk izin yang BARU dibuat di sini, supaya
 * izin yang kemudian dicabut lewat Role Matrix tidak kembali kalau migration
 * ini terulang. DB kosong (instalasi baru / test) dilewati — seeder yang
 * membangun RBAC di sana (TechnicianRecommendationFeatureSeeder).
 */
return new class extends Migration
{
    /** @var array<string, array{feature: string, action: string, name: string, roles: list<string>}> */
    private const PERMISSIONS = [
        'tickets.recommend' => [
            'feature' => 'tickets',
            'action' => 'recommend',
            'name' => 'Rekomendasikan Teknisi saat Assign FOP',
            'roles' => ['noc'],
        ],
        'fop_tasks.review' => [
            'feature' => 'fop_tasks',
            'action' => 'review',
            'name' => 'Setujui / Tolak Rekomendasi Teknisi NOC',
            'roles' => ['fop'],
        ],
    ];

    public function up(): void
    {
        if (! DB::table('roles')->exists() || ! DB::table('actions')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $this->ensureAction('recommend', 'Recommend', 'Mengusulkan teknisi + tanggal yang nanti ditinjau pihak lain');
            $this->ensureAction('review', 'Review', 'Memutuskan laporan (approve atau tolak) dalam satu hak yang sama');

            foreach (self::PERMISSIONS as $code => $spec) {
                if (DB::table('permissions')->where('code', $code)->exists()) {
                    continue;
                }

                $featureId = DB::table('features')->where('code', $spec['feature'])->value('id');
                $actionId = DB::table('actions')->where('code', $spec['action'])->value('id');
                if ($featureId === null || $actionId === null) {
                    continue;
                }

                $permissionId = DB::table('permissions')->insertGetId([
                    'feature_id' => $featureId,
                    'action_id' => $actionId,
                    'code' => $code,
                    'name' => $spec['name'],
                    'module' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach (DB::table('roles')->whereIn('code', $spec['roles'])->pluck('id') as $roleId) {
                    DB::table('role_permissions')->insertOrIgnore([
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                    ]);
                }
            }
        });

        DB::table('users')->orderBy('id')->pluck('id')->each(
            fn ($userId) => Cache::forget("user.{$userId}.permissions")
        );
    }

    private function ensureAction(string $code, string $name, string $description): void
    {
        if (DB::table('actions')->where('code', $code)->exists()) {
            return;
        }

        DB::table('actions')->insert([
            'code' => $code,
            'name' => $name,
            'description' => $description,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Pembagian izin = data yang kemudian diatur lewat Role Matrix; mencabutnya
     * otomatis berisiko menghapus pengaturan yang sudah berjalan.
     */
    public function down(): void {}
};
