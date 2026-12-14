<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Services\EffectiveAccessService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1. Ikon mata di antrean Survey/Pemasangan membuka detail BACA-SAJA, tanpa perlu izin validasi.
 * 2. Tombol Mulai / Start Proses / Lapor hanya tampil untuk anggota tim yang mengerjakan.
 */
class FieldworkDetailAndActionsTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '081234500999';

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->pop = Pop::create([
            'code' => 'SMN-FDA',
            'pop_code' => 'FDA',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Field Detail Test',
            'type' => 'cabang',
            'status' => 'active',
        ]);
    }

    /**
     * @param  list<string>  $permissionCodes
     */
    private function makeUser(array $permissionCodes, string $roleCode = 'teknisi'): User
    {
        $role = Role::create(['name' => 'Peran '.uniqid(), 'code' => 'tes_'.uniqid(), 'is_system' => false]);
        $role->permissions()->sync(Permission::whereIn('code', $permissionCodes)->pluck('id')->all());

        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        UserRoleScope::create(['user_id' => $user->id, 'role_id' => $role->id, 'scope_type' => 'all_pop']);
        app(EffectiveAccessService::class)->clearCache($user);

        return $user;
    }

    private function makeCustomer(string $status, string $name): Customer
    {
        return Customer::create([
            'customer_code' => 'FDA-'.rand(10000, 99999),
            'full_name' => $name,
            'primary_phone' => self::PHONE,
            'status' => $status,
            'pop_id' => $this->pop->id,
            'data_completeness_status' => 'draft',
            'registration_date' => now(),
        ]);
    }

    private function assignTask(Customer $customer, TaskType $type, User $member, TaskStatus $status = TaskStatus::TERJADWAL): void
    {
        $task = Task::create([
            'task_number' => 'TASK-FDA-'.rand(10000, 99999),
            'customer_id' => $customer->id,
            'pop_id' => $this->pop->id,
            'task_type' => $type->value,
            'title' => 'Task tes',
            'status' => $status->value,
            'scheduled_at' => now()->subHour(),
            'created_by' => $member->id,
            'updated_by' => $member->id,
        ]);

        $task->teamMembers()->create(['user_id' => $member->id, 'role_in_task' => 'lead']);
    }

    // ── 1. Detail baca-saja ────────────────────────────────────────

    #[Test]
    public function role_with_survey_view_can_open_read_only_field_detail_without_validation_permission(): void
    {
        $fop = $this->makeUser(['customers.detail.survey.view']);
        $customer = $this->makeCustomer('waiting_survey', 'Pelanggan Lihat Saja');

        $this->actingAs($fop)
            ->get(route('customers.field-detail', $customer))
            ->assertOk()
            ->assertSee('Pelanggan Lihat Saja')
            ->assertSee('Mode baca saja')
            ->assertDontSee(self::PHONE);
    }

    #[Test]
    public function role_without_field_permissions_cannot_open_field_detail(): void
    {
        $sales = $this->makeUser(['customers.view']);
        $customer = $this->makeCustomer('waiting_survey', 'Pelanggan Ditolak');

        $this->actingAs($sales)
            ->get(route('customers.field-detail', $customer))
            ->assertForbidden();
    }

    #[Test]
    public function survey_queue_eye_icon_points_to_read_only_detail_for_role_without_validation(): void
    {
        $fop = $this->makeUser(['customers.detail.survey.view']);
        $customer = $this->makeCustomer('waiting_survey', 'Pelanggan Antrean FOP');

        $this->actingAs($fop)
            ->get(route('surveys.queue'))
            ->assertOk()
            ->assertSee(route('customers.field-detail', $customer), false)
            ->assertDontSee('Mulai Survey');
    }

    // ── 2. Tombol Mulai hanya untuk anggota tim ────────────────────

    #[Test]
    public function survey_start_button_is_hidden_from_non_team_member_with_update_permission(): void
    {
        $cs = $this->makeUser(['customers.detail.survey.view', 'customers.detail.survey.update']);
        $customer = $this->makeCustomer('waiting_survey', 'Pelanggan Tanpa Tim');

        $this->actingAs($cs)
            ->get(route('surveys.queue'))
            ->assertOk()
            ->assertDontSee(route('customers.survey.start', $customer), false)
            ->assertDontSee('Mulai Survey');
    }

    #[Test]
    public function survey_start_button_is_shown_to_scheduled_team_member(): void
    {
        $teknisi = $this->makeUser(['customers.detail.survey.view', 'customers.detail.survey.update']);
        $customer = $this->makeCustomer('waiting_survey', 'Pelanggan Tim Survey');
        $this->assignTask($customer, TaskType::SURVEY, $teknisi);

        $this->actingAs($teknisi)
            ->get(route('surveys.queue'))
            ->assertOk()
            ->assertSee(route('customers.survey.start', $customer), false)
            ->assertSee('Mulai Survey');
    }

    #[Test]
    public function installation_start_button_is_hidden_from_non_team_member_but_eye_icon_stays(): void
    {
        $cs = $this->makeUser(['customers.detail.installation.view', 'customers.detail.installation.update']);
        $customer = $this->makeCustomer('waiting_installation', 'Pelanggan Pemasangan CS');

        $this->actingAs($cs)
            ->get(route('verifications.queue'))
            ->assertOk()
            ->assertDontSee(route('customers.installation.start', $customer), false)
            ->assertDontSee('Start Proses')
            ->assertSee(route('customers.field-detail', $customer), false);
    }

    #[Test]
    public function installation_start_button_is_shown_to_scheduled_team_member(): void
    {
        $teknisi = $this->makeUser(['customers.detail.installation.view', 'customers.detail.installation.update']);
        $customer = $this->makeCustomer('waiting_installation', 'Pelanggan Pemasangan Tim');
        $this->assignTask($customer, TaskType::PEMASANGAN, $teknisi);

        $this->actingAs($teknisi)
            ->get(route('verifications.queue'))
            ->assertOk()
            ->assertSee(route('customers.installation.start', $customer), false)
            ->assertSee('Start Proses');
    }

    #[Test]
    public function survey_report_link_is_hidden_from_non_member_while_in_progress(): void
    {
        $cs = $this->makeUser(['customers.detail.survey.view', 'customers.detail.survey.update']);
        $customer = $this->makeCustomer('survey_in_progress', 'Pelanggan Lapor CS');

        $this->actingAs($cs)
            ->get(route('surveys.queue'))
            ->assertOk()
            ->assertDontSee(route('customers.survey.report', $customer), false)
            ->assertDontSee('Lapor Data');
    }

    /**
     * Bug: ikon Detail muncul dua kali di antrean Verifikasi & Pemasangan (satu dari blok
     * else, satu lagi dari region installation). Satu pelanggan = satu ikon Detail.
     */
    #[Test]
    public function verification_queue_renders_single_detail_icon_per_customer(): void
    {
        $cs = $this->makeUser(['customers.detail.installation.view', 'customers.detail.installation.update']);
        $customer = $this->makeCustomer('waiting_installation', 'Pelanggan Satu Ikon');

        $html = $this->actingAs($cs)
            ->get(route('verifications.queue'))
            ->assertOk()
            ->getContent();

        // Tabel (desktop) dan kartu (mobile) dirender berdampingan lalu dipisah CSS per
        // breakpoint — jadi cek satu ikon per layout, bukan total di seluruh HTML.
        $href = 'href="'.route('customers.field-detail', $customer).'"';
        $tableStart = strpos($html, 'hidden @min-[52rem]:block');
        $cardStart = strpos($html, '@min-[52rem]:hidden p-3');
        $this->assertNotFalse($tableStart);
        $this->assertNotFalse($cardStart);

        $this->assertSame(1, substr_count(substr($html, $tableStart, $cardStart - $tableStart), $href));
        $this->assertSame(1, substr_count(substr($html, $cardStart), $href));
    }
}
