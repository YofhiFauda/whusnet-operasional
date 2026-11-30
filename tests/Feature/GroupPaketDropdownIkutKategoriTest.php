<?php

namespace Tests\Feature;

use App\Models\InternetPackage;
use App\Models\PackageCategory;
use App\Models\PackageGroup;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * "Group Paket" di form Master Paket dulu teks bebas — ejaan liar dan group
 * bisa nyasar ke kategori yang salah. Sekarang master `package_groups` per
 * kategori, form memilih dari dropdown yang mengikuti kategori, dan server
 * menolak group yang bukan milik kategori terpilih.
 */
class GroupPaketDropdownIkutKategoriTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function group_bawaan_ditanam_migrasi_di_bawah_kategorinya(): void
    {
        $this->assertTrue(PackageGroup::existsForCategory('Paket Home Broadband', 'Reguler Broadband Home Internet Only'));
        $this->assertTrue(PackageGroup::existsForCategory('Paket Home Broadband', 'Broadband Internet + TV'));
        $this->assertTrue(PackageGroup::existsForCategory('Paket Home Broadband', 'Penawaran Khusus'));
        $this->assertTrue(PackageGroup::existsForCategory('Paket Bisnis Broadband', 'Bisnis Broadband 1:4 & 1:8'));
        $this->assertTrue(PackageGroup::existsForCategory('Paket Bisnis UKM', 'Cafe & Warung Kopi / UKM'));
        $this->assertTrue(PackageGroup::existsForCategory('Paket Bisnis Dedicated', 'Internet Bisnis Dedicated'));
    }

    #[Test]
    public function form_create_merender_peta_group_per_kategori_sebagai_dropdown(): void
    {
        $admin = $this->loginAsAdmin();

        $response = $this->actingAs($admin)->get(route('master.paket.create'))->assertOk();

        $response->assertSee('<select id="package_group" name="package_group"', false);
        $response->assertDontSee('<input type="text" id="package_group"', false);
        $response->assertSee(route('master.paket.groups.store'), false);
        $this->assertSame(
            ['Reguler Broadband Home Internet Only', 'Broadband Internet + TV', 'Penawaran Khusus'],
            $response->viewData('groupOptions')['Paket Home Broadband'],
        );
    }

    #[Test]
    public function group_milik_kategori_lain_ditolak(): void
    {
        $admin = $this->loginAsAdmin();

        $this->actingAs($admin)->post(route('master.paket.store'), $this->payload([
            'category' => 'Paket Bisnis Dedicated',
            'package_group' => 'Penawaran Khusus',
        ]))->assertSessionHasErrors('package_group');

        $this->actingAs($admin)->post(route('master.paket.store'), $this->payload([
            'package_group' => 'Group Karangan',
        ]))->assertSessionHasErrors('package_group');

        $this->assertFalse(InternetPackage::where('package_code', 'GRP-TEST')->exists());
    }

    #[Test]
    public function group_terdaftar_untuk_kategorinya_diterima(): void
    {
        $admin = $this->loginAsAdmin();

        $this->actingAs($admin)->post(route('master.paket.store'), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('master.paket.index'));

        $this->assertDatabaseHas('internet_packages', [
            'package_code' => 'GRP-TEST',
            'package_group' => 'Penawaran Khusus',
        ]);
    }

    #[Test]
    public function group_nonaktif_ditolak_untuk_paket_baru(): void
    {
        $admin = $this->loginAsAdmin();
        PackageGroup::where('name', 'Penawaran Khusus')->update(['is_active' => false]);

        $this->actingAs($admin)->post(route('master.paket.store'), $this->payload())
            ->assertSessionHasErrors('package_group');
    }

    #[Test]
    public function paket_legacy_dengan_group_tak_terdaftar_tetap_bisa_disimpan_ulang(): void
    {
        $admin = $this->loginAsAdmin();
        // Data lama sebelum master group ada: group teks bebas.
        $paket = InternetPackage::create($this->payload([
            'package_group' => 'reguler',
            'monthly_price' => 150000,
            'is_active' => true,
        ]));

        $edit = $this->actingAs($admin)->get(route('master.paket.edit', $paket))->assertOk();
        $this->assertContains('reguler', $edit->viewData('groupOptions')['Paket Home Broadband']);

        $this->actingAs($admin)->put(route('master.paket.update', $paket), $this->payload([
            'package_group' => 'reguler',
            'name' => 'Nama Diubah',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('Nama Diubah', $paket->fresh()->name);

        // Tapi begitu kategori diganti, group legacy itu tidak ikut lolos.
        $this->actingAs($admin)->put(route('master.paket.update', $paket), $this->payload([
            'category' => 'Paket Bisnis UKM',
            'package_group' => 'reguler',
        ]))->assertSessionHasErrors('package_group');
    }

    #[Test]
    public function tambah_group_cepat_unik_per_kategori(): void
    {
        $admin = $this->loginAsAdmin();

        $this->actingAs($admin)
            ->postJson(route('master.paket.groups.store'), ['category' => 'Paket Bisnis UKM', 'name' => 'Penawaran Khusus'])
            ->assertCreated()
            ->assertJsonPath('category', 'Paket Bisnis UKM')
            ->assertJsonPath('name', 'Penawaran Khusus');

        // Nama sama di kategori yang sama → ditolak.
        $this->actingAs($admin)
            ->postJson(route('master.paket.groups.store'), ['category' => 'Paket Bisnis UKM', 'name' => 'Penawaran Khusus'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');

        $this->actingAs($admin)
            ->postJson(route('master.paket.groups.store'), ['category' => 'Kategori Karangan', 'name' => 'X'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('category');

        $this->actingAs($admin)
            ->postJson(route('master.paket.groups.store'), ['category' => 'Paket Bisnis UKM', 'name' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');
    }

    #[Test]
    public function rename_kategori_tidak_memutus_group_nya(): void
    {
        PackageCategory::where('name', 'Paket Bisnis UKM')->update(['name' => 'Paket UKM']);

        $this->assertTrue(PackageGroup::existsForCategory('Paket UKM', 'Cafe & Warung Kopi / UKM'));
    }

    #[Test]
    public function tambah_group_butuh_permission(): void
    {
        $this->seed(RoleSeeder::class);
        $teknisi = User::factory()->create([
            'role_id' => Role::where('name', 'Teknisi')->first()->id,
            'status' => 'active',
        ]);

        $this->actingAs($teknisi)
            ->postJson(route('master.paket.groups.store'), ['category' => 'Paket Bisnis UKM', 'name' => 'Nekat'])
            ->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'package_code' => 'GRP-TEST',
            'name' => 'Paket Group Test',
            'category' => 'Paket Home Broadband',
            'package_group' => 'Penawaran Khusus',
            'bandwidth_label' => '20 Mbps',
            'monthly_price' => '150000',
            'is_active' => 1,
        ], $overrides);
    }
}
