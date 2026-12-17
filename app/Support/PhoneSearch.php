<?php

namespace App\Support;

/**
 * Inti nomor HP untuk pencarian `primary_phone LIKE '%inti%'`.
 *
 * Kenapa perlu: HP pelanggan TIDAK dinormalisasi saat disimpan. Data migrasi
 * legacy mayoritas `62812…` (2.542 baris dev, 2026-12-16), input baru boleh
 * `0812…`/`+62812…`, sebagian legacy malah `812…`. Staf mengetik `0812…` seperti
 * di WhatsApp. Tanpa inti, `LIKE '%0812…%'` tidak pernah cocok dengan `62812…`
 * dan pelanggan dianggap "tidak ada".
 *
 * Inti = nomor tanpa awalan negara/nol (`812…`). Bagian ini sama di semua format
 * tersimpan, jadi pencarian lintas format jalan TANPA mengubah data. Normalisasi
 * data tersimpan sengaja TIDAK dilakukan (keputusan user 2026-12-16; dampak ke
 * portal pelanggan/`verifyLegacyPhoneSuffix`, WA, dan import).
 *
 * Rancangan: docs/plan/rancangan-algoritma-bantu-risiko-rendah.md §2.
 */
final class PhoneSearch
{
    /**
     * Di bawah panjang ini inti dianggap terlalu pendek: `0812` → `812` akan
     * cocok dengan ribuan nomor. Pemanggil kembali ke perilaku lama (term asli).
     */
    private const MIN_CORE_LENGTH = 6;

    public static function core(string $term): ?string
    {
        $compact = str_replace([' ', '-', '.', '(', ')'], '', trim($term));

        if (! preg_match('/^\+?\d+$/', $compact)) {
            return null;
        }

        $digits = ltrim($compact, '+');

        // Satu kali saja dan hanya di depan: '62' di tengah nomor adalah digit biasa.
        if (str_starts_with($digits, '62')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return strlen($digits) >= self::MIN_CORE_LENGTH ? $digits : null;
    }
}
