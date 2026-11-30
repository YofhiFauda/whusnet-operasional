<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\CustomerStatusLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Task;
use App\Models\Ticket;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Lapisan analisis Dashboard Utama (docs/plan/analisa-dashboard-insight-cabang.md).
 *
 * Kenapa service terpisah, bukan tambah method di DashboardController: metrik
 * Fase 1/2 menjawab "berapa" untuk SATU filter. Service ini menjawab "siapa
 * yang lemah & apa yang berubah" — butuh angka yang sama tapi DIPECAH per
 * cabang dan dibandingkan dengan periode lalu. Definisi tiap angka sengaja
 * disalin persis dari controller (collection rate, growth via
 * customer_status_logs, breach SLA, lead time PSB) supaya total jaringan di
 * sini gak pernah cerita beda dengan kartu di atasnya.
 *
 * Semua query lewat `applyUserScope()` — rapor cabang TIDAK PERNAH membuka
 * cabang di luar scope user. Mini POP digulung ke Cabang induknya: owner
 * menilai cabang, bukan titik distribusi.
 *
 * Output murni array skalar — aman di-cache (lihat catatan korupsi
 * Collection lewat cache store di DashboardController::index()).
 */
class DashboardBranchInsightService
{
    /**
     * Status task yang masih "antrean" — definisi sama dengan
     * DashboardController::fopDeliveryStats(). Ditulis eksplisit (bukan NOT IN
     * selesai/dibatalkan) supaya TaskStatus baru wajib diputuskan sadar.
     */
    public const QUEUED_TASK_STATUSES = [
        TaskStatus::DRAFT->value,
        TaskStatus::TERJADWAL->value,
        TaskStatus::IN_PROGRESS->value,
        TaskStatus::PENDING->value,
        TaskStatus::LAPOR_NANTI->value,
    ];

    /**
     * Definisi + ambang tiap metrik rapor cabang. SATU tempat — view merender
     * tabel "Cara membaca" langsung dari sini, jadi angka ambang yang dilihat
     * owner = angka yang dipakai menilai. Ubah ambang cukup di sini.
     *
     * direction: higher = makin tinggi makin baik, lower = sebaliknya.
     * good/warn: batas status (inklusif). Lewat `warn` = buruk.
     * requires : gerbang permission (tickets = tickets.history.view,
     *            delivery = task.view.all) — metrik dihilangkan kalau user
     *            gak boleh lihat datanya.
     *
     * @var array<string, array{label: string, hint: string, direction: string, good: float, warn: float, format: string, requires: string|null}>
     */
    public const METRICS = [
        'collection_rate' => [
            'label' => 'Tertagih',
            'hint' => 'Uang masuk ÷ tagihan terbit periode ini',
            'direction' => 'higher', 'good' => 90, 'warn' => 75, 'format' => 'pct', 'requires' => null,
        ],
        'piutang_months' => [
            'label' => 'Piutang',
            'hint' => 'Sisa tagihan bulan-bulan lalu, dalam kelipatan tagihan sebulan',
            'direction' => 'lower', 'good' => 0.5, 'warn' => 1, 'format' => 'months', 'requires' => null,
        ],
        'net_growth' => [
            'label' => 'Tumbuh Bersih',
            'hint' => 'Pelanggan baru aktif − pelanggan putus',
            'direction' => 'higher', 'good' => 1, 'warn' => 0, 'format' => 'signed', 'requires' => null,
        ],
        'churn_rate' => [
            'label' => 'Churn/bln',
            'hint' => 'Pelanggan putus per bulan ÷ pelanggan aktif',
            'direction' => 'lower', 'good' => 1.5, 'warn' => 3, 'format' => 'pct', 'requires' => null,
        ],
        'suspended_rate' => [
            'label' => 'Terisolir',
            'hint' => 'Pelanggan suspended ÷ (aktif + suspended)',
            'direction' => 'lower', 'good' => 5, 'warn' => 10, 'format' => 'pct', 'requires' => null,
        ],
        'tickets_per_100' => [
            'label' => 'Gangguan/100',
            'hint' => 'Tiket baru per bulan per 100 pelanggan aktif',
            'direction' => 'lower', 'good' => 5, 'warn' => 10, 'format' => 'num', 'requires' => 'tickets',
        ],
        'sla_rate' => [
            'label' => 'SLA Tiket',
            'hint' => 'Tiket periode ini yang tidak lewat batas SLA',
            'direction' => 'higher', 'good' => 90, 'warn' => 75, 'format' => 'pct', 'requires' => 'tickets',
        ],
        'psb_lead_days' => [
            'label' => 'Lama Pasang',
            'hint' => 'Rata-rata hari task PSB dibuat → selesai',
            'direction' => 'lower', 'good' => 3, 'warn' => 7, 'format' => 'days', 'requires' => 'delivery',
        ],
        'overdue_queue' => [
            'label' => 'Antrean Telat',
            'hint' => 'Survey > 1 hari + PSB > 3 hari yang belum selesai (saat ini)',
            'direction' => 'lower', 'good' => 0, 'warn' => 3, 'format' => 'count', 'requires' => 'delivery',
        ],
    ];

    private const STATUS_SCORE = ['good' => 100, 'warning' => 50, 'danger' => 0];

    private const FUNNEL_STATUSES = [
        'registered', 'waiting_survey', 'survey_in_progress', 'surveyed', 'waiting_acc',
        'waiting_installation', 'installation_in_progress', 'installed', 'revision_installation', 'verification_admin',
    ];

    private bool $withTickets = false;

    private bool $withDelivery = false;

    /**
     * @param  Collection<int, Pop>  $pops  POP yang boleh dilihat user (Pop::forUser()).
     * @return array{
     *     metrics: array<string, array<string, mixed>>,
     *     branches: list<array<string, mixed>>,
     *     network: array<string, mixed>,
     *     anomalies: list<array{severity: string, branch: string|null, title: string, detail: string}>,
     *     insights: list<array{tone: string, text: string}>,
     *     previous_label: string
     * }
     */
    public function build(Collection $pops, string $periodFrom, string $periodTo, bool $withTickets, bool $withDelivery): array
    {
        $this->withTickets = $withTickets;
        $this->withDelivery = $withDelivery;

        $months = $this->monthSpan($periodFrom, $periodTo);
        $prevTo = Carbon::createFromFormat('Y-m', $periodFrom)->startOfMonth()->subMonth();
        $prevFrom = $prevTo->copy()->subMonths($months - 1);

        $branchOf = $this->branchMap($pops);
        $names = $pops->pluck('name', 'id');

        $current = $this->rollUp($this->rawMetrics($periodFrom, $periodTo, true), $branchOf);
        $previous = $this->rollUp($this->rawMetrics($prevFrom->format('Y-m'), $prevTo->format('Y-m'), false), $branchOf);

        $metrics = array_filter(self::METRICS, fn ($def) => $this->metricAllowed($def));

        $branches = [];
        foreach ($current as $branchId => $raw) {
            // Cabang tanpa pelanggan aktif & tanpa tagihan = belum beroperasi
            // (Pusat administratif, cabang baru). Ditampilkan malah jadi
            // "cabang terburuk" palsu karena semua rasionya kosong.
            if (($raw['active'] ?? 0) === 0 && ($raw['invoiced'] ?? 0) == 0) {
                continue;
            }
            $branches[] = $this->buildRow(
                $branchId,
                $names[$branchId] ?? 'Tanpa Cabang',
                $raw,
                $previous[$branchId] ?? [],
                $months,
                $metrics
            );
        }

        usort($branches, fn ($a, $b) => [$a['score'] ?? -1, $a['name']] <=> [$b['score'] ?? -1, $b['name']]);

        $network = $this->buildRow(
            null,
            'Seluruh Cabang',
            $this->sumRaw($current),
            $this->sumRaw($previous),
            $months,
            $metrics
        );

        return [
            'metrics' => $metrics,
            'branches' => $branches,
            'network' => $network,
            'anomalies' => $this->anomalies($branches, $network),
            'insights' => $this->insights($branches, $network),
            'previous_label' => $months === 1
                ? $prevTo->format('Y-m')
                : $prevFrom->format('Y-m').' s/d '.$prevTo->format('Y-m'),
        ];
    }

    /**
     * Angka mentah per pop_id — hanya angka yang bisa DIJUMLAH (count/sum),
     * rasio dihitung belakangan setelah digulung ke cabang. Rasio yang
     * dijumlah/dirata-rata langsung = salah (rata-rata dari rata-rata).
     *
     * `$withSnapshot` = false untuk periode pembanding: angka posisi saat ini
     * (aktif, suspended, piutang, antrean) tidak punya "nilai periode lalu".
     *
     * @return array<int, array<string, float|int>>
     */
    private function rawMetrics(string $periodFrom, string $periodTo, bool $withSnapshot): array
    {
        $start = Carbon::createFromFormat('Y-m', $periodFrom)->startOfMonth();
        $end = Carbon::createFromFormat('Y-m', $periodTo)->endOfMonth();
        $raw = [];
        $put = function (iterable $rows, array $map) use (&$raw) {
            foreach ($rows as $row) {
                $popId = (int) $row->pop_id;
                foreach ($map as $column => $key) {
                    $raw[$popId][$key] = ($raw[$popId][$key] ?? 0) + (float) $row->{$column};
                }
            }
        };

        if ($withSnapshot) {
            $funnel = "'".implode("','", self::FUNNEL_STATUSES)."'";
            $put(
                Customer::query()->applyUserScope()
                    ->selectRaw("pop_id,
                        sum(case when status = 'active' then 1 else 0 end) as active_count,
                        sum(case when status = 'suspended' then 1 else 0 end) as suspended_count,
                        sum(case when status in ({$funnel}) then 1 else 0 end) as funnel_count")
                    ->groupBy('pop_id')->toBase()->get(),
                ['active_count' => 'active', 'suspended_count' => 'suspended', 'funnel_count' => 'funnel']
            );

            $put(
                Invoice::query()->applyUserScope()->piutang()
                    ->selectRaw('pop_id, sum(remaining_amount) as total')
                    ->groupBy('pop_id')->toBase()->get(),
                ['total' => 'piutang']
            );
        }

        $put(
            Customer::query()->applyUserScope()
                ->whereBetween('terminated_at', [$start, $end])
                ->selectRaw('pop_id, count(*) as total')
                ->groupBy('pop_id')->toBase()->get(),
            ['total' => 'terminated']
        );

        // Sama persis DashboardController::growthStats(): "aktif baru" =
        // transisi ke active di customer_status_logs, bukan created_at.
        $put(
            CustomerStatusLog::query()
                ->join('customers', 'customers.id', '=', 'customer_status_logs.customer_id')
                ->where('customer_status_logs.to_status', 'active')
                ->whereBetween('customer_status_logs.created_at', [$start, $end])
                ->whereIn('customer_status_logs.customer_id', Customer::query()->applyUserScope()->select('id'))
                ->selectRaw('customers.pop_id as pop_id, count(*) as total')
                ->groupBy('customers.pop_id')->toBase()->get(),
            ['total' => 'new_active']
        );

        $put(
            Invoice::query()->applyUserScope()
                ->whereBetween('billing_period', [$periodFrom, $periodTo])
                ->selectRaw('pop_id, sum(total_amount) as total')
                ->groupBy('pop_id')->toBase()->get(),
            ['total' => 'invoiced']
        );

        $put(
            Payment::query()->applyUserScope()
                ->where('payment_status', PaymentStatus::VALID->value)
                ->whereBetween('payment_date', [$start->toDateString(), $end->toDateString()])
                ->selectRaw('pop_id, sum(amount) as total')
                ->groupBy('pop_id')->toBase()->get(),
            ['total' => 'collected']
        );

        if ($this->withTickets) {
            // Breach = definisi Ticket::isSlaBreached() (resolved telat ATAU
            // masih jalan & lewat deadline), tapi atas tiket yang DIBUAT di
            // periode — supaya bisa dibandingkan antar periode.
            $put(
                Ticket::query()->applyUserScope()
                    ->whereBetween('created_at', [$start, $end])
                    ->selectRaw('pop_id, count(*) as total,
                        sum(case when sla_deadline_at is not null and (
                            (resolved_at is not null and resolved_at > sla_deadline_at)
                            or (resolved_at is null and sla_deadline_at < ?)
                        ) then 1 else 0 end) as breach', [now()])
                    ->groupBy('pop_id')->toBase()->get(),
                ['total' => 'tickets', 'breach' => 'tickets_breach']
            );
        }

        if ($this->withDelivery) {
            // Lead time di PHP, bukan julianday/TIMESTAMPDIFF — alasan sama
            // dengan DashboardController::fopDeliveryStats() (lintas driver DB).
            $done = Task::query()->applyUserScope()
                ->where('task_type', TaskType::PEMASANGAN->value)
                ->where('status', TaskStatus::SELESAI->value)
                ->whereBetween('completed_at', [$start, $end])
                ->get(['pop_id', 'created_at', 'completed_at']);
            foreach ($done as $task) {
                $raw[(int) $task->pop_id]['psb_done'] = ($raw[(int) $task->pop_id]['psb_done'] ?? 0) + 1;
                $raw[(int) $task->pop_id]['psb_minutes'] = ($raw[(int) $task->pop_id]['psb_minutes'] ?? 0)
                    + $task->created_at->diffInMinutes($task->completed_at);
            }

            if ($withSnapshot) {
                $put(
                    Task::query()->applyUserScope()
                        ->whereIn('status', self::QUEUED_TASK_STATUSES)
                        ->where(fn ($q) => $q
                            ->where(fn ($s) => $s->where('task_type', TaskType::SURVEY->value)->where('created_at', '<', now()->subDay()))
                            ->orWhere(fn ($p) => $p->where('task_type', TaskType::PEMASANGAN->value)->where('created_at', '<', now()->subDays(3))))
                        ->selectRaw('pop_id, count(*) as total')
                        ->groupBy('pop_id')->toBase()->get(),
                    ['total' => 'overdue_queue']
                );
            }
        }

        return $raw;
    }

    /**
     * pop_id → id cabang penilaian. Mini POP naik ke induknya HANYA kalau
     * induknya juga dalam scope user — kalau tidak, mini POP itu berdiri
     * sendiri (user pop_tree yang cuma pegang satu distribusi tetap lihat
     * barisnya sendiri, tanpa membocorkan nama cabang induk).
     *
     * @param  Collection<int, Pop>  $pops
     * @return array<int, int>
     */
    private function branchMap(Collection $pops): array
    {
        $ids = $pops->pluck('id')->all();
        $map = [];
        foreach ($pops as $pop) {
            $map[$pop->id] = ($pop->type === 'mini_pop' && $pop->parent_id && in_array($pop->parent_id, $ids, true))
                ? (int) $pop->parent_id
                : (int) $pop->id;
        }

        return $map;
    }

    /**
     * @param  array<int, array<string, float|int>>  $raw
     * @param  array<int, int>  $branchOf
     * @return array<int, array<string, float|int>>
     */
    private function rollUp(array $raw, array $branchOf): array
    {
        $rolled = [];
        foreach ($raw as $popId => $values) {
            // pop_id di luar daftar POP user (mis. data lama tanpa POP) tidak
            // punya nama untuk ditampilkan — tetap dihitung di total jaringan
            // lewat baris sendiri, bukan dibuang diam-diam.
            $branchId = $branchOf[$popId] ?? $popId;
            foreach ($values as $key => $value) {
                $rolled[$branchId][$key] = ($rolled[$branchId][$key] ?? 0) + $value;
            }
        }

        return $rolled;
    }

    /**
     * @param  array<int, array<string, float|int>>  $rolled
     * @return array<string, float|int>
     */
    private function sumRaw(array $rolled): array
    {
        $sum = [];
        foreach ($rolled as $values) {
            foreach ($values as $key => $value) {
                $sum[$key] = ($sum[$key] ?? 0) + $value;
            }
        }

        return $sum;
    }

    /**
     * @param  array<string, float|int>  $raw
     * @return array<string, float|null>
     */
    private function derive(array $raw, int $months): array
    {
        $active = (int) ($raw['active'] ?? 0);
        $suspended = (int) ($raw['suspended'] ?? 0);
        $invoiced = (float) ($raw['invoiced'] ?? 0);
        $tickets = (int) ($raw['tickets'] ?? 0);
        $psbDone = (int) ($raw['psb_done'] ?? 0);

        return [
            // Tagihan belum terbit ≠ penagihan 0% → null, bukan 0.
            'collection_rate' => $invoiced > 0 ? round(($raw['collected'] ?? 0) / $invoiced * 100, 1) : null,
            'piutang_months' => $invoiced > 0 ? round(($raw['piutang'] ?? 0) / ($invoiced / $months), 2) : null,
            'net_growth' => (float) (($raw['new_active'] ?? 0) - ($raw['terminated'] ?? 0)),
            'churn_rate' => $active > 0 ? round(($raw['terminated'] ?? 0) / $months / $active * 100, 2) : null,
            'suspended_rate' => ($active + $suspended) > 0 ? round($suspended / ($active + $suspended) * 100, 1) : null,
            'tickets_per_100' => $active > 0 ? round($tickets / $months / $active * 100, 1) : null,
            'sla_rate' => $tickets > 0 ? round(($tickets - ($raw['tickets_breach'] ?? 0)) / $tickets * 100, 1) : null,
            'psb_lead_days' => $psbDone > 0 ? round($raw['psb_minutes'] / $psbDone / 1440, 1) : null,
            'overdue_queue' => $this->withDelivery ? (float) ($raw['overdue_queue'] ?? 0) : null,
        ];
    }

    /**
     * @param  array<string, float|int>  $raw
     * @param  array<string, float|int>  $prevRaw
     * @param  array<string, array<string, mixed>>  $metrics
     * @return array<string, mixed>
     */
    private function buildRow(?int $id, string $name, array $raw, array $prevRaw, int $months, array $metrics): array
    {
        $values = $this->derive($raw, $months);
        // Snapshot (aktif/piutang/antrean) dipinjam dari periode berjalan
        // supaya rasio periode lalu punya penyebut — perkiraan, cukup untuk
        // arah perubahan, bukan untuk laporan resmi.
        $prevValues = $this->derive(
            $prevRaw + array_intersect_key($raw, array_flip(['active', 'suspended', 'piutang', 'overdue_queue'])),
            $months
        );

        $cells = [];
        $scores = [];
        $weaknesses = [];
        foreach ($metrics as $key => $def) {
            $status = $this->status($values[$key], $def);
            $cells[$key] = [
                'value' => $values[$key],
                'previous' => in_array($key, ['piutang_months', 'suspended_rate', 'overdue_queue'], true) ? null : $prevValues[$key],
                'status' => $status,
            ];
            if ($status !== null) {
                $scores[] = self::STATUS_SCORE[$status];
            }
            if ($status === 'danger') {
                $weaknesses[] = $def['label'].' '.$this->format($values[$key], $def['format']);
            }
        }

        return [
            'id' => $id,
            'name' => $name,
            'active' => (int) ($raw['active'] ?? 0),
            'new_active' => (int) ($raw['new_active'] ?? 0),
            'terminated' => (int) ($raw['terminated'] ?? 0),
            'tickets' => (int) ($raw['tickets'] ?? 0),
            'prev_new_active' => (int) ($prevRaw['new_active'] ?? 0),
            'prev_terminated' => (int) ($prevRaw['terminated'] ?? 0),
            'prev_tickets' => (int) ($prevRaw['tickets'] ?? 0),
            'piutang' => (float) ($raw['piutang'] ?? 0),
            'funnel' => (int) ($raw['funnel'] ?? 0),
            'cells' => $cells,
            // Skor = rata-rata status metrik yang punya data (baik 100,
            // perhatian 50, buruk 0). Sengaja sederhana & bisa dihitung ulang
            // manual oleh owner dari tabel — skor berbobot rahasia = gak
            // transparan, persis keluhan yang mau dijawab.
            'score' => $scores === [] ? null : (int) round(array_sum($scores) / count($scores)),
            'weaknesses' => $weaknesses,
        ];
    }

    /**
     * @param  array<string, mixed>  $def
     */
    private function status(?float $value, array $def): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($def['direction'] === 'higher') {
            return $value >= $def['good'] ? 'good' : ($value >= $def['warn'] ? 'warning' : 'danger');
        }

        return $value <= $def['good'] ? 'good' : ($value <= $def['warn'] ? 'warning' : 'danger');
    }

    /**
     * Anomali = perubahan tajam vs periode lalu, atau cabang yang jauh dari
     * rata-rata jaringan. Beda dengan status merah di rapor (yang absolut):
     * cabang bisa "hijau" tapi anjlok 15 poin bulan ini — itu yang harus
     * ketahuan lebih dulu sebelum jadi merah.
     *
     * @param  list<array<string, mixed>>  $branches
     * @param  array<string, mixed>  $network
     * @return list<array{severity: string, branch: string|null, title: string, detail: string}>
     */
    private function anomalies(array $branches, array $network): array
    {
        $found = [];
        $netCollection = $network['cells']['collection_rate']['value'] ?? null;
        $netTickets = $network['cells']['tickets_per_100']['value'] ?? null;

        foreach ($branches as $row) {
            $cells = $row['cells'];
            $collection = $cells['collection_rate']['value'] ?? null;
            $prevCollection = $cells['collection_rate']['previous'] ?? null;

            if ($collection !== null && $prevCollection !== null && $prevCollection - $collection >= 10) {
                $drop = $prevCollection - $collection;
                $found[] = [
                    'severity' => $drop >= 20 ? 'danger' : 'warning',
                    'branch' => $row['name'],
                    'title' => 'Penagihan anjlok',
                    'detail' => sprintf('Tertagih turun %s poin: %s → %s.', $this->num($drop, 1), $this->format($prevCollection, 'pct'), $this->format($collection, 'pct')),
                ];
            }

            if ($collection !== null && $netCollection !== null && count($branches) > 1 && $netCollection - $collection >= 15) {
                $found[] = [
                    'severity' => 'danger',
                    'branch' => $row['name'],
                    'title' => 'Penagihan jauh di bawah cabang lain',
                    'detail' => sprintf('Tertagih %s vs rata-rata jaringan %s.', $this->format($collection, 'pct'), $this->format($netCollection, 'pct')),
                ];
            }

            if ($row['terminated'] >= 3 && $row['terminated'] >= 2 * max(1, $row['prev_terminated'])) {
                $found[] = [
                    'severity' => 'warning',
                    'branch' => $row['name'],
                    'title' => 'Lonjakan putus langganan',
                    'detail' => sprintf('%d pelanggan putus (periode lalu %d).', $row['terminated'], $row['prev_terminated']),
                ];
            }

            if ($row['prev_new_active'] >= 4 && $row['new_active'] <= $row['prev_new_active'] / 2) {
                $found[] = [
                    'severity' => 'warning',
                    'branch' => $row['name'],
                    'title' => 'Pemasangan baru melambat',
                    'detail' => sprintf('Aktif baru %d (periode lalu %d).', $row['new_active'], $row['prev_new_active']),
                ];
            }

            if ($this->withTickets && $row['tickets'] >= 5 && $row['tickets'] >= 1.5 * max(1, $row['prev_tickets'])) {
                $found[] = [
                    'severity' => 'warning',
                    'branch' => $row['name'],
                    'title' => 'Gangguan melonjak',
                    'detail' => sprintf('%d tiket baru (periode lalu %d).', $row['tickets'], $row['prev_tickets']),
                ];
            }

            $tickets = $cells['tickets_per_100']['value'] ?? null;
            if ($tickets !== null && $netTickets !== null && $netTickets > 0 && count($branches) > 1
                && $tickets >= 2 * $netTickets && $tickets > self::METRICS['tickets_per_100']['good']) {
                $found[] = [
                    'severity' => 'warning',
                    'branch' => $row['name'],
                    'title' => 'Gangguan jauh di atas cabang lain',
                    'detail' => sprintf('%s tiket/100 pelanggan vs rata-rata %s.', $this->num($tickets, 1), $this->num($netTickets, 1)),
                ];
            }

            if ($row['funnel'] > 0 && $row['active'] > 0 && $row['funnel'] >= max(10, $row['active'] * 0.1)) {
                $found[] = [
                    'severity' => 'warning',
                    'branch' => $row['name'],
                    'title' => 'Calon pelanggan menumpuk',
                    'detail' => sprintf('%d calon pelanggan belum aktif (survey s/d verifikasi).', $row['funnel']),
                ];
            }
        }

        usort($found, fn ($a, $b) => ($a['severity'] === 'danger' ? 0 : 1) <=> ($b['severity'] === 'danger' ? 0 : 1));

        return $found;
    }

    /**
     * Kalimat kesimpulan — dibangkitkan dari angka yang sama dengan tabel,
     * tanpa AI/heuristik tersembunyi. Tiap kalimat harus bisa dicek balik ke
     * satu sel rapor.
     *
     * @param  list<array<string, mixed>>  $branches
     * @param  array<string, mixed>  $network
     * @return list<array{tone: string, text: string}>
     */
    private function insights(array $branches, array $network): array
    {
        $out = [];
        $cells = $network['cells'];

        $collection = $cells['collection_rate']['value'] ?? null;
        if ($collection !== null) {
            $prev = $cells['collection_rate']['previous'] ?? null;
            $delta = $prev !== null ? $collection - $prev : null;
            $out[] = [
                'tone' => $cells['collection_rate']['status'] ?? 'neutral',
                'text' => sprintf(
                    'Tertagih seluruh cabang %s%s.',
                    $this->format($collection, 'pct'),
                    $delta === null ? '' : sprintf(' (%s%s poin vs periode lalu)', $delta >= 0 ? '+' : '−', $this->num(abs($delta), 1))
                ),
            ];
        }

        $shrinking = array_values(array_filter($branches, fn ($b) => ($b['cells']['net_growth']['value'] ?? 0) < 0));
        $out[] = [
            'tone' => $network['cells']['net_growth']['status'] ?? 'neutral',
            'text' => sprintf(
                'Tumbuh bersih %s pelanggan (%d aktif baru, %d putus).%s',
                $this->format($cells['net_growth']['value'], 'signed'),
                $network['new_active'],
                $network['terminated'],
                $shrinking === [] ? '' : sprintf(' %d cabang menyusut: %s.', count($shrinking), implode(', ', array_column($shrinking, 'name')))
            ),
        ];

        $scored = array_values(array_filter($branches, fn ($b) => $b['score'] !== null));
        if (count($scored) >= 2) {
            $worst = $scored[0];
            $best = $scored[count($scored) - 1];
            $out[] = ['tone' => 'good', 'text' => sprintf('Rapor terbaik: %s (skor %d).', $best['name'], $best['score'])];
            $out[] = [
                'tone' => $worst['score'] < 50 ? 'danger' : 'warning',
                'text' => sprintf(
                    'Rapor terendah: %s (skor %d)%s.',
                    $worst['name'],
                    $worst['score'],
                    $worst['weaknesses'] === [] ? '' : ' — lemah di '.implode(', ', $worst['weaknesses'])
                ),
            ];
        }

        $highestPiutang = collect($branches)->filter(fn ($b) => ($b['cells']['piutang_months']['value'] ?? null) !== null)
            ->sortByDesc(fn ($b) => $b['cells']['piutang_months']['value'])->first();
        if ($highestPiutang && $highestPiutang['piutang'] > 0) {
            $out[] = [
                'tone' => $highestPiutang['cells']['piutang_months']['status'],
                'text' => sprintf(
                    'Piutang terberat di %s: Rp %s (≈ %s tagihan bulanan).',
                    $highestPiutang['name'],
                    number_format($highestPiutang['piutang'], 0, ',', '.'),
                    $this->format($highestPiutang['cells']['piutang_months']['value'], 'months')
                ),
            ];
        }

        if ($this->withTickets) {
            $noisiest = collect($branches)->filter(fn ($b) => ($b['cells']['tickets_per_100']['value'] ?? 0) > 0)
                ->sortByDesc(fn ($b) => $b['cells']['tickets_per_100']['value'])->first();
            if ($noisiest) {
                $out[] = [
                    'tone' => $noisiest['cells']['tickets_per_100']['status'],
                    'text' => sprintf(
                        'Gangguan terbanyak relatif ke jumlah pelanggan: %s (%s tiket/100 pelanggan/bln; jaringan %s).',
                        $noisiest['name'],
                        $this->num($noisiest['cells']['tickets_per_100']['value'], 1),
                        $this->num($cells['tickets_per_100']['value'] ?? 0, 1)
                    ),
                ];
            }
        }

        if ($this->withDelivery) {
            $slowest = collect($branches)->filter(fn ($b) => ($b['cells']['psb_lead_days']['value'] ?? null) !== null)
                ->sortByDesc(fn ($b) => $b['cells']['psb_lead_days']['value'])->first();
            if ($slowest) {
                $out[] = [
                    'tone' => $slowest['cells']['psb_lead_days']['status'],
                    'text' => sprintf(
                        'Pemasangan paling lambat: %s (rata-rata %s).',
                        $slowest['name'],
                        $this->format($slowest['cells']['psb_lead_days']['value'], 'days')
                    ),
                ];
            }
        }

        return $out;
    }

    public function format(?float $value, string $format): string
    {
        if ($value === null) {
            return '-';
        }

        return match ($format) {
            'pct' => $this->num($value, 1).'%',
            'months' => $this->num($value, 1).'× bln',
            'days' => $this->num($value, 1).' hari',
            'signed' => ($value > 0 ? '+' : ($value < 0 ? '−' : '')).number_format(abs($value), 0, ',', '.'),
            'count' => number_format($value, 0, ',', '.'),
            default => $this->num($value, 1),
        };
    }

    private function num(float $value, int $decimals): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    /**
     * @param  array<string, mixed>  $def
     */
    private function metricAllowed(array $def): bool
    {
        return match ($def['requires']) {
            'tickets' => $this->withTickets,
            'delivery' => $this->withDelivery,
            default => true,
        };
    }

    private function monthSpan(string $from, string $to): int
    {
        [$y1, $m1] = array_map('intval', explode('-', $from));
        [$y2, $m2] = array_map('intval', explode('-', $to));

        return max(1, ($y2 * 12 + $m2) - ($y1 * 12 + $m1) + 1);
    }
}
