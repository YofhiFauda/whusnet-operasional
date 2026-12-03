<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\InternetPackage;
use App\Models\PackageCategory;
use App\Models\PackageGroup;
use App\Services\MasterRecordRemovalService;
use App\Support\LikeSearch;
use App\Support\RupiahInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InternetPackageController extends Controller
{
    public function index(Request $request): View
    {
        $search = LikeSearch::sanitize((string) $request->query('search', ''));
        $category = $request->query('category');
        $status = $request->query('status');

        $baseQuery = InternetPackage::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('package_code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('package_group', 'like', "%{$search}%")
                        ->orWhere('bandwidth_label', 'like', "%{$search}%")
                        ->orWhere('profile', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', function ($query) {
                $query->where('is_active', true);
            })
            ->when($status === 'inactive', function ($query) {
                $query->where('is_active', false);
            });

        // Tab kategori HARUS dihitung dari seluruh hasil (search+status) di
        // DB, bukan dari 15 baris yang kebetulan tampil di halaman paginate
        // saat ini — kalau tidak, kategori yang paketnya tidak masuk halaman
        // pertama (mis. kategori hasil migrasi) tidak akan pernah punya tab,
        // walau datanya ada dan bisa ditemukan lewat dropdown Kategori.
        $tabCategories = (clone $baseQuery)->distinct()->pluck('category')
            ->filter(fn ($name) => $name !== null && $name !== '')
            ->sort()
            ->values();

        $packages = (clone $baseQuery)
            ->when($category, function ($query) use ($category) {
                $query->where('category', $category);
            })
            ->orderBy('category')
            ->orderBy('package_code')
            ->paginate(15)
            ->withQueryString();

        // Semua kategori (bukan cuma aktif) — filter list harus tetap bisa
        // menyaring paket lama yang kategorinya sudah dinonaktifkan admin.
        $categories = PackageCategory::query()->ordered()->get();

        return view('master.paket.index', compact('packages', 'search', 'category', 'status', 'categories', 'tabCategories'));
    }

    public function create(): View
    {
        $categories = PackageCategory::options();

        return view('master.paket.create', [
            'categories' => $categories,
            'groupOptions' => PackageCategory::groupOptionsFor($categories),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePackage($request);
        $validated['total_price'] = (new InternetPackage($validated))->calculateTotalPrice();

        InternetPackage::create($validated);

        return redirect()
            ->route('master.paket.index')
            ->with('success', 'Paket internet "'.$validated['package_code'].'" berhasil ditambahkan.');
    }

    public function edit(InternetPackage $paket): View
    {
        // Kategori aktif buat pilihan, ditambah kategori paket ini sendiri
        // kalau kebetulan sudah dinonaktifkan admin — supaya select tidak
        // diam-diam "mencopot" kategori paket lama begitu halaman edit dibuka.
        $categories = PackageCategory::options();
        if (! $categories->contains('name', $paket->category)) {
            $current = PackageCategory::query()->where('name', $paket->category)->first();
            if ($current) {
                $categories->push($current);
            }
        }

        // Sama alasannya untuk group: paket lama bisa memakai group legacy
        // (teks bebas sebelum master `package_groups` ada) atau group yang
        // sudah dinonaktifkan — tetap disisipkan sebagai pilihan supaya
        // membuka & menyimpan Edit tidak memaksa admin mengganti group.
        $groupOptions = PackageCategory::groupOptionsFor($categories);
        if ($paket->package_group !== null && $paket->package_group !== ''
            && ! in_array($paket->package_group, $groupOptions[$paket->category] ?? [], true)) {
            $groupOptions[$paket->category][] = $paket->package_group;
        }

        return view('master.paket.edit', compact('paket', 'categories', 'groupOptions'));
    }

    public function update(Request $request, InternetPackage $paket): RedirectResponse
    {
        $validated = $this->validatePackage($request, $paket);
        $paket->fill($validated);
        $validated['total_price'] = $paket->calculateTotalPrice();

        $paket->update($validated);

        return redirect()
            ->route('master.paket.index')
            ->with('success', 'Paket internet "'.$paket->package_code.'" berhasil diperbarui.');
    }

    public function destroy(InternetPackage $paket, MasterRecordRemovalService $removal): RedirectResponse
    {
        $deleted = $removal->remove($paket, ['is_active' => false]);

        return back()->with(
            $deleted ? 'success' : 'warning',
            $deleted
                ? "Paket \"{$paket->package_code}\" berhasil dihapus."
                : "Paket \"{$paket->package_code}\" sudah pernah ditagih/dipakai pelanggan, jadi hanya dinonaktifkan."
        );
    }

    public function toggleStatus(InternetPackage $paket): RedirectResponse
    {
        $paket->update(['is_active' => ! $paket->is_active]);

        $statusText = $paket->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Paket \"{$paket->package_code}\" berhasil {$statusText}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePackage(Request $request, ?InternetPackage $package = null): array
    {
        // Harga & biaya pasang diketik berformat ribuan (`138.000`). Tanpa
        // normalisasi, titiknya dibaca desimal Inggris dan paket tersimpan
        // seharga 138 rupiah — kesalahan yang menular ke SETIAP tagihan yang
        // lahir dari paket itu, bukan cuma ke satu transaksi.
        // `discount_default` & `ppn` SENGAJA tidak ikut: keduanya persen (0-100),
        // bukan rupiah, dan tidak pernah pakai pemisah ribuan.
        $request->merge(RupiahInput::parseKeys(
            $request->only(['monthly_price', 'installation_fee']),
            'monthly_price',
            'installation_fee',
        ));

        $validated = $request->validate([
            'package_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('internet_packages', 'package_code')->ignore($package),
            ],
            'name' => 'required|string|max:150',
            'category' => ['required', 'string', Rule::exists('package_categories', 'name')],
            'package_group' => [
                'required',
                'string',
                'max:150',
                // Group wajib terdaftar di master untuk KATEGORI YANG DIPILIH —
                // bukan sekadar ada di master: group "Penawaran Khusus" milik
                // Home Broadband tidak boleh nyasar ke paket Dedicated.
                // Pengecualian: paket existing yang kategori+group-nya tidak
                // diubah (nilai legacy / group nonaktif) tetap boleh disimpan.
                function (string $attribute, mixed $value, \Closure $fail) use ($request, $package): void {
                    $category = $request->input('category');
                    if (! is_string($value) || ! is_string($category)) {
                        return;
                    }

                    $unchanged = $package !== null
                        && $package->category === $category
                        && $package->package_group === $value;

                    if (! $unchanged && ! PackageGroup::existsForCategory($category, $value)) {
                        $fail('Group paket tidak terdaftar untuk kategori yang dipilih.');
                    }
                },
            ],
            'bandwidth_label' => 'required|string|max:50',
            'download_speed_mbps' => 'nullable|numeric|min:0|max:100000',
            'upload_speed_mbps' => 'nullable|numeric|min:0|max:100000',
            'contention_ratio' => 'nullable|integer|min:1|max:255',
            'monthly_price' => 'required|numeric|min:0',
            'ppn' => 'nullable|numeric|min:0|max:100',
            'discount_default' => 'nullable|numeric|min:0|max:100',
            'modem' => 'nullable|string|max:100',
            'features_text' => [
                'nullable',
                'string',
                'max:4000',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $features = $this->parseFeatures($value);
                    if (count($features) > 20) {
                        $fail('Maksimal 20 fitur dapat ditambahkan.');
                    }

                    foreach ($features as $feature) {
                        if (mb_strlen($feature) > 150) {
                            $fail('Setiap fitur maksimal 150 karakter.');
                            break;
                        }
                    }
                },
            ],
            'max_users' => 'nullable|integer|min:1',
            'max_additional_devices' => 'nullable|integer|min:0|max:20',
            'ip_address_type' => 'nullable|string|max:100',
            'contract_period_months' => 'nullable|integer|min:1|max:120',
            'installation_fee' => 'nullable|numeric|min:0',
            'installation_fee_label' => 'nullable|string|max:150',
            // `technical_profile` sengaja tidak divalidasi/diterima lagi —
            // duplikat `profile` & tak pernah terisi (ADHOC-341). Kolomnya
            // dibiarkan di DB sampai diputuskan dihapus.
            'profile' => 'nullable|string|max:100',
            'terms' => 'nullable|string',
            'description' => 'nullable|string',
            'is_active' => 'required|boolean',
        ]);

        if (array_key_exists('features_text', $validated)) {
            $validated['features'] = $this->parseFeatures($validated['features_text']);
            unset($validated['features_text']);
        }

        $validated['ppn'] = $validated['ppn'] ?? 0;
        $validated['discount_default'] = $validated['discount_default'] ?? 0;
        $validated['max_additional_devices'] = $validated['max_additional_devices'] ?? 0;

        return $validated;
    }

    /**
     * @return array<int, string>
     */
    private function parseFeatures(?string $text): array
    {
        $lines = preg_split('/\R/u', $text ?? '') ?: [];

        return array_values(array_filter(
            array_map(trim(...), $lines),
            static fn (string $feature): bool => $feature !== ''
        ));
    }
}
