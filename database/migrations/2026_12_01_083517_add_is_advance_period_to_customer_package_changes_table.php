<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda baris jejak ganti paket untuk tagihan BULAN DEPAN yang sudah terbit
 * (ADHOC-346, docs/plan/billing/upgrade-downgrade/revisi-skema-upgrade-downgrade.md
 * bagian "Tagihan Bulan Depan yang Sudah Terbit").
 *
 * Satu aksi ganti paket kini bisa menulis beberapa baris (bulan berjalan +
 * tiap bulan depan yang sudah dibayar di muka). Dashboard Upgrade/Downgrade
 * dan Laporan CS menghitung baris tabel ini sebagai "satu ganti paket" — tanpa
 * penanda ini satu upgrade terhitung berkali-kali. Tidak bisa diturunkan dari
 * kolom lain secara portabel (sqlite/mysql): `effective_date` vs
 * `billing_period` beda tipe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_package_changes', function (Blueprint $table) {
            $table->boolean('is_advance_period')->default(false)->after('billing_period');
        });
    }

    public function down(): void
    {
        Schema::table('customer_package_changes', function (Blueprint $table) {
            $table->dropColumn('is_advance_period');
        });
    }
};
