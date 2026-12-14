<?php

namespace Tests\Feature;

use App\Enums\FopTaskPriority;
use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerSurvey;
use App\Models\District;
use App\Models\FopTask;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Village;
use App\Services\ClientRequestDateService;
use App\Services\TaskService;
use App\Services\TelegramBotService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketFeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tanggal permintaan pelanggan = janji. Batasnya harus sama di Ticketing,
 * papan FOP, verifikasi, dan dashboard, tidak digeser penjadwalan, dan hanya
 * berubah lewat ganti tanggal yang beralasan.
 * Rancangan: docs/plan/rancangan-sla-tanggal-permintaan.md.
 */
class SlaTanggalPermintaanPelangganTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $helpdesk;

    private Pop $pop;

    private Village $village;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-08 09:00:00');

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(TicketFeatureSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->owner = $this->userWithRole('owner');
        $this->helpdesk = $this->userWithRole('helpdesk');

        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Babadan']);
        $this->village = Village::create(['district_id' => $district->id, 'name' => 'Polorejo', 'postal_code' => '63491']);
        $this->pop = Pop::create([
            'name' => 'Region Polorejo', 'code' => 'POP-PLR', 'type' => 'branch',
            'address' => 'Polorejo', 'status' => 'active', 'city_id' => $city->id,
        ]);
        $this->customer = Customer::factory()->create([
            'pop_id' => $this->pop->id,
            'village_id' => $this->village->id,
            'status' => 'waiting_installation',
        ]);
    }

    private function userWithRole(string $code): User
    {
        $role = Role::where('code', $code)->first();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $user->roleScopes()->create(['role_id' => $role->id, 'scope_type' => ScopeType::ALL_POP->value]);

        return $user;
    }

    private function createTicket(?string $requestDate): Ticket
    {
        $this->actingAs($this->helpdesk)->post(route('tickets.store'), [
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $this->customer->id,
            'detail_keluhan' => 'Pindah modem.',
            'priority' => 'High',
            'client_request_date' => $requestDate,
        ])->assertRedirect();

        return Ticket::latest('id')->firstOrFail();
    }

    private function fopTask(TaskType $type, array $overrides = []): FopTask
    {
        static $seq = 0;
        $seq++;

        return FopTask::create(array_merge([
            'task_number' => 'TFOP-SLA-'.$seq,
            'task_date' => now(),
            'category' => $type->value,
            'tugas' => 'Uji '.$seq,
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'customer_id' => $this->customer->id,
            'status' => TaskStatus::DRAFT->value,
            'priority' => FopTaskPriority::MEDIUM->value,
        ], $overrides));
    }

    private function task(TaskType $type, string $scheduledAt, array $overrides = []): Task
    {
        static $seq = 0;
        $seq++;

        return Task::create(array_merge([
            'task_number' => 'TASK-SLA-'.$seq,
            'pop_id' => $this->pop->id,
            'customer_id' => $this->customer->id,
            'task_type' => $type->value,
            'title' => 'Uji',
            'status' => TaskStatus::TERJADWAL->value,
            'scheduled_at' => $scheduledAt,
            'sla_minutes' => $type->slaMinutes(),
            'created_by' => $this->owner->id,
            'updated_by' => $this->owner->id,
        ], $overrides));
    }

    private function survey(?string $requestDate): CustomerSurvey
    {
        return CustomerSurvey::create([
            'customer_id' => $this->customer->id,
            'survey_status' => 'completed',
            'nearest_odp' => 'ODP-01',
            'cable_estimation_meter' => 50,
            'requested_installation_date' => $requestDate,
        ]);
    }

    #[Test]
    public function tanggal_permintaan_di_tiket_terbawa_ke_fop_task_tanpa_menggeser_sla_respons(): void
    {
        $ticket = $this->createTicket('2026-12-16');

        $this->assertSame('2026-12-16', $ticket->client_request_date?->toDateString());
        $this->assertSame('2026-12-09 09:00:00', $ticket->sla_deadline_at->toDateTimeString());

        $this->actingAs($this->helpdesk)
            ->post(route('tickets.escalate', $ticket), ['target' => 'fop'])
            ->assertRedirect();

        $fopTask = $ticket->fresh()->fopTask;
        $this->assertSame('2026-12-16', $fopTask->client_request_date?->toDateString());
        $this->assertSame('2026-12-16 23:59:59', $fopTask->slaDeadline()->toDateTimeString());
    }

    #[Test]
    public function menjadwalkan_lewat_tanggal_janji_tidak_menggeser_batas(): void
    {
        $task = $this->task(TaskType::PEMASANGAN, '2026-12-19 09:00:00');
        $fopTask = $this->fopTask(TaskType::PEMASANGAN, ['client_request_date' => '2026-12-16', 'task_id' => $task->id]);

        $this->assertSame('2026-12-18 23:59:59', $fopTask->fresh()->slaDeadline()->toDateTimeString());
        $this->assertTrue($fopTask->fresh()->isScheduledPastClientDate());
    }

    #[Test]
    public function sla_mulai_di_tanggal_permintaan_selama_sla_tipenya(): void
    {
        $deadline = fn (TaskType $type, array $overrides = []) => $this
            ->fopTask($type, ['client_request_date' => '2026-12-16'] + $overrides)
            ->fresh()->slaDeadline()->toDateTimeString();

        $this->assertSame('2026-12-18 23:59:59', $deadline(TaskType::PEMASANGAN));
        $this->assertSame('2026-12-18 23:59:59', $deadline(TaskType::INFR));
        $this->assertSame('2026-12-17 23:59:59', $deadline(TaskType::OREQ));
        $this->assertSame('2026-12-16 23:59:59', $deadline(TaskType::MAINTENANCE));
        // SLA 4 jam (prioritas Urgent) tidak boleh habis jam 04:00 pagi.
        $this->assertSame('2026-12-16 23:59:59', $deadline(TaskType::MAINTENANCE, ['handling_sla_hours' => 4]));
        // SLA per paket yang bukan kelipatan 24 jam dibulatkan ke akhir hari.
        $this->assertSame('2026-12-17 23:59:59', $deadline(TaskType::MAINTENANCE, ['handling_sla_hours' => 30]));
    }

    #[Test]
    public function jadwal_di_dalam_masa_sla_bukan_jadwal_telat_dan_belum_dinotifikasi(): void
    {
        $task = $this->task(TaskType::PEMASANGAN, '2026-12-18 09:00:00');
        $fopTask = $this->fopTask(TaskType::PEMASANGAN, ['client_request_date' => '2026-12-16', 'task_id' => $task->id]);

        $this->assertFalse($fopTask->fresh()->isScheduledPastClientDate());

        Carbon::setTestNow('2026-12-18 20:00:00');
        $this->artisan('fop-tasks:check-sla-breach')->assertSuccessful();
        $this->assertNull($fopTask->fresh()->sla_breach_notified_at);

        Carbon::setTestNow('2026-12-19 00:30:00');
        $this->artisan('fop-tasks:check-sla-breach')->assertSuccessful();
        $this->assertNotNull($fopTask->fresh()->sla_breach_notified_at);
    }

    #[Test]
    public function ubah_status_fop_task_tidak_menghapus_tanggal_permintaan(): void
    {
        $fopTask = $this->fopTask(TaskType::MAINTENANCE, ['client_request_date' => '2026-12-16']);

        $this->actingAs($this->owner)
            ->put(route('fop-tasks.update', $fopTask), ['status' => TaskStatus::TERJADWAL->value])
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-12-16', $fopTask->fresh()->client_request_date?->toDateString());
    }

    #[Test]
    public function ganti_tanggal_dari_papan_fop_wajib_alasan(): void
    {
        $fopTask = $this->fopTask(TaskType::MAINTENANCE, ['client_request_date' => '2026-12-16']);

        $this->actingAs($this->owner)
            ->put(route('fop-tasks.update', $fopTask), ['client_request_date' => '2026-12-20'])
            ->assertSessionHasErrors('client_request_reason');

        $this->assertSame('2026-12-16', $fopTask->fresh()->client_request_date->toDateString());
    }

    #[Test]
    public function ganti_tanggal_pemasangan_ditulis_ke_survey_dan_tercatat(): void
    {
        $survey = $this->survey('2026-12-16');
        $fopTask = $this->fopTask(TaskType::PEMASANGAN, [
            'client_request_date' => '2026-12-16',
            'sla_breach_notified_at' => now(),
        ]);

        $this->actingAs($this->owner)->put(route('fop-tasks.update', $fopTask), [
            'client_request_date' => '2026-12-20',
            'client_request_reason' => 'Pelanggan keluar kota.',
        ])->assertSessionHasNoErrors();

        // Sinkron papan menimpa nilai FopTask dari survey — tanggal baru harus bertahan.
        $this->actingAs($this->owner)->get(route('fop-tasks.index'))->assertOk();

        $this->assertSame('2026-12-20', $survey->fresh()->requested_installation_date->toDateString());
        $this->assertSame('2026-12-20', $fopTask->fresh()->client_request_date->toDateString());
        $this->assertNull($fopTask->fresh()->sla_breach_notified_at);

        $log = AuditLog::where('action', 'ubah_tanggal_permintaan')->firstOrFail();
        $this->assertSame('2026-12-16', $log->old_values['client_request_date']);
        $this->assertSame('2026-12-20', $log->new_values['client_request_date']);
        $this->assertSame('Pelanggan keluar kota.', $log->new_values['reason']);
        $this->assertSame($this->owner->id, $log->user_id);
    }

    #[Test]
    public function pemegang_tiket_bisa_ganti_tanggal_dari_halaman_tiket(): void
    {
        $ticket = $this->createTicket('2026-12-16');

        $this->actingAs($this->helpdesk)->put(route('tickets.client-request-date', $ticket), [
            'client_request_date' => '2026-12-19',
            'client_request_reason' => 'Minta mundur.',
        ])->assertRedirect(route('tickets.show', $ticket));

        $this->assertSame('2026-12-19', $ticket->fresh()->client_request_date->toDateString());
        $this->actingAs($this->helpdesk)->get(route('tickets.show', $ticket))->assertOk()->assertSee('Minta mundur.');
    }

    #[Test]
    public function setelah_di_fop_hanya_yang_boleh_ubah_fop_task_yang_bisa_ganti_tanggal(): void
    {
        $ticket = $this->createTicket('2026-12-16');
        $this->actingAs($this->helpdesk)->post(route('tickets.escalate', $ticket), ['target' => 'fop']);

        $payload = ['client_request_date' => '2026-12-19', 'client_request_reason' => 'Minta mundur.'];

        $this->actingAs($this->helpdesk)->put(route('tickets.client-request-date', $ticket), $payload)->assertForbidden();
        $this->actingAs($this->userWithRole('fop'))->put(route('tickets.client-request-date', $ticket), $payload)->assertRedirect();

        $this->assertSame('2026-12-19', $ticket->fresh()->client_request_date->toDateString());
        $this->assertSame('2026-12-19', $ticket->fresh()->fopTask->client_request_date->toDateString());
    }

    #[Test]
    public function batas_sla_pengerjaan_lebih_longgar_dua_jam(): void
    {
        $this->assertSame(
            [240, 360, 300, 180, 240, 360, 600],
            array_map(fn (TaskType $t) => $t->slaMinutes(), TaskType::cases()),
        );
    }

    #[Test]
    public function cek_bentrok_tetap_memakai_durasi_lama(): void
    {
        $technician = $this->userWithRole('teknisi');
        $task = $this->task(TaskType::PEMASANGAN, '2026-12-09 08:00:00');
        $task->teamMembers()->create(['user_id' => $technician->id]);

        $service = app(TaskService::class);

        // PSB mengisi slot 08:00-12:00 (durasi lama), bukan sampai 14:00.
        $this->assertCount(0, $service->detectConflicts([$technician->id], '2026-12-09 12:30:00', 60));
        $this->assertCount(1, $service->detectConflicts([$technician->id], '2026-12-09 11:00:00', 60));
    }

    #[Test]
    public function fop_task_terjadwal_mengikuti_batas_task_nya(): void
    {
        // Task lama menyimpan angka lama; papan FOP tidak boleh ikut angka baru.
        $old = $this->task(TaskType::MAINTENANCE, '2026-12-09 09:00:00', ['sla_minutes' => 180]);
        $maintenance = $this->fopTask(TaskType::MAINTENANCE, ['task_id' => $old->id]);

        $this->assertSame('2026-12-09 12:00:00', $maintenance->fresh()->slaDeadline()->toDateTimeString());
        $this->assertSame(180 * 60, $maintenance->fresh()->slaTotalSeconds());

        $survey = $this->task(TaskType::SURVEY, '2026-12-09 09:00:00');
        $surveyFop = $this->fopTask(TaskType::SURVEY, ['task_id' => $survey->id]);

        $this->assertSame('2026-12-09 23:59:59', $surveyFop->fresh()->slaDeadline()->toDateTimeString());
    }

    #[Test]
    public function dashboard_dan_verifikasi_tidak_menganggap_telat_sebelum_tanggal_janji(): void
    {
        $this->survey('2026-12-16');
        $this->task(TaskType::SURVEY, '2026-12-01 09:00:00', [
            'status' => TaskStatus::SELESAI->value,
            'completed_at' => '2026-12-01 10:00:00',
        ]);
        $this->fopTask(TaskType::PEMASANGAN, ['client_request_date' => '2026-12-16']);

        $stats = $this->actingAs($this->owner)->get(route('fop.dashboard'))->assertOk()->viewData('stats');
        $this->assertSame(0, $stats['overdue_installation']);

        $this->actingAs($this->owner)->get(route('verifications.queue'))
            ->assertOk()
            ->assertSee('Dijadwalkan 16/12/2026')
            ->assertDontSee('2026-12-04T10:00:00');
    }

    #[Test]
    public function ganti_tanggal_di_verifikasi_wajib_alasan(): void
    {
        $this->customer->forceFill(['status' => 'waiting_acc'])->saveQuietly();
        $survey = $this->survey('2026-12-16');

        $this->actingAs($this->owner)
            ->put(route('customers.verification.update-survey-data', $this->customer), ['requested_installation_date' => '2026-12-20'])
            ->assertSessionHasErrors('requested_installation_date_reason');

        $this->assertSame('2026-12-16', $survey->fresh()->requested_installation_date->toDateString());

        // Mengosongkan tanggal juga menghapus janji — sama wajibnya.
        $this->actingAs($this->owner)
            ->put(route('customers.verification.update-survey-data', $this->customer), ['requested_installation_date' => null])
            ->assertSessionHasErrors('requested_installation_date_reason');
        $this->assertNotNull($survey->fresh()->requested_installation_date);
    }

    #[Test]
    public function ganti_tanggal_di_verifikasi_ikut_ke_task_fop_dan_masuk_riwayat(): void
    {
        $survey = $this->survey('2026-12-16');
        $fopTask = $this->fopTask(TaskType::PEMASANGAN, ['client_request_date' => '2026-12-16', 'sla_breach_notified_at' => now()]);

        $this->actingAs($this->owner)->put(route('customers.verification.update-survey-data', $this->customer), [
            'requested_installation_date' => '2026-12-20',
            'requested_installation_date_reason' => 'Rumah masih direnovasi.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('2026-12-20', $survey->fresh()->requested_installation_date->toDateString());
        $this->assertSame('2026-12-20', $fopTask->fresh()->client_request_date->toDateString());
        $this->assertNull($fopTask->fresh()->sla_breach_notified_at);

        $history = app(ClientRequestDateService::class)->history(null, $fopTask->fresh());
        $this->assertSame(['Rumah masih direnovasi.'], $history->pluck('new_values.reason')->all());

        $this->actingAs($this->owner)->get(route('customers.verification.admin', $this->customer))
            ->assertOk()->assertSee('Rumah masih direnovasi.');
    }

    #[Test]
    public function mengisi_pertama_kali_atau_mengubah_field_lain_tidak_butuh_alasan(): void
    {
        $this->customer->forceFill(['status' => 'waiting_acc'])->saveQuietly();
        $survey = $this->survey(null);
        $route = route('customers.verification.update-survey-data', $this->customer);

        $this->actingAs($this->owner)->put($route, ['requested_installation_date' => '2026-12-20'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put($route, ['requested_installation_date' => '2026-12-20', 'nearest_odp' => 'ODP-09'])
            ->assertSessionHasNoErrors();

        $this->assertSame('ODP-09', $survey->fresh()->nearest_odp);
        $this->assertSame('2026-12-20', $survey->fresh()->requested_installation_date->toDateString());
    }

    #[Test]
    public function ganti_tanggal_dari_laporan_pemasangan_juga_wajib_alasan(): void
    {
        $this->customer->forceFill(['status' => 'installation_in_progress'])->saveQuietly();
        $survey = $this->survey('2026-12-16');
        $route = route('customers.installation.update-survey', $this->customer);

        $this->actingAs($this->owner)->put($route, ['requested_installation_date' => '2026-12-20'])
            ->assertSessionHasErrors('requested_installation_date_reason');
        $this->assertSame('2026-12-16', $survey->fresh()->requested_installation_date->toDateString());

        $this->actingAs($this->owner)->put($route, [
            'requested_installation_date' => '2026-12-20',
            'requested_installation_date_reason' => 'Minta diundur.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-20', $survey->fresh()->requested_installation_date->toDateString());
        $this->assertSame(1, AuditLog::where('action', 'ubah_tanggal_permintaan')->count());
    }

    #[Test]
    public function alarm_telegram_mengikuti_batas_task_bukan_60_menit(): void
    {
        $this->customer->forceFill(['status' => 'installation_in_progress'])->saveQuietly();
        $this->task(TaskType::PEMASANGAN, '2026-12-08 09:00:00', [
            'status' => TaskStatus::IN_PROGRESS->value,
            'started_at' => now(),
        ]);

        $sent = 0;
        $this->mock(TelegramBotService::class, function (MockInterface $mock) use (&$sent) {
            $mock->shouldReceive('sendMessage')->andReturnUsing(function () use (&$sent) {
                $sent++;

                return true;
            });
        });

        // 2 jam berjalan: masih jauh di bawah 6 jam — tidak ada alarm.
        Customer::query()->update(['updated_at' => now()]);
        Carbon::setTestNow('2026-12-08 11:00:00');
        $this->artisan('check:countdown')->assertSuccessful();
        $this->assertSame(0, $sent);

        Carbon::setTestNow('2026-12-08 15:30:00');
        $this->artisan('check:countdown')->assertSuccessful();
        $this->artisan('check:countdown')->assertSuccessful();
        $this->assertSame(1, $sent);
    }
}
