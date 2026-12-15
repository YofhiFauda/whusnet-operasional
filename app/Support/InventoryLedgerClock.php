<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Closure;

/**
 * Tanggal Transaksi opsional di Barang Masuk, Transfer & Serah Teknisi
 * (2026-12-15). Satu aksi gudang menulis banyak baris ledger lewat banyak
 * method privat (per SN, per roll, per lot) — meneruskan parameter tanggal ke
 * setiap `InventoryTransaction::create()` berarti menyentuh belasan tanda
 * tangan method yang juga dipakai jalur lain. Kelas ini memberi "jam ledger"
 * yang berlaku HANYA selama callback `during()` berjalan;
 * `InventoryTransactionObserver::creating()` membacanya untuk `created_at`.
 *
 * Kenapa 23:59:59 untuk tanggal lampau, bukan jam saat input: entri susulan
 * harus tampil SETELAH semua transaksi asli hari itu (riwayat SN tidak boleh
 * menunjukkan "diserahkan" sebelum "diterima" di hari yang sama), dan tetap
 * masuk Laporan Stok per Tanggal untuk hari itu.
 *
 * Wajib dipulihkan lewat `finally` — state statis yang bocor akan membuat
 * transaksi berikutnya di proses yang sama (queue worker, test) ikut
 * dimundurkan diam-diam.
 */
final class InventoryLedgerClock
{
    private static ?CarbonImmutable $backdatedTo = null;

    /**
     * Tanggal dari form (Y-m-d) → momen ledger. Kosong atau hari ini = null
     * (pakai waktu input apa adanya); tanggal lampau = 23:59:59 hari itu.
     */
    public static function fromInput(?string $date): ?CarbonImmutable
    {
        if ($date === null || $date === '') {
            return null;
        }

        $day = CarbonImmutable::createFromFormat('Y-m-d', $date)->startOfDay();

        return $day->isSameDay(now()) ? null : $day->setTime(23, 59, 59);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function during(?CarbonImmutable $at, Closure $callback): mixed
    {
        $previous = self::$backdatedTo;
        self::$backdatedTo = $at;

        try {
            return $callback();
        } finally {
            self::$backdatedTo = $previous;
        }
    }

    /** Momen mundur yang sedang berlaku, null = tidak ada (pakai waktu sekarang). */
    public static function backdatedTo(): ?CarbonImmutable
    {
        return self::$backdatedTo;
    }

    /** Waktu kejadian untuk baris yang sedang dibuat: momen mundur atau sekarang. */
    public static function now(): CarbonImmutable
    {
        return self::$backdatedTo ?? CarbonImmutable::now();
    }
}
