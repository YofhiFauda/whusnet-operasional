<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const REMOVED = ['agents.create', 'agents.update'];

    /**
     * Satu Master Agent (rancangan-satu-master-agent.md §5.5): menu Master
     * Agent Busdev jadi "Daftar Agent" baca-saja. Rute tulisnya dihapus, jadi
     * izin `agents.create`/`agents.update` dibuang dari DB juga — kalau
     * dibiarkan, Role Matrix menampilkan centang yang tak berbuat apa-apa dan
     * admin mengira Busdev masih bisa mengelola agent.
     *
     * Prod cuma menjalankan `migrate` saat deploy (docker-entrypoint.sh),
     * jadi pembersihan & ganti nama fitur dilakukan di sini, bukan di seeder.
     */
    public function up(): void
    {
        if (! DB::table('permissions')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $ids = DB::table('permissions')->whereIn('code', self::REMOVED)->pluck('id');
            DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();

            DB::table('features')->where('code', 'agents')->update(['name' => 'Daftar Agent']);
        });

        DB::table('users')->orderBy('id')->pluck('id')->each(
            fn ($userId) => Cache::forget("user.{$userId}.permissions")
        );
    }

    /**
     * Tidak dikembalikan: izin tulis tanpa rute tak berguna. Kalau Master
     * Agent dihidupkan lagi, seeder lama (RolePermissionSeeder) yang
     * melahirkannya kembali bersama rutenya.
     */
    public function down(): void {}
};
