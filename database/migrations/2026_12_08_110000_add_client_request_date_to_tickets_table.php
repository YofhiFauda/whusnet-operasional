<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tanggal yang diminta pelanggan (janji kunjungan). Terpisah dari
     * `sla_deadline_at` yang mengukur kecepatan respons Helpdesk/NOC.
     */
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->date('client_request_date')->nullable()->after('sla_deadline_at');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('client_request_date');
        });
    }
};
