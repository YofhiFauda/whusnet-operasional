<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penaut ganti paket → Tagihan OTH "Upgrade Paket" (ADHOC-333 lanjutan,
 * docs/plan/billing/upgrade-downgrade/revisi-skema-upgrade-downgrade.md).
 *
 * Kalau tagihan periode berjalan sudah LUNAS, upgrade tidak lagi menulis
 * ulang tagihan ACT/TAG itu — selisihnya terbit sebagai tagihan OTH sendiri.
 * Kolom ini satu-satunya cara mengenali OTH mana yang lahir dari ganti paket
 * (dipakai guard "ganti paket diblok selama OTH ganti paket belum lunas"),
 * supaya tidak perlu mencocokkan teks `manual_subtype_name`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_package_changes', function (Blueprint $table) {
            $table->foreignId('surcharge_invoice_id')
                ->nullable()
                ->after('resulting_invoice_id')
                ->constrained('invoices')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_package_changes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('surcharge_invoice_id');
        });
    }
};
