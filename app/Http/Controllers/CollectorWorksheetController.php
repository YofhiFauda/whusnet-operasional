<?php

namespace App\Http\Controllers;

use App\Enums\CashDepositStatus;
use App\Enums\CollectorRole;
use App\Enums\InvoiceStatus;
use App\Enums\NotificationType;
use App\Enums\PaymentStatus;
use App\Events\CollectorActivityUpdated;
use App\Models\BankAccount;
use App\Models\CashDeposit;
use App\Models\CollectorDeposit;
use App\Models\Customer;
use App\Models\District;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentReceipt;
use App\Models\Pop;
use App\Models\User;
use App\Models\Village;
use App\Notifications\AppNotification;
use App\Services\ActionQueueBadgeService;
use App\Services\AdminCashBalanceService;
use App\Services\CollectorBalanceService;
use App\Services\CollectorDepositSeenService;
use App\Services\CollectorVisitService;
use App\Services\CollectorWorklistService;
use App\Services\CustomerBalanceService;
use App\Services\EffectiveAccessService;
use App\Support\CashDepositHistoryFilter;
use App\Support\LikeSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Worksheet Admin â€” halaman kerja ADMIN atas para kolektor.
 *
 * Dipisah tegas dari Worklist Kolektor (`/collector-worklist`,
 * CollectorWorklistController) menurut SIAPA PENGGUNANYA, bukan menurut data:
 * halaman ini dipakai admin di kantor, halaman itu dipakai kolektor di
 * lapangan. Konsekuensinya kolektor tak pernah membuka halaman ini, jadi role
 * `kolektor` tetap tak perlu `payments.create` maupun `customers.update`.
 *
 * Isi:
 *   - index()  : 2 panel â€” daftar kolektor (kiri) + pelanggan yang BELUM
 *                di-assign ke kolektor mana pun (kanan, multi-select â†’ assign).
 *   - show()   : per-kolektor, 5 tab â€”
 *                Â· Pembayaran : tunggakan kolektor ini + bayar mewakili
 *                  (1-by-1 / massal), untuk cross check.
 *                Â· Setoran    : hitung uang fisik, verifikasi, tangani
 *                  selisih/lebih setor, hapus buku (Owner).
 *                Â· Kunjungan  : laporan aging + riwayat kunjungan.
 *                Â· Kwitansi   : cetak ber-QR, upload bulk, pantau pencocokan,
 *                  cocokkan manual. SUMBU DOKUMEN â€” tak menyentuh status kas.
 *                Â· Atur Pelanggan : assign/reassign/lepas rute permanen
 *                  `customers.collector_id`, di-scope ke kolektor ini.
 *
 * Tiga guard Â§B-3 tetap berlaku: (1) target wajib ber-role kolektor â€”
 * dijamin authorizeCollector(), (2) Region pelanggan wajib masuk scope kolektor,
 * (3) larangan nonaktifkan kolektor bermuatan â€” di UserController::update().
 *
 * docs/plan/kolektor/analisa-alur-kolektor-2.0.md Â§3, Â§9.
 */
class CollectorWorksheetController extends Controller
{
    public function __construct(
        private readonly CollectorWorklistService $worklist,
        private readonly CollectorBalanceService $balance,
        private readonly CollectorVisitService $visits,
        private readonly EffectiveAccessService $access,
        private readonly AdminCashBalanceService $cash,
        private readonly CollectorDepositSeenService $seenDeposits,
    ) {}

    /**
     * Channel `collector-activity.{popId}` yang boleh didengarkan viewer ini â€”
     * dipakai partial realtime aktivitas kas (setoran + pembayaran + rute).
     *
     * `getAllowedPopIds()` mengembalikan array KOSONG untuk akses semua Region,
     * dan array kosong itu ambigu (bisa berarti "belum di-setup"). Karena itu
     * `hasAllPopAccess()` diperiksa lebih dulu, sesuai aturan Region scope di
     * CLAUDE.md â€” kalau dibalik, admin ber-akses penuh justru tidak berlangganan
     * channel apa pun dan diam-diam tak pernah menerima kabar setoran.
     *
     * @return array<int, string>
     */
    private function activityChannels(User $viewer): array
    {
        $popIds = $this->access->hasAllPopAccess($viewer)
            ? Pop::query()->pluck('id')->all()
            : $this->access->getAllowedPopIds($viewer);

        $channels = array_map(fn ($popId) => 'collector-activity.'.$popId, $popIds);

        // Kanal pribadi viewer sendiri â€” dipakai App\Events\CashDepositUpdated
        // buat ngasih tau ADMIN kalau setoran kasnya SENDIRI ke Owner/Bank baru
        // diperiksa/ditutup selisih. Sudah teregistrasi generik di
        // routes/channels.php (App.Models.User.{id}), gak perlu channel baru.
        $channels[] = 'App.Models.User.'.$viewer->id;

        return $channels;
    }

    public function index(Request $request): View
    {
        // Dua tab (permintaan user 2026-12-16): "Petugas & Assign" (isi lama)
        // dan "Riwayat Setoran Kas" — riwayat yang dulu cuma panel lipat 5
        // baris dan menumpuk tanpa bisa dicari. Kartu "Kas Anda" tampil di
        // kedua tab. Tab riwayat hanya untuk yang memang punya kas sendiri.
        $user = $request->user();
        $punyaKas = $user->hasPermission('cash_deposit.create') || $user->hasPermission('cash_deposit.view');
        $tab = $punyaKas && $request->query('tab') === 'riwayat_kas' ? 'riwayat_kas' : 'petugas';

        if ($tab === 'riwayat_kas') {
            // Sengaja TIDAK menjalankan query panel petugas (daftar kolektor,
            // tunggakan, pelanggan belum di-assign, status teknisi) — semuanya
            // tak tampil di tab ini dan termasuk query terberat halaman.
            $kasFilter = CashDepositHistoryFilter::fromRequest($request, allowDepositorFilter: false);
            $riwayatQuery = fn () => $kasFilter->apply(
                CashDeposit::query()->realDeposits()->where('depositor_id', $user->id)
            );

            return view('collector-worksheet.index', array_merge($this->kasContext($request), [
                'tab' => $tab,
                'activityChannels' => $this->activityChannels($user),
                'kasFilter' => $kasFilter,
                'kasRekap' => $kasFilter->summarize($riwayatQuery()),
                // Pandangan PENYETOR (§10, keputusan dipertahankan user
                // 2026-12-16): tanpa nama pelanggan maupun kolektor. Yang
                // di-eager-load hanya kolom nominal untuk total per setoran.
                'kasRiwayat' => $riwayatQuery()
                    ->with([
                        'verifier:id,name',
                        'collectorDeposits:id,cash_deposit_id,declared_amount,difference',
                        'manualPayments:id,cash_deposit_id,amount',
                    ])
                    ->orderByDesc('submitted_at')
                    ->orderByDesc('id')
                    ->paginate(20, ['*'], 'kas_page')
                    ->withQueryString(),
            ]));
        }

        $pendingDeposits = app(ActionQueueBadgeService::class)->collectorDeposits($request->user())
            ->with('collector.role')
            ->latest('submitted_at')
            ->paginate(10, ['*'], 'pending_page');

        $collectors = User::query()
            ->collectors()
            ->withCount(['assignedCustomers as customer_count' => function ($q) {
                $q->applyUserScope();
            }])
            ->orderBy('name')
            ->get();

        // Scope Region diterapkan pada invoice sebelum bergabung dengan customers.
        $scopedOpenInvoices = Invoice::query()
            ->applyUserScope()
            ->whereIn('invoice_status', [InvoiceStatus::BELUM_DIBAYAR->value, InvoiceStatus::SEBAGIAN->value])
            ->toBase()
            ->select(['customer_id', 'remaining_amount']);

        $unpaidTotals = DB::query()
            ->fromSub($scopedOpenInvoices, 'scoped_invoices')
            ->join('customers', 'customers.id', '=', 'scoped_invoices.customer_id')
            ->whereNotNull('customers.collector_id')
            ->selectRaw('customers.collector_id, SUM(scoped_invoices.remaining_amount) as total')
            ->groupBy('customers.collector_id')
            ->pluck('total', 'collector_id');
        $newDepositCounts = $this->seenDeposits->unseenCounts($request->user(), $collectors->pluck('id')->all());
        foreach ($collectors as $collector) {
            $collector->unpaid_total = (float) ($unpaidTotals[$collector->id] ?? 0);
            $collector->new_deposit_count = $newDepositCounts[$collector->id] ?? 0;
        }
        // Yang punya setoran baru naik ke atas (urut nama tetap di dalam
        // kelompoknya — sort PHP 8 stabil). Daftar ini bisa puluhan baris dalam
        // panel ber-scroll; badge di baris ke-30 sama saja dengan tak ada badge.
        $collectors = $collectors->sortByDesc('new_deposit_count')->values();

        // Panel kanan: pelanggan yang belum dipegang kolektor mana pun.
        // `applyUserScope()` WAJIB â€” ini query pelanggan baru, dan panel ini
        // memuat seluruh pelanggan tak ber-kolektor kalau tidak dibatasi.
        $popIds = array_values(array_filter((array) $request->query('pop_id', [])));
        $miniPopIds = array_values(array_filter((array) $request->query('mini_pop_id', [])));
        $districtIds = array_values(array_filter((array) $request->query('district_id', [])));
        $villageIds = array_values(array_filter((array) $request->query('village_id', [])));
        $search = LikeSearch::sanitize((string) $request->query('search', ''));

        $unassignedCustomers = Customer::query()
            ->applyUserScope()
            ->whereNull('collector_id')
            ->when($search !== '', fn ($q) => $q->where(function ($inner) use ($search) {
                $inner->where('full_name', 'like', "%{$search}%")
                    ->orWhere('customer_code', 'like', "%{$search}%")
                    ->orWhere('cid', 'like', "%{$search}%");
            }))
            ->when(! empty($popIds), fn ($q) => $q->whereIn('pop_id', $popIds))
            ->when(! empty($miniPopIds), fn ($q) => $q->whereIn('mini_pop_id', $miniPopIds))
            ->when(! empty($districtIds), fn ($q) => $q->whereIn('district_id', $districtIds))
            ->when(! empty($villageIds), fn ($q) => $q->whereIn('village_id', $villageIds))
            ->with('pop')
            ->orderBy('full_name')
            ->paginate(50, ['*'], 'unassigned_page')
            ->withQueryString();

        $selectedCabang = empty($popIds)
            ? collect()
            : Pop::forUser()->whereIn('id', $popIds)->orderBy('name')->get(['id', 'name']);
        $selectedMini = empty($miniPopIds)
            ? collect()
            : Pop::forUser()->whereIn('id', $miniPopIds)->with('parent:id,name')->orderBy('name')->get(['id', 'name', 'parent_id']);
        $selectedDistricts = empty($districtIds)
            ? collect()
            : District::whereIn('id', $districtIds)->orderBy('name')->get(['id', 'name']);
        $selectedVillages = empty($villageIds)
            ? collect()
            : Village::whereIn('id', $villageIds)->with('district:id,name')->orderBy('name')->get(['id', 'name', 'district_id']);

        $activityChannels = $this->activityChannels($request->user());

        // Saldo & status setor TEKNISI (ADHOC-122) â€” peringatan saja, tidak
        // memblokir apa pun. Teknisi dalam Region admin tetap tampil sebelum
        // transaksi pertama supaya alur pembayarannya dapat dibuka.
        $technicianRows = $this->computeTechnicianRows($request);

        return view('collector-worksheet.index', array_merge($this->kasContext($request), compact(
            'tab',
            'pendingDeposits',
            'technicianRows',
            'activityChannels',
            'collectors',
            'unassignedCustomers',
            'search',
            'popIds',
            'miniPopIds',
            'districtIds',
            'villageIds',
            'selectedCabang',
            'selectedMini',
            'selectedDistricts',
            'selectedVillages'
        )));
    }

    /**
     * Kartu "Kas Anda" — tampil di KEDUA tab Worksheet Admin.
     *
     * @return array<string, mixed>
     */
    private function kasContext(Request $request): array
    {
        $user = $request->user();

        return [
            // Posisi kas ADMIN yang sedang membuka halaman ini. Ditampilkan di
            // sini karena inilah tempat uang kolektor berpindah tangan: begitu
            // admin memverifikasi setoran, uangnya menjadi tanggung jawab dia
            // (docs/plan/kolektor/analisa-setoran-kas-admin.md §1).
            'kasTunai' => $this->cash->tunaiBelumDisetor($user),
            'kasNonTunai' => $this->cash->nonTunaiRekap($user),
            'kasSelisih' => $this->cash->selisihTerbuka($user),
            // Cuma JUMLAH sumber, bukan barisnya — rincian per pelanggan tetap
            // urusan halaman Setoran Kas (§9.1).
            'kasSumberCount' => $this->cash->unsettledCollectorDepositsQuery($user)->count()
                + $this->cash->unsettledManualPaymentsQuery($user)->count(),
            // Kunci idempotensi SERVER-SIDE per pemuatan halaman: klik dobel
            // atau retry jaringan tidak boleh melahirkan dua setoran.
            'kasIdempotencyKey' => (string) str()->uuid(),
            // Angka di label tab Riwayat: setoran sendiri yang belum diperiksa.
            'kasMenungguCount' => CashDeposit::query()
                ->where('depositor_id', $user->id)
                ->where('status', CashDepositStatus::MENUNGGU_VERIFIKASI->value)
                ->count(),
        ];
    }

    /**
     * Daftar teknisi + status saldo/overdue — diekstrak dari `index()` biar
     * dipanggil ulang dari `summaryPanel()` (live-refresh) tanpa duplikasi
     * logic. `CollectorBalanceService::technicianSettlementStatus()` adalah
     * query TERBERAT yang ditemukan analisa performa (§11/§7
     * analisa-performa-seeder-15k.md, puluhan ribu baris `payments`
     * dihidrasi) — endpoint sempit ini TIDAK membuatnya lebih murah, cuma
     * menghindari render ulang SELURUH `index()` (daftar kolektor, pelanggan
     * belum di-assign, dst) setiap kali event realtime masuk.
     */
    private function computeTechnicianRows(Request $request): Collection
    {
        $technicianStatuses = $this->balance->technicianSettlementStatus($request->user())->keyBy(fn (array $row) => $row['user']->id);

        $technicians = User::query()
            ->technicianPayers()
            ->orderBy('name')
            ->get()
            ->filter(function (User $technician) use ($request) {
                if (! $this->balance->isVisibleTo($technician, $request->user())) {
                    return false;
                }

                if ($this->access->hasAllPopAccess($request->user()) || $this->access->hasAllPopAccess($technician)) {
                    return true;
                }

                return array_intersect(
                    $this->access->getAllowedPopIds($technician),
                    $this->access->getAllowedPopIds($request->user())
                ) !== [];
            });

        $newDepositCounts = $this->seenDeposits->unseenCounts($request->user(), $technicians->pluck('id')->all());

        return $technicians
            ->map(fn (User $technician) => [
                'user' => $technician,
                'balance' => $technicianStatuses->get($technician->id)['balance'] ?? 0,
                'overdue' => $technicianStatuses->get($technician->id)['overdue'] ?? false,
                'new_deposits' => $newDepositCounts[$technician->id] ?? 0,
            ])
            // Sama dengan daftar kolektor: setoran baru di atas.
            ->sortByDesc('new_deposits')
            ->values();
    }

    /**
     * Endpoint sempit buat live-refresh (dengar CollectorDepositUpdated/
     * CollectorActivityUpdated/CashDepositUpdated di
     * partials/collector-realtime.blade.php) — TIDAK merender seluruh
     * `index()`. Cuma 2 container yang didokumentasikan sebagai sumber
     * 48.994 model terhidrasi: kartu "Kas Anda" (`AdminCashBalanceService::
     * tunaiBelumDisetor()`) & daftar status teknisi
     * (`CollectorBalanceService::technicianSettlementStatus()`). Container
     * LAIN di `live-content` (daftar kolektor, pelanggan belum di-assign,
     * riwayat setoran, form filter) TIDAK ikut live-refresh lagi setelah
     * ini — dulu semuanya ikut tertambal lewat `fetch(window.location.href)`
     * penuh (satu id `live-content` membungkus semua), sekarang HANYA 2
     * container ini. Scope sengaja dipersempit ke yang terbukti mahal dari
     * analisa, bukan menyamai seluruh `live-content` (di luar anggaran sesi
     * ini) — lihat ledger Task 6 kalau mau memperluas lagi.
     */
    public function summaryPanel(Request $request): Response
    {
        $user = $request->user();

        $kasTunai = $this->cash->tunaiBelumDisetor($user);
        $kasNonTunai = $this->cash->nonTunaiRekap($user);
        $kasSelisih = $this->cash->selisihTerbuka($user);
        $kasSumberCount = $this->cash->unsettledCollectorDepositsQuery($user)->count()
            + $this->cash->unsettledManualPaymentsQuery($user)->count();
        $kasIdempotencyKey = (string) str()->uuid();

        $technicianRows = $this->computeTechnicianRows($request);

        $kasPanel = view('partials.admin-cash-balance-card', [
            'tunai' => $kasTunai,
            'nonTunai' => $kasNonTunai,
            'selisihTerbuka' => $kasSelisih,
            'ringkas' => true,
            'dapatSetor' => true,
            'sumberCount' => $kasSumberCount,
            'idempotencyKey' => $kasIdempotencyKey,
        ])->render();

        return response(
            '<div id="kas-admin-panel">'.$kasPanel.'</div>'
            .view('collector-worksheet.partials._technician-rows', ['technicianRows' => $technicianRows])->render()
        );
    }

    public function showTechnician(Request $request, User $technician): View
    {
        abort_unless($technician->isTechnicianPayer(), 404);
        abort_unless(
            $this->balance->isVisibleTo($technician, $request->user()),
            403,
            'Posisi kas teknisi ini memuat Region di luar scope Anda.'
        );

        $tab = in_array($request->query('tab'), ['pembayaran', 'sudah_bayar', 'setor', 'riwayat_pembayaran'], true)
            ? $request->query('tab')
            : 'pembayaran';

        // Badge "setoran baru" di tab Setor — ditandai terlihat SEBELUM
        // dihitung, supaya badge di tab yang sedang dibuka langsung hilang.
        if ($tab === 'setor') {
            $this->seenDeposits->markSeen($request->user(), $technician);
        }
        $newDepositCount = $this->seenDeposits->unseenCount($request->user(), $technician);

        $invoiceSearch = LikeSearch::sanitize((string) $request->query('invoice_search', ''));
        $invoices = Invoice::query()
            ->applyUserScope($request->user())
            ->applyUserScope($technician)
            ->whereIn('invoice_status', CollectorWorklistService::OUTSTANDING_STATUSES)
            ->where('billing_period', '<=', now()->format('Y-m'))
            ->when(mb_strlen($invoiceSearch) < 3, fn ($query) => $query->whereRaw('1 = 0'))
            ->when(mb_strlen($invoiceSearch) >= 3, fn ($query) => $query->where(function ($match) use ($invoiceSearch) {
                $match->where('invoice_number', 'like', "%{$invoiceSearch}%")
                    ->orWhereHas('customer', fn ($customer) => $customer
                        ->where('full_name', 'like', "%{$invoiceSearch}%")
                        ->orWhere('cid', 'like', "%{$invoiceSearch}%")
                        ->orWhere('customer_code', 'like', "%{$invoiceSearch}%"));
            }))
            ->with('customer')
            ->orderBy('customer_id')
            ->orderBy('due_date')
            ->orderBy('id')
            ->paginate(150, ['*'], 'invoice_page')
            ->withQueryString();
        $bankAccounts = BankAccount::activeOptions();
        $customerBalances = app(CustomerBalanceService::class)->balancesForCustomers(
            collect($invoices->items())->pluck('customer_id')->all()
        );

        $balance = $this->balance->balance($technician);
        $outstandingShortfall = $this->balance->outstandingShortfall($technician);
        $openShortfallDeposits = $this->balance->openShortfallDeposits($technician);
        $unsettledCount = $this->balance->unsettledPaymentsQuery($technician)->count();
        $unsettledPayments = $tab === 'sudah_bayar'
            ? $this->balance->unsettledPaymentsQuery($technician)
                ->with(['customer:id,full_name,cid,customer_code', 'invoice:id,invoice_number,billing_period'])
                ->orderByDesc('id')
                ->paginate(50, ['*'], 'payment_page')
                ->withQueryString()
            : null;
        $deposits = $tab === 'setor'
            ? CollectorDeposit::query()
                ->where('collector_id', $technician->id)
                ->with([
                    'payments' => fn ($query) => $query
                        ->where('payment_status', PaymentStatus::VALID->value)
                        ->with('customer:id,full_name,cid,customer_code'),
                    'verifier:id,name',
                    'settlesDeposit:id,deposit_number',
                ])
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')
                ->paginate(25, ['*'], 'deposit_page')
                ->withQueryString()
            : null;
        $paymentHistory = $tab === 'riwayat_pembayaran'
            ? Payment::query()
                ->applyUserScope($request->user())
                ->where('collected_by', $technician->id)
                ->where('collected_by_role', CollectorRole::TEKNISI->value)
                ->with([
                    'customer:id,full_name,cid,customer_code',
                    'invoice:id,invoice_number,billing_period',
                    'collectorDeposit:id,deposit_number,status',
                ])
                ->orderByDesc('id')
                ->paginate(50, ['*'], 'history_page')
                ->withQueryString()
            : null;

        return view('collector-worksheet.technician', compact(
            'technician',
            'tab',
            'unsettledCount',
            'paymentHistory',
            'invoiceSearch',
            'invoices',
            'bankAccounts',
            'customerBalances',
            'balance',
            'outstandingShortfall',
            'openShortfallDeposits',
            'unsettledPayments',
            'deposits',
            'newDepositCount',
        ));
    }

    public function show(Request $request, User $collector): View
    {
        $this->authorizeCollector($collector);

        // Gerbang Region halaman kas kolektor.
        //
        // `authorizeCollector()` cuma memastikan targetnya memang kolektor â€”
        // itu tidak menghalangi admin region A membuka kolektor region B dan
        // membaca saldo, riwayat setoran, catatan verifikasi, sampai alasan
        // hapus buku. Semua query lain di halaman ini sudah ber-scope, jadi
        // ketiadaan gerbang di sini adalah kelupaan, bukan desain.
        //
        // All-or-nothing, bukan "saring yang boleh": halaman ini menyajikan
        // ANGKA TOTAL. Total yang diam-diam disaring bukan menyembunyikan
        // baris â€” ia berbohong, dan admin menghitung uang fisik dengan
        // patokan yang salah.
        abort_unless(
            $this->balance->isVisibleTo($collector, $request->user()),
            403,
            'Kolektor ini menagih di Region di luar scope Anda. Posisi kasnya hanya boleh dibuka admin yang membawahi seluruh Region-nya.'
        );

        $tab = in_array($request->query('tab'), ['assign', 'setoran', 'kunjungan', 'kwitansi', 'sudah_bayar'], true)
            ? $request->query('tab')
            : 'pembayaran';

        // Badge "setoran baru" di tab Setoran — lihat showTechnician().
        if ($tab === 'setoran') {
            $this->seenDeposits->markSeen($request->user(), $collector);
        }
        $newDepositCount = $this->seenDeposits->unseenCount($request->user(), $collector);

        // Sumbu DOKUMEN â€” sengaja tidak menyentuh status setoran (Â§13.2).
        // Yang belum tercocokkan sengaja ikut ditampilkan: berkas tanpa pemilik
        // adalah pekerjaan yang tertinggal, bukan sesuatu yang boleh hilang
        // diam-diam dari layar admin.
        // Berkas TERCOCOKKAN â†’ disaring Region scope seperti query lain.
        // Berkas BELUM tercocokkan â†’ belum punya `pop_id` sehingga tak bisa
        // di-scope; yang dipakai sebagai gantinya adalah kepemilikan unggahan.
        // Tanpa pembatas itu, panel ini membeberkan SELURUH kwitansi yatim di
        // sistem â€” nama berkas, pengunggah, nomor yang terbaca â€” ke tiap admin,
        // lintas region.
        $viewer = $request->user();

        // Aturan aksesnya tinggal di PaymentReceipt::scopeForWorksheet() â€”
        // dipakai bersama endpoint progres (PaymentReceiptController::progress)
        // supaya daftar dan penghitungnya tak pernah menyimpang.
        $receipts = PaymentReceipt::query()
            ->forWorksheet($collector, $viewer)
            ->with(['payment.customer:id,full_name', 'uploader:id,name', 'matcher:id,name'])
            ->orderByRaw("CASE WHEN status = 'matched' THEN 1 ELSE 0 END")
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'receipt_page')
            ->withQueryString();

        // Kandidat pencocokan manual: pembayaran kolektor ini yang belum punya
        // kwitansi. Dibatasi supaya admin tidak memilih dari ribuan baris.
        // Kandidat cetak = PEMBAYARAN, bukan tagihan. Satu baris di sini
        // artinya uangnya sudah diterima dan tercatat; pelanggan yang belum
        // bayar tak punya baris payment sehingga mustahil ikut tercetak.
        //
        // `payment_status` WAJIB disaring: pembayaran yang DITOLAK (uang tak
        // pernah sampai kantor) tak boleh dicetak kwitansinya â€” kertas resmi
        // yang menyatakan pelanggan sudah bayar untuk uang yang kantor sendiri
        // sudah tolak adalah dokumen yang melawan catatannya sendiri.
        //
        // Syarat KETIGA (keputusan user 2026-08-08): setorannya harus sudah
        // DIPERIKSA KANTOR. Kwitansi adalah dokumen kantor, bukan sesuatu yang
        // terbit di lapangan â€” selama uangnya masih di tas kolektor, kantor
        // belum punya dasar menerbitkan bukti apa pun.
        //
        // Yang dipakai `isVerified()`, bukan "harus TERVERIFIKASI": setoran
        // yang berakhir Kurang Setor pun sudah selesai diperiksa. Pelanggan
        // yang membayar penuh tidak boleh kehilangan kwitansinya cuma karena
        // kolektor kurang menyetor â€” itu urusan kantor dengan kolektor, bukan
        // urusan pelanggan.
        $receiptCandidates = Payment::query()
            ->applyUserScope()
            ->where('payment_status', PaymentStatus::VALID->value)
            // Aturan bersama dengan endpoint cetak — termasuk tagihan agent.
            ->receiptPrintableFor($collector)
            ->whereDoesntHave('receipts')
            ->with('customer:id,full_name')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        // Laporan aging kunjungan â€” bukan sekadar riwayat. Yang dicari admin
        // di sini adalah POLA: pelanggan yang berulang kali "tidak ada orang"
        // sementara tunggakannya menua. Satu baris belum tentu berarti apa-apa
        // (Â§12); yang layak diaudit adalah pengulangannya.
        $aging = $this->visits->agingFor($collector)->paginate(25, ['*'], 'aging_page')->withQueryString();
        $visitHistory = $this->visits->historyFor($collector)->paginate(25, ['*'], 'visit_page')->withQueryString();

        // Dua angka uang kolektor, sengaja dipisah dan tak pernah dijumlahkan
        // (Â§11.2): saldo di tangan vs kewajiban kurang setor.
        $balance = $this->balance->balance($collector);
        $unsettledCount = $this->balance->unsettledPaymentsQuery($collector)->count();
        $outstandingShortfall = $this->balance->outstandingShortfall($collector);
        $openShortfallDeposits = $this->balance->openShortfallDeposits($collector);

        // `payments.customer` dimuat di sini supaya tab Setoran bisa menampilkan
        // "pelanggan yang bayar" per setoran tanpa N+1 â€” sebelumnya cuma
        // hitungan jumlah transaksi yang muncul, baris pelanggannya sendiri
        // tak pernah ditarik.
        $deposits = CollectorDeposit::query()
            ->where('collector_id', $collector->id)
            // `forwardedAgentDeposits.*` — rincian per sumber: setoran
            // kolektor bisa membawa setoran agent (rancangan-agent-penagih §6.5).
            ->with([
                'payments.customer:id,full_name', 'verifier', 'settlesDeposit',
                'forwardedAgentDeposits.payments.customer:id,full_name', 'forwardedAgentDeposits.collector:id,name',
            ])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'deposit_page')
            ->withQueryString();

        // Pandangan ADMIN: seluruh tunggakan kolektor ini, tanpa filter jendela
        // jatuh tempo. Admin bukan pengetuk pintu â€” dia butuh gambaran penuh
        // buat cross check. Jendela tagih cuma berlaku di Worklist Kolektor
        // (CollectorWorklistService::dueInvoices(), Â§10).
        //
        // `invoice_search` dipisah dari `search` (tab Atur Pelanggan) meski
        // sama-sama cari nama/kode/CID â€” satu kolektor bisa punya ratusan
        // tunggakan sekaligus, dan tanpa param sendiri, filter tab Pembayaran
        // ikut kepencet begitu admin pindah ke tab lain lewat query string yang
        // sama.
        $invoiceSearch = trim((string) $request->query('invoice_search', ''));
        $invoices = $this->worklist
            ->outstandingInvoices($collector, search: $invoiceSearch !== '' ? $invoiceSearch : null)
            ->paginate(150, ['*'], 'invoice_page')
            ->withQueryString();

        // Tab TERSENDIRI "Sudah Bayar" â€” rincian di balik angka "Saldo Belum
        // Disetor" di kartu profil, persis isi setoran yang akan terbentuk
        // kalau admin menekan "Setor Atas Nama Kolektor" sekarang. SENGAJA
        // dipisah dari tab Pembayaran (yang isinya tagihan BELUM dibayar) â€”
        // dua sumbu berbeda (belum ditagih vs sudah ditagih tapi belum
        // disetor) numpuk di satu tab bikin admin susah bedain mana yang
        // masih perlu ditagih dan mana yang tinggal disetor.
        $unsettledPayments = $tab === 'sudah_bayar'
            ? $this->balance->unsettledPaymentsQuery($collector)
                ->with(['customer:id,full_name,cid,customer_code', 'invoice:id,billing_period'])
                ->orderByDesc('id')
                ->paginate(50, ['*'], 'unsettled_page')
                ->withQueryString()
            : null;

        $assignedCustomers = Customer::query()
            ->applyUserScope()
            ->where('collector_id', $collector->id)
            ->with('pop')
            ->orderBy('full_name')
            ->paginate(50, ['*'], 'assigned_page')
            ->withQueryString();

        $search = LikeSearch::sanitize((string) $request->query('search', ''));
        $searchResults = null;
        if ($tab === 'assign' && $search !== '') {
            $searchResults = Customer::query()
                ->applyUserScope()
                ->where(function ($q) use ($collector) {
                    $q->whereNull('collector_id')
                        ->orWhere('collector_id', '!=', $collector->id);
                })
                ->where(function ($q) use ($search) {
                    $q->where('full_name', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%")
                        ->orWhere('cid', 'like', "%{$search}%");
                })
                ->with(['pop', 'collector'])
                ->orderBy('full_name')
                ->paginate(50, ['*'], 'search_page')
                ->withQueryString();
        }

        // Agent-agent kolektor ini + uang yang mereka pegang — pemantauan
        // admin, dan pintu masuk assign pelanggan ke agent sebagai cadangan
        // kalau kolektornya kesulitan (rancangan-agent-penagih.md §6.3, U5).
        $agents = $tab === 'assign'
            ? $collector->agents()->orderBy('name')->get()->map(fn (User $agent) => [
                'user' => $agent,
                'balance' => $this->balance->balance($agent),
                'shortfall' => $this->balance->outstandingShortfall($agent),
                'customers' => Customer::where('collecting_agent_id', $agent->id)->count(),
            ])
            : collect();

        $activityChannels = $this->activityChannels($viewer);

        $bankAccounts = BankAccount::activeOptions();
        $customerBalances = app(CustomerBalanceService::class)->balancesForCustomers(
            collect($invoices->items())->pluck('customer_id')->all()
        );

        return view('collector-worksheet.show', compact(
            'collector', 'tab', 'invoices', 'invoiceSearch', 'unsettledPayments', 'unsettledCount', 'assignedCustomers', 'search', 'searchResults',
            'deposits', 'balance', 'outstandingShortfall', 'openShortfallDeposits',
            'aging', 'visitHistory', 'receipts', 'receiptCandidates', 'activityChannels', 'bankAccounts', 'customerBalances', 'agents',
            'newDepositCount',
        ));
    }

    /**
     * Assign banyak pelanggan sekaligus ke seorang kolektor.
     *
     * Dua jalur masuk, SATU method dan satu blok guard:
     *   - tab Atur Pelanggan â†’ kolektor dari route `{collector}`, sudah tetap
     *     dari halamannya;
     *   - panel index â†’ kolektor dari `collector_id` di body, karena di sana
     *     tujuannya baru dipilih lewat dropdown.
     *
     * Versi body SENGAJA ditambahkan (2026-08-08). Sebelumnya panel index
     * menyusun URL tujuan di klien lewat Alpine (`:action`), dan Alpine dimuat
     * dari CDN â€” begitu CDN tak termuat, `form.action` jatuh ke URL halaman
     * sendiri dan assign diam-diam gagal tanpa pesan apa pun. Target POST aksi
     * yang mengubah data tidak boleh bergantung skrip pihak ketiga.
     *
     * Yang TIDAK boleh: menyalin guard Region ke method kedua. Dua jalur tulis
     * dengan dua salinan guard adalah cara tercepat salah satunya ketinggalan.
     */
    public function assign(Request $request, ?User $collector = null): RedirectResponse
    {
        $validated = $request->validate([
            // Wajib HANYA kalau kolektornya tak datang dari route parameter
            // (panel index memilih tujuan lewat dropdown).
            'collector_id' => [$collector ? 'nullable' : 'required', 'integer', 'exists:users,id'],
            'customer_ids' => 'required|array|min:1',
            'customer_ids.*' => 'integer|exists:customers,id',
        ], [
            'collector_id.required' => 'Pilih kolektor tujuan dulu.',
            'customer_ids.required' => 'Centang minimal satu pelanggan.',
        ]);

        $collector ??= User::findOrFail($validated['collector_id']);

        $this->authorizeCollector($collector);

        $redirectTo = $request->input('redirect_to') === 'index'
            ? route('collector-worksheet.index')
            : route('collector-worksheet.show', ['collector' => $collector->id, 'tab' => 'assign']);

        $customers = Customer::query()
            ->applyUserScope()
            ->whereIn('id', $validated['customer_ids'])
            ->get();

        if ($customers->isEmpty()) {
            return redirect($redirectTo)
                ->withErrors(['customer_ids' => 'Tidak ada pelanggan valid dalam scope Anda yang dipilih.']);
        }

        // Guard 2: Region tiap pelanggan wajib masuk scope kolektor.
        $accessService = app(EffectiveAccessService::class);
        $hasAllPop = $accessService->hasAllPopAccess($collector);
        $allowedPopIds = $hasAllPop ? [] : $accessService->getAllowedPopIds($collector);

        $outOfScope = $customers->filter(function (Customer $customer) use ($hasAllPop, $allowedPopIds) {
            if ($hasAllPop) {
                return false;
            }

            return ! in_array($customer->pop_id, $allowedPopIds, true);
        });

        if ($outOfScope->isNotEmpty()) {
            $names = $outOfScope->pluck('full_name')->implode(', ');

            return redirect($redirectTo)
                ->withErrors([
                    'customer_ids' => "Kolektor {$collector->name} tak punya akses Region untuk: {$names}. Assign dibatalkan untuk seluruh batch.",
                ]);
        }

        foreach ($customers as $customer) {
            $customer->update(['collector_id' => $collector->id]);
        }

        $this->kabariPerubahanRute(
            $collector,
            (int) $customers->first()->pop_id,
            'pelanggan_diassign',
            $customers->count(),
            $customers->count() === 1 ? $customers->first()->full_name : null,
        );

        return redirect($redirectTo)
            ->with('success', "{$customers->count()} pelanggan berhasil di-assign ke kolektor {$collector->name}.");
    }

    /**
     * Lepas SATU pelanggan dari kolektor ini (collector_id â†’ null).
     */
    public function release(User $collector, Customer $customer): RedirectResponse
    {
        $this->authorizeCollector($collector);

        abort_unless(
            Customer::query()->applyUserScope()->whereKey($customer->id)->exists(),
            403,
            'Anda tidak memiliki akses ke pelanggan Region ini.'
        );

        if ((int) $customer->collector_id !== $collector->id) {
            return redirect()
                ->route('collector-worksheet.show', ['collector' => $collector->id, 'tab' => 'assign'])
                ->withErrors(['customer_ids' => 'Pelanggan ini sudah bukan tanggung jawab kolektor ini.']);
        }

        $popId = (int) $customer->pop_id;

        $customer->update(['collector_id' => null]);

        $this->kabariPerubahanRute($collector, $popId, 'pelanggan_dilepas', 1, $customer->full_name);

        return redirect()
            ->route('collector-worksheet.show', ['collector' => $collector->id, 'tab' => 'assign'])
            ->with('success', "{$customer->full_name} dilepas dari kolektor {$collector->name}.");
    }

    /**
     * Beri tahu kolektor bahwa rutenya berubah â€” notifikasi + siaran realtime.
     *
     * Sebelum ini assign/lepas TIDAK memberi tahu siapa pun. Kolektor baru tahu
     * saat kebetulan membuka Worklist, dan pelanggan yang dilepas SESUDAH dia
     * berangkat berarti dia menagih orang yang bukan lagi tanggungannya â€”
     * kunjungan sia-sia, dan kalau uangnya terlanjur diterima, uang yang tak
     * punya tempat mendarat di sistem.
     *
     * Kegagalan mengabari tidak boleh membatalkan perubahan rute yang sudah
     * tersimpan â€” pola sama dengan `CollectorDepositService::safelyNotify()`.
     */
    private function kabariPerubahanRute(User $collector, int $popId, string $aksi, int $jumlah, ?string $namaPelanggan): void
    {
        $diassign = $aksi === 'pelanggan_diassign';

        $pesan = $namaPelanggan !== null
            ? ($diassign
                ? "{$namaPelanggan} masuk ke rute penagihan Anda."
                : "{$namaPelanggan} dikeluarkan dari rute penagihan Anda â€” jangan ditagih lagi.")
            : ($diassign
                ? "{$jumlah} pelanggan masuk ke rute penagihan Anda."
                : "{$jumlah} pelanggan dikeluarkan dari rute penagihan Anda.");

        try {
            $collector->notify(new AppNotification(
                title: $diassign ? 'Rute bertambah' : 'Rute berkurang',
                message: $pesan,
                actionUrl: route('collector-worklist.index', [], false),
                type: $diassign ? NotificationType::INFO : NotificationType::WARNING
            ));
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            CollectorActivityUpdated::dispatch($collector, $popId, $aksi, $jumlah, 0.0, $namaPelanggan);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function authorizeCollector(User $collector): void
    {
        abort_unless($collector->isCollector(), 404, 'User ini bukan kolektor.');
    }
}
