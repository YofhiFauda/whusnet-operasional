<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Masa Kontrak cuma berlaku untuk Jenis Kontrak Sewa. Pelanggan Beli Putus
 * (modem milik pelanggan) gak punya masa kontrak, jadi disimpan NULL —
 * keputusan user 2026-12-15. Dulu kolom NOT NULL default 12, sehingga
 * pelanggan Beli selalu tampak "kontrak 12 bulan" padahal tidak ada.
 *
 * Default 12 dipertahankan untuk jalur yang tidak mengirim kolom ini sama
 * sekali (import, tinker) supaya perilaku lama di sana tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->integer('contract_period_months')->nullable()->default(12)->change();
        });
    }

    public function down(): void
    {
        // NOT NULL gak bisa dipasang selama masih ada baris NULL. Nilai 12
        // cuma pengisi supaya rollback jalan — informasi "Beli = tanpa
        // kontrak" memang hilang kalau skema dibalikkan.
        DB::table('customers')->whereNull('contract_period_months')->update(['contract_period_months' => 12]);

        Schema::table('customers', function (Blueprint $table) {
            $table->integer('contract_period_months')->nullable(false)->default(12)->change();
        });
    }
};
