<?php

namespace App\Http\Controllers\Warehouse;

use App\Enums\StockRequestKind;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Warehouse\Concerns\AuthorizesWarehousePop;
use App\Models\Item;
use App\Models\Pop;
use App\Models\StockRequest;
use App\Services\EffectiveAccessService;
use App\Services\StockRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Permintaan Stok Region→Pusat (2026-09-03) — lihat docblock lengkap di
 * migration `create_stock_requests_table`. Jawaban gap yang ditemukan user:
 * "kalau stok region habis dan admin Pusat gak sadar, gimana?" — sebelum
 * ini cuma ada badge Stok Rendah PASIF (butuh Pusat buka halaman & notice
 * sendiri, dan `minimum_stock`-nya pun gak ada form buat ngisi — lihat
 * `WarehouseStockController::createThreshold()`). Di sini region ATAS
 * INISIATIF SENDIRI ngirim sinyal eksplisit, tampil di antrean Pusat.
 */
class WarehouseStockRequestController extends Controller
{
    use AuthorizesWarehousePop;

    public function index(Request $request, EffectiveAccessService $access): View
    {
        $user = auth()->user();
        $hasAllAccess = $access->hasAllPopAccess($user);
        $allowedPopIds = $hasAllAccess ? [] : $access->getAllowedPopIds($user);

        $statusFilter = $request->query('status', 'open');

        $requests = StockRequest::query()
            ->where('request_kind', StockRequestKind::OPERATIONAL->value)
            ->when(! $hasAllAccess, fn ($q) => $q->whereIn('cabang_pop_id', $allowedPopIds))
            ->when($statusFilter === 'open', fn ($q) => $q->whereIn('status', ['pending', 'partial']))
            ->when(! in_array($statusFilter, ['all', 'open'], true), fn ($q) => $q->where('status', $statusFilter))
            ->with(['cabangPop', 'requestedBy', 'items.item'])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('warehouse.stock-requests.index', compact('requests', 'statusFilter'));
    }

    public function create(EffectiveAccessService $access): View
    {
        $user = auth()->user();

        $cabangPops = Pop::query()->where('type', 'cabang')
            ->when(! $access->hasAllPopAccess($user), fn ($q) => $q->whereIn('id', $access->getAllowedPopIds($user)))
            ->orderBy('name')->get();
        $items = Item::active()->whereDoesntHave('category', fn ($query) => $query->where('is_operational', false))->with('category')->orderBy('name')->get();

        return view('warehouse.stock-requests.create', compact('cabangPops', 'items'));
    }

    public function store(Request $request, StockRequestService $service, EffectiveAccessService $access): RedirectResponse
    {
        $validated = $request->validate([
            'cabang_pop_id' => 'required|integer|exists:pops,id',
            'notes' => 'nullable|string|max:1000',
            'lines' => 'required|array|min:1',
            'lines.*.item_id' => 'required|integer|exists:items,id',
            'lines.*.qty_requested' => 'required|numeric|min:0.01',
            'lines.*.lot_no' => 'nullable|string|max:50',
        ]);

        $cabang = Pop::findOrFail($validated['cabang_pop_id']);
        $this->assertPopInScope($cabang, auth()->user(), $access);

        try {
            $stockRequest = $service->create($cabang, $validated['lines'], auth()->user(), $validated['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('warehouse.stock-requests.show', $stockRequest)
            ->with('success', "Permintaan Stok {$stockRequest->reference_number} berhasil diajukan.");
    }

    public function show(StockRequest $stockRequest, EffectiveAccessService $access): View
    {
        abort_if($stockRequest->request_kind === StockRequestKind::MARKETING, 404);
        $this->assertPopIdInScope($stockRequest->cabang_pop_id, auth()->user(), $access);

        $stockRequest->load(['cabangPop', 'requestedBy', 'decidedBy', 'items.item']);

        return view('warehouse.stock-requests.show', compact('stockRequest'));
    }

    /**
     * "Catat Pengiriman" (2026-09-07) — dipanggil admin Pusat SETELAH bikin
     * Transfer sungguhan di layar lain, buat sinkronin progress tiket ini.
     * Qty per baris di-clamp ke sisa di `StockRequestService::recordDelivery()`,
     * di sini cuma validasi bentuk request-nya.
     */
    public function deliver(Request $request, StockRequest $stockRequest, StockRequestService $service, EffectiveAccessService $access): RedirectResponse
    {
        $this->assertPopIdInScope($stockRequest->cabang_pop_id, auth()->user(), $access);

        $validated = $request->validate([
            'quantities' => 'required|array',
            'quantities.*' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $service->recordDelivery($stockRequest, $validated['quantities'], auth()->user(), $validated['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('warehouse.stock-requests.show', $stockRequest)
            ->with('success', 'Pengiriman tercatat.');
    }

    public function fulfill(Request $request, StockRequest $stockRequest, StockRequestService $service, EffectiveAccessService $access): RedirectResponse
    {
        $this->assertPopIdInScope($stockRequest->cabang_pop_id, auth()->user(), $access);

        $validated = $request->validate(['notes' => 'nullable|string|max:500']);

        try {
            $service->fulfill($stockRequest, auth()->user(), $validated['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('warehouse.stock-requests.show', $stockRequest)
            ->with('success', 'Permintaan ditandai sudah dipenuhi.');
    }

    public function reject(Request $request, StockRequest $stockRequest, StockRequestService $service, EffectiveAccessService $access): RedirectResponse
    {
        $this->assertPopIdInScope($stockRequest->cabang_pop_id, auth()->user(), $access);

        $validated = $request->validate(['reason' => 'required|string|max:500']);

        try {
            $service->reject($stockRequest, $validated['reason'], auth()->user());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('warehouse.stock-requests.show', $stockRequest)
            ->with('success', 'Permintaan ditolak.');
    }

    /**
     * Pembatalan cuma boleh SI PENGAJU sendiri (atau full-access) — beda
     * dari `reject()` yang wewenang Pusat. `warehouse_stock_request.cancel`
     * dipegang role `pop_admin` secara umum, jadi kepemilikan dicek DI SINI,
     * bukan cuma lewat permission (pop_admin region A gak boleh batalin
     * punya region B walau Region-scope-nya kebetulan nyertain — kasus jarang
     * tapi bukan berarti aman diasumsikan gak pernah terjadi).
     */
    public function cancel(StockRequest $stockRequest, StockRequestService $service, EffectiveAccessService $access): RedirectResponse
    {
        $this->assertPopIdInScope($stockRequest->cabang_pop_id, auth()->user(), $access);

        abort_unless(
            auth()->user()->hasFullAccess() || auth()->id() === $stockRequest->requested_by,
            403,
            'Cuma pengaju sendiri yang boleh membatalkan permintaan ini.'
        );

        try {
            $service->cancel($stockRequest, auth()->user());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('warehouse.stock-requests.show', $stockRequest)
            ->with('success', 'Permintaan dibatalkan.');
    }
}
