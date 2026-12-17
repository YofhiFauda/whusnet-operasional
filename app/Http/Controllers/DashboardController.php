<?php

namespace App\Http\Controllers;

use App\Enums\CashDepositStatus;
use App\Enums\DepositStatus;
use App\Enums\PaymentStatus;
use App\Enums\SerialStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\TicketBucket;
use App\Enums\TransferStatus;
use App\Models\CashDeposit;
use App\Models\CollectorDeposit;
use App\Models\Customer;
use App\Models\CustomerStatusLog;
use App\Models\InventoryBalance;
use App\Models\InventorySerial;
use App\Models\InventoryTransfer;
use App\Models\Invoice;
use App\Models\PackageCategory;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\Ticket;
use App\Services\DailySummaryService;
use App\Services\DashboardBranchInsightService;
use App\Services\DashboardModuleStatsService;
use App\Services\EffectiveAccessService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    /**
     * Display the operational dashboard.
     */
    public function index(Request $request, EffectiveAccessService $access)
    {
        if (auth()->user()->hasRole('fop')) {
            return redirect()->route('fop.dashboard');
        }

        if (! auth()->user()->hasPermission('dashboard.view')) {
            if (auth()->user()->hasPermission('task.view.own')) {
                return redirect()->route('tasks.own');
            }
            // Admin Gudang Pusat (`admin_gudang`) sengaja tanpa dashboard.view/
            // customers.view — kerjanya cuma di modul gudang. Tanpa fallback
            // ini login sukses tapi langsung abort 403 di bawah (gejala sama
            // seperti kolektor dulu). Ditaruh SETELAH task.view.own: teknisi
            // yang merangkap PIC gudang tetap mendarat di Task-nya, karena
            // pekerjaan hariannya di lapangan, bukan di gudang.
            if (auth()->user()->hasPermission('warehouse.view')) {
                return redirect()->route('warehouse.index');
            }
            if (auth()->user()->hasPermission('customers.view')) {
                return redirect()->route('customers.index');
            }
            // Kolektor bisa punya HANYA kolektor.view (worklist read-only,
            // §B-8 no. 5 — sengaja tanpa dashboard.view/customers.view sama
            // sekali). Tanpa fallback ini, login sukses tapi redirect default
            // ke '/' (dashboard) langsung abort 403 — kelihatan kayak "gagal
            // login" padahal auth-nya sah, cuma landing page-nya salah.
            if (auth()->user()->hasPermission('kolektor.view')) {
                return redirect()->route('collector-worklist.index');
            }
            abort(403, 'Unauthorized action.');
        }

        $popId = $request->query('pop_id', '');
        $periodFrom = $this->normalizePeriod($request->query('period_from')) ?? now()->format('Y-m');
        $periodTo = $this->normalizePeriod($request->query('period_to')) ?? $periodFrom;

        if ($periodFrom > $periodTo) {
            [$periodFrom, $periodTo] = [$periodTo, $periodFrom];
        }

        $periodStartDate = Carbon::createFromFormat('Y-m', $periodFrom)->startOfMonth();
        $periodEndDate = Carbon::createFromFormat('Y-m', $periodTo)->endOfMonth();

        $customerQuery = $this->scopedCustomerQuery($popId);
        $invoiceQuery = $this->scopedInvoiceQuery($popId);
        $paymentQuery = $this->scopedPaymentQuery($popId);

        $periodInvoiceQuery = (clone $invoiceQuery)
            ->whereBetween('billing_period', [$periodFrom, $periodTo]);

        $periodPaymentQuery = (clone $paymentQuery)
            ->whereBetween('payment_date', [$periodStartDate->toDateString(), $periodEndDate->toDateString()]);

        // Cache 60 detik per user+filter — HANYA angka stat cards (nilai
        // skalar, aman diserialize cache store apa pun). Koleksi model
        // (customersByPop/dueInvoices/incompleteCustomers/pops) SENGAJA tidak
        // ikut di-cache: round-trip Eloquent Collection lewat cache store
        // (file/redis) di environment ini korup jadi __PHP_Incomplete_Class
        // (kena reproduksi juga di luar app, langsung lewat Cache::put pada
        // collect([1,2,3]) polos — bukan spesifik ke query dashboard ini).
        // Jangan cache object/Collection sampai bug itu ditelusuri terpisah.
        $cacheKey = sprintf(
            'dashboard:main:stats:%d:%s:%s:%s',
            auth()->id(),
            $popId === null ? '' : $popId,
            $periodFrom,
            $periodTo
        );

        // cash_deposit.view = pandangan PEMERIKSA lintas-admin (lihat gerbang
        // yang sama di routes/web.php pada grup Setoran Kas Admin). Blok Posisi
        // Kas & Arus Kas cuma bermakna buat role yang memang berwenang melihat
        // kas lintas admin (Owner/Atasan) — bukan sekadar dashboard.view.
        $canViewCash = auth()->user()->hasPermission('cash_deposit.view');

        // tickets.history.view = superset lintas-bucket ("isinya lintas-bucket
        // dan bisa diekspor", lihat komentar route-nya) — dipakai sebagai
        // gerbang blok Ticketing & SLA di dashboard biar konsisten sama
        // filosofi "satu ringkasan, bukan worksheet operasional ke-4".
        $canViewTickets = auth()->user()->hasPermission('tickets.history.view');

        // warehouse.view = gerbang halaman Dashboard Gudang & Management Stock
        // (routes/web.php grup Gudang/Inventory) — sama gerbangnya dipakai di
        // sini biar konsisten, jangan bikin permission baru khusus ringkasan.
        $canViewWarehouse = auth()->user()->hasPermission('warehouse.view');
        $warehousePopIds = $canViewWarehouse ? $this->warehousePopIds($access, $popId) : collect();

        // task.view.all = audiens dashboard operasional `/fop` (lihat komentar
        // di config/rbac.php) — dipakai sebagai gerbang blok Efisiensi Delivery
        // Lapangan biar konsisten sama siapa yang boleh lihat data Task FOP.
        $canViewFopDelivery = auth()->user()->hasPermission('task.view.all');

        // Dashboard Owner Fase 2 (ADHOC-313) — gerbang tiap kartu modul =
        // permission HALAMAN modulnya sendiri (yang juga dipakai middleware
        // route drilldown-nya). Sengaja tanpa permission baru: yang boleh
        // lihat ringkasan = yang boleh buka halamannya. Diteruskan ke view
        // juga supaya link drilldown gak pernah muncul ke user yang bakal 403.
        $moduleAccess = $this->moduleAccess($canViewWarehouse, $canViewFopDelivery);

        $stats = Cache::remember(
            $cacheKey,
            60,
            function () use (
                $customerQuery,
                $periodInvoiceQuery,
                $periodPaymentQuery,
                $invoiceQuery,
                $periodStartDate,
                $periodEndDate,
                $periodTo,
                $popId,
                $canViewCash,
                $canViewTickets,
                $canViewWarehouse,
                $warehousePopIds,
                $canViewFopDelivery,
                $moduleAccess,
                $periodFrom
            ) {
                $totalInvoiceAmount = (float) (clone $periodInvoiceQuery)->sum('total_amount');
                $totalPaymentAmount = (float) (clone $periodPaymentQuery)
                    ->where('payment_status', PaymentStatus::VALID->value)
                    ->sum('amount');

                $baseStats = [
                    'total_customers' => (clone $customerQuery)->count(),
                    'active_customers' => (clone $customerQuery)->where('status', 'active')->count(),
                    'incomplete_customers' => (clone $customerQuery)
                        ->whereIn('data_completeness_status', ['draft', 'perlu_dilengkapi'])
                        ->count(),
                    'ready_billing_customers' => (clone $customerQuery)
                        ->where('data_completeness_status', 'siap_billing')
                        ->count(),
                    'total_invoices_amount' => $totalInvoiceAmount,
                    'total_payments_amount' => $totalPaymentAmount,
                    // "Tunggakan" = piutang = sisa tagihan periode SEBELUM bulan
                    // berjalan (Invoice::scopePiutang). Sengaja TIDAK ikut filter
                    // periode dashboard: piutang adalah saldo posisi saat ini,
                    // bukan arus periode. Tagihan bulan ini yang belum dibayar
                    // belum tunggakan.
                    'total_unpaid_amount' => (float) (clone $invoiceQuery)
                        ->piutang()
                        ->sum('remaining_amount'),
                    // Piutang = tagihan periode lalu yang belum lunas, BUKAN
                    // `due_date <= hari ini` (tanggal 10 cuma label UI; batas riil
                    // akhir bulan). Lihat Invoice::scopePiutang().
                    'due_invoices_count' => (clone $invoiceQuery)->piutang()->count(),

                    // Collection Rate = efektivitas penagihan periode berjalan
                    // (docs/plan/analisa-dashboard-owner-statistik.md Pilar 1).
                    // Guard pembagi nol: belum ada tagihan terbit periode ini ≠
                    // penagihan 0%, jadi ditampilkan null (view merender "-").
                    'collection_rate' => $totalInvoiceAmount > 0
                        ? round(($totalPaymentAmount / $totalInvoiceAmount) * 100, 1)
                        : null,

                    ...$this->omsetStats($popId),
                    ...$this->growthStats($popId, $periodStartDate, $periodEndDate),
                    ...($canViewCash ? $this->cashPositionStats($popId) : []),
                    ...$this->funnelAndRetentionStats($popId, $periodStartDate, $periodEndDate),
                    ...($canViewTickets ? $this->ticketingStats($popId) : []),
                    ...($canViewWarehouse ? [
                        'low_stock_count' => $warehousePopIds->isNotEmpty()
                            ? InventoryBalance::query()->whereIn('pop_id', $warehousePopIds)->lowStock()->count()
                            : 0,
                        'warehouse_asset_overview' => $this->warehouseAssetOverview($warehousePopIds),
                    ] : []),
                    ...($canViewFopDelivery ? $this->fopDeliveryStats($popId, $periodStartDate, $periodEndDate) : []),

                    'financial_trend' => $this->monthlyFinancialTrend($popId, $periodTo),
                    'payment_channels' => $this->paymentChannels($popId, $periodStartDate, $periodEndDate),
                    'aging_receivables' => $this->agingReceivables($popId),
                    'customer_completeness' => $this->customerCompletenessDistribution($popId),
                    'customer_growth_trend' => $this->monthlyCustomerGrowthTrend($popId, $periodTo),
                    'top_growth_branches' => $this->topGrowthBranches($popId, $periodStartDate, $periodEndDate),
                ];

                $baseStats['modules'] = $this->moduleStats(
                    $moduleAccess,
                    $popId,
                    $periodStartDate,
                    $periodEndDate,
                    $periodFrom,
                    $periodTo,
                    $warehousePopIds,
                    $baseStats
                );

                // Rapor & insight region SENGAJA mengabaikan filter Region:
                // gunanya membandingkan region satu sama lain, jadi selalu
                // seluruh region dalam scope user (region terpilih di-highlight
                // di view). Hasilnya array skalar → aman ikut cache ini.
                $baseStats['branch_insight'] = app(DashboardBranchInsightService::class)->build(
                    Pop::forUser()->get(['id', 'name', 'type', 'parent_id']),
                    $periodFrom,
                    $periodTo,
                    $canViewTickets,
                    $canViewFopDelivery
                );

                $baseStats['operational_pulse'] = $this->operationalPulse(
                    $baseStats,
                    $canViewCash,
                    $canViewTickets,
                    $canViewFopDelivery,
                    $canViewWarehouse
                );

                return $baseStats;
            }
        );

        $customersByPop = (clone $customerQuery)
            ->with('pop')
            ->selectRaw('pop_id, count(*) as total')
            ->groupBy('pop_id')
            ->orderByDesc('total')
            ->get();

        $customersByPopChartData = [
            'labels' => $customersByPop->map(fn ($r) => $r->pop?->name ?? 'Tanpa Region')->values()->toArray(),
            'data' => $customersByPop->map(fn ($r) => (int) $r->total)->values()->toArray(),
        ];

        $dueInvoices = (clone $invoiceQuery)
            ->with(['customer', 'pop'])
            ->piutang()
            ->orderBy('billing_period')
            ->orderBy('due_date')
            ->limit(10)
            ->get();

        $incompleteCustomers = (clone $customerQuery)
            ->with('pop')
            ->whereIn('data_completeness_status', ['draft', 'perlu_dilengkapi'])
            ->orderByDesc('updated_at')
            ->limit(10)
            ->get();

        // Action Center (Pilar 6) — daftar RINGKAS setoran yang butuh keputusan
        // Owner saat itu juga. Bukan stat angka, jadi TIDAK ikut Cache::remember
        // di atas (sama alasan customersByPop/dueInvoices/incompleteCustomers:
        // Eloquent Collection lewat cache store korup di environment ini).
        $pendingCashDeposits = $canViewCash
            ? CashDeposit::query()
                ->applyUserScope()
                ->realDeposits()
                ->with(['depositor', 'pop'])
                ->when($popId !== null && $popId !== '', fn ($q) => $q->where('pop_id', $popId))
                ->where('status', CashDepositStatus::MENUNGGU_VERIFIKASI->value)
                ->orderBy('submitted_at')
                ->limit(5)
                ->get()
            : collect();

        // Top 5 Kategori Gangguan (Pilar 4) — Collection hasil groupBy, sama
        // alasan gak di-cache seperti koleksi lain di atas. Difilter periode
        // (created_at tiket) karena ini insight tren, bukan snapshot kondisi
        // sekarang seperti distribusi bucket/breach SLA di ticketingStats().
        $topIssueCategories = $canViewTickets
            ? Ticket::query()
                ->applyUserScope()
                ->when($popId !== null && $popId !== '', fn ($q) => $q->where('pop_id', $popId))
                ->whereBetween('created_at', [$periodStartDate, $periodEndDate])
                ->whereNotNull('issue_category_id')
                ->with('issueCategory:id,name')
                ->selectRaw('issue_category_id, count(*) as total')
                ->groupBy('issue_category_id')
                ->orderByDesc('total')
                ->limit(5)
                ->get()
            : collect();

        // Alert Stok Kritis Region (Pilar 6) — Collection, TIDAK ikut cache (sama
        // alasan koleksi lain di atas). Limit 10 baris item paling kritis
        // (rasio qty/minimum_stock terkecil), bukan sekadar "10 pertama".
        $lowStockItems = $canViewWarehouse && $warehousePopIds->isNotEmpty()
            ? InventoryBalance::query()
                ->whereIn('pop_id', $warehousePopIds)
                ->lowStock()
                ->with(['item', 'pop'])
                ->orderByRaw('qty / NULLIF(minimum_stock, 0)')
                ->limit(10)
                ->get()
            : collect();

        $pops = Pop::forUser()->orderBy('name')->get();

        // Ringkasan Harian (algoritma bantu gelombang 4 §3) — selalu HARI INI,
        // ikut filter Region tapi tidak ikut filter bulan. Di luar cache stats
        // di atas: kunci cache itu per periode bulan, sedangkan isi ini
        // berubah sepanjang hari.
        $dailySummary = app(DailySummaryService::class)->build(auth()->user(), $popId);

        $filters = [
            'pop_id' => $popId,
            'period_from' => $periodFrom,
            'period_to' => $periodTo,
            'period_label' => $periodFrom === $periodTo ? $periodFrom : "{$periodFrom} s/d {$periodTo}",
        ];

        return view('dashboard', compact(
            'stats',
            'customersByPop',
            'customersByPopChartData',
            'dueInvoices',
            'incompleteCustomers',
            'pendingCashDeposits',
            'canViewCash',
            'topIssueCategories',
            'canViewTickets',
            'lowStockItems',
            'canViewWarehouse',
            'canViewFopDelivery',
            'moduleAccess',
            'pops',
            'filters',
            'dailySummary'
        ));
    }

    /**
     * Gerbang kartu modul Fase 2 — satu titik, dibaca controller (mau
     * dihitung atau enggak) DAN view (mau dirender atau enggak). Tiap
     * permission = middleware route halaman drilldown modul itu.
     *
     * @return array<string, bool>
     */
    private function moduleAccess(bool $canViewWarehouse, bool $canViewFopDelivery): array
    {
        $user = auth()->user();

        return [
            'isolation' => $user->hasPermission('customers.isolir_queue.view'),
            'termination_reasons' => $user->hasPermission('customers.terminated.view'),
            'retrieval_reviews' => $user->hasPermission('device_retrieval_review.view'),
            'deac_queue' => $canViewFopDelivery,
            'registration_verification' => $user->hasPermission('customer_registration_verification.view'),
            'business_verification' => $user->hasPermission('business_development_verification.view'),
            'creq_billing_verification' => $user->hasPermission('creq_billing_verification.view'),
            // Feature billing_waivers cuma punya .create/.delete (tanpa .view)
            // — waiver = urusan tagihan, jadi numpang gerbang daftar tagihan.
            'billing_waivers' => $user->hasPermission('invoices.view'),
            'modem_reconciliation' => $user->hasPermission('modem_sale_reconciliation.view'),
            'collector_performance' => $user->hasPermission('collector_report.view'),
            'port_occupancy' => $user->hasPermission('network_nodes.view'),
            'cable_crossings' => $user->hasPermission('customer_cable_crossings.view'),
            // Halaman Pemulihan Material ada di grup route warehouse_reassign.create.
            'material_inspections' => $user->hasPermission('warehouse_reassign.create'),
            'non_psb_tasks' => $canViewFopDelivery,
            'stock_requests' => $canViewWarehouse && $user->hasPermission('warehouse_stock_request.view'),
            'pengajuan_barang' => $canViewWarehouse && $user->hasPermission('warehouse_pengajuan_barang.view'),
        ];
    }

    /**
     * Angka kartu modul Fase 2 (ADHOC-313). Kartu yang gerbangnya tertutup
     * TIDAK dihitung sama sekali (bukan dihitung lalu disembunyikan) — selain
     * hemat query, angka yang gak boleh dilihat gak pernah ikut masuk cache.
     *
     * MRR/ARPU/churn, perubahan paket, dan akuisisi per agen ikut gerbang
     * dashboard.view (sudah lolos di index()) — turunan data pelanggan &
     * tagihan yang memang sudah tampil di KPI dashboard ini.
     *
     * @param  Collection<int, int>  $warehousePopIds
     * @param  array<string, mixed>  $baseStats
     * @return array<string, mixed>
     */
    private function moduleStats(
        array $access,
        string|int|null $popId,
        Carbon $periodStartDate,
        Carbon $periodEndDate,
        string $periodFrom,
        string $periodTo,
        Collection $warehousePopIds,
        array $baseStats
    ): array {
        $service = app(DashboardModuleStatsService::class);
        $user = auth()->user();

        return array_filter([
            // P1
            'isolation' => $access['isolation'] ? $service->isolation($user, $popId) : null,
            'termination_reasons' => $access['termination_reasons'] ? $service->terminationReasons($popId, $periodStartDate, $periodEndDate) : null,
            'retrieval_reviews_pending' => $access['retrieval_reviews'] ? $service->pendingRetrievalReviews($user, $popId) : null,
            'deac_queue' => $access['deac_queue'] ? $service->deacQueue($popId) : null,
            'registration_verification_pending' => $access['registration_verification'] ? $service->pendingRegistrationVerifications($popId) : null,
            'business_verification_pending' => $access['business_verification'] ? $service->pendingBusinessVerifications($user, $popId) : null,
            'creq_billing_verification_pending' => $access['creq_billing_verification'] ? $service->pendingCreqBillingVerifications($popId) : null,
            'billing_waivers' => $access['billing_waivers'] ? $service->billingWaivers($popId, $periodFrom, $periodTo) : null,
            'modem_reconciliation' => $access['modem_reconciliation'] ? $service->modemReconciliation($user, $popId) : null,

            // P2
            'revenue_quality' => $service->revenueQuality(
                $popId,
                (int) $baseStats['active_customers'],
                (int) $baseStats['terminated_customers'],
                (int) $baseStats['new_active_customers']
            ),
            'package_changes' => $service->packageChanges($popId, $periodFrom, $periodTo),
            'collector_performance' => $access['collector_performance'] ? $service->collectorPerformance($popId, $periodStartDate, $periodEndDate) : null,
            'top_agents' => $service->topAgents($popId, $periodFrom, $periodTo),

            // P3
            'port_occupancy' => $access['port_occupancy'] ? $service->portOccupancy($user, $popId) : null,
            'cable_crossings' => $access['cable_crossings'] ? $service->cableCrossings($popId) : null,
            'material_inspections_pending' => $access['material_inspections'] ? $service->pendingMaterialInspections($user, $popId) : null,
            'non_psb_tasks' => $access['non_psb_tasks'] ? $service->nonPsbTasks($popId, $periodStartDate, $periodEndDate) : null,
            'stock_requests_open' => $access['stock_requests'] ? $service->openStockRequests($warehousePopIds) : null,
            'pengajuan_barang_pending' => $access['pengajuan_barang'] ? $service->pendingPengajuanBarang($warehousePopIds) : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * Omset per Segmen (Sales, Teknisi, Bisnis).
     *
     * @return array{
     *     omset_sales_amount: float,
     *     omset_sales_count: int,
     *     omset_teknisi_amount: float,
     *     omset_teknisi_count: int,
     *     omset_bisnis_amount: float,
     *     omset_bisnis_count: int
     * }
     */
    private function omsetStats(string|int|null $popId): array
    {
        // Dulu: semua pelanggan aktif + salesUser.role + customerService.internetPackage
        // dihidrasi lalu difilter/dijumlah di PHP (15k pelanggan → puluhan ribu model,
        // 200+ MB). Sekarang satu query agregat; tiap segmen tetap dihitung bebas
        // (pelanggan boleh masuk Teknisi sekaligus Bisnis, sama seperti filter lama).
        $bisnisCategoryNames = PackageCategory::query()
            ->whereNotNull('installation_fee_approval_role_id')
            ->orWhere('name', 'LIKE', '%bisnis%')
            ->orWhere('name', 'LIKE', '%business%')
            ->pluck('name')
            ->map(fn ($n) => strtolower((string) $n))
            ->all();

        $isSales = "LOWER(COALESCE(sales_roles.code, '')) = 'sales'";
        $technicianCodes = implode(',', array_fill(0, count(Role::TECHNICIAN_CODES), '?'));
        $isTeknisi = "LOWER(COALESCE(sales_roles.code, '')) IN ({$technicianCodes})";
        $categoryMarks = $bisnisCategoryNames === [] ? null : implode(',', array_fill(0, count($bisnisCategoryNames), '?'));
        $isBisnis = "(LOWER(COALESCE(internet_packages.category, '')) LIKE '%bisnis%'"
            ." OR LOWER(COALESCE(internet_packages.category, '')) LIKE '%business%'"
            .($categoryMarks ? " OR LOWER(internet_packages.category) IN ({$categoryMarks})" : '').')';

        $row = (clone $this->scopedCustomerQuery($popId))
            ->where('customers.status', 'active')
            ->leftJoin('users as sales_users', 'sales_users.id', '=', 'customers.sales_user_id')
            ->leftJoin('roles as sales_roles', 'sales_roles.id', '=', 'sales_users.role_id')
            ->leftJoin('customer_services', 'customer_services.customer_id', '=', 'customers.id')
            ->leftJoin('internet_packages', 'internet_packages.id', '=', 'customer_services.internet_package_id')
            ->selectRaw(
                "SUM(CASE WHEN {$isSales} THEN 1 ELSE 0 END) as sales_count,
                 SUM(CASE WHEN {$isSales} THEN COALESCE(customer_services.total_monthly_bill, 0) ELSE 0 END) as sales_amount,
                 SUM(CASE WHEN {$isTeknisi} THEN 1 ELSE 0 END) as teknisi_count,
                 SUM(CASE WHEN {$isTeknisi} THEN COALESCE(customer_services.total_monthly_bill, 0) ELSE 0 END) as teknisi_amount,
                 SUM(CASE WHEN {$isBisnis} THEN 1 ELSE 0 END) as bisnis_count,
                 SUM(CASE WHEN {$isBisnis} THEN COALESCE(customer_services.total_monthly_bill, 0) ELSE 0 END) as bisnis_amount",
                [...Role::TECHNICIAN_CODES, ...Role::TECHNICIAN_CODES, ...($categoryMarks ? $bisnisCategoryNames : []), ...($categoryMarks ? $bisnisCategoryNames : [])]
            )
            ->first();

        return [
            'omset_sales_amount' => (float) ($row->sales_amount ?? 0),
            'omset_sales_count' => (int) ($row->sales_count ?? 0),
            'omset_teknisi_amount' => (float) ($row->teknisi_amount ?? 0),
            'omset_teknisi_count' => (int) ($row->teknisi_count ?? 0),
            'omset_bisnis_amount' => (float) ($row->bisnis_amount ?? 0),
            'omset_bisnis_count' => (int) ($row->bisnis_count ?? 0),
        ];
    }

    /**
     * Net Customer Growth periode filter (Pilar 1).
     *
     * "Aktif baru" TIDAK dihitung dari `customers.created_at` (itu tanggal
     * input data, bisa jauh sebelum pelanggan benar-benar aktif) atau kolom
     * timestamp baru (customers TIDAK punya `activated_at` — sengaja tidak
     * ditambah, lihat alasan di bawah). Sumbernya `customer_status_logs`:
     * tabel riwayat transisi status yang SUDAH ditulis oleh
     * `CustomerWorkflowService::transition()` di setiap perubahan status,
     * termasuk saat masuk `active`. Menambah kolom `activated_at` baru di
     * `customers` akan jadi sumber kebenaran kedua untuk info yang sudah
     * tercatat lengkap di sini — dua sumber yang gampang menyimpang begitu
     * salah satu lupa disentuh (persis alasan aturan "satu penulis per sisi"
     * di Ticket↔FopTask, CLAUDE.md).
     *
     * `customer_status_logs` tidak punya kolom `pop_id` sendiri (lihat
     * migration-nya) — scope Region & filter Region dropdown diterapkan lewat
     * `whereHas('customer', ...)`.
     *
     * @return array{new_active_customers: int, terminated_customers: int, net_customer_growth: int}
     */
    private function growthStats(string|int|null $popId, Carbon $periodStartDate, Carbon $periodEndDate): array
    {
        $newActiveCustomers = CustomerStatusLog::query()
            ->where('to_status', 'active')
            ->whereBetween('created_at', [$periodStartDate, $periodEndDate])
            ->whereHas('customer', fn ($query) => $query
                ->applyUserScope()
                ->when($popId !== null && $popId !== '', fn ($q) => $q->where('pop_id', $popId)))
            ->count();

        $terminatedCustomers = (clone $this->scopedCustomerQuery($popId))
            ->whereBetween('terminated_at', [$periodStartDate, $periodEndDate])
            ->count();

        return [
            'new_active_customers' => $newActiveCustomers,
            'terminated_customers' => $terminatedCustomers,
            'net_customer_growth' => $newActiveCustomers - $terminatedCustomers,
        ];
    }

    /**
     * Posisi Kas & Arus Kas (Pilar 2) — HANYA dipanggil kalau pemanggil sudah
     * pegang `cash_deposit.view` (dicek di index(), bukan di sini, supaya
     * satu titik gerbang saja).
     *
     * Tiga posisi uang, tiga query terpisah, JANGAN digabung jadi satu sum:
     * - Kas Kasir Region     : pembayaran manual kantor (`collected_by` NULL,
     *                       lihat docblock `Payment::cashDeposit()`) yang
     *                       belum ikut sesi setoran kas admin manapun
     *                       (`cash_deposit_id` NULL).
     * - Uang di Kolektor  : pembayaran yang ditagih kolektor (`collected_by`
     *                       terisi) yang belum ikut sesi setoran kolektor
     *                       manapun (`collector_deposit_id` NULL) — definisi
     *                       saldo kolektor persis dari docblock
     *                       `Payment::collectorDeposit()`.
     * - Setoran Pending   : sesi `CashDeposit` yang sudah diserahkan admin
     *                       tapi belum diperiksa Owner.
     *
     * `scopeRealDeposits()` WAJIB dipakai di query CashDeposit — nyaring
     * baris sentinel `SALDO_AWAL` (titik nol pencatatan) supaya gak nongol
     * di angka Owner (lihat docblock `CashDepositStatus::SALDO_AWAL`).
     *
     * Ditambah risiko SATU TINGKAT DI BAWAH (kolektor → admin, bukan
     * admin → owner): `DepositStatus::SELISIH` (label "Kurang Setor") pada
     * `CollectorDeposit` — SENGAJA bukan status terminal (lihat docblock
     * enum-nya), jadi selama masih `SELISIH` itu piutang perusahaan ke
     * kolektor yang belum ketutup (`SELISIH_LUNAS`) atau belum diakui rugi
     * (`DIHAPUS_BUKU`). Nominalnya pakai `outstandingShortfall()` — method,
     * BUKAN kolom — karena sisa kewajiban berkurang tiap ada setoran susulan
     * (`settled_amount`), dihitung di PHP per baris (jumlah baris kecil,
     * gak layak diterjemahkan ke SQL).
     *
     * @return array{
     *     cash_at_office_amount: float,
     *     cash_with_collector_amount: float,
     *     cash_deposit_pending_count: int,
     *     cash_deposit_pending_amount: float,
     *     cash_deposit_open_difference_count: int,
     *     collector_shortfall_count: int,
     *     collector_shortfall_amount: float
     * }
     */
    private function cashPositionStats(string|int|null $popId): array
    {
        $paymentQuery = fn () => $this->scopedPaymentQuery($popId)
            ->where('payment_status', PaymentStatus::VALID->value);

        $cashAtOffice = (float) $paymentQuery()
            ->whereNull('collected_by')
            ->whereNull('cash_deposit_id')
            ->sum('amount');

        $cashWithCollector = (float) $paymentQuery()
            ->whereNotNull('collected_by')
            ->whereNull('collector_deposit_id')
            ->sum('amount');

        $cashDepositQuery = fn () => CashDeposit::query()
            ->applyUserScope()
            ->realDeposits()
            ->when($popId !== null && $popId !== '', fn ($q) => $q->where('pop_id', $popId));

        $pendingDeposits = $cashDepositQuery()
            ->where('status', CashDepositStatus::MENUNGGU_VERIFIKASI->value);

        $openDifferenceCount = $cashDepositQuery()
            ->whereIn('status', [CashDepositStatus::SELISIH_KURANG->value, CashDepositStatus::SELISIH_LEBIH->value])
            ->count();

        $collectorShortfalls = CollectorDeposit::query()
            ->applyUserScope()
            ->when($popId !== null && $popId !== '', fn ($q) => $q->where('pop_id', $popId))
            ->where('status', DepositStatus::SELISIH->value)
            ->get(['difference', 'settled_amount', 'status']);

        return [
            'cash_at_office_amount' => $cashAtOffice,
            'cash_with_collector_amount' => $cashWithCollector,
            'cash_deposit_pending_count' => (clone $pendingDeposits)->count(),
            'cash_deposit_pending_amount' => (float) (clone $pendingDeposits)->sum('declared_amount'),
            'cash_deposit_open_difference_count' => $openDifferenceCount,
            'collector_shortfall_count' => $collectorShortfalls->count(),
            'collector_shortfall_amount' => (float) $collectorShortfalls->sum(
                fn (CollectorDeposit $d) => $d->outstandingShortfall()
            ),
        ];
    }

    /**
     * Funnel Akuisisi & Retensi (Pilar 3) — SELALU dihitung (gak digerbang
     * permission tambahan), sama level trust-nya dengan stat pelanggan lain
     * yang sudah tampil di dashboard ini sejak awal (total/aktif/incomplete).
     *
     * Grouping status pakai nilai `WorkflowTransition` yang BENERAN ada di
     * enum (`registered`, `waiting_survey`, dst) — rancangan awal doc sempat
     * menyebut `calon_pelanggan` yang TIDAK ADA di enum, jadi tidak dipakai
     * di sini. `waiting_installation_group` sengaja menggabung status
     * "sedang proses pemasangan" (installation_in_progress/installed/
     * revision_installation) ke satu angka — detail per-status itu kerjaan
     * `/fop` (FopDashboardController), bukan Dashboard Owner (lihat §1
     * "Prinsip Utama" di docs/plan/analisa-dashboard-owner-statistik.md).
     *
     * `terminated_customers` (Churn) SENGAJA tidak dihitung ulang di sini —
     * sudah ada dari `growthStats()`, dipanggil bareng di array yang sama.
     * Menghitungnya dua kali cuma menambah query tanpa menambah kebenaran.
     *
     * @return array{
     *     funnel_waiting_survey: int,
     *     funnel_waiting_acc: int,
     *     funnel_waiting_installation: int,
     *     funnel_verification_admin: int,
     *     rejected_customers: int,
     *     suspended_customers: int
     * }
     */
    private function funnelAndRetentionStats(string|int|null $popId, Carbon $periodStartDate, Carbon $periodEndDate): array
    {
        $customerQuery = fn () => $this->scopedCustomerQuery($popId);

        return [
            'funnel_waiting_survey' => (clone $customerQuery())
                ->whereIn('status', ['registered', 'waiting_survey'])
                ->count(),
            'funnel_waiting_acc' => (clone $customerQuery())
                ->whereIn('status', ['survey_in_progress', 'surveyed', 'waiting_acc'])
                ->count(),
            'funnel_waiting_installation' => (clone $customerQuery())
                ->whereIn('status', ['waiting_installation', 'installation_in_progress', 'installed', 'revision_installation'])
                ->count(),
            'funnel_verification_admin' => (clone $customerQuery())
                ->where('status', 'verification_admin')
                ->count(),
            'rejected_customers' => (clone $customerQuery())
                ->whereBetween('rejected_at', [$periodStartDate, $periodEndDate])
                ->count(),
            'suspended_customers' => (clone $customerQuery())
                ->where('status', 'suspended')
                ->count(),
        ];
    }

    /**
     * Kualitas Layanan & Gangguan (Pilar 4) — HANYA dipanggil kalau pemanggil
     * pegang `tickets.history.view` (dicek di index()).
     *
     * Distribusi bucket & breach SLA sengaja TIDAK difilter periode (`now()`
     * sebagai acuan) — sama seperti "Tagihan Jatuh Tempo" yang sudah ada:
     * ini snapshot kondisi SEKARANG, bukan agregat historis periode filter.
     *
     * Breach SLA pakai definisi PERSIS `Ticket::isSlaBreached()` (resolved
     * telat ATAU masih jalan & sudah lewat deadline) tapi ditulis sebagai
     * query, bukan iterasi per-baris — memanggil method itu di loop atas
     * seluruh tiket scope bakal narik seluruh kolom tiket ke memori PHP
     * tanpa perlu.
     *
     * @return array{
     *     ticket_bucket_masuk: int,
     *     ticket_bucket_diproses: int,
     *     ticket_bucket_selesai: int,
     *     ticket_bucket_dibatalkan: int,
     *     ticket_sla_breach_count: int
     * }
     */
    private function ticketingStats(string|int|null $popId): array
    {
        $ticketQuery = fn () => Ticket::query()
            ->applyUserScope()
            ->when($popId !== null && $popId !== '', fn ($q) => $q->where('pop_id', $popId));

        // Dua cabang breach WAJIB di dalam SATU grup ->where(closure) — kalau
        // ->orWhere() dipanggil langsung di root builder, dia OR terhadap
        // SELURUH klausa sebelumnya (termasuk applyUserScope()/pop_id), bukan
        // cuma terhadap syarat "resolved telat"-nya saja. Itu jebakan klasik
        // orWhere setelah where majemuk — bisa bocor lintas Region scope.
        $breachCount = $ticketQuery()
            ->whereNotNull('sla_deadline_at')
            ->where(function ($q) {
                $q->where(function ($resolvedLate) {
                    $resolvedLate->whereNotNull('resolved_at')->whereColumn('resolved_at', '>', 'sla_deadline_at');
                })->orWhere(function ($stillOpenOverdue) {
                    $stillOpenOverdue->whereNull('resolved_at')->where('sla_deadline_at', '<', now());
                });
            })
            ->count();

        $resolvedCount = $ticketQuery()->inBucket(TicketBucket::SELESAI)->count();
        $resolvedBreachCount = $ticketQuery()
            ->inBucket(TicketBucket::SELESAI)
            ->whereNotNull('sla_deadline_at')
            ->whereNotNull('resolved_at')
            ->whereColumn('resolved_at', '>', 'sla_deadline_at')
            ->count();
        $slaComplianceRate = $resolvedCount > 0
            ? round((($resolvedCount - $resolvedBreachCount) / $resolvedCount) * 100, 1)
            : 100.0;

        return [
            'ticket_bucket_masuk' => $ticketQuery()->inBucket(TicketBucket::MASUK)->count(),
            'ticket_bucket_diproses' => $ticketQuery()->inBucket(TicketBucket::DIPROSES)->count(),
            'ticket_bucket_selesai' => $resolvedCount,
            'ticket_bucket_dibatalkan' => $ticketQuery()->inBucket(TicketBucket::DIBATALKAN)->count(),
            'ticket_sla_breach_count' => $breachCount,
            'ticket_sla_compliance_rate' => $slaComplianceRate,
        ];
    }

    /**
     * Efisiensi Delivery Lapangan (Pilar 5) — HANYA dipanggil kalau pemanggil
     * pegang `task.view.all` (dicek di index()).
     *
     * `Task` (bukan `Customer`) yang jadi sumber di sini: SURVEY & PEMASANGAN
     * (value `PSB`) auto-dibuat oleh `CustomerWorkflowService::transition()`
     * PERSIS di titik pelanggan masuk antrean (`waiting_survey`/
     * `waiting_installation`) — jadi `Task.created_at` SUDAH `=` "kapan masuk
     * antrean", gak perlu join balik ke `customer_status_logs` buat cari
     * titik itu lagi.
     *
     * Lead time PSB dihitung di PHP (`diffInMinutes` per baris), BUKAN
     * `AVG(julianday(...))`/`TIMESTAMPDIFF` mentah di query — driver DB projek
     * ini bisa sqlite (test) atau lain di produksi, dan dataset "PSB selesai
     * satu periode filter" kecil, jadi gak ada alasan performa buat pindah ke
     * SQL vendor-specific.
     *
     * @return array{
     *     fop_survey_completed_count: int,
     *     fop_psb_completed_count: int,
     *     fop_psb_avg_lead_time_days: float|null,
     *     fop_overdue_survey_count: int,
     *     fop_overdue_psb_count: int
     * }
     */
    private function fopDeliveryStats(string|int|null $popId, Carbon $periodStartDate, Carbon $periodEndDate): array
    {
        $taskQuery = fn () => Task::query()
            ->applyUserScope()
            ->when($popId !== null && $popId !== '', fn ($q) => $q->where('pop_id', $popId));

        // Status "masih di antrean" — belum selesai ATAU dibatalkan. Dipakai
        // dua kali (overdue survey & overdue PSB), sengaja ditulis eksplisit
        // (bukan whereNotIn selesai/dibatalkan) biar kalau `TaskStatus` nambah
        // case baru, developer WAJIB mutuskan sadar dia masuk antrean atau
        // enggak — bukan ke-include diam-diam lewat NOT IN.
        // Satu sumber dengan rapor region — lihat konstanta itu (LAPOR_NANTI
        // ikut: laporan belum masuk = pekerjaan belum tuntas).
        $queuedStatuses = DashboardBranchInsightService::QUEUED_TASK_STATUSES;

        $completedPsbTasks = $taskQuery()
            ->where('task_type', TaskType::PEMASANGAN->value)
            ->where('status', TaskStatus::SELESAI->value)
            ->whereBetween('completed_at', [$periodStartDate, $periodEndDate])
            ->get(['created_at', 'completed_at']);

        $avgLeadTimeDays = $completedPsbTasks->isNotEmpty()
            ? round($completedPsbTasks->avg(
                fn (Task $t) => $t->created_at->diffInMinutes($t->completed_at)
            ) / 1440, 1)
            : null;

        return [
            'fop_survey_completed_count' => $taskQuery()
                ->where('task_type', TaskType::SURVEY->value)
                ->where('status', TaskStatus::SELESAI->value)
                ->whereBetween('completed_at', [$periodStartDate, $periodEndDate])
                ->count(),
            'fop_psb_completed_count' => $completedPsbTasks->count(),
            'fop_psb_avg_lead_time_days' => $avgLeadTimeDays,
            'fop_overdue_survey_count' => $taskQuery()
                ->where('task_type', TaskType::SURVEY->value)
                ->whereIn('status', $queuedStatuses)
                ->where('created_at', '<', now()->subDay())
                ->count(),
            'fop_overdue_psb_count' => $taskQuery()
                ->where('task_type', TaskType::PEMASANGAN->value)
                ->whereIn('status', $queuedStatuses)
                ->where('created_at', '<', now()->subDays(3))
                ->count(),
        ];
    }

    /**
     * Region gudang (`pusat`/`cabang`, TIDAK PERNAH `mini_pop` — lihat
     * `Pop::scopeWarehouse()`) yang boleh dibaca user, disilangkan dengan
     * filter dropdown Region dashboard. Pola query PERSIS `WarehouseController::index()`
     * — pakai `EffectiveAccessService` langsung (bukan `applyUserScope()`
     * generik / `$user->pops()`), karena `InventoryBalance` TIDAK punya trait
     * `HasPopScope` dan gudang butuh gabung scope user DENGAN `scopeWarehouse()`.
     *
     * @return Collection<int, int>
     */
    private function warehousePopIds(EffectiveAccessService $access, string|int|null $popId): Collection
    {
        $user = auth()->user();

        $allowedPopIds = Pop::query()
            ->warehouse()
            ->when(! $access->hasAllPopAccess($user), fn ($q) => $q->whereIn('id', $access->getAllowedPopIds($user)))
            ->pluck('id');

        if ($popId !== null && $popId !== '') {
            return $allowedPopIds->contains((int) $popId) ? collect([(int) $popId]) : collect();
        }

        return $allowedPopIds;
    }

    private function scopedCustomerQuery(string|int|null $popId)
    {
        return Customer::query()
            ->applyUserScope()
            ->when($popId !== null && $popId !== '', fn ($query) => $query->where('pop_id', $popId));
    }

    private function scopedInvoiceQuery(string|int|null $popId)
    {
        return Invoice::query()
            ->applyUserScope()
            ->when($popId !== null && $popId !== '', fn ($query) => $query->where('pop_id', $popId));
    }

    private function scopedPaymentQuery(string|int|null $popId)
    {
        return Payment::query()
            ->applyUserScope()
            ->when($popId !== null && $popId !== '', fn ($query) => $query->where('pop_id', $popId));
    }

    private function normalizePeriod(mixed $period): ?string
    {
        if (! is_string($period) || ! preg_match('/^\d{4}-\d{2}$/', $period)) {
            return null;
        }

        return $period;
    }

    /**
     * Tren Keuangan 6 Bulan Terakhir (Invoice vs Pembayaran Valid).
     *
     * @return array{
     *     labels: array<int, string>,
     *     invoices: array<int, float>,
     *     payments: array<int, float>
     * }
     */
    private function monthlyFinancialTrend(string|int|null $popId, string $periodTo): array
    {
        $baseCarbon = Carbon::createFromFormat('Y-m', $periodTo)->startOfMonth();
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $months[] = (clone $baseCarbon)->subMonthsNoOverflow($i)->format('Y-m');
        }

        $minPeriod = $months[0];
        $maxPeriod = $months[count($months) - 1];
        $minDate = Carbon::createFromFormat('Y-m', $minPeriod)->startOfMonth()->toDateString();
        $maxDate = Carbon::createFromFormat('Y-m', $maxPeriod)->endOfMonth()->toDateString();

        $invoicesByMonth = (clone $this->scopedInvoiceQuery($popId))
            ->whereBetween('billing_period', [$minPeriod, $maxPeriod])
            ->selectRaw('billing_period, sum(total_amount) as total')
            ->groupBy('billing_period')
            ->pluck('total', 'billing_period');

        // Dijumlah per bulan di SQL — dulu seluruh baris pembayaran 6 bulan
        // dihidrasi lalu di-groupBy di PHP.
        $paymentsByMonth = (clone $this->scopedPaymentQuery($popId))
            ->where('payment_status', PaymentStatus::VALID->value)
            ->whereBetween('payment_date', [$minDate, $maxDate])
            ->selectRaw('SUBSTR(payment_date, 1, 7) as ym, SUM(amount) as total')
            ->groupBy('ym')
            ->pluck('total', 'ym')
            ->map(fn ($total) => (float) $total);

        $labels = [];
        $invoiceSeries = [];
        $paymentSeries = [];

        foreach ($months as $m) {
            $labels[] = Carbon::createFromFormat('Y-m', $m)->translatedFormat('m/Y');
            $invoiceSeries[] = (float) ($invoicesByMonth->get($m) ?? 0);
            $paymentSeries[] = (float) ($paymentsByMonth->get($m) ?? 0);
        }

        return [
            'labels' => $labels,
            'invoices' => $invoiceSeries,
            'payments' => $paymentSeries,
        ];
    }

    /**
     * Tren Aktif Baru vs Putus 6 Bulan Terakhir (seluruh jaringan, mengikuti
     * filter Region dashboard). Sumber sama dengan `growthStats()` — aktif baru
     * dari `customer_status_logs` (bukan `created_at`), putus dari
     * `customers.terminated_at`. Dibucket di PHP (bukan `SUBSTR`/`strftime`
     * di SQL) karena kolomnya timestamp, bukan kolom DATE teks seperti
     * `payment_date` di `monthlyFinancialTrend()` — representasi timestamp
     * antar driver DB tidak dijamin sama.
     *
     * @return array{labels: array<int, string>, new_active: array<int, int>, terminated: array<int, int>}
     */
    private function monthlyCustomerGrowthTrend(string|int|null $popId, string $periodTo): array
    {
        $baseCarbon = Carbon::createFromFormat('Y-m', $periodTo)->startOfMonth();
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $months[] = (clone $baseCarbon)->subMonthsNoOverflow($i)->format('Y-m');
        }

        $minDate = Carbon::createFromFormat('Y-m', $months[0])->startOfMonth();
        $maxDate = Carbon::createFromFormat('Y-m', $months[count($months) - 1])->endOfMonth();

        $newActiveByMonth = CustomerStatusLog::query()
            ->join('customers', 'customers.id', '=', 'customer_status_logs.customer_id')
            ->where('customer_status_logs.to_status', 'active')
            ->whereBetween('customer_status_logs.created_at', [$minDate, $maxDate])
            ->whereIn('customer_status_logs.customer_id', $this->scopedCustomerQuery($popId)->select('id'))
            ->get(['customer_status_logs.created_at'])
            ->countBy(fn ($row) => Carbon::parse($row->created_at)->format('Y-m'));

        $terminatedByMonth = (clone $this->scopedCustomerQuery($popId))
            ->whereBetween('terminated_at', [$minDate, $maxDate])
            ->get(['terminated_at'])
            ->countBy(fn ($row) => Carbon::parse($row->terminated_at)->format('Y-m'));

        $labels = [];
        $newActiveSeries = [];
        $terminatedSeries = [];

        foreach ($months as $m) {
            $labels[] = Carbon::createFromFormat('Y-m', $m)->translatedFormat('m/Y');
            $newActiveSeries[] = (int) ($newActiveByMonth->get($m) ?? 0);
            $terminatedSeries[] = (int) ($terminatedByMonth->get($m) ?? 0);
        }

        return [
            'labels' => $labels,
            'new_active' => $newActiveSeries,
            'terminated' => $terminatedSeries,
        ];
    }

    /**
     * Region penyumbang pelanggan baru & putus terbanyak, periode filter
     * dashboard (bukan 6 bulan tetap seperti `monthlyCustomerGrowthTrend()`
     * — ini jawab "region mana", bukan "bulan mana"). Dikelompokkan per
     * `pop_id` mentah (sama seperti `customersByPopChartData` di `index()`),
     * SENGAJA tanpa menggulung POP ke induknya — beda dengan Rapor
     * Region yang menilai performa region, di sini sekadar "siapa penyumbang
     * terbanyak", jadi titik distribusi kecil pun boleh tampil sendiri.
     *
     * @return array{
     *     new_active: list<array{name: string, total: int}>,
     *     terminated: list<array{name: string, total: int}>
     * }
     */
    private function topGrowthBranches(string|int|null $popId, Carbon $periodStartDate, Carbon $periodEndDate): array
    {
        $names = Pop::forUser()->pluck('name', 'id');

        $newActive = CustomerStatusLog::query()
            ->join('customers', 'customers.id', '=', 'customer_status_logs.customer_id')
            ->where('customer_status_logs.to_status', 'active')
            ->whereBetween('customer_status_logs.created_at', [$periodStartDate, $periodEndDate])
            ->whereIn('customer_status_logs.customer_id', $this->scopedCustomerQuery($popId)->select('id'))
            ->selectRaw('customers.pop_id as pop_id, count(*) as total')
            ->groupBy('customers.pop_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($row) => ['name' => $names[$row->pop_id] ?? 'Tanpa Region', 'total' => (int) $row->total])
            ->all();

        $terminated = (clone $this->scopedCustomerQuery($popId))
            ->whereBetween('terminated_at', [$periodStartDate, $periodEndDate])
            ->selectRaw('pop_id, count(*) as total')
            ->groupBy('pop_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($row) => ['name' => $names[$row->pop_id] ?? 'Tanpa Region', 'total' => (int) $row->total])
            ->all();

        return [
            'new_active' => $newActive,
            'terminated' => $terminated,
        ];
    }

    /**
     * Distribusi Kanal Pembayaran periode filter.
     *
     * @return array<string, array{amount: float, count: int, label: string}>
     */
    private function paymentChannels(string|int|null $popId, Carbon $startDate, Carbon $endDate): array
    {
        $rows = (clone $this->scopedPaymentQuery($popId))
            ->where('payment_status', PaymentStatus::VALID->value)
            ->whereBetween('payment_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->selectRaw('payment_method, sum(amount) as total_amount, count(*) as total_count')
            ->groupBy('payment_method')
            ->get();

        $channels = [
            'transfer' => ['amount' => 0.0, 'count' => 0, 'label' => 'Transfer Bank'],
            'cash' => ['amount' => 0.0, 'count' => 0, 'label' => 'Kasir Kantor'],
            'kolektor' => ['amount' => 0.0, 'count' => 0, 'label' => 'Kolektor Lapangan'],
            'saldo' => ['amount' => 0.0, 'count' => 0, 'label' => 'Saldo Pelanggan'],
            'lainnya' => ['amount' => 0.0, 'count' => 0, 'label' => 'Lainnya'],
        ];

        foreach ($rows as $row) {
            $method = $row->payment_method ?? 'lainnya';
            if (! isset($channels[$method])) {
                $method = 'lainnya';
            }
            $channels[$method]['amount'] += (float) $row->total_amount;
            $channels[$method]['count'] += (int) $row->total_count;
        }

        return $channels;
    }

    /**
     * Aging Piutang (Tagihan sebelum bulan berjalan yang belum lunas).
     *
     * @return array{
     *     lancar: array{amount: float, count: int},
     *     days_1_30: array{amount: float, count: int},
     *     days_31_60: array{amount: float, count: int},
     *     days_over_60: array{amount: float, count: int}
     * }
     */
    private function agingReceivables(string|int|null $popId): array
    {
        $invoices = (clone $this->scopedInvoiceQuery($popId))
            ->piutang()
            ->get(['due_date', 'remaining_amount']);

        $now = now()->startOfDay();
        $brackets = [
            'lancar' => ['amount' => 0.0, 'count' => 0],
            'days_1_30' => ['amount' => 0.0, 'count' => 0],
            'days_31_60' => ['amount' => 0.0, 'count' => 0],
            'days_over_60' => ['amount' => 0.0, 'count' => 0],
        ];

        foreach ($invoices as $inv) {
            $rem = (float) $inv->remaining_amount;
            if (! $inv->due_date || $inv->due_date->greaterThanOrEqualTo($now)) {
                $brackets['lancar']['amount'] += $rem;
                $brackets['lancar']['count']++;
            } else {
                $daysOverdue = (int) $inv->due_date->diffInDays($now);
                if ($daysOverdue <= 30) {
                    $brackets['days_1_30']['amount'] += $rem;
                    $brackets['days_1_30']['count']++;
                } elseif ($daysOverdue <= 60) {
                    $brackets['days_31_60']['amount'] += $rem;
                    $brackets['days_31_60']['count']++;
                } else {
                    $brackets['days_over_60']['amount'] += $rem;
                    $brackets['days_over_60']['count']++;
                }
            }
        }

        return $brackets;
    }

    /**
     * Distribusi Status Kelengkapan Data Pelanggan.
     *
     * @return array{draft: int, perlu_dilengkapi: int, lengkap: int, siap_billing: int}
     */
    private function customerCompletenessDistribution(string|int|null $popId): array
    {
        $counts = (clone $this->scopedCustomerQuery($popId))
            ->selectRaw('data_completeness_status, count(*) as count')
            ->groupBy('data_completeness_status')
            ->pluck('count', 'data_completeness_status');

        return [
            'draft' => (int) ($counts->get('draft') ?? 0),
            'perlu_dilengkapi' => (int) ($counts->get('perlu_dilengkapi') ?? 0),
            'lengkap' => (int) ($counts->get('lengkap') ?? 0),
            'siap_billing' => (int) ($counts->get('siap_billing') ?? 0),
        ];
    }

    /**
     * Ringkasan Aset Gudang (In-Transit, Custody Teknisi, Retur Rusak).
     *
     * @param  Collection<int, int>  $warehousePopIds
     * @return array{
     *     in_transit_count: int,
     *     custody_count: int,
     *     damaged_returned_count: int
     * }
     */
    private function warehouseAssetOverview(Collection $warehousePopIds): array
    {
        if ($warehousePopIds->isEmpty()) {
            return [
                'in_transit_count' => 0,
                'custody_count' => 0,
                'damaged_returned_count' => 0,
            ];
        }

        $inTransitCount = InventoryTransfer::query()
            ->whereIn('from_pop_id', $warehousePopIds)
            ->whereIn('status', [TransferStatus::IN_TRANSIT->value, TransferStatus::RECEIVED_PARTIAL->value])
            ->count();

        $custodyCount = InventorySerial::query()
            ->whereIn('current_pop_id', $warehousePopIds)
            ->whereIn('status', [SerialStatus::ISSUED->value, SerialStatus::IN_USE->value])
            ->count();

        $damagedReturnedCount = InventorySerial::query()
            ->whereIn('current_pop_id', $warehousePopIds)
            ->whereIn('status', [
                SerialStatus::DAMAGED->value,
                SerialStatus::RETURNED->value,
                SerialStatus::QUARANTINE->value,
                SerialStatus::SCRAPPED->value,
            ])
            ->count();

        return [
            'in_transit_count' => $inTransitCount,
            'custody_count' => $custodyCount,
            'damaged_returned_count' => $damagedReturnedCount,
        ];
    }

    /**
     * Menghitung status kesehatan operasional (Normal / Warning / Danger) per pilar.
     *
     * @param  array<string, mixed>  $stats
     * @return array{
     *     finance: array{status: string, label: string},
     *     network: array{status: string, label: string},
     *     field: array{status: string, label: string},
     *     warehouse: array{status: string, label: string},
     *     overall: array{status: string, label: string}
     * }
     */
    private function operationalPulse(
        array $stats,
        bool $canViewCash,
        bool $canViewTickets,
        bool $canViewFopDelivery,
        bool $canViewWarehouse
    ): array {
        // Finance pulse
        $financeStatus = 'good';
        $financeLabel = 'Sehat';
        if ($canViewCash) {
            $shortfall = $stats['collector_shortfall_count'] ?? 0;
            $diffs = $stats['cash_deposit_open_difference_count'] ?? 0;
            if ($shortfall > 0 || $diffs > 0) {
                $financeStatus = 'danger';
                $financeLabel = ($shortfall + $diffs).' Setoran Bermasalah';
            } elseif (($stats['collection_rate'] ?? 100) !== null && ($stats['collection_rate'] ?? 100) < 70) {
                $financeStatus = 'warning';
                $financeLabel = 'Terbayar <70%';
            }
        }

        // Network pulse
        $networkStatus = 'good';
        $networkLabel = 'Normal';
        if ($canViewTickets) {
            $breaches = $stats['ticket_sla_breach_count'] ?? 0;
            $activeTickets = ($stats['ticket_bucket_masuk'] ?? 0) + ($stats['ticket_bucket_diproses'] ?? 0);
            if ($breaches > 0) {
                $networkStatus = 'danger';
                $networkLabel = $breaches.' Tiket Terlambat';
            } elseif ($activeTickets > 10) {
                $networkStatus = 'warning';
                $networkLabel = $activeTickets.' Tiket Belum Selesai';
            }
        }

        // Field pulse
        $fieldStatus = 'good';
        $fieldLabel = 'Lancar';
        if ($canViewFopDelivery) {
            $overduePsb = $stats['fop_overdue_psb_count'] ?? 0;
            $overdueSurvey = $stats['fop_overdue_survey_count'] ?? 0;
            $totalOverdue = $overduePsb + $overdueSurvey;
            if ($totalOverdue > 3) {
                $fieldStatus = 'danger';
                $fieldLabel = $totalOverdue.' Pekerjaan Terlambat';
            } elseif ($totalOverdue > 0) {
                $fieldStatus = 'warning';
                $fieldLabel = $totalOverdue.' Mulai Terlambat';
            }
        }

        // Warehouse pulse
        $warehouseStatus = 'good';
        $warehouseLabel = 'Aman';
        if ($canViewWarehouse) {
            $lowStock = $stats['low_stock_count'] ?? 0;
            if ($lowStock > 5) {
                $warehouseStatus = 'danger';
                $warehouseLabel = $lowStock.' Barang Hampir Habis';
            } elseif ($lowStock > 0) {
                $warehouseStatus = 'warning';
                $warehouseLabel = $lowStock.' Stok Menipis';
            }
        }

        $allStatuses = [$financeStatus, $networkStatus, $fieldStatus, $warehouseStatus];
        if (in_array('danger', $allStatuses, true)) {
            $overall = ['status' => 'danger', 'label' => 'Ada yang Mendesak'];
        } elseif (in_array('warning', $allStatuses, true)) {
            $overall = ['status' => 'warning', 'label' => 'Perlu Diperhatikan'];
        } else {
            $overall = ['status' => 'good', 'label' => 'Semua Aman'];
        }

        return [
            'finance' => ['status' => $financeStatus, 'label' => $financeLabel],
            'network' => ['status' => $networkStatus, 'label' => $networkLabel],
            'field' => ['status' => $fieldStatus, 'label' => $fieldLabel],
            'warehouse' => ['status' => $warehouseStatus, 'label' => $warehouseLabel],
            'overall' => $overall,
        ];
    }
}
