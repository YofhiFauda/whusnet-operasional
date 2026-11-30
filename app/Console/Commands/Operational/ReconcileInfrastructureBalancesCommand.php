<?php

namespace App\Console\Commands\Operational;

use App\Services\InfrastructureBalanceLedgerService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('infrastructure:reconcile-balances')]
#[Description('Bandingkan saldo barang terpasang (infrastructure_balances, qty + kabel) dengan saldo hasil hitung ulang ledger; bukti disimpan di infrastructure_reconciliation_runs (kind=balance). Hanya membaca — selisih diputuskan operator.')]
class ReconcileInfrastructureBalancesCommand extends Command
{
    public function handle(InfrastructureBalanceLedgerService $ledger): int
    {
        $run = $ledger->reconcile();
        $count = $run->diff['count'];

        $this->line("Ledger: {$run->legacy_metrics['rows']} baris, saldo: {$run->projection_metrics['rows']} baris. Selisih: {$count}.");
        if ($count > 0) {
            $this->table(
                ['item_id', 'lot', 'lokasi', 'ledger', 'saldo'],
                array_map(fn (array $row): array => [$row['item_id'], $row['lot_no'] ?: '-', $row['location_key'], $row['ledger_qty'], $row['projection_qty']], array_slice($run->diff['rows'], 0, 50)),
            );
        }
        $this->line("Run #{$run->id} ({$run->run_key}).");

        return $count === 0 ? self::SUCCESS : self::FAILURE;
    }
}
