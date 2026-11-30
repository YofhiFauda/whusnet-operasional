<?php

namespace App\Services;

use App\Enums\CableStatus;
use App\Models\AuditLog;
use App\Models\InfrastructureCable;
use App\Models\NetworkNode;
use App\Models\NetworkPortAssignment;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Satu-satunya penulis ruas kabel (ADHOC-326): buat/ubah, transisi status, dan
 * pemindahan pohon saat kabel terpasang. Controller Master Kabel dan laporan
 * teknisi (`TaskInfrastructureActionService`) sama-sama lewat sini supaya
 * aturan "ujung terkunci setelah aktif", "satu penerima satu pemasok", dan
 * scope Cabang tidak ditulis dua kali.
 */
class InfrastructureCableService
{
    public function __construct(
        private readonly EffectiveAccessService $access,
        private readonly NetworkNodeService $nodes,
    ) {}

    /**
     * Kabel yang boleh dilihat aktor (POP scope). Akses penuh diputuskan
     * `hasAllPopAccess()` — array kosong `getAllowedPopIds()` bukan "semua".
     *
     * @return Builder<InfrastructureCable>
     */
    public function scopedQuery(User $actor): Builder
    {
        $query = InfrastructureCable::query();

        return $this->access->hasAllPopAccess($actor)
            ? $query
            : $query->inPops($this->access->getAllowedPopIds($actor));
    }

    public function canAccess(User $actor, InfrastructureCable $cable): bool
    {
        return $this->access->hasAllPopAccess($actor)
            || in_array($cable->pop_id, $this->access->getAllowedPopIds($actor), true);
    }

    /**
     * @param  array{pop_id: int, code: string, cable_item_id?: ?int, core_count?: ?int, end_a_node_id: int, end_b_node_id: int, design_length_m?: ?float, notes?: ?string}  $data
     */
    public function create(array $data, User $actor): InfrastructureCable
    {
        return DB::transaction(function () use ($data, $actor): InfrastructureCable {
            $cabangId = $this->assertCabangInScope((int) $data['pop_id'], $actor);
            $this->assertEnds((int) $data['end_a_node_id'], (int) $data['end_b_node_id'], $cabangId);
            $this->assertCodeUnique($cabangId, $data['code']);

            $cable = InfrastructureCable::create([
                ...$this->descriptiveFields($data),
                'pop_id' => $cabangId,
                'code' => trim($data['code']),
                'end_a_node_id' => (int) $data['end_a_node_id'],
                'end_b_node_id' => (int) $data['end_b_node_id'],
                'status' => CableStatus::RENCANA,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $this->audit($cable, 'create', [], $cable->only(['code', 'end_a_node_id', 'end_b_node_id', 'status']), $actor);

            return $cable;
        });
    }

    /**
     * Ubah data kabel. Cabang tidak bisa diganti (kode unik per Cabang dan
     * riwayat meter menempel ke Cabang itu). Ujung hanya boleh diganti selama
     * `rencana` — setelah terpasang, ganti ujung = bongkar + kabel baru.
     *
     * @param  array{code: string, cable_item_id?: ?int, core_count?: ?int, end_a_node_id?: ?int, end_b_node_id?: ?int, design_length_m?: ?float, notes?: ?string}  $data
     */
    public function update(InfrastructureCable $cable, array $data, User $actor): InfrastructureCable
    {
        return DB::transaction(function () use ($cable, $data, $actor): InfrastructureCable {
            $cable = InfrastructureCable::query()->lockForUpdate()->findOrFail($cable->id);
            $this->assertCabangInScope($cable->pop_id, $actor);
            $this->assertCodeUnique($cable->pop_id, $data['code'], $cable->id);

            $endA = (int) ($data['end_a_node_id'] ?? $cable->end_a_node_id);
            $endB = (int) ($data['end_b_node_id'] ?? $cable->end_b_node_id);
            $endsChanged = $endA !== $cable->end_a_node_id || $endB !== $cable->end_b_node_id;
            if ($endsChanged && ! $cable->status->endsEditable()) {
                throw ValidationException::withMessages(['end_a_node_id' => 'Ujung kabel terkunci setelah kabel terpasang. Bongkar kabel ini lalu buat kabel baru.']);
            }
            if ($endsChanged) {
                $this->assertEnds($endA, $endB, $cable->pop_id);
            }

            $old = $cable->only(['code', 'end_a_node_id', 'end_b_node_id', 'cable_item_id', 'core_count', 'design_length_m']);
            $cable->update([
                ...$this->descriptiveFields($data),
                'code' => trim($data['code']),
                'end_a_node_id' => $endA,
                'end_b_node_id' => $endB,
                'updated_by' => $actor->id,
            ]);
            $this->audit($cable, 'update', $old, $cable->only(array_keys($old)), $actor);

            return $cable;
        });
    }

    /**
     * Ubah status manual dari halaman Detail (gangguan / pulih / bongkar).
     * `rencana → aktif` tidak tersedia di sini — wajib lewat laporan Pasang
     * kabel supaya meter roll tercatat (`CableStatus::manualTargets()`).
     */
    public function changeStatus(InfrastructureCable $cable, CableStatus $target, User $actor, ?string $note = null): InfrastructureCable
    {
        return DB::transaction(function () use ($cable, $target, $actor, $note): InfrastructureCable {
            $cable = InfrastructureCable::query()->lockForUpdate()->findOrFail($cable->id);
            $this->assertCabangInScope($cable->pop_id, $actor);
            if (! in_array($target, $cable->status->manualTargets(), true)) {
                throw ValidationException::withMessages(['status' => "Status kabel {$cable->status->label()} tidak bisa diubah ke {$target->label()} dari sini."]);
            }

            return $this->transition($cable, $target, $actor, $note);
        });
    }

    /**
     * Laporan "Pasang kabel": `rencana`/`gangguan` → `aktif`, lalu coba
     * jadikan ujung B anak ujung A (§3.5). Kabel tetap aktif walau pohon
     * tidak bisa diubah — kabel fisik sudah terpasang; menolak laporan
     * mengulang kebuntuan TASK-20261124-000327.
     *
     * @return array{cable: InfrastructureCable, adopted: bool, note: ?string}
     */
    public function install(InfrastructureCable $cable, User $actor): array
    {
        $cable = InfrastructureCable::query()->with(['endA.nodeType', 'endB.nodeType'])->lockForUpdate()->findOrFail($cable->id);
        if ($cable->status === CableStatus::DIBONGKAR) {
            throw ValidationException::withMessages(['infra_actions' => "Kabel {$cable->code} sudah dibongkar. Buat kabel baru untuk pemasangan ulang."]);
        }
        $this->assertNoTwinInstalled($cable);
        if ($cable->status !== CableStatus::AKTIF) {
            $this->transition($cable, CableStatus::AKTIF, $actor, 'Laporan Pasang kabel');
        }

        [$adopted, $note] = $this->adoptReceiver($cable, $actor);

        return ['cable' => $cable->refresh(), 'adopted' => $adopted, 'note' => $note];
    }

    /** Laporan "Perbaikan kabel": kabel terpasang yang diperbaiki kembali `aktif`. */
    public function repair(InfrastructureCable $cable, User $actor): InfrastructureCable
    {
        $cable = InfrastructureCable::query()->lockForUpdate()->findOrFail($cable->id);
        if (! $cable->status->isInstalled()) {
            throw ValidationException::withMessages(['infra_actions' => "Kabel {$cable->code} berstatus {$cable->status->label()} — perbaikan hanya untuk kabel terpasang."]);
        }

        return $cable->status === CableStatus::AKTIF ? $cable : $this->transition($cable, CableStatus::AKTIF, $actor, 'Laporan Perbaikan kabel');
    }

    /** Laporan "Bongkar kabel". Meter kembali/afkir = fase 2 (§4). */
    public function dismantle(InfrastructureCable $cable, User $actor): InfrastructureCable
    {
        $cable = InfrastructureCable::query()->lockForUpdate()->findOrFail($cable->id);
        if ($cable->status === CableStatus::DIBONGKAR) {
            throw ValidationException::withMessages(['infra_actions' => "Kabel {$cable->code} sudah dibongkar."]);
        }

        return $this->transition($cable, CableStatus::DIBONGKAR, $actor, 'Laporan Bongkar kabel');
    }

    /**
     * Penjaga umum "B boleh dipindah jadi anak A karena kabel A → B" — dipakai
     * kabel (semua jenis node) dan Sambung Port ODP (ADHOC-325, lewat
     * `TaskInfrastructureActionService::canAdoptOdp()`). Aturan TIPE node
     * tidak dicek di sini; itu tugas `NetworkNodeService::move()`.
     *
     * - B bukan A dan belum anak A;
     * - B bukan leluhur A (memindahnya membuat siklus);
     * - B bukan posisi Slot/PON/Port (identitasnya mengikuti induk);
     * - B belum disuplai port lain atau kabel terpasang lain (satu penerima
     *   satu pemasok) — kalau ya, memindah diam-diam mencabut pemasok lama.
     */
    public static function canAdopt(NetworkNode $endA, NetworkNode $endB, ?int $exceptCableId = null): bool
    {
        if ($endB->id === $endA->id || $endB->parent_id === $endA->id || $endB->isPosition()) {
            return false;
        }
        if ($endA->path !== null && str_contains($endA->path, '/'.$endB->id.'/')) {
            return false;
        }
        $fedByOtherPort = NetworkPortAssignment::query()
            ->where('target_node_id', $endB->id)->where('active_key', 1)
            ->whereHas('port', fn (Builder $port) => $port->where('network_node_id', '!=', $endA->id))
            ->exists();
        if ($fedByOtherPort) {
            return false;
        }

        return ! InfrastructureCable::query()
            ->where('end_b_node_id', $endB->id)
            ->whereIn('status', [CableStatus::AKTIF->value, CableStatus::GANGGUAN->value])
            ->where('end_a_node_id', '!=', $endA->id)
            ->when($exceptCableId !== null, fn (Builder $query) => $query->whereKeyNot($exceptCableId))
            ->exists();
    }

    /**
     * Leluhur bersama terdekat kedua ujung = area kerja task FOP yang
     * dijadwalkan ke kabel (§3.6), supaya teknisi boleh mencatat di kedua
     * ujung. Null bila kedua ujung tidak punya leluhur node bersama (mis.
     * dua perangkat di Mini POP berbeda) — pemanggil memakai Cabang.
     */
    public function commonAncestor(InfrastructureCable $cable): ?NetworkNode
    {
        $cable->loadMissing(['endA', 'endB']);
        $pathIds = static fn (?string $path): array => $path === null ? [] : array_map('intval', array_values(array_filter(explode('/', $path), 'strlen')));
        $a = $pathIds($cable->endA?->path);
        $b = $pathIds($cable->endB?->path);

        $common = null;
        foreach ($a as $index => $id) {
            if (($b[$index] ?? null) !== $id) {
                break;
            }
            $common = $id;
        }

        return $common === null ? null : NetworkNode::query()->find($common);
    }

    /**
     * @return array{0: bool, 1: ?string}
     */
    private function adoptReceiver(InfrastructureCable $cable, User $actor): array
    {
        $endA = $cable->endA;
        $endB = $cable->endB;
        if ($endB->parent_id === $endA->id) {
            return [false, null];
        }
        if (! self::canAdopt($endA, $endB, $cable->id)) {
            return [false, "Posisi {$endB->code} di Master Node tidak berubah: sudah disuplai jalur lain atau akan membuat siklus."];
        }
        try {
            $this->nodes->move($endB, $endA, null, $actor);
        } catch (InvalidArgumentException|HttpExceptionInterface $exception) {
            // Jenis node tidak boleh di bawah A (mis. perangkat yang wajib
            // ditambat ke Mini POP) — pohon dibiarkan, kabel tetap aktif.
            return [false, "Posisi {$endB->code} di Master Node tidak berubah: {$exception->getMessage()}"];
        }

        return [true, "{$endB->code} kini disuplai {$endA->code} di Master Node."];
    }

    private function transition(InfrastructureCable $cable, CableStatus $target, User $actor, ?string $note): InfrastructureCable
    {
        $old = $cable->status;
        $cable->update(['status' => $target, 'updated_by' => $actor->id]);
        $this->audit($cable, 'status', ['status' => $old->value], ['status' => $target->value, 'note' => $note], $actor);

        return $cable;
    }

    private function assertCabangInScope(int $popId, User $actor): int
    {
        $cabangId = Pop::query()->find($popId)?->isCabang() ? $popId : null;
        if ($cabangId === null) {
            throw ValidationException::withMessages(['pop_id' => 'Kabel wajib milik POP Cabang.']);
        }
        if (! $this->access->hasAllPopAccess($actor) && ! in_array($cabangId, $this->access->getAllowedPopIds($actor), true)) {
            abort(403, 'Cabang kabel di luar scope Anda.');
        }

        return $cabangId;
    }

    private function assertEnds(int $endAId, int $endBId, int $cabangId): void
    {
        if ($endAId === $endBId) {
            throw ValidationException::withMessages(['end_b_node_id' => 'Ujung A dan ujung B harus node berbeda.']);
        }
        foreach (['end_a_node_id' => $endAId, 'end_b_node_id' => $endBId] as $field => $nodeId) {
            $node = NetworkNode::query()->find($nodeId);
            if ($node === null) {
                throw ValidationException::withMessages([$field => 'Node ujung tidak ditemukan.']);
            }
            if ($node->isPosition()) {
                throw ValidationException::withMessages([$field => "{$node->code} adalah posisi Slot/PON/Port — pilih perangkat atau titik jaringannya."]);
            }
            if (Pop::resolveCabangId($node->root_pop_id) !== $cabangId) {
                throw ValidationException::withMessages([$field => "{$node->code} berada di Cabang lain."]);
            }
        }
    }

    private function assertCodeUnique(int $cabangId, string $code, ?int $exceptId = null): void
    {
        $exists = InfrastructureCable::query()->where('pop_id', $cabangId)->where('code', trim($code))
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages(['code' => 'Kode kabel sudah dipakai di Cabang ini.']);
        }
    }

    /**
     * Dua kabel terpasang dengan pasangan ujung sama hampir selalu input
     * dobel — tolak saat kabel kedua diaktifkan, bukan saat rencana dibuat
     * (rencana pengganti boleh disiapkan sebelum kabel lama dibongkar).
     */
    private function assertNoTwinInstalled(InfrastructureCable $cable): void
    {
        $twin = InfrastructureCable::query()->whereKeyNot($cable->id)
            ->whereIn('status', [CableStatus::AKTIF->value, CableStatus::GANGGUAN->value])
            ->where(fn (Builder $pair) => $pair
                ->where(fn (Builder $same) => $same->where('end_a_node_id', $cable->end_a_node_id)->where('end_b_node_id', $cable->end_b_node_id))
                ->orWhere(fn (Builder $swap) => $swap->where('end_a_node_id', $cable->end_b_node_id)->where('end_b_node_id', $cable->end_a_node_id)))
            ->value('code');
        if ($twin !== null) {
            throw ValidationException::withMessages(['infra_actions' => "Kabel {$twin} dengan ujung yang sama masih terpasang. Bongkar dulu kabel itu."]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function descriptiveFields(array $data): array
    {
        return [
            'cable_item_id' => isset($data['cable_item_id']) && $data['cable_item_id'] !== '' ? (int) $data['cable_item_id'] : null,
            'core_count' => isset($data['core_count']) && $data['core_count'] !== '' ? (int) $data['core_count'] : null,
            'design_length_m' => isset($data['design_length_m']) && $data['design_length_m'] !== '' ? (float) $data['design_length_m'] : null,
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function audit(InfrastructureCable $cable, string $action, array $old, array $new, User $actor): void
    {
        AuditLog::create([
            'user_id' => $actor->id,
            'module' => 'Master Kabel',
            'action' => $action,
            'auditable_type' => InfrastructureCable::class,
            'auditable_id' => $cable->id,
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }
}
