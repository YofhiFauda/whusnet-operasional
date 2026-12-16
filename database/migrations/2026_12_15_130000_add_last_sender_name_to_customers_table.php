<?php

use App\Observers\PaymentObserver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ingatan "Nama Pengirim terakhir" per pelanggan (permintaan user 2026-12-15):
 * form bayar Transfer/Kolektor berikutnya terisi otomatis, tetap bisa diedit.
 * Diisi `PaymentObserver`; backfill sekali dari pembayaran valid terbaru
 * supaya fitur langsung terasa tanpa menunggu pembayaran baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('last_sender_name', 150)->nullable()->after('primary_phone');
        });

        PaymentObserver::backfillLastSenderNames();
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('last_sender_name');
        });
    }
};
