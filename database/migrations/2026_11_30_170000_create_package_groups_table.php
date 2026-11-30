<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Group Paket — sub-kelompok di bawah Kategori Paket.
     *
     * Sebelumnya `internet_packages.package_group` teks bebas: ejaan liar
     * ("Reguler" vs "reguler") dan admin harus hafal nama group per
     * kategori. Sekarang form paket memilih group dari dropdown yang
     * mengikuti kategori terpilih.
     *
     * `internet_packages.package_group` TETAP string nama group (pola sama
     * dengan `category` ↔ `package_categories.name`), bukan FK — jadi tidak
     * ada migrasi ulang kolom paket, dan nilai legacy yang tidak punya padanan
     * master tetap terbaca apa adanya.
     *
     * Relasi ke kategori lewat `package_category_id` (FK), bukan nama: rename
     * kategori di master tidak memutus group-nya.
     */
    public function up(): void
    {
        Schema::create('package_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_category_id')->constrained('package_categories')->cascadeOnDelete();
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['package_category_id', 'name']);
        });

        // Group bawaan dari Rancangan-Master-Paket.md §4, ditanam di migrasi
        // (bukan cuma seeder) supaya form paket langsung punya pilihan begitu
        // deploy — sama alasannya dengan empat kategori bawaan.
        $defaults = [
            'Paket Home Broadband' => [
                'Reguler Broadband Home Internet Only',
                'Broadband Internet + TV',
                'Penawaran Khusus',
            ],
            'Paket Bisnis Broadband' => ['Bisnis Broadband 1:4 & 1:8'],
            'Paket Bisnis UKM' => ['Cafe & Warung Kopi / UKM'],
            'Paket Bisnis Dedicated' => ['Internet Bisnis Dedicated'],
        ];

        $categoryIds = DB::table('package_categories')->pluck('id', 'name');
        $now = now();
        $rows = [];

        foreach ($defaults as $categoryName => $groups) {
            if (! isset($categoryIds[$categoryName])) {
                continue;
            }
            foreach ($groups as $index => $groupName) {
                $rows[$categoryIds[$categoryName].'|'.$groupName] = [
                    'package_category_id' => $categoryIds[$categoryName],
                    'name' => $groupName,
                    'is_active' => true,
                    'sort_order' => ($index + 1) * 10,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        // Pasangan kategori+group yang sudah dipakai paket existing ikut
        // didaftarkan, supaya paket itu tetap bisa disimpan ulang dari form
        // Edit tanpa admin harus menambah group-nya manual. Kategori yang
        // TIDAK ada di master (data legacy kotor, mis. "01.2") sengaja
        // dilewati — kategorinya sendiri sudah tidak valid di form.
        DB::table('internet_packages')
            ->select('category', 'package_group')
            ->whereNotNull('package_group')
            ->where('package_group', '!=', '')
            ->distinct()
            ->get()
            ->each(function (object $pair) use ($categoryIds, $now, &$rows): void {
                if (! isset($categoryIds[$pair->category])) {
                    return;
                }
                $key = $categoryIds[$pair->category].'|'.$pair->package_group;
                $rows[$key] ??= [
                    'package_category_id' => $categoryIds[$pair->category],
                    'name' => $pair->package_group,
                    'is_active' => true,
                    'sort_order' => 100,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            });

        if ($rows !== []) {
            DB::table('package_groups')->insert(array_values($rows));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('package_groups');
    }
};
