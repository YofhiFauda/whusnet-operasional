<?php

namespace App\Http\Controllers;

use App\Enums\NotificationType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\WorkflowTransition;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Pop;
use App\Models\RegistrationCancelCategory;
use App\Models\Task;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Notifications\AppPushNotification;
use App\Services\CustomerVerificationEditService;
use App\Services\CustomerWorkflowService;
use App\Services\EffectiveAccessService;
use App\Services\FopTaskProvisioningService;
use App\Services\NumberSequenceService;
use App\Support\LikeSearch;
use App\Support\PhoneSearch;
use App\Support\ReasonValidationRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Antrean "Verifikasi Registrasi" (ADHOC-73) — pelanggan hasil Registrasi
 * (non-Skip-Survey) berhenti di `WorkflowTransition::REGISTERED` TANPA
 * Task/FopTask Survey apa pun sampai Admin/CS menyetujui di sini. Sebelumnya
 * `CustomerController::store()` langsung bikin Task+FopTask Survey seketika
 * submit, jadi FOP kebanjiran entri yang belum ditinjau siapa pun.
 *
 * Skip Survey TIDAK tersentuh sama sekali (dikonfirmasi user) — jalur itu
 * transisi langsung `REGISTERED → WAITING_INSTALLATION` + Task PEMASANGAN
 * di `store()`, tidak pernah singgah di status `registered` cukup lama untuk
 * muncul di antrean ini.
 *
 * Pola meniru `BusinessDevelopmentVerificationController` (index/show/aksi
 * tulis, Region-scoped, AuditLog, notifikasi in-app) — beda di titik approve
 * TERPISAH dari reject sebagai permission statis (bukan gerbang view + logic
 * dinamis), karena keduanya aksi independen yang wajar dipisah PIC-nya.
 *
 * Lihat docs/plan/pendaftaran-pelanggan/analisa-verifikasi-registrasi.md.
 */
class CustomerRegistrationVerificationController extends Controller
{
    /**
     * Jumlah antrean untuk badge sidebar realtime. Query-nya SAMA dengan
     * View Composer sidebar (Customer::awaitingRegistrationVerificationCount)
     * supaya angka hasil refresh realtime gak beda dengan angka render awal.
     */
    public function badgeCount(Request $request): JsonResponse
    {
        return response()->json([
            'count' => Customer::awaitingRegistrationVerificationCount($request->user()),
        ]);
    }

    public function index(Request $request): View
    {
        $access = app(EffectiveAccessService::class);
        $user = $request->user();

        $query = Customer::with(['pop', 'customerService.internetPackage', 'internetPackage.slaSettings', 'village.district', 'city', 'creator'])
            ->where('status', WorkflowTransition::REGISTERED->value)
            ->when(! $access->hasAllPopAccess($user), function ($q) use ($access, $user) {
                $q->whereIn('pop_id', $access->getAllowedPopIds($user));
            });

        $popsQuery = Pop::orderBy('name');
        if (! $access->hasAllPopAccess($user)) {
            $popsQuery->whereIn('id', $access->getAllowedPopIds($user));
        }
        $pops = $popsQuery->get(['id', 'name']);

        if ($request->filled('pop_id')) {
            $query->where('pop_id', $request->pop_id);
        }

        if ($request->filled('search')) {
            $search = LikeSearch::sanitize((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('identity_number', 'like', "%{$search}%")
                    ->orWhere('primary_phone', 'like', "%{$search}%")
                    ->orWhere('customer_code', 'like', "%{$search}%")
                    // HP tersimpan tidak seragam (62…/0…/+62…) — cocokkan inti nomor.
                    ->when(PhoneSearch::core($search), fn ($phoneQuery, string $core) => $phoneQuery->orWhere('primary_phone', 'like', "%{$core}%"));
            });
        }

        $customers = $query->orderBy('created_at')->paginate(15)->withQueryString();

        return view('customer-registration-verifications.index', compact('customers', 'pops'));
    }

    public function show(Request $request, Customer $customer): View
    {
        // internetPackage + city + village.district dimuat karena dipakai
        // partial verifications.partials._registration-info (di-share dengan
        // verifications/admin.blade.php, lihat komentar partial-nya).
        $customer->loadMissing(['pop', 'customerAddress', 'customerService.internetPackage', 'internetPackage', 'documents', 'city', 'village.district']);

        abort_unless($customer->status === WorkflowTransition::REGISTERED->value, 404, 'Pelanggan ini tidak sedang menunggu Verifikasi Registrasi.');

        $this->authorizePopScope($request, $customer);

        // Dipakai form edit cepat Data Diri + Paket (verifications.partials.
        // _registration-info) — cuma query ringan, aman dimuat tiap buka halaman.
        $verifCities = City::orderBy('name')->get(['id', 'name']);
        $verifPackages = InternetPackage::orderBy('name')->get(['id', 'name', 'package_code', 'monthly_price', 'category', 'package_group', 'bandwidth_label', 'download_speed_mbps']);

        return view('customer-registration-verifications.show', compact('customer', 'verifCities', 'verifPackages'));
    }

    public function approve(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->status === WorkflowTransition::REGISTERED->value, 404, 'Pelanggan ini tidak sedang menunggu Verifikasi Registrasi.');
        $this->authorizePopScope($request, $customer);

        DB::transaction(function () use ($customer, $request) {
            // Logic dipindah PERSIS dari CustomerController::store() (sebelum
            // ADHOC-73) — Task antrean (Survey) + FopTask anchor-nya. FopTask
            // wajib ada sebelum Laporan Survey disubmit: dia anchor
            // task_materials & task_work_tools (lihat FopTaskProvisioningService).
            Task::create([
                'task_number' => app(NumberSequenceService::class)->taskNumber(),
                'task_type' => TaskType::SURVEY->value,
                'title' => 'Survey Calon Pelanggan: '.$customer->full_name,
                'description' => null,
                'pop_id' => $customer->pop_id,
                'customer_id' => $customer->id,
                'status' => TaskStatus::PENDING->value,
                'created_by' => auth()->id() ?? 1,
                'updated_by' => auth()->id() ?? 1,
            ]);

            app(FopTaskProvisioningService::class)->ensureForCustomer($customer, TaskType::SURVEY);

            $oldStatus = $customer->status;
            app(CustomerWorkflowService::class)->transition($customer, WorkflowTransition::WAITING_SURVEY, 'Registrasi diverifikasi & disetujui Admin/CS');

            AuditLog::create([
                'user_id' => auth()->id(),
                'module' => 'Data Pelanggan',
                'action' => 'approve_registration',
                'auditable_type' => Customer::class,
                'auditable_id' => $customer->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => ['status' => WorkflowTransition::WAITING_SURVEY->value],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'created_at' => now(),
            ]);

            $this->notifyCreator($customer, 'Registrasi Disetujui: '.$customer->full_name,
                "Registrasi {$customer->full_name} disetujui — pelanggan masuk antrean survey.");
        });

        return redirect()
            ->route('customer-registration-verifications.index')
            ->with('success', "Registrasi {$customer->full_name} disetujui, pelanggan masuk antrean survey.");
    }

    public function reject(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->status === WorkflowTransition::REGISTERED->value, 404, 'Pelanggan ini tidak sedang menunggu Verifikasi Registrasi.');
        $this->authorizePopScope($request, $customer);

        $cancelCategory = RegistrationCancelCategory::rejectValidation();
        $validated = $request->validate([
            'reason' => ReasonValidationRule::required(1000),
            ...$cancelCategory['rules'],
        ], $cancelCategory['messages']);

        DB::transaction(function () use ($customer, $validated, $request) {
            $oldStatus = $customer->status;
            // Ikut tersimpan di save() milik transition() — satu tulis, satu transaksi.
            $customer->cancel_category_id = (int) $validated['cancel_category_id'];
            app(CustomerWorkflowService::class)->transition($customer, WorkflowTransition::REJECTED, $validated['reason']);

            AuditLog::create([
                'user_id' => auth()->id(),
                'module' => 'Data Pelanggan',
                'action' => 'reject_registration',
                'auditable_type' => Customer::class,
                'auditable_id' => $customer->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => ['status' => WorkflowTransition::REJECTED->value, 'reason' => $validated['reason']],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'created_at' => now(),
            ]);

            $this->notifyCreator($customer, 'Registrasi Ditolak: '.$customer->full_name,
                "Registrasi {$customer->full_name} ditolak. Alasan: {$validated['reason']}");

            $this->pushRejectionToFieldCreator($customer, $validated['reason']);
        });

        return redirect()
            ->route('customer-registration-verifications.index')
            ->with('success', "Registrasi {$customer->full_name} ditolak.");
    }

    /**
     * Data Diri + Paket Internet — satu-satunya yang boleh dikoreksi CS di
     * tahap ini (bug 2026-09-30). Data survey/pemasangan belum ada sama
     * sekali pada status `registered`, jadi tidak relevan ditawarkan di sini.
     */
    public function updateIdentity(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->status === WorkflowTransition::REGISTERED->value, 404, 'Pelanggan ini tidak sedang menunggu Verifikasi Registrasi.');
        $this->authorizePopScope($request, $customer);
        abort_unless($request->user()->hasPermission('customer_registration_verification.approve'), 403);

        $validated = $request->validate([
            'full_name' => 'required|string|max:150',
            'identity_number' => 'nullable|string|size:16|regex:/^[0-9]+$/',
            'primary_phone' => ['required', 'string', 'regex:/^(\+62|62|0)8[1-9][0-9]{6,11}$/'],
            'email' => 'nullable|email|max:100',
            'address' => 'required|string',
            'city_id' => 'nullable|exists:cities,id',
            'district_id' => 'nullable|exists:districts,id',
            'village_id' => 'nullable|exists:villages,id',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        app(CustomerVerificationEditService::class)->updateIdentity($customer, $validated, $request->user());

        return redirect()->route('customer-registration-verifications.show', $customer)
            ->with('success', 'Data diri pelanggan diperbarui.');
    }

    public function updatePackage(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->status === WorkflowTransition::REGISTERED->value, 404, 'Pelanggan ini tidak sedang menunggu Verifikasi Registrasi.');
        $this->authorizePopScope($request, $customer);
        abort_unless($request->user()->hasPermission('customer_registration_verification.approve'), 403);

        $validated = $request->validate([
            'internet_package_id' => 'required|exists:internet_packages,id',
            'jenis_kontrak' => 'nullable|string|in:sewa,beli',
        ]);

        try {
            app(CustomerVerificationEditService::class)->updatePackage($customer, (int) $validated['internet_package_id'], $request->user(), $validated['jenis_kontrak'] ?? null);
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('customer-registration-verifications.show', $customer)
            ->with('success', 'Paket internet pelanggan diperbarui.');
    }

    private function authorizePopScope(Request $request, Customer $customer): void
    {
        $access = app(EffectiveAccessService::class);
        $user = $request->user();

        if (! $access->hasAllPopAccess($user) && ! in_array($customer->pop_id, $access->getAllowedPopIds($user), true)) {
            abort(403, 'Pelanggan ini di luar Region scope Anda.');
        }
    }

    /**
     * Push device "Registrasi Ditolak" ke pendaftar — HANYA kalau dia Sales
     * atau Teknisi (permintaan user 2026-11-28). Dua role itu yang input
     * pendaftaran dari lapangan dan jarang buka dashboard, jadi tanpa push
     * mereka baru tahu ditolak saat calon pelanggan menanyakan kabar.
     * Pendaftar lain (admin/CS di meja) cukup in-app dari notifyCreator().
     * Approve sengaja tidak di-push: tolak butuh tindakan (perbaiki data /
     * kabari calon pelanggan), setuju tidak.
     *
     * Dipanggil di dalam transaksi — aman: AppPushNotification afterCommit(),
     * jadi rollback tidak mengirim push untuk penolakan yang batal.
     */
    private function pushRejectionToFieldCreator(Customer $customer, string $reason): void
    {
        $creator = $customer->creator ?? ($customer->created_by ? User::find($customer->created_by) : null);
        if (! $creator || $creator->id === auth()->id() || ! $creator->hasRole(['sales', 'teknisi'])) {
            return;
        }

        // Lockscreen cuma muat ~1 baris — alasan dipotong, detail lengkap
        // tetap ada di notif in-app & halaman pelanggan.
        $creator->notify(new AppPushNotification(
            'Registrasi Ditolak: '.$customer->full_name,
            Str::limit("REG {$customer->customer_code}. Alasan: {$reason}", 120),
            route('customers.show', $customer->id, false)
        ));
    }

    private function notifyCreator(Customer $customer, string $title, string $message): void
    {
        $creator = $customer->creator ?? ($customer->created_by ? User::find($customer->created_by) : null);
        if ($creator && $creator->id !== auth()->id()) {
            $creator->notify(new AppNotification(
                title: $title,
                message: $message,
                actionUrl: route('customers.show', $customer->id, false),
                type: NotificationType::INFO
            ));
        }
    }
}
