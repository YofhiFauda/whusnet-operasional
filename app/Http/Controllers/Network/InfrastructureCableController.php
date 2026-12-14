<?php

namespace App\Http\Controllers\Network;

use App\Enums\CableStatus;
use App\Enums\TrackingType;
use App\Http\Controllers\Controller;
use App\Models\InfrastructureCable;
use App\Models\InventoryTransaction;
use App\Models\Item;
use App\Models\Pop;
use App\Models\TaskInfrastructureAction;
use App\Services\EffectiveAccessService;
use App\Services\InfrastructureCableService;
use App\Support\LikeSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Master Kabel (ADHOC-326) — tipis: validasi bentuk input, cek scope, lalu
 * delegasi ke `InfrastructureCableService` (aturan ujung, kode unik per
 * Region, transisi status). Tanpa delete: kabel yang tidak dipakai
 * dibongkar, riwayat meter & laporan tetap menunjuk ke barisnya.
 */
class InfrastructureCableController extends Controller
{
    public function __construct(
        private readonly InfrastructureCableService $cables,
        private readonly EffectiveAccessService $access,
    ) {}

    public function index(Request $request): View
    {
        $search = LikeSearch::sanitize((string) $request->query('search', ''));
        $status = CableStatus::tryFrom((string) $request->query('status', ''));
        $popId = $request->integer('pop_id') ?: null;

        $cables = $this->cables->scopedQuery($request->user())
            ->with(['pop:id,name', 'endA:id,code,name', 'endB:id,code,name', 'cableItem:id,code,name'])
            ->withSum('balances as installed_meters', 'qty')
            ->when($popId !== null, fn (Builder $query) => $query->where('pop_id', $popId))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status->value))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('code', 'like', "%{$search}%")
                ->orWhereHas('endA', fn (Builder $node) => $node->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                ->orWhereHas('endB', fn (Builder $node) => $node->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))))
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString();

        return view('network.cables.index', [
            'cables' => $cables,
            'search' => $search,
            'status' => $status,
            'popId' => $popId,
            'cabangs' => $this->cabangOptions($request),
        ]);
    }

    /**
     * Cari kabel untuk combobox (form Task FOP). Maks 20, ter-scope Region,
     * opsional dibatasi satu Region (`pop`) — kabel `dibongkar` tidak
     * ditawarkan karena tidak ada lagi yang bisa dikerjakan di sana.
     */
    public function search(Request $request): JsonResponse
    {
        $term = LikeSearch::sanitize(trim((string) $request->query('q', '')));
        $popId = $request->integer('pop') ?: null;

        $options = $this->cables->scopedQuery($request->user())
            ->with(['endA:id,code,name,path_label', 'endB:id,code,name,path_label'])
            ->where('status', '!=', CableStatus::DIBONGKAR->value)
            ->when($popId !== null, fn (Builder $query) => $query->where('pop_id', Pop::resolveCabangId($popId)))
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('code', 'like', "%{$term}%")
                ->orWhereHas('endA', fn (Builder $node) => $node->where('code', 'like', "%{$term}%"))
                ->orWhereHas('endB', fn (Builder $node) => $node->where('code', 'like', "%{$term}%"))))
            ->orderBy('code')
            ->limit(20)
            ->get()
            ->map(fn (InfrastructureCable $cable): array => [
                'id' => $cable->id,
                'code' => $cable->code,
                'route' => $cable->routeLabel(),
                'status' => $cable->status->label(),
                'label' => "{$cable->code} · {$cable->routeLabel()}",
                'show_url' => route('network.cables.show', $cable),
            ]);

        return response()->json(['options' => $options]);
    }

    public function create(Request $request): View
    {
        return view('network.cables.create', [
            'cabangs' => $this->cabangOptions($request),
            'cableItems' => $this->cableItemOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'pop_id' => ['required', 'integer', Rule::exists('pops', 'id')],
            ...$this->commonRules(),
            'end_a_node_id' => ['required', 'integer', Rule::exists('network_nodes', 'id')],
            'end_b_node_id' => ['required', 'integer', Rule::exists('network_nodes', 'id'), 'different:end_a_node_id'],
        ], $this->messages());

        $cable = $this->cables->create($validated, $request->user());

        return redirect()->route('network.cables.show', $cable)
            ->with('success', "Kabel {$cable->code} tercatat sebagai rencana. Status jadi aktif setelah laporan Pasang kabel.");
    }

    public function show(Request $request, InfrastructureCable $cable): View
    {
        abort_unless($this->cables->canAccess($request->user(), $cable), 403);
        $cable->load(['pop:id,name', 'endA', 'endB', 'cableItem:id,code,name,unit', 'creator:id,name']);

        // Meter per roll — saldo lokasi kabel (B1), bukan jumlah DEPLOY,
        // supaya cabut/koreksi ikut terhitung.
        $rolls = $cable->balances()->where('qty', '>', 0)->with('item:id,code,name')->orderBy('lot_no')->get();
        $actions = TaskInfrastructureAction::query()->where('infrastructure_cable_id', $cable->id)
            ->with(['task:id,task_number', 'technician:id,name'])
            ->latest('performed_at')->limit(50)->get();
        $ledger = InventoryTransaction::query()->where('infrastructure_cable_id', $cable->id)
            ->with(['fopTask:id,task_number', 'item:id,code'])
            ->latest('id')->limit(50)->get();

        return view('network.cables.show', [
            'cable' => $cable,
            'installedMeters' => (float) $rolls->sum('qty'),
            'rolls' => $rolls,
            'actions' => $actions,
            'ledger' => $ledger,
        ]);
    }

    public function edit(Request $request, InfrastructureCable $cable): View
    {
        abort_unless($this->cables->canAccess($request->user(), $cable), 403);
        $cable->load(['pop:id,name', 'endA', 'endB']);

        return view('network.cables.edit', [
            'cable' => $cable,
            'cableItems' => $this->cableItemOptions(),
        ]);
    }

    public function update(Request $request, InfrastructureCable $cable): RedirectResponse
    {
        abort_unless($this->cables->canAccess($request->user(), $cable), 403);
        $validated = $request->validate([
            ...$this->commonRules(),
            'end_a_node_id' => ['nullable', 'integer', Rule::exists('network_nodes', 'id')],
            'end_b_node_id' => ['nullable', 'integer', Rule::exists('network_nodes', 'id')],
        ], $this->messages());

        $cable = $this->cables->update($cable, $validated, $request->user());

        return redirect()->route('network.cables.show', $cable)->with('success', "Kabel {$cable->code} diperbarui.");
    }

    public function updateStatus(Request $request, InfrastructureCable $cable): RedirectResponse
    {
        abort_unless($this->cables->canAccess($request->user(), $cable), 403);
        $validated = $request->validate([
            'status' => ['required', Rule::enum(CableStatus::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $target = CableStatus::from($validated['status']);

        $this->cables->changeStatus($cable, $target, $request->user(), $validated['note'] ?? null);

        return redirect()->route('network.cables.show', $cable)->with('success', "Status kabel {$cable->code} kini {$target->label()}.");
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function commonRules(): array
    {
        return [
            'code' => ['required', 'string', 'max:60'],
            'cable_item_id' => ['nullable', 'integer', Rule::exists('items', 'id')->where('tracking_type', TrackingType::ROLL->value)],
            'core_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'design_length_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'end_a_node_id.required' => 'Ujung A (pemasok) wajib dipilih.',
            'end_b_node_id.required' => 'Ujung B (penerima) wajib dipilih.',
            'end_b_node_id.different' => 'Ujung A dan ujung B harus node berbeda.',
            'code.required' => 'Kode kabel wajib diisi (label fisik di lapangan).',
        ];
    }

    /**
     * @return Collection<int, Pop>
     */
    private function cabangOptions(Request $request): Collection
    {
        $user = $request->user();

        return Pop::query()->where('type', 'cabang')
            ->when(! $this->access->hasAllPopAccess($user), fn (Builder $query) => $query->whereIn('id', $this->access->getAllowedPopIds($user)))
            ->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return Collection<int, Item>
     */
    private function cableItemOptions(): Collection
    {
        return Item::query()->where('tracking_type', TrackingType::ROLL->value)->orderBy('code')->get(['id', 'code', 'name']);
    }
}
