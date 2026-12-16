<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanda "sudah lihat tab Setoran" per penonton × penyetor (permintaan user
 * 2026-12-16): badge angka setoran baru di tab Setoran detail Kolektor /
 * Agent / Teknisi + daftar petugas, hilang begitu tab itu dibuka.
 *
 * Sengaja PER ORANG, bukan kolom di `collector_deposits`: admin A yang membuka
 * tab tidak boleh menghapus badge milik admin B — B belum melihat setorannya.
 * Satu baris per pasangan (bukan per setoran) karena yang dicatat cuma
 * "kapan terakhir lihat"; setoran baru = `submitted_at` > `seen_at`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collector_deposit_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('viewer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('depositor_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('seen_at');
            $table->timestamps();

            $table->unique(['viewer_id', 'depositor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collector_deposit_views');
    }
};
