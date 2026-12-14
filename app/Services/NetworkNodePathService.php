<?php

namespace App\Services;

use App\Models\NetworkNode;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya penulis kolom turunan pohon `network_nodes`: `path`, `depth`,
 * `root_pop_id`, `path_label` (Fase 0 analisa skala 10k node, F1/F2).
 *
 * Kenapa kolom turunan, bukan rekursi per request: dulu pertanyaan "node ini
 * milik Region mana?" / "apa saja turunan node ini?" dijawab recursive CTE atau
 * naik rantai `parent` satu query per level di SETIAP request. Di ratusan
 * node tidak terasa; di 10k node scope satu user = ribuan ID di `whereIn`.
 * Dengan kolom ini:
 *   - scope Region  = `root_pop_id IN (...)` (ber-index, semantik sama persis
 *                  dengan CTE lama: anchor node puncak ada di daftar Region),
 *   - subtree    = `path LIKE '/12/45/%'` (ber-index, prefix),
 *   - breadcrumb = `path_label` (nama node puncak → node ini).
 *
 * `root_pop_id` SENGAJA menyimpan anchor mentah node puncak (bisa POP),
 * BUKAN Region hasil `Pop::resolveCabangId()`. Hierarki Pop bisa berubah
 * (POP dipindah Region) tanpa menyentuh `network_nodes` — kalau yang
 * disimpan Region, kolomnya basi diam-diam dan scope bocor lintas region.
 * Anchor mentah cuma berubah lewat jalur node sendiri, yang semuanya Eloquent
 * dan dirawat hook `NetworkNode::booted()`.
 *
 * Fail-closed: node yang kolomnya NULL (belum di-backfill, orphan) tidak
 * lolos filter scope mana pun — tersembunyi, bukan bocor. Perbaiki dengan
 * `php artisan network:rebuild-paths`.
 *
 * Semua tulis lewat `DB::table()` (bukan Eloquent) supaya tidak memicu hook
 * `updated` lagi (rekursi) dan tidak menggeser `updated_at`.
 */
class NetworkNodePathService
{
    public const LABEL_SEPARATOR = ' → ';

    /**
     * Hitung ulang kolom turunan `$node` dan SELURUH turunannya. Dipanggil
     * saat node dibuat (subtree = dirinya) dan saat induk/anchor/nama
     * berubah. Turunan dicari lewat `parent_id` level demi level (bukan
     * `path LIKE` lama) supaya tetap benar walau path lama rusak.
     */
    public function refresh(NetworkNode $node): void
    {
        $parent = $node->parent_id !== null
            ? DB::table('network_nodes')->where('id', $node->parent_id)->first(['path', 'depth', 'root_pop_id', 'path_label'])
            : null;

        $own = $this->derive($node->id, $node->name, $node->anchor_pop_id, $parent);
        $this->write($node->id, $own);

        $node->forceFill($own);
        $node->syncOriginalAttributes(array_keys($own));

        $this->refreshDescendants([$node->id => $own]);
    }

    /**
     * Bangun ulang seluruh pohon. `$dryRun` = hanya hitung baris yang
     * berbeda dari hasil turunan (dipakai `--check` untuk audit konsistensi).
     *
     * @return array{changed:int, orphans:int}
     */
    public function rebuildAll(bool $dryRun = false): array
    {
        $changed = 0;
        $visited = [];

        $level = [];
        DB::table('network_nodes')
            ->whereNotNull('anchor_pop_id')
            ->orderBy('id')
            ->get(['id', 'name', 'anchor_pop_id', 'path', 'depth', 'root_pop_id', 'path_label'])
            ->each(function (object $row) use (&$level, &$changed, &$visited, $dryRun): void {
                $own = $this->derive((int) $row->id, (string) $row->name, (int) $row->anchor_pop_id, null);
                $changed += $this->writeIfChanged($row, $own, $dryRun);
                $level[(int) $row->id] = $own;
                $visited[(int) $row->id] = true;
            });

        $changed += $this->walkDown($level, $visited, $dryRun);

        // Node yang tidak terjangkau dari node puncak mana pun (XOR dilanggar
        // / siklus) → kolom dikosongkan supaya fail-closed, bukan memakai
        // nilai basi yang bisa menunjuk Region lama.
        // Selisih dihitung di PHP, bukan `whereNotIn(10k id)` — daftar
        // placeholder sebesar itu mentok batas variabel sqlite.
        $orphanIds = array_values(array_diff(
            DB::table('network_nodes')->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            array_keys($visited),
        ));

        foreach (array_chunk($orphanIds, 500) as $chunk) {
            $stale = DB::table('network_nodes')
                ->whereIn('id', $chunk)
                ->where(fn ($query) => $query->whereNotNull('path')->orWhereNotNull('root_pop_id'));
            $changed += (clone $stale)->count();
            if (! $dryRun) {
                $stale->update(['path' => null, 'depth' => null, 'root_pop_id' => null, 'path_label' => null]);
            }
        }

        return ['changed' => $changed, 'orphans' => count($orphanIds)];
    }

    /**
     * @param  array<int, array{path:string,depth:int,root_pop_id:?int,path_label:string}>  $parents
     */
    private function refreshDescendants(array $parents): void
    {
        $visited = array_fill_keys(array_keys($parents), true);
        $this->walkDown($parents, $visited, false);
    }

    /**
     * Turun level demi level dari `$level` (id → kolom turunan induk).
     * `$visited` menjaga dari siklus parent_id (data rusak) supaya tidak
     * berputar selamanya.
     *
     * @param  array<int, array{path:string,depth:int,root_pop_id:?int,path_label:string}>  $level
     * @param  array<int, true>  $visited
     */
    private function walkDown(array $level, array &$visited, bool $dryRun): int
    {
        $changed = 0;

        while ($level !== []) {
            $next = [];
            foreach (array_chunk(array_keys($level), 500) as $parentIds) {
                DB::table('network_nodes')
                    ->whereIn('parent_id', $parentIds)
                    ->orderBy('id')
                    ->get(['id', 'parent_id', 'anchor_pop_id', 'name', 'path', 'depth', 'root_pop_id', 'path_label'])
                    ->each(function (object $row) use ($level, &$next, &$visited, &$changed, $dryRun): void {
                        $id = (int) $row->id;
                        // Anak ber-anchor (XOR dilanggar) = node puncak sendiri,
                        // sudah ditangani sebagai root — subtree-nya bukan milik induk ini.
                        if (isset($visited[$id]) || $row->anchor_pop_id !== null) {
                            return;
                        }
                        $visited[$id] = true;

                        $parent = (object) $level[(int) $row->parent_id];
                        $own = $this->derive($id, (string) $row->name, null, $parent);
                        $changed += $this->writeIfChanged($row, $own, $dryRun);
                        $next[$id] = $own;
                    });
            }
            $level = $next;
        }

        return $changed;
    }

    /**
     * @return array{path:?string,depth:?int,root_pop_id:?int,path_label:?string}
     */
    private function derive(int $id, string $name, ?int $anchorPopId, ?object $parent): array
    {
        // Anchor menang atas parent kalau XOR dilanggar (data lama punya
        // dua-duanya): sama dengan `resolvePop()` yang berhenti di node
        // pertama ber-anchor, dan dengan scope Peta lama. Kalau parent yang
        // menang, node ber-anchor Region B di bawah node Region A bocor ke
        // user Region A.
        if ($anchorPopId !== null) {
            return [
                'path' => '/'.$id.'/',
                'depth' => 0,
                'root_pop_id' => $anchorPopId,
                'path_label' => $name,
            ];
        }

        if ($parent !== null) {
            if ($parent->path === null) {
                // Induk sendiri belum punya jalur (orphan) → anak ikut kosong.
                return ['path' => null, 'depth' => null, 'root_pop_id' => null, 'path_label' => null];
            }

            return [
                'path' => $parent->path.$id.'/',
                'depth' => (int) $parent->depth + 1,
                'root_pop_id' => $parent->root_pop_id !== null ? (int) $parent->root_pop_id : null,
                'path_label' => $parent->path_label.self::LABEL_SEPARATOR.$name,
            ];
        }

        return ['path' => null, 'depth' => null, 'root_pop_id' => null, 'path_label' => null];
    }

    /**
     * @param  array{path:?string,depth:?int,root_pop_id:?int,path_label:?string}  $own
     */
    private function writeIfChanged(object $row, array $own, bool $dryRun): int
    {
        $same = $row->path === $own['path']
            && ($row->depth === null ? null : (int) $row->depth) === $own['depth']
            && ($row->root_pop_id === null ? null : (int) $row->root_pop_id) === $own['root_pop_id']
            && $row->path_label === $own['path_label'];

        if ($same) {
            return 0;
        }

        if (! $dryRun) {
            $this->write((int) $row->id, $own);
        }

        return 1;
    }

    /**
     * @param  array{path:?string,depth:?int,root_pop_id:?int,path_label:?string}  $own
     */
    private function write(int $id, array $own): void
    {
        DB::table('network_nodes')->where('id', $id)->update($own);
    }
}
