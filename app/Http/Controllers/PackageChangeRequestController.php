<?php

namespace App\Http\Controllers;

use App\Enums\PackageChangeRequestStatus;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\PackageChangeCategory;
use App\Models\PackageChangeRequest;
use App\Services\CustomerPackageService;
use App\Services\PackageChangeRequestService;
use App\Support\PhoneSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Request Upgrade/Downgrade paket (CS ajukan → List → NOC eksekusi).
 * Controller tipis — aturan di `PackageChangeRequestService`. Pelanggan &
 * request SELALU dicari lewat `applyUserScope()` (Region scope): di luar
 * scope = 404.
 */
class PackageChangeRequestController extends Controller
{
    public function __construct(private readonly PackageChangeRequestService $service) {}

    public function index(Request $request): View
    {
        $status = $request->query('status', PackageChangeRequestStatus::MENUNGGU->value);
        if ($status !== 'semua' && ! PackageChangeRequestStatus::tryFrom($status)) {
            $status = PackageChangeRequestStatus::MENUNGGU->value;
        }

        $q = trim((string) $request->query('q', ''));

        $requests = PackageChangeRequest::query()
            ->applyUserScope()
            ->with(['customer:id,full_name,cid', 'pop:id,name', 'fromPackage', 'toPackage', 'requester:id,name', 'handler:id,name'])
            ->when($status !== 'semua', fn ($query) => $query->where('status', $status))
            ->when($q !== '', fn ($query) => $query->whereHas('customer', fn ($c) => $c
                ->where('full_name', 'like', "%{$q}%")
                ->orWhere('cid', 'like', "%{$q}%")))
            ->latest('requested_at')
            ->paginate(25)
            ->withQueryString();

        $pendingCount = PackageChangeRequest::query()->applyUserScope()
            ->where('status', PackageChangeRequestStatus::MENUNGGU->value)
            ->count();

        return view('package-change-requests.index', compact('requests', 'status', 'pendingCount', 'q'));
    }

    /**
     * Langkah 1 "Ajukan Request" dari List: cari pelanggan (GET, server-side)
     * lalu lanjut ke halaman create miliknya. Cuma pelanggan dalam Region scope
     * yang sudah punya layanan — tanpa layanan tidak ada paket untuk diganti.
     */
    public function pickCustomer(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $customers = collect();
        if (mb_strlen($q) >= 2) {
            $customers = Customer::query()
                ->applyUserScope()
                ->whereHas('customerService')
                ->where(fn ($query) => $query
                    ->where('full_name', 'like', "%{$q}%")
                    ->orWhere('cid', 'like', "%{$q}%")
                    ->orWhere('customer_code', 'like', "%{$q}%")
                    ->orWhere('primary_phone', 'like', "%{$q}%")
                    // HP tersimpan tidak seragam (62…/0…/+62…) — cocokkan inti nomor.
                    ->when(PhoneSearch::core($q), fn ($phoneQuery, string $core) => $phoneQuery->orWhere('primary_phone', 'like', "%{$core}%")))
                ->with(['pop:id,name', 'customerService.internetPackage'])
                ->orderBy('full_name')
                ->limit(25)
                ->get();
        }

        $pendingCustomerIds = PackageChangeRequest::query()
            ->whereIn('customer_id', $customers->pluck('id'))
            ->where('status', PackageChangeRequestStatus::MENUNGGU->value)
            ->pluck('id', 'customer_id');

        return view('package-change-requests.pick-customer', compact('customers', 'q', 'pendingCustomerIds'));
    }

    public function create(int $customer): View
    {
        $customer = $this->findCustomer($customer);
        abort_unless($customer->customerService, 404);

        $pending = PackageChangeRequest::query()
            ->where('customer_id', $customer->id)
            ->where('status', PackageChangeRequestStatus::MENUNGGU->value)
            ->first();

        $packages = InternetPackage::query()
            ->where('id', '!=', $customer->customerService->internet_package_id)
            ->orderBy('name')
            ->get(['id', 'name', 'package_code', 'monthly_price', 'category', 'package_group', 'bandwidth_label', 'download_speed_mbps', 'upload_speed_mbps']);

        return view('package-change-requests.create', compact('customer', 'packages', 'pending'));
    }

    public function store(Request $request, int $customer): RedirectResponse
    {
        $customer = $this->findCustomer($customer);

        $data = $request->validate([
            'internet_package_id' => ['required', 'exists:internet_packages,id'],
            // Hanya kategori AKTIF di master yang boleh dipilih untuk request baru.
            'category_id' => ['required', Rule::exists('package_change_categories', 'id')->where('is_active', true)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'internet_package_id.required' => 'Paket baru wajib dipilih.',
            'category_id.required' => 'Kategori ganti paket wajib dipilih.',
            'category_id.exists' => 'Kategori ganti paket tidak valid atau sudah nonaktif.',
        ]);

        $changeRequest = $this->service->request(
            $customer,
            InternetPackage::findOrFail($data['internet_package_id']),
            PackageChangeCategory::findOrFail($data['category_id']),
            $data['notes'] ?? null,
            $request->user(),
        );

        return redirect()
            ->route('package-change-requests.show', $changeRequest->id)
            ->with('success', "Request {$changeRequest->directionLabel()} paket {$customer->full_name} diajukan — menunggu eksekusi NOC.");
    }

    public function show(int $packageChangeRequest): View
    {
        $changeRequest = $this->findRequest($packageChangeRequest);
        $changeRequest->load(['customer.customerService', 'pop', 'fromPackage', 'toPackage', 'requester', 'handler', 'packageChange']);

        // Pratinjau tagihan untuk NOC sebelum eksekusi — rumus yang sama
        // dengan change() (read-only). Blokir (mis. Tagihan Upgrade Paket
        // belum lunas) ditampilkan sebagai pesan, bukan error halaman.
        $preview = null;
        $previewError = null;
        if ($changeRequest->isPending() && $changeRequest->customer->customerService) {
            try {
                $preview = app(CustomerPackageService::class)->previewChange($changeRequest->customer, $changeRequest->toPackage);
            } catch (\RuntimeException $e) {
                $previewError = $e->getMessage();
            }
        }

        return view('package-change-requests.show', [
            'changeRequest' => $changeRequest,
            'preview' => $preview,
            'previewError' => $previewError,
        ]);
    }

    public function execute(Request $request, int $packageChangeRequest): RedirectResponse
    {
        $changeRequest = $this->service->execute($this->findRequest($packageChangeRequest), $request->user());

        $message = "Paket {$changeRequest->customer->full_name} diganti ke {$changeRequest->toPackage->name}. Tagihan periode ini dihitung ulang — selisih upgrade terbit sebagai Tagihan \"Upgrade Paket\", kelebihan downgrade jadi deposit.";

        // Shortcut "Eksekusi" per baris di list kembali ke list (aksi
        // list-oriented, docs/PRG_REDIRECT_CONVENTION.md).
        if ($request->input('kembali') === 'index') {
            return redirect()->route('package-change-requests.index')->with('success', $message);
        }

        return redirect()->route('package-change-requests.show', $changeRequest->id)->with('success', $message);
    }

    public function reject(Request $request, int $packageChangeRequest): RedirectResponse
    {
        $changeRequest = $this->findRequest($packageChangeRequest);

        $data = $request->validate([
            'handling_note' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'handling_note.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $this->service->reject($changeRequest, $request->user(), $data['handling_note']);

        return redirect()
            ->route('package-change-requests.show', $changeRequest->id)
            ->with('success', 'Request ditolak — paket pelanggan tidak berubah.');
    }

    public function cancel(Request $request, int $packageChangeRequest): RedirectResponse
    {
        $changeRequest = $this->findRequest($packageChangeRequest);

        $this->service->cancel($changeRequest, $request->user(), $request->input('handling_note'));

        return redirect()
            ->route('package-change-requests.show', $changeRequest->id)
            ->with('success', 'Request dibatalkan.');
    }

    private function findCustomer(int $id): Customer
    {
        return Customer::query()->applyUserScope()->with('customerService.internetPackage')->findOrFail($id);
    }

    private function findRequest(int $id): PackageChangeRequest
    {
        return PackageChangeRequest::query()->applyUserScope()->findOrFail($id);
    }
}
