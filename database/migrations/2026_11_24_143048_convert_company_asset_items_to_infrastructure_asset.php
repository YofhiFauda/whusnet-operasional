<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mode kepemilikan "Aset Perusahaan" (`company_asset`) DIHAPUS dari Master
 * Barang (keputusan user 2026-11-24, ADHOC-321). Alat kerja (OTDR, tangga,
 * splicer) sudah punya Master Alat Kerja sendiri (`work_tools`, checklist),
 * dan SEMUA barang yang memakai mode ini ternyata perangkat jaringan yang
 * terpasang di infrastruktur (Switch, SFP, Router Mikrotik gateway, radio
 * backbone) — dua kali jadi sumber bug yang sama (OLT 2026-10-13, Switch/SFP
 * 2026-11-24): barang tak bisa dipasang lewat Laporan Infrastruktur.
 *
 * Hanya label mode di master barang yang diubah. SN, riwayat mutasi, dan
 * `infrastructure_location_kind` TIDAK disentuh (kosong = Node/perangkat,
 * admin bisa mengatur posisi per barang di Master Barang).
 *
 * Tanpa `down()` yang membalik: setelah ini enum tidak punya case
 * `company_asset` lagi, dan barang mana yang dulu bermode itu tidak bisa
 * dibedakan dari aset infrastruktur asli.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('items')
            ->where('ownership_mode', 'company_asset')
            ->update(['ownership_mode' => 'infrastructure_asset', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Sengaja kosong — lihat docblock.
    }
};
