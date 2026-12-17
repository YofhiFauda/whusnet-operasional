<?php

namespace App\Services;

use App\Enums\TicketBucket;
use App\Enums\TicketHistoryAction;
use App\Models\Pop;
use App\Models\TaskMaintenance;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Support\PhraseDictionaryBuilder;
use App\Support\PhraseSuggester;
use App\Support\TextSimilarity;
use App\Support\WeeklyLoadForecaster;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Alat ukur kualitas algoritma bantu gelombang 4 (rancangan §1.2 & §11),
 * dipakai command `algoritma-bantu:evaluasi`.
 *
 * TUJUAN: menyetel ambang (`config/algoritma_bantu.php`) dari angka data nyata,
 * bukan tebakan. Karena itu tiap evaluasi memanggil KODE YANG SAMA dengan fitur
 * yang tampil ke staf (`SimilarTicketService::filterTop`, `WeeklyLoadForecaster`,
 * `PhraseDictionaryBuilder`, `PhraseSuggester` = kembaran JS).
 *
 * KEAMANAN:
 *  - read-only: hanya SELECT, tidak menulis apa pun (kamus uji dibangun di memori);
 *  - keluaran hanya ANGKA AGREGAT per Region / per ambang — tanpa teks, nama,
 *    HP, atau nomor tiket, supaya hasilnya aman ditempel ke percakapan/laporan;
 *  - lintas Region tanpa scope user: ini alat operator server (setara command
 *    Operational lain), bukan halaman staf.
 */
class AssistAlgorithmEvaluationService
{
    /** Ambang kelayakan rancangan §1.2 (tebakan awal, ikut dilaporkan). */
    public const MIN_LONG_COMPLAINT_RATE = 60.0;

    public const MIN_RESOLUTION_TEXT_RATE = 40.0;

    public function __construct(
        private TextSimilarity $similarity,
        private SimilarTicketService $similarTickets,
        private WeeklyLoadForecaster $forecaster,
        private PhraseDictionaryBuilder $dictionaryBuilder,
        private PhraseSuggestionService $phraseSuggestions,
    ) {}

    /**
     * §1.2 — kesiapan data per Region.
     *
     * @return array<int, array<string, mixed>>
     */
    public function dataReadiness(?Carbon $now = null): array
    {
        $now ??= now();

        $tickets = Ticket::query()
            ->groupBy('pop_id')
            ->selectRaw('pop_id, COUNT(*) as total, MIN(created_at) as first_at,
                SUM(CASE WHEN LENGTH(TRIM(COALESCE(detail_keluhan, \'\'))) >= 15 THEN 1 ELSE 0 END) as long_text,
                SUM(CASE WHEN issue_category_id IS NOT NULL THEN 1 ELSE 0 END) as with_category')
            ->get()
            ->keyBy('pop_id');

        $reasons = TicketHistory::query()
            ->join('tickets', 'tickets.id', '=', 'ticket_histories.ticket_id')
            ->where('ticket_histories.action', TicketHistoryAction::DISELESAIKAN->value)
            ->groupBy('tickets.pop_id')
            ->selectRaw('tickets.pop_id as pop_id, COUNT(*) as total,
                SUM(CASE WHEN LENGTH(TRIM(COALESCE(ticket_histories.reason, \'\'))) >= 10 THEN 1 ELSE 0 END) as filled')
            ->get()
            ->keyBy('pop_id');

        $reports = TaskMaintenance::query()
            ->join('tasks', 'tasks.id', '=', 'task_maintenances.task_id')
            ->groupBy('tasks.pop_id')
            ->selectRaw('tasks.pop_id as pop_id, COUNT(*) as total,
                SUM(CASE WHEN LENGTH(TRIM(COALESCE(task_maintenances.kendala_teknis, \'\'))) >= 10 THEN 1 ELSE 0 END) as filled')
            ->get()
            ->keyBy('pop_id');

        $rows = [];
        foreach ($this->regions() as $id => $name) {
            $t = $tickets[$id] ?? null;
            $total = (int) ($t->total ?? 0);
            $weeks = $t?->first_at ? (int) floor(Carbon::parse($t->first_at)->diffInDays($now) / 7) : 0;
            $longRate = $this->rate($t->long_text ?? 0, $total);
            $reasonRate = $this->rate($reasons[$id]->filled ?? 0, $reasons[$id]->total ?? 0);
            $reportRate = $this->rate($reports[$id]->filled ?? 0, $reports[$id]->total ?? 0);
            $resolutionOk = max($reasonRate ?? 0, $reportRate ?? 0) >= self::MIN_RESOLUTION_TEXT_RATE;

            $rows[] = [
                'region' => $name,
                'tickets' => $total,
                'weeks' => $weeks,
                'long_complaint_rate' => $longRate,
                'category_rate' => $this->rate($t->with_category ?? 0, $total),
                'resolution_reason' => [(int) ($reasons[$id]->filled ?? 0), (int) ($reasons[$id]->total ?? 0), $reasonRate],
                'maintenance_report' => [(int) ($reports[$id]->filled ?? 0), (int) ($reports[$id]->total ?? 0), $reportRate],
                'ready_forecast' => $weeks >= (int) config('algoritma_bantu.load_forecast.weeks', WeeklyLoadForecaster::WEEKS),
                'ready_similar' => ($longRate ?? 0) >= self::MIN_LONG_COMPLAINT_RATE && $resolutionOk,
                'ready_suggest' => ($longRate ?? 0) >= self::MIN_LONG_COMPLAINT_RATE,
            ];
        }

        return $rows;
    }

    /**
     * #3 — backtest: perkiraan dibuat "seolah-olah" pada minggu-minggu lalu
     * memakai data SEBELUM titik itu saja, lalu dibandingkan dengan tiket yang
     * benar-benar masuk 7 hari sesudahnya. Pembanding naif = jumlah 7 hari
     * sebelumnya ("minggu depan sama dengan minggu ini").
     *
     * @param  array<int, array{weeks: int, low: int, high: int}>  $variants
     * @return array<int, array<string, mixed>>
     */
    public function backtestForecast(int $points = 8, ?array $variants = null, ?Carbon $now = null): array
    {
        $today = CarbonImmutable::instance($now ?? now())->startOfDay();
        $variants ??= [
            ['weeks' => 4, 'low' => 25, 'high' => 75],
            ['weeks' => 8, 'low' => 25, 'high' => 75],
            ['weeks' => 8, 'low' => 10, 'high' => 90],
            ['weeks' => 12, 'low' => 25, 'high' => 75],
        ];

        $daily = [];
        Ticket::query()
            ->where('created_at', '<', $today)
            ->groupBy('pop_id', 'day')
            ->selectRaw('pop_id, DATE(created_at) as day, COUNT(*) as total')
            ->get()
            ->each(function ($row) use (&$daily) {
                $daily[(int) $row->pop_id][(string) $row->day] = (int) $row->total;
            });

        $rows = [];
        foreach ($this->regions() as $id => $name) {
            $counts = $daily[$id] ?? [];
            $oldest = $counts === [] ? null : CarbonImmutable::parse(min(array_keys($counts)));

            foreach ($variants as $variant) {
                $hits = $errors = $naiveErrors = $actualSum = $width = 0;
                $n = 0;

                for ($j = 1; $j <= $points; $j++) {
                    // Titik "hari ini" masa lalu: jendela perkiraan (t+1..t+7)
                    // berakhir paling lambat kemarin, jadi aktualnya lengkap.
                    $t = $today->subDays(7 * ($j - 1) + 8);
                    if ($oldest === null || $oldest->greaterThan($t->subDays($variant['weeks'] * 7))) {
                        continue;
                    }

                    $forecast = $this->forecaster->forecast($counts, $t, $variant['weeks'], $variant['low'], $variant['high']);
                    $actual = $this->sumDays($counts, $t->addDay(), 7);
                    $naive = $this->sumDays($counts, $t->subDays(6), 7);

                    $n++;
                    $hits += ($actual >= $forecast['low'] && $actual <= $forecast['high']) ? 1 : 0;
                    $errors += abs($actual - $forecast['median']);
                    $naiveErrors += abs($actual - $naive);
                    $actualSum += $actual;
                    $width += $forecast['high'] - $forecast['low'];
                }

                $rows[] = [
                    'region' => $name,
                    'variant' => "{$variant['weeks']} mgg, P{$variant['low']}–P{$variant['high']}",
                    'points' => $n,
                    'coverage' => $this->rate($hits, $n),
                    'mae' => $n ? round($errors / $n, 1) : null,
                    'mae_naive' => $n ? round($naiveErrors / $n, 1) : null,
                    'avg_actual' => $n ? round($actualSum / $n, 1) : null,
                    'avg_width' => $n ? round($width / $n, 1) : null,
                ];
            }
        }

        return $rows;
    }

    /**
     * #1 — untuk sampel tiket terbaru, cari tiket serupa SEOLAH-OLAH saat tiket
     * itu dibuat (kandidat = tiket selesai di Region yang sama, dibuat dalam
     * jendela sebelum tiket itu). Ukuran mutu tanpa penilaian manusia:
     *  - cakupan: % tiket yang mendapat ≥ 1 saran;
     *  - kecocokan kategori: % saran teratas yang kategorinya sama dengan tiket
     *    (hanya bila keduanya berkategori) — proksi "benar-benar serupa";
     *  - % saran yang punya teks cara penyelesaian (kalau rendah, panel kurang berguna).
     * Batas: status "selesai" kandidat dibaca keadaan SEKARANG, bukan saat itu.
     *
     * @param  array<int, float>  $thresholds
     * @return array<int, array<string, mixed>>
     */
    public function evaluateSimilar(int $sample = 300, array $thresholds = [0.25, 0.30, 0.35, 0.40, 0.50], ?Carbon $now = null): array
    {
        $now ??= now();
        $window = $this->similarTickets->windowDays();

        $queries = Ticket::query()
            ->where('created_at', '>=', $now->copy()->subDays(180))
            ->whereNotNull('detail_keluhan')
            ->latest('created_at')
            ->limit($sample)
            ->get(['id', 'pop_id', 'created_at', 'detail_keluhan', 'issue_category_id']);

        if ($queries->isEmpty()) {
            return [];
        }

        $pool = Ticket::query()
            ->inBucket(TicketBucket::SELESAI)
            ->where('created_at', '>=', $queries->min('created_at')->copy()->subDays($window))
            ->get(['id', 'pop_id', 'created_at', 'detail_keluhan', 'issue_category_id', 'handler', 'fop_task_id'])
            ->groupBy('pop_id');

        $withResolution = $this->resolutionIds($pool->flatten());

        $stats = [];
        foreach ($thresholds as $threshold) {
            $stats[(string) $threshold] = ['covered' => 0, 'results' => 0, 'cat_n' => 0, 'cat_match' => 0, 'with_resolution' => 0];
        }

        foreach ($queries as $ticket) {
            $candidates = ($pool[$ticket->pop_id] ?? collect())
                ->filter(fn (Ticket $c) => $c->id !== $ticket->id
                    && $c->created_at->lt($ticket->created_at)
                    && $c->created_at->gte($ticket->created_at->copy()->subDays($window)))
                // Urutan sama dengan panel: kategori sama dulu, lalu terbaru.
                ->sortBy(fn (Ticket $c) => [
                    $ticket->issue_category_id && $c->issue_category_id === $ticket->issue_category_id ? 0 : 1,
                    -$c->created_at->timestamp,
                ])
                ->take(SimilarTicketService::MAX_CANDIDATES)
                ->keyBy('id');

            $scores = $this->similarity->rank($ticket->detail_keluhan, $candidates->map->detail_keluhan->all());

            foreach ($thresholds as $threshold) {
                $top = $this->similarTickets->filterTop($scores, $threshold);
                if ($top === []) {
                    continue;
                }

                $s = &$stats[(string) $threshold];
                $s['covered']++;
                $s['results'] += count($top);
                $s['with_resolution'] += count(array_intersect($top, $withResolution));

                $first = $candidates[$top[0]];
                if ($ticket->issue_category_id && $first->issue_category_id) {
                    $s['cat_n']++;
                    $s['cat_match'] += $first->issue_category_id === $ticket->issue_category_id ? 1 : 0;
                }
                unset($s);
            }
        }

        $total = $queries->count();

        return array_map(fn (string $threshold, array $s) => [
            'threshold' => (float) $threshold,
            'sample' => $total,
            'coverage' => $this->rate($s['covered'], $total),
            'avg_results' => $s['covered'] ? round($s['results'] / $s['covered'], 1) : null,
            'category_match' => $this->rate($s['cat_match'], $s['cat_n']),
            'category_n' => $s['cat_n'],
            'with_resolution' => $this->rate($s['with_resolution'], $s['results']),
        ], array_keys($stats), $stats);
    }

    /**
     * #5 — kamus dibangun dari 80% dokumen tertua (aturan privasi penuh),
     * lalu "diketik ulang" pada dokumen terbaru (maks $sample) memakai kembaran
     * PHP dari logika saran di browser. Saran diterima hanya kalau persis sama
     * dengan teks yang memang diketik penulisnya.
     *
     * @return array<int, array<string, mixed>>
     */
    public function evaluateSuggestions(int $sample = 500): array
    {
        $rows = [];

        foreach (PhraseSuggestionService::FIELDS as $field) {
            $docs = [];
            foreach ($this->phraseSuggestions->documents($field) as $doc) {
                if (trim((string) $doc['text']) !== '') {
                    $docs[] = $doc;
                }
            }

            $split = (int) floor(count($docs) * 0.8);
            $dictionary = $this->dictionaryBuilder->build(array_slice($docs, 0, $split));
            $test = array_slice(array_slice($docs, $split), -$sample);
            $result = $this->simulateTyping($dictionary, array_column($test, 'text'));

            $rows[] = [
                'field' => $field,
                'documents' => count($docs),
                'dictionary' => count($dictionary),
                'active' => count($dictionary) >= PhraseSuggestionService::MIN_PHRASES,
                'test_documents' => count($test),
                ...$result,
            ];
        }

        return $rows;
    }

    /**
     * Penulis mengetik huruf demi huruf; di awal kata dan setelah 1–2 huruf
     * pertama kata ia melihat saran. Saran yang persis cocok dengan lanjutan
     * teksnya diterima (lompat ke ujung saran + spasi bila teks memang lanjut
     * dengan spasi); selain itu ia lanjut mengetik.
     *
     * @param  array<int, array{0: string, 1: int}>  $dictionary
     * @param  array<int, string|null>  $texts
     * @return array{shown: int, accepted: int, precision: float|null, chars: int, saved_chars: int, saving_rate: float|null}
     */
    public function simulateTyping(array $dictionary, array $texts): array
    {
        $suggester = new PhraseSuggester($dictionary);
        $shown = $accepted = $chars = $saved = 0;

        foreach ($texts as $text) {
            $text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $text) ?? ''));
            $length = strlen($text);
            $chars += $length;
            $pos = 0;

            while ($pos < $length) {
                $wordStart = $pos === 0 || $text[$pos - 1] === ' ';
                $inWord = $pos >= 1 && $text[$pos - 1] !== ' ' && ($pos < 3 || $text[$pos - 2] === ' ' || $text[$pos - 3] === ' ');

                if ($pos > 0 && ($wordStart || $inWord)) {
                    $suggestion = $suggester->suggest(substr($text, 0, $pos));
                    if ($suggestion !== '') {
                        $shown++;
                        $rest = substr($text, $pos);
                        $end = strlen($suggestion);
                        if (str_starts_with($rest, $suggestion) && ($end === strlen($rest) || ! ctype_alpha($rest[$end]))) {
                            $accepted++;
                            $step = $end + (($rest[$end] ?? '') === ' ' ? 1 : 0);
                            $saved += $step;
                            $pos += $step;

                            continue;
                        }
                    }
                }

                $pos++;
            }
        }

        return [
            'shown' => $shown,
            'accepted' => $accepted,
            'precision' => $this->rate($accepted, $shown),
            'chars' => $chars,
            'saved_chars' => $saved,
            'saving_rate' => $this->rate($saved, $chars),
        ];
    }

    /**
     * @return Collection<int, string>
     */
    private function regions(): Collection
    {
        return Pop::query()->where('type', 'cabang')->orderBy('name')->pluck('name', 'id');
    }

    /**
     * @param  Collection<int, Ticket>  $tickets
     * @return array<int, int> id tiket yang punya teks cara penyelesaian
     */
    private function resolutionIds(Collection $tickets): array
    {
        $ids = [];
        foreach ($tickets->chunk(500) as $chunk) {
            $ids = [...$ids, ...array_keys(array_filter($this->similarTickets->resolutions($chunk->keyBy('id')->all())))];
        }

        return $ids;
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function sumDays(array $counts, CarbonImmutable $from, int $days): int
    {
        $sum = 0;
        for ($i = 0; $i < $days; $i++) {
            $sum += $counts[$from->addDays($i)->toDateString()] ?? 0;
        }

        return $sum;
    }

    private function rate(int|float|string|null $part, int|float|string|null $whole): ?float
    {
        return (float) $whole > 0 ? round((float) $part / (float) $whole * 100, 1) : null;
    }
}
