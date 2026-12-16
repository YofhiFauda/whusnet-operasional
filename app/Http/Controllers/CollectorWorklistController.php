<?php

namespace App\Http\Controllers;

use App\Enums\DepositStatus;
use App\Models\BankAccount;
use App\Models\CollectorDeposit;
use App\Models\CollectorVisit;
use App\Services\CollectorBalanceService;
use App\Services\CollectorWorklistService;
use App\Services\CustomerBalanceService;
use App\Support\LikeSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Worklist Kolektor — "siapa yang harus saya datangi hari ini, dan berapa".
 *
 * Sejak kolektor-2.0 halaman ini TIDAK LAGI read-only: kolektor mencatat
 * sendiri pembayaran yang dia terima, 1-by-1 maupun massal (§8 revisi atas
 * §B-8 no. 4 dokumen lama). Yang tetap: dia tak punya `payments.create`, tak
 * bisa membuka halaman admin, dan tak bisa menyentuh pelanggan di luar
 * `collector_id`-nya sendiri.
 *
 * Dua batasan query yang dua-duanya wajib, bukan salah satu:
 *   - `collector_id = auth()->id()` — pelanggan tanggung jawabnya;
 *   - `applyUserScope()` (di dalam service) — Region scope efektifnya SEKARANG.
 * Assign yang benar menjamin keduanya sejalan, tapi scope Region bisa dipersempit
 * belakangan (kolektor dipindah region) tanpa assign lamanya dibersihkan —
 * tanpa lapis kedua, pelanggan di luar region barunya tetap muncul.
 *
 * docs/plan/kolektor/analisa-alur-kolektor-2.0.md §9, §10, §14.2.
 */
class CollectorWorklistController extends Controller
{
    public function __construct(
        private readonly CollectorWorklistService $worklist,
        private readonly CollectorBalanceService $balance,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $collector = $request->user();

        // Teknisi (termasuk PIC gudang) TIDAK punya worklist kolektor. Pelanggan
        // teknisi tidak di-assign admin, jadi worklist ini (yang berbasis
        // assignment) tidak pernah relevan buat mereka. Teknisi dikirim ke
        // halaman Catat Pembayaran yang mencari pelanggan dalam Region scope-nya.
        if ($collector->isTechnicianPayer()) {
            return redirect()->route('technician-payments.index');
        }

        // Dua tab: `tagihan` (default, siapa yang perlu didatangi) dan
        // `bayar` (siapa yang SUDAH bayar dan uangnya sedang menunggu
        // disetor). Kolektor sering perlu cross check sendiri sebelum
        // menekan "Setor ke Admin" — nama & nominal siapa saja yang bakal
        // ikut ke setoran itu, bukan cuma total saldonya.
        $tab = $request->query('tab') === 'bayar' ? 'bayar' : 'tagihan';

        $search = LikeSearch::sanitize((string) $request->query('search', ''));

        $query = $this->worklist->dueInvoices($collector, $collector);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('full_name', 'like', "%{$search}%")
                            ->orWhere('cid', 'like', "%{$search}%")
                            ->orWhere('customer_code', 'like', "%{$search}%");
                    });
            });
        }

        $invoices = $query
            ->paginate(150)
            ->withQueryString();

        // Diurutkan per pelanggan (di service) supaya tagihan pelanggan yang
        // sama berdempet: sekali datang, seluruh tunggakannya selesai — bukan
        // daftar invoice acak yang memaksa kolektor bolak-balik (§10 no. 2).
        // Kolektor & agent sama-sama penagih Worklist (rancangan-agent-penagih.md §6.1).
        $canPay = $collector->hasPermission('kolektor.pay') && $collector->isFieldCollector();
        // Agent ikut — setorannya ke kolektor induk (CollectorDepositService::submit).
        $canDeposit = $collector->hasPermission('kolektor.deposit') && $collector->isFieldCollector();
        $depositTarget = $collector->isAgent() ? 'Kolektor' : 'Admin';

        // Saldo = Σ pembayaran yang belum ikut setoran. Angka TURUNAN, bukan
        // kolom — lihat CollectorBalanceService.
        $balance = $this->balance->balance($collector);
        $unsettledCount = $this->balance->unsettledPaymentsQuery($collector)->count();
        // Setoran agent yang sudah dihitung & ikut terbawa setoran berikutnya —
        // bagian saldo yang bukan pembayaran kolektor sendiri.
        $agentDepositCount = $collector->isAgent() ? 0 : $this->balance->unforwardedAgentDepositsQuery($collector)->count();
        $outstandingShortfall = $this->balance->outstandingShortfall($collector);

        // Pelanggan yang bisa dicatat kunjungannya = yang muncul di worklist
        // hari ini. Diambil dari halaman yang sama supaya kolektor tak bisa
        // mencatat kunjungan ke pelanggan yang bahkan tidak dia datangi.
        $visitCandidates = $invoices->getCollection()
            ->map(fn ($invoice) => $invoice->customer)
            ->filter()
            ->unique('id')
            ->sortBy('full_name')
            ->values();

        $canLogVisit = $collector->hasPermission('kolektor.visit') && $collector->isFieldCollector();

        $todayVisits = CollectorVisit::query()
            ->where('collector_id', $collector->id)
            ->whereDate('visited_at', now()->toDateString())
            ->with('customer:id,full_name')
            ->orderByDesc('id')
            ->get();

        $pendingDeposits = CollectorDeposit::query()
            ->where('collector_id', $collector->id)
            ->whereIn('status', [DepositStatus::MENUNGGU_VERIFIKASI->value, DepositStatus::SELISIH->value])
            ->orderByDesc('submitted_at')
            ->get();

        // Rincian tab "Sudah Bayar" — daftar PAYMENT (bukan invoice) yang
        // belum ikut setoran mana pun. Ini persis isi setoran yang akan
        // terbentuk kalau tombol "Setor ke Admin" ditekan SEKARANG — kolektor
        // berhak tahu siapa saja & berapa sebelum menyerahkan uangnya.
        $unsettledPayments = $tab === 'bayar'
            ? $this->balance->unsettledPaymentsQuery($collector)
                ->with(['customer:id,full_name,cid,customer_code', 'invoice:id,billing_period'])
                ->orderByDesc('id')
                ->paginate(50, ['*'], 'unsettled_page')
                ->withQueryString()
            : null;

        $bankAccounts = BankAccount::activeOptions();
        $customerBalances = app(CustomerBalanceService::class)->balancesForCustomers(
            collect($invoices->items())->pluck('customer_id')->all()
        );

        return view('collector-worklist.index', compact(
            'tab', 'invoices', 'canPay', 'canDeposit', 'depositTarget', 'canLogVisit',
            'balance', 'unsettledCount', 'agentDepositCount', 'outstandingShortfall', 'pendingDeposits',
            'unsettledPayments', 'visitCandidates', 'todayVisits', 'search', 'bankAccounts', 'customerBalances',
        ));
    }
}
