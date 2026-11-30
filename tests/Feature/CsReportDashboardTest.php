<?php

namespace Tests\Feature;

use App\Enums\PackageChangeRequestStatus;
use App\Enums\WorkflowTransition;
use App\Models\Customer;
use App\Models\CustomerAcquisition;
use App\Models\CustomerDevice;
use App\Models\CustomerPackageChange;
use App\Models\CustomerService;
use App\Models\CustomerTerminationReason;
use App\Models\InternetPackage;
use App\Models\PackageChangeCategory;
use App\Models\PackageChangeRequest;
use App\Models\Pop;
use App\Models\RegistrationCancelCategory;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Dashboard Laporan CS (template Report-CS 2026.xlsx) — angka diturunkan
 * dari data sistem, lihat peta sumber di CsReportService.
 */
class CsReportDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Pop $popA;

    private Pop $popB;

    private InternetPackage $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->popA = Pop::factory()->create(['type' => 'cabang', 'name' => 'Siman']);
        $this->popB = Pop::factory()->create(['type' => 'cabang', 'name' => 'Jetis']);
        $this->package = InternetPackage::create([
            'package_code' => 'NET138',
            'name' => 'Net138',
            'category' => 'Paket Rumahan',
            'package_group' => 'Net',
            'bandwidth_label' => '35 Mbps',
            'monthly_price' => 138000,
            'is_active' => true,
        ]);
    }

    private function customer(Pop $pop, array $attributes = [], float $price = 138000, float $bill = 153180): Customer
    {
        $customer = Customer::factory()->create(array_merge([
            'pop_id' => $pop->id,
            'status' => WorkflowTransition::ACTIVE->value,
            'registration_date' => '2026-09-01 10:00:00',
        ], $attributes));

        CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $this->package->id,
            'package_name_snapshot' => 'Net138',
            'monthly_price' => $price,
            'total_monthly_bill' => $bill,
            'service_status' => 'aktif',
        ]);

        return $customer;
    }

    private function acquire(Customer $customer, string $verifiedAt): void
    {
        CustomerAcquisition::create([
            'customer_id' => $customer->id,
            'periode' => substr($verifiedAt, 0, 7),
            'verified_at' => $verifiedAt,
        ]);
    }

    private function statusLog(Customer $customer, string $from, string $to, string $at, ?string $note = null, ?int $changedBy = null): void
    {
        DB::table('customer_status_logs')->insert([
            'customer_id' => $customer->id,
            'from_status' => $from,
            'to_status' => $to,
            'changed_by' => $changedBy,
            'note' => $note,
            'created_at' => $at,
        ]);
    }

    private function packageChange(Customer $customer, float $old, float $new, string $date): void
    {
        CustomerPackageChange::create([
            'customer_id' => $customer->id,
            'customer_service_id' => $customer->customerService->id,
            'old_internet_package_id' => $this->package->id,
            'new_internet_package_id' => $this->package->id,
            'old_monthly_price' => $old,
            'new_monthly_price' => $new,
            'billing_period' => substr($date, 0, 7),
            'effective_date' => $date,
            'days_in_period' => 31,
            'days_old_used' => 9,
            'days_new_used' => 22,
            'prorate_old_amount' => 0,
            'prorate_new_amount' => 0,
            'total_recomputed' => 0,
            'previously_paid' => 0,
        ]);
    }

    private function userWithRole(string $code): User
    {
        $role = Role::where('code', $code)->firstOrFail();

        return User::factory()->create(['status' => 'active', 'role_id' => $role->id]);
    }

    #[Test]
    public function laporan_bulanan_menghitung_psb_omset_sumber_olt_dan_paket(): void
    {
        $sales = $this->userWithRole('sales');

        $this->acquire($this->customer($this->popA, [], 110000), '2026-10-05 09:00:00');
        $this->acquire($this->customer($this->popA, ['sales_user_id' => $sales->id], 138000), '2026-10-06 09:00:00');
        $this->acquire($this->customer($this->popB, [], 138000), '2026-10-07 09:00:00');
        // Bulan lain — tidak ikut.
        $this->acquire($this->customer($this->popB, [], 150000), '2026-09-30 09:00:00');

        $this->loginAsAdmin();
        $response = $this->get(route('reports.cs.index', ['period' => '2026-10']));

        $response->assertOk();
        $response->assertViewHas('report', function (array $report) use ($sales) {
            $psb = $report['psb'];

            return $psb['total'] === 3
                && $psb['omset'] === 386000.0
                && $psb['by_source']->all() === ['CS' => 2, $sales->name => 1]
                && $psb['by_olt']->all() === ['Siman' => 2, 'Jetis' => 1]
                && $psb['by_package']->pluck('total', 'label')->all() === ['Rp110.000' => 1, 'Rp138.000' => 2];
        });
        $response->assertSee('Rp386.000');
    }

    #[Test]
    public function registrasi_dan_pelanggan_gagal_dengan_tahap_alasan_penolak_tanpa_leads(): void
    {
        $this->customer($this->popA, ['status' => WorkflowTransition::ACTIVE->value, 'registration_date' => '2026-10-02 08:00:00']);
        $this->customer($this->popB, ['status' => WorkflowTransition::WAITING_SURVEY->value, 'registration_date' => '2026-10-04 08:00:00', 'full_name' => 'Calon Menunggu']);

        $penolak = User::factory()->create(['name' => 'NOC Penolak']);
        $gagalSurvey = $this->customer($this->popA, ['status' => WorkflowTransition::REJECTED->value, 'registration_date' => '2026-10-03 08:00:00', 'rejected_at' => '2026-10-06 10:00:00', 'full_name' => 'Gagal Survey']);
        $this->statusLog($gagalSurvey, 'registered', 'waiting_survey', '2026-10-03 09:00:00', 'Masuk antrean survey');
        $this->statusLog($gagalSurvey, 'survey_in_progress', 'rejected', '2026-10-06 10:00:00', 'Tidak ada tiang', $penolak->id);

        $gagalVerifikasi = $this->customer($this->popA, ['status' => WorkflowTransition::REJECTED->value, 'registration_date' => '2026-10-05 08:00:00', 'rejected_at' => '2026-10-07 10:00:00', 'full_name' => 'Gagal Verifikasi']);
        $this->statusLog($gagalVerifikasi, 'registered', 'rejected', '2026-10-07 10:00:00', 'Ditolak: Data KTP tidak valid');

        // Pernah ditolak saat instalasi, dipulihkan, lalu ditolak lagi di verifikasi admin → yang berlaku penolakan TERAKHIR.
        $gagalAdmin = $this->customer($this->popA, ['status' => WorkflowTransition::REJECTED->value, 'registration_date' => '2026-10-06 08:00:00', 'rejected_at' => '2026-10-10 10:00:00']);

        // Daftar September, gagal Oktober → masuk Pelanggan Gagal OKTOBER, bukan Registration Oktober.
        $gagalLintasBulan = $this->customer($this->popA, ['status' => WorkflowTransition::REJECTED->value, 'registration_date' => '2026-09-20 08:00:00', 'rejected_at' => '2026-10-12 10:00:00', 'full_name' => 'Gagal Lintas Bulan']);
        $this->statusLog($gagalLintasBulan, 'waiting_acc', 'rejected', '2026-10-12 10:00:00', 'Biaya tarikan mahal');
        // Daftar Oktober, gagal November → Registration Oktober Cancelled, tapi BUKAN Pelanggan Gagal Oktober.
        $this->customer($this->popA, ['status' => WorkflowTransition::REJECTED->value, 'registration_date' => '2026-10-20 08:00:00', 'rejected_at' => '2026-11-02 10:00:00', 'full_name' => 'Gagal November']);
        $this->statusLog($gagalAdmin, 'installation_in_progress', 'rejected', '2026-10-08 10:00:00', 'Alasan lama');
        $this->statusLog($gagalAdmin, 'rejected', 'installed', '2026-10-09 10:00:00');
        $this->statusLog($gagalAdmin, 'verification_admin', 'rejected', '2026-10-10 10:00:00', 'Dokumen kurang');

        $this->loginAsAdmin();
        $response = $this->get(route('reports.cs.index', ['period' => '2026-10']));

        $response->assertOk();
        $response->assertViewHas('report', function (array $r) {
            $rows = $r['failed']['rows']->keyBy('name');

            return ! isset($r['leads'])
                && $r['registration']['total'] === 6
                && $r['registration']['completed'] === 2
                && $r['registration']['cancelled'] === 4
                && $r['failed']['total'] === 4
                && ! $rows->has('Gagal November')
                && $rows['Gagal Lintas Bulan']['failed_stage'] === 'ACC'
                && $r['failed']['by_stage']->all() === ['Verifikasi Registrasi' => 1, 'Survey' => 1, 'ACC' => 1, 'Instalasi' => 0, 'Verifikasi Admin' => 1]
                && $rows['Gagal Survey']['failed_stage'] === 'Survey'
                && $rows['Gagal Survey']['failed_reason'] === 'Tidak ada tiang'
                && $rows['Gagal Survey']['failed_by'] === 'NOC Penolak'
                && $rows['Gagal Survey']['failed_at']->format('Y-m-d') === '2026-10-06'
                // Awalan "Ditolak: " dari CustomerVerificationController dibuang.
                && $rows['Gagal Verifikasi']['failed_reason'] === 'Data KTP tidak valid';
        });
        $response->assertSee('Tidak ada tiang');
        $response->assertSee('Dokumen kurang');
        $response->assertDontSee('Alasan lama');
        $response->assertDontSee('Leads Client');
        $response->assertDontSee('Calon Menunggu');
    }

    #[Test]
    public function deactivation_dismantling_reactivation_dan_ganti_paket(): void
    {
        $finansial = CustomerTerminationReason::create(['name' => 'Finansial / Pembayaran']);

        $retrieved = $this->customer($this->popA, [
            'status' => WorkflowTransition::TERMINATED->value,
            'terminated_at' => '2026-10-10 10:00:00',
            'termination_reason_id' => $finansial->id,
        ], 138000, 100000);
        CustomerDevice::create(['customer_id' => $retrieved->id, 'device_type' => 'ONT', 'device_retrieved_at' => '2026-10-12 10:00:00']);

        $this->customer($this->popB, [
            'status' => WorkflowTransition::TERMINATED->value,
            'terminated_at' => '2026-10-11 10:00:00',
        ], 138000, 50000);

        $back = $this->customer($this->popA, ['status' => WorkflowTransition::ACTIVE->value], 138000, 75000);
        $this->statusLog($back, 'terminated', 'active', '2026-10-15 10:00:00');

        $changing = $this->customer($this->popB);
        $this->packageChange($changing, 138000, 198000, '2026-10-01');
        $this->packageChange($changing, 198000, 110000, '2026-10-20');

        $this->loginAsAdmin();
        $response = $this->get(route('reports.cs.index', ['period' => '2026-10']));

        $response->assertOk();
        $response->assertViewHas('report', fn (array $r) => $r['deactivation']['total'] === 2
            && $r['deactivation']['revenue_loss'] === 150000.0
            && $r['deactivation']['by_reason']->all() === ['Finansial / Pembayaran' => 1, 'Tanpa Alasan' => 1]
            && $r['dismantling']['retrieved'] === 1
            && $r['dismantling']['not_retrieved'] === 1
            && $r['reactivation']['total'] === 1
            && $r['reactivation']['recovered_revenue'] === 75000.0
            && $r['package_change']['upgrade'] === 1
            && $r['package_change']['downgrade'] === 1
            && $r['package_change']['downgrade_by_olt']->all() === ['Jetis' => 1]);
    }

    #[Test]
    public function pelanggan_legacy_langganan_lagi_tidak_terhitung_psb(): void
    {
        // Legacy tanpa akuisisi → reactivate → observer bikin akuisisi baru.
        $legacy = $this->customer($this->popA, ['status' => WorkflowTransition::ACTIVE->value]);
        $this->statusLog($legacy, 'terminated', 'active', '2026-10-15 10:00:00');
        $this->acquire($legacy, '2026-10-15 10:00:00');

        $this->loginAsAdmin();
        $response = $this->get(route('reports.cs.index', ['period' => '2026-10']));

        $response->assertViewHas('report', fn (array $r) => $r['psb']['total'] === 0
            && $r['reactivation']['total'] === 1);
    }

    #[Test]
    public function laporan_semester_menghitung_per_bulan_dan_pertumbuhan(): void
    {
        foreach (['2026-01-10', '2026-01-11', '2026-06-10', '2026-06-11', '2026-06-12'] as $date) {
            $this->acquire($this->customer($this->popA), $date.' 09:00:00');
        }
        $this->acquire($this->customer($this->popB), '2026-07-01 09:00:00'); // semester 2

        $this->loginAsAdmin();
        $response = $this->get(route('reports.cs.index', ['mode' => 'semester', 'year' => 2026, 'semester' => 1]));

        $response->assertOk();
        $response->assertViewHas('report', function (array $r) {
            $install = $r['install'];

            return $install['total'] === 5
                && $install['per_month'][1] === 2
                && $install['per_month'][6] === 3
                && $install['best_month'] === 'Juni'
                && $install['top_branch'] === 'Siman'
                && abs($install['growth'] - 0.5) < 0.0001
                && $install['growth_per_month']['Februari - Januari'] === -1.0
                && $install['growth_per_month']['Maret - Februari'] === null;
        });
        $response->assertSee('BUSINESS PERFORMANCE DASHBOARD');
    }

    #[Test]
    public function pop_scope_membatasi_data_dan_filter_pop_luar_scope_ditolak(): void
    {
        $this->acquire($this->customer($this->popA), '2026-10-05 09:00:00');
        $this->acquire($this->customer($this->popB), '2026-10-05 09:00:00');

        $cs = $this->userWithRole('customer_service');
        UserRoleScope::create([
            'user_id' => $cs->id,
            'role_id' => $cs->role_id,
            'scope_type' => 'selected_pop',
        ])->targets()->create(['pop_id' => $this->popA->id]);

        $this->actingAs($cs);

        $this->get(route('reports.cs.index', ['period' => '2026-10']))
            ->assertOk()
            ->assertViewHas('report', fn (array $r) => $r['psb']['total'] === 1
                && $r['psb']['by_olt']->all() === ['Siman' => 1]);

        $this->get(route('reports.cs.index', ['period' => '2026-10', 'pop_id' => $this->popB->id]))
            ->assertForbidden();
    }

    #[Test]
    public function cs_mengisi_kategori_cancel_dan_grafik_kategori_cancel_terisi(): void
    {
        $rejected = $this->customer($this->popA, ['status' => WorkflowTransition::REJECTED->value, 'registration_date' => '2026-10-03 08:00:00', 'rejected_at' => '2026-10-05 08:00:00']);
        $this->customer($this->popA, ['status' => WorkflowTransition::REJECTED->value, 'registration_date' => '2026-10-04 08:00:00', 'rejected_at' => '2026-10-06 08:00:00']);

        $cs = $this->userWithRole('customer_service');
        UserRoleScope::create(['user_id' => $cs->id, 'role_id' => $cs->role_id, 'scope_type' => 'all_pop']);
        $this->actingAs($cs);

        $kompetitor = RegistrationCancelCategory::firstWhere('name', 'Kompetitor/Pasang Provider Lain');

        $this->put(route('reports.cs.cancel-category', $rejected->id), [
            'cancel_category_id' => $kompetitor->id,
            'period' => '2026-10',
        ])->assertRedirect(route('reports.cs.index', ['mode' => 'monthly', 'period' => '2026-10']));

        $this->assertSame($kompetitor->id, $rejected->fresh()->cancel_category_id);

        $this->get(route('reports.cs.index', ['period' => '2026-10']))
            ->assertOk()
            ->assertViewHas('report', fn (array $r) => $r['failed']['by_cancel_category']['Pemasangan Lama'] === 0
                && $r['failed']['by_cancel_category']->filter()->all() === [
                    'Kompetitor/Pasang Provider Lain' => 1,
                    'Belum Dikategorikan' => 1,
                ]);
    }

    #[Test]
    public function kategori_cancel_ditolak_untuk_pelanggan_belum_cancel_luar_scope_atau_tanpa_izin(): void
    {
        $active = $this->customer($this->popA, ['status' => WorkflowTransition::ACTIVE->value]);
        $otherPop = $this->customer($this->popB, ['status' => WorkflowTransition::REJECTED->value]);
        $payload = ['cancel_category_id' => RegistrationCancelCategory::firstWhere('name', 'Tidak Tercover')->id];

        $cs = $this->userWithRole('customer_service');
        UserRoleScope::create([
            'user_id' => $cs->id,
            'role_id' => $cs->role_id,
            'scope_type' => 'selected_pop',
        ])->targets()->create(['pop_id' => $this->popA->id]);
        $this->actingAs($cs);

        $this->put(route('reports.cs.cancel-category', $active->id), $payload)->assertStatus(422);
        $this->put(route('reports.cs.cancel-category', $otherPop->id), $payload)->assertNotFound();
        $this->assertNull($otherPop->fresh()->cancel_category_id);

        // Atasan cuma boleh melihat laporan, tidak mengisi kategori.
        $this->actingAs($this->userWithRole('atasan'));
        $this->put(route('reports.cs.cancel-category', $otherPop->id), $payload)->assertForbidden();
    }

    #[Test]
    public function ganti_paket_langsung_tercatat_dengan_kategori_dan_masuk_laporan(): void
    {
        $customer = $this->customer($this->popA);
        $paketMurah = InternetPackage::create([
            'package_code' => 'NET110',
            'name' => 'Net110',
            'category' => 'Paket Rumahan',
            'package_group' => 'Net',
            'bandwidth_label' => '25 Mbps',
            'monthly_price' => 110000,
            'is_active' => true,
        ]);

        $this->loginAsAdmin();

        // Kategori wajib.
        $this->put(route('customers.package.update', $customer), ['internet_package_id' => $paketMurah->id])
            ->assertSessionHasErrors('category_id');

        $this->put(route('customers.package.update', $customer), [
            'internet_package_id' => $paketMurah->id,
            'category_id' => PackageChangeCategory::firstWhere('name', 'Finansial')->id,
        ])->assertSessionHasNoErrors();

        $record = PackageChangeRequest::query()->where('customer_id', $customer->id)->sole();
        $this->assertSame(PackageChangeRequestStatus::DIEKSEKUSI, $record->status);
        $this->assertSame('Finansial', $record->category->name);
        $this->assertNull($record->pending_slot);

        $this->get(route('reports.cs.index', ['period' => now()->format('Y-m')]))
            ->assertOk()
            ->assertViewHas('report', fn (array $r) => $r['package_change']['downgrade'] === 1
                && $r['package_change']['by_category']['Finansial'] === 1
                && $r['package_change']['adoption']->all() === ['Net110' => 1]);
    }

    #[Test]
    public function jejak_prorata_yang_sudah_tertaut_request_tidak_dihitung_dobel(): void
    {
        $customer = $this->customer($this->popA);
        $this->packageChange($customer, 138000, 198000, '2026-10-10');
        $change = CustomerPackageChange::query()->sole();

        PackageChangeRequest::create([
            'customer_id' => $customer->id,
            'customer_service_id' => $customer->customerService->id,
            'pop_id' => $this->popA->id,
            'from_package_id' => $this->package->id,
            'to_package_id' => $this->package->id,
            'from_monthly_price' => 138000,
            'to_monthly_price' => 198000,
            'category_id' => PackageChangeCategory::firstWhere('name', 'Pemakaian Banyak')->id,
            'status' => PackageChangeRequestStatus::DIEKSEKUSI,
            'requested_by' => User::factory()->create()->id,
            'requested_at' => '2026-10-09 09:00:00',
            'handled_at' => '2026-10-10 09:00:00',
            'customer_package_change_id' => $change->id,
        ]);

        $this->loginAsAdmin();
        $this->get(route('reports.cs.index', ['period' => '2026-10']))
            ->assertViewHas('report', fn (array $r) => $r['package_change']['upgrade'] === 1
                && $r['package_change']['by_category']['Pemakaian Banyak'] === 1
                && ! isset($r['package_change']['by_category']['Tanpa Kategori']));
    }

    #[Test]
    public function laporan_semester_menampilkan_paragraf_analisis(): void
    {
        $this->acquire($this->customer($this->popA, [], 138000), '2026-01-10 09:00:00');
        $this->acquire($this->customer($this->popA, [], 138000), '2026-05-10 09:00:00');
        $this->acquire($this->customer($this->popB, [], 150000), '2026-05-11 09:00:00');

        $this->loginAsAdmin();
        $response = $this->get(route('reports.cs.index', ['mode' => 'semester', 'year' => 2026, 'semester' => 1]));

        $response->assertOk();
        $response->assertSee('Pencapaian tertinggi terdapat pada Mei dengan 2 pemasangan');
        $response->assertSee('Cabang Siman memiliki kontribusi pemasangan terbesar, yaitu 2 client');
        $response->assertSee('Paket Rp138.000 mendominasi dengan 2 client');
    }

    #[Test]
    public function role_tanpa_permission_ditolak(): void
    {
        $this->actingAs($this->userWithRole('teknisi'));

        $this->get(route('reports.cs.index'))->assertForbidden();
    }
}
