<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Snapshot tutup buku Laporan Bulanan Admin dipisah per segmen Home/Bisnis
     * (docs/plan/rancangan-laporan-segmen-bisnis.md).
     *
     * Baris lama (sebelum pemisahan) dibiarkan dengan `segment` NULL = angka
     * GABUNGAN Home+Bisnis. Tidak dihapus (jejak angka resmi yang pernah
     * dibekukan), tapi juga TIDAK dibaca halaman mana pun lagi — halaman Home
     * maupun Bisnis hanya membaca snapshot segmennya sendiri. Periode lama
     * tanpa snapshot segmen tampil live sampai `billing:close-period
     * --period=YYYY-MM` dijalankan untuknya.
     */
    public function up(): void
    {
        Schema::table('period_closings', function (Blueprint $table) {
            $table->string('segment', 10)->nullable()->after('pop_id');
        });

        Schema::table('period_closings', function (Blueprint $table) {
            $table->dropUnique('period_closings_period_pop_unique');
            $table->unique(['period', 'pop_id', 'segment'], 'period_closings_period_pop_segment_unique');
        });
    }

    public function down(): void
    {
        Schema::table('period_closings', function (Blueprint $table) {
            $table->dropUnique('period_closings_period_pop_segment_unique');
        });

        Schema::table('period_closings', function (Blueprint $table) {
            $table->dropColumn('segment');
            $table->unique(['period', 'pop_id'], 'period_closings_period_pop_unique');
        });
    }
};
