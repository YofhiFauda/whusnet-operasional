<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\TicketHandler;
use App\Models\City;
use App\Models\Customer;
use App\Models\District;
use App\Models\FopTask;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Village;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaskFeatureSeeder;
use Database\Seeders\TicketFeatureSeeder;
use Database\Seeders\WorkflowTransitionPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * FOP bikin Task MTN/C-REQ langsung dari halaman Task FOP — sekarang beneran
 * lewat alur Ticketing (TicketService::create()), bukan FopTaskController::store()
 * generik. Bedanya dari submit helpdesk: FOP boleh langsung pilih teknisi &
 * jadwal di form yang sama (skip status Draft) — lihat TicketController::store().
 */
class FopTaskCreateFollowsTicketingTest extends TestCase
{
    use RefreshDatabase;

    private User $fopUser;

    private User $helpdeskUser;

    private User $tech;

    private Customer $customer;

    private Pop $pop;

    private Village $village;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(TicketFeatureSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(TaskFeatureSeeder::class);
        $this->seed(WorkflowTransitionPermissionSeeder::class);

        // TaskFeatureSeeder bikin permission BARU ('task.view.own' dkk) setelah
        // AppServiceProvider::boot() sempat register Gate dari Permission::all()
        // yang masih kosong (boot jalan sebelum seeding test ini). Tanpa
        // register ulang di sini, $user->can('task.view.own') di TaskPolicy
        // selalu false walau hasPermission() sendiri udah true — lihat pola
        // sama di TaskShowMaintenanceReportTest::setUp().
        foreach (Permission::all() as $permission) {
            if ($permission->code) {
                Gate::define($permission->code, fn ($user) => $user->hasPermission($permission->code));
            }
        }

        $this->fopUser = $this->makeUserWithAllPopScope('fop');
        $this->helpdeskUser = $this->makeUserWithAllPopScope('helpdesk');
        $this->tech = $this->makeUserWithAllPopScope('teknisi');

        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Babadan']);
        $this->village = Village::create(['district_id' => $district->id, 'name' => 'Polorejo', 'postal_code' => '63491']);

        $this->pop = Pop::create([
            'name' => 'Region Polorejo',
            'code' => 'POP-PLR',
            'type' => 'branch',
            'address' => 'Polorejo',
            'status' => 'active',
            'city_id' => $city->id,
        ]);

        $this->customer = Customer::factory()->create([
            'pop_id' => $this->pop->id,
            'village_id' => $this->village->id,
            'full_name' => 'Budi Santoso',
            // 'active' (bukan default factory 'aktif') — TaskController::searchCustomers()
            // cuma nyari status WorkflowTransition yang valid.
            'status' => 'active',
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

    private function basePayload(array $overrides = []): array
    {
        return array_merge([
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $this->customer->id,
            'detail_keluhan' => 'Internet mati total, sudah dicek dari sisi pelanggan.',
            'catatan_teknis' => 'Redaman -27 dBm.',
            'priority' => 'High',
            'origin' => 'fop_tasks',
        ], $overrides);
    }

    /**
     * Regresi toast "Bidang type wajib diisi": semua test lain di file ini
     * POST payload berisi `type` langsung, padahal modal asli cuma punya
     * dropdown `category` — jadi test hijau sementara form beneran selalu 422.
     * Test ini ngunci kontrak dari sisi view: mode Ticketing WAJIB ikut
     * ngirim `type` yang diikat ke kategori terpilih, dan di-disable di luar
     * mode Ticketing supaya gak nyasar ke fop-tasks.store.
     */
    /**
     * Regresi: field "CID / Pelanggan" di modal /fop-tasks (mode MTN/C-REQ)
     * kelihatan mati buat FOP — bukan karena `:disabled`, tapi karena
     * `searchTicketCustomer()` manggil `tickets.lookup-customer` yang digerbangi
     * `tickets.create`, permission yang sengaja FOP gak punya (ADHOC Role
     * Matrix 2026-10-02). Fetch-nya 403 diam-diam, dropdown gak pernah
     * muncul apa pun yang diketik. Sekarang lewat `tasks.search-customers`
     * (guard task.lookup, FOP punya) — pencariannya pakai nama ATAU CID
     * ATAU no. HP, bukan cuma CID.
     */
    public function test_fop_can_search_customer_by_name_for_ticket_mode_modal(): void
    {
        $response = $this->actingAs($this->fopUser)
            ->getJson(route('tasks.search-customers', ['q' => 'Budi']));

        $response->assertOk();
        $results = $response->json();
        $this->assertNotEmpty($results);
        $this->assertSame($this->customer->id, $results[0]['id']);
        $this->assertSame($this->customer->full_name, $results[0]['nama']);
        $this->assertArrayHasKey('alamat', $results[0]);
        $this->assertArrayHasKey('pop', $results[0]);
    }

    public function test_fop_can_search_customer_by_phone_for_ticket_mode_modal(): void
    {
        $this->customer->update(['primary_phone' => '081234567890']);

        $response = $this->actingAs($this->fopUser)
            ->getJson(route('tasks.search-customers', ['q' => '081234567890']));

        $response->assertOk();
        $this->assertSame($this->customer->id, $response->json('0.id'));
    }

    public function test_fop_tasks_modal_sends_type_field_required_by_tickets_store(): void
    {
        $response = $this->actingAs($this->fopUser)->get(route('fop-tasks.index'));

        $response->assertOk();
        $response->assertSee(
            '<input type="hidden" name="type" :value="modal.data.category" :disabled="!isTicketMode">',
            false
        );
    }

    public function test_fop_submitting_from_fop_tasks_page_without_technicians_creates_draft_ticket_and_redirects_to_fop_tasks(): void
    {
        $response = $this->actingAs($this->fopUser)->post(route('tickets.store'), $this->basePayload());

        $response->assertRedirect(route('fop-tasks.index'));

        $ticket = Ticket::first();
        $this->assertNotNull($ticket);
        $this->assertSame($this->fopUser->id, $ticket->created_by);
        $this->assertSame(TaskStatus::DRAFT, $ticket->fopTask->status);
        $this->assertNull($ticket->fopTask->task_id);
        $this->assertCount(0, $ticket->fopTask->technicians);
    }

    public function test_fop_submitting_with_technicians_and_task_date_immediately_schedules(): void
    {
        $taskDate = now()->addDay()->format('Y-m-d').' 09:00:00';

        $response = $this->actingAs($this->fopUser)->post(route('tickets.store'), $this->basePayload([
            'technicians' => [$this->tech->id],
            'task_date' => $taskDate,
        ]));

        $response->assertRedirect(route('fop-tasks.index'));

        $ticket = Ticket::first();
        $fopTask = $ticket->fopTask->refresh();

        $this->assertSame(TaskStatus::TERJADWAL, $fopTask->status);
        $this->assertNotNull($fopTask->task_id);
        $this->assertTrue($fopTask->technicians->contains($this->tech->id));

        $linkedTask = Task::find($fopTask->task_id);
        $this->assertSame(TaskStatus::TERJADWAL, $linkedTask->status);
        $this->assertTrue($linkedTask->teamMembers->pluck('user_id')->contains($this->tech->id));

        // Deskripsi Task eksekusi harus dari keluhan pelanggan, bukan issue generik.
        $this->assertStringContainsString('Internet mati total', $linkedTask->description);
    }

    /**
     * Regresi: description Task eksekusi CUMA dari detail_keluhan (bukan
     * digabung catatan_teknis lagi — lihat TicketService::assignTechnicians()).
     * catatan_teknis tetap harus kebaca teknisi, tapi di box "Catatan Teknis
     * (NOC)" sendiri di halaman /tasks/{id} — bukan hilang, bukan nyampur ke
     * box "Issue / Keluhan".
     */
    public function test_task_show_separates_catatan_teknis_from_description_for_teknisi(): void
    {
        $response = $this->actingAs($this->fopUser)->post(route('tickets.store'), $this->basePayload([
            'technicians' => [$this->tech->id],
            'task_date' => now()->addDay()->format('Y-m-d').' 09:00:00',
        ]));

        $ticket = Ticket::first();
        $linkedTask = Task::find($ticket->fopTask->refresh()->task_id);

        // description gak lagi kebawa 'Redaman -27 dBm.' dari catatan_teknis.
        $this->assertStringNotContainsString('Redaman -27 dBm', $linkedTask->description);
        $this->assertStringContainsString('Internet mati total', $linkedTask->description);

        $page = $this->actingAs($this->tech)->get(route('tasks.show', $linkedTask));
        $page->assertOk();
        $page->assertSee('Issue / Keluhan');
        $page->assertSee('Internet mati total, sudah dicek dari sisi pelanggan.');
        $page->assertSee('Catatan Teknis (NOC)');
        $page->assertSee('Redaman -27 dBm.');
    }

    public function test_creq_also_supported_via_fop_tasks_page(): void
    {
        $response = $this->actingAs($this->fopUser)->post(route('tickets.store'), $this->basePayload([
            'type' => TaskType::CREQ->value,
            'technicians' => [$this->tech->id],
            'task_date' => now()->format('Y-m-d').' 10:00:00',
        ]));

        $response->assertRedirect(route('fop-tasks.index'));
        $this->assertSame(TaskType::CREQ, Ticket::first()->type);
    }

    /**
     * Helpdesk gak punya fop_tasks.create — walau dia craft request dengan
     * technicians[] & origin=fop_tasks (misal lewat devtools), dua-duanya
     * WAJIB diabaikan diam-diam. Ticket tetap dibuat normal (di tangan
     * Helpdesk, BELUM ada FopTask sama sekali — FopTask cuma kebentuk kalau
     * eksplisit dieskalasi), dan redirect tetap ke tickets.show (bukan
     * fop-tasks.index).
     */
    public function test_helpdesk_cannot_self_assign_technicians_via_crafted_request(): void
    {
        $response = $this->actingAs($this->helpdeskUser)->post(route('tickets.store'), $this->basePayload([
            'technicians' => [$this->tech->id],
            'task_date' => now()->format('Y-m-d').' 09:00:00',
        ]));

        $ticket = Ticket::first();

        $response->assertRedirect(route('tickets.show', $ticket));

        $this->assertSame(TicketHandler::HELPDESK, $ticket->handler);
        $this->assertNull($ticket->fopTask);
    }

    /**
     * Kembaran kasus di atas: origin=fop_tasks doang (tanpa technicians) dari
     * helpdesk juga gak boleh ngubah tujuan redirect.
     */
    public function test_helpdesk_origin_flag_alone_does_not_redirect_to_fop_tasks(): void
    {
        $response = $this->actingAs($this->helpdeskUser)->post(route('tickets.store'), $this->basePayload());

        $ticket = Ticket::first();
        $response->assertRedirect(route('tickets.show', $ticket));
        $this->assertNull($ticket->fopTask);
    }

    /**
     * Regresi: submit TANPA origin (dari /tickets/new biasa) tetap jalan
     * persis seperti sebelumnya, gak kena pengaruh perubahan ini — beda dari
     * dua test di atas, ini emang WAJIB gak pernah bikin FopTask (bukan cuma
     * gara-gara origin/technicians diabaikan).
     */
    public function test_normal_ticketing_submission_without_origin_is_unaffected(): void
    {
        $payload = $this->basePayload();
        unset($payload['origin']);

        $response = $this->actingAs($this->helpdeskUser)->post(route('tickets.store'), $payload);

        $ticket = Ticket::first();
        $response->assertRedirect(route('tickets.show', $ticket));
        $this->assertSame(TicketHandler::HELPDESK, $ticket->handler);
        $this->assertNull($ticket->fopTask);
    }

    /**
     * Non-FOP tetap gak bisa cancel/assign lewat jalur ini — batas RBAC lama
     * (fop_tasks.create) yang tetap jadi gerbang, bukan gerbang baru.
     */
    public function test_technician_assignment_requires_fop_tasks_create_permission_not_just_tickets_create(): void
    {
        $this->assertTrue($this->helpdeskUser->hasPermission('tickets.create'));
        $this->assertFalse($this->helpdeskUser->hasPermission('fop_tasks.create'));
        $this->assertTrue($this->fopUser->hasPermission('fop_tasks.create'));
    }

    /**
     * Kategori di luar MTN/C-REQ tetap lewat FopTaskController::store() lama
     * — gak kepengaruh perubahan ini sama sekali.
     */
    public function test_non_ticket_category_still_uses_generic_fop_task_store(): void
    {
        $response = $this->actingAs($this->fopUser)->post(route('fop-tasks.store'), [
            'category' => 'O-REQ',
            'task_date' => now()->format('Y-m-d').' 08:00:00',
            'tugas' => 'Perbaikan Office',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'Router kantor mati',
            'status' => 'terjadwal',
            'priority' => 'Medium',
            'technicians' => [$this->tech->id],
        ]);

        $response->assertRedirect(route('fop-tasks.index'));
        $this->assertSame(0, Ticket::count());
        $this->assertSame(1, FopTask::where('category', 'O-REQ')->count());
    }

    /**
     * Point 1 dari kebutuhan sinkronisasi: modal "Tambah Task FOP" mode
     * Ticketing (MTN/C-REQ) harus sama persis kapabilitasnya dengan /tickets/new
     * — termasuk Lampiran, yang sebelumnya gak ada endpoint/field-nya di form ini.
     */
    public function test_fop_can_attach_evidence_when_creating_ticket_from_fop_tasks_page(): void
    {
        Storage::fake('local');

        $response = $this->actingAs($this->fopUser)->post(route('tickets.store'), $this->basePayload([
            'attachments' => [UploadedFile::fake()->image('bukti.jpg')],
        ]));

        $response->assertRedirect(route('fop-tasks.index'));

        $ticket = Ticket::first();
        $attachment = $ticket->attachments->first();

        $this->assertNotNull($attachment);
        $this->assertSame('bukti.jpg', $attachment->original_name);
        Storage::disk('local')->assertExists($attachment->file_path);
    }
}
