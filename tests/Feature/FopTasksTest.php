<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\District;
use App\Models\FopTask;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\Village;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class FopTasksTest extends TestCase
{
    use RefreshDatabase;

    private User $ownerUser;

    private User $fopUser;

    private User $unauthorizedUser;

    private Village $village;

    private Pop $pop;

    private User $technician1;

    private User $technician2;

    protected function setUp(): void
    {
        parent::setUp();

        // Generate features, actions, roles and permissions first
        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        // Fetch populated roles
        $ownerRole = Role::where('code', 'owner')->first();
        $fopRole = Role::where('code', 'fop')->first();
        $teknisiRole = Role::where('code', 'teknisi')->first();
        $salesRole = Role::where('code', 'sales')->first(); // Unauthorised

        // Create Users
        $this->ownerUser = User::factory()->create(['role_id' => $ownerRole->id]);
        $this->fopUser = User::factory()->create(['role_id' => $fopRole->id]);
        $this->giveAllPopScope($this->fopUser);
        $this->unauthorizedUser = User::factory()->create(['role_id' => $salesRole->id]);

        $this->technician1 = User::factory()->create(['role_id' => $teknisiRole->id, 'status' => 'active']);
        $this->technician2 = User::factory()->create(['role_id' => $teknisiRole->id, 'status' => 'active']);

        // Create location hierarchy for Area/Desa
        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Babadan']);
        $this->village = Village::create([
            'district_id' => $district->id,
            'name' => 'Polorejo',
            'postal_code' => '63491',
        ]);

        $this->pop = Pop::create([
            'name' => 'Region Polorejo',
            'code' => 'POP-PLR',
            'type' => 'branch',
            'address' => 'Polorejo',
            'status' => 'active',
            'city_id' => $city->id,
        ]);
    }

    public function test_guests_cannot_access_fop_tasks(): void
    {
        $response = $this->get(route('fop-tasks.index'));
        $response->assertRedirect('/login');
    }

    public function test_unauthorized_users_cannot_access_fop_tasks(): void
    {
        $response = $this->actingAs($this->unauthorizedUser)->get(route('fop-tasks.index'));
        $response->assertStatus(403);
    }

    public function test_authorized_users_can_view_fop_tasks(): void
    {
        $task = FopTask::create([
            'task_number' => 'TFOP-2026-0001',
            'task_date' => now(),
            'category' => 'MTN',
            'tugas' => 'Perbaikan FO Cut',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'FO CUT di tiang 5',
            'status' => 'terjadwal',
            'priority' => 'High',
        ]);

        $response = $this->actingAs($this->fopUser)->get(route('fop-tasks.index'));
        $response->assertStatus(200);
        $response->assertSee('TFOP-2026-0001');
        $response->assertSee('Perbaikan FO Cut');
        $response->assertSee('Polorejo');
    }

    public function test_can_create_fop_task(): void
    {
        $response = $this->actingAs($this->fopUser)->post(route('fop-tasks.store'), [
            'category' => 'C-REQ',
            'task_date' => now()->format('Y-m-d H:i:s'),
            'tugas' => 'Instalasi Jalur Baru Kantor',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'Request khusus',
            'status' => 'terjadwal',
            'priority' => 'Medium',
            'technicians' => [$this->technician1->id, $this->technician2->id],
        ]);

        $response->assertRedirect(route('fop-tasks.index'));
        $this->assertDatabaseHas('fop_tasks', [
            'category' => 'C-REQ',
            'tugas' => 'Instalasi Jalur Baru Kantor',
            'status' => 'terjadwal',
        ]);

        $task = FopTask::where('tugas', 'Instalasi Jalur Baru Kantor')->first();
        $this->assertCount(2, $task->technicians);
    }

    public function test_cannot_create_pending_task_without_reason(): void
    {
        $response = $this->actingAs($this->fopUser)->post(route('fop-tasks.store'), [
            'category' => 'MTN',
            'task_date' => now()->format('Y-m-d H:i:s'),
            'tugas' => 'Perbaikan Backbone',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'Backbone LOS',
            'status' => 'pending',
            'priority' => 'Urgent',
            'technicians' => [$this->technician1->id],
        ]);

        $response->assertSessionHasErrors(['pending_reason']);
    }

    public function test_can_create_pending_task_with_reason_and_date(): void
    {
        $reqDate = Carbon::today()->addDays(2)->format('Y-m-d');
        $response = $this->actingAs($this->fopUser)->post(route('fop-tasks.store'), [
            'category' => 'MTN',
            'task_date' => now()->format('Y-m-d H:i:s'),
            'tugas' => 'Perbaikan Backbone',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'Backbone LOS',
            'status' => 'pending',
            'priority' => 'Urgent',
            'pending_reason' => 'Menunggu perizinan warga',
            'client_request_date' => $reqDate,
            'technicians' => [$this->technician1->id],
        ]);

        $response->assertRedirect(route('fop-tasks.index'));
        $this->assertDatabaseHas('fop_tasks', [
            'status' => 'pending',
            'pending_reason' => 'Menunggu perizinan warga',
            'client_request_date' => $reqDate.' 00:00:00',
        ]);
    }

    /**
     * client_request_date opsional — FOP sering gak dikasih tanggal pasti
     * sama client pas minta reschedule. Alasan Pending (pending_reason) tetap
     * wajib buat jejak audit; tanggalnya cuma bantu sorting kalau ADA.
     */
    public function test_can_create_pending_task_with_reason_but_without_date(): void
    {
        $response = $this->actingAs($this->fopUser)->post(route('fop-tasks.store'), [
            'category' => 'MTN',
            'task_date' => now()->format('Y-m-d H:i:s'),
            'tugas' => 'Perbaikan Backbone',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'Backbone LOS',
            'status' => 'pending',
            'priority' => 'Urgent',
            'pending_reason' => 'Client belum kasih tanggal pasti',
            'technicians' => [$this->technician1->id],
        ]);

        $response->assertRedirect(route('fop-tasks.index'));
        $this->assertDatabaseHas('fop_tasks', [
            'status' => 'pending',
            'pending_reason' => 'Client belum kasih tanggal pasti',
            'client_request_date' => null,
        ]);
    }

    public function test_updating_status_to_cancel_sets_cancelled_at(): void
    {
        $task = FopTask::create([
            'task_number' => 'TFOP-2026-0002',
            'task_date' => now(),
            'category' => 'MTN',
            'tugas' => 'FO Cut',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'LOS',
            'status' => 'terjadwal',
            'priority' => 'High',
        ]);

        $response = $this->actingAs($this->fopUser)->put(route('fop-tasks.update', $task->id), [
            'status' => 'dibatalkan',
            'cancel_reason' => 'Test cancel',
        ]);

        $task->refresh();
        $this->assertEquals('dibatalkan', $task->status->value);
        $this->assertNotNull($task->cancelled_at);
    }

    /**
     * Pembatalan Task FOP itu KEPUTUSAN FINAL — tidak ada yang menghidupkannya
     * kembali sendiri.
     *
     * Dulu ada `fop:reset-cancelled-tasks` (dijadwalkan tiap 00:01) yang mengubah
     * task `dibatalkan` jadi `in_progress` keesokan harinya. Dihapus 2026-08-13
     * (ADHOC-34) karena:
     *   - ia menghapus keputusan manusia tiap malam tanpa jejak di riwayat tiket
     *     (FopTaskObserver cuma menulis saat status MENJADI dibatalkan, bukan saat
     *     dihidupkan lagi) — riwayat tiket berhenti di "dibatalkan" padahal
     *     task-nya hidup;
     *   - status tujuannya `in_progress` itu palsu: tidak ada teknisi yang sedang
     *     mengerjakan;
     *   - `task_date` tidak diperbarui, jadi task langsung jadi tunggakan lampau;
     *   - Task eksekusi (`tasks`) tidak ikut disentuh → FopTask dan Task berbeda
     *     status, dua sumber kebenaran yang menyimpang;
     *   - tanpa batas umur: task yang dibatalkan berbulan-bulan lalu ikut terangkat.
     *
     * Penundaan sehari punya jalurnya sendiri: Pending (dengan alasan tercatat)
     * atau ubah `task_date` lewat Edit / "Jadwalkan ke hari ini" di papan FOP.
     *
     * Test ini menjaga supaya command semacam itu tidak dihidupkan lagi diam-diam.
     */
    public function test_cancelled_task_stays_cancelled_and_is_never_auto_revived(): void
    {
        $cancelledYesterday = FopTask::create([
            'task_number' => 'TFOP-2026-0003',
            'task_date' => now(),
            'category' => 'MTN',
            'tugas' => 'FO Cut 1',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'LOS',
            'status' => 'dibatalkan',
            'priority' => 'High',
            'cancelled_at' => Carbon::yesterday(),
        ]);

        $cancelledLongAgo = FopTask::create([
            'task_number' => 'TFOP-2026-0004',
            'task_date' => now()->subDays(30),
            'category' => 'MTN',
            'tugas' => 'FO Cut 2',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'LOS',
            'status' => 'dibatalkan',
            'priority' => 'High',
            'cancelled_at' => Carbon::now()->subDays(30),
        ]);

        // Command penghidup-ulang harus benar-benar tidak ada lagi.
        $this->assertArrayNotHasKey(
            'fop:reset-cancelled-tasks',
            Artisan::all(),
            'fop:reset-cancelled-tasks dihapus 2026-08-13 — pembatalan Task FOP bersifat final.'
        );

        $cancelledYesterday->refresh();
        $cancelledLongAgo->refresh();

        $this->assertEquals('dibatalkan', $cancelledYesterday->status->value);
        $this->assertNotNull($cancelledYesterday->cancelled_at);
        $this->assertEquals('dibatalkan', $cancelledLongAgo->status->value);
        $this->assertNotNull($cancelledLongAgo->cancelled_at);
    }

    public function test_can_delete_fop_task(): void
    {
        $task = FopTask::create([
            'task_number' => 'TFOP-2026-0005',
            'task_date' => now(),
            'category' => 'MTN',
            'tugas' => 'FO Cut',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'LOS',
            'status' => 'terjadwal',
            'priority' => 'High',
        ]);

        $response = $this->actingAs($this->fopUser)->delete(route('fop-tasks.destroy', $task->id));
        $response->assertRedirect(route('fop-tasks.index'));
        $this->assertDatabaseMissing('fop_tasks', ['id' => $task->id]);
    }

    public function test_guests_cannot_access_fop_tasks_history(): void
    {
        $response = $this->get(route('fop-tasks.history'));
        $response->assertRedirect('/login');
    }

    public function test_unauthorized_users_cannot_access_fop_tasks_history(): void
    {
        $response = $this->actingAs($this->unauthorizedUser)->get(route('fop-tasks.history'));
        $response->assertStatus(403);
    }

    public function test_authorized_users_can_view_fop_tasks_history(): void
    {
        $task = FopTask::create([
            'task_number' => 'TFOP-2026-9999',
            'task_date' => now(),
            'category' => 'MTN',
            'tugas' => 'Perbaikan FO Selesai',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'Selesai',
            'status' => 'selesai',
            'priority' => 'High',
        ]);

        $response = $this->actingAs($this->fopUser)->get(route('fop-tasks.history'));
        $response->assertStatus(200);
        // task_number gak dirender sebagai teks di tabel Riwayat (cuma tugas/kategori/dst) —
        // dulu kebetulan lolos gara-gara json_encode($task) di tombol Edit yang sekarang
        // udah dihapus (Riwayat gak boleh ada aksi edit/delete lagi).
        $response->assertSee('Perbaikan FO Selesai');
    }

    public function test_fop_tasks_index_does_not_show_completed_or_cancelled_tasks(): void
    {
        $completedTask = FopTask::create([
            'task_number' => 'TFOP-2026-1000',
            'task_date' => now(),
            'category' => 'MTN',
            'tugas' => 'Sudah Selesai',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'Selesai',
            'status' => 'selesai',
            'priority' => 'High',
        ]);

        $cancelledTask = FopTask::create([
            'task_number' => 'TFOP-2026-2000',
            'task_date' => now(),
            'category' => 'MTN',
            'tugas' => 'Sudah Cancel',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'Cancelled',
            'status' => 'dibatalkan',
            'priority' => 'High',
        ]);

        $activeTask = FopTask::create([
            'task_number' => 'TFOP-2026-3000',
            'task_date' => now(),
            'category' => 'MTN',
            'tugas' => 'Masih Proses',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'Proses',
            'status' => 'terjadwal',
            'priority' => 'High',
        ]);

        $response = $this->actingAs($this->fopUser)->get(route('fop-tasks.index'));
        $response->assertStatus(200);
        $response->assertDontSee('TFOP-2026-1000');
        $response->assertDontSee('TFOP-2026-2000');
        $response->assertSee('TFOP-2026-3000');
    }

    public function test_team_conflict_still_shows_after_modal_closed_and_page_reloaded(): void
    {
        $joko = User::factory()->create(['role_id' => Role::where('code', 'teknisi')->first()->id, 'status' => 'active', 'name' => 'Joko']);
        $cagak = User::factory()->create(['role_id' => Role::where('code', 'teknisi')->first()->id, 'status' => 'active', 'name' => 'Cagak']);
        $tri = User::factory()->create(['role_id' => Role::where('code', 'teknisi')->first()->id, 'status' => 'active', 'name' => 'Tri']);
        $suci = User::factory()->create(['role_id' => Role::where('code', 'teknisi')->first()->id, 'status' => 'active', 'name' => 'Suci']);

        $date = now()->format('Y-m-d').' 08:00:00';

        $post = fn (array $techs, string $num) => $this->actingAs($this->fopUser)->post(route('fop-tasks.store'), [
            'category' => 'MTN', 'task_date' => $date, 'tugas' => $num,
            'village_id' => $this->village->id, 'pop_id' => $this->pop->id, 'issue' => 'i',
            'status' => 'terjadwal', 'priority' => 'Medium', 'technicians' => $techs,
        ]);

        $post([$joko->id, $cagak->id], 'A');
        $post([$tri->id, $suci->id], 'B');
        $post([$cagak->id, $suci->id], 'C');

        // Request pertama: session flash masih ada, modal muncul.
        $first = $this->actingAs($this->fopUser)->get(route('fop-tasks.index'));
        $first->assertStatus(200);
        $first->assertSee('Konflik Team');

        // Simulasikan user nge-close modal lalu refresh halaman lagi — session flash
        // dari request pertama udah abis dibaca, tapi konfliknya harus tetap kedeteksi
        // ulang dari state DB (task_id null + >=2 teknisi), bukan cuma dari flash sekali pakai.
        $second = $this->actingAs($this->fopUser)->get(route('fop-tasks.index'));
        $second->assertStatus(200);
        $second->assertSee('Konflik Team');

        $taskC = FopTask::where('tugas', 'C')->firstOrFail();
        $second->assertSee($taskC->task_number);
    }

    public function test_switch_technician_target_dropdown_includes_tasks_across_teams_and_filters(): void
    {
        $teknisiRole = Role::where('code', 'teknisi')->first();
        $wito = User::factory()->create(['role_id' => $teknisiRole->id, 'status' => 'active', 'name' => 'Wito']);
        $yanto = User::factory()->create(['role_id' => $teknisiRole->id, 'status' => 'active', 'name' => 'Yanto']);
        $joko = User::factory()->create(['role_id' => $teknisiRole->id, 'status' => 'active', 'name' => 'Joko']);
        $karim = User::factory()->create(['role_id' => $teknisiRole->id, 'status' => 'active', 'name' => 'Karim']);
        $abdul = User::factory()->create(['role_id' => $teknisiRole->id, 'status' => 'active', 'name' => 'Abdul']);
        $ajis = User::factory()->create(['role_id' => $teknisiRole->id, 'status' => 'active', 'name' => 'Ajis']);

        $date = now()->format('Y-m-d').' 08:00:00';

        $post = fn (array $techs, string $num) => $this->actingAs($this->fopUser)->post(route('fop-tasks.store'), [
            'category' => 'MTN', 'task_date' => $date, 'tugas' => $num,
            'village_id' => $this->village->id, 'pop_id' => $this->pop->id, 'issue' => 'i',
            'status' => 'terjadwal', 'priority' => 'Medium', 'technicians' => $techs,
        ]);

        // Task A & B => Tim 1 (Wito jembatan), Task C => Tim 2 — persis skenario yang dilaporkan.
        $post([$wito->id, $yanto->id], 'Task A');
        $post([$joko->id, $wito->id, $karim->id], 'Task B');
        $post([$abdul->id, $ajis->id], 'Task C');

        $taskA = FopTask::where('tugas', 'Task A')->firstOrFail();
        $taskB = FopTask::where('tugas', 'Task B')->firstOrFail();
        $taskC = FopTask::where('tugas', 'Task C')->firstOrFail();

        $this->assertEquals($taskA->team_id, $taskB->team_id, 'Task A & B harus 1 tim (Wito jembatan).');
        $this->assertNotEquals($taskA->team_id, $taskC->team_id, 'Task C harus tim beda.');

        // FOP lagi buka halaman DENGAN FILTER team=Tim 1 aktif (cuma nampilin Task A & B di tabel) —
        // dropdown "Task Tujuan" tetap harus nawarin Task C (tim lain), bukan cuma yang keliatan di tabel.
        $response = $this->actingAs($this->fopUser)->get(route('fop-tasks.index', ['team_id' => $taskA->team_id]));
        $response->assertStatus(200);

        // Task C sengaja gak match filter team_id ini, jadi gak nongol di baris TABEL —
        // tapi tetap wajib ditawarkan di dropdown "Task Tujuan", yang sekarang diambil
        // per tanggal lewat endpoint switch-targets (bukan lagi allTasksData yang
        // di-embed ke halaman — audit Lighthouse 2026-11-24).
        $content = $response->getContent();
        $tableStart = strpos($content, '<tbody');
        $tableSection = substr($content, $tableStart, strpos($content, '</tbody>', $tableStart) - $tableStart);
        $this->assertStringContainsString($taskA->task_number, $tableSection, 'Prasyarat: Task A tampil di tabel.');
        $this->assertStringNotContainsString($taskC->task_number, $tableSection, 'Task C seharusnya gak nongol di baris tabel karena kefilter team_id.');
        $targets = collect($this->actingAs($this->fopUser)
            ->getJson(route('fop-tasks.switch-targets', ['date' => now()->toDateString()]))
            ->assertOk()
            ->json('tasks'));
        $this->assertContains($taskC->task_number, $targets->pluck('task_number')->all(), 'Task C (tim lain, kefilter di tabel) wajib tetap jadi kandidat Task Tujuan.');
    }

    public function test_technicians_availability_returns_correct_workload_and_teams(): void
    {
        $targetDate = now()->addDays(2)->format('Y-m-d');

        // Create task for technician1 on targetDate
        $task = FopTask::create([
            'task_number' => 'TFOP-2026-9999',
            'task_date' => $targetDate.' 10:00:00',
            'category' => 'MTN',
            'tugas' => 'Perbaikan ODP',
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'Redaman tinggi',
            'status' => 'terjadwal',
            'priority' => 'Medium',
        ]);
        $task->technicians()->sync([$this->technician1->id]);

        $response = $this->actingAs($this->fopUser)->getJson(route('fop-tasks.technicians-availability', [
            'date' => $targetDate,
        ]));

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'date',
            'technicians' => [
                '*' => ['id', 'name', 'task_count', 'status_label', 'status_level', 'tasks'],
            ],
            'teams',
            'summary' => ['total', 'free', 'medium', 'busy'],
        ]);

        $data = $response->json();
        $this->assertEquals($targetDate, $data['date']);

        $tech1 = collect($data['technicians'])->firstWhere('id', $this->technician1->id);
        $tech2 = collect($data['technicians'])->firstWhere('id', $this->technician2->id);

        $this->assertNotNull($tech1);
        $this->assertNotNull($tech2);
        $this->assertEquals(1, $tech1['task_count']);
        $this->assertEquals(0, $tech2['task_count']);
        $this->assertEquals('free', $tech2['status_level']);
    }
}
