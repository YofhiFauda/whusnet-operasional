<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\TicketBucket;
use App\Enums\WorkflowTransition;
use App\Models\Customer;
use App\Models\CustomerService;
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
 * region dan dibandingkan dengan periode lalu. Definisi tiap angka sengaja
 * disalin persis dari controller (collection rate, growth via
 * customer_status_logs, breach SLA, lead time PSB) supaya total jaringan di
 * sini gak pernah cerita beda dengan kartu di atasnya.
 *
 * Semua query lewat `applyUserScope()` — rapor region TIDAK PERNAH membuka
 * region di luar scope user. POP digulung ke Region induknya: owner
 * menilai region, bukan titik distribusi.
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
     * Definisi + ambang tiap metrik rapor region. SATU tempat — view merender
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
            // SENGAJA beda dari kartu "Uang Masuk" (uang masuk periode ÷
            // tagihan periode): di sana pembayaran tunggakan lama ikut
            // menggelembungkan persentase. Untuk membandingkan region, yang
            // jujur = berapa bagian tagihan periode ITU yang sudah dibayar.
            'hint' => 'Bagian tagihan periode ini yang sudah dibayar sampai akhir periode. Tidak termasuk bayar tunggakan — beda dari kartu Uang Masuk. Bulan berjalan: tanpa warna, lihat panah vs hari yang sama bulan lalu',
            'direction' => 'higher', 'good' => 90, 'warn' => 75, 'format' => 'pct', 'requires' => null,
        ],
        'piutang_months' => [
            'label' => 'Piutang',
            'hint' => 'Sisa tagihan bulan-bulan lalu, dalam kelipatan tagihan sebulan',
            'direction' => 'lower', 'good' => 0.5, 'warn' => 1, 'format' => 'months', 'requires' => null,
        ],
        'net_growth' => [
            'label' => 'Tumbuh/bln',
            'hint' => '(Aktif baru − putus) per bulan ÷ pelanggan aktif. Kosong bila region belum punya riwayat status (data impor)',
            'direction' => 'higher', 'good' => 0.5, 'warn' => 0, 'format' => 'pct', 'requires' => null,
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
            'hint' => 'Tiket baru (tanpa yang dibatalkan) per bulan per 100 pelanggan aktif. Kosong bila region belum pernah pakai Ticketing',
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

    private bool $withTickets = false;

    private bool $withDelivery = false;

    private bool $isRunning = false;

    /**
     * Metrik yang ambangnya baru bermakna setelah periode TUTUP. Selama
     * periode berjalan nilainya tetap ditampilkan (+ delta vs hari yang sama
     * periode lalu) tapi tidak diberi warna & tidak ikut skor — kalau tidak,
     * tanggal 1 semua region "Tertagih 0% merah" karena tagihan baru terbit.
     */
    private const CLOSED_PERIOD_ONLY = ['collection_rate'];

    /**
     * @param  Collection<int, Pop>  $pops  Region yang boleh dilihat user (Pop::forUser()).
     * @return array{
     *     metrics: array<string, array<string, mixed>>,
     *     branches: list<array<string, mixed>>,
     *     network: array<string, mixed>,
     *     previous_label: string
     * }
     */
    public function build(Collection $pops, string $periodFrom, string $periodTo, bool $withTickets, bool $withDelivery): array
    {
        $this->withTickets = $withTickets;
        $this->withDelivery = $withDelivery;

        $monthCount = $this->monthSpan($periodFrom, $periodTo);
        $start = Carbon::createFromFormat('Y-m', $periodFrom)->startOfMonth();
        $periodEnd = Carbon::createFromFormat('Y-m', $periodTo)->endOfMonth();

        // Periode yang memuat HARI INI belum selesai. Membandingkannya dengan
        // periode lalu yang sudah penuh = tiap awal bulan semua region dicap
        // "penagihan anjlok" (tagihan sudah terbit, bayarnya belum sempat).
        // Jadi: periode berjalan dipotong s/d sekarang, dan periode lalu
        // dipotong di hari yang SAMA pada bulan terakhirnya (2 Jun ↔ 2 Mei).
        $isRunning = now()->betweenIncluded($start, $periodEnd);
        $end = $isRunning ? now() : $periodEnd;

        $prevTo = $start->copy()->subMonthNoOverflow();
        $prevFrom = $prevTo->copy()->subMonthsNoOverflow($monthCount - 1)->startOfMonth();
        $prevEnd = $prevTo->copy()->endOfMonth();
        if ($isRunning) {
            // Offset dari awal bulan, dikunci ke akhir bulan pembanding
            // (31 Mar ↔ 28 Feb), supaya gak loncat ke bulan berikutnya.
            $offset = $end->copy()->startOfMonth()->diff($end);
            $prevEnd = $prevTo->copy()->startOfMonth()->add($offset)->min($prevEnd);
        }

        // Rasio "per bulan" dibagi bulan KALENDER, tanpa ekstrapolasi. Pernah
        // dicoba dibagi pecahan bulan yang sudah lewat: di dev DB 2026-12-01
        // satu impor pagi hari jadi churn 1.145%/bln. Konsekuensi yang
        // diterima: awal bulan rasio tampak kecil — tapi pembandingnya
        // (periode lalu) dipotong di hari yang sama, jadi delta tetap adil.
        $months = (float) $monthCount;
        $this->isRunning = $isRunning;

        $branchOf = $this->branchMap($pops);
        $names = $pops->pluck('name', 'id');

        $current = $this->rollUp($this->rawMetrics($start, $end, $periodFrom, $periodTo, true), $branchOf);
        $previous = $this->rollUp($this->rawMetrics($prevFrom, $prevEnd, $prevFrom->format('Y-m'), $prevTo->format('Y-m'), false), $branchOf);

        $metrics = array_filter(self::METRICS, fn ($def) => $this->metricAllowed($def));

        $branches = [];
        foreach ($current as $branchId => $raw) {
            // Region tanpa pelanggan aktif & tanpa tagihan = belum beroperasi
            // (Pusat administratif, region baru). Ditampilkan malah jadi
            // "region terburuk" palsu karena semua rasionya kosong.
            if (($raw['active'] ?? 0) === 0 && ($raw['invoiced'] ?? 0) == 0) {
                continue;
            }
            $branches[] = $this->buildRow(
                $branchId,
                $names[$branchId] ?? 'Tanpa Region',
                $raw,
                $previous[$branchId] ?? [],
                $months,
                $metrics
            );
        }

        usort($branches, fn ($a, $b) => [$a['score'] ?? -1, $a['name']] <=> [$b['score'] ?? -1, $b['name']]);

        $network = $this->buildRow(
            null,
            'Seluruh Region',
            $this->sumRaw($current),
            $this->sumRaw($previous),
            $months,
            $metrics
        );

        return [
            'metrics' => $metrics,
            'branches' => $branches,
            'network' => $network,
            'previous_label' => ($monthCount === 1 ? $prevTo->format('Y-m') : $prevFrom->format('Y-m').' s/d '.$prevTo->format('Y-m'))
                .($isRunning ? ' (dipotong s/d '.$prevEnd->format('Y-m-d').', setara hari ini)' : ''),
            'trend' => $this->trend($branchOf, $branches, $periodTo),
        ];
    }

    /** Panjang tren per region (bulan tutup). */
    public const TREND_MONTHS = 6;

    /**
     * Tren per region, {@see TREND_MONTHS} bulan TUTUP terakhir s/d
     * `$periodTo`, dalam dua kelompok yang ditampilkan di panel terpisah:
     *   - Pelanggan: awal bulan, baru, putus, akhir bulan, tumbuh %, churn %
     *   - Penagihan: tagihan (Rp), dibayar (Rp), tertagih %
     * Tiap persen dikirim bersama angka mentahnya supaya view bisa
     * menampilkan "dari mana" persen itu (keluhan user 2026-12-17: angka
     * tren tidak jelas hitungannya).
     *
     * Panah rapor cuma membandingkan satu periode lalu — tidak membedakan
     * region yang turun pelan berbulan-bulan dari yang sekali jelek lalu
     * pulih. Itu yang dijawab tren ini.
     *
     * Bulan berjalan SENGAJA dikeluarkan: tanggal 15 Tertagih baru setengah
     * jalan & churn baru setengah bulan → ujung garis selalu "anjlok" palsu.
     *
     * Terisolir/piutang/antrean tidak ikut: itu posisi saat ini — riwayat
     * bulanannya tidak tersimpan (butuh snapshot bulanan).
     *
     * @param  array<int, int>  $branchOf
     * @param  list<array<string, mixed>>  $branches  baris rapor (urutan & region yang tampil)
     * @return array{months: list<string>, branches: list<array<string, mixed>>, network: array<string, mixed>, undated_activation: int}
     */
    private function trend(array $branchOf, array $branches, string $periodTo): array
    {
        $last = Carbon::createFromFormat('Y-m', $periodTo)->startOfMonth();
        $lastClosed = now()->startOfMonth()->subMonthNoOverflow();
        if ($last->greaterThan($lastClosed)) {
            $last = $lastClosed;
        }

        $months = [];
        for ($i = self::TREND_MONTHS - 1; $i >= 0; $i--) {
            $months[] = $last->copy()->subMonthsNoOverflow($i)->format('Y-m');
        }

        $raw = [];
        $add = function (int $popId, string $month, string $key, float $value) use (&$raw, $branchOf) {
            $branchId = $branchOf[$popId] ?? $popId;
            $raw[$branchId][$month][$key] = ($raw[$branchId][$month][$key] ?? 0) + $value;
        };

        foreach (Invoice::query()->applyUserScope()
            ->whereBetween('billing_period', [$months[0], end($months)])
            ->selectRaw('pop_id, billing_period, sum(total_amount) as total')
            ->groupBy('pop_id', 'billing_period')->toBase()->get() as $row) {
            $add((int) $row->pop_id, (string) $row->billing_period, 'invoiced', (float) $row->total);
        }

        // Definisi Tertagih sama dengan rawMetrics(): bayar atas tagihan
        // bulan itu yang masuk s/d akhir bulan itu. Satu query per bulan —
        // batas tanggal bayar beda tiap bulan, dan menghitung "akhir bulan
        // dari billing_period" di SQL berbeda tiap driver DB.
        foreach ($months as $month) {
            $monthEnd = Carbon::createFromFormat('Y-m', $month)->endOfMonth()->toDateString();
            foreach (Payment::query()->applyUserScope()
                ->where('payment_status', PaymentStatus::VALID->value)
                ->where('payment_date', '<=', $monthEnd)
                ->whereIn('invoice_id', Invoice::query()->applyUserScope()->where('billing_period', $month)->select('id'))
                ->selectRaw('pop_id, sum(amount) as total')
                ->groupBy('pop_id')->toBase()->get() as $row) {
                $add((int) $row->pop_id, $month, 'collected', (float) $row->total);
            }
        }

        // Jumlah pelanggan per bulan DIREKONSTRUKSI dari dua tanggal per
        // pelanggan: activation_date (customer_services) & terminated_at.
        // Pelanggan berlangganan pada awal bulan M = sudah aktivasi sebelum M
        // dan belum putus sebelum M. Dengan begitu Awal + Baru − Putus = Awal
        // bulan berikutnya — angka mentah di tabel bisa dicek ulang manual.
        //
        // Kenapa bukan customer_status_logs (sumber "aktif baru" di rapor):
        // log baru tercatat sejak sistem live (dev DB: mulai 2026-12), jadi
        // 6 bulan tutup ke belakang selalu "0 aktif baru" → tumbuh minus palsu.
        // activation_date terisi juga untuk data impor legacy.
        //
        // Cuma status yang PERNAH aktif: calon pelanggan di pipeline sudah
        // punya activation_date sementara (= tanggal daftar, ditimpa saat
        // verifikasi aktivasi) — mereka belum pelanggan.
        // terminated_at milik pelanggan yang sudah kembali aktif diabaikan:
        // hari ini dia berlangganan, jadi tidak boleh hilang dari hitungan.
        // Tanpa activation_date = dianggap pelanggan lama (ikut Awal, tidak
        // pernah tercatat "Baru") — jumlahnya ditampilkan di catatan view.
        $monthStarts = array_map(fn ($m) => Carbon::createFromFormat('Y-m', $m)->startOfMonth()->toDateString(), $months);
        $undated = 0;
        foreach (Customer::query()->applyUserScope()
            ->whereIn('status', [WorkflowTransition::ACTIVE->value, WorkflowTransition::SUSPENDED->value, WorkflowTransition::TERMINATED->value])
            ->select(['pop_id', 'status', 'terminated_at'])
            ->selectSub(
                CustomerService::query()->select('activation_date')
                    ->whereColumn('customer_services.customer_id', 'customers.id')
                    ->orderBy('activation_date')->limit(1),
                'activation_date'
            )
            ->toBase()->get() as $row) {
            $activated = $row->activation_date ? Carbon::parse($row->activation_date)->toDateString() : null;
            $terminated = $row->status === WorkflowTransition::TERMINATED->value && $row->terminated_at
                ? Carbon::parse($row->terminated_at)->toDateString()
                : null;
            // Data kotor (aktivasi sesudah putus) dianggap aktivasi tak
            // diketahui, supaya identitas Awal + Baru − Putus tetap utuh.
            if ($activated !== null && $terminated !== null && $activated > $terminated) {
                $activated = null;
            }
            if ($activated === null) {
                $undated++;
            }

            foreach ($months as $i => $month) {
                $start = $monthStarts[$i];
                if (($activated === null || $activated < $start) && ($terminated === null || $terminated >= $start)) {
                    $add((int) $row->pop_id, $month, 'customers_start', 1);
                }
                if ($activated !== null && str_starts_with($activated, $month)) {
                    $add((int) $row->pop_id, $month, 'new', 1);
                }
                if ($terminated !== null && str_starts_with($terminated, $month)) {
                    $add((int) $row->pop_id, $month, 'terminated', 1);
                }
            }
        }

        $series = function (array $byMonth) use ($months): array {
            $out = array_fill_keys([
                'invoiced', 'collected', 'collection_rate',
                'customers_start', 'new', 'terminated', 'customers_end', 'growth_rate', 'churn_rate',
            ], []);
            foreach ($months as $month) {
                $invoiced = (float) ($byMonth[$month]['invoiced'] ?? 0);
                $collected = (float) ($byMonth[$month]['collected'] ?? 0);
                $out['invoiced'][] = $invoiced;
                $out['collected'][] = $collected;
                // Tagihan belum terbit ≠ penagihan 0% → null.
                $out['collection_rate'][] = $invoiced > 0 ? round($collected / $invoiced * 100, 1) : null;

                $start = (int) ($byMonth[$month]['customers_start'] ?? 0);
                $new = (int) ($byMonth[$month]['new'] ?? 0);
                $terminated = (int) ($byMonth[$month]['terminated'] ?? 0);
                $out['customers_start'][] = $start;
                $out['new'][] = $new;
                $out['terminated'][] = $terminated;
                $out['customers_end'][] = $start + $new - $terminated;
                // Penyebut = pelanggan awal bulan. Region yang baru buka
                // (awal 0) tidak punya persen — angka mentahnya tetap tampil.
                $out['growth_rate'][] = $start > 0 ? round(($new - $terminated) / $start * 100, 2) : null;
                $out['churn_rate'][] = $start > 0 ? round($terminated / $start * 100, 2) : null;
            }

            return $out;
        };

        $rows = [];
        foreach ($branches as $branch) {
            $id = $branch['id'];
            $rows[] = ['id' => $id, 'name' => $branch['name']] + $series($raw[$id] ?? []);
        }

        $networkByMonth = [];
        foreach ($raw as $byMonth) {
            foreach ($byMonth as $month => $values) {
                foreach ($values as $key => $value) {
                    $networkByMonth[$month][$key] = ($networkByMonth[$month][$key] ?? 0) + $value;
                }
            }
        }

        return [
            'months' => $months,
            'branches' => $rows,
            'network' => ['id' => null, 'name' => 'Seluruh Region'] + $series($networkByMonth),
            'undated_activation' => $undated,
        ];
    }

    /**
     * Angka mentah per pop_id — hanya angka yang bisa DIJUMLAH (count/sum),
     * rasio dihitung belakangan setelah digulung ke region. Rasio yang
     * dijumlah/dirata-rata langsung = salah (rata-rata dari rata-rata).
     *
     * `$withSnapshot` = false untuk periode pembanding: angka posisi saat ini
     * (aktif, suspended, piutang, antrean) tidak punya "nilai periode lalu".
     *
     * `$end` = batas arus (bisa dipotong sebelum akhir bulan, lihat build()).
     * `$periodFrom/$periodTo` = periode tagihan (billing_period) yang dinilai.
     *
     * @return array<int, array<string, float|int>>
     */
    private function rawMetrics(Carbon $start, Carbon $end, string $periodFrom, string $periodTo, bool $withSnapshot): array
    {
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
            $put(
                Customer::query()->applyUserScope()
                    ->selectRaw("pop_id,
                        sum(case when status = 'active' then 1 else 0 end) as active_count,
                        sum(case when status = 'suspended' then 1 else 0 end) as suspended_count")
                    ->groupBy('pop_id')->toBase()->get(),
                ['active_count' => 'active', 'suspended_count' => 'suspended']
            );

            $put(
                Invoice::query()->applyUserScope()->piutang()
                    ->selectRaw('pop_id, sum(remaining_amount) as total')
                    ->groupBy('pop_id')->toBase()->get(),
                ['total' => 'piutang']
            );

            // "Pernah pakai modulnya?" — sepanjang masa, bukan per periode.
            // Region yang memang belum memakai Ticketing/Task/riwayat status
            // (mis. data impor legacy) harus tampil "-" & tidak ikut skor.
            // Tanpa ini "0 tiket" & "0 antrean" terbaca prestasi → skor
            // menggelembung (terbukti di dev DB: skor 90 tanpa data apa pun).
            $put(
                CustomerStatusLog::query()
                    ->join('customers', 'customers.id', '=', 'customer_status_logs.customer_id')
                    ->whereIn('customer_status_logs.customer_id', Customer::query()->applyUserScope()->select('id'))
                    ->selectRaw('customers.pop_id as pop_id, count(*) as total')
                    ->groupBy('customers.pop_id')->toBase()->get(),
                ['total' => 'ever_logs']
            );

            if ($this->withTickets) {
                $put(
                    Ticket::query()->applyUserScope()
                        ->selectRaw('pop_id, count(*) as total')
                        ->groupBy('pop_id')->toBase()->get(),
                    ['total' => 'ever_tickets']
                );
            }

            if ($this->withDelivery) {
                $put(
                    Task::query()->applyUserScope()
                        ->whereIn('task_type', [TaskType::SURVEY->value, TaskType::PEMASANGAN->value])
                        ->selectRaw('pop_id, count(*) as total')
                        ->groupBy('pop_id')->toBase()->get(),
                    ['total' => 'ever_tasks']
                );
            }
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

        // Tertagih = pembayaran ATAS tagihan periode ini, yang masuk s/d batas
        // periode. Bukan "semua uang masuk periode ini" (rumus kartu Uang
        // Masuk) — itu ikut menghitung bayar tunggakan lama, sehingga region
        // yang tagihan bulan ini belum dibayar bisa tampil 100%. Bayar di muka
        // (sebelum $start) tetap dihitung: tagihannya memang sudah lunas.
        // whereIn subquery, bukan join: applyUserScope() memakai `pop_id`
        // tanpa prefix tabel → ambigu kalau invoices & payments di-join.
        $put(
            Payment::query()->applyUserScope()
                ->where('payment_status', PaymentStatus::VALID->value)
                ->where('payment_date', '<=', $end->toDateString())
                ->whereIn('invoice_id', Invoice::query()->applyUserScope()
                    ->whereBetween('billing_period', [$periodFrom, $periodTo])
                    ->select('id'))
                ->selectRaw('pop_id, sum(amount) as total')
                ->groupBy('pop_id')->toBase()->get(),
            ['total' => 'collected']
        );

        if ($this->withTickets) {
            // Breach = definisi Ticket::isSlaBreached() (resolved telat ATAU
            // masih jalan & lewat deadline), tapi atas tiket yang DIBUAT di
            // periode — supaya bisa dibandingkan antar periode. Tiket batal
            // (salah input/duplikat) bukan gangguan → dikeluarkan, pakai
            // definisi bucket yang sama dengan halaman Ticketing.
            $put(
                Ticket::query()->applyUserScope()
                    ->whereBetween('created_at', [$start, $end])
                    ->whereNotIn('id', Ticket::query()->inBucket(TicketBucket::DIBATALKAN)->select('id'))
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
     * pop_id → id region penilaian. POP naik ke induknya HANYA kalau
     * induknya juga dalam scope user — kalau tidak, POP itu berdiri
     * sendiri (user pop_tree yang cuma pegang satu distribusi tetap lihat
     * barisnya sendiri, tanpa membocorkan nama region induk).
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
            // pop_id di luar daftar Region user (mis. data lama tanpa Region) tidak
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
    /**
     * `$months` = bulan efektif (pecahan kalau periode masih berjalan).
     * Tagihan terbit utuh di awal bulan, jadi pembagi piutang memakai bulan
     * kalender (dibulatkan ke atas), bukan pecahan.
     */
    private function derive(array $raw, float $months): array
    {
        $active = (int) ($raw['active'] ?? 0);
        $suspended = (int) ($raw['suspended'] ?? 0);
        $invoiced = (float) ($raw['invoiced'] ?? 0);
        $tickets = (int) ($raw['tickets'] ?? 0);
        $psbDone = (int) ($raw['psb_done'] ?? 0);
        $usesTicketing = ($raw['ever_tickets'] ?? 0) > 0;
        $usesTasks = ($raw['ever_tasks'] ?? 0) > 0;
        $hasStatusLogs = ($raw['ever_logs'] ?? 0) > 0;

        return [
            // Tagihan belum terbit ≠ penagihan 0% → null, bukan 0.
            'collection_rate' => $invoiced > 0 ? round(($raw['collected'] ?? 0) / $invoiced * 100, 1) : null,
            'piutang_months' => $invoiced > 0 ? round(($raw['piutang'] ?? 0) / ($invoiced / ceil($months)), 2) : null,
            // Relatif ke pelanggan aktif: +1 di region 20 pelanggan ≠ +1 di
            // region 1.500. Tanpa riwayat status (impor legacy) "aktif baru"
            // selalu 0 → angka negatif palsu, jadi dikosongkan.
            'net_growth' => $hasStatusLogs && $active > 0
                ? round((($raw['new_active'] ?? 0) - ($raw['terminated'] ?? 0)) / $months / $active * 100, 2)
                : null,
            'churn_rate' => $active > 0 ? round(($raw['terminated'] ?? 0) / $months / $active * 100, 2) : null,
            'suspended_rate' => ($active + $suspended) > 0 ? round($suspended / ($active + $suspended) * 100, 1) : null,
            'tickets_per_100' => $usesTicketing && $active > 0 ? round($tickets / $months / $active * 100, 1) : null,
            'sla_rate' => $usesTicketing && $tickets > 0 ? round(($tickets - ($raw['tickets_breach'] ?? 0)) / $tickets * 100, 1) : null,
            'psb_lead_days' => $psbDone > 0 ? round($raw['psb_minutes'] / $psbDone / 1440, 1) : null,
            'overdue_queue' => $this->withDelivery && $usesTasks ? (float) ($raw['overdue_queue'] ?? 0) : null,
        ];
    }

    /**
     * @param  array<string, float|int>  $raw
     * @param  array<string, float|int>  $prevRaw
     * @param  array<string, array<string, mixed>>  $metrics
     * @return array<string, mixed>
     */
    private function buildRow(?int $id, string $name, array $raw, array $prevRaw, float $months, array $metrics): array
    {
        $values = $this->derive($raw, $months);
        // Snapshot (aktif/piutang/antrean/"pernah pakai modul") dipinjam dari
        // periode berjalan supaya rasio periode lalu punya penyebut —
        // perkiraan, cukup untuk arah perubahan, bukan untuk laporan resmi.
        $prevValues = $this->derive(
            $prevRaw + array_intersect_key($raw, array_flip([
                'active', 'suspended', 'piutang', 'overdue_queue', 'ever_tickets', 'ever_tasks', 'ever_logs',
            ])),
            $months
        );

        $cells = [];
        $scores = [];
        $weaknesses = [];
        foreach ($metrics as $key => $def) {
            $status = $this->isRunning && in_array($key, self::CLOSED_PERIOD_ONLY, true)
                ? null
                : $this->status($values[$key], $def);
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
            'piutang' => (float) ($raw['piutang'] ?? 0),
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
