<?php

namespace App\Services;

use App\Enums\PackageChangeRequestStatus;
use App\Enums\WorkflowTransition;
use App\Models\Customer;
use App\Models\CustomerAcquisition;
use App\Models\CustomerPackageChange;
use App\Models\CustomerStatusLog;
use App\Models\PackageChangeCategory;
use App\Models\PackageChangeRequest;
use App\Models\Pop;
use App\Models\RegistrationCancelCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan CS — versi sistem dari template `Report-CS 2026.xlsx` (sheet
 * "Report <Bulan> 2026" + "Report Semester 1"). Semua angka DITURUNKAN dari
 * data yang sudah tercatat; service ini tidak punya tabel sendiri.
 *
 * Peta sumber (kenapa sumber itu, bukan yang lain):
 * - PSB        → `customer_acquisitions` (pelanggan PERTAMA kali aktif per
 *                periode). Bukan `customer_status_logs to=active`: log itu
 *                ikut mencatat Langganan Lagi (terminated → active), yang di
 *                Excel masuk kolom REACTIVATION, bukan PSB.
 * - Omset      → jumlah `customer_services.monthly_price` pelanggan PSB
 *                (harga paket, bukan total tagihan ber-PPN) — dicocokkan ke
 *                Excel Oktober 2026: Σ paket × jumlah = Rp15.685.000 persis.
 * - Registrasi → `customers.registration_date`; Cancelled = status `rejected`
 *                (= Pelanggan Gagal yang registrasinya di periode itu).
 * - Pelanggan Gagal → pelanggan berstatus `rejected` yang `rejected_at`-nya
 *                (TANGGAL GAGAL) di periode itu — bukan tanggal registrasi
 *                (keputusan user 2026-11-30: daftar September, gagal Oktober
 *                = laporan Oktober). Tahap, alasan, penolak dari baris
 *                `customer_status_logs` TERAKHIR ber-`to_status=rejected`
 *                (ditulis CustomerWorkflowService::transition() di semua
 *                jalur tolak — sumber yang sama dengan AuditLog yang dibaca
 *                halaman List Pelanggan Gagal).
 * - Deactivation → `customers.terminated_at` + `termination_reason_id`.
 * - Dismantling  → `customer_devices.device_retrieved_at` pelanggan yang
 *                  putus di periode itu.
 * - Reactivation → `customer_status_logs` terminated → active/waiting_survey
 *                  (jalur resmi "Langganan Lagi", CustomerController::reactivate).
 * - Upgrade/Downgrade → `package_change_requests` berstatus DIEKSEKUSI
 *                (request NOC + ganti paket langsung, lihat
 *                PackageChangeRequestService::changeDirectly()) + kategori.
 *                Ditambah `customer_package_changes` lama yang belum punya
 *                baris request (riwayat sebelum buku besar ini ada).
 * - Kategori Cancel → `customers.cancel_category_id` (master
 *   RegistrationCancelCategory), dipilih penolak di form tolak; halaman ini
 *   hanya melengkapi baris lama yang belum dikategorikan. Kategori
 *   Upgrade/Downgrade → master PackageChangeCategory.
 *
 * Leads Client TIDAK ada di laporan ini (keputusan user 2026-11-30): leads =
 * data mentah calon pelanggan yang tidak dicatat sistem. Yang dilaporkan
 * hanya registrasi + Pelanggan Gagal (tahap, alasan, kategori).
 *
 * Semua query lewat `Customer::applyUserScope()` (Region scope) + filter Region
 * opsional. Hasil berupa array/Collection polos — tidak di-cache.
 */
class CsReportService
{
    /**
     * Tahap gagal = status pelanggan SEBELUM ditolak (`from_status` log
     * penolakan), dikelompokkan per titik tolak di workflow. Urutan = urutan
     * tampil (alur registrasi → aktif). Status yang tidak terdaftar jatuh ke
     * "Lainnya" — kalau muncul, tambahkan di sini.
     *
     * @var array<string, list<string>>
     */
    public const FAILED_STAGES = [
        'Verifikasi Registrasi' => ['registered'],
        'Survey' => ['waiting_survey', 'survey_in_progress', 'surveyed'],
        'ACC' => ['waiting_acc'],
        'Instalasi' => ['waiting_installation', 'installation_in_progress'],
        'Verifikasi Admin' => ['installed', 'verification_admin', 'revision_installation'],
    ];

    public const FAILED_STAGE_OTHER = 'Lainnya';

    /** Label sumber PSB tanpa Sales/Agent — di Excel kolom "CS". */
    public const SOURCE_CS = 'CS';

    private const MONTH_NAMES = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    /** @var array<int, string>|null */
    private ?array $popNames = null;

    /**
     * Region region yang boleh dipilih di filter (pola laporan bulanan admin).
     *
     * @return Collection<int, Pop>
     */
    public function branchesFor(User $user): Collection
    {
        return Pop::query()
            ->forUser($user)
            ->whereIn('type', ['pusat', 'cabang'])
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public static function monthName(int $month): string
    {
        return self::MONTH_NAMES[$month];
    }

    /**
     * Laporan satu bulan — urutan blok = urutan sheet "Report October 2026".
     *
     * @return array<string, mixed>
     */
    public function monthly(User $user, string $period, ?int $popId): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $psb = $this->psbRows($user, $popId, $period, $period);
        $registrations = $this->registrationRows($user, $popId, $start, $end);
        $failed = $this->failedRows($user, $popId, $start, $end);
        $terminations = $this->terminationRows($user, $popId, $start, $end);
        $reactivations = $this->reactivationRows($user, $popId, $start, $end);
        $changes = $this->packageChangeRows($user, $popId, $start, $end);

        $cancelled = $registrations->where('cancelled', true)->values();
        $completed = $registrations->where('cancelled', false)->values();

        $upgrades = $changes->where('direction', 'upgrade')->values();
        $downgrades = $changes->where('direction', 'downgrade')->values();

        return [
            'psb' => [
                'total' => $psb->count(),
                'omset' => (float) $psb->sum('monthly_price'),
                'by_source' => $this->sourceCounts($psb),
                'by_olt' => $this->countBy($psb, 'pop'),
                'by_package' => $this->packageCounts($psb),
                'rows' => $psb,
            ],
            'registration' => [
                'total' => $registrations->count(),
                'completed' => $completed->count(),
                // Cancelled = registrasi BULAN INI yang sekarang gagal (template Excel
                // "Registration"). Bisa beda dengan blok Pelanggan Gagal di bawah,
                // yang menghitung per TANGGAL GAGAL.
                'cancelled' => $cancelled->count(),
                'rows' => $registrations,
            ],
            'failed' => [
                'total' => $failed->count(),
                'by_stage' => $this->failedStageCounts($failed),
                'by_cancel_category' => $this->categoryCounts($failed, RegistrationCancelCategory::query()->ordered()->get(), 'Belum Dikategorikan'),
                'rows' => $failed,
            ],
            'deactivation' => [
                'total' => $terminations->count(),
                'revenue_loss' => (float) $terminations->sum('monthly_bill'),
                'by_olt' => $this->countBy($terminations, 'pop'),
                'by_reason' => $this->countBy($terminations, 'reason'),
                'rows' => $terminations,
            ],
            'dismantling' => [
                'retrieved' => $terminations->where('retrieval', 'retrieved')->count(),
                'not_retrieved' => $terminations->where('retrieval', 'not_retrieved')->count(),
                'waived' => $terminations->where('retrieval', 'waived')->count(),
            ],
            'reactivation' => [
                'total' => $reactivations->count(),
                'recovered_revenue' => (float) $reactivations->sum('monthly_bill'),
                'by_olt' => $this->countBy($reactivations, 'pop'),
                'rows' => $reactivations,
            ],
            'package_change' => [
                'upgrade' => $upgrades->count(),
                'downgrade' => $downgrades->count(),
                'upgrade_by_olt' => $this->countBy($upgrades, 'pop'),
                'downgrade_by_olt' => $this->countBy($downgrades, 'pop'),
                'adoption' => $this->countBy($changes->whereIn('direction', ['upgrade', 'downgrade']), 'new_package'),
                'by_category' => $this->categoryCounts($changes, PackageChangeCategory::query()->ordered()->get(), 'Tanpa Kategori'),
                'rows' => $changes,
            ],
        ];
    }

    /**
     * Laporan semester — sheet "Report Semester 1". Semester 1 = Jan–Jun,
     * semester 2 = Jul–Des.
     *
     * @return array<string, mixed>
     */
    public function semester(User $user, int $year, int $semester, ?int $popId): array
    {
        $firstMonth = $semester === 1 ? 1 : 7;
        $months = collect(range($firstMonth, $firstMonth + 5));
        $start = Carbon::create($year, $firstMonth, 1)->startOfMonth();
        $end = $start->copy()->addMonths(5)->endOfMonth();

        $periodOf = fn (int $m) => sprintf('%04d-%02d', $year, $m);

        $psb = $this->psbRows($user, $popId, $periodOf($months->first()), $periodOf($months->last()));
        $terminations = $this->terminationRows($user, $popId, $start, $end);
        $reactivations = $this->reactivationRows($user, $popId, $start, $end);

        $installPerMonth = $months->mapWithKeys(fn ($m) => [$m => $psb->where('period', $periodOf($m))->count()]);
        $omsetPerMonth = $months->mapWithKeys(fn ($m) => [$m => (float) $psb->where('period', $periodOf($m))->sum('monthly_price')]);
        $deactPerMonth = $months->mapWithKeys(fn ($m) => [$m => $terminations->where('month', $m)->count()]);

        $branches = $psb->pluck('pop')->merge($terminations->pluck('pop'))->unique()->sort()->values();
        $installBranchMonth = $branches->mapWithKeys(fn ($branch) => [
            $branch => $months->mapWithKeys(fn ($m) => [
                $m => $psb->where('pop', $branch)->where('period', $periodOf($m))->count(),
            ])->all(),
        ]);

        // Sheet "Monthly Customer Churn Comparison by Branch".
        $deactBranchMonth = $branches->mapWithKeys(fn ($branch) => [
            $branch => $months->mapWithKeys(fn ($m) => [
                $m => $terminations->where('pop', $branch)->where('month', $m)->count(),
            ])->all(),
        ]);

        $installByBranch = $this->countBy($psb, 'pop');
        $deactByBranch = $this->countBy($terminations, 'pop');

        // Tabel "Region | Installation | Deactivation | Growth" — rumus Excel
        // (install − putus) / putus; putus 0 → null (Excel IFERROR → 0).
        $branchNet = $branches->map(fn ($branch) => [
            'label' => $branch,
            'install' => (int) ($installByBranch[$branch] ?? 0),
            'deactivation' => (int) ($deactByBranch[$branch] ?? 0),
            'growth' => ($deactByBranch[$branch] ?? 0) > 0
                ? (float) (($installByBranch[$branch] ?? 0) - $deactByBranch[$branch]) / $deactByBranch[$branch]
                : null,
        ])->values();
        $bestMonth = $installPerMonth->sortDesc()->keys()->first();
        $firstInstall = $installPerMonth->first();
        $lastInstall = $installPerMonth->last();

        $report = [
            'months' => $months->mapWithKeys(fn ($m) => [$m => self::monthName($m)])->all(),
            'install' => [
                'total' => $psb->count(),
                'revenue' => (float) $psb->sum('monthly_price'),
                'average' => (int) round($psb->count() / 6),
                'best_month' => $psb->isEmpty() ? null : self::monthName($bestMonth),
                'top_branch' => $installByBranch->keys()->first(),
                // Rumus Excel "Growth Installation": (bulan terakhir − bulan pertama) / bulan pertama.
                'growth' => $firstInstall > 0 ? (float) ($lastInstall - $firstInstall) / $firstInstall : null,
                'per_month' => $installPerMonth->all(),
                'growth_per_month' => $this->monthOverMonth($installPerMonth),
                'by_branch' => $this->withContribution($installByBranch),
                'branch_month' => $installBranchMonth->all(),
                'by_package' => $this->packageCounts($psb),
                'omset_per_month' => $omsetPerMonth->all(),
                'omset_growth_per_month' => $this->monthOverMonth($omsetPerMonth),
            ],
            'deactivation' => [
                'total' => $terminations->count(),
                'revenue_loss' => (float) $terminations->sum('monthly_bill'),
                'average' => (int) round($terminations->count() / 6),
                'top_branch' => $deactByBranch->keys()->first(),
                'reactivation' => $reactivations->count(),
                'dismantle' => $terminations->where('retrieval', 'retrieved')->count(),
                'per_month' => $deactPerMonth->all(),
                'growth_per_month' => $this->monthOverMonth($deactPerMonth),
                'by_reason' => $this->countBy($terminations, 'reason'),
                'by_branch' => $this->withContribution($deactByBranch),
                'reactivation_by_branch' => $this->countBy($reactivations, 'pop'),
                'branch_month' => $deactBranchMonth->all(),
                'branch_net' => $branchNet,
                'equipment' => [
                    'retrieved' => $terminations->where('retrieval', 'retrieved')->count(),
                    'not_retrieved' => $terminations->where('retrieval', 'not_retrieved')->count(),
                    'waived' => $terminations->where('retrieval', 'waived')->count(),
                ],
            ],
        ];

        $report['analysis'] = $this->semesterAnalysis($report);

        return $report;
    }

    /**
     * Paragraf "ANALISIS" sheet semester — di Excel ditulis manual, di sini
     * dirangkai otomatis dari angka yang sama (pola kalimat mengikuti contoh
     * Semester 1). Kunci bernilai null = datanya kosong, view tidak menampilkan.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, string|null>
     */
    private function semesterAnalysis(array $report): array
    {
        $months = $report['months'];
        $ins = $report['install'];
        $dea = $report['deactivation'];
        $rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.');
        $pct = fn ($v) => number_format($v * 100, 2, ',', '.').'%';

        $peak = function (array $perMonth) use ($months): ?array {
            if (array_sum($perMonth) <= 0) {
                return null;
            }
            arsort($perMonth);
            $high = array_key_first($perMonth);
            $low = array_key_last($perMonth);

            return [$months[$high], $perMonth[$high], $months[$low], $perMonth[$low]];
        };

        $growthSentence = function (array $growth, string $subject) use ($pct): ?string {
            $valid = array_filter($growth, fn ($g) => $g !== null);
            if ($valid === []) {
                return null;
            }
            arsort($valid);
            $bestPair = array_key_first($valid);
            [$month, $previous] = explode(' - ', $bestPair);
            $declines = collect($valid)->filter(fn ($g) => $g < 0)->keys()->map(fn ($pair) => explode(' - ', $pair)[0]);

            $text = "Pertumbuhan {$subject} tertinggi terjadi pada {$month} sebesar ".$pct($valid[$bestPair])." dibandingkan {$previous}.";
            if ($declines->isNotEmpty()) {
                $text .= ' Penurunan terjadi pada bulan '.$declines->join(', ', ' dan ').'.';
            }

            return $text;
        };

        $branchSentence = function ($byBranch, string $subject, string $closing) use ($pct): ?string {
            $rows = collect($byBranch);
            if ($rows->isEmpty()) {
                return null;
            }
            $top = $rows->first();
            $low = $rows->last();
            $text = "Region {$top['label']} memiliki kontribusi {$subject} terbesar, yaitu {$top['total']} client atau ".$pct($top['share']).' dari total.';
            if ($rows->count() > 1) {
                $text .= " Region {$low['label']} memiliki kontribusi terendah, yaitu {$low['total']} client (".$pct($low['share']).')'.$closing;
            }

            return $text;
        };

        $installPeak = $peak($ins['per_month']);
        $omsetPeak = $peak($ins['omset_per_month']);
        $deactPeak = $peak($dea['per_month']);
        $topPackages = collect($ins['by_package'])->sortByDesc('total')->take(3)->values();
        $topReason = $dea['by_reason']->keys()->first();

        return [
            'installations' => $installPeak === null ? null
                : "Total {$ins['total']} pemasangan selama semester ini, rata-rata {$ins['average']} per bulan. "
                    ."Pencapaian tertinggi terdapat pada {$installPeak[0]} dengan {$installPeak[1]} pemasangan, "
                    ."terendah pada {$installPeak[2]} dengan {$installPeak[3]} pemasangan.",
            'installation_growth' => $growthSentence($ins['growth_per_month'], 'pemasangan'),
            'branch' => $branchSentence($ins['by_branch'], 'pemasangan', ' sehingga dapat menjadi salah satu fokus evaluasi dan pengembangan pemasaran.'),
            'package' => $topPackages->isEmpty() ? null
                : "Paket {$topPackages[0]['label']} mendominasi dengan {$topPackages[0]['total']} client"
                    .($topPackages->count() > 1 ? ", diikuti paket {$topPackages[1]['label']} sebanyak {$topPackages[1]['total']} client" : '')
                    .($topPackages->count() > 2 ? " dan {$topPackages[2]['label']} sebanyak {$topPackages[2]['total']} client" : '')
                    .'. Kelompok paket tersebut dapat menjadi prioritas evaluasi retensi client.',
            'omset' => $omsetPeak === null ? null
                : 'Total omzet semester ini '.$rp($ins['revenue']).". Nilai tertinggi pada {$omsetPeak[0]} sebesar ".$rp($omsetPeak[1])
                    .", terendah pada {$omsetPeak[2]} sebesar ".$rp($omsetPeak[3]).'.',
            'omset_growth' => $growthSentence($ins['omset_growth_per_month'], 'omzet'),
            'deactivation' => $deactPeak === null ? null
                : "Total {$dea['total']} client putus langganan selama semester ini (rata-rata {$dea['average']} per bulan). "
                    ."{$deactPeak[0]} merupakan bulan dengan jumlah client putus terbanyak, yaitu {$deactPeak[1]} client.",
            'deactivation_growth' => $growthSentence($dea['growth_per_month'], 'putus langganan'),
            'reason' => $topReason === null ? null
                : "Kategori alasan putus langganan terbanyak adalah {$topReason} dengan total {$dea['by_reason']->first()} client "
                    .'('.$pct($dea['by_reason']->first() / max(1, $dea['total'])).' dari total putus langganan).',
            'deactivation_branch' => $branchSentence($dea['by_branch'], 'pelanggan putus', ' — region dengan putus langganan paling sedikit.'),
        ];
    }

    // ── Pengambil baris ──────────────────────────────────────────────────

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function psbRows(User $user, ?int $popId, string $fromPeriod, string $toPeriod): Collection
    {
        return CustomerAcquisition::query()
            ->whereBetween('periode', [$fromPeriod, $toPeriod])
            // Pelanggan legacy (impor, tanpa baris akuisisi) yang "Langganan
            // Lagi" dapat baris akuisisi BARU dari CustomerObserver saat
            // menyentuh ACTIVE — itu reactivation, bukan PSB. Tanpa filter ini
            // satu pelanggan terhitung dua kali (PSB + Reactivation).
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('customer_status_logs')
                ->whereColumn('customer_status_logs.customer_id', 'customer_acquisitions.customer_id')
                ->where('customer_status_logs.from_status', WorkflowTransition::TERMINATED->value)
                ->whereColumn('customer_status_logs.created_at', '<=', 'customer_acquisitions.verified_at'))
            ->whereHas('customer', fn (Builder $q) => $this->scope($q, $user, $popId))
            ->with(['customer:id,cid,full_name,pop_id,sales_user_id,referral_agent_user_id', 'customer.customerService', 'customer.salesUser:id,name', 'customer.referralAgent:id,name'])
            ->orderBy('verified_at')
            ->get()
            ->map(fn (CustomerAcquisition $acq) => [
                'customer_id' => $acq->customer_id,
                'cid' => $acq->customer->cid,
                'name' => $acq->customer->full_name,
                'pop' => $this->popName($acq->customer->pop_id),
                'period' => $acq->periode,
                'date' => $acq->verified_at,
                'source' => $acq->customer->salesUser?->name ?? $acq->customer->referralAgent?->name ?? self::SOURCE_CS,
                'package' => $acq->customer->customerService?->package_name_snapshot,
                'monthly_price' => (float) ($acq->customer->customerService?->monthly_price ?? 0),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function registrationRows(User $user, ?int $popId, Carbon $start, Carbon $end): Collection
    {
        return $this->customerQuery($user, $popId)
            ->whereBetween('registration_date', [$start, $end])
            ->with(['subscriptionStatus:code,name'])
            ->orderBy('registration_date')
            ->get(['id', 'cid', 'full_name', 'pop_id', 'status', 'registration_date'])
            ->map(fn (Customer $c) => [
                'customer_id' => $c->id,
                'cid' => $c->cid,
                'name' => $c->full_name,
                'pop' => $this->popName($c->pop_id),
                'date' => $c->registration_date,
                'status' => $c->subscriptionStatus?->name ?? $c->status,
                'cancelled' => $c->status === WorkflowTransition::REJECTED->value,
            ]);
    }

    /**
     * Pelanggan Gagal per TANGGAL GAGAL (`customers.rejected_at`, diisi
     * CustomerWorkflowService::transition() tiap kali ke `rejected`) — status
     * harus masih `rejected`: yang sudah dipulihkan bukan pelanggan gagal lagi.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function failedRows(User $user, ?int $popId, Carbon $start, Carbon $end): Collection
    {
        $customers = $this->customerQuery($user, $popId)
            ->where('status', WorkflowTransition::REJECTED->value)
            ->whereBetween('rejected_at', [$start, $end])
            ->with(['cancelCategory:id,name'])
            ->orderBy('rejected_at')
            ->get(['id', 'cid', 'full_name', 'pop_id', 'registration_date', 'rejected_at', 'cancel_category_id']);

        $rejections = $this->latestRejections($customers->pluck('id'));

        return $customers->map(function (Customer $c) use ($rejections) {
            $rejection = $rejections[$c->id] ?? null;

            return [
                'customer_id' => $c->id,
                'cid' => $c->cid,
                'name' => $c->full_name,
                'pop' => $this->popName($c->pop_id),
                'registered_at' => $c->registration_date,
                'failed_at' => $c->rejected_at,
                // Tanpa log penolakan (data lama/impor) → tahap tidak diketahui.
                'failed_stage' => $rejection ? self::failedStage($rejection->from_status) : self::FAILED_STAGE_OTHER,
                'failed_reason' => $rejection?->note ? preg_replace('/^Ditolak:\s*/', '', $rejection->note) : null,
                'failed_by' => $rejection?->user?->name,
                'category_value' => $c->cancel_category_id,
                'category' => $c->cancelCategory?->name,
            ];
        });
    }

    /** Kelompok tahap gagal dari status sebelum ditolak — lihat FAILED_STAGES. */
    public static function failedStage(?string $fromStatus): string
    {
        foreach (self::FAILED_STAGES as $stage => $statuses) {
            if (in_array($fromStatus, $statuses, true)) {
                return $stage;
            }
        }

        return self::FAILED_STAGE_OTHER;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function terminationRows(User $user, ?int $popId, Carbon $start, Carbon $end): Collection
    {
        return $this->customerQuery($user, $popId)
            ->whereBetween('terminated_at', [$start, $end])
            ->with(['terminationReason:id,name', 'customerService', 'customerDevice:id,customer_id,device_retrieved_at,retrieval_waived_at'])
            ->orderBy('terminated_at')
            ->get(['id', 'cid', 'full_name', 'pop_id', 'terminated_at', 'termination_reason_id', 'termination_note'])
            ->map(fn (Customer $c) => [
                'customer_id' => $c->id,
                'cid' => $c->cid,
                'name' => $c->full_name,
                'pop' => $this->popName($c->pop_id),
                'date' => $c->terminated_at,
                'month' => (int) $c->terminated_at->format('n'),
                'reason' => $c->terminationReason?->name ?? 'Tanpa Alasan',
                'note' => $c->termination_note,
                'monthly_bill' => (float) ($c->customerService?->total_monthly_bill ?? 0),
                'retrieval' => match (true) {
                    $c->customerDevice?->device_retrieved_at !== null => 'retrieved',
                    $c->customerDevice?->retrieval_waived_at !== null => 'waived',
                    default => 'not_retrieved',
                },
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function reactivationRows(User $user, ?int $popId, Carbon $start, Carbon $end): Collection
    {
        return CustomerStatusLog::query()
            ->where('from_status', WorkflowTransition::TERMINATED->value)
            ->whereIn('to_status', [WorkflowTransition::ACTIVE->value, WorkflowTransition::WAITING_SURVEY->value])
            ->whereBetween('created_at', [$start, $end])
            ->whereHas('customer', fn (Builder $q) => $this->scope($q, $user, $popId))
            ->with(['customer:id,cid,full_name,pop_id', 'customer.customerService'])
            ->orderBy('created_at')
            ->get()
            ->map(fn (CustomerStatusLog $log) => [
                'customer_id' => $log->customer_id,
                'cid' => $log->customer->cid,
                'name' => $log->customer->full_name,
                'pop' => $this->popName($log->customer->pop_id),
                'date' => $log->created_at,
                'monthly_bill' => (float) ($log->customer->customerService?->total_monthly_bill ?? 0),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function packageChangeRows(User $user, ?int $popId, Carbon $start, Carbon $end): Collection
    {
        $direction = fn (float $old, float $new) => match ($new <=> $old) {
            1 => 'upgrade',
            -1 => 'downgrade',
            default => 'lateral',
        };

        // Buku besar utama: request DIEKSEKUSI (antrean NOC + ganti paket
        // langsung). Tanggal = saat dieksekusi, karena itu saat paket berubah.
        $requests = PackageChangeRequest::query()
            ->where('status', PackageChangeRequestStatus::DIEKSEKUSI->value)
            ->whereBetween('handled_at', [$start, $end])
            ->whereHas('customer', fn (Builder $q) => $this->scope($q, $user, $popId))
            ->with(['customer:id,cid,full_name,pop_id', 'fromPackage:id,name', 'toPackage:id,name', 'category:id,name'])
            ->orderBy('handled_at')
            ->get()
            ->map(fn (PackageChangeRequest $r) => [
                'customer_id' => $r->customer_id,
                'cid' => $r->customer->cid,
                'name' => $r->customer->full_name,
                'pop' => $this->popName($r->customer->pop_id),
                'date' => $r->handled_at,
                'old_package' => $r->fromPackage?->name,
                'new_package' => $r->toPackage?->name ?? '-',
                'old_price' => (float) $r->from_monthly_price,
                'new_price' => (float) $r->to_monthly_price,
                'direction' => $direction((float) $r->from_monthly_price, (float) $r->to_monthly_price),
                'category' => $r->category?->name,
            ]);

        // Riwayat sebelum buku besar ada: jejak prorata `customer_package_changes`
        // yang belum ditautkan ke request mana pun (kalau sudah tertaut,
        // barisnya sudah terhitung di atas — jangan dobel).
        $legacy = CustomerPackageChange::query()
            ->whereBetween('effective_date', [$start->toDateString(), $end->toDateString()])
            // Baris tagihan bulan depan (ADHOC-346) bagian dari ganti paket
            // yang sama — jangan muncul sebagai ganti paket tambahan.
            ->where('is_advance_period', false)
            ->whereNotIn('id', PackageChangeRequest::query()->whereNotNull('customer_package_change_id')->select('customer_package_change_id'))
            ->whereHas('customer', fn (Builder $q) => $this->scope($q, $user, $popId))
            ->with(['customer:id,cid,full_name,pop_id', 'oldInternetPackage:id,name', 'newInternetPackage:id,name'])
            ->orderBy('effective_date')
            ->get()
            ->map(fn (CustomerPackageChange $change) => [
                'customer_id' => $change->customer_id,
                'cid' => $change->customer->cid,
                'name' => $change->customer->full_name,
                'pop' => $this->popName($change->customer->pop_id),
                'date' => $change->effective_date,
                'old_package' => $change->oldInternetPackage?->name,
                'new_package' => $change->newInternetPackage?->name ?? '-',
                'old_price' => (float) $change->old_monthly_price,
                'new_price' => (float) $change->new_monthly_price,
                'direction' => $direction((float) $change->old_monthly_price, (float) $change->new_monthly_price),
                'category' => null,
            ]);

        return $requests->concat($legacy)->sortBy('date')->values();
    }

    // ── Helper ───────────────────────────────────────────────────────────

    private function customerQuery(User $user, ?int $popId): Builder
    {
        return $this->scope(Customer::query(), $user, $popId);
    }

    private function scope(Builder $query, User $user, ?int $popId): Builder
    {
        return $query->applyUserScope($user)
            ->when($popId, fn (Builder $q) => $q->where('pop_id', $popId));
    }

    private function popName(?int $popId): string
    {
        $this->popNames ??= Pop::query()->pluck('name', 'id')->all();

        return $this->popNames[$popId] ?? 'Tanpa Region';
    }

    /**
     * Log penolakan TERAKHIR per pelanggan (pelanggan bisa ditolak, dipulihkan,
     * lalu ditolak lagi — yang dilaporkan penolakan yang berlaku sekarang).
     *
     * @param  Collection<int, int>  $customerIds
     * @return array<int, CustomerStatusLog>
     */
    private function latestRejections(Collection $customerIds): array
    {
        if ($customerIds->isEmpty()) {
            return [];
        }

        return CustomerStatusLog::query()
            ->whereIn('customer_id', $customerIds)
            ->where('to_status', WorkflowTransition::REJECTED->value)
            ->with('user:id,name')
            ->orderBy('id')
            ->get()
            ->keyBy('customer_id')
            ->all();
    }

    /**
     * Pelanggan Gagal per tahap, urutan alur workflow (tahap 0 tetap tampil;
     * "Lainnya" hanya kalau ada).
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<string, int>
     */
    private function failedStageCounts(Collection $rows): Collection
    {
        $counts = collect(array_keys(self::FAILED_STAGES))->mapWithKeys(fn ($stage) => [$stage => 0]);

        foreach ($rows as $row) {
            $stage = $row['failed_stage'] ?? self::FAILED_STAGE_OTHER;
            $counts[$stage] = ($counts[$stage] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<string, int> label => jumlah, terbanyak dulu
     */
    private function countBy(Collection $rows, string $key): Collection
    {
        return $rows->countBy($key)->sortDesc();
    }

    /**
     * Hitungan per kategori master, urutan `sort_order` (kategori AKTIF
     * tampil walau 0, seperti template Excel), plus baris $uncategorizedLabel
     * kalau ada data tanpa kategori. Kategori NONAKTIF cuma muncul kalau
     * masih dipakai di periode itu — riwayat lama tetap terhitung.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  \Illuminate\Database\Eloquent\Collection<int, RegistrationCancelCategory|PackageChangeCategory>  $categories
     * @return Collection<string, int>
     */
    private function categoryCounts(Collection $rows, \Illuminate\Database\Eloquent\Collection $categories, string $uncategorizedLabel): Collection
    {
        $counts = $categories->where('is_active', true)->mapWithKeys(fn ($category) => [$category->name => 0])->toBase();
        $order = $categories->pluck('name')->flip();

        foreach ($rows as $row) {
            $label = $row['category'] ?? $uncategorizedLabel;
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }

        // Kategori nonaktif yang masih terpakai tetap di posisi urutan master.
        return $counts->sortBy(fn ($count, $label) => $order[$label] ?? PHP_INT_MAX);
    }

    /**
     * Sumber PSB: kolom "CS" selalu pertama, lalu Sales/Agent terbanyak.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<string, int>
     */
    private function sourceCounts(Collection $rows): Collection
    {
        $counts = $this->countBy($rows, 'source');
        $cs = $counts->pull(self::SOURCE_CS, 0);

        return collect([self::SOURCE_CS => $cs])->merge($counts);
    }

    /**
     * Tabel "PAKET" Excel: dikelompokkan per harga paket, urut termurah;
     * harga 0 = "Gratis".
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array{label: string, total: int}>
     */
    private function packageCounts(Collection $rows): Collection
    {
        return $rows->groupBy(fn ($row) => (string) (int) $row['monthly_price'])
            ->sortKeys(SORT_NUMERIC)
            ->map(fn ($group, $price) => [
                'label' => (int) $price === 0 ? 'Gratis' : 'Rp'.number_format((int) $price, 0, ',', '.'),
                'total' => $group->count(),
            ])
            ->values();
    }

    /**
     * @param  Collection<string, int>  $counts
     * @return Collection<int, array{label: string, total: int, share: float}>
     */
    private function withContribution(Collection $counts): Collection
    {
        $sum = max(1, $counts->sum());

        return $counts->map(fn ($total, $label) => [
            'label' => (string) $label,
            'total' => $total,
            'share' => $total / $sum,
        ])->values();
    }

    /**
     * Pertumbuhan bulan ke bulan, format tabel "Monthly Growth Analysis":
     * "Februari - Januari" => 0.2342. Bulan dasar 0 → null (tidak terdefinisi).
     *
     * @param  Collection<int, int|float>  $perMonth
     * @return array<string, float|null>
     */
    private function monthOverMonth(Collection $perMonth): array
    {
        $result = [];
        $previous = null;

        foreach ($perMonth as $month => $value) {
            if ($previous !== null) {
                [$prevMonth, $prevValue] = $previous;
                $result[self::monthName($month).' - '.self::monthName($prevMonth)] = $prevValue > 0
                    ? (float) ($value - $prevValue) / $prevValue
                    : null;
            }
            $previous = [$month, $value];
        }

        return $result;
    }
}
