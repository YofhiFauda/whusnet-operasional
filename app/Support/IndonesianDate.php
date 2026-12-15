<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class IndonesianDate
{
    private const TIMEZONE = 'Asia/Jakarta';

    /**
     * Sejak ADHOC-381 sama dengan tanggal() ("23/12/2026"); dulu "23 Desember 2026".
     */
    public static function date(CarbonInterface|string|null $date): string
    {
        if (! $date) {
            return '-';
        }

        return self::tanggal($date);
    }

    /**
     * Sejak ADHOC-381 sama dengan tanggalJam() ("23/12/2026 14:30"); dulu
     * "23 Desember 2026, 14.30 WIB". Dipertahankan supaya ±80 pemanggil lama
     * ikut seragam tanpa disentuh satu per satu.
     */
    public static function dateTime(CarbonInterface|string|null $date): string
    {
        if (! $date) {
            return '-';
        }

        return self::tanggalJam($date);
    }

    public static function time(CarbonInterface|string|null $date): string
    {
        if (! $date) {
            return '-';
        }

        return self::carbon($date)->format('H.i').' WIB';
    }

    /**
     * Tanggal + jam sampai detik (format kolon HH:MM:SS), dipakai di tabel
     * ringkasan workflow tempat presisi detik matter (perbandingan timestamp
     * legacy antar tahap yang jaraknya cuma hitungan detik).
     */
    public static function dateTimeWithSeconds(CarbonInterface|string|null $date): string
    {
        if (! $date) {
            return '-';
        }

        return self::carbon($date)->format('d/m/Y H:i:s');
    }

    /**
     * Format tampilan baku "23/12/2026" (keputusan user 2026-12-15, ADHOC-381).
     *
     * KHUSUS teks yang dibaca manusia. Jangan dipakai untuk `value`/`min`/`max`
     * input date, `@js(...)`, query string, atau kolom DB — browser & parser
     * di controller hanya menerima Y-m-d; mengisinya dengan format ini bikin
     * input kosong / filter error.
     */
    public static function tanggal(CarbonInterface|string|null $date): string
    {
        if (! $date) {
            return '-';
        }

        return self::carbon($date)->format('d/m/Y');
    }

    /**
     * Format tampilan baku "23/12/2026 14:30" (WIB). Lihat catatan tanggal().
     */
    public static function tanggalJam(CarbonInterface|string|null $date): string
    {
        if (! $date) {
            return '-';
        }

        return self::carbon($date)->format('d/m/Y H:i');
    }

    /**
     * Periode tagihan "2026-12" → "12/2026" untuk tampilan.
     *
     * `billing_period` di DB SENGAJA tetap "Y-m": unique index anti-dobel,
     * whereBetween dashboard, scopePiutang() (periode < bulan berjalan) dan
     * BookPeriod membandingkannya sebagai string — urutan itu cuma benar
     * kalau tahun di depan ("12/2026" > "01/2027" secara string).
     */
    public static function periode(?string $period): string
    {
        if (! $period) {
            return '-';
        }

        // Bukan "YYYY-MM" valid (teks bebas/legacy) → tampil apa adanya.
        // createFromFormat melempar exception untuk input ganjil; helper
        // tampilan tidak boleh bikin halaman 500.
        if (! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period, $m)) {
            return $period;
        }

        return $m[2].'/'.$m[1];
    }

    private static function carbon(CarbonInterface|string $date): CarbonInterface
    {
        if ($date instanceof CarbonInterface) {
            return $date->copy()->timezone(self::TIMEZONE)->locale('id');
        }

        return Carbon::parse($date, self::TIMEZONE)->locale('id');
    }
}
