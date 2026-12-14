<?php

namespace App\Http\Controllers\Warehouse;

use App\Enums\InventoryTransactionType;
use App\Enums\SerialStatus;
use App\Enums\TrackingType;
use App\Http\Controllers\Controller;
use App\Models\InfrastructureBalance;
use App\Models\InfrastructureCable;
use App\Models\InventorySerial;
use App\Models\InventoryTransaction;
use App\Models\Item;
use App\Models\NetworkNode;
use App\Models\Pop;
use App\Services\EffectiveAccessService;
use App\Services\InfrastructureLocationResolver;
use App\Services\NetworkNodeSearchService;
use App\Support\IndonesianDate;
use App\Support\InfrastructureLocation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Barang Terpasang di Infrastruktur — state SAAT INI barang Gudang (SN/qty/
 * kabel) yang nempel di titik infrastruktur jaringan, khusus Gudang Pusat.
 *
 * BEDA dari `WarehouseUsageController` (`/warehouse/usage`): itu log ALUR
 * per periode waktu (hari ini/minggu ini/dll) dari `inventory_transactions`
 * — barang yang sudah DEPLOY lalu RETRIEVE_INFRA tetap nongol di log lama.
 * Halaman ini proyeksi STATE: cuma yang SEKARANG masih di infra, sama pola
 * dengan `InfrastructureBalance` (proyeksi diturunkan dari ledger, bukan
 * sumber kebenaran sendiri — lihat docblock model itu).
 *
 * SENGAJA TIDAK pernah query/join kolom topologi `network_nodes` selain buat
 * breadcrumb teks (nama + rantai leluhur) lewat `InfrastructureLocationResolver`
 * yang sama dipakai Peta Infrastruktur & laporan Usage — tujuan halaman ini
 * justru Gudang Pusat bisa tahu "barang ada di mana" TANPA permission
 * `network_nodes.*` (gak buka Peta/Master Node). Jangan tambah kolom
 * port-mapping/parent_id mentah ke view.
 *
 * Tab (bukan 3 tabel sekaligus) + paginate di level DB (laporan user
 * 2026-11-05: halaman gak kebuka, OOM, gak ada paginate) — SEBELUMNYA
 * `->get()` SELURUH baris ketiga sumber tiap request lalu difilter/di-sort
 * di PHP, meledak begitu datanya ribuan. Sekarang cuma SATU sumber yang
 * di-query per request (tab aktif), scope Region didorong ke WHERE SQL (bukan
 * filter Collection pasca-load), dan breadcrumb di-memo per request supaya
 * SN/qty yang numpuk di node yang sama gak nge-walk pohon node berkali-kali.
 */
class WarehouseInfraStockController extends Controller
{
    private const PER_PAGE = 25;

    /** @var array<string, ?InfrastructureLocation> */
    private array $locationCache = [];

    public function index(Request $request, EffectiveAccessService $access, InfrastructureLocationResolver $locationResolver): View
    {
        $user = auth()->user();
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'cabang_id' => ['nullable', 'integer'],
            'node_id' => ['nullable', 'integer'],
            'node_id_label' => ['nullable', 'string', 'max:500'],
        ]);

        $allowAll = $access->hasAllPopAccess($user);
        $allowedPopIds = $allowAll ? null : array_map('intval', $access->getAllowedPopIds($user));

        // B2 analisa skala 10k: filter Region/barang/SN-lot/lokasi, semuanya
        // didorong ke WHERE SQL. Filter Region = IRISAN dengan scope user,
        // tidak pernah memperluasnya.
        $cabangOptions = Pop::query()->where('type', 'cabang')
            ->when($allowedPopIds !== null, fn ($query) => $query->whereIn('id', $allowedPopIds))
            ->orderBy('name')->get(['id', 'name']);
        $cabangId = isset($validated['cabang_id']) && $cabangOptions->contains('id', (int) $validated['cabang_id'])
            ? (int) $validated['cabang_id'] : null;
        $popIds = $allowedPopIds;
        if ($cabangId !== null) {
            $cabangTree = Pop::query()->where('parent_id', $cabangId)->pluck('id')->map(fn ($id): int => (int) $id)->push($cabangId)->all();
            $popIds = $popIds === null ? $cabangTree : array_values(array_intersect($popIds, $cabangTree));
        }

        // Node di bawah Region yang boleh dilihat, BERAPAPUN dalamnya — subquery
        // `root_pop_id` (bukan daftar ID di PHP). Dulu `whereIn('anchor_pop_id')`
        // cuma menangkap node PUNCAK: SN/qty di ODP/Slot/PON di bawah OLT
        // hilang dari halaman untuk user ber-scope (ditemukan ADHOC-318).
        $scopedNodes = $popIds === null ? null : NetworkNode::query()->select('id')->inPops($popIds);

        $locationNode = isset($validated['node_id']) ? NetworkNode::query()->find($validated['node_id']) : null;
        if ($locationNode !== null && $popIds !== null && ! in_array($locationNode->root_pop_id, $popIds, true)) {
            $locationNode = null; // di luar scope/filter → diabaikan, bukan bocor
        }
        $filters = [
            'pops' => $popIds,
            'nodes' => $scopedNodes,
            'subtree' => $locationNode !== null ? NetworkNode::query()->select('id')->inSubtree($locationNode) : null,
            'q' => trim((string) ($validated['q'] ?? '')),
        ];

        $tab = in_array($request->query('tab'), ['sn', 'qty', 'roll'], true) ? $request->query('tab') : 'sn';

        $paginator = match ($tab) {
            'qty' => $this->paginateBalances($filters, cable: false),
            'roll' => $this->paginateBalances($filters, cable: true),
            default => $this->paginateSerial($filters),
        };

        $rows = match ($tab) {
            'qty' => $this->mapBalanceRows($paginator, $locationResolver, cable: false),
            'roll' => $this->mapBalanceRows($paginator, $locationResolver, cable: true),
            default => $this->mapSerialRows($paginator, $locationResolver),
        };

        return view('warehouse.infra-stock.index', [
            'tab' => $tab,
            'rows' => $rows,
            'paginator' => $paginator,
            'cabangOptions' => $cabangOptions,
            'filters' => [
                'q' => $filters['q'],
                'cabang_id' => $cabangId,
                'node_id' => $locationNode?->id,
                'node_label' => $locationNode !== null ? ($validated['node_id_label'] ?? null) ?: $locationNode->path_label : null,
            ],
        ]);
    }

    /**
     * Node-search khusus halaman ini — Gudang Pusat sengaja TIDAK butuh
     * permission `network_nodes.*` (lihat docblock kelas), jadi tidak bisa
     * memakai `network.nodes.search`. Logic & scope Region sama
     * (`NetworkNodeSearchService`), hanya label yang dikembalikan.
     */
    public function nodeSearch(Request $request, NetworkNodeSearchService $nodeSearch): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'max:100']]);

        return response()->json(['options' => array_map(
            fn (array $option): array => ['id' => $option['id'], 'label' => $option['label'], 'pop' => $option['pop'], 'type' => $option['type']],
            $nodeSearch->search($request->user(), $validated['q']),
        )]);
    }

    /**
     * `%`/`_` ketikan user literal, escape eksplisit (SQLite tanpa default).
     */
    private function likePattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    /**
     * Item yang nama/kodenya cocok kata kunci — subquery, dipakai ketiga tab.
     */
    private function matchingItems(string $term): Builder
    {
        $pattern = $this->likePattern($term);

        return Item::query()->select('id')->where(fn ($query) => $query
            ->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("code LIKE ? ESCAPE '!'", [$pattern]));
    }

    /**
     * @param  array{pops: ?list<int>, nodes: ?Builder, subtree: ?Builder, q: string}  $filters
     */
    private function paginateSerial(array $filters): LengthAwarePaginator
    {
        return InventorySerial::query()
            ->status(SerialStatus::DEPLOYED)
            ->with(['item.category'])
            ->when($filters['pops'] !== null, function ($query) use ($filters) {
                $query->where(function ($q) use ($filters) {
                    $q->whereIn('current_pop_id', $filters['pops'])
                        ->orWhereIn('current_mini_pop_id', $filters['pops'])
                        ->orWhereIn('current_infrastructure_pop_id', $filters['pops'])
                        ->orWhereIn('current_network_node_id', $filters['nodes'])
                        ->orWhereIn('current_infrastructure_slot_id', $filters['nodes'])
                        ->orWhereIn('current_infrastructure_port_id', $filters['nodes']);
                });
            })
            ->when($filters['subtree'] !== null, fn ($query) => $query->where(fn ($q) => $q
                ->whereIn('current_network_node_id', $filters['subtree'])
                ->orWhereIn('current_infrastructure_slot_id', $filters['subtree'])
                ->orWhereIn('current_infrastructure_port_id', $filters['subtree'])))
            ->when($filters['q'] !== '', fn ($query) => $query->where(fn ($q) => $q
                ->whereRaw("serial_number LIKE ? ESCAPE '!'", [$this->likePattern($filters['q'])])
                ->orWhereIn('item_id', $this->matchingItems($filters['q']))))
            ->orderBy('serial_number')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    private function mapSerialRows(LengthAwarePaginator $paginator, InfrastructureLocationResolver $locationResolver): Collection
    {
        $serials = collect($paginator->items());

        // DEPLOY terakhir per SN di halaman ini — satu query `whereIn` buat
        // SEMUA baris halaman (bukan N query per baris). Diurut `id` desc
        // lalu `unique('serial_id')` ambil kemunculan pertama = yang terbaru.
        $latestDeploys = InventoryTransaction::query()
            ->where('type', InventoryTransactionType::DEPLOY->value)
            ->whereIn('serial_id', $serials->pluck('id'))
            ->with('fromTechnician')
            ->orderByDesc('id')
            ->get()
            ->unique('serial_id')
            ->keyBy('serial_id');

        return $serials->map(function (InventorySerial $serial) use ($locationResolver, $latestDeploys) {
            $deploy = $latestDeploys->get($serial->id);

            return [
                'item_name' => $serial->item?->name ?? '-',
                'category_name' => $serial->item?->category?->name ?? '-',
                'serial_number' => $serial->serial_number,
                'breadcrumb' => $this->currentLocationOfCached($serial, $locationResolver)?->breadcrumb() ?? '-',
                'deployed_at' => $deploy?->created_at !== null ? IndonesianDate::date($deploy->created_at) : '-',
                'technician_name' => $deploy?->fromTechnician?->name ?? '-',
                // Klik baris → riwayat lengkap SN itu (Asset Traceability, reuse
                // halaman yang sudah ada — jangan bikin riwayat sendiri di sini).
                'detail_route' => route('warehouse.traceability.index', ['sn' => $serial->serial_number]),
            ];
        })->values();
    }

    /**
     * Sama persis prioritas kolom `InventoryService::currentLocationOf()`
     * (method itu `private`, jadi logiknya diduplikasi SENGAJA di sini, bukan
     * dipanggil langsung) tapi lewat cache per request — kalau N serial di
     * halaman ini numpuk di node yang sama, resolver cuma jalan sekali per
     * node (bukan N kali).
     */
    private function currentLocationOfCached(InventorySerial $serial, InfrastructureLocationResolver $locationResolver): ?InfrastructureLocation
    {
        [$kind, $id] = match (true) {
            $serial->current_infrastructure_port_id !== null => [InfrastructureLocation::PORT, $serial->current_infrastructure_port_id],
            $serial->current_infrastructure_slot_id !== null => [InfrastructureLocation::SLOT, $serial->current_infrastructure_slot_id],
            $serial->current_network_node_id !== null => [InfrastructureLocation::NODE, $serial->current_network_node_id],
            $serial->current_infrastructure_pop_id !== null => [InfrastructureLocation::POP, $serial->current_infrastructure_pop_id],
            $serial->current_mini_pop_id !== null => [InfrastructureLocation::MINI_POP, $serial->current_mini_pop_id],
            default => [null, null],
        };

        return $kind === null ? null : $this->resolveCached($locationResolver, $kind, $id);
    }

    /**
     * Tab Qty dan tab Roll membaca SATU sumber: `infrastructure_balances`
     * (saldo terpasang sekarang). Bedanya cuma jenis barang — `$cable` =
     * barang bertipe roll (lot = kode roll), sisanya qty non-kabel. Sejak B1
     * analisa skala 10k kabel punya saldo lokasi; dulu tab Roll menjumlah
     * ulang SELURUH ledger kabel (UNION 4 jenis gerakan + GROUP BY) tiap
     * halaman — berat di 10k node dan rawan beda hitung dengan jalur lain.
     * Kalau angka diragukan: `php artisan infrastructure:reconcile-balances`.
     *
     * @param  array{pops: ?list<int>, nodes: ?Builder, subtree: ?Builder, q: string}  $filters
     */
    private function paginateBalances(array $filters, bool $cable): LengthAwarePaginator
    {
        $cableItems = Item::query()->select('id')->where('tracking_type', TrackingType::ROLL->value);
        // Meter roll lewat ruas kabel (ADHOC-326) disimpan di lokasi `cable:{id}`
        // tanpa kolom node — supaya tidak terhitung dua kali di node ujung.
        // Akibatnya filter node/scope di bawah tidak pernah menangkapnya: roll
        // kabel hilang dari halaman untuk user ber-scope (ADHOC-332). Kabel
        // ikut lokasi kerjanya = ujung A (pemasok), sama dengan transaksi DEPLOY.
        $cablesAtNodes = fn (Builder $nodes) => InfrastructureCable::query()->select('id')->whereIn('end_a_node_id', $nodes);

        return InfrastructureBalance::query()
            // Toleransi setengah senti — sisa residu desimal bukan barang terpasang.
            ->where('qty', '>', 0.005)
            ->when($cable, fn ($query) => $query->whereIn('item_id', $cableItems), fn ($query) => $query->whereNotIn('item_id', $cableItems))
            ->with(['item.category', 'infrastructureCable.endA', 'infrastructureCable.endB'])
            ->when($filters['pops'] !== null, function ($query) use ($filters, $cablesAtNodes) {
                $query->where(function ($q) use ($filters, $cablesAtNodes) {
                    $q->whereIn('pop_id', $filters['pops'])
                        ->orWhereIn('network_node_id', $filters['nodes'])
                        ->orWhereIn('infrastructure_slot_id', $filters['nodes'])
                        ->orWhereIn('infrastructure_port_id', $filters['nodes'])
                        ->orWhereIn('infrastructure_cable_id', $cablesAtNodes(clone $filters['nodes']));
                });
            })
            ->when($filters['subtree'] !== null, fn ($query) => $query->where(fn ($q) => $q
                ->whereIn('network_node_id', $filters['subtree'])
                ->orWhereIn('infrastructure_slot_id', $filters['subtree'])
                ->orWhereIn('infrastructure_port_id', $filters['subtree'])
                ->orWhereIn('infrastructure_cable_id', $cablesAtNodes(clone $filters['subtree']))))
            ->when($filters['q'] !== '', fn ($query) => $query->where(fn ($q) => $q
                ->whereRaw("lot_no LIKE ? ESCAPE '!'", [$this->likePattern($filters['q'])])
                ->orWhereIn('item_id', $this->matchingItems($filters['q']))))
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    private function mapBalanceRows(LengthAwarePaginator $paginator, InfrastructureLocationResolver $locationResolver, bool $cable): Collection
    {
        return collect($paginator->items())->map(function (InfrastructureBalance $balance) use ($locationResolver, $cable) {
            $location = $this->resolveBalanceLocation($balance, $locationResolver);
            $placement = $location !== null ? $this->latestPlacementAt($balance, $location) : null;

            return [
                'item_name' => $balance->item?->name ?? '-',
                'category_name' => $balance->item?->category?->name ?? '-',
                'unit' => $balance->item?->unit ?? ($cable ? 'meter' : '-'),
                'qty' => (float) $balance->qty,
                'lot_no' => $balance->lot_no !== '' ? $balance->lot_no : null,
                'breadcrumb' => $location?->breadcrumb() ?? '-',
                // Roll milik ruas kabel: lokasi = ujung A, plus kabelnya.
                'cable_label' => $balance->infrastructureCable !== null
                    ? 'Kabel '.$balance->infrastructureCable->code.' ('.$balance->infrastructureCable->routeLabel().')'
                    : null,
                'deployed_at' => $placement?->created_at !== null ? IndonesianDate::date($placement->created_at) : '-',
                'technician_name' => $placement?->fromTechnician?->name ?? $placement?->createdBy?->name ?? '-',
                // Satu baris = satu roll fisik di satu lokasi → riwayat roll itu
                // (Asset Traceability, halaman yang sudah ada).
                'detail_route' => $cable && $balance->lot_no !== ''
                    ? route('warehouse.traceability.index', ['roll' => $balance->lot_no])
                    : null,
            ];
        })->values();
    }

    /**
     * Penempatan TERAKHIR barang saldo ini ke lokasi yang sama persis: DEPLOY,
     * atau tujuan koreksi (ADJUSTMENT `infra_record_correction` qty > 0) —
     * barang yang dipindah lewat koreksi tidak punya DEPLOY di lokasi barunya.
     * Kabel dicocokkan sampai kode roll (`lot_no`). Satu query per baris,
     * dibatasi ukuran halaman (≤25) — bukan dihitung ulang dari seluruh ledger.
     *
     * Lokasi Region: DEPLOY mengisi `to_infrastructure_pop_id`/`to_mini_pop_id`,
     * koreksi hanya `to_pop_id` (`InfrastructureMaterialService::positionOnly()`),
     * jadi ketiganya dicocokkan dengan syarat kolom posisi lebih dalam kosong.
     */
    private function latestPlacementAt(InfrastructureBalance $balance, InfrastructureLocation $location): ?InventoryTransaction
    {
        $query = InventoryTransaction::query()
            ->whereNull('serial_id')
            ->where('item_id', $balance->item_id)
            ->where(fn ($q) => $q->where('type', InventoryTransactionType::DEPLOY->value)
                ->orWhere(fn ($adj) => $adj->where('type', InventoryTransactionType::ADJUSTMENT->value)
                    ->where('reason', 'infra_record_correction')
                    ->where('qty', '>', 0)))
            ->when($balance->lot_no !== '', fn ($q) => $q->whereNotNull('roll_id')->where('lot_no', $balance->lot_no), fn ($q) => $q->whereNull('roll_id'));

        match ($location->kind) {
            InfrastructureLocation::NODE => $query->where('to_network_node_id', $location->id),
            InfrastructureLocation::SLOT => $query->where('to_infrastructure_slot_id', $location->id),
            InfrastructureLocation::PORT => $query->where('to_infrastructure_port_id', $location->id),
            default => $query->whereNull('to_network_node_id')->whereNull('to_infrastructure_slot_id')->whereNull('to_infrastructure_port_id')
                ->where(fn ($q) => $q->where('to_mini_pop_id', $location->id)
                    ->orWhere('to_infrastructure_pop_id', $location->id)
                    ->orWhere(fn ($pop) => $pop->whereNull('to_mini_pop_id')->whereNull('to_infrastructure_pop_id')->where('to_pop_id', $location->id))),
        };

        return $query->with(['fromTechnician', 'createdBy'])->latest('id')->first();
    }

    private function resolveBalanceLocation(InfrastructureBalance $balance, InfrastructureLocationResolver $locationResolver): ?InfrastructureLocation
    {
        [$kind, $id] = match (true) {
            $balance->infrastructureCable !== null => [InfrastructureLocation::NODE, $balance->infrastructureCable->end_a_node_id],
            $balance->infrastructure_port_id !== null => [InfrastructureLocation::PORT, $balance->infrastructure_port_id],
            $balance->infrastructure_slot_id !== null => [InfrastructureLocation::SLOT, $balance->infrastructure_slot_id],
            $balance->network_node_id !== null => [InfrastructureLocation::NODE, $balance->network_node_id],
            $balance->pop_id !== null => [InfrastructureLocation::POP, $balance->pop_id],
            default => [null, null],
        };

        return $kind === null ? null : $this->resolveCached($locationResolver, $kind, $id);
    }

    private function resolveCached(InfrastructureLocationResolver $locationResolver, string $kind, int $id): ?InfrastructureLocation
    {
        $key = "{$kind}:{$id}";
        if (! array_key_exists($key, $this->locationCache)) {
            try {
                $this->locationCache[$key] = $locationResolver->resolve($kind, $id);
            } catch (\Throwable) {
                $this->locationCache[$key] = null;
            }
        }

        return $this->locationCache[$key];
    }
}
