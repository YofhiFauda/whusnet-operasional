<?php

namespace Tests\Feature\Master;

use App\Models\InternetPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regresi: tab kategori di Master Paket dulu dihitung dari `groupBy('category')`
 * atas koleksi hasil `paginate(15)` — cuma kategori yang kebagian 15 baris di
 * halaman SAAT INI yang dapat tab. Kategori hasil migrasi yang urut setelah
 * baris ke-15 (mis. diurutkan alfabet setelah kategori lama yang jumlahnya
 * banyak) tidak pernah tampil sebagai tab sama sekali, walau datanya ada dan
 * bisa ditemukan lewat dropdown Kategori.
 */
class PaketTabKategoriLintasHalamanTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_tab_kategori_tetap_muncul_walau_paketnya_tidak_di_halaman_pertama(): void
    {
        $admin = $this->loginAsAdmin();

        // 20 paket kategori "Aaa Existing" — lebih dari satu halaman (15),
        // dan secara alfabet duluan sehingga menyita seluruh halaman pertama.
        for ($i = 1; $i <= 20; $i++) {
            InternetPackage::create([
                'package_code' => "AAA-{$i}",
                'name' => "Paket Lama {$i}",
                'category' => 'Aaa Existing',
                'package_group' => 'Grup Lama',
                'bandwidth_label' => '10 Mbps',
                'monthly_price' => 100000,
                'is_active' => true,
            ]);
        }

        // Kategori hasil migrasi — urut alfabet setelah "Aaa Existing",
        // jadi tidak pernah masuk halaman pertama (15 baris pertama).
        InternetPackage::create([
            'package_code' => 'PK21000001',
            'name' => 'Paket Migrasi',
            'category' => 'Zzz Migrasi',
            'package_group' => 'Grup Migrasi',
            'bandwidth_label' => '20 Mbps',
            'monthly_price' => 150000,
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)->get(route('master.paket.index'));

        $response->assertOk();
        // Sebelum perbaikan: tab "Zzz Migrasi" tidak pernah dirender karena
        // paketnya ada di halaman ke-2, bukan di 15 baris pertama.
        $response->assertSee('Zzz Migrasi');

        // Klik tab = navigasi filter server-side (bukan toggle JS atas DOM
        // yang hanya berisi 15 kartu halaman pertama) — harus menemukan
        // paket itu walau dia tadi tidak ikut tampil di halaman pertama.
        $filtered = $this->actingAs($admin)
            ->get(route('master.paket.index', ['category' => 'Zzz Migrasi']));

        $filtered->assertOk();
        $filtered->assertSee('PK21000001');
        $filtered->assertDontSee('AAA-1');
    }
}
