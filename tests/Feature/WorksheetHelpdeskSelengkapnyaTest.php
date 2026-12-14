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
 * Worksheet Helpdesk dimuat PER TAB (permintaan user 2026-12-08): default 10
 * tiket per tab, tombol "Selengkapnya" memuat 10/25/50/100 berikutnya sesuai
 * filter aktif (tanggal, prioritas, cari). Dulu: 30 tiket aktif terbaru
 * DIGABUNG semua tab — tab yang ramai menenggelamkan tab lain, tiket ke-31 dst
 * gak bisa dibuka sama sekali, dan cari/prioritas cuma menyaring 30 itu.
 */
class WorksheetHelpdeskSelengkapnyaTest extends TestCase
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
     * @return array<int, Ticket> urut dari yang paling lama dibuat
     */
    private function makeTickets(int $count, string $prefix, string $priority = 'Medium', ?string $escalateTo = null): array
    {
        $tickets = [];
        for ($i = 1; $i <= $count; $i++) {
            $this->travel(1)->minutes();
            $detail = sprintf('%s %02d', $prefix, $i);
            $this->actingAs($this->helpdeskUser)->postJson(route('tickets.store'), [
                'type' => TaskType::MAINTENANCE->value,
                'customer_id' => $this->customer->id,
                'detail_keluhan' => $detail,
                'priority' => $priority,
            ])->assertCreated();

            $ticket = Ticket::where('detail_keluhan', $detail)->firstOrFail();
            if ($escalateTo) {
                $this->actingAs($this->helpdeskUser)
                    ->postJson(route('tickets.escalate', $ticket), ['target' => $escalateTo])
                    ->assertOk();
            }
            $tickets[] = $ticket;
        }

        return $tickets;
    }

    private function codesOf(array $items, ?string $handler = null): array
    {
        return collect($items)
            ->when($handler, fn ($c) => $c->where('handler', $handler))
            ->pluck('code')->values()->all();
    }

    #[Test]
    public function default_10_per_tab_dan_tab_ramai_tidak_menenggelamkan_tab_lain(): void
    {
        $this->makeTickets(3, 'NOC lama', escalateTo: 'noc');
        $helpdesk = $this->makeTickets(12, 'Helpdesk baru');

        $response = $this->actingAs($this->helpdeskUser)->getJson(route('tickets.worksheet-tasks'))->assertOk();

        $this->assertCount(10, $this->codesOf($response->json('tasks'), 'helpdesk'));
        $this->assertCount(3, $this->codesOf($response->json('tasks'), 'noc'));
        $this->assertTrue($response->json('has_more.helpdesk'));
        $this->assertFalse($response->json('has_more.noc'));
        // Terbaru dulu.
        $this->assertSame($helpdesk[11]->ticket_number, $this->codesOf($response->json('tasks'), 'helpdesk')[0]);
    }

    #[Test]
    public function halaman_worksheet_merender_halaman_pertama_per_tab(): void
    {
        $this->makeTickets(12, 'Helpdesk');

        $view = $this->actingAs($this->helpdeskUser)->get(route('tickets.create'))->assertOk();

        $this->assertCount(10, $view->viewData('initialTasks'));
        $this->assertTrue($view->viewData('initialHasMore')['helpdesk']);
    }

    #[Test]
    public function selengkapnya_memuat_halaman_berikutnya_tanpa_tumpang_tindih(): void
    {
        $tickets = $this->makeTickets(12, 'Helpdesk');

        $first = $this->actingAs($this->helpdeskUser)->getJson(route('tickets.worksheet-tasks'))->json('tasks');
        $next = $this->actingAs($this->helpdeskUser)
            ->getJson(route('tickets.worksheet-tasks', ['tab' => 'helpdesk', 'offset' => 10, 'limit' => 10]))
            ->assertOk();

        $this->assertSame([$tickets[1]->ticket_number, $tickets[0]->ticket_number], $this->codesOf($next->json('items')));
        $this->assertFalse($next->json('has_more'));
        $this->assertSame([], array_intersect($this->codesOf($first), $this->codesOf($next->json('items'))));
    }

    #[Test]
    public function selengkapnya_mengikuti_filter_prioritas_dan_cari(): void
    {
        $high = $this->makeTickets(12, 'Penting', 'High');
        $this->makeTickets(5, 'Biasa', 'Medium');

        $page = $this->actingAs($this->helpdeskUser)
            ->getJson(route('tickets.worksheet-tasks', ['tab' => 'helpdesk', 'offset' => 10, 'limit' => 10, 'priority' => 'High']))
            ->assertOk();
        $this->assertSame([$high[1]->ticket_number, $high[0]->ticket_number], $this->codesOf($page->json('items')));

        // Cari di server: tiket tertua (di luar halaman pertama) tetap ketemu.
        $search = $this->actingAs($this->helpdeskUser)
            ->getJson(route('tickets.worksheet-tasks', ['q' => 'Penting 01']))
            ->assertOk();
        $this->assertSame([$high[0]->ticket_number], $this->codesOf($search->json('tasks')));
    }

    #[Test]
    public function snapshot_menghormati_jumlah_yang_sudah_dimuat_per_tab(): void
    {
        $this->makeTickets(30, 'Helpdesk');

        $response = $this->actingAs($this->helpdeskUser)
            ->getJson(route('tickets.worksheet-tasks', ['limits' => ['helpdesk' => 25]]))
            ->assertOk();

        $this->assertCount(25, $response->json('tasks'));
        $this->assertTrue($response->json('has_more.helpdesk'));
    }

    #[Test]
    public function tab_selesai_juga_bertahap(): void
    {
        foreach ($this->makeTickets(12, 'Beres') as $ticket) {
            $this->actingAs($this->helpdeskUser)->postJson(route('tickets.close', $ticket), ['reason' => 'ok'])->assertOk();
        }

        $first = $this->actingAs($this->helpdeskUser)->getJson(route('tickets.worksheet-tasks'))->assertOk();
        $this->assertCount(10, $first->json('done'));
        $this->assertTrue($first->json('has_more.selesai'));

        $next = $this->actingAs($this->helpdeskUser)
            ->getJson(route('tickets.worksheet-tasks', ['tab' => 'selesai', 'offset' => 10, 'limit' => 10]))
            ->assertOk();
        $this->assertCount(2, $next->json('items'));
    }

    #[Test]
    public function parameter_tidak_valid_ditolak(): void
    {
        foreach ([
            ['tab' => 'semua'],
            ['tab' => 'helpdesk', 'limit' => 501],
            ['tab' => 'helpdesk', 'offset' => -1],
            ['priority' => 'Sangat'],
        ] as $query) {
            $this->actingAs($this->helpdeskUser)
                ->getJson(route('tickets.worksheet-tasks', $query))
                ->assertUnprocessable();
        }
    }
}
