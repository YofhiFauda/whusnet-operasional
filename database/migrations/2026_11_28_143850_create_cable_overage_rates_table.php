<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengaturan Over Kabel (ADHOC-334, docs/plan/billing/rancangan-over-kabel-aktivasi.md).
     *
     * SATU BARIS PER PERUBAHAN, bukan satu baris yang di-update: yang berlaku
     * adalah baris terbaru (`CableOverageRate::current()`). Baris lama tidak
     * pernah diubah, jadi tabel ini sekaligus riwayat siapa mengubah jatah /
     * tarif, kapan, dan dari berapa ke berapa — tanpa mekanisme audit kedua.
     *
     * Tagihan yang sudah terbit TIDAK menunjuk ke tabel ini; dasar hitungannya
     * disalin ke deskripsi baris tagihan saat verifikasi. Jadi tarif yang naik
     * kemudian tidak pernah mengubah tagihan lama.
     */
    public function up(): void
    {
        Schema::create('cable_overage_rates', function (Blueprint $table) {
            $table->id();
            $table->decimal('free_meters', 10, 2);
            $table->decimal('price_per_meter', 12, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cable_overage_rates');
    }
};
