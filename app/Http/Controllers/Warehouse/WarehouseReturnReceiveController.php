<?php

namespace App\Http\Controllers\Warehouse;

use App\Enums\ItemCondition;
use App\Enums\OwnershipMode;
use App\Enums\SerialStatus;
use App\Enums\TrackingType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Warehouse\Concerns\AuthorizesWarehousePop;
use App\Models\DeviceRetrievalLog;
use App\Models\InventorySerial;
use App\Models\Item;
use App\Models\User;
use App\Services\ActionQueueBadgeService;
use App\Services\EffectiveAccessService;
use App\Services\InventoryReassignService;
use App\Services\LegacyDeviceHintService;
use App\Support\LikeSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * "Terima Retur" — konfirmasi gudang region atas modem hasil pengambilan alat
 * (task DEAC), ADHOC-86. Modem berstatus `RETURNED` (transit, dipegang
 * teknisi) sampai staf di sini memeriksa fisiknya dan menerimanya jadi
 * `AVAILABLE`. Rancangan: docs/plan/warehouse/analisa-ambil-modem-deac-ke-gudang.md.
 *
 * Mutasi data → halaman create tersendiri, bukan modal (aturan CLAUDE.md
 * pola 2). Permission REUSE `warehouse_reassign.create`, satu payung dengan
 * "Sudah Dicek" dan Reassign (keputusan user 2026-09-19).
 */
class WarehouseReturnReceiveController extends Controller
{
    use AuthorizesWarehousePop;

    public function index(Request $request, EffectiveAccessService $access, ActionQueueBadgeService $queues): View
    {
        $user = auth()->user();
        $search = LikeSearch::sanitize((string) $request->input('q', ''));
        $technicianId = $request->input('technician');

        // Basis query = badge "Terima Retur" (status + scope Region), supaya angka
        // badge selalu sama dengan isi daftar tanpa filter.
        $serials = $queues->pendingReturnReceipts($user)
            ->when($technicianId, fn ($q) => $q->where('current_technician_id', $technicianId))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('serial_number', 'like', "%{$search}%")
                        ->orWhereHas('item', fn ($i) => $i->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', "%{$search}%")
                            ->orWhere('cid', 'like', "%{$search}%")
                            ->orWhere('customer_code', 'like', "%{$search}%"));
                });
            })
            ->with([
                'item',
                'currentTechnician',
                'customer',
                'issuedFromPop',
                'latestRetrievalLog.task.deviceRetrieval',
                'latestRetrievalLog.task.creqDetail',
                'latestRetrievalLog.retrievedBy',
            ])
            ->orderByDesc('updated_at')
            ->paginate(25)
            ->withQueryString();

        $technicians = User::whereIn('id', function ($query) use ($access, $user) {
            $query->select('current_technician_id')
                ->from('inventory_serials')
                ->where('status', SerialStatus::RETURNED->value)
                ->whereNotNull('current_technician_id')
                ->when(! $access->hasAllPopAccess($user), fn ($q) => $q->whereIn('issued_from_pop_id', $access->getAllowedPopIds($user)));
        })->orderBy('name')->get();

        return view('warehouse.returns.index', compact('serials', 'search', 'technicianId', 'technicians'));
    }

    public function create(InventorySerial $serial, EffectiveAccessService $access, LegacyDeviceHintService $hints): View|RedirectResponse
    {
        $this->assertPopIdInScope($serial->issued_from_pop_id, auth()->user(), $access);

        if ($serial->status !== SerialStatus::RETURNED) {
            return redirect()->route('warehouse.returns.index')->with('error', "SN {$serial->serial_number} tidak sedang menunggu diterima.");
        }

        $serial->load([
            'item',
            'currentTechnician',
            'customer.customerTechnicalDetail',
            'customer.customerAddress',
            'issuedFromPop',
            'latestRetrievalLog.task.deviceRetrieval',
            'latestRetrievalLog.task.completedBy',
            'latestRetrievalLog.task.creqDetail',
            'latestRetrievalLog.retrievedBy',
        ]);

        $retrievalLog = $serial->latestRetrievalLog ?? DeviceRetrievalLog::query()
            ->where('serial_id', $serial->id)
            ->latest('retrieved_at')
            ->with(['task.deviceRetrieval', 'task.completedBy', 'task.creqDetail', 'retrievedBy', 'customer'])
            ->first();

        $taskDeviceRetrieval = $retrievalLog?->task?->deviceRetrieval;

        $items = Item::active()
            ->where('tracking_type', TrackingType::SERIALIZED->value)
            ->where('ownership_mode', OwnershipMode::INSTALLABLE->value)
            ->orderBy('name')
            ->get();

        // Petunjuk merek dari data lama pelanggan (bantuan, bukan kebenaran):
        // membantu staf mengoreksi model "Modem Pelanggan Lama" saat memegang fisiknya.
        $legacyHint = $serial->customer ? $hints->forCustomer($serial->customer) : null;

        return view('warehouse.returns.receive', compact('serial', 'items', 'legacyHint', 'retrievalLog', 'taskDeviceRetrieval'));
    }

    public function store(Request $request, InventorySerial $serial, InventoryReassignService $service, EffectiveAccessService $access): RedirectResponse
    {
        $user = auth()->user();
        $this->assertPopIdInScope($serial->issued_from_pop_id, $user, $access);

        $validated = $request->validate([
            'condition' => ['required', Rule::in([ItemCondition::USED_GOOD->value, ItemCondition::USED_DAMAGED->value])],
            'item_id' => ['nullable', 'integer', 'exists:items,id'],
            'estimated_value' => ['prohibited'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'estimated_value.prohibited' => 'Harga modem retur hanya boleh diinput saat konfirmasi Gudang Pusat.',
        ]);

        try {
            $service->confirmReturnedSerial(
                $serial,
                ItemCondition::from($validated['condition']),
                ! empty($validated['item_id']) ? Item::findOrFail($validated['item_id']) : null,
                $user,
                $validated['notes'] ?? null,
                null,
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('warehouse.returns.index')->with('success', "SN {$serial->serial_number} diterima di Gudang.");
    }
}
