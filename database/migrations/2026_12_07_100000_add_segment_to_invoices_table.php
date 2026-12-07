<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Segmen laporan Home/Bisnis dibekukan per tagihan
     * (docs/plan/rancangan-laporan-segmen-bisnis.md). Diisi
     * `InvoiceObserver::creating()` untuk tagihan baru; migration ini
     * mengisi tagihan yang sudah ada dari paketnya — keputusan user
     * 2026-12-07: pemisahan berlaku juga untuk data lama.
     *
     * NOT NULL TANPA default, sengaja: jalur insert yang melewati observer
     * (`DB::table('invoices')->insert()`, `Invoice::withoutEvents()`) harus
     * gagal keras, bukan diam-diam jadi Home dan membuat laporan Bisnis
     * kurang tanpa ada yang sadar.
     *
     * Rumus backfill = `BillingSegment::forInvoice()` (paket yang tercetak di
     * tagihan; `internet_package_id` NOT NULL sejak tabel dibuat), ditulis
     * ulang dengan query builder supaya migration tidak bergantung pada model
     * yang bisa berubah belakangan. Kategori Bisnis =
     * `installation_fee_approval_role_id` terisi, dibaca SAAT migration jalan.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('segment', 10)->nullable()->after('invoice_type');
        });

        $bisnisCategories = DB::table('package_categories')
            ->whereNotNull('installation_fee_approval_role_id')
            ->pluck('name');

        $bisnisPackageIds = DB::table('internet_packages')
            ->whereIn('category', $bisnisCategories)
            ->pluck('id');

        DB::table('invoices')->update(['segment' => 'home']);

        if ($bisnisPackageIds->isNotEmpty()) {
            DB::table('invoices')
                ->whereIn('internet_package_id', $bisnisPackageIds)
                ->update(['segment' => 'bisnis']);
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('segment', 10)->nullable(false)->change();
            $table->index(['segment', 'billing_period'], 'invoices_segment_period_index');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex('invoices_segment_period_index');
            $table->dropColumn('segment');
        });
    }
};
