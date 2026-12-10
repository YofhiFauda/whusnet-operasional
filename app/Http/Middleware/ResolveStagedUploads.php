<?php

namespace App\Http\Middleware;

use App\Services\StagedUploadService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pasang kembali foto upload latar ke request sebelum controller jalan
 * (Lapis 2, docs/plan/kompress/rancangan-kompresi-foto-sisi-perangkat.md §4.2).
 *
 * Form ber-`data-staged-upload` mengirim `_staged[field]=token` alih-alih
 * file. Middleware ini mengubah token jadi UploadedFile di `$request->files`
 * dengan nama field ASLI, jadi controller tetap memakai `hasFile()`,
 * `file()`, rule `image|max`, dan aturan "foto wajib saat status selesai"
 * PERSIS seperti sekarang — tidak ada controller yang harus tahu staging.
 *
 * Dipasang per route pilot (bukan global, bukan alias) supaya jangkauannya
 * eksplisit: route lain tidak pernah menerima file dari token.
 *
 * Aturan:
 * - File asli di request menang atas token untuk field yang sama (jalur
 *   lama / klien yang gagal upload latar).
 * - Token tidak sah (rusak, user lain, kedaluwarsa, file hilang) DIABAIKAN:
 *   field dianggap kosong, validasi controller yang menolak bila wajib.
 * - `_staged` dibuang dari input supaya tidak ikut `withInput()` / `all()`.
 */
class ResolveStagedUploads
{
    public function __construct(private readonly StagedUploadService $staging) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tokens = $request->input('_staged');
        $user = $request->user();

        if (is_array($tokens) && $user) {
            $files = $request->files->all();
            $added = false;

            foreach (Arr::dot($tokens) as $field => $token) {
                if (! is_string($token) || $token === '' || Arr::get($files, $field) !== null) {
                    continue;
                }

                $file = $this->staging->resolve($token, $user);
                if ($file) {
                    Arr::set($files, $field, $file);
                    $added = true;
                }
            }

            if ($added) {
                $request->files->replace($files);
            }
        }

        $request->request->remove('_staged');

        return $next($request);
    }
}
