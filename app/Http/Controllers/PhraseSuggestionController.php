<?php

namespace App\Http\Controllers;

use App\Services\PhraseSuggestionService;
use Illuminate\Http\JsonResponse;

/**
 * Kamus Saran Kata untuk browser (algoritma bantu gel. 4 §5). Diunduh sekali
 * per sesi, saran dihitung di browser — tanpa request per ketikan.
 *
 * Gerbang = permission halaman form pemakainya: kamus keluhan untuk yang
 * boleh membuat tiket, kamus kendala untuk yang boleh mengisi laporan task.
 */
class PhraseSuggestionController extends Controller
{
    private const FIELD_PERMISSIONS = [
        'keluhan' => ['tickets.create'],
        'kendala' => ['task.view.own', 'task.view.all'],
    ];

    public function show(string $field, PhraseSuggestionService $service): JsonResponse
    {
        $permissions = self::FIELD_PERMISSIONS[$field] ?? null;
        abort_if($permissions === null, 404);

        $user = auth()->user();
        abort_unless(collect($permissions)->contains(fn (string $p) => $user->hasPermission($p)), 403);

        return response()
            ->json(['phrases' => $service->phrases($field)])
            ->header('Cache-Control', 'private, max-age=3600');
    }
}
