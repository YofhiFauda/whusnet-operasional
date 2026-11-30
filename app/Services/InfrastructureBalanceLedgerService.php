<?php

namespace App\Services;

use App\Enums\InventoryTransactionType;
use App\Models\InfrastructureBalance;
use App\Models\InfrastructureReconciliationRun;
use App\Models\InventoryTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Saldo barang terpasang (qty non-kabel + kabel) yang DIHITUNG ULANG dari
 * ledger `inventory_transactions` — pembanding untuk proyeksi
 * `infrastructure_balances` (B1 analisa skala 10k). Dipakai dua tempat:
 * backfill saldo kabel saat migrasi B1 dan `infrastructure:reconcile-balances`.
 *
 * Bukan jalur baca halaman: halaman membaca `infrastructure_balances`
 * (satu query terpaginasi). Ini menjumlah SELURUH ledger, jadi hanya untuk
 * migrasi/command.
 *
 * Gerakan yang dihitung (baris tanpa `serial_id` — SN punya status sendiri):
 *
 *   + DEPLOY                                       (lokasi `to_*`) — termasuk DEPLOY koreksi roll pengganti
 *   + ADJUSTMENT `infra_record_correction` qty > 0 (lokasi `to_*`)
 *   + ADJUSTMENT `infra_record_correction` qty < 0 (lokasi `from_*`, qty sudah negatif)
 *   − RETRIEVE_INFRA                               (lokasi `from_*`)
 *
 * Lot: kabel (`roll_id` terisi) = `lot_no` (kode roll); qty non-kabel = ''
 * (lot custody cuma relevan untuk harga di ledger, sama dengan
 * `InventoryService::deployQuantityAt()`).
 */
class InfrastructureBalanceLedgerService
{
    /**
     * Saldo hasil ledger per (item, lot, lokasi), dalam satuan sen (int) supaya
     * jumlah desimal tidak menyisakan residu float. Baris bersaldo nol ikut
     * (penting untuk rekonsiliasi: proyeksi > 0 vs ledger 0 = selisih).
     *
     * @return array<string, array{item_id: int, lot_no: string, is_roll: bool, columns: array{network_node_id: ?int, pop_id: ?int, infrastructure_slot_id: ?int, infrastructure_port_id: ?int}, location_key: string, units: int}>
     */
    public function ledgerBalances(): array
    {
        $movements = [
            ['to', 1, fn ($query) => $query->where('type', InventoryTransactionType::DEPLOY->value)],
            ['to', 1, fn ($query) => $query->where('type', InventoryTransactionType::ADJUSTMENT->value)
                ->where('reason', 'infra_record_correction')->where('qty', '>', 0)],
            ['from', 1, fn ($query) => $query->where('type', InventoryTransactionType::ADJUSTMENT->value)
                ->where('reason', 'infra_record_correction')->where('qty', '<', 0)],
            ['from', -1, fn ($query) => $query->where('type', InventoryTransactionType::RETRIEVE_INFRA->value)],
        ];

        $balances = [];
        foreach ($movements as [$direction, $sign, $filter]) {
            $columns = ['infrastructure_port_id', 'infrastructure_slot_id', 'network_node_id', 'mini_pop_id', 'infrastructure_pop_id', 'pop_id'];
            $grouped = InventoryTransaction::query()
                ->whereNull('serial_id')
                ->tap($filter)
                ->select('item_id')
                ->selectRaw('CASE WHEN roll_id IS NULL THEN 0 ELSE 1 END as is_roll')
                ->selectRaw("CASE WHEN roll_id IS NULL THEN '' ELSE COALESCE(lot_no, '') END as balance_lot")
                ->addSelect(array_map(fn (string $column): string => "{$direction}_{$column} as {$column}", $columns))
                ->addSelect('infrastructure_cable_id')
                ->selectRaw('SUM(qty) as total_qty')
                ->groupBy('item_id', DB::raw('CASE WHEN roll_id IS NULL THEN 0 ELSE 1 END'), DB::raw("CASE WHEN roll_id IS NULL THEN '' ELSE COALESCE(lot_no, '') END"))
                ->groupBy(array_map(fn (string $column): string => "{$direction}_{$column}", $columns))
                ->groupBy('infrastructure_cable_id')
                ->toBase()
                ->get();

            foreach ($grouped as $row) {
                $location = $this->balanceColumns($row);
                $key = InfrastructureBalance::locationKeyFor($location);
                if ($key === '') {
                    continue; // tanpa lokasi jaringan — bukan barang terpasang
                }
                $index = $row->item_id.'|'.$row->balance_lot.'|'.$key;
                $balances[$index] ??= [
                    'item_id' => (int) $row->item_id,
                    'lot_no' => (string) $row->balance_lot,
                    'is_roll' => (bool) $row->is_roll,
                    'columns' => $location,
                    'location_key' => $key,
                    'units' => 0,
                ];
                $balances[$index]['units'] += $sign * (int) round((float) $row->total_qty * 100);
            }
        }

        return $balances;
    }

    /**
     * Kolom lokasi ledger → kolom lokasi saldo. Prioritas sama dengan
     * `InfrastructureBalance::locationKeyFor()`; POP/Mini POP jatuh ke
     * `pop_id` (sama dengan `InventoryService::balanceLocationColumns()`).
     * Koreksi/cabut di POP Cabang hanya mengisi `{arah}_pop_id`
     * (`InfrastructureMaterialService::positionOnly()`), jadi `pop_id` ledger
     * jadi cadangan terakhir.
     *
     * Baris ber-`infrastructure_cable_id` (ADHOC-326) = saldo milik kabel;
     * kolom node diabaikan, sama dengan `InventoryService::balanceLocationColumns()`.
     *
     * @return array{network_node_id: ?int, pop_id: ?int, infrastructure_slot_id: ?int, infrastructure_port_id: ?int, infrastructure_cable_id: ?int}
     */
    private function balanceColumns(object $row): array
    {
        $int = fn ($value): ?int => $value === null ? null : (int) $value;
        $cable = $int($row->infrastructure_cable_id ?? null);
        if ($cable !== null) {
            return ['network_node_id' => null, 'pop_id' => null, 'infrastructure_slot_id' => null, 'infrastructure_port_id' => null, 'infrastructure_cable_id' => $cable];
        }
        $port = $int($row->infrastructure_port_id);
        $slot = $port === null ? $int($row->infrastructure_slot_id) : null;
        $node = $port === null && $slot === null ? $int($row->network_node_id) : null;
        $pop = $port === null && $slot === null && $node === null
            ? $int($row->mini_pop_id ?? $row->infrastructure_pop_id ?? $row->pop_id)
            : null;

        return ['network_node_id' => $node, 'pop_id' => $pop, 'infrastructure_slot_id' => $slot, 'infrastructure_port_id' => $port, 'infrastructure_cable_id' => null];
    }

    /**
     * Bandingkan proyeksi `infrastructure_balances` dengan saldo hasil ledger,
     * simpan buktinya ke `infrastructure_reconciliation_runs` (kind `balance`).
     * Hanya membaca dan mencatat — tidak memperbaiki saldo apa pun; selisih
     * diputuskan operator.
     */
    public function reconcile(?int $actorId = null, string $trigger = 'manual'): InfrastructureReconciliationRun
    {
        $ledger = $this->ledgerBalances();

        $projection = [];
        InfrastructureBalance::query()
            ->select('item_id', 'lot_no', 'location_key')
            ->selectRaw('SUM(qty) as total_qty')
            ->groupBy('item_id', 'lot_no', 'location_key')
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$projection): void {
                $projection[$row->item_id.'|'.$row->lot_no.'|'.$row->location_key] = (int) round((float) $row->total_qty * 100);
            });

        $diff = [];
        foreach (array_unique([...array_keys($ledger), ...array_keys($projection)]) as $index) {
            $ledgerUnits = $ledger[$index]['units'] ?? 0;
            $projectionUnits = $projection[$index] ?? 0;
            if ($ledgerUnits !== $projectionUnits) {
                [$itemId, $lotNo, $locationKey] = explode('|', $index, 3);
                $diff[] = [
                    'item_id' => (int) $itemId,
                    'lot_no' => $lotNo,
                    'location_key' => $locationKey,
                    'ledger_qty' => $ledgerUnits / 100,
                    'projection_qty' => $projectionUnits / 100,
                ];
            }
        }

        return InfrastructureReconciliationRun::create([
            'run_key' => (string) Str::uuid(),
            'period' => now()->format('Y-m'),
            'pop_id' => null,
            'legacy_metrics' => ['rows' => count($ledger), 'total_qty' => array_sum(array_column($ledger, 'units')) / 100],
            'projection_metrics' => ['rows' => count($projection), 'total_qty' => array_sum($projection) / 100],
            // Dibatasi supaya satu run dengan data rusak masif tidak menghasilkan JSON raksasa.
            'diff' => ['count' => count($diff), 'rows' => array_slice($diff, 0, 500)],
            'is_zero' => $diff === [],
            'created_by' => $actorId,
            'trigger' => $trigger,
            'kind' => 'balance',
            'observed_at' => now(),
        ]);
    }
}
