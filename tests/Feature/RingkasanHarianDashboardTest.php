<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\Pop;
use App\Models\Task;
use App\Models\Ticket;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsCashLedgerScenario;
use Tests\TestCase;

/**
 * Ringkasan Harian di Dashboard Operasional (rancangan-algoritma-bantu-gelombang-4.md §3):
 * kalimat fakta HARI INI yang ikut Region scope user dan menyembunyikan
 * bagian yang modul asalnya tidak boleh dilihat user.
 */
class RingkasanHarianDashboardTest extends TestCase
{
    use BuildsCashLedgerScenario;
    use RefreshDatabase;

    private Pop $popLain;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->bootCashLedgerScenario('RHA');
        $this->popLain = $this->createPop('RHB');
        $this->travelTo('2026-12-17 14:00:00');
    }

    #[Test]
    public function owner_melihat_tiket_dan_psb_hari_ini_dari_semua_region(): void
    {
        $this->tiket($this->pop, '2026-12-17 08:00:00');
        $this->tiket($this->pop, '2026-12-17 09:00:00');
        $this->tiket($this->popLain, '2026-12-17 10:00:00');
        $this->tiket($this->pop, '2026-12-16 10:00:00'); // kemarin: tidak dihitung
        $this->psbSelesai($this->pop, '2026-12-17 11:00:00');

        $this->actingAs($this->owner())->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ringkasan hari ini')
            ->assertSee('Hari ini (17/12/2026), semua Region yang bisa Anda lihat: 3 tiket masuk.', false)
            ->assertSee('1 pemasangan (PSB) selesai.', false);
    }

    #[Test]
    public function filter_region_mempersempit_angka_dan_menyebut_nama_region(): void
    {
        $this->tiket($this->pop, '2026-12-17 08:00:00');
        $this->tiket($this->popLain, '2026-12-17 10:00:00');
        $this->tiket($this->popLain, '2026-12-17 11:00:00');

        $this->actingAs($this->owner())->get(route('dashboard', ['pop_id' => $this->popLain->id]))
            ->assertOk()
            ->assertSee('Hari ini (17/12/2026), Region RHB: 2 tiket masuk.', false);
    }

    #[Test]
    public function region_admin_hanya_menghitung_region_dalam_scope_dan_tanpa_bagian_psb(): void
    {
        $this->tiket($this->pop, '2026-12-17 08:00:00');
        $this->tiket($this->popLain, '2026-12-17 10:00:00');
        $this->tiket($this->popLain, '2026-12-17 11:00:00');
        $this->psbSelesai($this->pop, '2026-12-17 11:00:00');

        // pop_admin: scope SELECTED_POP Region RHA, tanpa task.view.all.
        $this->assertFalse($this->admin->hasPermission('task.view.all'));

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('semua Region yang bisa Anda lihat: 1 tiket masuk.', false)
            ->assertDontSee('PSB) selesai', false);
    }

    #[Test]
    public function region_di_luar_scope_lewat_query_string_membuat_kartu_diam(): void
    {
        $this->tiket($this->popLain, '2026-12-17 10:00:00');

        $this->actingAs($this->admin)->get(route('dashboard', ['pop_id' => $this->popLain->id]))
            ->assertOk()
            ->assertDontSee('Ringkasan hari ini')
            ->assertDontSee('Region RHB:', false);
    }

    #[Test]
    public function tanpa_aktivitas_hari_ini_kartu_tidak_tampil(): void
    {
        $this->tiket($this->pop, '2026-12-16 10:00:00');

        $this->actingAs($this->owner())->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Ringkasan hari ini');
    }

    #[Test]
    public function rata_rata_30_hari_hanya_muncul_bila_riwayat_sudah_30_hari(): void
    {
        $this->tiket($this->pop, '2026-12-17 08:00:00');
        $this->tiket($this->pop, '2026-12-10 08:00:00');

        $this->actingAs($this->owner())->get(route('dashboard'))
            ->assertDontSee('rata-rata harian', false);

        // 30 tiket dalam 30 hari terakhir + tiket tertua > 30 hari → rata-rata 1.
        $this->tiket($this->pop, '2026-10-01 08:00:00');
        for ($hari = 1; $hari <= 29; $hari++) {
            $this->tiket($this->pop, now()->subDays($hari)->setTime(9, 0)->toDateTimeString());
        }

        $this->actingAs($this->owner())->get(route('dashboard'))
            ->assertSee('1 tiket masuk (rata-rata harian 30 hari: 1)', false);
    }

    private function tiket(Pop $pop, string $createdAt): Ticket
    {
        $this->urut++;
        $customer = Customer::create([
            'customer_code' => 'RH-'.$this->urut,
            'full_name' => 'Pelanggan RH '.$this->urut,
            'primary_phone' => '0812000'.$this->urut,
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'pop_id' => $pop->id,
        ]);

        $ticket = Ticket::create([
            'ticket_number' => sprintf('TKT-RH-%06d', $this->urut),
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'detail_keluhan' => 'Internet mati',
            'priority' => 'High',
            'handler' => 'helpdesk',
            'status' => 'open',
            'created_by' => $this->admin->id,
        ]);
        $ticket->forceFill(['created_at' => $createdAt])->save();

        return $ticket;
    }

    private function psbSelesai(Pop $pop, string $completedAt): Task
    {
        $this->urut++;

        return Task::create([
            'task_number' => sprintf('TASK-RH-%06d', $this->urut),
            'pop_id' => $pop->id,
            'task_type' => TaskType::PEMASANGAN->value,
            'title' => 'PSB RH',
            'status' => TaskStatus::SELESAI->value,
            'started_at' => $completedAt,
            'completed_at' => $completedAt,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);
    }
}
