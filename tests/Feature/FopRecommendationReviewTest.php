<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\TechnicianRecommendationStatus;
use App\Models\City;
use App\Models\Customer;
use App\Models\District;
use App\Models\FopTask;
use App\Models\FopTaskStatusHistory;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Village;
use App\Services\FopTaskRecommendationService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketFeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FOP meninjau rekomendasi teknisi dari NOC
 * (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md §5.3–5.6).
 */
class FopRecommendationReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $nocUser;

    private User $fopUser;

    private User $helpdeskUser;

    private User $tech;

    private Customer $customer;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(TicketFeatureSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->nocUser = $this->makeUser('noc');
        $this->fopUser = $this->makeUser('fop');
        $this->helpdeskUser = $this->makeUser('helpdesk');
        $this->tech = $this->makeUser('teknisi');

        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Babadan']);
        $village = Village::create(['district_id' => $district->id, 'name' => 'Polorejo', 'postal_code' => '63491']);
        $this->pop = Pop::create([
            'name' => 'Region Polorejo', 'code' => 'POP-PLR', 'type' => 'branch',
            'address' => 'Polorejo', 'status' => 'active', 'city_id' => $city->id,
        ]);

        $this->customer = Customer::factory()->create(['pop_id' => $this->pop->id, 'village_id' => $village->id]);
    }

    private function makeUser(string $roleCode, ?int $onlyPopId = null): User
    {
        $role = Role::where('code', $roleCode)->first();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $scope = $user->roleScopes()->create([
            'role_id' => $role->id,
            'scope_type' => $onlyPopId ? ScopeType::SELECTED_POP->value : ScopeType::ALL_POP->value,
        ]);
        if ($onlyPopId) {
            $scope->targets()->create(['pop_id' => $onlyPopId]);
        }

        return $user;
    }

    private function recommendedFopTask(?string $date = null): FopTask
    {
        $this->actingAs($this->helpdeskUser)->post(route('tickets.store'), [
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $this->customer->id,
            'detail_keluhan' => 'Internet mati total sejak pagi.',
            'priority' => 'High',
        ])->assertRedirect();
        $ticket = Ticket::latest('id')->firstOrFail();
        $this->actingAs($this->helpdeskUser)->post(route('tickets.escalate', $ticket), ['target' => 'noc'])->assertRedirect();

        $this->actingAs($this->nocUser)->post(route('tickets.escalate', $ticket), [
            'target' => 'fop',
            'recommended_technicians' => [$this->tech->id],
            'recommended_task_date' => $date ?? now()->addDay()->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        return $ticket->fresh()->fopTask;
    }

    public function test_fop_role_holds_review_permission_from_seeder(): void
    {
        $this->assertTrue($this->fopUser->hasPermission('fop_tasks.review'));
        $this->assertFalse($this->nocUser->hasPermission('fop_tasks.review'));
    }

    public function test_approve_schedules_task_through_the_same_assign_path(): void
    {
        $fopTask = $this->recommendedFopTask();
        $corrected = now()->addDays(2)->toDateString();

        $this->actingAs($this->fopUser)
            ->post(route('fop-tasks.recommendation.approve', $fopTask), ['task_date' => $corrected])
            ->assertRedirect(route('fop-tasks.recommendation.show', $fopTask))
            ->assertSessionHasNoErrors();

        $fopTask->refresh();
        $this->assertSame(TechnicianRecommendationStatus::DISETUJUI, $fopTask->recommendation_status);
        $this->assertSame($this->fopUser->id, $fopTask->recommendation_reviewed_by);
        $this->assertSame(TaskStatus::TERJADWAL, $fopTask->status);
        $this->assertSame($corrected, $fopTask->task_date->toDateString(), 'Tanggal koreksi FOP yang dipakai, bukan usulan NOC.');
        $this->assertSame([$this->tech->id], $fopTask->technicians()->pluck('users.id')->all());
        $this->assertNotNull($fopTask->task_id, 'Task eksekusi teknisi harus terbentuk seperti assign manual.');

        // Satu baris Draft→Terjadwal — tidak dobel.
        $this->assertSame(1, FopTaskStatusHistory::where('fop_task_id', $fopTask->id)
            ->where('from_status', TaskStatus::DRAFT->value)
            ->where('to_status', TaskStatus::TERJADWAL->value)
            ->count());
    }

    public function test_second_approve_is_rejected(): void
    {
        $fopTask = $this->recommendedFopTask();
        $date = now()->addDay()->toDateString();

        $this->actingAs($this->fopUser)->post(route('fop-tasks.recommendation.approve', $fopTask), ['task_date' => $date]);
        $this->actingAs($this->fopUser)
            ->post(route('fop-tasks.recommendation.approve', $fopTask), ['task_date' => $date])
            ->assertSessionHasErrors('recommendation');

        $this->assertSame(1, FopTaskStatusHistory::where('fop_task_id', $fopTask->id)->where('to_status', TaskStatus::TERJADWAL->value)->count());
    }

    public function test_approve_fails_cleanly_when_technician_was_deactivated(): void
    {
        $fopTask = $this->recommendedFopTask();
        $this->tech->update(['status' => 'inactive']);

        $this->actingAs($this->fopUser)
            ->post(route('fop-tasks.recommendation.approve', $fopTask), ['task_date' => now()->toDateString()])
            ->assertSessionHasErrors('recommendation');

        $fopTask->refresh();
        $this->assertSame(TechnicianRecommendationStatus::MENUNGGU, $fopTask->recommendation_status);
        $this->assertSame(TaskStatus::DRAFT, $fopTask->status);
        $this->assertSame(0, $fopTask->technicians()->count());
    }

    public function test_approve_rejects_past_date(): void
    {
        $fopTask = $this->recommendedFopTask();

        $this->actingAs($this->fopUser)
            ->post(route('fop-tasks.recommendation.approve', $fopTask), ['task_date' => now()->subDay()->toDateString()])
            ->assertSessionHasErrors('task_date');

        $this->assertSame(TaskStatus::DRAFT, $fopTask->fresh()->status);
    }

    public function test_reject_requires_reason_and_keeps_draft_unassigned(): void
    {
        $fopTask = $this->recommendedFopTask();

        $this->actingAs($this->fopUser)
            ->post(route('fop-tasks.recommendation.reject', $fopTask), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->assertSame(TechnicianRecommendationStatus::MENUNGGU, $fopTask->fresh()->recommendation_status);

        $this->actingAs($this->fopUser)
            ->post(route('fop-tasks.recommendation.reject', $fopTask), ['reason' => 'Teknisi sedang cuti.'])
            ->assertRedirect(route('fop-tasks.recommendation.show', $fopTask));

        $fopTask->refresh();
        $this->assertSame(TechnicianRecommendationStatus::DITOLAK, $fopTask->recommendation_status);
        $this->assertSame('Teknisi sedang cuti.', $fopTask->recommendation_reject_reason);
        $this->assertSame(TaskStatus::DRAFT, $fopTask->status);
        $this->assertSame(0, $fopTask->technicians()->count());
        $this->assertSame(1, $this->nocUser->notifications()->where('data->title', 'like', 'Rekomendasi Teknisi Ditolak%')->count());
    }

    public function test_noc_without_review_permission_cannot_approve(): void
    {
        $fopTask = $this->recommendedFopTask();

        $this->actingAs($this->nocUser)
            ->post(route('fop-tasks.recommendation.approve', $fopTask), ['task_date' => now()->toDateString()])
            ->assertForbidden();
    }

    public function test_fop_outside_pop_scope_cannot_review(): void
    {
        $fopTask = $this->recommendedFopTask();
        $otherPop = Pop::create([
            'name' => 'Region Lain', 'code' => 'POP-LN', 'type' => 'branch',
            'address' => 'Lain', 'status' => 'active', 'city_id' => $this->pop->city_id,
        ]);
        $outsider = $this->makeUser('fop', $otherPop->id);

        $this->actingAs($outsider)
            ->post(route('fop-tasks.recommendation.reject', $fopTask), ['reason' => 'Tidak cocok.'])
            ->assertForbidden();
    }

    public function test_manual_assign_closes_pending_recommendation(): void
    {
        $fopTask = $this->recommendedFopTask();

        $this->actingAs($this->fopUser)->putJson(route('fop-tasks.update', $fopTask), [
            'category' => $fopTask->category->value,
            'task_date' => $fopTask->task_date->format('Y-m-d H:i:s'),
            'tugas' => $fopTask->tugas,
            'village_id' => $fopTask->village_id,
            'pop_id' => $fopTask->pop_id,
            'issue' => $fopTask->issue,
            'priority' => $fopTask->priority->value,
            'status' => $fopTask->status->value,
            'technicians' => [$this->tech->id],
        ])->assertOk();

        $fopTask->refresh();
        $this->assertSame(TaskStatus::TERJADWAL, $fopTask->status);
        $this->assertSame(TechnicianRecommendationStatus::DITOLAK, $fopTask->recommendation_status);
        $this->assertSame(FopTaskRecommendationService::AUTO_REASON_MANUAL, $fopTask->recommendation_reject_reason);

        $this->actingAs($this->fopUser)
            ->post(route('fop-tasks.recommendation.approve', $fopTask), ['task_date' => now()->toDateString()])
            ->assertSessionHasErrors('recommendation');
    }

    public function test_review_page_renders_decision_forms_for_fop_only(): void
    {
        $fopTask = $this->recommendedFopTask();

        $this->actingAs($this->fopUser)
            ->get(route('fop-tasks.recommendation.show', $fopTask))
            ->assertOk()
            ->assertSee($this->tech->name)
            ->assertSee(route('fop-tasks.recommendation.approve', $fopTask), false)
            ->assertSee(route('fop-tasks.recommendation.reject', $fopTask), false);

        // NOC perekomendasi boleh melihat hasilnya, tapi tanpa tombol keputusan.
        $this->actingAs($this->nocUser)
            ->get(route('fop-tasks.recommendation.show', $fopTask))
            ->assertOk()
            ->assertDontSee(route('fop-tasks.recommendation.approve', $fopTask), false);
    }

    /**
     * Versi awal test ini meng-assert URL halaman tinjau di HTML papan — lulus
     * PALSU karena notifikasi lonceng FOP juga memuat URL itu. Sekarang yang
     * dicek label badge di baris task sendiri.
     */
    public function test_fop_board_shows_recommendation_badge_until_reviewed(): void
    {
        $fopTask = $this->recommendedFopTask();

        $this->actingAs($this->fopUser)->get(route('fop-tasks.index'))->assertOk()
            ->assertSee('Rekomendasi NOC (1)')
            ->assertSee('Rekomendasi NOC menunggu tinjauan: <span data-recommendation-pending-count>1</span>', false);

        $this->actingAs($this->fopUser)->post(route('fop-tasks.recommendation.reject', $fopTask), ['reason' => 'Ganti tim.']);

        $this->actingAs($this->fopUser)->get(route('fop-tasks.index'))->assertOk()
            ->assertDontSee('Rekomendasi NOC (1)')
            ->assertDontSee('Rekomendasi NOC menunggu tinjauan');
    }

    /**
     * Uji browser 2026-12-09: task berrekomendasi tenggelam di halaman 2+
     * (paginate 20), badge-nya tak terlihat FOP. Filter cepat menariknya ke atas.
     */
    public function test_recommendation_quick_filter_lists_only_pending_recommendations(): void
    {
        $recommended = $this->recommendedFopTask();

        // Pembanding: tiket pelanggan lain dikirim ke FOP TANPA rekomendasi.
        $otherCustomer = Customer::factory()->create(['pop_id' => $this->pop->id, 'village_id' => $this->customer->village_id]);
        $this->actingAs($this->helpdeskUser)->post(route('tickets.store'), [
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $otherCustomer->id,
            'detail_keluhan' => 'Lambat.',
            'priority' => 'High',
        ])->assertRedirect();
        $otherTicket = Ticket::latest('id')->firstOrFail();
        $this->actingAs($this->helpdeskUser)->post(route('tickets.escalate', $otherTicket), ['target' => 'fop'])->assertRedirect();
        $plain = $otherTicket->fresh()->fopTask;
        $this->assertNotNull($plain);

        $response = $this->actingAs($this->fopUser)->get(route('fop-tasks.index', ['recommendation' => 'menunggu']))->assertOk();
        $numbers = $response->viewData('fopTasks')->pluck('task_number')->all();

        $this->assertSame([$recommended->task_number], $numbers);
        $this->assertNotContains($plain->task_number, $numbers);
    }

    /**
     * Drawer di papan memakai JSON — isi + URL aksi datang dari server.
     */
    public function test_drawer_payload_carries_server_rendered_action_urls_and_workload(): void
    {
        $fopTask = $this->recommendedFopTask();

        $this->actingAs($this->fopUser)
            ->getJson(route('fop-tasks.recommendation.show', [$fopTask, 'date' => now()->addDays(3)->toDateString()]))
            ->assertOk()
            ->assertJsonPath('can_review', true)
            ->assertJsonPath('review_date', now()->addDays(3)->toDateString())
            ->assertJsonPath('technicians.0.id', $this->tech->id)
            ->assertJsonPath('technicians.0.task_count', 0)
            ->assertJsonPath('urls.approve', route('fop-tasks.recommendation.approve', $fopTask))
            ->assertJsonPath('urls.reject', route('fop-tasks.recommendation.reject', $fopTask));

        // NOC: boleh melihat, tanpa URL aksi.
        $this->actingAs($this->nocUser)
            ->getJson(route('fop-tasks.recommendation.show', $fopTask))
            ->assertOk()
            ->assertJsonPath('can_review', false)
            ->assertJsonPath('urls.approve', null);
    }

    /**
     * Inti alasan drawer boleh dipakai untuk mutasi: error validasi kembali
     * sebagai 422 JSON (tampil di drawer), BUKAN redirect back() yang menutup
     * drawer dan menghilangkan pesan.
     */
    public function test_drawer_json_errors_are_422_not_redirects(): void
    {
        $fopTask = $this->recommendedFopTask();

        $this->actingAs($this->fopUser)
            ->postJson(route('fop-tasks.recommendation.reject', $fopTask), ['reason' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('reason');

        $this->tech->update(['status' => 'inactive']);
        $this->actingAs($this->fopUser)
            ->postJson(route('fop-tasks.recommendation.approve', $fopTask), ['task_date' => now()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('recommendation');

        $this->assertSame(TechnicianRecommendationStatus::MENUNGGU, $fopTask->fresh()->recommendation_status);
    }

    public function test_drawer_json_approve_returns_remaining_pending_count(): void
    {
        $fopTask = $this->recommendedFopTask();

        $this->actingAs($this->fopUser)
            ->postJson(route('fop-tasks.recommendation.approve', $fopTask), ['task_date' => now()->toDateString()])
            ->assertOk()
            ->assertJsonPath('fop_task_id', $fopTask->id)
            ->assertJsonPath('pending_count', 0);

        $this->assertSame(TaskStatus::TERJADWAL, $fopTask->fresh()->status);
    }

    public function test_board_renders_drawer_and_badge_trigger_on_table_and_mobile_card(): void
    {
        $fopTask = $this->recommendedFopTask();

        $html = $this->actingAs($this->fopUser)->get(route('fop-tasks.index'))->assertOk()->getContent();

        $this->assertStringContainsString('fopRecommendationDrawer()', $html);
        // Badge muncul dua kali: baris tabel (desktop) + kartu mobile.
        $this->assertSame(2, substr_count($html, 'data-recommendation-badge="'.$fopTask->id.'"'));
    }

    public function test_cancel_closes_pending_recommendation_with_cancel_reason(): void
    {
        $fopTask = $this->recommendedFopTask();

        $this->actingAs($this->fopUser)->putJson(route('fop-tasks.update', $fopTask), [
            'status' => TaskStatus::DIBATALKAN->value,
            'cancel_reason' => 'Pelanggan membatalkan permintaan.',
        ])->assertOk();

        $fopTask->refresh();
        $this->assertSame(TechnicianRecommendationStatus::DITOLAK, $fopTask->recommendation_status);
        $this->assertSame(FopTaskRecommendationService::AUTO_REASON_CANCELLED, $fopTask->recommendation_reject_reason);
    }
}
