<?php

use App\Services\NetworkNodePathService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 0 analisa skala 10k node (F1/F2/F4,
 * `docs/plan/infrastruktur/plan/analisa-penyederhanaan-infrastruktur-skala-10k.md`).
 *
 * Kolom turunan pohon yang dirawat `NetworkNodePathService` — alasan desain
 * (kenapa `root_pop_id` = anchor mentah, bukan Cabang) ada di docblock
 * service itu. Backfill memanggil service yang sama supaya aturan turunannya
 * cuma ada di satu tempat; di DB kosong (test) backfill = no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('network_nodes', function (Blueprint $table) {
            $table->string('path', 255)->nullable()->after('anchor_pop_id');
            $table->unsignedSmallInteger('depth')->nullable()->after('path');
            $table->unsignedBigInteger('root_pop_id')->nullable()->after('depth');
            $table->text('path_label')->nullable()->after('root_pop_id');

            $table->index('path');
            $table->index(['root_pop_id', 'node_type_id']);
            $table->index('status');
        });

        Schema::table('network_node_ports', function (Blueprint $table) {
            $table->index(['network_node_id', 'is_used']);
        });

        app(NetworkNodePathService::class)->rebuildAll();
    }

    public function down(): void
    {
        Schema::table('network_node_ports', function (Blueprint $table) {
            $table->dropIndex(['network_node_id', 'is_used']);
        });

        Schema::table('network_nodes', function (Blueprint $table) {
            $table->dropIndex(['path']);
            $table->dropIndex(['root_pop_id', 'node_type_id']);
            $table->dropIndex(['status']);
            $table->dropColumn(['path', 'depth', 'root_pop_id', 'path_label']);
        });
    }
};
