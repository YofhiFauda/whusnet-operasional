<?php

use App\Models\Role;
use App\Services\RoleAssignmentFeatureService;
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
        'view' => 'Akses Halaman Worksheet Agent (Kolektor)',
        'assign' => 'Assign / Lepas Pelanggan ke Agent',
        'validate' => 'Verifikasi Setoran Agent',
        'approve' => 'Hapus Buku Selisih Setoran Agent',
    ];

    /**
     * Pembagian awal izin baru — sama dengan RolePermissionSeeder:
     * hapus buku (approve) hanya admin + owner, sengaja tidak untuk kolektor
     * (yang menemukan selisih tak boleh menutup kerugiannya sendiri).
     */
    private const GRANTS = [
        'owner' => ['view', 'assign', 'validate', 'approve'],
        'admin' => ['view', 'assign', 'approve'],
        'pop_admin' => ['view', 'assign'],
        'kolektor' => ['view', 'assign', 'validate'],
    ];

    /**
     * Role Agent memakai Worklist yang sama dengan kolektor; tujuan setornya
     * (kolektor induk) ditentukan CollectorDepositService, bukan izin.
     */
    private const AGENT_ROLE_PERMISSIONS = [
        'kolektor.deposit', 'kolektor.pay', 'kolektor.qr.pay',
        'kolektor.view', 'kolektor.visit', 'qr_scan.view',
    ];

    /**
     * Prod hanya menjalankan `migrate` saat deploy (docker-entrypoint.sh), tanpa
     * seeder — jadi fitur, izin, dan role agent tak pernah terbentuk di sana.
     *
     * Aturan keselamatan: matrix role di prod sudah diatur manual. Grant hanya
     * diberikan untuk baris yang BARU dibuat di sini, jadi izin yang kemudian
     * dicabut lewat Role Matrix tak kembali kalau migration ini terulang, dan
     * izin lama tak disentuh sama sekali.
     */
    public function up(): void
    {
        // DB kosong (instalasi baru / test) bukan target: seeder yang membuat
        // seluruh RBAC di sana. Migration ini murni perbaikan untuk DB yang
        // sudah berjalan dan kelewatan seeder.
        if (! DB::table('roles')->exists() || ! DB::table('actions')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $feature = DB::table('features')->where('code', 'agent_worksheet')->first();
            $featureId = $feature?->id ?? DB::table('features')->insertGetId([
                'parent_id' => null,
                'code' => 'agent_worksheet',
                'name' => 'Worksheet Agent (Kolektor)',
                'type' => 'root',
                'sort_order' => 12,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $roleIds = DB::table('roles')->whereIn('code', array_keys(self::GRANTS))->pluck('id', 'code');
            $createdIds = [];

            foreach (self::PERMISSIONS as $actionCode => $name) {
                $code = "agent_worksheet.{$actionCode}";

                if (DB::table('permissions')->where('code', $code)->exists()) {
                    continue;
                }

                $actionId = DB::table('actions')->where('code', $actionCode)->value('id');
                if ($actionId === null) {
                    Log::warning("Migration agent_worksheet: action '{$actionCode}' tidak ada, izin {$code} dilewati.");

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

            $this->ensureAgentRole();
        });

        // Izin "Tetapkan Role Agent" — service-nya idempoten dan memang dirancang
        // aman dipanggil dari migration. Hanya MEMBUAT izinnya; siapa yang boleh
        // menetapkan role Agent dicentang sendiri di Role Matrix.
        $agentRole = Role::where('code', 'agent')->first();
        if ($agentRole !== null) {
            app(RoleAssignmentFeatureService::class)->syncRole($agentRole);
        }

        DB::table('users')->orderBy('id')->pluck('id')->each(
            fn ($userId) => Cache::forget("user.{$userId}.permissions")
        );
    }

    /**
     * Role + izin Worklist-nya dibuat sekali. Kalau role sudah ada (dibuat
     * manual di prod), izinnya dibiarkan apa adanya.
     */
    private function ensureAgentRole(): void
    {
        if (DB::table('roles')->where('code', 'agent')->orWhere('name', 'Agent')->exists()) {
            return;
        }

        $roleId = DB::table('roles')->insertGetId([
            'code' => 'agent',
            'name' => 'Agent',
            'guard_name' => 'web',
            'description' => 'Penagih di bawah Kolektor',
            'is_system' => true,
            'is_package_restricted' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (DB::table('permissions')->whereIn('code', self::AGENT_ROLE_PERMISSIONS)->pluck('id') as $permissionId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    /**
     * Pembagian izin adalah data yang kemudian diatur lewat Role Matrix;
     * mencabutnya otomatis berisiko menghapus pengaturan yang sudah berjalan.
     */
    public function down(): void {}
};
