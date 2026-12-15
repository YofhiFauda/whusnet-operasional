<?php

namespace App\Helpers;

use App\Models\InventoryTransaction;
use Carbon\Carbon;

class FormatHelper
{
    /**
     * Samarkan nama pelanggan buat halaman publik tanpa auth (QR §6.1
     * langkah 1 — "MASUDAH Y****** F*****"). Kata pertama tetap utuh (biar
     * pelanggan yakin ini kartunya), kata berikutnya cuma huruf pertama +
     * jumlah bintang TETAP (bukan mengikuti panjang asli) — panjang kata
     * asli sendiri juga informasi yang gak perlu bocor ke siapa pun yang
     * motret stikernya.
     */
    public static function maskName(?string $fullName): string
    {
        $words = array_values(array_filter(explode(' ', trim((string) $fullName))));

        if ($words === []) {
            return '';
        }

        $masked = [strtoupper($words[0])];

        for ($i = 1; $i < count($words); $i++) {
            $masked[] = mb_strtoupper(mb_substr($words[$i], 0, 1)).'*****';
        }

        return implode(' ', $masked);
    }

    /**
     * Format a number to Indonesian Rupiah (Rp).
     *
     * @param  float|int|string|null  $amount
     */
    public static function rupiah($amount, bool $showDecimal = false): string
    {
        if ($amount === null || $amount === '') {
            return 'Rp 0';
        }

        $decimals = $showDecimal ? 2 : 0;

        return 'Rp '.number_format((float) $amount, $decimals, ',', '.');
    }

    /**
     * Nilai awal untuk input bermasking `data-rupiah` — TANPA prefiks "Rp".
     *
     * Sen dipertahankan kalau ada (`150000.5` → `150.000,50`) dan dibuang
     * kalau nol (`150000` → `150.000`). Membulatkan tanpa syarat seperti
     * `number_format($v, 0, ...)` terlihat rapi tapi mengubah nominalnya:
     * sisa tagihan 150.000,50 tampil 150.001 lalu ditolak validasi "melebihi
     * sisa tagihan" — baris yang tidak disentuh siapa pun jadi tak bisa
     * dibayar. Di form setoran akibatnya lebih jauh lagi: uang fisik yang
     * benar terkirim dibulatkan, setoran ditandai SELISIH, dan kolektor
     * ditagih uang yang sudah dia serahkan.
     *
     * @param  float|int|string|null  $amount
     */
    public static function rupiahInput($amount): string
    {
        $nilai = (float) ($amount ?? 0);
        $adaSen = round(fmod(abs($nilai) * 100, 100)) > 0;

        return number_format($nilai, $adaSen ? 2 : 0, ',', '.');
    }

    /**
     * Format tampilan baku DD/MM/YYYY (e.g. 16/06/2026 or Selasa, 16/06/2026) —
     * keputusan user 2026-12-15 (ADHOC-381); dulu "16 Juni 2026".
     *
     * @param  string|\DateTime|Carbon|null  $date
     */
    public static function tanggal($date, bool $withDay = false): string
    {
        if (empty($date)) {
            return '-';
        }

        try {
            $carbon = Carbon::parse($date)->locale('id');
            $format = $withDay ? 'l, d/m/Y' : 'd/m/Y';

            return $carbon->translatedFormat($format);
        } catch (\Exception $e) {
            return $date;
        }
    }

    /**
     * Format time to Indonesian Format (e.g. 09:55 WIB).
     *
     * @param  string|\DateTime|Carbon|null  $time
     */
    public static function jam($time, bool $withWib = true): string
    {
        if (empty($time)) {
            return '-';
        }

        try {
            $carbon = Carbon::parse($time)->locale('id');
            $formatted = $carbon->translatedFormat('H:i');

            return $withWib ? $formatted.' WIB' : $formatted;
        } catch (\Exception $e) {
            return $time;
        }
    }

    /**
     * Format tampilan baku (e.g. 16/06/2026 09:55) — ADHOC-381; dulu
     * "16 Juni 2026 09:55 WIB".
     *
     * @param  string|\DateTime|Carbon|null  $datetime
     */
    public static function datetime($datetime, bool $withDay = false): string
    {
        if (empty($datetime)) {
            return '-';
        }

        try {
            $carbon = Carbon::parse($datetime)->locale('id');
            $dateFormat = $withDay ? 'l, d/m/Y' : 'd/m/Y';

            return $carbon->translatedFormat($dateFormat.' H:i');
        } catch (\Exception $e) {
            return $datetime;
        }
    }

    /**
     * Tampilkan qty ledger dengan info Pack kalau staf entry pakai Pack
     * (`entered_pack_qty` terisi — snapshot audit, lihat migration
     * `add_entered_pack_qty_to_inventory_transactions_table`). `qty` (pcs)
     * TETAP satu-satunya sumber kebenaran — method ini cuma menampilkan
     * ulang angka yang sudah diketik staf, bukan menghitung ulang konversi
     * Pack→pcs dari `item->pack_size`.
     */
    public static function qtyWithPack(InventoryTransaction $line): string
    {
        if ($line->entered_pack_qty !== null) {
            return self::trimDecimal((float) $line->entered_pack_qty).' Pack ('.self::trimDecimal((float) $line->qty).' pcs)';
        }

        return self::trimDecimal((float) $line->qty).' '.$line->item->unit;
    }

    /**
     * Cap angka badge notifikasi/counter supaya gak bikin layout pecah
     * (badge bulat kecil cuma didesain buat 1-3 digit). `999` tetap "999",
     * lebih dari itu jadi "999+".
     */
    public static function badgeCount(int $count): string
    {
        return $count > 999 ? '999+' : (string) $count;
    }

    /**
     * Angka tampilan tanpa nol desimal (`1000.00` → `1.000`, `12.50` → `12,5`).
     * Dipakai untuk panjang kabel/roll — kolom `decimal:2` kalau dicetak
     * mentah jadi "sisa 1000.00 m" yang membingungkan teknisi.
     */
    public static function angka(float|int|string|null $value): string
    {
        return self::trimDecimal((float) $value);
    }

    /**
     * Nilai awal `<input type="number">` dari kolom `decimal` — bentuk mesin
     * (titik desimal) TANPA nol ekor: `1000.00` → `1000`, `12.50` → `12.5`.
     *
     * Kolom decimal di-cast Eloquent jadi string "1000.00"; dikirim mentah,
     * browser berlocale Indonesia menampilkannya "1000,00" (laporan user
     * 2026-12-01, Master Barang "Panjang per Roll"). Sengaja string, bukan
     * number_format(): input number wajib titik desimal tanpa pemisah ribuan,
     * dan presisi asli (mis. koordinat 7 desimal) tidak boleh terpotong.
     *
     * @param  float|int|string|null  $value
     */
    public static function inputAngka($value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $teks = trim((string) $value);
        if (! str_contains($teks, '.')) {
            return $teks;
        }

        $teks = rtrim(rtrim($teks, '0'), '.');

        // "0.00" → "" dan "-0.00" → "-0" setelah rtrim — nol tetap "0".
        return in_array($teks, ['', '-', '-0'], true) ? '0' : $teks;
    }

    /**
     * Format angka Indonesia (koma desimal) lalu buang nol desimal yang
     * tidak berarti (`100.00` → `100`, `7.50` → `7,5`) — pola yang sudah
     * dipakai berulang di view-view Gudang (`rtrim(rtrim(number_format(...),
     * '0'), ',')`), disatukan di sini supaya tampilan qty konsisten.
     */
    private static function trimDecimal(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }
}
