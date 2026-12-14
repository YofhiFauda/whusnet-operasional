<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Enums\TaskType;
use App\Enums\TicketHandler;
use App\Enums\TicketHandlingStatus;
use App\Models\City;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketIssueCategory;
use App\Models\User;
use App\Services\EffectiveAccessService;
use App\Services\TicketService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketFeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * NOC ber-permission lengkap tidak punya tombol aksi dan tidak bisa menambah
 * pelanggan terdampak pada tiket yang masih di tangan Helpdesk, karena
 * kepemilikan tiket dikunci per kode role. Dibuka lewat `tickets.act_any`.
 */
class TicketNocCannotActOnHelpdeskTicketTest extends TestCase
{
    use RefreshDatabase;

    private User $noc;

    private User $helpdesk;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(TicketFeatureSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $city = City::create(['name' => 'Ponorogo']);
        $this->pop = Pop::create([
            'name' => 'Region Jetis',
            'code' => 'POP-JTS',
            'type' => 'branch',
            'address' => 'Jetis',
            'status' => 'active',
            'city_id' => $city->id,
        ]);

        $this->noc = $this->userWithRole('noc');
        $this->helpdesk = $this->userWithRole('helpdesk');
    }

    private function userWithRole(string $code): User
    {
        $role = Role::where('code', $code)->firstOrFail();
        $user = User::factory()->create(['role_id' => $role->id]);
        $user->roleScopes()->create(['role_id' => $role->id, 'scope_type' => ScopeType::ALL_POP->value]);

        return $user;
    }

    private function helpdeskBatchTicket(): Ticket
    {
        $category = TicketIssueCategory::create([
            'name' => 'ODP LOS',
            'default_priority' => 'High',
            'sla_source' => 'prioritas',
            'is_active' => true,
            'is_batch' => true,
        ]);

        $this->actingAs($this->helpdesk)->postJson(route('tickets.store'), [
            'type' => TaskType::MAINTENANCE->value,
            'issue_category_id' => $category->id,
            'search_label' => 'ODP JTS 13 LOS',
            'pop_id' => $this->pop->id,
            'detail_keluhan' => 'Beberapa pelanggan terdampak',
            'priority' => 'High',
        ])->assertSuccessful();

        return Ticket::query()->latest('id')->firstOrFail();
    }

    #[Test]
    public function noc_bisa_menambah_pelanggan_terdampak_di_tiket_helpdesk(): void
    {
        $ticket = $this->helpdeskBatchTicket();

        $this->actingAs($this->noc)
            ->postJson(route('tickets.batch-members.store', $ticket), ['customer_name' => 'Budi'])
            ->assertCreated();
    }

    #[Test]
    public function noc_dapat_tombol_aksi_dan_bisa_memproses_tiket_helpdesk(): void
    {
        $ticket = $this->helpdeskBatchTicket();

        $flags = $ticket->actionFlagsFor($this->noc);
        $this->assertTrue($flags['can_close']);
        $this->assertTrue($flags['can_escalate_noc']);
        $this->assertTrue($flags['can_escalate_fop']);

        $this->actingAs($this->noc)
            ->postJson(route('tickets.escalate', $ticket), ['target' => 'noc'])
            ->assertOk();

        $this->assertSame(TicketHandler::NOC, $ticket->fresh()->handler);
    }

    #[Test]
    public function tanpa_act_any_noc_tetap_ditolak_di_tiket_helpdesk(): void
    {
        $ticket = $this->helpdeskBatchTicket();

        $this->noc->role->permissions()->detach(Permission::where('code', 'tickets.act_any')->value('id'));
        app(EffectiveAccessService::class)->clearCache($this->noc);

        $this->assertFalse($ticket->actionFlagsFor($this->noc->fresh())['can_close']);

        $this->actingAs($this->noc->fresh())
            ->postJson(route('tickets.close', $ticket))
            ->assertUnprocessable();

        $this->assertSame(TicketHandlingStatus::OPEN, $ticket->fresh()->status);
    }

    #[Test]
    public function act_any_tidak_menembus_tiket_yang_sudah_di_fop(): void
    {
        $ticket = $this->helpdeskBatchTicket();
        app(TicketService::class)->escalateToFop($ticket, $this->helpdesk);

        $this->assertFalse($ticket->fresh()->actionFlagsFor($this->noc)['can_close']);

        $this->actingAs($this->noc)
            ->postJson(route('tickets.batch-members.store', $ticket), ['customer_name' => 'Budi'])
            ->assertUnprocessable();
    }
}
