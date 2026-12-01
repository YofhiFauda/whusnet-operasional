<?php

namespace App\Services;

use App\Enums\ActionCode;
use App\Enums\FeatureType;
use App\Models\Action;
use App\Models\Feature;
use App\Models\Permission;
use App\Models\Role;

/**
 * Izin "Tetapkan Role" per role target: `users_assign_role.{kode_role}.assign`.
 *
 * Kenapa satu feature per role, bukan satu izin generik: ActionCode itu enum tetap,
 * jadi tidak bisa membuat action per role. Feature induk `users_assign_role` sengaja
 * ROOT tanpa izin `.view` — rantai auto-grant `.view` (RoleManagementService) berhenti
 * di situ, jadi mencentang "Tetapkan Role" tidak diam-diam memberi `users.view`.
 *
 * Pemetaan ini dipakai bersama oleh EffectiveAccessService::canGrantRole() (guard)
 * dan Role Matrix (UI). Jangan tulis kode permission ini di tempat lain.
 */
class RoleAssignmentFeatureService
{
    public const GROUP_CODE = 'users_assign_role';

    private const ACTION = ActionCode::ASSIGN;

    /**
     * Kode permission "boleh menetapkan role $role ke user".
     */
    public static function permissionCodeFor(Role $role): string
    {
        return self::GROUP_CODE.'.'.$role->code.'.'.self::ACTION->value;
    }

    /**
     * Pastikan grup + feature + permission untuk SEMUA role non-owner ada.
     * Idempoten: aman dipanggil dari seeder dan migrasi.
     */
    public function syncAll(): void
    {
        $this->ensureGroup();

        Role::where('code', '!=', 'owner')->get()->each(fn (Role $role) => $this->syncRole($role));
    }

    /**
     * Buat/rename feature + permission untuk satu role. Panggil setelah role dibuat
     * atau kodenya diubah (isi $previousCode dengan kode lama).
     */
    public function syncRole(Role $role, ?string $previousCode = null): void
    {
        if ($role->code === 'owner') {
            return;
        }

        $group = $this->ensureGroup();
        $action = Action::where('code', self::ACTION->value)->first();
        if ($action === null) {
            return;
        }

        $featureCode = self::GROUP_CODE.'.'.$role->code;
        $feature = Feature::where('code', self::GROUP_CODE.'.'.($previousCode ?? $role->code))->first()
            ?? Feature::where('code', $featureCode)->first();

        if ($feature === null) {
            $feature = Feature::create([
                'parent_id' => $group->id,
                'code' => $featureCode,
                'name' => "Tetapkan Role {$role->name}",
                'type' => FeatureType::SUB_FEATURE,
                'sort_order' => 0,
                'is_active' => true,
            ]);
        } else {
            $feature->update([
                'code' => $featureCode,
                'name' => "Tetapkan Role {$role->name}",
                'is_active' => true,
            ]);
        }

        $permissionCode = self::permissionCodeFor($role);
        $permission = Permission::where('feature_id', $feature->id)
            ->where('action_id', $action->id)
            ->first();

        if ($permission === null) {
            Permission::create([
                'feature_id' => $feature->id,
                'action_id' => $action->id,
                'code' => $permissionCode,
                'name' => "Tetapkan role {$role->name} ke user",
                'module' => null,
            ]);
        } elseif ($permission->code !== $permissionCode) {
            $permission->update(['code' => $permissionCode]);
        }
    }

    /**
     * Role dihapus: feature dinonaktifkan supaya hilang dari Role Matrix. Izin-nya
     * tidak dihapus fisik (tidak ada role yang memakainya lagi karena role sudah hilang).
     */
    public function retireRole(string $roleCode): void
    {
        Feature::where('code', self::GROUP_CODE.'.'.$roleCode)->update(['is_active' => false]);
    }

    private function ensureGroup(): Feature
    {
        return Feature::firstOrCreate(
            ['code' => self::GROUP_CODE],
            [
                'parent_id' => null,
                'name' => 'Penetapan Role User',
                'type' => FeatureType::ROOT,
                'sort_order' => 8,
                'is_active' => true,
            ]
        );
    }
}
