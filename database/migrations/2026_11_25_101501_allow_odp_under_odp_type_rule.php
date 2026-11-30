<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ODP bertingkat (ADHOC-325): ODP boleh berinduk ODP lain. Seeder hanya
 * menulis aturan untuk tipe yang BARU dibuat, jadi DB yang sudah punya tipe
 * `odp` perlu baris aturan ini lewat migrasi — tanpa itu
 * `assertTypePlacement()` tetap menolak ODP → ODP.
 */
return new class extends Migration
{
    public function up(): void
    {
        $odpTypeId = DB::table('network_node_types')->where('code', 'odp')->value('id');
        if ($odpTypeId === null) {
            return; // Instalasi baru: seeder yang menulis aturannya.
        }

        DB::table('network_node_type_rules')->insertOrIgnore([
            'child_type_id' => $odpTypeId,
            'parent_type_id' => $odpTypeId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Sengaja kosong: mencabut aturan saat sudah ada ODP bertingkat akan
        // membuat node itu melanggar aturan tanpa bisa diperbaiki otomatis.
    }
};
