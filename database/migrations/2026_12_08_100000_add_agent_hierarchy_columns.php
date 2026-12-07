<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hirarki Agent Penagih di bawah Kolektor (rancangan-agent-penagih.md §5).
 *
 * Semua kolom nullable — data lama tetap sah tanpa backfill: kolektor tanpa
 * agent, pelanggan tanpa agent, setoran lama = setoran ke admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Kolektor induk seorang agent. restrictOnDelete: kolektor yang masih
        // punya anak tak boleh lenyap — ke mana agent harus setor kalau iya?
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('parent_collector_id')->nullable()->after('role_id')
                ->constrained('users')->restrictOnDelete();
        });

        // Satu orang, satu identitas: master referral BD ditautkan ke akun
        // penagihnya. Unique — dua akun berbagi satu master referral membuat
        // riwayat referral tak bisa ditelusuri ke satu orang.
        Schema::table('agents', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->after('id')
                ->constrained('users')->nullOnDelete();
        });

        // SENGAJA bukan `agent_id`: kolom itu sudah dipakai referral BD
        // (siapa yang mereferensikan). Penagih adalah fakta yang berbeda dan
        // bisa berbeda orang — menyatukannya menimpa salah satunya diam-diam.
        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('collecting_agent_id')->nullable()->after('collector_id')
                ->constrained('users')->nullOnDelete();
        });

        // recipient_id NULL = setoran ke ADMIN (semua baris lama). Terisi =
        // setoran agent ke kolektor induknya. forwarded_deposit_id = setoran
        // kolektor→admin yang membawa uang setoran agent ini ke atas;
        // restrictOnDelete supaya jejak penerusan uang tak bisa putus.
        Schema::table('collector_deposits', function (Blueprint $table) {
            $table->foreignId('recipient_id')->nullable()->after('collector_id')
                ->constrained('users')->nullOnDelete();
            $table->foreignId('forwarded_deposit_id')->nullable()->after('recipient_id')
                ->constrained('collector_deposits')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('collector_deposits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('forwarded_deposit_id');
            $table->dropConstrainedForeignId('recipient_id');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('collecting_agent_id');
        });
        Schema::table('agents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_collector_id');
        });
    }
};
