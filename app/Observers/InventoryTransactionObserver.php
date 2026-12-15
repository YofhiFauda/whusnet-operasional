<?php

namespace App\Observers;

use App\Models\InventoryTransaction;
use App\Support\InventoryLedgerClock;
use InvalidArgumentException;
use LogicException;

/**
 * Menegakkan append-only di `inventory_transactions` — ledger ini SATU-SATUNYA
 * sumber histori inventory (§25 warehouse_inventory_asset_traceability_analysis.md).
 * Baris yang sudah tercatat tidak boleh diubah/dihapus siapa pun, TERMASUK
 * owner — salah catat dilawan baris koreksi baru (`ADJUSTMENT`), bukan edit
 * baris lama (§6 docs/plan/warehouse/kontrol-anti-manipulasi.md).
 *
 * BATASAN yang sadar diakui, bukan disembunyikan: guard ini menangkap
 * `$transaction->update()`/`->delete()` (jalur normal Eloquent lewat Service),
 * TAPI TIDAK menangkap bulk update lewat query builder
 * (`InventoryTransaction::where(...)->update()`) atau raw SQL
 * (`DB::table('inventory_transactions')->update()`) — Eloquent events tidak
 * pernah terpicu buat dua jalur itu. Sama persis batasan `PaymentObserver`
 * (guard di `creating()`, bukan constraint DB). Jangan pernah menulis Service
 * yang manggil `InventoryTransaction::query()->update(...)` — kalau ada
 * kebutuhan begitu, itu tanda arsitekturnya salah, bukan alasan buat nulis
 * query builder buat "lewatin" guard ini.
 */
class InventoryTransactionObserver
{
    /**
     * `recorded_at` = waktu input asli, SELALU sekarang — termasuk saat
     * `created_at` dimundurkan lewat Tanggal Transaksi (InventoryLedgerClock).
     * Tanpa kolom ini, entri susulan tak bisa dibedakan dari transaksi yang
     * memang diketik pada tanggal itu.
     *
     * Guard kronologi hanya untuk SN & roll: satu barang fisik punya urutan
     * mutasi yang jelas, jadi tanggal mundur yang mendahului mutasi terakhirnya
     * pasti salah (mis. SN diterima hari ini tapi "diserahkan" kemarin) dan
     * bikin riwayat SN terbalik. Barang quantity tidak dijaga — stok lot
     * bercampur, tak ada "mutasi terakhir" per unit yang bisa dibandingkan.
     */
    public function creating(InventoryTransaction $transaction): void
    {
        $transaction->recorded_at = now();

        $at = InventoryLedgerClock::backdatedTo();
        if ($at === null) {
            return;
        }

        if ($transaction->serial_id !== null
            && InventoryTransaction::where('serial_id', $transaction->serial_id)->where('created_at', '>', $at)->exists()) {
            throw new InvalidArgumentException(
                "Tanggal transaksi {$at->format('d/m/Y')} lebih awal dari mutasi terakhir SN {$transaction->serial?->serial_number}. "
                .'Pilih tanggal yang sama atau setelah mutasi terakhirnya (cek Riwayat SN).'
            );
        }

        if ($transaction->roll_id !== null
            && InventoryTransaction::where('roll_id', $transaction->roll_id)->where('created_at', '>', $at)->exists()) {
            throw new InvalidArgumentException(
                "Tanggal transaksi {$at->format('d/m/Y')} lebih awal dari mutasi terakhir roll {$transaction->roll?->roll_code}. "
                .'Pilih tanggal yang sama atau setelah mutasi terakhirnya.'
            );
        }

        $transaction->created_at = $at;
    }

    public function updating(InventoryTransaction $transaction): void
    {
        throw new LogicException(
            'inventory_transactions itu ledger append-only — baris yang sudah tercatat tidak boleh diubah. '
            .'Salah catat? Buat baris ADJUSTMENT baru yang mengoreksi, jangan edit baris lama.'
        );
    }

    public function deleting(InventoryTransaction $transaction): void
    {
        throw new LogicException(
            'inventory_transactions itu ledger append-only — baris yang sudah tercatat tidak boleh dihapus, '
            .'termasuk oleh owner. Ini berlaku permanen, bukan cuma sampai baris ini diverifikasi benar.'
        );
    }
}
