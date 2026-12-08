<?php

namespace Tests\Feature;

use App\Enums\FopTaskPriority;
use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\CustomerSurvey;
use App\Models\FopTask;
use App\Models\InternetPackage;
use App\Models\PackageSlaSetting;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Angka overdue dashboard FOP menghitung PELANGGAN yang menunggu, bukan cuma
 * yang sudah punya Task FOP — task pemasangan baru lahir setelah diproses ke
 * tim, jadi yang tertahan di tahap sebelumnya justru yang paling perlu tampak.
 */
class DashboardFopOverdueTanpaFopTaskTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-08 09:00:00');

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->pop = $this->pop('A');
        $this->owner = $this->user('owner', ScopeType::ALL_POP);
    }

    private function pop(string $suffix): Pop
    {
        return Pop::create([
            'name' => 'POP '.$suffix, 'code' => 'POP-'.$suffix, 'type' => 'branch',
            'address' => 'Alamat', 'status' => 'active',
        ]);
    }

    private function user(string $roleCode, ScopeType $scope, ?Pop $only = null): User
    {
        $role = Role::where('code', $roleCode)->first();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $roleScope = $user->roleScopes()->create(['role_id' => $role->id, 'scope_type' => $scope->value]);

        if ($only) {
            $roleScope->targets()->create(['pop_id' => $only->id]);
        }

        return $user;
    }

    private function customer(string $status, string $registeredAt = '2026-11-01 08:00:00', ?Pop $pop = null): Customer
    {
        $customer = Customer::factory()->create(['pop_id' => ($pop ?? $this->pop)->id, 'status' => $status]);
        DB::table('customers')->where('id', $customer->id)->update(['status' => $status, 'created_at' => $registeredAt]);

        return $customer->fresh();
    }

    private function surveyDone(Customer $customer, string $completedAt, ?string $requestDate = null): Customer
    {
        static $seq = 0;
        $seq++;

        Task::create([
            'task_number' => 'TASK-OVD-'.$seq,
            'pop_id' => $customer->pop_id,
            'customer_id' => $customer->id,
            'task_type' => TaskType::SURVEY->value,
            'title' => 'Survey',
            'status' => TaskStatus::SELESAI->value,
            'completed_at' => $completedAt,
            'created_by' => $this->owner->id,
            'updated_by' => $this->owner->id,
        ]);
        $this->surveyRecord($customer, $requestDate);

        return $customer;
    }

    private function surveyRecord(Customer $customer, ?string $requestDate): void
    {
        CustomerSurvey::create([
            'customer_id' => $customer->id,
            'survey_status' => 'completed',
            'nearest_odp' => 'ODP-01',
            'cable_estimation_meter' => 50,
            'requested_installation_date' => $requestDate,
        ]);
    }

    private function fopTask(Customer $customer, TaskType $type, array $overrides = []): FopTask
    {
        static $seq = 0;
        $seq++;

        return FopTask::create(array_merge([
            'task_number' => 'TFOP-OVD-'.$seq,
            'task_date' => now(),
            'category' => $type->value,
            'tugas' => 'Uji',
            'pop_id' => $customer->pop_id,
            'customer_id' => $customer->id,
            'status' => TaskStatus::DRAFT->value,
            'priority' => FopTaskPriority::MEDIUM->value,
        ], $overrides));
    }

    /**
     * @return array{overdue_survey: int, overdue_installation: int}
     */
    private function stats(?User $user = null): array
    {
        Cache::flush();

        return $this->actingAs($user ?? $this->owner)->get(route('fop.dashboard'))->assertOk()->viewData('stats');
    }

    #[Test]
    public function pelanggan_tertahan_sebelum_ada_task_fop_tetap_terhitung_overdue(): void
    {
        foreach (['waiting_acc', 'surveyed', 'waiting_installation', 'verification_admin'] as $status) {
            $this->surveyDone($this->customer($status), '2026-12-03 10:00:00');
        }
        // Survey baru selesai 2 hari lalu: batas 3 hari belum lewat.
        $this->surveyDone($this->customer('waiting_acc'), '2026-12-06 10:00:00');

        $this->assertSame(4, $this->stats()['overdue_installation']);
    }

    #[Test]
    public function tanggal_permintaan_yang_belum_tiba_tidak_dihitung_overdue(): void
    {
        $this->surveyDone($this->customer('waiting_acc'), '2026-12-01 10:00:00', '2026-12-16');
        // Hari ini hari janjinya: batasnya baru lewat tengah malam.
        $this->surveyDone($this->customer('surveyed'), '2026-12-01 10:00:00', '2026-12-08');
        // Minta tanggal 06, SLA 3 hari: 08 masih hari terakhir.
        $this->surveyDone($this->customer('waiting_acc'), '2026-12-01 10:00:00', '2026-12-06');
        // Pembanding: minta tanggal 05, habis di 07 — walau survey baru kemarin.
        $this->surveyDone($this->customer('waiting_acc'), '2026-12-07 08:00:00', '2026-12-05');

        $this->assertSame(1, $this->stats()['overdue_installation']);
    }

    #[Test]
    public function tanpa_task_fop_lama_sla_setelah_tanggal_permintaan_ikut_paket(): void
    {
        $package = InternetPackage::create([
            'package_code' => 'PKG-OVD', 'name' => 'Paket Uji', 'category' => 'Home',
            'package_group' => 'Broadband', 'bandwidth_label' => '20 Mbps',
            'monthly_price' => 150000, 'is_active' => true,
        ]);
        PackageSlaSetting::create([
            'internet_package_id' => $package->id, 'task_type' => TaskType::PEMASANGAN->value,
            'sla_duration' => 5, 'sla_unit' => 'day', 'is_active' => true,
        ]);
        $customer = $this->surveyDone($this->customer('waiting_acc'), '2026-12-01 10:00:00', '2026-12-04');
        $customer->forceFill(['internet_package_id' => $package->id])->saveQuietly();

        // 04 + 5 hari: terakhir 08. Dengan default 3 hari sudah dianggap telat.
        $this->assertSame(0, $this->stats()['overdue_installation']);

        Carbon::setTestNow('2026-12-09 00:30:00');
        $this->assertSame(1, $this->stats()['overdue_installation']);
    }

    #[Test]
    public function task_fop_yang_sudah_selesai_tidak_menyembunyikan_pelanggan_menunggu_verifikasi(): void
    {
        $customer = $this->surveyDone($this->customer('verification_admin'), '2026-12-01 10:00:00');
        $this->fopTask($customer, TaskType::PEMASANGAN, ['status' => TaskStatus::SELESAI->value]);

        $this->assertSame(1, $this->stats()['overdue_installation']);
    }

    #[Test]
    public function pelanggan_ber_task_fop_dinilai_sekali_memakai_batas_task_nya(): void
    {
        // Survey lama, tapi task FOP-nya berjanji tanggal 16: belum overdue.
        $promised = $this->surveyDone($this->customer('waiting_installation'), '2026-12-01 10:00:00');
        $this->fopTask($promised, TaskType::PEMASANGAN, ['client_request_date' => '2026-12-16']);

        // Dua task terbuka yang sama-sama lewat: pelanggannya tetap satu.
        $late = $this->surveyDone($this->customer('waiting_installation'), '2026-12-01 10:00:00');
        $this->fopTask($late, TaskType::PEMASANGAN);
        $this->fopTask($late, TaskType::PEMASANGAN);

        $this->assertSame(1, $this->stats()['overdue_installation']);
    }

    #[Test]
    public function task_fop_basi_milik_pelanggan_di_luar_antrean_tidak_dihitung(): void
    {
        $customer = $this->surveyDone($this->customer('active'), '2026-12-01 10:00:00');
        $this->fopTask($customer, TaskType::PEMASANGAN);

        $this->assertSame(0, $this->stats()['overdue_installation']);
    }

    #[Test]
    public function antrean_survey_tanpa_task_fop_terhitung_dan_tidak_terpengaruh_tanggal_pemasangan(): void
    {
        // Tanggal permintaan di data registrasi adalah tanggal PEMASANGAN.
        $this->surveyRecord($this->customer('waiting_survey', '2026-12-06 08:00:00'), '2026-12-20');
        $this->customer('waiting_survey', '2026-12-08 07:00:00');

        $this->assertSame(1, $this->stats()['overdue_survey']);
    }

    #[Test]
    public function hitungan_overdue_hanya_untuk_cabang_dalam_scope_user(): void
    {
        $other = $this->pop('B');
        $this->surveyDone($this->customer('waiting_acc'), '2026-12-01 10:00:00');
        $this->surveyDone($this->customer('waiting_acc', pop: $other), '2026-12-01 10:00:00');
        $this->customer('waiting_survey', pop: $other);

        $stats = $this->stats($this->user('fop', ScopeType::SELECTED_POP, $this->pop));

        $this->assertSame(1, $stats['overdue_installation']);
        $this->assertSame(0, $stats['overdue_survey']);
    }
}
