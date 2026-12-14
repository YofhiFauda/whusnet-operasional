<?php

namespace App\Services;

use App\Enums\InfrastructureSlotKind;
use App\Enums\InventoryTransactionType;
use App\Enums\SerialStatus;
use App\Enums\TaskType;
use App\Models\FopTask;
use App\Models\InventorySerial;
use App\Models\InventoryTransaction;
use App\Models\NetworkNode;
use App\Models\NetworkNodePort;
use App\Models\Pop;
use App\Models\User;
use App\Support\InfrastructureLocation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sumber opsi dropdown lokasi bertingkat (§10.2) — server yang menurunkan
 * anak induk terpilih, dibatasi irisan scope yang SAMA dengan validasi
 * simpan (`InfrastructureReportLocationParser`). Browser tidak pernah
 * menerima seluruh topologi Region untuk disaring sendiri.
 */
class InfrastructureLocationOptionsService
{
    /** @var array<string, int> */
    public const LEVEL_DEPTH = ['pop' => 0, 'mini_pop' => 1, 'device' => 2, 'slot' => 3, 'port' => 4, 'odp' => 5];

    public function __construct(
        private readonly InfrastructureLocationResolver $resolver,
        private readonly FopTaskInfrastructureScopeService $scopes,
        private readonly EffectiveAccessService $access,
        private readonly InventoryService $inventory,
    ) {}

    /**
     * @return array{options: list<array{id: int, label: string, type: ?string, breadcrumb: string}>, allow_none: bool, disabled: bool}
     */
    public function forTask(FopTask $fopTask, User $actor, string $level, ?int $parentId): array
    {
        $root = $this->scopes->rootFor($fopTask);
        $rootDepth = $this->depthOf($root);
        $cabangId = Pop::resolveCabangId($fopTask->pop_id);
        $depth = $this->depth($level);

        if ($depth === 0) {
            return $this->result([$this->resolver->forPop(Pop::findOrFail($cabangId))], false);
        }

        $parent = $this->parentLocation($level, $parentId);
        $inScope = static fn (InfrastructureLocation $location): bool => $root->contains($location) || $location->contains($root);
        if ($parent->cabangId !== $cabangId || ! $inScope($parent)) {
            throw ValidationException::withMessages(['parent' => 'Induk berada di luar scope task.']);
        }

        [$children, $disabled] = $this->children($level, $parent);
        $children = $children->filter(fn (InfrastructureLocation $location): bool => $inScope($location) && $this->reachable($location, $actor));

        return $this->result($children->values()->all(), $depth > $rootDepth, $disabled);
    }

    /**
     * Opsi form pembuatan/edit Task FOP: belum ada akar — dibatasi Region
     * task dan Region scope aktor; semua tingkat di bawah Region opsional.
     *
     * @return array{options: list<array{id: int, label: string, type: ?string, breadcrumb: string}>, allow_none: bool, disabled: bool}
     */
    public function forScopeForm(Pop $taskPop, User $actor, string $level, ?int $parentId): array
    {
        $cabangId = Pop::resolveCabangId($taskPop->id);
        $parent = $this->parentLocation($level, $parentId);
        if ($parent->cabangId !== $cabangId || ! $this->reachable($parent, $actor, allowAncestor: true)) {
            throw ValidationException::withMessages(['parent' => 'Induk berada di luar Region task atau Region scope Anda.']);
        }

        [$children, $disabled] = $this->children($level, $parent);

        return $this->result(
            $children->filter(fn (InfrastructureLocation $location): bool => $this->reachable($location, $actor))->values()->all(),
            true,
            $disabled,
        );
    }

    /**
     * Aset berserial yang TERPASANG LANGSUNG di lokasi (kandidat cabut/ganti)
     * dipisah dari ringkasan aset turunannya (§10.4).
     *
     * @return array{breadcrumb: string, direct: list<array{id: int, serial_number: string, item: ?string}>, descendant_count: int}
     */
    public function assetsAt(FopTask $fopTask, User $actor, string $kind, int $id): array
    {
        $location = $this->resolver->resolve($kind, $id);
        $this->scopes->assertLocationInTaskScope($fopTask, $location, $actor, 'location');

        $column = array_key_first(array_filter($this->inventory->serialLocationColumns($location), static fn ($value) => $value !== null));
        $direct = $column === null ? collect() : InventorySerial::query()->with('item')
            ->where('status', SerialStatus::DEPLOYED->value)->where($column, $id)->orderBy('serial_number')->get();

        $subtree = $this->subtreeIds($location);
        $descendantCount = InventorySerial::query()->where('status', SerialStatus::DEPLOYED->value)
            ->whereNotIn('id', $direct->pluck('id'))
            ->where(function ($query) use ($subtree): void {
                $query->whereIn('current_infrastructure_pop_id', $subtree[InfrastructureLocation::POP] ?? [])
                    ->orWhereIn('current_mini_pop_id', $subtree[InfrastructureLocation::MINI_POP] ?? [])
                    ->orWhereIn('current_network_node_id', $subtree[InfrastructureLocation::NODE] ?? [])
                    ->orWhereIn('current_infrastructure_slot_id', $subtree[InfrastructureLocation::SLOT] ?? [])
                    ->orWhereIn('current_infrastructure_port_id', $subtree[InfrastructureLocation::PORT] ?? []);
            })->count();

        return [
            'breadcrumb' => $location->breadcrumb(),
            'direct' => $direct->map(fn (InventorySerial $serial): array => [
                'id' => $serial->id, 'serial_number' => $serial->serial_number, 'item' => $serial->item?->name,
            ])->values()->all(),
            'descendant_count' => $descendantCount,
            ...$this->portsAndChildrenAt($location),
        ];
    }

    /**
     * Port node (`network_node_ports`) + node anak langsung beserta port-nya
     * — bahan "Port pada lokasi ini" dan "Node tujuan" sambung port (L3).
     * Dulu SELURUH node & port Region ditanam sebagai JSON di halaman
     * laporan; kini hanya lokasi terpilih, dua query berapa pun besar Region.
     *
     * @return array{ports: list<array{id: int, label: string, used: bool}>, children: list<array{id: int, label: string, type: ?string, ports: list<array{id: int, label: string, used: bool}>}>}
     */
    private function portsAndChildrenAt(InfrastructureLocation $location): array
    {
        if ($location->kind !== InfrastructureLocation::NODE) {
            return ['ports' => [], 'children' => []];
        }

        $children = NetworkNode::query()->with('nodeType')->where('parent_id', $location->id)->orderBy('code')->get();
        $cascade = $this->cascadeTargetsFor($location->id, $children->pluck('id')->all());
        $ports = NetworkNodePort::query()
            ->whereIn('network_node_id', $children->pluck('id')->merge($cascade->pluck('id'))->push($location->id))
            ->orderBy('number')->get()->groupBy('network_node_id');
        $portRows = static fn ($rows): array => collect($rows)->map(fn (NetworkNodePort $port): array => [
            'id' => $port->id, 'label' => (string) $port->number, 'used' => (bool) $port->is_used,
        ])->values()->all();
        $row = static fn (NetworkNode $child, bool $moves): array => [
            'id' => $child->id,
            'label' => $child->code.' · '.$child->name,
            'type' => $child->nodeType?->code,
            // true = ODP lain satu PON; menyambung ke sini memindah induknya
            // ke ODP lokasi ini (ODP bertingkat, ADHOC-325).
            'moves' => $moves,
            'ports' => $portRows($ports->get($child->id, [])),
        ];

        return [
            'ports' => $portRows($ports->get($location->id, [])),
            'children' => $children->map(fn (NetworkNode $child): array => $row($child, false))
                ->concat($cascade->map(fn (NetworkNode $odp): array => $row($odp, true)))
                ->values()->all(),
        ];
    }

    /**
     * Calon tujuan ODP bertingkat untuk lokasi ODP: ODP lain satu PON yang
     * boleh "diadopsi" (`TaskInfrastructureActionService::canAdoptOdp()` —
     * syarat yang sama dengan simpan). Terbatas satu subtree PON, jadi kecil
     * berapa pun besar jaringan.
     *
     * @param  list<int>  $childIds
     * @return Collection<int, NetworkNode>
     */
    private function cascadeTargetsFor(int $nodeId, array $childIds): Collection
    {
        $source = NetworkNode::query()->with('nodeType')->find($nodeId);
        $pon = $source?->nodeType?->code === 'odp' ? $source->uplinkPon() : null;
        if ($pon === null) {
            return collect();
        }

        return NetworkNode::query()->with('nodeType')->odpsOfPon($pon)
            ->whereKeyNot($source->id)->whereNotIn('id', $childIds)
            ->orderBy('path_label')->orderBy('code')->limit(100)->get()
            ->filter(fn (NetworkNode $odp): bool => TaskInfrastructureActionService::canAdoptOdp($source, $odp))
            ->values();
    }

    /**
     * Jalur tetap dari Region sampai akar scope task — tingkat ini terkunci di
     * form (akar tidak bisa «Dikosongkan»).
     *
     * @return array{depth: int, breadcrumb: string, path: array<string, array{id: int, label: string}>}
     */
    public function rootPathFor(FopTask $fopTask): array
    {
        $root = $this->scopes->rootFor($fopTask);
        $depth = $this->depthOf($root);

        return [
            'depth' => $depth,
            'breadcrumb' => $root->breadcrumb(),
            'path' => array_filter($this->levelPath($root), static fn (string $level): bool => self::LEVEL_DEPTH[$level] <= $depth, ARRAY_FILTER_USE_KEY),
            'levels' => array_flip(self::LEVEL_DEPTH),
        ];
    }

    /**
     * Tipe node yang punya tingkat di dropdown bertingkat (perangkat, Slot,
     * PON/Port, ODP). Tipe lain tidak bisa diterjemahkan ke `loc_*`, jadi
     * tidak ditawarkan "Cari lokasi" mode hierarki.
     */
    private const HIERARCHY_TYPE_CODES = ['olt_chassis', 'switch_mini_pop', 'olt_slot', 'switch_slot', 'olt_pon', 'switch_port', 'odp'];

    /**
     * "Cari lokasi" laporan (L2 analisa skala 10k): teknisi mengetik kode/
     * nama titik — ODP terdalam sekalipun — lalu form langsung mengisi semua
     * tingkat `loc_*` dari `path`. Pengganti klik 4–6 dropdown bertingkat.
     *
     * Dua lapis saring, sama dengan validasi simpan:
     *   1) SQL: hanya node di dalam akar scope task (prefix `path` kalau akar
     *      node, `root_pop_id` kalau akar Region) — tidak pernah memuat seluruh
     *      Region;
     *   2) PHP: `contains()` + `reachable()` per kandidat (maks 20).
     *
     * Juga dipakai mode "Titik jaringan lama" dan target koreksi material
     * (`hierarchy_only = false`) — pengganti JSON seluruh node Region yang
     * dulu ditanam di halaman.
     *
     * @return list<array{id: int, label: string, kind: string, type: ?string, type_id: ?int, parent_id: ?int, path: ?array<string, array{id: int, label: string, type: ?string}>}>
     */
    public function searchForTask(FopTask $fopTask, User $actor, string $term, bool $hierarchyOnly = true): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }

        $root = $this->scopes->rootFor($fopTask);
        $cabangId = Pop::resolveCabangId($fopTask->pop_id);
        if ($cabangId === null) {
            return [];
        }

        // Tiap kata wajib cocok di kode/nama/jalur — "OLT4 PON 1" dulu 0 hasil
        // karena dicari utuh, padahal `path_label` = "…OLT4 → Slot 1 → PON 1".
        $tokens = array_slice(preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY), 0, 5);
        $query = NetworkNode::query()->with('nodeType')
            ->when($hierarchyOnly, fn ($query) => $query->whereHas('nodeType', fn ($type) => $type->whereIn('code', self::HIERARCHY_TYPE_CODES)));
        foreach ($tokens as $token) {
            $tokenPattern = $this->likePattern($token);
            $query->where(fn ($match) => $match
                ->whereRaw("network_nodes.code LIKE ? ESCAPE '!'", [$tokenPattern])
                ->orWhereRaw("network_nodes.name LIKE ? ESCAPE '!'", [$tokenPattern])
                ->orWhereRaw("network_nodes.path_label LIKE ? ESCAPE '!'", [$tokenPattern]));
        }

        // Urutan = kecocokan dulu, baru kedalaman. Dulu langsung `depth`:
        // ketik "I1-1" → OLT "OLT I1-1" + seluruh Slot/PON-nya (cocok lewat
        // `path_label`) menghabiskan jatah 20, ODP I1-1 yang dicari tidak
        // pernah tampil (temuan user 2026-11-24). Peringkat di SQL sebelum
        // LIMIT, jadi tetap benar di 40k node.
        $pattern = $this->likePattern($term);
        $query->orderByRaw(
            "CASE WHEN network_nodes.code = ? OR network_nodes.name = ? THEN 0
                  WHEN network_nodes.code LIKE ? ESCAPE '!' OR network_nodes.name LIKE ? ESCAPE '!' THEN 1
                  ELSE 2 END",
            [$term, $term, $pattern, $pattern],
        )
            // Kode pendek = paling mirip ketikan ("ODP I1-1" di atas
            // "DMY-I1-OLT2-S4-P13-ODP8" yang kebetulan memuat "I1-1").
            ->orderByRaw('LENGTH(network_nodes.code)');

        if (in_array($root->kind, [InfrastructureLocation::NODE, InfrastructureLocation::SLOT, InfrastructureLocation::PORT], true)) {
            $query->inSubtree(NetworkNode::query()->findOrFail($root->id));
        } else {
            $popIds = $root->kind === InfrastructureLocation::MINI_POP
                ? [$root->id]
                : Pop::query()->where('parent_id', $cabangId)->pluck('id')->map(fn ($id): int => (int) $id)->push($cabangId)->all();
            $query->inPops($popIds);
        }

        // Scope Region aktor HARUS di SQL, sebelum LIMIT: dulu cuma dicek di
        // PHP (`reachable()`) sesudah 20 baris diambil — teknisi ber-scope
        // sempit bisa dapat hasil kosong walau titik miliknya cocok (review
        // ADHOC-318). `reachable()` di bawah tetap jadi penjaga kedua.
        if (! $this->access->hasAllPopAccess($actor)) {
            $query->inPops(array_map('intval', $this->access->getAllowedPopIds($actor)));
        }

        $results = [];
        foreach ($query->orderBy('depth')->orderBy('code')->limit(self::SEARCH_LIMIT)->get() as $node) {
            try {
                $location = $this->resolver->resolve($this->kindOf($node), $node->id);
            } catch (\InvalidArgumentException) {
                continue;
            }
            if ($location->cabangId !== $cabangId || ! $root->contains($location) || ! $this->reachable($location, $actor)) {
                continue;
            }

            $path = in_array($node->nodeType?->code, self::HIERARCHY_TYPE_CODES, true) ? $this->levelPath($location) : null;
            // Jalur bolong (mis. OLT lama langsung di Region tanpa POP)
            // ditolak parser simpan — jangan ditawarkan sebagai lokasi hierarki.
            if ($path !== null && array_keys($path) !== array_slice(array_keys(self::LEVEL_DEPTH), 0, count($path))) {
                $path = null;
            }

            $results[] = [
                'id' => $node->id,
                'label' => $location->breadcrumb(),
                'kind' => $location->kind,
                'type' => $node->nodeType?->code,
                'type_id' => $node->node_type_id,
                'parent_id' => $node->parent_id,
                'path' => $path,
            ];
        }

        return $results;
    }

    /** `%term%` aman untuk LIKE … ESCAPE '!' (wildcard ketikan user jadi literal). */
    private function likePattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    public const SEARCH_LIMIT = 20;

    /**
     * "Cari titik" form Area Kerja Teknisi (Task FOP, belum ada task): FOP
     * mengetik "ODP I1-1"/"OLT4"/"I1" lalu kelima dropdown terisi sekaligus
     * dari `path`. Dulu FOP harus hafal ODP itu di bawah OLT/Slot/PON mana
     * dan sering salah pilih (temuan user 2026-11-24). Memakai
     * `searchForTask()` dengan FopTask sementara ber-akar Region — saringan
     * scope Region aktor & `contains()` sama persis dengan laporan.
     *
     * @return list<array{id: int, label: string, type: ?string, path: array<string, array{id: int, label: string, type: ?string}>}>
     */
    public function searchForScopeForm(Pop $taskPop, User $actor, string $term): array
    {
        $term = trim($term);
        $cabangId = Pop::resolveCabangId($taskPop->id);
        if (mb_strlen($term) < 2 || $cabangId === null) {
            return [];
        }

        $pattern = $this->likePattern($term);
        $miniPops = Pop::query()->where('type', 'mini_pop')->where('parent_id', $cabangId)
            ->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])->orderBy('name')->limit(5)->get()
            ->map(fn (Pop $pop): InfrastructureLocation => $this->resolver->forPop($pop))
            ->filter(fn (InfrastructureLocation $location): bool => $this->reachable($location, $actor))
            ->map(fn (InfrastructureLocation $location): array => [
                'id' => $location->id, 'label' => $location->breadcrumb(), 'type' => 'mini_pop',
                'path' => ['mini_pop' => ['id' => $location->id, 'label' => $location->label(), 'type' => 'mini_pop']],
            ]);

        $anchor = new FopTask(['pop_id' => $cabangId, 'category' => TaskType::INFR->value]);
        $nodes = collect($this->searchForTask($anchor, $actor, $term))
            // Tingkat `pop` (Region) bukan dropdown di form FOP — Region dipilih di field Region.
            ->filter(fn (array $row): bool => $row['path'] !== null && isset($row['path']['mini_pop']))
            ->map(fn (array $row): array => [
                'id' => $row['id'], 'label' => $row['label'], 'type' => $row['type'],
                'path' => array_diff_key($row['path'], ['pop' => true]),
            ]);

        return $miniPops->concat($nodes)->take(self::SEARCH_LIMIT)->values()->all();
    }

    /**
     * Tingkat dropdown (`pop` … `odp`) untuk rantai leluhur sebuah lokasi.
     * Satu-satunya pemetaan lokasi → `loc_*`; dipakai akar scope task dan
     * hasil "Cari lokasi" supaya keduanya tidak bisa menyimpang.
     *
     * @return array<string, array{id: int, label: string, type: ?string}>
     */
    private function levelPath(InfrastructureLocation $location): array
    {
        $path = [];
        $afterPort = false;
        $cabangId = (int) $location->cabangId;

        foreach ($location->ancestors as $ancestor) {
            $level = match ($ancestor['kind']) {
                InfrastructureLocation::POP => $ancestor['id'] === $cabangId ? 'pop' : null,
                InfrastructureLocation::MINI_POP => 'mini_pop',
                InfrastructureLocation::SLOT => 'slot',
                InfrastructureLocation::PORT => 'port',
                default => $afterPort ? 'odp' : 'device',
            };
            if ($ancestor['kind'] === InfrastructureLocation::PORT) {
                $afterPort = true;
            }
            if ($level !== null) {
                $path[$level] = ['id' => $ancestor['id'], 'label' => $ancestor['label'], 'type' => $ancestor['type'] ?? null];
            }
        }

        return $path;
    }

    private function kindOf(NetworkNode $node): string
    {
        return match (true) {
            $node->isSlot() => InfrastructureLocation::SLOT,
            $node->isPort() => InfrastructureLocation::PORT,
            default => InfrastructureLocation::NODE,
        };
    }

    /**
     * Transaksi DEPLOY qty (bukan SN) di Region task — acuan "Koreksi / cabut
     * material". Dulu SELURUH riwayat DEPLOY Region tanpa batas tanggal
     * ditanam di halaman; kini dicari (nomor referensi / nama barang / kode
     * node), terbaru dulu, maksimal 20.
     *
     * @return list<array{id: int, label: string}>
     */
    public function materialSourcesForTask(FopTask $fopTask, User $actor, string $term): array
    {
        $cabangId = Pop::resolveCabangId($fopTask->pop_id);
        if ($cabangId === null) {
            return [];
        }

        $popIds = Pop::query()->where('parent_id', $cabangId)->pluck('id')->map(fn ($id): int => (int) $id)->push($cabangId)->all();
        if (! $this->access->hasAllPopAccess($actor)) {
            $popIds = array_values(array_intersect($popIds, array_map('intval', $this->access->getAllowedPopIds($actor))));
        }
        $term = trim($term);
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        return InventoryTransaction::query()
            ->where('type', InventoryTransactionType::DEPLOY->value)
            ->whereNull('serial_id')
            ->whereIn('to_network_node_id', NetworkNode::query()->select('id')->inPops($popIds))
            ->when($term !== '', fn ($query) => $query->where(fn ($match) => $match
                ->whereRaw("reference_number LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereHas('item', fn ($item) => $item->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]))
                ->orWhereHas('infrastructureCable', fn ($cable) => $cable->whereRaw("code LIKE ? ESCAPE '!'", [$pattern]))
                ->orWhereHas('toNetworkNode', fn ($node) => $node->whereRaw("code LIKE ? ESCAPE '!'", [$pattern])->orWhereRaw("path_label LIKE ? ESCAPE '!'", [$pattern]))))
            ->with(['item', 'toNetworkNode', 'infrastructureCable'])
            ->orderByDesc('id')
            ->limit(self::SEARCH_LIMIT)
            ->get()
            ->map(fn (InventoryTransaction $source): array => [
                'id' => $source->id,
                'label' => $source->reference_number.($source->infrastructureCable ? ' · Kabel '.$source->infrastructureCable->code : '').' · '.$source->item?->name.' · '.$source->qty.' '.$source->item?->unit.' · '.($source->toNetworkNode?->path_label ?? $source->toNetworkNode?->name),
            ])->values()->all();
    }

    /**
     * Resolve the canonical subtree once, then count deployed assets in SQL.
     * Hierarki murni dari `parent_id` (Slot, PON, dan Port Switch adalah node;
     * ODP anak PON), jadi `anchor_pop_id` basi pada node berinduk tidak dipakai.
     * Sambungan Switch bukan sisi hierarki. UNION menghapus duplikat dan
     * menghentikan siklus korup.
     *
     * @return array<string, list<int>>
     */
    private function subtreeIds(InfrastructureLocation $location): array
    {
        $rows = DB::select(<<<'SQL'
            WITH RECURSIVE node_kinds AS (
                SELECT node.id, node.parent_id, node.anchor_pop_id,
                    CASE WHEN ntype.code IN ('olt_slot', 'switch_slot') THEN 'slot'
                        WHEN ntype.code IN ('olt_pon', 'switch_port') THEN 'port'
                        ELSE 'node' END AS kind
                FROM network_nodes node LEFT JOIN network_node_types ntype ON ntype.id = node.node_type_id
            ), edges AS (
                SELECT CASE WHEN parent.type = 'mini_pop' THEN 'mini_pop' ELSE 'pop' END AS parent_kind,
                    parent.id AS parent_id,
                    CASE WHEN child.type = 'mini_pop' THEN 'mini_pop' ELSE 'pop' END AS kind, child.id AS id
                FROM pops child JOIN pops parent ON parent.id = child.parent_id
                UNION ALL
                SELECT CASE WHEN pop.type = 'mini_pop' THEN 'mini_pop' ELSE 'pop' END,
                    node.anchor_pop_id, node.kind, node.id
                FROM node_kinds node JOIN pops pop ON pop.id = node.anchor_pop_id
                WHERE node.parent_id IS NULL
                UNION ALL
                SELECT parent.kind, parent.id, node.kind, node.id
                FROM node_kinds node JOIN node_kinds parent ON parent.id = node.parent_id
            ), subtree (kind, id) AS (
                SELECT CAST(? AS CHAR(16)), ?
                UNION
                SELECT edge.kind, edge.id FROM edges edge
                    JOIN subtree parent ON edge.parent_kind = parent.kind AND edge.parent_id = parent.id
            )
            SELECT kind, id FROM subtree
            SQL, [$location->kind, $location->id]);

        $ids = [];
        foreach ($rows as $row) {
            $ids[$row->kind][] = (int) $row->id;
        }

        return $ids;
    }

    private function depth(string $level): int
    {
        if (! array_key_exists($level, self::LEVEL_DEPTH)) {
            throw ValidationException::withMessages(['level' => 'Tingkat lokasi tidak dikenal.']);
        }

        return self::LEVEL_DEPTH[$level];
    }

    private function depthOf(InfrastructureLocation $root): int
    {
        return match ($root->kind) {
            InfrastructureLocation::POP => 0,
            InfrastructureLocation::MINI_POP => 1,
            InfrastructureLocation::SLOT => 3,
            InfrastructureLocation::PORT => 4,
            default => in_array(InfrastructureLocation::PORT, array_column($root->ancestors, 'kind'), true) ? 5 : 2,
        };
    }

    private function parentLocation(string $level, ?int $parentId): InfrastructureLocation
    {
        $kind = match ($this->depth($level)) {
            1 => InfrastructureLocation::POP,
            2 => InfrastructureLocation::MINI_POP,
            3 => InfrastructureLocation::NODE,
            4 => InfrastructureLocation::SLOT,
            5 => InfrastructureLocation::PORT,
            default => null,
        };
        if ($kind === null || $parentId === null) {
            throw ValidationException::withMessages(['parent' => 'Induk wajib dipilih.']);
        }

        $parent = $this->resolver->resolve($kind, $parentId);
        $valid = match ($kind) {
            InfrastructureLocation::POP => $parent->kind === InfrastructureLocation::POP,
            InfrastructureLocation::MINI_POP => $parent->kind === InfrastructureLocation::MINI_POP,
            InfrastructureLocation::NODE => InfrastructureSlotKind::forDeviceTypeCode($parent->nodeTypeCode()) !== null,
            default => true,
        };
        if (! $valid) {
            throw ValidationException::withMessages(['parent' => 'Jenis induk tidak cocok dengan tingkat lokasi.']);
        }

        return $parent;
    }

    /**
     * @return array{0: Collection<int, InfrastructureLocation>, 1: bool}
     */
    private function children(string $level, InfrastructureLocation $parent): array
    {
        return match ($level) {
            'mini_pop' => [Pop::query()->where('parent_id', $parent->id)->where('type', 'mini_pop')->orderBy('name')->get()
                ->map(fn (Pop $pop) => $this->resolver->forPop($pop)), false],
            'device' => [NetworkNode::query()->with('nodeType')->placedAtPops([$parent->id])
                ->whereHas('nodeType', fn ($query) => $query->whereIn('code', ['olt_chassis', 'switch_mini_pop']))
                ->orderBy('code')->get()->map(fn (NetworkNode $node) => $this->resolver->forNode($node)), false],
            'slot' => [NetworkNode::query()->with('nodeType')->whereKey($parent->id)->firstOrFail()->slots()->with('nodeType')->get()
                ->map(fn (NetworkNode $slot) => $this->resolver->forSlot($slot)), false],
            'port' => [NetworkNode::query()->whereKey($parent->id)->firstOrFail()->positionPorts()->with('nodeType')->get()
                ->map(fn (NetworkNode $port) => $this->resolver->forPort($port)), false],
            'odp' => $this->odpChildren($parent),
            default => throw ValidationException::withMessages(['level' => 'Tingkat lokasi tidak dikenal.']),
        };
    }

    /**
     * @return array{0: Collection<int, InfrastructureLocation>, 1: bool}
     */
    private function odpChildren(InfrastructureLocation $port): array
    {
        $model = NetworkNode::query()->with('nodeType')->findOrFail($port->id);
        if (! $model->isPon()) {
            // Jalur Switch berhenti di Port (§10.2) — dropdown ODP disabled.
            return [collect(), true];
        }

        // Semua ODP milik PON ini, termasuk ODP bertingkat (ODP di bawah ODP,
        // ADHOC-325) — subtree lewat `path`, urut jalur supaya ODP B tampil
        // tepat di bawah ODP A pemasoknya.
        $odps = NetworkNode::query()->with('nodeType')->odpsOfPon($model)
            ->orderBy('path_label')->orderBy('code')->get();

        return [$odps->map(fn (NetworkNode $odp) => $this->resolver->forNode($odp)), false];
    }

    private function reachable(InfrastructureLocation $location, User $actor, bool $allowAncestor = false): bool
    {
        if ($this->access->hasAllPopAccess($actor)) {
            return true;
        }

        $allowed = $this->access->getAllowedPopIds($actor);
        $popId = $location->deepestPopId();
        if ($popId !== null && in_array($popId, $allowed, true)) {
            return true;
        }

        // Region tetap boleh jadi induk navigasi untuk aktor yang hanya
        // punya scope POP di bawahnya.
        return $allowAncestor && Pop::query()->whereIn('id', $allowed)->where('parent_id', $location->id)->exists();
    }

    /**
     * @param  list<InfrastructureLocation>  $locations
     * @return array{options: list<array{id: int, label: string, type: ?string, breadcrumb: string}>, allow_none: bool, disabled: bool}
     */
    private function result(array $locations, bool $allowNone, bool $disabled = false): array
    {
        return [
            'options' => array_map(fn (InfrastructureLocation $location): array => [
                'id' => $location->id,
                'label' => $location->label(),
                'type' => $location->ancestors[array_key_last($location->ancestors)]['type'],
                'breadcrumb' => $location->breadcrumb(),
            ], $locations),
            'allow_none' => $allowNone,
            'disabled' => $disabled,
        ];
    }
}
