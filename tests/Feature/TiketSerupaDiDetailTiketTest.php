<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\TicketHistoryAction;
use App\Models\Customer;
use App\Models\FopTask;
use App\Models\Pop;
use App\Models\Task;
use App\Models\TaskMaintenance;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\User;
use App\Services\SimilarTicketService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsCashLedgerScenario;
use Tests\TestCase;

/**
 * Panel "Tiket serupa" di Detail Tiket (rancangan-algoritma-bantu-gelombang-4.md §2):
 * hanya tiket selesai dari Region scope user, diam bila tak ada yang mirip,
 * tanpa identitas pelanggan lain, dan jumlah query tidak tumbuh.
 */
class TiketSerupaDiDetailTiketTest extends TestCase
{
    use BuildsCashLedgerScenario;
    use RefreshDatabase;

    private Pop $popLain;

    private User $helpdesk;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->bootCashLedgerScenario('TSA');
        $this->popLain = $this->createPop('TSB');
        $this->helpdesk = $this->createUser('helpdesk', $this->pop);
    }

    #[Test]
    public function tiket_selesai_yang_mirip_tampil_dengan_cara_penyelesaiannya(): void
    {
        $dibuka = $this->tiket($this->pop, 'Internet mati, lampu LOS merah sejak pagi', 'open');
        $mirip = $this->tiket($this->pop, 'lampu los merah, internet mati total', 'closed', 'Sambung ulang kabel drop di ODP');
        $this->tiket($this->pop, 'lampu los merah internet mati', 'open'); // belum selesai
        $this->tiket($this->pop, 'Minta ganti password wifi', 'closed', 'Password diganti');

        $this->actingAs($this->helpdesk)->get(route('tickets.similar', $dibuka))
            ->assertOk()
            ->assertSee($mirip->ticket_number)
            ->assertSee('Selesai: Sambung ulang kabel drop di ODP')
            ->assertDontSee('Password diganti')
            ->assertDontSee($dibuka->ticket_number);
    }

    #[Test]
    public function tiket_pasca_fop_memakai_kendala_dan_material_laporan_maintenance(): void
    {
        $dibuka = $this->tiket($this->pop, 'Internet mati, lampu LOS merah', 'open');
        $viaFop = $this->tiket($this->pop, 'lampu los merah internet mati', 'open');

        $task = Task::create([
            'task_number' => 'TASK-TS-FOP',
            'pop_id' => $this->pop->id,
            'task_type' => TaskType::MAINTENANCE->value,
            'title' => 'MTN TS',
            'status' => TaskStatus::SELESAI->value,
            'completed_at' => now(),
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);
        TaskMaintenance::create([
            'task_id' => $task->id,
            'kendala_teknis' => 'Konektor kotor di ODP',
            'patchcord' => '1',
            'kabel' => '0',
        ]);
        $fopTask = FopTask::create([
            'task_number' => 'TFOP-TS-1',
            'task_date' => now(),
            'category' => 'MTN',
            'tugas' => 'TS_Pelanggan',
            'status' => TaskStatus::SELESAI->value,
            'priority' => 'High',
            'task_id' => $task->id,
            'pop_id' => $this->pop->id,
        ]);
        $viaFop->forceFill(['handler' => 'fop', 'fop_task_id' => $fopTask->id])->save();

        $this->actingAs($this->helpdesk)->get(route('tickets.similar', $dibuka))
            ->assertOk()
            ->assertSee($viaFop->ticket_number)
            ->assertSee('Selesai: Konektor kotor di ODP · material: patchcord');
    }

    #[Test]
    public function tidak_ada_yang_cukup_mirip_maka_panel_diam(): void
    {
        $dibuka = $this->tiket($this->pop, 'Internet mati, lampu LOS merah', 'open');
        $this->tiket($this->pop, 'Tagihan bulan ini dobel', 'closed', 'Tagihan dikoreksi');

        $this->actingAs($this->helpdesk)->get(route('tickets.similar', $dibuka))
            ->assertOk()
            ->assertSee('Belum ada tiket selesai yang cukup mirip')
            ->assertDontSee('data-similar-list', false);
    }

    #[Test]
    public function hanya_dari_region_tiket_itu_dan_region_di_luar_scope_ditolak(): void
    {
        $dibuka = $this->tiket($this->pop, 'Internet mati, lampu LOS merah', 'open');
        $regionLain = $this->tiket($this->popLain, 'Internet mati lampu LOS merah', 'closed', 'Ganti patchcord');
        $tiketRegionLainTerbuka = $this->tiket($this->popLain, 'Internet mati lampu LOS merah', 'open');

        $this->actingAs($this->helpdesk)->get(route('tickets.similar', $dibuka))
            ->assertOk()
            ->assertDontSee($regionLain->ticket_number);

        // Tiket Region lain tidak bisa dipakai sebagai "pintu" ke kandidat Region itu.
        $this->actingAs($this->helpdesk)->get(route('tickets.similar', $tiketRegionLainTerbuka))
            ->assertForbidden();
    }

    #[Test]
    public function tidak_menampilkan_identitas_pelanggan_lain_dan_menyamarkan_nomor(): void
    {
        $dibuka = $this->tiket($this->pop, 'Internet mati, lampu LOS merah', 'open');
        $mirip = $this->tiket($this->pop, 'Internet mati lampu LOS merah, hubungi 0812-3456-7890', 'closed', 'Ganti modem SN 12345678');

        $response = $this->actingAs($this->helpdesk)->get(route('tickets.similar', $dibuka))->assertOk();

        $response->assertSee($mirip->ticket_number)
            ->assertDontSee($mirip->customer->full_name)
            ->assertDontSee('0812-3456-7890')
            ->assertDontSee('12345678')
            ->assertDontSee('score', false);
    }

    #[Test]
    public function jumlah_query_tidak_tumbuh_dengan_jumlah_kandidat(): void
    {
        $dibuka = $this->tiket($this->pop, 'Internet mati, lampu LOS merah', 'open');
        $this->tiket($this->pop, 'lampu los merah internet mati', 'closed', 'Ganti patchcord');

        $sedikit = $this->hitungQuery($dibuka);

        for ($i = 0; $i < 15; $i++) {
            $this->tiket($this->pop, 'lampu los merah internet mati '.$i, 'closed', 'Ganti patchcord');
        }

        $this->assertSame($sedikit, $this->hitungQuery($dibuka));
    }

    #[Test]
    public function detail_tiket_merender_panel_tertutup_dengan_url_dari_server(): void
    {
        $dibuka = $this->tiket($this->pop, 'Internet mati, lampu LOS merah', 'open');

        $this->actingAs($this->helpdesk)->get(route('tickets.show', $dibuka))
            ->assertOk()
            ->assertSee('data-similar-panel', false)
            ->assertSee(route('tickets.similar', $dibuka), false);
    }

    private function hitungQuery(Ticket $ticket): int
    {
        $this->actingAs($this->helpdesk);
        app(SimilarTicketService::class)->compute($ticket); // pemanasan scope/permission cache
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(SimilarTicketService::class)->compute($ticket);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    private function tiket(Pop $pop, string $keluhan, string $status, ?string $alasanSelesai = null): Ticket
    {
        $this->urut++;
        $customer = Customer::create([
            'customer_code' => 'TS-'.$this->urut,
            'full_name' => 'Pelanggan Rahasia '.$this->urut,
            'primary_phone' => '0812200'.$this->urut,
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'pop_id' => $pop->id,
        ]);

        $ticket = Ticket::create([
            'ticket_number' => sprintf('TKT-TS-%06d', $this->urut),
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'detail_keluhan' => $keluhan,
            'priority' => 'High',
            'handler' => 'helpdesk',
            'status' => $status,
            'resolved_at' => $status === 'closed' ? now() : null,
            'created_by' => $this->admin->id,
        ]);

        if ($alasanSelesai !== null) {
            TicketHistory::create([
                'ticket_id' => $ticket->id,
                'action' => TicketHistoryAction::DISELESAIKAN->value,
                'reason' => $alasanSelesai,
                'actor_id' => $this->admin->id,
                'happened_at' => now(),
            ]);
        }

        return $ticket;
    }
}
