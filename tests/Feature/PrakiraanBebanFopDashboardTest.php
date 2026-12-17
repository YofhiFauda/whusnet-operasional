<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\Pop;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsCashLedgerScenario;
use Tests\TestCase;

/**
 * Prakiraan Beban 7 hari di FOP Dashboard (rancangan-algoritma-bantu-gelombang-4.md §4):
 * diam bila riwayat < 8 minggu, ikut Region scope, dan memisahkan perkiraan
 * tiket dari fakta PSB terjadwal.
 */
class PrakiraanBebanFopDashboardTest extends TestCase
{
    use BuildsCashLedgerScenario;
    use RefreshDatabase;

    private Pop $popLain;

    private User $fop;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->bootCashLedgerScenario('PBA');
        $this->popLain = $this->createPop('PBB');
        $this->fop = $this->createUser('fop', $this->pop);
        $this->travelTo('2026-12-17 10:00:00'); // Kamis
    }

    #[Test]
    public function region_dengan_riwayat_kurang_delapan_minggu_tidak_diberi_angka(): void
    {
        // Tiket tertua baru 30 hari.
        for ($i = 1; $i <= 30; $i++) {
            $this->tiket($this->pop, now()->subDays($i)->setTime(9, 0)->toDateTimeString());
        }

        $this->actingAs($this->fop)->get(route('fop.dashboard'))
            ->assertOk()
            ->assertSee('Perkiraan 7 Hari ke Depan')
            ->assertSee('Belum cukup data untuk perkiraan tiket')
            ->assertDontSee('Tiket masuk: ±', false);
    }

    #[Test]
    public function riwayat_delapan_minggu_memberi_rentang_dan_hari_paling_ramai(): void
    {
        // 8 minggu: tiap Senin 3 tiket, hari lain 1 tiket → 7 hari = 3 + 6×1 = 9.
        for ($i = 1; $i <= 56; $i++) {
            $day = now()->subDays($i)->setTime(9, 0);
            for ($n = 0; $n < ($day->isMonday() ? 3 : 1); $n++) {
                $this->tiket($this->pop, $day->toDateTimeString());
            }
        }

        $this->actingAs($this->fop)->get(route('fop.dashboard'))
            ->assertOk()
            ->assertSee('Tiket masuk: ±9', false)
            ->assertSee('(paling ramai: Senin)', false);
    }

    #[Test]
    public function psb_terjadwal_adalah_fakta_dan_tetap_tampil_walau_data_tiket_kurang(): void
    {
        $this->psbTerjadwal($this->pop, '2026-12-19 09:00:00');
        $this->psbTerjadwal($this->pop, '2026-12-24 09:00:00');
        $this->psbTerjadwal($this->pop, '2026-12-30 09:00:00'); // di luar 7 hari
        $this->psbTerjadwal($this->pop, '2026-12-17 15:00:00'); // hari ini: bukan "ke depan"

        $this->actingAs($this->fop)->get(route('fop.dashboard'))
            ->assertOk()
            ->assertSee('Belum cukup data untuk perkiraan tiket')
            ->assertSee('PSB sudah terjadwal: 2', false);
    }

    #[Test]
    public function fop_satu_region_tidak_melihat_region_lain(): void
    {
        $this->actingAs($this->fop)->get(route('fop.dashboard'))
            ->assertOk()
            ->assertSee('Region PBA')
            ->assertDontSee('Region PBB');

        $this->actingAs($this->owner())->get(route('fop.dashboard'))
            ->assertOk()
            ->assertSee('Region PBA')
            ->assertSee('Region PBB');
    }

    private function tiket(Pop $pop, string $createdAt): void
    {
        $this->urut++;
        $customer = Customer::create([
            'customer_code' => 'PB-'.$this->urut,
            'full_name' => 'Pelanggan PB '.$this->urut,
            'primary_phone' => '0812100'.$this->urut,
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'pop_id' => $pop->id,
        ]);

        $ticket = Ticket::create([
            'ticket_number' => sprintf('TKT-PB-%06d', $this->urut),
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
    }

    private function psbTerjadwal(Pop $pop, string $scheduledAt): void
    {
        $this->urut++;
        Task::create([
            'task_number' => sprintf('TASK-PB-%06d', $this->urut),
            'pop_id' => $pop->id,
            'task_type' => TaskType::PEMASANGAN->value,
            'title' => 'PSB PB',
            'status' => TaskStatus::TERJADWAL->value,
            'scheduled_at' => $scheduledAt,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);
    }
}
