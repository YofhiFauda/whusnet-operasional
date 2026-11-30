<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dua kategori untuk Dashboard Laporan CS (template Report-CS 2026.xlsx):
 * - `customers.cancel_category` (RegistrationCancelCategory) — diisi CS
 *   belakangan untuk registrasi yang Cancelled.
 * - `package_change_requests.category` (PackageChangeCategory) — alasan
 *   upgrade/downgrade, wajib di form request & ganti paket langsung.
 *
 * Nullable: baris lama tidak punya kategori ("Tanpa Kategori" di laporan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('cancel_category', 50)->nullable()->after('rejected_at');
        });

        Schema::table('package_change_requests', function (Blueprint $table) {
            $table->string('category', 50)->nullable()->after('to_monthly_price');
        });
    }

    public function down(): void
    {
        Schema::table('package_change_requests', function (Blueprint $table) {
            $table->dropColumn('category');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('cancel_category');
        });
    }
};
