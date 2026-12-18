<?php

use App\Http\Controllers\AgentWorksheetController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BroadcastAuthBatchController;
use App\Http\Controllers\BusinessDevelopment\AgentController;
use App\Http\Controllers\BusinessDevelopment\BusinessCustomerController;
use App\Http\Controllers\BusinessDevelopment\PackageRestrictionController;
use App\Http\Controllers\BusinessDevelopmentVerificationController;
use App\Http\Controllers\CashDepositController;
use App\Http\Controllers\CollectorDepositController;
use App\Http\Controllers\CollectorMonthlyReportController;
use App\Http\Controllers\CollectorPaymentController;
use App\Http\Controllers\CollectorPaymentReportController;
use App\Http\Controllers\CollectorVisitController;
use App\Http\Controllers\CollectorWorklistController;
use App\Http\Controllers\CollectorWorksheetController;
use App\Http\Controllers\CsReportController;
use App\Http\Controllers\CustomerAcquisitionController;
use App\Http\Controllers\CustomerAdditionalDeviceController;
use App\Http\Controllers\CustomerBillingWaiverController;
use App\Http\Controllers\CustomerBypassController;
use App\Http\Controllers\CustomerCableCrossingController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerDeviceController;
use App\Http\Controllers\CustomerDocumentController;
use App\Http\Controllers\CustomerFailedController;
use App\Http\Controllers\CustomerFieldDetailController;
use App\Http\Controllers\CustomerFieldworkController;
use App\Http\Controllers\CustomerInstallationAdditionalDeviceController;
use App\Http\Controllers\CustomerInstallationController;
use App\Http\Controllers\CustomerIsolirQueueController;
use App\Http\Controllers\CustomerListColumnController;
use App\Http\Controllers\CustomerNetworkAssignmentController;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\CustomerQrController;
use App\Http\Controllers\CustomerRegistrationVerificationController;
use App\Http\Controllers\CustomerReportController;
use App\Http\Controllers\CustomerSurveyController;
use App\Http\Controllers\CustomerTerminatedController;
use App\Http\Controllers\CustomerTerminationController;
use App\Http\Controllers\CustomerTestReportController;
use App\Http\Controllers\CustomerTimelineDateController;
use App\Http\Controllers\CustomerVerificationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceRetrievalPhotoController;
use App\Http\Controllers\DeviceRetrievalReviewController;
use App\Http\Controllers\FopAnalyticsController;
use App\Http\Controllers\FopDashboardController;
use App\Http\Controllers\FopTaskController;
use App\Http\Controllers\FopTaskRecommendationController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\ImportReportController;
use App\Http\Controllers\InfrastructureLocationOptionsController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceReportController;
use App\Http\Controllers\IsolationPaymentClaimController;
use App\Http\Controllers\ManualBookController;
use App\Http\Controllers\Master\BankAccountController;
use App\Http\Controllers\Master\CableOverageSettingController;
use App\Http\Controllers\Master\CsCategoryController;
use App\Http\Controllers\Master\CustomerTerminationReasonController;
use App\Http\Controllers\Master\DistributionController;
use App\Http\Controllers\Master\InternetPackageController;
use App\Http\Controllers\Master\ItemCategoryController;
use App\Http\Controllers\Master\ItemController;
use App\Http\Controllers\Master\NetworkNodeTypeController;
use App\Http\Controllers\Master\PackageCategoryController;
use App\Http\Controllers\Master\PackageGroupController;
use App\Http\Controllers\Master\PopController;
use App\Http\Controllers\Master\ReceiptSettingController;
use App\Http\Controllers\Master\RegionController;
use App\Http\Controllers\Master\RegionMasterController;
use App\Http\Controllers\Master\SlaTimelineController;
use App\Http\Controllers\Master\SubscriptionStatusController;
use App\Http\Controllers\Master\TicketIssueCategoryController;
use App\Http\Controllers\Master\WorkToolController;
use App\Http\Controllers\ModemSaleReconciliationController;
use App\Http\Controllers\Network\GenerateInfrastructureStructureController;
use App\Http\Controllers\Network\InfraAssetRegistrationController;
use App\Http\Controllers\Network\InfrastructureCableController;
use App\Http\Controllers\Network\InfrastructureMapController;
use App\Http\Controllers\Network\InfrastructurePortController;
use App\Http\Controllers\Network\InfrastructurePositionController;
use App\Http\Controllers\Network\NetworkNodeController;
use App\Http\Controllers\NocDashboardController;
use App\Http\Controllers\NocWorksheetController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PackageChangeRequestController;
use App\Http\Controllers\PaymentBatchController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentReceiptController;
use App\Http\Controllers\PaymentReportController;
use App\Http\Controllers\PhraseSuggestionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushDeliveryAckController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\QrAttendanceController;
use App\Http\Controllers\QrInAppScanController;
use App\Http\Controllers\QrScanController;
use App\Http\Controllers\QrTicketController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\SalesOmsetDashboardController;
use App\Http\Controllers\StagedUploadController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaskCreqBillingController;
use App\Http\Controllers\TaskDeviceRetrievalController;
use App\Http\Controllers\TaskMaintenanceController;
use App\Http\Controllers\TaskStatusController;
use App\Http\Controllers\TaskTeamController;
use App\Http\Controllers\TechnicianPaymentController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketDibatalkanController;
use App\Http\Controllers\TicketHistoryController;
use App\Http\Controllers\TicketSelesaiController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\Warehouse\BranchInventorySaleController;
use App\Http\Controllers\Warehouse\InfrastructureRecoveryController;
use App\Http\Controllers\Warehouse\MarketingMerchandiseController;
use App\Http\Controllers\Warehouse\WarehouseAdjustmentController;
use App\Http\Controllers\Warehouse\WarehouseAdjustmentResolveController;
use App\Http\Controllers\Warehouse\WarehouseController;
use App\Http\Controllers\Warehouse\WarehouseCustodyController;
use App\Http\Controllers\Warehouse\WarehouseCustomerReturnController;
use App\Http\Controllers\Warehouse\WarehouseDamagedStockController;
use App\Http\Controllers\Warehouse\WarehouseHistoryController;
use App\Http\Controllers\Warehouse\WarehouseInfraStockController;
use App\Http\Controllers\Warehouse\WarehouseIssueController;
use App\Http\Controllers\Warehouse\WarehousePengajuanBarangController;
use App\Http\Controllers\Warehouse\WarehousePicGudangController;
use App\Http\Controllers\Warehouse\WarehouseReassignController;
use App\Http\Controllers\Warehouse\WarehouseReceiveController;
use App\Http\Controllers\Warehouse\WarehouseReportController;
use App\Http\Controllers\Warehouse\WarehouseRetrievalHistoryController;
use App\Http\Controllers\Warehouse\WarehouseReturnDispatchController;
use App\Http\Controllers\Warehouse\WarehouseReturnPusatController;
use App\Http\Controllers\Warehouse\WarehouseReturnReceiveController;
use App\Http\Controllers\Warehouse\WarehouseRollController;
use App\Http\Controllers\Warehouse\WarehouseScanController;
use App\Http\Controllers\Warehouse\WarehouseSearchController;
use App\Http\Controllers\Warehouse\WarehouseSerialController;
use App\Http\Controllers\Warehouse\WarehouseStockController;
use App\Http\Controllers\Warehouse\WarehouseStockRequestController;
use App\Http\Controllers\Warehouse\WarehouseSwitchPopController;
use App\Http\Controllers\Warehouse\WarehouseTraceabilityController;
use App\Http\Controllers\Warehouse\WarehouseTransferController;
use App\Http\Controllers\Warehouse\WarehouseUsageController;
use App\Http\Middleware\ResolveStagedUploads;
use App\Models\City;
use App\Models\District;
use App\Models\Pop;
use App\Models\Village;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Guest Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    // Dua lapis limiter (AppServiceProvider): per email+IP dan per IP — dulu
    // tanpa batas, padahal tiap percobaan memakan ±250 ms CPU bcrypt.
    Route::post('/login', [LoginController::class, 'login'])
        ->middleware(['throttle:staff-login', 'throttle:staff-login-ip']);
});

// QR Pelanggan — dispatcher publik (docs/plan/qr-code/rancangan-qr-
// pelanggan-final.md §5, Fase 1). SENGAJA di luar middleware `guest`
// MAUPUN `auth` — satu URL melayani tamu (belum login) dan staf (login)
// sekaligus, dibedakan lewat auth()->check() di dalam QrScanController.
// Regex format base32 penuh (BUKAN charset ULID) menyaring sampah SEBELUM
// satu query DB pun jalan.
//
// Region tamu (Fungsi A lama, gerbang tagihan internal QrBillingController)
// DICABUT 2026-08-27 — sekarang redirect ke Portal (app terpisah), lihat
// QrScanController::dispatch(). Rute /q1/{code}/tagihan* dkk ikut hilang
// bareng controller-nya, jangan dihidupkan sebagian.
Route::middleware('throttle:qr-public')->group(function () {
    Route::get('/q1/{code}', [QrScanController::class, 'dispatch'])
        ->where('code', '[A-Z2-7]{26}\.[A-Z2-7]{10}')
        ->name('qr.dispatch');
});

// Hop KEDUA Fungsi B — di belakang middleware `auth` ASLI (bukan cuma
// pengecekan di controller), defense-in-depth kalau cabang pertama di
// QrScanController somehow ke-bypass (§6.2).
Route::middleware('auth')->group(function () {
    Route::get('/q1/{code}/tiket', [QrTicketController::class, 'create'])
        ->where('code', '[A-Z2-7]{26}\.[A-Z2-7]{10}')
        ->name('qr.ticket.create');

    // Chooser (2026-08-29, docs/plan/qr-code/analisa-unifikasi-qr-staff-portal.md
    // §"Ambiguitas dua permission sekaligus") — cuma kejalan kalau staf punya
    // DUA-DUANYA tickets.qr.create & kolektor.qr.pay eligible buat pelanggan
    // yang sama. `QrScanController::dispatch()` redirect ke sini, BUKAN
    // Portal — halaman internal, satu klik, baru diteruskan ke Portal sesuai
    // pilihan.
    Route::get('/scan-qr/choose/{code}', [QrScanController::class, 'choose'])
        ->where('code', '[A-Z2-7]{26}\.[A-Z2-7]{10}')
        ->name('qr.scan.choose');

    Route::post('/scan-qr/choose/{code}', [QrScanController::class, 'chooseConfirm'])
        ->where('code', '[A-Z2-7]{26}\.[A-Z2-7]{10}')
        ->name('qr.scan.choose.confirm');

    // Absen teknisi via QR (Fase 3, rancangan §6.3). Permission dicek di
    // route DAN di controller/policy — dua lapis, bukan satu.
    Route::middleware('permission:tasks.qr_attendance.create')->group(function () {
        Route::get('/q1/{code}/absen', [QrAttendanceController::class, 'show'])
            ->where('code', '[A-Z2-7]{26}\.[A-Z2-7]{10}')
            ->name('qr.attendance.show');

        Route::post('/q1/{code}/absen', [QrAttendanceController::class, 'store'])
            ->where('code', '[A-Z2-7]{26}\.[A-Z2-7]{10}')
            ->name('qr.attendance.store');
    });
});

// Ack delivery Web Push (ADHOC-288, Tahap 6) — dipanggil sw.js, DI LUAR auth
// (Service Worker gak punya sesi login). Dilindungi signed URL + throttle,
// bukan middleware auth.
Route::middleware('throttle:qr-public')->group(function () {
    Route::get('/webpush/ack/{delivery}', PushDeliveryAckController::class)
        ->middleware('signed')
        ->name('webpush.ack');
});

// Authenticated Admin Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Web Push (ADHOC-288, docs/plan/notifications/rancangan-arsitektur-web-push-pwa-nextjs.md §5A)
    Route::get('/webpush/vapid-public-key', [PushSubscriptionController::class, 'vapidPublicKey'])->name('webpush.vapid-key');
    Route::post('/webpush/subscribe', [PushSubscriptionController::class, 'subscribe'])->name('webpush.subscribe');
    Route::post('/webpush/unsubscribe', [PushSubscriptionController::class, 'unsubscribe'])->name('webpush.unsubscribe');
    Route::get('/webpush/subscriptions', [PushSubscriptionController::class, 'subscriptions'])->name('webpush.subscriptions');
    Route::post('/webpush/test', [PushSubscriptionController::class, 'sendTest'])->name('webpush.test');

    // Upload latar foto (Lapis 2 kompresi, docs/plan/kompress/rancangan-kompresi-
    // foto-sisi-perangkat.md §4.2). Tanpa permission khusus: staging cuma
    // menyimpan foto milik user itu sendiri di disk privat, dan baru berarti
    // setelah dipasang ke form yang route-nya punya permission sendiri.
    Route::post('/uploads/staging', [StagedUploadController::class, 'store'])
        ->middleware('throttle:staged-upload')
        ->name('uploads.staging.store');

    // Otorisasi banyak channel Echo dalam SATU request (audit Lighthouse
    // 2026-11-24: dulu 33× POST /broadcasting/auth per load halaman). Izin
    // tetap dari routes/channels.php — lihat BroadcastAuthBatchController.
    Route::post('/broadcasting/auth/batch', BroadcastAuthBatchController::class)->name('broadcasting.auth.batch');

    Route::get('/panduan', [ManualBookController::class, 'index'])->name('manuals.index');
    Route::get('/panduan/konteks', [ManualBookController::class, 'context'])->name('manuals.context');
    Route::middleware('permission:manuals.create|manuals.update|manuals.publish')->group(function () {
        Route::get('/panduan/kelola', [ManualBookController::class, 'manage'])->name('manuals.manage');
    });
    Route::middleware('permission:manuals.create')->group(function () {
        Route::get('/panduan/baru', [ManualBookController::class, 'create'])->name('manuals.create');
        Route::post('/panduan', [ManualBookController::class, 'store'])->name('manuals.store');
    });
    Route::middleware('permission:manuals.update')->group(function () {
        Route::get('/panduan/{article}/ubah', [ManualBookController::class, 'edit'])->name('manuals.edit');
        Route::get('/panduan/{article}/pratinjau', [ManualBookController::class, 'preview'])->name('manuals.preview');
        Route::put('/panduan/{article}', [ManualBookController::class, 'update'])->name('manuals.update');
        Route::post('/panduan/{article}/pulihkan/{revision}', [ManualBookController::class, 'restore'])->name('manuals.restore');
    });
    Route::middleware('permission:manuals.publish')->group(function () {
        Route::post('/panduan/{article}/terbitkan', [ManualBookController::class, 'publish'])->name('manuals.publish');
        Route::post('/panduan/{article}/tarik', [ManualBookController::class, 'unpublish'])->name('manuals.unpublish');
    });
    Route::get('/panduan/{slug}', [ManualBookController::class, 'show'])->name('manuals.show');

    // Global Search topbar (ADHOC-395, docs/plan/rancangan-global-search.md).
    // Tanpa middleware permission: izin dicek PER GRUP di GlobalSearchService
    // (izin halaman tujuan masing-masing). Throttle = batasan §4 no. 3.
    Route::get('/search/global', [GlobalSearchController::class, 'index'])
        ->middleware('throttle:30,1')
        ->name('global-search.index');

    // Kamus Saran Kata (algoritma bantu gel. 4 §5). Izin dicek per kamus di
    // controller (izin form pemakainya), sama pola dengan Global Search.
    Route::get('/phrase-suggestions/{field}', [PhraseSuggestionController::class, 'show'])
        ->whereIn('field', ['keluhan', 'kendala'])
        ->name('phrase-suggestions.show');

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('notifications.markAllRead');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.markRead');
    Route::post('/notifications/{id}/unread', [NotificationController::class, 'markAsUnread'])->name('notifications.markUnread');

    // Profil Saya — data diri sendiri, tanpa gerbang permission (aksi
    // selalu ke akun auth()->user() sendiri, bukan user lain).
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Scan QR Internal (2026-08-27) — kamera DI DALAM app, lihat
    // QrInAppScanController docblock kenapa ini WAJIB terpisah dari
    // QrScanController::dispatch() (yang tetap publik/tanpa permission).
    Route::middleware('permission:qr_scan.view')->group(function () {
        Route::get('/scan-qr', [QrInAppScanController::class, 'show'])->name('qr.scan.show');
    });

    // Role & Permission Management
    Route::middleware('permission:roles.view|roles.update')->group(function () {
        Route::get('/roles', [RolePermissionController::class, 'index'])->name('roles.index');
        Route::post('/roles', [RolePermissionController::class, 'store'])->name('roles.store')->middleware('permission:roles.create');
        Route::put('/roles/{role}', [RolePermissionController::class, 'updateRole'])->name('roles.update_role')->middleware('permission:roles.update');
        Route::delete('/roles/{role}', [RolePermissionController::class, 'destroy'])->name('roles.destroy')->middleware('permission:roles.delete');
        Route::get('/roles/{role}/matrix', [RolePermissionController::class, 'matrix'])->name('roles.matrix');
        Route::put('/roles/{role}/matrix', [RolePermissionController::class, 'update'])->name('roles.update');
    });

    // User Management
    Route::middleware('permission:users.view')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
    });

    Route::middleware('permission:users.create|users.update')->group(function () {
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('/users/preview-access', [UserController::class, 'previewAccess'])->name('users.preview-access');
    });

    // Customers Management - Static Routes First
    Route::middleware('permission:customers.view')->group(function () {
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        // Preferensi kolom List Pelanggan — WAJIB static & sebelum
        // `PUT /customers/{customer}`, kalau tidak "list-columns" ditelan
        // sebagai id pelanggan.
        Route::put('/customers/list-columns', [CustomerListColumnController::class, 'update'])->name('customers.list-columns.update');
        Route::delete('/customers/list-columns', [CustomerListColumnController::class, 'destroy'])->name('customers.list-columns.destroy');
        // Badge tab Aktif/Isolir realtime (docs/plan/rancangan-list-isolir.md
        // §3.3) — static, sebelum /customers/{customer} dinamis.
        Route::get('/customers/status-counts', [CustomerController::class, 'statusCounts'])->name('customers.status-counts');
    });

    // List Pelanggan Isolir (docs/plan/rancangan-list-isolir.md) — permission
    // SENDIRI, pola sama dengan customers.terminated/customers.failed di
    // bawah: halaman antrean, bukan status pelanggan, jadi bukan numpang
    // customers.view.
    Route::middleware('permission:customers.isolir_queue.view')->group(function () {
        Route::get('/customers/isolir-queue', [CustomerIsolirQueueController::class, 'index'])->name('customers.isolir-queue.index');
        Route::get('/customers/isolir-queue/badge-count', [CustomerIsolirQueueController::class, 'badgeCount'])->name('customers.isolir-queue.badge-count');
    });
    Route::middleware('permission:customers.isolir_queue.create')->group(function () {
        Route::post('/customers/isolir-queue', [CustomerIsolirQueueController::class, 'store'])->name('customers.isolir-queue.store');
        // Keputusan Admin "Eksekusi Isolir"/"Toleransi" (follow-up 2026-11-19)
        // — gerbang sebelum NOC bisa isolir, permission sama dengan Tandai
        // Manual (kelompok aktor yang menentukan antrean, bukan eksekutor).
        Route::post('/customers/isolir-queue/{customerService}/decide', [CustomerIsolirQueueController::class, 'decide'])->name('customers.isolir-queue.decide');
    });
    Route::middleware('permission:customers.isolir_queue.delete')->group(function () {
        Route::delete('/customers/isolir-queue/{customerService}', [CustomerIsolirQueueController::class, 'destroy'])->name('customers.isolir-queue.destroy');
    });

    // Klaim Bayar NOC (2026-11-30, docs/superpowers/specs/2026-11-30-klaim-
    // bayar-noc-isolir-design.md) — prefix sendiri (bukan di bawah
    // /customers/{customer}). Static (`cases/...`) SEBELUM `{claim}` dinamis.
    Route::middleware('permission:customers.isolir_payment_claims.create')->group(function () {
        Route::get('/isolir-payment-claims/cases/{isolationCase}/create', [IsolationPaymentClaimController::class, 'create'])->whereNumber('isolationCase')->name('isolir-payment-claims.create');
        Route::post('/isolir-payment-claims/cases/{isolationCase}', [IsolationPaymentClaimController::class, 'store'])->whereNumber('isolationCase')->name('isolir-payment-claims.store');
    });
    Route::middleware('permission:customers.isolir_payment_claims.view')->group(function () {
        Route::get('/isolir-payment-claims', [IsolationPaymentClaimController::class, 'index'])->name('isolir-payment-claims.index');
        Route::get('/isolir-payment-claims/{claim}', [IsolationPaymentClaimController::class, 'show'])->whereNumber('claim')->name('isolir-payment-claims.show');
        Route::get('/isolir-payment-claims/{claim}/proof', [IsolationPaymentClaimController::class, 'proof'])->whereNumber('claim')->name('isolir-payment-claims.proof');
    });
    Route::middleware('permission:customers.isolir_payment_claims.approve')->group(function () {
        Route::post('/isolir-payment-claims/{claim}/approve', [IsolationPaymentClaimController::class, 'approve'])->whereNumber('claim')->name('isolir-payment-claims.approve');
        Route::post('/isolir-payment-claims/{claim}/reject', [IsolationPaymentClaimController::class, 'reject'])->whereNumber('claim')->name('isolir-payment-claims.reject');
    });

    // Request Upgrade/Downgrade paket (2026-11-30) — CS ajukan, NOC eksekusi
    // dari List. Static (`customers/...`) SEBELUM `{packageChangeRequest}` dinamis.
    Route::middleware('permission:customers.package_change_requests.create')->group(function () {
        Route::get('/package-change-requests/customers', [PackageChangeRequestController::class, 'pickCustomer'])->name('package-change-requests.pick-customer');
        Route::get('/package-change-requests/customers/{customer}/create', [PackageChangeRequestController::class, 'create'])->whereNumber('customer')->name('package-change-requests.create');
        Route::post('/package-change-requests/customers/{customer}', [PackageChangeRequestController::class, 'store'])->whereNumber('customer')->name('package-change-requests.store');
    });
    Route::middleware('permission:customers.package_change_requests.view')->group(function () {
        Route::get('/package-change-requests', [PackageChangeRequestController::class, 'index'])->name('package-change-requests.index');
        Route::get('/package-change-requests/{packageChangeRequest}', [PackageChangeRequestController::class, 'show'])->whereNumber('packageChangeRequest')->name('package-change-requests.show');
    });
    Route::middleware('permission:customers.package_change_requests.approve')->group(function () {
        Route::post('/package-change-requests/{packageChangeRequest}/execute', [PackageChangeRequestController::class, 'execute'])->whereNumber('packageChangeRequest')->name('package-change-requests.execute');
        Route::post('/package-change-requests/{packageChangeRequest}/reject', [PackageChangeRequestController::class, 'reject'])->whereNumber('packageChangeRequest')->name('package-change-requests.reject');
    });
    Route::middleware('permission:customers.package_change_requests.cancel')->group(function () {
        Route::post('/package-change-requests/{packageChangeRequest}/cancel', [PackageChangeRequestController::class, 'cancel'])->whereNumber('packageChangeRequest')->name('package-change-requests.cancel');
    });

    // Daftar pemantauan Kabel Melintang Jalan (ADHOC-205) — static, sebelum /customers/{customer}.
    Route::middleware('permission:customer_cable_crossings.view')->group(function () {
        Route::get('/customer-cable-crossings', [CustomerCableCrossingController::class, 'index'])->name('customer-cable-crossings.index');
    });

    // List Pelanggan Putus & List Pelanggan Gagal — permission SENDIRI,
    // terpisah dari customers.view (List Data Pelanggan biasa). Sebelumnya
    // dua-duanya numpang customers.view lewat query param status_group di
    // customers.index — gak bisa di-toggle independen lewat Role Matrix
    // (mis. cabut akses teknisi ke List tapi Putus/Gagal ikut ke-cabut juga
    // meski gak diminta, atau sebaliknya).
    Route::middleware('permission:customers.terminated.view')->group(function () {
        Route::get('/customers/terminated', [CustomerTerminatedController::class, 'index'])->name('customers.terminated');
    });

    Route::middleware('permission:customers.failed.view')->group(function () {
        Route::get('/customers/failed', [CustomerFailedController::class, 'index'])->name('customers.failed');
    });

    Route::middleware('permission:customers.create')->group(function () {
        Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    });

    // Bypass Pelanggan (2026-11-15) — pelanggan legacy terlewat migrasi
    // langsung aktif tanpa workflow. Permission sendiri (Owner & CS), bukan
    // numpang customers.create, karena melompati verifikasi + Tagihan Awal.
    Route::middleware('permission:customers.registration.bypass')->group(function () {
        Route::get('/bypass', [CustomerBypassController::class, 'create'])->name('customers.bypass.create');
        Route::post('/bypass', [CustomerBypassController::class, 'store'])->name('customers.bypass.store');
    });

    // Autocomplete "ID Referral Pelanggan" (Skema 3, 2026-09-12) — dipakai
    // form create & edit, jadi gerbangnya OR keduanya. Statis, didaftarkan
    // sebelum /customers/{customer} dinamis.
    Route::middleware('permission:customers.create|customers.update')->group(function () {
        Route::get('/customers/search-referral', [CustomerController::class, 'searchReferral'])->name('customers.search-referral');
    });

    Route::middleware('permission:customers.import')->group(function () {
        Route::get('/customers/import', [CustomerController::class, 'importForm'])->name('customers.import');
        Route::get('/customers/import/history', [CustomerController::class, 'importHistory'])->name('customers.import.history');
        Route::get('/customers/import/history/{batch}', [CustomerController::class, 'importBatchDetail'])->name('customers.import.batch-detail');
        Route::get('/customers/import/template', [CustomerController::class, 'downloadImportTemplate'])->name('customers.import.template');
        Route::post('/customers/import/validate', [CustomerController::class, 'validateImport'])->name('customers.import.validate');
        Route::post('/customers/import/confirm', [CustomerController::class, 'confirmImport'])->name('customers.import.confirm');
    });

    // Customers Management - Dynamic Routes Last
    Route::middleware('permission:customers.update')->group(function () {
        Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
    });

    // Koreksi Tanggal Tahapan (ADHOC-342) — permission sendiri, lihat
    // komentar 'customers.detail.timeline' di config/rbac.php.
    Route::middleware('permission:customers.detail.timeline.update')->group(function () {
        Route::put('/customers/{customer}/timeline-dates', [CustomerTimelineDateController::class, 'update'])->name('customers.timeline-dates.update');
    });

    // Isolir/aktivasi-kembali layanan — permission SENDIRI (customers.isolir),
    // BUKAN numpang customers.update lagi. Sebelumnya role yang cuma bisa
    // edit field pelanggan biasa (Sales) otomatis bisa isolir juga.
    Route::middleware('permission:customers.isolir')->group(function () {
        Route::post('/customers/{customer}/toggle-suspend', [CustomerController::class, 'toggleSuspend'])->name('customers.toggle-suspend');
    });

    // Terminasi langganan — permission SENDIRI (customers.deactivate), BUKAN
    // numpang customers.update lagi. Sebelumnya Helpdesk/Sales (yang cuma
    // butuh edit field pelanggan biasa) ikut kebawa bisa putus langganan.
    Route::middleware('permission:customers.deactivate')->group(function () {
        Route::post('/customers/{customer}/terminate', [CustomerTerminationController::class, '__invoke'])->name('customers.terminate');
    });

    // Pembebasan Tagihan Periode (ADHOC-87) — permission SENDIRI
    // (billing_waivers.*), terpisah dari customers.deactivate/update (G5).
    // "Cuti Berlangganan" (pintu kedua) dicek di sini; pintu pertama
    // (dropdown di form Request Putus Langganan) numpang route terminate di
    // atas, dicek ulang di controller/service.
    Route::middleware('permission:billing_waivers.create')->group(function () {
        Route::post('/customers/{customer}/billing-waivers', [CustomerBillingWaiverController::class, 'store'])->name('billing-waivers.store');
    });

    Route::middleware('permission:billing_waivers.delete')->group(function () {
        Route::delete('/billing-waivers/{waiver}', [CustomerBillingWaiverController::class, 'destroy'])->name('billing-waivers.destroy');
    });

    Route::middleware('permission:customers.detail.devices.retrieve')->group(function () {
        Route::post('/customers/{customer}/retrieve-device', [CustomerController::class, 'retrieveDevice'])->name('customers.retrieve-device');
    });

    Route::middleware('permission:customers.detail.installation.activate')->group(function () {
        Route::post('/customers/{customer}/activate', [CustomerController::class, 'activate'])->name('customers.activate');
    });

    // QR Pelanggan — halaman staf lihat/cetak/terbitkan/cabut token
    // (docs/plan/qr-code/rancangan-qr-pelanggan-final.md §5, §10 Fase 1).
    // Empat permission TERPISAH (bukan numpang customers.update) — cabut
    // lebih destruktif dari sekadar lihat, jadi harus bisa di-toggle
    // independen lewat Role Matrix.
    Route::middleware('permission:customers.qr.view')->group(function () {
        Route::get('/customers/{customer}/qr', [CustomerQrController::class, 'show'])->name('customers.qr.show');
        // JSON ringkas — dipakai modal ringkas di tab Pemasangan
        // (_installation.blade.php), BUKAN pengganti halaman penuh
        // customers.qr.show. Nol PIN di payload ini (modal ringkas gak
        // punya UI Reset PIN sama sekali — itu tetap cuma di halaman penuh).
        Route::get('/customers/{customer}/qr/status', [CustomerQrController::class, 'status'])->name('customers.qr.status');
    });
    Route::middleware('permission:customers.qr.print')->group(function () {
        Route::get('/customers/{customer}/qr/cetak', [CustomerQrController::class, 'print'])->name('customers.qr.print');
        // "Cetak QR" — stiker tempel modem: QR + CID saja, NOL PIN/Login ID
        // (stiker ini terpajang di rumah pelanggan, siapa pun bisa lihat).
        // Beda dari `customers.qr.print` di atas yang dikirim ke pelanggan.
        Route::get('/customers/{customer}/qr/cetak-label', [CustomerQrController::class, 'printLabel'])->name('customers.qr.print-label');
    });
    Route::middleware('permission:customers.qr.create')->group(function () {
        // Terbitkan QR + PIN BARENG (koreksi 2026-08-26, §6.5.3) — aman
        // diklik berulang: token idempoten, PIN CUMA terbit kalau belum
        // pernah ada. Lihat CustomerQrController::issue() docblock.
        Route::post('/customers/{customer}/qr/terbitkan', [CustomerQrController::class, 'issue'])->name('customers.qr.issue');
    });
    Route::middleware('permission:customers.qr.cancel')->group(function () {
        Route::post('/customers/{customer}/qr/cabut', [CustomerQrController::class, 'revoke'])->name('customers.qr.revoke');
        // Reset PIN numpang permission `.cancel` (bukan `.create`) — ini
        // aksi DESTRUKTIF ke PIN yang sudah dipegang pelanggan, wajib
        // seketat mencabut token, bukan seringan menerbitkan yang baru.
        // Gerbangnya sisi KLIEN (modal pratinjau, koreksi 2026-08-26 —
        // bukan lagi field `verification_note` wajib) — lihat CustomerQrController.
        Route::post('/customers/{customer}/qr/pin/reset', [CustomerQrController::class, 'reissuePin'])->name('customers.qr.pin.reissue');
        // "Lupa Password" — pulihkan akun portal `active` (PortalAuthService::
        // resetToPendingClaim() docblock kenapa ini TERPISAH dari reissuePin
        // di atas, bukan digabung). Numpang permission `.cancel` yang sama —
        // efeknya lebih berat (matiin password + cabut semua sesi portal).
        Route::post('/customers/{customer}/qr/portal-akun/reset', [CustomerQrController::class, 'resetPortalAccount'])->name('customers.qr.portal-account.reset');
    });

    // Perangkat & Pemasangan — halaman TERPISAH dari Detail Pelanggan
    // (customers.show, digerbangin customers.detail.view). Teknisi sengaja
    // DIBLOK dari customers.detail.view (gak boleh buka Detail Pelanggan
    // umum: identitas/alamat/paket/billing/dokumen), TAPI tetap genuinely
    // butuh liat/isi data Perangkat & Pemasangan buat kerja lapangan — makanya
    // dipecah jadi route sendiri, digerbangin permission tab yang memang udah
    // dipunyai teknisi (customers.detail.devices.view /
    // customers.detail.installation.view), bukan numpang customers.detail.view.
    Route::middleware('permission:customers.detail.devices.view|customers.detail.installation.view')->group(function () {
        Route::get('/customers/{customer}/perangkat-pemasangan', [CustomerFieldworkController::class, 'show'])->name('customers.fieldwork');
    });

    // Detail BACA SAJA dari ikon mata antrean Survey/Pemasangan — FOP/CS/NOC yang tidak
    // punya Detail Pelanggan penuh bisa melihat data survey & pemasangan tanpa izin validasi.
    // Sengaja bukan customers.detail.view (itu memuat identitas & billing).
    Route::middleware('permission:customers.detail.survey.view|customers.detail.installation.view|customers.detail.devices.view')->group(function () {
        Route::get('/customers/{customer}/lapangan', [CustomerFieldDetailController::class, 'show'])->name('customers.field-detail');
    });

    // Tagihan Manual (ADHOC-70) — statis (`/invoices/create`) WAJIB terdaftar
    // sebelum `/invoices/{invoice}` dinamis di grup invoices.view bawah.
    Route::middleware('permission:invoices.create')->group(function () {
        Route::get('/invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
        Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    });

    Route::middleware('permission:invoices.view')->group(function () {
        Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('/invoices/lunas', [InvoiceController::class, 'lunas'])->name('invoices.lunas');
        Route::get('/invoices/belum-lunas', [InvoiceController::class, 'belumLunas'])->name('invoices.belum-lunas');
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    });

    Route::middleware('permission:payments.view')->group(function () {
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        // Static route lebih-bayar — didaftarkan SEBELUM /payments/{payment}
        // biar segmen 'overpay' tidak ketelan route dynamic di atasnya.
        Route::get('/payments/overpay', [PaymentController::class, 'overpay'])->name('payments.overpay');
        // Struk/kwitansi cetak — didaftarkan SEBELUM /payments/{payment} biar
        // segmen 'kwitansi' tidak ketelan route dynamic di atasnya.
        Route::get('/payments/{payment}/kwitansi', [PaymentController::class, 'receipt'])->name('payments.receipt');
        Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
    });

    // Edit Pembayaran PENUH (ADHOC-108) — permission SENDIRI (`payments.update`),
    // BUKAN numpang `payments.create`. Route lama menumpang grup itu, jadi
    // pop_admin & role ber-`payments.create` lain ikut bisa edit lewat celah
    // yang tak disengaja; K6 (keputusan user 2026-09-28): jangan diberikan ke
    // role lain dulu, tapi RBAC-nya disiapkan supaya bisa dibuka kapan pun
    // dari Role Matrix tanpa deploy. `/payments/{payment}/edit` (3 segmen)
    // tidak bentrok urutan dengan `/payments/{payment}` (2 segmen, grup di
    // atas) — beda jumlah segmen, aman didaftarkan di grup terpisah begini.
    Route::middleware('permission:payments.update')->group(function () {
        Route::get('/payments/{payment}/edit', [PaymentController::class, 'edit'])->name('payments.edit');
        Route::put('/payments/{payment}', [PaymentController::class, 'update'])->name('payments.update');
    });

    Route::middleware('permission:audit_logs.view')->group(function () {
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });

    Route::middleware('permission:payments.create')->group(function () {
        Route::get('/invoices/{invoice}/payments/create', [PaymentController::class, 'create'])->name('invoices.payments.create');
        Route::post('/invoices/{invoice}/payments', [PaymentController::class, 'store'])->name('invoices.payments.store');
    });

    // Hapus buku piutang → Tak Tertagih (ADHOC-90). Permission sendiri
    // (`invoices.approve`), tidak numpang invoices.update.
    Route::middleware('permission:invoices.approve')->group(function () {
        Route::post('/invoices/{invoice}/write-off', [InvoiceController::class, 'writeOff'])->name('invoices.write-off');
        Route::post('/invoices/{invoice}/write-off/reverse', [InvoiceController::class, 'reverseWriteOff'])->name('invoices.write-off.reverse');
        // "Kembalikan Semua" dari kolom Tagihan List Putus Langganan (ADHOC-105).
        Route::post('/customers/{customer}/write-off/reverse-all', [CustomerTerminatedController::class, 'reverseAllWriteOffs'])->name('customers.write-off.reverse-all');
    });

    Route::middleware('permission:payments.reject')->group(function () {
        Route::post('/payments/{payment}/reject', [PaymentController::class, 'reject'])->name('payments.reject');
    });

    // ===================== MODUL KOLEKTOR =====================
    // Dua halaman, dua audiens, dua permission — JANGAN disatukan
    // (docs/plan/kolektor/analisa-alur-kolektor-2.0.md §9):
    //   /collector-worksheet → ADMIN: daftar kolektor, assign, cross check
    //   /collector-worklist  → KOLEKTOR: pelanggan sendiri + catat pembayaran
    // Konsekuensinya kolektor tak pernah menyentuh halaman admin, jadi role
    // `kolektor` tetap tanpa `payments.create` maupun `customers.update`.

    // Worksheet Admin — permission SENDIRI (`collector_worksheet.view`), bukan
    // numpang customers.update/payments.create seperti dulu: halaman ini harus
    // bisa dimatikan per-role tanpa mencabut hak edit pelanggan atau hak bayar
    // di halaman Tagihan. Static routes dulu, dynamic ({collector}) belakangan.
    Route::middleware('permission:collector_worksheet.view')->group(function () {
        Route::get('/collector-worksheet', [CollectorWorksheetController::class, 'index'])->name('collector-worksheet.index');
        Route::get('/collector-worksheet/summary-panel', [CollectorWorksheetController::class, 'summaryPanel'])->name('collector-worksheet.summary-panel');
        Route::get('/collector-worksheet/technicians/{technician}', [CollectorWorksheetController::class, 'showTechnician'])->name('collector-worksheet.technicians.show');
        Route::get('/collector-worksheet/{collector}', [CollectorWorksheetController::class, 'show'])->name('collector-worksheet.show');
    });

    Route::middleware('permission:collector_worksheet.assign')->group(function () {
        // DUA rute, SATU method & satu blok guard:
        //   - tanpa parameter → dipakai panel index, kolektor tujuan dikirim
        //     lewat `collector_id` di body (dipilih dari dropdown);
        //   - dengan {collector} → dipakai tab Atur Pelanggan, kolektornya
        //     sudah tetap dari halamannya.
        // Versi tanpa parameter SENGAJA ada: sebelumnya panel index menyusun
        // URL tujuan di klien lewat Alpine (`:action`), dan Alpine dimuat dari
        // CDN. Begitu CDN tak termuat, form-nya mem-POST ke URL halaman
        // sendiri dan assign diam-diam tidak terjadi. Target POST untuk aksi
        // yang mengubah data tidak boleh bergantung pada skrip pihak ketiga.
        Route::post('/collector-worksheet/assign', [CollectorWorksheetController::class, 'assign'])->name('collector-worksheet.assign-selected');
        Route::post('/collector-worksheet/{collector}/assign', [CollectorWorksheetController::class, 'assign'])->name('collector-worksheet.assign');
        Route::post('/collector-worksheet/{collector}/customers/{customer}/release', [CollectorWorksheetController::class, 'release'])->name('collector-worksheet.release');
    });

    // Worksheet Agent — halaman KOLEKTOR atas agent-agentnya; admin ikut
    // memakainya sebagai cadangan (rancangan-agent-penagih.md §6.2–6.3).
    // Permission di sini gerbang kasar; siapa boleh agent MANA ditegakkan
    // AgentWorksheetController::authorizeViewer() + AgentAssignmentService.
    // Static dulu, {agent} belakangan.
    Route::middleware('permission:agent_worksheet.view')->group(function () {
        Route::get('/agent-worksheet', [AgentWorksheetController::class, 'index'])->name('agent-worksheet.index');
    });
    Route::middleware('permission:agent_worksheet.view|collector_worksheet.view')->group(function () {
        Route::get('/agent-worksheet/{agent}', [AgentWorksheetController::class, 'show'])->name('agent-worksheet.show');
    });
    Route::middleware('permission:agent_worksheet.assign|collector_worksheet.assign')->group(function () {
        Route::post('/agent-worksheet/{agent}/assign', [AgentWorksheetController::class, 'assign'])->name('agent-worksheet.assign');
        Route::post('/agent-worksheet/{agent}/customers/{customer}/release', [AgentWorksheetController::class, 'release'])->name('agent-worksheet.release');
    });
    // Kolektor mengembalikan pembayaran agent yang salah input (§7.1). Admin
    // memakai halaman Pembayaran (`payments.reject`) — aturannya satu:
    // PaymentRejectionService.
    Route::middleware('permission:agent_worksheet.validate')->group(function () {
        Route::post('/agent-worksheet/{agent}/payments/{payment}/reject', [AgentWorksheetController::class, 'rejectPayment'])->name('agent-worksheet.payments.reject');
    });

    // Admin mencatat pembayaran MEWAKILI seorang kolektor. Kolektornya dari
    // route parameter — aman karena digerbang `payments.create` (hak bayar
    // penuh, admin). Bandingkan dengan rute kolektor di bawah.
    Route::middleware('permission:payments.create')->group(function () {
        Route::post('/payment-batches/technicians/{technician}', [PaymentBatchController::class, 'storeForTechnician'])->name('payment-batches.technicians.store');
        Route::post('/payment-batches/{collector}', [PaymentBatchController::class, 'store'])->name('payment-batches.store');
    });

    // Worklist Kolektor — halaman kerja kolektor sendiri.
    Route::middleware('permission:kolektor.view')->group(function () {
        Route::get('/collector-worklist', [CollectorWorklistController::class, 'index'])->name('collector-worklist.index');
    });

    // Kolektor mencatat pembayarannya SENDIRI. TANPA parameter {collector} —
    // kolektor diambil dari auth()->user(). Kalau id kolektor boleh dikirim
    // dari klien, kolektor A bisa mencatat pembayaran atas nama kolektor B.
    Route::middleware('permission:kolektor.pay')->group(function () {
        Route::post('/collector-worklist/pay', [CollectorPaymentController::class, 'store'])->name('collector-worklist.pay');
    });

    // Teknisi mencatat pembayaran pelanggan di lapangan (rancangan-pembayaran-
    // teknisi §5). Permission-nya `kolektor.pay` lewat Role Matrix role teknisi;
    // gerbang "benar-benar teknisi" ada di controller. Pelanggan dicari dulu
    // (GET), bukan dari worklist — TANPA parameter id teknisi di URL.
    Route::middleware('permission:kolektor.pay')->group(function () {
        Route::get('/technician-payments', [TechnicianPaymentController::class, 'index'])->name('technician-payments.index');
        Route::get('/technician-payments/search', [TechnicianPaymentController::class, 'search'])->name('technician-payments.search');
        Route::post('/technician-payments', [TechnicianPaymentController::class, 'store'])->name('technician-payments.store');
    });

    // Kolektor menyetorkan SELURUH saldonya ke admin. Sama seperti rute bayar:
    // tanpa parameter, kolektor dari auth()->user().
    Route::middleware('permission:kolektor.deposit')->group(function () {
        Route::post('/collector-worklist/deposit', [CollectorDepositController::class, 'store'])->name('collector-worklist.deposit');
    });

    // Admin menyetor atas nama kolektor yang tak bisa akses aplikasinya
    // sendiri — dari Worksheet Admin, kolektornya dari route parameter
    // (digerbang permission-nya sendiri, terpisah dari `kolektor.deposit`
    // yang buat kolektor sendiri).
    Route::middleware('permission:collector_worksheet.deposit')->group(function () {
        Route::post('/collector-worksheet/technicians/{technician}/deposit', [CollectorDepositController::class, 'storeForTechnician'])->name('collector-worksheet.technicians.deposit');
        Route::post('/collector-worksheet/{collector}/deposit', [CollectorDepositController::class, 'storeForCollector'])->name('collector-worksheet.deposit');
        // Pasangannya untuk agent — setoran tetap ke kolektor induk.
        Route::post('/agent-worksheet/{agent}/deposit', [CollectorDepositController::class, 'storeForAgent'])->name('agent-worksheet.deposit');
    });

    // Kolektor mencatat kunjungan tanpa hasil. Tanpa parameter kolektor —
    // pelakunya auth()->user(), supaya catatan tak bisa ditulis atas nama
    // orang lain (laporan aging jadi tak bisa dipercaya kalau bisa).
    Route::middleware('permission:kolektor.visit')->group(function () {
        Route::post('/collector-worklist/visits', [CollectorVisitController::class, 'store'])->name('collector-worklist.visits.store');
    });

    // Cross check setoran oleh admin — DAN oleh kolektor atas setoran agentnya
    // (rancangan-agent-penagih.md §6.4). Dua permission di satu endpoint:
    // middleware ini cuma gerbang kasar. SIAPA boleh menghitung setoran MANA
    // (penerima setoran agent vs admin untuk setoran ke kantor), verifikator ≠
    // penyetor, Region scope, dan selisih wajib beralasan semuanya ditegakkan
    // CollectorDepositService::verify().
    Route::middleware('permission:collector_worksheet.validate|agent_worksheet.validate')->group(function () {
        Route::post('/collector-deposits/{deposit}/verify', [CollectorDepositController::class, 'verify'])->name('collector-deposits.verify');
        // Batalkan verifikasi salah hitung (rancangan-agent-penagih §7.2) —
        // siapa & kapan boleh: CollectorDeposit::unverify*Blocker() + service.
        Route::post('/collector-deposits/{deposit}/unverify', [CollectorDepositController::class, 'unverify'])->name('collector-deposits.unverify');
    });

    // Hapus buku selisih — Owner untuk setoran ke kantor; admin & Owner untuk
    // kekurangan setoran agent (agent_worksheet.approve, keputusan user no. 5).
    // Titik di mana kerugian diakui, jadi permission-nya terpisah dari
    // verifikasi (§11.4 no. 4). Tingkat mana butuh permission mana ditegakkan
    // CollectorDepositService::writeOff() — middleware cuma gerbang kasar.
    Route::middleware('permission:collector_worksheet.approve|agent_worksheet.approve')->group(function () {
        Route::post('/collector-deposits/{deposit}/write-off', [CollectorDepositController::class, 'writeOff'])->name('collector-deposits.write-off');
    });

    // ===================== SETORAN KAS ADMIN =====================
    // Satu tingkat DI ATAS setoran kolektor: pelanggan → kolektor → admin →
    // owner/bank. Feature permission SENDIRI (`cash_deposit.*`), bukan
    // menumpang `collector_worksheet.*` — halaman ini memeriksa ADMIN, dan
    // kalau menumpang, tiap admin yang berwenang memverifikasi kolektor
    // otomatis berwenang menutup setoran kasnya sendiri.
    // docs/plan/kolektor/analisa-setoran-kas-admin.md §4.5.
    // Static routes dulu, dynamic ({deposit}) belakangan.
    //
    // DUA TINGKAT RINCIAN (§10):
    //   - `cash_deposit.view`   → pandangan PEMERIKSA: posisi kas admin mana pun
    //     dalam scope-nya, antrean pemeriksaan, rincian sampai tingkat
    //     pelanggan. Owner & atasan.
    //   - `cash_deposit.create` → pandangan PENYETOR: kas & riwayat setoran
    //     SENDIRI, tersaji di Worksheet Admin. Admin & pop_admin, TANPA `view`.
    Route::middleware('permission:cash_deposit.view')->group(function () {
        Route::get('/cash-deposits', [CashDepositController::class, 'index'])->name('cash-deposits.index');
    });

    // Unduh bukti setoran — digerbang DUA permission dengan arti berbeda, dan
    // pembedanya diperiksa di controller: pemegang `view` boleh mengambil bukti
    // siapa pun dalam scope-nya, pemegang `create` HANYA buktinya sendiri.
    // Penyetor tetap harus bisa membuka berkas yang dia unggah sendiri.
    Route::middleware('permission:cash_deposit.view|cash_deposit.create')->group(function () {
        Route::get('/cash-deposits/{deposit}/download', [CashDepositController::class, 'download'])->name('cash-deposits.download');
    });

    // Admin menyetorkan SELURUH saldo tunainya. TANPA parameter admin —
    // penyetor diambil dari auth()->user(), sama alasannya dengan rute setor
    // kolektor: kalau id penyetor boleh datang dari klien, admin A bisa
    // menutup saldo admin B.
    Route::middleware('permission:cash_deposit.create')->group(function () {
        Route::post('/cash-deposits', [CashDepositController::class, 'store'])->name('cash-deposits.store');
    });

    // Pemeriksaan setoran kas — Owner & atasan. Guard uangnya (pemeriksa ≠
    // penyetor, Region scope seluruh sumber, selisih wajib beralasan) ada di
    // CashDepositService; permission ini cuma gerbang halamannya.
    Route::middleware('permission:cash_deposit.validate')->group(function () {
        Route::post('/cash-deposits/{deposit}/verify', [CashDepositController::class, 'verify'])->name('cash-deposits.verify');
    });

    // Menutup selisih kas = titik kerugian (atau kelebihan) diakui. Permission
    // terpisah dari pemeriksaan, pola sama dengan hapus buku setoran kolektor.
    Route::middleware('permission:cash_deposit.approve')->group(function () {
        Route::post('/cash-deposits/{deposit}/write-off', [CashDepositController::class, 'writeOff'])->name('cash-deposits.write-off');
    });

    // Kwitansi — sumbu DOKUMEN, terpisah dari sumbu kas (§13.2). Permission
    // sendiri: staf yang mengurus arsip tak otomatis boleh menutup setoran.
    //
    // GET *dan* POST ke rute yang sama: cetak SATUAN (link <a>, 1 payment_id)
    // tetap pakai GET — aman, pendek. Cetak MASSAL (form, N payment_ids) wajib
    // POST — setoran dengan puluhan/ratusan pembayaran per hari membuat query
    // string GET gampang lewat batas panjang URL server (414 Request-URI Too
    // Large, kejadian nyata 2026-08-14 begitu cetak massal per-setoran dipakai
    // untuk setoran besar). Nama rute tetap sama supaya route() di kedua jalur
    // (link satuan & form massal) tidak perlu dibedakan pemanggilnya.
    Route::middleware('permission:collector_worksheet.print')->group(function () {
        Route::match(['get', 'post'], '/collector-worksheet/{collector}/receipts/print', [PaymentReceiptController::class, 'print'])->name('payment-receipts.print');
    });

    Route::middleware('permission:collector_worksheet.upload')->group(function () {
        Route::post('/payment-receipts', [PaymentReceiptController::class, 'store'])->name('payment-receipts.store');
        Route::post('/payment-receipts/{receipt}/match', [PaymentReceiptController::class, 'matchManually'])->name('payment-receipts.match');
        Route::post('/payment-receipts/{receipt}/detach', [PaymentReceiptController::class, 'detach'])->name('payment-receipts.detach');
    });

    // Unduh berkas kwitansi. Digerbang `view` (bukan upload) karena membaca
    // arsip adalah kebutuhan yang lebih luas daripada mengelolanya — dan
    // berkasnya TIDAK PERNAH dilayani lewat URL publik.
    Route::middleware('permission:collector_worksheet.view')->group(function () {
        // Static route DULU — `progress/{collector}` sebelum `{receipt}/...`,
        // supaya "progress" tidak pernah tertangkap sebagai id kwitansi.
        Route::get('/payment-receipts/progress/{collector}', [PaymentReceiptController::class, 'progress'])->name('payment-receipts.progress');
        Route::get('/payment-receipts/{receipt}/download', [PaymentReceiptController::class, 'download'])->name('payment-receipts.download');
    });

    // Detail Pelanggan — permission SENDIRI (customers.detail.view), terpisah
    // dari customers.view (List). Sebelumnya satu permission yang sama
    // ngegerbangin List DAN Detail, jadi gak bisa kasih akses List doang
    // tanpa Detail atau sebaliknya.
    Route::middleware('permission:customers.detail.view')->group(function () {
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::get('/customers/{customer}/payment-info', [CustomerController::class, 'paymentInfo'])->name('customers.payment-info');
    });

    // Master Data
    Route::middleware('permission:master_wilayah.view')->group(function () {
        Route::get('/master/wilayah', [RegionController::class, 'index'])->name('master.wilayah.index');
        Route::get('/master/wilayah/kelola', [RegionMasterController::class, 'kelola'])->name('master.wilayah.kelola');
    });

    Route::middleware('permission:master_wilayah.create')->group(function () {
        Route::get('/master/wilayah/create', [RegionMasterController::class, 'create'])->name('master.wilayah.create');
        Route::post('/master/wilayah', [RegionMasterController::class, 'store'])->name('master.wilayah.store');
    });

    Route::middleware('permission:master_wilayah.update')->group(function () {
        Route::get('/master/wilayah/{level}/{id}/edit', [RegionMasterController::class, 'edit'])->name('master.wilayah.edit');
        Route::put('/master/wilayah/{level}/{id}', [RegionMasterController::class, 'update'])->name('master.wilayah.update');
    });

    Route::middleware('permission:master_wilayah.delete')->group(function () {
        Route::delete('/master/wilayah/{level}/{id}', [RegionMasterController::class, 'destroy'])->name('master.wilayah.destroy');
    });

    // Region Management - Static Routes First
    Route::middleware('permission:pops.view')->group(function () {
        Route::get('/master/pop', [PopController::class, 'index'])->name('master.pop.index');
    });

    Route::middleware('permission:pops.create|pops.update')->group(function () {
        Route::get('/master/pop/create', [PopController::class, 'create'])->name('master.pop.create');
        Route::post('/master/pop', [PopController::class, 'store'])->name('master.pop.store');
    });

    // Region Management - Dynamic Routes Last
    Route::middleware('permission:pops.view')->group(function () {
        Route::get('/master/pop/{pop}', [PopController::class, 'show'])->name('master.pop.show');
    });

    Route::middleware('permission:pops.create|pops.update')->group(function () {
        Route::get('/master/pop/{pop}/edit', [PopController::class, 'edit'])->name('master.pop.edit');
        Route::put('/master/pop/{pop}', [PopController::class, 'update'])->name('master.pop.update');
        Route::post('/master/pop/{pop}/toggle', [PopController::class, 'toggleStatus'])->name('master.pop.toggle');

    });

    Route::middleware('permission:pops.delete')->group(function () {
        Route::delete('/master/pop/{pop}', [PopController::class, 'destroy'])->name('master.pop.destroy');
    });

    // Distribusi
    Route::middleware('permission:master_distribusi.view')->group(function () {
        Route::get('/master/distribusi', [DistributionController::class, 'index'])->name('master.distribusi.index');
    });

    Route::middleware('permission:master_distribusi.create|master_distribusi.update')->group(function () {
        Route::get('/master/distribusi/create', [DistributionController::class, 'create'])->name('master.distribusi.create');
        Route::post('/master/distribusi', [DistributionController::class, 'store'])->name('master.distribusi.store');
        Route::get('/master/distribusi/{distribusi}/edit', [DistributionController::class, 'edit'])->name('master.distribusi.edit');
        Route::put('/master/distribusi/{distribusi}', [DistributionController::class, 'update'])->name('master.distribusi.update');
    });

    Route::middleware('permission:master_distribusi.delete')->group(function () {
        Route::delete('/master/distribusi/{distribusi}', [DistributionController::class, 'destroy'])->name('master.distribusi.destroy');
    });

    Route::middleware('permission:master_status_pelanggan.view')->group(function () {
        Route::get('/master/status-langganan', [SubscriptionStatusController::class, 'index'])->name('master.status-langganan.index');
    });

    // Master Issue/Kategori Keluhan - Static Routes First
    Route::middleware('permission:ticket_issue_categories.create|ticket_issue_categories.update')->group(function () {
        Route::get('/master/issue-categories/create', [TicketIssueCategoryController::class, 'create'])->name('master.ticket-issue-categories.create');
        Route::post('/master/issue-categories', [TicketIssueCategoryController::class, 'store'])->name('master.ticket-issue-categories.store');
    });

    Route::middleware('permission:ticket_issue_categories.view')->group(function () {
        Route::get('/master/issue-categories', [TicketIssueCategoryController::class, 'index'])->name('master.ticket-issue-categories.index');
    });

    // Master Issue/Kategori Keluhan - Dynamic Routes Last
    Route::middleware('permission:ticket_issue_categories.create|ticket_issue_categories.update')->group(function () {
        Route::get('/master/issue-categories/{category}/edit', [TicketIssueCategoryController::class, 'edit'])->name('master.ticket-issue-categories.edit');
        Route::put('/master/issue-categories/{category}', [TicketIssueCategoryController::class, 'update'])->name('master.ticket-issue-categories.update');
        Route::post('/master/issue-categories/{category}/toggle', [TicketIssueCategoryController::class, 'toggleStatus'])->name('master.ticket-issue-categories.toggle');
    });

    Route::middleware('permission:ticket_issue_categories.delete')->group(function () {
        Route::delete('/master/issue-categories/{category}', [TicketIssueCategoryController::class, 'destroy'])->name('master.ticket-issue-categories.destroy');
    });

    // Master Tipe Node Jaringan - Static Routes First
    Route::middleware('permission:master_network_node_types.create|master_network_node_types.update')->group(function () {
        Route::get('/master/network-node-types/create', [NetworkNodeTypeController::class, 'create'])->name('master.network-node-types.create');
        Route::post('/master/network-node-types', [NetworkNodeTypeController::class, 'store'])->name('master.network-node-types.store');
    });

    Route::middleware('permission:master_network_node_types.view')->group(function () {
        Route::get('/master/network-node-types', [NetworkNodeTypeController::class, 'index'])->name('master.network-node-types.index');
    });

    // Master Tipe Node Jaringan - Dynamic Routes Last
    Route::middleware('permission:master_network_node_types.create|master_network_node_types.update')->group(function () {
        Route::get('/master/network-node-types/{networkNodeType}/edit', [NetworkNodeTypeController::class, 'edit'])->name('master.network-node-types.edit');
        Route::put('/master/network-node-types/{networkNodeType}', [NetworkNodeTypeController::class, 'update'])->name('master.network-node-types.update');
    });

    Route::middleware('permission:master_network_node_types.delete')->group(function () {
        Route::delete('/master/network-node-types/{networkNodeType}', [NetworkNodeTypeController::class, 'destroy'])->name('master.network-node-types.destroy');
    });

    // Master Barang/Material - Static Routes First
    Route::middleware('permission:items.create|items.update')->group(function () {
        Route::get('/master/items/create', [ItemController::class, 'create'])->name('master.items.create');
        Route::post('/master/items', [ItemController::class, 'store'])->name('master.items.store');
    });

    Route::middleware('permission:items.view')->group(function () {
        Route::get('/master/items', [ItemController::class, 'index'])->name('master.items.index');
    });

    // Master Barang/Material - Dynamic Routes Last
    Route::middleware('permission:items.create|items.update')->group(function () {
        Route::get('/master/items/{item}/edit', [ItemController::class, 'edit'])->name('master.items.edit');
        Route::put('/master/items/{item}', [ItemController::class, 'update'])->name('master.items.update');
        Route::post('/master/items/{item}/toggle', [ItemController::class, 'toggleStatus'])->name('master.items.toggle');
    });

    Route::middleware('permission:items.delete')->group(function () {
        Route::delete('/master/items/{item}', [ItemController::class, 'destroy'])->name('master.items.destroy');
    });

    // Master Kategori Barang - Static Routes First
    Route::middleware('permission:item_categories.create|item_categories.update')->group(function () {
        Route::get('/master/item-categories/create', [ItemCategoryController::class, 'create'])->name('master.item-categories.create');
        Route::post('/master/item-categories', [ItemCategoryController::class, 'store'])->name('master.item-categories.store');
    });

    Route::middleware('permission:item_categories.view')->group(function () {
        Route::get('/master/item-categories', [ItemCategoryController::class, 'index'])->name('master.item-categories.index');
    });

    // Master Kategori Barang - Dynamic Routes Last
    Route::middleware('permission:item_categories.create|item_categories.update')->group(function () {
        Route::get('/master/item-categories/{itemCategory}/edit', [ItemCategoryController::class, 'edit'])->name('master.item-categories.edit');
        Route::put('/master/item-categories/{itemCategory}', [ItemCategoryController::class, 'update'])->name('master.item-categories.update');
        Route::post('/master/item-categories/{itemCategory}/toggle', [ItemCategoryController::class, 'toggleStatus'])->name('master.item-categories.toggle');
    });

    Route::middleware('permission:item_categories.delete')->group(function () {
        Route::delete('/master/item-categories/{itemCategory}', [ItemCategoryController::class, 'destroy'])->name('master.item-categories.destroy');
    });

    // Master Alat Kerja - Static Routes First
    Route::middleware('permission:work_tools.create|work_tools.update')->group(function () {
        Route::get('/master/work-tools/create', [WorkToolController::class, 'create'])->name('master.work-tools.create');
        Route::post('/master/work-tools', [WorkToolController::class, 'store'])->name('master.work-tools.store');
    });

    Route::middleware('permission:work_tools.view')->group(function () {
        Route::get('/master/work-tools', [WorkToolController::class, 'index'])->name('master.work-tools.index');
    });

    // Master Alat Kerja - Dynamic Routes Last
    Route::middleware('permission:work_tools.create|work_tools.update')->group(function () {
        Route::get('/master/work-tools/{workTool}/edit', [WorkToolController::class, 'edit'])->name('master.work-tools.edit');
        Route::put('/master/work-tools/{workTool}', [WorkToolController::class, 'update'])->name('master.work-tools.update');
        Route::post('/master/work-tools/{workTool}/toggle', [WorkToolController::class, 'toggleStatus'])->name('master.work-tools.toggle');
    });

    Route::middleware('permission:work_tools.delete')->group(function () {
        Route::delete('/master/work-tools/{workTool}', [WorkToolController::class, 'destroy'])->name('master.work-tools.destroy');
    });

    // Master Rekening Bank (ADHOC-95) - Static Routes First
    Route::middleware('permission:master_rekening.create')->group(function () {
        Route::get('/master/rekening/create', [BankAccountController::class, 'create'])->name('master.rekening.create');
        Route::post('/master/rekening', [BankAccountController::class, 'store'])->name('master.rekening.store');
    });

    Route::middleware('permission:master_rekening.view')->group(function () {
        Route::get('/master/rekening', [BankAccountController::class, 'index'])->name('master.rekening.index');
    });

    // Master Rekening Bank - Dynamic Routes Last. Toggle aktif/nonaktif =
    // `.update` (sama seperti master lain) — tak ada aksi hapus.
    Route::middleware('permission:master_rekening.update')->group(function () {
        Route::get('/master/rekening/{bankAccount}/edit', [BankAccountController::class, 'edit'])->name('master.rekening.edit');
        Route::put('/master/rekening/{bankAccount}', [BankAccountController::class, 'update'])->name('master.rekening.update');
        Route::post('/master/rekening/{bankAccount}/toggle', [BankAccountController::class, 'toggleStatus'])->name('master.rekening.toggle');
    });

    // Pengaturan Over Kabel (ADHOC-334) — jatah gratis + tarif per meter.
    // Simpan = baris riwayat baru, jadi `.update` (tanpa create/delete).
    Route::middleware('permission:cable_overage_settings.view')->group(function () {
        Route::get('/master/over-kabel', [CableOverageSettingController::class, 'index'])->name('master.over-kabel.index');
    });

    Route::middleware('permission:cable_overage_settings.update')->group(function () {
        Route::post('/master/over-kabel', [CableOverageSettingController::class, 'store'])->name('master.over-kabel.store');
    });

    // Pengaturan Kwitansi (ADHOC-335) — kop/teks/tata letak/ukuran kertas,
    // GLOBAL. Pratinjau cuma merender (tak menulis DB) jadi cukup `.view`;
    // simpan & reset = baris riwayat baru, jadi `.update`.
    Route::middleware('permission:receipt_settings.view')->group(function () {
        Route::get('/master/kwitansi', [ReceiptSettingController::class, 'index'])->name('master.kwitansi.index');
        Route::post('/master/kwitansi/preview', [ReceiptSettingController::class, 'preview'])->name('master.kwitansi.preview');
    });

    Route::middleware('permission:receipt_settings.update')->group(function () {
        Route::put('/master/kwitansi', [ReceiptSettingController::class, 'update'])->name('master.kwitansi.update');
        Route::post('/master/kwitansi/reset', [ReceiptSettingController::class, 'reset'])->name('master.kwitansi.reset');
    });

    // Master Alasan Putus Langganan (ADHOC-69) - Static Routes First
    Route::middleware('permission:termination_reasons.create|termination_reasons.update')->group(function () {
        Route::get('/master/termination-reasons/create', [CustomerTerminationReasonController::class, 'create'])->name('master.termination-reasons.create');
        Route::post('/master/termination-reasons', [CustomerTerminationReasonController::class, 'store'])->name('master.termination-reasons.store');
    });

    Route::middleware('permission:termination_reasons.view')->group(function () {
        Route::get('/master/termination-reasons', [CustomerTerminationReasonController::class, 'index'])->name('master.termination-reasons.index');
    });

    // Master Alasan Putus Langganan - Dynamic Routes Last
    Route::middleware('permission:termination_reasons.create|termination_reasons.update')->group(function () {
        Route::get('/master/termination-reasons/{reason}/edit', [CustomerTerminationReasonController::class, 'edit'])->name('master.termination-reasons.edit');
        Route::put('/master/termination-reasons/{reason}', [CustomerTerminationReasonController::class, 'update'])->name('master.termination-reasons.update');
        Route::post('/master/termination-reasons/{reason}/toggle', [CustomerTerminationReasonController::class, 'toggleStatus'])->name('master.termination-reasons.toggle');
    });

    Route::middleware('permission:termination_reasons.delete')->group(function () {
        Route::delete('/master/termination-reasons/{reason}', [CustomerTerminationReasonController::class, 'destroy'])->name('master.termination-reasons.destroy');
    });

    // Master Kategori Laporan CS: Kategori Cancel Registrasi & Kategori
    // Upgrade/Downgrade — satu controller, jenis dari route default `type`,
    // permission terpisah per jenis. Static routes dulu, dynamic belakangan.
    foreach ([
        'cancel' => ['cancel-categories', 'cancel_categories'],
        'package-change' => ['package-change-categories', 'package_change_categories'],
    ] as $categoryType => [$categorySlug, $categoryPermission]) {
        Route::middleware("permission:{$categoryPermission}.create")->group(function () use ($categoryType, $categorySlug) {
            Route::get("/master/{$categorySlug}/create", [CsCategoryController::class, 'create'])->defaults('type', $categoryType)->name("master.{$categorySlug}.create");
            Route::post("/master/{$categorySlug}", [CsCategoryController::class, 'store'])->defaults('type', $categoryType)->name("master.{$categorySlug}.store");
        });

        Route::middleware("permission:{$categoryPermission}.view")->group(function () use ($categoryType, $categorySlug) {
            Route::get("/master/{$categorySlug}", [CsCategoryController::class, 'index'])->defaults('type', $categoryType)->name("master.{$categorySlug}.index");
        });

        Route::middleware("permission:{$categoryPermission}.update")->group(function () use ($categoryType, $categorySlug) {
            Route::get("/master/{$categorySlug}/{category}/edit", [CsCategoryController::class, 'edit'])->defaults('type', $categoryType)->whereNumber('category')->name("master.{$categorySlug}.edit");
            Route::put("/master/{$categorySlug}/{category}", [CsCategoryController::class, 'update'])->defaults('type', $categoryType)->whereNumber('category')->name("master.{$categorySlug}.update");
            Route::post("/master/{$categorySlug}/{category}/toggle", [CsCategoryController::class, 'toggleStatus'])->defaults('type', $categoryType)->whereNumber('category')->name("master.{$categorySlug}.toggle");
        });

        Route::middleware("permission:{$categoryPermission}.delete")->group(function () use ($categoryType, $categorySlug) {
            Route::delete("/master/{$categorySlug}/{category}", [CsCategoryController::class, 'destroy'])->defaults('type', $categoryType)->whereNumber('category')->name("master.{$categorySlug}.destroy");
        });
    }

    // Kelola PIC Gudang per Region (ADHOC-120) — halaman TERPISAH dari
    // Manajemen User (keputusan §15.2 no. 6 docs/plan/warehouse/
    // rancangan-teknisi-pic-gudang-cabang.md). Sejak ADHOC-313 punya
    // permission sendiri `warehouse_pic_gudang.*` — dulu numpang `users.update`.
    Route::get('/warehouse/pic-gudang', [WarehousePicGudangController::class, 'index'])
        ->middleware('permission:warehouse_pic_gudang.view')->name('warehouse.pic-gudang.index');
    Route::post('/warehouse/pic-gudang', [WarehousePicGudangController::class, 'store'])
        ->middleware('permission:warehouse_pic_gudang.create')->name('warehouse.pic-gudang.store');
    Route::delete('/warehouse/pic-gudang/{picGudang}', [WarehousePicGudangController::class, 'destroy'])
        ->middleware('permission:warehouse_pic_gudang.delete')->name('warehouse.pic-gudang.destroy');

    // Konteks region global (analisa-ui-ux-warehouse.md §S1) — tanpa permission
    // khusus (gerbangnya scope pop di dalam controller sendiri), bukan bagian
    // halaman mana pun jadi ditaruh sebelum semua halaman gudang.
    Route::post('/warehouse/switch-pop', [WarehouseSwitchPopController::class, 'store'])->name('warehouse.switch-pop');

    // Gudang/Inventory (ADHOC-54) - Static Routes First
    Route::middleware('permission:warehouse.view')->group(function () {
        Route::get('/warehouse', [WarehouseController::class, 'index'])->name('warehouse.index');
        // Pencarian universal (analisa-ui-ux-warehouse.md §S2) — satu kotak di
        // header, cari SN/roll/transfer/surat jalan sekaligus. Reuse
        // warehouse.view, gerbang yang sama dengan Dashboard/Stok/Scan.
        Route::get('/warehouse/search', [WarehouseSearchController::class, 'index'])->name('warehouse.search');
        // Management Stock (koreksi IA, 2026-09-03) — hub stok + titik masuk
        // Receive/Transfer/Issue/Adjustment, reuse permission warehouse.view
        // (cuma VIEW, sama kayak Dashboard) — lihat docblock WarehouseStockController.
        Route::get('/warehouse/stock', [WarehouseStockController::class, 'index'])->name('warehouse.stock.index');
        // Daftar SN per gudang+item (2026-09-07) — dipanggil AJAX dari badge
        // "SERIAL NUMBER" di Kelola Stok, pola sama `available-stock` endpoint
        // Transfer/Issue tapi cuma buat 1 kombinasi pop+item (bukan seluruh
        // gudang), reuse permission warehouse.view (masih cuma VIEW).
        Route::get('/warehouse/stock/serials', [WarehouseStockController::class, 'serials'])->name('warehouse.stock.serials');
        Route::get('/warehouse/stock/rolls', [WarehouseStockController::class, 'rolls'])->name('warehouse.stock.rolls');
        // Scan Barang (2026-09-07, mode "scan-first") — lookup status SN
        // dulu, baru nawarin aksi yang relevan. Cuma VIEW + JSON lookup, gak
        // nulis apa pun ke DB, reuse permission warehouse.view.
        Route::get('/warehouse/scan', [WarehouseScanController::class, 'index'])->name('warehouse.scan.index');
        Route::get('/warehouse/scan/lookup', [WarehouseScanController::class, 'lookup'])->name('warehouse.scan.lookup');
        // Riwayat Mutasi (koreksi IA, 2026-09-03) — satu-satunya cara balik
        // ke Transfer/Issue/Receive show() sebelumnya cuma lewat redirect
        // pas create/konfirmasi; begitu ditinggal, dokumennya "hilang" gak
        // ke-reach lagi (laporan user: list/detail tersembunyi).
        Route::get('/warehouse/history', [WarehouseHistoryController::class, 'index'])->name('warehouse.history.index');
        // Modem Rusak (ADHOC-108) — listing SN DAMAGED/QUARANTINE/SCRAPPED
        // atau condition=used_damaged, read-only, reuse warehouse.view.
        Route::get('/warehouse/damaged', [WarehouseDamagedStockController::class, 'index'])->name('warehouse.damaged.index');

        // Riwayat Pengambilan Alat (ADHOC-88) — view-only, reuse warehouse.view.
        Route::get('/warehouse/retrievals', [WarehouseRetrievalHistoryController::class, 'index'])->name('warehouse.retrievals.index');
    });

    // Rekap Pemakaian Material Lapangan — gerbang TERPISAH dari grup di atas
    // (OR: warehouse.view|warehouse.usage.view) biar `fop` bisa dikasih akses
    // CUMA ke halaman ini lewat permission sempit `warehouse.usage.view`,
    // tanpa ikut kebuka Stok/Scan/History/Damaged/Retrievals yang masih
    // digerbangi `warehouse.view` penuh di atas. Role lama (atasan/pic_gudang/
    // admin_gudang/pop_admin) tetap jalan lewat sisi `warehouse.view` OR ini.
    Route::middleware('permission:warehouse.view|warehouse.usage.view')->group(function () {
        Route::get('/warehouse/usage', [WarehouseUsageController::class, 'index'])->name('warehouse.usage.index');
        Route::get('/warehouse/usage/export', [WarehouseUsageController::class, 'export'])->name('warehouse.usage.export');
    });

    // Barang Terpasang di Infrastruktur — state SAAT INI (SN DEPLOYED +
    // saldo qty/kabel di infra), BUKAN log periode kayak warehouse.usage di
    // atas. Gerbang permission SEMPIT `warehouse.infra_stock.view` SENGAJA
    // TIDAK di-OR dengan `warehouse.view` — role lama yang cuma punya
    // `warehouse.view` (pic_gudang/pop_admin/atasan) TIDAK ikut tembus ke
    // halaman ini. Jangan tambah `network_nodes.*` ke mana pun di jalur ini:
    // tujuan halaman justru Gudang Pusat bisa lihat barangnya TANPA akses
    // Peta Infrastruktur/Master Node (keputusan user 2026-11-05).
    Route::middleware('permission:warehouse.infra_stock.view')->group(function () {
        Route::get('/warehouse/infra-stock', [WarehouseInfraStockController::class, 'index'])->name('warehouse.infra_stock.index');
        Route::get('/warehouse/infra-stock/cari-titik', [WarehouseInfraStockController::class, 'nodeSearch'])->name('warehouse.infra_stock.node-search');
    });

    // Ambang Stok Rendah (2026-09-03) — reuse permission warehouse_adjustment.create,
    // sama aktor yang udah boleh sentuh angka InventoryBalance (Penyesuaian/Opname).
    Route::middleware('permission:warehouse_adjustment.create')->group(function () {
        Route::get('/warehouse/stock/threshold/create', [WarehouseStockController::class, 'createThreshold'])->name('warehouse.stock.threshold.create');
        Route::post('/warehouse/stock/threshold', [WarehouseStockController::class, 'storeThreshold'])->name('warehouse.stock.threshold.store');
    });

    Route::middleware('permission:warehouse_branch_sale.view')->group(function () {
        Route::get('/warehouse/branch-sales', [BranchInventorySaleController::class, 'index'])->name('warehouse.branch-sales.index');
        Route::get('/warehouse/branch-sales/report', [BranchInventorySaleController::class, 'report'])->name('warehouse.branch-sales.report');
        Route::get('/warehouse/branch-sales/report/export', [BranchInventorySaleController::class, 'exportReport'])->name('warehouse.branch-sales.report.export');
    });
    Route::middleware('permission:warehouse_branch_sale.create')->group(function () {
        Route::get('/warehouse/branch-sales/create', [BranchInventorySaleController::class, 'create'])->name('warehouse.branch-sales.create');
        Route::post('/warehouse/branch-sales', [BranchInventorySaleController::class, 'store'])->name('warehouse.branch-sales.store');
    });
    Route::middleware('permission:warehouse_branch_sale.receive')->group(function () {
        Route::post('/warehouse/branch-sales/{sale}/receive', [BranchInventorySaleController::class, 'receive'])->name('warehouse.branch-sales.receive');
    });

    Route::middleware('permission:warehouse_branch_sale.view')->get('/warehouse/branch-sales/{sale}', [BranchInventorySaleController::class, 'show'])->name('warehouse.branch-sales.show');

    // Barang Masuk (RECEIVE) — reuse permission warehouse_transfer.create,
    // lihat docblock WarehouseReceiveController buat alasannya.
    Route::middleware('permission:warehouse_transfer.create')->group(function () {
        Route::get('/warehouse/receive/create', [WarehouseReceiveController::class, 'create'])->name('warehouse.receive.create');
        Route::post('/warehouse/receive', [WarehouseReceiveController::class, 'store'])->name('warehouse.receive.store');
    });

    Route::middleware('permission:warehouse_transfer.create')->group(function () {
        Route::get('/warehouse/transfers/available-stock', [WarehouseTransferController::class, 'availableStock'])->name('warehouse.transfers.available-stock');
        Route::get('/warehouse/transfers/create', [WarehouseTransferController::class, 'create'])->name('warehouse.transfers.create');
        Route::post('/warehouse/transfers', [WarehouseTransferController::class, 'store'])->name('warehouse.transfers.store');
    });

    Route::middleware('permission:warehouse_issue.create')->group(function () {
        Route::get('/warehouse/issues/available-stock', [WarehouseIssueController::class, 'availableStock'])->name('warehouse.issues.available-stock');
        Route::get('/warehouse/issues/create', [WarehouseIssueController::class, 'create'])->name('warehouse.issues.create');
        Route::post('/warehouse/issues', [WarehouseIssueController::class, 'store'])->name('warehouse.issues.store');
    });

    // Gudang/Inventory - Dynamic Routes Last
    Route::middleware('permission:warehouse_transfer.view')->group(function () {
        Route::get('/warehouse/transfers', [WarehouseTransferController::class, 'index'])->name('warehouse.transfers.index');
        Route::get('/warehouse/transfers/pending', [WarehouseTransferController::class, 'pending'])->name('warehouse.transfers.pending');
        Route::get('/warehouse/receive/{reference}', [WarehouseReceiveController::class, 'show'])->name('warehouse.receive.show');
        Route::get('/warehouse/receive/{reference}/rolls/print', [WarehouseRollController::class, 'printBatch'])->name('warehouse.receive.rolls.print');
        Route::get('/warehouse/receive/{reference}/serials/print', [WarehouseSerialController::class, 'printBatch'])->name('warehouse.receive.serials.print');
        Route::get('/warehouse/transfers/{transfer}', [WarehouseTransferController::class, 'show'])->name('warehouse.transfers.show');
        // Surat Jalan (tanpa harga) — reuse permission ini apa adanya, lihat
        // docs/plan/warehouse/rancangan-invoice-surat-jalan-transfer.md §4.2.
        Route::get('/warehouse/transfers/{transfer}/surat-jalan', [WarehouseTransferController::class, 'suratJalan'])->name('warehouse.transfers.surat-jalan');
        Route::get('/warehouse/rolls/{roll}/print', [WarehouseRollController::class, 'print'])->name('warehouse.rolls.print');
        Route::get('/warehouse/serials/{serial}/print', [WarehouseSerialController::class, 'print'])->name('warehouse.serials.print');
    });

    // Invoice (berharga) — root permission TERPISAH dari warehouse_transfer.view
    // di atas, sengaja gak dipegang pop_admin region. Lihat §4.1/§7 keputusan #5
    // rancangan-invoice-surat-jalan-transfer.md.
    Route::middleware('permission:warehouse_transfer_invoice.view')->group(function () {
        Route::get('/warehouse/transfers/{transfer}/invoice', [WarehouseTransferController::class, 'invoice'])->name('warehouse.transfers.invoice');
    });

    Route::middleware('permission:warehouse_transfer.receive')->group(function () {
        Route::post('/warehouse/transfers/{transfer}/receive', [WarehouseTransferController::class, 'receive'])->name('warehouse.transfers.receive');
    });

    Route::middleware('permission:warehouse_issue.view')->group(function () {
        Route::get('/warehouse/issues/{reference}', [WarehouseIssueController::class, 'show'])->name('warehouse.issues.show');
    });

    Route::middleware('permission:warehouse_custody.view')->group(function () {
        Route::get('/warehouse/custody', [WarehouseCustodyController::class, 'index'])->name('warehouse.custody.index');
    });

    Route::middleware('permission:warehouse_traceability.view')->group(function () {
        Route::get('/warehouse/traceability', [WarehouseTraceabilityController::class, 'index'])->name('warehouse.traceability.index');
    });

    Route::middleware('permission:warehouse_adjustment.create')->group(function () {
        // Koreksi Stok satu pintu (spec 2026-10-31) — route statis, wajib di
        // atas route `{custody}/{serial}/{roll}` di bawah.
        Route::get('/warehouse/adjustments', [WarehouseAdjustmentController::class, 'index'])->name('warehouse.adjustments.index');
        Route::get('/warehouse/adjustments/check', [WarehouseAdjustmentController::class, 'createCheck'])->name('warehouse.adjustments.check.create');
        Route::get('/warehouse/adjustments/problem', [WarehouseAdjustmentController::class, 'createProblem'])->name('warehouse.adjustments.problem.create');
        Route::get('/warehouse/adjustments/resolve', WarehouseAdjustmentResolveController::class)->name('warehouse.adjustments.resolve');
        // Tiga GET di bawah tinggal redirect ke pintu baru (bookmark/link
        // lama tetap sampai); POST-nya tetap endpoint simpan yang dipakai.
        Route::get('/warehouse/adjustments/balance/create', [WarehouseAdjustmentController::class, 'createBalance'])->name('warehouse.adjustments.balance.create');
        Route::post('/warehouse/adjustments/balance', [WarehouseAdjustmentController::class, 'storeBalance'])->name('warehouse.adjustments.balance.store');
        // Stock Opname (Fase 2 P1) — reuse permission warehouse_adjustment.create,
        // sama aktor (staf gudang) yang boleh lapor rusak/hilang.
        Route::get('/warehouse/adjustments/opname/create', [WarehouseAdjustmentController::class, 'createOpname'])->name('warehouse.adjustments.opname.create');
        Route::post('/warehouse/adjustments/opname', [WarehouseAdjustmentController::class, 'storeOpname'])->name('warehouse.adjustments.opname.store');
        Route::get('/warehouse/adjustments/opname/unit/create', [WarehouseAdjustmentController::class, 'createUnitOpname'])->name('warehouse.adjustments.unit-opname.create');
        Route::post('/warehouse/adjustments/opname/unit', [WarehouseAdjustmentController::class, 'storeUnitOpname'])->name('warehouse.adjustments.unit-opname.store');
        Route::get('/warehouse/adjustments/custody/{custody}/create', [WarehouseAdjustmentController::class, 'createCustody'])->name('warehouse.adjustments.custody.create');
        Route::post('/warehouse/adjustments/custody/{custody}', [WarehouseAdjustmentController::class, 'storeCustody'])->name('warehouse.adjustments.custody.store');
        Route::get('/warehouse/adjustments/serial/{serial}/create', [WarehouseAdjustmentController::class, 'createSerial'])->name('warehouse.adjustments.serial.create');
        Route::post('/warehouse/adjustments/serial/{serial}', [WarehouseAdjustmentController::class, 'storeSerial'])->name('warehouse.adjustments.serial.store');
        Route::get('/warehouse/adjustments/serial/{serial}/repair', [WarehouseAdjustmentController::class, 'createRepairSerial'])->name('warehouse.adjustments.serial.repair.create');
        Route::post('/warehouse/adjustments/serial/{serial}/repair', [WarehouseAdjustmentController::class, 'storeRepairSerial'])->name('warehouse.adjustments.serial.repair.store');
        Route::get('/warehouse/adjustments/roll/{roll}/create', [WarehouseAdjustmentController::class, 'createRoll'])->name('warehouse.adjustments.roll.create');
        Route::post('/warehouse/adjustments/roll/{roll}', [WarehouseAdjustmentController::class, 'storeRoll'])->name('warehouse.adjustments.roll.store');
    });

    Route::middleware('permission:warehouse_reassign.create')->group(function () {
        // Terima Retur (ADHOC-86) — konfirmasi gudang atas modem hasil DEAC.
        // Static `/warehouse/returns` sebelum yang ber-{serial}.
        Route::get('/warehouse/infrastructure-recoveries', [InfrastructureRecoveryController::class, 'index'])->name('warehouse.infrastructure-recoveries.index');
        Route::get('/warehouse/infrastructure-recoveries/{recovery}', [InfrastructureRecoveryController::class, 'show'])->name('warehouse.infrastructure-recoveries.show');
        Route::post('/warehouse/infrastructure-recoveries/{recovery}', [InfrastructureRecoveryController::class, 'store'])->name('warehouse.infrastructure-recoveries.store');
        Route::get('/warehouse/returns', [WarehouseReturnReceiveController::class, 'index'])->name('warehouse.returns.index');
        // Modem diantar pelanggan tanpa task (ADHOC-88) — static, sebelum {serial}.
        Route::get('/warehouse/returns/from-customer', [WarehouseCustomerReturnController::class, 'create'])->name('warehouse.returns.from-customer.create');
        Route::post('/warehouse/returns/from-customer', [WarehouseCustomerReturnController::class, 'store'])->name('warehouse.returns.from-customer.store');
        Route::get('/warehouse/returns/{serial}/receive', [WarehouseReturnReceiveController::class, 'create'])->name('warehouse.returns.receive.create');
        Route::post('/warehouse/returns/{serial}/receive', [WarehouseReturnReceiveController::class, 'store'])->name('warehouse.returns.receive.store');

        // Tahap 2 (ADHOC-108) — Region kirim retur ke Pusat. Static sebelum {serial}.
        Route::get('/warehouse/returns/dispatch', [WarehouseReturnDispatchController::class, 'index'])->name('warehouse.returns.dispatch.index');
        Route::post('/warehouse/returns/dispatch', [WarehouseReturnDispatchController::class, 'store'])->name('warehouse.returns.dispatch.store');

        // Tahap 3 (ADHOC-108) — Pusat konfirmasi retur dari Region.
        Route::get('/warehouse/returns/pusat', [WarehouseReturnPusatController::class, 'index'])->name('warehouse.returns.pusat.index');
        Route::get('/warehouse/returns/pusat/{serial}', [WarehouseReturnPusatController::class, 'create'])->name('warehouse.returns.pusat.create');
        Route::post('/warehouse/returns/pusat/{serial}', [WarehouseReturnPusatController::class, 'store'])->name('warehouse.returns.pusat.store');

        Route::get('/warehouse/reassign/custody/{custody}/create', [WarehouseReassignController::class, 'createCustody'])->name('warehouse.reassign.custody.create');
        Route::post('/warehouse/reassign/custody/{custody}', [WarehouseReassignController::class, 'storeCustody'])->name('warehouse.reassign.custody.store');
        Route::get('/warehouse/reassign/serial/{serial}/create', [WarehouseReassignController::class, 'createSerial'])->name('warehouse.reassign.serial.create');
        Route::post('/warehouse/reassign/serial/{serial}', [WarehouseReassignController::class, 'storeSerial'])->name('warehouse.reassign.serial.store');
        Route::get('/warehouse/reassign/roll/{roll}/create', [WarehouseReassignController::class, 'createRoll'])->name('warehouse.reassign.roll.create');
        Route::post('/warehouse/reassign/roll/{roll}', [WarehouseReassignController::class, 'storeRoll'])->name('warehouse.reassign.roll.store');

        // "Sudah Dicek" (analisa-gap-kondisi-barang.md rancangan poin 5) —
        // reuse permission warehouse_reassign.create, satu payung sama
        // returnInstalledSerialFromCustomer() yang men-set kondisi awal
        // "belum dicek". Inline toggle di halaman Lacak Barang (pola-3
        // CLAUDE.md, sudah di halaman Detail SN spesifik).
        Route::post('/warehouse/traceability/serial/{serial}/condition-check', [WarehouseTraceabilityController::class, 'checkCondition'])->name('warehouse.traceability.serial.condition-check');
    });

    // Laporan Gudang — agregat periodik (Fase 2 P2)
    Route::middleware('permission:warehouse_report.view')->group(function () {
        Route::get('/warehouse/reports', [WarehouseReportController::class, 'index'])->name('warehouse.reports.index');
        // Download Excel (ADHOC-79) — sama filter periode/Region persis index(),
        // cuma nulis ulang data yang sama ke file, bukan sumber angka baru.
        Route::get('/warehouse/reports/export', [WarehouseReportController::class, 'export'])->name('warehouse.reports.export');
    });

    // Laporan Barang Terjual ke Pelanggan (Ownership Modem Sewa/Beli, Task 9)
    // — sub-feature TERPISAH dari `warehouse_report.view` biar bisa
    // di-toggle sendiri lewat Role Matrix, pola sama `tickets.selesai`.
    Route::middleware('permission:warehouse_report.sold_to_customer.view')->group(function () {
        Route::get('/warehouse/reports/sold-to-customer', [WarehouseReportController::class, 'soldToCustomer'])->name('warehouse.reports.sold-to-customer');
    });

    // Permintaan Stok Region→Pusat (2026-09-03)
    Route::middleware('permission:warehouse_transfer.create')->group(function () {
        Route::get('/warehouse/marketing/receive', [MarketingMerchandiseController::class, 'createReceive'])->name('warehouse.marketing.receive.create');
        Route::post('/warehouse/marketing/receive', [MarketingMerchandiseController::class, 'storeReceive'])->name('warehouse.marketing.receive.store');
    });
    Route::middleware('permission:warehouse_stock_request.view')->get('/warehouse/marketing/export', [MarketingMerchandiseController::class, 'export'])->name('warehouse.marketing.export');
    Route::middleware('permission:warehouse_stock_request.view')->get('/warehouse/marketing', [MarketingMerchandiseController::class, 'index'])->name('warehouse.marketing.index');
    Route::middleware('permission:warehouse_stock_request.create')->group(function () {
        Route::get('/warehouse/marketing/create', [MarketingMerchandiseController::class, 'create'])->name('warehouse.marketing.create');
        Route::post('/warehouse/marketing', [MarketingMerchandiseController::class, 'store'])->name('warehouse.marketing.store');
    });
    Route::middleware('permission:warehouse_stock_request.view')->group(function () {
        Route::get('/warehouse/stock-requests', [WarehouseStockRequestController::class, 'index'])->name('warehouse.stock-requests.index');
    });
    Route::middleware('permission:warehouse_stock_request.create')->group(function () {
        Route::get('/warehouse/stock-requests/create', [WarehouseStockRequestController::class, 'create'])->name('warehouse.stock-requests.create');
        Route::post('/warehouse/stock-requests', [WarehouseStockRequestController::class, 'store'])->name('warehouse.stock-requests.store');
    });
    Route::middleware('permission:warehouse_stock_request.view')->group(function () {
        Route::get('/warehouse/stock-requests/{stockRequest}', [WarehouseStockRequestController::class, 'show'])->name('warehouse.stock-requests.show');
    });
    Route::middleware('permission:warehouse_stock_request.approve')->group(function () {
        // Catat Pengiriman (2026-09-07) — reuse permission approve, aktor
        // sama yang boleh fulfill/reject.
        Route::post('/warehouse/stock-requests/{stockRequest}/deliver', [WarehouseStockRequestController::class, 'deliver'])->name('warehouse.stock-requests.deliver');
        Route::post('/warehouse/stock-requests/{stockRequest}/fulfill', [WarehouseStockRequestController::class, 'fulfill'])->name('warehouse.stock-requests.fulfill');
    });
    Route::middleware('permission:warehouse_stock_request.reject')->group(function () {
        Route::post('/warehouse/stock-requests/{stockRequest}/reject', [WarehouseStockRequestController::class, 'reject'])->name('warehouse.stock-requests.reject');
    });

    // Surat Pengajuan Barang (gap #2 dari 3 feature report 2026-11-05) —
    // barang yang BELUM ada di gudang, beda dari Permintaan Stok Region di
    // atas (yang buat barang YANG SUDAH ada di katalog tapi stoknya kosong).
    // Static routes (create) WAJIB di atas dynamic ({pengajuanBarang}) —
    // kalau kebalik, "/pengajuan-barang/create" ketelen route-model-binding
    // show() (CLAUDE.md "Urutan route: static dulu, dynamic belakangan").
    Route::middleware('permission:warehouse_pengajuan_barang.view')->get('/warehouse/pengajuan-barang', [WarehousePengajuanBarangController::class, 'index'])->name('warehouse.pengajuan-barang.index');
    Route::middleware('permission:warehouse_pengajuan_barang.create')->group(function () {
        Route::get('/warehouse/pengajuan-barang/create', [WarehousePengajuanBarangController::class, 'create'])->name('warehouse.pengajuan-barang.create');
        Route::post('/warehouse/pengajuan-barang', [WarehousePengajuanBarangController::class, 'store'])->name('warehouse.pengajuan-barang.store');
    });
    Route::middleware('permission:warehouse_pengajuan_barang.view')->group(function () {
        Route::get('/warehouse/pengajuan-barang/{pengajuanBarang}', [WarehousePengajuanBarangController::class, 'show'])->name('warehouse.pengajuan-barang.show');
        Route::get('/warehouse/pengajuan-barang/{pengajuanBarang}/pdf', [WarehousePengajuanBarangController::class, 'pdf'])->name('warehouse.pengajuan-barang.pdf');
    });
    Route::middleware('permission:warehouse_pengajuan_barang.approve')->group(function () {
        Route::post('/warehouse/pengajuan-barang/{pengajuanBarang}/approve', [WarehousePengajuanBarangController::class, 'approve'])->name('warehouse.pengajuan-barang.approve');
    });
    Route::middleware('permission:warehouse_pengajuan_barang.reject')->group(function () {
        Route::post('/warehouse/pengajuan-barang/{pengajuanBarang}/reject', [WarehousePengajuanBarangController::class, 'reject'])->name('warehouse.pengajuan-barang.reject');
    });
    Route::middleware('permission:warehouse_stock_request.cancel')->group(function () {
        Route::post('/warehouse/stock-requests/{stockRequest}/cancel', [WarehouseStockRequestController::class, 'cancel'])->name('warehouse.stock-requests.cancel');
    });

    // Paket Internet Management - Static Routes First
    Route::middleware('permission:packages.create|packages.update')->group(function () {
        Route::get('/master/paket/create', [InternetPackageController::class, 'create'])->name('master.paket.create');
        Route::post('/master/paket', [InternetPackageController::class, 'store'])->name('master.paket.store');
        // Dipanggil AJAX dari modal "Tambah Kategori" di form paket — lihat
        // PackageCategoryController::quickStore().
        Route::post('/master/paket/categories', [PackageCategoryController::class, 'quickStore'])->name('master.paket.categories.store');
        // Dipanggil AJAX dari modal "Tambah Group" — lihat
        // PackageGroupController::quickStore().
        Route::post('/master/paket/groups', [PackageGroupController::class, 'quickStore'])->name('master.paket.groups.store');
    });

    Route::middleware('permission:packages.view')->group(function () {
        Route::get('/master/paket', [InternetPackageController::class, 'index'])->name('master.paket.index');
        Route::get('/master/package-categories', [PackageCategoryController::class, 'index'])->name('master.package-categories.index');
    });

    // Halaman CRUD tersendiri (BUKAN modal quick-create di atas) — admin
    // atur SEMUA kategori, termasuk `installation_fee_approval_role_id`
    // (dinamis, lihat PackageCategoryController). Static route, aman gak
    // nabrak dynamic {internetPackage} di bawah karena prefix path beda
    // ("package-categories"). Create/edit/update/destroy SATU permission
    // (`packages.update`) — kategori bukan resource sensitif terpisah.
    Route::middleware('permission:packages.update')->group(function () {
        Route::get('/master/package-categories/create', [PackageCategoryController::class, 'create'])->name('master.package-categories.create');
        Route::post('/master/package-categories', [PackageCategoryController::class, 'store'])->name('master.package-categories.store');
        Route::get('/master/package-categories/{package_category}/edit', [PackageCategoryController::class, 'edit'])->name('master.package-categories.edit');
        Route::put('/master/package-categories/{package_category}', [PackageCategoryController::class, 'update'])->name('master.package-categories.update');
        Route::delete('/master/package-categories/{package_category}', [PackageCategoryController::class, 'destroy'])->name('master.package-categories.destroy');
    });

    // Paket Internet Management - Dynamic Routes Last
    Route::middleware('permission:packages.create|packages.update')->group(function () {
        Route::get('/master/paket/{paket}/edit', [InternetPackageController::class, 'edit'])->name('master.paket.edit');
        Route::put('/master/paket/{paket}', [InternetPackageController::class, 'update'])->name('master.paket.update');
        Route::post('/master/paket/{paket}/toggle', [InternetPackageController::class, 'toggleStatus'])->name('master.paket.toggle');
    });

    Route::middleware('permission:packages.delete')->group(function () {
        Route::delete('/master/paket/{paket}', [InternetPackageController::class, 'destroy'])->name('master.paket.destroy');
    });

    Route::middleware('permission:sla_timeline.view')->group(function () {
        Route::get('/master/sla-timeline', [SlaTimelineController::class, 'index'])->name('master.sla-timeline.index');
    });

    Route::middleware('permission:sla_timeline.update')->group(function () {
        Route::put('/master/sla-timeline/{paket}', [SlaTimelineController::class, 'update'])->name('master.sla-timeline.update');
    });

    Route::middleware('permission:customers.detail.survey.view|customers.detail.survey.update')->group(function () {
        Route::get('/surveys/queue', [CustomerSurveyController::class, 'index'])->name('surveys.queue');
        Route::get('/customers/{customer}/survey/report', [CustomerSurveyController::class, 'report'])->name('customers.survey.report');
        Route::post('/customers/{customer}/survey/start', [CustomerSurveyController::class, 'start'])->name('customers.survey.start');
        Route::post('/customers/{customer}/survey', [CustomerSurveyController::class, 'store'])->name('customers.survey.store');
        Route::put('/customers/{customer}/survey/identity', [CustomerSurveyController::class, 'updateIdentity'])->name('customers.survey.update-identity');
    });

    Route::middleware('permission:customers.detail.survey.reject')->group(function () {
        Route::post('/customers/{customer}/survey/cancel', [CustomerSurveyController::class, 'cancel'])->name('customers.survey.cancel');
    });

    Route::middleware('permission:customers.update')->group(function () {
        Route::post('/customers/{customer}/assign-survey', [CustomerController::class, 'assignSurvey'])->name('customers.assign-survey');
    });

    Route::middleware('permission:customers.detail.installation.view|customers.detail.installation.update')->group(function () {
        Route::get('/verifications/queue', [CustomerVerificationController::class, 'index'])->name('verifications.queue');
        Route::get('/verifications/{customer}/row', [CustomerVerificationController::class, 'row'])->name('verifications.row');
        Route::get('/customers/{customer}/installation/report', [CustomerInstallationController::class, 'report'])->name('customers.installation.report');
        Route::post('/customers/{customer}/installation/start', [CustomerInstallationController::class, 'start'])->name('customers.installation.start');
        Route::post('/customers/{customer}/installation', [CustomerInstallationController::class, 'store'])->name('customers.installation.store');
        Route::post('/customers/{customer}/installation/pemasangan', [CustomerInstallationController::class, 'storePemasangan'])->middleware(ResolveStagedUploads::class)->name('customers.installation.pemasangan');
        Route::post('/customers/{customer}/installation/speedtest', [CustomerInstallationController::class, 'storeSpeedtest'])->middleware(ResolveStagedUploads::class)->name('customers.installation.speedtest');
        Route::post('/customers/{customer}/installation/additional-devices', [CustomerInstallationAdditionalDeviceController::class, 'store'])->name('customers.installation.additional-devices.store');
        Route::put('/customers/{customer}/installation/identity', [CustomerInstallationController::class, 'updateIdentity'])->name('customers.installation.update-identity');
        Route::put('/customers/{customer}/installation/package', [CustomerInstallationController::class, 'updatePackage'])->name('customers.installation.update-package');
        Route::put('/customers/{customer}/installation/survey', [CustomerInstallationController::class, 'updateSurveyData'])->name('customers.installation.update-survey');
        Route::put('/customers/{customer}/installation/photos', [CustomerInstallationController::class, 'updatePhotos'])->name('customers.installation.update-photos');
        Route::post('/customers/{customer}/test-report', [CustomerTestReportController::class, 'store'])->name('customers.test-report.store');
    });

    Route::middleware('permission:customers.detail.installation.reject')->group(function () {
        Route::post('/customers/{customer}/installation/cancel', [CustomerInstallationController::class, 'cancel'])->name('customers.installation.cancel');
    });

    Route::middleware('permission:customers.detail.installation.validate')->group(function () {
        Route::get('/verifications/{customer}/admin', [CustomerVerificationController::class, 'showAdmin'])->name('customers.verification.admin');
        Route::post('/verifications/{customer}/process-to-team', [CustomerVerificationController::class, 'processToTeam'])->name('customers.verification.process-to-team');
        Route::post('/verifications/{customer}/final', [CustomerVerificationController::class, 'finalVerify'])->name('customers.verification.final');
        Route::post('/verifications/{customer}/revisi', [CustomerVerificationController::class, 'revisi'])->name('customers.verification.revisi');
        Route::post('/verifications/{customer}/reject', [CustomerVerificationController::class, 'reject'])->name('customers.verification.reject');
        // Edit cepat dari layar Verifikasi Survey/Pemasangan/Validasi Admin
        // (bug 2026-09-30) — Data Diri, Paket Internet, Data Survey. Guard
        // status per aksi ada di controller (CustomerVerificationController::
        // EDITABLE_STAGES), middleware di sini cuma permission dasarnya.
        Route::put('/verifications/{customer}/identity', [CustomerVerificationController::class, 'updateIdentity'])->name('customers.verification.update-identity');
        Route::put('/verifications/{customer}/package', [CustomerVerificationController::class, 'updatePackage'])->name('customers.verification.update-package');
        Route::put('/verifications/{customer}/survey-data', [CustomerVerificationController::class, 'updateSurveyData'])->name('customers.verification.update-survey-data');
        // Data Pemasangan + Data Pengujian — cuma tahap Validasi Admin
        // (CustomerVerificationController::DEVICE_EDIT_STAGES), permintaan
        // lanjutan user 2026-09-30.
        Route::put('/verifications/{customer}/installation-data', [CustomerVerificationController::class, 'updateInstallationData'])->name('customers.verification.update-installation-data');
        Route::put('/verifications/{customer}/test-report', [CustomerVerificationController::class, 'updateTestReport'])->name('customers.verification.update-test-report');
        Route::post('/customers/{customer}/restore-from-failed', [CustomerController::class, 'restoreFromFailed'])->name('customers.restore-from-failed');
        Route::post('/customers/{customer}/reactivate', [CustomerController::class, 'reactivate'])->name('customers.reactivate');
        Route::get('/customers/{customer}/network-assignment', [CustomerNetworkAssignmentController::class, 'data'])->name('customers.network-assignment.data');
        Route::put('/customers/{customer}/network-assignment', [CustomerNetworkAssignmentController::class, 'update'])->name('customers.network-assignment.update');
    });

    Route::middleware('permission:customers.detail.devices.create|customers.detail.devices.update')->group(function () {
        Route::post('/customers/{customer}/device', [CustomerDeviceController::class, 'store'])->name('customers.device.store');
    });

    Route::middleware('permission:customers.detail.devices.create|customers.detail.devices.update')->group(function () {
        Route::post('/customers/{customer}/additional-device', [CustomerAdditionalDeviceController::class, 'store'])->name('customers.additional-device.store');
        Route::delete('/customers/{customer}/additional-device/{additionalDevice}', [CustomerAdditionalDeviceController::class, 'destroy'])->name('customers.additional-device.destroy');
    });

    Route::middleware('permission:customers.detail.packages.change')->group(function () {
        Route::get('/customers/{customer}/package/preview', [CustomerPackageController::class, 'preview'])->name('customers.package.preview');
        Route::put('/customers/{customer}/package', [CustomerPackageController::class, 'update'])->name('customers.package.update');
    });

    Route::middleware('permission:customers.detail.documents.upload')->group(function () {
        Route::post('/customers/{customer}/documents', [CustomerDocumentController::class, 'store'])->name('customers.documents.store');
    });

    Route::middleware('permission:customers.detail.documents.view')->group(function () {
        Route::get('/customer-documents/{document}', [CustomerDocumentController::class, 'show'])->name('customers.documents.show');
    });

    // Reports Management
    Route::middleware('permission:reports.view')->group(function () {
        Route::get('/reports/customers', [CustomerReportController::class, 'index'])->name('reports.customers.index');
        Route::get('/reports/customers/export', [CustomerReportController::class, 'export'])->name('reports.customers.export');
        Route::get('/reports/customers/export-xlsx', [CustomerReportController::class, 'exportXlsx'])->name('reports.customers.export-xlsx');
        Route::get('/reports/invoices', [InvoiceReportController::class, 'index'])->name('reports.invoices.index');
        Route::get('/reports/invoices/export', [InvoiceReportController::class, 'export'])->name('reports.invoices.export');
        Route::get('/reports/invoices/export-xlsx', [InvoiceReportController::class, 'exportXlsx'])->name('reports.invoices.export-xlsx');
        Route::get('/reports/payments', [PaymentReportController::class, 'index'])->name('reports.payments.index');
        Route::get('/reports/payments/export', [PaymentReportController::class, 'export'])->name('reports.payments.export');
        Route::get('/reports/payments/export-xlsx', [PaymentReportController::class, 'exportXlsx'])->name('reports.payments.export-xlsx');
        Route::get('/reports/imports', [ImportReportController::class, 'index'])->name('reports.imports.index');
        Route::get('/reports/imports/{batch}', [ImportReportController::class, 'show'])->name('reports.imports.show');
        Route::get('/reports/imports/{batch}/export', [ImportReportController::class, 'export'])->name('reports.imports.export');
    });

    // Laporan Bulanan Admin Collector (ADHOC-90) — permission feature sendiri,
    // bukan numpang reports.view (aturan: tiap halaman punya permission sendiri).
    Route::middleware('permission:collector_report.view')->group(function () {
        Route::get('/reports/collector-monthly', [CollectorMonthlyReportController::class, 'index'])->name('reports.collector-monthly.index');
        // Rincian per sel (drill-down) — dipanggil modal via fetch, permission
        // sama dengan halaman induknya, bukan izin baru.
        Route::get('/reports/collector-monthly/detail', [CollectorMonthlyReportController::class, 'detail'])->name('reports.collector-monthly.detail');
    });
    Route::middleware('permission:collector_report.export')->group(function () {
        Route::get('/reports/collector-monthly/export', [CollectorMonthlyReportController::class, 'export'])->name('reports.collector-monthly.export');
        Route::get('/reports/collector-monthly/detail/export', [CollectorMonthlyReportController::class, 'detailExport'])->name('reports.collector-monthly.detail-export');
    });
    // Dashboard Laporan CS (template Report-CS 2026.xlsx) — permission sendiri,
    // bukan numpang reports.view: role CS butuh halaman ini tanpa laporan
    // keuangan (Tagihan/Pembayaran) yang ada di balik reports.view.
    Route::middleware('permission:cs_report.view')->group(function () {
        Route::get('/reports/cs', [CsReportController::class, 'index'])->name('reports.cs.index');
    });
    Route::middleware('permission:cs_report.export')->group(function () {
        Route::get('/reports/cs/export', [CsReportController::class, 'export'])->name('reports.cs.export');
    });
    Route::middleware('permission:cs_report.update')->group(function () {
        Route::put('/reports/cs/cancel-category/{customer}', [CsReportController::class, 'updateCancelCategory'])
            ->whereNumber('customer')->name('reports.cs.cancel-category');
    });
    // Laporan Bayar Kolektor (tabel "Bayar Wifi Cash" per kolektor) — halaman
    // lain dari Laporan Bulanan Admin di atas, jadi permission sendiri juga.
    Route::middleware('permission:collector_payment_report.view')->group(function () {
        Route::get('/reports/collector-payments', [CollectorPaymentReportController::class, 'index'])->name('reports.collector-payments.index');
    });
    Route::middleware('permission:collector_payment_report.export')->group(function () {
        Route::get('/reports/collector-payments/export', [CollectorPaymentReportController::class, 'export'])->name('reports.collector-payments.export');
    });
    // Rekonsiliasi "SN Terjual Belum Ditagih" (rancangan 2026-10-31 §5) —
    // feature sendiri (K1: owner/atasan/admin), bukan numpang reports.view.
    Route::middleware('permission:modem_sale_reconciliation.view')->group(function () {
        Route::get('/reports/modem-sale-reconciliation', [ModemSaleReconciliationController::class, 'index'])->name('reports.modem-sale-reconciliation.index');
    });
    Route::middleware('permission:modem_sale_reconciliation.export')->group(function () {
        Route::get('/reports/modem-sale-reconciliation/export', [ModemSaleReconciliationController::class, 'export'])->name('reports.modem-sale-reconciliation.export');
    });
    // Tutup/buka ulang periode manual DIHAPUS: tutup buku otomatis saat bulan
    // berganti (`billing:close-period` + BookPeriod) dan kuncinya permanen.

    // ── FOP Dashboard ────────────────────────────────────────────

    Route::middleware('permission:task.view.all')->group(function () {
        Route::get('/fop', [FopDashboardController::class, 'index'])->name('fop.dashboard');
        Route::get('/fop/dashboard/panels', [FopDashboardController::class, 'panels'])->name('fop.dashboard.panels');
        Route::get('/api/fop/pipeline', [FopDashboardController::class, 'pipeline'])->name('fop.pipeline');
    });

    // ── Master Kabel (ADHOC-326) ── statis (create/search) SEBELUM `{cable}`.
    Route::middleware('permission:network_cables.create')->group(function () {
        Route::get('/network/cables/create', [InfrastructureCableController::class, 'create'])->name('network.cables.create');
        Route::post('/network/cables', [InfrastructureCableController::class, 'store'])->name('network.cables.store');
    });
    Route::middleware('permission:network_cables.view')->group(function () {
        Route::get('/network/cables', [InfrastructureCableController::class, 'index'])->name('network.cables.index');
        Route::get('/network/cables/search', [InfrastructureCableController::class, 'search'])->name('network.cables.search');
        Route::get('/network/cables/{cable}', [InfrastructureCableController::class, 'show'])->whereNumber('cable')->name('network.cables.show');
    });
    Route::middleware('permission:network_cables.update')->group(function () {
        Route::get('/network/cables/{cable}/edit', [InfrastructureCableController::class, 'edit'])->whereNumber('cable')->name('network.cables.edit');
        Route::put('/network/cables/{cable}', [InfrastructureCableController::class, 'update'])->whereNumber('cable')->name('network.cables.update');
        Route::patch('/network/cables/{cable}/status', [InfrastructureCableController::class, 'updateStatus'])->whereNumber('cable')->name('network.cables.status');
    });

    Route::middleware('permission:network_nodes.view')->group(function () {
        Route::get('/network/peta', [InfrastructureMapController::class, 'index'])->name('network.map.index');
        Route::get('/network/peta/ekspor', [InfrastructureMapController::class, 'export'])->name('network.map.export');
        Route::get('/network/peta/pelanggan/{customer}', [InfrastructureMapController::class, 'customerOnt'])->whereNumber('customer')->name('network.map.ont');
        Route::get('/network/peta/cari', [InfrastructureMapController::class, 'search'])->name('network.map.search');
        Route::get('/network/peta/node/{node}/port', [InfrastructureMapController::class, 'ports'])->name('network.map.ports');
        Route::get('/network/peta/node/{node}/anak', [InfrastructureMapController::class, 'children'])->name('network.map.children');
        Route::get('/network/peta/node/{node}/anak-semua', [InfrastructureMapController::class, 'childrenBatch'])->name('network.map.children-batch');
        Route::get('/network/nodes', [NetworkNodeController::class, 'index'])->name('network.nodes.index');
        Route::get('/network/pops/{pop}/panel', [NetworkNodeController::class, 'popPanel'])->name('network.pops.panel');
        // Statis SEBELUM `{node}` — kalau tidak, "pon-search" ditelan route model binding.
        Route::get('/network/nodes/pon-search', [NetworkNodeController::class, 'ponSearch'])->name('network.nodes.pon-search');
        Route::get('/network/nodes/search', [NetworkNodeController::class, 'search'])->name('network.nodes.search');
        Route::get('/network/nodes/{node}', [NetworkNodeController::class, 'show'])->name('network.nodes.show');
        Route::get('/network/nodes/{node}/children', [NetworkNodeController::class, 'children'])->name('network.nodes.children');
        Route::get('/network/nodes/{node}/panel', [NetworkNodeController::class, 'panel'])->name('network.nodes.panel');
        Route::get('/network/nodes/{node}/inspector', [NetworkNodeController::class, 'inspector'])->name('network.nodes.inspector');
        Route::get('/network/nodes/{node}/pon-options', [NetworkNodeController::class, 'ponOptions'])->name('network.nodes.pon-options');
        Route::get('/network/nodes/{node}/registrasi-aset', [InfraAssetRegistrationController::class, 'create'])->name('network.nodes.register-asset.create');
        Route::post('/network/nodes/{node}/seen', [NetworkNodeController::class, 'markSeen'])->name('network.nodes.seen');
        Route::get('/network/infrastructure-slots/{slot}', [InfrastructurePositionController::class, 'showSlot'])->name('network.infrastructure-slots.show');
        Route::get('/network/infrastructure-ports/{port}', [InfrastructurePositionController::class, 'showPort'])->name('network.infrastructure-ports.show');
    });
    Route::middleware('permission:network_nodes.create')->group(function () {
        Route::post('/network/nodes', [NetworkNodeController::class, 'store'])->name('network.nodes.store');
    });
    Route::middleware('permission:network_nodes.update')->group(function () {
        Route::patch('/network/nodes/{node}', [NetworkNodeController::class, 'update'])->name('network.nodes.update');
        Route::patch('/network/nodes/{node}/move', [NetworkNodeController::class, 'move'])->name('network.nodes.move');
        Route::post('/network/nodes/{node}/ports', [NetworkNodeController::class, 'addPorts'])->name('network.nodes.ports.add');
        Route::put('/network/node-ports/{port}', [NetworkNodeController::class, 'updatePort'])->name('network.node-ports.update');
        Route::post('/network/node-ports/{port}/assign-node', [NetworkNodeController::class, 'assignNodePort'])->name('network.node-ports.assign-node');
        Route::post('/network/node-ports/{port}/assign-customer', [NetworkNodeController::class, 'assignCustomerPort'])->name('network.node-ports.assign-customer');
        Route::patch('/network/nodes/{node}/capacity', [InfrastructurePositionController::class, 'updateDeviceCapacity'])->name('network.nodes.capacity');
        Route::patch('/network/infrastructure-positions/{position}', [InfrastructurePositionController::class, 'updatePosition'])->name('network.infrastructure-positions.update');
        Route::patch('/network/infrastructure-slots/{slot}/capacity', [InfrastructurePositionController::class, 'updateSlotCapacity'])->name('network.infrastructure-slots.capacity');
        Route::patch('/network/infrastructure-ports/{port}/capacity', [InfrastructurePortController::class, 'updateCapacity'])->name('network.infrastructure-ports.capacity');
        Route::get('/network/nodes/{node}/generate-structure', [GenerateInfrastructureStructureController::class, 'create'])->name('network.nodes.generate-structure.create');
        Route::post('/network/nodes/{node}/generate-structure', [GenerateInfrastructureStructureController::class, 'store'])->name('network.nodes.generate-structure.store');
        Route::post('/network/nodes/{node}/infrastructure-slots', [InfrastructurePositionController::class, 'storeSlot'])->name('network.nodes.infrastructure-slots.store');
        Route::post('/network/infrastructure-slots/{slot}/ports', [InfrastructurePositionController::class, 'storePort'])->name('network.infrastructure-slots.ports.store');
        Route::post('/network/infrastructure-ports/{port}/connections', [InfrastructurePositionController::class, 'connect'])->name('network.infrastructure-ports.connections.store');
        Route::post('/network/infrastructure-connections/{connection}/verify', [InfrastructurePositionController::class, 'verifyConnection'])->name('network.infrastructure-connections.verify');
        Route::post('/network/infrastructure-connections/{connection}/release', [InfrastructurePositionController::class, 'releaseConnection'])->name('network.infrastructure-connections.release');
    });
    Route::middleware('permission:network_nodes.delete')->group(function () {
        Route::delete('/network/nodes/{node}', [NetworkNodeController::class, 'destroy'])->name('network.nodes.destroy');
    });
    Route::middleware('permission:network_nodes.register_infra')->group(function () {
        Route::post('/network/nodes/{node}/registrasi-aset', [InfraAssetRegistrationController::class, 'store'])->name('network.nodes.register-asset.store');
    });

    // Dashboard Analitik FOP — agregat lintas periode, permission SENDIRI
    // (bukan task.view.all di atas, itu operasional harian, beda audiens).
    Route::middleware('permission:fop_analytics.view')->group(function () {
        Route::get('/fop/analitik', [FopAnalyticsController::class, 'index'])->name('fop.analytics');
        Route::get('/fop/analitik/rincian', [FopAnalyticsController::class, 'drilldown'])->name('fop.analytics.drilldown');
    });

    // ── Task Management ──────────────────────────────────────────

    // FOP: utility API — cek konflik jadwal (form edit task) & cari pelanggan (modal /fop-tasks)
    Route::middleware('permission:task.lookup')->group(function () {
        Route::match(['get', 'post'], '/api/tasks/check-conflict', [TaskController::class, 'checkConflict'])->name('tasks.check-conflict');
        Route::get('/api/tasks/search-customers', [TaskController::class, 'searchCustomers'])->name('tasks.search-customers');
    });

    // FOP: Edit, cancel task
    Route::middleware('permission:task.manage')->group(function () {
        Route::get('/tasks/{task}/edit', [TaskController::class, 'edit'])->name('tasks.edit');
        Route::put('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    });

    Route::middleware('permission:task.manage|task.assign.team')->group(function () {
        Route::patch('/tasks/{task}/team', [TaskTeamController::class, 'update'])->name('tasks.team.update');
    });

    Route::middleware('permission:task.cancel')->group(function () {
        Route::post('/tasks/{task}/cancel', [TaskController::class, 'cancel'])->name('tasks.cancel');
    });

    // Task detail — FOP (view.all) atau Teknisi (view.own + member)
    Route::middleware('permission:task.view.all|task.view.own')->group(function () {
        Route::get('/tasks/{task}/status-panel', [TaskController::class, 'statusPanel'])->name('tasks.status-panel');
        Route::get('/tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
        // ADHOC-336: PDF Jejak Pekerjaan (aturan lihat = timeline Detail Task).
        Route::get('/tasks/{task}/jejak/pdf', [TaskController::class, 'workTrailPdf'])->name('tasks.work-trail.pdf');
    });

    // FOP: Review actions
    Route::middleware('permission:task.view.all')->group(function () {
        Route::post('/tasks/{task}/review', [TaskController::class, 'review'])->name('tasks.review');
        Route::post('/tasks/{task}/fop-reject', [TaskController::class, 'reject'])->name('tasks.fop-reject');
        Route::post('/tasks/{task}/fop-pending', [TaskController::class, 'pending'])->name('tasks.fop-pending');
    });

    // Teknisi: Dashboard task sendiri
    Route::middleware('permission:task.view.own')->group(function () {
        Route::get('/tasks-saya', [TaskController::class, 'indexOwn'])->name('tasks.own');
        // Endpoint partial HTML — digunakan Echo listener untuk inject task card baru tanpa reload
        Route::get('/tasks-saya/partial/{task}', [TaskController::class, 'cardPartial'])->name('tasks.own.card-partial');
        // Arsip task yang sudah diselesaikan teknisi login — static path, taruh
        // sebelum {task} dinamis di route lain biar gak ketelan.
        Route::get('/tasks-saya/riwayat', [TaskController::class, 'historyOwn'])->name('tasks.own.history');
    });

    // Teknisi: Transisi status (Authorisasi ditangani di Controller menggunakan TaskPolicy)
    Route::post('/tasks/{task}/start', [TaskStatusController::class, 'start'])->name('tasks.start');

    Route::post('/tasks/{task}/complete', [TaskStatusController::class, 'complete'])->name('tasks.complete');

    // Maintenance Report
    Route::get('/tasks/{task}/maintenance-report', [TaskMaintenanceController::class, 'report'])->name('tasks.maintenance.report');
    Route::post('/tasks/{task}/maintenance-report', [TaskMaintenanceController::class, 'store'])->middleware(ResolveStagedUploads::class)->name('tasks.maintenance.store');
    Route::get('/tasks/{task}/infrastructure/location-options', [InfrastructureLocationOptionsController::class, 'taskOptions'])->name('tasks.infrastructure.location-options');
    Route::get('/tasks/{task}/infrastructure/location-assets', [InfrastructureLocationOptionsController::class, 'taskAssets'])->name('tasks.infrastructure.location-assets');
    Route::get('/tasks/{task}/infrastructure/location-search', [InfrastructureLocationOptionsController::class, 'taskSearch'])->name('tasks.infrastructure.location-search');
    Route::get('/tasks/{task}/infrastructure/material-sources', [InfrastructureLocationOptionsController::class, 'taskMaterialSources'])->name('tasks.infrastructure.material-sources');

    // Laporan Ambil Modem (DEAC) — form khusus, ADHOC-86.
    Route::get('/tasks/{task}/device-retrieval-report', [TaskDeviceRetrievalController::class, 'report'])->name('tasks.device-retrieval.report');
    Route::post('/tasks/{task}/device-retrieval-report', [TaskDeviceRetrievalController::class, 'store'])->name('tasks.device-retrieval.store');

    // Verifikasi Biaya C-REQ (CS/helpdesk) — pola sama persis
    // customer-registration-verifications: approve & reject permission
    // TERPISAH dari view. docs/plan/task-teknisi/rancangan-biaya-creq-verifikasi-cs.md
    Route::middleware('permission:creq_billing_verification.view')->group(function () {
        Route::get('/tasks-creq-billing', [TaskCreqBillingController::class, 'index'])->name('tasks.creq-billing.index');
        Route::get('/tasks-creq-billing/{task}', [TaskCreqBillingController::class, 'show'])->name('tasks.creq-billing.show');
    });
    Route::middleware('permission:creq_billing_verification.approve')->group(function () {
        Route::put('/tasks-creq-billing/{task}/approve', [TaskCreqBillingController::class, 'approve'])->name('tasks.creq-billing.approve');
    });
    Route::middleware('permission:creq_billing_verification.reject')->group(function () {
        Route::put('/tasks-creq-billing/{task}/reject', [TaskCreqBillingController::class, 'reject'])->name('tasks.creq-billing.reject');
    });

    // Review Penarikan Alat — laporan DEAC gagal diputuskan FOP (approve =
    // dibebaskan, tolak = deact diulang lewat task baru); CS/BD lihat +
    // komentar. Prefix /fop/ supaya menu grup Penjadwalan Teknis ikut aktif.
    // docs/plan/warehouse/analisa-review-penarikan-deac.md
    Route::middleware('permission:device_retrieval_review.view')->group(function () {
        Route::get('/fop/device-retrieval-reviews', [DeviceRetrievalReviewController::class, 'index'])->name('device-retrieval-reviews.index');
        Route::get('/fop/device-retrieval-reviews/{customer}', [DeviceRetrievalReviewController::class, 'show'])->name('device-retrieval-reviews.show');
    });
    Route::middleware('permission:device_retrieval_review.review')->group(function () {
        Route::post('/fop/device-retrieval-reviews/retrievals/{retrieval}/approve', [DeviceRetrievalReviewController::class, 'approve'])->name('device-retrieval-reviews.approve');
        Route::post('/fop/device-retrieval-reviews/retrievals/{retrieval}/reject', [DeviceRetrievalReviewController::class, 'reject'])->name('device-retrieval-reviews.reject');
    });
    Route::middleware('permission:device_retrieval_review.comment')->group(function () {
        Route::post('/fop/device-retrieval-reviews/retrievals/{retrieval}/comments', [DeviceRetrievalReviewController::class, 'comment'])->name('device-retrieval-reviews.comment');
    });

    // Foto kondisi alat (laporan DEAC & modem diantar pelanggan) — disk
    // PRIVAT, otorisasi di controller (permission + Region scope), pola
    // TicketController::download(). Jangan ganti dengan URL /storage publik.
    Route::get('/device-retrievals/{retrieval}/photo', [DeviceRetrievalPhotoController::class, 'retrieval'])->name('device-retrievals.photo');
    Route::get('/device-retrieval-logs/{log}/photo', [DeviceRetrievalPhotoController::class, 'log'])->name('device-retrieval-logs.photo');

    Route::middleware('permission:task.execute')->group(function () {
        // Lapor Nanti — status sendiri (lapor_nanti), BUKAN pending. Lihat TaskStatus::LAPOR_NANTI.
        Route::post('/tasks/{task}/lapor-nanti', [TaskStatusController::class, 'reportLater'])->name('tasks.report-later');
        // Pending top-level (reschedule penuh) — beda dari tasks.report-later (Lapor Nanti) & tasks.fop-pending (FOP-side).
        Route::post('/tasks/{task}/reschedule', [TaskController::class, 'reschedule'])->name('tasks.reschedule');
    });

    // FOP: Task FOP (Custom)
    Route::middleware('permission:fop_tasks.view')->group(function () {
        Route::get('/fop-tasks', [FopTaskController::class, 'index'])->name('fop-tasks.index');
        Route::get('/fop-tasks/history', [FopTaskController::class, 'history'])->name('fop-tasks.history');
        Route::get('/fop-tasks/history/{fop_task}', [FopTaskController::class, 'showHistory'])->name('fop-tasks.history.show');
        // ADHOC-336: PDF jejak satu task = isi halaman Riwayat itu sendiri.
        Route::get('/fop-tasks/history/{fop_task}/pdf', [FopTaskController::class, 'historyPdf'])->name('fop-tasks.history.pdf');
        Route::get('/fop-tasks/technicians-availability', [FopTaskController::class, 'techniciansAvailability'])->name('fop-tasks.technicians-availability');
        Route::get('/fop-tasks/switch-targets', [FopTaskController::class, 'switchTargets'])->name('fop-tasks.switch-targets');
        Route::get('/fop-tasks/infrastructure-scope-options', [InfrastructureLocationOptionsController::class, 'scopeOptions'])->name('fop-tasks.infrastructure-scope-options');
        Route::get('/fop-tasks/infrastructure-scope-search', [InfrastructureLocationOptionsController::class, 'scopeSearch'])->name('fop-tasks.infrastructure-scope-search');
        Route::get('/fop-tasks/{fop_task}/row', [FopTaskController::class, 'row'])->name('fop-tasks.row');
        Route::get('/fop-tasks/{fop_task}/available-teams', [FopTaskController::class, 'availableTeams'])->name('fop-tasks.available-teams');
    });
    Route::middleware('permission:fop_tasks.create')->group(function () {
        Route::post('/fop-tasks', [FopTaskController::class, 'store'])->name('fop-tasks.store');
    });
    Route::middleware('permission:fop_tasks.update')->group(function () {
        Route::put('/fop-tasks/{fop_task}', [FopTaskController::class, 'update'])->name('fop-tasks.update');
        Route::post('/fop-tasks/{fop_task}/assign-to-team', [FopTaskController::class, 'assignToTeam'])->name('fop-tasks.assign-to-team');
        Route::post('/fop-tasks/switch-technician', [FopTaskController::class, 'switchTechnician'])->name('fop-tasks.switch-technician');
        Route::post('/fop-tasks/bulk-assign-team', [FopTaskController::class, 'bulkAssignTeam'])->name('fop-tasks.bulk-assign-team');
        Route::post('/fop-tasks/{fop_task}/switch-team', [FopDashboardController::class, 'switchTeam'])->name('fop-tasks.switch-team');
    });
    Route::middleware('permission:fop_tasks.delete')->group(function () {
        Route::delete('/fop-tasks/{fop_task}', [FopTaskController::class, 'destroy'])->name('fop-tasks.destroy');
    });

    // Rekomendasi teknisi dari NOC (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md).
    // Halaman tinjau juga terbuka buat pemegang fop_tasks.view (NOC perekomendasi
    // membuka tautan notifikasi hasil keputusan); tombol Setujui/Tolak cuma
    // dirender + diterima untuk fop_tasks.review.
    Route::middleware('permission:fop_tasks.view|fop_tasks.review')->group(function () {
        Route::get('/fop-tasks/{fop_task}/recommendation', [FopTaskRecommendationController::class, 'show'])
            ->whereNumber('fop_task')
            ->name('fop-tasks.recommendation.show');
    });
    Route::middleware('permission:fop_tasks.review')->group(function () {
        Route::post('/fop-tasks/{fop_task}/recommendation/approve', [FopTaskRecommendationController::class, 'approve'])
            ->whereNumber('fop_task')
            ->name('fop-tasks.recommendation.approve');
        Route::post('/fop-tasks/{fop_task}/recommendation/reject', [FopTaskRecommendationController::class, 'reject'])
            ->whereNumber('fop_task')
            ->name('fop-tasks.recommendation.reject');
    });

    // ── Ticketing (internal perusahaan) ───────────────────────────
    // Beda dari Task FOP (internal FOP): tiket di sini diajukan role mana pun
    // (helpdesk/NOC/sales/admin) dan otomatis memunculkan FopTask baru.
    // tickets.store punya guard SENDIRI (OR fop_tasks.create) — satu-satunya
    // route di modul Ticketing yang juga dipanggil langsung dari form
    // /fop-tasks (origin=fop_tasks, lihat TicketController::store()).
    // FOP sengaja lepas `tickets.create` (ADHOC Role Matrix 2026-10-02,
    // keep FOP keluar dari /tickets/new & endpoint lain di grup bawah ini),
    // tapi TicketController::store() SUDAH menghormati `fop_tasks.create`
    // buat path itu sejak awal (lihat $fromFopTasksPage/$assignment di sana)
    // — guard route & abort_unless() di controller wajib ikut OR yang sama,
    // kalau cuma salah satu yang dilonggarkan jalur FOP tetap 403.
    Route::middleware('permission:tickets.create|fop_tasks.create')->group(function () {
        Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
    });
    // Picker rekomendasi teknisi di dialog Assign FOP (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md).
    Route::middleware('permission:tickets.recommend')->group(function () {
        Route::get('/api/tickets/recommendation-technicians', [TicketController::class, 'recommendationTechnicians'])
            ->name('tickets.recommendation-technicians');
    });
    Route::middleware('permission:tickets.create')->group(function () {
        // Didaftarkan sebelum /tickets/{bucket} & /tickets/{ticket} — kalau di
        // bawah, '/tickets/new' bakal ketangkep route lain duluan.
        Route::get('/tickets/new', [TicketController::class, 'create'])->name('tickets.create');
        Route::get('/api/tickets/lookup-customer', [TicketController::class, 'lookupCustomer'])->name('tickets.lookup-customer');
        Route::get('/api/tickets/worksheet-tasks', [TicketController::class, 'worksheetJson'])->name('tickets.worksheet-tasks');
        // Gap #5 — dupe-check server-side per customer_id, gak kena cap panel.
        Route::get('/api/tickets/duplicates', [TicketController::class, 'duplicates'])->name('tickets.duplicates');
        // Tambah pelanggan terdampak ke tiket batch (revisi Worksheet Helpdesk
        // poin 4) — modal AJAX di List Task, permission sama dgn bikin tiket.
        Route::post('/api/tickets/{ticket}/batch-members', [TicketController::class, 'storeBatchMember'])
            ->whereNumber('ticket')
            ->name('tickets.batch-members.store');
    });
    // Halaman arsip — masing-masing route + permission SENDIRI (bukan param
    // {bucket} generik lagi) biar bisa di-toggle independen di Role Matrix.
    // Bucket Masuk & Diproses pindah jadi halaman Worksheet NOC di bawah.
    // Modul Customer Acquisition (dipakai tim Busdev) — "Pelanggan Aktif
    // < 30 Hari Diverifikasi", direset otomatis tiap tanggal 1 lewat filter
    // `periode` (lihat CustomerAcquisitionController). "Harga Dikurangi PPN"
    // dihitung live, bukan input. Satu-satunya aksi tulis di modul ini:
    // "Biaya Instalasi" (khusus kategori paket Bisnis) — gerbangnya BUKAN
    // permission statis di sini, tapi dicek dinamis di controller per baris
    // dari Master Kategori Paket (`installationFeeApprovalPermission()`).
    Route::middleware('permission:customer_acquisitions.view')->group(function () {
        Route::get('/customer-acquisitions', [CustomerAcquisitionController::class, 'index'])->name('customer-acquisitions.index');
        Route::put('/customer-acquisitions/{customer_acquisition}/installation-fee', [CustomerAcquisitionController::class, 'updateInstallationFee'])->name('customer-acquisitions.installation-fee.update');
    });

    // Antrean "Menunggu Verifikasi BD" — pelanggan kategori Bisnis yang
    // sudah lolos CS (`CustomerVerificationController::finalVerify()`) tapi
    // belum resmi ACTIVE (lihat BusinessDevelopmentVerificationController).
    // Halaman detail (bukan modal) — pola aksi #2 CLAUDE.md, mutasi data + input.
    Route::middleware('permission:business_development_verification.view')->group(function () {
        Route::get('/business-development-verifications', [BusinessDevelopmentVerificationController::class, 'index'])->name('business-development-verifications.index');
        Route::get('/business-development-verifications/{customer}', [BusinessDevelopmentVerificationController::class, 'show'])->name('business-development-verifications.show');
        Route::put('/business-development-verifications/{customer}', [BusinessDevelopmentVerificationController::class, 'verify'])->name('business-development-verifications.verify');
    });

    // Antrean "Verifikasi Registrasi" (ADHOC-73) — pelanggan hasil Registrasi
    // (non-Skip-Survey) menunggu disetujui Admin/CS sebelum Task+FopTask
    // Survey kebentuk. Lihat CustomerRegistrationVerificationController &
    // docs/plan/pendaftaran-pelanggan/analisa-verifikasi-registrasi.md.
    // Approve & reject permission TERPISAH dari view (beda dari BD Verification
    // di atas) — dua aksi independen yang wajar dipisah PIC-nya.
    Route::middleware('permission:customer_registration_verification.view')->group(function () {
        Route::get('/customer-registration-verifications', [CustomerRegistrationVerificationController::class, 'index'])->name('customer-registration-verifications.index');
        // Angka badge sidebar, diambil ulang klien tiap RegistrationVerificationQueueChanged
        // masuk. Statis — wajib di atas {customer}.
        Route::get('/customer-registration-verifications/badge-count', [CustomerRegistrationVerificationController::class, 'badgeCount'])->name('customer-registration-verifications.badge-count');
        Route::get('/customer-registration-verifications/{customer}', [CustomerRegistrationVerificationController::class, 'show'])->name('customer-registration-verifications.show');
    });
    Route::middleware('permission:customer_registration_verification.approve')->group(function () {
        Route::put('/customer-registration-verifications/{customer}/approve', [CustomerRegistrationVerificationController::class, 'approve'])->name('customer-registration-verifications.approve');
        // Edit cepat Data Diri + Paket Internet (bug 2026-09-30) — permission
        // sama dengan approve, actor yang sama yang memvalidasi datanya.
        Route::put('/customer-registration-verifications/{customer}/identity', [CustomerRegistrationVerificationController::class, 'updateIdentity'])->name('customer-registration-verifications.update-identity');
        Route::put('/customer-registration-verifications/{customer}/package', [CustomerRegistrationVerificationController::class, 'updatePackage'])->name('customer-registration-verifications.update-package');
    });
    Route::middleware('permission:customer_registration_verification.reject')->group(function () {
        Route::put('/customer-registration-verifications/{customer}/reject', [CustomerRegistrationVerificationController::class, 'reject'])->name('customer-registration-verifications.reject');
    });

    // Business Development — Restriksi Paket (Skema 1), Daftar Agent (Skema 3),
    // Dashboard Omset Sales (Skema 2). 2026-09-12.
    Route::middleware('permission:package_restrictions.view')->group(function () {
        Route::get('/business-development/package-restrictions', [PackageRestrictionController::class, 'index'])->name('business-development.package-restrictions.index');
    });
    Route::middleware('permission:package_restrictions.update')->group(function () {
        Route::put('/business-development/package-restrictions', [PackageRestrictionController::class, 'update'])->name('business-development.package-restrictions.update');
    });

    // Daftar Agent — baca-saja (rancangan-satu-master-agent.md). Agent dibuat
    // admin di menu Users; rute tulis Master Agent lama sengaja dihapus.
    Route::middleware('permission:agents.view')->group(function () {
        Route::get('/business-development/agents', [AgentController::class, 'index'])->name('business-development.agents.index');
    });

    // List Pelanggan Bisnis — view-only, turunan data pelanggan kategori Bisnis.
    Route::middleware('permission:business_customers.view')->group(function () {
        Route::get('/business-development/business-customers', [BusinessCustomerController::class, 'index'])->name('business-development.business-customers.index');
    });

    Route::middleware('permission:sales_omset_dashboard.view')->group(function () {
        Route::get('/business-development/sales-omset', [SalesOmsetDashboardController::class, 'index'])->name('business-development.sales-omset.index');
    });

    // Laporan Bisnis — template SAMA dengan Laporan Tagihan, Pembayaran &
    // Bulanan Admin (controller & view yang sama), datanya cuma tagihan
    // segmen Bisnis. Segmen dikunci lewat `defaults('segment')` di route,
    // BUKAN query string: kalau dari query string, pemegang permission
    // laporan Home bisa membuka data Bisnis cukup dengan `?segment=bisnis`.
    // Permission sendiri (`business_report.*`), bukan numpang `reports.view`
    // (docs/plan/rancangan-laporan-segmen-bisnis.md).
    Route::middleware('permission:business_report.view')->prefix('business-development/reports')->name('business-development.reports.')->group(function () {
        Route::get('/invoices', [InvoiceReportController::class, 'index'])->name('invoices.index')->defaults('segment', 'bisnis');
        Route::get('/payments', [PaymentReportController::class, 'index'])->name('payments.index')->defaults('segment', 'bisnis');
        Route::get('/collector-monthly', [CollectorMonthlyReportController::class, 'index'])->name('collector-monthly.index')->defaults('segment', 'bisnis');
        Route::get('/collector-monthly/detail', [CollectorMonthlyReportController::class, 'detail'])->name('collector-monthly.detail')->defaults('segment', 'bisnis');
    });
    Route::middleware('permission:business_report.export')->prefix('business-development/reports')->name('business-development.reports.')->group(function () {
        Route::get('/invoices/export', [InvoiceReportController::class, 'export'])->name('invoices.export')->defaults('segment', 'bisnis');
        Route::get('/invoices/export-xlsx', [InvoiceReportController::class, 'exportXlsx'])->name('invoices.export-xlsx')->defaults('segment', 'bisnis');
        Route::get('/payments/export', [PaymentReportController::class, 'export'])->name('payments.export')->defaults('segment', 'bisnis');
        Route::get('/payments/export-xlsx', [PaymentReportController::class, 'exportXlsx'])->name('payments.export-xlsx')->defaults('segment', 'bisnis');
        Route::get('/collector-monthly/export', [CollectorMonthlyReportController::class, 'export'])->name('collector-monthly.export')->defaults('segment', 'bisnis');
        Route::get('/collector-monthly/detail/export', [CollectorMonthlyReportController::class, 'detailExport'])->name('collector-monthly.detail-export')->defaults('segment', 'bisnis');
    });

    // Didaftarkan SEBELUM /tickets/{ticket} biar gak ketelan route dinamis.
    Route::middleware('permission:tickets.selesai.view')->group(function () {
        Route::get('/tickets/selesai', [TicketSelesaiController::class, 'index'])->name('tickets.selesai');
    });
    Route::middleware('permission:tickets.dibatalkan.view')->group(function () {
        Route::get('/tickets/dibatalkan', [TicketDibatalkanController::class, 'index'])->name('tickets.dibatalkan');
    });
    // History Ticketing — arsip SEMUA tiket (semua handler & status, termasuk
    // yang masih jalan + tiket "Terputus"). Superset dua halaman arsip di atas,
    // tapi permission-nya sendiri: isinya lintas-bucket dan bisa diekspor.
    // Tetap di atas /tickets/{ticket} — route dinamis di bawah bakal menelannya.
    Route::middleware('permission:tickets.history.view')->group(function () {
        Route::get('/tickets/history', [TicketHistoryController::class, 'index'])->name('tickets.history');
    });
    Route::middleware('permission:tickets.history.export')->group(function () {
        Route::get('/tickets/history/export', [TicketHistoryController::class, 'export'])->name('tickets.history.export');
    });

    Route::middleware('permission:tickets.view')->group(function () {
        Route::get('/ticket-attachments/{attachment}', [TicketController::class, 'download'])->name('tickets.attachments.download');

        // Detail buat drawer kanan di Worksheet Helpdesk & Worksheet NOC —
        // prefix /api/ biar gak ketelan /tickets/{ticket} di bawahnya.
        Route::get('/api/tickets/{ticket}/detail', [TicketController::class, 'detailJson'])
            ->whereNumber('ticket')
            ->name('tickets.detail-json');

        Route::get('/tickets/{ticket}/status-panel', [TicketController::class, 'statusPanel'])
            ->whereNumber('ticket')
            ->name('tickets.status-panel');

        // Panel "Tiket serupa" (algoritma bantu gel. 4 §2) — dimuat lazy saat
        // panel di Detail Tiket dibuka, read-only.
        Route::get('/tickets/{ticket}/similar', [TicketController::class, 'similar'])
            ->whereNumber('ticket')
            ->name('tickets.similar');

        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])
            ->whereNumber('ticket')
            ->name('tickets.show');
    });

    // Close/Escalate (docs/plan/RANCANGAN_WORKSHEET_TICKETING.MD) — otorisasi
    // "cuma pihak yang lagi pegang tiket" dicek di TicketService, bukan di sini.
    Route::middleware('permission:tickets.update')->group(function () {
        Route::post('/tickets/{ticket}/close', [TicketController::class, 'close'])
            ->whereNumber('ticket')
            ->name('tickets.close');
        Route::post('/tickets/{ticket}/escalate', [TicketController::class, 'escalate'])
            ->whereNumber('ticket')
            ->name('tickets.escalate');
        // Gap #7 — NOC kembaliin tiket ke Helpdesk (jalur pemulihan salah kirim).
        Route::post('/tickets/{ticket}/return-to-helpdesk', [TicketController::class, 'returnToHelpdesk'])
            ->whereNumber('ticket')
            ->name('tickets.return-to-helpdesk');
        // Ganti prioritas dari drawer Worksheet Helpdesk/NOC (pra-FOP saja).
        Route::post('/tickets/{ticket}/priority', [TicketController::class, 'changePriority'])
            ->whereNumber('ticket')
            ->name('tickets.priority');
        // Route `tickets.oncheck-noc` DIHAPUS (ADHOC-06) — tiket yang dikirim
        // ke NOC langsung diproses, gak ada langkah "terima dulu".
    });

    // Ganti tanggal permintaan pelanggan. OR fop_tasks.update: sesudah tiket di
    // FOP, yang berwenang FOP (dicek ulang di controller).
    Route::middleware('permission:tickets.update|fop_tasks.update')->group(function () {
        Route::put('/tickets/{ticket}/client-request-date', [TicketController::class, 'changeClientRequestDate'])
            ->whereNumber('ticket')
            ->name('tickets.client-request-date');
    });

    // Batalkan tiket pra-FOP — permission terpisah dari tickets.update biar
    // bisa diatur independen lewat matrix role.
    Route::middleware('permission:tickets.cancel')->group(function () {
        Route::post('/tickets/{ticket}/cancel', [TicketController::class, 'cancel'])
            ->whereNumber('ticket')
            ->name('tickets.cancel');
    });

    // ── Worksheet NOC & Dashboard NOC — halaman kerja NOC sendiri, terpisah
    // dari Ticketing generik di atas biar RBAC-nya bisa diatur independen.
    // Worksheet NOC sekarang SATU halaman tanpa tab (ADHOC-06) — dua route tab
    // lama (/noc/worksheet/masuk & /diproses) dihapus, link lamanya diarahkan
    // balik ke halaman utama biar bookmark user gak jadi 404.
    Route::middleware('permission:noc_worksheet.view')->group(function () {
        Route::get('/noc/worksheet', [NocWorksheetController::class, 'index'])->name('noc.worksheet');
    });
    Route::redirect('/noc/worksheet/masuk', '/noc/worksheet');
    Route::redirect('/noc/worksheet/diproses', '/noc/worksheet');
    Route::middleware('permission:noc_dashboard.view')->group(function () {
        Route::get('/noc/dashboard', [NocDashboardController::class, 'index'])->name('noc.dashboard');
        Route::get('/noc/dashboard/leaderboard-stats', [NocDashboardController::class, 'leaderboardStats'])->name('noc.dashboard.leaderboard-stats');
    });

    // Location APIs (used in forms)
    Route::get('/api/districts/{district}/villages', function (District $district) {
        return response()->json($district->villages()->orderBy('name')->get());
    });
    Route::get('/api/cities/{city}/districts', function (City $city) {
        return response()->json($city->districts()->orderBy('name')->get());
    });

    // Fase 5.4 — endpoint pencarian wilayah (?q= + limit) untuk typeahead,
    // menggantikan pemuatan SELURUH baris ke <select> yang meledak saat wilayah
    // bertambah. Hasil selalu dibatasi 20 baris; opsional disaring per induk
    // (city_id / district_id). LIKE '%q%' aman karena tabel wilayah kecil dan
    // hasil dibatasi limit.
    Route::get('/api/wilayah/cities', function (Request $request) {
        $q = trim((string) $request->query('q', ''));

        return City::query()
            ->when($q !== '', fn ($b) => $b->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name']);
    })->name('wilayah.cities.search');

    Route::get('/api/wilayah/districts', function (Request $request) {
        $q = trim((string) $request->query('q', ''));

        return District::query()
            ->when($request->filled('city_id'), fn ($b) => $b->where('city_id', $request->integer('city_id')))
            ->when($q !== '', fn ($b) => $b->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'city_id']);
    })->name('wilayah.districts.search');

    Route::get('/api/wilayah/villages', function (Request $request) {
        $q = trim((string) $request->query('q', ''));
        // district_id bisa array (multi kecamatan terpilih) atau tunggal.
        $districtIds = array_values(array_filter(
            (array) $request->query('district_id', []),
            fn ($v) => $v !== '' && $v !== null
        ));

        return Village::query()
            ->when($districtIds !== [], fn ($b) => $b->whereIn('district_id', $districtIds))
            ->when($q !== '', fn ($b) => $b->where('name', 'like', "%{$q}%"))
            ->with('district:id,name')
            ->orderBy('name')
            ->limit(30)
            // Sertakan nama kecamatan untuk disambiguasi desa senama lintas kecamatan.
            ->get(['id', 'name', 'district_id'])
            ->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'district_id' => $v->district_id, 'district' => $v->district?->name]);
    })->name('wilayah.villages.search');

    // Fase 5.4b — endpoint pencarian Region untuk filter dropdown (Region + POP).
    // WAJIB lewat forUser() supaya HANYA Region dalam scope user yang muncul
    // (mencegah kebocoran lintas region di dropdown, sejalan Fase 5.5).
    Route::get('/api/pop/region', function (Request $request) {
        $q = trim((string) $request->query('q', ''));

        return Pop::forUser()
            ->where('type', 'cabang')
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")))
            ->orderBy('name')
            ->limit(30)
            ->get(['id', 'name', 'code']);
    })->name('pop.cabang.search');

    Route::get('/api/pop/mini', function (Request $request) {
        $q = trim((string) $request->query('q', ''));
        // POP = anak dari region terpilih (cascade). pop_id[] = region terpilih.
        $cabangIds = array_values(array_filter(
            (array) $request->query('pop_id', []),
            fn ($v) => $v !== '' && $v !== null
        ));

        if ($cabangIds === []) {
            return [];
        }

        return Pop::forUser()
            ->whereIn('parent_id', $cabangIds)
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")))
            ->with('parent:id,name')
            ->orderBy('name')
            ->limit(30)
            ->get(['id', 'name', 'code', 'parent_id'])
            ->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'code' => $m->code, 'parent_id' => $m->parent_id, 'parent' => $m->parent?->name]);
    })->name('pop.mini.search');
});
