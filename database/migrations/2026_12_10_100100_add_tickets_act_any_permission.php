<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Role yang mendapat izin saat izin BARU dibuat — sama dengan RolePermissionSeeder:
     * NOC boleh memproses tiket yang masih di meja Helpdesk. Owner tidak perlu,
     * sudah memegang `*`.
     */
    private const GRANT_ROLES = ['noc'];

    /**
     * `tickets.act_any` (commit 659ff843) bergantung pada action `act_any` yang
     * hanya dibuat ActionSeeder, sedangkan prod cuma menjalankan `migrate` saat
     * deploy (docker-entrypoint.sh). Tanpa seeder, action & izinnya tak pernah
     * ada: NOC tak bisa memproses tiket pra-FOP milik Helpdesk
     * (Ticket::canBeHandledBy()) dan izinnya tak muncul di Role Matrix.
     *
     * Aturan keselamatan sama dengan migration agent_worksheet/business_report:
     * grant hanya kalau izinnya BARU dibuat di sini. Kalau sudah ada (seeder
     * sempat dijalankan manual), matrix role di prod tidak disentuh.
     */
    public function up(): void
    {
        // DB kosong (instalasi baru / test) bukan target: seeder yang membuat
        // seluruh RBAC di sana.
        if (! DB::table('roles')->exists() || ! DB::table('actions')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $actionId = DB::table('actions')->where('code', 'act_any')->value('id')
                ?? DB::table('actions')->insertGetId([
                    'code' => 'act_any',
                    'name' => 'Act Any',
                    'description' => 'Memproses tiket pra-FOP walau bukan pemegangnya',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            if (DB::table('permissions')->where('code', 'tickets.act_any')->exists()) {
                return;
            }

            $featureId = DB::table('features')->where('code', 'tickets')->value('id');
            if ($featureId === null) {
                Log::warning("Migration tickets.act_any: feature 'tickets' tidak ada, izin dilewati.");

                return;
            }

            $permissionId = DB::table('permissions')->insertGetId([
                'feature_id' => $featureId,
                'action_id' => $actionId,
                'code' => 'tickets.act_any',
                'name' => 'Proses Ticket Milik Pihak Lain (pra-FOP)',
                'module' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach (DB::table('roles')->whereIn('code', self::GRANT_ROLES)->pluck('id') as $roleId) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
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
