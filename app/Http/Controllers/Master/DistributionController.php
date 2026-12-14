<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Distribution;
use App\Models\Pop;
use App\Services\EffectiveAccessService;
use App\Support\LikeSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DistributionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        $search = LikeSearch::sanitize((string) $request->query('search', ''));
        $pop_id = $request->query('pop_id');

        $distributions = Distribution::query()
            ->applyUserScope()
            ->with('pop')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($pop_id, function ($query) use ($pop_id) {
                $query->where('pop_id', $pop_id);
            })
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString();

        // Dropdown filter WAJIB dari Pop::forUser(), bukan Pop::where('status','active')
        // biasa — kalau enggak, user ber-scope selected_pop/pop_tree bisa pilih
        // filter ke Region di luar cakupannya (gak bocor data, tapi bikin UI nawarin
        // pilihan yang percuma). Lihat docs/plan/analisa-celah-scope-pop.md temuan #10.
        // `type = cabang` — Distribusi anak Region, bukan anak POP (ADHOC-312).
        $pops = Pop::forUser()->where('status', 'active')->where('type', 'cabang')->orderBy('name')->get();

        return view('master.distribusi.index', compact('distributions', 'search', 'pop_id', 'pops'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        $pops = Pop::forUser()->where('status', 'active')->where('type', 'cabang')->orderBy('name')->get();

        return view('master.distribusi.create', compact('pops'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->normalizeInput($request);

        $validated = $request->validate([
            'pop_id' => 'required|exists:pops,id',
            'code' => [
                'required',
                'string',
                'max:50',
                // Kode distribusi harus unik secara GLOBAL di seluruh sistem
                // (bukan per Region) sesuai spesifikasi-pop-distribusi-cid.md
                Rule::unique('distributions', 'code'),
            ],
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:255',
        ]);

        Distribution::create($validated);

        return redirect()
            ->route('master.distribusi.index')
            ->with('success', 'Distribusi berhasil ditambahkan.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Distribution $distribusi): View
    {
        $this->authorizeDistributionPopScope($distribusi);

        $pops = Pop::forUser()->where('status', 'active')->where('type', 'cabang')->orderBy('name')->get();

        return view('master.distribusi.edit', compact('distribusi', 'pops'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Distribution $distribusi): RedirectResponse
    {
        $this->authorizeDistributionPopScope($distribusi);
        $this->normalizeInput($request);

        $validated = $request->validate([
            'pop_id' => 'required|exists:pops,id',
            'code' => [
                'required',
                'string',
                'max:50',
                // Kode distribusi harus unik secara GLOBAL di seluruh sistem
                // (bukan per Region) sesuai spesifikasi-pop-distribusi-cid.md
                Rule::unique('distributions', 'code')->ignore($distribusi->id),
            ],
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:255',
        ]);

        $distribusi->update($validated);

        return redirect()
            ->route('master.distribusi.index')
            ->with('success', 'Distribusi berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Distribution $distribusi): RedirectResponse
    {
        $this->authorizeDistributionPopScope($distribusi);

        // Optional: Check if there are related customers before deleting
        // if ($distribusi->customers()->exists()) { ... }

        $distribusi->delete();

        return redirect()
            ->route('master.distribusi.index')
            ->with('success', 'Distribusi berhasil dihapus.');
    }

    /**
     * Guard per-record — index() sudah di-scope applyUserScope(), tapi
     * edit/update/destroy diakses langsung lewat ID. Tanpa ini user ber-scope
     * selected_pop/pop_tree bisa ubah/hapus distribusi Region lain lewat URL
     * langsung (lihat docs/plan/analisa-celah-scope-pop.md temuan #10).
     */
    private function authorizeDistributionPopScope(Distribution $distribusi): void
    {
        $access = app(EffectiveAccessService::class);
        $user = auth()->user();

        if ($access->hasAllPopAccess($user)) {
            return;
        }

        abort_unless(
            in_array((int) $distribusi->pop_id, $access->getAllowedPopIds($user), true),
            403,
            'Anda tidak memiliki akses ke Distribusi di Region ini.'
        );
    }

    private function normalizeInput(Request $request): void
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
            'name' => trim((string) $request->input('name')),
        ]);
    }
}
