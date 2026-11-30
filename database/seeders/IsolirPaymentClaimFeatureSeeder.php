<?php

namespace Database\Seeders;

use App\Enums\FeatureType;
use App\Models\Feature;
use App\Services\PermissionGeneratorService;
use Illuminate\Database\Seeder;

/**
 * IsolirPaymentClaimFeatureSeeder (Klaim Bayar NOC, 2026-11-30)
 *
 * Menanamkan sub-feature 'customers.isolir_payment_claims' di bawah
 * 'customers'. Permission-nya (view/create/approve) digenerate dari
 * config/rbac.php. Admin (approve) & NOC (create) lewat
 * RolePermissionSeeder (syncWithoutDetaching — aman dijalankan ulang);
 * role lain diatur di Role Matrix.
 *
 * Idempotent — aman dijalankan ulang.
 * Jalankan: php artisan db:seed --class=IsolirPaymentClaimFeatureSeeder
 *           php artisan db:seed --class=RolePermissionSeeder
 */
class IsolirPaymentClaimFeatureSeeder extends Seeder
{
    public function run(): void
    {
        $parent = Feature::where('code', 'customers')->first();

        Feature::updateOrCreate(
            ['code' => 'customers.isolir_payment_claims'],
            [
                'name' => 'Klaim Bayar NOC (Isolir)',
                'type' => FeatureType::SUB_FEATURE,
                'sort_order' => 7,
                'is_active' => true,
                'parent_id' => $parent?->id,
            ]
        );

        app(PermissionGeneratorService::class)->generate();

        $this->command?->info('IsolirPaymentClaimFeatureSeeder: feature customers.isolir_payment_claims + permission digenerate.');
    }
}
