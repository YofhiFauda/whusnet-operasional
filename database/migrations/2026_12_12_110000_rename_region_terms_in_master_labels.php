<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ganti istilah tampilan (2026-12-12): Cabang / POP Cabang / POP/Cabang →
     * Region, Mini POP → POP. Pusat tetap. Yang diganti HANYA label tampilan;
     * kode (`pops.type` = `cabang`/`mini_pop`, `pop_admin`, `pops`,
     * `switch_mini_pop`, kolom `mini_pop_id`) sengaja tidak disentuh.
     *
     * Seeder sudah memakai label baru, tapi prod cuma menjalankan `migrate`
     * saat deploy — tanpa migration ini Role Matrix, Master Data, dan daftar
     * tipe node di prod tetap menampilkan istilah lama.
     *
     * Tiap baris cuma diubah kalau nilainya MASIH persis label bawaan lama:
     * label yang sudah diganti admin lewat UI dibiarkan. `down()` membalik
     * dengan aturan yang sama.
     *
     * `audit_logs.module` SENGAJA tidak diubah: itu jejak riwayat; baris lama
     * tetap "POP/Cabang", baris baru "Region".
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
     *                                                                                    [tabel, kolom kunci, nilai kunci, kolom label, label lama, label baru]
     */
    private const LABELS = [
        ['features', 'code', 'pops', 'name', 'POP/Cabang', 'Region'],
        ['features', 'code', 'warehouse_branch_sale', 'name', 'Jual Beli SN Antar Cabang', 'Jual Beli SN Antar Region'],
        ['features', 'code', 'warehouse_branch_sale_price', 'name', 'Harga Jual Beli Antar Cabang', 'Harga Jual Beli Antar Region'],
        ['features', 'code', 'warehouse_stock_request', 'name', 'Permintaan Stok Cabang', 'Permintaan Stok Region'],
        ['features', 'code', 'warehouse_pic_gudang', 'name', 'Kelola PIC Gudang per Cabang', 'Kelola PIC Gudang per Region'],
        ['actions', 'code', 'receive', 'description', 'Konfirmasi fisik penerimaan barang (Transfer gudang Pusat ke Cabang)', 'Konfirmasi fisik penerimaan barang (Transfer gudang Pusat ke Region)'],
        ['roles', 'code', 'pop_admin', 'name', 'POP Admin', 'Region Admin'],
        ['roles', 'code', 'pop_admin', 'description', 'Administrator Cabang / POP', 'Administrator Region'],
        ['roles', 'code', 'pic_gudang', 'description', 'Teknisi lapangan sekaligus PIC gudang cabang', 'Teknisi lapangan sekaligus PIC gudang region'],
        ['permissions', 'name', 'manage_pop', 'module', 'POP/Cabang', 'Region'],
        ['permissions', 'name', 'manage_pop', 'description', 'Mengelola data POP/Cabang (Tambah, Edit, Nonaktifkan)', 'Mengelola data Region (Tambah, Edit, Nonaktifkan)'],
        ['permissions', 'name', 'view_pop', 'module', 'POP/Cabang', 'Region'],
        ['permissions', 'name', 'view_pop', 'description', 'Melihat daftar dan detail POP/Cabang', 'Melihat daftar dan detail Region'],
        ['permissions', 'name', 'manage_users', 'description', 'Mengelola user internal (CRUD user, assign role/POP)', 'Mengelola user internal (CRUD user, assign role/Region)'],
        ['permissions', 'name', 'view_reports_all', 'description', 'Melihat laporan secara nasional/seluruh POP', 'Melihat laporan secara nasional/seluruh Region'],
        ['permissions', 'name', 'view_reports_own_pop', 'description', 'Melihat laporan terbatas hanya untuk POP yang ditugaskan', 'Melihat laporan terbatas hanya untuk Region yang ditugaskan'],
        ['network_node_types', 'code', 'switch_mini_pop', 'name', 'Switch Mini POP', 'Switch POP'],
    ];

    public function up(): void
    {
        $this->apply(fromOld: true);
    }

    public function down(): void
    {
        $this->apply(fromOld: false);
    }

    private function apply(bool $fromOld): void
    {
        foreach (self::LABELS as [$table, $keyColumn, $keyValue, $column, $old, $new]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $keyColumn) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::table($table)
                ->where($keyColumn, $keyValue)
                ->where($column, $fromOld ? $old : $new)
                ->update([$column => $fromOld ? $new : $old]);
        }
    }
};
