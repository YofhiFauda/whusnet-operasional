<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\PackageChangeCategory;
use App\Models\RegistrationCancelCategory;
use App\Support\LikeSearch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Master kategori Laporan CS — Kategori Cancel Registrasi dan Kategori
 * Upgrade/Downgrade. Dua master ini identik (nama, urutan, aktif) jadi
 * dilayani SATU controller; jenisnya datang dari route default `type`
 * (lihat routes/web.php), permission tetap terpisah per jenis.
 *
 * Pola mengikuti Master Alasan Putus Langganan: nonaktif = hilang dari
 * dropdown baru tapi riwayat tetap utuh; hapus permanen hanya kalau belum
 * pernah dipakai (FK `restrictOnDelete()` jadi jaring pengaman terakhir).
 * Tambah/ubah lewat halaman create/edit sendiri (CLAUDE.md pola #2), bukan modal.
 */
class CsCategoryController extends Controller
{
    /**
     * @var array<string, array{model: class-string<Model>, table: string, route: string, permission: string, title: string, singular: string, description: string, usage: string}>
     */
    private const TYPES = [
        'cancel' => [
            'model' => RegistrationCancelCategory::class,
            'table' => 'registration_cancel_categories',
            'route' => 'master.cancel-categories',
            'permission' => 'cancel_categories',
            'title' => 'Master Kategori Cancel Registrasi',
            'singular' => 'Kategori Cancel',
            'description' => 'Pilihan Kategori Cancel yang diisi CS untuk registrasi Cancelled di Laporan CS (grafik "Count of KATEGORI CANCEL").',
            'usage' => 'pelanggan',
        ],
        'package-change' => [
            'model' => PackageChangeCategory::class,
            'table' => 'package_change_categories',
            'route' => 'master.package-change-categories',
            'permission' => 'package_change_categories',
            'title' => 'Master Kategori Upgrade/Downgrade',
            'singular' => 'Kategori Upgrade/Downgrade',
            'description' => 'Alasan pelanggan ganti paket — wajib dipilih di form Request Upgrade/Downgrade dan Ganti Paket, direkap di Laporan CS.',
            'usage' => 'ganti paket',
        ],
    ];

    public function index(Request $request): View
    {
        $cfg = $this->config($request);
        $search = LikeSearch::sanitize((string) $request->query('search', ''));
        $status = $request->query('status');

        $categories = $cfg['model']::query()
            ->withCount('usages')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->ordered()
            ->paginate(20)
            ->withQueryString();

        return view('master.cs-categories.index', compact('cfg', 'categories', 'search', 'status'));
    }

    public function create(Request $request): View
    {
        $cfg = $this->config($request);
        $nextSortOrder = (int) $cfg['model']::query()->max('sort_order') + 1;

        return view('master.cs-categories.create', ['cfg' => $cfg, 'category' => null, 'nextSortOrder' => $nextSortOrder]);
    }

    public function store(Request $request): RedirectResponse
    {
        $cfg = $this->config($request);
        $category = $cfg['model']::create($this->validated($request, $cfg));

        return redirect()->route($cfg['route'].'.index')
            ->with('success', "{$cfg['singular']} \"{$category->name}\" berhasil ditambahkan.");
    }

    public function edit(Request $request, int $category): View
    {
        $cfg = $this->config($request);

        return view('master.cs-categories.edit', ['cfg' => $cfg, 'category' => $cfg['model']::findOrFail($category)]);
    }

    public function update(Request $request, int $category): RedirectResponse
    {
        $cfg = $this->config($request);
        $record = $cfg['model']::findOrFail($category);
        $record->update($this->validated($request, $cfg, $record));

        return redirect()->route($cfg['route'].'.index')
            ->with('success', "{$cfg['singular']} \"{$record->name}\" berhasil diperbarui.");
    }

    public function toggleStatus(Request $request, int $category): RedirectResponse
    {
        $cfg = $this->config($request);
        $record = $cfg['model']::findOrFail($category);
        $record->update(['is_active' => ! $record->is_active]);

        $statusText = $record->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route($cfg['route'].'.index')
            ->with('success', "{$cfg['singular']} \"{$record->name}\" berhasil {$statusText}.");
    }

    /**
     * Dicek di sini dulu sebelum DELETE sampai ke DB, supaya pesannya jelas,
     * bukan raw FK violation. Kategori yang pernah dipakai cukup dinonaktifkan —
     * menghapusnya akan membuat laporan bulan lalu berubah diam-diam.
     */
    public function destroy(Request $request, int $category): RedirectResponse
    {
        $cfg = $this->config($request);
        $record = $cfg['model']::findOrFail($category);
        $usageCount = $record->usages()->count();

        if ($usageCount > 0) {
            return redirect()->route($cfg['route'].'.index')
                ->with('error', "{$cfg['singular']} \"{$record->name}\" masih dipakai {$usageCount} {$cfg['usage']}, tidak bisa dihapus — nonaktifkan saja.");
        }

        $record->delete();

        return redirect()->route($cfg['route'].'.index')
            ->with('success', "{$cfg['singular']} \"{$record->name}\" berhasil dihapus.");
    }

    /**
     * @return array{model: class-string<Model>, table: string, route: string, permission: string, title: string, singular: string, description: string, usage: string}
     */
    private function config(Request $request): array
    {
        $type = (string) $request->route('type');
        abort_unless(isset(self::TYPES[$type]), 404);

        return self::TYPES[$type];
    }

    /**
     * @param  array<string, string>  $cfg
     * @return array{name: string, sort_order: int, is_active: bool}
     */
    private function validated(Request $request, array $cfg, ?Model $record = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique($cfg['table'], 'name')->ignore($record)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['required', 'boolean'],
        ], [], [
            'name' => 'nama kategori',
            'sort_order' => 'urutan',
        ]);

        return [
            'name' => trim($validated['name']),
            'sort_order' => (int) $validated['sort_order'],
            'is_active' => (bool) $validated['is_active'],
        ];
    }
}
