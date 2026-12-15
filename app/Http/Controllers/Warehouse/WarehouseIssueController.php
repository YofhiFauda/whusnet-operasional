<?php

namespace App\Http\Controllers\Warehouse;

use App\Enums\InventoryTransactionType;
use App\Enums\RollStatus;
use App\Enums\SerialStatus;
use App\Enums\TrackingType;
use App\Enums\TransferStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Warehouse\Concerns\AuthorizesWarehousePop;
use App\Models\InventoryBalance;
use App\Models\InventoryRoll;
use App\Models\InventorySerial;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransfer;
use App\Models\Item;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Services\EffectiveAccessService;
use App\Services\InventoryIssueService;
use App\Support\InventoryLedgerClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Issue Gudang Region → Teknisi (ADHOC-54, rancangan-ui.md §2.4). Beda dari
 * Transfer: SATU aksi langsung selesai (stok region berkurang + custody
 * teknisi terbentuk sekaligus) — gak ada fase confirm terpisah.
 *
 * Gak py model/tabel header sendiri (beda dari `InventoryTransfer`) — satu
 * Issue itu sekumpulan baris `inventory_transactions` yang berbagi
 * `reference_number` (ISS-...), makanya `show()` nerima STRING, bukan route
 * model binding.
 */
class WarehouseIssueController extends Controller
{
    use AuthorizesWarehousePop;

    public function create(EffectiveAccessService $access): View
    {
        $user = auth()->user();

        $cabangPops = Pop::query()
            ->where('type', 'cabang')
            ->when(! $access->hasAllPopAccess($user), fn ($q) => $q->whereIn('id', $access->getAllowedPopIds($user)))
            ->orderBy('name')
            ->get();

        // Teknisi/FOP doang di dropdown — admin/owner gak logis jadi "penerima"
        // barang lapangan. Belum discope per-region (butuh data penempatan staf
        // yang gak ada strukturnya sekarang) — SEMUA teknisi/fop lintas region
        // muncul, admin gudang yang menilai kewajaran pas milih.
        // Role::TECHNICIAN_CODES (bukan 'teknisi' doang) — PIC gudang (role
        // 'pic_gudang') juga teknisi, wajib ikut muncul (lihat docs/plan/
        // warehouse/rancangan-teknisi-pic-gudang-cabang.md Kelompok B).
        $technicians = User::query()
            ->whereHas('role', fn ($q) => $q->whereIn('code', [...Role::TECHNICIAN_CODES, 'fop']))
            ->with('role')
            ->orderBy('name')
            ->get();

        $items = Item::active()->whereDoesntHave('category', fn ($query) => $query->where('is_operational', false))->with('category')->orderBy('name')->get();

        return view('warehouse.issues.create', compact('cabangPops', 'technicians', 'items'));
    }

    public function store(Request $request, InventoryIssueService $service, EffectiveAccessService $access): RedirectResponse
    {
        $validated = $request->validate([
            'cabang_pop_id' => 'required|integer|exists:pops,id',
            'technician_id' => 'required|integer|exists:users,id',
            'transaction_date' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'lines' => 'required|array|min:1',
            'lines.*.item_id' => 'required|integer|exists:items,id',
            'lines.*.qty' => 'nullable|numeric|min:0.01',
            'lines.*.lot_no' => 'nullable|string|max:50',
            'lines.*.serial_numbers' => 'nullable|string',
            'lines.*.roll_codes' => 'nullable|string',
        ], [
            'transaction_date.before_or_equal' => 'Tanggal transaksi tidak boleh melewati hari ini.',
        ]);

        $cabang = Pop::findOrFail($validated['cabang_pop_id']);
        // Dropdown Region di create() cuma nyaring TAMPILAN — tanpa cek ini,
        // pop_admin scoped bisa POST cabang_pop_id region lain langsung.
        $this->assertPopInScope($cabang, auth()->user(), $access);

        $technician = User::findOrFail($validated['technician_id']);

        try {
            $lines = $this->normalizeLines($validated['lines']);
            $transactions = $service->issue($cabang, $technician, $lines, auth()->user(), InventoryLedgerClock::fromInput($validated['transaction_date'] ?? null));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $reference = $transactions[0]->reference_number;

        return redirect()->route('warehouse.issues.show', $reference)
            ->with('success', "Serah terima {$reference} berhasil dicatat untuk {$technician->name}.");
    }

    /**
     * Referensi read-only "apa aja yang beneran ada di Region ini sekarang"
     * (ADHOC-54, gap "Issue ribet" — admin sebelumnya harus hafal/nebak SN
     * yang tersedia sebelum ngetik manual, baru ketauan salah pas submit).
     * Dipanggil via fetch() dari `warehouse.issues.create` begitu Region
     * dipilih — BUKAN endpoint mutasi, jadi cukup gerbang permission yang
     * sama kayak halaman create-nya.
     */
    public function availableStock(Request $request, EffectiveAccessService $access): JsonResponse
    {
        $validated = $request->validate(['pop_id' => 'required|integer|exists:pops,id']);
        $this->assertPopIdInScope((int) $validated['pop_id'], auth()->user(), $access);

        // Gap ketauan 2026-09-18: staf transfer Pusat→Region, langsung
        // buka Issue buat serahkan ke teknisi, stoknya 0 — bukan bug data,
        // barang emang baru nambah ke Region begitu fase Konfirmasi Terima
        // (bukan pas dispatch). Tanpa sinyal ini, halaman cuma nampilin
        // "stok kosong" polos, gak ketauan kalau sebenernya ada kiriman
        // yang nunggu dikonfirmasi di /warehouse/transfers/pending.
        $pendingTransferCount = InventoryTransfer::query()
            ->where('to_pop_id', $validated['pop_id'])
            ->whereIn('status', [TransferStatus::IN_TRANSIT->value, TransferStatus::RECEIVED_PARTIAL->value])
            ->count();

        $balanceItems = InventoryBalance::query()
            ->where('pop_id', $validated['pop_id'])
            ->where('qty', '>', 0)
            ->with('item')
            ->get()
            ->groupBy('item_id')
            ->map(function ($rows) {
                $item = $rows->first()->item;

                return [
                    'item_id' => $item->id,
                    'code' => $item->code,
                    'name' => $item->name,
                    'unit' => $item->unit,
                    'tracking_type' => $item->tracking_type->value,
                    'lots' => $rows->map(fn ($b) => ['lot_no' => $b->lot_no, 'qty' => (float) $b->qty])->values(),
                ];
            })
            ->values();

        $serialItems = InventorySerial::query()
            ->where('current_pop_id', $validated['pop_id'])
            ->where('status', SerialStatus::AVAILABLE->value)
            // SN bekas belum dicek fisik gak boleh nongol di dropdown Issue
            // — sama gate yang ditegakkan `InventoryIssueService::issueSerialized()`
            // (analisa-gap-kondisi-barang.md rancangan poin 4). Ditulis
            // langsung sebagai kondisi query (bukan filter koleksi) karena
            // ini query DB biasa, bukan lewat model yang di-load satu-satu.
            ->where(fn ($q) => $q->where('condition', 'new')->orWhereNull('condition')->orWhereNotNull('condition_checked_at'))
            ->with('item')
            ->get()
            ->groupBy('item_id')
            ->map(function ($rows) {
                $item = $rows->first()->item;

                return [
                    'item_id' => $item->id,
                    'code' => $item->code,
                    'name' => $item->name,
                    'unit' => $item->unit,
                    'tracking_type' => $item->tracking_type->value,
                    'serials' => $rows->pluck('serial_number')->values(),
                ];
            })
            ->values();

        $rollItems = InventoryRoll::query()
            ->where('current_pop_id', $validated['pop_id'])
            ->where('status', RollStatus::AVAILABLE->value)
            ->with('item')
            ->get()
            ->groupBy('item_id')
            ->map(function ($rows) {
                $item = $rows->first()->item;

                return [
                    'item_id' => $item->id,
                    'code' => $item->code,
                    'name' => $item->name,
                    'unit' => $item->unit,
                    'tracking_type' => $item->tracking_type->value,
                    'rolls' => $rows->map(fn ($r) => ['roll_code' => $r->roll_code, 'length_remaining' => (float) $r->length_remaining])->values(),
                ];
            })
            ->values();

        return response()->json([
            'items' => $balanceItems->concat($serialItems)->concat($rollItems)->values(),
            'pending_transfer_count' => $pendingTransferCount,
        ]);
    }

    public function show(string $reference, EffectiveAccessService $access): View
    {
        $transactions = InventoryTransaction::query()
            ->where('reference_number', $reference)
            ->where('type', InventoryTransactionType::ISSUE->value)
            ->with(['item.category', 'serial', 'roll', 'fromPop', 'toTechnician', 'createdBy'])
            ->get();

        abort_if($transactions->isEmpty(), 404);

        $this->assertPopIdInScope($transactions->first()->from_pop_id, auth()->user(), $access);

        return view('warehouse.issues.show', ['reference' => $reference, 'transactions' => $transactions]);
    }

    /**
     * Region diputuskan dari `tracking_type` BARANG-nya, bukan ada/enggaknya
     * key `serial_numbers` di request — lihat docblock
     * `WarehouseTransferController::normalizeLines()` buat alasan lengkap.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array{item_id:int, qty?:float, lot_no?:?string, entered_pack_qty?:?float, serial_numbers?:list<string>, roll_codes?:list<string>}>
     */
    private function normalizeLines(array $rows): array
    {
        $itemIds = collect($rows)->pluck('item_id')->map(fn ($id) => (int) $id)->unique();
        $items = Item::whereIn('id', $itemIds)->get(['id', 'tracking_type', 'pack_size'])->keyBy('id');

        return collect($rows)->map(function (array $row) use ($items) {
            $itemId = (int) $row['item_id'];
            $trackingType = $items[$itemId]?->tracking_type;

            if ($trackingType === TrackingType::SERIALIZED) {
                $serials = collect(preg_split('/[\r\n,]+/', (string) ($row['serial_numbers'] ?? '')))
                    ->map(fn ($s) => trim($s))
                    ->filter()
                    ->values()
                    ->all();

                if ($serials === []) {
                    throw new InvalidArgumentException("Barang #{$itemId} bertipe Serial Number — daftar SN wajib diisi, gak boleh kosong.");
                }

                return ['item_id' => $itemId, 'serial_numbers' => $serials];
            }

            if ($trackingType === TrackingType::ROLL) {
                $rollCodes = collect(preg_split('/[\r\n,]+/', (string) ($row['roll_codes'] ?? '')))
                    ->map(fn ($s) => trim($s))
                    ->filter()
                    ->values()
                    ->all();

                if ($rollCodes === []) {
                    throw new InvalidArgumentException("Barang #{$itemId} bertipe Roll Kabel — daftar Roll ID wajib diisi, gak boleh kosong.");
                }

                return ['item_id' => $itemId, 'roll_codes' => $rollCodes];
            }

            if (filled($row['serial_numbers'] ?? null)) {
                throw new InvalidArgumentException("Barang #{$itemId} bukan tipe Serial Number — kosongkan kolom Serial Number, isi Qty.");
            }

            $item = $items[$itemId] ?? null;

            // Barang berpack_size: staf selalu input dalam Pack di form ini
            // (bukan pilihan, keputusan rancangan) — qty yang dikirim ke
            // Service WAJIB sudah pcs, entered_pack_qty cuma snapshot audit.
            if ($item?->pack_size) {
                $packQty = (float) ($row['qty'] ?? 0);

                return [
                    'item_id' => $itemId,
                    'qty' => $packQty * (float) $item->pack_size,
                    'entered_pack_qty' => $packQty,
                    'lot_no' => $row['lot_no'] ?? null,
                ];
            }

            return [
                'item_id' => $itemId,
                'qty' => (float) ($row['qty'] ?? 0),
                'lot_no' => $row['lot_no'] ?? null,
            ];
        })->all();
    }
}
