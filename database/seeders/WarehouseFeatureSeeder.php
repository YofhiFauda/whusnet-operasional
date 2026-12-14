<?php

namespace Database\Seeders;

use App\Enums\FeatureType;
use App\Models\Feature;
use App\Services\PermissionGeneratorService;
use Illuminate\Database\Seeder;

/**
 * WarehouseFeatureSeeder
 *
 * Menanamkan 5 Feature ROOT buat modul Gudang/Inventory (ADHOC-54,
 * docs/plan/warehouse/rancangan-ui.md §1.2):
 *
 *   warehouse               — Dashboard stok + Ledger/riwayat transaksi (§2.1, §2.9)
 *   warehouse_transfer      — Transfer Pusat→Region, buat & terima (§2.2, §2.3)
 *   warehouse_issue         — Issue ke Teknisi (§2.4)
 *   warehouse_custody       — Lihat custody SEMUA teknisi (admin/gudang).
 *                              "Lihat custody SENDIRI" (teknisi) SENGAJA TIDAK
 *                              pakai feature/permission ini — itu widget
 *                              embedded di halaman Task teknisi existing,
 *                              discope `custodian=auth()->id()` di query
 *                              (§1.2/§2.5 rancangan-ui.md). Jangan bikin
 *                              feature/permission `warehouse_custody.view_own`.
 *   warehouse_traceability  — Asset Traceability, cari SN → riwayat (§2.8)
 *   warehouse_adjustment    — Lapor rusak/hilang/opname (LOST/DAMAGED/
 *                              SCRAPPED/ADJUSTMENT). Ketahuan kelewat pas
 *                              nutup Fase 8 UI — Service-nya udah ada sejak
 *                              Fase 6, permission-nya baru nyusul.
 *   warehouse_reassign      — Reassign custody teknisi resign/cuti (§3.6).
 *                              Sama, Service Fase 6, permission nyusul Fase 8.
 *   warehouse_report        — Laporan agregat periodik (movement & kerugian
 *                              per gudang/region) — Fase 2 P2 (2026-09-03,
 *                              fase-2-adaptasi-wms.md).
 *     └─ warehouse_report.sold_to_customer — Laporan Barang Terjual ke
 *                              Pelanggan (Ownership Modem Sewa/Beli, Task 9) —
 *                              daftar `InventorySerialSale`, discope Region
 *                              pelanggan sama seperti root-nya.
 *   warehouse_stock_request — Permintaan Stok Region→Pusat (2026-09-03) —
 *                              jawaban gap "region habis stok, Pusat gak
 *                              sadar" (sebelumnya cuma badge Stok Rendah
 *                              pasif, gak ada sinyal aktif ke Pusat).
 *   warehouse_pengajuan_barang — Surat Pengajuan Barang (2026-11-06) — buat
 *                              barang yang BELUM ADA di katalog/gudang sama
 *                              sekali (beda dari warehouse_stock_request di
 *                              atas yang barangnya sudah ada di katalog).
 *
 * Tujuh root TERPISAH (bukan satu root `warehouse` dengan banyak sub-feature)
 * karena masing-masing punya audience beda: `warehouse_transfer`/`warehouse_issue`
 * cuma buat operator gudang, `warehouse_custody`/`warehouse_traceability` juga
 * dipakai `fop` (read-only, tanpa akses transfer/issue sama sekali) — kalau
 * digabung satu root, gak bisa granting sebagian ke `fop` tanpa ikut kebuka
 * yang lain lewat wildcard `warehouse.*`.
 *
 * Permission-nya (`{feature_code}.{action_code}`) digenerate otomatis oleh
 * PermissionGeneratorService dari config/rbac.php. Assignment ke role diatur
 * di RolePermissionSeeder, jalankan lagi setelah seeder ini biar ke-sync
 * (pola sama QrFeatureSeeder).
 *
 * Idempotent — aman dijalankan ulang.
 * Jalankan: php artisan db:seed --class=WarehouseFeatureSeeder
 */
class WarehouseFeatureSeeder extends Seeder
{
    public function run(): void
    {
        $rootIds = [];

        $roots = [
            ['code' => 'warehouse', 'name' => 'Dashboard & Ledger Gudang', 'sort_order' => 13],
            ['code' => 'warehouse_transfer', 'name' => 'Transfer Antar Gudang', 'sort_order' => 14],
            ['code' => 'warehouse_branch_sale', 'name' => 'Jual Beli SN Antar Region', 'sort_order' => 23],
            ['code' => 'warehouse_branch_sale_price', 'name' => 'Harga Jual Beli Antar Region', 'sort_order' => 24],
            ['code' => 'warehouse_issue', 'name' => 'Issue ke Teknisi', 'sort_order' => 15],
            ['code' => 'warehouse_custody', 'name' => 'Custody Teknisi (Semua)', 'sort_order' => 16],
            ['code' => 'warehouse_traceability', 'name' => 'Asset Traceability', 'sort_order' => 17],
            ['code' => 'warehouse_adjustment', 'name' => 'Adjustment Stok (Rusak/Hilang/Opname)', 'sort_order' => 18],
            ['code' => 'warehouse_reassign', 'name' => 'Reassign Custody Teknisi', 'sort_order' => 19],
            ['code' => 'warehouse_report', 'name' => 'Laporan Gudang (Agregat Periodik)', 'sort_order' => 20],
            ['code' => 'warehouse_stock_request', 'name' => 'Permintaan Stok Region', 'sort_order' => 21],
            // Cetak Invoice Transfer (rancangan-invoice-surat-jalan-transfer.md)
            // — root TERPISAH dari `warehouse_transfer` karena py data harga
            // satuan barang, audience-nya lebih sempit (Gudang Pusat doang,
            // BUKAN pop_admin region yang juga pegang `warehouse_transfer.view`).
            ['code' => 'warehouse_transfer_invoice', 'name' => 'Invoice Transfer Gudang', 'sort_order' => 22],
            // Surat Pengajuan Barang (gap #2 dari 3 feature report
            // 2026-11-05) — barang yang BELUM ada di gudang, beda dari
            // `warehouse_stock_request` (barang YANG SUDAH ada di katalog
            // tapi stoknya kosong). Satu keputusan approval: FOP.
            ['code' => 'warehouse_pengajuan_barang', 'name' => 'Surat Pengajuan Barang', 'sort_order' => 25],
            // Kelola PIC Gudang per Region (ADHOC-313) — dulu numpang
            // `users.update`, kini root sendiri supaya bisa diatur di Role
            // Matrix terpisah dari Manajemen User.
            ['code' => 'warehouse_pic_gudang', 'name' => 'Kelola PIC Gudang per Region', 'sort_order' => 26],
        ];

        foreach ($roots as $root) {
            $rootIds[$root['code']] = Feature::updateOrCreate(
                ['code' => $root['code']],
                [
                    'name' => $root['name'],
                    'type' => FeatureType::ROOT,
                    'sort_order' => $root['sort_order'],
                    'is_active' => true,
                    'parent_id' => null,
                ]
            )->id;
        }

        // Laporan Barang Terjual ke Pelanggan (Ownership Modem Sewa/Beli,
        // Task 9) — sub-feature di bawah `warehouse_report`, pola sama
        // `tickets.selesai` di bawah `tickets` (TicketFeatureSeeder): halaman
        // sendiri butuh permission sendiri biar bisa di-toggle terpisah dari
        // `warehouse_report.view` di Role Matrix.
        $subFeatures = [
            ['parent' => 'warehouse_report', 'code' => 'warehouse_report.sold_to_customer', 'name' => 'Laporan Barang Terjual ke Pelanggan', 'sort_order' => 1],
            ['parent' => 'warehouse', 'code' => 'warehouse.usage', 'name' => 'Rekap Pemakaian Material Lapangan', 'sort_order' => 1],
            // Barang Terpasang di Infrastruktur (ADHOC baru, 2026-11-05) — state
            // SAAT INI (bukan log periode kayak warehouse.usage) buat Gudang
            // Pusat lihat SN/qty/kabel yang nempel di infra TANPA buka Peta
            // Infrastruktur (`network_nodes.*`). Permission SENGAJA gak di-OR
            // dengan `warehouse.view` di route — biar role lama yang cuma
            // punya `warehouse.view` (pic_gudang/pop_admin/atasan) gak ikut
            // tembus; keputusan user: admin_gudang dulu, role lain lewat RBAC.
            ['parent' => 'warehouse', 'code' => 'warehouse.infra_stock', 'name' => 'Barang Terpasang di Infrastruktur', 'sort_order' => 2],
        ];

        foreach ($subFeatures as $sf) {
            Feature::updateOrCreate(
                ['code' => $sf['code']],
                [
                    'name' => $sf['name'],
                    'type' => FeatureType::SUB_FEATURE,
                    'sort_order' => $sf['sort_order'],
                    'is_active' => true,
                    'parent_id' => $rootIds[$sf['parent']],
                ]
            );
        }

        app(PermissionGeneratorService::class)->generate();

        $this->command?->info('WarehouseFeatureSeeder: feature Gudang dan sub-feature digenerate. Jalankan RolePermissionSeeder biar ke-assign ke role.');
    }
}
