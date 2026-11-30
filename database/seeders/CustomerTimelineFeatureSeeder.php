<?php

namespace Database\Seeders;

use App\Enums\FeatureType;
use App\Models\Feature;
use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionGeneratorService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

/**
 * CustomerTimelineFeatureSeeder (ADHOC-342 — Koreksi Tanggal Tahapan)
 *
 * Menanamkan mini-feature 'customers.detail.timeline' di bawah
 * 'customers.detail'. Permission-nya (update) digenerate dari
 * config/rbac.php, lalu diberikan ke role Customer Service, Admin, dan NOC
 * (tim yang mencocokkan data legacy dengan Excel resmi). Owner dapat lewat `*`.
 *
 * Kenapa role di-grant DI SINI, bukan cuma lewat RolePermissionSeeder:
 * menjalankan ulang RolePermissionSeeder di produksi memasang kembali SEMUA
 * izin di daftarnya — termasuk yang sudah sengaja dicabut lewat Role Matrix.
 * Seeder ini hanya menambah SATU permission, jadi aman dijalankan di
 * produksi tanpa mengembalikan pencabutan lain. Daftar yang sama tetap ada
 * di RolePermissionSeeder supaya instalasi baru konsisten.
 *
 * Idempotent — aman dijalankan ulang (syncWithoutDetaching, tidak mencabut).
 * Jalankan: php artisan db:seed --class=CustomerTimelineFeatureSeeder
 */
class CustomerTimelineFeatureSeeder extends Seeder
{
    /**
     * @var array<int, string>
     */
    public const GRANTED_ROLES = ['customer_service', 'admin', 'noc'];

    public const PERMISSION = 'customers.detail.timeline.update';

    public function run(): void
    {
        $parent = Feature::where('code', 'customers.detail')->first();

        if (! $parent) {
            $this->command?->warn('CustomerTimelineFeatureSeeder: feature customers.detail belum ada — jalankan FeatureSeeder dulu.');

            return;
        }

        Feature::updateOrCreate(
            ['code' => 'customers.detail.timeline'],
            [
                'name' => 'Koreksi Tanggal Tahapan',
                'type' => FeatureType::MINI_FEATURE,
                'sort_order' => 6,
                'is_active' => true,
                'parent_id' => $parent->id,
            ]
        );

        app(PermissionGeneratorService::class)->generate();

        $permission = Permission::where('code', self::PERMISSION)->first();

        if ($permission) {
            Role::whereIn('code', self::GRANTED_ROLES)
                ->get()
                ->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permission->id]));
        }

        // EffectiveAccessService meng-cache permission per user — tanpa flush,
        // grant di atas baru terasa setelah cache lama kedaluwarsa.
        Cache::flush();

        $this->command?->info('CustomerTimelineFeatureSeeder: feature customers.detail.timeline + permission digenerate, diberikan ke '.implode(', ', self::GRANTED_ROLES).'.');
    }
}
