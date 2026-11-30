<?php

namespace App\Support;

/**
 * Buang indentasi sumber template Blade sebelum dikompilasi (Blade
 * precompiler, didaftarkan di AppServiceProvider).
 *
 * Kenapa: audit Lighthouse List Pelanggan 2026-11-24 — ±186 KB dari 593 KB
 * HTML halaman itu cuma spasi indentasi template (layout + partial bersarang
 * dalam). Dipangkas SAAT COMPILE, bukan lewat middleware yang memproses
 * output, supaya:
 *   - data pengguna tidak pernah tersentuh — catatan survei/instalasi yang
 *     ditampilkan `whitespace-pre-wrap` tetap utuh dengan indentasinya;
 *   - biaya runtime nol (hasilnya ikut tersimpan di cache view terkompilasi).
 *
 * Aturan konservatif — yang dipangkas HANYA indentasi baris yang diawali:
 * tag (`<`), direktif Blade (`@`), echo (`{{`, `{!!`), penutup tag (`>`,
 * `/>`), atau nama atribut (`class="`, `:foo="`, `@click=`, `x-data=`).
 * Baris teks bebas TIDAK disentuh: bisa jadi isi atribut multi-baris yang
 * spasinya bermakna (teks pesan WhatsApp/clipboard dsb). Newline selalu
 * dipertahankan, jadi komentar `//` dan ASI JavaScript di atribut tetap aman.
 *
 * Blok yang dilewati utuh: <pre>, <textarea>, <script>, <style>, blok
 * verbatim, dan blok php Blade (yang dua terakhir juga sudah diamankan Blade
 * sendiri sebelum precompiler jalan).
 *
 * Perubahan file ini tidak memicu kompilasi ulang view yang sudah di-cache —
 * jalankan `php artisan view:clear` (deploy menjalankan `view:cache` ulang).
 */
class BladeIndentationStripper
{
    private const PATTERN = '/(?<protected><(?<tag>pre|textarea|script|style)\b.*?<\/(?P=tag)\s*>|@verbatim\b.*?@endverbatim\b|@php\b(?!\s*\().*?@endphp\b)'
        .'|\n[ \t]+(?=<|@|\{\{|\{!!|\/?>|[A-Za-z_:@.\-]+(?:=|[ \t]*\r?\n))/is';

    public static function strip(string $template): string
    {
        $result = preg_replace_callback(
            self::PATTERN,
            // Indentasi dipangkas jadi SATU spasi, bukan nol. Wajib: direktif
            // Blade (`@checked`, `@selected`, `@endif`, …) dikompilasi jadi
            // blok PHP, dan PHP menelan satu newline tepat setelah tag penutupnya.
            // Tanpa spasi tersisa, `@checked(…)` + baris atribut berikutnya
            // keluar sebagai `checkeddata-feature-id="8"` — browser membacanya
            // satu atribut aneh, `checked` hilang. Insiden produksi 2026-11-30:
            // Role Matrix tampil kosong semua, Simpan menghapus izin role.
            // Penjaga: AtributCheckedSelectedTidakMenempelSetelahPemangkasanIndentasiTest.
            static fn (array $match): string => ($match['protected'] ?? '') !== '' ? $match[0] : "\n ",
            $template
        );

        // Gagal regex (mis. batas backtrack PCRE) ⇒ pakai template asli,
        // jangan sampai view kosong.
        return $result ?? $template;
    }
}
