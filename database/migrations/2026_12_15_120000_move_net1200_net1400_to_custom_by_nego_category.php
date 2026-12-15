<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NEW_CATEGORY = 'Paket Custom by Nego';

    private const NEW_GROUP = 'Custom by Nego';

    private const OLD_CATEGORY = 'Paket Bisnis Broadband';

    private const OLD_GROUP = 'Bisnis Broadband 1:4 & 1:8';

    private const PACKAGE_CODES = ['Net1200', 'Net1400'];

    /**
     * Net1200/Net1400 dipindah ke kategori baru "Paket Custom by Nego"
     * (keputusan user 2026-12-15) — harganya hasil nego, bukan katalog
     * Bisnis Broadband 1:4/1:8 biasa.
     *
     * Kategori baru WAJIB tetap bertipe Bisnis: role validator Biaya Instalasi
     * disalin dari "Paket Bisnis Broadband". Tanpa itu `BillingSegment`
     * menganggap paket ini Home, dan tagihan bulan berikutnya pelanggan
     * Net1200/Net1400 pindah diam-diam dari Laporan Bisnis ke Laporan Home.
     * Tagihan yang sudah terbit tidak terpengaruh (segmen dibekukan di
     * `invoices.segment`).
     *
     * Prod hanya menjalankan `migrate` saat deploy, jadi perubahan master ini
     * lewat migration, bukan seeder. Paket cuma dipindah kalau kategorinya
     * MASIH "Paket Bisnis Broadband" — kalau admin sudah memindahkannya lewat
     * Master Paket, pilihan admin dibiarkan.
     */
    public function up(): void
    {
        $oldCategory = DB::table('package_categories')->where('name', self::OLD_CATEGORY)->first();

        $categoryId = DB::table('package_categories')->where('name', self::NEW_CATEGORY)->value('id');
        if (! $categoryId) {
            $categoryId = DB::table('package_categories')->insertGetId([
                'name' => self::NEW_CATEGORY,
                'is_active' => true,
                // Tepat setelah Bisnis Broadband di dropdown paket.
                'sort_order' => ($oldCategory->sort_order ?? 20) + 5,
                'installation_fee_approval_role_id' => $oldCategory->installation_fee_approval_role_id
                    ?? DB::table('roles')->where('code', 'business_development')->value('id'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! DB::table('package_groups')->where('package_category_id', $categoryId)->where('name', self::NEW_GROUP)->exists()) {
            DB::table('package_groups')->insert([
                'package_category_id' => $categoryId,
                'name' => self::NEW_GROUP,
                'is_active' => true,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('internet_packages')
            ->whereIn('package_code', self::PACKAGE_CODES)
            ->where('category', self::OLD_CATEGORY)
            ->update([
                'category' => self::NEW_CATEGORY,
                'package_group' => self::NEW_GROUP,
                'updated_at' => now(),
            ]);
    }

    /**
     * Balikkan paket yang masih di kategori baru; kategori & group baru hanya
     * dihapus kalau sudah tidak dipakai paket mana pun (admin bisa saja sudah
     * menaruh paket lain di sana).
     */
    public function down(): void
    {
        DB::table('internet_packages')
            ->whereIn('package_code', self::PACKAGE_CODES)
            ->where('category', self::NEW_CATEGORY)
            ->update([
                'category' => self::OLD_CATEGORY,
                'package_group' => self::OLD_GROUP,
                'updated_at' => now(),
            ]);

        if (DB::table('internet_packages')->where('category', self::NEW_CATEGORY)->exists()) {
            return;
        }

        $categoryId = DB::table('package_categories')->where('name', self::NEW_CATEGORY)->value('id');
        if ($categoryId) {
            DB::table('package_groups')->where('package_category_id', $categoryId)->delete();
            DB::table('package_categories')->where('id', $categoryId)->delete();
        }
    }
};
