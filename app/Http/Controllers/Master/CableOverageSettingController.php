<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\CableOverageRate;
use App\Support\RupiahInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pengaturan Over Kabel (ADHOC-334) — jatah kabel gratis + tarif per meter,
 * GLOBAL (tanpa Region scope, keputusan user K1: sama untuk semua pelanggan).
 *
 * Satu halaman berisi form + riwayat. Form ini BUKAN modal di atas list,
 * jadi `back()->withErrors()` balik ke halaman yang sama dengan pesan error
 * tetap nyantol. Simpan = tambah baris baru (insert-only, lihat
 * `CableOverageRate`), tidak pernah update baris lama.
 */
class CableOverageSettingController extends Controller
{
    public function index(): View
    {
        $current = CableOverageRate::current();
        $history = CableOverageRate::query()
            ->with('creator:id,name')
            ->latest('id')
            ->paginate(15);

        return view('master.over-kabel.index', compact('current', 'history'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(RupiahInput::parseKeys($request->only(['price_per_meter']), 'price_per_meter'));

        $validated = $request->validate([
            'free_meters' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'price_per_meter' => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ], [], [
            'free_meters' => 'jatah kabel gratis',
            'price_per_meter' => 'tarif per meter',
        ]);

        CableOverageRate::create([
            'free_meters' => $validated['free_meters'],
            'price_per_meter' => $validated['price_per_meter'],
            'created_by' => $request->user()->id,
        ]);

        return redirect()
            ->route('master.over-kabel.index')
            ->with('success', 'Pengaturan over kabel disimpan. Berlaku untuk verifikasi aktivasi berikutnya; tagihan yang sudah terbit tidak berubah.');
    }
}
