<?php

namespace App\Services;

use App\Models\NetworkNode;
use App\Models\Pop;
use App\Models\User;

/**
 * "Cari Titik" universal (Fase 0 analisa skala 10k node, F3): satu
 * pencarian node untuk Master Node, laporan teknisi, scope Task FOP, dan
 * filter barang terpasang — pengganti cascade dropdown 4–6 tingkat dan JSON
 * seluruh node yang ditanam di halaman.
 *
 * Aturan skala: dicari di SERVER, maksimal 20 baris, jumlah query konstan
 * (1 query node + 1 query nama Region) berapa pun jumlah node. Pencocokan atas
 * `code`, `name`, dan `path_label` (jalur nama puncak → node, dirawat
 * `NetworkNodePathService`) — jadi "OLT A ODP 7" cukup diketik "ODP 7".
 *
 * Scope Region = `inPops()` yang sama dengan listing/otorisasi Master Node;
 * scope kosong = tolak (bukan semua). `$within` membatasi ke subtree node
 * tertentu (mis. root lokasi Task FOP) lewat prefix `path`.
 */
class NetworkNodeSearchService
{
    public const LIMIT = 20;

    public function __construct(private readonly EffectiveAccessService $access) {}

    /**
     * @param  list<string>  $typeCodes  kosong = semua tipe
     * @return list<array{id:int, code:string, name:string, type:?string, type_code:?string, pop:?string, label:string}>
     */
    public function search(User $user, string $term, array $typeCodes = [], ?NetworkNode $within = null): array
    {
        $term = trim($term);

        $nodes = NetworkNode::query()
            ->with('nodeType:id,code,name')
            ->when(! $this->access->hasAllPopAccess($user), fn ($query) => $query->inPops($this->access->getAllowedPopIds($user)))
            ->when($within !== null, fn ($query) => $query->inSubtree($within))
            ->when($typeCodes !== [], fn ($query) => $query->whereHas('nodeType', fn ($type) => $type->whereIn('code', $typeCodes)))
            ->when($term !== '', function ($query) use ($term): void {
                // `!` sebagai escape LIKE eksplisit — SQLite tidak punya escape
                // default, sama dengan `NetworkNodeController::ponSearch()`.
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
                $query->where(fn ($match) => $match
                    ->whereRaw("network_nodes.code LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("network_nodes.name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("network_nodes.path_label LIKE ? ESCAPE '!'", [$pattern]));
            })
            // Kode persis di atas, lalu yang paling dangkal (OLT sebelum ODP).
            ->when($term !== '', fn ($query) => $query->orderByRaw('CASE WHEN LOWER(network_nodes.code) = ? THEN 0 ELSE 1 END', [mb_strtolower($term)]))
            ->orderBy('network_nodes.depth')
            ->orderBy('network_nodes.code')
            ->limit(self::LIMIT)
            ->get(['network_nodes.id', 'network_nodes.code', 'network_nodes.name', 'network_nodes.node_type_id', 'network_nodes.root_pop_id', 'network_nodes.path_label']);

        $popNames = Pop::query()
            ->whereIn('id', $nodes->pluck('root_pop_id')->filter()->unique()->values())
            ->pluck('name', 'id');

        return $nodes->map(fn (NetworkNode $node): array => [
            'id' => $node->id,
            'code' => $node->code,
            'name' => $node->name,
            'type' => $node->nodeType?->name,
            'type_code' => $node->nodeType?->code,
            'pop' => $popNames[$node->root_pop_id] ?? null,
            'label' => (string) ($node->path_label ?? $node->name),
        ])->values()->all();
    }
}
