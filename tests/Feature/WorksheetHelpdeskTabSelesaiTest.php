<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\City;
use App\Models\Customer;
use App\Models\District;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Village;
use App\Services\EffectiveAccessService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketFeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tab "Selesai" di Worksheet Helpdesk (permintaan user 2026-12-08): tiket
 * yang selesai HARI INI, digerbangi `tickets.selesai.view` (permission
 * Halaman Selesai). "Selesai" mengikuti bucket Halaman Selesai; "hari ini"
 * = `resolved_at` untuk tiket yang ditutup Helpdesk/NOC, `tasks.completed_at`
 * untuk tiket jalur FOP (resolved_at tiket FOP = waktu diserahkan ke FOP,
 * bukan waktu selesai).
 */
class WorksheetHelpdeskTabSelesaiTest extends TestCase
{
    use RefreshDatabase;

    private User $helpdeskUser;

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

        $this->helpdeskUser = $this->makeUser('helpdesk');

        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Babadan']);
        $village = Village::create(['district_id' => $district->id, 'name' => 'Polorejo', 'postal_code' => '63491']);

        $this->pop = Pop::create([
            'name' => 'Region Polorejo',
            'code' => 'POP-PLR',
            'type' => 'cabang',
            'address' => 'Polorejo',
            'status' => 'active',
            'city_id' => $city->id,
        ]);

        $this->customer = Customer::factory()->create([
            'pop_id' => $this->pop->id,
            'village_id' => $village->id,
            'full_name' => 'Budi Santoso',
        ]);
    }

    private function makeUser(string $roleCode): User
    {
        $role = Role::where('code', $roleCode)->first();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $user->roleScopes()->create([
            'role_id' => $role->id,
            'scope_type' => ScopeType::ALL_POP->value,
        ]);

        return $user;
    }

    private function submitTicket(string $detail = 'Internet mati total'): Ticket
    {
        $this->actingAs($this->helpdeskUser)->postJson(route('tickets.store'), [
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $this->customer->id,
            'detail_keluhan' => $detail,
            'priority' => 'Medium',
        ])->assertCreated();

        return Ticket::where('detail_keluhan', $detail)->firstOrFail();
    }

    private function closeTicket(Ticket $ticket): void
    {
        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.close', $ticket), ['reason' => 'Restart modem, normal'])
            ->assertOk();
    }

    /**
     * Jalur nyata: eskalasi ke FOP → FOP assign teknisi (Task kebentuk) →
     * Task selesai (status + completed_at, seperti TaskService::complete()).
     */
    private function completeViaFop(Ticket $ticket, \DateTimeInterface $completedAt): void
    {
        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.escalate', $ticket), ['target' => 'fop'])
            ->assertOk();

        $fopTask = $ticket->fresh()->fopTask;
        $fopUser = $this->makeUser('fop');
        $teknisi = $this->makeUser('teknisi');

        $this->actingAs($fopUser)->put(route('fop-tasks.update', $fopTask), [
            'task_date' => now()->toDateString(),
            'issue' => $fopTask->issue,
            'notes' => $fopTask->notes,
            'status' => 'draft',
            'priority' => $fopTask->priority->value,
            'technicians' => [$teknisi->id],
        ])->assertRedirect();

        $task = $fopTask->fresh()->task;
        $this->assertNotNull($task);

        $task->update(['status' => TaskStatus::SELESAI, 'completed_at' => $completedAt]);

        $this->assertSame(TaskStatus::SELESAI, $fopTask->fresh()->status);
    }

    private function doneCodes(): array
    {
        return collect($this->actingAs($this->helpdeskUser)
            ->getJson(route('tickets.worksheet-tasks'))
            ->assertOk()
            ->json('done'))->pluck('code')->all();
    }

    #[Test]
    public function tiket_ditutup_helpdesk_hari_ini_masuk_tab_selesai_dan_keluar_antrean(): void
    {
        $ticket = $this->submitTicket();
        $this->closeTicket($ticket);

        $response = $this->actingAs($this->helpdeskUser)->getJson(route('tickets.worksheet-tasks'))->assertOk();

        $this->assertSame([$ticket->ticket_number], collect($response->json('done'))->pluck('code')->all());
        $this->assertNotContains($ticket->ticket_number, collect($response->json('tasks'))->pluck('code')->all());
    }

    #[Test]
    public function tiket_ditutup_kemarin_tidak_masuk_tab_selesai(): void
    {
        $ticket = $this->submitTicket();
        $this->closeTicket($ticket);
        $ticket->forceFill(['resolved_at' => now()->subDay()])->save();

        $this->assertSame([], $this->doneCodes());
    }

    #[Test]
    public function tiket_fop_masuk_tab_selesai_saat_task_teknisi_selesai_hari_ini(): void
    {
        $today = $this->submitTicket('Kabel putus hari ini');
        $this->completeViaFop($today, now());

        $this->assertSame([$today->ticket_number], $this->doneCodes());
    }

    /**
     * resolved_at tiket FOP = waktu diserahkan (hari ini), tapi task-nya
     * selesai kemarin → BUKAN "selesai hari ini".
     */
    #[Test]
    public function tiket_fop_yang_tasknya_selesai_kemarin_tidak_masuk_tab_selesai(): void
    {
        $ticket = $this->submitTicket();
        $this->completeViaFop($ticket, now()->subDay());

        $this->assertSame([], $this->doneCodes());
    }

    #[Test]
    public function tiket_fop_yang_tasknya_belum_selesai_tidak_masuk_tab_selesai(): void
    {
        $ticket = $this->submitTicket();
        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.escalate', $ticket), ['target' => 'fop'])
            ->assertOk();

        $this->assertSame([], $this->doneCodes());
    }

    #[Test]
    public function tiket_dibatalkan_tidak_masuk_tab_selesai(): void
    {
        $ticket = $this->submitTicket();
        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.cancel', $ticket), ['reason' => 'Pelanggan salah lapor'])
            ->assertOk();

        $this->assertSame([], $this->doneCodes());
    }

    #[Test]
    public function tab_selesai_tidak_bocor_lintas_pop(): void
    {
        $otherPop = Pop::create(['name' => 'Region Lain', 'code' => 'POP-LN', 'type' => 'cabang', 'address' => 'x', 'status' => 'active']);
        $ticket = $this->submitTicket();
        $this->closeTicket($ticket);

        $role = Role::where('code', 'helpdesk')->first();
        $scoped = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $scope = $scoped->roleScopes()->create(['role_id' => $role->id, 'scope_type' => ScopeType::SELECTED_POP->value]);
        $scope->targets()->create(['pop_id' => $otherPop->id]);

        $this->actingAs($scoped)->getJson(route('tickets.worksheet-tasks'))
            ->assertOk()
            ->assertJsonPath('done', []);
    }

    #[Test]
    public function tanpa_permission_halaman_selesai_tab_tidak_muncul_dan_data_kosong(): void
    {
        $ticket = $this->submitTicket();
        $this->closeTicket($ticket);

        $role = Role::where('code', 'helpdesk')->first();
        $role->permissions()->detach(Permission::where('code', 'tickets.selesai.view')->value('id'));
        app(EffectiveAccessService::class)->clearCache($this->helpdeskUser);

        $this->assertSame([], $this->doneCodes());

        $this->actingAs($this->helpdeskUser)->get(route('tickets.create'))
            ->assertOk()
            ->assertDontSee("value: 'selesai'", false);
    }

    #[Test]
    public function halaman_worksheet_merender_tab_selesai_dengan_data_awal(): void
    {
        $ticket = $this->submitTicket();
        $this->closeTicket($ticket);

        $this->actingAs($this->helpdeskUser)->get(route('tickets.create'))
            ->assertOk()
            ->assertSee("value: 'selesai'", false)
            ->assertSee($ticket->ticket_number)
            ->assertSee(route('tickets.selesai'));
    }
}
