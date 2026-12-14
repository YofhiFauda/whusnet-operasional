<?php

namespace App\Services;

use App\Enums\SerialStatus;
use App\Models\InfrastructureBalance;
use App\Models\InventorySerial;
use App\Models\NetworkNode;
use App\Models\Pop;
use Illuminate\Support\Collection;

/**
 * Barang terpasang DI LOKASI satu Region untuk panel Master Node: yang tercatat
 * langsung di Region itu, plus di perangkat yang berdiri di sana (Rak, OLT,
 * Switch, beserta Slot/PON/Port-nya). ODP lapangan dan POP turunan
 * SENGAJA tidak dihitung (keputusan user 2026-12-08). Pemanggil wajib sudah
 * mengecek scope Region.
 */
class PopInstalledAssetService
{
    /**
     * @return Collection<int, array{label: string, node: ?NetworkNode, items: Collection<int, array{name: string, unit: ?string, qty: float, serials: list<string>}>}>
     */
    public function forPop(Pop $pop): Collection
    {
        $devices = NetworkNode::query()->placedAtPops([$pop->id])->orderBy('code')->get();

        // id node mana pun (perangkat atau posisinya) → id perangkat pemiliknya.
        $owner = $devices->mapWithKeys(fn (NetworkNode $device): array => [$device->id => $device->id]);
        $parentIds = $devices->pluck('id');
        while ($parentIds->isNotEmpty()) {
            $positions = NetworkNode::query()->whereIn('parent_id', $parentIds)
                ->whereHas('nodeType', fn ($query) => $query->whereIn('code', NetworkNode::positionTypeCodes()))
                ->get(['id', 'parent_id']);
            foreach ($positions as $position) {
                $owner[$position->id] = $owner[$position->parent_id];
            }
            $parentIds = $positions->pluck('id');
        }
        $nodeIds = $owner->keys()->all();
        $rows = collect();

        $serials = InventorySerial::query()->with('item')->where('status', SerialStatus::DEPLOYED->value)
            ->where(fn ($query) => $query
                ->whereIn('current_network_node_id', $nodeIds)
                ->orWhereIn('current_infrastructure_slot_id', $nodeIds)
                ->orWhereIn('current_infrastructure_port_id', $nodeIds)
                ->orWhere(fn ($direct) => $direct
                    ->whereNull('current_network_node_id')
                    ->whereNull('current_infrastructure_slot_id')
                    ->whereNull('current_infrastructure_port_id')
                    ->where(fn ($at) => $at->where('current_infrastructure_pop_id', $pop->id)
                        ->orWhere('current_mini_pop_id', $pop->id))))
            ->orderBy('serial_number')
            ->get();
        foreach ($serials as $serial) {
            $nodeId = $serial->current_infrastructure_port_id ?? $serial->current_infrastructure_slot_id ?? $serial->current_network_node_id;
            $rows->push(['owner' => $nodeId !== null ? $owner->get($nodeId) : 0, 'item' => $serial->item, 'qty' => 1.0, 'serial' => $serial->serial_number]);
        }

        // Meter ruas kabel milik kabelnya, bukan lokasi Region.
        $balances = InfrastructureBalance::query()->with('item')->where('qty', '>', 0)
            ->whereNull('infrastructure_cable_id')
            ->where(fn ($query) => $query
                ->whereIn('network_node_id', $nodeIds)
                ->orWhereIn('infrastructure_slot_id', $nodeIds)
                ->orWhereIn('infrastructure_port_id', $nodeIds)
                ->orWhere(fn ($direct) => $direct
                    ->whereNull('network_node_id')
                    ->whereNull('infrastructure_slot_id')
                    ->whereNull('infrastructure_port_id')
                    ->where('pop_id', $pop->id)))
            ->get();
        foreach ($balances as $balance) {
            $nodeId = $balance->infrastructure_port_id ?? $balance->infrastructure_slot_id ?? $balance->network_node_id;
            $rows->push(['owner' => $nodeId !== null ? $owner->get($nodeId) : 0, 'item' => $balance->item, 'qty' => (float) $balance->qty, 'serial' => null]);
        }

        $devicesById = $devices->keyBy('id');

        return $rows->groupBy('owner')
            ->sortKeys()
            ->map(fn (Collection $group, int $ownerId): array => [
                'label' => $ownerId === 0 ? 'Langsung di Region' : $devicesById[$ownerId]->code,
                'node' => $devicesById->get($ownerId),
                'items' => $group->groupBy(fn (array $row) => $row['item']?->id ?? 0)
                    ->map(fn (Collection $sameItem): array => [
                        'name' => $sameItem->first()['item']?->name ?: 'Barang tanpa nama',
                        'unit' => $sameItem->first()['item']?->unit,
                        'qty' => (float) $sameItem->sum('qty'),
                        'serials' => $sameItem->pluck('serial')->filter()->values()->all(),
                    ])
                    ->sortBy('name')
                    ->values(),
            ])
            ->values();
    }
}
