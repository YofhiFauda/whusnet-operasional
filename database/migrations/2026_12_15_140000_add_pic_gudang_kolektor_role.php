<?php

use App\Models\Role;
use App\Services\RoleAssignmentFeatureService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Role gabungan "PIC Gudang + Kolektor" (ADHOC-386) untuk DB yang sudah
     * berjalan — prod hanya menjalankan `migrate` saat deploy, tanpa seeder.
     *
     * Izin awal = gabungan izin role `pic_gudang` + `kolektor` SEPERTI DI DB
     * SAAT INI (matrix prod sudah diatur manual, bukan snapshot seeder). Kalau
     * role sudah ada (mis. migration terulang), tak disentuh sama sekali
     * supaya izin yang kemudian dicabut lewat Role Matrix tak kembali.
     */
    public function up(): void
    {
        // DB kosong (instalasi baru / test) bukan target — seeder yang membuat.
        if (! DB::table('roles')->exists()) {
            return;
        }

        if (DB::table('roles')->where('code', 'pic_gudang_kolektor')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $roleId = DB::table('roles')->insertGetId([
                'code' => 'pic_gudang_kolektor',
                'name' => 'PIC Gudang + Kolektor',
                'guard_name' => 'web',
                'description' => 'Teknisi lapangan, PIC gudang region, sekaligus kolektor',
                'is_system' => true,
                'is_package_restricted' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sourceRoleIds = DB::table('roles')->whereIn('code', ['pic_gudang', 'kolektor'])->pluck('id');

            DB::table('role_permissions')
                ->whereIn('role_id', $sourceRoleIds)
                ->distinct()
                ->pluck('permission_id')
                ->each(fn ($permissionId) => DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]));

            // Transisi status task (Mulai/Selesai/Pending…) dibaca
            // TaskPolicy::canTransition() dari pivot ini per role_id, diisi
            // WorkflowTransitionPermissionSeeder yang TIDAK jalan di prod dan
            // tak punya UI. Tanpa salinan dari pic_gudang, role baru tak bisa
            // memulai/menyelesaikan task (gejala ADHOC-297).
            $picGudangId = DB::table('roles')->where('code', 'pic_gudang')->value('id');
            if ($picGudangId !== null) {
                DB::table('role_workflow_transition')
                    ->where('role_id', $picGudangId)
                    ->pluck('workflow_transition_permission_id')
                    ->each(fn ($transitionId) => DB::table('role_workflow_transition')->insert([
                        'role_id' => $roleId,
                        'workflow_transition_permission_id' => $transitionId,
                        'created_at' => now(),
                    ]));
            }
        });

        // Izin "Tetapkan Role PIC Gudang + Kolektor" — pola sama dengan
        // migration role agent. Hanya MEMBUAT izinnya; siapa yang boleh
        // menetapkan role ini dicentang sendiri di Role Matrix.
        $role = Role::where('code', 'pic_gudang_kolektor')->first();
        if ($role !== null) {
            app(RoleAssignmentFeatureService::class)->syncRole($role);
        }

        DB::table('users')->orderBy('id')->pluck('id')->each(
            fn ($userId) => Cache::forget("user.{$userId}.permissions")
        );
    }

    /**
     * Sengaja kosong: user bisa sudah ditetapkan ke role ini, dan menghapus
     * role-nya akan membuat `users.role_id` menggantung.
     */
    public function down(): void {}
};
