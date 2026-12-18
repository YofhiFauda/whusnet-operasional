<?php

namespace Tests\Feature;

use App\Enums\FopTaskPriority;
use App\Enums\ScopeType;
use App\Enums\TaskType;
use App\Enums\TicketHandler;
use App\Enums\TicketHandlingStatus;
use App\Enums\TicketHistoryAction;
use App\Models\City;
use App\Models\Customer;
use App\Models\District;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketIssueCategory;
use App\Models\User;
use App\Models\Village;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketFeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Worksheet Ticketing: prioritas bisa diubah dari drawer detail selama tiket
 * masih di meja Ticketing (pra-FOP, open), dan hasil cari pelanggan di form
 * Buat Tiket menampilkan Desa + Kecamatan (bukan Region).
 */
class TicketDrawerUbahPrioritasTest extends TestCase
{
    use RefreshDatabase;

    private User $helpdeskUser;

    private User $teknisiUser;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(TicketFeatureSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->helpdeskUser = $this->makeUserWithAllPopScope('helpdesk');
        $this->teknisiUser = $this->makeUserWithAllPopScope('teknisi');

        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Siman']);
        $village = Village::create(['district_id' => $district->id, 'name' => 'Kepuhrubuh', 'postal_code' => '63471']);

        $pop = Pop::create([
            'name' => 'Region Siman',
            'code' => 'POP-SMN',
            'type' => 'branch',
            'address' => 'Siman',
            'status' => 'active',
            'city_id' => $city->id,
        ]);

        $this->customer = Customer::factory()->create([
            'pop_id' => $pop->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'full_name' => 'Mulyono Jl Anggada',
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

    private function submitTicket(string $priority = 'High', ?int $categoryId = null): Ticket
    {
        $this->actingAs($this->helpdeskUser)->post(route('tickets.store'), [
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $this->customer->id,
            'issue_category_id' => $categoryId,
            'detail_keluhan' => 'Internet mati total sejak pagi.',
            'priority' => $priority,
        ])->assertRedirect();

        return Ticket::latest('id')->firstOrFail();
    }

    #[Test]
    public function pemegang_tiket_bisa_ubah_prioritas_dan_tercatat_di_riwayat(): void
    {
        $ticket = $this->submitTicket('High');

        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.priority', $ticket), ['priority' => 'Urgent'])
            ->assertOk()
            ->assertJson(['priority' => 'Urgent']);

        $this->assertSame(FopTaskPriority::URGENT, $ticket->fresh()->priority);

        $history = $ticket->histories()->where('action', TicketHistoryAction::PRIORITAS_DIUBAH)->first();
        $this->assertNotNull($history);
        $this->assertSame('High → Urgent', $history->reason);
        $this->assertSame($this->helpdeskUser->id, $history->actor_id);
        // Kolom status berisi handler & dibaca laporan eskalasi NOC — jangan diisi prioritas.
        $this->assertNull($history->from_status);
        $this->assertNull($history->to_status);
    }

    #[Test]
    public function prioritas_sama_tidak_menulis_riwayat(): void
    {
        $ticket = $this->submitTicket('High');

        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.priority', $ticket), ['priority' => 'High'])
            ->assertOk();

        $this->assertSame(0, $ticket->histories()->where('action', TicketHistoryAction::PRIORITAS_DIUBAH)->count());
    }

    #[Test]
    public function kategori_sla_prioritas_menghitung_ulang_target_sla_dari_waktu_dibuat(): void
    {
        $category = TicketIssueCategory::create([
            'name' => 'Internet Mati',
            'default_priority' => 'Medium',
            'sla_source' => 'prioritas',
            'is_active' => true,
        ]);
        $ticket = $this->submitTicket('Medium', $category->id);
        $this->assertSame(24, $ticket->sla_hours);

        $this->travel(2)->hours();

        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.priority', $ticket), ['priority' => 'Urgent'])
            ->assertOk();

        $ticket->refresh();
        $this->assertSame(4, $ticket->sla_hours);
        $this->assertTrue($ticket->sla_deadline_at->equalTo($ticket->created_at->copy()->addHours(4)));
    }

    #[Test]
    public function kategori_sla_paket_tidak_mengubah_target_sla(): void
    {
        $category = TicketIssueCategory::create([
            'name' => 'Internet Lambat',
            'default_priority' => 'Medium',
            'sla_source' => 'paket',
            'is_active' => true,
        ]);
        $ticket = $this->submitTicket('Medium', $category->id);
        $slaHours = $ticket->sla_hours;
        $deadline = $ticket->sla_deadline_at;

        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.priority', $ticket), ['priority' => 'Urgent'])
            ->assertOk();

        $ticket->refresh();
        $this->assertSame($slaHours, $ticket->sla_hours);
        $this->assertTrue($ticket->sla_deadline_at->equalTo($deadline));
    }

    #[Test]
    public function tiket_yang_sudah_di_fop_ditolak(): void
    {
        $ticket = $this->submitTicket('High');
        $this->actingAs($this->helpdeskUser)
            ->post(route('tickets.escalate', $ticket), ['target' => 'fop'])
            ->assertRedirect();
        $this->assertSame(TicketHandler::FOP, $ticket->fresh()->handler);

        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.priority', $ticket), ['priority' => 'Urgent'])
            ->assertStatus(422);

        $this->assertSame(FopTaskPriority::HIGH, $ticket->fresh()->priority);
    }

    #[Test]
    public function tiket_selesai_ditolak(): void
    {
        $ticket = $this->submitTicket('High');
        $this->actingAs($this->helpdeskUser)->post(route('tickets.close', $ticket))->assertRedirect();
        $this->assertSame(TicketHandlingStatus::CLOSED, $ticket->fresh()->status);

        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.priority', $ticket), ['priority' => 'low'])
            ->assertStatus(422);

        $this->assertSame(FopTaskPriority::HIGH, $ticket->fresh()->priority);
    }

    #[Test]
    public function tanpa_permission_update_tiket_ditolak(): void
    {
        $ticket = $this->submitTicket('High');

        $this->actingAs($this->teknisiUser)
            ->postJson(route('tickets.priority', $ticket), ['priority' => 'Urgent'])
            ->assertForbidden();

        $this->assertSame(FopTaskPriority::HIGH, $ticket->fresh()->priority);
    }

    #[Test]
    public function nilai_prioritas_di_luar_enum_ditolak(): void
    {
        $ticket = $this->submitTicket('High');

        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.priority', $ticket), ['priority' => 'Darurat'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('priority');
    }

    #[Test]
    public function detail_drawer_memberi_url_dan_flag_ubah_prioritas(): void
    {
        $ticket = $this->submitTicket('High');

        $this->actingAs($this->helpdeskUser)
            ->getJson(url("/api/tickets/{$ticket->id}/detail"))
            ->assertOk()
            ->assertJsonPath('priority_url', route('tickets.priority', $ticket))
            ->assertJsonPath('actions.can_change_priority', true);

        $this->actingAs($this->helpdeskUser)
            ->post(route('tickets.escalate', $ticket), ['target' => 'fop'])
            ->assertRedirect();

        $this->actingAs($this->helpdeskUser)
            ->getJson(url("/api/tickets/{$ticket->id}/detail"))
            ->assertOk()
            ->assertJsonPath('actions.can_change_priority', false);
    }

    #[Test]
    public function cari_pelanggan_mengembalikan_desa_dan_kecamatan(): void
    {
        $this->actingAs($this->helpdeskUser)
            ->getJson(route('tickets.lookup-customer', ['q' => 'Mulyono']))
            ->assertOk()
            ->assertJsonPath('0.desa', 'Kepuhrubuh')
            ->assertJsonPath('0.kecamatan', 'Siman');
    }
}
