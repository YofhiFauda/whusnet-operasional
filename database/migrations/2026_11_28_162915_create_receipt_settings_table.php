<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengaturan Kwitansi editable (ADHOC-335, docs/plan/billing/rancangan-kwitansi-editable.md).
     *
     * GLOBAL (keputusan user: satu template untuk semua cabang) dan
     * INSERT-ONLY seperti `cable_overage_rates`: yang berlaku = baris
     * terbaru, baris lama tak pernah diubah. Tabel ini sekaligus riwayat
     * siapa mengubah kop/teks/ukuran kertas dan kapan — tanpa audit kedua.
     *
     * Seluruh tata letak ada di satu kolom JSON `layout` (bukan kolom per
     * elemen): menambah elemen baru cukup lewat default di
     * `ReceiptLayoutService::defaults()`, tanpa migrasi. Isi yang tidak
     * lengkap/rusak selalu dilengkapi dari default saat dibaca, jadi
     * kwitansi tidak pernah tercetak kosong.
     *
     * Tabel kosong = tampilan bawaan (sama persis dengan template lama).
     */
    public function up(): void
    {
        Schema::create('receipt_settings', function (Blueprint $table) {
            $table->id();
            $table->json('layout');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_settings');
    }
};
