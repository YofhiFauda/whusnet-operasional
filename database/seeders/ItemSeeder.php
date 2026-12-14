<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\NetworkNodeType;
use Illuminate\Database\Seeder;

/**
 * Isi awal master barang — katalog barang RIIL yang dipakai ISP lokal
 * sehari-hari (modem/ONT, radio wireless, kabel, splitter/ODP, patch cord,
 * aksesoris pasang), bukan daftar generik. Diperbaiki 2026-09-02 — versi
 * lama cuma 11 barang generik tanpa `tracking_type`/`ownership_mode` sama
 * sekali, jadi gak ada satupun barang aktif (modem dst) yang beneran bisa
 * masuk dropdown SN Laporan Pemasangan dari hasil seed default.
 *
 * Kategori 7 bawaan (`code`-nya kontrak, ditanam migrasi — lihat
 * `create_item_categories_table`) TIDAK ditambah/diubah di sini. 6 kategori
 * TAMBAHAN non-system (`modem_ont`, `olt_module`, `switch_jaringan`,
 * `sfp_transceiver`, `router_gateway`, `access_point`) datang dari
 * `ItemCategorySeeder`, dipanggil sebelum seeder ini di `DatabaseSeeder`.
 * Klasifikasi per barang:
 * - `tracking_type`: SERIALIZED buat barang aktif per-unit (modem/ONT/radio/
 *   router) dan barang drum/roll (BATCH, kabel feeder) — QUANTITY buat
 *   sisanya.
 * - `ownership_mode`: INFRASTRUCTURE_ASSET (splitter/ODP/feeder) = dipasang
 *   netap ke titik jaringan, berlaku juga buat QUANTITY/ROLL. INSTALLABLE = dipasang
 *   ke pelanggan (boleh transisi ke `SerialStatus::INSTALLED`). (COMPANY_ASSET
 *   dihapus ADHOC-321 — alat kerja ada di Master Alat Kerja.)
 * - `equipment_class_override`: null di semua barang KECUALI antena grid —
 *   kategori `antena_radio` defaultnya AKTIF (dua radio wireless di bawah
 *   memang aktif), tapi antena grid piringan itu sendiri PASIF (gak ada
 *   elektronik, gak pernah dapet SN riil dari pabrik) — override eksplisit,
 *   contoh nyata kenapa mekanisme override ini ada (§3.1 rancangan-ui.md).
 *
 * Idempotent (updateOrCreate by code) — aman dijalankan ulang. `tracking_type`
 * cuma diterapkan/diganti buat barang yang BELUM py pergerakan ledger — barang
 * yang udah py `inventory_transactions` dikunci di level `ItemController`
 * (form Master Barang), tapi seeder ini nulis LANGSUNG ke model (bypass
 * controller) jadi tetap re-writeable tiap run. Itu memang perilaku yang
 * diinginkan buat seed data awal (bukan re-run di data produksi berjalan).
 */
class ItemSeeder extends Seeder
{
    public function run(): void
    {
        // Rename kode lama → baru, SEBELUM updateOrCreate di bawah (2026-09-22).
        // `updateOrCreate` cocok berdasar `code`, jadi sekadar mengganti string
        // code di array $items akan bikin baris LAMA jadi yatim (masih ada di
        // DB dengan code usang, gak pernah ketimpa) dan baris BARU dibuat
        // terpisah — kalau itemnya sudah pernah dipakai transaksi, ID lama
        // tetap benar (FK `item_id`, bukan `code`), tapi kode di ledger jadi
        // tidak sinkron. No-op kalau kode lama sudah gak ada (instalasi baru)
        // atau sudah pernah di-rename (idempotent).
        //   MODEM-LEGACY → MODEM-PELANGGAN-LAMA (ADHOC-86 istilah "legacy"
        //   diganti "pelanggan lama" biar konsisten sama istilah di UI/dokumen).
        Item::where('code', 'MODEM-LEGACY')->update(['code' => 'MODEM-PELANGGAN-LAMA']);

        // Kategori bawaan ditanam migrasi (bukan seeder) karena code-nya jadi
        // kontrak; di sini tinggal dirujuk.
        $categoryIds = ItemCategory::pluck('id', 'code');

        $items = [
            // ── Splitter / ODP — serialized per unit, SN digenerate sistem
            //    (`auto_generate_serial`): dipasang fisik ke jaringan, tiap
            //    unit perlu identitas sendiri untuk dilacak. Ditandai aset
            //    infrastruktur — dipasang ke titik jaringan (deploySerial()),
            //    bukan ke pelanggan.
            ['code' => 'SPL-1X2', 'name' => 'Splitter 1:2', 'category' => 'splitter_odp', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'auto_generate_serial' => true, 'ownership_mode' => 'infrastructure_asset'],
            ['code' => 'SPL-1X4', 'name' => 'Splitter 1:4', 'category' => 'splitter_odp', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'auto_generate_serial' => true, 'ownership_mode' => 'infrastructure_asset'],
            ['code' => 'SPL-1X8', 'name' => 'Splitter 1:8', 'category' => 'splitter_odp', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'auto_generate_serial' => true, 'ownership_mode' => 'infrastructure_asset'],
            ['code' => 'SPL-1X16', 'name' => 'Splitter 1:16', 'category' => 'splitter_odp', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'auto_generate_serial' => true, 'ownership_mode' => 'infrastructure_asset'],
            ['code' => 'SPL-1X32', 'name' => 'Splitter 1:32', 'category' => 'splitter_odp', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'auto_generate_serial' => true, 'ownership_mode' => 'infrastructure_asset'],
            ['code' => 'ODP-8', 'name' => 'ODP 8 Port', 'category' => 'splitter_odp', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'auto_generate_serial' => true, 'ownership_mode' => 'infrastructure_asset'],
            ['code' => 'ODP-16', 'name' => 'ODP 16 Port', 'category' => 'splitter_odp', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'auto_generate_serial' => true, 'ownership_mode' => 'infrastructure_asset'],
            ['code' => 'ODC-24', 'name' => 'ODC 24 Port', 'category' => 'splitter_odp', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'auto_generate_serial' => true, 'ownership_mode' => 'infrastructure_asset'],

            // ── Kabel Dropcore/Feeder — ROLL: dilacak per drum, sisa meter
            //    berkurang sebagian-sebagian (`inventory_rolls`), bukan
            //    QUANTITY polos maupun SERIALIZED atomik.
            //    Feeder (DC-12C) = aset infrastruktur murni (ditarik netap
            //    antar titik jaringan, jalur deployRoll()), gak pernah ke
            //    rumah pelanggan.
            //    DC-1C/DC-2C = `dual_use` (ADHOC-326, dikoreksi 2026-11-25):
            //    dropcore dipotong ke rumah pelanggan di PSB/MTN
            //    (consumeFromRoll()) TAPI juga dipakai di ruas kabel
            //    infrastruktur (consumeInfrastructureRoll() via
            //    `cable_install`). Dulu dikasih INSTALLABLE dengan asumsi
            //    consumeFromRoll()/picker roll pelanggan nolak non-INSTALLABLE
            //    — ternyata keduanya cuma nolak persis INFRASTRUCTURE_ASSET
            //    (lihat InventoryService::consumeFromRoll() §473,
            //    CustomerInstallationController/TaskMaintenanceController
            //    eligibleRollsForTeam() §347/§208), jadi DUAL_USE lolos di
            //    kedua jalur tanpa mengubah guard manapun. Dengan INSTALLABLE,
            //    roll dropcore yang dipegang tim tak pernah muncul di dropdown
            //    "Roll kabel" laporan infra — cuma 1 roll (DC-12C) yang
            //    kelihatan walau tim bawa banyak drum dropcore.
            ['code' => 'DC-1C', 'name' => 'Kabel Dropcore 1 Core', 'category' => 'kabel_dropcore', 'unit' => 'meter', 'tracking_type' => 'roll', 'ownership_mode' => 'dual_use'],
            ['code' => 'DC-2C', 'name' => 'Kabel Dropcore 2 Core', 'category' => 'kabel_dropcore', 'unit' => 'meter', 'tracking_type' => 'roll', 'ownership_mode' => 'dual_use'],
            ['code' => 'DC-12C', 'name' => 'Kabel Dropcore 12 Core', 'category' => 'kabel_dropcore', 'unit' => 'meter', 'tracking_type' => 'roll', 'ownership_mode' => 'infrastructure_asset'],

            // ── Patch Cord — passive, quantity. `dual_use` (Pelanggan &
            //    Infrastruktur, keputusan user 2026-11-24 ADHOC-321): patch
            //    cord/pigtail dipakai di rumah pelanggan DAN di ODP/OLT —
            //    mode eksklusif bikin barang hilang dari salah satu laporan.
            ['code' => 'PC-SCUPC-1M', 'name' => 'Patch Cord SC/UPC 1 Meter', 'category' => 'patch_cord', 'unit' => 'pcs', 'ownership_mode' => 'dual_use'],
            ['code' => 'PC-SCUPC-3M', 'name' => 'Patch Cord SC/UPC 3 Meter', 'category' => 'patch_cord', 'unit' => 'pcs', 'ownership_mode' => 'dual_use'],
            ['code' => 'PC-SCAPC-1M', 'name' => 'Patch Cord SC/APC 1 Meter', 'category' => 'patch_cord', 'unit' => 'pcs', 'ownership_mode' => 'dual_use'],
            ['code' => 'PIGTAIL-SC', 'name' => 'Pigtail SC/UPC', 'category' => 'patch_cord', 'unit' => 'pcs', 'ownership_mode' => 'dual_use'],

            // ── Modem/ONT Pelanggan — kategori TAMBAHAN (`ItemCategorySeeder`,
            //    dipanggil sebelum seeder ini di DatabaseSeeder), dipisah dari
            //    Media Converter generik biar laporan bisa bedain "berapa ONT
            //    terpasang" vs "berapa media converter dipakai".
            ['code' => 'ONT-ZTE-F609', 'name' => 'Modem ONT ZTE F609', 'category' => 'modem_ont', 'unit' => 'pcs', 'tracking_type' => 'serialized'],
            ['code' => 'ONT-ZTE-F660', 'name' => 'Modem ONT ZTE F660', 'category' => 'modem_ont', 'unit' => 'pcs', 'tracking_type' => 'serialized'],
            ['code' => 'ONT-HUAWEI-8245H', 'name' => 'Modem ONT Huawei HG8245H', 'category' => 'modem_ont', 'unit' => 'pcs', 'tracking_type' => 'serialized'],
            ['code' => 'ONT-FIBERHOME-5506', 'name' => 'Modem ONT Fiberhome AN5506', 'category' => 'modem_ont', 'unit' => 'pcs', 'tracking_type' => 'serialized'],
            // Placeholder untuk modem pelanggan lama hasil pengambilan alat
            // (DEAC, ADHOC-86): data lama pelanggan cuma punya SN, tanpa nama
            // barang, sedangkan `inventory_serials.item_id` wajib. Staf Gudang
            // mengoreksi ke model sebenarnya saat "Terima Retur".
            ['code' => 'MODEM-PELANGGAN-LAMA', 'name' => 'Modem Pelanggan Lama (Belum Teridentifikasi)', 'category' => 'modem_ont', 'unit' => 'pcs', 'tracking_type' => 'serialized'],

            // ── Media Converter — kategori BAWAAN, dipersempit ke media
            //    converter murni (kotak fiber-ke-ethernet tanpa WiFi/router).
            ['code' => 'MC-100', 'name' => 'Media Converter Fiber to UTP 100 Mbps', 'category' => 'media_converter', 'unit' => 'pcs', 'tracking_type' => 'serialized'],
            ['code' => 'MC-1000', 'name' => 'Media Converter Fiber to UTP Gigabit', 'category' => 'media_converter', 'unit' => 'pcs', 'tracking_type' => 'serialized'],

            // ── OLT / OLT Module — kategori TAMBAHAN. Hulu FTTH di Gudang
            //    Pusat/Region, TIDAK PERNAH dipasang ke pelanggan, tetapi netap di POP → infrastructure_asset.
            ['code' => 'OLT-ZTE-C320', 'name' => 'OLT ZTE C320 Chassis', 'category' => 'olt_module', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'ownership_mode' => 'infrastructure_asset'],
            ['code' => 'OLT-MODULE-GPON-8P', 'name' => 'OLT Module GPON 8 Port', 'category' => 'olt_module', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'ownership_mode' => 'infrastructure_asset'],

            // ── Switch Jaringan & SFP/SFP+ — kategori TAMBAHAN. Dipasang
            //    NETAP di infrastruktur → infrastructure_asset + posisi
            //    eksplisit. Dulu `company_asset` TANPA posisi → deploy ditolak
            //    dan SN tidak muncul di Laporan Infrastruktur (bug ditemukan
            //    user 2026-11-24, ADHOC-321; mode itu kemudian dihapus).
            ['code' => 'SW-TPLINK-24P', 'name' => 'Switch TP-Link 24 Port Gigabit', 'category' => 'switch_jaringan', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'ownership_mode' => 'infrastructure_asset', 'infrastructure_location_kind' => 'node'],
            ['code' => 'SW-CISCO-8P', 'name' => 'Switch Cisco Managed 8 Port', 'category' => 'switch_jaringan', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'ownership_mode' => 'infrastructure_asset', 'infrastructure_location_kind' => 'node'],
            ['code' => 'SFP-1G-SM', 'name' => 'SFP Transceiver 1G Single Mode', 'category' => 'sfp_transceiver', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'ownership_mode' => 'infrastructure_asset', 'infrastructure_location_kind' => 'port'],
            ['code' => 'SFP-10G-SM', 'name' => 'SFP+ Transceiver 10G Single Mode', 'category' => 'sfp_transceiver', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'ownership_mode' => 'infrastructure_asset', 'infrastructure_location_kind' => 'port'],

            // ── Router/Gateway — kategori TAMBAHAN. Router Mikrotik infra
            //    (gateway/PPPoE server) — terpasang netap di Region, TIDAK PERNAH
            //    ke pelanggan. Posisi fleksibel (keputusan user ADHOC-321):
            //    dibiarkan bawaan, admin mengatur di Master Barang.
            ['code' => 'RTR-MIKROTIK-750', 'name' => 'Router Mikrotik RB750Gr3 (Gateway PPPoE)', 'category' => 'router_gateway', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'ownership_mode' => 'infrastructure_asset'],

            // ── Access Point WiFi — kategori TAMBAHAN. AP murni (beda dari
            //    Router/Gateway di atas) — dipasang di rumah/tempat pelanggan
            //    buat perluasan sinyal WiFi, boleh transisi ke pelanggan.
            ['code' => 'AP-TPLINK-INDOOR', 'name' => 'Access Point TP-Link Indoor', 'category' => 'access_point', 'unit' => 'pcs', 'tracking_type' => 'serialized'],
            ['code' => 'AP-UBNT-OUTDOOR', 'name' => 'Access Point Ubiquiti Outdoor', 'category' => 'access_point', 'unit' => 'pcs', 'tracking_type' => 'serialized'],

            // ── Antena / Radio — kategori default AKTIF. Radio wireless
            //    beneran aktif (elektronik, py SN pabrik) — PowerBeam dipakai
            //    backbone PtP antar tower (infrastructure_asset), NanoStation/LiteBeam
            //    dipasang di rumah pelanggan wireless (installable). Antena
            //    grid piringan DIKECUALIKAN via override — cuma logam, gak ada
            //    elektronik/SN, salah kalau ikut default kategori (aktif).
            ['code' => 'RD-UBNT-NSM5', 'name' => 'Radio Wireless Ubiquiti NanoStation M5', 'category' => 'antena_radio', 'unit' => 'pcs', 'tracking_type' => 'serialized'],
            ['code' => 'RD-UBNT-LBM5', 'name' => 'Radio Wireless Ubiquiti LiteBeam M5', 'category' => 'antena_radio', 'unit' => 'pcs', 'tracking_type' => 'serialized'],
            ['code' => 'RD-UBNT-PBM5', 'name' => 'Radio Wireless Ubiquiti PowerBeam M5 (Backbone)', 'category' => 'antena_radio', 'unit' => 'pcs', 'tracking_type' => 'serialized', 'ownership_mode' => 'infrastructure_asset'],
            ['code' => 'ANT-GRID-24', 'name' => 'Antena Grid 24dBi', 'category' => 'antena_radio', 'unit' => 'pcs', 'equipment_class_override' => 'pasif', 'ownership_mode' => 'dual_use'],

            // ── Aksesoris Pemasangan — passive, quantity, `dual_use` (sama
            //    alasan patch cord: klem/tiang/isolasi dipakai di jalur
            //    pelanggan maupun titik jaringan).
            ['code' => 'FC-SC', 'name' => 'Fast Connector SC', 'category' => 'aksesoris_pasang', 'unit' => 'pcs', 'ownership_mode' => 'dual_use'],
            ['code' => 'SLV-SPLICE', 'name' => 'Sleeve Pelindung Sambungan (Fusion Splice Protector)', 'category' => 'aksesoris_pasang', 'unit' => 'pcs', 'ownership_mode' => 'dual_use'],
            ['code' => 'AKS-KLEM', 'name' => 'Klem Kabel (S-Clamp)', 'category' => 'aksesoris_pasang', 'unit' => 'pcs', 'ownership_mode' => 'dual_use'],
            ['code' => 'AKS-TRAY', 'name' => 'Tray Kabel', 'category' => 'aksesoris_pasang', 'unit' => 'pcs', 'ownership_mode' => 'dual_use'],
            ['code' => 'AKS-TIANG-7M', 'name' => 'Tiang Penyangga 7 Meter', 'category' => 'aksesoris_pasang', 'unit' => 'pcs', 'ownership_mode' => 'dual_use'],
            ['code' => 'AKS-ISOLASI', 'name' => 'Isolasi/Lakban Listrik', 'category' => 'aksesoris_pasang', 'unit' => 'pcs', 'ownership_mode' => 'dual_use'],
            ['code' => 'AKS-CABLETIE', 'name' => 'Cable Tie/Tywrap', 'category' => 'aksesoris_pasang', 'unit' => 'pcs', 'ownership_mode' => 'dual_use'],

            // ── Lainnya — catch-all, sengaja minimal (bukan tempat nampung
            //    daftar panjang, itu tujuannya kategori sendiri-sendiri).
            ['code' => 'KONEKTOR-RJ45', 'name' => 'Konektor RJ45', 'category' => 'lainnya', 'unit' => 'pcs', 'ownership_mode' => 'dual_use'],
        ];

        // OLT-MODULE-GPON-8P dulu nunjuk tipe node 'olt_card' — dihapus
        // 2026-10-23 (ADHOC-212, bukan bagian hierarki resmi lagi). Kartu
        // OLT sekarang aset yang di-deploy ke Slot
        // (node bertipe `olt_slot` + kategori `olt_module`), tidak baca
        // `infrastructure_node_type_id` sama sekali untuk jalur itu
        // (`InventoryService::deploySerial()` ~baris 711) — kolom ini
        // sengaja dibiarkan null untuk item itu, bukan lupa diisi.
        $oltNodeTypes = [
            'OLT-ZTE-C320' => 'olt_chassis',
        ];

        foreach ($items as $item) {
            Item::updateOrCreate(
                ['code' => $item['code']],
                [
                    'name' => $item['name'],
                    'item_category_id' => $categoryIds[$item['category']] ?? null,
                    'unit' => $item['unit'],
                    'tracking_type' => $item['tracking_type'] ?? 'quantity',
                    'auto_generate_serial' => $item['auto_generate_serial'] ?? false,
                    'ownership_mode' => $item['ownership_mode'] ?? 'installable',
                    'equipment_class_override' => $item['equipment_class_override'] ?? null,
                    'is_active' => true,
                    // Hanya ditulis bila entri menyatakannya — barang lain
                    // tidak ditimpa null (posisi bisa diatur dari Master Barang).
                    ...(array_key_exists('infrastructure_location_kind', $item)
                        ? ['infrastructure_location_kind' => $item['infrastructure_location_kind']]
                        : []),
                ]
            );
            if (isset($oltNodeTypes[$item['code']])) {
                Item::where('code', $item['code'])->whereNull('infrastructure_node_type_id')->update([
                    'infrastructure_node_type_id' => NetworkNodeType::where('code', $oltNodeTypes[$item['code']])->value('id'),
                ]);
            }
        }
    }
}
