<?php

namespace Database\Seeders;

use App\Enums\FeatureType;
use App\Models\Feature;
use App\Services\PermissionGeneratorService;
use Illuminate\Database\Seeder;

/**
 * CableOverageFeatureSeeder (ADHOC-334)
 *
 * Menanamkan root Feature 'cable_overage_settings' (Pengaturan Over Kabel —
 * jatah kabel gratis + tarif per meter). Permission-nya (view/update)
 * digenerate dari config/rbac.php. Owner dapat lewat `*`; admin lewat
 * RolePermissionSeeder; role lain diatur di Role Matrix.
 *
 * Idempotent — aman dijalankan ulang.
 * Jalankan: php artisan db:seed --class=CableOverageFeatureSeeder
 */
class CableOverageFeatureSeeder extends Seeder
{
    public function run(): void
    {
        Feature::updateOrCreate(
            ['code' => 'cable_overage_settings'],
            [
                'name' => 'Pengaturan Over Kabel',
                'type' => FeatureType::ROOT,
                'sort_order' => 33,
                'is_active' => true,
                'parent_id' => null,
            ]
        );

        app(PermissionGeneratorService::class)->generate();

        $this->command?->info('CableOverageFeatureSeeder: feature cable_overage_settings + permission digenerate.');
    }
}
