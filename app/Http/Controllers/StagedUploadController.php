<?php

namespace App\Http\Controllers;

use App\Services\StagedUploadService;
use App\Support\UploadLimit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Terima satu foto di belakang layar selagi form masih diisi (Lapis 2,
 * docs/plan/kompress/rancangan-kompresi-foto-sisi-perangkat.md §4.2).
 *
 * Validasinya sengaja SAMA dengan form foto (`image` + UploadLimit) — staging
 * bukan pintu masuk yang lebih longgar. Form tujuan tetap memvalidasi ulang
 * saat token dipasang kembali oleh ResolveStagedUploads.
 */
class StagedUploadController extends Controller
{
    public function __construct(private readonly StagedUploadService $staging) {}

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'image', UploadLimit::rule()],
        ]);

        $user = $request->user();
        if (! $this->staging->hasQuota($user)) {
            return response()->json([
                'message' => 'Terlalu banyak foto menunggu disimpan. Simpan laporan yang sedang dibuka dulu, lalu coba lagi.',
            ], 429);
        }

        return response()->json([
            'token' => $this->staging->store($request->file('file'), $user),
        ]);
    }
}
