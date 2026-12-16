<?php

namespace App\Http\Controllers;

use App\Enums\DepositStatus;
use App\Enums\PaymentStatus;
use App\Models\CollectorDeposit;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\User;
use App\Services\AgentAssignmentService;
use App\Services\CollectorBalanceService;
use App\Services\CollectorDepositSeenService;
use App\Services\CollectorVisitService;
use App\Services\CollectorWorklistService;
use App\Services\EffectiveAccessService;
use App\Services\PaymentRejectionService;
use App\Support\LikeSearch;
use App\Support\ReasonValidationRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * Worksheet Agent — halaman KOLEKTOR atas agent-agentnya
 * (docs/plan/kolektor/rancangan-agent-penagih.md §6.2).
 *
 * Admin ikut memakai halaman ini sebagai cadangan (keputusan user U5) —
 * dibuka dari Detail Kolektor tab Atur Pelanggan. Satu halaman untuk dua
 * audiens supaya assign agent hanya punya SATU jalur tampilan dan satu guard
 * (AgentAssignmentService).
 */
class AgentWorksheetController extends Controller
{
    public function __construct(
        private readonly AgentAssignmentService $assignments,
        private readonly CollectorBalanceService $balance,
        private readonly CollectorWorklistService $worklist,
        private readonly CollectorVisitService $visits,
        private readonly EffectiveAccessService $access,
        private readonly CollectorDepositSeenService $seenDeposits,
    ) {}

    public function index(Request $request): View
    {
        $viewer = $request->user();
        $isKolektor = $viewer->isCollector();

        // Admin/owner/pop_admin ikut mendapat daftar (bukan cuma lewat Detail
        // Kolektor) — syaratnya sama dengan authorizeViewer() di show(), supaya
        // daftar tak menampilkan agent yang halamannya akan menolak dibuka.
        abort_unless($isKolektor || $viewer->hasPermission('collector_worksheet.view'), 403, 'Worksheet Agent hanya untuk kolektor dan admin.');

        $agentUsers = $isKolektor
            ? $viewer->agents()->orderBy('name')->get()
            : $this->balance->agentsVisibleTo($viewer);

        $newDepositCounts = $this->seenDeposits->unseenCounts($viewer, $agentUsers->pluck('id')->all());

        $agents = $agentUsers->map(fn (User $agent) => [
            'user' => $agent,
            'parent' => $agent->parentCollector,
            'balance' => $this->balance->balance($agent),
            'shortfall' => $this->balance->outstandingShortfall($agent),
            'customers' => Customer::where('collecting_agent_id', $agent->id)->count(),
            // Setoran agent selalu ditujukan ke kolektor induknya; untuk admin
            // yang dihitung tetap antrean milik induk itu.
            'pending' => CollectorDeposit::where('collector_id', $agent->id)
                ->where('recipient_id', $isKolektor ? $viewer->id : $agent->parent_collector_id)
                ->where('status', DepositStatus::MENUNGGU_VERIFIKASI->value)
                ->count(),
            'new_deposits' => $newDepositCounts[$agent->id] ?? 0,
        ]);

        // "Pelanggan belum dibagikan" cuma bermakna untuk kolektor sendiri.
        $unassignedCount = $isKolektor
            ? Customer::query()
                ->applyUserScope($viewer)
                ->where('collector_id', $viewer->id)
                ->whereNull('collecting_agent_id')
                ->count()
            : null;

        $activityChannels = $this->activityChannels($viewer);

        return view('agent-worksheet.index', compact('isKolektor', 'agents', 'unassignedCount', 'activityChannels'));
    }

    public function show(Request $request, User $agent): View
    {
        $this->authorizeViewer($request->user(), $agent);

        $tab = in_array($request->query('tab'), ['sudah_bayar', 'setoran', 'kunjungan', 'assign'], true) ? $request->query('tab') : 'pembayaran';
        $kolektor = $agent->parentCollector;

        // Badge "setoran baru" di tab Setoran — ditandai terlihat SEBELUM
        // dihitung, supaya badge di tab yang sedang dibuka langsung hilang.
        if ($tab === 'setoran') {
            $this->seenDeposits->markSeen($request->user(), $agent);
        }
        $newDepositCount = $this->seenDeposits->unseenCount($request->user(), $agent);

        $invoices = $tab === 'pembayaran'
            ? $this->worklist->outstandingInvoices($agent)->paginate(100, ['*'], 'invoice_page')->withQueryString()
            : null;

        $aging = $tab === 'kunjungan'
            ? $this->visits->agingFor($agent)->paginate(25, ['*'], 'aging_page')->withQueryString()
            : null;

        $assignedCustomers = Customer::query()
            ->applyUserScope()
            ->where('collecting_agent_id', $agent->id)
            ->with('pop')
            ->orderBy('full_name')
            ->paginate(50, ['*'], 'assigned_page')
            ->withQueryString();

        // Kandidat assign = pelanggan kolektor induk yang BELUM dibagikan ke
        // agent mana pun. Pelanggan milik agent lain sengaja tak ditawarkan:
        // memindah antar-agent = lepas dulu, supaya tak ada yang berpindah
        // tanpa disadari agent lamanya.
        $search = LikeSearch::sanitize((string) $request->query('search', ''));
        $candidates = $tab === 'assign'
            ? Customer::query()
                ->applyUserScope()
                ->where('collector_id', $agent->parent_collector_id)
                ->whereNull('collecting_agent_id')
                ->when($search !== '', fn ($q) => $q->where(fn ($inner) => $inner
                    ->where('full_name', 'like', "%{$search}%")
                    ->orWhere('customer_code', 'like', "%{$search}%")
                    ->orWhere('cid', 'like', "%{$search}%")))
                ->with('pop')
                ->orderBy('full_name')
                ->paginate(50, ['*'], 'candidate_page')
                ->withQueryString()
            : null;

        // Pembayaran agent yang MASIH bisa dikoreksi kolektor: belum disetor,
        // atau setorannya belum ia hitung. Sesudah dihitung, koreksinya lewat
        // "batalkan verifikasi" — aturan yang sama dengan PaymentRejectionService.
        $correctablePayments = $tab === 'sudah_bayar'
            ? Payment::query()
                ->where('collected_by', $agent->id)
                ->where('payment_status', PaymentStatus::VALID->value)
                ->where(fn ($q) => $q->whereNull('collector_deposit_id')
                    ->orWhereHas('collectorDeposit', fn ($d) => $d->where('status', DepositStatus::MENUNGGU_VERIFIKASI->value)))
                ->with(['customer:id,full_name', 'invoice:id,invoice_number,billing_period', 'collectorDeposit:id,deposit_number,status'])
                ->orderByDesc('id')
                ->paginate(50, ['*'], 'payment_page')
                ->withQueryString()
            : null;

        $deposits = $tab === 'setoran'
            ? CollectorDeposit::query()
                ->where('collector_id', $agent->id)
                ->with(['payments.customer:id,full_name', 'verifier:id,name'])
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')
                ->paginate(25, ['*'], 'deposit_page')
                ->withQueryString()
            : null;

        $balance = $this->balance->balance($agent);
        $outstandingShortfall = $this->balance->outstandingShortfall($agent);
        $openShortfallDeposits = $this->balance->openShortfallDeposits($agent);
        $activityChannels = $this->activityChannels($request->user());

        // Setor atas nama agent: admin saja (collector_worksheet.deposit), dan
        // BUKAN kolektor induknya — dia penerima setoran itu sendiri.
        $canDepositForAgent = $request->user()->hasPermission('collector_worksheet.deposit')
            && (int) $agent->parent_collector_id !== $request->user()->id
            && $balance > 0;

        return view('agent-worksheet.show', compact(
            'agent', 'kolektor', 'tab', 'invoices', 'aging', 'assignedCustomers', 'candidates', 'search', 'balance', 'outstandingShortfall',
            'deposits', 'openShortfallDeposits', 'correctablePayments', 'activityChannels', 'canDepositForAgent', 'newDepositCount',
        ));
    }

    /**
     * Kanal realtime halaman ini. Kolektor cukup kanal pribadinya: setoran
     * agent (recipient) dan aktivitas agent (CollectorActivityUpdated →
     * induk) sudah dikirim ke sana. Admin mendengar kanal Region-nya, sama
     * dengan Worksheet Admin (CollectorWorksheetController::activityChannels()).
     *
     * @return array<int, string>
     */
    private function activityChannels(User $viewer): array
    {
        if ($viewer->isCollector()) {
            return ['App.Models.User.'.$viewer->id];
        }

        $popIds = $this->access->hasAllPopAccess($viewer)
            ? Pop::query()->pluck('id')->all()
            : $this->access->getAllowedPopIds($viewer);

        $channels = array_map(fn ($popId) => 'collector-activity.'.$popId, $popIds);
        $channels[] = 'App.Models.User.'.$viewer->id;

        return $channels;
    }

    /**
     * Kolektor mengembalikan pembayaran agentnya yang salah input
     * (rancangan-agent-penagih.md §7.1). Aturan kapan masih boleh =
     * PaymentRejectionService, sama persis dengan penolakan admin.
     */
    public function rejectPayment(Request $request, User $agent, Payment $payment): RedirectResponse
    {
        $viewer = $request->user();

        // Khusus kolektor induk. Admin menolak lewat halaman Pembayaran
        // (gerbang Region-nya sendiri) — jalur ini tak dibuka untuk admin supaya
        // tak ada pintu kedua tanpa guard Region.
        abort_unless($viewer->isCollector(), 403);
        $this->authorizeViewer($viewer, $agent);
        abort_unless((int) $payment->collected_by === $agent->id, 404, 'Pembayaran ini bukan milik agent ini.');

        $redirect = redirect()->route('agent-worksheet.show', ['agent' => $agent->id, 'tab' => 'sudah_bayar']);
        $rejection = app(PaymentRejectionService::class);

        try {
            $rejection->assertRejectable($payment);
        } catch (RuntimeException $e) {
            return $redirect->withErrors(['reject_reason' => $e->getMessage()]);
        }

        $validated = $request->validate([
            'reject_reason' => ReasonValidationRule::required(1000),
        ]);

        try {
            $rejection->reject($payment, $viewer, $validated['reject_reason']);
        } catch (RuntimeException $e) {
            return $redirect->withErrors(['reject_reason' => $e->getMessage()]);
        }

        return $redirect->with('success', "Pembayaran {$payment->payment_number} dikembalikan. Agent {$agent->name} sudah diberi tahu.");
    }

    public function assign(Request $request, User $agent): RedirectResponse
    {
        $this->authorizeViewer($request->user(), $agent);

        $validated = $request->validate([
            'customer_ids' => 'required|array|min:1',
            'customer_ids.*' => 'integer',
        ], ['customer_ids.required' => 'Centang minimal satu pelanggan.']);

        $redirect = redirect()->route('agent-worksheet.show', ['agent' => $agent->id, 'tab' => 'assign']);

        try {
            $customers = $this->assignments->assign($agent, $validated['customer_ids'], $request->user());
        } catch (ValidationException $e) {
            return $redirect->withErrors($e->errors());
        }

        return $redirect->with('success', "{$customers->count()} pelanggan di-assign ke agent {$agent->name}.");
    }

    public function release(Request $request, User $agent, Customer $customer): RedirectResponse
    {
        $this->authorizeViewer($request->user(), $agent);

        $redirect = redirect()->route('agent-worksheet.show', ['agent' => $agent->id, 'tab' => 'assign']);

        try {
            $this->assignments->release($agent, $customer, $request->user());
        } catch (ValidationException $e) {
            return $redirect->withErrors($e->errors());
        }

        return $redirect->with('success', "{$customer->full_name} dilepas dari agent {$agent->name}.");
    }

    /**
     * Kolektor: hanya agent anaknya (selain itu 404 — keberadaan agent
     * kolektor lain bukan urusannya). Admin: pemegang
     * `collector_worksheet.view` yang membawahi seluruh Region jejak uang agent
     * (all-or-nothing, sama dengan halaman kas kolektor).
     */
    private function authorizeViewer(User $viewer, User $agent): void
    {
        abort_unless($agent->isAgent(), 404, 'User ini bukan agent.');

        if ($viewer->isCollector()) {
            abort_unless((int) $agent->parent_collector_id === $viewer->id, 404, 'Agent ini bukan agent Anda.');

            return;
        }

        abort_unless($viewer->hasPermission('collector_worksheet.view'), 403);
        abort_unless(
            $this->balance->isVisibleTo($agent, $viewer),
            403,
            'Agent ini menagih di Region di luar scope Anda.'
        );
    }
}
