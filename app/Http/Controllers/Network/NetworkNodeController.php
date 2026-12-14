<?php

namespace App\Http\Controllers\Network;

use App\Enums\InfrastructurePortKind;
use App\Enums\InfrastructureSlotKind;
use App\Enums\SerialStatus;
use App\Http\Controllers\Concerns\RedirectsToMasterNode;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerTechnicalDetail;
use App\Models\NetworkNode;
use App\Models\NetworkNodePort;
use App\Models\NetworkNodeType;
use App\Models\Pop;
use App\Services\EffectiveAccessService;
use App\Services\InfrastructureConnectionService;
use App\Services\InfrastructureHierarchyService;
use App\Services\InfrastructurePositionService;
use App\Services\MasterRecordRemovalService;
use App\Services\NetworkNodeAttentionService;
use App\Services\NetworkNodeSearchService;
use App\Services\NetworkNodeService;
use App\Services\NetworkPortAssignmentService;
use App\Services\PonCapacityService;
use App\Services\PopInstalledAssetService;
use App\Support\InfrastructureCutover;
use App\Support\MasterNodeInspector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Master node jaringan ber-port (ODC/ODP/dst) + status port manual.
 * Generalisasi `OdpController` lama: tipe node tidak lagi hardcode "ODP",
 * batas port & ambang Red Zone datang dari flag `network_node_types`.
 *
 * Scope Region: `NetworkNode` tidak punya kolom `pop_id` (region di-resolve
 * dari pohon), jadi `HasPopScope` tidak berlaku — listing lewat
 * `scopeInPops()`, otorisasi per-record lewat `authorizeNodeScope()` yang
 * memakai `inPops()` yang sama (bukan `resolvePop()` — alasannya di docblock
 * `authorizeNodeScope()`).
 */
class NetworkNodeController extends Controller
{
    use RedirectsToMasterNode;

    public function __construct(private readonly EffectiveAccessService $access) {}

    /**
     * Relasi berat yang cuma dibutuhkan blok inspector (grid port + penghuni,
     * aset terpasang). Dimuat untuk SATU node yang sedang dibuka — bukan
     * seluruh `$nodes` (P4 analisa skala 10k, ADHOC-318 lanjutan). Dulu
     * index memuat ini untuk semua perangkat sekaligus karena tiap perangkat
     * dirender jadi blok inspector tersembunyi: ribuan port + pelanggan per
     * request walau user cuma melihat satu node.
     *
     * @var list<string>
     */
    private const INSPECTOR_RELATIONS = [
        'ports.activeAssignment.customer', 'ports.activeAssignment.targetNode',
        'deployedSerials.item', 'infrastructureBalances.item',
    ];

    /**
     * Daftar perangkat Master Node (tanpa Slot/PON/Port dan ODP anak PON)
     * versi RINGAN — cukup untuk pohon, penghitung, dan pilihan relokasi.
     * Satu sumber untuk `index()` dan `inspector()` supaya inspector yang
     * dimuat lazy identik dengan yang dirender server saat `?node=`.
     *
     * @return array{nodes: \Illuminate\Database\Eloquent\Collection<int, NetworkNode>, cabangByNodeId: Collection<int, ?int>}
     */
    private function deviceListing(): array
    {
        $user = auth()->user();
        $positionCodes = NetworkNode::positionTypeCodes();
        // Slot/PON/Port dan apa pun yang tergantung di bawahnya (ODP anak PON)
        // SENGAJA tidak dimuat: memuat ~10 ribu baris posisi (16 Slot × 8
        // PON × 60 OLT, rancangan §8) membuat halaman O(N²) — select relokasi
        // berisi semua node. Posisi & ODP-nya dibuka dari pohon (lazy) dan
        // halaman Detail masing-masing.
        $nodes = NetworkNode::query()
            ->when(! $this->access->hasAllPopAccess($user), fn ($query) => $query->inPops($this->access->getAllowedPopIds($user)))
            ->whereDoesntHave('nodeType', fn ($query) => $query->whereIn('code', $positionCodes))
            ->where(fn ($query) => $query->whereNull('parent_id')
                ->orWhereDoesntHave('parent.nodeType', fn ($type) => $type->whereIn('code', $positionCodes)))
            ->with('nodeType', 'anchorPop.parent', 'parent')
            ->withCount(['ports', 'ports as used_ports_count' => fn ($query) => $query->where('is_used', true)])
            ->orderBy('code')
            ->get();
        // Sambungkan relasi `parent` ke instance yang SUDAH dimuat: tanpa ini
        // `effectiveLocation()`/`resolvePop()` di blok inspector naik rantai
        // induk lewat `find()` per leluhur (N query per node).
        $loadedById = $nodes->keyBy('id');
        foreach ($nodes as $loaded) {
            if ($loaded->parent_id !== null && $loadedById->has($loaded->parent_id)) {
                $loaded->setRelation('parent', $loadedById->get($loaded->parent_id));
            }
        }
        // Region tiap node dihitung SEKALI per anchor Region (memo), bukan
        // `Pop::resolveCabangId($node->resolvePop()?->id)` per node — itu
        // 2-3 query per node.
        $cabangIdByAnchor = [];
        $cabangByNodeId = $nodes->mapWithKeys(function (NetworkNode $node) use (&$cabangIdByAnchor): array {
            $top = $node;
            $guard = 0;
            while ($top->parent_id !== null && $top->relationLoaded('parent') && $top->parent !== null && $guard++ < 64) {
                $top = $top->parent;
            }
            if ($top->anchor_pop_id === null) {
                return [$node->id => Pop::resolveCabangId($node->resolvePop()?->id)];
            }

            return [$node->id => $cabangIdByAnchor[$top->anchor_pop_id] ??= Pop::resolveCabangId($top->anchor_pop_id)];
        });

        return ['nodes' => $nodes, 'cabangByNodeId' => $cabangByNodeId];
    }

    /**
     * Label breadcrumb tiap perangkat ("Region / POP / OLT / ..."),
     * dihitung di memori dari `$nodes` yang sudah dimuat.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, NetworkNode>  $nodes
     * @return array<int, string>
     */
    private function deviceBreadcrumbLabels(\Illuminate\Database\Eloquent\Collection $nodes): array
    {
        $nodesById = $nodes->keyBy('id');
        $labels = [];
        $labelFor = function (NetworkNode $node) use (&$labelFor, &$labels, $nodesById): string {
            if (isset($labels[$node->id])) {
                return $labels[$node->id];
            }

            $parent = $node->parent_id ? $nodesById->get($node->parent_id) : null;
            $anchor = $node->anchorPop;
            $prefix = $parent ? $labelFor($parent) : implode(' / ', array_filter([$anchor?->parent?->name, $anchor?->name]));

            return $labels[$node->id] = trim($prefix.' / '.$node->name, ' /');
        };
        foreach ($nodes as $node) {
            $labelFor($node);
        }

        return $labels;
    }

    /**
     * Target relokasi "node induk" = node non-ODP (perangkat/Server/node
     * lama). ODP tidak pernah jadi induk node lain di model baru; PON tujuan
     * relokasi ODP dicari di server (`network.nodes.pon-search`).
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, NetworkNode>  $nodes
     * @return \Illuminate\Database\Eloquent\Collection<int, NetworkNode>
     */
    private function relocateTargets(\Illuminate\Database\Eloquent\Collection $nodes): \Illuminate\Database\Eloquent\Collection
    {
        return $nodes->reject(fn (NetworkNode $node): bool => $node->nodeType?->code === 'odp')->values();
    }

    public function index(NetworkNodeAttentionService $attention): View
    {
        $user = auth()->user();
        ['nodes' => $nodes, 'cabangByNodeId' => $cabangByNodeId] = $this->deviceListing();
        $loadedById = $nodes->keyBy('id');
        $pops = Pop::forUser($user)->where('status', 'active')->orderBy('name')->get();
        $nodeTypes = NetworkNodeType::where('is_active', true)->orderBy('sort_order')->get();
        $parentOptions = $nodes;
        $relocateTargets = $this->relocateTargets($nodes);
        $treeChildren = $parentOptions->groupBy(fn (NetworkNode $node) => $node->parent_id ?? 0);
        $nodesById = $parentOptions->keyBy('id');
        $topologyPops = Pop::forUser($user)
            ->whereIn('type', ['pusat', 'cabang', 'mini_pop'])
            ->where('status', 'active')
            ->orderBy('name')
            ->get();
        $visiblePopIds = $topologyPops->pluck('id')->all();
        $visiblePopsById = $topologyPops->keyBy('id');
        $uplinkPopChildren = $topologyPops
            ->filter(function (Pop $pop) use ($nodesById, $visiblePopsById): bool {
                $uplink = $nodesById->get($pop->uplink_node_id);
                $parentPop = $visiblePopsById->get($pop->parent_id);

                return $uplink !== null && $parentPop !== null
                    && $uplink->resolvePop()?->id === $parentPop->id;
            })
            ->groupBy('uplink_node_id');
        $linkedPopIds = $uplinkPopChildren->flatten()->pluck('id')->all();
        $topologyPopChildren = $topologyPops
            ->reject(fn (Pop $pop): bool => in_array($pop->id, $linkedPopIds, true))
            ->groupBy(fn (Pop $pop): int => in_array($pop->parent_id, $visiblePopIds, true) ? $pop->parent_id : 0);
        $rootNodesByPop = $parentOptions
            ->filter(fn (NetworkNode $node): bool => $node->parent_id === null || ! $nodesById->has($node->parent_id))
            ->groupBy(fn (NetworkNode $node): int => (int) $node->anchor_pop_id);

        $breadcrumbLabels = $this->deviceBreadcrumbLabels($nodes);

        $totalNodesCount = $parentOptions->count();
        $totalPortsCount = (int) $parentOptions->sum('ports_count');
        $totalUsedPortsCount = (int) $parentOptions->sum('used_ports_count');
        $redZoneNodesCount = $parentOptions->filter(fn ($n) => $n->isInRedZone())->count();

        $customerCabangMap = [];
        foreach ($topologyPops as $pop) {
            $customerCabangMap[$pop->id] = Pop::resolveCabangId($pop->id);
        }
        $availableCustomers = ! empty($visiblePopIds)
            ? Customer::query()
                ->whereIn('pop_id', $visiblePopIds)
                ->whereDoesntHave('portAssignments', fn ($q) => $q->where('active_key', 1))
                ->orderBy('full_name')
                ->limit(500)
                ->get(['id', 'full_name', 'customer_code', 'cid', 'pop_id'])
                ->map(fn ($cust) => [
                    'id' => $cust->id,
                    'full_name' => $cust->full_name,
                    'customer_code' => $cust->customer_code ?: ($cust->cid ?: '#'.$cust->id),
                    'pop_id' => $cust->pop_id,
                    'cabang_id' => $customerCabangMap[$cust->pop_id] ?? $cust->pop_id,
                ])->values()
            : collect();

        $hierarchy = app(InfrastructureHierarchyService::class)->build($user);
        $unseenNodeIds = $attention->unseenNodeIds($user);

        // `?node=` memilih ulang node yang terakhir dibuka: inspector menulis
        // parameter ini ke URL (history.replaceState) saat node dipilih, jadi
        // form di panel perangkat yang gagal validasi lalu `back()` mendarat
        // di node yang sama, bukan selalu node pertama. Hanya dipakai bila
        // node itu memang ada di `$nodes` (sudah ter-scope Region) — id di luar
        // scope diabaikan diam-diam, tidak 403 dan tidak membocorkan apa pun.
        $requestedNodeId = request()->integer('node');
        $selectedPosition = $requestedNodeId > 0 && ! $nodes->contains('id', $requestedNodeId)
            ? $this->selectedPositionPayload($requestedNodeId)
            : null;

        // ODP di bawah PON (umpan balik user 2026-10-26, putaran UI 3): ODP
        // HARUS tampil dengan inspector ODP yang sama (grid port, Hubungkan,
        // Tambah Port, modal port, tab Lokasi & Relokasi) dari mana pun dipilih.
        // ODP anak PON sengaja tidak ada di `$nodes` (fix C2), jadi yang
        // dipilih lewat `?node=` dimuat SENDIRIAN — tepat satu node, eager-load
        // sama dengan `$nodes`, rantai induk disambung ke instance perangkat
        // yang sudah dimuat. Jumlah query tambahan konstan, berapa pun ODP/PON-
        // nya (dites). Ditaruh di `$inspectorNodes`, BUKAN di `$nodes`: `$nodes`
        // juga sumber pohon/penghitung — induk PON-nya tidak ada di sana, jadi
        // ODP itu akan muncul sebagai node akar palsu dan ikut terhitung.
        $inspectorNodes = collect();
        $inspectorPopLabels = [];
        $treeOpenIds = [];
        $selectedOdp = $requestedNodeId > 0 && $selectedPosition === null && ! $nodes->contains('id', $requestedNodeId)
            ? $this->selectedOdpUnderPon($requestedNodeId)
            : null;
        if ($selectedOdp !== null) {
            // uplinkPon(), bukan parent: ODP bertingkat induknya ODP (ADHOC-325).
            $pon = $selectedOdp->uplinkPon();
            $slot = $pon->parent;
            $device = $slot?->parent_id !== null ? $loadedById->get($slot->parent_id) : null;
            if ($slot !== null && $device !== null) {
                $slot->setRelation('parent', $device);
            }
            $devicePart = $device !== null ? ($breadcrumbLabels[$device->id] ?? $device->name) : (string) $slot?->parent?->code;
            $breadcrumbLabels[$selectedOdp->id] = trim(implode(' / ', array_filter([
                $devicePart, $slot?->displayName(), $pon->displayName(), $selectedOdp->name,
            ])), ' /');
            $cabangByNodeId->put($selectedOdp->id, $device !== null && $cabangByNodeId->has($device->id)
                ? $cabangByNodeId->get($device->id)
                : Pop::resolveCabangId($selectedOdp->resolvePop()?->id));
            // ODP anak PON tidak punya anchor sendiri — header "Region:" memakai
            // region hasil resolusi rantai induk, bukan "—".
            $inspectorPopLabels[$selectedOdp->id] = $selectedOdp->resolvePop()?->name;
            $inspectorNodes = collect([$selectedOdp]);
            $treeOpenIds = array_values(array_filter([$slot?->parent_id, $slot?->id, $pon->id]));
        } elseif ($selectedPosition !== null) {
            $treeOpenIds = $this->ancestorIds($requestedNodeId);
        }

        $selectedNodeId = $requestedNodeId > 0 && ($nodes->contains('id', $requestedNodeId) || $selectedPosition !== null || $selectedOdp !== null)
            ? $requestedNodeId
            : $nodes->first(fn (NetworkNode $candidate): bool => ! in_array($candidate->nodeType?->code, ['pon_port', 'olt_card', 'aggregation_switch', 'backbone', 'feeder', 'drop_cable'], true))?->id;

        // Inspector dirender server HANYA untuk perangkat terpilih; perangkat
        // lain dimuat saat diklik lewat `inspector()` (URL dari `$inspectorUrls`,
        // dirender server — klien tidak merakit path).
        if ($selectedOdp === null && $loadedById->has($selectedNodeId)) {
            $inspectorNodes = collect([$loadedById->get($selectedNodeId)->load(self::INSPECTOR_RELATIONS)]);
        }
        $inspectorUrls = $nodes->mapWithKeys(fn (NetworkNode $node): array => [$node->id => route('network.nodes.inspector', $node)]);
        $popPanelUrls = $topologyPops->mapWithKeys(fn (Pop $pop): array => [$pop->id => route('network.pops.panel', $pop)]);

        return view('network.nodes.index', compact(
            'popPanelUrls',
            'nodes', 'pops', 'nodeTypes', 'parentOptions', 'treeChildren', 'breadcrumbLabels',
            'totalNodesCount', 'totalPortsCount', 'totalUsedPortsCount', 'redZoneNodesCount',
            'topologyPops', 'topologyPopChildren', 'uplinkPopChildren', 'rootNodesByPop', 'availableCustomers', 'hierarchy',
            'unseenNodeIds', 'relocateTargets', 'cabangByNodeId', 'selectedNodeId', 'selectedPosition',
            'inspectorNodes', 'inspectorPopLabels', 'treeOpenIds', 'inspectorUrls'
        ));
    }

    /**
     * Panel Pusat/Region/POP. Region di luar scope user → 403.
     */
    public function popPanel(Pop $pop, PopInstalledAssetService $assets): View
    {
        $user = auth()->user();
        abort_unless(Pop::forUser($user)->whereKey($pop->id)->exists(), 403);
        $pop->load('parent');

        return view('network.nodes._panel-pop', [
            'pop' => $pop,
            'childPops' => Pop::forUser($user)->where('parent_id', $pop->id)->orderBy('name')->get(),
            'assetGroups' => $assets->forPop($pop),
        ]);
    }

    /**
     * Potongan inspector untuk SATU node, dimuat saat node diklik di pohon
     * (P4 analisa skala 10k): perangkat Master Node, atau ODP anak PON.
     * Memakai loader ter-scope yang sama dengan pemilihan lewat `?node=`,
     * jadi isinya identik dengan yang dirender server. Node di luar scope /
     * posisi (Slot/PON) → 404 (tidak membocorkan keberadaannya).
     */
    public function inspector(NetworkNode $node): View
    {
        $odp = $this->selectedOdpUnderPon($node->id);
        if ($odp !== null) {
            $pop = $odp->resolvePop();

            return view('network.nodes._inspector-node', [
                'inspectorNodes' => collect([$odp]),
                'treeChildren' => collect(),
                'breadcrumbLabels' => [$odp->id => $this->positionPath($odp->parent).' / '.$odp->name],
                'cabangByNodeId' => collect([$odp->id => Pop::resolveCabangId($pop?->id)]),
                'inspectorPopLabels' => [$odp->id => $pop?->name],
                'relocateTargets' => collect(),
                'pops' => collect(),
            ]);
        }

        ['nodes' => $nodes, 'cabangByNodeId' => $cabangByNodeId] = $this->deviceListing();
        $device = $nodes->firstWhere('id', $node->id);
        abort_if($device === null, 404);

        return view('network.nodes._inspector-node', [
            'inspectorNodes' => collect([$device->load(self::INSPECTOR_RELATIONS)]),
            'treeChildren' => $nodes->groupBy(fn (NetworkNode $candidate) => $candidate->parent_id ?? 0),
            'breadcrumbLabels' => $this->deviceBreadcrumbLabels($nodes),
            'cabangByNodeId' => $cabangByNodeId,
            'inspectorPopLabels' => [],
            'relocateTargets' => $this->relocateTargets($nodes),
            'pops' => Pop::forUser(auth()->user())->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    /**
     * ODP anak PON yang diminta `?node=`, dimuat dengan eager-load yang sama
     * dengan `$nodes` di `index()` (port + penghuni, aset, anchor) supaya blok
     * inspector ODP-nya dirender tanpa query per port. Scope Region = `inPops()`
     * yang sama dengan listing; di luar scope / bukan ODP / induknya bukan
     * PON → null, diabaikan diam-diam seperti `?node=` lain (tidak 403, tidak
     * membocorkan keberadaannya).
     */
    private function selectedOdpUnderPon(int $nodeId): ?NetworkNode
    {
        $user = auth()->user();
        $odp = NetworkNode::query()
            ->when(! $this->access->hasAllPopAccess($user), fn ($query) => $query->inPops($this->access->getAllowedPopIds($user)))
            ->whereHas('nodeType', fn ($query) => $query->where('code', 'odp'))
            ->with(
                'nodeType', 'ports.activeAssignment.customer', 'ports.activeAssignment.targetNode',
                'anchorPop.parent', 'parent.nodeType', 'parent.parent.nodeType', 'deployedSerials.item', 'infrastructureBalances.item'
            )
            ->withCount(['ports', 'ports as used_ports_count' => fn ($query) => $query->where('is_used', true)])
            ->find($nodeId);

        return $odp !== null && $odp->uplinkPon() !== null ? $odp : null;
    }

    /**
     * Leluhur Slot/PON terpilih (paling banyak tiga langkah naik, satu query
     * kecil per langkah) — dipakai pohon lazy untuk membuka cabang OLT → Slot
     * sampai baris terpilih terlihat setelah PRG `?node=`.
     *
     * @return list<int>
     */
    private function ancestorIds(int $nodeId): array
    {
        $ids = [];
        $parentId = NetworkNode::query()->whereKey($nodeId)->value('parent_id');
        $guard = 0;
        while ($parentId !== null && $guard++ < 3) {
            $ids[] = (int) $parentId;
            $parentId = NetworkNode::query()->whereKey($parentId)->value('parent_id');
        }

        return array_reverse($ids);
    }

    /**
     * `?node=` yang menunjuk Slot/PON: posisi SENGAJA tidak ada di `$nodes`
     * (fix C2), jadi pemilihan ulang setelah PRG dari panel Slot/PON butuh
     * data inspector-nya sendiri — SATU node saja, bentuknya sama dengan
     * baris JSON `children()` yang dipakai klik di pohon. Node di luar scope
     * atau bukan Slot/PON → null (diabaikan diam-diam seperti `?node=` lain,
     * tidak 403 dan tidak membocorkan keberadaannya).
     *
     * @return array{id: int, type: string, label: string, path: string, url: string, panel_url: string}|null
     */
    private function selectedPositionPayload(int $nodeId): ?array
    {
        $user = auth()->user();
        $node = NetworkNode::query()
            ->when(! $this->access->hasAllPopAccess($user), fn ($query) => $query->inPops($this->access->getAllowedPopIds($user)))
            ->with('nodeType')
            ->find($nodeId);

        if ($node === null || ! ($node->isSlot() || $node->isPon())) {
            return null;
        }

        return MasterNodeInspector::positionPayload($node, $this->positionPath($node));
    }

    public function store(Request $request, NetworkNodeService $service): RedirectResponse
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        // ODP tidak punya kolom Nama (permintaan user 2026-12-08): nama = kode.
        if (NetworkNodeType::query()->whereKey($request->integer('node_type_id'))->value('code') === 'odp') {
            $request->merge(['name' => $request->input('code')]);
        }
        $user = auth()->user();
        $popRule = $this->access->hasAllPopAccess($user)
            ? Rule::exists('pops', 'id')
            : Rule::in($this->access->getAllowedPopIds($user));

        $validated = $request->validate([
            'node_type_id' => ['required', 'integer', Rule::exists('network_node_types', 'id')->where('is_active', true)],
            'parent_id' => ['nullable', 'integer', Rule::exists('network_nodes', 'id')],
            'anchor_pop_id' => ['nullable', 'integer', $popRule],
            'code' => ['required', 'string', 'max:50', Rule::unique('network_nodes', 'code')],
            'name' => ['required', 'string', 'max:150'],
            'capacity' => ['nullable', 'integer', 'min:0', 'max:1000'],
            // Kapasitas Rak = teks deskripsi saja ("42U"), disimpan di `notes`.
            // SENGAJA bukan kolom `capacity`: kolom itu dihitung & divalidasi
            // (slot/port) dan ikut laporan; keterangan Rak tidak boleh ikut.
            'capacity_note' => ['nullable', 'string', 'max:100'],
            ...$this->locationRules(),
        ]);

        $parent = isset($validated['parent_id']) ? NetworkNode::findOrFail($validated['parent_id']) : null;
        $anchor = isset($validated['anchor_pop_id']) ? Pop::findOrFail($validated['anchor_pop_id']) : null;
        try {
            NetworkNodeService::assertPlacement($parent, $anchor);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['parent_id' => $exception->getMessage()]);
        }

        if ($parent !== null) {
            $this->authorizeNodeScope($parent);
        }

        $nodeType = NetworkNodeType::findOrFail($validated['node_type_id']);

        // Slot/PON/Port Switch HANYA lewat InfrastructurePositionService
        // (form Generate struktur / Tambah Slot / Tambah PON): di sana nomor
        // unik per induk, kode turunan, dan satuan kapasitas dijaga. Lewat
        // jalur generik ini POST buatan tangan bisa membuat "PON" tanpa
        // nomor dengan kode bebas — identitas posisinya rusak sejak lahir.
        if (in_array($nodeType->code, NetworkNode::positionTypeCodes(), true)) {
            throw ValidationException::withMessages([
                'node_type_id' => 'Slot/PON/Port dibuat lewat Generate struktur atau form Tambah Slot/PON pada perangkat, bukan form node umum.',
            ]);
        }

        // ODP wajib anak langsung PON (rancangan "Slot & PON sebagai node"
        // §2.4/§7, Task 12) — uplink sekarang murni `parent_id`, bukan lagi
        // sambungan `infrastructure_connections` terpisah (tabel itu + model
        // InfrastructurePort sudah dibuang Task 9). Dicek eksplisit di sini
        // (bukan cuma lewat `network_node_type_rules`) supaya pesannya jelas
        // dan tidak bergantung ke baris aturan lama (`odc`) yang sengaja
        // ditutup tapi belum tentu ikut dihapus dari tabel aturan.
        // ADHOC-325: induk ODP boleh ODP lain (bertingkat) asal rantainya ke PON.
        if ($nodeType->code === 'odp' && ! NetworkNodeService::isValidOdpParent($parent)) {
            throw ValidationException::withMessages(['parent_id' => 'ODP wajib dibuat di bawah PON, atau di bawah ODP lain yang tersambung ke PON.']);
        }

        if (in_array($nodeType->code, InfrastructureCutover::LEGACY_NODE_TYPES, true)) {
            InfrastructureCutover::assertLegacyWriteAllowed('node_type_id', "Node {$nodeType->name}");
        }
        try {
            $service->assertTypePlacement($nodeType, $parent, $anchor);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['parent_id' => $exception->getMessage()]);
        }
        $this->assertNotServerType($nodeType);
        $isDevice = InfrastructureSlotKind::forDeviceTypeCode($nodeType->code) !== null;
        $hasLegacyPorts = $nodeType->has_ports && ! $isDevice;
        $portCount = $hasLegacyPorts ? (int) ($validated['capacity'] ?? 0) : 0;

        if ($hasLegacyPorts && $portCount < 1) {
            throw ValidationException::withMessages(['capacity' => 'Kapasitas port wajib minimal satu.']);
        }

        if ($nodeType->max_ports !== null && $portCount > $nodeType->max_ports) {
            throw ValidationException::withMessages(['capacity' => "Kapasitas maksimal {$nodeType->max_ports} port."]);
        }

        $node = DB::transaction(function () use ($validated, $parent, $anchor, $nodeType, $portCount, $hasLegacyPorts): NetworkNode {
            $node = NetworkNode::create([
                'parent_id' => $parent?->id,
                'anchor_pop_id' => $anchor?->id,
                'node_type_id' => $nodeType->id,
                'code' => $validated['code'],
                'name' => trim($validated['name']),
                'capacity' => $hasLegacyPorts || $nodeType->code === 'rak' ? null : ($validated['capacity'] ?? null),
                'notes' => $nodeType->code === 'rak' ? ($validated['capacity_note'] ?? null) : null,
                'status' => 'active',
                ...array_intersect_key($validated, array_flip(['address', 'village', 'district', 'city', 'latitude', 'longitude'])),
            ]);

            for ($number = 1; $number <= $portCount; $number++) {
                $node->ports()->create(['number' => $number, 'is_used' => false]);
            }

            AuditLog::log($node, 'create', null, $node->only(['code', 'name', 'node_type_id', 'parent_id', 'anchor_pop_id', 'status']));

            return $node;
        });

        // PRG ke Detail record baru (docs/PRG_REDIRECT_CONVENTION.md): form
        // "Tambah ODP" di halaman PON tidak boleh mendarat di Master Node yang
        // tidak memuat ODP anak PON sama sekali (lazy) — user tak bisa melihat
        // hasilnya.
        // Dari panel PON Master Node (`master_node` = PON) kembali ke PON itu
        // terpilih — ODP barunya tampil di daftar ODP panel tersebut.
        return $this->redirectToNodeContext($request, redirect()->route('network.nodes.show', $node)->with('success', 'Node berhasil ditambahkan.'), $node->id);
    }

    public function show(NetworkNode $node, NetworkNodeAttentionService $attention): View
    {
        $this->authorizeNodeScope($node);
        $attention->markSeen(auth()->user(), $node);
        $node->load([
            'nodeType',
            'ports.activeAssignment.customer.customerTechnicalDetail',
            'ports.activeAssignment.customer.customerDevice',
            'ports.activeAssignment.customer.inventorySerials' => fn ($query) => $query
                ->where('status', SerialStatus::INSTALLED->value)
                ->with('item.category'),
            'ports.activeAssignment.targetNode',
            'ports.activeAssignment.targetPort',
            'children.nodeType',
            'deployedSerials.item',
            'infrastructureBalances.item',
        ]);

        $user = auth()->user();
        $cabangPopId = Pop::resolveCabangId($node->resolvePop()?->id);
        $popIds = $cabangPopId !== null
            ? Pop::query()->where('id', $cabangPopId)->orWhere('parent_id', $cabangPopId)->pluck('id')->all()
            : [];
        $availableCustomers = $node->nodeType?->code === 'odp' && ! empty($popIds)
            ? Customer::query()
                ->whereIn('pop_id', $popIds)
                ->whereDoesntHave('portAssignments', fn ($q) => $q->where('active_key', 1))
                ->orderBy('full_name')
                ->limit(200)
                ->get(['id', 'full_name', 'customer_code', 'cid', 'pop_id'])
            : collect();

        return view('network.nodes.show', [
            'node' => $node,
            'hierarchy' => app(InfrastructureHierarchyService::class)->build($user),
            'nodeTypes' => NetworkNodeType::query()->where('is_active', true)->orWhere('id', $node->node_type_id)->orderBy('sort_order')->get(),
            'location' => $node->effectiveLocation(),
            'availableCustomers' => $availableCustomers,
            'infrastructureActions' => $node->deviceInfrastructureActions()->with(['task', 'technician'])->latest('performed_at')->limit(20)->get(),
            'canViewDeviceSerials' => $user->hasPermission('customers.detail.devices.view_sensitive'),
            'allowedCustomerPopIds' => $this->access->hasAllPopAccess($user) ? null : $this->access->getAllowedPopIds($user),
            // Halaman Detail OLT/Switch memakai partial level-perangkat yang
            // sama dengan panel Master Node (daftar Slot + kapasitas); PON/
            // Port tiap Slot dibuka di Detail Slot — satu level per halaman.
            'deviceSlots' => InfrastructureSlotKind::forDeviceTypeCode($node->nodeType?->code) !== null
                ? $node->slots()->with(['nodeType', 'children' => fn ($q) => $q->orderBy('number'), 'children.nodeType'])->withCount('children')->get()
                : collect(),
        ]);
    }

    /**
     * Anak langsung satu node, dimuat JIT (Task 11, rancangan "Slot & PON
     * sebagai node" §7) — Master Node default-nya tidak memuat Slot ke
     * bawah sama sekali (`InfrastructureHierarchyService::build()` dengan
     * `$withPositions = false`), supaya payload halaman gak ikut menyeret
     * ribuan baris PON/Port yang belum dibuka usernya. Dipanggil Alpine
     * lewat `data-children-url` yang dirender server-side (`route()`),
     * BUKAN dirakit dari id/type di klien (konvensi CLAUDE.md).
     *
     * Scope Region sama dengan `show()`/`markSeen()` — `authorizeNodeScope()`,
     * jadi node di luar scope dapat 403, bukan bocor lewat endpoint lain.
     */
    public function children(NetworkNode $node, PonCapacityService $ponCapacity): JsonResponse
    {
        $this->authorizeNodeScope($node);

        $children = $node->children()
            ->with('nodeType')
            ->withCount(['children', 'ports', 'ports as used_ports_count' => fn ($query) => $query->where('is_used', true)])
            ->orderBy('number')
            ->orderBy('code')
            ->get();

        // Satu query agregat untuk seluruh PON anak (Slot 16 PON = 1 query,
        // bukan 16).
        $ponSummaries = $ponCapacity->summaries($children->filter(fn (NetworkNode $child): bool => $child->isPon()));
        // Jalur induk dihitung SEKALI per permintaan (maks. dua query naik
        // induk), lalu tiap anak cukup menambahkan labelnya sendiri.
        $node->loadMissing('nodeType');
        $parentPath = $this->positionPath($node);

        return response()->json(['children' => $children->map(function (NetworkNode $child) use ($ponSummaries, $parentPath): array {
            $capacity = null;
            $used = null;
            if ($child->isPon()) {
                $capacity = $ponSummaries[$child->id]['capacity'];
                $used = $ponSummaries[$child->id]['used'];
            } elseif ($child->isSlot()) {
                // Definisi sama dengan panel OLT: terpakai Slot = PON/Port
                // terdata, kapasitas = kapasitas Slot (null = belum didata).
                $capacity = $child->capacity;
                $used = (int) $child->children_count;
            } elseif ((bool) $child->nodeType?->has_ports) {
                $capacity = (int) $child->ports_count;
                $used = (int) $child->used_ports_count;
            } else {
                $capacity = $child->capacity;
            }

            return [
                'id' => $child->id,
                'key' => 'node:'.$child->id,
                'type' => $child->nodeType?->code ?? 'other',
                'label' => $child->isPosition() ? $child->displayName() : $child->code,
                'has_children' => (int) $child->children_count > 0,
                'capacity' => $capacity,
                'used' => $used,
                'record_status' => $child->record_status?->value,
                'url' => match (true) {
                    $child->isSlot() => route('network.infrastructure-slots.show', $child),
                    $child->isPort() => route('network.infrastructure-ports.show', $child),
                    default => route('network.nodes.show', $child),
                },
                // URL anak & target POST dirender DI SINI (server), bukan
                // dirakit Alpine dari id — pohon lazy bertingkat dan form
                // "Tambah PON" di modal hanya memilih di antara URL ini
                // (konvensi CLAUDE.md, PostTargetRenderedServerSideTest).
                'children_url' => (int) $child->children_count > 0 ? route('network.nodes.children', $child) : null,
                'store_port_url' => $child->isSlot() ? route('network.infrastructure-slots.ports.store', $child) : null,
                // Slot/PON bisa DIPILIH di pohon: inspector kanan memuat panel
                // per level dari URL ini (dirender server, bukan dirakit klien).
                // null = baris tetap tautan ke Detail (ODP, Port Switch). OLT/
                // Switch tidak lewat sini: mereka ada di `$nodes` dan dipilih
                // lewat inspector biasa (`selectNode`).
                'panel_url' => $child->isSlot() || $child->isPon() ? route('network.nodes.panel', $child) : null,
                // ODP dipilih lewat Master Node `?node=` (putaran UI 3): index
                // memuat SATU ODP itu dengan inspector ODP lengkap (grid port,
                // modal port, relokasi). URL dirender di sini, bukan dirakit klien.
                'select_url' => $child->nodeType?->code === 'odp' ? route('network.nodes.index', ['node' => $child->id]) : null,
                'inspector_url' => $child->nodeType?->code === 'odp' ? route('network.nodes.inspector', $child) : null,
                'path' => $parentPath.' / '.($child->isPosition() ? $child->displayName() : $child->code),
            ];
        })->values()]);
    }

    /**
     * Daftar PON milik satu OLT, berlabel jalur "OLT / Slot n / PON m" —
     * sumber pilihan "PON induk" di modal Tambah ODP dan relokasi ODP di
     * Master Node. Dimuat per OLT (bukan semua PON sekaligus di halaman):
     * satu deploy bisa punya ribuan PON. Scope Region sama dengan `children()`
     * lewat `authorizeNodeScope()` — OLT region lain 403, jadi PON-nya tidak
     * pernah bocor ke pilihan.
     */
    public function ponOptions(NetworkNode $node): JsonResponse
    {
        $this->authorizeNodeScope($node);
        $node->loadMissing('nodeType');
        abort_unless(InfrastructureSlotKind::forDeviceTypeCode($node->nodeType?->code) === InfrastructureSlotKind::OLT, 404);

        $pons = NetworkNode::query()
            ->whereIn('parent_id', $node->slots()->reorder()->select('network_nodes.id'))
            ->whereHas('nodeType', fn ($query) => $query->where('code', InfrastructurePortKind::PON->typeCode()))
            ->with('parent')
            ->get()
            ->sortBy(fn (NetworkNode $pon): array => [(int) $pon->parent?->number, (int) $pon->number])
            ->values();

        return response()->json(['options' => $pons->map(fn (NetworkNode $pon): array => [
            'id' => $pon->id,
            'label' => "{$node->code} / Slot {$pon->parent?->number} / PON {$pon->number}",
        ])->values()]);
    }

    /**
     * Pencarian PON untuk field "PON induk" di modal Tambah ODP (umpan balik
     * user 2026-10-26: satu field bercari, bukan OLT → PON dua langkah).
     * Dicari di SERVER dan dibatasi 20 baris karena satu deploy bisa punya
     * ribuan PON — memuat semuanya ke halaman persis masalah O(N²) final
     * review C2. Slot & perangkat diambil lewat JOIN (bukan eager-load per
     * PON), jadi jumlah query konstan berapa pun PON-nya.
     *
     * Scope Region = `inPops()` yang SAMA dengan `authorizeNodeScope()`/listing:
     * PON region lain tidak muncul walau kodenya diketik persis, dan scope
     * kosong = deny-by-default (`inPops([])` → 1 = 0), bukan "semua".
     */
    public function ponSearch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            // Batas dari node/Region yang sedang dipilih di Master Node. Hanya
            // mempersempit: scope Region user di bawah tetap berlaku.
            'within' => ['nullable', 'integer'],
            'pop' => ['nullable', 'integer'],
        ]);
        $term = trim((string) ($validated['q'] ?? ''));
        $within = isset($validated['within']) ? (int) $validated['within'] : null;
        $popIds = isset($validated['pop'])
            ? Pop::query()->whereKey($validated['pop'])->orWhere('parent_id', $validated['pop'])
                ->orWhereIn('parent_id', Pop::query()->where('parent_id', $validated['pop'])->select('id'))
                ->pluck('id')->all()
            : null;
        $user = $request->user();
        $ponTypeId = NetworkNodeType::query()->where('code', InfrastructurePortKind::PON->typeCode())->value('id');

        if ($ponTypeId === null) {
            return response()->json(['options' => []]);
        }

        $pons = NetworkNode::query()
            ->join('network_nodes as pon_slot', 'pon_slot.id', '=', 'network_nodes.parent_id')
            ->join('network_nodes as pon_device', 'pon_device.id', '=', 'pon_slot.parent_id')
            ->where('network_nodes.node_type_id', $ponTypeId)
            ->when(! $this->access->hasAllPopAccess($user), fn ($query) => $query->inPops($this->access->getAllowedPopIds($user)))
            ->when($popIds !== null, fn ($query) => $query->inPops($popIds))
            ->when($within !== null, fn ($query) => $query->where(fn ($match) => $match
                ->where('pon_device.id', $within)
                ->orWhere('pon_device.parent_id', $within)
                ->orWhere('pon_slot.id', $within)
                ->orWhere('network_nodes.id', $within)))
            ->when($term !== '', function ($query) use ($term): void {
                // `!` sebagai karakter escape LIKE, eksplisit lewat ESCAPE:
                // SQLite tidak punya escape default (beda dengan MySQL), jadi
                // tanpa ini "%"/"_" ketikan user jadi wildcard di satu DB saja.
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
                $query->where(fn ($match) => $match
                    ->whereRaw("network_nodes.code LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("pon_device.code LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("pon_device.name LIKE ? ESCAPE '!'", [$pattern]));
            })
            ->orderBy('pon_device.code')
            ->orderBy('pon_slot.number')
            ->orderBy('network_nodes.number')
            ->limit(20)
            ->get(['network_nodes.id', 'network_nodes.number', 'pon_slot.number as slot_number', 'pon_device.code as device_code']);

        return response()->json(['options' => $pons->map(fn (NetworkNode $pon): array => [
            'id' => $pon->id,
            'label' => "{$pon->device_code} / Slot {$pon->slot_number} / PON {$pon->number}",
        ])->values()]);
    }

    /**
     * "Cari Titik" (F3 analisa skala 10k): pencarian node lintas tipe dan
     * kedalaman, dibatasi 20 baris. Logic di `NetworkNodeSearchService`.
     * `within` di luar scope user → 403 lewat `authorizeNodeScope()`, sama
     * dengan endpoint node lain, supaya keberadaan node region lain tidak
     * bisa ditebak dari hasil kosong vs error.
     */
    public function search(Request $request, NetworkNodeSearchService $nodeSearch): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'types' => ['nullable', 'array', 'max:10'],
            'types.*' => ['string', 'max:50'],
            'within' => ['nullable', 'integer'],
        ]);

        $within = null;
        if (isset($validated['within'])) {
            $within = NetworkNode::query()->findOrFail($validated['within']);
            $this->authorizeNodeScope($within);
        }

        // `open_url` dirender server (konvensi: klien tidak merakit path) —
        // kotak Cari Titik di Master Node membuka node lewat deep link `?node=`.
        return response()->json(['options' => array_map(
            fn (array $option): array => $option + ['open_url' => route('network.nodes.index', ['node' => $option['id']])],
            $nodeSearch->search(
                $request->user(),
                (string) ($validated['q'] ?? ''),
                array_values($validated['types'] ?? []),
                $within,
            ),
        )]);
    }

    /**
     * Panel "Manajemen Node — <tipe>" per level untuk inspector Master Node
     * (spesifikasi user 2026-10-26, putaran UI 2): tiap level HANYA
     * menampilkan anak langsungnya beserta kapasitasnya —
     *   OLT/Switch → daftar Slot (PON/Port terdata vs kapasitas slot),
     *   Slot       → daftar PON/Port Switch slot itu (pelanggan vs kapasitas PON),
     *   PON        → daftar ODP PON itu (port terpakai vs jumlah port ODP).
     * Dulu panel OLT menumpuk kartu PON di dalam tiap Slot — terlalu banyak
     * untuk dibaca, dan Slot/PON sendiri tidak punya inspector sama sekali.
     *
     * Dimuat LAZY untuk node yang dipilih saja: merender panel untuk setiap
     * node di index membuat halaman O(N²) (final review C2). Jumlah query
     * tiap panel konstan terhadap jumlah anak (kapasitas lewat agregat
     * massal `PonCapacityService::summaries()`/`customersPerOdp()` dan
     * `InfrastructureConnectionService::occupanciesOf()`), dijaga tes.
     *
     * Mengembalikan potongan HTML server-rendered tanpa atribut Alpine; form
     * di dalamnya form biasa ber-@csrf dengan target `route()` dan membawa
     * `master_node` supaya PRG kembali ke Master Node dengan node yang sama
     * terpilih. Scope dicek dulu (403) baru tipe (404), sama urutannya
     * dengan `ponOptions()` — node region lain tidak bisa ditebak tipenya.
     */
    public function panel(NetworkNode $node, PonCapacityService $ponCapacity, InfrastructureConnectionService $connections): View
    {
        $this->authorizeNodeScope($node);
        $node->loadMissing('nodeType');

        if (InfrastructureSlotKind::forDeviceTypeCode($node->nodeType?->code) !== null) {
            return view('network.nodes._panel-device-slots', [
                'device' => $node,
                'slots' => $node->slots()->with(['nodeType', 'children' => fn ($q) => $q->orderBy('number'), 'children.nodeType'])->withCount('children')->get(),
                'inMasterNode' => true,
            ]);
        }

        if ($node->isSlot()) {
            $ports = $node->positionPorts()->with('nodeType')->withCount('children')->get();
            $isOlt = $node->slotKind() === InfrastructureSlotKind::OLT;

            return view('network.nodes._panel-slot-ports', [
                'slot' => $node,
                'ports' => $ports,
                'isOlt' => $isOlt,
                'ponSummaries' => $isOlt ? $ponCapacity->summaries($ports) : [],
                'occupancies' => $isOlt ? [] : $connections->occupanciesOf($ports),
                'path' => $this->positionPath($node),
                'inMasterNode' => true,
            ]);
        }

        abort_unless($node->isPon(), 404);
        // Semua ODP milik PON ini, termasuk ODP bertingkat (ADHOC-325) — tanpa
        // ini ODP B yang dipindah ke bawah ODP A "hilang" dari panel PON dan
        // jumlah pelanggan per ODP tidak lagi sama dengan `used` PON.
        $odps = NetworkNode::query()->odpsOfPon($node)->with('nodeType', 'parent')
            ->withCount(['ports', 'ports as used_ports_count' => fn ($query) => $query->where('is_used', true)])
            ->orderBy('path_label')->orderBy('code')
            ->get();

        return view('network.nodes._panel-pon-odps', [
            'pon' => $node,
            'summary' => $ponCapacity->summaries([$node])[$node->id],
            'odps' => $odps,
            'customersPerOdp' => $ponCapacity->customersPerOdp($odps),
            'odpTypeId' => NetworkNodeType::query()->where('code', 'odp')->where('is_active', true)->value('id'),
            'path' => $this->positionPath($node),
            'inMasterNode' => true,
        ]);
    }

    /**
     * Jalur tampilan posisi, mis. `OLT-PNG-01 / Slot 2 / PON 3` — breadcrumb
     * inspector Slot/PON di Master Node. Naik paling banyak dua induk (PON →
     * Slot → perangkat), jadi query-nya terbatas dan tidak tergantung
     * jumlah anak.
     */
    private function positionPath(NetworkNode $node): string
    {
        $parts = [];
        $current = $node;
        $guard = 0;
        while ($current !== null && $guard++ < 4) {
            $current->loadMissing('nodeType');
            $parts[] = $current->isPosition() ? $current->displayName() : (string) $current->code;
            if (! $current->isPosition()) {
                break;
            }
            $current = $current->parent()->with('nodeType')->first();
        }

        return implode(' / ', array_reverse($parts));
    }

    public function markSeen(NetworkNode $node, NetworkNodeAttentionService $attention): JsonResponse
    {
        $this->authorizeNodeScope($node);
        $attention->markSeen(auth()->user(), $node);

        return response()->json(['ok' => true]);
    }

    public function update(Request $request, NetworkNode $node, NetworkNodeService $service, MasterRecordRemovalService $removal, InfrastructurePositionService $positions): RedirectResponse
    {
        $this->authorizeNodeScope($node);
        $node->loadMissing('nodeType');

        // Tipe Slot/PON/Port mengikuti induknya (kiriman diabaikan). Kode Titik
        // boleh manual; dikosongkan = kembali otomatis `{induk}-S{n}`/`-P{n}`.
        // Batas 120 (bukan 50) karena kode turunan posisi bisa sepanjang itu.
        if ($node->isPosition()) {
            $request->request->remove('node_type_id');
        }
        if ($request->exists('code')) {
            $code = mb_strtoupper(trim((string) $request->input('code')));
            if ($code === '' && $node->isPosition()) {
                $code = InfrastructurePositionService::derivedCode($node->parent, $node->isSlot() ? 'S' : 'P', (int) $node->number);
            }
            $request->merge(['code' => $code]);
        }
        $codeMax = $node->isPosition() ? 120 : 50;
        if ($node->nodeType?->code === 'odp') {
            $request->merge(['name' => $request->input('code', $node->code)]);
        }

        $validated = $request->validate([
            'code' => ['sometimes', 'required', 'string', "max:{$codeMax}", Rule::unique('network_nodes', 'code')->ignore($node)],
            'node_type_id' => ['sometimes', 'required', 'integer', Rule::exists('network_node_types', 'id')],
            'name' => ['required', 'string', 'max:150'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'capacity_note' => ['sometimes', 'nullable', 'string', 'max:100'],
            'capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            ...$this->locationRules(),
        ]);

        // Kapasitas slot OLT/Switch diisi dari Edit Detail, tapi penulisnya tetap
        // `updateDeviceCapacity()` (penjaga slot tertinggi + audit) — jangan ikut
        // `$node->update()`. Kosong = tidak diubah; tipe lain diabaikan.
        $deviceCapacity = $validated['capacity'] ?? null;
        unset($validated['capacity']);

        // Hanya Rak yang punya keterangan kapasitas (disimpan di `notes`).
        if (array_key_exists('capacity_note', $validated)) {
            if ($node->nodeType?->code === 'rak') {
                $validated['notes'] = $validated['capacity_note'];
            }
            unset($validated['capacity_note']);
        }

        $typeChanged = isset($validated['node_type_id']) && (int) $validated['node_type_id'] !== $node->node_type_id;
        $codeChanged = isset($validated['code']) && $validated['code'] !== $node->code;
        if ($typeChanged && $removal->hasDependents($node)) {
            throw ValidationException::withMessages([
                'node_type_id' => 'Tipe node yang sudah memiliki relasi tidak dapat diubah.',
            ]);
        }
        if ($codeChanged && CustomerTechnicalDetail::query()->where('odp_number', $node->code)->exists()) {
            throw ValidationException::withMessages([
                'code' => 'Kode node masih dipakai sebagai rujukan ODP pelanggan dan tidak dapat diubah.',
            ]);
        }

        if ($typeChanged) {
            $nodeType = NetworkNodeType::findOrFail($validated['node_type_id']);
            if (in_array($nodeType->code, InfrastructureCutover::LEGACY_NODE_TYPES, true)) {
                InfrastructureCutover::assertLegacyWriteAllowed('node_type_id', "Node {$nodeType->name}");
            }
            if (! $nodeType->is_active) {
                throw ValidationException::withMessages(['node_type_id' => 'Tipe node tidak aktif.']);
            }
            $this->assertNotServerType($nodeType);

            try {
                $service->assertTypePlacement($nodeType, $node->parent, $node->anchorPop);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['node_type_id' => $exception->getMessage()]);
            }
        }

        $oldValues = $node->only(array_keys($validated));
        try {
            DB::transaction(function () use ($node, $validated, $codeChanged, $positions, $oldValues, $deviceCapacity, $request): void {
                $node->update($validated);
                // Dalam transaksi yang sama: kapasitas ditolak = perubahan lain batal juga.
                if ($deviceCapacity !== null && InfrastructureSlotKind::forDeviceTypeCode($node->nodeType()->value('code')) !== null) {
                    $positions->updateDeviceCapacity($node, (int) $deviceCapacity, $request->user());
                }
                // Ganti kode perangkat → kode turunan Slot/PON/Port di bawahnya
                // ikut diganti DALAM transaksi yang sama, supaya `{kode}-S3-P5`
                // tidak menunjuk kode perangkat lama (identitas posisi = jalur).
                if ($codeChanged) {
                    $positions->rederiveCodes($node, (string) $oldValues['code']);
                }
                if ($node->wasChanged()) {
                    AuditLog::log($node, 'update', $oldValues, $node->only(array_keys($validated)));
                }
            });
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['code' => $exception->getMessage()]);
        }

        return $this->redirectToNodeContext($request, redirect()->route('network.nodes.show', $node)->with('success', 'Detail node berhasil diperbarui.'), $node->id);
    }

    /**
     * Puncak hirarki datang dari Master Region (Pusat → Region → POP), bukan
     * node "Server Utama" tambahan. Baris server lama tetap bisa diedit.
     */
    private function assertNotServerType(NetworkNodeType $nodeType): void
    {
        if ($nodeType->code === 'server') {
            throw ValidationException::withMessages(['node_type_id' => 'Server Utama tidak ditambahkan sebagai node. Pusat, Region, dan POP diatur di Master Region.']);
        }
    }

    public function destroy(NetworkNode $node, MasterRecordRemovalService $removal): RedirectResponse
    {
        $this->authorizeNodeScope($node);

        // Slot/PON/Port Switch yang masih punya isi (PON di Slot, ODP di PON)
        // TIDAK dinonaktifkan diam-diam: "nonaktif" tidak punya arti untuk
        // posisi, barisnya tetap tampil dan user mengira Hapus tidak
        // berfungsi. Minta isinya dibereskan dulu; posisi kosong yang hanya
        // punya jejak riwayat tetap jatuh ke jalur hapus-atau-nonaktifkan.
        $node->loadMissing('nodeType');
        if ($node->isPosition() && $node->children()->exists()) {
            $kind = $node->isSlot() ? 'PON/Port' : 'ODP';

            // Flash `error` (bukan ValidationException): toast global hanya
            // menampilkan session('error'), dan halaman tujuan tidak punya
            // slot untuk $errors.
            return redirect()->route('network.nodes.index', ['node' => $node->id])->with(
                'error',
                "{$node->displayName()} masih memiliki {$kind} di dalamnya. Hapus atau pindahkan dulu isinya sebelum menghapus."
            );
        }
        $parentId = $node->isPosition() ? $node->parent_id : null;

        $deleted = DB::transaction(function () use ($node, $removal): bool {
            $lockedNode = NetworkNode::query()->whereKey($node->id)->lockForUpdate()->firstOrFail();
            $oldValues = $lockedNode->only(['code', 'name', 'node_type_id', 'status']);
            // `network_node_action_views` = penanda "sudah dilihat" per user, dibuat
            // otomatis tiap node dibuka di halaman Detail (`markSeen`). Dihitung
            // sebagai relasi, SEMUA node yang pernah dibuka jadi tak bisa dihapus
            // ("dinonaktifkan" saja). Bukan riwayat; hilang lewat cascade FK-nya.
            $deleted = $removal->remove($lockedNode, ['status' => 'inactive'], ['network_node_action_views']);
            AuditLog::log($lockedNode, $deleted ? 'delete' : 'deactivate', $oldValues, $deleted ? null : $lockedNode->only(['code', 'name', 'node_type_id', 'status']));

            return $deleted;
        });

        // Posisi yang dihapus: kembali ke induknya di Master Node supaya kerja
        // beruntun (hapus beberapa Slot/PON) tidak memutus pilihan pohon.
        return redirect()->route('network.nodes.index', $parentId ? ['node' => $parentId] : [])->with(
            'success',
            $deleted ? 'Node kosong berhasil dihapus.' : 'Node memiliki relasi dan telah dinonaktifkan.'
        );
    }

    private function locationRules(): array
    {
        return [
            'address' => ['nullable', 'string', 'max:2000'],
            'village' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }

    public function move(Request $request, NetworkNode $node, NetworkNodeService $service): RedirectResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', Rule::exists('network_nodes', 'id')],
            'anchor_pop_id' => ['nullable', 'integer', Rule::exists('pops', 'id')],
        ]);
        $parent = isset($validated['parent_id']) ? NetworkNode::findOrFail($validated['parent_id']) : null;
        $anchor = isset($validated['anchor_pop_id']) ? Pop::findOrFail($validated['anchor_pop_id']) : null;

        try {
            $service->move($node, $parent, $anchor, $request->user());
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['parent_id' => $exception->getMessage()]);
        }

        // Dari inspector Master Node (`master_node` = node yang dipindah) kembali
        // ke node itu terpilih — ODP anak PON tidak ada di daftar default index,
        // jadi tanpa ini user mendarat di node pertama dan kehilangan hasilnya.
        return $this->redirectToNodeContext($request, redirect()->route('network.nodes.index')->with('success', 'Node berhasil dipindah.'));
    }

    public function addPorts(Request $request, NetworkNode $node): RedirectResponse
    {
        $this->authorizeNodeScope($node);

        $validated = $request->validate([
            'additional_capacity' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        DB::transaction(function () use ($node, $validated): void {
            $lockedNode = NetworkNode::query()->whereKey($node->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedNode->nodeType?->has_ports, 422, 'Tipe node ini tidak memiliki port.');
            abort_if(InfrastructureSlotKind::forDeviceTypeCode($lockedNode->nodeType?->code) !== null,
                422, 'Port OLT/Switch harus dibuat pada Slot perangkat, bukan sebagai port node lama.');

            $lastNumber = (int) $lockedNode->ports()->max('number');
            // max_ports null = tipe tanpa batas — cek dilewati, bukan dianggap 0.
            $maxPorts = $lockedNode->nodeType?->max_ports;
            abort_if(
                $maxPorts !== null && $lastNumber + $validated['additional_capacity'] > $maxPorts,
                422,
                "Kapasitas maksimal {$maxPorts} port."
            );

            for ($number = $lastNumber + 1; $number <= $lastNumber + $validated['additional_capacity']; $number++) {
                $lockedNode->ports()->create(['number' => $number, 'is_used' => false]);
            }
        });

        return $this->redirectToNodeContext($request, redirect()->route('network.nodes.index')->with('success', 'Kapasitas node berhasil ditambah.'));
    }

    public function updatePort(Request $request, NetworkNodePort $port, NetworkPortAssignmentService $assignments): RedirectResponse
    {
        $port->load('node');
        $this->authorizeNodeScope($port->node);

        $validated = $request->validate([
            'is_used' => ['required', 'boolean'],
            'physical_removal_confirmed' => ['accepted_if:is_used,0'],
            'release_note' => [Rule::requiredIf(! $request->boolean('is_used')), 'nullable', 'string', 'max:500'],
        ]);
        if ((bool) $validated['is_used']) {
            $assignments->assignManual($port, 'Terpakai (belum diverifikasi)', $request->user());

            return $this->redirectToNodeContext($request, redirect()->route('network.nodes.index')->with('success', 'Port ditandai terpakai dan perlu diverifikasi.'));
        }

        $assignments->release($port, $request->user(), $validated['release_note']);

        return redirect()->back(fallback: route('network.nodes.show', $port->node))->with('success', 'Port berhasil dilepas dengan catatan fisik.');
    }

    public function assignNodePort(Request $request, NetworkNodePort $port, NetworkPortAssignmentService $assignments): RedirectResponse
    {
        $port->load('node');
        $this->authorizeNodeScope($port->node);
        $validated = $request->validate([
            'target_node_id' => ['required', 'integer', Rule::exists('network_nodes', 'id')],
        ]);
        $target = NetworkNode::findOrFail($validated['target_node_id']);
        $this->authorizeNodeScope($target);

        try {
            $assignments->assignNode($port, $target, $request->user());
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['target_node_id' => $exception->getMessage()]);
        }

        return redirect()->back(fallback: route('network.nodes.show', $port->node))->with('success', 'Anak node terhubung ke port.');
    }

    public function assignCustomerPort(Request $request, NetworkNodePort $port, NetworkPortAssignmentService $assignments): RedirectResponse
    {
        $port->load('node');
        $this->authorizeNodeScope($port->node);
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
        ]);
        $customer = Customer::findOrFail($validated['customer_id']);

        try {
            $assignments->assignCustomer($port, $customer, $request->user());
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['customer_id' => $exception->getMessage()]);
        }

        return redirect()->back(fallback: route('network.nodes.show', $port->node))->with('success', "Pelanggan {$customer->full_name} berhasil disambungkan ke port #{$port->number}.");
    }

    /**
     * 403 kalau node di luar scope Region user. Sengaja memakai `scopeInPops()`
     * yang SAMA dengan listing `index()`, bukan membandingkan
     * `resolvePop()` (yang selalu naik ke Region): user ber-scope
     * SELECTED_POP satu POP saja bakal melihat node yang ditambatkan di
     * POP itu di listing, tapi 403 saat mengubah port-nya kalau yang
     * dibandingkan id Region induknya. Satu definisi "node dalam scope" untuk
     * lihat dan ubah. Node tanpa anchor terselesaikan otomatis tidak lolos
     * (deny-by-default).
     */
    private function authorizeNodeScope(NetworkNode $node): void
    {
        $user = auth()->user();

        if ($this->access->hasAllPopAccess($user)) {
            return;
        }

        abort_unless(
            NetworkNode::query()->inPops($this->access->getAllowedPopIds($user))->whereKey($node->id)->exists(),
            403
        );
    }
}
