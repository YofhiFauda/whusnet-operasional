<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerInstallation;
use App\Models\CustomerService;
use App\Models\CustomerSurvey;
use App\Models\Invoice;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use Database\Seeders\ActionSeeder;
use Database\Seeders\CustomerTimelineFeatureSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ADHOC-342 — Koreksi Tanggal Tahapan: 5 tanggal di Ringkasan Waktu &
 * Penanggung Jawab bisa disamakan dengan data resmi (Excel) untuk pelanggan
 * legacy, ditulis ke record asal, dengan alasan + audit log.
 */
class CustomerTimelineDateCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(CustomerTimelineFeatureSeeder::class);

        $this->pop = Pop::factory()->create();
    }

    #[Test]
    public function seeder_memberi_permission_ke_cs_admin_noc_saja(): void
    {
        $code = 'customers.detail.timeline.update';

        foreach (['customer_service', 'admin', 'noc'] as $roleCode) {
            $this->assertTrue(
                Role::where('code', $roleCode)->sole()->permissions()->where('code', $code)->exists(),
                "Role {$roleCode} seharusnya punya {$code}."
            );
        }

        foreach (['helpdesk', 'fop', 'teknisi', 'sales', 'pop_admin'] as $roleCode) {
            $this->assertFalse(
                (bool) Role::where('code', $roleCode)->first()?->permissions()->where('code', $code)->exists(),
                "Role {$roleCode} tidak boleh dapat {$code} otomatis."
            );
        }
    }

    #[Test]
    public function seeder_idempotent_dan_tidak_mengembalikan_izin_lain_yang_dicabut(): void
    {
        // Simulasi produksi: admin punya izin lain yang lalu DICABUT lewat
        // Role Matrix. Menjalankan seeder ini (berkali-kali) hanya boleh
        // menambah izin koreksi tanggal — pencabutan tadi harus tetap berlaku.
        $admin = Role::where('code', 'admin')->sole();
        $other = Permission::where('code', 'customers.detail.identity.update')->firstOrFail();
        $admin->permissions()->attach($other->id);
        $admin->permissions()->detach($other->id);

        $this->seed(CustomerTimelineFeatureSeeder::class);
        $this->seed(CustomerTimelineFeatureSeeder::class);

        $this->assertSame(
            ['customers.detail.timeline.update'],
            $admin->permissions()->pluck('code')->all()
        );
    }

    #[Test]
    public function user_role_noc_bisa_mengoreksi_pelanggan_dalam_scope(): void
    {
        $customer = $this->legacyCustomer();
        $role = Role::where('code', 'noc')->sole();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $scope = UserRoleScope::create(['user_id' => $user->id, 'role_id' => $role->id, 'scope_type' => 'selected_pop']);
        $scope->targets()->create(['pop_id' => $this->pop->id]);

        $this->actingAs($user)
            ->put(route('customers.timeline-dates.update', $customer), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('customers.show', $customer));

        $this->assertSame('2025-12-01 08:15:00', $customer->fresh()->registration_date->format('Y-m-d H:i:s'));
    }

    private function legacyCustomer(string $status = 'active'): Customer
    {
        $customer = Customer::factory()->create([
            'pop_id' => $this->pop->id,
            'status' => $status,
            'registration_date' => '2026-03-10 09:00:00',
            'registered_by_name' => 'Admin Legacy',
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'package_name_snapshot' => 'Net 20',
            'download_speed_snapshot' => '20 Mbps',
            'upload_speed_snapshot' => '20 Mbps',
            'monthly_price' => 150000,
            'total_monthly_bill' => 150000,
            'activation_date' => '2026-03-20',
            'activation_time' => '10:00:00',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        return $customer->fresh();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'registration_at' => '2025-12-01T08:15',
            'survey_at' => '2025-12-03T10:00',
            'admin_filter_at' => '2025-12-04T13:30',
            'installation_at' => '2025-12-06T09:45',
            'activation_at' => '2025-12-07T16:20',
            'reason' => 'Disamakan dengan Excel data resmi cabang',
        ], $overrides);
    }

    #[Test]
    public function kelima_tanggal_tahapan_dikoreksi_ke_record_asal_dengan_audit_alasan(): void
    {
        $this->loginAsAdmin();
        $customer = $this->legacyCustomer();

        $this->put(route('customers.timeline-dates.update', $customer), $this->payload())
            ->assertRedirect(route('customers.show', $customer))
            ->assertSessionHas('success');

        $customer->refresh();
        $this->assertSame('2025-12-01 08:15:00', $customer->registration_date->format('Y-m-d H:i:s'));

        // Legacy tanpa record survey/pemasangan → dibuat sebagai "selesai".
        $survey = CustomerSurvey::where('customer_id', $customer->id)->sole();
        $this->assertSame('completed', $survey->survey_status);
        $this->assertSame('2025-12-03 10:00', $survey->assigned_at->format('Y-m-d H:i'));
        $this->assertSame('2025-12-03', $survey->survey_date->toDateString());
        $this->assertSame('2025-12-03', $survey->end_date->toDateString());

        $installation = CustomerInstallation::where('customer_id', $customer->id)->sole();
        $this->assertSame('2025-12-06 09:45', $installation->assigned_at->format('Y-m-d H:i'));
        $this->assertSame('2025-12-06', $installation->finished_date->toDateString());

        $service = $customer->customerService;
        $this->assertSame('2025-12-04 13:30', $service->admin_filter_at->format('Y-m-d H:i'));
        $this->assertSame('2025-12-07', $service->activation_date->toDateString());
        $this->assertSame('16:20:00', $service->activation_time);

        $log = AuditLog::where('action', 'koreksi_tanggal_tahapan')->sole();
        $this->assertSame('Disamakan dengan Excel data resmi cabang', $log->new_values['alasan']);
        $this->assertSame('2026-03-10 09:00:00', $log->old_values['registration_date']);
    }

    #[Test]
    public function record_survey_dan_pemasangan_yang_sudah_ada_ditimpa_bukan_digandakan(): void
    {
        $this->loginAsAdmin();
        $customer = $this->legacyCustomer();
        CustomerSurvey::create(['customer_id' => $customer->id, 'survey_status' => 'completed', 'assigned_at' => '2026-03-11 08:00:00']);
        CustomerInstallation::create(['customer_id' => $customer->id, 'installation_status' => 'completed', 'assigned_at' => '2026-03-15 08:00:00']);

        $this->put(route('customers.timeline-dates.update', $customer), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(1, CustomerSurvey::where('customer_id', $customer->id)->count());
        $this->assertSame(1, CustomerInstallation::where('customer_id', $customer->id)->count());
        $this->assertSame('2025-12-03 10:00', CustomerSurvey::where('customer_id', $customer->id)->sole()->assigned_at->format('Y-m-d H:i'));
    }

    #[Test]
    public function field_kosong_tidak_mengubah_tahap_itu(): void
    {
        $this->loginAsAdmin();
        $customer = $this->legacyCustomer();

        $this->put(route('customers.timeline-dates.update', $customer), [
            'admin_filter_at' => '2025-12-04T13:30',
            'reason' => 'Koreksi review admin saja',
        ])->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertSame('2026-03-10 09:00:00', $customer->registration_date->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-20', $customer->customerService->activation_date->toDateString());
        $this->assertSame(0, CustomerSurvey::where('customer_id', $customer->id)->count());
    }

    #[Test]
    public function tagihan_terbit_tidak_ikut_berubah_saat_tanggal_aktivasi_dikoreksi(): void
    {
        $this->loginAsAdmin();
        $customer = $this->legacyCustomer();
        $invoiceCount = Invoice::count();

        $this->put(route('customers.timeline-dates.update', $customer), $this->payload(['activation_at' => '2026-01-05T08:00']))
            ->assertSessionHasNoErrors();

        $this->assertSame($invoiceCount, Invoice::count());
    }

    #[Test]
    public function alasan_wajib_dan_minimal_satu_tanggal(): void
    {
        $this->loginAsAdmin();
        $customer = $this->legacyCustomer();

        $this->put(route('customers.timeline-dates.update', $customer), $this->payload(['reason' => '']))
            ->assertSessionHasErrors('reason');

        $this->put(route('customers.timeline-dates.update', $customer), ['reason' => 'kosong semua'])
            ->assertSessionHasErrors('timeline');
    }

    #[Test]
    public function tanggal_masa_depan_ditolak(): void
    {
        $this->loginAsAdmin();
        $customer = $this->legacyCustomer();

        $this->put(route('customers.timeline-dates.update', $customer), $this->payload([
            'activation_at' => now()->addMonth()->format('Y-m-d\TH:i'),
        ]))->assertSessionHasErrors('activation_at');

        $this->assertSame('2026-03-20', $customer->fresh()->customerService->activation_date->toDateString());
    }

    #[Test]
    public function aktivasi_dan_pemasangan_ditolak_untuk_pelanggan_yang_belum_sampai_tahapnya(): void
    {
        $this->loginAsAdmin();
        $customer = $this->legacyCustomer('waiting_survey');

        $this->put(route('customers.timeline-dates.update', $customer), $this->payload())
            ->assertSessionHasErrors(['survey_at', 'installation_at', 'activation_at']);

        $this->assertSame(0, CustomerSurvey::where('customer_id', $customer->id)->count());
    }

    #[Test]
    public function tanpa_permission_ditolak(): void
    {
        $customer = $this->legacyCustomer();
        $role = Role::create(['name' => 'Lihat Pelanggan', 'code' => 'lihat-'.uniqid(), 'is_system' => false]);
        $role->permissions()->attach(Permission::where('code', 'customers.view')->firstOrFail());
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $this->giveAllPopScope($user);

        $this->actingAs($user)
            ->put(route('customers.timeline-dates.update', $customer), $this->payload())
            ->assertForbidden();
    }

    #[Test]
    public function pelanggan_di_luar_pop_scope_ditolak(): void
    {
        $customer = $this->legacyCustomer();
        $otherPop = Pop::factory()->create();

        $role = Role::create(['name' => 'Korektor', 'code' => 'korektor-'.uniqid(), 'is_system' => false]);
        $role->permissions()->attach(Permission::where('code', 'customers.detail.timeline.update')->firstOrFail());
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $scope = UserRoleScope::create(['user_id' => $user->id, 'role_id' => $role->id, 'scope_type' => 'selected_pop']);
        $scope->targets()->create(['pop_id' => $otherPop->id]);

        $this->actingAs($user)
            ->put(route('customers.timeline-dates.update', $customer), $this->payload())
            ->assertForbidden();

        $this->assertSame('2026-03-10 09:00:00', $customer->fresh()->registration_date->format('Y-m-d H:i:s'));
    }
}
