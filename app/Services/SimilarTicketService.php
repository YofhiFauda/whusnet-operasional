<?php

namespace App\Services;

use App\Enums\TicketBucket;
use App\Enums\TicketHistoryAction;
use App\Models\TaskMaintenance;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\User;
use App\Support\TextSimilarity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Panel "Tiket serupa" di Detail Tiket (rancangan-algoritma-bantu-gelombang-4.md §2).
 *
 * Read-only, tanpa tombol aksi: hanya menunjukkan tiket SELESAI yang
 * keluhannya mirip, beserta cara penyelesaiannya. Tidak mengubah kategori,
 * handler, prioritas, atau eskalasi tiket yang sedang dibuka.
 *
 * Aturan keamanan (jangan dilonggarkan):
 *  - kandidat hanya dari Region scope user (`applyUserScope()`) DAN Region
 *    tiket itu sendiri;
 *  - yang keluar hanya nomor tiket, potongan keluhan (deret angka ≥ 6 digit
 *    disamarkan — HP/SN), dan ringkas penyelesaian. Tanpa nama/HP/alamat
 *    pelanggan lain;
 *  - skor kemiripan TIDAK dikirim ke tampilan.
 */
class SimilarTicketService
{
    public const WINDOW_DAYS = 60;

    public const MAX_CANDIDATES = 300;

    public const MAX_RESULTS = 5;

    /** Di bawah skor ini dianggap tidak mirip → panel diam. */
    public const MIN_SCORE = 0.35;

    private const SNIPPET_LENGTH = 80;

    private const CACHE_SECONDS = 600;

    /** Kolom material laporan MTN → label tampilan. */
    private const MATERIALS = [
        'kabel' => 'kabel',
        'patchcord' => 'patchcord',
        'sleeve' => 'sleeve',
        'modem' => 'modem',
        'lainnya' => 'material lain',
    ];

    public function __construct(private TextSimilarity $similarity) {}

    /**
     * @return array<int, array{id: int, ticket_number: string, snippet: string, resolution: string|null}>
     */
    public function find(Ticket $ticket, User $user): array
    {
        try {
            // Kunci cache memuat user: scope beda → kandidat beda.
            return Cache::remember(
                "similar-tickets:{$ticket->id}:{$user->id}",
                self::CACHE_SECONDS,
                fn () => $this->compute($ticket)
            );
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * @return array<int, array{id: int, ticket_number: string, snippet: string, resolution: string|null}>
     */
    public function compute(Ticket $ticket): array
    {
        if ($this->similarity->tokens($ticket->detail_keluhan) === []) {
            return [];
        }

        $candidates = Ticket::query()
            ->applyUserScope()
            ->where('pop_id', $ticket->pop_id)
            ->whereKeyNot($ticket->id)
            ->where('created_at', '>=', now()->subDays($this->windowDays()))
            ->inBucket(TicketBucket::SELESAI)
            ->when($ticket->issue_category_id, fn ($q) => $q->orderByRaw(
                'CASE WHEN issue_category_id = ? THEN 0 ELSE 1 END',
                [$ticket->issue_category_id]
            ))
            ->latest('created_at')
            ->limit(self::MAX_CANDIDATES)
            ->get(['id', 'ticket_number', 'detail_keluhan', 'handler', 'fop_task_id']);

        $topIds = $this->topMatches(
            $ticket->detail_keluhan,
            $candidates->pluck('detail_keluhan', 'id')->all(),
            $this->minScore()
        );

        if ($topIds === []) {
            return [];
        }

        $top = $candidates->whereIn('id', $topIds)->keyBy('id');
        $resolutions = $this->resolutions($top->all());

        return array_map(fn (int $id) => [
            'id' => $id,
            'ticket_number' => $top[$id]->ticket_number,
            'snippet' => $this->snippet($top[$id]->detail_keluhan),
            'resolution' => $resolutions[$id] ?? null,
        ], $topIds);
    }

    /**
     * Inti pemeringkatan — SATU-SATUNYA tempat aturan "skor ≥ ambang, maks 5".
     * Dipakai panel dan alat ukur `algoritma-bantu:evaluasi`, supaya yang diukur
     * persis yang tampil ke staf.
     *
     * @param  array<int, string|null>  $candidateTexts  id → keluhan
     * @return array<int, int> id kandidat, urut skor menurun
     */
    public function topMatches(?string $query, array $candidateTexts, float $minScore): array
    {
        return $this->filterTop($this->similarity->rank($query, $candidateTexts), $minScore);
    }

    /**
     * @param  array<int, float>  $scores  hasil TextSimilarity::rank (urut menurun)
     * @return array<int, int>
     */
    public function filterTop(array $scores, float $minScore): array
    {
        return array_slice(
            array_keys(array_filter($scores, fn (float $score) => $score >= $minScore)),
            0,
            self::MAX_RESULTS
        );
    }

    public function minScore(): float
    {
        return (float) config('algoritma_bantu.similar_tickets.min_score', self::MIN_SCORE);
    }

    public function windowDays(): int
    {
        return max(1, (int) config('algoritma_bantu.similar_tickets.window_days', self::WINDOW_DAYS));
    }

    /**
     * Ringkas penyelesaian per tiket — dua jalur (CLAUDE.md "Sinkronisasi"):
     * pra-FOP dari alasan riwayat `diselesaikan`; pasca-FOP dari laporan MTN
     * task teknisi. Dua query tetap, tidak tumbuh dengan jumlah hasil.
     *
     * @param  array<int, Ticket>  $tickets
     * @return array<int, string>
     */
    public function resolutions(array $tickets): array
    {
        $result = [];

        TicketHistory::query()
            ->whereIn('ticket_id', array_keys($tickets))
            ->where('action', TicketHistoryAction::DISELESAIKAN->value)
            ->whereNotNull('reason')
            ->orderBy('happened_at')
            ->get(['ticket_id', 'reason'])
            ->each(function (TicketHistory $history) use (&$result) {
                $result[$history->ticket_id] = $this->snippet($history->reason);
            });

        $ticketByFopTask = collect($tickets)
            ->filter(fn (Ticket $t) => $t->fop_task_id !== null)
            ->mapWithKeys(fn (Ticket $t) => [$t->fop_task_id => $t->id]);

        if ($ticketByFopTask->isNotEmpty()) {
            TaskMaintenance::query()
                ->join('fop_tasks', 'fop_tasks.task_id', '=', 'task_maintenances.task_id')
                ->whereIn('fop_tasks.id', $ticketByFopTask->keys())
                ->get(['fop_tasks.id as fop_task_id', 'task_maintenances.*'])
                ->each(function (TaskMaintenance $report) use (&$result, $ticketByFopTask) {
                    $text = $this->maintenanceSummary($report);
                    if ($text !== null) {
                        $result[$ticketByFopTask[$report->fop_task_id]] = $text;
                    }
                });
        }

        return $result;
    }

    private function maintenanceSummary(TaskMaintenance $report): ?string
    {
        $materials = collect(self::MATERIALS)
            ->filter(fn (string $label, string $column) => ! in_array(trim((string) $report->{$column}), ['', '0', '-'], true))
            ->values()
            ->all();

        $parts = array_filter([
            filled($report->kendala_teknis) ? $this->snippet($report->kendala_teknis) : null,
            $materials !== [] ? 'material: '.implode(', ', $materials) : null,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * Potongan teks aman tampil: deret angka panjang (HP, SN, nomor rekening)
     * disamarkan karena keluhan lama bisa memuat data pelanggan lain.
     */
    private function snippet(?string $text): string
    {
        $text = preg_replace('/(?:\d[\s\-.]?){5,}\d/', '…', (string) $text) ?? '';

        return Str::limit(trim(preg_replace('/\s+/', ' ', $text) ?? ''), self::SNIPPET_LENGTH);
    }
}
