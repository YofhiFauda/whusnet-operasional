<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kategori Cancel Registrasi & Kategori Upgrade/Downgrade (Laporan CS) jadi
 * MASTER, bukan enum (keputusan user 2026-11-30): isinya terus bertambah
 * mengikuti lapangan — sheet Excel bulanan saja memunculkan kategori baru
 * hampir tiap bulan (Paket UMKM, Kembali ke Paket Awal, …). Pola sama
 * `customer_termination_reasons`: nama unik, aktif/nonaktif, FK
 * `restrictOnDelete()` supaya kategori yang sudah dipakai tidak bisa hilang
 * dari riwayat laporan.
 *
 * Data lama (kolom string berisi value enum) DIPINDAH ke FK, tidak dibuang.
 */
return new class extends Migration
{
    /** value enum lama => nama master, urutan = urutan tampil (template Excel). */
    private const CANCEL = [
        'pemasangan_lama' => 'Pemasangan Lama',
        'kompetitor' => 'Kompetitor/Pasang Provider Lain',
        'tidak_tercover' => 'Tidak Tercover',
        'biaya_tambahan' => 'Biaya Tambahan',
        'faktor_eksternal' => 'Faktor Eksternal',
        'instalasi_belum_siap' => 'Instalasi Belum Siap',
        'paket_umkm' => 'Paket UMKM',
        'tidak_merespon' => 'Tidak Merespon',
    ];

    private const PACKAGE = [
        'klaim_promo' => 'Klaim Promo',
        'finansial' => 'Finansial',
        'pemakaian_sedikit' => 'Pemakaian Sedikit',
        'pemakaian_banyak' => 'Pemakaian Banyak',
        'mau_putus' => 'Mau Putus',
        'kompetitor' => 'Kompetitor',
        'kualitas_jaringan' => 'Kualitas Jaringan',
        'faktor_eksternal' => 'Faktor Eksternal',
        'kembali_paket_awal' => 'Kembali ke Paket Awal',
    ];

    public function up(): void
    {
        foreach (['registration_cancel_categories', 'package_change_categories'] as $table) {
            Schema::create($table, function (Blueprint $table) {
                $table->id();
                $table->string('name', 150)->unique();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        $cancelIds = $this->seedDefaults('registration_cancel_categories', self::CANCEL);
        $packageIds = $this->seedDefaults('package_change_categories', self::PACKAGE);

        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('cancel_category_id')->nullable()->after('rejected_at')
                ->constrained('registration_cancel_categories')->restrictOnDelete();
        });
        Schema::table('package_change_requests', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('to_monthly_price')
                ->constrained('package_change_categories')->restrictOnDelete();
        });

        foreach ($cancelIds as $value => $id) {
            DB::table('customers')->where('cancel_category', $value)->update(['cancel_category_id' => $id]);
        }
        foreach ($packageIds as $value => $id) {
            DB::table('package_change_requests')->where('category', $value)->update(['category_id' => $id]);
        }

        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('cancel_category'));
        Schema::table('package_change_requests', fn (Blueprint $table) => $table->dropColumn('category'));
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('cancel_category', 50)->nullable()->after('rejected_at');
        });
        Schema::table('package_change_requests', function (Blueprint $table) {
            $table->string('category', 50)->nullable()->after('to_monthly_price');
        });

        // Balikkan hanya kategori bawaan; kategori tambahan user tidak punya value enum.
        foreach ($this->idsByValue('registration_cancel_categories', self::CANCEL) as $value => $id) {
            DB::table('customers')->where('cancel_category_id', $id)->update(['cancel_category' => $value]);
        }
        foreach ($this->idsByValue('package_change_categories', self::PACKAGE) as $value => $id) {
            DB::table('package_change_requests')->where('category_id', $id)->update(['category' => $value]);
        }

        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancel_category_id');
        });
        Schema::table('package_change_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });

        Schema::dropIfExists('registration_cancel_categories');
        Schema::dropIfExists('package_change_categories');
    }

    /**
     * @param  array<string, string>  $defaults
     * @return array<string, int> value enum lama => id
     */
    private function seedDefaults(string $table, array $defaults): array
    {
        $now = now();
        $sort = 0;
        foreach ($defaults as $name) {
            DB::table($table)->insert(['name' => $name, 'sort_order' => ++$sort, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        return $this->idsByValue($table, $defaults);
    }

    /**
     * @param  array<string, string>  $defaults
     * @return array<string, int>
     */
    private function idsByValue(string $table, array $defaults): array
    {
        $ids = DB::table($table)->pluck('id', 'name');

        return collect($defaults)->filter(fn ($name) => isset($ids[$name]))->map(fn ($name) => (int) $ids[$name])->all();
    }
};
