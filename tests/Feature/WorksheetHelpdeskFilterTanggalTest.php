<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Enums\TaskType;
use App\Models\City;
use App\Models\Customer;
use App\Models\District;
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
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Filter Tanggal Worksheet Helpdesk (permintaan user 2026-12-08): diambil
 * dari server lewat `tickets.worksheet-tasks?from=&to=`. Isi `from` saja =
 * satu tanggal, isi keduanya = rentang. Tab Ticket/NOC/FOP = tiket aktif yang
 * DIBUAT di rentang itu (tidak kena batas 30 terbaru di luar rentang); tab
 * Selesai = tiket yang SELESAI di rentang itu. Tanpa tanggal = perilaku lama
 * (aktif semua, Selesai hari ini).
 */
class WorksheetHelpdeskFilterTanggalTest extends TestCase
{
    use RefreshDatabase;

    private User $helpdeskUser;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(TicketFeatureSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $role = Role::where('code', 'helpdesk')->first();
        $this->helpdeskUser = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $this->helpdeskUser->roleScopes()->create(['role_id' => $role->id, 'scope_type' => ScopeType::ALL_POP->value]);

        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Babadan']);
        $village = Village::create(['district_id' => $district->id, 'name' => 'Polorejo', 'postal_code' => '63491']);
        $pop = Pop::create(['name' => 'Region Polorejo', 'code' => 'POP-PLR', 'type' => 'cabang', 'address' => 'x', 'status' => 'active', 'city_id' => $city->id]);

        $this->customer = Customer::factory()->create(['pop_id' => $pop->id, 'village_id' => $village->id]);
    }

    /**
     * Tiket dibuat lewat endpoint asli, lalu dimundurkan created_at-nya —
     * jalur nyata tiket "kemarin" adalah tiket yang memang dibuat kemarin.
     */
    private function ticketCreatedAt(string $date, string $detail): Ticket
    {
        $this->travelTo($date.' 10:00:00');
        $this->actingAs($this->helpdeskUser)->postJson(route('tickets.store'), [
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $this->customer->id,
            'detail_keluhan' => $detail,
            'priority' => 'Medium',
        ])->assertCreated();
        $this->travelBack();

        return Ticket::where('detail_keluhan', $detail)->firstOrFail();
    }

    private function closeAt(Ticket $ticket, string $date): void
    {
        $this->travelTo($date.' 15:00:00');
        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.close', $ticket), ['reason' => 'Normal kembali'])
            ->assertOk();
        $this->travelBack();
    }

    private function worksheet(array $query = []): array
    {
        $json = $this->actingAs($this->helpdeskUser)
            ->getJson(route('tickets.worksheet-tasks', $query))
            ->assertOk()
            ->json();

        return [
            'tasks' => collect($json['tasks'])->pluck('code')->sort()->values()->all(),
            'done' => collect($json['done'])->pluck('code')->sort()->values()->all(),

        ];
    }

    #[Test]
    public function satu_tanggal_menyaring_tiket_aktif_yang_dibuat_di_tanggal_itu(): void
    {
        $a = $this->ticketCreatedAt('2026-12-01', 'Tiket tgl 1');
        $b = $this->ticketCreatedAt('2026-12-02', 'Tiket tgl 2');

        $result = $this->worksheet(['from' => '2026-12-01']);

        $this->assertSame([$a->ticket_number], $result['tasks']);
        $this->assertNotContains($b->ticket_number, $result['tasks']);
    }

    #[Test]
    public function rentang_tanggal_menyaring_tiket_aktif_inklusif(): void
    {
        $a = $this->ticketCreatedAt('2026-12-01', 'Tiket tgl 1');
        $b = $this->ticketCreatedAt('2026-12-03', 'Tiket tgl 3');
        $this->ticketCreatedAt('2026-12-05', 'Tiket tgl 5');

        $result = $this->worksheet(['from' => '2026-12-01', 'to' => '2026-12-03']);

        $this->assertSame(collect([$a->ticket_number, $b->ticket_number])->sort()->values()->all(), $result['tasks']);
    }

    #[Test]
    public function tab_selesai_ikut_tanggal_selesai_bukan_tanggal_dibuat(): void
    {
        $dibuatTgl1SelesaiTgl2 = $this->ticketCreatedAt('2026-12-01', 'Dibuat 1 selesai 2');
        $this->closeAt($dibuatTgl1SelesaiTgl2, '2026-12-02');

        $this->assertSame([$dibuatTgl1SelesaiTgl2->ticket_number], $this->worksheet(['from' => '2026-12-02'])['done']);
        $this->assertSame([], $this->worksheet(['from' => '2026-12-01'])['done']);
        $this->assertSame([$dibuatTgl1SelesaiTgl2->ticket_number], $this->worksheet(['from' => '2026-12-01', 'to' => '2026-12-05'])['done']);
    }

    #[Test]
    public function tanpa_tanggal_perilaku_lama_aktif_semua_dan_selesai_hari_ini(): void
    {
        $lama = $this->ticketCreatedAt('2026-11-01', 'Tiket lama aktif');
        $kemarin = $this->ticketCreatedAt(now()->subDay()->toDateString(), 'Selesai kemarin');
        $this->closeAt($kemarin, now()->subDay()->toDateString());

        $result = $this->worksheet();

        $this->assertSame([$lama->ticket_number], $result['tasks']);
        $this->assertSame([], $result['done']);
    }

    #[Test]
    public function tanggal_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->helpdeskUser)
            ->getJson(route('tickets.worksheet-tasks', ['from' => 'bukan-tanggal']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('from');

        $this->actingAs($this->helpdeskUser)
            ->getJson(route('tickets.worksheet-tasks', ['from' => '2026-12-05', 'to' => '2026-12-01']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    #[Test]
    public function sampai_tanpa_dari_ditolak(): void
    {
        $this->actingAs($this->helpdeskUser)
            ->getJson(route('tickets.worksheet-tasks', ['to' => '2026-12-05']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('from');
    }
}
