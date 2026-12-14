<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\TechnicianRecommendationStatus;
use App\Models\City;
use App\Models\Customer;
use App\Models\District;
use App\Models\FopTaskTeam;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Village;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketFeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * NOC menyertakan rekomendasi teknisi + tanggal saat Assign FOP
 * (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md §5.2).
 *
 * Inti yang dijaga: rekomendasi = SARAN. FopTask tetap Draft TANPA teknisi
 * (pivot kosong, tanpa Task eksekusi, tanpa tim harian) sampai FOP setuju.
 */
class NocTechnicianRecommendationEscalateTest extends TestCase
{
    use RefreshDatabase;

    private User $nocUser;

    private User $helpdeskUser;

    private User $tech;

    private User $tech2;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(TicketFeatureSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->nocUser = $this->makeUser('noc');
        $this->helpdeskUser = $this->makeUser('helpdesk');
        $this->tech = $this->makeUser('teknisi');
        $this->tech2 = $this->makeUser('teknisi');

        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Babadan']);
        $village = Village::create(['district_id' => $district->id, 'name' => 'Polorejo', 'postal_code' => '63491']);
        $pop = Pop::create([
            'name' => 'Region Polorejo', 'code' => 'POP-PLR', 'type' => 'branch',
            'address' => 'Polorejo', 'status' => 'active', 'city_id' => $city->id,
        ]);

        $this->customer = Customer::factory()->create(['pop_id' => $pop->id, 'village_id' => $village->id]);
    }

    private function makeUser(string $roleCode): User
    {
        $role = Role::where('code', $roleCode)->first();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $user->roleScopes()->create(['role_id' => $role->id, 'scope_type' => ScopeType::ALL_POP->value]);

        return $user;
    }

    private function ticketAtNoc(): Ticket
    {
        $this->actingAs($this->helpdeskUser)->post(route('tickets.store'), [
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $this->customer->id,
            'detail_keluhan' => 'Internet mati total sejak pagi.',
            'priority' => 'High',
        ])->assertRedirect();

        $ticket = Ticket::latest('id')->firstOrFail();
        $this->actingAs($this->helpdeskUser)->post(route('tickets.escalate', $ticket), ['target' => 'noc'])->assertRedirect();

        return $ticket->fresh();
    }

    public function test_noc_role_holds_recommend_permission_from_seeder(): void
    {
        $this->assertTrue($this->nocUser->hasPermission('tickets.recommend'));
        $this->assertFalse($this->helpdeskUser->hasPermission('tickets.recommend'));
    }

    public function test_noc_recommendation_is_stored_while_fop_task_stays_unassigned_draft(): void
    {
        $ticket = $this->ticketAtNoc();
        $date = now()->addDay()->toDateString();

        $this->actingAs($this->nocUser)->post(route('tickets.escalate', $ticket), [
            'target' => 'fop',
            'recommended_technicians' => [$this->tech->id, $this->tech2->id],
            'recommended_task_date' => $date,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $fopTask = $ticket->fresh()->fopTask;

        $this->assertSame(TechnicianRecommendationStatus::MENUNGGU, $fopTask->recommendation_status);
        $this->assertSame([$this->tech->id, $this->tech2->id], $fopTask->recommended_technician_ids);
        $this->assertSame($date, $fopTask->recommended_task_date->toDateString());
        $this->assertSame($this->nocUser->id, $fopTask->recommended_by);

        // Saran, bukan jadwal: tidak bocor ke pivot / Task / tim harian.
        $this->assertSame(TaskStatus::DRAFT, $fopTask->status);
        $this->assertSame(0, $fopTask->technicians()->count());
        $this->assertNull($fopTask->task_id);
        $this->assertSame(0, FopTaskTeam::count());
    }

    public function test_escalate_without_recommendation_keeps_old_behaviour(): void
    {
        $ticket = $this->ticketAtNoc();

        $this->actingAs($this->nocUser)->post(route('tickets.escalate', $ticket), ['target' => 'fop'])->assertRedirect();

        $fopTask = $ticket->fresh()->fopTask;
        $this->assertNull($fopTask->recommendation_status);
        $this->assertNull($fopTask->recommended_technician_ids);
    }

    public function test_helpdesk_crafted_recommendation_is_rejected_not_silently_dropped(): void
    {
        $this->actingAs($this->helpdeskUser)->post(route('tickets.store'), [
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $this->customer->id,
            'detail_keluhan' => 'Internet mati.',
            'priority' => 'High',
        ])->assertRedirect();
        $ticket = Ticket::latest('id')->firstOrFail();

        $this->actingAs($this->helpdeskUser)->postJson(route('tickets.escalate', $ticket), [
            'target' => 'fop',
            'recommended_technicians' => [$this->tech->id],
            'recommended_task_date' => now()->toDateString(),
        ])->assertStatus(422);

        $this->assertNull($ticket->fresh()->fop_task_id, 'Tiket tidak boleh terkirim ke FOP kalau rekomendasinya ditolak.');
    }

    public function test_non_technician_inactive_technician_and_past_date_are_rejected(): void
    {
        $ticket = $this->ticketAtNoc();
        $inactive = $this->makeUser('teknisi');
        $inactive->update(['status' => 'inactive']);

        foreach ([
            [[$this->helpdeskUser->id], now()->toDateString()],
            [[$inactive->id], now()->toDateString()],
            [[$this->tech->id], now()->subDay()->toDateString()],
            [[$this->tech->id], null],
        ] as [$ids, $date]) {
            $this->actingAs($this->nocUser)->postJson(route('tickets.escalate', $ticket), [
                'target' => 'fop',
                'recommended_technicians' => $ids,
                'recommended_task_date' => $date,
            ])->assertStatus(422);
        }

        $this->assertNull($ticket->fresh()->fop_task_id);
    }

    public function test_recommend_dialog_is_rendered_only_for_permission_holders(): void
    {
        $ticket = $this->ticketAtNoc();
        $dialogMarker = 'x-on:open-recommend-fop.window';

        $this->actingAs($this->nocUser)->get(route('noc.worksheet'))->assertOk()->assertSee($dialogMarker, false);
        $this->actingAs($this->nocUser)->get(route('tickets.show', $ticket))->assertOk()->assertSee($dialogMarker, false)
            ->assertSee('openRecommendFopDetail(', false);
        $this->actingAs($this->helpdeskUser)->get(route('tickets.show', $ticket))->assertOk()->assertDontSee($dialogMarker, false);
    }

    public function test_recommendation_technicians_endpoint_requires_permission_and_lists_workload(): void
    {
        $this->actingAs($this->helpdeskUser)
            ->getJson(route('tickets.recommendation-technicians', ['date' => now()->toDateString()]))
            ->assertForbidden();

        $this->actingAs($this->nocUser)
            ->getJson(route('tickets.recommendation-technicians', ['date' => now()->toDateString()]))
            ->assertOk()
            ->assertJsonFragment(['id' => $this->tech->id, 'task_count' => 0]);
    }
}
