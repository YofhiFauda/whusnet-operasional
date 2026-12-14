<?php

namespace Tests\Feature;

use App\Enums\TaskType;
use App\Models\City;
use App\Models\Customer;
use App\Models\District;
use App\Models\FopTask;
use App\Models\InternetPackage;
use App\Models\Pop;
use App\Models\RegistrationCancelCategory;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Models\Village;
use App\Notifications\AppPushNotification;
use Database\Seeders\ActionSeeder;
use Database\Seeders\CustomerRegistrationVerificationFeatureSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ADHOC-73 — Verifikasi Registrasi oleh Admin/CS. Pelanggan hasil Registrasi
 * (non-Skip-Survey) berhenti di `WorkflowTransition::REGISTERED` TANPA
 * Task/FopTask Survey sampai disetujui di
 * `CustomerRegistrationVerificationController`. Skip Survey tidak
 * tersentuh (dikonfirmasi user) — jalur itu tetap langsung bikin Task
 * PEMASANGAN seperti sebelumnya.
 *
 * Lihat docs/plan/pendaftaran-pelanggan/analisa-verifikasi-registrasi.md.
 */
class CustomerRegistrationVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(CustomerRegistrationVerificationFeatureSeeder::class);
        $this->seed(RolePermissionSeeder::class);
    }

    private function makePackage(): InternetPackage
    {
        return InternetPackage::create([
            'package_code' => 'NET100',
            'name' => 'Net 100',
            'category' => 'Paket Home Broadband',
            'package_group' => 'Net',
            'bandwidth_label' => '100 Mbps',
            'monthly_price' => 150000,
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validRegistrationPayload(int $packageId, int $popId): array
    {
        $city = City::create(['name' => 'Kota Uji '.uniqid()]);
        $district = District::create(['city_id' => $city->id, 'name' => 'Kecamatan Uji']);
        $village = Village::create(['district_id' => $district->id, 'name' => 'Desa Uji']);

        return [
            'full_name' => 'Pelanggan Verifikasi Uji',
            'identity_number' => '1234567890123456',
            'gender' => 'Laki-laki',
            'primary_phone' => '081234567890',
            'registration_date' => now()->toDateString(),
            'pop_id' => $popId,
            'address' => 'Jl. Uji No. 1',
            'city_id' => $city->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'internet_package_id' => $packageId,
            'contract_period_months' => 12,
        ];
    }

    public function test_registrasi_non_skip_survey_tidak_langsung_bikin_task_atau_foptask(): void
    {
        $pop = Pop::factory()->create(['type' => 'cabang']);
        $package = $this->makePackage();
        $this->loginAsAdmin();

        $this->post(route('customers.store'), $this->validRegistrationPayload($package->id, $pop->id))
            ->assertSessionDoesntHaveErrors();

        $customer = Customer::where('internet_package_id', $package->id)->firstOrFail();

        $this->assertSame('registered', $customer->status);
        $this->assertDatabaseMissing('tasks', ['customer_id' => $customer->id]);
        $this->assertDatabaseMissing('fop_tasks', ['customer_id' => $customer->id]);
    }

    public function test_index_verifikasi_registrasi_dapat_dibuka_tanpa_lazy_loading_violation(): void
    {
        $pop = Pop::factory()->create(['type' => 'cabang']);
        $package = $this->makePackage();
        $this->loginAsAdmin();

        Customer::factory()->create([
            'pop_id' => $pop->id,
            'status' => 'registered',
            'internet_package_id' => $package->id,
        ]);
        Customer::factory()->create([
            'pop_id' => $pop->id,
            'status' => 'registered',
            'internet_package_id' => $package->id,
        ]);

        $this->withoutExceptionHandling();
        $response = $this->get(route('customer-registration-verifications.index'));
        $response->assertOk();
    }

    public function test_buka_task_fop_tidak_membuat_foptask_survey_untuk_pelanggan_yang_masih_verifikasi_registrasi(): void
    {
        $pop = Pop::factory()->create(['type' => 'cabang']);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'status' => 'registered']);
        $this->loginAsAdmin();

        // index() menjalankan autoSyncAndCalculatePriority() — dulu jaring
        // pengaman ini ikut memproses status `registered`.
        $this->get(route('fop-tasks.index'))->assertOk();
        $this->get(route('fop.dashboard'))->assertOk();

        $this->assertDatabaseMissing('fop_tasks', ['customer_id' => $customer->id]);
    }

    public function test_antrean_survey_dashboard_fop_tidak_menghitung_pelanggan_verifikasi_registrasi(): void
    {
        $pop = Pop::factory()->create(['type' => 'cabang']);
        Customer::factory()->create(['pop_id' => $pop->id, 'status' => 'registered']);
        $this->loginAsAdmin();

        $response = $this->get(route('fop.dashboard'))->assertOk();

        $this->assertCount(0, $response->viewData('surveyQueue'));
    }

    public function test_approve_membuat_task_dan_foptask_lalu_pindah_ke_waiting_survey(): void
    {
        $pop = Pop::factory()->create(['type' => 'cabang']);
        $package = $this->makePackage();
        $this->loginAsAdmin();

        $this->post(route('customers.store'), $this->validRegistrationPayload($package->id, $pop->id));
        $customer = Customer::where('internet_package_id', $package->id)->firstOrFail();

        $response = $this->put(route('customer-registration-verifications.approve', $customer));

        $response->assertRedirect(route('customer-registration-verifications.index'));
        $customer->refresh();

        $this->assertSame('waiting_survey', $customer->status);
        $this->assertDatabaseHas('tasks', ['customer_id' => $customer->id, 'task_type' => 'SURVEY']);
        $this->assertDatabaseHas('fop_tasks', ['customer_id' => $customer->id, 'category' => 'SURVEY']);
    }

    public function test_reject_memindahkan_status_ke_rejected_tanpa_task_atau_foptask(): void
    {
        $pop = Pop::factory()->create(['type' => 'cabang']);
        $package = $this->makePackage();
        $this->loginAsAdmin();

        $this->post(route('customers.store'), $this->validRegistrationPayload($package->id, $pop->id));
        $customer = Customer::where('internet_package_id', $package->id)->firstOrFail();

        $response = $this->put(route('customer-registration-verifications.reject', $customer), [
            'reason' => 'Data NIK tidak valid.',
            'cancel_category_id' => RegistrationCancelCategory::query()->active()->value('id'),
        ]);

        $response->assertRedirect(route('customer-registration-verifications.index'));
        $customer->refresh();

        $this->assertSame('rejected', $customer->status);
        $this->assertDatabaseMissing('tasks', ['customer_id' => $customer->id]);
        $this->assertDatabaseMissing('fop_tasks', ['customer_id' => $customer->id]);
    }

    public function test_reject_wajib_isi_alasan(): void
    {
        $pop = Pop::factory()->create(['type' => 'cabang']);
        $package = $this->makePackage();
        $this->loginAsAdmin();

        $this->post(route('customers.store'), $this->validRegistrationPayload($package->id, $pop->id));
        $customer = Customer::where('internet_package_id', $package->id)->firstOrFail();

        $response = $this->put(route('customer-registration-verifications.reject', $customer), ['reason' => '']);

        $response->assertSessionHasErrors('reason');
        $this->assertSame('registered', $customer->fresh()->status);
    }

    public function test_skip_survey_tetap_langsung_bikin_task_pemasangan_tanpa_verifikasi(): void
    {
        Storage::fake('public');

        $sales = Role::where('code', 'sales')->firstOrFail();
        $user = User::factory()->create(['status' => 'active', 'role_id' => $sales->id]);
        $pop = Pop::factory()->create(['type' => 'cabang']);
        $package = $this->makePackage();
        $this->actingAs($user);

        $payload = $this->validRegistrationPayload($package->id, $pop->id);
        $payload['skip_survey'] = 1;
        $payload['latitude'] = '-7.5';
        $payload['longitude'] = '111.5';
        $payload['nearest_odp'] = 'ODP-01';
        $payload['cable_estimation_meter'] = 50;
        $payload['difficulty_level'] = 'MUDAH';
        $payload['foto_rumah'] = UploadedFile::fake()->image('rumah.jpg');
        $payload['survey_photo'] = UploadedFile::fake()->image('odp.jpg');

        $this->post(route('customers.store'), $payload)->assertSessionDoesntHaveErrors();

        $customer = Customer::where('internet_package_id', $package->id)->firstOrFail();

        $this->assertSame('waiting_installation', $customer->status);
        $this->assertDatabaseHas('tasks', ['customer_id' => $customer->id, 'task_type' => TaskType::PEMASANGAN->value]);
        $this->assertDatabaseHas('fop_tasks', ['customer_id' => $customer->id, 'category' => TaskType::PEMASANGAN->value]);
    }

    public function test_actor_tanpa_permission_ditolak_403(): void
    {
        $sales = Role::where('code', 'sales')->firstOrFail();
        $user = User::factory()->create(['status' => 'active', 'role_id' => $sales->id]);
        $this->actingAs($user);

        $this->get(route('customer-registration-verifications.index'))->assertForbidden();
    }

    public function test_actor_tanpa_pop_scope_tidak_lihat_pelanggan_pop_lain(): void
    {
        $helpdeskRole = Role::where('code', 'helpdesk')->firstOrFail();
        $helpdesk = User::factory()->create(['status' => 'active', 'role_id' => $helpdeskRole->id]);

        $pop = Pop::factory()->create(['type' => 'cabang']);
        // Dibuat langsung lewat factory (BUKAN via POST customers.store) —
        // POST bakal ninggalin flash "Pelanggan {nama} berhasil ditambahkan"
        // yang nyantol satu request lagi biar keburu ke-assert kebaca
        // assertDontSee di bawah (false positive, bukan bug scope).
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'status' => 'registered']);

        // Helpdesk BELUM diberi UserRoleScope apa pun — deny-by-default
        // (EffectiveAccessService::hasAllPopAccess()), jadi wajib gak lihat
        // pelanggan dari Region mana pun sampai scope-nya diset eksplisit.
        $this->actingAs($helpdesk);

        $this->get(route('customer-registration-verifications.index'))
            ->assertOk()
            ->assertDontSee($customer->full_name);

        $this->get(route('customer-registration-verifications.show', $customer))->assertForbidden();
    }

    /**
     * Sales & Teknisi input pendaftaran dari lapangan — penolakan wajib
     * sampai ke HP mereka (push), bukan cuma lonceng in-app.
     */
    #[DataProvider('pendaftarLapangan')]
    public function test_reject_push_ke_pendaftar_sales_atau_teknisi(string $roleCode): void
    {
        Notification::fake();

        $pop = Pop::factory()->create(['type' => 'cabang']);
        $role = Role::where('code', $roleCode)->firstOrFail();
        $pendaftar = User::factory()->create(['status' => 'active', 'role_id' => $role->id]);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'status' => 'registered', 'created_by' => $pendaftar->id]);

        $this->loginAsAdmin();
        $this->put(route('customer-registration-verifications.reject', $customer), ['reason' => 'Foto KTP buram.', 'cancel_category_id' => RegistrationCancelCategory::query()->active()->value('id')])
            ->assertRedirect(route('customer-registration-verifications.index'));

        Notification::assertSentTo($pendaftar, AppPushNotification::class, function (AppPushNotification $push) use ($customer) {
            return $push->title === 'Registrasi Ditolak: '.$customer->full_name
                && str_contains($push->message, 'Foto KTP buram.')
                && $push->url === route('customers.show', $customer->id, false);
        });
    }

    public static function pendaftarLapangan(): array
    {
        return [
            'sales' => ['sales'],
            'teknisi' => ['teknisi'],
        ];
    }

    public function test_reject_tidak_push_ke_pendaftar_role_lain(): void
    {
        Notification::fake();

        $pop = Pop::factory()->create(['type' => 'cabang']);
        $role = Role::where('code', 'helpdesk')->firstOrFail();
        $pendaftar = User::factory()->create(['status' => 'active', 'role_id' => $role->id]);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'status' => 'registered', 'created_by' => $pendaftar->id]);

        $this->loginAsAdmin();
        $this->put(route('customer-registration-verifications.reject', $customer), ['reason' => 'Foto KTP buram.', 'cancel_category_id' => RegistrationCancelCategory::query()->active()->value('id')]);

        Notification::assertNotSentTo($pendaftar, AppPushNotification::class);
    }

    public function test_approve_tidak_push_ke_pendaftar_sales(): void
    {
        Notification::fake();

        $pop = Pop::factory()->create(['type' => 'cabang']);
        $role = Role::where('code', 'sales')->firstOrFail();
        $pendaftar = User::factory()->create(['status' => 'active', 'role_id' => $role->id]);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'status' => 'registered', 'created_by' => $pendaftar->id]);

        $this->loginAsAdmin();
        $this->put(route('customer-registration-verifications.approve', $customer));

        Notification::assertNotSentTo($pendaftar, AppPushNotification::class);
    }
}
