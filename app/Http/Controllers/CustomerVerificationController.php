<?php

namespace App\Http\Controllers;

use App\Enums\NotificationType;
use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\WorkflowTransition;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\InventorySerialSale;
use App\Models\RegistrationCancelCategory;
use App\Models\Task;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\CableOverageService;
use App\Services\ClientRequestDateService;
use App\Services\CustomerCidService;
use App\Services\CustomerVerificationDetailService;
use App\Services\CustomerVerificationEditService;
use App\Services\CustomerWorkflowService;
use App\Services\EffectiveAccessService;
use App\Services\InitialInvoiceService;
use App\Services\TeknisiWorkloadService;
use App\Services\TelegramBotService;
use App\Support\LikeSearch;
use App\Support\PhoneSearch;
use App\Support\RedamanInput;
use App\Support\RupiahInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CustomerVerificationController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('customers.detail.installation.view'), 403);

        $statuses = [
            'waiting_acc',
            'surveyed',
            'waiting_installation',
            'installation_in_progress',
            'revision_installation',
            'installed',
            'verification_admin',
        ];

        $query = Customer::with([
            'village.district',
            'pop',
            'customerService',
            'latestInstallation.technician',
            'latestSurvey',
            'internetPackage.slaSettings',
            'fopTasks' => fn ($q) => $q->where('category', TaskType::PEMASANGAN->value)
                ->whereNotIn('status', [TaskStatus::SELESAI->value, TaskStatus::DIBATALKAN->value])
                ->with('task:id,scheduled_at,sla_minutes'),
            'tasks' => function ($q) {
                $q->where('task_type', TaskType::SURVEY->value)
                    ->where('status', TaskStatus::SELESAI->value)
                    ->orderByDesc('completed_at')
                    ->limit(1);
            },
        ])
            ->applyUserScope()
            ->whereIn('status', $statuses);

        // Teknisi cuma boleh liat pelanggan yang Task Pemasangan-nya PERNAH
        // dijadwalkan buat dirinya — bukan seluruh antrean verifikasi/pemasangan.
        // NOC/FOP/Admin/Owner (hasFullAccess) tetap liat semua buat supervisi.
        // Lihat catatan sama di CustomerSurveyController::index().
        // Teknisi yang menginput pelanggan (created_by) ikut melihatnya supaya bisa
        // memantau progres pemasangan. Visibilitas saja: aksi tetap wajib dijadwalkan
        // FOP (lihat CustomerInstallationController::start()).
        if (! auth()->user()->hasFullAccess() && auth()->user()->isTechnician()) {
            $query->where(function ($q) {
                $q->whereHas('tasks', function ($t) {
                    $t->where('task_type', TaskType::PEMASANGAN->value)
                        ->whereHas('teamMembers', fn ($tm) => $tm->where('user_id', auth()->id()));
                })->orWhere('created_by', auth()->id());
            });
        }

        if ($request->filled('search')) {
            $search = LikeSearch::sanitize((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('identity_number', 'like', "%{$search}%")
                    ->orWhere('primary_phone', 'like', "%{$search}%")
                    // HP tersimpan tidak seragam (62…/0…/+62…) — cocokkan inti nomor.
                    ->when(PhoneSearch::core($search), fn ($phoneQuery, string $core) => $phoneQuery->orWhere('primary_phone', 'like', "%{$core}%"));
            });
        }

        $customers = $query->latest()->paginate(15);

        // Pakai hasAllPopAccess(), bukan `! empty($allowedPopIds)`: getAllowedPopIds()
        // mengembalikan array kosong untuk ALL_POP *dan* untuk user yang scope-nya
        // belum di-setup. Menafsirkan kosong = "jangan filter" membuat user tanpa
        // scope melihat seluruh teknisi lintas region (CLAUDE.md, bagian Region Scope).
        $accessService = app(EffectiveAccessService::class);
        $user = auth()->user();
        $teknisiList = app(TeknisiWorkloadService::class)->summarize(
            $accessService->hasAllPopAccess($user),
            $accessService->getAllowedPopIds($user),
        );

        return view('verifications.queue', compact('customers', 'teknisiList'));
    }

    /**
     * Fragment 3 <td> (STATUS, WAKTU LIVE, ACTION) satu baris antrean —
     * dipanggil dari verifications/queue.blade.php saat Echo nangkep
     * App\Events\CustomerVerificationStatusChanged, biar baris di layar admin
     * lain ikut sinkron tanpa reload (docs/plan/analisa-realtime-spa-
     * operasional.md §2.1 no. 10). Guard sama seperti showAdmin() — endpoint
     * ini dipanggil by ID langsung, bukan lewat query index() yang sudah scope.
     */
    public function row(Customer $customer)
    {
        $user = auth()->user();
        $hasPermission = $user->hasPermission('customers.detail.installation.validate')
            || $user->hasPermission('customers.detail.installation.view')
            || $user->hasPermission('customers.detail.survey.view')
            || $user->hasPermission('customers.detail.survey.update')
            || $user->hasPermission('customers.view')
            || $user->hasPermission('*');
        abort_unless($hasPermission, 403);

        $this->authorizeCustomerPopScope($user, $customer);

        if (! $user->hasFullAccess() && $user->isTechnician()) {
            $isAssigned = Task::where('customer_id', $customer->id)
                ->whereIn('task_type', [TaskType::SURVEY->value, TaskType::PEMASANGAN->value])
                ->whereHas('teamMembers', fn ($tm) => $tm->where('user_id', $user->id))
                ->exists();

            abort_unless($isAssigned, 403, 'Anda bukan anggota tim yang ditugaskan untuk pelanggan ini.');
        }

        // Pelanggan sudah keluar dari cakupan antrean (mis. baru diaktifkan
        // atau ditolak) — kosong berarti "hapus baris ini", bukan error.
        $queueStatuses = [
            'waiting_acc', 'surveyed', 'waiting_installation', 'installation_in_progress',
            'revision_installation', 'installed', 'verification_admin',
        ];
        if (! in_array($customer->status, $queueStatuses, true)) {
            return response('', 204);
        }

        $customer->load([
            'latestInstallation',
            'latestSurvey',
            'internetPackage.slaSettings',
            'fopTasks' => fn ($q) => $q->where('category', TaskType::PEMASANGAN->value)
                ->whereNotIn('status', [TaskStatus::SELESAI->value, TaskStatus::DIBATALKAN->value])
                ->with('task:id,scheduled_at,sla_minutes'),
            'tasks' => function ($q) {
                $q->where('task_type', TaskType::SURVEY->value)
                    ->where('status', TaskStatus::SELESAI->value)
                    ->orderByDesc('completed_at')
                    ->limit(1);
            },
        ]);

        return view('verifications.partials.queue-status-cells', ['customer' => $customer]);
    }

    public function showAdmin(Customer $customer)
    {
        $user = auth()->user();
        $hasPermission = $user->hasPermission('customers.detail.installation.validate')
            || $user->hasPermission('customers.detail.installation.view')
            || $user->hasPermission('customers.detail.survey.view')
            || $user->hasPermission('customers.detail.survey.update')
            || $user->hasPermission('customers.view')
            || $user->hasPermission('*');
        abort_unless($hasPermission, 403);

        $this->authorizeCustomerPopScope($user, $customer);

        // Guard assignment — halaman ini diakses LANGSUNG lewat URL
        // /verifications/{customer}/admin, gak lewat query index() yang udah
        // di-scope (lihat SurveyInstallationQueueScopeTest). Tanpa guard di
        // sini, teknisi yang gak punya customers.view tetep bisa nebak/ketik
        // ID pelanggan siapa pun dan buka detail Verifikasi & Pemasangan-nya,
        // nembus batasan "cuma liat yang dijadwalkan buat dirinya" (keluhan
        // #1). Dicek ke task SURVEY *atau* PEMASANGAN karena halaman ini
        // dipakai buat pelanggan di berbagai tahap (waiting_acc s/d
        // verification_admin) — task yang relevan beda-beda tergantung tahap.
        if (! $user->hasFullAccess() && $user->isTechnician()) {
            $isAssigned = Task::where('customer_id', $customer->id)
                ->whereIn('task_type', [TaskType::SURVEY->value, TaskType::PEMASANGAN->value])
                ->whereHas('teamMembers', fn ($tm) => $tm->where('user_id', $user->id))
                ->exists();

            abort_unless($isAssigned, 403, 'Anda bukan anggota tim yang ditugaskan untuk pelanggan ini.');
        }

        // Eager-load + material/alat kerja per tahap — DIEKSTRAK ke
        // CustomerVerificationDetailService, dipakai bareng
        // BusinessDevelopmentVerificationController::show() (reuse view
        // yang sama, ADHOC-67 susulan). Otorisasi TETAP di sini, service-nya
        // gak tau apa-apa soal permission.
        $detail = app(CustomerVerificationDetailService::class)->load($customer);

        // Dipakai form edit cepat Data Diri + Paket (verifications.partials.
        // _registration-info, tab Data Registrasi) — cuma query ringan, aman
        // dimuat tiap buka halaman.
        $verifCities = City::orderBy('name')->get(['id', 'name']);
        $verifPackages = InternetPackage::orderBy('name')->get(['id', 'name', 'package_code', 'monthly_price', 'category', 'package_group', 'bandwidth_label', 'download_speed_mbps']);

        $requestDateHistory = app(ClientRequestDateService::class)->history(
            null,
            $customer->fopTasks()->where('category', TaskType::PEMASANGAN->value)->latest('id')->first(),
            $customer,
        );

        return view('verifications.admin', array_merge(['customer' => $customer, 'verifCities' => $verifCities, 'verifPackages' => $verifPackages, 'requestDateHistory' => $requestDateHistory], $detail));
    }

    public function processToTeam(Request $request, Customer $customer, CustomerWorkflowService $workflowService)
    {
        abort_unless(auth()->user()->hasPermission('customers.detail.installation.validate'), 403);

        // Validasi status customer: harus waiting_acc atau surveyed
        abort_unless(
            in_array($customer->status, ['waiting_acc', 'surveyed']),
            422,
            'Status customer tidak valid untuk diproses ke TIM.'
        );

        try {
            DB::beginTransaction();

            // A. Create/Update record di customer_installations
            $installation = $customer->installations()
                ->whereIn('installation_status', ['scheduled', 'in_progress'])
                ->latest()
                ->first();

            if (! $installation) {
                $customer->installations()->create([
                    'installation_status' => 'scheduled',
                    'fop_id' => auth()->id(),
                    'assigned_at' => now(),
                ]);
            }

            // B. Transition Customer status to waiting_installation
            // Ini secara otomatis membuat Task Pemasangan dengan status 'pending' di CustomerWorkflowService
            $workflowService->transition($customer, WorkflowTransition::WAITING_INSTALLATION, 'Survey disetujui. Diproses ke TIM Pemasangan');

            // Task Pemasangan yang baru (atau yang udah ada) dari transition di
            // atas — dipakai buat notif FOP di bawah, BUKAN dibuat di sini
            // (CustomerWorkflowService::transition() yang bikin, idempotent
            // kalau task PENDING/TERJADWAL/IN_PROGRESS udah ada).
            $installTaskForNotif = Task::where('customer_id', $customer->id)
                ->where('task_type', TaskType::PEMASANGAN->value)
                ->whereIn('status', [TaskStatus::PENDING->value, TaskStatus::TERJADWAL->value, TaskStatus::IN_PROGRESS->value, TaskStatus::LAPOR_NANTI->value])
                ->latest()
                ->first();

            // C. Otomatis setujui (approve) Task Survey yang terkait
            $surveyTask = Task::where('customer_id', $customer->id)
                ->where('task_type', TaskType::SURVEY->value)
                ->where('status', TaskStatus::SELESAI->value)
                ->where('fop_review_status', 'pending')
                ->latest()
                ->first();
            if ($surveyTask) {
                $surveyTask->update([
                    'fop_review_status' => 'approved',
                    'updated_by' => auth()->id(),
                ]);
            }

            // D. Simpan audit timestamp & PIC review admin pada customer_services
            if ($customer->customerService) {
                $customer->customerService->update([
                    'admin_filter_at' => now(),
                    'admin_filter_by_name' => auth()->user()->name,
                ]);
            }

            DB::commit();

            if ($surveyTask) {
                $this->notifyTaskTeam($surveyTask, 'Survey Disetujui: '.$surveyTask->task_number,
                    "Laporan survey Anda untuk {$customer->full_name} disetujui admin, diproses ke tim pemasangan.",
                    NotificationType::SUCCESS
                );
            }

            // FOP yang assign tim buat Task Pemasangan, BUKAN admin verifikasi
            // yang barusan aksi di sini — tanpa ini FOP cuma tau ada kerjaan
            // baru lewat cek dashboard manual (docs/plan/analisa-status-
            // implementasi-notifikasi.md §8.2 & §8.5, gap dilaporkan user
            // 2026-08-06). Cuma notif kalau task-nya BENERAN baru dibuat di
            // transition ini (belum pernah punya tim) — kalau udah ada tim
            // (mis. task lama dipakai ulang lewat jalur revisi), FOP udah
            // pernah kebagian notif assignment sebelumnya, jangan spam ulang.
            if ($installTaskForNotif && $customer->pop_id && ! $installTaskForNotif->teamMembers()->exists()) {
                $this->notifyRoleUsersInPop('fop', $customer->pop_id,
                    'Task Pemasangan Baru: '.$installTaskForNotif->task_number,
                    "Survey {$customer->full_name} disetujui, Task Pemasangan menunggu tim ditugaskan.",
                    route('tasks.show', $installTaskForNotif->id, false)
                );
            }

            return redirect()->back()->with('success', 'Survey berhasil disetujui. Pelanggan beralih ke status Menunggu Pemasangan.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Gagal memproses: '.$e->getMessage());
        }
    }

    public function finalVerify(Request $request, Customer $customer, CustomerWorkflowService $workflowService)
    {
        abort_unless(auth()->user()->hasPermission('customers.detail.installation.validate'), 403);

        // Hanya field yang benar-benar diinput admin yang divalidasi di sini.
        // subtotal/discount/ppn/total_amount memang dikirim form (input readonly
        // hasil hitungan JavaScript), tapi SENGAJA tidak dipakai — readonly cuma
        // penghalang UI, POST manual bisa mengirim nominal apa pun. Nominal
        // otoritatif dihitung ulang di InitialInvoiceService di bawah.
        //
        // `prorate_amount_override` PENGECUALIAN: admin boleh menimpa hasil
        // hitung prorata otomatis (nego harga / koreksi pembulatan). Server
        // tetap menjaga floor 0 lewat InitialInvoiceService::calculate() —
        // jangan biarkan negatif lolos ke invoice.
        //
        // `billing_period` dan `due_date` juga tidak lagi diterima dari klien:
        // keduanya turunan matematis dari tanggal aktivasi, bukan keputusan
        // admin. Waktu masih diinput terpisah, admin bisa mengirim periode Juni
        // untuk prorata Juli — invoice tercetak dengan periode yang berbeda dari
        // bulan yang sebenarnya ditagih, dan bulan yang dilewati
        // GenerateMonthlyInvoicesCommand (dari `activation_date` = `issue_date`)
        // bukan bulan yang tertulis di tagihan.
        // Biaya tambahan & override prorata diketik berformat ribuan. Salah
        // baca di sini langsung mengubah nominal tagihan PERTAMA pelanggan.
        $request->merge(RupiahInput::parseKeys(
            $request->only(['extra_installation_fee', 'extra_cable_fee', 'extra_pole_fee', 'other_fee', 'prorate_amount_override', 'modem_sale_amount']),
            'extra_installation_fee',
            'extra_cable_fee',
            'extra_pole_fee',
            'other_fee',
            'prorate_amount_override',
            'modem_sale_amount',
        ));

        $validated = $request->validate([
            'issue_date' => 'required|date',
            'extra_installation_fee' => 'nullable|numeric|min:0',
            'extra_cable_fee' => 'nullable|numeric|min:0',
            'extra_pole_fee' => 'nullable|numeric|min:0',
            'other_fee' => 'nullable|numeric|min:0',
            'prorate_amount_override' => 'nullable|numeric|min:0',
            // Harga modem "Beli dari Gudang" — boleh dikoreksi admin (permintaan
            // user 2026-11-14), default harga isian teknisi. Min 0.01: modem
            // yang tidak dijual = Sewa, bukan Beli dengan harga 0.
            'modem_sale_amount' => 'nullable|numeric|min:0.01',
        ], [
            'modem_sale_amount.min' => 'Harga modem minimal Rp 1 — kalau modem tidak dijual, pemilikannya bukan Beli dari Gudang.',
        ]);

        $service = $customer->customerService;
        if (! $service) {
            return redirect()->back()->with('error', 'Data layanan pelanggan tidak ditemukan.');
        }

        // Kategori Bisnis: biaya instalasi ditagih TERPISAH oleh BD
        // (`/business-development-verifications`, `InstallationFeeInvoiceService`)
        // — bukan di sini. Server MENIMPA ke 0 di sini juga (bukan cuma
        // disabled di form) — input disabled tidak submit sama sekali, tapi
        // POST manual/replay masih bisa mengirim nilai apa pun.
        $service->loadMissing('internetPackage');
        $needsBusinessDevelopmentVerification = $customer->needsBusdevInstallationFeeVerification();
        if ($needsBusinessDevelopmentVerification) {
            $validated['extra_installation_fee'] = 0;
        }

        // Harga "Jual Modem" (ownership modem sewa/beli, 2026-10-09, task 4)
        // — dibaca dari draft pointer `CustomerInstallation.modem_sale_price`
        // yang diisi teknisi di storePemasangan()/storeSpeedtest(), BUKAN
        // dari request ini: form finalVerify tidak pernah mengirim field ini,
        // CS cuma menyetujui nominal yang sudah ditentukan di lapangan. Cuma
        // dipakai kalau pilihannya beneran 'beli_gudang' — 'beli_sendiri'
        // modem gak dijual (harga NULL), dan pelanggan 'sewa' kolom ini
        // selamanya null.
        $latestInstallation = $customer->installations()->latest()->first();
        $isModemBeliGudang = $latestInstallation && $latestInstallation->modem_acquisition_choice === 'beli_gudang';
        $modemSaleAmount = $latestInstallation?->modemSaleAmountForInvoice() ?? 0.0;
        // Koreksi admin cuma berlaku untuk 'beli_gudang' — pelanggan sewa/beli
        // sendiri tidak punya penjualan modem, kiriman field ini diabaikan.
        $modemSaleAmountEdited = $isModemBeliGudang
            && isset($validated['modem_sale_amount'])
            && (float) $validated['modem_sale_amount'] !== $modemSaleAmount;
        if ($modemSaleAmountEdited) {
            $modemSaleAmount = (float) $validated['modem_sale_amount'];
        }
        // Keterangan + penaut sale (rancangan 2026-10-31 §3/§5) — dibangun
        // dari SN yang sama dipakai `installSerial()`/`recordSerialSale()`
        // di laporan teknisi. SN pointer draft (`selectedInventorySerial`)
        // masih ada di titik ini karena belum pernah dihapus dari
        // CustomerInstallation. Sale dicari lewat `inventory_serial_id` +
        // `customer_id` (bukan `fop_task_id`) — jalur Pemasangan tidak
        // selalu punya FopTask (survey/PSB).
        $modemSaleDescription = null;
        $modemSaleId = null;
        if ($isModemBeliGudang && $latestInstallation->selectedInventorySerial) {
            $modemSaleDescription = $latestInstallation->selectedInventorySerial->modemSaleDescription();
            $modemSaleId = InventorySerialSale::where('inventory_serial_id', $latestInstallation->selected_inventory_serial_id)
                ->where('customer_id', $customer->id)
                ->latest()
                ->value('id');
        }

        $billing = app(InitialInvoiceService::class)->calculate(
            $service,
            $validated['issue_date'],
            $validated,
            $modemSaleAmount,
            $modemSaleDescription,
            $modemSaleId
        );

        // Over kabel (ADHOC-334): nominal akhir = isian admin (`extra_cable_fee`,
        // boleh dinego), tapi DASAR hitungannya dihitung ulang di server dari
        // laporan pemasangan + pengaturan yang berlaku, bukan dipercaya dari
        // klien. Keduanya dititipkan di $billing: deskripsi baris tagihan
        // (tercetak di kwitansi) dan rincian meter untuk tab BD lewat
        // snapshot pending_initial_invoice.
        $cableOverageService = app(CableOverageService::class);
        $cableOverage = $cableOverageService->forInstallation($latestInstallation);
        $billing['cable_overage'] = $cableOverage;
        $billing['extra_cable_description'] = $billing['extra_cable_fee'] > 0
            ? $cableOverageService->description($cableOverage, (float) $billing['extra_cable_fee'])
            : null;

        $pop = $customer->pop;
        if (! $pop || ! $pop->cid_prefix) {
            return redirect()->back()->with('error', 'Konfigurasi Region pelanggan belum lengkap.');
        }

        try {
            DB::beginTransaction();

            // 1. Generate Invoice — TAPI kategori Bisnis TIDAK di sini.
            // Ditandai sebagai bug oleh user (2026-09-14): sebelumnya Invoice
            // AWAL ikut terbit persis di titik ini walau status pelanggan
            // masih menunggu BD, padahal dari sisi bisnis tagihan pertama
            // baru sah terbit setelah BD JUGA menyetujui (ada Biaya Instalasi
            // yang keputusannya harus disatukan). Snapshot `$billing` +
            // `issue_date` dititipkan ke `customers.pending_initial_invoice`,
            // invoice-nya baru diterbitkan
            // `BusinessDevelopmentVerificationController::verify()` dengan
            // angka PERSIS yang sama (lihat `InitialInvoiceService::issue()`).
            // Paket non-Bisnis TIDAK BERUBAH — invoice tetap terbit langsung.
            $targetStatus = $needsBusinessDevelopmentVerification
                ? WorkflowTransition::WAITING_BUSINESS_DEVELOPMENT_VERIFICATION->value
                : WorkflowTransition::ACTIVE->value;

            // Harga modem dikoreksi admin ⇒ ledger penjualan SN
            // (inventory_serial_sales, dipakai laporan gudang & rekonsiliasi
            // "SN terjual belum ditagih") dan draft pointer instalasi ikut
            // disamakan. Tanpa ini invoice bilang X tapi laporan penjualan
            // bilang harga teknisi — dua angka untuk satu modem.
            if ($modemSaleAmountEdited) {
                $latestInstallation->update(['modem_sale_price' => $modemSaleAmount]);
                if ($modemSaleId) {
                    InventorySerialSale::whereKey($modemSaleId)->update(['price' => $modemSaleAmount]);
                }
            }

            $pendingInitialInvoice = null;
            // Paket Bisnis custom bulanan Rp 0 (ditagih di luar sistem, 2026-12-04)
            // bisa bikin seluruh komponen tagihan AWAL (prorata + biaya
            // instalasi/kabel/tiang/lain + jual modem) jatuh ke 0 sekaligus.
            // Invoice AWAL TIDAK diterbitkan kalau totalnya 0 — beda dari
            // tagihan BULANAN yang sudah lama punya guard ini
            // (GenerateMonthlyInvoicesCommand), AWAL belum pernah dijaga.
            // Tanpa guard ini, invoice Rp 0 tetap terbit status
            // `belum_dibayar` dan nyangkut SELAMANYA — tidak ada mekanisme
            // auto-lunas buat nominal 0, dan PaymentObserver menolak
            // pembayaran <=0, jadi tidak akan pernah ada yang menutupnya.
            $initialInvoiceIssued = false;
            if ($needsBusinessDevelopmentVerification) {
                $pendingInitialInvoice = [
                    'billing' => $billing,
                    'issue_date' => $validated['issue_date'],
                ];
            } elseif ((float) $billing['total_amount'] > 0) {
                app(InitialInvoiceService::class)->issue($customer, $service, $billing, $validated['issue_date'], auth()->id(), $modemSaleAmount);
                $initialInvoiceIssued = true;
            }

            // 2. Activate Customer
            // Rumus CID satu pintu (CustomerCidService, ADHOC-107 R3).
            // cid_prefix sudah dipastikan terisi di atas, jadi tidak null.
            $cid = CustomerCidService::resolve($customer) ?? $customer->cid;

            $oldValues = [
                'cid' => $customer->cid,
                'status' => $customer->status,
                'data_completeness_status' => $customer->data_completeness_status,
                'service_status' => $service->service_status,
                'billing_status' => $service->billing_status,
                'activation_date' => $service->activation_date?->format('Y-m-d'),
            ];

            $customer->update([
                'cid' => $cid,
                'status' => $targetStatus,
                'data_completeness_status' => 'siap_billing',
                'pending_initial_invoice' => $pendingInitialInvoice,
            ]);

            // `activation_date` WAJIB ditimpa di sini, tidak boleh dipertahankan.
            // Saat pendaftaran nilainya diisi `registration_date` (lihat
            // CustomerController::store) — itu tanggal DAFTAR, bukan tanggal
            // layanan menyala. Kalau dibiarkan, pelanggan yang daftar Juni lalu
            // aktif 21 Juli punya activation_date Juni, sementara invoice AWAL
            // berperiode Juli. GenerateMonthlyInvoicesCommand melewati bulan
            // aktivasi berdasarkan kolom ini, jadi bulan Juli tidak dilewati dan
            // pelanggan menerima invoice BULANAN Juli DI ATAS invoice AWAL Juli.
            // Dua lapis penjaga sisanya tidak menangkap ini: keduanya (query
            // `alreadyExists` di command dan InvoiceObserver::creating) di-scope
            // per `invoice_type`, sedangkan AWAL vs BULANAN jenisnya beda. Tabel
            // `invoices` juga tidak punya unique index (migration duplicate_guard
            // hanya memasangnya di `payments`).
            //
            // Sumbernya `issue_date`, bukan `now()`: itu tanggal yang dipakai
            // InitialInvoiceService menghitung prorata. Basis prorata dan penanda
            // bulan aktivasi harus tanggal yang sama, kalau tidak celah dobel
            // tagih tadi terbuka lagi lewat pintu lain (verifikasi mundur/maju).
            $service->update([
                'service_status' => 'aktif',
                'billing_status' => 'active',
                'activation_date' => $validated['issue_date'],
                'activated_by_name' => auth()->user()->name,
                'activated_by_user_id' => auth()->id(),
                'activation_time' => $service->activation_time ?? now()->format('H:i:s'),
            ]);

            $newValues = [
                'cid' => $cid,
                'status' => $targetStatus,
                'data_completeness_status' => 'siap_billing',
                'service_status' => 'aktif',
                'billing_status' => 'active',
                'activation_date' => $validated['issue_date'],
            ];

            AuditLog::create([
                'user_id' => auth()->id(),
                'module' => 'Data Pelanggan',
                'action' => $needsBusinessDevelopmentVerification ? 'waiting_business_development_verification_from_verification' : 'activate_from_verification',
                'auditable_type' => get_class($customer),
                'auditable_id' => $customer->id,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);

            // Optionally notify telegram
            try {
                $telegram = app(TelegramBotService::class);
                $message = $needsBusinessDevelopmentVerification
                    ? "⏳ <b>Menunggu Verifikasi Busdev</b>\n"
                    : "🎉 <b>Pelanggan Aktif (Dari Verifikasi)</b>\n";
                $message .= "Pelanggan: {$customer->full_name}\n";
                $message .= "CID: {$cid}\n";
                $message .= $needsBusinessDevelopmentVerification
                    ? 'Estimasi Tagihan Awal: Rp '.number_format($billing['total_amount'], 0, ',', '.')." (belum terbit)\n"
                    : ($initialInvoiceIssued
                        ? 'Tagihan Awal: Rp '.number_format($billing['total_amount'], 0, ',', '.')."\n"
                        : "Tagihan Awal: Rp 0 — tidak diterbitkan (ditagih di luar sistem)\n");
                $message .= $needsBusinessDevelopmentVerification
                    ? 'Menunggu Busdev isi Biaya Instalasi & verifikasi — diverifikasi CS oleh: '.auth()->user()->name
                    : 'Diaktifkan oleh: '.auth()->user()->name;
                $telegram->sendMessage($message);
            } catch (\Exception $e) {
                // Ignore telegram errors
            }

            // Otomatis setujui (approve) Task Pemasangan yang terkait
            $installTask = Task::where('customer_id', $customer->id)
                ->where('task_type', TaskType::PEMASANGAN->value)
                ->where('status', TaskStatus::SELESAI->value)
                ->where('fop_review_status', 'pending')
                ->latest()
                ->first();
            if ($installTask) {
                $installTask->update([
                    'fop_review_status' => 'approved',
                    'updated_by' => auth()->id(),
                ]);
            }

            DB::commit();

            if ($installTask) {
                $this->notifyTaskTeam($installTask, 'Pelanggan Diaktifkan: '.$installTask->task_number,
                    $needsBusinessDevelopmentVerification
                        ? "Pemasangan {$customer->full_name} disetujui admin, menunggu verifikasi Busdev sebelum resmi aktif (CID {$cid})."
                        : "Pemasangan {$customer->full_name} disetujui admin, pelanggan resmi aktif (CID {$cid}).",
                    NotificationType::SUCCESS
                );
            }

            // Customer Lifecycle: pendaftar asli (Sales/CS yang mendaftarkan,
            // `customers.created_by`) dikasih tau pelanggannya resmi aktif —
            // sebelumnya nol notif buat transisi besar status pelanggan
            // (docs/plan/analisa-status-implementasi-notifikasi.md §5).
            // Kategori Bisnis belum "resmi aktif" di titik ini — notif menyusul
            // dari BusinessDevelopmentVerificationController::verify() begitu BD kelar.
            if (! $needsBusinessDevelopmentVerification) {
                $this->notifyCustomerCreatorIfDifferentActor($customer, 'Pelanggan Aktif: '.$customer->full_name,
                    $initialInvoiceIssued
                        ? "Pelanggan {$customer->full_name} (CID {$cid}) resmi aktif, tagihan awal sudah terbit."
                        : "Pelanggan {$customer->full_name} (CID {$cid}) resmi aktif. Tagihan awal Rp 0, tidak diterbitkan (ditagih di luar sistem).",
                    NotificationType::SUCCESS
                );
            }

            return redirect()->route('verifications.queue')->with('success', match (true) {
                $needsBusinessDevelopmentVerification => 'Verifikasi CS tersimpan. Pelanggan ini kategori Bisnis — tagihan pertama BELUM terbit, menunggu Busdev isi Biaya Instalasi & verifikasi di menu Verifikasi BD.',
                $initialInvoiceIssued => 'Pelanggan berhasil diaktifkan dan tagihan pertama dibuat.',
                default => 'Pelanggan berhasil diaktifkan. Tagihan pertama Rp 0, tidak diterbitkan (ditagih di luar sistem).',
            });
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Terjadi kesalahan: '.$e->getMessage());
        }
    }

    public function reject(Request $request, Customer $customer, CustomerWorkflowService $workflowService)
    {
        abort_unless(auth()->user()->hasPermission('customers.detail.installation.validate'), 403);

        $cancelCategory = RegistrationCancelCategory::rejectValidation();
        $request->validate([
            'reason' => 'required|string|max:255',
            ...$cancelCategory['rules'],
        ], $cancelCategory['messages']);

        // Tahap ditentukan dari status SEBELUM transition (transition di bawah
        // mengubah customer->status jadi 'rejected', jadi harus direkam duluan).
        $isInstallStage = in_array($customer->status, [
            'installation_in_progress', 'revision_installation', 'installed', 'verification_admin',
        ], true);

        try {
            DB::beginTransaction();

            // Ikut tersimpan di save() milik transition() — satu tulis, satu transaksi.
            $customer->cancel_category_id = (int) $request->input('cancel_category_id');
            $workflowService->transition($customer, WorkflowTransition::REJECTED, 'Ditolak: '.$request->reason);

            // Otomatis tolak (reject) Task Survey atau Pemasangan yang terkait,
            // tergantung tahap penolakan. Reject di tahap survey TIDAK boleh
            // menyentuh Task Pemasangan (belum tentu ada), begitu juga sebaliknya.
            $rejectedTaskType = $isInstallStage
                ? TaskType::PEMASANGAN
                : TaskType::SURVEY;

            $rejectedTask = Task::where('customer_id', $customer->id)
                ->where('task_type', $rejectedTaskType->value)
                ->where('status', TaskStatus::SELESAI->value)
                ->where('fop_review_status', 'pending')
                ->latest()
                ->first();
            if ($rejectedTask) {
                $rejectedTask->update([
                    'fop_review_status' => 'rejected',
                    'reject_reason' => $request->reason,
                    'updated_by' => auth()->id(),
                ]);
            }

            DB::commit();

            if ($rejectedTask) {
                $this->notifyTaskTeam($rejectedTask, 'Laporan Ditolak: '.$rejectedTask->task_number,
                    "Laporan {$rejectedTaskType->label()} Anda untuk {$customer->full_name} ditolak admin. Alasan: {$request->reason}",
                    NotificationType::ERROR
                );
            }

            return redirect()->back()->with('success', 'Pelanggan berhasil ditolak.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Terjadi kesalahan: '.$e->getMessage());
        }
    }

    public function revisi(Request $request, Customer $customer, CustomerWorkflowService $workflowService)
    {
        abort_unless(auth()->user()->hasPermission('customers.detail.installation.validate'), 403);

        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        try {
            DB::beginTransaction();

            // Mark the latest installation as failed or needing revision
            $latestInstallation = $customer->latestInstallation;
            if ($latestInstallation) {
                $latestInstallation->update([
                    'installation_status' => 'in_progress', // Maintain in_progress so technician can update it
                    'installation_note' => 'REVISI ADMIN: '.$request->reason."\n\n".($latestInstallation->installation_note ?? ''),
                ]);
            }

            $workflowService->transition($customer, WorkflowTransition::REVISION_INSTALLATION, 'Revisi Pemasangan: '.$request->reason);

            // Otomatis kembalikan (revert) Task Pemasangan yang terkait ke status In Progress
            $installTask = Task::where('customer_id', $customer->id)
                ->where('task_type', TaskType::PEMASANGAN->value)
                ->where('status', TaskStatus::SELESAI->value)
                ->where('fop_review_status', 'pending')
                ->latest()
                ->first();
            if ($installTask) {
                $installTask->update([
                    'status' => TaskStatus::IN_PROGRESS->value,
                    'fop_review_status' => 'rejected',
                    'reject_reason' => $request->reason,
                    'updated_by' => auth()->id(),
                ]);
            }

            DB::commit();

            if ($installTask) {
                $this->notifyTaskTeam($installTask, 'Pemasangan Perlu Revisi: '.$installTask->task_number,
                    "Pemasangan {$customer->full_name} diminta admin buat direvisi. Alasan: {$request->reason}",
                    NotificationType::WARNING
                );
            }

            return redirect()->route('verifications.queue')->with('success', 'Pelanggan dikembalikan ke antrean pemasangan untuk revisi.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Terjadi kesalahan: '.$e->getMessage());
        }
    }

    /**
     * Status yang boleh dikoreksi lewat aksi edit di bawah — tab Registrasi
     * (Data Diri + Paket) & tab Survey (Data Survey) di `verifications/admin`
     * tampil sejak `waiting_acc` sampai pelanggan aktif (lihat $isVerifAdminStage
     * di admin.blade.php). Sebelum itu (waiting_survey/survey_in_progress) FopTask
     * Survey belum tentu ada teknisinya, dan `showAdmin()` bukan halaman utama
     * di tahap itu (surveys.report yang dipakai) — edit cuma dibuka begitu
     * pelanggan sudah masuk antrean ini.
     */
    private const EDITABLE_STAGES = [
        'waiting_acc', 'surveyed',
        'waiting_installation', 'installation_in_progress', 'revision_installation',
        'installed', 'verification_admin', 'active',
        'waiting_business_development_verification',
    ];

    /**
     * Data Pemasangan (Data Perangkat + ODP/OLT) & Data Pengujian (speedtest) —
     * cuma dibuka di tahap Validasi Admin (bug 2026-09-30 lanjutan, permintaan
     * eksplisit user), BUKAN sepanjang EDITABLE_STAGES. Alasan: selama
     * `waiting_installation`/`installation_in_progress`/`revision_installation`
     * tim masih di lapangan dan datanya masih bisa berubah lewat laporan
     * mereka sendiri (`CustomerInstallationController`) — membuka edit CS di
     * saat yang sama membuka jalan dua penulis berebut baris yang sama tanpa
     * saling tahu. Sama persis dengan `$isVerifAdminStage` di
     * verifications/admin.blade.php.
     */
    private const DEVICE_EDIT_STAGES = [
        'installed', 'verification_admin', 'active',
        'waiting_business_development_verification',
    ];

    /**
     * Data Diri + Paket Internet — sama seperti Verifikasi Registrasi, dibuka
     * kembali di sini karena CS masih sering perlu koreksi di tahap
     * Survey/Pemasangan/Validasi Admin (bug 2026-09-30). Permission
     * `customers.detail.installation.validate` DISENGAJA (bukan `.view`) —
     * cuma actor yang boleh memutuskan hasil verifikasi (approve/reject/final)
     * yang boleh mengubah datanya, konsisten dengan aksi tulis lain di
     * controller ini.
     */
    public function updateIdentity(Request $request, Customer $customer): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('customers.detail.installation.validate'), 403);
        $this->authorizeCustomerPopScope($user, $customer);
        abort_unless(in_array($customer->status, self::EDITABLE_STAGES, true), 422, 'Data pelanggan ini tidak bisa diedit dari tahap saat ini.');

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

        app(CustomerVerificationEditService::class)->updateIdentity($customer, $validated, $user);

        return redirect()->route('customers.verification.admin', $customer)->with('success', 'Data diri pelanggan diperbarui.');
    }

    public function updatePackage(Request $request, Customer $customer): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('customers.detail.installation.validate'), 403);
        $this->authorizeCustomerPopScope($user, $customer);
        abort_unless(in_array($customer->status, self::EDITABLE_STAGES, true), 422, 'Data pelanggan ini tidak bisa diedit dari tahap saat ini.');

        $validated = $request->validate([
            'internet_package_id' => 'required|exists:internet_packages,id',
            'jenis_kontrak' => 'nullable|string|in:sewa,beli',
        ]);

        try {
            app(CustomerVerificationEditService::class)->updatePackage($customer, (int) $validated['internet_package_id'], $user, $validated['jenis_kontrak'] ?? null);
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('customers.verification.admin', $customer)->with('success', 'Paket internet pelanggan diperbarui.');
    }

    /**
     * Data Survey — koreksi hasil laporan teknisi (ODP terdekat, estimasi
     * kabel, tanggal request pemasangan, catatan surveyor). Cuma masuk akal
     * kalau laporan survey memang sudah ada.
     */
    public function updateSurveyData(Request $request, Customer $customer): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('customers.detail.installation.validate'), 403);
        $this->authorizeCustomerPopScope($user, $customer);
        abort_unless(in_array($customer->status, self::EDITABLE_STAGES, true), 422, 'Data pelanggan ini tidak bisa diedit dari tahap saat ini.');

        $survey = $customer->latestSurvey()->first();
        abort_unless($survey !== null, 422, 'Pelanggan ini belum punya data survey untuk dikoreksi.');

        $validated = $request->validate([
            'nearest_odp' => 'nullable|string|max:255',
            'cable_estimation_meter' => 'nullable|integer|min:0',
            'requested_installation_date' => 'nullable|date',
            'requested_installation_date_reason' => 'nullable|string|max:500',
            'survey_note' => 'nullable|string',
        ]);

        app(CustomerVerificationEditService::class)->updateSurveyData($survey, $validated, $user);

        return redirect()->route('customers.verification.admin', $customer)->with('success', 'Data survey pelanggan diperbarui.');
    }

    /**
     * Data Pemasangan — Data Perangkat + Distribusi Jaringan (ODP/OLT) +
     * catatan pemasangan. Cuma tahap Validasi Admin (self::DEVICE_EDIT_STAGES),
     * BUKAN sepanjang tahap Pemasangan masih berjalan — lihat docblock konstanta.
     * Rules SAMA PERSIS dengan `CustomerController::update()` supaya tidak ada
     * aturan kedua yang menyimpang untuk field yang sama.
     */
    public function updateInstallationData(Request $request, Customer $customer): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('customers.detail.installation.validate'), 403);
        $this->authorizeCustomerPopScope($user, $customer);
        abort_unless(in_array($customer->status, self::DEVICE_EDIT_STAGES, true), 422, 'Data Pemasangan pelanggan ini cuma bisa diedit dari sini saat status Validasi Admin.');

        // Redaman diketik `-19,5` (koma Indonesia) — lihat RedamanInput.
        $request->merge(RedamanInput::fromRequest($request, 'initial_attenuation'));

        $validated = $request->validate([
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
            'installation_note' => 'nullable|string',
        ]);

        app(CustomerVerificationEditService::class)->updateInstallationData($customer, $validated, $user);

        return redirect()->route('customers.verification.admin', $customer)->with('success', 'Data pemasangan pelanggan diperbarui.');
    }

    /**
     * Data Pengujian — hasil speedtest & kualitas sinyal. Cuma tahap Validasi
     * Admin, sama seperti Data Pemasangan.
     */
    public function updateTestReport(Request $request, Customer $customer): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('customers.detail.installation.validate'), 403);
        $this->authorizeCustomerPopScope($user, $customer);
        abort_unless(in_array($customer->status, self::DEVICE_EDIT_STAGES, true), 422, 'Data Pengujian pelanggan ini cuma bisa diedit dari sini saat status Validasi Admin.');

        // Redaman diketik `-19,5` (koma Indonesia) — lihat RedamanInput.
        $request->merge(RedamanInput::fromRequest($request, 'actual_attenuation'));

        $validated = $request->validate([
            'test_download' => 'nullable|numeric|min:0',
            'test_upload' => 'nullable|numeric|min:0',
            'latency_ms' => 'nullable|numeric|min:0',
            'jitter_ms' => 'nullable|numeric|min:0',
            'packet_loss_percent' => 'nullable|numeric|min:0|max:100',
            'actual_attenuation' => RedamanInput::RULE,
        ]);

        app(CustomerVerificationEditService::class)->updateTestReport($customer, $validated, $user);

        return redirect()->route('customers.verification.admin', $customer)->with('success', 'Data pengujian pelanggan diperbarui.');
    }

    /**
     * Guard per-record — index() sudah di-scope applyUserScope(), tapi row()/
     * showAdmin() diakses LANGSUNG lewat ID (bukan lewat query index()), jadi
     * scope-nya wajib dicek ulang di sini. Tanpa ini, user ber-scope
     * selected_pop/pop_tree tinggal tebak/iterasi ID pelanggan buat baca
     * antrean verifikasi Region lain (IDOR, lihat docs/plan/analisa-celah-scope-pop.md).
     */
    private function authorizeCustomerPopScope(User $user, Customer $customer): void
    {
        $access = app(EffectiveAccessService::class);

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
     * Notif hasil verifikasi ke teknisi yang laporannya diperiksa — sebelumnya
     * approve/reject/revisi di sini gak ngasih tau siapa pun sama sekali
     * (docs/plan/analisa-status-implementasi-notifikasi.md §5). Pola sama
     * dengan TaskController::notifyTeamMembers().
     */
    private function notifyTaskTeam(Task $task, string $title, string $message, NotificationType $type): void
    {
        $task->loadMissing('teamMembers.user');
        $url = route('tasks.show', $task->id, false);

        foreach ($task->teamMembers as $member) {
            if ($member->user) {
                /** @var User $user */
                $user = $member->user;
                $user->notify(new AppNotification(
                    title: $title,
                    message: $message,
                    actionUrl: $url,
                    type: $type
                ));
            }
        }
    }

    /**
     * Semua user berrole $roleCode yang punya akses ke Region $popId (lewat
     * EffectiveAccessService scope: all_pop, atau selected_pop/pop_tree yang
     * nyakup Region ini) — pola sama persis `TicketService::usersWithRoleInPop()`
     * / query "notify FOP users" di `TaskService::complete()`, disalin bukan
     * diekstrak jadi shared service karena cuma dipakai 1 titik di kelas ini
     * (lihat CLAUDE.md: hindari abstraksi sebelum dibutuhkan).
     *
     * @return Collection<int, User>
     */
    private function usersWithRoleInPop(string $roleCode, int $popId): Collection
    {
        return User::whereHas('role', fn ($q) => $q->where('code', $roleCode))
            ->where(function ($query) use ($popId) {
                $query->whereHas('roleScopes', fn ($q) => $q->where('scope_type', ScopeType::ALL_POP->value))
                    ->orWhereHas('roleScopes', fn ($q) => $q->whereIn('scope_type', [ScopeType::SELECTED_POP->value, ScopeType::POP_TREE->value])
                        ->whereHas('targets', fn ($t) => $t->where('pop_id', $popId))
                    );
            })
            ->get();
    }

    private function notifyRoleUsersInPop(string $roleCode, int $popId, string $title, string $message, string $actionUrl): void
    {
        foreach ($this->usersWithRoleInPop($roleCode, $popId) as $user) {
            $user->notify(new AppNotification(
                title: $title,
                message: $message,
                actionUrl: $actionUrl,
                type: NotificationType::INFO
            ));
        }
    }

    /**
     * Notif ke pendaftar asli pelanggan (`customers.created_by`), skip kalau
     * yang aksi sekarang orangnya sendiri — pola sama
     * `TicketService::notifyCreatorIfDifferentActor()`.
     */
    private function notifyCustomerCreatorIfDifferentActor(Customer $customer, string $title, string $message, NotificationType $type): void
    {
        $creator = $customer->creator ?? ($customer->created_by ? User::find($customer->created_by) : null);

        if (! $creator || $creator->id === auth()->id()) {
            return;
        }

        $creator->notify(new AppNotification(
            title: $title,
            message: $message,
            actionUrl: route('customers.show', $customer->id, false),
            type: $type
        ));
    }
}
