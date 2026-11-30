<?php

namespace App\Http\Controllers\Master;

use App\Enums\InfrastructureLocationKind;
use App\Enums\OwnershipMode;
use App\Enums\TrackingType;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\NetworkNodeType;
use App\Services\MasterRecordRemovalService;
use App\Support\LikeSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Master Barang/Material.
 *
 * Sengaja tanpa delete: baris material yang sudah tercatat menunjuk ke item ini,
 * dan menghapusnya bikin laporan lama kehilangan rujukan. Barang yang tidak
 * dipakai lagi dinonaktifkan (is_active=false) — sama seperti master lain.
 */
class ItemController extends Controller
{
    public function index(Request $request): View
    {
        $search = LikeSearch::sanitize((string) $request->query('search', ''));
        $type = $request->query('type');
        $status = $request->query('status');

        $items = Item::query()
            ->with('category')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            // Filter tetap memakai code kategori di query string supaya URL/bookmark
            // lama tidak putus waktu kategori pindah dari enum ke tabel.
            ->when($type, fn ($query) => $query->whereRelation('category', 'code', $type))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $categories = ItemCategory::active()->ordered()->get();

        return view('master.items.index', compact('items', 'categories', 'search', 'type', 'status'));
    }

    public function create(): View
    {
        $categories = ItemCategory::active()->ordered()->get();
        $trackingTypes = TrackingType::cases();
        $ownershipModes = array_values(array_filter(OwnershipMode::cases(), fn ($mode) => $mode !== OwnershipMode::NOT_APPLICABLE));
        $nodeTypes = NetworkNodeType::where('is_active', true)->orderBy('sort_order')->get();

        return view('master.items.create', compact('categories', 'trackingTypes', 'ownershipModes', 'nodeTypes'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateItem($request);

        Item::create($validated);

        return redirect()
            ->route('master.items.index')
            ->with('success', 'Barang "'.$validated['name'].'" berhasil ditambahkan.');
    }

    public function edit(Item $item): View
    {
        // Kategori nonaktif tetap ikut kalau barang ini masih memakainya —
        // kalau tidak, membuka form edit lalu menyimpan diam-diam memindahkan
        // barang ke kategori lain karena pilihannya tidak ada di dropdown.
        $categories = ItemCategory::query()
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $item->item_category_id))
            ->ordered()
            ->get();
        $trackingTypes = TrackingType::cases();
        $ownershipModes = array_values(array_filter(OwnershipMode::cases(), fn ($mode) => $mode !== OwnershipMode::NOT_APPLICABLE));
        $nodeTypes = NetworkNodeType::where('is_active', true)->orderBy('sort_order')->get();
        $trackingTypeLocked = $item->inventoryTransactions()->exists();
        // Tempat pemasangan terkunci selama ada SN terpasang (aturan simpan
        // di validateItem()); form menampilkannya, bukan baru ditolak saat simpan.
        $placementLockedCount = $item->inventorySerials()->where('status', 'deployed')->count();

        return view('master.items.edit', compact('item', 'categories', 'trackingTypes', 'ownershipModes', 'trackingTypeLocked', 'nodeTypes', 'placementLockedCount'));
    }

    public function update(Request $request, Item $item): RedirectResponse
    {
        $validated = $this->validateItem($request, $item);

        $item->update($validated);

        return redirect()
            ->route('master.items.index')
            ->with('success', 'Barang "'.$item->name.'" berhasil diperbarui.');
    }

    public function destroy(Item $item, MasterRecordRemovalService $removal): RedirectResponse
    {
        $deleted = $removal->remove($item, ['is_active' => false]);

        return back()->with(
            $deleted ? 'success' : 'warning',
            $deleted
                ? "Barang \"{$item->name}\" berhasil dihapus."
                : "Barang \"{$item->name}\" sudah punya riwayat stok/transaksi, jadi hanya dinonaktifkan."
        );
    }

    public function toggleStatus(Item $item): RedirectResponse
    {
        $item->update(['is_active' => ! $item->is_active]);

        $statusText = $item->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Barang \"{$item->name}\" berhasil {$statusText}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateItem(Request $request, ?Item $item = null): array
    {
        // Barang yang udah punya pergerakan ledger (RECEIVE/TRANSFER/ISSUE dst)
        // KUNCI tracking_type/ownership_mode-nya — ganti cara hitung stok
        // barang yang udah py saldo/custody/SN berjalan bikin data yang ada
        // gak konsisten sama definisi barunya (mis. SN yang udah kepegang
        // teknisi tiba-tiba "bukan serialized lagi"). Barang baru (belum ada
        // pergerakan) bebas dipilih.
        $locked = $item && $item->inventoryTransactions()->exists();

        $rules = [
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('items', 'code')->ignore($item),
            ],
            'name' => ['required', 'string', 'max:150'],
            'short_specification' => ['nullable', 'string', 'max:255'],
            'item_category_id' => ['required', 'integer', Rule::exists('item_categories', 'id')],
            'unit' => ['required', 'string', 'max:20'],
            'is_active' => 'required|boolean',
            'infrastructure_node_type_id' => ['nullable', 'integer', Rule::exists('network_node_types', 'id')],
            'infrastructure_location_kind' => ['nullable', Rule::enum(InfrastructureLocationKind::class)],
        ];

        if (! $locked) {
            $rules['tracking_type'] = ['required', Rule::enum(TrackingType::class)];
            $rules['ownership_mode'] = ['nullable', Rule::enum(OwnershipMode::class)];

            // Sub-konfigurasi identitas SERIALIZED, dikunci bareng tracking_type
            // (bukan operasional lepas kayak meter_per_roll) — begitu barang
            // udah punya pergerakan, sumber SN-nya (manual vs auto-generate)
            // gak boleh ganti diam-diam.
            $rules['auto_generate_serial'] = $request->input('tracking_type') === TrackingType::SERIALIZED->value
                ? ['required', 'boolean']
                : ['prohibited'];
        }

        // Konversi Roll→Meter + ambang "Sisa Kecil" — cuma relevan buat
        // tracking_type=roll, TAPI kedua kolom TETAP boleh diedit walau
        // tracking_type-nya udah locked (ini konfigurasi operasional, bukan
        // sumbu cara-hitung-stok yang dikunci `$locked`). `meter_per_roll`
        // WAJIB begitu tracking_type roll dipilih — tanpa ini
        // `InventoryReceiveService::receiveRoll()` bakal nolak generate roll
        // sama sekali (ketauan gap 2026-09-15: kolom+service udah ada dari
        // awal fitur ROLL dibangun, tapi form Master Barang gak pernah kasih
        // jalan buat ngisinya). `minimum_length` OPSIONAL — ambang "roll sisa
        // kecil nganggur" baru berarti kalau admin tau angka yang masuk akal
        // buat jenis kabel itu, gak dipaksa.
        $isRollType = $locked
            ? $item?->tracking_type === TrackingType::ROLL
            : ($request->input('tracking_type') === TrackingType::ROLL->value);

        if ($isRollType) {
            $rules['meter_per_roll'] = ['required', 'numeric', 'min:0.01'];
            $rules['minimum_length'] = ['nullable', 'numeric', 'min:0.01', 'lt:meter_per_roll'];
        } else {
            $rules['meter_per_roll'] = ['prohibited'];
            $rules['minimum_length'] = ['prohibited'];
        }

        // Konversi Pack→pcs (mis. 1 Pack RJ45 = 50 pcs) — cuma berarti buat
        // tracking_type QUANTITY: SERIALIZED dihitung per-SN, ROLL dihitung
        // per-meter, keduanya gak punya konsep "Pack" sama sekali. Opsional
        // (beda dari `meter_per_roll` yang WAJIB buat roll) — banyak barang
        // QUANTITY (kabel potongan, ATK) emang gak pernah dibeli per-Pack.
        $isQuantityType = $locked
            ? $item?->tracking_type === TrackingType::QUANTITY
            : ($request->input('tracking_type') === TrackingType::QUANTITY->value);

        $rules['pack_size'] = $isQuantityType
            ? ['nullable', 'numeric', 'min:0.01']
            : ['prohibited'];

        $validated = $request->validate($rules);
        $category = ItemCategory::query()->findOrFail($validated['item_category_id']);
        $isMarketing = $category->code === 'merchandise_marketing';
        if ($item && $locked && (($item->category?->code === 'merchandise_marketing') !== $isMarketing)) {
            throw ValidationException::withMessages([
                'item_category_id' => 'Kategori Marketing tidak dapat diubah setelah barang memiliki riwayat stok.',
            ]);
        }
        if ($item && $locked && ($item->category?->is_operational === false || ! $category->is_operational) && $item->item_category_id !== $category->id) {
            throw ValidationException::withMessages(['item_category_id' => 'Kategori barang nonoperasional tidak dapat diubah setelah barang memiliki riwayat stok.']);
        }
        if ($item && $locked && $item->category?->is_operational !== $category->is_operational) {
            throw ValidationException::withMessages(['item_category_id' => 'Jenis penggunaan kategori tidak dapat diubah setelah barang memiliki riwayat stok.']);
        }
        if (! $category->is_operational) {
            foreach (['ownership_mode', 'infrastructure_node_type_id', 'infrastructure_location_kind'] as $field) {
                if ($request->filled($field)) {
                    throw ValidationException::withMessages([$field => 'Atribut ini tidak berlaku untuk barang non Operasional.']);
                }
            }
            $validated['infrastructure_node_type_id'] = null;
            $validated['infrastructure_location_kind'] = null;
        } elseif (($validated['ownership_mode'] ?? null) === OwnershipMode::NOT_APPLICABLE->value) {
            throw ValidationException::withMessages(['ownership_mode' => 'Pilih kepemilikan barang operasional.']);
        }
        if (! $category->is_operational && ($locked ? $item->tracking_type : TrackingType::from($validated['tracking_type'])) !== TrackingType::QUANTITY) {
            throw ValidationException::withMessages([
                'tracking_type' => 'Barang nonoperasional dengan alur Pusat ke Cabang harus menggunakan tracking Kuantitas.',
            ]);
        }
        // Barang terkunci (sudah ada pergerakan) cuma boleh DILEBARKAN ke
        // "Pelanggan & Infrastruktur" (QUANTITY/ROLL) — riwayat lama tetap sah
        // karena tujuan tiap transaksi tercatat sendiri. Mempersempit (mis.
        // dual_use → installable) ditolak: stok yang sudah terpasang di titik
        // jaringan jadi tak punya jalur yang konsisten lagi.
        if ($locked && $category->is_operational && $request->filled('ownership_mode')
            && $request->input('ownership_mode') !== $item->ownership_mode->value) {
            if ($request->input('ownership_mode') !== OwnershipMode::DUAL_USE->value
                || $item->tracking_type === TrackingType::SERIALIZED
                || ! in_array($item->ownership_mode, [OwnershipMode::INSTALLABLE, OwnershipMode::INFRASTRUCTURE_ASSET], true)) {
                throw ValidationException::withMessages(['ownership_mode' => 'Barang yang sudah punya pergerakan gudang hanya bisa diubah ke "Pelanggan & Infrastruktur" (khusus Kuantitas/Roll).']);
            }
            $validated['ownership_mode'] = OwnershipMode::DUAL_USE->value;
        }
        $ownership = $locked
            ? ($validated['ownership_mode'] ?? $item->ownership_mode->value)
            : ($validated['ownership_mode'] ?? OwnershipMode::INSTALLABLE->value);
        if ($category->code === 'modem_ont' && $ownership !== OwnershipMode::INSTALLABLE->value) {
            throw ValidationException::withMessages([
                'ownership_mode' => 'Modem/ONT pelanggan harus menggunakan kepemilikan Dipasang ke Pelanggan.',
            ]);
        }
        if ($item && $category->is_operational && ! $request->exists('infrastructure_node_type_id')) {
            $validated['infrastructure_node_type_id'] = $item->infrastructure_node_type_id;
        }

        $effectiveOwnership = $ownership;
        $nodeTypeId = isset($validated['infrastructure_node_type_id']) ? (int) $validated['infrastructure_node_type_id'] : null;
        $validated['infrastructure_node_type_id'] = $nodeTypeId;
        if ($nodeTypeId !== null && $effectiveOwnership !== OwnershipMode::INFRASTRUCTURE_ASSET->value) {
            throw ValidationException::withMessages(['infrastructure_node_type_id' => 'Tipe node hanya berlaku untuk aset infrastruktur.']);
        }
        if ($item && $item->infrastructure_node_type_id !== $nodeTypeId
            && $item->inventorySerials()->where('status', 'deployed')->exists()) {
            throw ValidationException::withMessages(['infrastructure_node_type_id' => 'Tipe node tidak dapat diganti selama ada SN terpasang.']);
        }

        // Posisi Pemasangan (Task 6 rancangan hierarki §10.4): hanya aset
        // infrastruktur bernomor seri (InventoryService::assertSerialItemFitsLocation()).
        if ($item && $category->is_operational && ! $request->exists('infrastructure_location_kind')) {
            $validated['infrastructure_location_kind'] = $item->infrastructure_location_kind?->value;
        }
        $locationKind = ($validated['infrastructure_location_kind'] ?? null) ?: null;
        $validated['infrastructure_location_kind'] = $locationKind;
        $effectiveTracking = $locked ? $item->tracking_type->value : ($validated['tracking_type'] ?? null);
        if ($locationKind !== null && (
            $effectiveOwnership !== OwnershipMode::INFRASTRUCTURE_ASSET->value
            || $effectiveTracking !== TrackingType::SERIALIZED->value
        )) {
            throw ValidationException::withMessages(['infrastructure_location_kind' => 'Posisi pemasangan hanya untuk aset infrastruktur bernomor seri.']);
        }
        if ($item && $item->infrastructure_location_kind?->value !== $locationKind
            && $item->inventorySerials()->where('status', 'deployed')->exists()) {
            throw ValidationException::withMessages(['infrastructure_location_kind' => 'Posisi pemasangan tidak dapat diganti selama ada SN terpasang.']);
        }
        // Server-side, jangan cuma percaya field `unit` disabled di klien
        // (bisa diakalin lewat devtools) — roll SELALU meter, gak ada jalan
        // lain (koreksi 2026-09-16, akar laporan "tampilan 1.000 roll
        // seharusnya 1.000 meter": item lama sempat kesimpen unit="roll"
        // gara-gara placeholder form yang dulu nyaranin itu).
        if ($isRollType) {
            $validated['unit'] = 'meter';
        } else {
            $validated['meter_per_roll'] = null;
            $validated['minimum_length'] = null;
        }

        if (! $isQuantityType) {
            $validated['pack_size'] = null;
        }

        if (! $locked) {
            $trackingType = TrackingType::from($validated['tracking_type']);
            if ($trackingType === TrackingType::SERIALIZED) {
                // Satu SN satu tempat — DUAL_USE gak berlaku (lihat OwnershipMode).
                if (($validated['ownership_mode'] ?? null) === OwnershipMode::DUAL_USE->value) {
                    throw ValidationException::withMessages(['ownership_mode' => '"Pelanggan & Infrastruktur" hanya untuk barang Kuantitas/Roll, bukan Bernomor Seri.']);
                }
                $validated['ownership_mode'] = $validated['ownership_mode'] ?? OwnershipMode::INSTALLABLE->value;
            } else {
                // QUANTITY/ROLL: boleh INSTALLABLE (default), INFRASTRUCTURE_ASSET
                // (dipasang netap ke titik jaringan — InventoryService::deployQuantity()/
                // deployRoll()), atau DUAL_USE (dua-duanya). Dulu dipaksa INSTALLABLE
                // tanpa celah → jalur deploy QUANTITY/ROLL gak pernah kejangkau dari UI.
                // Nilai lain diturunkan ke INSTALLABLE.
                $submitted = $validated['ownership_mode'] ?? null;
                $validated['ownership_mode'] = in_array($submitted, [OwnershipMode::INSTALLABLE->value, OwnershipMode::INFRASTRUCTURE_ASSET->value, OwnershipMode::DUAL_USE->value], true)
                    ? $submitted
                    : OwnershipMode::INSTALLABLE->value;
            }

            // Non-SERIALIZED gak punya konsep sumber SN sama sekali — paksa
            // false, bukan cuma andalkan `prohibited` (kolom tetap kudu keisi
            // buat `Item::create()`/`update()`).
            $validated['auto_generate_serial'] = $trackingType === TrackingType::SERIALIZED
                ? (bool) $validated['auto_generate_serial']
                : false;
        }

        if (! $category->is_operational) {
            $validated['ownership_mode'] = OwnershipMode::NOT_APPLICABLE->value;
        }

        return $validated;
    }
}
