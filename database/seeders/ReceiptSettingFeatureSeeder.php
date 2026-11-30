<?php

namespace Database\Seeders;

use App\Enums\FeatureType;
use App\Models\Feature;
use App\Services\PermissionGeneratorService;
use Illuminate\Database\Seeder;

/**
 * ReceiptSettingFeatureSeeder (ADHOC-335)
 *
 * Menanamkan root Feature 'receipt_settings' (Pengaturan Kwitansi — kop,
 * teks, tata letak & ukuran kertas kwitansi). Permission-nya (view/update)
 * digenerate dari config/rbac.php. Owner dapat lewat `*`; admin lewat
 * RolePermissionSeeder; role lain diatur di Role Matrix.
 *
 * Idempotent — aman dijalankan ulang.
 * Jalankan: php artisan db:seed --class=ReceiptSettingFeatureSeeder
 */
class ReceiptSettingFeatureSeeder extends Seeder
{
    public function run(): void
    {
        Feature::updateOrCreate(
            ['code' => 'receipt_settings'],
            [
                'name' => 'Pengaturan Kwitansi',
                'type' => FeatureType::ROOT,
                'sort_order' => 34,
                'is_active' => true,
                'parent_id' => null,
            ]
        );

        app(PermissionGeneratorService::class)->generate();

        $this->command?->info('ReceiptSettingFeatureSeeder: feature receipt_settings + permission digenerate.');
    }
}
