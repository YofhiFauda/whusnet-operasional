<?php

namespace Tests\Feature;

use App\Enums\FopTaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\CustomerSurvey;
use App\Models\FopTask;
use App\Models\Pop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Countdown SLA selama pelanggan menunggu ACC. Gejala asli: survey dilaporkan
 * langsung tanpa dijadwalkan FOP, sehingga Task survey-nya DIBATALKAN dan waktu
 * selesai survey cuma tercatat di `customer_surveys` — antrean tampil
 * "Belum Mulai".
 */
class CountdownSlaMenungguAccTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-09 10:00:00');
        $this->loginAsAdmin();

        $this->pop = Pop::create([
            'name' => 'Region A', 'code' => 'POP-A', 'type' => 'branch',
            'address' => 'Alamat', 'status' => 'active',
        ]);
    }

    private function customer(string $status, string $registeredAt = '2026-12-01 08:00:00'): Customer
    {
        $customer = Customer::factory()->create(['pop_id' => $this->pop->id, 'status' => $status]);
        DB::table('customers')->where('id', $customer->id)
            ->update(['status' => $status, 'created_at' => $registeredAt, 'updated_at' => now()]);

        return $customer->fresh();
    }

    private function surveyReportedWithoutTask(Customer $customer, string $completedAt): void
    {
        $survey = CustomerSurvey::create([
            'customer_id' => $customer->id,
            'survey_status' => 'completed',
            'nearest_odp' => 'ODP-01',
            'cable_estimation_meter' => 50,
        ]);
        $survey->forceFill(['completed_at' => $completedAt])->saveQuietly();
    }

    private function overdueInstallation(): int
    {
        Cache::flush();

        return $this->get(route('fop.dashboard'))->assertOk()->viewData('stats')['overdue_installation'];
    }

    #[Test]
    public function antrean_verifikasi_tetap_menghitung_mundur_walau_survey_dilaporkan_tanpa_task(): void
    {
        $this->surveyReportedWithoutTask($this->customer('waiting_acc'), '2026-12-09 09:27:00');

        $this->get(route('verifications.queue'))
            ->assertOk()
            ->assertSee(Carbon::parse('2026-12-12 09:27:00')->toIso8601String(), false)
            ->assertDontSee('Belum Mulai');
    }

    #[Test]
    public function batas_pemasangan_task_fop_tidak_mundur_saat_data_pelanggan_diedit(): void
    {
        $customer = $this->customer('waiting_installation');
        $this->surveyReportedWithoutTask($customer, '2026-12-05 09:00:00');

        $fopTask = FopTask::create([
            'task_number' => 'TFOP-CD-1', 'task_date' => now(),
            'category' => TaskType::PEMASANGAN->value, 'tugas' => 'Uji',
            'pop_id' => $customer->pop_id, 'customer_id' => $customer->id,
            'status' => TaskStatus::DRAFT->value, 'priority' => FopTaskPriority::MEDIUM->value,
            'handling_sla_hours' => 72,
        ]);

        $this->assertSame('2026-12-08 09:00:00', $fopTask->fresh()->slaDeadline()->toDateTimeString());
    }

    #[Test]
    public function dashboard_fop_menghitung_overdue_dari_survey_yang_dilaporkan_tanpa_task(): void
    {
        $this->surveyReportedWithoutTask($this->customer('waiting_acc'), '2026-12-05 09:00:00');

        $this->assertSame(1, $this->overdueInstallation());
    }

    #[Test]
    public function pelanggan_menunggu_verifikasi_admin_bukan_overdue_pemasangan(): void
    {
        // Pemasangannya sudah selesai; yang ditunggu tinggal admin.
        $this->surveyReportedWithoutTask($this->customer('verification_admin'), '2026-12-01 09:00:00');

        $this->assertSame(0, $this->overdueInstallation());
    }

    #[Test]
    public function verifikasi_registrasi_menampilkan_sisa_waktu_survey(): void
    {
        $customer = $this->customer('registered', '2026-12-09 09:00:00');
        $deadline = Carbon::parse('2026-12-10 09:00:00')->toIso8601String();

        $this->get(route('customer-registration-verifications.index'))->assertOk()->assertSee($deadline, false);
        $this->get(route('customer-registration-verifications.show', $customer))->assertOk()->assertSee($deadline, false);
    }
}
