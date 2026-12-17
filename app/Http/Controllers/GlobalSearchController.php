<?php

namespace App\Http\Controllers;

use App\Services\GlobalSearchService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dropdown Global Search di topbar (ADHOC-395). Mengembalikan partial HTML yang
 * disisipkan klien ke dropdown — URL hasil sudah dirender server (`route()`),
 * klien tidak merakit path apa pun.
 */
class GlobalSearchController extends Controller
{
    public function index(Request $request, GlobalSearchService $search): View
    {
        $term = (string) $request->query('q', '');

        return view('components.global-search.results', [
            'term' => $term,
            'groups' => $search->search($request->user(), $term),
        ]);
    }
}
