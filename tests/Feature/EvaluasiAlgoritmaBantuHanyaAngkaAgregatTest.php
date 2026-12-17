<?php

namespace Tests\Feature;

use App\Enums\TaskType;
use App\Enums\TicketHistoryAction;
use App\Models\Customer;
use App\Models\Pop;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\TicketIssueCategory;
use App\Services\AssistAlgorithmEvaluationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsCashLedgerScenario;
use Tests\TestCase;

/**
 * Alat ukur `algoritma-bantu:evaluasi` (rancangan gelombang 4 §11): menilai
 * kualitas fitur dengan kode yang sama dengan yang tampil ke staf, read-only,
 * dan keluarannya tidak membocorkan teks/nomor tiket.
 */
class EvaluasiAlgoritmaBantuHanyaAngkaAgregatTest extends TestCase
{
    use BuildsCashLedgerScenario;
    use RefreshDatabase;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->bootCashLedgerScenario('EVA');
        $this->travelTo('2026-12-17 10:00:00');
    }

    #[Test]
    public function backtest_pola_stabil_tepat_dan_region_riwayat_pendek_tanpa_titik(): void
    {
        $popBaru = $this->createPop('EVB');
        for ($i = 1; $i <= 140; $i++) { // 20 minggu, 2 tiket/hari
            $hari = now()->subDays($i)->setTime(9, 0)->toDateTimeString();
            $this->tiket($this->pop, 'internet mati', 'open', $hari);
            $this->tiket($this->pop, 'internet mati', 'open', $hari);
        }
        $this->tiket($popBaru, 'internet mati', 'open', now()->subDays(10)->toDateTimeString());

        $rows = collect(app(AssistAlgorithmEvaluationService::class)->backtestForecast(8, [['weeks' => 8, 'low' => 25, 'high' => 75]]))
            ->keyBy('region');

        $this->assertSame(8, $rows['Region EVA']['points']);
        $this->assertSame(100.0, $rows['Region EVA']['coverage']);
        $this->assertSame(0.0, $rows['Region EVA']['mae']);
        $this->assertSame(14.0, $rows['Region EVA']['avg_actual']);
        $this->assertSame(0, $rows['Region EVB']['points']);
        $this->assertNull($rows['Region EVB']['coverage']);
    }

    #[Test]
    public function tiket_serupa_diukur_seolah_saat_tiket_dibuat_dengan_kecocokan_kategori(): void
    {
        $los = TicketIssueCategory::create(['name' => 'LOS', 'default_priority' => 'High', 'is_active' => true]);
        $tagihan = TicketIssueCategory::create(['name' => 'Tagihan', 'default_priority' => 'High', 'is_active' => true]);

        // Tiket lama selesai, lalu tiket baru yang mirip (kategori sama).
        $this->tiket($this->pop, 'lampu los merah internet mati', 'closed', '2026-12-01 08:00:00', $los->id, 'Sambung ulang kabel drop');
        $this->tiket($this->pop, 'Internet mati, lampu LOS merah', 'open', '2026-12-10 08:00:00', $los->id);
        // Tiket tanpa padanan.
        $this->tiket($this->pop, 'tagihan dobel bulan ini', 'open', '2026-12-11 08:00:00', $tagihan->id);
        // Kandidat yang dibuat SESUDAH tiket uji tidak boleh dipakai (kebocoran masa depan).
        $this->tiket($this->pop, 'tagihan dobel bulan ini', 'closed', '2026-12-12 08:00:00', $tagihan->id);

        $rows = collect(app(AssistAlgorithmEvaluationService::class)->evaluateSimilar(10, [0.35]));
        $r = $rows->first();

        $this->assertSame(4, $r['sample']);
        // Hanya tiket LOS 10/12 yang dapat saran: tiket tagihan 11/12 tidak boleh
        // memakai tiket tagihan 12/12 (dibuat sesudahnya).
        $this->assertSame(25.0, $r['coverage']);
        $this->assertSame(100.0, $r['category_match']);
        $this->assertSame(100.0, $r['with_resolution']);
    }

    #[Test]
    public function simulasi_ketik_menghitung_ketepatan_dan_ketikan_yang_dihemat(): void
    {
        $result = app(AssistAlgorithmEvaluationService::class)->simulateTyping(
            [['lampu los merah', 20], ['ganti adaptor ont', 20]],
            ['lampu los merah', 'ganti adaptor baru']
        );

        // "lampu " → saran "los merah" diterima (9 huruf). "ganti " → "adaptor ont"
        // ditolak (teks: adaptor baru), lalu "ganti a"/"ganti ad" juga tak cocok.
        $this->assertSame(9, $result['saved_chars']);
        $this->assertSame(1, $result['accepted']);
        $this->assertGreaterThan(1, $result['shown']);
    }

    #[Test]
    public function command_read_only_dan_tidak_mencetak_teks_atau_nomor_tiket(): void
    {
        Storage::fake('local');
        $tiket = $this->tiket($this->pop, 'Rumah ibu sulastri lampu los merah', 'closed', '2026-12-01 08:00:00', null, 'Ganti patchcord rahasia');
        $this->tiket($this->pop, 'Rumah ibu sulastri lampu los merah', 'open', '2026-12-05 08:00:00');
        $jumlahTiket = Ticket::count();

        $exit = Artisan::call('algoritma-bantu:evaluasi');
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Kesiapan data per Region', $output);
        $this->assertStringContainsString('Tiket Serupa', $output);
        $this->assertStringContainsString('Saran Kata', $output);
        $this->assertStringNotContainsString('sulastri', $output);
        $this->assertStringNotContainsString('rahasia', $output);
        $this->assertStringNotContainsString($tiket->ticket_number, $output);
        $this->assertSame($jumlahTiket, Ticket::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function tiket(Pop $pop, string $keluhan, string $status, string $createdAt, ?int $categoryId = null, ?string $alasan = null): Ticket
    {
        $this->urut++;
        $customer = Customer::create([
            'customer_code' => 'EV-'.$this->urut,
            'full_name' => 'Pelanggan EV '.$this->urut,
            'primary_phone' => '0812400'.$this->urut,
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'pop_id' => $pop->id,
        ]);

        $ticket = Ticket::create([
            'ticket_number' => sprintf('TKT-EV-%06d', $this->urut),
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'detail_keluhan' => $keluhan,
            'issue_category_id' => $categoryId,
            'priority' => 'High',
            'handler' => 'helpdesk',
            'status' => $status,
            'resolved_at' => $status === 'closed' ? $createdAt : null,
            'created_by' => $this->admin->id,
        ]);
        $ticket->forceFill(['created_at' => $createdAt])->save();

        if ($alasan !== null) {
            TicketHistory::create([
                'ticket_id' => $ticket->id,
                'action' => TicketHistoryAction::DISELESAIKAN->value,
                'reason' => $alasan,
                'actor_id' => $this->admin->id,
                'happened_at' => $createdAt,
            ]);
        }

        return $ticket;
    }
}
