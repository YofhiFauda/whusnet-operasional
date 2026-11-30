<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADHOC-326 §3.3 + §3.7:
 *
 * 1. FK kabel di tabel yang membawa pekerjaan/meter kabel:
 *    - `fop_tasks.scope_infrastructure_cable_id` — FOP menjadwalkan ke kabel;
 *    - `task_infrastructure_actions.infrastructure_cable_id` — laporan per kabel;
 *    - `inventory_transactions.infrastructure_cable_id` — meter roll per kabel (ledger);
 *    - `infrastructure_balances.infrastructure_cable_id` — kabel = LOKASI saldo
 *      sendiri (`location_key = cable:{id}`). Meter milik kabel, bukan node
 *      ujung (konfirmasi user #2) — kalau ditulis ke node juga, terhitung dua kali.
 *
 * 2. Kolom "Ujung sambungan" `task_infrastructure_actions.end_from_*`/`end_to_*`
 *    DIHAPUS (konfirmasi user #5) — ujung kini milik master kabel. Dicek
 *    2026-11-25: 0 baris berisi. Migrasi MENOLAK jalan bila ternyata ada isi,
 *    supaya data lapangan tidak hilang diam-diam; kalau itu terjadi, data
 *    harus dipindah ke master kabel dulu.
 */
return new class extends Migration
{
    /** @var list<string> */
    public const END_COLUMNS = [
        'end_from_pop_id', 'end_from_network_node_id', 'end_from_infrastructure_port_id',
        'end_to_pop_id', 'end_to_network_node_id', 'end_to_infrastructure_port_id',
    ];

    public function up(): void
    {
        $present = array_values(array_filter(self::END_COLUMNS, fn (string $column): bool => Schema::hasColumn('task_infrastructure_actions', $column)));
        if ($present !== []) {
            $filled = DB::table('task_infrastructure_actions')
                ->where(function ($query) use ($present): void {
                    foreach ($present as $column) {
                        $query->orWhereNotNull($column);
                    }
                })->count();
            if ($filled > 0) {
                throw new RuntimeException("Ada {$filled} aksi laporan yang masih berisi ujung sambungan lama. Pindahkan ke Master Kabel dulu sebelum kolom dihapus (ADHOC-326).");
            }
        }

        Schema::table('fop_tasks', function (Blueprint $table): void {
            $table->foreignId('scope_infrastructure_cable_id')->nullable()->constrained('infrastructure_cables')->restrictOnDelete();
        });
        Schema::table('task_infrastructure_actions', function (Blueprint $table): void {
            $table->foreignId('infrastructure_cable_id')->nullable()->constrained('infrastructure_cables')->restrictOnDelete();
        });
        Schema::table('inventory_transactions', function (Blueprint $table): void {
            $table->foreignId('infrastructure_cable_id')->nullable()->constrained('infrastructure_cables')->restrictOnDelete();
        });
        Schema::table('infrastructure_balances', function (Blueprint $table): void {
            $table->foreignId('infrastructure_cable_id')->nullable()->after('infrastructure_port_id')->constrained('infrastructure_cables')->restrictOnDelete();
        });

        if ($present === []) {
            return;
        }

        $foreignKeys = collect(Schema::getForeignKeys('task_infrastructure_actions'));
        Schema::table('task_infrastructure_actions', function (Blueprint $table) use ($present, $foreignKeys): void {
            foreach ($present as $column) {
                $foreign = $foreignKeys->first(fn (array $key): bool => $key['columns'] === [$column]);
                if ($foreign === null) {
                    continue;
                }
                if (($foreign['name'] ?? '') !== '') {
                    $table->dropForeign($foreign['name']);
                } else {
                    $table->dropForeign([$column]);
                }
            }
        });
        Schema::table('task_infrastructure_actions', function (Blueprint $table) use ($present): void {
            $table->dropColumn($present);
        });
    }

    /**
     * Rollback memasang balik kolom ujung (kosong) dan membuang FK kabel.
     * Data ujung tidak bisa dikembalikan — memang tidak ada saat drop.
     */
    public function down(): void
    {
        Schema::table('task_infrastructure_actions', function (Blueprint $table): void {
            $table->foreignId('end_from_pop_id')->nullable()->constrained('pops')->restrictOnDelete();
            $table->foreignId('end_from_network_node_id')->nullable()->constrained('network_nodes')->restrictOnDelete();
            $table->foreignId('end_from_infrastructure_port_id')->nullable()->constrained('network_nodes', indexName: 'tia_end_from_port_foreign')->restrictOnDelete();
            $table->foreignId('end_to_pop_id')->nullable()->constrained('pops')->restrictOnDelete();
            $table->foreignId('end_to_network_node_id')->nullable()->constrained('network_nodes')->restrictOnDelete();
            $table->foreignId('end_to_infrastructure_port_id')->nullable()->constrained('network_nodes', indexName: 'tia_end_to_port_foreign')->restrictOnDelete();
        });

        foreach (['infrastructure_balances', 'inventory_transactions', 'task_infrastructure_actions'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('infrastructure_cable_id');
            });
        }
        Schema::table('fop_tasks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('scope_infrastructure_cable_id');
        });
    }
};
