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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tipe O-REQ & INFR REQ ikut bisa diajukan lewat Ticketing (dulu cuma MTN &
 * C-REQ — store() menolak 422 "Tipe ticket hanya boleh MTN atau C-REQ.").
 * Pelanggan opsional: boleh pilih pelanggan, boleh juga label bebas + POP
 * manual — tapi POP manualnya wajib Cabang, aturan yang sama dengan FopTask
 * O-REQ/INFR (FopTaskInfrastructureScopeService), supaya FopTask hasil
 * eskalasi tetap bisa diedit FOP.
 */
class TicketOreqInfrTypeTest extends TestCase
{
    use RefreshDatabase;

    private User $helpdeskUser;

    private Customer $customer;

    private Pop $cabang;

    private Pop $miniPop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(TicketFeatureSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $role = Role::where('code', 'helpdesk')->first();
        $this->helpdeskUser = User::factory()->create(['role_id' => $role->id]);
        $this->helpdeskUser->roleScopes()->create([
            'role_id' => $role->id,
            'scope_type' => ScopeType::ALL_POP->value,
        ]);

        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Babadan']);
        $village = Village::create(['district_id' => $district->id, 'name' => 'Polorejo', 'postal_code' => '63491']);

        $this->cabang = Pop::create([
            'name' => 'POP Jetis',
            'code' => 'POP-JTS',
            'type' => 'cabang',
            'address' => 'Jetis',
            'status' => 'active',
            'city_id' => $city->id,
        ]);

        $this->miniPop = Pop::create([
            'name' => 'Mini POP Jetis Utara',
            'code' => 'MP-JTS-U',
            'type' => 'mini_pop',
            'parent_id' => $this->cabang->id,
            'address' => 'Jetis',
            'status' => 'active',
            'city_id' => $city->id,
        ]);

        $this->customer = Customer::factory()->create([
            'pop_id' => $this->cabang->id,
            'village_id' => $village->id,
            'full_name' => 'Pelanggan A',
        ]);
    }

    public static function networkTypes(): array
    {
        return [
            'O-REQ' => [TaskType::OREQ],
            'INFR REQ' => [TaskType::INFR],
        ];
    }

    #[Test]
    #[DataProvider('networkTypes')]
    public function tiket_tipe_jaringan_bisa_dibuat_tanpa_pelanggan_dengan_pop_cabang(TaskType $type): void
    {
        $this->actingAs($this->helpdeskUser)->postJson(route('tickets.store'), [
            'type' => $type->value,
            'search_label' => 'ODP JTS 13 tiang miring',
            'pop_id' => $this->cabang->id,
            'detail_keluhan' => 'Tiang ODP miring kena truk',
            'priority' => 'Medium',
        ])->assertCreated();

        $ticket = Ticket::firstOrFail();
        $this->assertSame($type, $ticket->type);
        $this->assertNull($ticket->customer_id);
        $this->assertSame($this->cabang->id, $ticket->pop_id);
        $this->assertSame('ODP JTS 13 tiang miring', $ticket->customer_name);
    }

    #[Test]
    #[DataProvider('networkTypes')]
    public function tiket_tipe_jaringan_bisa_dibuat_dengan_pelanggan(TaskType $type): void
    {
        $this->actingAs($this->helpdeskUser)->postJson(route('tickets.store'), [
            'type' => $type->value,
            'customer_id' => $this->customer->id,
            'detail_keluhan' => 'Kabel drop pelanggan putus di tiang',
            'priority' => 'Medium',
        ])->assertCreated();

        $ticket = Ticket::firstOrFail();
        $this->assertSame($type, $ticket->type);
        $this->assertSame($this->customer->id, $ticket->customer_id);
        $this->assertSame($this->cabang->id, $ticket->pop_id);
    }

    /**
     * Keputusan user 2026-12-08: POP manual O-REQ/INFR boleh Pusat, Cabang,
     * maupun Mini POP — tiket menyimpan POP apa adanya.
     */
    #[Test]
    #[DataProvider('networkTypes')]
    public function tiket_tipe_jaringan_tanpa_pelanggan_boleh_pakai_mini_pop_dan_pusat(TaskType $type): void
    {
        $pusat = Pop::create([
            'name' => 'Kantor Pusat',
            'code' => 'PST',
            'type' => 'pusat',
            'address' => 'Ponorogo',
            'status' => 'active',
        ]);

        foreach ([$this->miniPop, $pusat] as $pop) {
            $this->actingAs($this->helpdeskUser)->postJson(route('tickets.store'), [
                'type' => $type->value,
                'search_label' => 'Label '.$pop->code,
                'pop_id' => $pop->id,
                'detail_keluhan' => 'Pekerjaan jaringan',
                'priority' => 'Medium',
            ])->assertCreated();

            $this->assertSame($pop->id, Ticket::where('customer_name', 'Label '.$pop->code)->value('pop_id'));
        }
    }

    /**
     * Form FOP O-REQ/INFR cuma terima POP Cabang (FopTaskController) — tiket
     * Mini POP yang dieskalasi dinaikkan ke Cabang induknya, supaya FOP bisa
     * langsung menyimpan Edit task tanpa memilih ulang Cabang. Tiket tetap
     * menyimpan Mini POP aslinya.
     */
    #[Test]
    #[DataProvider('networkTypes')]
    public function eskalasi_tiket_jaringan_mini_pop_membentuk_fop_task_di_cabang_induk(TaskType $type): void
    {
        $this->actingAs($this->helpdeskUser)->postJson(route('tickets.store'), [
            'type' => $type->value,
            'search_label' => 'ODP JTS-U 02',
            'pop_id' => $this->miniPop->id,
            'detail_keluhan' => 'Tiang ODP miring',
            'priority' => 'Medium',
        ])->assertCreated();

        $ticket = Ticket::firstOrFail();

        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.escalate', $ticket), ['target' => 'fop'])
            ->assertOk();

        $this->assertSame($this->cabang->id, $ticket->fresh()->fopTask->pop_id);
        $this->assertSame($this->miniPop->id, $ticket->fresh()->pop_id);
    }

    #[Test]
    public function eskalasi_tiket_mtn_mini_pop_tetap_di_mini_pop(): void
    {
        $this->actingAs($this->helpdeskUser)->postJson(route('tickets.store'), [
            'type' => TaskType::MAINTENANCE->value,
            'search_label' => 'ODP JTS 13 LOS',
            'pop_id' => $this->miniPop->id,
            'detail_keluhan' => 'ODP LOS',
            'priority' => 'High',
        ])->assertCreated();

        $ticket = Ticket::firstOrFail();

        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.escalate', $ticket), ['target' => 'fop'])
            ->assertOk();

        $this->assertSame($this->miniPop->id, $ticket->fresh()->fopTask->pop_id);
    }

    #[Test]
    public function tipe_otomatis_tetap_ditolak_di_ticketing(): void
    {
        $this->actingAs($this->helpdeskUser)->postJson(route('tickets.store'), [
            'type' => TaskType::SURVEY->value,
            'customer_id' => $this->customer->id,
            'detail_keluhan' => 'x',
            'priority' => 'Medium',
        ])->assertUnprocessable()->assertJsonValidationErrors('type');
    }

    #[Test]
    public function dropdown_tipe_tiket_menampilkan_oreq_dan_infr(): void
    {
        $this->actingAs($this->helpdeskUser)->get(route('tickets.create'))
            ->assertOk()
            ->assertSee('O-REQ — Office Request')
            ->assertSee('INFR REQ — Infrastruktur Request');
    }

    #[Test]
    public function eskalasi_tiket_infr_ke_fop_membentuk_fop_task_infr_di_cabang(): void
    {
        $this->actingAs($this->helpdeskUser)->postJson(route('tickets.store'), [
            'type' => TaskType::INFR->value,
            'search_label' => 'ODP JTS 13 tiang miring',
            'pop_id' => $this->cabang->id,
            'detail_keluhan' => 'Tiang ODP miring kena truk',
            'priority' => 'Medium',
        ])->assertCreated();

        $ticket = Ticket::firstOrFail();

        $this->actingAs($this->helpdeskUser)
            ->postJson(route('tickets.escalate', $ticket), ['target' => 'fop'])
            ->assertOk();

        $fopTask = $ticket->fresh()->fopTask;
        $this->assertNotNull($fopTask);
        $this->assertSame(TaskType::INFR, $fopTask->category);
        $this->assertSame($this->cabang->id, $fopTask->pop_id);
        $this->assertNull($fopTask->customer_id);

        // Detail Task FOP menampilkan section Detail Ticket juga untuk INFR
        // asal Ticketing (dulu cuma MTN/C-REQ — detail keluhan kepotong
        // ke kolom issue 255 char).
        $this->loginAsAdmin();
        $this->get(route('fop-tasks.history.show', $fopTask->id))
            ->assertOk()
            ->assertSee('Detail Ticket')
            ->assertSee($ticket->ticket_number);
    }

    /**
     * Form tiket di /fop-tasks & portal staf (QR pelanggan) SELALU tentang
     * satu pelanggan — O-REQ/INFR di /fop-tasks tetap pakai form FOP sendiri
     * (scope titik/kabel + rencana kerja), bukan dialihkan ke form tiket.
     */
    #[Test]
    public function tipe_tiket_pelanggan_tetap_cuma_mtn_dan_creq(): void
    {
        $this->assertSame(
            [TaskType::MAINTENANCE->value, TaskType::CREQ->value],
            TaskType::customerTicketValues()
        );
        $this->assertSame(
            [TaskType::MAINTENANCE->value, TaskType::CREQ->value, TaskType::OREQ->value, TaskType::INFR->value],
            TaskType::ticketValues()
        );
    }
}
