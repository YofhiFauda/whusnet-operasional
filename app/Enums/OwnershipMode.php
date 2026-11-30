<?php

namespace App\Enums;

/**
 * Axis KETIGA yang independen dari `TrackingType`/`EquipmentClass` — nentuin
 * boleh/gak boleh sebuah unit serial transisi ke status `SerialStatus::INSTALLED`.
 * OTDR/laptop/Optical Power Meter itu SERIALIZED + AKTIF sama kayak ONT/router,
 * tapi TIDAK PERNAH terpasang ke pelanggan — cuma looping ISSUED⇄RETURNED.
 * Tanpa pembeda ini, gampang ke-tag salah ("OTDR terpasang di pelanggan X").
 *
 * Guard transisi wajib ditegakkan di Service/Observer, bukan cuma konvensi —
 * lihat `warehouse_inventory_asset_traceability_analysis_advanced.md` §16.2.
 */
enum OwnershipMode: string
{
    /**
     * Boleh transisi ke INSTALLED — custody-nya berpindah permanen ke
     * pelanggan (dicatat lewat `customer_technical_details`, bukan disalin
     * ke tabel baru). Modem, ONT, router pelanggan.
     */
    case INSTALLABLE = 'installable';

    /*
     * `company_asset` ("Aset Perusahaan (Alat Kerja)") DIHAPUS 2026-11-24
     * (ADHOC-321, keputusan user): alat kerja sudah punya Master Alat Kerja
     * (`work_tools`), dan semua barang yang memakainya ternyata perangkat
     * infrastruktur salah tempat sehingga tak bisa dipasang. Data lama
     * dikonversi migrasi `convert_company_asset_items_to_infrastructure_asset`.
     * Jangan dihidupkan lagi tanpa keputusan baru.
     */

    /**
     * Boleh transisi ke DEPLOYED (bukan INSTALLED) — aset netap di infrastruktur
     * jaringan (ODC, ODP, splitter, dll). Custody-nya berpindah ke titik
     * infrastruktur, BUKAN ke pelanggan, jadi tidak boleh masuk
     * `customer_technical_details`. Kalau dicampur dengan INSTALLABLE, aset
     * ODC bakal tercatat seolah milik pelanggan tertentu.
     */
    case INFRASTRUCTURE_ASSET = 'infrastructure_asset';

    /**
     * Barang QUANTITY/ROLL yang di lapangan dipakai di DUA tempat (patch
     * cord, pigtail, isolasi — keputusan user 2026-11-24). Tujuan akhirnya
     * sudah tercatat per transaksi (pemakaian pelanggan vs DEPLOY ke titik +
     * `infrastructure_balances`), jadi mode eksklusif cuma memaksa admin
     * memecah SKU dan teknisi bingung barangnya "hilang" dari salah satu
     * laporan. TIDAK berlaku untuk SERIALIZED: satu SN satu tempat, dan
     * aturan pelanggan (SN INSTALLED) vs infrastruktur (SN DEPLOYED) beda
     * guard — `ItemController::validateItem()` menolaknya.
     */
    case DUAL_USE = 'dual_use';

    case NOT_APPLICABLE = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::INSTALLABLE => 'Dipasang ke Pelanggan',
            self::INFRASTRUCTURE_ASSET => 'Aset Infrastruktur (Terpasang Netap)',
            self::DUAL_USE => 'Pelanggan & Infrastruktur',
            self::NOT_APPLICABLE => 'Tidak berlaku',
        };
    }

    /**
     * Satu-satunya jawaban "boleh dipasang/di-deploy ke titik jaringan?"
     * untuk barang QUANTITY/ROLL. SN tetap cek `INFRASTRUCTURE_ASSET` persis.
     */
    public function deploysToInfrastructure(): bool
    {
        return $this === self::INFRASTRUCTURE_ASSET || $this === self::DUAL_USE;
    }

    /**
     * Nilai yang tersimpan dan boleh di-deploy ke infrastruktur (untuk query).
     *
     * @return list<string>
     */
    public static function infrastructureDeployableValues(): array
    {
        return [self::INFRASTRUCTURE_ASSET->value, self::DUAL_USE->value];
    }
}
