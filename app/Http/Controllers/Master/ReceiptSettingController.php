<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateReceiptSettingRequest;
use App\Models\ReceiptSetting;
use App\Services\Receipts\ReceiptLayoutService;
use App\Services\Receipts\ReceiptPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pengaturan Kwitansi (ADHOC-335) — kop, alamat, teks, tata letak dan ukuran
 * kertas kwitansi. GLOBAL (keputusan user: satu template semua region), jadi
 * tanpa Region scope — halaman ini tidak menampilkan data pelanggan apa pun;
 * pratinjau memakai isi karangan (`ReceiptPresenter::sample()`).
 *
 * Satu halaman berisi form + pratinjau + riwayat (pola Over Kabel): bukan
 * modal di atas list, jadi `back()->withErrors()` balik ke halaman yang sama
 * dengan pesan error tetap nyantol. Simpan & reset = baris baru (insert-only).
 */
class ReceiptSettingController extends Controller
{
    public function __construct(private ReceiptLayoutService $layouts) {}

    public function index(): View
    {
        $layout = $this->layouts->current();
        $history = ReceiptSetting::query()
            ->with('creator:id,name')
            ->latest('id')
            ->paginate(10);

        return view('master.kwitansi.index', [
            'layout' => $layout,
            'history' => $history,
            'kwitansi' => ReceiptPresenter::sample(),
        ]);
    }

    /**
     * Pratinjau layout yang BELUM disimpan — tidak menulis apa pun ke DB,
     * cuma merender partial kwitansi yang sama dengan cetakan asli. Dipanggil
     * Alpine (fetch) tiap form berubah, hasilnya masuk `<iframe srcdoc>`.
     */
    public function preview(UpdateReceiptSettingRequest $request): View
    {
        return view('master.kwitansi.preview', [
            'kwitansiLayout' => $this->layouts->normalize($request->layout()),
            'kwitansi' => ReceiptPresenter::sample(),
        ]);
    }

    public function update(UpdateReceiptSettingRequest $request): RedirectResponse
    {
        $this->layouts->save($request->layout(), $request->user());

        return redirect()
            ->route('master.kwitansi.index')
            ->with('success', 'Pengaturan kwitansi disimpan. Berlaku untuk semua cetakan berikutnya, termasuk cetak ulang kwitansi lama.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $this->layouts->reset($request->user());

        return redirect()
            ->route('master.kwitansi.index')
            ->with('success', 'Pengaturan kwitansi dikembalikan ke bawaan.');
    }
}
