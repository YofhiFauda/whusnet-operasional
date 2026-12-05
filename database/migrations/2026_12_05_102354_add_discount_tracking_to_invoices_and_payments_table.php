<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADHOC-351 — diskon tagihan bulanan diberikan saat pembayaran
 * (docs/plan/billing/rancangan-diskon-tagihan.md §4.1). Semua kolom
 * nullable, non-destruktif.
 *
 * `invoices.discount_reason`/`discount_updated_by` — alasan & pemberi
 * diskon khusus terakhir (riwayat nilai lama→baru sudah gratis dari
 * `RecordsAuditLogs` di model Invoice; dua kolom ini cuma snapshot
 * kondisi sekarang untuk tampilan Detail Tagihan).
 *
 * `payments.discount_given` — diskon yang diberikan BERSAMA pembayaran
 * ini (nilai baru `invoice.discount`); null = pembayaran ini tidak
 * mengubah diskon. Dipakai kwitansi & riwayat pembayaran tanpa harus
 * membaca audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('discount_reason', 255)->nullable()->after('discount');
            $table->foreignId('discount_updated_by')->nullable()->after('discount_reason')->constrained('users')->nullOnDelete();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('discount_given', 15, 2)->nullable()->after('overpay_amount');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('discount_given');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discount_updated_by');
            $table->dropColumn('discount_reason');
        });
    }
};
