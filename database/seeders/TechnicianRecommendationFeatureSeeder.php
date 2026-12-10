<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\EffectiveAccessService;
use App\Services\PermissionGeneratorService;
use Illuminate\Database\Seeder;

/**
 * TechnicianRecommendationFeatureSeeder
 *
 * RBAC rekomendasi teknisi dari NOC saat Assign FOP
 * (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md):
 *   - `tickets.recommend` → role `noc` (sertakan teknisi + tanggal usulan)
 *   - `fop_tasks.review`  → role `fop` (setujui / tolak usulan itu)
 *
 * Cuma MENAMBAH grant, tidak mencabut apa pun — aman di DB yang Role
 * Matrix-nya sudah diatur manual. Role lain (mis. Helpdesk) cukup dicentang
 * lewat Role Matrix, tanpa ubah kode.
 *
 * Idempotent — aman dijalankan ulang.
 * Jalankan: php artisan db:seed --class=TechnicianRecommendationFeatureSeeder
 */
class TechnicianRecommendationFeatureSeeder extends Seeder
{
    /** @var array<string, list<string>> */
    private const GRANTS = [
        'noc' => ['tickets.recommend'],
        'fop' => ['fop_tasks.review'],
    ];

    public function run(): void
    {
        $this->call(ActionSeeder::class);

        app(PermissionGeneratorService::class)->generate();

        foreach (self::GRANTS as $roleCode => $permissionCodes) {
            $role = Role::where('code', $roleCode)->first();
            if (! $role) {
                $this->command?->warn("TechnicianRecommendationFeatureSeeder: role {$roleCode} belum ada, dilewati.");

                continue;
            }

            $permissionIds = Permission::whereIn('code', $permissionCodes)->pluck('id');
            $role->permissions()->syncWithoutDetaching($permissionIds);

            User::where('role_id', $role->id)->get()
                ->each(fn (User $user) => app(EffectiveAccessService::class)->clearCache($user));
        }

        $this->command?->info('TechnicianRecommendationFeatureSeeder: tickets.recommend → noc, fop_tasks.review → fop.');
    }
}
