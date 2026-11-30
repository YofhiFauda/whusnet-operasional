<?php

use App\Enums\TrackingType;
use App\Models\InfrastructureBalance;
use App\Services\InfrastructureBalanceLedgerService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * B1 + unique key analisa penyederhanaan infrastruktur skala 10k
 * (keputusan user 2026-11-25):
 *
 * 1. `location_key` ("port:12"/"slot:7"/"node:3"/"pop:2") — unique key di
 *    atas empat kolom lokasi nullable tidak menolak dobel (NULL ≠ NULL), jadi
 *    lokasi dirangkum ke satu kolom NOT NULL.
 * 2. Baris dobel (item, lot, lokasi) yang sama DIGABUNG: qty dijumlah ke baris
 *    id terkecil, sisanya dihapus. Dobel lahir dari `first() ?? create()`
 *    yang balapan — tiap baris menampung sebagian mutasi, jadi jumlahnya =
 *    saldo sebenarnya. Jumlah baris yang digabung dicatat di log.
 * 3. Saldo KABEL diisi dari ledger (sebelumnya §16.4 #2: kabel tanpa saldo
 *    lokasi). Untuk barang bertipe roll, saldo = hasil ledger (ledger sumber
 *    kebenaran); baris kabel lama yang tidak punya padanan ledger diset 0,
 *    tidak dihapus.
 * 4. Unique `(item_id, lot_no, location_key)`.
 *
 * Rollback hanya membuang kolom + unique key; saldo kabel hasil backfill
 * dibiarkan (tetap angka yang benar, dan kode lama membaca `qty > 0` saja).
 */
return new class extends Migration
{
    public function up(): void
    {
        // `location_key` sempat berhasil ditambahkan di percobaan migrate
        // sebelumnya yang gagal di tengah jalan (DDL MySQL tidak transaksional),
        // tapi baris migrations-nya tidak pernah tercatat — Laravel menganggap
        // migration ini belum jalan sama sekali dan mengulang dari atas, meledak
        // "Duplicate column name". Guard ini membiarkan sisa up() (backfill,
        // dedup, saldo kabel, unique index) tetap jalan sampai selesai — semuanya
        // idempotent (recompute/upsert), jadi aman diulang dari titik manapun ia
        // berhenti sebelumnya.
        if (! Schema::hasColumn('infrastructure_balances', 'location_key')) {
            Schema::table('infrastructure_balances', function (Blueprint $table): void {
                $table->string('location_key', 40)->default('')->after('infrastructure_port_id');
            });
        }

        DB::table('infrastructure_balances')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('infrastructure_balances')->where('id', $row->id)->update([
                    'location_key' => InfrastructureBalance::locationKeyFor((array) $row),
                ]);
            }
        });

        $merged = 0;
        $duplicates = DB::table('infrastructure_balances')
            ->select('item_id', 'lot_no', 'location_key')
            ->groupBy('item_id', 'lot_no', 'location_key')
            ->havingRaw('COUNT(*) > 1')
            ->get();
        foreach ($duplicates as $group) {
            $rows = DB::table('infrastructure_balances')
                ->where('item_id', $group->item_id)->where('lot_no', $group->lot_no)->where('location_key', $group->location_key)
                ->orderBy('id')->get(['id', 'qty']);
            $units = $rows->sum(fn (object $row): int => (int) round((float) $row->qty * 100));
            DB::table('infrastructure_balances')->where('id', $rows->first()->id)->update(['qty' => $units / 100, 'updated_at' => now()]);
            DB::table('infrastructure_balances')->whereIn('id', $rows->skip(1)->pluck('id'))->delete();
            $merged += $rows->count() - 1;
        }

        $rollItemIds = DB::table('items')->where('tracking_type', TrackingType::ROLL->value)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $cable = array_filter(
            app(InfrastructureBalanceLedgerService::class)->ledgerBalances(),
            fn (array $balance): bool => $balance['is_roll'] || in_array($balance['item_id'], $rollItemIds, true),
        );
        $touched = [];
        foreach ($cable as $balance) {
            $where = ['item_id' => $balance['item_id'], 'lot_no' => $balance['lot_no'], 'location_key' => $balance['location_key']];
            $qty = max(0, $balance['units']) / 100;
            $existing = DB::table('infrastructure_balances')->where($where)->value('id');
            if ($existing !== null) {
                DB::table('infrastructure_balances')->where('id', $existing)->update(['qty' => $qty, 'updated_at' => now()]);
                $touched[] = (int) $existing;
            } elseif ($qty > 0) {
                $touched[] = (int) DB::table('infrastructure_balances')->insertGetId([
                    ...$where, ...$balance['columns'], 'qty' => $qty, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        $zeroed = $rollItemIds === [] ? 0 : DB::table('infrastructure_balances')
            ->whereIn('item_id', $rollItemIds)
            ->whereNotIn('id', $touched === [] ? [0] : $touched)
            ->where('qty', '>', 0)
            ->update(['qty' => 0, 'updated_at' => now()]);

        if (! Schema::hasIndex('infrastructure_balances', 'infra_balances_item_lot_location_unique')) {
            Schema::table('infrastructure_balances', function (Blueprint $table): void {
                $table->unique(['item_id', 'lot_no', 'location_key'], 'infra_balances_item_lot_location_unique');
            });
        }

        if ($merged > 0 || $zeroed > 0 || $touched !== []) {
            Log::info('infrastructure_balances: location_key + saldo kabel (B1)', [
                'duplicate_rows_merged' => $merged,
                'cable_balances_written' => count($touched),
                'cable_balances_without_ledger_zeroed' => $zeroed,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('infrastructure_balances', function (Blueprint $table): void {
            $table->dropUnique('infra_balances_item_lot_location_unique');
            $table->dropColumn('location_key');
        });
    }
};
