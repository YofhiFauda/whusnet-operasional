<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Menormalkan redaman (dBm) yang diketik teknisi jadi angka yang dimengerti
 * validator (`numeric`) dan kolom `decimal(5,2)` initial/actual_attenuation.
 *
 * Teknisi mengetik `-19,5` — koma desimal Indonesia, persis seperti yang
 * tampil di OPM/HP berlocale Indonesia. Dulu field ini divalidasi
 * `string|max:50` lalu dilempar mentah ke kolom decimal: MySQL menolak
 * (`1366 Incorrect decimal value: '-19,5'`), transaksi Aktivasi Pemasangan
 * gagal total, dan teknisi melihat SQL error mentah (uji end-user
 * 2026-12-09). Di jalur lain yang sudah `numeric`, koma ditolak validator
 * walau angkanya benar.
 *
 * Sengaja konservatif seperti RupiahInput — yang tidak dikenali TIDAK
 * ditebak, dikembalikan apa adanya supaya ditolak validator dengan pesan
 * yang menunjuk ketikan asli:
 *
 * | Ketikan        | Hasil     |
 * |----------------|-----------|
 * | `-19,5`        | `-19.5`   |
 * | `-19.5`        | `-19.5`   |
 * | `-19,5 dBm`    | `-19.5`   |
 * | `−19,5` (U+2212 minus) | `-19.5` |
 * | `-19`          | `-19`     |
 * | `abc`, `1,2,3` | apa adanya → ditolak `numeric` |
 */
class RedamanInput
{
    /** Batas kolom `decimal(5,2)` — di luar ini MySQL menolak, jadi validator yang menolak duluan. */
    public const RULE = 'nullable|numeric|between:-999.99,999.99';

    public static function parse(mixed $nilai): mixed
    {
        if (! is_string($nilai)) {
            return $nilai;
        }

        $bersih = str_replace(["\u{00A0}", ' ', "\u{2212}"], ['', '', '-'], trim($nilai));
        $bersih = preg_replace('/dbm$/i', '', $bersih);

        if ($bersih === '') {
            return $nilai;
        }

        if (preg_match('/^[-+]?\d+([.,]\d+)?$/', $bersih)) {
            return str_replace(',', '.', $bersih);
        }

        return $nilai;
    }

    /**
     * Normalkan field redaman yang ADA di request (yang tidak dikirim tetap
     * tidak dikirim — `merge` tidak boleh mengubah "tidak diisi" jadi null).
     *
     * @return array<string, mixed>
     */
    public static function fromRequest(Request $request, string ...$keys): array
    {
        $hasil = [];
        foreach ($keys as $key) {
            if ($request->exists($key)) {
                $hasil[$key] = static::parse($request->input($key));
            }
        }

        return $hasil;
    }
}
