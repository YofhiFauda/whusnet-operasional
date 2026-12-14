<?php

namespace App\Providers;

use App\Enums\CReqVerificationStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\CustomerBalanceMutation;
use App\Models\CustomerQrToken;
use App\Models\FopTask;
use App\Models\InventoryTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Task;
use App\Models\User;
use App\Observers\CustomerBalanceMutationObserver;
use App\Observers\CustomerObserver;
use App\Observers\CustomerQrTokenObserver;
use App\Observers\FopTaskObserver;
use App\Observers\InventoryTransactionObserver;
use App\Observers\InvoiceObserver;
use App\Observers\PaymentObserver;
use App\Observers\TaskObserver;
use App\Policies\TaskPolicy;
use App\Services\ActionQueueBadgeService;
use App\Services\BusinessDevelopmentVerificationQueue;
use App\Services\EffectiveAccessService;
use App\Services\NetworkNodeAttentionService;
use App\Services\Receipts\ReceiptLayoutService;
use App\Services\WarehouseTransferActionQueue;
use App\Support\BladeIndentationStripper;
use App\Support\PortalClientIp;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (file_exists(app_path('Helpers/helpers.php'))) {
            require_once app_path('Helpers/helpers.php');
        }

        // Pengaturan Kwitansi (ADHOC-335) dibaca sekali per request/job lalu
        // disimpan di memori service (cetak borongan = puluhan lembar).
        // `scoped`, BUKAN `singleton`: worker Horizon hidup berhari-hari —
        // singleton akan terus mencetak tata letak lama setelah admin
        // menyimpan perubahan dari proses lain.
        $this->app->scoped(ReceiptLayoutService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Carbon::setLocale('id');

        // Indentasi sumber template dibuang saat compile (±1/3 ukuran HTML
        // halaman berat seperti List Pelanggan) — data user tak tersentuh.
        // Aturan & blok yang dilindungi: App\Support\BladeIndentationStripper.
        Blade::precompiler(fn (string $template): string => BladeIndentationStripper::strip($template));

        // Detektor N+1. Sengaja TIDAK aktif di produksi: lazy load yang lolos ke
        // produksi harus jadi query lambat, bukan halaman 500 di depan pelanggan.
        // Di dev & test dia melempar LazyLoadingViolationException supaya setiap
        // relasi yang lupa di-eager-load ketahuan saat itu juga — tanpa ini,
        // N+1 menumpuk diam-diam (lihat FopDashboardController::getTeknisiList
        // yang sempat 5 query per teknisi tanpa satu pun test yang merah).
        Model::preventLazyLoading(! app()->isProduction());

        // Register Policies
        Gate::policy(Task::class, TaskPolicy::class);

        // Secret kosong bikin hash_hmac() tetap menghasilkan nilai (dengan
        // key string kosong) — kegagalannya DIAM-DIAM: semua QR ter-generate
        // & tervalidasi normal, tapi signature-nya bisa dihitung siapa saja
        // yang tahu rumusnya. Tolak boot di production daripada biarkan itu
        // lolos ke produksi tanpa ada yang sadar (docs/plan/qr-code/
        // rancangan-qr-pelanggan-final.md §3.3).
        if (app()->isProduction() && blank(config('qr.secret'))) {
            throw new \RuntimeException('QR_HMAC_SECRET wajib diisi di production — generate dengan `openssl rand -base64 32`.');
        }

        // Akses UI dokumentasi Scramble (/docs/api) — khusus role `owner`,
        // berlaku di SEMUA env termasuk local (samakan dengan Horizon &
        // /log-viewer). Dulu `hasFullAccess()` + bebas di local lewat
        // RestrictedDocsAccess; middleware itu sudah diganti `can:viewApiDocs`
        // di config/scramble.php supaya bypass local-nya hilang. Bukan gerbang
        // permission granular (RBAC matrix) karena ini dokumentasi teknis,
        // bukan fitur bisnis.
        Gate::define('viewApiDocs', fn (?User $user = null): bool => $user?->hasRole('owner') ?? false);

        // Log Viewer (/log-viewer, opcodesio/log-viewer) — khusus role `owner`,
        // sama alasannya dengan gate Horizon: isi log bisa memuat data
        // pelanggan, stack trace, dan payload request, dan UI-nya bisa
        // menghapus file log. Jangan dilonggarkan ke hasFullAccess(); kalau
        // suatu hari role lain dapat wildcard `*`, log tetap tertutup.
        // Gate ini juga berlaku di env local (paket mengutamakan Gate bila ada).
        Gate::define('viewLogViewer', fn (?User $user = null): bool => $user?->hasRole('owner') ?? false);

        // Centralized invoice/payment guards — applies to every insert path
        // (controllers, artisan commands, future API), not just one controller.
        Invoice::observe(InvoiceObserver::class);
        Payment::observe(PaymentObserver::class);

        // Task 9 — sync status Task eksekusi teknisi ke FopTask (status realtime).
        Task::observe(TaskObserver::class);

        // Broadcast realtime antrean verifikasi — nutup dua admin yang bisa
        // verifikasi pelanggan sama tanpa saling tahu (docs/plan/analisa-
        // realtime-spa-operasional.md §2.1 no. 10).
        Customer::observe(CustomerObserver::class);

        // QR pelanggan (docs/plan/qr-code/rancangan-qr-pelanggan-final.md,
        // Fase 1) — invariant "maksimal satu token aktif per pelanggan"
        // ditegakkan di Observer, bukan cuma Service, supaya jalur artisan/
        // tinker/import ikut terkunci.
        CustomerQrToken::observe(CustomerQrTokenObserver::class);

        // Fase 5.2 — isi kolom nyata notifications.notification_type dari data['type']
        // saat notifikasi dibuat, dari SEMUA jalur (Notification::send, dsb),
        // supaya filter halaman notifikasi jadi lookup ter-index, bukan
        // where('data->type') yang full-scan + parse JSON per baris. Notifikasi
        // immutable setelah dibuat, jadi nilai ini tak pernah drift.
        DatabaseNotification::creating(function ($notification) {
            $data = $notification->data;
            if (is_string($data)) {
                $data = json_decode($data, true) ?: [];
            }
            $notification->notification_type = is_array($data) ? ($data['type'] ?? null) : null;
        });

        // Ticketing — tulis riwayat sisi Ticket saat Task FOP-nya dibatalkan,
        // dari jalur cancel mana pun.
        FopTask::observe(FopTaskObserver::class);

        // Gudang/Inventory (ADHOC-54) — ledger append-only. Salah catat
        // dilawan baris ADJUSTMENT baru, bukan edit/hapus baris lama, dari
        // jalur mana pun (Service, artisan, tinker). Lihat docblock
        // InventoryTransactionObserver buat batasan jalur yang TIDAK
        // ketangkep (bulk update query builder/raw SQL).
        InventoryTransaction::observe(InventoryTransactionObserver::class);

        // Saldo Pelanggan (ADHOC-92) — ledger append-only sama alasannya
        // dengan InventoryTransaction di atas (G8).
        CustomerBalanceMutation::observe(CustomerBalanceMutationObserver::class);

        // Register Blade Directives for formatting
        Blade::directive('rupiah', function ($expression) {
            return "<?php echo \App\Helpers\FormatHelper::rupiah($expression); ?>";
        });

        Blade::directive('tanggal', function ($expression) {
            return "<?php echo \App\Helpers\FormatHelper::tanggal($expression); ?>";
        });

        Blade::directive('jam', function ($expression) {
            return "<?php echo \App\Helpers\FormatHelper::jam($expression); ?>";
        });

        Blade::directive('datetime', function ($expression) {
            return "<?php echo \App\Helpers\FormatHelper::datetime($expression); ?>";
        });

        // Skema HTTPS untuk URL yang dibuat DI LUAR konteks request — queue job,
        // artisan command, notifikasi, tautan di email/Telegram. Di dalam request,
        // skema sudah benar sendiri lewat trusted proxies (bootstrap/app.php) yang
        // membaca X-Forwarded-Proto dari nginx / Cloudflare Tunnel, jadi JANGAN
        // tambahkan lagi deteksi header di sini: versi lama memaksa https untuk
        // SEMUA request begitu APP_ENV=production — termasuk akses langsung
        // http://ip:8000 tanpa tunnel, yang lalu menghasilkan tautan https ke port
        // yang tidak melayani TLS.
        //
        // Dipakai bareng APP_URL berskema https. Nilainya dibaca dari config,
        // bukan env() langsung, supaya tetap benar setelah `config:cache`.
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        // Ability berbentuk kode permission (`feature.action`, SELALU ber-titik
        // — lihat CLAUDE.md § RBAC) didelegasikan langsung ke
        // User::hasPermission(). Dulu di sini ada loop `Permission::all()` yang
        // bikin Gate::define() satu-satu per baris permission SEKALI saat app
        // boot — dua masalah nyata:
        // 1. Permission yang baru di-seed SETELAH boot (mis. lewat
        //    `$this->seed()` di tengah test, app cuma di-boot sekali di awal
        //    test) gak pernah punya Gate ability terdaftar → `@can(...)`
        //    selalu false walau `hasPermission()` langsung sudah true persis
        //    saat itu. Di request produksi beneran gak kelihatan (tiap
        //    request = boot baru = query ulang), tapi bikin test flaky/salah
        //    tanpa ada bug produksi.
        // 2. Query `Permission::all()` di SETIAP boot, padahal gak pernah
        //    dipakai buat apa pun selain daftar nama ability.
        //
        // GERBANG WAJIB: cuma ability yang mengandung '.' yang diperiksa di
        // sini. Ability Policy (mis. `TaskPolicy::cancel`/`cancelViaFopTask`,
        // dipanggil `Gate::allows('cancel', $task)`) SELALU kata tunggal tanpa
        // titik — kalau ability apa pun diperiksa di sini, `Gate::before()`
        // global ini short-circuit SEBELUM `TaskPolicy::before()` dapat giliran,
        // dan wildcard '*' owner lolos nembus invarian SRV/PSB yang sengaja
        // dikecualikan Policy-nya (regresi nyata, ketauan dari
        // `FopTaskCancelCascadeAuthTest::test_owner_wildcard_cannot_bypass_survey_invariant`).
        // Ability berbasis `permission->name` (label manusia) TIDAK pernah
        // dipakai di satu pun `@can()`/`can()` di codebase ini (diverifikasi
        // grep) — sengaja dilepas, bukan kelalaian.
        Gate::before(function ($user, string $ability) {
            if (! str_contains($ability, '.')) {
                return null;
            }

            return $user->hasPermission($ability) ? true : null;
        });

        // API Baru — Topologi Jaringan & Konfirmasi Assignment
        // (docs/api/api-pop-distribusi/, rencana-implementasi.md §"Keputusan
        // resmi" #4). Endpoint #1 baca-saja, referensi jarang berubah →
        // limiter longgar per token. Endpoint #2 nulis identitas pelanggan →
        // jauh lebih ketat, di-key per token+IP (bukan token doang) supaya
        // satu integrator yang IP-nya berganti-ganti tidak berbagi kuota
        // dengan pemanggil lain yang kebetulan pegang token sama.
        RateLimiter::for('pop-distribusi-read', function (Request $request) {
            return Limit::perMinute(120)->by($request->bearerToken() ?? $request->ip());
        });

        RateLimiter::for('network-assignment-write', function (Request $request) {
            return Limit::perMinute(20)->by(($request->bearerToken() ?? 'anon').'|'.$request->ip());
        });

        // Limiter TERPISAH dari network-assignment-write meski dua endpoint
        // berbagi token tulis yang sama — dua bucket independen supaya
        // rentetan gagal di satu endpoint gak ikut ngabisin kuota endpoint
        // yang lain (keputusan.md §19).
        RateLimiter::for('network-device-write', function (Request $request) {
            return Limit::perMinute(20)->by(($request->bearerToken() ?? 'anon').'|'.$request->ip());
        });

        // Eksekusi isolir Web A (docs/superpowers/specs/2026-11-20-webhook-
        // isolir-web-a-design.md) — pola & angka sama network-assignment-write.
        RateLimiter::for('web-a-isolation-execute', function (Request $request) {
            return Limit::perMinute(20)->by(($request->bearerToken() ?? 'anon').'|'.$request->ip());
        });

        // Upload latar foto (Lapis 2 kompresi). Satu laporan pemasangan ±6 foto;
        // 60/menit per user jauh di atas pemakaian wajar termasuk retry saat
        // sinyal naik-turun, tapi menahan skrip yang membanjiri disk staging.
        RateLimiter::for('staged-upload', function (Request $request) {
            return Limit::perMinute(60)->by('staged-upload|'.($request->user()?->id ?? $request->ip()));
        });

        // API Portal Pelanggan (docs/api/api-portal-pelanggan/, Fase 0). Limiter
        // beda kelas risiko — pola RateLimiter::for-nya sama seperti tiga di atas.
        //
        // Ukuran angka (ADHOC-224, basis ±30.000 pelanggan): puncak realistis
        // setelah notifikasi tagihan ≈ 5 login/detik dan ≈ 40 req/detik API
        // (3.000 pelanggan membuka portal dalam ±10 menit). Batas dipasang di
        // ATAS angka itu supaya pelanggan sah tidak kena 429, dan di BAWAH
        // kapasitas php-fpm supaya lonjakan palsu tidak menjenuhkan worker.
        //
        // KUNCI IP memakai PortalClientIp::resolve(): Portal adalah BFF, jadi
        // `$request->ip()` = IP server portal untuk SEMUA pelanggan. Header
        // X-Portal-Client-IP hanya dipercaya bila X-Portal-Client valid.
        RateLimiter::for('customer-portal-api', function (Request $request) {
            // Lokal (dev): limiter DIMATIKAN — tes manual berulang-ulang dari
            // Portal Next.js gak keblokir 429 gara-gara reload/testing.
            // Staging/production TETAP kena limit normal, gak pernah kebawa
            // (app()->environment() baca APP_ENV, bukan flag yang bisa lupa
            // dicabut manual).
            if (app()->environment('local')) {
                return Limit::none();
            }

            // Per pelanggan (access token) 120/menit — manusia hampir tak
            // pernah lewat 20/menit. Tanpa token (login/claim/refresh, ping)
            // kuncinya IP pelanggan; jatahnya lebih longgar karena banyak
            // pelanggan bisa berbagi satu IP publik (NAT/CGNAT jaringan ISP).
            $token = $request->bearerToken();

            return $token
                ? Limit::perMinute(120)->by('portal-token:'.sha1($token))
                : Limit::perMinute(300)->by('portal-ip:'.PortalClientIp::resolve($request));
        });

        // /ping = health-check tanpa secret: 120/menit per IP asli (tanpa
        // header IP — di jalur ini header tak bisa dipercaya).
        RateLimiter::for('customer-portal-ping', function (Request $request) {
            if (app()->environment('local')) {
                return Limit::none();
            }

            return Limit::perMinute(120)->by('portal-ping:'.$request->ip());
        });

        // Pelindung server: SATU ember untuk seluruh lalu lintas Portal (semua
        // pelanggan digabung) ≈ 50 req/detik, sedikit di atas puncak 40 req/detik
        // yang diperkirakan. Di atas itu php-fpm antre dan staf ikut lambat.
        RateLimiter::for('customer-portal-total', function () {
            if (app()->environment('local')) {
                return Limit::none();
            }

            return Limit::perMinute(3000)->by('portal-total');
        });

        // Jauh lebih ketat dari customer-portal-api — endpoint kredensial
        // (login/claim/ganti password) TIDAK BOLEH pakai limiter data biasa:
        // 120 req/menit di situ setara brute-force yang diizinkan
        // (business-logic.md §6.6.3). Per AKUN (login_id) + IP: menahan tebakan
        // password pada satu akun, tidak bergantung pada banyaknya IP.
        RateLimiter::for('customer-portal-auth', function (Request $request) {
            if (app()->environment('local')) {
                return Limit::none();
            }

            return Limit::perMinutes(15, 5)->by(PortalClientIp::resolve($request).'|'.$request->input('login_id'));
        });

        // Limiter KEDUA, murni per-IP tanpa login_id — menutup penyapuan
        // banyak login_id dari satu IP yang tidak pernah menyentuh limiter
        // di atas (keputusan.md §1: limiter keyed login_id+IP saja ditolak,
        // "memberi ember baru untuk tiap login ID"). 150/15 menit (dulu 30):
        // pelanggan Whusnet bisa berbagi satu IP publik lewat NAT, dan dulu
        // seluruh pelanggan dihitung SATU IP (IP server portal).
        RateLimiter::for('customer-portal-auth-ip', function (Request $request) {
            if (app()->environment('local')) {
                return Limit::none();
            }

            return Limit::perMinutes(15, 150)->by(PortalClientIp::resolve($request));
        });

        // Batas atas login+aktivasi dari SEMUA pelanggan ≈ 5/detik (puncak
        // setelah notifikasi tagihan). Login memakai bcrypt (±250 ms CPU), jadi
        // tanpa batas global ini lonjakan login palsu langsung menghabiskan
        // worker php-fpm.
        RateLimiter::for('customer-portal-login-total', function () {
            if (app()->environment('local')) {
                return Limit::none();
            }

            return Limit::perMinute(300)->by('portal-login-total');
        });

        // QR pelanggan (docs/plan/qr-code/rancangan-qr-pelanggan-final.md
        // §10 Fase 1) — endpoint publik TANPA auth, jadi limiter per-IP
        // adalah satu-satunya penjaga sebelum request sampai ke query DB.
        // 150/menit (dulu 60): satu kantor di balik satu IP publik bisa berisi
        // ±20 staf × ±3 scan/menit; limiter PIN yang jauh lebih ketat menyusul
        // di Fase 2 (§10), terpisah dari yang ini.
        RateLimiter::for('qr-public', function (Request $request) {
            if (app()->environment('local')) {
                return Limit::none();
            }

            return Limit::perMinute(150)->by(PortalClientIp::resolve($request));
        });

        // Login STAF (POST /login). Dulu TANPA limiter: tebak password tak
        // terbatas, dan tiap percobaan memakai bcrypt (±250 ms CPU) — satu
        // klien ±20 req/detik cukup menjenuhkan lima worker php-fpm.
        // Dua lapis: per email+IP (tebak satu akun) dan per IP (penyapuan
        // banyak email; 60/menit karena satu kantor berbagi satu IP publik).
        // Respons = redirect ke form dengan pesan, bukan halaman 429 kosong.
        $staffLoginDenied = function (Request $request, array $headers) {
            $seconds = (int) ($headers['Retry-After'] ?? 60);

            return redirect()->route('login')
                ->withInput($request->only('email'))
                ->withErrors(['email' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik."])
                ->withHeaders($headers);
        };

        RateLimiter::for('staff-login', function (Request $request) use ($staffLoginDenied) {
            return Limit::perMinute(10)
                ->by('staff-login:'.mb_strtolower((string) $request->input('email')).'|'.$request->ip())
                ->response($staffLoginDenied);
        });

        RateLimiter::for('staff-login-ip', function (Request $request) use ($staffLoginDenied) {
            return Limit::perMinute(60)->by('staff-login-ip:'.$request->ip())->response($staffLoginDenied);
        });

        // qr-billing-verify DICABUT 2026-08-27 bareng QrBillingController
        // (gerbang tagihan internal digantikan redirect ke Portal) — jangan
        // dihidupkan lagi tanpa controller yang makainya.

        // View Composer for Sidebar Badges
        View::composer(['layouts.app', 'components.layout.sidebar', 'components.layout.app-shell'], function ($view) {
            $surveyCount = 0;
            $verificationCount = 0;
            $registrationVerificationCount = 0;
            $registrationVerificationPopIds = [];
            $creqBillingVerificationCount = 0;
            $nodeAttentionCount = 0;

            if (auth()->check()) {
                $user = auth()->user();

                // Antrean "Verifikasi Registrasi" (ADHOC-73) — pelanggan yang
                // baru diregistrasi (non-Skip-Survey), belum disetujui Admin/CS.
                // Realtime: sidebar subscribe registration-verifications.{popId}
                // untuk Region di sini lalu ambil ulang angkanya (lihat
                // RegistrationVerificationQueueChanged).
                if ($user->hasPermission('customer_registration_verification.view')) {
                    $registrationVerificationCount = Customer::awaitingRegistrationVerificationCount($user);
                    $access = app(EffectiveAccessService::class);
                    $registrationVerificationPopIds = $access->hasAllPopAccess($user)
                        ? Pop::query()->pluck('id')->all()
                        : array_values($access->getAllowedPopIds($user));
                }

                // Antrean "Verifikasi Biaya C-REQ" — task C-REQ berbayar yang
                // menunggu disetujui/ditolak CS (docs/plan/task-teknisi/
                // rancangan-biaya-creq-verifikasi-cs.md).
                if ($user->hasPermission('creq_billing_verification.view')) {
                    $creqBillingVerificationCount = Task::applyUserScope($user)
                        ->where('task_type', TaskType::CREQ->value)
                        ->whereHas('creqDetail', function ($q) {
                            $q->where('is_billable', true)
                                ->where('verification_status', CReqVerificationStatus::PENDING->value);
                        })
                        ->count();
                }

                if ($user->hasPermission('customers.detail.survey.view')) {
                    $surveyQuery = Customer::applyUserScope($user)
                        ->where(function ($q) {
                            $q->where('status', 'waiting_survey')->orWhere('status', 'survey_in_progress');
                        });

                    // Sama dengan CustomerSurveyController::index() — termasuk pelanggan yang diinput teknisi ini (created_by).
                    if (! $user->hasFullAccess() && $user->isTechnician()) {
                        $surveyQuery->where(function ($q) use ($user) {
                            $q->whereHas('tasks', function ($t) use ($user) {
                                $t->where('task_type', TaskType::SURVEY->value)
                                    ->whereHas('teamMembers', fn ($tm) => $tm->where('user_id', $user->id));
                            })->orWhere('created_by', $user->id);
                        });
                    }

                    $surveyCount = $surveyQuery->count();
                }

                if ($user->hasPermission('customers.detail.installation.view')) {
                    $statuses = [
                        'waiting_acc',
                        'surveyed',
                        'waiting_installation',
                        'installation_in_progress',
                        'revision_installation',
                        'installed',
                        'verification_admin',
                    ];

                    $verificationQuery = Customer::applyUserScope($user)
                        ->whereIn('status', $statuses);

                    // Sama dengan CustomerVerificationController::index() — termasuk pelanggan yang diinput teknisi ini (created_by).
                    if (! $user->hasFullAccess() && $user->isTechnician()) {
                        $verificationQuery->where(function ($q) use ($user) {
                            $q->whereHas('tasks', function ($t) use ($user) {
                                $t->where('task_type', TaskType::PEMASANGAN->value)
                                    ->whereHas('teamMembers', fn ($tm) => $tm->where('user_id', $user->id));
                            })->orWhere('created_by', $user->id);
                        });
                    }

                    $verificationCount = $verificationQuery->count();
                }

                if ($user->hasPermission('network_nodes.view')) {
                    $nodeAttentionCount = app(NetworkNodeAttentionService::class)->unseenCount($user);
                }
            }

            $view->with('badge_survey_count', $surveyCount)
                ->with('badge_verification_count', $verificationCount)
                ->with('badge_registration_verification_count', $registrationVerificationCount)
                ->with('badge_registration_verification_pop_ids', $registrationVerificationPopIds)
                ->with('badge_creq_billing_verification_count', $creqBillingVerificationCount)
                ->with('badge_node_attention_count', $nodeAttentionCount);
        });

        View::composer('layouts.app', function ($view): void {
            $user = auth()->user();
            $count = $user?->hasPermission('business_development_verification.view')
                ? app(BusinessDevelopmentVerificationQueue::class)->forUser($user)->count()
                : 0;

            $queues = app(ActionQueueBadgeService::class);

            // Region yang di-subscribe JS buat realtime badge "Antrean Isolir" —
            // dipicu CustomerVerificationStatusChanged (isolir/aktifkan) &
            // InvoiceStatusUpdated (piutang lunas). Lihat layouts/app.blade.php.
            $isolirQueuePopIds = [];
            if ($user?->hasPermission('customers.isolir_queue.view')) {
                $access = app(EffectiveAccessService::class);
                $isolirQueuePopIds = $access->hasAllPopAccess($user)
                    ? Pop::query()->pluck('id')->all()
                    : array_values($access->getAllowedPopIds($user));
            }

            $view->with('badge_business_development_verification_count', $count)
                ->with('badge_transfer_confirmation_count', $user?->hasPermission('warehouse_transfer.receive') ? app(WarehouseTransferActionQueue::class)->forUser($user)->count() : 0)
                ->with('badge_stock_request_count', $user ? $queues->stockRequests($user)->count() : 0)
                ->with('badge_pengajuan_barang_count', $user ? $queues->pengajuanBarang($user)->count() : 0)
                ->with('badge_return_receive_count', $user ? $queues->pendingReturnReceipts($user)->count() : 0)
                ->with('badge_return_pusat_count', $user ? $queues->pendingPusatReturns($user)->count() : 0)
                ->with('badge_collector_deposit_count', $user ? $queues->collectorDeposits($user)->count() : 0)
                // Hanya kolektor yang punya agent — role lain tak menjalankan query ini.
                ->with('badge_agent_deposit_count', $user?->hasRole('kolektor') ? $queues->agentDeposits($user)->count() : 0)
                ->with('badge_cash_deposit_count', $user ? $queues->cashDeposits($user)->count() : 0)
                // Dicek permission dulu supaya role tanpa hak review tidak
                // menjalankan query bersarang ini di setiap halaman.
                ->with('badge_retrieval_review_count', $user?->hasPermission('device_retrieval_review.review') ? $queues->pendingRetrievalReviews($user)->count() : 0)
                ->with('badge_isolir_queue_count', $user?->hasPermission('customers.isolir_queue.view') ? $queues->isolirQueue($user)->count() : 0)
                ->with('badge_isolir_queue_pop_ids', $isolirQueuePopIds);
        });

        View::composer('components.warehouse.header', function ($view): void {
            $user = auth()->user();
            $count = $user?->hasPermission('warehouse_transfer.receive')
                ? app(WarehouseTransferActionQueue::class)->forUser($user)->count()
                : 0;
            $queues = app(ActionQueueBadgeService::class);
            $pengajuanBarangCount = $user ? $queues->pengajuanBarang($user)->count() : 0;

            $view->with('badge_transfer_confirmation_count', $count)
                ->with('badge_pengajuan_barang_count', $pengajuanBarangCount)
                ->with('badge_return_receive_count', $user ? $queues->pendingReturnReceipts($user)->count() : 0)
                ->with('badge_return_pusat_count', $user ? $queues->pendingPusatReturns($user)->count() : 0);
        });

        // Konteks region global gudang (analisa-ui-ux-warehouse.md §S1) — chip
        // switcher + badge "Menampilkan: Region X" di header SATU-SATUNYA
        // (`x-warehouse.header`), dipasok lewat composer biar SEMUA halaman
        // gudang (bukan cuma yang listing) otomatis dapat tanpa controller-nya
        // masing-masing diubah. Pilihan aktif dibaca dari session yang ditulis
        // `WarehouseSwitchPopController` — composer ini CUMA baca, gak nulis.
        View::composer('components.warehouse.header', function ($view) {
            $pops = collect();
            $selectedPopId = null;

            if (auth()->check()) {
                $user = auth()->user();
                $access = app(EffectiveAccessService::class);

                $pops = Pop::query()
                    ->warehouse()
                    ->when(! $access->hasAllPopAccess($user), fn ($q) => $q->whereIn('id', $access->getAllowedPopIds($user)))
                    ->orderBy('type')->orderBy('name')
                    ->get();

                $sessionPopId = session('warehouse.pop_id');
                if ($sessionPopId !== null
                    && ($access->hasAllPopAccess($user) || in_array((int) $sessionPopId, $access->getAllowedPopIds($user), true))) {
                    $selectedPopId = (int) $sessionPopId;
                }
            }

            $view->with('warehousePops', $pops)
                ->with('warehouseSelectedPopId', $selectedPopId);
        });
    }
}
