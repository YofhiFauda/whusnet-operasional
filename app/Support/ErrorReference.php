<?php

namespace App\Support;

use Throwable;

/**
 * Kode referensi untuk halaman 500 ("ERR-8F3A2C91").
 *
 * Kode dibuat saat exception DILAPORKAN ke log (konteks exception di
 * bootstrap/app.php), lalu dibaca halaman errors/500. Jadi kode yang dilihat
 * user pasti sama dengan yang tercatat di storage/logs — admin cukup grep.
 *
 * Disimpan di atribut request, bukan Context: Context ikut terbawa ke payload
 * job yang di-dispatch sesudahnya, sehingga log job yang gagal belakangan
 * bisa memakai kode milik request lain (menyesatkan saat ditelusuri).
 */
class ErrorReference
{
    private const ATTRIBUTE = 'error_reference';

    /**
     * Kode untuk exception ini; exception yang sama (konteks log dibangun
     * lebih dari sekali) mendapat kode yang sama.
     */
    public static function forException(Throwable $exception): string
    {
        $attributes = request()->attributes;
        $saved = $attributes->get(self::ATTRIBUTE);

        if (is_array($saved) && ($saved['exception'] ?? null) === $exception) {
            return $saved['code'];
        }

        $code = 'ERR-'.strtoupper(bin2hex(random_bytes(4)));
        $attributes->set(self::ATTRIBUTE, ['exception' => $exception, 'code' => $code]);

        return $code;
    }

    /**
     * Kode exception terakhir yang dilaporkan pada request ini, atau null
     * kalau tidak ada yang dilaporkan (mis. abort(500) — HttpException tidak
     * masuk log, jadi kodenya tidak bisa ditelusuri dan tidak ditampilkan).
     */
    public static function current(): ?string
    {
        $saved = request()->attributes->get(self::ATTRIBUTE);

        return is_array($saved) ? $saved['code'] : null;
    }
}
