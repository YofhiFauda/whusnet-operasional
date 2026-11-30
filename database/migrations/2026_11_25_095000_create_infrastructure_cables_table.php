<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ruas Kabel / Master Kabel (ADHOC-326, rancangan
 * `docs/plan/infrastruktur/rancangan-identitas-ruas-kabel.md` §3.2).
 *
 * Kabel = GARIS antara dua node (ujung A pemasok → ujung B penerima), bukan
 * level di pohon `network_nodes`. Sebelumnya kabel lapangan tidak punya
 * identitas: meter roll menempel ke satu node dan "ujung sambungan" diisi
 * ulang per laporan, sehingga FOP tidak bisa menjadwalkan "perbaiki kabel X".
 *
 * Port/core ujung sengaja BELUM ada (keputusan user #2) — kolom nullable bisa
 * ditambah nanti tanpa migrasi data berat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('infrastructure_cables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pop_id')->constrained('pops')->restrictOnDelete();
            $table->string('code', 60);
            $table->foreignId('cable_item_id')->nullable()->constrained('items')->restrictOnDelete();
            $table->unsignedSmallInteger('core_count')->nullable();
            $table->foreignId('end_a_node_id')->constrained('network_nodes')->restrictOnDelete();
            $table->foreignId('end_b_node_id')->constrained('network_nodes')->restrictOnDelete();
            $table->decimal('design_length_m', 10, 2)->nullable();
            $table->string('status', 20)->default('rencana');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Label fisik antar Cabang boleh kembar (keputusan user #4).
            $table->unique(['pop_id', 'code']);
            $table->index(['pop_id', 'status']);
            $table->index('end_a_node_id');
            $table->index('end_b_node_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('infrastructure_cables');
    }
};
