<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rencana kerja FOP → laporan teknisi (ADHOC-330). Dulu FOP cuma bisa
 * menyebut DI MANA (scope titik/kabel); APA yang dikerjakan putus di teks
 * bebas `issue`, jadi laporan teknisi harus menawarkan semua tindakan dari
 * nol. Satu kolom saja: terisi = "Satu tindakan", kosong = "Belum pasti".
 * (Opsi paket/template dibuang 2026-11-26 — keputusan user: menyusun
 * Master Paket dulu terlalu ribet untuk FOP.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fop_tasks', function (Blueprint $table) {
            $table->string('infra_plan_action_type', 20)->nullable()->after('scope_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('fop_tasks', function (Blueprint $table) {
            $table->dropColumn('infra_plan_action_type');
        });
    }
};
