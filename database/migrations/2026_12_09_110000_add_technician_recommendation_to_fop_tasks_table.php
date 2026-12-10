<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rekomendasi teknisi dari NOC saat Assign FOP (Opsi A —
 * docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md).
 *
 * Disimpan TERPISAH dari pivot `fop_task_user`: FopTask yang masih menunggu
 * tinjauan FOP tidak boleh punya teknisi, kalau tidak ia ikut terhitung di
 * tim harian, ketersediaan teknisi, dan layar teknisi sebelum FOP setuju.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fop_tasks', function (Blueprint $table) {
            $table->string('recommendation_status', 20)->nullable()->index();
            $table->json('recommended_technician_ids')->nullable();
            $table->date('recommended_task_date')->nullable();
            $table->foreignId('recommended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recommended_at')->nullable();
            $table->foreignId('recommendation_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recommendation_reviewed_at')->nullable();
            $table->string('recommendation_reject_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('fop_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recommended_by');
            $table->dropConstrainedForeignId('recommendation_reviewed_by');
            $table->dropIndex(['recommendation_status']);
            $table->dropColumn([
                'recommendation_status',
                'recommended_technician_ids',
                'recommended_task_date',
                'recommended_at',
                'recommendation_reviewed_at',
                'recommendation_reject_reason',
            ]);
        });
    }
};
