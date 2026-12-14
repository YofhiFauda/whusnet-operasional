<?php

namespace App\Services;

use App\Enums\InfrastructureSlotKind;
use App\Enums\SerialStatus;
use App\Models\AuditLog;
use App\Models\InfrastructureBalance;
use App\Models\InfrastructureConnection;
use App\Models\InventorySerial;
use App\Models\NetworkNode;
use App\Models\NetworkNodePort;
use App\Models\NetworkNodeType;
use App\Models\NetworkPortAssignment;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Memindahkan sebuah `NetworkNode` ke penempatan baru — ke dalam node induk
 * lain (`parent_id`) ATAU ditambatkan ke Region (`anchor_pop_id`), tidak pernah
 * dua-duanya (aturan XOR, lihat komentar di `NetworkNode`). Satu-satunya
 * titik di aplikasi yang boleh mengubah penempatan node setelah dibuat —
 * `assertPlacement()` dipakai juga oleh create/update supaya aturan XOR
 * cuma ada di satu tempat.
 */
class NetworkNodeService
{
    /**
     * Pindahkan `$node` ke `$newParent` (di dalam node lain) atau `$newPop`
     * (ditambatkan ke Region) — persis salah satu, tidak pernah dua-duanya.
     *
     * Seluruh mutasi (lock baris, cek siklus, update, tulis audit) terjadi
     * dalam satu `DB::transaction()` — kalau ada yang melempar exception
     * (siklus, dll), semuanya dibatalkan, tidak ada state parsial.
     */
    public function move(NetworkNode $node, ?NetworkNode $newParent, ?Pop $newPop, User $actor): void
    {
        self::assertPlacement($newParent, $newPop);

        DB::transaction(function () use ($node, $newParent, $newPop, $actor) {
            // Re-fetch + lock baris di dalam transaksi — bukan $node yang
            // diterima dari caller — supaya dua pemindahan node yang sama
            // yang datang nyaris bersamaan tidak saling menimpa.
            $node = NetworkNode::lockForUpdate()->findOrFail($node->id);

            if ($newParent && $this->isSelfOrDescendant($newParent, $node)) {
                throw new InvalidArgumentException('Node tidak boleh dipindah ke dalam dirinya sendiri atau turunannya.');
            }

            // D5: Slot/PON/Port BUKAN entitas berdiri sendiri — kode, nomor,
            // dan kapasitasnya diturunkan dari jalur induk saat dibuat
            // (`InfrastructurePositionService`, Task 2/3). Memindah node ini
            // sendirian akan membuat kode turunannya (mis. `OLT-A-S3-P5`)
            // menunjuk ke induk yang salah tanpa regenerasi — identitasnya
            // cuma valid selama menempel ke induk yang membuatnya. Yang
            // boleh dipindah adalah perangkat (OLT/Switch) atau ODP di atas
            // PON; Slot/PON/Port ikut pindah otomatis sebagai bagian subtree
            // perangkatnya, bukan dipindah satu-satu.
            if ($node->isPosition()) {
                throw new InvalidArgumentException(
                    'Slot/PON/Port tidak dapat dipindah — identitasnya mengikuti induk.'
                );
            }

            // ODP → PON ditegakkan EKSPLISIT, bukan cuma lewat
            // `network_node_type_rules`: tabel aturan bersifat opt-in (kosong =
            // bebas), jadi DB yang barisnya terhapus/belum di-seed akan
            // meloloskan ODP pindah ke Region atau ke ODP lain. Sama dengan guard
            // di `NetworkNodeController::store()`.
            // ADHOC-325: ODP bertingkat — induk boleh ODP lain asal rantainya
            // tetap berakhir di PON (`uplinkPon()`), supaya kapasitas PON &
            // area kerja tetap bisa dihitung.
            if ($node->nodeType?->code === 'odp' && ! self::isValidOdpParent($newParent)) {
                throw new InvalidArgumentException('ODP wajib berinduk PON, atau ODP lain yang tersambung ke PON.');
            }

            $this->assertTypePlacement($node->nodeType, $newParent, $newPop);

            $fromPopId = $node->resolvePop()?->id;
            $toPopIdBeforeMove = $newParent?->resolvePop()?->id
                ?? ($newPop !== null ? Pop::resolveCabangId($newPop->id) : null);
            $access = app(EffectiveAccessService::class);
            $allowedPopIds = $access->getAllowedPopIds($actor);
            abort_unless(
                $fromPopId !== null
                    && $toPopIdBeforeMove !== null
                    && ($access->hasAllPopAccess($actor)
                        || (in_array($fromPopId, $allowedPopIds, true)
                            && in_array($toPopIdBeforeMove, $allowedPopIds, true))),
                403,
                'Aktor harus memiliki scope region asal dan tujuan.'
            );
            if ($fromPopId !== $toPopIdBeforeMove) {
                $this->assertCrossBranchSubtreeIsEmpty($node->id);
            }

            $oldParentId = $node->parent_id;
            $oldAnchorPopId = $node->anchor_pop_id;

            $node->update([
                'parent_id' => $newParent?->id,
                'anchor_pop_id' => $newPop?->id,
            ]);

            $node->refresh();

            // resolvePop() memo lewat once() berdasarkan instance objek — kalau
            // dipanggil ulang di instance $node yang sama, hasilnya bisa balik
            // cache SEBELUM update (bug: fromPopId == toPopId walau anchor
            // beda). Re-fetch instance baru di sini supaya resolvePop() benar2
            // menghitung ulang rantai parent dengan kolom terbaru.
            $toPopId = NetworkNode::find($node->id)?->resolvePop()?->id;

            // Audit lewat mekanisme generik AuditLog yang sudah ada
            // (Open Item #6, RESOLVED) — ditulis manual dengan $actor->id
            // EKSPLISIT, bukan AuditLog::log() yang hardcode auth()->id(),
            // karena $actor pemanggil move() bisa berbeda dari user yang
            // sedang login (mis. artisan command). pop_id = region hasil
            // resolvePop() (bisa null kalau subtree belum punya anchor di
            // puncak), parent_id/anchor_pop_id = kolom mentah sebelum &
            // sesudah, supaya "pindah dalam region yang sama" (pop_id tetap,
            // parent_id berubah) bisa dibedakan dari "pindah lintas region".
            AuditLog::create([
                'user_id' => $actor->id,
                'module' => 'Network Node',
                'action' => 'move',
                'auditable_type' => NetworkNode::class,
                'auditable_id' => $node->id,
                'old_values' => [
                    'pop_id' => $fromPopId,
                    'parent_id' => $oldParentId,
                    'anchor_pop_id' => $oldAnchorPopId,
                ],
                'new_values' => [
                    'pop_id' => $toPopId,
                    'parent_id' => $node->parent_id,
                    'anchor_pop_id' => $node->anchor_pop_id,
                ],
                'ip_address' => request()?->ip(),
                'user_agent' => request()?->userAgent(),
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Induk sah ODP: PON, atau ODP lain yang rantainya berakhir di PON
     * (ODP bertingkat, ADHOC-325). Dipakai Master Node (`store`), `move()`,
     * dan sambung port laporan supaya aturannya satu.
     */
    public static function isValidOdpParent(?NetworkNode $parent): bool
    {
        if ($parent === null) {
            return false;
        }
        if ($parent->isPon()) {
            return true;
        }

        return $parent->nodeType?->code === 'odp' && $parent->uplinkPon() !== null;
    }

    /**
     * Aturan XOR penempatan node: persis satu dari `$parent`/`$anchor` wajib
     * terisi. Dipanggil `move()` dan (nanti) create/update node, supaya
     * aturan ini cuma ada di satu tempat.
     */
    public static function assertPlacement(?NetworkNode $parent, ?Pop $anchor): void
    {
        if ($parent !== null && $anchor !== null) {
            throw new InvalidArgumentException('Node tidak boleh punya parent dan anchor Region sekaligus.');
        }

        if ($parent === null && $anchor === null) {
            throw new InvalidArgumentException('Node wajib punya parent atau anchor Region — tidak boleh keduanya kosong.');
        }
    }

    /**
     * Naik dari `$candidate` lewat rantai `parent` sampai puncak — kalau
     * ketemu `$node`, berarti `$candidate` adalah `$node` sendiri atau
     * turunannya, dan pemindahan itu bikin siklus di pohon.
     *
     * Loop biasa, bukan recursive CTE — kedalaman pohon ini kecil (lihat
     * brief Task 6), jadi query rekursif cuma overhead yang tidak perlu.
     */
    /**
     * Rules are opt-in for existing custom types. Once a child type has at least
     * one rule, every new placement must match a managed parent or Region type.
     */
    public function assertTypePlacement(NetworkNodeType $type, ?NetworkNode $parent, ?Pop $anchor): void
    {
        self::assertPlacement($parent, $anchor);

        $rules = DB::table('network_node_type_rules')
            ->where('child_type_id', $type->id)
            ->get(['parent_type_id', 'anchor_pop_type']);

        if ($rules->isEmpty()) {
            return;
        }

        $allowed = $rules->contains(function (object $rule) use ($parent, $anchor): bool {
            if ($parent !== null) {
                return $rule->parent_type_id !== null
                    && (int) $rule->parent_type_id === $parent->node_type_id;
            }

            return $rule->anchor_pop_type !== null && $rule->anchor_pop_type === $anchor?->type;
        });

        if (! $allowed) {
            if ($parent === null && $anchor?->type === 'mini_pop' && InfrastructureSlotKind::forDeviceTypeCode($type->code) !== null) {
                throw new InvalidArgumentException("{$type->name} di POP wajib dipasang di dalam Rak. Buat Rak dulu, lalu pilih Rak tersebut.");
            }

            throw new InvalidArgumentException("Tipe {$type->name} tidak boleh ditempatkan di induk atau Region tersebut.");
        }
    }

    /**
     * A subtree with live physical connections or deployed stock needs a
     * dedicated relocation workflow so its customer and ledger scope stays
     * correct. Lock its ports before checking to serialize against assignment.
     *
     * Slot/PON/Port Switch SUDAH jadi baris `network_nodes` biasa (Task 2) —
     * mereka otomatis masuk `$nodeIds` lewat CTE rekursif di bawah ini
     * selama ada di bawah `$nodeId` lewat `parent_id`. Jadi semua kolom FK
     * lokasi yang namanya historis `*_infrastructure_slot_id`/
     * `*_infrastructure_port_id` (lihat komentar di model masing-masing)
     * cukup dicek terhadap `$nodeIds` — TIDAK boleh query tabel
     * `infrastructure_slots`/`infrastructure_ports` lagi, karena tabel itu
     * sudah dihapus (migrasi retarget FK, Task 5/6). Query ke tabel itu
     * yang sebelumnya bikin guard ini melempar "no such table" di setiap
     * pemindahan lintas region (bug yang diperbaiki Task 10).
     */
    private function assertCrossBranchSubtreeIsEmpty(int $nodeId): void
    {
        $rows = DB::select(
            'WITH RECURSIVE subtree AS (
                SELECT id FROM network_nodes WHERE id = ?
                UNION ALL
                SELECT child.id FROM network_nodes child JOIN subtree parent ON child.parent_id = parent.id
            ) SELECT id FROM subtree',
            [$nodeId]
        );
        $nodeIds = array_map(static fn (object $row): int => (int) $row->id, $rows);
        $portIds = NetworkNodePort::query()->whereIn('network_node_id', $nodeIds)
            ->orderBy('id')->lockForUpdate()->pluck('id');

        $hasAssignments = NetworkPortAssignment::query()->where('active_key', 1)
            ->where(function ($query) use ($portIds, $nodeIds) {
                $query->whereIn('network_node_port_id', $portIds)
                    ->orWhereIn('target_node_id', $nodeIds);
            })->exists();

        // Aset Gudang (SN) yang dideploy di node manapun dalam subtree —
        // termasuk yang "diparkir" di Slot/PON/Port (nama kolom historis,
        // isinya kini id `network_nodes`).
        $hasSerials = InventorySerial::query()->where('status', SerialStatus::DEPLOYED)
            ->where(fn ($query) => $query->whereIn('current_network_node_id', $nodeIds)
                ->orWhereIn('current_infrastructure_slot_id', $nodeIds)
                ->orWhereIn('current_infrastructure_port_id', $nodeIds))
            ->exists();

        $hasBalances = InfrastructureBalance::query()
            ->where(fn ($query) => $query->whereIn('network_node_id', $nodeIds)
                ->orWhereIn('infrastructure_slot_id', $nodeIds)
                ->orWhereIn('infrastructure_port_id', $nodeIds))
            ->where('qty', '>', 0)->exists();

        // Koneksi kanonis (Task 8): dipertahankan hanya untuk sambungan Port
        // Switch non-pohon — ODP→PON sekarang `parent_id`, otomatis ikut
        // pindah bersama subtree-nya dan tidak perlu dicek di sini lagi.
        $hasConnections = InfrastructureConnection::query()->active()
            ->where(fn ($query) => $query->whereIn('target_network_node_id', $nodeIds)
                ->orWhereIn('source_infrastructure_port_id', $nodeIds)
                ->orWhereIn('target_infrastructure_port_id', $nodeIds))
            ->exists();

        if ($hasAssignments || $hasSerials || $hasBalances || $hasConnections) {
            throw new InvalidArgumentException(
                'Node dengan koneksi pelanggan, sambungan jaringan, atau aset terpasang tidak boleh dipindah lintas region.'
            );
        }
    }

    private function isSelfOrDescendant(NetworkNode $candidate, NetworkNode $node): bool
    {
        $current = $candidate;

        while ($current !== null) {
            if ($current->getKey() === $node->getKey()) {
                return true;
            }

            $current = $current->parent;
        }

        return false;
    }
}
