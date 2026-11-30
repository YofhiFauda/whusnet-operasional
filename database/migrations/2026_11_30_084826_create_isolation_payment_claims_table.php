<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Klaim bayar NOC untuk pelanggan isolir
     * (docs/superpowers/specs/2026-11-30-klaim-bayar-noc-isolir-design.md).
     *
     * SENGAJA tabel sendiri, BUKAN status `pending` di `payments`: hampir
     * semua laporan/kwitansi/saldo membaca `payments` dengan asumsi "baris =
     * uang sah" (status `pending` dulu sengaja dihapus karena itu). Klaim baru
     * jadi baris `payments` VALID saat admin approve, lewat
     * `PaymentService::record()` — jalur yang sudah ada.
     */
    public function up(): void
    {
        Schema::create('isolation_payment_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('isolation_case_id')->constrained('isolation_cases')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained('customer_services')->restrictOnDelete();
            // Denormalisasi untuk HasPopScope (sama seperti isolation_cases).
            $table->foreignId('pop_id')->constrained('pops');
            $table->decimal('amount', 15, 2);
            $table->string('payment_method');
            $table->foreignId('bank_account_id')->nullable()->constrained('bank_accounts')->nullOnDelete();
            $table->string('sender_name')->nullable();
            $table->timestamp('received_at');
            $table->string('proof_path')->nullable();
            $table->text('notes')->nullable();
            // Snapshot invoice piutang kasus saat klaim dibuat — approve HANYA
            // melunasi invoice ini (tagihan yang jatuh tempo belakangan masuk
            // kasus baru lewat sinkronisasi biasa).
            $table->json('invoice_ids');
            $table->string('status');
            $table->foreignId('claimed_by')->constrained('users');
            $table->timestamp('claimed_at');
            $table->foreignId('verified_by')->nullable()->constrained('users');
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->json('payment_ids')->nullable();
            $table->timestamps();

            // Maks satu klaim MENUNGGU per kasus — pola `active_slot` di
            // isolation_cases (MySQL tanpa partial unique index): 1 selama
            // menunggu verifikasi, NULL selain itu.
            $table->unsignedTinyInteger('pending_slot')->nullable();
            $table->unique(['isolation_case_id', 'pending_slot'], 'isolation_payment_claims_case_pending_unique');

            $table->index(['pop_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('isolation_payment_claims');
    }
};
