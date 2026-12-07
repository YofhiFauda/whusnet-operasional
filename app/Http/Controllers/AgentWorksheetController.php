<?php

namespace App\Http\Controllers;

use App\Models\CollectorDeposit;
use App\Models\Customer;
use App\Models\User;
use App\Services\AgentAssignmentService;
use App\Services\CollectorBalanceService;
use App\Services\CollectorVisitService;
use App\Services\CollectorWorklistService;
use App\Support\LikeSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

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
    ) {}

    public function index(Request $request): View
    {
        $kolektor = $request->user();
        abort_unless($kolektor->hasRole('kolektor'), 403, 'Worksheet Agent hanya untuk kolektor.');

        $agents = $kolektor->agents()->orderBy('name')->get()->map(fn (User $agent) => [
            'user' => $agent,
            'balance' => $this->balance->balance($agent),
            'shortfall' => $this->balance->outstandingShortfall($agent),
            'customers' => Customer::where('collecting_agent_id', $agent->id)->count(),
        ]);

        $unassignedCount = Customer::query()
            ->applyUserScope($kolektor)
            ->where('collector_id', $kolektor->id)
            ->whereNull('collecting_agent_id')
            ->count();

        return view('agent-worksheet.index', compact('kolektor', 'agents', 'unassignedCount'));
    }

    public function show(Request $request, User $agent): View
    {
        $this->authorizeViewer($request->user(), $agent);

        $tab = in_array($request->query('tab'), ['setoran', 'kunjungan', 'assign'], true) ? $request->query('tab') : 'pembayaran';
        $kolektor = $agent->parentCollector;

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

        return view('agent-worksheet.show', compact(
            'agent', 'kolektor', 'tab', 'invoices', 'aging', 'assignedCustomers', 'candidates', 'search', 'balance', 'outstandingShortfall',
            'deposits', 'openShortfallDeposits',
        ));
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
     * `collector_worksheet.view` yang membawahi seluruh POP jejak uang agent
     * (all-or-nothing, sama dengan halaman kas kolektor).
     */
    private function authorizeViewer(User $viewer, User $agent): void
    {
        abort_unless($agent->isAgent(), 404, 'User ini bukan agent.');

        if ($viewer->hasRole('kolektor')) {
            abort_unless((int) $agent->parent_collector_id === $viewer->id, 404, 'Agent ini bukan agent Anda.');

            return;
        }

        abort_unless($viewer->hasPermission('collector_worksheet.view'), 403);
        abort_unless(
            $this->balance->isVisibleTo($agent, $viewer),
            403,
            'Agent ini menagih di POP di luar scope Anda.'
        );
    }
}
