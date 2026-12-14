<?php

namespace App\Support;

use App\Enums\InfrastructureSlotKind;
use App\Models\NetworkNode;
use App\Models\Pop;

/**
 * Bahan bersama inspector Slot/PON di Master Node (putaran UI 2 ADHOC-213).
 * Satu tempat untuk dua hal yang kalau ditulis ulang per partial/controller
 * pasti menyimpang:
 *
 * 1. Bentuk data "pilih posisi" — dipakai tombol drill-down di panel,
 *    pemilihan ulang `?node=` setelah PRG, dan (bentuk yang sama) baris JSON
 *    `network.nodes.children`. Semua URL dibuat `route()` di server; klien
 *    hanya memakai URL ini, tidak merakit path (konvensi CLAUDE.md).
 * 2. Matematika kapasitas "terpakai / kapasitas / sisa" untuk tingkat yang
 *    TIDAK dihitung `PonCapacityService` (perangkat, Slot, ODP). Kapasitas
 *    null = "belum didata" — bukan nol, bukan "aman" — supaya tampilan tidak
 *    pernah menulis "?"/NaN atau sisa palsu.
 */
final class MasterNodeInspector
{
    /**
     * @return array{id: int, type: string, label: string, path: string, url: string, panel_url: string}
     */
    public static function positionPayload(NetworkNode $node, string $path): array
    {
        return [
            'id' => $node->id,
            'type' => (string) $node->nodeType?->code,
            'label' => $node->displayName(),
            'path' => $path,
            'url' => $node->isSlot()
                ? route('network.infrastructure-slots.show', $node)
                : route('network.infrastructure-ports.show', $node),
            'panel_url' => route('network.nodes.panel', $node),
        ];
    }

    /**
     * Isian otomatis modal Tambah Node bila node ini sedang dipilih: rantai
     * induknya diterjemahkan jadi Region / Rak / OLT / Slot / induk ODP. Dirender
     * di panel (`data-create-context`) supaya klien tidak menebak hirarki.
     *
     * @return array{label: string, popId: ?int, rakId: ?int, deviceId: ?int, slotId: ?int, odpParentId: ?int, odpParentLabel: ?string, within: ?int}
     */
    public static function createContext(NetworkNode $node): array
    {
        $context = [
            'label' => $node->isPosition() ? $node->displayName() : (string) $node->code,
            'popId' => null, 'rakId' => null, 'deviceId' => null, 'slotId' => null,
            'odpParentId' => null, 'odpParentLabel' => null, 'within' => null,
        ];

        // Batas langkah = jaring pengaman kalau data punya siklus induk.
        for ($current = $node, $depth = 0; $current !== null && $depth < 20; $current = $current->parent, $depth++) {
            $code = (string) $current->nodeType?->code;
            if (in_array($code, ['odp', 'olt_pon'], true)) {
                $context['odpParentId'] ??= $current->id;
                $context['odpParentLabel'] ??= $code === 'odp' ? (string) $current->code : $current->displayName();
            } elseif ($current->isSlot()) {
                $context['slotId'] ??= $current->id;
            } elseif (InfrastructureSlotKind::forDeviceTypeCode($code) !== null) {
                $context['deviceId'] ??= $current->id;
            } elseif ($code === 'rak') {
                $context['rakId'] ??= $current->id;
            }
            $context['popId'] ??= $current->anchor_pop_id !== null ? (int) $current->anchor_pop_id : null;
        }
        $context['within'] = $context['odpParentId'] === null ? $node->id : null;

        return $context;
    }

    /**
     * @return array{label: string, popId: int}
     */
    public static function popCreateContext(Pop $pop): array
    {
        return ['label' => (string) $pop->name, 'popId' => $pop->id];
    }

    /**
     * @return array{used: int, capacity: ?int, remaining: ?int, is_full: bool, over: bool}
     */
    public static function capacity(?int $capacity, int $used): array
    {
        $known = $capacity !== null && $capacity > 0;

        return [
            'used' => $used,
            'capacity' => $known ? $capacity : null,
            'remaining' => $known ? max(0, $capacity - $used) : null,
            'is_full' => $known && $used >= $capacity,
            // Terdata melebihi kapasitas (data lama / kapasitas diturunkan):
            // ditampilkan eksplisit, bukan disembunyikan oleh max(0, …).
            'over' => $known && $used > $capacity,
        ];
    }
}
