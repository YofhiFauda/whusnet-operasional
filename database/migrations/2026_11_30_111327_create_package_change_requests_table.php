<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Request Upgrade/Downgrade paket (CS ajukan → NOC eksekusi).
     *
     * SENGAJA tabel sendiri, bukan kolom "paket pending" di
     * `customer_services`: paket pelanggan BARU berubah saat NOC eksekusi,
     * lewat `CustomerPackageService::change()` — satu-satunya jalur yang
     * menghitung prorata & menerbitkan tagihan. Request cuma antrean +
     * jejak siapa mengajukan/mengeksekusi/menolak.
     */
    public function up(): void
    {
        Schema::create('package_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_service_id')->constrained('customer_services')->restrictOnDelete();
            // Denormalisasi untuk HasPopScope (pola isolation_payment_claims).
            $table->foreignId('pop_id')->constrained('pops');
            // Snapshot saat diajukan — paket/harga bisa berubah sebelum NOC eksekusi.
            $table->foreignId('from_package_id')->nullable()->constrained('internet_packages')->nullOnDelete();
            $table->foreignId('to_package_id')->constrained('internet_packages')->restrictOnDelete();
            $table->decimal('from_monthly_price', 15, 2);
            $table->decimal('to_monthly_price', 15, 2);
            $table->string('status');
            $table->text('notes')->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->timestamp('requested_at');
            // Pengeksekusi / penolak / pembatal — satu kolom, status yang membedakan.
            $table->foreignId('handled_by')->nullable()->constrained('users');
            $table->timestamp('handled_at')->nullable();
            $table->text('handling_note')->nullable();
            $table->foreignId('customer_package_change_id')->nullable()->constrained('customer_package_changes')->nullOnDelete();
            $table->timestamps();

            // Maks satu request MENUNGGU per pelanggan — pola `pending_slot`
            // isolation_payment_claims (tanpa partial unique index di MySQL).
            $table->unsignedTinyInteger('pending_slot')->nullable();
            $table->unique(['customer_id', 'pending_slot'], 'package_change_requests_customer_pending_unique');

            $table->index(['pop_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_change_requests');
    }
};
