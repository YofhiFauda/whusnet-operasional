<?php

namespace App\Models;

use App\Enums\InfrastructureCapacityUnit;
use App\Enums\InfrastructurePortKind;
use App\Enums\InfrastructureRecordStatus;
use App\Enums\InfrastructureSlotKind;
use App\Models\Concerns\RecordsAuditLogs;
use App\Services\NetworkNodePathService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Pohon simpul jaringan (ODC/ODP/splitter/dst) — model "folder di drive":
 * sebuah node BERADA di dalam node induk (`parent_id`) ATAU ditambatkan
 * langsung ke Region (`anchor_pop_id`), tidak pernah dua-duanya, tidak pernah
 * tidak ada satu pun. Aturan XOR itu ditegakkan `NetworkNodeService`
 * (Task 6) — model ini SENGAJA tidak menolak kombinasi ilegal, supaya
 * migration seeding/import bisa bertahap tanpa kena guard sebelum
 * service-nya ada.
 */
#[Fillable([
    'parent_id',
    'anchor_pop_id',
    'node_type_id',
    'code',
    'name',
    'capacity',
    'address',
    'village',
    'district',
    'city',
    'latitude',
    'longitude',
    'status',
    'notes',
    'number',
    'capacity_unit',
    'is_logical',
    'record_status',
    'red_zone_threshold',
])]
class NetworkNode extends Model
{
    use HasFactory, RecordsAuditLogs;

    protected string $auditModule = 'Node Jaringan';

    // SENGAJA cuma 'created', bukan 'updated': `NetworkNodeService::move()`
    // udah nulis AuditLog eksplisit sendiri saat `$node->update([...])` —
    // kalau 'updated' ikut di sini, satu pemindahan jadi dua baris audit.
    // Belum ada jalur edit field node lain (NetworkNodeController cuma
    // store/addPorts/updatePort). Kalau nanti ada form edit node, audit-nya
    // tulis eksplisit di jalur itu atau pindahkan move() ke trait ini —
    // jangan dua-duanya.
    protected array $auditEvents = ['created'];

    /**
     * Kolom turunan pohon (`path`/`depth`/`root_pop_id`/`path_label`) dirawat
     * DI SINI, bukan di service pemanggil, supaya semua jalur masuk ikut —
     * form Tambah Node, Generate Slot & PON, `NetworkNodeService::move()`,
     * factory test, import nanti. Jalur `DB::table()` mentah (mis.
     * `DummyScaleSeeder`) WAJIB memanggil `network:rebuild-paths` sesudahnya;
     * tanpa itu node-nya tersembunyi dari semua scope (fail-closed).
     */
    protected static function booted(): void
    {
        static::created(function (NetworkNode $node): void {
            app(NetworkNodePathService::class)->refresh($node);
        });

        static::updated(function (NetworkNode $node): void {
            if ($node->wasChanged(['parent_id', 'anchor_pop_id', 'name'])) {
                app(NetworkNodePathService::class)->refresh($node);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'anchor_pop_id' => 'integer',
            'depth' => 'integer',
            'root_pop_id' => 'integer',
            'node_type_id' => 'integer',
            'capacity' => 'integer',
            'number' => 'integer',
            'red_zone_threshold' => 'integer',
            'is_logical' => 'boolean',
            'record_status' => InfrastructureRecordStatus::class,
            'capacity_unit' => InfrastructureCapacityUnit::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    /**
     * Node induk langsung di pohon `network_nodes` (bukan Region).
     *
     * @return BelongsTo<NetworkNode, $this>
     */
    /**
     * @return array{address:?string,village:?string,district:?string,city:?string,latitude:mixed,longitude:mixed,source_node_id:?int,source_pop_id:?int,inherited_fields:list<string>}
     */
    public function effectiveLocation(): array
    {
        $ancestors = [];
        $current = $this;
        while ($current !== null) {
            $ancestors[] = $current;
            $current = $current->resolveParentNode();
        }

        $top = end($ancestors) ?: null;
        $pop = $top?->resolveAnchorPop();
        $fields = ['address', 'village', 'district', 'city', 'latitude', 'longitude'];
        $location = [];
        $sources = [];
        $inheritedFields = [];

        foreach ($fields as $field) {
            foreach ($ancestors as $ancestor) {
                if ($ancestor->{$field} !== null && $ancestor->{$field} !== '') {
                    $location[$field] = $ancestor->{$field};
                    $sources[$field] = $ancestor;
                    break;
                }
            }

            if (! array_key_exists($field, $location)) {
                $location[$field] = $pop?->{$field};
                $sources[$field] = null;
            }

            if ($location[$field] !== null && $sources[$field]?->id !== $this->id) {
                $inheritedFields[] = $field;
            }
        }

        $addressSource = $sources['address'];

        return [
            ...$location,
            'source_node_id' => $addressSource?->id,
            'source_pop_id' => $addressSource === null ? $pop?->id : null,
            'inherited_fields' => $inheritedFields,
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(NetworkNode::class, 'parent_id');
    }

    /**
     * Anak langsung — BUKAN rekursif. Dipakai UI pohon per level.
     *
     * @return HasMany<NetworkNode, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(NetworkNode::class, 'parent_id');
    }

    /**
     * Region tempat node ini ditambatkan langsung (kalau dia node puncak
     * subtree). Null kalau node ini berada di dalam node induk lain.
     *
     * @return BelongsTo<Pop, $this>
     */
    /**
     * Perangkat yang "berada di" Region: ditambatkan langsung, ATAU di dalam Rak
     * yang ditambatkan ke Region itu (POP → Rak → OLT/Switch). Semua query
     * "OLT/Switch milik Region ini" wajib lewat sini — `where('anchor_pop_id')`
     * polos membuat perangkat di dalam Rak hilang dari dropdown & laporan.
     *
     * @param  Builder<NetworkNode>  $query
     * @param  list<int>  $popIds
     */
    public function scopePlacedAtPops(Builder $query, array $popIds): Builder
    {
        return $query->where(fn (Builder $match) => $match
            ->whereIn($this->qualifyColumn('anchor_pop_id'), $popIds)
            ->orWhereHas('parent', fn (Builder $rak) => $rak
                ->whereIn('anchor_pop_id', $popIds)
                ->whereHas('nodeType', fn (Builder $type) => $type->where('code', 'rak'))));
    }

    /** Versi satu node dari `scopePlacedAtPops()`. */
    public function placementPopId(): ?int
    {
        if ($this->anchor_pop_id !== null) {
            return (int) $this->anchor_pop_id;
        }

        $parent = $this->parent()->with('nodeType')->first();

        return $parent?->nodeType?->code === 'rak' && $parent->anchor_pop_id !== null ? (int) $parent->anchor_pop_id : null;
    }

    public function anchorPop(): BelongsTo
    {
        return $this->belongsTo(Pop::class, 'anchor_pop_id');
    }

    /**
     * @return list<string>
     */
    private static function slotTypeCodes(): array
    {
        return array_map(fn (InfrastructureSlotKind $k) => $k->typeCode(), InfrastructureSlotKind::cases());
    }

    /**
     * @return list<string>
     */
    private static function portTypeCodes(): array
    {
        return array_map(fn (InfrastructurePortKind $k) => $k->typeCode(), InfrastructurePortKind::cases());
    }

    /**
     * Code tipe Slot/PON/Port Switch — satu daftar turunan enum, dipakai
     * query yang harus MENGECUALIKAN posisi (Master Node, proyeksi pohon
     * default). Jangan tulis ulang daftar string-nya di controller/service:
     * tipe posisi baru otomatis ikut terkecualikan lewat enum.
     *
     * @return list<string>
     */
    public static function positionTypeCodes(): array
    {
        return [...self::slotTypeCodes(), ...self::portTypeCodes()];
    }

    private function typeCode(): ?string
    {
        return $this->relationLoaded('nodeType')
            ? $this->nodeType?->code
            : ($this->node_type_id ? NetworkNodeType::whereKey($this->node_type_id)->value('code') : null);
    }

    public function slotKind(): ?InfrastructureSlotKind
    {
        return InfrastructureSlotKind::fromSlotTypeCode($this->typeCode());
    }

    public function portKind(): ?InfrastructurePortKind
    {
        return InfrastructurePortKind::fromPortTypeCode($this->typeCode());
    }

    public function isSlot(): bool
    {
        return $this->slotKind() !== null;
    }

    /** PON OLT maupun Port Switch. */
    public function isPort(): bool
    {
        return $this->portKind() !== null;
    }

    public function isPon(): bool
    {
        return $this->portKind() === InfrastructurePortKind::PON;
    }

    public function isPosition(): bool
    {
        return $this->isSlot() || $this->isPort();
    }

    /**
     * Anak bertipe Slot, urut nomor (mis. slot milik chassis OLT).
     *
     * @return HasMany<NetworkNode, $this>
     */
    public function slots(): HasMany
    {
        return $this->children()
            ->whereHas('nodeType', fn (Builder $q) => $q->whereIn('code', self::slotTypeCodes()))
            ->orderBy('number');
    }

    /**
     * Anak bertipe PON/Port Switch, urut nomor. SENGAJA bukan `ports()`:
     * nama itu sudah dipakai relasi `NetworkNodePort` (port fisik ODP yang
     * diisi pelanggan, dipertahankan spec) di banyak caller — menimpanya
     * merusak halaman node/ODP.
     *
     * @return HasMany<NetworkNode, $this>
     */
    public function positionPorts(): HasMany
    {
        return $this->children()
            ->whereHas('nodeType', fn (Builder $q) => $q->whereIn('code', self::portTypeCodes()))
            ->orderBy('number');
    }

    /**
     * PON pemasok node ini: induk langsung bila PON, atau — untuk ODP
     * bertingkat (ODP B disuplai port ODP A, ADHOC-325) — naik melewati
     * rantai ODP sampai ketemu PON. Null bila rantainya tidak berakhir di
     * PON (ditambatkan ke Region/node lain).
     *
     * SATU-SATUNYA definisi "ODP ini milik PON mana". Parser laporan, scope
     * Task FOP, kapasitas PON, dan Detail Pelanggan wajib bertanya ke sini —
     * dulu masing-masing cek `parent_id === PON` sendiri, sehingga ODP
     * bertingkat mustahil dicatat di mana pun.
     */
    public function uplinkPon(): ?NetworkNode
    {
        $node = $this;
        // Batas langkah = penjaga siklus parent_id (data rusak), bukan aturan bisnis.
        for ($step = 0; $step < 32; $step++) {
            $parent = $node->resolveParentNode();
            if ($parent === null) {
                return null;
            }
            if ($parent->isPon()) {
                return $parent;
            }
            if ($parent->nodeType?->code !== 'odp') {
                return null;
            }
            $node = $parent;
        }

        return null;
    }

    /**
     * Label tampilan: `Slot 3`, `PON 5`, `Port 7`; node biasa pakai `code`.
     *
     * Nama dan Kode Titik yang diisi user WAJIB ikut tampil — kalau label hanya
     * dari nomor, edit tersimpan tapi di layar "tidak ada yang berubah". Kode
     * otomatis (berakhiran `-S{n}`/`-P{n}`) tidak ditempel supaya label tetap
     * pendek; dicek dari akhiran, bukan induk, agar daftar tidak N+1.
     */
    public function displayName(): string
    {
        $default = $this->defaultPositionName();
        if ($default === null) {
            return (string) $this->code;
        }

        $label = filled($this->name) && ! $this->is_logical ? (string) $this->name : $default;
        $suffix = ($this->isSlot() ? '-S' : '-P').$this->number;

        return filled($this->code) && ! str_ends_with((string) $this->code, $suffix)
            ? "{$label} · {$this->code}"
            : $label;
    }

    /**
     * Nama pendamping kode di pohon; null bila hanya mengulang kode (ODP tidak
     * punya nama sendiri, jangan tampil "ODP-01 - ODP-01").
     */
    public function subtitle(): ?string
    {
        return $this->name !== $this->code ? $this->name : null;
    }

    /** Nama bawaan Slot/PON/Port dari nomornya; null untuk node biasa. */
    public function defaultPositionName(): ?string
    {
        return match (true) {
            $this->isSlot() => 'Slot '.$this->number,
            $this->isPon() => 'PON '.$this->number,
            $this->isPort() => 'Port '.$this->number,
            default => null,
        };
    }

    public function nodeType(): BelongsTo
    {
        return $this->belongsTo(NetworkNodeType::class);
    }

    /**
     * Port node ini, selalu terurut `number` ASC — urutan ini dipakai UI
     * daftar port & kalkulasi kapasitas, jadi jangan diandalkan dari urutan
     * insert.
     *
     * @return HasMany<NetworkNodePort, $this>
     */
    public function ports(): HasMany
    {
        return $this->hasMany(NetworkNodePort::class)->orderBy('number');
    }

    /**
     * SN serialized (modem, ONT, dst) yang SEDANG dideploy netap di node ini
     * (`InventorySerial::status = DEPLOYED`). Reverse direction dari
     * `current_network_node_id` (Task 8) — Task 8 sendiri tidak menambah
     * relasi balik ini di `NetworkNode`, baru ditambahkan di Task 13 supaya
     * halaman node bisa menampilkan aset Gudang yang nempel.
     *
     * @return HasMany<InventorySerial, $this>
     */
    public function deployedSerials(): HasMany
    {
        return $this->hasMany(InventorySerial::class, 'current_network_node_id');
    }

    /**
     * Aksi laporan O-REQ/INFR-REQ yang perangkat induknya node ini (termasuk
     * slot/port di bawah OLT/Switch), dipakai untuk riwayat & badge perangkat baru.
     *
     * @return HasMany<TaskInfrastructureAction, $this>
     */
    public function deviceInfrastructureActions(): HasMany
    {
        return $this->hasMany(TaskInfrastructureAction::class, 'device_network_node_id');
    }

    /**
     * Saldo stok QUANTITY/ROLL yang dideploy ke node ini (lihat docblock
     * `InfrastructureBalance` — proyeksi dari ledger `inventory_transactions`,
     * bukan sumber kebenaran sendiri). Reverse direction `InfrastructureBalance::networkNode()`.
     *
     * @return HasMany<InfrastructureBalance, $this>
     */
    public function infrastructureBalances(): HasMany
    {
        return $this->hasMany(InfrastructureBalance::class);
    }

    /**
     * Ringkasan jumlah aset Gudang per barang di node ini — SN/lot/teknisi/
     * jam/nomor task SENGAJA tidak disertakan di sini. Master Node cuma
     * butuh "berapa barang apa" buat kerja; detail lengkap itu domain Peta
     * Infrastruktur (`InfrastructureMapService`), lihat
     * docs/plan/infrastruktur/rancangan-pembagian-detail-master-node-vs-peta-infrastruktur.md.
     *
     * Dihitung di model, bukan `@php` inline di Blade — file
     * `network/nodes/index.blade.php` sudah sangat besar & bernested, dan
     * blok `@php...@endphp` tambahan di titik tertentu terbukti membuat
     * compiler Blade gagal (unexpected end of file) meski sintaksnya sendiri
     * valid berdiri sendiri. Panggil method ini, jangan tulis ulang logicnya
     * di view manapun.
     *
     * @return Collection<int, array{name: string, unit: ?string, qty: float}>
     */
    public function assetSummary(): Collection
    {
        return $this->deployedSerials
            ->groupBy('item_id')
            ->map(fn ($group) => [
                'name' => $group->first()->item?->name ?: 'Barang tanpa nama',
                'unit' => $group->first()->item?->unit,
                'qty' => (float) $group->count(),
            ])
            ->values()
            ->merge(
                $this->infrastructureBalances
                    ->where('qty', '>', 0)
                    ->groupBy('item_id')
                    ->map(fn ($group) => [
                        'name' => $group->first()->item?->name ?: 'Barang tanpa nama',
                        'unit' => $group->first()->item?->unit,
                        'qty' => (float) $group->sum('qty'),
                    ])
                    ->values()
            );
    }

    /**
     * Naik rantai `parent` sampai node puncak (yang punya `anchor_pop_id`),
     * lalu resolve anchor-nya ke Region lewat `Pop::resolveCabangId()`:
     * anchor POP → Region induknya, anchor Region → dirinya, anchor
     * Pusat → Pusat. JANGAN balik ke "kalau anchor punya parent, ambil
     * parent-nya" — Region produksi punya parent (Pusat), jadi node yang
     * ditambatkan ke Region bakal terbaca Pusat.
     *
     * Di-memo pakai `once()` — dipanggil berulang dari breadcrumb/listing
     * dalam satu request/loop tampilan, dan hasilnya tidak berubah selama
     * instance model ini hidup.
     */
    public function resolvePop(): ?Pop
    {
        return once(function (): ?Pop {
            // Jalur cepat: anchor node puncak sudah tersimpan di `root_pop_id`
            // (dirawat `NetworkNodePathService`) — tanpa naik rantai parent.
            // Rantai di bawah tetap jadi cadangan untuk instance yang belum
            // tersimpan / belum di-backfill.
            if ($this->root_pop_id !== null) {
                $cabangId = Pop::resolveCabangId($this->root_pop_id);

                return $cabangId === null ? null : Pop::find($cabangId);
            }

            $node = $this;
            while ($node !== null && $node->anchor_pop_id === null) {
                $node = $node->resolveParentNode();
            }

            if ($node === null || $node->anchor_pop_id === null) {
                return null;
            }

            $cabangId = Pop::resolveCabangId($node->anchor_pop_id);

            if ($cabangId === null) {
                return null;
            }

            if ($node->relationLoaded('anchorPop') && $node->anchorPop?->id === $cabangId) {
                return $node->anchorPop;
            }

            return Pop::find($cabangId);
        });
    }

    /**
     * Satu-satunya sumber aturan "node ini Red Zone?" — dipakai dashboard FOP
     * (`FopUnifiedDashboardService`) DAN halaman listing Network Node. Dulu
     * listing pakai 85% hardcode sementara dashboard pakai ambang per tipe
     * (`red_zone_threshold`), jadi node yang sama bisa Red Zone di satu
     * layar dan normal di layar lain.
     *
     * Ambang disimpan sebagai PERSEN (80 = 80%). `used/ports >= threshold/100`
     * dikali silang jadi `used*100 >= threshold*ports`: aritmetika integer
     * murni, tanpa risiko float tepat di ambang (mis. 7/10 vs 70%).
     *
     * `ports_count`/`used_ports_count` = alias `withCount()` dari query
     * pemanggil, bukan kolom. Instance tanpa withCount → dianggap 0 port →
     * false (aman, gak melempar). Tipe tanpa ambang (null) tidak pernah Red
     * Zone. `<= 0` (bukan `=== 0`): withCount bisa balik string numerik di
     * driver tertentu.
     */
    public function isInRedZone(): bool
    {
        $nodeType = $this->relationLoaded('nodeType')
            ? $this->nodeType
            : ($this->node_type_id ? NetworkNodeType::find($this->node_type_id) : null);

        $threshold = $nodeType?->red_zone_threshold;

        if ($threshold === null || (int) ($this->ports_count ?? 0) <= 0) {
            return false;
        }

        return ($this->used_ports_count ?? 0) * 100 >= $threshold * $this->ports_count;
    }

    /**
     * Node yang node puncaknya ditambatkan ke salah satu `$popIds`, berapapun
     * dalamnya. Dulu recursive CTE yang mengembalikan SELURUH ID scope ke PHP
     * lalu `whereIn(ribuan id)` — bahkan untuk cek satu node. Sekarang satu
     * filter ber-index `root_pop_id IN (...)` (Fase 0 skala 10k, F5);
     * semantiknya identik karena `root_pop_id` = anchor mentah node puncak.
     *
     * @param  Builder<NetworkNode>  $query
     * @param  list<int>  $popIds
     * @return Builder<NetworkNode>
     */
    public function scopeInPops(Builder $query, array $popIds): Builder
    {
        if ($popIds === []) {
            // Scope kosong = tidak ada Region yang boleh diakses — deny-by-default,
            // bukan "semua node" (array kosong di IN (...) tanpa guard ini
            // bisa salah ditafsirkan jadi bypass filter).
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn($this->qualifyColumn('root_pop_id'), array_values($popIds));
    }

    /**
     * `$root` beserta seluruh turunannya — prefix `path LIKE '/12/45/%'`
     * (ber-index), pengganti jalan-jalan `childrenByNode` di PHP.
     * Root tanpa path (belum di-backfill) → kosong, fail-closed.
     *
     * @param  Builder<NetworkNode>  $query
     * @return Builder<NetworkNode>
     */
    /**
     * Semua ODP milik `$pon`: anak langsung + ODP bertingkat di subtree-nya
     * (ADHOC-325). Satu definisi untuk dropdown ODP, panel PON, dan
     * kapasitas PON. `parent_id` tetap diterima di samping `path` karena
     * baris lama yang punya anchor DAN parent (XOR dilanggar) path-nya
     * dimulai dari dirinya sendiri — tanpa ini ODP itu hilang dari PON-nya.
     */
    public function scopeOdpsOfPon(Builder $query, NetworkNode $pon): Builder
    {
        return $query->whereHas('nodeType', fn (Builder $type) => $type->where('code', 'odp'))
            ->whereKeyNot($pon->id)
            ->where(fn (Builder $match) => $match
                ->where($this->qualifyColumn('parent_id'), $pon->id)
                ->when($pon->path !== null, fn (Builder $inPath) => $inPath->orWhere($this->qualifyColumn('path'), 'like', $pon->path.'%')));
    }

    public function scopeInSubtree(Builder $query, NetworkNode $root): Builder
    {
        if ($root->path === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where($this->qualifyColumn('path'), 'like', $root->path.'%');
    }

    /**
     * Label breadcrumb lengkap: nama Region, (POP kalau anchor-nya di
     * sana), lalu nama setiap node dari puncak subtree sampai node ini,
     * dipisah " → ". Null-safe — kalau `resolvePop()`/anchor tidak
     * terselesaikan (mis. data belum lengkap/XOR belum ditegakkan), bagian
     * Region cuma dilewati, bukan melempar error.
     */
    public function breadcrumbLabel(): string
    {
        $parts = [];

        // Jalur cepat: nama node puncak → node ini sudah tersimpan di
        // `path_label`; tinggal nama Region anchor (≤ 2 query, bukan 1 query
        // per level). Nama Region sengaja tidak ikut disimpan — Region bisa
        // berganti nama tanpa menyentuh `network_nodes`.
        if ($this->root_pop_id !== null && $this->path_label !== null) {
            $anchor = $this->relationLoaded('anchorPop') && $this->anchorPop?->id === $this->root_pop_id
                ? $this->anchorPop
                : Pop::find($this->root_pop_id);

            if ($anchor !== null) {
                $anchorParent = $anchor->relationLoaded('parent')
                    ? $anchor->parent
                    : ($anchor->parent_id ? Pop::find($anchor->parent_id) : null);

                if ($anchor->parent_id !== null && $anchorParent !== null) {
                    $parts[] = $anchorParent->name;
                }
                $parts[] = $anchor->name;
            }

            return implode(NetworkNodePathService::LABEL_SEPARATOR, [...$parts, $this->path_label]);
        }

        $top = $this;
        while ($top !== null && $top->anchor_pop_id === null) {
            $top = $top->resolveParentNode();
        }

        $anchor = $top?->resolveAnchorPop();

        if ($anchor !== null) {
            $anchorParent = $anchor->relationLoaded('parent')
                ? $anchor->parent
                : ($anchor->parent_id ? Pop::find($anchor->parent_id) : null);

            if ($anchor->parent_id !== null && $anchorParent !== null) {
                $parts[] = $anchorParent->name;
            }
            $parts[] = $anchor->name;
        }

        $nodeNames = [];
        $node = $this;
        while ($node !== null) {
            $nodeNames[] = $node->name;
            $node = $node->resolveParentNode();
        }

        return implode(' → ', array_merge($parts, array_reverse($nodeNames)));
    }

    private function resolveParentNode(): ?self
    {
        return $this->relationLoaded('parent')
            ? $this->parent
            : ($this->parent_id ? self::find($this->parent_id) : null);
    }

    private function resolveAnchorPop(): ?Pop
    {
        return $this->relationLoaded('anchorPop')
            ? $this->anchorPop
            : ($this->anchor_pop_id ? Pop::find($this->anchor_pop_id) : null);
    }
}
