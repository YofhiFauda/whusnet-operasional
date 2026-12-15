<?php

namespace App\Http\Controllers;

use App\Enums\BillingWaiverSource;
use App\Enums\DocumentType;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\IsolationAdminDecision;
use App\Enums\IsolationCaseStatus;
use App\Enums\NotificationType;
use App\Enums\PaymentStatus;
use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\WorkflowTransition;
use App\Exceptions\CustomerRelocationBlockedException;
use App\Http\Controllers\Concerns\RedirectsToCustomer;
use App\Http\Controllers\Concerns\RendersCustomerList;
use App\Http\Requests\CustomerRegistrationRequest;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerBalanceMutation;
use App\Models\CustomerDevice;
use App\Models\CustomerInstallation;
use App\Models\CustomerService;
use App\Models\CustomerStatusLog;
use App\Models\CustomerSurvey;
use App\Models\CustomerTechnicalDetail;
use App\Models\CustomerTerminationReason;
use App\Models\Distribution;
use App\Models\District;
use App\Models\FopTask;
use App\Models\ImportBatch;
use App\Models\ImportError;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\IsolationCase;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Pop;
use App\Models\PopSequence;
use App\Models\RestrictedPackage;
use App\Models\Role;
use App\Models\SubscriptionStatus;
use App\Models\Task;
use App\Models\User;
use App\Models\Village;
use App\Notifications\AppNotification;
use App\Notifications\AppPushNotification;
use App\Rules\ReferralAgentAccount;
use App\Services\BillingPeriodWaiverService;
use App\Services\CableCrossingService;
use App\Services\CustomerBalanceService;
use App\Services\CustomerCidService;
use App\Services\CustomerDeviceProfileService;
use App\Services\CustomerDeviceSerialGuard;
use App\Services\CustomerPackageCorrectionService;
use App\Services\CustomerPackageService;
use App\Services\CustomerRegistrationService;
use App\Services\CustomerRelocationService;
use App\Services\CustomerValidationService;
use App\Services\CustomerWorkflowService;
use App\Services\DeviceRetrievalReviewService;
use App\Services\EffectiveAccessService;
use App\Services\FileUploadService;
use App\Services\FopTaskProvisioningService;
use App\Services\IsolationCaseService;
use App\Services\NetworkAssignmentService;
use App\Services\NumberSequenceService;
use App\Services\TelegramBotService;
use App\Services\TicketService;
use App\Support\IndonesianDate;
use App\Support\RedamanInput;
use App\Support\RupiahInput;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Spatie\SimpleExcel\SimpleExcelReader;
use Spatie\SimpleExcel\SimpleExcelWriter;

class CustomerController extends Controller
{
    use RedirectsToCustomer;
    use RendersCustomerList;

    /**
     * Display a listing of the customers with search and filters.
     *
     * List Pelanggan Putus & List Pelanggan Gagal PUNYA route + permission
     * sendiri sekarang (CustomerTerminatedController / CustomerFailedController)
     * — kalau ada link/bookmark lama yang masih pakai
     * /customers?status_group=terminated|failed, redirect ke route barunya
     * biar permission-nya bener-bener kecek di sana, bukan numpang
     * customers.view di sini.
     */
    public function index(Request $request)
    {
        $statusGroup = trim((string) $request->query('status_group', ''));
        if ($statusGroup === 'terminated') {
            return redirect()->route('customers.terminated');
        }
        if ($statusGroup === 'failed') {
            return redirect()->route('customers.failed');
        }

        return $this->renderCustomerList($request);
    }

    /**
     * Kembalikan pelanggan yang ditolak (rejected) ke status sebelum penolakan,
     * supaya bisa lanjut diproses lagi tanpa daftar ulang dari nol.
     */
    public function restoreFromFailed(Customer $customer)
    {
        abort_unless(auth()->user()->hasPermission('customers.detail.installation.validate'), 403);

        if ($customer->status !== 'rejected') {
            return redirect()->back()->with('error', 'Pelanggan ini tidak dalam status ditolak.');
        }

        $lastRejectLog = AuditLog::where('auditable_type', Customer::class)
            ->where('auditable_id', $customer->id)
            ->where('module', 'Customer Workflow')
            ->where('action', 'status_transition')
            ->whereJsonContains('new_values->status', 'rejected')
            ->orderByDesc('created_at')
            ->first();

        $previousStatus = $lastRejectLog?->old_values['status'] ?? null;
        if (! $previousStatus || ! WorkflowTransition::tryFrom($previousStatus)) {
            return redirect()->back()->with('error', 'Status sebelum penolakan tidak ditemukan, tidak bisa dikembalikan otomatis.');
        }

        DB::transaction(function () use ($customer, $previousStatus) {
            $oldStatus = $customer->status;
            $customer->update(['status' => $previousStatus]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'module' => 'Customer Workflow',
                'action' => 'status_restore',
                'auditable_type' => Customer::class,
                'auditable_id' => $customer->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => ['status' => $previousStatus, 'note' => 'Dikembalikan dari Ditolak'],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);
        });

        // Arahkan ke halaman detail, bukan redirect()->back() ke daftar "Pelanggan
        // Gagal". Pelanggan yang dikembalikan sudah keluar dari daftar itu, jadi
        // kalau balik ke sana user melihatnya "menghilang". Landing di detail bikin
        // pelanggannya langsung kelihatan, plus pesan menyebut tahap tujuannya biar
        // jelas ke mana dia pindah (dan di tab mana bisa dicari lagi).
        $statusLabel = SubscriptionStatus::where('code', $previousStatus)->value('name') ?? $previousStatus;

        return $this->redirectToCustomer($customer)
            ->with('success', "Pelanggan dikembalikan ke tahap \"{$statusLabel}\" dan bisa dilanjutkan prosesnya.");
    }

    /**
     * Ajukan pengambilan alat pelanggan putus langganan — bikin Task FOP
     * kategori Ambil Modem (DEAC), bukan langsung tandai `device_retrieved_at`.
     * FOP assign teknisi lewat /fop-tasks seperti biasa; `device_retrieved_at`
     * baru keisi otomatis setelah teknisi menyelesaikan task itu (lihat
     * TaskService::complete()). Alurnya sengaja disamakan dengan MTN/C-REQ
     * (detail + pelaporan lewat pipeline Task FOP yang sama).
     */
    public function retrieveDevice(Customer $customer, TicketService $ticketService, DeviceRetrievalReviewService $reviews)
    {
        abort_unless(auth()->user()->hasPermission('customers.detail.devices.retrieve'), 403);

        if ($customer->status !== 'terminated') {
            return redirect()->back()->with('error', 'Pelanggan ini tidak dalam status putus langganan.');
        }

        // Pelanggan legacy yang masih aktif saat migrasi TIDAK punya baris
        // `customer_devices` — baris itu hanya dibuat untuk yang sudah putus
        // (BackfillDeviceRetrievedStatusCommand) atau lewat alur instalasi
        // sistem baru. Di data dev: 1.957 pelanggan, cuma 229 punya baris, jadi
        // ~1.700 pelanggan akan mentok di sini begitu diputus. Baris ini tempat
        // `device_retrieved_at` disimpan, jadi dibuatkan placeholder yang sama
        // dengan import/backfill legacy — bukan menolak tombol Ambil Alat.
        $device = $customer->customerDevice
            ?? $customer->customerDevice()->create(['device_type' => CustomerDevice::LEGACY_DEVICE_TYPE]);

        if ($device->device_retrieved_at) {
            return redirect()->back()->with('error', 'Alat pelanggan ini sudah ditandai diambil.');
        }

        // Review Penarikan Alat: kasus yang sudah dibebaskan FOP ditutup, dan
        // laporan gagal yang masih menunggu review tidak boleh didahului task
        // baru — percobaan berikutnya lahir dari Tolak di halaman review.
        // Tombolnya juga disembunyikan di List Putus Langganan.
        if ($device->retrieval_waived_at) {
            return redirect()->back()->with('error', 'Penarikan alat pelanggan ini sudah dibebaskan FOP (Review Penarikan Alat).');
        }

        if ($reviews->hasPendingReview($customer)) {
            return redirect()->back()->with('error', 'Laporan penarikan alat pelanggan ini masih menunggu review FOP di halaman Review Penarikan Alat.');
        }

        if (! $customer->pop_id || ! $customer->village_id) {
            return redirect()->back()->with('error', 'Pelanggan ini belum lengkap Region/Desa — lengkapi dulu datanya sebelum membuat task pengambilan alat.');
        }

        $hasOpenTask = FopTask::where('customer_id', $customer->id)
            ->where('category', TaskType::AMBIL_MODEM->value)
            ->whereNotIn('status', [TaskStatus::SELESAI->value, TaskStatus::DIBATALKAN->value])
            ->exists();

        if ($hasOpenTask) {
            return redirect()->back()->with('error', 'Sudah ada task pengambilan alat yang masih berjalan untuk pelanggan ini.');
        }

        $fopTask = $ticketService->createDeviceRetrievalTask($customer, auth()->user());

        return redirect()->back()->with('success', "Task FOP {$fopTask->task_number} untuk pengambilan alat berhasil dibuat. Alat akan otomatis ditandai diambil setelah teknisi menyelesaikan task.");
    }

    /**
     * Aktifkan kembali pelanggan yang putus langganan ("Langganan Lagi").
     *
     * Region ditentukan status pengambilan alat (`customer_devices.
     * device_retrieved_at`), BUKAN pilihan manual admin — modem lama yang
     * masih terpasang di lokasi berarti tidak ada yang perlu disurvey ulang:
     * - Belum diambil → langsung `active` (perilaku asli sebelum branch ini).
     * - Sudah diambil → `waiting_survey` (Antrean Survey), pelanggan diproses
     *   ulang seperti pemasangan baru karena butuh modem baru + survey lokasi.
     *   Rancangan & alasan bisnis: rancangan-terminate-reactivate-state-machine.md §13.
     */
    public function reactivate(Customer $customer)
    {
        abort_unless(auth()->user()->hasPermission('customers.detail.installation.validate'), 403);

        if ($customer->status !== 'terminated') {
            return redirect()->back()->with('error', 'Pelanggan ini tidak dalam status putus langganan.');
        }

        // Gate utang (ADHOC-105): pelanggan wajib lunas dulu sebelum Langganan
        // Lagi, di KEDUA region (langsung active maupun lewat waiting_survey).
        // `tak_tertagih` ikut dicek walau sudah keluar dari tab Tagihan —
        // statusnya cuma label pembukuan, utangnya masih ada. Adminnya harus
        // menekan Kembalikan di List Putus Langganan dulu, lalu melunasi.
        // Sengaja tanpa filter Region scope: ini penjaga per pelanggan, bukan
        // daftar — invoice di Region lain milik pelanggan yang sama tetap utang.
        $hasOutstandingInvoice = Invoice::query()
            ->where('customer_id', $customer->id)
            ->whereIn('invoice_status', [...Invoice::OUTSTANDING_STATUSES, InvoiceStatus::TAK_TERTAGIH->value])
            ->exists();

        if ($hasOutstandingInvoice) {
            return redirect()->back()->with('error', 'Pelanggan ini masih punya tagihan/piutang yang belum lunas. Lunasi dulu (tagihan tak tertagih dikembalikan ke Tagihan lewat kolom Tagihan di halaman ini) sebelum Langganan Lagi.');
        }

        // Dibaca SEBELUM transaksi karena flag ini dicabut di dalamnya (lihat
        // catatan ADHOC-88 di bawah) — begitu dicabut, informasi "sudah
        // diambil atau belum" hilang buat pengecekan berikutnya.
        $deviceAlreadyRetrieved = (bool) $customer->customerDevice?->device_retrieved_at;

        DB::transaction(function () use ($customer, $deviceAlreadyRetrieved) {
            if ($deviceAlreadyRetrieved) {
                // Modem lama sudah ditarik dari lokasi — tidak bisa langsung
                // aktif tanpa alat. Masuk WAITING_SURVEY: auto-create Task
                // Survey + FopTask lewat CustomerWorkflowService::transition()
                // (sama seperti pendaftaran baru), lanjut proses instalasi
                // ulang penuh sampai VERIFICATION_ADMIN → ACTIVE lagi.
                app(CustomerWorkflowService::class)->transition($customer, WorkflowTransition::WAITING_SURVEY, 'Langganan Lagi - Alat Sudah Diambil, Masuk Antrean Survey');
            } else {
                // Modem lama masih terpasang — lewat state machine (TERMINATED
                // → ACTIVE diizinkan enum sejak ADHOC-85) — jejaknya masuk
                // customer_status_logs + audit 'Customer Workflow' dengan note
                // 'Langganan Lagi'. Audit khusus action 'reactivate' dihapus:
                // tidak ada pembacanya di kode, dan baris lamanya di
                // audit_logs tetap utuh. terminated_at SENGAJA tidak
                // dikosongkan — dipakai DashboardController::growthStats
                // untuk churn per periode; dikosongkan = churn bulan lalu ikut
                // terhapus. Akun portal & QR dipulihkan CustomerObserver.
                app(CustomerWorkflowService::class)->transition($customer, WorkflowTransition::ACTIVE, 'Langganan Lagi');

                if ($customer->customerService) {
                    $customer->customerService->update(['service_status' => 'aktif']);
                }
            }

            // Pelanggan yang Langganan Lagi akan dipasangi modem baru (baik
            // langsung aktif maupun lewat survey ulang), jadi flag "alat sudah
            // diambil" dari masa langganan lama dicabut di kedua cabang —
            // kalau tidak, badge menyesatkan dan tombol Ambil Alat menolak
            // pemutusan berikutnya ("sudah diambil"). Riwayat pengambilan yang
            // sudah terjadi TIDAK hilang: ia tersimpan di `device_retrieval_logs`
            // (tampil di tab Perangkat), bukan di flag ini (ADHOC-88).
            // Status "Dibebaskan" (Review Penarikan Alat) ikut dicabut: kasus
            // penarikan berhenti saat Langganan Lagi (keputusan user Q5), dan
            // pemutusan berikutnya membuka kasus baru dari percobaan ke-1.
            // Riwayat percobaan & review tetap utuh di task_device_retrievals.
            $customer->customerDevice?->update([
                'device_retrieved_at' => null,
                'retrieval_waived_at' => null,
                'retrieval_waived_by' => null,
            ]);

            // Laporan gagal yang masih menunggu review ikut ditutup — kalau
            // tidak, ia yatim: di luar kasus berikutnya (tidak tampil di
            // halaman review) tapi review generik di Detail Task diblokir.
            app(DeviceRetrievalReviewService::class)->closeOpenCase($customer, 'Ditutup otomatis: pelanggan Langganan Lagi.', auth()->user());
        });

        $message = $deviceAlreadyRetrieved
            ? 'Pelanggan masuk Antrean Survey untuk pemasangan ulang (alat sebelumnya sudah diambil).'
            : 'Pelanggan berhasil diaktifkan kembali.';

        return redirect()->back()->with('success', $message);
    }

    /**
     * Jumlah pelanggan aktif/isolir, scope-aware — dipanggil ulang oleh List
     * Pelanggan tiap `CustomerVerificationStatusChanged` diterima (realtime
     * badge tab Aktif/Isolir & strip statistik, docs/plan/rancangan-list-isolir.md
     * §3.3), bukan cuma dihitung sekali saat halaman dirender.
     *
     * @return array{active: int, suspended: int}
     */
    public function statusCounts(Request $request): JsonResponse
    {
        $counts = Customer::applyUserScope($request->user())
            ->selectRaw('status, count(*) as count')
            ->whereIn('status', ['active', 'suspended'])
            ->groupBy('status')
            ->pluck('count', 'status');

        return response()->json([
            'active' => (int) ($counts['active'] ?? 0),
            'suspended' => (int) ($counts['suspended'] ?? 0),
        ]);
    }

    /**
     * Toggle status layanan pelanggan antara active (aktif) dan suspended (isolir).
     */
    public function toggleSuspend(Request $request, Customer $customer): JsonResponse|RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('customers.isolir'), 403);
        $this->authorizeCustomerPopScope($customer);

        if (! in_array($customer->status, ['active', 'suspended'], true)) {
            $msg = 'Layanan hanya dapat diisolir atau diaktifkan untuk pelanggan yang sudah aktif atau terisolir.';
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return redirect()->back()->with('error', $msg);
        }

        $isCurrentlyActive = $customer->status === 'active';
        $newStatus = $isCurrentlyActive ? 'suspended' : 'active';
        $serviceStatus = $isCurrentlyActive ? 'isolir' : 'aktif';
        $actionName = $isCurrentlyActive ? 'isolir' : 'aktivasi_kembali';
        $note = $request->input('note', $isCurrentlyActive ? 'Isolir Layanan' : 'Aktivasi Kembali Layanan');

        // Gerbang keputusan Admin (follow-up 2026-11-19, diperkuat lagi hari
        // ini, docs/plan/Rancangan_Monitoring_Isolir_Pelanggan.md §21) —
        // "Admin menandai mana yang harus diisolir, mana yang masih
        // ditoleransi; NOC mengeksekusi perintah Admin." Digerbangi lewat
        // STATUS kasus (`readyForIsolationGroup()`), BUKAN cuma kolom
        // `admin_decision` — begitu Admin "Eksekusi", kasus beneran pindah
        // tab ke "Siap Isolir" (lihat `IsolationCaseService::setAdminDecision()`);
        // kalau masih di tab "Menunggu Isolir" (`WAITING_ISOLATION`, belum
        // diputuskan ATAU ditoleransi), NOC tidak berhak isolir. Cuma
        // mengecek arah ISOLIR (bukan aktifkan-kembali) — DAN cuma kalau
        // kasusnya memang ada; isolir di luar jalur Monitoring Isolir (tidak
        // pernah masuk antrean) tidak punya apa pun untuk diputuskan, jadi
        // tidak digerbangi.
        //
        // `lockForUpdate()` + gerbang DIPINDAH KE DALAM transaksi yang sama
        // dengan `$customer->update()` (fix bug 2026-11-20): sebelumnya baris
        // kasus dibaca SEBELUM transaksi dibuka (tanpa lock) — dua klik
        // "Isolir" nyaris bersamaan dari dua tab/operator bisa LOLOS gerbang
        // berdua, karena keduanya baca status kasus yang sama sebelum salah
        // satunya selesai mengeksekusi. Dengan row lock di sini, klik kedua
        // menunggu klik pertama commit, baru baca ulang status kasus yang
        // sudah berubah (tidak lagi `readyForIsolationGroup()`) dan ditolak
        // dengan benar.
        $gateError = null;

        DB::transaction(function () use ($customer, $newStatus, $serviceStatus, $actionName, $note, $isCurrentlyActive, &$gateError) {
            if ($isCurrentlyActive && $customer->customerService) {
                $activeCase = IsolationCase::where('service_id', $customer->customerService->id)
                    ->where('active_slot', 1)
                    ->lockForUpdate()
                    ->first();

                if ($activeCase && ! in_array($activeCase->status, IsolationCaseStatus::readyForIsolationGroup(), true)) {
                    $gateError = $activeCase->admin_decision === IsolationAdminDecision::TOLERATE
                        ? "Pelanggan {$customer->full_name} masih ditoleransi Admin".($activeCase->admin_decision_note ? ': '.rtrim($activeCase->admin_decision_note, '.').'.' : '.')
                        : "Pelanggan {$customer->full_name} menunggu keputusan Admin (Eksekusi Isolir/Toleransi) sebelum bisa diisolir.";

                    return;
                }
            }

            $oldStatus = $customer->status;
            $customer->update(['status' => $newStatus]);

            if ($customer->customerService) {
                $customer->customerService->update(['service_status' => $serviceStatus]);
            }

            AuditLog::create([
                'user_id' => auth()->id(),
                'module' => 'customers',
                'action' => $actionName,
                'auditable_type' => Customer::class,
                'auditable_id' => $customer->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => ['status' => $newStatus, 'note' => $note],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);

            CustomerStatusLog::create([
                'customer_id' => $customer->id,
                'from_status' => $oldStatus,
                'to_status' => $newStatus,
                'changed_by' => auth()->id(),
                'note' => $note,
            ]);
        });

        if ($gateError) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $gateError], 422);
            }

            return redirect()->back()->with('error', $gateError);
        }

        // Monitoring Isolir (docs/plan/Rancangan_Monitoring_Isolir_Pelanggan.md
        // §21) — DIPANGGIL SETELAH status layanan berubah & transaksi di
        // atas COMMIT, SENGAJA DI LUAR transaksi itu (fix bug 2026-11-20):
        // sebelumnya ini ikut satu transaksi dengan aksi isolir/aktivasi-
        // kembali — kalau tracking kasus di sini lempar exception apa pun
        // (mis. `NumberSequenceService` gagal), SELURUH aksi billing di atas
        // ikut rollback, padahal itu aksi inti yang diminta NOC/Admin dan
        // harus tetap jalan terlepas dari subsistem monitoring. Kegagalan di
        // sini sekarang cuma dicatat (`markTrackingFailed()` → status kasus
        // `*_failed`, kelihatan di kartu "Gagal / Perlu Tindakan"), tidak
        // pernah menggagalkan permintaan yang sudah terjadi.
        if ($customer->customerService) {
            $isolationCases = app(IsolationCaseService::class);

            try {
                if ($isCurrentlyActive) {
                    $isolationCases->markIsolationSucceeded($customer->customerService, auth()->user());
                } else {
                    $isolationCases->markRestorationSucceeded($customer->customerService, auth()->user());
                }
            } catch (\Throwable $e) {
                report($e);
                $isolationCases->markTrackingFailed($customer->customerService, auth()->user(), $isCurrentlyActive, $e);
            }
        }

        $message = $isCurrentlyActive
            ? "Layanan pelanggan {$customer->full_name} berhasil diisolir."
            : "Layanan pelanggan {$customer->full_name} berhasil diaktifkan kembali.";

        if ($request->expectsJson() || $request->wantsJson()) {
            // Label literal ('ISOLIR'/'ACTIVE') dulu tidak sinkron dengan
            // badge List Pelanggan hasil refresh — badge list server-render
            // pakai nama master SubscriptionStatus (mis. "Suspended"), bukan
            // literal ini (lihat _status.blade.php). Ambil dari sumber yang
            // sama supaya label hasil toggle (optimistik) == label setelah
            // refresh halaman (bug user 2026-11-20).
            $statusLabel = SubscriptionStatus::where('code', $newStatus)->value('name') ?? strtoupper($newStatus);

            return response()->json([
                'success' => true,
                'message' => $message,
                'status' => $newStatus,
                'raw_status' => $newStatus,
                'status_label' => $statusLabel,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Show the form for creating a new customer.
     */
    public function create()
    {
        return view('customers.create', app(CustomerRegistrationService::class)->formData(request()->user()));
    }

    /**
     * Store a newly created customer in storage.
     */
    public function store(CustomerRegistrationRequest $request)
    {
        $validated = $request->validated();

        // Skip Survey — CustomerRegistrationRequest::authorize() sudah nolak
        // (403) kalau field ini truthy tapi actor gak punya permission
        // customers.registration.skip_survey, jadi di titik ini boolean-nya
        // sudah aman dipercaya.
        $skipSurvey = (bool) ($validated['skip_survey'] ?? false);
        unset($validated['skip_survey']);

        // Skip Survey lompat langsung ke antrean Pemasangan — pelanggan gak
        // pernah masuk antrean Survey teknisi maupun ACC Admin sama sekali
        // (lihat blok Skip Survey di bawah).
        //
        // Non-Skip-Survey TIDAK LAGI langsung `waiting_survey` (ADHOC-73,
        // Verifikasi Registrasi) — berhenti dulu di `registered` sampai
        // Admin/CS approve di CustomerRegistrationVerificationController,
        // yang baru memindahkan ke `waiting_survey` + bikin Task/FopTask
        // Survey. Lihat docs/plan/pendaftaran-pelanggan/analisa-verifikasi-registrasi.md.
        $status = $skipSurvey ? 'waiting_installation' : 'registered';

        $files = [
            'foto_rumah' => $request->file('foto_rumah'),
            'foto_kontrak' => $request->file('foto_kontrak'),
            'fab_document' => $request->file('fab_document'),
        ];

        // Data survey (Skip Survey) — bukan kolom customers, ditangani
        // terpisah di blok Skip Survey lewat CustomerSurvey::create().
        $surveyPhoto = $request->file('survey_photo');
        $nearestOdp = $validated['nearest_odp'] ?? null;
        $cableEstimationMeter = $validated['cable_estimation_meter'] ?? null;
        $difficultyLevel = $validated['difficulty_level'] ?? null;
        $requestedInstallationDate = $validated['requested_installation_date'] ?? null;
        unset($validated['survey_photo'], $validated['nearest_odp'], $validated['cable_estimation_meter'], $validated['difficulty_level'], $validated['requested_installation_date']);

        $actor = $request->user();

        $customer = DB::transaction(function () use ($validated, $actor, $status, $files, $skipSurvey, $surveyPhoto, $nearestOdp, $cableEstimationMeter, $difficultyLevel, $requestedInstallationDate) {
            // Customer + alamat + layanan lewat satu pintu yang juga dipakai
            // Bypass Pelanggan (CustomerRegistrationService, 2026-11-15).
            $customer = app(CustomerRegistrationService::class)->create($validated, $actor, $status, $files);

            // Evaluasi kelengkapan data → peringatan ke user.
            /** @var CustomerValidationService $validationService */
            $validationService = app(CustomerValidationService::class);
            $completenessResult = $validationService->validate($customer);

            if (! empty($completenessResult['missing_required'])) {
                $missingLabels = array_values($completenessResult['missing_required']);
                session()->flash('warning', 'Data pelanggan disimpan sebagai "'.ucwords(str_replace('_', ' ', $completenessResult['completeness_status'])).'", tetapi masih memerlukan data berikut agar Lengkap: '.implode(', ', $missingLabels));
            }

            if ($skipSurvey) {
                // 5. Skip Survey — Sales sudah input data survey lengkap di form
                //    registrasi. TIDAK ada Task/FopTask SURVEY yang lahir sama
                //    sekali (gak ada teknisi yang perlu disurvei-tugaskan), dan
                //    pelanggan langsung nangkring di antrean ACC Admin lewat
                //    status waiting_acc yang sudah di-set di atas.
                $surveyPhotoPath = null;
                if ($surveyPhoto instanceof UploadedFile) {
                    $surveyPhotoPath = FileUploadService::uploadSurveyPhoto($surveyPhoto, $customer, 'odp');
                }

                $note = 'Diinput oleh Sales saat Registrasi (Skip Survey).';

                CustomerSurvey::create([
                    'customer_id' => $customer->id,
                    'survey_status' => 'completed',
                    'nearest_odp' => $nearestOdp,
                    'cable_estimation_meter' => $cableEstimationMeter,
                    'difficulty_level' => $difficultyLevel,
                    // uploadSurveyPhoto('house') di atas nulis ke folder yang sama
                    // persis dipakai Laporan Survey teknisi — path-nya reuse, bukan
                    // upload dobel.
                    'house_photo' => $customer->foto_rumah,
                    'survey_photo' => $surveyPhotoPath,
                    'survey_note' => $note,
                    'technician_id' => auth()->id(),
                    'requested_installation_date' => $requestedInstallationDate,
                ]);

                // Status pelanggan langsung waiting_installation (skip ACC juga),
                // jadi titik normal yang bikin Task Pemasangan + FopTask anchor
                // (CustomerWorkflowService::transition() saat ACC approve) gak
                // pernah kepanggil di jalur ini. Bikin manual di sini, samain
                // dengan blok non-skip di bawah biar antrean Pemasangan tetap
                // konsisten kebentuk otomatis.
                Task::create([
                    'task_number' => app(NumberSequenceService::class)->taskNumber(),
                    'task_type' => TaskType::PEMASANGAN->value,
                    'title' => 'Pemasangan Baru: '.$customer->full_name,
                    'description' => null,
                    'pop_id' => $customer->pop_id,
                    'customer_id' => $customer->id,
                    'status' => TaskStatus::PENDING->value,
                    'created_by' => auth()->id() ?? 1,
                    'updated_by' => auth()->id() ?? 1,
                ]);

                app(FopTaskProvisioningService::class)->ensureForCustomer($customer, TaskType::PEMASANGAN);
            }
            // ELSE (non-Skip-Survey): TIDAK bikin Task/FopTask Survey di sini lagi
            // (ADHOC-73, Verifikasi Registrasi). Pelanggan berhenti dulu di status
            // `registered` — Task (SURVEY) + FopTask-nya baru kebentuk begitu
            // Admin/CS approve di CustomerRegistrationVerificationController::
            // approve(), supaya Task FOP gak kebanjiran entri yang belum
            // ditinjau siapa pun. Skip Survey TETAP tidak tersentuh (dikonfirmasi
            // user) — cabang if di atas tetap langsung bikin Task PEMASANGAN.
            // Lihat docs/plan/pendaftaran-pelanggan/analisa-verifikasi-registrasi.md.

            return $customer;
        });

        // Customer Lifecycle: siapa pun yang berwenang approve pendaftaran di
        // Region ini (customer_registration_verification.approve — lihat gate di
        // CustomerRegistrationVerificationController) dikasih tau ada
        // pendaftaran baru masuk (docs/plan/notifications/analisa-status-
        // implementasi-notifikasi.md §5, Tahap 3). Skip Survey tidak melewati
        // antrean approve itu (langsung waiting_installation), tapi tetap
        // diberitahu — bukan "perlu approve", sekadar "pelanggan baru masuk".
        $this->notifyRegistrationReviewers($customer);

        // Landing di detail (bukan list) setelah registrasi: registrasi = awal
        // workflow pelanggan (draft → survey → verifikasi), jadi user biasanya
        // lanjut kerja di record yang baru dibuat (lengkapi data, assign survey).
        // Sekalian menyeragamkan dengan update/ticket/task yang sudah ke detail.
        //
        // TAPI cuma kalau actor punya customers.detail.view — permission itu
        // independen dari customers.create (mis. Sales input-only lewat Role
        // Matrix). Tanpa cek ini, submit sukses tapi langsung ke-403 karena
        // redirect buta ke customers.show (dead end, data padahal tersimpan).
        // Fallback: balik ke form registrasi kosong, siap input berikutnya.
        return $this->redirectToCustomer($customer, 'customers.create')
            ->with('success', "Pelanggan {$validated['full_name']} berhasil ditambahkan dengan ID REG {$customer->customer_code}!");
    }

    /**
     * Penerima = siapa pun yang pegang permission
     * `customer_registration_verification.approve` DAN scope Region-nya nyakup
     * Region pelanggan ini (ALL_POP, atau SELECTED_POP/POP_TREE dengan target
     * Region yang sama) — bukan role hardcode (Admin Region/FOP/Sales di dokumen),
     * karena siapa yang benar-benar berwenang approve ditentukan Role Matrix,
     * bukan nama role. Actor sendiri dikecualikan (dia sudah tahu dia baru
     * daftar).
     */
    private function notifyRegistrationReviewers(Customer $customer): void
    {
        $users = app(EffectiveAccessService::class)
            ->usersWithPermission('customer_registration_verification.approve')
            ->where('id', '!=', auth()->id())
            ->where(function ($query) use ($customer) {
                $query->whereHas('roleScopes', fn ($q) => $q->where('scope_type', ScopeType::ALL_POP->value))
                    ->orWhereHas('roleScopes', fn ($q) => $q->whereIn('scope_type', [ScopeType::SELECTED_POP->value, ScopeType::POP_TREE->value])
                        ->whereHas('targets', fn ($t) => $t->where('pop_id', $customer->pop_id))
                    );
            })
            ->get();

        foreach ($users as $user) {
            $title = 'Pendaftaran Baru: '.$customer->full_name;
            $message = "Pelanggan {$customer->full_name} (REG {$customer->customer_code}) baru mendaftar, perlu diperiksa.";

            $user->notify(new AppNotification(
                title: $title,
                message: $message,
                actionUrl: route('customers.show', $customer->id, false),
                type: NotificationType::INFO
            ));

            // Push device (ADHOC-288 Tahap 6, event disetujui #4). Copy
            // TERPISAH dari $title/$message in-app di atas — lockscreen cuma
            // nunjukin title+1 baris, jadi langsung bilang "perlu diperiksa"
            // + nomor REG tanpa nunggu buka dropdown (2026-11-09, copywriting
            // review).
            $user->notify(new AppPushNotification(
                'Perlu Diperiksa: '.$customer->full_name,
                "Pendaftaran baru REG {$customer->customer_code}. Verifikasi sebelum lanjut proses.",
                route('customers.show', $customer->id, false)
            ));
        }
    }

    /**
     * Assign a survey to a technician and transition status to waiting_survey.
     */
    public function assignSurvey(Request $request, Customer $customer, CustomerWorkflowService $workflowService)
    {
        abort_unless(auth()->user()->hasPermission('customers.update'), 403);

        $validated = $request->validate([
            'technician_id' => 'required|exists:users,id',
            'scheduled_date' => 'required|date',
            'note' => 'nullable|string',
        ]);

        DB::transaction(function () use ($customer, $validated, $workflowService) {
            // Create the initial customer_surveys record with pending status
            CustomerSurvey::create([
                'customer_id' => $customer->id,
                'technician_id' => $validated['technician_id'],
                'survey_date' => $validated['scheduled_date'],
                'assigned_at' => now(),
                'survey_status' => 'pending',
                'survey_note' => $validated['note'] ?? null,
            ]);

            // Transition customer status
            $workflowService->transition($customer, WorkflowTransition::WAITING_SURVEY, 'Assigned to survey');
        });

        return redirect()->back()->with('success', 'Pelanggan berhasil di-assign ke tim survey.');
    }

    /**
     * Show the form for editing the specified customer.
     */
    public function edit(Customer $customer)
    {
        if (! $customer->exists) {
            $customer = Customer::findOrFail(request()->route('customer'));
        }

        $this->authorizeCustomerPopScope($customer);

        // Fase 5.4 — $districts dead weight (form edit pakai cascade async). Buang.
        $user = request()->user();
        // Restriksi Paket per Role (Skema 1) — kalau paket pelanggan saat ini
        // sudah di luar daftar restriksi (data lama), tetap disertakan biar
        // select tidak diam-diam "mencopot" paket yang sedang dipakai.
        $packages = InternetPackage::availableFor($user)->orderBy('name')->get();
        if ($customer->internet_package_id && ! $packages->contains('id', $customer->internet_package_id)) {
            $current = InternetPackage::find($customer->internet_package_id);
            if ($current) {
                $packages->push($current);
            }
        }
        $cities = City::orderBy('name')->get();
        $pops = Pop::forUser()->where('type', 'cabang')->get();
        // Dropdown Region → POP dan Region → Distribusi (dua cabang paralel,
        // BUKAN berantai lewat POP — Distribusi adalah anak Region,
        // bukan anak POP, ADHOC-312: satu Distribusi lazim dipakai
        // bareng lebih dari satu POP dalam Region yang sama). Dulu
        // Distribusi memuat SEMUA baris lintas region (bocor ke pop_admin
        // region lain, dan tetap pre-select distribusi lama saat pindah
        // Region). Sekarang cuma POP/Distribusi di bawah Region dalam
        // scope user — penyaringan per pilihan dilakukan di klien lewat
        // data-* option, validasi aslinya tetap di update().
        $miniPops = Pop::where('type', 'mini_pop')
            ->whereIn('parent_id', $pops->pluck('id'))
            ->orderBy('name')
            ->get(['id', 'parent_id', 'name', 'pop_code']);
        $distributions = Distribution::whereIn('pop_id', $pops->pluck('id'))->orderBy('code')->get();
        // Dropdown POP & Distribusi dikunci kalau pra-pemasangan atau
        // user tanpa izin atur jaringan — rumus yang sama dengan update().
        $networkLockReason = $this->networkLockReason($customer, $user);
        $networkLockMessage = $networkLockReason !== null
            ? 'POP & Distribusi '.self::NETWORK_LOCK_MESSAGES[$networkLockReason]
            : null;

        // Keterangan pindah Region di form (ADHOC-107 R4): berapa piutang yang
        // wajib lunas dulu, dan tagihan bulan berjalan mana yang akan ikut
        // pindah — supaya admin tahu SEBELUM submit, bukan dari pesan error.
        $relocationBlocking = CustomerRelocationService::blockingSummary($customer);
        $relocationMovable = CustomerRelocationService::movableSummary($customer);

        // Skema 3 (2026-09-12) — dropdown ID Sales/Agent di form Detail
        // Pelanggan. Berbasis `is_package_restricted`, bukan hardcode role
        // 'sales' — lihat komentar di create().
        $salesUsers = User::whereHas('role', fn ($q) => $q->where('is_package_restricted', true))->orderBy('name')->get();
        $referralAgents = CustomerRegistrationService::referralAgentOptions($user, $customer->referral_agent_user_id);
        $restrictedRoleNames = Role::where('is_package_restricted', true)->pluck('name');

        // Step 7 (Parameter Teknis) Edit Pelanggan sekarang juga menampilkan &
        // mengedit detail perangkat/jaringan terstruktur (device_type, SN, WiFi,
        // ODP/OLT, dst) yang aslinya cuma diisi teknisi lewat Laporan Pemasangan
        // — lihat CustomerInstallationController::storePemasangan(). Wajib
        // eager-load: Model::preventLazyLoading() aktif di luar production
        // (AppServiceProvider), akses $customer->customerDevice tanpa ini
        // meledak di test & lokal.
        $customer->load(['customerDevice', 'customerTechnicalDetail', 'additionalDevices.inventorySerial', 'referralAgent:id,name']);

        // Nilai awal step 7 = nilai yang tampil di Detail Pelanggan (urutan
        // cadangan Gudang → customer_devices → detail teknis → kolom lama),
        // bukan cuma customer_devices — dulu SN pelanggan migrasi (mis. Siti
        // Juariyah) tampil di Detail tapi kosong di sini. Nilai lama yang
        // tidak lolos validasi Edit dikembalikan sebagai `hints`, bukan diisi.
        $devicePrefill = CustomerDeviceProfileService::editPrefill($customer);

        return view('customers.edit', compact('customer', 'packages', 'cities', 'pops', 'miniPops', 'distributions', 'networkLockReason', 'networkLockMessage', 'relocationBlocking', 'relocationMovable', 'devicePrefill', 'salesUsers', 'referralAgents', 'restrictedRoleNames'));
    }

    /**
     * Update the specified customer in storage.
     */
    public function update(Request $request, Customer $customer)
    {
        // Ensure customer is resolved even if route model binding is bypassed in tests
        if (! $customer->exists) {
            $customer = Customer::findOrFail($request->route('customer'));
        }

        $this->authorizeCustomerPopScope($customer);

        // Sama seperti jalur registrasi (CustomerRegistrationRequest): kolom
        // rupiah diketik berformat ribuan. `tax_percent` bukan rupiah, jadi
        // sengaja dilewat.
        $request->merge(RupiahInput::parseKeys(
            $request->only(['discount_amount', 'other_fee']),
            'discount_amount',
            'other_fee',
        ));

        // POP & Distribusi terkunci di Edit kalau pelanggan masih
        // pra-pemasangan ATAU user tidak punya izin atur jaringan — lihat
        // networkLockReason(). Pakai status di DB, bukan input `status`
        // (hidden field yang bisa dikirim apa saja).
        $networkLockReason = $this->networkLockReason($customer, $request->user());

        // POP & Distribusi cuma boleh berubah lewat Edit kalau Region
        // (pop_id) ikut dipindah — keputusan user 2026-09-28. Edit data lain
        // (nomor HP, alamat, paket, ...) TIDAK menyentuh keduanya: rule
        // `exclude` membuang field itu dari $validated, jadi
        // $customer->update($validated) gak pernah menulisnya. Dulu form
        // selalu mengirim nilai dropdown berantai — pelanggan legacy yang
        // distribusinya belum di bawah POP kehilangan distribution_id
        // dan CID-nya dibuat ulang hanya karena admin ganti nomor HP.
        // Atur POP/Distribusi tanpa pindah Region tetap lewat modal
        // "Atur POP & Distribusi" (CustomerNetworkAssignmentController).
        $popChanging = (int) $request->input('pop_id') !== (int) $customer->pop_id;

        // Layanan yang sudah pernah ditagih TIDAK boleh dilepas dari Edit —
        // paket kosong dulu berarti customer_services dihapus, dan FK
        // invoices ikut menyapu seluruh tagihan + pembayaran pelanggan
        // (keputusan user 2026-09-28). Sekarang paket jadi wajib; melepas
        // layanan cuma boleh untuk calon pelanggan yang belum pernah ditagih.
        $serviceHasInvoices = $customer->customerService
            && Invoice::where('customer_service_id', $customer->customerService->id)->exists();

        // Redaman diketik `-19,5` (koma Indonesia) — lihat RedamanInput.
        $request->merge(RedamanInput::fromRequest($request, 'initial_attenuation'));

        // Beli Putus = tanpa masa kontrak — sama seperti
        // CustomerRegistrationRequest. Field yang di-disable gak ikut
        // terkirim, jadi tanpa merge ini nilai lama (mis. 12 dari Sewa
        // sebelumnya) diam-diam tetap nempel setelah ganti ke Beli.
        if ($request->input('jenis_kontrak') === 'beli') {
            $request->merge(['contract_period_months' => null]);
        }

        $validated = $request->validate([
            'full_name' => 'required|string|max:150',
            'identity_number' => 'nullable|string|max:50',
            'gender' => 'nullable|string|max:20',
            'primary_phone' => 'required|string|max:20',
            'alternative_phone' => 'nullable|string|max:20',
            'npwp' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:100',
            'registration_date' => 'required|date',
            'pop_id' => [
                'required',
                'exists:pops,id',
                // Pindah Region cuma ke Region dalam scope user — dropdown sudah
                // difilter Pop::forUser(), tapi PUT langsung ke endpoint bisa
                // mengirim pop_id region mana pun (larangan RBAC #3).
                function ($attribute, $value, $fail) use ($customer) {
                    if ((int) $value === (int) $customer->pop_id) {
                        return;
                    }

                    if (! Pop::forUser()->where('type', 'cabang')->whereKey($value)->exists()) {
                        $fail('Region tujuan berada di luar akses Anda.');

                        return;
                    }

                    // REQ ID (customer_code) permanen saat pindah Region, dan
                    // unik per (pop_id, customer_code) — tanpa cek ini
                    // tabrakan di Region tujuan meledak jadi QueryException 500.
                    $bentrok = Customer::where('pop_id', $value)
                        ->where('customer_code', $customer->customer_code)
                        ->whereKeyNot($customer->id)
                        ->exists();
                    if ($bentrok) {
                        $fail("REQ ID {$customer->customer_code} sudah dipakai pelanggan lain di Region tujuan.");

                        return;
                    }

                    // Pindah Region wajib lunas PIUTANG dulu (keputusan user
                    // 2026-09-28, K6/K8): tunggakan bulan-bulan sebelumnya
                    // dan tagihan yang sudah dicicil sebagian. Tagihan bulan
                    // berjalan yang belum dibayar sama sekali ikut pindah
                    // (CustomerObserver::updated()). Aturan lengkap &
                    // satu-satunya definisi: CustomerRelocationService.
                    // CustomerObserver::updating() menegakkan aturan yang sama
                    // sebagai lapis kedua untuk jalur di luar form ini.
                    $summary = CustomerRelocationService::blockingSummary($customer);
                    if ($summary['count'] > 0) {
                        $fail(CustomerRelocationService::blockingMessage($summary));
                    }
                },
            ],
            // POP & Distribusi — aturan hierarki satu sumber
            // (NetworkAssignmentService::miniPopBelongsToPop()/
            // distributionBelongsToPop()), sama dengan modal staf, API, dan
            // CustomerObserver::updating(). Pilihan yang tidak cocok DITOLAK,
            // bukan dikosongkan diam-diam, supaya admin tahu harus memilih
            // ulang. Kalau terkunci (pra-pemasangan / tanpa izin atur
            // jaringan), cuma boleh dikosongkan: POP & Distribusi region
            // lama dilepas observer, yang baru diatur lewat modal oleh
            // pemegang izin.
            'mini_pop_id' => ! $popChanging ? ['exclude'] : [
                'nullable',
                'exists:pops,id',
                function ($attribute, $value, $fail) use ($request, $networkLockReason) {
                    if ($networkLockReason !== null) {
                        $fail('POP '.self::NETWORK_LOCK_MESSAGES[$networkLockReason]);

                        return;
                    }
                    if (! NetworkAssignmentService::miniPopBelongsToPop($value, $request->input('pop_id'))) {
                        $fail('POP yang dipilih bukan milik Region ini.');
                    }
                },
            ],
            'distribution_id' => ! $popChanging ? ['exclude'] : [
                'nullable',
                'exists:distributions,id',
                function ($attribute, $value, $fail) use ($request, $networkLockReason) {
                    if ($networkLockReason !== null) {
                        $fail('Distribusi '.self::NETWORK_LOCK_MESSAGES[$networkLockReason]);

                        return;
                    }
                    // Distribusi anak Region, BUKAN anak POP (ADHOC-312)
                    // — gak perlu POP dipilih dulu.
                    if (! NetworkAssignmentService::distributionBelongsToPop($value, $request->input('pop_id'))) {
                        $fail('Distribusi yang dipilih bukan milik Region ini.');
                    }
                },
            ],
            'address' => 'nullable|string',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'city_id' => 'nullable|exists:cities,id',
            'district_id' => 'nullable|exists:districts,id',
            'village_id' => 'nullable|exists:villages,id',
            'internet_package_id' => [
                $serviceHasInvoices ? 'required' : 'nullable',
                'exists:internet_packages,id',
                // Restriksi Paket per Role (Skema 1) — sama seperti
                // CustomerRegistrationRequest, lihat komentar di sana.
                function ($attribute, $value, $fail) use ($request) {
                    // Fail-open selama restricted_packages masih kosong sama
                    // sekali — lihat InternetPackage::scopeAvailableFor().
                    if ($value && $request->user()?->role?->is_package_restricted
                        && RestrictedPackage::query()->exists()
                        && ! RestrictedPackage::where('package_id', $value)->exists()) {
                        $fail('Paket yang dipilih tidak termasuk daftar paket yang diizinkan untuk role Anda.');
                    }
                },
            ],
            'contract_period_months' => 'nullable|integer|min:1',
            'discount_amount' => 'nullable|numeric|min:0',
            'tax_percent' => 'nullable|numeric|between:0,100',
            'other_fee' => 'nullable|numeric|min:0',
            // jenis_kontrak — sama seperti Registrasi, gak pernah divalidasi
            // sebelum ini (2026-09-12) meski inputnya sudah ada di form
            // Registrasi. Simpan ke customer_services.contract_type.
            'jenis_kontrak' => 'nullable|string|in:sewa,beli',

            // Referrals — kolom lama (varchar) dipertahankan (data lama),
            // FK baru (Skema 3) di bawah.
            'sales_code' => 'nullable|string|max:30',
            'agent_code' => 'nullable|string|max:30',
            'referral_customer_code' => 'nullable|string|max:30',
            'sales_user_id' => 'nullable|exists:users,id',
            'referral_agent_user_id' => ['nullable', 'integer', new ReferralAgentAccount($customer->referral_agent_user_id)],
            'referral_customer_id' => ['nullable', 'exists:customers,id', Rule::notIn([$customer->id])],

            // ont_sn/odp_code/olt_code/vlan_id (kolom ringan legacy di tabel
            // customers) SENGAJA DICABUT dari validasi (2026-09-12, atas
            // permintaan user) — Edit Pelanggan sudah punya penggantinya yang
            // lebih lengkap: Informasi Perangkat Aktif + Distribusi Jaringan
            // Detail di bawah (customer_devices/customer_technical_details).
            // Kalau rule-nya dibiarkan 'nullable' di sini padahal formnya
            // sudah gak kirim field itu sama sekali, Laravel tetap masukin
            // key-nya ke $validated sebagai null (rule ada = key ikut
            // divalidasi walau absen) — $customer->update($validated) lalu
            // diam-diam nge-null-in kolom lama itu tiap kali Edit disimpan.
            // Kolom customers-nya SENDIRI tidak dihapus (data lama/import
            // tetap ada), cuma jalur tulis dari Edit yang dicabut.

            // Detail perangkat & distribusi jaringan TERSTRUKTUR (2026-09-12) —
            // field yang sama persis dengan Laporan Pemasangan
            // (CustomerInstallationController::storePemasangan()), ditulis ke
            // customer_devices & customer_technical_details. SEMUA nullable:
            // beda dari alur teknisi (wifi_ssid/odp_number dkk wajib di sana
            // karena syarat gerbang Aktivasi), di sini cuma koreksi data admin
            // — gak ada gerbang workflow yang perlu ditegakkan.
            'device_type' => 'nullable|string|in:modem,ont,onu,router,other',
            'brand' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'serial_number' => 'nullable|string|max:100',
            'mac_address' => ['nullable', 'string', 'max:17', 'regex:/^([0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}$/'],
            'connection_mode' => 'nullable|string|in:bridge,router,pppoe,static,dhcp,other',
            'pppoe_username' => 'nullable|string|max:150',
            'pppoe_password' => 'nullable|string|max:150',
            'wifi_ssid' => 'nullable|string|max:150',
            'wifi_password' => 'nullable|string|max:150',
            'odp_number' => 'nullable|string|max:100',
            'odp_port' => 'nullable|string|max:50',
            'olt_number' => 'nullable|string|max:50',
            'olt_slot' => 'nullable|string|max:20',
            'olt_port' => 'nullable|string|max:50',
            'vlan' => 'nullable|string|max:20',
            'router_number' => 'nullable|string|max:50',
            'initial_attenuation' => RedamanInput::RULE,

            // Status
            'status' => 'required|string|max:50',
        ]);

        $validated['updated_by'] = auth()->id();

        // SN perangkat: tolak kalau tabrakan dengan pelanggan lain / perangkat
        // utama Gudang, peringatkan kalau tercatat di stok Gudang. Sebelum
        // upload file supaya penolakan tidak meninggalkan berkas yatim.
        $serialWarning = null;
        if (array_key_exists('serial_number', $validated)) {
            $serialCheck = app(CustomerDeviceSerialGuard::class)->check($customer, $validated['serial_number']);
            if ($serialCheck['blocking']) {
                return back()->withErrors(['serial_number' => $serialCheck['blocking']])->withInput();
            }
            $serialWarning = $serialCheck['warning'];
        }

        // Skema 3 (2026-09-12) — sama seperti store(): actor ber-role
        // restricted paket gak boleh pindahkan sales_user_id pelanggan ke
        // orang lain (berbasis `is_package_restricted`, bukan hardcode
        // 'sales' — lihat komentar create()), dan referral agent cuma
        // berlaku dari actor ber-akses Daftar Agent (`agents.view`).
        $actor = $request->user();
        if ($actor->role?->is_package_restricted) {
            $validated['sales_user_id'] = $actor->id;
        }
        if (! $actor->hasPermission('agents.view')) {
            unset($validated['referral_agent_user_id']);
        }

        $statusMapping = [
            'active' => 'aktif',
            'suspended' => 'isolir',
            'terminated' => 'berhenti',
            'rejected' => 'nonaktif',
            'waiting_survey' => 'survey',
            'surveyed' => 'survey',
            'waiting_installation' => 'menunggu_pemasangan',
            'installed' => 'menunggu_pemasangan',
            'registered' => 'calon_pelanggan',
        ];
        // Lokal, tak dipersist ke customers (kolom customer_status di-drop).
        $serviceStatus = $statusMapping[$validated['status']] ?? 'calon_pelanggan';

        $originalFiles = Customer::query()
            ->whereKey($customer->getKey())
            ->first(['foto_rumah', 'foto_kontrak'])
            ?->only(['foto_rumah', 'foto_kontrak']) ?? [
                'foto_rumah' => null,
                'foto_kontrak' => null,
            ];

        // Handle deletions
        if ($request->input('delete_foto_rumah') == '1') {
            $validated['foto_rumah'] = null;
        } else {
            $validated['foto_rumah'] = $customer->foto_rumah;
        }
        if ($request->input('delete_foto_kontrak') == '1') {
            $validated['foto_kontrak'] = null;
        } else {
            $validated['foto_kontrak'] = $customer->foto_kontrak;
        }

        // Handle new uploads
        if ($request->hasFile('foto_rumah')) {
            $validated['foto_rumah'] = FileUploadService::uploadSurveyPhoto($request->file('foto_rumah'), $customer, 'house');
        }
        if ($request->hasFile('foto_kontrak')) {
            $validated['foto_kontrak'] = FileUploadService::uploadInstallationPhoto($request->file('foto_kontrak'), $customer, 'kontrak');
        }

        // Paket SEBELUM transaksi — dibandingkan dengan paket baru di langkah
        // 3 untuk tahu apakah ini benar-benar ganti paket (bukan sekadar
        // save ulang form dengan paket yang sama). $customer->internet_package_id
        // sendiri ditulis ulang oleh $customer->update($validated) di langkah 1,
        // jadi harus ditangkap SEBELUM transaksi jalan.
        $currentPackageId = $customer->customerService?->internet_package_id;

        // Hasil koreksi tagihan terbit (langkah 3a) — diisi di dalam
        // transaksi, dibaca sesudahnya untuk pesan ke admin.
        $invoiceCorrection = null;

        try {
            DB::transaction(function () use ($customer, $validated, $serviceStatus, $currentPackageId, &$invoiceCorrection) {
                // 1. Update customer record. CID ikut dibuat ulang di sini oleh
                // CustomerObserver::updating() kalau Region/POP/Distribusi
                // berubah atau CID masih kosong (ADHOC-107 R3) — controller tidak
                // menghitung CID sendiri lagi.
                $customer->update($validated);

                // 1a. Update device & detail teknis terstruktur (2026-09-12) — field
                // ini SEBELUMNYA cuma bisa ditulis teknisi lewat Laporan Pemasangan
                // (CustomerInstallationController::storePemasangan()); sekarang Edit
                // Pelanggan juga jadi penulis kedua ke customer_devices &
                // customer_technical_details. SADAR risikonya: dua controller nulis
                // ke tabel yang sama — kalau nanti field ini perlu ditarik lagi jadi
                // read-only di sini, baca balik diskusi di riwayat task ini dulu.
                // Field yang TIDAK dikirim sama sekali tidak disentuh — dulu
                // `$validated[...] ?? null` menyamakan "tidak dikirim" dengan
                // "dikosongkan", jadi request yang tidak lengkap menghapus SN,
                // PPPoE, nomor OLT (bahan CID), dst. Field yang dikirim kosong
                // tetap mengosongkan (ConvertEmptyStringsToNull → null tapi
                // key-nya ada), jadi admin masih bisa sengaja mengosongkan.
                $deviceFields = [
                    'device_type' => $validated['device_type'] ?? null,
                    'brand' => $validated['brand'] ?? null,
                    'model' => $validated['model'] ?? null,
                    'serial_number' => $validated['serial_number'] ?? null,
                    'mac_address' => $validated['mac_address'] ?? null,
                    'wifi_ssid' => $validated['wifi_ssid'] ?? null,
                    'wifi_password' => $validated['wifi_password'] ?? null,
                    'connection_mode' => $validated['connection_mode'] ?? null,
                    'pppoe_username' => $validated['pppoe_username'] ?? null,
                    'pppoe_password' => $validated['pppoe_password'] ?? null,
                ];
                // updateOrCreate cuma nulis kolom yang disebutkan — kolom lain milik
                // baris ini (ip_address, technical_note, dst) tidak tersentuh. Baris
                // baru cuma dibuat kalau ADA isian ATAU barisnya sudah ada (biar admin
                // tetap bisa mengosongkan field yang sudah pernah diisi teknisi).
                $deviceFields = array_intersect_key($deviceFields, $validated);
                $deviceExists = CustomerDevice::where('customer_id', $customer->id)->exists();
                // `customer_devices.device_type` NOT NULL tanpa default — jenis
                // kosong TIDAK PERNAH ditulis. Perangkat yang sudah ada: jenis
                // lama dipertahankan (dulu memilih "Belum diisi" = error 500).
                // Perangkat baru dari data lain (SN/MAC/PPPoE diisi tanpa
                // jenis): jadi "other" (Lainnya), bukan tebakan ONT/Router.
                if ($deviceExists && array_key_exists('device_type', $deviceFields) && blank($deviceFields['device_type'])) {
                    unset($deviceFields['device_type']);
                } elseif (! $deviceExists && array_filter($deviceFields) && blank($deviceFields['device_type'] ?? null)) {
                    $deviceFields['device_type'] = 'other';
                }
                if ($deviceFields !== [] && (array_filter($deviceFields) || $deviceExists)) {
                    $customer->customerDevice()->updateOrCreate(['customer_id' => $customer->id], $deviceFields);
                }

                // Sinkron dua salinan SN lain supaya ketiganya sama — pembaca
                // lama (Peta Infrastruktur, kolom "SN ONT", webhook cadangan)
                // masih baca `ont_sn`/`router_or_ont_serial`. Cuma kalau field
                // dikirim (tidak dikirim = tidak disentuh); dikosongkan di Edit
                // ikut mengosongkan. Baris detail teknis TIDAK dibuat baru —
                // kolom wajib lainnya milik alur Pemasangan.
                if (array_key_exists('serial_number', $validated)) {
                    $customer->update(['ont_sn' => $validated['serial_number']]);
                    CustomerTechnicalDetail::where('customer_id', $customer->id)->first()
                        ?->update(['router_or_ont_serial' => $validated['serial_number']]);
                }

                $technicalFields = [
                    'odp_number' => $validated['odp_number'] ?? null,
                    'odp_port' => $validated['odp_port'] ?? null,
                    'olt_number' => $validated['olt_number'] ?? null,
                    'olt_slot' => $validated['olt_slot'] ?? null,
                    'olt_port' => $validated['olt_port'] ?? null,
                    'vlan' => $validated['vlan'] ?? null,
                    'router_number' => $validated['router_number'] ?? null,
                    'initial_attenuation' => $validated['initial_attenuation'] ?? null,
                ];
                $technicalFields = array_intersect_key($technicalFields, $validated);
                if ($technicalFields !== [] && (array_filter($technicalFields) || CustomerTechnicalDetail::where('customer_id', $customer->id)->exists())) {
                    $customer->customerTechnicalDetail()->updateOrCreate(['customer_id' => $customer->id], $technicalFields);
                }

                // 2. Update address record
                $cityName = null;
                if (! empty($validated['city_id'])) {
                    $cityName = City::where('id', $validated['city_id'])->value('name');
                }
                $districtName = null;
                if (! empty($validated['district_id'])) {
                    $districtName = District::where('id', $validated['district_id'])->value('name');
                }
                $villageName = null;
                if (! empty($validated['village_id'])) {
                    $villageName = Village::where('id', $validated['village_id'])->value('name');
                }

                $customer->customerAddress()->updateOrCreate([], [
                    'full_address' => $validated['address'] ?? null,
                    'province' => 'Jawa Timur',
                    'city' => $cityName,
                    'district' => $districtName,
                    'village' => $villageName,
                    'city_id' => $validated['city_id'] ?? null,
                    'district_id' => $validated['district_id'] ?? null,
                    'village_id' => $validated['village_id'] ?? null,
                    'latitude' => $validated['latitude'] ?? null,
                    'longitude' => $validated['longitude'] ?? null,
                    'house_photo' => $validated['foto_rumah'] ?? null,
                    'contract_photo' => $validated['foto_kontrak'] ?? null,
                ]);

                // 3. Update customer service
                if (! empty($validated['internet_package_id'])) {
                    $package = InternetPackage::findOrFail($validated['internet_package_id']);

                    // Guard yang sama dipakai CustomerPackageService::change() —
                    // ganti paket (termasuk dari Edit Pelanggan ini) diblok kalau
                    // perangkat tambahan pelanggan melebihi batas paket baru.
                    // Cuma dicek kalau paketnya BENAR-BENAR berubah — save ulang
                    // form dengan paket yang sama tidak boleh ketahan guard ini.
                    if ($package->id !== $currentPackageId) {
                        app(CustomerPackageService::class)->assertAdditionalDevicesWithinLimit($customer, $package);
                    }

                    $monthlyPrice = (float) $package->monthly_price;
                    $discount = (float) ($validated['discount_amount'] ?? 0.00);
                    $ppn = (float) ($validated['tax_percent'] ?? 0.00);
                    $otherFee = (float) ($validated['other_fee'] ?? 0.00);

                    // Calculate total bill — SENGAJA TIDAK ikutkan $otherFee (2026-09-14).
                    // customer_services.total_monthly_bill wajib murni tagihan bulanan
                    // berulang: GenerateMonthlyInvoicesCommand men-generate Tagihan
                    // Bulanan sungguhan cuma dari monthly_price+discount+ppn, TIDAK
                    // PERNAH baca other_fee sama sekali (lihat komentarnya). other_fee
                    // (materai dkk) cuma sekali di Tagihan Awal/Registrasi —
                    // InitialInvoiceService::calculate() docblock eksplisit: "TIDAK
                    // PERNAH ikut tagihan bulanan". Dulu di sini malah di-fold ke
                    // total_monthly_bill, bikin field itu berbohong soal nominal
                    // tagihan bulanan asli (temuan nyata: CID C1X4ARQ000004). Kolom
                    // other_fee TETAP disimpan (baris di bawah), cuma tidak lagi
                    // menambah total_monthly_bill.
                    $discountedPrice = max(0, $monthlyPrice - $discount);
                    $totalBill = $discountedPrice * (1 + $ppn / 100);

                    $downLabel = isset($package->download_speed_mbps) ? $package->download_speed_mbps.' Mbps' : null;
                    $upLabel = isset($package->upload_speed_mbps) ? $package->upload_speed_mbps.' Mbps' : null;

                    $activationDate = $validated['registration_date'] ?? null;
                    $dueDate = null;
                    if ($activationDate) {
                        $dueDate = Carbon::parse($activationDate)->addMonth()->format('Y-m-d');
                    }

                    $customer->customerService()->updateOrCreate([], [
                        'internet_package_id' => $package->id,
                        'package_name_snapshot' => $package->name,
                        'download_speed_snapshot' => $downLabel,
                        'upload_speed_snapshot' => $upLabel,
                        'monthly_price' => $monthlyPrice,
                        'discount' => $discount,
                        'ppn' => $ppn,
                        'other_fee' => $otherFee,
                        'total_monthly_bill' => $totalBill,
                        'activation_date' => $activationDate,
                        'due_date' => $dueDate,
                        'billing_cycle' => 'monthly',
                        'service_status' => $serviceStatus,
                        'billing_status' => ($validated['status'] === 'active' || $serviceStatus === 'aktif') ? 'active' : 'pending',
                        'contract_type' => $validated['jenis_kontrak'] ?? null,
                    ]);

                    // 3a. Ganti paket dari Edit = KOREKSI DATA, bukan pindah
                    // paket (keputusan user 2026-12-04): tidak prorata, tagihan
                    // BULANAN terbit yang belum dibayar sama sekali ikut harga
                    // penuh paket baru. Pindah paket sungguhan tetap lewat
                    // Ganti Paket (prorata). Aturan & alasannya di
                    // CustomerPackageCorrectionService. Cuma saat paket
                    // BENAR-BENAR berubah — simpan ulang form tidak menyentuh
                    // tagihan.
                    if ($currentPackageId !== null && $package->id !== $currentPackageId) {
                        $invoiceCorrection = app(CustomerPackageCorrectionService::class)
                            ->syncIssuedInvoices($customer->customerService()->firstOrFail());
                    }
                } elseif (! $customer->customerService || ! Invoice::where('customer_service_id', $customer->customerService->id)->exists()) {
                    // Jaring kedua di bawah rule `required` di atas — layanan yang
                    // punya tagihan tidak pernah dihapus dari sini (FK invoices
                    // juga restrictOnDelete sejak 2026-09-28).
                    $customer->customerService()->delete();
                }

                // 4. Evaluate data completeness via service and flash warning to user
                $customer->load('customerService');
                /** @var CustomerValidationService $validationService */
                $validationService = app(CustomerValidationService::class);
                $completenessResult = $validationService->validate($customer);

                if (! empty($completenessResult['missing_required'])) {
                    $missingLabels = array_values($completenessResult['missing_required']);
                    session()->flash('warning', 'Data pelanggan berhasil diperbarui dengan status "'.ucwords(str_replace('_', ' ', $completenessResult['completeness_status'])).'", tetapi masih memerlukan data berikut agar Lengkap: '.implode(', ', $missingLabels));
                }
            });
        } catch (CustomerRelocationBlockedException $e) {
            // Lapis kedua guard pindah Region (CustomerObserver::updating())
            // menolak — mis. tagihan terbit di antara validasi dan simpan.
            // Transaksi sudah di-rollback; tampilkan sebagai error validasi,
            // bukan halaman 500.
            return back()->withErrors(['pop_id' => $e->getMessage()])->withInput();
        } catch (\RuntimeException $e) {
            // CustomerPackageService::assertAdditionalDevicesWithinLimit()
            // menolak ganti paket — pelanggan punya perangkat tambahan
            // melebihi batas paket baru. Transaksi sudah di-rollback;
            // tampilkan sebagai error validasi, bukan halaman 500.
            return back()->withErrors(['internet_package_id' => $e->getMessage()])->withInput();
        }

        foreach ($originalFiles as $field => $path) {
            if ($path && $path !== ($validated[$field] ?? null)) {
                $disk = Storage::disk('public');
                $disk->delete($path);

                $absolutePath = $disk->path($path);
                if (File::isFile($absolutePath)) {
                    File::delete($absolutePath);
                }
            }
        }

        if ($serialWarning) {
            // Digabung, bukan ditimpa: flash 'warning' kelengkapan data di atas
            // memakai key yang sama.
            session()->flash('warning', trim(session('warning', '').' '.$serialWarning));
        }

        if ($invoiceCorrection !== null) {
            if ($invoiceCorrection['synced']->isNotEmpty()) {
                session()->flash('info', 'Tagihan belum dibayar disesuaikan ke paket baru (harga penuh, tanpa prorata): '
                    .$invoiceCorrection['synced']->map(fn (Invoice $invoice) => "{$invoice->invoice_number} ({$invoice->billing_period})")->implode(', ').'.');
            }

            // Tagihan yang sudah menerima uang tidak diubah — admin wajib
            // tahu supaya selisihnya diurus manual, bukan lolos tanpa jejak.
            if ($invoiceCorrection['skipped']->isNotEmpty()) {
                session()->flash('warning', trim(session('warning', '').' Tagihan sudah dibayar (sebagian/lunas) TIDAK diubah, selisih paket perlu diurus manual: '
                    .$invoiceCorrection['skipped']->map(fn (Invoice $invoice) => "{$invoice->invoice_number} ({$invoice->billing_period}, {$invoice->invoice_status->label()})")->implode(', ').'.'));
            }
        }

        return $this->redirectToCustomer($customer)->with('success', "Data pelanggan {$customer->full_name} berhasil diperbarui!");
    }

    /**
     * Akhiran pesan kunci POP/Distribusi di Edit, per alasan kunci.
     */
    private const NETWORK_LOCK_MESSAGES = [
        'status' => 'baru bisa diatur setelah pemasangan dimulai. Sebelum itu cuma Region yang boleh dipilih.',
        'permission' => 'cuma bisa diatur oleh pengguna yang berhak mengatur jaringan pelanggan. Pindah Region tetap bisa; POP & Distribusi region baru diatur lewat "Atur POP & Distribusi" di Detail Pelanggan.',
    ];

    /**
     * Kenapa POP/Distribusi di Edit terkunci — null kalau tidak terkunci.
     * Satu rumus untuk edit() (tampilan) dan update() (validasi).
     *
     * - 'status': pelanggan pra-pemasangan (NetworkAssignmentService::
     *   BLOCKED_STATUSES) — belum ada dasar teknis menentukan OLT/Distribusi
     *   (keputusan user 2026-09-26).
     * - 'permission': user tidak punya `customers.detail.installation.validate`,
     *   permission yang sama dengan modal "Atur POP & Distribusi". Tanpa
     *   ini, Edit (cukup `customers.update`) jadi pintu belakang untuk
     *   mengubah OLT/ODP & CID pelanggan (ADHOC-107 T2/R2).
     */
    private function networkLockReason(Customer $customer, ?User $user): ?string
    {
        if (in_array($customer->status, NetworkAssignmentService::BLOCKED_STATUSES, true)) {
            return 'status';
        }

        if (! $user?->hasPermission('customers.detail.installation.validate')) {
            return 'permission';
        }

        return null;
    }

    /**
     * Remove the specified customer from storage.
     */
    public function destroy(Customer $customer)
    {
        abort_unless(auth()->user()->hasPermission('customers.delete'), 403);
        $this->authorizeCustomerPopScope($customer);

        // Pelanggan yang punya riwayat tagihan/pembayaran tidak boleh dihapus
        // (hard delete) — FK-nya restrictOnDelete sejak 2026-09-28, dicek di
        // sini supaya admin dapat pesan jelas, bukan error 500. Pelanggan
        // seperti ini diputus langganan (terminated), bukan dihapus.
        if (Invoice::where('customer_id', $customer->id)->exists() || Payment::where('customer_id', $customer->id)->exists()) {
            return redirect()->back()->with('error', 'Pelanggan ini punya riwayat tagihan/pembayaran sehingga tidak bisa dihapus. Gunakan Putus Langganan.');
        }

        DB::transaction(function () use ($customer) {
            $customer->delete();
        });

        return redirect()->back()->with('success', 'Data pelanggan berhasil dihapus!');
    }

    public function show(Customer $customer, BillingPeriodWaiverService $waiverService)
    {
        if (! $customer->exists) {
            $customer = Customer::findOrFail(request()->route('customer'));
        }

        $this->authorizeCustomerPopScope($customer);

        $customer->load([
            'city',
            'district',
            'village',
            'internetPackage',
            'subscriptionStatus',
            'pop',
            'collector',
            'customerAddress',
            'customerService.internetPackage',
            'customerTechnicalDetail',
            // .role ikut dimuat: tabel "Ringkasan Waktu & Penanggung Jawab" di tab
            // Ringkasan menampilkan role tiap PIC.
            'creator.role',
            'updater',
            'customerService.activatedBy.role',
            'surveys.technician.role',
            'surveys.surveyor2',
            'surveys.surveyor3',
            'surveys.fop',
            'installations.technician.role',
            'installations.technician2',
            'installations.technician3',
            'installations.fop',
            'customerDevice',
            // inventorySerial ikut dimuat: badge "Gudang"/"Tanpa Stok" per baris
            // perangkat tambahan membacanya; tanpa ini Detail jadi N+1 per device.
            'additionalDevices.inventorySerial',
            'documents.uploader',
            'invoices' => function ($query) {
                // 'items' (ADHOC-60) WAJIB ikut — "Rincian Tagihan Awal" di
                // bawah membaca `$initialInvoice->items`, dan pelanggan dengan
                // ≥2 invoice (lazim, tagihan bulanan rutin) kena guard
                // preventLazyLoading Laravel begitu lupa (bug 2026-11-20).
                $query->with(['creator', 'items'])->orderBy('billing_period', 'desc');
            },
            'payments' => function ($query) {
                $query->with(['invoice', 'receiver'])->latest('payment_date')->latest('id');
            },
        ]);

        $status = $customer->status;
        $regDate = Carbon::parse($customer->registration_date);

        // Dynamic completeness calculation
        $completeness = $customer->dataCompleteness();

        // Format display ID berdasarkan siklus hidup pelanggan
        // menggunakan accessor display_id di Customer model (sesuai spesifikasi-pop-distribusi-cid.md):
        // - REQ ID murni (RQ######): pending, survey, pemasangan, installed, terminated
        // - CID lengkap (D2X6CRQ######_DESA_NAMA): aktif + punya distribusi
        // - Format default (C00RQ######): aktif tanpa distribusi
        // loadMissing(): `pop` sudah termasuk di load() 17-relasi beberapa baris di
        // atas, dan load() akan menembak DB lagi untuk relasi yang sudah dimuat.
        $customer->loadMissing(['pop', 'distribution', 'miniPop']); // pastikan relasi dimuat untuk accessor
        $displayId = $customer->display_id;
        $displayIdLabel = $customer->display_id_label;

        // POP (OLT) di bawah Region customer ini — buat modal assignment
        // POP + Distribusi pasca pemasangan/aktivasi (lihat CustomerNetworkAssignmentController).
        // Query digerbang permission yang sama dengan tombol "Atur POP" di
        // view (`customers.detail.installation.validate`) — tanpa permission itu
        // tombolnya gak pernah dirender, jadi gak perlu tarik datanya juga.
        $canAssignNetwork = auth()->user()->hasPermission('customers.detail.installation.validate');
        $availableMiniPops = ($canAssignNetwork && $customer->pop_id)
            ? Pop::where('parent_id', $customer->pop_id)
                ->where('type', 'mini_pop')
                ->orderBy('name')
                ->get(['id', 'name', 'pop_code'])
            : collect();

        $availableDistributions = $canAssignNetwork
            ? Distribution::whereIn('pop_id', $availableMiniPops->pluck('id'))
                ->orderBy('code')
                ->get(['id', 'pop_id', 'code', 'name'])
            : collect();

        // Keep backward compat for views that still reference $isCustomer / $isActive
        $isActive = in_array($status, ['active', 'suspended']);
        $isCustomer = $isActive;

        // Determine current status rank for timeline
        $statusRank = match ($status) {
            'registered' => 1,
            'waiting_survey' => 2,
            'surveyed' => 3,
            'waiting_installation' => 4,
            'installed' => 5,
            'active', 'suspended', 'terminated' => 6,
            default => 1,
        };

        // Timeline & tabel "Ringkasan Waktu + PIC" di tab Ringkasan.
        //
        // Sebelumnya blok ini MENGARANG tanggal (regDate->addDays(2)/addDays(4))
        // dan menempel angka literal ("dropcore 85m", "Redaman awal -17.80 dBm")
        // untuk SEMUA pelanggan. Data karangan di halaman detail lebih berbahaya
        // daripada kolom kosong — petugas tidak bisa membedakan mana tanggal
        // survey sungguhan dan mana tanggal hasil aritmetika. Sekarang murni dari
        // customer_surveys / customer_installations / customer_services; kalau
        // record-nya belum ada, tanggalnya '-'.
        // Tasks teknisi pelanggan ini — satu query dipakai ulang untuk timeline
        // (survey/pemasangan terakhir di bawah) DAN tab Riwayat Ticketing,
        // supaya tidak menembak tabel `tasks` 3x di request yang sama.
        $customerTasks = $customer->tasks()
            ->with([
                'teamMembers.user',
                'creator',
                'updater',
                'fop',
                'auditLogs.user.role',
            ])
            ->orderBy('created_at', 'desc')
            ->get();

        // `surveys`/`installations` sudah dimuat lewat $customer->load() di atas
        // — pakai koleksi yang sudah ada, JANGAN tembak query baru lewat
        // ->surveys()/->installations() (relasi method selalu query ulang,
        // beda dengan properti relasi yang sudah di-load).
        $latestSurvey = $customer->surveys->sortByDesc('id')->first();
        $latestInstallation = $customer->installations->sortByDesc('id')->first();
        $service = $customer->customerService;

        // Diambil dari $customerTasks (satu query di bawah) supaya tidak
        // menembak tabel `tasks` 2x lagi di sini. `task_type` di-cast ke enum
        // TaskType di model — bandingkan ke case enum-nya, BUKAN ->value,
        // kalau tidak Collection::where() loloskan loose-compare yang gagal
        // (enum instance tidak pernah == string).
        $latestSurveyTask = $customerTasks
            ->where('task_type', TaskType::SURVEY)
            ->sortByDesc('id')
            ->first();

        $latestInstallTask = $customerTasks
            ->where('task_type', TaskType::PEMASANGAN)
            ->sortByDesc('id')
            ->first();

        $surveyDate = $latestSurvey?->end_date ?? $latestSurvey?->survey_date ?? ($latestSurveyTask?->scheduled_at ? Carbon::parse($latestSurveyTask->scheduled_at)->toDateString() : null);
        $installationDate = $latestInstallation?->finished_date ?? $latestInstallation?->scheduled_date ?? ($latestInstallTask?->scheduled_at ? Carbon::parse($latestInstallTask->scheduled_at)->toDateString() : null);
        $activationDate = $service?->activation_date;

        $adminFilterDate = $service?->admin_filter_at
            ?? ($latestSurveyTask?->fop_review_status === 'approved' ? $latestSurveyTask->updated_at : null);
        $adminFilterPic = $service?->admin_filter_by_name
            ?? ($latestSurveyTask?->fop_review_status === 'approved' ? $latestSurveyTask->updater?->name : null);

        $timeline = [
            [
                'step' => 'Registrasi',
                'title' => 'Pendaftaran Pelanggan',
                'date' => IndonesianDate::date($regDate),
                'notes' => 'Kode registrasi '.$customer->customer_code,
                'status' => 'completed',
            ],
            [
                'step' => 'Survey',
                'title' => 'Survey Lokasi & Kelayakan',
                'date' => $surveyDate ? IndonesianDate::date($surveyDate) : '-',
                'notes' => $latestSurvey
                    ? trim(($latestSurvey->survey_status === 'completed' ? 'LAYAK' : strtoupper((string) $latestSurvey->survey_status))
                        .' — dropcore '.($latestSurvey->cable_estimation_meter ?? 0).'m, ODP '.($latestSurvey->nearest_odp ?: '-'))
                    : ($statusRank == 2 ? 'Sedang dijadwalkan / dalam antrean.' : 'Belum ada laporan survey.'),
                'status' => $latestSurvey && $latestSurvey->survey_status === 'completed'
                    ? 'completed'
                    : ($statusRank == 2 || $latestSurvey ? 'current' : 'pending'),
            ],
            [
                'step' => 'Review Admin',
                'title' => 'Verifikasi Hasil Survey (ACC)',
                'date' => $adminFilterDate ? IndonesianDate::date($adminFilterDate) : '-',
                'notes' => $adminFilterPic
                    ? 'Disetujui oleh '.$adminFilterPic
                    : ($status === 'waiting_acc' ? 'Menunggu ACC / verifikasi Admin' : ($statusRank >= 4 ? 'Survey disetujui (ACC)' : 'Menunggu hasil survey')),
                'status' => $statusRank >= 4 || $adminFilterDate
                    ? 'completed'
                    : ($status === 'waiting_acc' || ($latestSurvey && $latestSurvey->survey_status === 'completed') ? 'current' : 'pending'),
            ],
            [
                'step' => 'Pemasangan',
                'title' => 'Penarikan Kabel & ONT',
                'date' => $installationDate ? IndonesianDate::date($installationDate) : '-',
                'notes' => $latestInstallation
                    ? 'SN ONT: '.($customer->ont_sn ?: '-')
                        .($customer->customerTechnicalDetail?->initial_attenuation ? ', redaman awal '.$customer->customerTechnicalDetail->initial_attenuation.' dBm' : '')
                    : ($statusRank == 4 ? 'Teknisi sedang melakukan penarikan kabel dropcore.' : 'Belum ada laporan pemasangan.'),
                'status' => $latestInstallation && $latestInstallation->installation_status === 'completed'
                    ? 'completed'
                    : ($latestInstallation || $statusRank == 4 ? 'current' : 'pending'),
            ],
            [
                'step' => 'Aktivasi Billing',
                'title' => 'Aktivasi Layanan & Siap Billing',
                'date' => $activationDate ? IndonesianDate::date($activationDate) : '-',
                'notes' => $activationDate
                    ? ($service->activation_time ? substr((string) $service->activation_time, 0, 5).' WIB' : 'Layanan aktif')
                    : 'Menunggu proses pemasangan & uji speedtest selesai.',
                'status' => $activationDate
                    ? ($status === 'suspended' ? 'warning' : ($status === 'terminated' ? 'danger' : 'completed'))
                    : 'pending',
            ],
        ];

        // Rekap "siapa mengerjakan apa, kapan" — dipakai tabel Ringkasan Waktu &
        // Penanggung Jawab di tab Ringkasan. Sengaja hanya tahap yang punya
        // record; tahap tanpa data tetap dibariskan dengan PIC '-' supaya urutan
        // workflow tetap terbaca utuh.
        $workflowStages = [
            [
                'no' => 1,
                'title' => 'Registrasi & Input Pelanggan',
                'subtitle' => 'Pendaftaran Awal Data Pelanggan',
                // created_at cuma dipakai kalau registration_date jatuh di hari
                // yang sama tanpa jam (input form = tanggal saja) — itu satu-
                // satunya kasus created_at lebih informatif. Begitu tanggalnya
                // beda (data legacy, atau dikoreksi lewat Koreksi Tanggal
                // Tahapan ADHOC-342), registration_date yang ditampilkan;
                // kalau tidak, koreksi tidak pernah kelihatan di tabel ini.
                'at' => $customer->registered_by_name
                    || ! $customer->created_at
                    || $regDate->format('H:i:s') !== '00:00:00'
                    || ! $regDate->isSameDay($customer->created_at)
                    ? $regDate
                    : $customer->created_at,
                'date_fallback' => IndonesianDate::date($regDate),
                'pic' => $customer->registered_by_name ?? $customer->creator?->name,
                'pic_role' => $customer->registered_by_name ? 'Data Migrasi Legacy' : $customer->creator?->role?->name,
                'accent' => 'sky',
            ],
            [
                'no' => 2,
                'title' => 'Survey Lokasi',
                'subtitle' => 'Pemeriksaan Jalur & ODP',
                'at' => $latestSurvey?->assigned_at ?? ($latestSurveyTask?->scheduled_at ? Carbon::parse($latestSurveyTask->scheduled_at) : null),
                'date_fallback' => $surveyDate ? IndonesianDate::date($surveyDate) : null,
                'pic' => $latestSurvey?->technician?->name ?? ($latestSurvey?->surveyors ?? ($latestSurveyTask?->teamMembers?->first()?->user?->name ?? null)),
                'pic_role' => $latestSurvey?->technician?->role?->name ?? 'Surveyor FOP',
                'accent' => 'indigo',
            ],
            [
                'no' => 3,
                'title' => 'Review & Filter Admin',
                'subtitle' => 'Verifikasi Hasil Survey (ACC)',
                'at' => $adminFilterDate,
                'date_fallback' => null,
                'pic' => $adminFilterPic,
                'pic_role' => 'Admin Region',
                'accent' => 'amber',
            ],
            [
                'no' => 4,
                'title' => 'Proses Pemasangan Perangkat',
                'subtitle' => 'Penarikan Dropcore & Pemasangan ONT',
                'at' => $latestInstallation?->assigned_at ?? ($latestInstallTask?->scheduled_at ? Carbon::parse($latestInstallTask->scheduled_at) : null),
                'date_fallback' => $installationDate ? IndonesianDate::date($installationDate) : null,
                'pic' => $latestInstallation?->technician?->name ?? ($latestInstallation?->technicians ?? ($latestInstallTask?->teamMembers?->first()?->user?->name ?? null)),
                'pic_role' => $latestInstallation?->technician?->role?->name ?? 'Teknisi FOP',
                'accent' => 'purple',
            ],
            [
                'no' => 5,
                'title' => 'Aktivasi Layanan & Verifikasi Final',
                'subtitle' => 'Siap Billing & Dial-up PPPoE',
                'at' => null,
                'date_fallback' => $activationDate
                    ? IndonesianDate::date($activationDate).($service->activation_time ? ' ('.substr((string) $service->activation_time, 0, 5).' WIB)' : '')
                    : null,
                'pic' => $service?->activatedBy?->name ?? $service?->activated_by_name,
                'pic_role' => $service?->activatedBy?->role?->name ?? 'Verifikator',
                'accent' => 'emerald',
            ],
        ];

        // Nilai awal form Koreksi Tanggal Tahapan (ADHOC-342) — diambil dari
        // record yang SAMA dengan yang ditulis CustomerTimelineDateService,
        // bukan dari fallback tampilan di atas (task scheduled_at dsb.),
        // supaya korektor melihat nilai kolom yang benar-benar akan ditimpa.
        $timelineInput = static fn ($value): ?string => $value ? Carbon::parse($value)->format('Y-m-d\TH:i') : null;
        $timelineDateDefaults = [
            'registration_at' => $timelineInput($customer->registration_date),
            'survey_at' => $timelineInput($latestSurvey?->assigned_at),
            'admin_filter_at' => $timelineInput($service?->admin_filter_at),
            'installation_at' => $timelineInput($latestInstallation?->assigned_at),
            'activation_at' => $service?->activation_date
                ? $timelineInput($service->activation_date->format('Y-m-d').' '.($service->activation_time ?? '00:00:00'))
                : null,
        ];

        // Anomali migrasi legacy: tanggal registrasi bisa tercatat LEBIH AKHIR
        // dari tanggal survey/pasang. Ditandai eksplisit di UI supaya tidak
        // dilaporkan berulang sebagai bug tampilan.
        $timelineAnomaly = $surveyDate && $regDate->gt(Carbon::parse($surveyDate));

        // 1. Audit Logs untuk Riwayat Perubahan Data Pelanggan
        $auditableConditions = [
            [Customer::class, $customer->id],
        ];
        if ($customer->customerAddress) {
            $auditableConditions[] = [CustomerAddress::class, $customer->customerAddress->id];
        }
        if ($customer->customerService) {
            $auditableConditions[] = [CustomerService::class, $customer->customerService->id];
        }
        if ($customer->customerDevice) {
            $auditableConditions[] = [CustomerDevice::class, $customer->customerDevice->id];
        }
        if ($customer->customerTechnicalDetail) {
            $auditableConditions[] = [CustomerTechnicalDetail::class, $customer->customerTechnicalDetail->id];
        }

        $auditLogs = AuditLog::with('user.role')
            ->where(function ($q) use ($auditableConditions) {
                foreach ($auditableConditions as $index => $condition) {
                    $method = $index === 0 ? 'where' : 'orWhere';
                    $q->$method(function ($sub) use ($condition) {
                        $sub->where('auditable_type', $condition[0])
                            ->where('auditable_id', $condition[1]);
                    });
                }
            })
            ->orderBy('created_at', 'desc')
            // audit_logs tidak pernah dipangkas — pelanggan berumur 3 tahun bisa
            // menumpuk ratusan baris dan SEMUANYA dirender ke satu halaman detail.
            // Dibatasi ke 50 terbaru; riwayat lengkap tetap bisa dilihat lewat
            // halaman Riwayat tersendiri.
            ->limit(50)
            ->get();

        $statusLogs = CustomerStatusLog::with('user.role')
            ->where('customer_id', $customer->id)
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        // Tiket Helpdesk/NOC/FOP pelanggan ini — SATU baris per tiket, dua
        // rezim tampilan tergantung `handler` (lihat blok Ticket di view):
        //  - handler=FOP        → dirender sebagai "Ticket FOP" (data dari fopTask).
        //  - handler=HELPDESK/NOC → dirender sebagai "Ticket Helpdesk/NOC" (data tiket sendiri).
        // Ticket::bucket()/statusLabel() sudah menangani dua rezim ini, dipakai ulang di view.
        $customerTickets = $customer->tickets()
            ->with(['fopTask.technicians', 'issueCategory', 'creator', 'pop'])
            ->orderBy('created_at', 'desc')
            ->get();

        // FopTask lama yang TIDAK berasal dari tiket (dibuat langsung dari
        // /fop-tasks, bukan lewat Ticket::escalateToFop()) tetap tampil apa
        // adanya. FopTask yang punya tiket sudah terwakili di $customerTickets
        // di atas (sebagai "Ticket FOP") — jangan ditampilkan dobel di sini.
        $customerFopTasks = $customer->fopTasks()
            ->whereDoesntHave('ticket')
            ->with(['technicians', 'village', 'pop'])
            ->orderBy('task_date', 'desc')
            ->get();

        // Daftar user aktif untuk dropdown petugas (survey, pemasangan)
        $activeUsers = User::where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name']);

        // Dropdown "Ganti Paket" di tab Paket & Layanan (CustomerPackageController).
        // Digerbang permission yang sama dengan form-nya di view
        // (`customers.detail.packages.change`) — tanpa permission itu form
        // ganti paket gak pernah dirender.
        $availablePackages = auth()->user()->hasPermission('customers.detail.packages.change')
            ? InternetPackage::orderBy('name')->get(['id', 'name', 'package_code', 'monthly_price', 'category', 'package_group', 'bandwidth_label', 'download_speed_mbps', 'upload_speed_mbps'])
            : collect();

        // Dropdown alasan Putus Langganan (ADHOC-69) + eligibilitas denda
        // (masa langganan <=1 tahun, dihitung server, sama dengan
        // CustomerTerminationService — form cuma menampilkan field denda
        // kalau eligible, guard sebenarnya tetap di Service). Digerbang
        // permission `customers.deactivate` yang sama dengan form-nya di view.
        $terminationReasons = auth()->user()->hasPermission('customers.deactivate')
            ? CustomerTerminationReason::active()->orderBy('name')->get()
            : collect();
        $terminationPenaltyEligible = $activationDate === null
            || now()->lessThanOrEqualTo(Carbon::parse($activationDate)->addYear());

        // ADHOC-87 (disederhanakan 2026-09-24) — dropdown periode tagihan
        // buat aksi "Cuti Berlangganan / Bebaskan Tagihan", SATU-SATUNYA
        // pintu ke BillingPeriodWaiverService sekarang (form Request Putus
        // Langganan tidak lagi bawa periode). Dihitung juga untuk pelanggan
        // `terminated` — aksi ini sengaja tetap dibuka setelah putus (G6),
        // buat bersihin tagihan yang kelupaan dibebaskan sebelum putus resmi.
        // Digerbang permission `billing_waivers.create` yang sama dengan
        // form-nya di view.
        $leaveWaiverPeriods = collect();
        if ($customer->customerService
            && auth()->user()->hasPermission('billing_waivers.create')
            && in_array($customer->status, ['active', 'suspended', 'terminated'], true)) {
            $leaveWaiverPeriods = $waiverService->eligiblePeriods($customer, BillingWaiverSource::LEAVE);
        }
        $activeBillingWaivers = $customer->billingWaivers()->with(['invoice', 'creator'])->latest()->get();

        // Saldo Pelanggan (ADHOC-92) — kartu ringkasan + riwayat ledger di tab
        // Billing. `customer_balance.view` permission SENGAJA tidak menggerbang
        // variabel ini (dihitung selalu) — gerbangnya di Blade (`@can`), sama
        // pola field sensitif lain di halaman ini.
        $customerBalance = app(CustomerBalanceService::class)->balance($customer);
        $customerBalanceMutations = CustomerBalanceMutation::where('customer_id', $customer->id)
            ->with(['payment.invoice', 'creator'])
            ->latest()
            ->limit(15)
            ->get();

        // Lokasi jaringan tepat pelanggan ini (OLT -> Slot -> PON -> ODP -> Port):
        // tanpa ini petugas harus menebak-nebak lewat drill-down manual di
        // Master Node/Peta kalau satu Region punya puluhan ODP (temuan user
        // 22-10-2026). Satu sumber: assignment port ODP aktif + koneksi PON
        // aktif yang nge-uplink ke ODP itu — SAMA data yang dipakai proyeksi
        // hierarki, bukan dihitung ulang dengan logic lain.
        // Digerbang permission `network_nodes.view` yang sama dengan blok
        // "Lokasi Jaringan" di view (`@can('network_nodes.view')`) — tanpa
        // permission itu, lewati query assignment + uplinkPon()/parent chain
        // (tiap panggilan itu bisa nembak query lazy-load tambahan).
        $customerNetworkLocation = null;
        if (auth()->user()->hasPermission('network_nodes.view')) {
            $activePortAssignment = $customer->portAssignments()
                ->whereNull('released_at')
                ->with('port.node.nodeType', 'port.node.anchorPop.parent')
                ->latest('id')->first();
            if ($activePortAssignment?->port?->node !== null) {
                $odpNode = $activePortAssignment->port->node;
                // ODP menggantung ke PON lewat parent_id; PON anak Slot, Slot anak OLT.
                // Tabel `infrastructure_connections`/slots/ports lama sudah dibuang
                // (Task 14), jadi rantai ini dibaca langsung dari pohon node.
                $pon = $odpNode->uplinkPon();
                $slot = $pon?->parent;
                $customerNetworkLocation = [
                    'odp' => $odpNode,
                    'port_number' => $activePortAssignment->port->number,
                    'olt' => $slot?->parent,
                    'slot' => $slot,
                    'pon' => $pon,
                ];
            }
        }

        // Kabel melintang jalan yang belum selesai (ADHOC-205) — badge di header.
        $openCableCrossingCount = app(CableCrossingService::class)->countOpenFor($customer);

        return view('customers.show', compact(
            'customer',
            'latestSurvey',
            'latestInstallation',
            'openCableCrossingCount',
            'displayId',
            'displayIdLabel',
            'completeness',
            'customerNetworkLocation',
            'timeline',
            'workflowStages',
            'timelineDateDefaults',
            'timelineAnomaly',
            'activeUsers',
            'auditLogs',
            'statusLogs',
            'customerTasks',
            'customerTickets',
            'customerFopTasks',
            'availableMiniPops',
            'availableDistributions',
            'availablePackages',
            'terminationReasons',
            'terminationPenaltyEligible',
            'leaveWaiverPeriods',
            'activeBillingWaivers',
            'customerBalance',
            'customerBalanceMutations'
        ));
    }

    /**
     * Guard per-record — renderCustomerList()/index() sudah di-scope
     * applyUserScope(), tapi show/edit/update/destroy diakses LANGSUNG lewat
     * ID lewat route model binding, gak pernah lewat query index() itu.
     * Tanpa ini, user ber-scope selected_pop/pop_tree tinggal tebak/iterasi ID
     * pelanggan buat baca/ubah/hapus data pelanggan Region lain manapun — IDOR
     * penuh di model paling sensitif (lihat docs/plan/analisa-celah-scope-pop.md
     * temuan #8).
     */
    private function authorizeCustomerPopScope(Customer $customer): void
    {
        $access = app(EffectiveAccessService::class);
        $user = auth()->user();

        if ($access->hasAllPopAccess($user)) {
            return;
        }

        abort_unless(
            in_array((int) $customer->pop_id, $access->getAllowedPopIds($user), true),
            403,
            'Anda tidak memiliki akses ke pelanggan di Region ini.'
        );
    }

    /**
     * Get payment info & quick hub details for the customer action modal.
     */
    public function paymentInfo(Customer $customer)
    {
        // Pastikan user punya akses ke Region pelanggan. Pakai EffectiveAccessService
        // (jalur benar, paham pop_tree) — BUKAN $user->pops() pivot legacy yang
        // dipakai sebelumnya, yang gak paham hierarki pop_tree (lihat CLAUDE.md
        // § Region Scope, docs/plan/analisa-celah-scope-pop.md temuan #7).
        $access = app(EffectiveAccessService::class);
        if (! $access->hasAllPopAccess(auth()->user())
            && ! in_array((int) $customer->pop_id, $access->getAllowedPopIds(auth()->user()), true)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        // Cari invoice terbaru yang belum lunas
        $latestInvoice = $customer->invoices()
            ->whereIn('invoice_status', [InvoiceStatus::BELUM_DIBAYAR->value, InvoiceStatus::SEBAGIAN->value])
            ->latest('issue_date')
            ->first();

        // Total piutang = sisa tagihan belum lunas dari periode SEBELUM bulan
        // berjalan. Tagihan bulan ini yang belum dibayar bukan piutang (due_date
        // tanggal 10 cuma label UI) — lihat Invoice::scopePiutang().
        $totalPiutang = $customer->invoices()
            ->piutang()
            ->sum('remaining_amount');

        // Recent payments (3 pembayaran terakhir)
        $recentPayments = Payment::where('customer_id', $customer->id)
            ->with('invoice:id,invoice_number')
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->take(3)
            ->get()
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'date' => IndonesianDate::date($p->payment_date),
                    'amount' => (float) $p->amount,
                    'method' => ucfirst($p->payment_method),
                    'invoice_number' => $p->invoice?->invoice_number ?? '-',
                    // Struk dicetak per pembayaran, bukan per invoice — satu invoice
                    // bisa dicicil beberapa kali dan tiap setoran punya struk sendiri.
                    'receipt_url' => route('payments.receipt', $p->id),
                ];
            });

        $service = $customer->customerService;
        $device = $customer->customerDevice;
        $address = $customer->customerAddress;
        $completeness = $customer->dataCompleteness();

        $lat = $address?->latitude;
        $lng = $address?->longitude;
        $mapsUrl = ($lat && $lng) ? "https://www.google.com/maps/search/?api=1&query={$lat},{$lng}" : null;

        // Berkas Foto Rumah untuk kartu pratinjau di tab Profil & Berkas.
        // Yang dikirim cuma dokumen TERBARU per tipe: kartu di modal hanya ruang
        // untuk satu pratinjau, riwayat lengkapnya tetap di halaman Detail.
        $latestDocuments = $customer->documents()
            ->whereIn('document_type', [DocumentType::RUMAH->value])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('document_type')
            ->map(fn ($docs) => $docs->first());

        $documentPayload = collect([DocumentType::RUMAH->value])
            ->mapWithKeys(function (string $type) use ($latestDocuments) {
                $doc = $latestDocuments->get($type);

                return [$type => [
                    'exists' => $doc !== null,
                    // URL file selalu lewat controller (cek permission + Region scope),
                    // jangan pernah bikin URL storage langsung yang bisa ditebak.
                    'url' => $doc ? route('customers.documents.show', $doc->id) : null,
                    'uploaded_at' => $doc ? IndonesianDate::date($doc->created_at) : null,
                ]];
            });

        $customerBalance = app(CustomerBalanceService::class)->balance($customer);
        $availableCollectors = User::query()
            ->whereHas('role', fn ($q) => $q->where('name', 'kolektor')->orWhere('code', 'kolektor'))
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name']);

        $deviceProfile = CustomerDeviceProfileService::resolve($customer);

        return response()->json([
            'invoice_id' => $latestInvoice ? $latestInvoice->id : null,
            // Target POST form "Catat Pembayaran" di Quick Hub. Dikirim SERVER-SIDE,
            // bukan dirakit klien dari invoice_id (`/invoices/${id}/payments` sebagai
            // string literal) — path route tidak boleh diduplikasi di JS, dan kalau
            // dirakit di klien, form tanpa nilai ini diam-diam POST ke URL halaman.
            // ADHOC-20 langkah 3.
            'payment_store_url' => $latestInvoice ? route('invoices.payments.store', $latestInvoice->id) : null,
            'invoice_number' => $latestInvoice ? $latestInvoice->invoice_number : null,
            'total_amount' => $latestInvoice ? (float) $latestInvoice->total_amount : 0,
            'remaining_amount' => $latestInvoice ? (float) $latestInvoice->remaining_amount : 0,
            'discount' => $latestInvoice ? (float) $latestInvoice->discount : 0,
            'total_piutang' => (float) $totalPiutang,
            'billing_period' => $latestInvoice ? $latestInvoice->billing_period : null,
            'due_date' => $latestInvoice && $latestInvoice->due_date ? $latestInvoice->due_date->format('d/m/Y') : null,
            'customer_balance' => (float) $customerBalance,
            'available_collectors' => $availableCollectors,
            // Dropdown rekening tujuan metode Transfer (ADHOC-95).
            'available_bank_accounts' => BankAccount::activeOptions(),
            'technical' => [
                'pppoe_username' => $deviceProfile['device']?->pppoe_username ?: ($service?->pppoe_username ?: ($customer->pppoe_username ?? '-')),
                // K2 (ADHOC-107): PPPoE tidak diubah otomatis saat CID berubah,
                // cukup diberi peringatan supaya NOC menyesuaikan di Mikrotik.
                'pppoe_warning' => CustomerCidService::pppoeMismatchWarning($customer, $deviceProfile['device']?->pppoe_username ?: ($service?->pppoe_username ?: $customer->pppoe_username)),
                'vlan' => (string) ($deviceProfile['vlanId'] ?? '-'),
                'bandwidth' => $customer->internetPackage?->speed_mbps ? $customer->internetPackage->speed_mbps.' Mbps' : ($service?->download_speed_snapshot ? $service->download_speed_snapshot.' Mbps' : '-'),
                'onu_sn' => $deviceProfile['serialNumber'] ?: ($deviceProfile['macAddress'] ?: '-'),
                'router_sn' => $deviceProfile['brandModel'] ?: ($deviceProfile['macAddress'] ?: '-'),
                'brand_model' => $deviceProfile['brandModel'] ?: '-',
                'mac_address' => $deviceProfile['macAddress'] ?: '-',
                'contract_type' => match ($service?->contract_type) {
                    'sewa' => 'Sewa', 'beli' => 'Beli', default => '-'
                },
                'distribution' => $deviceProfile['odpCode'] ?: ($customer->distribution?->name ?? '-'),
                'pop_name' => $customer->pop?->name ?? '-',
                // Redaman — ambil Aktual dulu (hasil pemasangan/maintenance
                // terakhir), fallback ke Awal kalau belum ada ukuran ulang.
                'attenuation' => $customer->customerTechnicalDetail?->actual_attenuation !== null
                    ? $customer->customerTechnicalDetail->actual_attenuation.' dBm'
                    : ($customer->customerTechnicalDetail?->initial_attenuation !== null
                        ? $customer->customerTechnicalDetail->initial_attenuation.' dBm'
                        : '-'),
            ],
            'location' => [
                'latitude' => $lat ?? '',
                'longitude' => $lng ?? '',
                'maps_url' => $mapsUrl,
            ],
            'recent_payments' => $recentPayments,
            'documents' => $documentPayload,
            'documents_upload_url' => route('customers.documents.store', $customer->id),
            'completeness' => [
                'percentage' => $completeness['percentage'],
                'missing_required' => $completeness['missing_required'],
            ],
        ]);
    }

    /**
     * Show the batch import page.
     */
    public function importForm()
    {
        $packages = InternetPackage::orderBy('name')->get(['id', 'package_code', 'name', 'monthly_price']);
        $villages = Village::with('district')->orderBy('name')->get(['id', 'name', 'district_id']);

        return view('customers.import', compact('packages', 'villages'));
    }

    /**
     * Display the import history.
     */
    public function importHistory()
    {
        $batches = ImportBatch::with('user')
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return view('customers.import_history', compact('batches'));
    }

    /**
     * Display the import batch detail and errors.
     */
    public function importBatchDetail($id)
    {
        $batch = ImportBatch::with(['user', 'errors'])
            ->findOrFail($id);

        return view('customers.import_batch_detail', compact('batch'));
    }

    /**
     * Download the customer import template for legacy customer migration.
     */
    public function downloadImportTemplate()
    {
        $sheets = [
            'customers' => [
                'headers' => ['old_customer_id', 'old_request_id', 'customer_code', 'full_name', 'identity_number', 'gender', 'phone', 'alternative_phone', 'email', 'customer_type', 'company_name', 'npwp', 'full_address', 'old_region_id', 'city', 'district', 'village', 'old_branch_id', 'old_account_status', 'registration_date', 'profile_photo', 'pop_code', 'pop_name', 'distribution_code', 'latitude', 'longitude', 'foto_rumah', 'foto_kontrak', 'sales_code', 'agent_code', 'referral_customer_code'],
                'data' => [['PE000001', 'RQ000001', 'C00RQ000001', 'Budi Santoso', '3502180101900001', 'Laki-laki', '081234567890', '', 'budi@example.com', 'rumah', '', '', 'Jl. Merdeka No. 10', 'WL0001', 'Ponorogo', 'Sukorejo', 'Sukorejo', 'CB001', 'ACTIVE', '2025-05-06', 'foto.jpg', 'SMN', 'Region Sukorejo', '-7.8712', '111.4623', 'foto_rumah.jpg', 'foto_kontrak.jpg', 'SLS001', '', '']],
            ],
            'packages' => [
                'headers' => ['old_package_id', 'name', 'package_type', 'category', 'monthly_price', 'upload_speed', 'download_speed', 'upload_limit', 'download_limit', 'olt_profile', 'ppp_profile', 'bonus', 'description'],
                'data' => [['PK000001', 'WHUSNET 20 Mbps', 'Broadband', 'Paket Home Broadband', '150000', '20', '20', '', '', 'OLT-20M', 'PPP-20M', '', 'Paket legacy']],
            ],
            'services' => [
                'headers' => ['old_request_id', 'old_customer_id', 'old_package_id', 'old_cost_id', 'request_status', 'installation_status', 'service_status', 'activation_date', 'survey_at', 'approved_at', 'processed_at', 'finished_at', 'verified_at', 'network_type', 'member_type', 'reason', 'profile', 'contract_type', 'activation_time', 'activated_by_name', 'survey_date', 'survey_start_time', 'survey_end_time', 'surveyors', 'survey_assigned_at', 'survey_fop_id', 'required_tools', 'survey_photo', 'survey_note', 'survey_duration_minutes', 'installation_date', 'installation_start_time', 'installation_end_time', 'installation_technicians', 'installation_photo', 'installation_note', 'installation_assigned_at', 'installation_fop_id', 'other_fee', 'device_retrieved_status'],
                'data' => [['RQ000001', 'PE000001', 'PK000001', 'IN000001', 'ACTIVE', 'Berhasil', 'ACTIVE', '2025-05-06', '', '', '', '', '', 'KABEL', '0', '', 'PPP-20M', 'bulanan', '10:00:00', 'Admin', '2025-05-05', '09:00:00', '09:30:00', 'Teknisi A', '2025-05-05 09:00:00', 'RQ000001', 'Tangga, Fiber', 'survey_rumah.jpg', 'Ada ODP dekat', '30', '2025-05-06', '10:00:00', '11:00:00', 'Teknisi B', 'pasang.jpg', 'Selesai pasang', '2025-05-06 10:00:00', 'RQ000001', '0', '']],
            ],
            'technical_details' => [
                'headers' => ['old_report_id', 'old_customer_id', 'old_request_id', 'connection_type', 'test_upload', 'test_download', 'ssid', 'antenna_mac', 'router_mac', 'router_or_ont_serial', 'odp_number', 'odp_port', 'olt_port', 'wireless_signal', 'fiber_signal', 'location_source', 'note', 'speedtest_photo', 'form_photo', 'signed_form_photo', 'router_photo', 'cable_photo', 'passive_device', 'branch_number', 'pop_number', 'router_number', 'initial_attenuation', 'actual_attenuation', 'test_date', 'test_time', 'jitter_ms', 'latency_ms', 'packet_loss_percent', 'speed_conformity_percent', 'quality_score'],
                'data' => [['REP000001', 'PE000001', 'RQ000001', 'FTTH', '20', '20', 'WHUSNET-BUDI', '', 'AA:BB:CC:DD:EE:FF', 'SN123456', 'ODP-SMN-001', '1', '1/1/1', '', '-18', 'Tiang 01', 'Data teknis legacy', '', '', '', '', '', 'FAT-01', 'CB001', 'WL0001', 'RTR-001', '-18.5', '-19.2', '2025-05-06', '11:00:00', '2.5', '12.0', '0.00', '95.0', '5']],
            ],
            'invoices' => [
                'headers' => ['old_invoice_id', 'old_cost_id', 'old_customer_id', 'old_request_id', 'billing_period', 'issue_date', 'due_date', 'installation_fee', 'monthly_fee', 'other_fee', 'total_amount', 'status', 'prorate_amount', 'extra_cable_fee', 'extra_installation_fee', 'extra_pole_fee'],
                'data' => [['INVOICE-0001', 'IN000001', 'PE000001', 'RQ000001', '2025-05', '2025-05-06', '2025-05-10', '0', '150000', '0', '150000', 'belum_dibayar', '', '0', '0', '0']],
            ],
            'payments' => [
                'headers' => ['old_payment_id', 'old_transaction_id', 'old_invoice_id', 'old_customer_id', 'old_request_id', 'payment_date', 'billing_period', 'payment_method', 'amount', 'received_by_old', 'deposited_by_old', 'note', 'status'],
                'data' => [['PAY000001', 'IN000001', '', 'PE000001', 'RQ000001', '2025-05-07', '2025-05', 'cash', '150000', 'PG000005', '', 'Pembayaran legacy', 'valid']],
            ],
        ];

        $tempFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'temp-template-import-'.uniqid().'.xlsx';

        if (! class_exists(\ZipArchive::class)) {
            // Fallback for environment lacking ZipArchive extension (e.g. host machine's CLI)
            file_put_contents($tempFile, 'Dummy Excel Content (Missing ZipArchive)');
        } else {
            $writer = SimpleExcelWriter::create($tempFile);

            $isFirstSheet = true;
            foreach ($sheets as $sheetName => $sheet) {
                if (! $isFirstSheet) {
                    $writer->addNewSheetAndMakeItCurrent();
                }
                $writer->nameCurrentSheet($sheetName);
                $writer->addHeader($sheet['headers']);
                $writer->addRows($sheet['data']);
                $isFirstSheet = false;
            }

            $writer->close();
        }

        return response()->download($tempFile, 'template-import-pelanggan.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Validate the parsed rows from import (Excel/CSV multi-sheet).
     */
    /** @var array<string,int|null> */
    private array $branchPopIdCache = [];

    private function resolveBranchPopId(?string $branchPopCode): ?int
    {
        $branchPopCode = trim((string) $branchPopCode);
        if ($branchPopCode === '') {
            return null;
        }
        if (array_key_exists($branchPopCode, $this->branchPopIdCache)) {
            return $this->branchPopIdCache[$branchPopCode];
        }

        return $this->branchPopIdCache[$branchPopCode] = Pop::where('pop_code', $branchPopCode)
            ->orWhere('code', $branchPopCode)
            ->value('id');
    }

    /**
     * Resolve a customer's DB id from its legacy old_customer_id, scoped to the
     * given branch Region. Legacy old_customer_id (PE...) is only unique within its
     * source branch — an unscoped lookup can silently return a different
     * branch's customer that happens to reuse the same raw legacy code.
     */
    private function findScopedCustomerId(?string $oldCustomerId, ?string $branchPopCode): ?int
    {
        $oldCustomerId = trim((string) $oldCustomerId);
        if ($oldCustomerId === '') {
            return null;
        }

        $branchPopId = $this->resolveBranchPopId($branchPopCode);

        return $this->scopeToBranchPopDirect(Customer::where('old_customer_id', $oldCustomerId), $branchPopId)->value('id');
    }

    /**
     * Restrict a legacy-duplicate-check query to records belonging to the given
     * branch Region (matches records on that Region directly, or on a POP whose
     * parent is that branch Region). Pass null $branchPopId to leave unscoped.
     */
    private function scopeToBranchPopDirect($query, ?int $branchPopId)
    {
        if (! $branchPopId) {
            return $query;
        }

        return $query->where(function ($q) use ($branchPopId) {
            $q->where('pop_id', $branchPopId)
                ->orWhereHas('pop', fn ($pq) => $pq->where('parent_id', $branchPopId));
        });
    }

    /**
     * Same as scopeToBranchPopDirect but for models without their own pop_id
     * (CustomerService, CustomerTechnicalDetail) — scopes via the related customer.
     */
    private function scopeToBranchPopViaCustomer($query, ?int $branchPopId)
    {
        if (! $branchPopId) {
            return $query;
        }

        return $query->whereHas('customer', function ($cq) use ($branchPopId) {
            $cq->where('pop_id', $branchPopId)
                ->orWhereHas('pop', fn ($pq) => $pq->where('parent_id', $branchPopId));
        });
    }

    public function validateImport(Request $request)
    {
        try {
            if ($request->hasFile('file')) {
                $path = $request->file('file')->getRealPath();
                $sheets = [
                    'customers' => SimpleExcelReader::create($path, 'xlsx')->fromSheetName('customers')->getRows()->toArray(),
                    'packages' => SimpleExcelReader::create($path, 'xlsx')->fromSheetName('packages')->getRows()->toArray(),
                    'services' => SimpleExcelReader::create($path, 'xlsx')->fromSheetName('services')->getRows()->toArray(),
                    'technical_details' => SimpleExcelReader::create($path, 'xlsx')->fromSheetName('technical_details')->getRows()->toArray(),
                    'invoices' => SimpleExcelReader::create($path, 'xlsx')->fromSheetName('invoices')->getRows()->toArray(),
                    'payments' => SimpleExcelReader::create($path, 'xlsx')->fromSheetName('payments')->getRows()->toArray(),
                ];
            } else {
                $sheets = $request->input('sheets', []);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membaca file Excel. Pastikan format file sesuai template dan memiliki 6 sheet lengkap (customers, packages, services, technical_details, invoices, payments).',
                'error' => $e->getMessage(),
            ], 422);
        }

        $customersData = $sheets['customers'] ?? [];
        $packagesData = $sheets['packages'] ?? [];
        $servicesData = $sheets['services'] ?? [];
        $techDetailsData = $sheets['technical_details'] ?? [];
        $invoicesData = $sheets['invoices'] ?? [];
        $paymentsData = $sheets['payments'] ?? [];

        // Legacy dumps from different branches (e.g. sand_db vs jetis_db) reuse the
        // same sequential ID scheme (PE000001, RQ000001, ...) starting from 1 in
        // each source install, so old_customer_id/old_request_id/old_cost_id are
        // NOT globally unique across branches. Scope "already imported" duplicate
        // checks below to the branch being imported (via branch_pop_code, set by
        // MigrateLegacyDataCommand on every sheet row) so importing one branch
        // doesn't get silently blocked because another branch already used the
        // same legacy numbering.
        $branchPopCode = trim((string) (
            $customersData[0]['branch_pop_code']
            ?? $servicesData[0]['branch_pop_code']
            ?? $invoicesData[0]['branch_pop_code']
            ?? $paymentsData[0]['branch_pop_code']
            ?? ''
        ));
        $branchPopId = $branchPopCode !== ''
            ? Pop::where('pop_code', $branchPopCode)->orWhere('code', $branchPopCode)->value('id')
            : null;

        // 1. Validate Packages Sheet
        $validatedPackages = [];
        $seenPackageIds = [];
        foreach ($packagesData as $index => $row) {
            $oldPackageId = trim((string) ($row['old_package_id'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            $monthlyPriceInput = trim((string) ($row['monthly_price'] ?? ''));

            $errors = [];
            $warnings = [];
            $statusRow = 'valid';

            if ($oldPackageId === '') {
                $errors[] = 'ID paket lama wajib diisi.';
                $statusRow = 'error';
            } else {
                $pkgKey = strtolower($oldPackageId);
                if (isset($seenPackageIds[$pkgKey])) {
                    $errors[] = 'ID paket lama duplikat di sheet ini.';
                    $statusRow = 'error';
                }
                $seenPackageIds[$pkgKey] = true;
            }

            if ($name === '') {
                $errors[] = 'Nama paket wajib diisi.';
                $statusRow = 'error';
            }

            if ($monthlyPriceInput === '') {
                $errors[] = 'Harga paket wajib diisi.';
                $statusRow = 'error';
            } elseif (! is_numeric($monthlyPriceInput)) {
                $errors[] = 'Harga paket harus berupa angka.';
                $statusRow = 'error';
            }

            $validatedPackages[] = array_merge($row, [
                'original_no' => $index + 1,
                'old_package_id' => $oldPackageId,
                'name' => $name,
                'monthly_price' => is_numeric($monthlyPriceInput) ? (float) $monthlyPriceInput : null,
                'status_row' => $statusRow,
                'errors' => $errors,
                'warnings' => $warnings,
            ]);
        }

        // 2. Validate Customers Sheet
        $validatedCustomers = [];
        $seenCustomerIds = [];
        $seenPhones = [];
        foreach ($customersData as $index => $row) {
            $oldCustomerId = $this->cleanLegacyValue($row['old_customer_id'] ?? null) ?? '';
            if ($this->isInternalLegacyAccountId($oldCustomerId)) {
                continue; // Skip internal account rows (like PG...)
            }
            $fullName = $this->cleanLegacyValue($row['full_name'] ?? null) ?? '';
            $primaryPhone = $this->cleanLegacyValue($row['primary_phone'] ?? $row['phone'] ?? null) ?? '';
            $fullAddress = $this->cleanLegacyValue($row['full_address'] ?? null) ?? '';
            $identityNumber = $this->cleanLegacyValue($row['identity_number'] ?? null);
            $villageNameInput = $this->cleanLegacyValue($row['village'] ?? null) ?? '';
            $districtNameInput = $this->cleanLegacyValue($row['district'] ?? null) ?? '';
            $cityNameInput = $this->cleanLegacyValue($row['city'] ?? null) ?? '';
            $popCodeInput = $this->cleanLegacyValue($row['pop_code'] ?? null) ?? '';
            $popNameInput = $this->cleanLegacyValue($row['pop_name'] ?? null) ?? '';
            $distributionCodeInput = $this->cleanLegacyValue($row['distribution_code'] ?? null) ?? '';
            if ($distributionCodeInput === '0') {
                $distributionCodeInput = '';
            }

            $errors = [];
            $warnings = [];
            $statusRow = 'valid';

            if ($oldCustomerId === '') {
                $errors[] = 'ID pelanggan lama wajib diisi.';
                $statusRow = 'error';
            } else {
                $custKey = strtolower($oldCustomerId);
                if (isset($seenCustomerIds[$custKey])) {
                    $errors[] = 'ID pelanggan lama duplikat di sheet ini.';
                    $statusRow = 'error';
                }
                $seenCustomerIds[$custKey] = true;

                if ($this->scopeToBranchPopDirect(Customer::where('old_customer_id', $oldCustomerId), $branchPopId)->exists()) {
                    $errors[] = 'ID pelanggan lama sudah terdaftar di database.';
                    $statusRow = 'error';
                }
            }

            if ($fullName === '' && $primaryPhone === '' && empty($identityNumber) && $fullAddress === '') {
                $errors[] = 'Minimal salah satu identitas pelanggan wajib diisi: nama, HP, NIK, atau alamat.';
                $statusRow = 'error';
            }

            if ($fullName === '') {
                $warnings[] = 'Nama lengkap kosong; pelanggan akan disimpan dengan ID lama sebagai nama sementara.';
                $fullName = $oldCustomerId !== '' ? $oldCustomerId : 'Pelanggan Legacy';
            }

            if ($primaryPhone !== '') {
                $phoneKey = preg_replace('/\D+/', '', $primaryPhone) ?: $primaryPhone;
                if (isset($seenPhones[$phoneKey])) {
                    $warnings[] = 'Nomor HP duplikat di sheet ini; tetap diimport untuk review legacy.';
                }
                $seenPhones[$phoneKey] = true;

                if (Customer::where('primary_phone', $primaryPhone)->exists()) {
                    $warnings[] = 'Nomor HP sudah terdaftar di database; duplikasi dicegah berdasarkan ID pelanggan lama.';
                }
            } else {
                $warnings[] = 'Nomor HP kosong atau bernilai null; pelanggan akan masuk sebagai perlu dilengkapi.';
            }

            if ($fullAddress === '') {
                $warnings[] = 'Alamat lengkap kosong; pelanggan akan masuk sebagai perlu dilengkapi.';
            }

            $villageId = null;
            $districtId = null;
            $cityId = null;
            $villageName = null;
            $districtName = null;
            $cityName = null;

            if ($villageNameInput !== '') {
                $village = Village::with('district.city')
                    ->where('name', $villageNameInput)
                    ->when($districtNameInput !== '', function ($q) use ($districtNameInput) {
                        $q->whereHas('district', function ($dq) use ($districtNameInput) {
                            $dq->where('name', $districtNameInput);
                        });
                    })
                    ->first();

                if ($village) {
                    $villageId = $village->id;
                    $villageName = $village->name;
                    $districtId = $village->district_id;
                    $districtName = $village->district?->name;
                    $cityId = $village->district?->city_id;
                    $cityName = $village->district?->city?->name;
                } else {
                    $warnings[] = "Desa/Kelurahan '{$villageNameInput}' tidak ditemukan di master wilayah; teks legacy tetap disimpan.";
                    $villageName = $villageNameInput;
                    $districtName = $districtNameInput ?: null;
                    $cityName = $cityNameInput ?: null;
                }
            } else {
                // Try to resolve from fullAddress if available
                $resolved = $fullAddress !== '' ? $this->resolveRegionFromAddress($fullAddress) : null;
                if ($resolved) {
                    $villageId = $resolved['village_id'];
                    $villageName = $resolved['village_name'];
                    $districtId = $resolved['district_id'];
                    $districtName = $resolved['district_name'];
                    $cityId = $resolved['city_id'];
                    $cityName = $resolved['city_name'];
                } else {
                    $warnings[] = 'Desa/Kelurahan kosong; pelanggan akan masuk sebagai perlu dilengkapi.';
                    $districtName = $districtNameInput ?: null;
                    $cityName = $cityNameInput ?: null;
                }
            }

            if ($districtNameInput === '') {
                $warnings[] = 'Kecamatan kosong; pelanggan akan masuk sebagai perlu dilengkapi.';
            }
            if ($cityNameInput === '') {
                $warnings[] = 'Kota/Kabupaten kosong; pelanggan akan masuk sebagai perlu dilengkapi.';
            }

            // MigrateLegacyDataCommand nulis pop_code = kode POP (kalau
            // kategori_perangkat_jaringan legacy terisi) — BUKAN kode Region.
            // customers.pop_id wajib Region (konsisten dengan alur registrasi
            // manual & dropdown "Assign POP" di show() yang nge-query
            // `Pop::where('parent_id', $customer->pop_id)`); POP-nya sendiri
            // wajib masuk mini_pop_id, bukan menimpa pop_id. Tanpa ini pop_id
            // ketiban record ber-type mini_pop, "Assign POP" jadi kosong
            // (parent_id-nya nyari anak dari POP, bukan dari Region) dan
            // pelanggan hasil migrasi selalu perlu di-assign POP manual
            // walau datanya sudah lengkap di dump legacy.
            $pop = null;
            $branchPop = null;
            $miniPop = null;
            if ($popCodeInput === '' && $popNameInput === '') {
                $warnings[] = 'Region kosong; pelanggan tetap diimport untuk review dan belum siap billing.';
            } else {
                // Coba match berdasarkan kode PERSIS dulu (pop_code/code) — ini yang
                // membedakan Region dari POP-nya sendiri. `pop_name` di sheet SELALU
                // nama Region (legacyPop['pop_name'] di MigrateLegacyDataCommand, apa pun
                // kategori_perangkat_jaringan baris ini), jadi kalau nama disatukan ke query
                // yang sama lewat orWhere, ia ikut mencocokkan record Region itu sendiri dan
                // ->first() (tanpa ORDER BY, id Region selalu lebih kecil dari POP anaknya)
                // akan selalu balikin Region — POP hasil kode yang lebih spesifik
                // kekubur biar pun cocok juga. Makanya nama HANYA dipakai sebagai fallback
                // saat kode sama sekali tidak ketemu, bukan dicampur dalam satu OR.
                $pop = $popCodeInput !== ''
                    ? Pop::where('status', 'active')
                        ->where(function ($q) use ($popCodeInput) {
                            $q->where('pop_code', $popCodeInput)->orWhere('code', $popCodeInput);
                        })
                        ->first()
                    : null;

                if (! $pop && $popNameInput !== '') {
                    $pop = Pop::where('status', 'active')->where('name', $popNameInput)->first();
                }

                if (! $pop) {
                    $warnings[] = 'Region tidak ditemukan atau tidak aktif; pelanggan tetap diimport untuk review dan belum siap billing.';
                } elseif ($pop->type === 'mini_pop') {
                    $miniPop = $pop;
                    $branchPop = $pop->parent_id ? Pop::find($pop->parent_id) : null;
                    if (! $branchPop) {
                        $warnings[] = 'POP legacy tidak punya Region induk; pelanggan tetap diimport untuk review dan belum siap billing.';
                    }
                } else {
                    $branchPop = $pop;
                }
            }

            $rawLat = $row['latitude'] ?? null;
            $rawLon = $row['longitude'] ?? null;
            $normalizedLat = $this->normalizeCoordinate($rawLat);
            $normalizedLon = $this->normalizeCoordinate($rawLon);

            if (($rawLat !== null && $rawLat !== '' && $normalizedLat === null) ||
                ($rawLon !== null && $rawLon !== '' && $normalizedLon === null)) {
                $warnings[] = 'Format koordinat latitude/longitude tidak valid; nilai diabaikan.';
            }

            $validatedCustomers[] = array_merge($row, [
                'original_no' => $index + 1,
                'old_customer_id' => $oldCustomerId,
                'full_name' => $fullName,
                'phone' => $primaryPhone,
                'primary_phone' => $primaryPhone,
                'alternative_phone' => $this->cleanLegacyValue($row['alternative_phone'] ?? null),
                'email' => $this->cleanLegacyValue($row['email'] ?? null),
                'identity_number' => $identityNumber,
                'gender' => $this->cleanLegacyValue($row['gender'] ?? null) ?? 'Laki-laki',
                'customer_type' => $this->cleanLegacyValue($row['customer_type'] ?? null),
                'company_name' => $this->cleanLegacyValue($row['company_name'] ?? null),
                'npwp' => $this->cleanLegacyValue($row['npwp'] ?? null),
                'old_account_status' => $this->cleanLegacyValue($row['old_account_status'] ?? null),
                'full_address' => $fullAddress,
                'old_region_id' => $this->cleanLegacyValue($row['old_region_id'] ?? null),
                'old_branch_id' => $this->cleanLegacyValue($row['old_branch_id'] ?? null),
                'registration_date' => $this->normalizeLegacyDateTime($row['registration_date'] ?? null) ?? now()->format('Y-m-d H:i:s'),
                'pop_id' => $branchPop?->id,
                'pop_name' => $branchPop?->name,
                'pop_code' => $branchPop?->pop_code,
                'mini_pop_id' => $miniPop?->id,
                'distribution_code' => $distributionCodeInput,
                'city_id' => $cityId,
                'district_id' => $districtId,
                'village_id' => $villageId,
                'village_name' => $villageName,
                'district_name' => $districtName,
                'city_name' => $cityName,
                'latitude' => $normalizedLat,
                'longitude' => $normalizedLon,
                'status_row' => $statusRow,
                'errors' => $errors,
                'warnings' => $warnings,
            ]);
        }

        // 3. Validate Services Sheet
        $validatedServices = [];
        $seenRequestIds = [];
        foreach ($servicesData as $index => $row) {
            $oldRequestId = $this->cleanLegacyValue($row['old_request_id'] ?? null) ?? '';
            $oldCustomerId = $this->cleanLegacyValue($row['old_customer_id'] ?? null) ?? '';
            if ($this->isInternalLegacyAccountId($oldCustomerId)) {
                continue; // Skip services belonging to internal users
            }
            $oldPackageId = $this->cleanLegacyValue($row['old_package_id'] ?? null) ?? '';
            $requestStatus = $this->cleanLegacyValue($row['request_status'] ?? null);
            $serviceStatusInput = $this->cleanLegacyValue($row['service_status'] ?? null) ?? $requestStatus ?? '';

            $errors = [];
            $warnings = [];
            $statusRow = 'valid';

            if ($oldRequestId === '') {
                $errors[] = 'ID layanan/request lama wajib diisi.';
                $statusRow = 'error';
            } else {
                $reqKey = strtolower($oldRequestId);
                if (isset($seenRequestIds[$reqKey])) {
                    $errors[] = 'ID request lama duplikat di sheet ini.';
                    $statusRow = 'error';
                }
                $seenRequestIds[$reqKey] = true;

                if ($this->scopeToBranchPopViaCustomer(CustomerService::where('old_request_id', $oldRequestId), $branchPopId)->exists()) {
                    $errors[] = 'ID request lama sudah terdaftar di database.';
                    $statusRow = 'error';
                }
            }

            if ($oldCustomerId === '') {
                $errors[] = 'ID pelanggan lama wajib diisi.';
                $statusRow = 'error';
            } else {
                $customerInSheet = collect($validatedCustomers)->firstWhere('old_customer_id', $oldCustomerId);
                $customerInDb = Customer::where('old_customer_id', $oldCustomerId)->exists();
                if (! $customerInSheet && ! $customerInDb) {
                    $errors[] = "Pelanggan dengan ID '{$oldCustomerId}' tidak ditemukan.";
                    $statusRow = 'error';
                }
            }

            $package = null;
            if ($oldPackageId === '') {
                $errors[] = 'ID paket lama wajib diisi.';
                $statusRow = 'error';
            } else {
                $packageInSheet = collect($validatedPackages)->firstWhere('old_package_id', $oldPackageId);
                $packageInDb = InternetPackage::where('old_package_id', $oldPackageId)
                    ->orWhere('package_code', $oldPackageId)
                    ->first();

                if (! $packageInSheet && ! $packageInDb) {
                    $errors[] = "Paket dengan ID '{$oldPackageId}' tidak ditemukan.";
                    $statusRow = 'error';
                } else {
                    $package = $packageInDb ?? $packageInSheet;
                }
            }

            $serviceStatus = $this->mapLegacyServiceStatus($serviceStatusInput);
            $validStatuses = SubscriptionStatus::query()->where('is_active', true)->pluck('code')->all();

            if ($serviceStatusInput === '') {
                $warnings[] = 'Status layanan kosong; dimapping ke registered untuk review.';
                $serviceStatus = 'registered';
            } elseif (! in_array($serviceStatus, $validStatuses, true)) {
                $errors[] = "Status layanan '{$serviceStatusInput}' tidak didukung.";
                $statusRow = 'error';
            }

            $validatedServices[] = array_merge($row, [
                'original_no' => $index + 1,
                'old_request_id' => $oldRequestId,
                'old_customer_id' => $oldCustomerId,
                'old_package_id' => $oldPackageId,
                'old_cost_id' => $this->cleanLegacyValue($row['old_cost_id'] ?? null),
                'request_status' => $requestStatus,
                'installation_status' => $this->cleanLegacyValue($row['installation_status'] ?? null),
                'network_type' => $this->cleanLegacyValue($row['network_type'] ?? null),
                'member_type' => $this->cleanLegacyValue($row['member_type'] ?? null),
                'reason' => $this->cleanLegacyValue($row['reason'] ?? null),
                'package_id' => $package instanceof InternetPackage ? $package->id : ($package['old_package_id'] ?? null),
                'package_name' => $package instanceof InternetPackage ? $package->name : ($package['name'] ?? null),
                // Harga di sheet menang atas harga paket kalau terisi dan > 0:
                // data legacy punya paket 'default'/'undefined' berharga 0 yang
                // dipakai puluhan pelanggan yang sebenarnya bayar penuh. Harga
                // paket cuma dipakai sebagai fallback, bukan sebaliknya, supaya
                // tagihan bulanan berikutnya tidak terbit Rp 0.
                'monthly_price' => is_numeric($row['monthly_price'] ?? null) && (float) $row['monthly_price'] > 0
                    ? (float) $row['monthly_price']
                    : ($package instanceof InternetPackage ? $package->monthly_price : ($package['monthly_price'] ?? 0)),
                'other_fee' => is_numeric($row['other_fee'] ?? null) ? (float) $row['other_fee'] : 0,
                'service_status' => $serviceStatus,
                'activation_date' => $this->normalizeLegacyDate($row['activation_date'] ?? $row['finished_at'] ?? null),
                'due_date' => $this->normalizeLegacyDate($row['due_date'] ?? null),
                'status_row' => $statusRow,
                'errors' => $errors,
                'warnings' => $warnings,
            ]);
        }

        // 4. Validate Technical Details Sheet
        $validatedTechDetails = [];
        $seenReportIds = [];
        foreach ($techDetailsData as $index => $row) {
            $oldReportId = trim((string) ($row['old_report_id'] ?? ''));
            $oldCustomerId = trim((string) ($row['old_customer_id'] ?? ''));
            if ($this->isInternalLegacyAccountId($oldCustomerId)) {
                continue; // Skip tech details belonging to internal users
            }
            $oldRequestId = trim((string) ($row['old_request_id'] ?? ''));

            $errors = [];
            $warnings = [];
            $statusRow = 'valid';

            if ($oldReportId === '') {
                $errors[] = 'ID detail teknis/report lama wajib diisi.';
                $statusRow = 'error';
            } else {
                $repKey = strtolower($oldReportId);
                if (isset($seenReportIds[$repKey])) {
                    $errors[] = 'ID detail teknis lama duplikat di sheet ini.';
                    $statusRow = 'error';
                }
                $seenReportIds[$repKey] = true;

                if ($this->scopeToBranchPopViaCustomer(CustomerTechnicalDetail::where('old_report_id', $oldReportId), $branchPopId)->exists()) {
                    $errors[] = 'ID detail teknis lama sudah terdaftar di database.';
                    $statusRow = 'error';
                }
            }

            if ($oldCustomerId === '') {
                $errors[] = 'ID pelanggan lama wajib diisi.';
                $statusRow = 'error';
            } else {
                $customerInSheet = collect($validatedCustomers)->firstWhere('old_customer_id', $oldCustomerId);
                $customerInDb = Customer::where('old_customer_id', $oldCustomerId)->exists();
                if (! $customerInSheet && ! $customerInDb) {
                    $errors[] = "Pelanggan dengan ID '{$oldCustomerId}' tidak ditemukan.";
                    $statusRow = 'error';
                }
            }

            $validatedTechDetails[] = array_merge($row, [
                'original_no' => $index + 1,
                'old_report_id' => $oldReportId,
                'old_customer_id' => $oldCustomerId,
                'old_request_id' => $oldRequestId,
                'connection_type' => trim((string) ($row['connection_type'] ?? 'FTTH')),
                'ont_sn' => trim((string) ($row['router_or_ont_serial'] ?? $row['ont_sn'] ?? '')),
                'odp_code' => trim((string) ($row['odp_number'] ?? $row['odp_code'] ?? '')),
                'olt_code' => trim((string) ($row['olt_port'] ?? $row['olt_code'] ?? '')),
                'vlan_id' => trim((string) ($row['vlan_id'] ?? '')),
                'initial_attenuation' => $this->cleanDecimal($row['initial_attenuation'] ?? null, -999.99, 999.99),
                'actual_attenuation' => $this->cleanDecimal($row['actual_attenuation'] ?? null, -999.99, 999.99),
                'jitter_ms' => $this->cleanDecimal($row['jitter_ms'] ?? null, -999999.99, 999999.99),
                'latency_ms' => $this->cleanDecimal($row['latency_ms'] ?? null, -999999.99, 999999.99),
                'packet_loss_percent' => $this->cleanDecimal($row['packet_loss_percent'] ?? null, -999.99, 999.99),
                'speed_conformity_percent' => $this->cleanDecimal($row['speed_conformity_percent'] ?? null, -999.99, 999.99),
                'status_row' => $statusRow,
                'errors' => $errors,
                'warnings' => $warnings,
            ]);
        }

        // 5. Validate Invoices Sheet
        $validatedInvoices = [];
        $seenInvoiceIds = [];
        foreach ($invoicesData as $index => $row) {
            $oldInvoiceId = $this->cleanLegacyValue($row['old_invoice_id'] ?? null);
            $oldCostId = $this->cleanLegacyValue($row['old_cost_id'] ?? null);
            $oldRequestId = $this->cleanLegacyValue($row['old_request_id'] ?? null);
            $oldCustomerId = $this->cleanLegacyValue($row['old_customer_id'] ?? null) ?? '';
            if ($this->isInternalLegacyAccountId($oldCustomerId)) {
                continue; // Skip invoices belonging to internal users
            }
            $billingPeriod = $this->normalizeBillingPeriod($row['billing_period'] ?? null)
                ?? $this->normalizeBillingPeriod($row['issue_date'] ?? null)
                ?? '';
            $totalAmountInput = $this->cleanLegacyValue($row['total_amount'] ?? null) ?? '';
            $legacyInvoiceKey = $oldInvoiceId ?: $oldCostId;

            $errors = [];
            $warnings = [];
            $statusRow = 'valid';

            if (empty($legacyInvoiceKey)) {
                $errors[] = 'ID invoice lama atau ID biaya lama wajib diisi.';
                $statusRow = 'error';
            } else {
                $invKey = strtolower($legacyInvoiceKey);
                if (isset($seenInvoiceIds[$invKey])) {
                    $errors[] = 'ID invoice lama duplikat di sheet ini.';
                    $statusRow = 'error';
                }
                $seenInvoiceIds[$invKey] = true;

                $invoiceDupQuery = Invoice::where(function ($q) use ($legacyInvoiceKey) {
                    $q->where('old_invoice_id', $legacyInvoiceKey)->orWhere('old_cost_id', $legacyInvoiceKey);
                });
                if ($this->scopeToBranchPopDirect($invoiceDupQuery, $branchPopId)->exists()) {
                    $errors[] = 'ID invoice/biaya lama sudah terdaftar di database.';
                    $statusRow = 'error';
                }
            }

            if ($oldCustomerId === '' && empty($oldRequestId)) {
                $errors[] = 'ID pelanggan lama atau ID request lama wajib diisi.';
                $statusRow = 'error';
            } elseif ($oldCustomerId !== '') {
                $customerInSheet = collect($validatedCustomers)->firstWhere('old_customer_id', $oldCustomerId);
                $customerInDb = Customer::where('old_customer_id', $oldCustomerId)->exists();
                if (! $customerInSheet && ! $customerInDb) {
                    $warnings[] = "Pelanggan dengan ID '{$oldCustomerId}' belum ditemukan saat validasi; akan dicoba cocok lewat request saat import.";
                }
            }

            if ($billingPeriod === '') {
                $errors[] = 'Periode tagihan (YYYY-MM) wajib diisi.';
                $statusRow = 'error';
            } elseif (! preg_match('/^\d{4}-\d{2}$/', $billingPeriod)) {
                $errors[] = 'Format periode tagihan harus YYYY-MM.';
                $statusRow = 'error';
            }

            if ($totalAmountInput === '') {
                $errors[] = 'Total tagihan wajib diisi.';
                $statusRow = 'error';
            } elseif (! is_numeric($totalAmountInput)) {
                $errors[] = 'Total tagihan harus berupa angka.';
                $statusRow = 'error';
            }

            $validatedInvoices[] = array_merge($row, [
                'original_no' => $index + 1,
                'old_invoice_id' => $oldInvoiceId ?: $oldCostId,
                'old_cost_id' => $oldCostId,
                'old_request_id' => $oldRequestId,
                'old_customer_id' => $oldCustomerId,
                'billing_period' => $billingPeriod,
                'total_amount' => is_numeric($totalAmountInput) ? (float) $totalAmountInput : 0,
                'issue_date' => $this->normalizeLegacyDate($row['issue_date'] ?? null) ?? now()->format('Y-m-d'),
                'due_date' => $this->normalizeLegacyDate($row['due_date'] ?? null) ?? now()->addDays(10)->format('Y-m-d'),
                'installation_fee' => is_numeric($row['installation_fee'] ?? null) ? (float) $row['installation_fee'] : 0,
                'monthly_fee' => is_numeric($row['monthly_fee'] ?? null) ? (float) $row['monthly_fee'] : null,
                'other_fee' => is_numeric($row['other_fee'] ?? null) ? (float) $row['other_fee'] : 0,
                'status' => $this->mapLegacyInvoiceStatus($row['status'] ?? null),
                'status_row' => $statusRow,
                'errors' => $errors,
                'warnings' => $warnings,
            ]);
        }

        // 6. Validate Payments Sheet
        $validatedPayments = [];
        $seenPaymentIds = [];
        foreach ($paymentsData as $index => $row) {
            $oldPaymentId = $this->cleanLegacyValue($row['old_payment_id'] ?? null) ?? '';
            $oldInvoiceId = $this->cleanLegacyValue($row['old_invoice_id'] ?? null);
            $oldTransactionId = $this->cleanLegacyValue($row['old_transaction_id'] ?? null);
            $oldRequestId = $this->cleanLegacyValue($row['old_request_id'] ?? null);
            $oldCustomerId = $this->cleanLegacyValue($row['old_customer_id'] ?? null);
            if ($this->isInternalLegacyAccountId($oldCustomerId)) {
                continue; // Skip payments belonging to internal users
            }
            $billingPeriod = $this->normalizeBillingPeriod($row['billing_period'] ?? null);
            $amountInput = $this->cleanLegacyValue($row['amount'] ?? null) ?? '';
            $rawPaymentDate = $this->cleanLegacyValue($row['payment_date'] ?? null);
            $paymentDateInput = $this->normalizeLegacyDate($rawPaymentDate);

            $errors = [];
            $warnings = [];
            $statusRow = 'valid';

            if ($oldPaymentId === '') {
                $errors[] = 'ID pembayaran lama wajib diisi.';
                $statusRow = 'error';
            } else {
                $payKey = strtolower($oldPaymentId);
                if (isset($seenPaymentIds[$payKey])) {
                    $errors[] = 'ID pembayaran lama duplikat di sheet ini.';
                    $statusRow = 'error';
                }
                $seenPaymentIds[$payKey] = true;

                if ($this->scopeToBranchPopDirect(Payment::where('old_payment_id', $oldPaymentId), $branchPopId)->exists()) {
                    $errors[] = 'ID pembayaran lama sudah terdaftar di database.';
                    $statusRow = 'error';
                }
            }

            if (empty($oldInvoiceId) && empty($oldTransactionId) && empty($oldRequestId)) {
                $errors[] = 'ID invoice, ID transaksi, atau ID request lama wajib diisi.';
                $statusRow = 'error';
            } elseif (! empty($oldInvoiceId)) {
                $invoiceInSheet = collect($validatedInvoices)->firstWhere('old_invoice_id', $oldInvoiceId);
                $invoiceInDb = Invoice::where('old_invoice_id', $oldInvoiceId)->exists();
                if (! $invoiceInSheet && ! $invoiceInDb) {
                    $warnings[] = "Invoice dengan ID '{$oldInvoiceId}' belum ditemukan saat validasi; akan dicoba cocok lewat transaksi/request saat import.";
                }
            }

            if ($amountInput === '') {
                $errors[] = 'Nominal bayar wajib diisi.';
                $statusRow = 'error';
            } elseif (! is_numeric($amountInput)) {
                $errors[] = 'Nominal bayar harus berupa angka.';
                $statusRow = 'error';
            }

            if (empty($rawPaymentDate)) {
                $errors[] = 'Tanggal bayar wajib diisi.';
                $statusRow = 'error';
            } elseif (empty($paymentDateInput)) {
                $errors[] = 'Tanggal bayar tidak valid.';
                $statusRow = 'error';
            }

            $validatedPayments[] = array_merge($row, [
                'original_no' => $index + 1,
                'old_payment_id' => $oldPaymentId,
                'old_invoice_id' => $oldInvoiceId,
                'old_transaction_id' => $oldTransactionId,
                'old_request_id' => $oldRequestId,
                'old_customer_id' => $oldCustomerId,
                'billing_period' => $billingPeriod,
                'amount' => is_numeric($amountInput) ? (float) $amountInput : 0,
                'payment_date' => $paymentDateInput,
                'payment_method' => $this->mapLegacyPaymentMethod($row['payment_method'] ?? null),
                'received_by_old' => $this->cleanLegacyValue($row['received_by_old'] ?? null),
                'deposited_by_old' => $this->cleanLegacyValue($row['deposited_by_old'] ?? null),
                'status' => $this->mapLegacyPaymentStatus($row['status'] ?? null),
                'status_row' => $statusRow,
                'errors' => $errors,
                'warnings' => $warnings,
            ]);
        }

        return response()->json([
            'success' => true,
            'sheets' => [
                'customers' => ['rows' => $validatedCustomers],
                'packages' => ['rows' => $validatedPackages],
                'services' => ['rows' => $validatedServices],
                'technical_details' => ['rows' => $validatedTechDetails],
                'invoices' => ['rows' => $validatedInvoices],
                'payments' => ['rows' => $validatedPayments],
            ],
        ]);
    }

    public function confirmImport(Request $request)
    {
        $sheets = $request->input('sheets', []);
        $fileName = $request->input('file_name', 'Multi-sheet Import');

        if (is_string($sheets)) {
            $sheets = json_decode($sheets, true);
        }

        if (empty($sheets)) {
            return redirect()->route('customers.import')->withErrors('Tidak ada data yang di-import.');
        }

        $customersData = isset($sheets['customers']['rows']) ? $sheets['customers']['rows'] : ($sheets['customers'] ?? []);
        $packagesData = isset($sheets['packages']['rows']) ? $sheets['packages']['rows'] : ($sheets['packages'] ?? []);
        $servicesData = isset($sheets['services']['rows']) ? $sheets['services']['rows'] : ($sheets['services'] ?? []);
        $techDetailsData = isset($sheets['technical_details']['rows']) ? $sheets['technical_details']['rows'] : ($sheets['technical_details'] ?? []);
        $invoicesData = isset($sheets['invoices']['rows']) ? $sheets['invoices']['rows'] : ($sheets['invoices'] ?? []);
        $paymentsData = isset($sheets['payments']['rows']) ? $sheets['payments']['rows'] : ($sheets['payments'] ?? []);

        // Count totals
        $totalRows = count($customersData) + count($packagesData) + count($servicesData) + count($techDetailsData) + count($invoicesData) + count($paymentsData);
        $invalidRows = 0;
        $validRows = 0;

        foreach ([$customersData, $packagesData, $servicesData, $techDetailsData, $invoicesData, $paymentsData] as $sheetData) {
            foreach ($sheetData as $row) {
                if (($row['status_row'] ?? '') === 'error') {
                    $invalidRows++;
                } else {
                    $validRows++;
                }
            }
        }

        $batch = ImportBatch::create([
            'batch_number' => ImportBatch::generateBatchNumber(),
            'file_name' => $fileName,
            'uploaded_by' => auth()->id(),
            'total_rows' => $totalRows,
            'valid_rows' => $validRows,
            'invalid_rows' => $invalidRows,
            'status' => 'pending',
        ]);

        $insertedCount = 0;

        try {
            DB::transaction(function () use (
                $customersData, $packagesData, $servicesData, $techDetailsData, $invoicesData, $paymentsData,
                $batch, &$insertedCount
            ) {
                // Keep track of imported models mapping (old_id => new_id)
                $packagesMap = [];
                $customersMap = [];
                $invoicesMap = [];

                // 1. Process Packages
                foreach ($packagesData as $row) {
                    if (($row['status_row'] ?? '') === 'error') {
                        $this->logImportError($batch->id, $row, 'Packages', 'Baris error pada sheet Packages.');

                        continue;
                    }

                    // Check if package already exists in DB
                    $package = InternetPackage::where('old_package_id', $row['old_package_id'])
                        ->orWhere('package_code', $row['old_package_id'])
                        ->first();

                    if (! $package) {
                        $package = InternetPackage::create([
                            'package_code' => $row['old_package_id'],
                            'old_package_id' => $row['old_package_id'],
                            'name' => $row['name'],
                            'monthly_price' => $row['monthly_price'],
                            'ppn' => 0.00,
                            'total_price' => $row['monthly_price'],
                            'category' => $row['category'] ?? 'Paket Home Broadband',
                            'package_group' => $row['package_type'] ?? 'Broadband',
                            'bandwidth_label' => ($row['download_speed'] ?? '10').' Mbps',
                            'download_speed_mbps' => $row['download_speed'] ?? 10.00,
                            'upload_speed_mbps' => $row['upload_speed'] ?? 10.00,
                            'is_active' => true,
                        ]);
                    }

                    $packagesMap[$row['old_package_id']] = $package->id;
                    $insertedCount++;
                }

                // Pre-seed each target Region's registration-number sequence with the
                // highest numeric suffix among literal legacy customer_code values
                // in THIS batch. Without this, a row whose legacy code was cleared
                // (duplicate) can call Pop::generateRegistrationNumber() before a
                // later row with a literal code in the same "RQ" namespace is
                // inserted — the generator only checks already-committed rows, so
                // it can hand out a number a pending literal-code row needs,
                // causing a customer_code unique-constraint crash mid-batch.
                $maxLegacyNumberByPop = [];
                foreach ($customersData as $row) {
                    if (($row['status_row'] ?? '') === 'error') {
                        continue;
                    }
                    $code = trim((string) ($row['customer_code'] ?? ''));
                    $popIdForRow = $row['pop_id'] ?? null;
                    if ($code === '' || ! $popIdForRow) {
                        continue;
                    }
                    if (preg_match('/(\d+)$/', $code, $m)) {
                        $num = (int) $m[1];
                        $maxLegacyNumberByPop[$popIdForRow] = max($maxLegacyNumberByPop[$popIdForRow] ?? 0, $num);
                    }
                }
                foreach ($maxLegacyNumberByPop as $popId => $maxNum) {
                    $seq = PopSequence::firstOrCreate(
                        ['pop_id' => $popId, 'sequence_type' => PopSequence::TYPE_REGISTRATION],
                        ['current_number' => 0]
                    );
                    if ($seq->current_number < $maxNum) {
                        $seq->current_number = $maxNum;
                        $seq->save();
                    }
                }

                // 2. Process Customers
                foreach ($customersData as $row) {
                    if (($row['status_row'] ?? '') === 'error') {
                        $this->logImportError($batch->id, $row, 'Customers', 'Baris error pada sheet Customers.');

                        continue;
                    }

                    if (empty($row['old_customer_id'])) {
                        $this->logImportError($batch->id, $row, 'Customers', 'ID pelanggan lama kosong.');

                        continue;
                    }

                    if ($this->isInternalLegacyAccountId($row['old_customer_id'])) {
                        continue; // skip internal accounts in confirm
                    }

                    $pop = ! empty($row['pop_id']) ? Pop::find($row['pop_id']) : null;
                    $miniPop = ! empty($row['mini_pop_id']) ? Pop::find($row['mini_pop_id']) : null;
                    $distribution = null;
                    $distributionCode = trim((string) ($row['distribution_code'] ?? ''));
                    if ($distributionCode === '0') {
                        $distributionCode = '';
                    }
                    if ($distributionCode !== '' && $pop) {
                        $distribution = Distribution::firstOrCreate(
                            [
                                'code' => $distributionCode,
                            ],
                            [
                                'pop_id' => $pop->id,
                                'name' => $distributionCode,
                            ]
                        );
                    }
                    $customerCode = ! empty($row['customer_code']) ? $row['customer_code'] : ($pop?->generateRegistrationNumber() ?: $row['old_customer_id']);

                    // Backfill identitas person (rancangan-fase4-persons.md §3.2).
                    // Namespace = REGION (unik per instalasi), BUKAN old_branch_id
                    // yang bertabrakan lintas dump (jetis & sandya sama-sama IDCABANG=1).
                    // Anchor = IDPENGGUNA (old_customer_id), BUKAN customer_code yang
                    // bisa di-auto-generate saat bentrok → non-deterministik. firstOrCreate
                    // memastikan import ulang memungut person yang SAMA, jadi kerja merge
                    // manual gel.2 tidak hangus. IDPENGGUNA kosong → person berdiri sendiri.
                    $person = $this->resolveLegacyPerson(
                        $pop,
                        $row['old_customer_id'] ?? null,
                    );

                    $customer = Customer::create([
                        'person_id' => $person->id,
                        'customer_code' => $customerCode,
                        'old_customer_id' => $row['old_customer_id'],
                        'old_request_id' => $row['old_request_id'] ?? null,
                        'full_name' => $row['full_name'] ?: $row['old_customer_id'],
                        'identity_number' => $row['identity_number'] ?? null,
                        'gender' => $row['gender'] ?? 'Laki-laki',
                        'customer_type' => $row['customer_type'] ?? null,
                        'company_name' => $row['company_name'] ?? null,
                        'npwp' => $row['npwp'] ?? null,
                        'primary_phone' => $this->cleanLegacyValue($row['primary_phone'] ?? $row['phone'] ?? null) ?? '',
                        'alternative_phone' => $row['alternative_phone'] ?? null,
                        'email' => $row['email'] ?? null,
                        'registration_date' => $row['registration_date'] ?? now()->format('Y-m-d'),
                        'registered_by_name' => $row['registered_by_name'] ?? null,
                        'pop_id' => $pop?->id,
                        'mini_pop_id' => $miniPop?->id,
                        'distribution_id' => $distribution?->id,
                        'status' => 'registered', // Default, updated by service activation or mapping
                        'created_by' => auth()->id(),
                        'foto_rumah' => $row['foto_rumah'] ?? null,
                        'foto_kontrak' => $row['foto_kontrak'] ?? null,
                        'sales_code' => $row['sales_code'] ?? null,
                        'agent_code' => $row['agent_code'] ?? null,
                        'referral_customer_code' => $row['referral_customer_code'] ?? null,
                        'address' => $this->resolveLegacyAddressText($row),
                        'latitude' => $row['latitude'] ?? null,
                        'longitude' => $row['longitude'] ?? null,
                        'city_id' => $row['city_id'] ?? null,
                        'district_id' => $row['district_id'] ?? null,
                        'village_id' => $row['village_id'] ?? null,
                    ]);

                    CustomerAddress::create([
                        'customer_id' => $customer->id,
                        'old_region_id' => $row['old_region_id'] ?? null,
                        'old_branch_id' => $row['old_branch_id'] ?? null,
                        'full_address' => $this->resolveLegacyAddressText($row),
                        'city' => $row['city_name'] ?? $row['city'] ?? null,
                        'district' => $row['district_name'] ?? $row['district'] ?? null,
                        'village' => $row['village_name'] ?? $row['village'] ?? null,
                        'city_id' => $row['city_id'] ?? null,
                        'district_id' => $row['district_id'] ?? null,
                        'village_id' => $row['village_id'] ?? null,
                        'latitude' => $row['latitude'] ?? null,
                        'longitude' => $row['longitude'] ?? null,
                        'house_photo' => $row['foto_rumah'] ?? $row['house_photo'] ?? null,
                        'contract_photo' => $row['foto_kontrak'] ?? $row['contract_photo'] ?? null,
                    ]);

                    $customer->refresh();
                    if ($customer->data_completeness_status === 'draft') {
                        $customer->updateQuietly(['data_completeness_status' => 'perlu_dilengkapi']);
                    }

                    $customersMap[$row['old_customer_id']] = $customer->id;
                    $insertedCount++;
                }

                // 3. Process Services
                foreach ($servicesData as $row) {
                    if (($row['status_row'] ?? '') === 'error') {
                        $this->logImportError($batch->id, $row, 'Services', 'Baris error pada sheet Services.');

                        continue;
                    }

                    if ($this->isInternalLegacyAccountId($row['old_customer_id'] ?? null)) {
                        continue; // skip services for internal accounts
                    }

                    $customerId = $customersMap[$row['old_customer_id']] ?? $this->findScopedCustomerId($row['old_customer_id'], $row['branch_pop_code'] ?? null);
                    $packageId = $packagesMap[$row['old_package_id']] ?? InternetPackage::where('old_package_id', $row['old_package_id'])->value('id');

                    if (! $customerId || ! $packageId) {
                        $this->logImportError($batch->id, $row, 'Services', 'Gagal memetakan Customer ID atau Package ID.');

                        continue;
                    }

                    // Scoped by customer_id, not just old_request_id: legacy request
                    // codes (RQ...) are only unique within their source branch, so a
                    // global check here would silently skip a different branch's
                    // service just because another branch already used the same
                    // raw legacy number.
                    $existingService = CustomerService::where('old_request_id', $row['old_request_id'])
                        ->where('customer_id', $customerId)
                        ->first();
                    if ($existingService) {
                        continue;
                    }

                    $package = InternetPackage::findOrFail($packageId);
                    $monthlyPrice = (float) ($row['monthly_price'] ?? $package->monthly_price);
                    $ppnPercent = 0.00; // Legacy data uses 0% PPN
                    $otherFee = (float) ($row['other_fee'] ?? 0);
                    $totalBill = $monthlyPrice; // Biaya bulanan hanya berdasarkan dari Harga paket, biaya diluar standar (other_fee) tidak masuk ke tagihan bulanan rutin

                    $customer = Customer::findOrFail($customerId);
                    $serviceStatus = $this->mapLegacyServiceStatus($row['service_status'] ?? $row['request_status'] ?? null);

                    // Create service
                    $service = CustomerService::create([
                        'customer_id' => $customerId,
                        'internet_package_id' => $packageId,
                        'old_request_id' => $row['old_request_id'],
                        'old_cost_id' => $row['old_cost_id'] ?? null,
                        'request_status' => $row['request_status'] ?? null,
                        'installation_status' => $row['installation_status'] ?? null,
                        'network_type' => $row['network_type'] ?? null,
                        'member_type' => $row['member_type'] ?? null,
                        'reason' => $row['reason'] ?? null,
                        'package_name_snapshot' => $package->name,
                        'download_speed_snapshot' => $package->download_speed_mbps,
                        'upload_speed_snapshot' => $package->upload_speed_mbps,
                        'monthly_price' => $monthlyPrice,
                        'discount' => 0.00,
                        'ppn' => $ppnPercent,
                        'other_fee' => $otherFee > 0 ? $otherFee : null,
                        'total_monthly_bill' => $totalBill,
                        // No fallback to now() here: a fabricated "activated today" date
                        // makes a decades-old migrated customer look freshly activated,
                        // which fools anything reasoning about "billed this activation
                        // period" (e.g. GenerateMonthlyInvoicesCommand's double-bill guard).
                        // Leave it null if the legacy dump genuinely has no date for it.
                        'activation_date' => $row['activation_date'] ?? null,
                        'due_date' => $row['due_date'] ?? null,
                        'service_status' => $serviceStatus,
                        'billing_status' => ($serviceStatus === 'active') ? 'active' : 'inactive',
                        'profile' => $row['profile'] ?? null,
                        'contract_type' => $row['contract_type'] ?? null,
                        'activation_time' => $row['activation_time'] ?? null,
                        'activated_by_name' => $row['activated_by_name'] ?? null,
                        'admin_filter_at' => $row['admin_filter_at'] ?? null,
                        'admin_filter_by_name' => $row['admin_filter_by'] ?? null,
                    ]);

                    // Survey creation
                    if (! empty($row['survey_date']) || ! empty($row['surveyors'])) {
                        CustomerSurvey::create([
                            'customer_id' => $customerId,
                            'survey_status' => 'completed',
                            'survey_date' => $row['survey_date'] ?? null,
                            'start_time' => $row['survey_start_time'] ?? null,
                            'end_time' => $row['survey_end_time'] ?? null,
                            'duration_minutes' => $row['survey_duration_minutes'] ?? null,
                            'surveyors' => $row['surveyors'] ?? null,
                            'assigned_at' => $row['survey_assigned_at'] ?? null,
                            'fop_id' => $row['survey_fop_id'] ?? null,
                            'required_tools' => $row['required_tools'] ?? null,
                            'survey_photo' => ($row['survey_photo'] ?? '') ?: null,
                            'house_photo' => ($row['house_photo'] ?? '') ?: null,
                            'survey_note' => $row['survey_note'] ?? null,
                        ]);
                    }

                    // Installation creation
                    if (! empty($row['installation_date']) || ! empty($row['installation_technicians'])) {
                        CustomerInstallation::create([
                            'customer_id' => $customerId,
                            'installation_status' => 'completed',
                            'scheduled_date' => $row['installation_date'] ?? null,
                            'scheduled_time' => $row['installation_start_time'] ?? null,
                            'finished_date' => $row['installation_date'] ?? null,
                            'start_time' => $row['installation_start_time'] ?? null,
                            'end_time' => $row['installation_end_time'] ?? null,
                            'technicians' => $row['installation_technicians'] ?? null,
                            'assigned_at' => $row['installation_assigned_at'] ?? null,
                            'fop_id' => $row['installation_fop_id'] ?? null,
                            'installation_photo' => $row['installation_photo'] ?? null,
                            'contract_photo' => ($row['installation_contract_photo'] ?? '') ?: null,
                            'signature_photo' => ($row['installation_signature_photo'] ?? '') ?: null,
                            'installation_note' => $row['installation_note'] ?? null,
                        ]);
                    }

                    $updateData = [
                        'internet_package_id' => $packageId,
                        'status' => $serviceStatus,
                    ];

                    // Generate CID if active or suspended
                    // Rumus satu pintu (CustomerCidService, ADHOC-107 R3).
                    // updateQuietly() di bawah melewati CustomerObserver,
                    // jadi CID wajib dihitung eksplisit di sini.
                    if (in_array($serviceStatus, CustomerCidService::CID_STATUSES, true)) {
                        $cid = CustomerCidService::resolve($customer);
                        if ($cid !== null) {
                            $updateData['cid'] = $cid;
                        }
                    }

                    $customer->updateQuietly($updateData);
                    $customer->recalculateCompleteness();

                    // Halaman "Pelanggan Gagal"/"Putus Langganan" nampilin alasan +
                    // tanggal dari AuditLog transisi asli — data import gak pernah
                    // lewat transisi itu (updateQuietly di atas gak nyatet apa-apa),
                    // jadi kolom itu kosong buat pelanggan migrasi. Bikin AuditLog
                    // sintetis pakai ALASAN/tanggal legacy biar dua halaman itu bisa
                    // nampilin data yang sama seperti di sistem lama.
                    // '0000-00-00 …' legacy → Carbon -0001-11-30 → MySQL strict menolak & seluruh batch rollback.
                    $legacyChangedAt = ! empty($row['status_changed_at']) && ! str_starts_with((string) $row['status_changed_at'], '0000-00-00')
                        ? Carbon::parse($row['status_changed_at'])
                        : $customer->created_at;
                    $legacyReason = trim((string) ($row['reason'] ?? '')) ?: 'Data migrasi dari sistem lama (alasan tidak tercatat).';

                    if ($serviceStatus === 'rejected') {
                        // Fase 5.1 — stempel tanggal reject ke kolom nyata pakai
                        // tanggal legacy, supaya ORDER BY tab Gagal langsung benar
                        // tanpa harus jalankan command backfill setelah import.
                        $customer->updateQuietly(['rejected_at' => $legacyChangedAt]);

                        AuditLog::create([
                            'user_id' => $batch->uploaded_by,
                            'module' => 'Customer Workflow',
                            'action' => 'status_transition',
                            'auditable_type' => Customer::class,
                            'auditable_id' => $customer->id,
                            'old_values' => ['status' => 'registered'],
                            'new_values' => ['status' => 'rejected', 'note' => $legacyReason],
                            'ip_address' => null,
                            'user_agent' => null,
                            'created_at' => $legacyChangedAt,
                        ]);
                    } elseif ($serviceStatus === 'terminated') {
                        $customer->updateQuietly(['terminated_at' => $legacyChangedAt]);

                        AuditLog::create([
                            'user_id' => $batch->uploaded_by,
                            'module' => 'customers',
                            'action' => 'terminate',
                            'auditable_type' => Customer::class,
                            'auditable_id' => $customer->id,
                            'old_values' => ['status' => 'active'],
                            'new_values' => ['status' => 'terminated', 'reason' => $legacyReason],
                            'ip_address' => null,
                            'user_agent' => null,
                            'created_at' => $legacyChangedAt,
                        ]);

                        // Status Alat (List Putus Langganan) — pelanggan migrasi gak
                        // pernah lewat CustomerInstallationController (yang biasanya
                        // bikin CustomerDevice), jadi row-nya harus dibikin manual di
                        // sini juga, disinkron ke device_retrieved_at kalau data lama
                        // udah nyatet 'Sudah diambil'. Tanpa ini, Status Alat SELALU
                        // "Belum di Ambil" buat semua pelanggan hasil import legacy,
                        // gak peduli data aslinya gimana.
                        $deviceRetrievedStatus = trim((string) ($row['device_retrieved_status'] ?? ''));
                        if (! $customer->customerDevice) {
                            CustomerDevice::create([
                                'customer_id' => $customer->id,
                                'device_type' => 'Data Migrasi Legacy',
                                'device_retrieved_at' => $deviceRetrievedStatus === 'Sudah diambil' ? $legacyChangedAt : null,
                            ]);
                        }
                    }

                    $insertedCount++;
                }

                // 4. Process Technical Details
                foreach ($techDetailsData as $row) {
                    if (($row['status_row'] ?? '') === 'error') {
                        $this->logImportError($batch->id, $row, 'Technical Details', 'Baris error pada sheet Technical Details.');

                        continue;
                    }

                    if ($this->isInternalLegacyAccountId($row['old_customer_id'] ?? null)) {
                        continue; // skip internal account technical details
                    }

                    $customerId = $customersMap[$row['old_customer_id']] ?? $this->findScopedCustomerId($row['old_customer_id'], $row['branch_pop_code'] ?? null);

                    if (! $customerId) {
                        $this->logImportError($batch->id, $row, 'Technical Details', 'Gagal memetakan Customer ID.');

                        continue;
                    }

                    if (! empty($row['old_report_id']) && CustomerTechnicalDetail::where('old_report_id', $row['old_report_id'])->where('customer_id', $customerId)->exists()) {
                        continue;
                    }

                    CustomerTechnicalDetail::create([
                        'customer_id' => $customerId,
                        'old_report_id' => $row['old_report_id'],
                        'old_customer_id' => $row['old_customer_id'],
                        'old_request_id' => $row['old_request_id'] ?? null,
                        'connection_type' => $row['connection_type'] ?? 'FTTH',
                        'test_upload' => $row['test_upload'] ?? null,
                        'test_download' => $row['test_download'] ?? null,
                        'ssid' => $row['ssid'] ?? null,
                        'antenna_mac' => $row['antenna_mac'] ?? null,
                        'router_mac' => $row['router_mac'] ?? null,
                        'router_or_ont_serial' => $row['ont_sn'] ?? null,
                        'odp_number' => $row['odp_code'] ?? null,
                        'odp_port' => $row['odp_port'] ?? null,
                        'olt_port' => $row['olt_code'] ?? null,
                        'wireless_signal' => $row['wireless_signal'] ?? null,
                        'fiber_signal' => $row['fiber_signal'] ?? null,
                        'location_source' => $row['location_source'] ?? null,
                        'note' => $row['note'] ?? null,
                        'speedtest_photo' => $row['speedtest_photo'] ?? null,
                        'form_photo' => $row['form_photo'] ?? null,
                        'signed_form_photo' => $row['signed_form_photo'] ?? null,
                        'router_photo' => $row['router_photo'] ?? null,
                        'cable_photo' => $row['cable_photo'] ?? null,
                        'passive_device' => $row['passive_device'] ?? null,
                        'branch_number' => $row['branch_number'] ?? null,
                        'pop_number' => $row['pop_number'] ?? null,
                        'router_number' => $row['router_number'] ?? null,
                        'initial_attenuation' => $row['initial_attenuation'] ?? null,
                        'actual_attenuation' => $row['actual_attenuation'] ?? null,
                        'test_date' => $row['test_date'] ?? null,
                        'test_time' => $row['test_time'] ?? null,
                        'jitter_ms' => $row['jitter_ms'] ?? null,
                        'latency_ms' => $row['latency_ms'] ?? null,
                        'packet_loss_percent' => $row['packet_loss_percent'] ?? null,
                        'speed_conformity_percent' => $row['speed_conformity_percent'] ?? null,
                        'quality_score' => $row['quality_score'] ?? null,
                    ]);

                    // Update parent customer technical fields directly for detail compatibility
                    $customer = Customer::findOrFail($customerId);
                    $customer->updateQuietly([
                        'ont_sn' => $row['ont_sn'] ?? null,
                        'odp_code' => $row['odp_code'] ?? null,
                        'olt_code' => $row['olt_code'] ?? null,
                        'vlan_id' => $row['vlan_id'] ?? null,
                    ]);

                    $insertedCount++;
                }

                // 5. Process Invoices
                foreach ($invoicesData as $row) {
                    if (($row['status_row'] ?? '') === 'error') {
                        $this->logImportError($batch->id, $row, 'Invoices', 'Baris error pada sheet Invoices.');

                        continue;
                    }

                    if ($this->isInternalLegacyAccountId($row['old_customer_id'] ?? null)) {
                        continue; // skip internal accounts
                    }

                    $customerId = $customersMap[$row['old_customer_id'] ?? ''] ?? $this->findScopedCustomerId($row['old_customer_id'] ?? null, $row['branch_pop_code'] ?? null);
                    if (! $customerId && ! empty($row['old_request_id'])) {
                        $customerId = $this->scopeToBranchPopViaCustomer(
                            CustomerService::where('old_request_id', $row['old_request_id']),
                            $this->resolveBranchPopId($row['branch_pop_code'] ?? null)
                        )->value('customer_id');
                    }

                    if (! $customerId) {
                        $this->logImportError($batch->id, $row, 'Invoices', 'Gagal memetakan Customer ID.');

                        continue;
                    }

                    $customer = Customer::findOrFail($customerId);
                    $service = $customer->customerService;

                    if (! $service) {
                        $this->logImportError($batch->id, $row, 'Invoices', 'Layanan aktif untuk pelanggan tidak ditemukan.');

                        continue;
                    }

                    $legacyInvoiceId = $row['old_invoice_id'] ?: ($row['old_cost_id'] ?? null);
                    $existingInvoice = null;
                    if ($legacyInvoiceId || ! empty($row['old_cost_id'])) {
                        // Scoped by customer_id: old_invoice_id/old_cost_id (from
                        // legacy IDBIAYA) are only unique within their source branch.
                        $existingInvoice = Invoice::query()
                            ->where('customer_id', $customerId)
                            ->where(function ($query) use ($legacyInvoiceId, $row) {
                                if ($legacyInvoiceId) {
                                    $query->where('old_invoice_id', $legacyInvoiceId);
                                }
                                if (! empty($row['old_cost_id'])) {
                                    $query->orWhere('old_cost_id', $row['old_cost_id']);
                                }
                            })
                            ->first();
                    }

                    if ($existingInvoice) {
                        $invoicesMap[$legacyInvoiceId] = $existingInvoice->id;
                        if (! empty($row['old_cost_id'])) {
                            $invoicesMap[$row['old_cost_id']] = $existingInvoice->id;
                        }

                        continue;
                    }

                    // old_cost_id (from legacy IDBIAYA) is only unique within its
                    // source branch, but invoice_number has a global unique
                    // constraint — disambiguate with the target customer_id when
                    // another branch already claimed the same raw legacy number.
                    $invoiceNumber = 'INV-'.$legacyInvoiceId;
                    if (Invoice::where('invoice_number', $invoiceNumber)->exists()) {
                        $invoiceNumber = 'INV-'.$legacyInvoiceId.'-C'.$customerId;
                    }
                    $totalAmount = (float) $row['total_amount'];

                    // Legacy data mixes biaya pasang (install) & biaya bulanan into one
                    // record; MigrateLegacyDataCommand now splits it into one invoice
                    // per billing period and tags each with the real type.
                    $invoiceType = InvoiceType::tryFrom((string) ($row['invoice_type'] ?? ''))
                        ?? InvoiceType::BULANAN;

                    // `subtotal` diturunkan dari `total_amount`, bukan dijumlah ulang
                    // dari komponennya. Rumus lama (pasang + materai + prorata)
                    // menghitung materai DUA KALI karena `prorate_amount` yang dikirim
                    // command sudah termasuk materai, dan `installation_fee` tidak
                    // pernah ikut tersimpan — hasilnya 1.687 dari 1.707 invoice AWAL
                    // punya subtotal yang tidak nyambung dengan totalnya (mis. subtotal
                    // Rp 11.000 untuk tagihan Rp 330.000). Invoice legacy selalu
                    // PPN 0% & diskon 0, jadi subtotal = total.
                    $legacyPpn = 0.00;
                    $legacyDiscount = 0.00;
                    $subtotal = $totalAmount - $legacyPpn + $legacyDiscount;

                    $invoice = Invoice::create([
                        'invoice_number' => $invoiceNumber,
                        'invoice_type' => $invoiceType->value,
                        'old_invoice_id' => $legacyInvoiceId,
                        'old_cost_id' => $row['old_cost_id'] ?? null,
                        'old_request_id' => $row['old_request_id'] ?? null,
                        'customer_id' => $customerId,
                        'pop_id' => $customer->pop_id,
                        'customer_service_id' => $service->id,
                        'internet_package_id' => $service->internet_package_id,
                        'billing_period' => $row['billing_period'],
                        'issue_date' => $this->normalizeLegacyDate($row['issue_date'] ?? null) ?? now()->format('Y-m-d'),
                        'due_date' => $this->normalizeLegacyDate($row['due_date'] ?? null) ?? now()->addDays(10)->format('Y-m-d'),
                        'subtotal' => $subtotal,
                        'discount' => $legacyDiscount,
                        'ppn' => $legacyPpn, // Legacy invoices use 0% PPN
                        'total_amount' => $totalAmount,
                        'paid_amount' => 0.00,
                        'remaining_amount' => $totalAmount,
                        'invoice_status' => $this->mapLegacyInvoiceStatus($row['status'] ?? null),
                        'created_by' => auth()->id(),
                        'prorate_amount' => $row['prorate_amount'] ?? null,
                        'extra_cable_fee' => $row['extra_cable_fee'] ?? null,
                        'other_fee' => $row['other_fee'] ?? null,
                        'extra_installation_fee' => $row['extra_installation_fee'] ?? null,
                        'extra_pole_fee' => $row['extra_pole_fee'] ?? null,
                    ]);

                    $invoicesMap[$legacyInvoiceId] = $invoice->id;
                    if (! empty($row['old_cost_id'])) {
                        $invoicesMap[$row['old_cost_id']] = $invoice->id;
                    }
                    $insertedCount++;
                }

                // 6. Process Payments
                foreach ($paymentsData as $row) {
                    if (($row['status_row'] ?? '') === 'error') {
                        $this->logImportError($batch->id, $row, 'Payments', 'Baris error pada sheet Payments.');

                        continue;
                    }

                    if ($this->isInternalLegacyAccountId($row['old_customer_id'] ?? null)) {
                        continue; // skip internal account payments
                    }

                    // Resolve the payment's owning customer FIRST, scoped to the
                    // branch being imported. Legacy RQ/PE/IDBIAYA numbers restart
                    // from 1 in every branch dump, so the invoice lookup below MUST
                    // be constrained to this customer — kalau tidak, pembayaran bisa
                    // nyangkut ke invoice region lain yang kebetulan pakai nomor
                    // legacy yang sama (mis. RQ000005 ada di jetis_db & sand_db,
                    // masing-masing milik pelanggan berbeda: Hanif vs Eva).
                    $paymentCustomerId = $customersMap[$row['old_customer_id'] ?? '']
                        ?? $this->findScopedCustomerId($row['old_customer_id'] ?? null, $row['branch_pop_code'] ?? null);
                    if (! $paymentCustomerId && ! empty($row['old_request_id'])) {
                        $paymentCustomerId = $this->scopeToBranchPopViaCustomer(
                            CustomerService::where('old_request_id', $row['old_request_id']),
                            $this->resolveBranchPopId($row['branch_pop_code'] ?? null)
                        )->value('customer_id');
                    }

                    $invoiceId = $this->resolveLegacyInvoiceId($row, $invoicesMap, $paymentCustomerId ? (int) $paymentCustomerId : null);

                    if (! $invoiceId) {
                        $this->logImportError($batch->id, $row, 'Payments', 'Gagal memetakan Invoice ID.');

                        continue;
                    }

                    // Scoped by invoice_id, not just old_payment_id: legacy payment
                    // codes are only unique within their source branch.
                    if (Payment::where('old_payment_id', $row['old_payment_id'])->where('invoice_id', $invoiceId)->exists()) {
                        continue;
                    }

                    $invoice = Invoice::findOrFail($invoiceId);
                    // old_payment_id's "-PASANG" (installation-fee) variant is
                    // derived from legacy IDBIAYA, which is only unique within its
                    // source branch — disambiguate if another branch already
                    // claimed the same raw payment number.
                    $paymentNumber = 'PAY-'.$row['old_payment_id'];
                    if (Payment::where('payment_number', $paymentNumber)->exists()) {
                        $paymentNumber = 'PAY-'.$row['old_payment_id'].'-I'.$invoiceId;
                    }
                    $amount = (float) $row['amount'];
                    if ($amount <= 0) {
                        continue;
                    }

                    $payment = Payment::create([
                        'payment_number' => $paymentNumber,
                        'old_payment_id' => $row['old_payment_id'],
                        'old_transaction_id' => $row['old_transaction_id'] ?? null,
                        'old_request_id' => $row['old_request_id'] ?? null,
                        'billing_period' => $row['billing_period'] ?? null,
                        'received_by_old' => $row['received_by_old'] ?? null,
                        'deposited_by_old' => $row['deposited_by_old'] ?? null,
                        'invoice_id' => $invoiceId,
                        'customer_id' => $invoice->customer_id,
                        'pop_id' => $invoice->pop_id,
                        'payment_date' => $this->normalizeLegacyDate($row['payment_date'] ?? null) ?? now()->format('Y-m-d'),
                        'payment_method' => $this->mapLegacyPaymentMethod($row['payment_method'] ?? null),
                        'amount' => $amount,
                        'payment_status' => $this->mapLegacyPaymentStatus($row['status'] ?? null),
                        'received_by' => auth()->id(),
                        'note' => $row['note'] ?? 'Imported legacy payment',
                    ]);

                    // Update invoice paid & remaining amounts
                    $newPaidAmount = (float) $invoice->payments()->where('payment_status', PaymentStatus::VALID->value)->sum('amount');
                    $newRemaining = max(0.00, (float) $invoice->total_amount - $newPaidAmount);
                    $newStatus = $newPaidAmount <= 0
                        ? InvoiceStatus::BELUM_DIBAYAR->value
                        : ($newRemaining <= 0 ? InvoiceStatus::LUNAS->value : InvoiceStatus::SEBAGIAN->value);

                    // updateQuietly() — Invoice pakai RecordsAuditLogs (default
                    // ['updated','deleted']); ->update() biasa di loop ribuan
                    // baris pembayaran legacy numpuk satu AuditLog per baris.
                    // Ringkasan batch sudah dicatat sendiri (AuditLog 'confirm'
                    // di bawah), sama alasannya dengan updateQuietly() pelanggan
                    // di atas.
                    $invoice->updateQuietly([
                        'paid_amount' => $newPaidAmount,
                        'remaining_amount' => $newRemaining,
                        'invoice_status' => $newStatus,
                    ]);

                    $insertedCount++;
                }

                // Log audit batch
                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module' => 'Import Pelanggan',
                    'action' => 'confirm',
                    'auditable_type' => get_class($batch),
                    'auditable_id' => $batch->id,
                    'new_values' => ['imported_count' => $insertedCount],
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ]);

                $batch->update([
                    'imported_rows' => $insertedCount,
                    'status' => 'imported',
                ]);
            });
        } catch (\Exception $e) {
            $batch->update(['status' => 'failed']);
            Log::error('Multi-sheet Import Error: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            // Import massal sebelumnya nol notif hasil sama sekali (docs/plan/
            // analisa-status-implementasi-notifikasi.md §5) — meski proses ini
            // sinkron (uploader langsung lihat hasil di response), notif tetap
            // ninggalin jejak di /notifications biar batch_number gak ilang
            // kalau lupa dicatat manual.
            auth()->user()?->notify(new AppNotification(
                title: 'Import Pelanggan Gagal: '.$batch->batch_number,
                message: "Import gagal — {$e->getMessage()}",
                actionUrl: route('customers.import.batch-detail', $batch->id, false),
                type: NotificationType::ERROR
            ));

            return redirect()->route('customers.import')->withErrors('Gagal meng-import data: '.$e->getMessage());
        }

        auth()->user()?->notify(new AppNotification(
            title: 'Import Pelanggan Selesai: '.$batch->batch_number,
            message: "Berhasil meng-import {$insertedCount} baris data dari sheet migrasi.",
            actionUrl: route('customers.import.batch-detail', $batch->id, false),
            type: NotificationType::SUCCESS
        ));

        return redirect()->route('customers.index')->with('success', "Berhasil meng-import {$insertedCount} baris data dari sheet migrasi! (Batch: {$batch->batch_number})");
    }

    private function resolveRegionFromAddress(string $address): ?array
    {
        $villages = Village::with('district.city')->get();
        $matches = [];

        foreach ($villages as $v) {
            $vName = $v->name;
            $dName = $v->district->name;
            $cName = $v->district->city->name;

            if (stripos($address, $vName) !== false) {
                $hasDistrict = stripos($address, $dName) !== false;
                $hasCity = stripos($address, $cName) !== false;

                $score = 1;
                if ($hasDistrict) {
                    $score += 2;
                }
                if ($hasCity) {
                    $score += 1;
                }

                if ($hasDistrict && (preg_match('/kec\b/i', $address) || preg_match('/kecamatan\b/i', $address))) {
                    if (preg_match('/kec(amatan)?\s*'.preg_quote($dName, '/').'/i', $address)) {
                        $score += 2;
                    }
                }

                $matches[] = [
                    'village' => $v,
                    'score' => $score,
                ];
            }
        }

        if (empty($matches)) {
            return null;
        }

        usort($matches, function ($a, $b) {
            return $b['score'] <=> $a['score'];
        });

        $best = $matches[0]['village'];

        return [
            'village_id' => $best->id,
            'village_name' => $best->name,
            'district_id' => $best->district_id,
            'district_name' => $best->district?->name,
            'city_id' => $best->district?->city_id,
            'city_name' => $best->district?->city?->name,
        ];
    }

    private function logImportError($batchId, $row, $sheetName, $message)
    {
        ImportError::create([
            'import_batch_id' => $batchId,
            'row_number' => $row['original_no'] ?? null,
            'field_name' => $sheetName,
            'error_message' => "[{$sheetName}] ".$message,
            'raw_data' => $row,
        ]);
    }

    private function isInternalLegacyAccountId(mixed $value): bool
    {
        $legacyId = strtoupper($this->cleanLegacyValue($value) ?? '');

        return $legacyId !== '' && str_starts_with($legacyId, 'PG');
    }

    private function resolveLegacyAddressText(array $row): string
    {
        $streetAddress = trim((string) ($row['full_address'] ?? $row['address'] ?? $row['ALMT'] ?? $row['ALAMAT'] ?? ''));
        if ($streetAddress !== '' && ! in_array(strtolower($streetAddress), ['-', 'null', 'n/a'], true)) {
            return $streetAddress;
        }

        $parts = array_filter([
            trim((string) ($row['village_name'] ?? $row['village'] ?? $row['DESA'] ?? '')),
            trim((string) ($row['district_name'] ?? $row['district'] ?? $row['KEC'] ?? '')),
            trim((string) ($row['city_name'] ?? $row['city'] ?? $row['KOTA'] ?? '')),
        ]);

        if ($parts !== []) {
            return implode(', ', $parts);
        }

        return $streetAddress !== '' ? $streetAddress : '-';
    }

    /**
     * Resolve (atau buat) Person untuk baris legacy berdasar anchor stabil
     * "{cabang_pop_id}:{IDPENGGUNA}". Idempoten lintas import ulang — kunci utama
     * mekanisme persons (rancangan-fase4-persons.md §3.2). IDPENGGUNA kosong →
     * person baru tanpa legacy_key (tak bisa di-anchor, tapi tetap punya identitas).
     *
     * Namespace WAJIB memakai REGION, BUKAN `old_branch_id` (IDCABANG legacy).
     * Terbukti dua dump terpisah (jetis_db & sand_db) sama-sama memakai IDCABANG=1
     * dan IDPENGGUNA mulai dari PE000001, jadi "1:PE000042" bertabrakan lintas
     * region dan pelanggan Sandya nyantol ke person Jetis. Kelas bug yang sama
     * dengan tabrakan customer_code lintas region. Region unik per instalasi.
     */
    private function resolveLegacyPerson(?Pop $pop, ?string $legacyCustomerId): Person
    {
        $legacyCustomerId = trim((string) ($legacyCustomerId ?? ''));
        if ($legacyCustomerId === '') {
            return Person::create();
        }

        $branchNs = $this->resolveCabangPopId($pop) ?? 'nopop';
        $legacyKey = $branchNs.':'.$legacyCustomerId;

        return Person::firstOrCreate(['legacy_key' => $legacyKey]);
    }

    /**
     * Naik ke akar pohon Region (region) dari sebuah Region (bisa POP). Sengaja
     * TANPA cache: walk ini murah (pohon Region dangkal, PK lookup di tabel kecil).
     * Cache keyed pop_id pernah dicoba tapi rapuh — instance controller bisa
     * di-reuse lintas request/test sementara pop_id di-reuse setelah refresh DB,
     * membuat cache menunjuk region yang salah. Recompute selalu benar.
     */
    private function resolveCabangPopId(?Pop $pop): ?int
    {
        if (! $pop) {
            return null;
        }

        $node = $pop;
        while ($node && $node->parent_id) {
            $node = Pop::find($node->parent_id);
        }

        return $node?->id ?? $pop->id;
    }

    private function cleanLegacyValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return in_array(strtolower($value), ['null', 'nil', 'n/a', '-'], true) ? null : $value;
    }

    private function normalizeLegacyDate(mixed $value): ?string
    {
        $value = $this->cleanLegacyValue($value);
        if ($value === null || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Sama seperti normalizeLegacyDate(), tapi jam:menit:detik dipertahankan.
     * Dipakai khusus registration_date — tabel Ringkasan Waktu & Penanggung
     * Jawab di halaman detail pelanggan nampilin jam registrasi, jadi
     * normalizeLegacyDate() yang motong ke Y-m-d bakal bikin jamnya
     * selalu 00:00:00.
     */
    private function normalizeLegacyDateTime(mixed $value): ?string
    {
        $value = $this->cleanLegacyValue($value);
        if ($value === null || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeBillingPeriod(mixed $value): ?string
    {
        $value = $this->cleanLegacyValue($value);
        if ($value === null || str_starts_with($value, '0000-00')) {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}$/', $value)) {
            return $value;
        }

        try {
            return Carbon::parse($value)->format('Y-m');
        } catch (\Throwable) {
            return $value;
        }
    }

    private function normalizeCoordinate(mixed $value): ?string
    {
        $value = $this->cleanLegacyValue($value);
        if ($value === null) {
            return null;
        }

        // Replace comma with dot
        $value = str_replace(',', '.', $value);

        // Keep only digits, dots, minus sign
        $value = preg_replace('/[^\d\.\-]/', '', $value);

        if (! is_numeric($value)) {
            return null;
        }

        $floatVal = (float) $value;

        // If the absolute value is out of range (> 180), it means it's a shifted coordinate (missing decimal point)
        if (abs($floatVal) > 180) {
            // Strip any existing dot or minus sign to get only digits
            $isNegative = str_starts_with($value, '-');
            $digits = preg_replace('/[^\d]/', '', $value);

            if ($digits === '') {
                return null;
            }

            if ($isNegative) {
                // Negative coordinates in Indonesia are always latitude (around -7 or -8)
                // Place the dot after the first digit
                $normalized = '-'.substr($digits, 0, 1).'.'.substr($digits, 1);
            } else {
                // Positive coordinates
                if (str_starts_with($digits, '1')) {
                    // Longitude in Indonesia is around 110-115
                    // Place the dot after the first 3 digits
                    $normalized = substr($digits, 0, 3).'.'.substr($digits, 3);
                } else {
                    // Positive latitude
                    $normalized = substr($digits, 0, 1).'.'.substr($digits, 1);
                }
            }
            $value = $normalized;
        }

        return is_numeric($value) ? $value : null;
    }

    private function cleanDecimal(mixed $value, float $min = -999.99, float $max = 999.99): ?float
    {
        $cleaned = $this->cleanLegacyValue($value);
        if ($cleaned === null) {
            return null;
        }

        // Replace comma with dot
        $cleaned = str_replace(',', '.', $cleaned);

        // Keep only digits, dots, minus sign
        $cleaned = preg_replace('/[^\d\.\-]/', '', $cleaned);

        if (! is_numeric($cleaned)) {
            return null;
        }

        $val = (float) $cleaned;

        return ($val >= $min && $val <= $max) ? $val : null;
    }

    private function mapLegacyServiceStatus(?string $status): string
    {
        $normalized = strtolower(str_replace([' ', '-', '/'], '_', $this->cleanLegacyValue($status) ?? ''));

        return [
            'active' => 'active',
            'aktif' => 'active',
            'putus' => 'terminated',
            'berhenti' => 'terminated',
            'terminated' => 'terminated',
            'gagal' => 'rejected',
            'rejected' => 'rejected',
            // 'DISURVEI' di sistem lama = survey SUDAH selesai + admin sudah ACC
            // (DISURVEY & DIACC keduanya terisi, DIPROSES masih kosong) — itu
            // tahap "Verif & Pemasangan" (nunggu tim instalasi), BUKAN "Survey"
            // (yang berarti belum disurvey sama sekali). Ketuker sebelumnya bikin
            // pelanggan migrasi nyasar ke antrian Survey padahal harusnya di
            // antrian Verif & Pemasangan.
            'disurvei' => 'waiting_installation',
            // 'DIPROSES' = teknisi pemasangan sudah ditugaskan (DIPROSES terisi),
            // belum Terpasang. Dulu tidak dipetakan → "Status layanan tidak
            // didukung" → layanan ditolak importer (Jetis RQ001910, 2026-11-11).
            'diproses' => 'installation_in_progress',
            'survey' => 'waiting_survey',
            'menunggu_survey' => 'waiting_survey',
            // 'PENGAJUAN' = request udah diajukan di sistem lama (masuk tabel
            // prosedure_permintaan_wifi), DISURVEY masih kosong = belum disurvey
            // sama sekali. Itu tahap "Survey" (nunggu dijadwalkan), bukan
            // "registered" polos — kalau dipetakan ke registered, pelanggan ini
            // gak nongol di antrian Survey sampai ada yang manual mulai survey.
            'pengajuan' => 'waiting_survey',
            'calon_pelanggan' => 'registered',
            'terdaftar' => 'registered',
            'registered' => 'registered',
            'menunggu_pemasangan' => 'waiting_installation',
            'waiting_installation' => 'waiting_installation',
            'isolir' => 'suspended',
            'suspended' => 'suspended',
            '' => 'registered',
        ][$normalized] ?? $normalized;
    }

    private function mapLegacyInvoiceStatus(mixed $status): string
    {
        $normalized = strtolower(str_replace([' ', '-'], '_', $this->cleanLegacyValue($status) ?? ''));

        return match ($normalized) {
            'lunas', 'paid' => InvoiceStatus::LUNAS->value,
            'sebagian', 'partial' => InvoiceStatus::SEBAGIAN->value,
            'batal', 'cancelled' => InvoiceStatus::BATAL->value,
            'belum_dibayar', 'unpaid', '' => InvoiceStatus::BELUM_DIBAYAR->value,
            default => InvoiceStatus::BELUM_DIBAYAR->value,
        };
    }

    private function mapLegacyPaymentMethod(mixed $method): string
    {
        $normalized = strtolower(str_replace([' ', '-'], '_', $this->cleanLegacyValue($method) ?? 'cash'));

        return [
            'tunai' => 'cash',
            'cash' => 'cash',
            'transfer' => 'transfer',
            'bank_transfer' => 'transfer',
            // 'qris' DIHAPUS dari PaymentMethod (2026-09-22) — legacy 'qris'
            // sekarang jatuh ke fallback 'lainnya' di bawah.
        ][$normalized] ?? 'lainnya';
    }

    private function mapLegacyPaymentStatus(mixed $status): string
    {
        $normalized = strtolower(str_replace([' ', '-'], '_', $this->cleanLegacyValue($status) ?? 'valid'));

        return match ($normalized) {
            // 'pending' legacy tak lagi punya padanan — PaymentStatus::PENDING
            // dihapus (sistem ini tak punya alur verifikasi bertahap, semua
            // jalur insert baru selalu VALID langsung). Data legacy berstatus
            // "pending" berarti sudah tercatat sebagai transaksi, jadi masuk
            // akal dipetakan VALID juga, bukan dibuang atau diberi status
            // yang tak ada lagi.
            'valid', 'diterima', 'lunas', 'pending', '' => PaymentStatus::VALID->value,
            'ditolak', 'rejected', 'batal' => PaymentStatus::DITOLAK->value,
            default => PaymentStatus::VALID->value,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $invoicesMap
     * @param  int|null  $customerId  Pelanggan pemilik pembayaran (sudah di-scope
     *                                per region). Semua fallback DB di bawah
     *                                dibatasi ke pelanggan ini.
     */
    private function resolveLegacyInvoiceId(array $row, array $invoicesMap, ?int $customerId = null): ?int
    {
        foreach (['old_invoice_id', 'old_transaction_id'] as $field) {
            $key = $row[$field] ?? null;
            if ($key && isset($invoicesMap[$key])) {
                return $invoicesMap[$key];
            }
        }

        // Tiap fallback DB di bawah mencocokkan nomor legacy mentah
        // (old_invoice_id / old_cost_id / old_request_id) yang HANYA unik dalam
        // region asalnya. Batasi tiap lookup ke pelanggan pemilik pembayaran biar
        // tabrakan lintas region (nomor RQ/IDBIAYA yang sama dipakai ulang di
        // region lain) gak diam-diam menempelkan pembayaran ini ke invoice milik
        // pelanggan region lain. Tanpa scope ini, pembayaran Eva (sand_db,
        // RQ000005) bisa nyangkut ke invoice Hanif (jetis_db, RQ000005).
        $scope = fn ($query) => $customerId ? $query->where('customer_id', $customerId) : $query;

        if (! empty($row['old_invoice_id'])) {
            $invoiceId = $scope(Invoice::where('old_invoice_id', $row['old_invoice_id']))->value('id');
            if ($invoiceId) {
                return (int) $invoiceId;
            }
        }

        if (! empty($row['old_transaction_id'])) {
            $invoiceId = $scope(Invoice::where('old_cost_id', $row['old_transaction_id']))->value('id');
            if ($invoiceId) {
                return (int) $invoiceId;
            }
        }

        if (! empty($row['old_request_id']) && ! empty($row['billing_period'])) {
            $invoiceId = $scope(Invoice::where('old_request_id', $row['old_request_id'])
                ->where('billing_period', $row['billing_period']))->value('id');
            if ($invoiceId) {
                return (int) $invoiceId;
            }
        }

        return null;
    }

    public function activate(Customer $customer)
    {
        if (! $customer->exists) {
            $customer = Customer::findOrFail(request()->route('customer'));
        }

        $hasWorkflowTask = $customer->tasks()
            ->whereIn('task_type', [TaskType::SURVEY->value, TaskType::PEMASANGAN->value])
            ->exists();
        if ($hasWorkflowTask) {
            return $this->redirectToCustomer($customer)
                ->with('error', 'Aktivasi manual hanya untuk data migrasi lama. Pelanggan ini punya riwayat Task Survey/Pemasangan, harus diaktifkan lewat alur verifikasi normal.');
        }

        // Hanya untuk pelanggan migrasi yang TERBUKTI sudah aktif di sistem lama
        // (request_status legacy = ACTIVE). Pelanggan migrasi yang di sistem lama
        // masih nyangkut di SRV/PSB (PENGAJUAN/DIPROSES/GAGAL) tetap harus lewat
        // alur SRV/PSB normal di sistem baru, bukan di-bypass di sini.
        $legacyRequestStatus = $customer->customerService?->request_status;
        if (! $customer->old_customer_id || $legacyRequestStatus !== 'ACTIVE') {
            return $this->redirectToCustomer($customer)
                ->with('error', 'Aktivasi manual hanya untuk pelanggan migrasi yang terbukti sudah aktif di sistem lama.');
        }

        $completeness = $customer->dataCompleteness();
        if (! $completeness['is_ready_billing']) {
            return $this->redirectToCustomer($customer)
                ->with('error', 'Pelanggan tidak bisa diaktifkan karena data wajib belum lengkap.');
        }

        if (! $customer->internet_package_id) {
            return $this->redirectToCustomer($customer)
                ->with('error', 'Pelanggan tidak memiliki paket internet aktif.');
        }

        $service = $customer->customerService;
        if (! $service) {
            return $this->redirectToCustomer($customer)
                ->with('error', 'Data layanan pelanggan tidak ditemukan.');
        }

        if ($service->total_monthly_bill <= 0) {
            return $this->redirectToCustomer($customer)
                ->with('error', 'Total tagihan bulanan tidak valid (harus lebih besar dari 0).');
        }

        $pop = $customer->pop;
        if (! $pop) {
            return $this->redirectToCustomer($customer)
                ->with('error', 'Region pelanggan tidak ditemukan.');
        }

        if (! $pop->cid_prefix) {
            return $this->redirectToCustomer($customer)
                ->with('error', 'Konfigurasi prefix CID pada Region asal pelanggan belum lengkap. Pastikan field cid_prefix terisi.');
        }

        // Load relasi teknis dan distribusi untuk generate CID kompleks
        $customer->loadMissing(['customerTechnicalDetail', 'distribution', 'village']);
        DB::transaction(function () use ($customer, $service) {
            // CID lewat rumus satu pintu (CustomerCidService, ADHOC-107 R3):
            // {cid_prefix}{segmen POP}{kode Distribusi}{REQ ID}.
            // cid_prefix sudah dipastikan terisi di atas, jadi resolve() tidak null.
            $cid = CustomerCidService::resolve($customer) ?? $customer->cid;

            $oldValues = [
                'cid' => $customer->cid,
                'status' => $customer->status,
                'data_completeness_status' => $customer->data_completeness_status,
                'service_status' => $service->service_status,
                'billing_status' => $service->billing_status,
            ];

            $customer->update([
                'cid' => $cid,
                'status' => 'active',
                'data_completeness_status' => 'siap_billing',
            ]);

            $service->update([
                'service_status' => 'aktif',
                'billing_status' => 'active',
                'activated_by_name' => auth()->user()->name,
                'activated_by_user_id' => auth()->id(),
                'activation_time' => $service->activation_time ?? now()->format('H:i:s'),
            ]);

            $newValues = [
                'cid' => $cid,
                'status' => 'active',
                'data_completeness_status' => 'siap_billing',
                'service_status' => 'aktif',
                'billing_status' => 'active',
            ];

            AuditLog::create([
                'user_id' => auth()->id(),
                'module' => 'Data Pelanggan',
                'action' => 'activate',
                'auditable_type' => get_class($customer),
                'auditable_id' => $customer->id,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);

            try {
                $telegram = app(TelegramBotService::class);
                $message = "🎉 <b>Pelanggan Aktif</b>\n";
                $message .= "Pelanggan: {$customer->full_name}\n";
                $message .= "CID: {$cid}\n";
                $message .= "No. HP: {$customer->primary_phone}\n";
                $message .= "Region: {$customer->pop->name}\n";
                $message .= 'Telah berhasil diaktivasi dan masuk siklus penagihan.';
                $telegram->sendMessage($message);
            } catch (\Exception $e) {
                Log::error('Gagal mengirim notifikasi Telegram: '.$e->getMessage());
            }
        });

        // Reload untuk mendapatkan CID yang baru disimpan
        $customer->refresh();

        return $this->redirectToCustomer($customer)
            ->with('success', "Layanan pelanggan berhasil diaktifkan! CID: {$customer->cid}");
    }

    /**
     * Skema 3 (2026-09-12) — autocomplete "ID Referral Pelanggan" di form
     * registrasi/edit. Cari pelanggan existing by CID/nama/customer_code,
     * dipakai buat isi `referral_customer_id`. Gerbang permission sama
     * dengan form yang memuatnya (customers.create|customers.update).
     */
    public function searchReferral(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if ($q === '') {
            return response()->json([]);
        }

        $customers = Customer::query()
            ->where(function ($query) use ($q) {
                $query->where('full_name', 'like', "%{$q}%")
                    ->orWhere('cid', 'like', "%{$q}%")
                    ->orWhere('customer_code', 'like', "%{$q}%");
            })
            ->orderBy('full_name')
            ->limit(15)
            ->get(['id', 'customer_code', 'full_name']);

        return response()->json($customers);
    }
}
