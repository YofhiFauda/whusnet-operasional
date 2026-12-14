<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\City;
use App\Models\District;
use App\Models\FopTask;
use App\Models\FopTaskTeam;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Models\Village;
use App\Services\TaskService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Bug: FopTask Pending (TaskService::releaseTeamAndSetPending() — tim
 * dilepas, task_date TETAP hari yang sama) yang di-assign ulang teknisi
 * sore itu juga (lewat modal Edit tabel /fop-tasks ATAU bulk assign tim)
 * sebelumnya gak pernah ikut naik status ke Terjadwal. Cuma transisi
 * Draft->Terjadwal yang ditangani (lihat FopTaskDraftAutoScheduleOnAssignTest);
 * Pending->Terjadwal gak dicek sama sekali, jadi fop_tasks.status DAN
 * tasks.status nyangkut 'pending' selamanya walau tim udah lengkap —
 * TaskService::start() menolak mulai task selain status Terjadwal, jadi
 * teknisi gak akan pernah bisa mulai kerja lagi sampai status dibetulkan
 * manual lewat tinker/DB.
 */
class FopTaskPendingReassignSchedulesTest extends TestCase
{
    use RefreshDatabase;

    private User $fopUser;

    private User $tech;

    private Pop $pop;

    private Village $village;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->fopUser = $this->makeUserWithAllPopScope('fop');
        $this->tech = $this->makeUserWithAllPopScope('teknisi');

        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Babadan']);
        $this->village = Village::create(['district_id' => $district->id, 'name' => 'Polorejo', 'postal_code' => '63491']);

        $this->pop = Pop::create([
            'name' => 'Region Polorejo', 'code' => 'POP-PLR', 'type' => 'branch',
            'address' => 'Polorejo', 'status' => 'active', 'city_id' => $city->id,
        ]);
    }

    private function makeUserWithAllPopScope(string $roleCode): User
    {
        $role = Role::where('code', $roleCode)->first();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);

        $user->roleScopes()->create([
            'role_id' => $role->id,
            'scope_type' => ScopeType::ALL_POP->value,
        ]);

        return $user;
    }

    /**
     * Fixture persis hasil TaskService::releaseTeamAndSetPending(): FopTask
     * DAN Task eksekusinya sama-sama 'pending', task_date tetap hari ini
     * (tim lepas, tanggal gak pernah diubah), tanpa teknisi.
     */
    private function createPendingFopTaskWithExecutionTask(Carbon $taskDate): FopTask
    {
        $execTask = Task::create([
            'task_number' => 'TSK-TEST-'.random_int(100000, 999999),
            'task_type' => TaskType::MAINTENANCE->value,
            'title' => 'FOP: Perbaikan FO Jalur 1',
            'status' => TaskStatus::PENDING->value,
            'pending_reason' => 'Cuaca buruk, kerja dihentikan.',
            'scheduled_at' => $taskDate,
            'pop_id' => $this->pop->id,
            'created_by' => $this->fopUser->id,
        ]);

        return FopTask::create([
            'task_number' => 'TFOP-TEST-'.random_int(100000, 999999),
            'task_id' => $execTask->id,
            'task_date' => $taskDate,
            'category' => 'MTN',
            'tugas' => 'Perbaikan FO Jalur 1',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'Fiber putus',
            'status' => TaskStatus::PENDING->value,
            'pending_reason' => 'Cuaca buruk, kerja dihentikan.',
            'client_request_date' => $taskDate->copy()->addDay()->toDateString(),
            'priority' => 'Medium',
        ]);
    }

    /**
     * Simulasi persis payload yang dikirim modal Edit: 'status' hidden input
     * = nilai lama (edit modal gak punya pilihan ubah status manual).
     */
    private function assignTechnicianViaEditModal(FopTask $fopTask, array $technicianIds): TestResponse
    {
        return $this->actingAs($this->fopUser)->putJson(route('fop-tasks.update', $fopTask), [
            'category' => $fopTask->category->value,
            'task_date' => $fopTask->task_date->format('Y-m-d H:i:s'),
            'tugas' => $fopTask->tugas,
            'village_id' => $fopTask->village_id,
            'pop_id' => $fopTask->pop_id,
            'issue' => $fopTask->issue,
            'priority' => $fopTask->priority->value,
            'status' => $fopTask->status->value,
            'pending_reason' => $fopTask->pending_reason,
            'client_request_date' => $fopTask->client_request_date?->toDateString(),
            'technicians' => $technicianIds,
        ]);
    }

    public function test_reassigning_technician_to_pending_fop_task_same_day_bumps_status_to_terjadwal(): void
    {
        $today = Carbon::today()->setTime(8, 0);
        $fopTask = $this->createPendingFopTaskWithExecutionTask($today);
        $execTask = Task::find($fopTask->task_id);

        $this->assertSame(TaskStatus::PENDING, $fopTask->status);
        $this->assertSame(TaskStatus::PENDING, $execTask->status);

        // Di-assign ulang SORE HARI ITU JUGA (tanggal tidak berubah) — ini
        // inti pertanyaan user: bisa langsung dijadwalkan ulang, gak perlu
        // nunggu besok.
        $this->assignTechnicianViaEditModal($fopTask, [$this->tech->id])->assertOk();

        $fopTask->refresh();
        $execTask->refresh();

        $this->assertSame(TaskStatus::TERJADWAL, $fopTask->status);
        $this->assertNull($fopTask->pending_reason);
        // Tanggal permintaan pelanggan = janji, bertahan walau task dilanjutkan
        // (docs/plan/rancangan-sla-tanggal-permintaan.md).
        $this->assertSame($today->copy()->addDay()->toDateString(), $fopTask->client_request_date->toDateString());

        $this->assertSame(TaskStatus::TERJADWAL, $execTask->status);
        $this->assertNull($execTask->pending_reason);

        $this->assertEqualsCanonicalizing(
            [$this->tech->id],
            $fopTask->technicians->pluck('id')->all()
        );
    }

    public function test_status_transition_from_pending_is_recorded_in_fop_task_history(): void
    {
        $fopTask = $this->createPendingFopTaskWithExecutionTask(Carbon::today()->setTime(8, 0));

        $this->assignTechnicianViaEditModal($fopTask, [$this->tech->id])->assertOk();

        $history = $fopTask->refresh()->statusHistories()->latest('changed_at')->first();

        $this->assertNotNull($history);
        $this->assertSame('pending', $history->from_status);
        $this->assertSame('terjadwal', $history->to_status);
        $this->assertSame($this->fopUser->id, $history->changed_by);
    }

    /**
     * Teknisi bisa bener-bener mulai task lagi setelah di-reschedule — bukan
     * cuma status kolomnya yang berubah, tapi gerbang TaskService::start()
     * (wajib status Terjadwal) ikut lolos.
     */
    public function test_technician_can_start_task_again_after_reschedule_from_pending(): void
    {
        $fopTask = $this->createPendingFopTaskWithExecutionTask(Carbon::today()->setTime(8, 0));
        $execTask = Task::find($fopTask->task_id);

        $this->assignTechnicianViaEditModal($fopTask, [$this->tech->id])->assertOk();

        $started = app(TaskService::class)->start($execTask->refresh(), $this->tech);

        $this->assertSame(TaskStatus::IN_PROGRESS, $started->status);
    }

    public function test_bulk_assign_team_reassigning_pending_fop_task_bumps_status_to_terjadwal(): void
    {
        $today = Carbon::today()->setTime(8, 0);
        $fopTask = $this->createPendingFopTaskWithExecutionTask($today);
        $execTask = Task::find($fopTask->task_id);

        $team = FopTaskTeam::create([
            'name' => 'Tim Reschedule Sore',
            'work_date' => $today->toDateString(),
            'pop_id' => $this->pop->id,
        ]);
        $team->members()->sync([$this->tech->id]);

        $response = $this->actingAs($this->fopUser)->post(route('fop-tasks.bulk-assign-team'), [
            'task_ids' => [$fopTask->id],
            'team_id' => $team->id,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $fopTask->refresh();
        $execTask->refresh();

        $this->assertSame(TaskStatus::TERJADWAL, $fopTask->status);
        $this->assertNull($fopTask->pending_reason);
        $this->assertSame(TaskStatus::TERJADWAL, $execTask->status);
        $this->assertNull($execTask->pending_reason);
        $this->assertEquals($team->id, $fopTask->team_id);
    }

    /**
     * Regresi: FopTask yang UDAH Terjadwal dan cuma diedit ganti teknisi —
     * status gak boleh ke-reset atau keganggu sama fix ini.
     */
    public function test_editing_technicians_on_already_scheduled_task_does_not_change_status(): void
    {
        $fopTask = $this->createPendingFopTaskWithExecutionTask(Carbon::today()->setTime(8, 0));
        $this->assignTechnicianViaEditModal($fopTask, [$this->tech->id])->assertOk();
        $fopTask->refresh();
        $this->assertSame(TaskStatus::TERJADWAL, $fopTask->status);

        $tech2 = $this->makeUserWithAllPopScope('teknisi');
        $this->assignTechnicianViaEditModal($fopTask, [$tech2->id])->assertOk();

        $fopTask->refresh();
        $this->assertSame(TaskStatus::TERJADWAL, $fopTask->status);

        $this->assertCount(
            1,
            $fopTask->statusHistories()->where('to_status', 'terjadwal')->get()
        );
    }
}
