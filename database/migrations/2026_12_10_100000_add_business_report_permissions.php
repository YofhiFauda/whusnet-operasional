<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Nama izin = `rbac.permission_name_overrides`, supaya sama dengan yang
     * dibuat PermissionGeneratorService di DB yang di-seed.
     */
    private const PERMISSIONS = [
        'view' => 'Lihat Laporan Bisnis (Tagihan, Pembayaran & Bulanan Admin pelanggan paket Bisnis)',
        'export' => 'Ekspor Laporan Bisnis ke CSV/Excel',
    ];

    /**
     * Pembagian awal — sama dengan RolePermissionSeeder (sejajar collector_report.*).
     */
    private const GRANTS = [
        'owner' => ['view', 'export'],
        'atasan' => ['view', 'export'],
        'admin' => ['view', 'export'],
        'pop_admin' => ['view', 'export'],
    ];

    /**
     * Laporan Bisnis (commit 659ff843) hanya dibuat BusinessDevelopmentFeatureSeeder,
     * sedangkan prod cuma menjalankan `migrate` saat deploy (docker-entrypoint.sh)
     * — feature `business_report` dan izinnya tak terbentuk di sana kalau seeder
     * tidak dijalankan manual, jadi menu Laporan Bisnis tak bisa dibuka siapa pun
     * selain pemegang `*`, dan tak muncul di Role Matrix.
     *
     * Aturan keselamatan sama dengan migration agent_worksheet: grant hanya untuk
     * izin yang BARU dibuat di sini. Kalau izinnya sudah ada (seeder sempat
     * dijalankan manual), matrix role di prod tidak disentuh sama sekali.
     */
    public function up(): void
    {
        // DB kosong (instalasi baru / test) bukan target: seeder yang membuat
        // seluruh RBAC di sana.
        if (! DB::table('roles')->exists() || ! DB::table('actions')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $feature = DB::table('features')->where('code', 'business_report')->first();
            $featureId = $feature?->id ?? DB::table('features')->insertGetId([
                'parent_id' => null,
                'code' => 'business_report',
                'name' => 'Laporan Bisnis',
                'type' => 'root',
                'sort_order' => 29,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $createdIds = [];

            foreach (self::PERMISSIONS as $actionCode => $name) {
                $code = "business_report.{$actionCode}";

                if (DB::table('permissions')->where('code', $code)->exists()) {
                    continue;
                }

                $actionId = DB::table('actions')->where('code', $actionCode)->value('id');
                if ($actionId === null) {
                    Log::warning("Migration business_report: action '{$actionCode}' tidak ada, izin {$code} dilewati.");

                    continue;
                }

                $createdIds[$actionCode] = DB::table('permissions')->insertGetId([
                    'feature_id' => $featureId,
                    'action_id' => $actionId,
                    'code' => $code,
                    'name' => $name,
                    'module' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $roleIds = DB::table('roles')->whereIn('code', array_keys(self::GRANTS))->pluck('id', 'code');

            foreach (self::GRANTS as $roleCode => $actions) {
                $roleId = $roleIds[$roleCode] ?? null;
                if ($roleId === null) {
                    continue;
                }

                foreach ($actions as $actionCode) {
                    if (isset($createdIds[$actionCode])) {
                        DB::table('role_permissions')->insertOrIgnore([
                            'role_id' => $roleId,
                            'permission_id' => $createdIds[$actionCode],
                        ]);
                    }
                }
            }
        });

        DB::table('users')->orderBy('id')->pluck('id')->each(
            fn ($userId) => Cache::forget("user.{$userId}.permissions")
        );
    }

    /**
     * Pembagian izin adalah data yang kemudian diatur lewat Role Matrix;
     * mencabutnya otomatis berisiko menghapus pengaturan yang sudah berjalan.
     */
    public function down(): void {}
};
