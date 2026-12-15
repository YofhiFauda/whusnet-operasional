<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Barang Masuk, Transfer & Serah Teknisi kini boleh diberi Tanggal Transaksi
 * lampau (input susulan). `created_at` ledger dipakai Riwayat & Laporan Stok
 * per Tanggal sebagai tanggal kejadian, jadi kolom itu yang ikut dimundurkan —
 * akibatnya `created_at` tidak lagi menjamin "kapan baris ini benar-benar
 * diketik". `recorded_at` menyimpan waktu input asli untuk audit, selalu diisi
 * `InventoryTransactionObserver::creating()`.
 *
 * Backfill = `created_at`: sebelum fitur ini tak ada satu pun baris yang
 * dimundurkan, jadi keduanya identik untuk data lama. Update massal di
 * migration ini sengaja lewat query builder (guard append-only di observer
 * hanya untuk jalur Service; ini koreksi skema satu kali, bukan edit transaksi).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->timestamp('recorded_at')->nullable()->after('created_by');
        });

        DB::table('inventory_transactions')->whereNull('recorded_at')->update(['recorded_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropColumn('recorded_at');
        });
    }
};
