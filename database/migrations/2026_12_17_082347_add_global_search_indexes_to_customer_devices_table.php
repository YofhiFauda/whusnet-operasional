<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Global Search (ADHOC-395) mencari perangkat lewat prefix `LIKE 'x%'` di tiga
 * kolom ini. Tanpa index, prefix pun tetap full scan `customer_devices` — dan
 * Global Search dipicu per ketikan, bukan per submit, jadi full scan di sini
 * ikut membebani seluruh aplikasi. Rancangan: docs/plan/rancangan-global-search.md §2.
 *
 * Hanya menambah index: tidak mengubah data, aman dijalankan di prod.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_devices', function (Blueprint $table) {
            $table->index('pppoe_username', 'customer_devices_pppoe_username_idx');
            $table->index('serial_number', 'customer_devices_serial_number_idx');
            $table->index('mac_address', 'customer_devices_mac_address_idx');
        });
    }

    public function down(): void
    {
        Schema::table('customer_devices', function (Blueprint $table) {
            $table->dropIndex('customer_devices_pppoe_username_idx');
            $table->dropIndex('customer_devices_serial_number_idx');
            $table->dropIndex('customer_devices_mac_address_idx');
        });
    }
};
