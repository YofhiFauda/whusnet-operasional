<?php

namespace Tests\Feature;

use App\Enums\WorkflowTransition;
use App\Models\Customer;
use App\Models\PackageChangeCategory;
use App\Models\Pop;
use App\Models\RegistrationCancelCategory;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use Database\Seeders\ActionSeeder;
use Database\Seeders\CustomerTerminationReasonFeatureSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Kategori Cancel Registrasi & Kategori Upgrade/Downgrade jadi master
 * (dulu enum): kategori bawaan tertanam lewat migration, CRUD per jenis
 * dengan permission sendiri, kategori terpakai tidak bisa dihapus, kategori
 * nonaktif hilang dari pilihan baru tapi riwayat tetap terhitung.
 */
class MasterKategoriLaporanCsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(CustomerTerminationReasonFeatureSeeder::class);
        $this->seed(RolePermissionSeeder::class);
    }

    /** @return array<string, array{0: string, 1: class-string, 2: string}> */
    public static function jenisMaster(): array
    {
        return [
            'kategori cancel' => ['cancel-categories', RegistrationCancelCategory::class, 'Pemasangan Lama'],
            'kategori upgrade/downgrade' => ['package-change-categories', PackageChangeCategory::class, 'Klaim Promo'],
        ];
    }

    #[Test]
    public function kategori_bawaan_excel_tertanam_lewat_migration(): void
    {
        $this->assertSame(
            ['Pemasangan Lama', 'Kompetitor/Pasang Provider Lain', 'Tidak Tercover', 'Biaya Tambahan', 'Faktor Eksternal', 'Instalasi Belum Siap', 'Paket UMKM', 'Tidak Merespon'],
            RegistrationCancelCategory::query()->ordered()->pluck('name')->all(),
        );
        $this->assertSame(9, PackageChangeCategory::query()->active()->count());
    }

    /**
     * @param  class-string<RegistrationCancelCategory|PackageChangeCategory>  $model
     */
    #[Test]
    #[DataProvider('jenisMaster')]
    public function crud_toggle_dan_validasi_nama_unik(string $slug, string $model, string $existingName): void
    {
        $this->loginAsAdmin();

        $this->get(route("master.{$slug}.index"))->assertOk()->assertSee($existingName);
        $this->get(route("master.{$slug}.create"))->assertOk();

        $this->post(route("master.{$slug}.store"), ['name' => 'Kategori Baru', 'sort_order' => 50, 'is_active' => 1])
            ->assertRedirect(route("master.{$slug}.index"));
        $category = $model::firstWhere('name', 'Kategori Baru');
        $this->assertNotNull($category);

        $this->get(route("master.{$slug}.edit", $category->id))->assertOk()->assertSee('Kategori Baru');

        $this->from(route("master.{$slug}.create"))
            ->post(route("master.{$slug}.store"), ['name' => $existingName, 'sort_order' => 1, 'is_active' => 1])
            ->assertRedirect(route("master.{$slug}.create"))
            ->assertSessionHasErrors('name');

        $this->put(route("master.{$slug}.update", $category->id), ['name' => 'Kategori Ganti', 'sort_order' => 3, 'is_active' => 1])
            ->assertRedirect(route("master.{$slug}.index"));
        $this->assertSame('Kategori Ganti', $category->fresh()->name);

        $this->post(route("master.{$slug}.toggle", $category->id))->assertRedirect(route("master.{$slug}.index"));
        $this->assertFalse($category->fresh()->is_active);

        $this->delete(route("master.{$slug}.destroy", $category->id))->assertSessionHas('success');
        $this->assertNull($category->fresh());
    }

    #[Test]
    public function kategori_cancel_yang_dipakai_tidak_bisa_dihapus(): void
    {
        $this->loginAsAdmin();
        $category = RegistrationCancelCategory::firstWhere('name', 'Biaya Tambahan');
        $this->rejectedCustomer(['cancel_category_id' => $category->id]);

        $this->delete(route('master.cancel-categories.destroy', $category->id))->assertSessionHas('error');
        $this->assertNotNull($category->fresh());
    }

    #[Test]
    public function kategori_nonaktif_tidak_bisa_dipilih_baru_tapi_pilihan_lama_tetap_terhitung(): void
    {
        $this->loginAsAdmin();
        $category = RegistrationCancelCategory::firstWhere('name', 'Paket UMKM');
        $kept = $this->rejectedCustomer(['cancel_category_id' => $category->id]);
        $fresh = $this->rejectedCustomer();
        $category->update(['is_active' => false]);

        // Baris baru tidak boleh memilih kategori nonaktif.
        $this->put(route('reports.cs.cancel-category', $fresh->id), ['cancel_category_id' => $category->id, 'period' => '2026-10'])
            ->assertSessionHasErrors('cancel_category_id');
        $this->assertNull($fresh->fresh()->cancel_category_id);

        // Baris yang sudah memakainya boleh disimpan ulang tanpa diganti.
        $this->put(route('reports.cs.cancel-category', $kept->id), ['cancel_category_id' => $category->id, 'period' => '2026-10'])
            ->assertSessionHasNoErrors();

        // Laporan: kategori aktif tampil walau 0, kategori nonaktif hanya karena masih dipakai.
        $this->get(route('reports.cs.index', ['period' => '2026-10']))
            ->assertOk()
            ->assertViewHas('report', fn (array $r) => $r['failed']['by_cancel_category']['Paket UMKM'] === 1
                && $r['failed']['by_cancel_category']['Pemasangan Lama'] === 0);

        // Kategori nonaktif yang tidak dipakai di periode itu hilang dari grafik.
        RegistrationCancelCategory::firstWhere('name', 'Tidak Merespon')->update(['is_active' => false]);
        $this->get(route('reports.cs.index', ['period' => '2026-10']))
            ->assertViewHas('report', fn (array $r) => ! isset($r['failed']['by_cancel_category']['Tidak Merespon']));
    }

    #[Test]
    public function kategori_upgrade_downgrade_nonaktif_ditolak_di_form_ganti_paket(): void
    {
        $this->loginAsAdmin();
        $category = PackageChangeCategory::firstWhere('name', 'Mau Putus');
        $category->update(['is_active' => false]);
        $customer = $this->rejectedCustomer(['status' => WorkflowTransition::ACTIVE->value]);

        $this->put(route('customers.package.update', $customer), ['internet_package_id' => 999999, 'category_id' => $category->id])
            ->assertSessionHasErrors('category_id');
    }

    #[Test]
    public function permission_master_terpisah_per_jenis(): void
    {
        $atasan = User::factory()->create(['role_id' => Role::where('code', 'atasan')->value('id')]);
        $this->actingAs($atasan);
        $this->get(route('master.cancel-categories.index'))->assertForbidden();
        $this->get(route('master.package-change-categories.index'))->assertForbidden();

        $cs = User::factory()->create(['role_id' => Role::where('code', 'customer_service')->value('id')]);
        $this->actingAs($cs);
        $this->get(route('master.cancel-categories.index'))->assertOk();
        $this->get(route('master.package-change-categories.index'))->assertOk();
    }

    #[Test]
    public function tiga_master_tampil_sebagai_tab_satu_halaman_sesuai_permission(): void
    {
        $this->loginAsAdmin();

        foreach (['master.termination-reasons.index', 'master.cancel-categories.index', 'master.package-change-categories.index'] as $route) {
            $this->get(route($route))
                ->assertOk()
                ->assertSee('Master Alasan &amp; Kategori', false)
                ->assertSee(route('master.termination-reasons.index'), false)
                ->assertSee(route('master.cancel-categories.index'), false)
                ->assertSee(route('master.package-change-categories.index'), false);
        }

        // pop_admin cuma punya termination_reasons.view → cuma 1 tab.
        $popAdmin = User::factory()->create(['role_id' => Role::where('code', 'pop_admin')->value('id')]);
        $this->actingAs($popAdmin)->get(route('master.termination-reasons.index'))
            ->assertOk()
            ->assertDontSee(route('master.cancel-categories.index'), false)
            ->assertDontSee(route('master.package-change-categories.index'), false);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function rejectedCustomer(array $attributes = []): Customer
    {
        static $n = 0;
        $n++;
        $pop = Pop::firstOrCreate(['code' => 'POP-KTG'], ['name' => 'Region Kategori', 'type' => 'cabang', 'status' => 'active']);

        $admin = auth()->user();
        if ($admin && ! UserRoleScope::where('user_id', $admin->id)->exists()) {
            UserRoleScope::create(['user_id' => $admin->id, 'role_id' => $admin->role_id, 'scope_type' => 'all_pop']);
        }

        return Customer::create(array_merge([
            'customer_code' => 'C-KTG-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT),
            'full_name' => 'Pelanggan Kategori '.$n,
            'primary_phone' => '0812000000'.$n,
            'registration_date' => '2026-10-05 09:00:00',
            'rejected_at' => '2026-10-06 09:00:00',
            'pop_id' => $pop->id,
            'status' => WorkflowTransition::REJECTED->value,
        ], $attributes));
    }
}
