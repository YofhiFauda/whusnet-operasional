<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full overflow-hidden bg-slate-50 dark:bg-slate-900">
<head>
    <meta charset="utf-8">
    {{--
        interactive-widget=resizes-content — sejak Chrome 108, default
        Android jadi `overlays-content`: keyboard virtual OVERLAY konten,
        cuma nge-pan visual viewport, layout viewport gak ikut resize.
        Itu akar bug "background modal ikut kescroll pas keyboard muncul" —
        `position:fixed` (body lock, window.Dialog) ngikutin LAYOUT
        viewport, bukan visual viewport, jadi begitu keduanya kepisah gara2
        overlay-mode itu, overlay dialog ninggalin celah yang nembus ke
        konten di belakang. `resizes-content` balikin perilaku lama: browser
        BENERAN resize viewport pas keyboard buka, jadi CSS fixed/dvh biasa
        otomatis ngikut tanpa perlu JS visualViewport (lihat
        components/dialog.blade.php — itu tetap dipertahankan sebagai
        fallback buat browser yang belum dukung directive ini, mis. iOS
        Safari versi lama).
    --}}
    {{--
        viewport-fit=cover — tanpa ini browser Android/iOS gak ngirim nilai
        env(safe-area-inset-*) yang benar buat PWA standalone (manifest.json
        display: standalone, lihat public/manifest.json). PWA ke-install di
        HP render EDGE-TO-EDGE (gak ada address bar yang otomatis nyisain
        ruang kayak tab browser biasa), jadi status bar (atas) & gesture
        nav bar (bawah) nutupin header/konten kalau shell gak dikasih
        padding env() sendiri — persis bug "konten kepotong" yang gak
        kelihatan di devtools responsive mode (desktop Chrome gak pernah
        render edge-to-edge, env() selalu 0 di situ).
    --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content, viewport-fit=cover">
    <meta name="description" content="@yield('meta_description', 'Sistem Billing dan Operasional ISP Whusnet')">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Dibaca resources/js/image-compress.js: foto yang gagal diperkecil di HP
         dan melebihi batas ini ditolak sebelum upload, bukan sesudahnya. --}}
    <meta name="photo-upload-max-kb" content="{{ \App\Support\UploadLimit::PHOTO_MAX_KB }}">
    {{-- Dibaca resources/js/webpush.js untuk menjawab cek push service worker. --}}
    <meta name="user-id" content="{{ auth()->id() }}">
    @auth
    {{-- Endpoint batch auth Echo (resources/js/echo.js): semua channel badge
         + notifikasi diotorisasi dalam satu request, bukan satu per channel. --}}
    <meta name="broadcast-auth-batch-url" content="{{ route('broadcasting.auth.batch') }}">
    {{-- URL webpush untuk resources/js/webpush.js — dari route(), bukan dirakit klien. --}}
    @php
        $webPushRoutes = [
            'vapidKey' => route('webpush.vapid-key'),
            'subscribe' => route('webpush.subscribe'),
            'unsubscribe' => route('webpush.unsubscribe'),
            'subscriptions' => route('webpush.subscriptions'),
            'test' => route('webpush.test'),
        ];
    @endphp
    <script>
        window.WebPushRoutes = @json($webPushRoutes);
    </script>
    @endauth

    <title>@yield('title', 'Ruang Kerja Whusnet')</title>

    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}?v=2">
    <meta name="theme-color" content="#0f172a">

    {{--
        iOS gak pakai manifest.json buat splash screen PWA (standalone) —
        splash auto-generate-nya cuma jalan kalau ketiga meta ini ada:
        apple-mobile-web-app-capable (standalone mode) + apple-touch-icon
        (sumber ikon splash) + apple-mobile-web-app-status-bar-style.
        Tanpa apple-touch-icon, iOS splash screen kosong/putih polos.

        mobile-web-app-capable = padanan standar. Chrome nge-warn "deprecated"
        kalau cuma ada versi apple-; versi apple- TETAP dipertahankan karena
        iOS/Safari lama masih butuh itu buat mode standalone.
    --}}
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Ruang Kerja">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}?v=2">

    <style>
        html, body {
            height: 100%;
            overflow: hidden;
            overscroll-behavior: none;
        }
    </style>

    {{-- Tema dipasang SEBELUM body dirender supaya tidak ada kedipan putih saat dark mode --}}
    <script>
        if ('scrollRestoration' in history) {
            history.scrollRestoration = 'manual';
        }
        window.scrollTo(0, 0);
        window.addEventListener('focus', function() {
            if (window.scrollY !== 0 || window.scrollX !== 0) {
                window.scrollTo(0, 0);
            }
        });
        /*
         * Pengganti `document.addEventListener('DOMContentLoaded', fn)` untuk
         * script di dalam <body>. hx-boost menukar <body> TANPA page load,
         * jadi DOMContentLoaded cuma nyala sekali seumur dokumen — halaman
         * yang dibuka lewat klik link gak pernah menerimanya dan
         * inisialisasinya diam-diam gak jalan (wizard laporan PSB, tombol
         * Aktivasi, dst. — ADHOC-297).
         *
         * Sesudah dokumen siap, fn ditunda lewat queueMicrotask, bukan
         * dipanggil langsung: htmx mengeksekusi <script> satu per satu
         * SELAGI menyisipkan isi body baru, dan microtask baru jalan setelah
         * seluruh swap selesai (+ setelah Alpine meng-init node baru lewat
         * MutationObserver-nya) — sama seperti jaminan DOMContentLoaded.
         *
         * Didefinisikan di <head> karena <head> tidak ikut ditukar boost:
         * cukup sekali, gak perlu dijaga dari eksekusi ulang.
         */
        window.onPageReady = function (fn) {
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', fn, { once: true });
            } else {
                queueMicrotask(fn);
            }
        };

        /*
         * Pengganti `document/window.addEventListener(type, fn)` untuk script
         * halaman. Target global (document, window, matchMedia) TIDAK ikut
         * ditukar hx-boost, jadi listener yang dipasang script halaman tiap
         * kunjungan menumpuk: Escape menutup modal 3x, `payment-recorded`
         * memproses update 3x, dragover FOP auto-scroll makin cepat, dan
         * closure-nya menahan DOM halaman lama di memori (ADHOC-297 P8).
         *
         * Listener diikat ke `#main-content` saat dipasang. Begitu body ditukar
         * elemen itu lepas dari dokumen ⇒ handler berhenti merespons seketika
         * dan dicopot di `htmx:afterSettle` berikutnya.
         */
        (function () {
            const bindings = [];

            window.pageListen = function (target, type, handler, options) {
                const anchor = document.getElementById('main-content') || document.body;
                const wrapped = function (event) {
                    if (anchor.isConnected) {
                        return handler.call(this, event);
                    }
                };
                target.addEventListener(type, wrapped, options);
                bindings.push({ anchor, target, type, wrapped, options });
            };

            window.pageListen.activeCount = () => bindings.length;

            /*
             * Pengganti `setInterval` untuk script halaman: interval berhenti
             * sendiri pada tick pertama setelah halamannya ditinggal. Dulu
             * countdown verifikasi & timer laporan PSB cuma dibersihkan kalau
             * halaman yang SAMA dibuka lagi — pindah ke menu lain membiarkannya
             * jalan terus di latar belakang (review ADHOC-297 #4).
             */
            window.pageInterval = function (fn, ms) {
                const anchor = document.getElementById('main-content') || document.body;
                const id = setInterval(function () {
                    if (!anchor.isConnected) {
                        clearInterval(id);
                        return;
                    }
                    fn();
                }, ms);
                return id;
            };

            document.addEventListener('htmx:afterSettle', function () {
                for (let i = bindings.length - 1; i >= 0; i--) {
                    const b = bindings[i];
                    if (!b.anchor.isConnected) {
                        b.target.removeEventListener(b.type, b.wrapped, b.options);
                        bindings.splice(i, 1);
                    }
                }
            });
        })();

        (function () {
            const saved = localStorage.getItem('whusnet-theme');
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            if (saved === 'dark' || (!saved && prefersDark)) {
                document.documentElement.classList.add('dark');
            }
        })();

        /* Sidebar ringkas otomatis di tablet/laptop (768–1279px) — Design.md
           §16.1, permintaan user 2026-12-16. Kelas dipasang di <html>, BUKAN
           di #sidebar: <html> tidak ditukar hx-boost, jadi sidebar sudah 72px
           sejak paint pertama tiap pindah halaman. Kalau dipasang via JS di
           #sidebar setelah render, sidebar sempat tampil 256px lalu menyusut
           (kedutan + geser layout di SETIAP navigasi).
           Buka sidebar di rentang ini = kelas `.expanded` di #sidebar, tidak
           disimpan; #sidebar dirender ulang tiap navigasi ⇒ otomatis ringkas
           lagi di halaman berikutnya (keputusan user: "selalu menyempit"). */
        (function () {
            const mq = window.matchMedia('(min-width: 768px) and (max-width: 1279.98px)');
            const apply = function () {
                document.documentElement.classList.toggle('sidebar-compact', mq.matches);
                const sidebar = document.getElementById('sidebar');
                if (sidebar && !mq.matches) {
                    sidebar.classList.remove('expanded');
                }
            };
            apply();
            mq.addEventListener('change', apply);
        })();
    </script>

    <!-- Alpine.js & NProgress: dibundel lewat Vite (resources/js/app.js), bukan CDN.
         Alpine sengaja TIDAK punya tag <script> sendiri lagi — dua sumber sekaligus
         bikin Alpine memperingatkan "detected multiple instances". -->

    <!-- Styles / Scripts -->
    @include('partials.web-fonts')
    @vite(['resources/css/app.css', 'resources/js/app.js'])

</head>
{{--
    hx-boost="true" TANPA hx-target/hx-select — boost nge-swap innerHTML
    SELURUH <body> tiap nav (htmx getTarget() balik document.body kalau
    boosted & tak ada hx-target eksplisit). INI SENGAJA, bukan dihindari:
    sidebar (highlight menu aktif, badge notifikasi/antrean) dirender
    server-side dari `Request::routeIs()` — kalau swap cuma sebagian
    (#main-content doang, percobaan awal 2026-11-04 yang DIBATALKAN),
    sidebar gak ikut ter-render ulang ⇒ menu aktif nyangkut di halaman
    lama. Full-body swap tiap nav justru PERLU supaya sidebar selalu
    sinkron sama URL terkini, sama seperti full page load biasa.

    Konsekuensi full-body swap: SEMUA <script> yang tertanam di body ikut
    tersapu & di-insert ulang (RE-EXECUTE) tiap navigasi — ketauan dari
    console browser user 2026-11-04 nemuin 2 kelas bug:
    (1) `let formToastLock` (top-level) di components/toast.blade.php
    SyntaxError "Identifier ... already declared" begitu nav ke-2 —
    exception itu SYNCHRONOUS, motong seluruh loop insert-script htmx,
    jadi script SESUDAHNYA (termasuk registrasi Alpine punya halaman
    tujuan) gak pernah jalan. Fix: <script> toast.blade.php dikasih
    `id` + `hx-preserve="true"` — htmx lihat elemen lama di DOM dgn id
    sama, PERTAHANKAN yang lama (gak diganti/di-insert ulang), jadi gak
    pernah re-execute. Satu-satunya elemen di body yang butuh ini (sudah
    diaudit: tidak ada top-level `let`/`const`/`class` lain di layout).
    (2) Komponen seperti `<x-ui.pop-filter>`/`<x-ui.wilayah-filter>`/
    queue.blade.php daftar lewat `document.addEventListener('alpine:init',
    ...)` — event itu HANYA nyala SEKALI seumur halaman (pas Alpine.start()
    pertama kali). Re-insert script yg sama via boost nav TIDAK memicu
    event itu lagi ⇒ `Alpine.data()`/`Alpine.store()` gak pernah
    terdaftar ⇒ "popFilter is not defined" dst. Fix: tiap file diubah
    jadi fungsi registrasi yang CEK dulu — kalau `window.Alpine` SUDAH
    ada (kasus nav ke-2+, Alpine sudah start sebelumnya), daftar
    LANGSUNG; kalau belum (kasus full load pertama, script path body
    biasanya kebaca sebelum module Alpine di @@vite jalan), baru nunggu
    'alpine:init' SEKALI. Lihat pop-filter.blade.php/wilayah-filter.blade.php/
    verifications/queue.blade.php/dst untuk pola lengkapnya.
--}}
<body hx-boost="true" hx-history="false" class="h-full overflow-hidden text-slate-800 dark:text-slate-100 antialiased font-sans selection:bg-sky-500 selection:text-white">
{{-- CSS khusus halaman (@push('styles') / @section('styles')). Dulu layout
     tidak merender keduanya, jadi style network/nodes & roles/matrix diam-diam
     dibuang (ADHOC-297 P8). Sengaja di <body>, BUKAN <head>: hx-boost cuma
     menukar <body> — style di <head> gak pernah ikut kalau halamannya dibuka
     lewat klik menu, dan style halaman lama gak pernah dicopot. --}}
@stack('styles')
@yield('styles')

<a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:px-4 focus:py-2 focus:bg-sky-600 focus:text-white focus:rounded-lg focus:shadow-lg focus:font-semibold focus:text-xs">
    Lewati ke konten utama
</a>

{{--
    h-dvh, bukan h-screen (=100vh): di real device, address bar mobile
    muncul-hilang bikin 100vh statis lebih tinggi dari area kelihatan.
    Shell ini jadi lebih tinggi dari viewport asli → browser nampilin
    scrollbar body beneran, dan halaman "app-shell" kayak Worksheet
    Ticketing (yang ngandelin h-full/overflow-hidden internal, BUKAN
    scroll body) jadi ikut kescroll dari luar. Kontainernya sendiri gak
    salah (overflow-hidden + flex tetap bener), yang salah unit tinggi
    acuannya. dvh reaktif ke toolbar browser, jadi shell selalu pas.

    pt-[env(safe-area-inset-top)]/pb-[env(safe-area-inset-bottom)] — dorong
    SELURUH shell (header + <main>) masuk dari status bar/gesture nav bar HP
    pas PWA standalone render edge-to-edge (lihat komentar viewport-fit di
    <head>). `env()` balik 0 di browser yang gak punya unsafe area (desktop,
    devtools responsive, HP tanpa notch/gesture bar) — aman dipasang permanen.
--}}
<div class="flex h-dvh overflow-hidden bg-slate-50 dark:bg-slate-900 pt-[env(safe-area-inset-top)] pb-[env(safe-area-inset-bottom)]">

    {{-- ═══════════════════════════════════════════════════════
         SIDEBAR — Design.md §1.2, §3.1–3.3, §18.4
         Expanded 256px (w-64), Collapsed 72px (4.5rem), Mobile Drawer 280px.
         pt-/pb-safe sendiri karena <aside> fixed di mobile drawer.
    ═══════════════════════════════════════════════════════ --}}
    <aside id="sidebar"
           aria-label="Navigasi Utama"
           class="sidebar-light fixed inset-y-0 left-0 z-50 md:z-auto w-[280px] md:w-64 flex flex-col justify-between
                  pt-[env(safe-area-inset-top)] pb-[env(safe-area-inset-bottom)]
                  transition-transform duration-200 md:static md:translate-x-0 md:pt-0 md:pb-0 -translate-x-full">

        {{-- Brand Header (64px — sejajar Topbar) --}}
        <div class="h-16 flex items-center justify-between px-4 border-b border-slate-200/80 dark:border-slate-700/80 shrink-0 brand-container">
            <a href="/" class="flex items-center gap-3 brand-link group focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-600/40 rounded-lg">
                <img src="{{ asset('logo.svg') }}" alt="Whusnet Logo" class="w-8 h-8 object-contain shrink-0">
                <div class="flex flex-col sidebar-text">
                    <span class="font-bold text-slate-900 dark:text-slate-50 text-sm leading-none tracking-tight">RUANG KERJA</span>
                    <span class="text-[10px] font-semibold text-sky-700 dark:text-sky-400 tracking-[0.12em] uppercase mt-1">WHUSNET</span>
                </div>
            </a>
            <button type="button"
                    onclick="toggleSidebar()"
                    class="md:hidden p-1.5 text-slate-400 hover:text-slate-600 dark:text-slate-400 dark:hover:text-slate-200 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700/60 transition-colors cursor-pointer"
                    title="Tutup Menu"
                    aria-label="Tutup menu navigasi">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        {{-- Navigation Links --}}
        <nav aria-label="Menu Sidebar" class="flex-1 overflow-y-auto px-3 py-3 space-y-4 custom-scrollbar">

            {{-- ── Dashboard (top-level item) ── --}}
            @if(auth()->user()->hasPermission('dashboard.view'))
            <div>
                <a href="/" title="Dashboard"
                   aria-current="{{ Request::is('/') ? 'page' : 'false' }}"
                   class="sidebar-nav-item {{ Request::is('/') ? 'sidebar-nav-item-active' : '' }}">
                    <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                        <svg class="h-[18px] w-[18px] shrink-0 {{ Request::is('/') ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>
                        </svg>
                        <span class="sidebar-text truncate">Dashboard</span>
                    </div>
                </a>
            </div>
            @endif

            {{-- ── Group: PELANGGAN & KOMERSIAL ── --}}
            @if(auth()->user()->hasPermission('customers.view') || auth()->user()->hasPermission('customers.create') || auth()->user()->hasPermission('customers.import.import') || auth()->user()->hasPermission('customers.import.view') || auth()->user()->hasPermission('customers.import') || auth()->user()->hasPermission('customers.detail.survey.view') || auth()->user()->hasPermission('customers.detail.installation.view') || auth()->user()->hasPermission('customers.terminated.view') || auth()->user()->hasPermission('customers.failed.view') || auth()->user()->hasPermission('customer_cable_crossings.view') || auth()->user()->hasPermission('customer_registration_verification.view') || auth()->user()->hasPermission('creq_billing_verification.view') || auth()->user()->hasPermission('customers.isolir_queue.view') || auth()->user()->hasPermission('customers.isolir_payment_claims.view') || auth()->user()->hasPermission('customers.package_change_requests.view') || auth()->user()->hasPermission('customer_acquisitions.view') || auth()->user()->hasPermission('sales_omset_dashboard.view') || auth()->user()->hasPermission('agents.view') || auth()->user()->hasPermission('package_restrictions.view') || auth()->user()->hasPermission('business_development_verification.view') || auth()->user()->hasPermission('business_customers.view'))
            <div>
                <div class="sidebar-group-header px-2.5 pt-1 pb-1.5">
                    <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-[0.08em] sidebar-text">Pelanggan &amp; Komersial</p>
                    <div class="sidebar-divider hidden border-t border-slate-200 dark:border-slate-700 my-1.5"></div>
                </div>
                <div class="space-y-1">

                    {{-- Item 1: Pelanggan (Data & Siklus Hidup) --}}
                    @if(auth()->user()->hasPermission('customers.view') || auth()->user()->hasPermission('customers.create') || auth()->user()->hasPermission('customers.import.import') || auth()->user()->hasPermission('customers.import.view') || auth()->user()->hasPermission('customers.import') || auth()->user()->hasPermission('customers.failed.view') || auth()->user()->hasPermission('customers.terminated.view') || auth()->user()->hasPermission('customer_cable_crossings.view'))
                    @php
                        $isPelangganActive = (Request::is('customers*') && !Request::is('customers/isolir-queue*')) || Request::routeIs('customer-cable-crossings.*');
                    @endphp
                    <div>
                        <button type="button"
                                onclick="toggleSubmenu('submenu-pelanggan', 'chevron-pelanggan')"
                                aria-expanded="{{ $isPelangganActive ? 'true' : 'false' }}"
                                aria-controls="submenu-pelanggan"
                                title="Pelanggan"
                                class="sidebar-nav-item {{ $isPelangganActive ? 'sidebar-nav-item-active' : '' }}">
                            <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                                <svg class="h-[18px] w-[18px] shrink-0 {{ $isPelangganActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path stroke-linecap="round" stroke-linejoin="round" d="M22 21v-2a4 4 0 0 0-3-3.87"/><path stroke-linecap="round" stroke-linejoin="round" d="M16 3.13a4 4 0 0 1 0 7.75"/>
                                </svg>
                                <span class="sidebar-text truncate">Pelanggan</span>
                            </div>
                            <div class="sidebar-right-slot flex items-center gap-1.5 shrink-0">
                                <svg id="chevron-pelanggan"
                                     class="chevron-icon h-3.5 w-3.5 shrink-0 {{ $isPelangganActive ? 'rotate-180 text-sky-600 dark:text-sky-400' : 'text-slate-400 dark:text-slate-500' }}"
                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </div>
                        </button>

                        <div id="submenu-pelanggan"
                             class="submenu-container {{ $isPelangganActive ? 'is-open' : '' }}">
                            <div class="submenu-inner mt-1 ml-4 border-l border-slate-200 dark:border-slate-700 space-y-0.5 py-0.5">
                                @if(auth()->user()->hasPermission('customers.view'))
                                @php $isListPelanggan = Request::is('customers') && !Request::is('customers/create') && !Request::is('customers/import') && !request()->has('status_group'); @endphp
                                <a href="/customers"
                                   aria-current="{{ $isListPelanggan ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ $isListPelanggan ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">List Pelanggan</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('customers.create'))
                                <a href="/customers/create"
                                   aria-current="{{ Request::is('customers/create') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('customers/create') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Registrasi Pelanggan</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('customers.import.import') || auth()->user()->hasPermission('customers.import.view') || auth()->user()->hasPermission('customers.import'))
                                <a href="/customers/import"
                                   aria-current="{{ Request::is('customers/import') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('customers/import') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Import Pelanggan</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('customers.failed.view'))
                                <a href="{{ route('customers.failed') }}"
                                   aria-current="{{ Request::routeIs('customers.failed') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('customers.failed') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Pelanggan Gagal</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('customers.terminated.view'))
                                <a href="{{ route('customers.terminated') }}"
                                   aria-current="{{ Request::routeIs('customers.terminated') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('customers.terminated') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Pelanggan Putus</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('customer_cable_crossings.view'))
                                <a href="{{ route('customer-cable-crossings.index') }}"
                                   aria-current="{{ Request::routeIs('customer-cable-crossings.*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('customer-cable-crossings.*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Kabel Melintang Jalan</span>
                                </a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif

                    {{-- Item 2: Antrean & Layanan (Onboarding, Verifikasi & Isolir) --}}
                    @if(auth()->user()->hasPermission('customer_registration_verification.view') || auth()->user()->hasPermission('creq_billing_verification.view') || auth()->user()->hasPermission('customers.detail.survey.view') || auth()->user()->hasPermission('customers.detail.installation.view') || auth()->user()->hasPermission('customers.isolir_queue.view') || auth()->user()->hasPermission('customers.isolir_payment_claims.view') || auth()->user()->hasPermission('customers.package_change_requests.view'))
                    @php
                        $isLayananActive = Request::is('customer-registration-verifications*') || Request::is('tasks-creq-billing*') || Request::is('surveys*') || Request::is('verifications*') || Request::is('customers/isolir-queue*') || Request::is('isolir-payment-claims*') || Request::is('package-change-requests*');
                        $badgePelangganTotal = ($badge_registration_verification_count ?? 0) + ($badge_creq_billing_verification_count ?? 0) + ($badge_survey_count ?? 0) + ($badge_verification_count ?? 0);
                    @endphp
                    <div>
                        <button type="button"
                                onclick="toggleSubmenu('submenu-layanan', 'chevron-layanan')"
                                aria-expanded="{{ $isLayananActive ? 'true' : 'false' }}"
                                aria-controls="submenu-layanan"
                                title="Antrean & Layanan"
                                class="sidebar-nav-item {{ $isLayananActive ? 'sidebar-nav-item-active' : '' }}">
                            <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                                <svg class="h-[18px] w-[18px] shrink-0 {{ $isLayananActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                                </svg>
                                <span class="sidebar-text truncate">Antrean &amp; Layanan</span>
                            </div>
                            <div class="sidebar-right-slot flex items-center gap-1.5 shrink-0">
                                <span id="badge-pelanggan-total" class="sidebar-parent-badge font-mono tabular-nums px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-amber-600 text-white leading-none {{ $badgePelangganTotal > 0 ? '' : 'hidden' }}">{{ $badgePelangganTotal }}</span>
                                <svg id="chevron-layanan"
                                     class="chevron-icon h-3.5 w-3.5 shrink-0 {{ $isLayananActive ? 'rotate-180 text-sky-600 dark:text-sky-400' : 'text-slate-400 dark:text-slate-500' }}"
                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </div>
                        </button>

                        <div id="submenu-layanan"
                             class="submenu-container {{ $isLayananActive ? 'is-open' : '' }}">
                            <div class="submenu-inner mt-1 ml-4 border-l border-slate-200 dark:border-slate-700 space-y-0.5 py-0.5">
                                @if(auth()->user()->hasPermission('customer_registration_verification.view'))
                                <a href="{{ route('customer-registration-verifications.index') }}"
                                   aria-current="{{ Request::is('customer-registration-verifications*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('customer-registration-verifications*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Verifikasi Registrasi</span>
                                    <span id="badge-registration-verification"
                                          data-count-url="{{ route('customer-registration-verifications.badge-count') }}"
                                          data-pop-ids='@json($badge_registration_verification_pop_ids ?? [])'
                                          class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 text-[10px] font-semibold px-1.5 py-0.5 leading-none {{ ($badge_registration_verification_count ?? 0) > 0 ? '' : 'hidden' }}">{{ $badge_registration_verification_count ?? 0 }}</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('customers.detail.survey.view'))
                                <a href="{{ route('surveys.queue') }}"
                                   aria-current="{{ Request::routeIs('surveys.queue') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('surveys.queue') ? 'sidebar-subitem-active' : '' }}">
                                    <span>Antrean Survey</span>
                                    @if(isset($badge_survey_count) && $badge_survey_count > 0)
                                        <span class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-sky-50 text-sky-700 border border-sky-200 dark:bg-sky-900/30 dark:text-sky-300 dark:border-sky-800 text-[10px] font-semibold px-1.5 py-0.5 leading-none">{{ $badge_survey_count }}</span>
                                    @endif
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('customers.detail.installation.view'))
                                <a href="{{ route('verifications.queue') }}"
                                   aria-current="{{ Request::routeIs('verifications.queue') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('verifications.queue') ? 'sidebar-subitem-active' : '' }}">
                                    <span>Verif &amp; Pemasangan</span>
                                    @if(isset($badge_verification_count) && $badge_verification_count > 0)
                                        <span class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-sky-50 text-sky-700 border border-sky-200 dark:bg-sky-900/30 dark:text-sky-300 dark:border-sky-800 text-[10px] font-semibold px-1.5 py-0.5 leading-none">{{ $badge_verification_count }}</span>
                                    @endif
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('creq_billing_verification.view'))
                                <a href="{{ route('tasks.creq-billing.index') }}"
                                   aria-current="{{ Request::is('tasks-creq-billing*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('tasks-creq-billing*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Verifikasi Biaya C-REQ</span>
                                    @if(isset($badge_creq_billing_verification_count) && $badge_creq_billing_verification_count > 0)
                                        <span class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 text-[10px] font-semibold px-1.5 py-0.5 leading-none">{{ $badge_creq_billing_verification_count }}</span>
                                    @endif
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('customers.isolir_queue.view'))
                                <a href="{{ route('customers.isolir-queue.index') }}"
                                   aria-current="{{ Request::routeIs('customers.isolir-queue.index') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('customers.isolir-queue.index') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Monitoring Isolir</span>
                                    <span id="badge-isolir-queue"
                                          data-count-url="{{ route('customers.isolir-queue.badge-count') }}"
                                          data-pop-ids='@json($badge_isolir_queue_pop_ids ?? [])'
                                          data-channels='@json(\App\Support\IsolirQueueRealtimeChannels::for(auth()->user()))'
                                          class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800 text-[10px] font-semibold px-1.5 py-0.5 leading-none {{ ($badge_isolir_queue_count ?? 0) > 0 ? '' : 'hidden' }}">{{ $badge_isolir_queue_count ?? 0 }}</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('customers.isolir_payment_claims.view'))
                                @php
                                    $badgeNocClaimCount = auth()->user()->hasPermission('customers.isolir_payment_claims.approve')
                                        ? \App\Models\IsolationPaymentClaim::query()->applyUserScope()->where('status', \App\Enums\IsolationPaymentClaimStatus::MENUNGGU_VERIFIKASI->value)->count()
                                        : 0;
                                @endphp
                                <a href="{{ route('isolir-payment-claims.index') }}"
                                   aria-current="{{ Request::routeIs('isolir-payment-claims.*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('isolir-payment-claims.*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Verifikasi Bayar NOC</span>
                                    @if($badgeNocClaimCount > 0)
                                    <span class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 text-[10px] font-semibold px-1.5 py-0.5 leading-none">{{ $badgeNocClaimCount }}</span>
                                    @endif
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('customers.package_change_requests.view'))
                                @php
                                    $badgePackageRequestCount = auth()->user()->hasPermission('customers.package_change_requests.approve')
                                        ? \App\Models\PackageChangeRequest::query()->applyUserScope()->where('status', \App\Enums\PackageChangeRequestStatus::MENUNGGU->value)->count()
                                        : 0;
                                @endphp
                                <a href="{{ route('package-change-requests.index') }}"
                                   aria-current="{{ Request::routeIs('package-change-requests.*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('package-change-requests.*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Request Upgrade/Downgrade</span>
                                    @if($badgePackageRequestCount > 0)
                                    <span class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 text-[10px] font-semibold px-1.5 py-0.5 leading-none">{{ $badgePackageRequestCount }}</span>
                                    @endif
                                </a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif

                    {{-- Item 3: Business Development --}}
                    @if(auth()->user()->hasPermission('customer_acquisitions.view') || auth()->user()->hasPermission('sales_omset_dashboard.view') || auth()->user()->hasPermission('agents.view') || auth()->user()->hasPermission('package_restrictions.view') || auth()->user()->hasPermission('business_development_verification.view') || auth()->user()->hasPermission('business_customers.view'))
                    @php
                        // Laporan Bisnis (/business-development/reports*) menunya di grup Laporan Operasional, bukan di sini.
                        $isBusdevActive = Request::is('customer-acquisitions*') || (Request::is('business-development*') && ! Request::is('business-development/reports*')) || Request::is('business-development-verifications*');
                        $badgeBusdevTotal = $badge_business_development_verification_count ?? 0;
                    @endphp
                    <div>
                        <button type="button"
                                onclick="toggleSubmenu('submenu-busdev', 'chevron-busdev')"
                                aria-expanded="{{ $isBusdevActive ? 'true' : 'false' }}"
                                aria-controls="submenu-busdev"
                                title="Business Development"
                                class="sidebar-nav-item {{ $isBusdevActive ? 'sidebar-nav-item-active' : '' }}">
                            <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                                <svg class="h-[18px] w-[18px] shrink-0 {{ $isBusdevActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <rect x="3" y="7" width="18" height="13" rx="2"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                                </svg>
                                <span class="sidebar-text truncate">Business Development</span>
                            </div>
                            <div class="sidebar-right-slot flex items-center gap-1.5 shrink-0">
                                @if($badgeBusdevTotal > 0)
                                    <span class="sidebar-parent-badge font-mono tabular-nums px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-amber-600 text-white leading-none">{{ $badgeBusdevTotal }}</span>
                                @endif
                                <svg id="chevron-busdev"
                                     class="chevron-icon h-3.5 w-3.5 shrink-0 {{ $isBusdevActive ? 'rotate-180 text-sky-600 dark:text-sky-400' : 'text-slate-400 dark:text-slate-500' }}"
                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </div>
                        </button>
                        <div id="submenu-busdev"
                             class="submenu-container {{ $isBusdevActive ? 'is-open' : '' }}">
                            <div class="submenu-inner mt-1 ml-4 border-l border-slate-200 dark:border-slate-700 space-y-0.5 py-0.5">
                                @if(auth()->user()->hasPermission('customer_acquisitions.view'))
                                <a href="{{ route('customer-acquisitions.index') }}"
                                   aria-current="{{ Request::is('customer-acquisitions*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('customer-acquisitions*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Pelanggan Aktif &lt; 30 Hari</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('business_development_verification.view'))
                                <a href="{{ route('business-development-verifications.index') }}"
                                   aria-current="{{ Request::is('business-development-verifications*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('business-development-verifications*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Menunggu Verifikasi BD</span>
                                    @if(($badge_business_development_verification_count ?? 0) > 0)
                                        <span data-badge="bd-verification" class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 text-[10px] font-semibold px-1.5 py-0.5 leading-none">{{ $badge_business_development_verification_count }}</span>
                                    @endif
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('business_customers.view'))
                                <a href="{{ route('business-development.business-customers.index') }}"
                                   aria-current="{{ Request::is('business-development/business-customers*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('business-development/business-customers*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">List Pelanggan Bisnis</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('sales_omset_dashboard.view'))
                                <a href="{{ route('business-development.sales-omset.index') }}"
                                   aria-current="{{ Request::is('business-development/sales-omset*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('business-development/sales-omset*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Omset Sales</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('agents.view'))
                                <a href="{{ route('business-development.agents.index') }}"
                                   aria-current="{{ Request::is('business-development/agents*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('business-development/agents*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Daftar Agent</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('package_restrictions.view'))
                                <a href="{{ route('business-development.package-restrictions.index') }}"
                                   aria-current="{{ Request::is('business-development/package-restrictions*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('business-development/package-restrictions*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Restriksi Paket</span>
                                </a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif
                </div>
            </div>
            @endif

            {{-- ── Group: KEUANGAN & PENAGIHAN ── --}}
            @if(auth()->user()->hasPermission('invoices.view') || auth()->user()->hasPermission('payments.view') || auth()->user()->hasPermission('collector_worksheet.view') || auth()->user()->hasPermission('cash_deposit.view') || (auth()->user()->isTechnicianPayer() && auth()->user()->hasPermission('kolektor.pay')) || (auth()->user()->hasPermission('kolektor.view') && ! auth()->user()->isTechnicianPayer()))
            <div>
                <div class="sidebar-group-header px-2.5 pt-1 pb-1.5">
                    <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-[0.08em] sidebar-text">Keuangan &amp; Penagihan</p>
                    <div class="sidebar-divider hidden border-t border-slate-200 dark:border-slate-700 my-1.5"></div>
                </div>
                <div class="space-y-1">

                    @if(auth()->user()->hasPermission('invoices.view'))
                    <a href="{{ route('invoices.belum-lunas') }}" title="Tagihan"
                       aria-current="{{ Request::is('invoices*') ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ Request::is('invoices*') ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ Request::is('invoices*') ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M14 8H8"/><path d="M16 12H8"/><path d="M13 16H8"/>
                            </svg>
                            <span class="sidebar-text truncate">Tagihan</span>
                        </div>
                    </a>
                    @endif

                    @if(auth()->user()->hasPermission('payments.view'))
                    @php $isPaymentsActive = Request::routeIs('payments.index') || (Request::is('payments*') && !Request::routeIs('payments.overpay')); @endphp
                    <a href="{{ route('payments.index') }}" title="Pembayaran"
                       aria-current="{{ $isPaymentsActive ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ $isPaymentsActive ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ $isPaymentsActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path stroke-linecap="round" stroke-linejoin="round" d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>
                            </svg>
                            <span class="sidebar-text truncate">Pembayaran</span>
                        </div>
                    </a>

                    <a href="{{ route('payments.overpay') }}" title="Overpay"
                       aria-current="{{ Request::routeIs('payments.overpay') ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ Request::routeIs('payments.overpay') ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ Request::routeIs('payments.overpay') ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="sidebar-text truncate">Overpay</span>
                        </div>
                    </a>
                    @endif

                    @if(auth()->user()->hasPermission('collector_worksheet.view'))
                    @php $isWorksheetAdminActive = Request::is('collector-worksheet*') || Request::is('payment-batches*'); @endphp
                    <a href="{{ route('collector-worksheet.index', ['pending_deposits' => 1]) }}" title="Worksheet Admin (Kolektor)"
                       aria-current="{{ $isWorksheetAdminActive ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ $isWorksheetAdminActive ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ $isWorksheetAdminActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a4 4 0 0 0-3-3.87M9 20H4v-2a4 4 0 0 1 3-3.87m6-8.13a4 4 0 1 1 0 8 4 4 0 0 1 0-8Zm6 8a4 4 0 1 1 0-8"/>
                            </svg>
                            <span class="sidebar-text truncate">Worksheet Admin</span>
                        </div>
                        @if(($badge_collector_deposit_count ?? 0) > 0)
                        <span data-badge="collector-deposit" class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 px-1.5 py-0.5 text-[10px] font-semibold leading-none">{{ $badge_collector_deposit_count }}</span>
                        @endif
                    </a>
                    @endif

                    @if(auth()->user()->hasPermission('cash_deposit.view'))
                    <a href="{{ route('cash-deposits.index', ['status' => 'menunggu']) }}" title="Setoran Kas (Admin → Owner/Bank)"
                       aria-current="{{ Request::is('cash-deposits*') ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ Request::is('cash-deposits*') ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ Request::is('cash-deposits*') ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 0 0 3-3V8a3 3 0 0 0-3-3H6a3 3 0 0 0-3 3v8a3 3 0 0 0 3 3Z"/>
                            </svg>
                            <span class="sidebar-text truncate">Setoran Kas</span>
                        </div>
                        @if(($badge_cash_deposit_count ?? 0) > 0)
                        <span data-badge="cash-deposit" class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 px-1.5 py-0.5 text-[10px] font-semibold leading-none">{{ $badge_cash_deposit_count }}</span>
                        @endif
                    </a>
                    @endif

                    @if(auth()->user()->isTechnicianPayer() && auth()->user()->hasPermission('kolektor.pay'))
                    <a href="{{ route('technician-payments.index') }}" title="Catat Pembayaran"
                       aria-current="{{ Request::is('technician-payments*') ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ Request::is('technician-payments*') ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ Request::is('technician-payments*') ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2m2 4h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H9a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2zm7-5a2 2 0 1 1-4 0 2 2 0 0 1 4 0z"/>
                            </svg>
                            <span class="sidebar-text truncate">Catat Pembayaran</span>
                        </div>
                    </a>
                    @endif

                    @if(auth()->user()->hasPermission('kolektor.view') && ! auth()->user()->isTechnicianPayer())
                    <a href="{{ route('collector-worklist.index') }}" title="Worklist Kolektor"
                       aria-current="{{ Request::is('collector-worklist*') ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ Request::is('collector-worklist*') ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ Request::is('collector-worklist*') ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-6 9 2 2 4-4"/>
                            </svg>
                            <span class="sidebar-text truncate">Worklist Kolektor</span>
                        </div>
                    </a>
                    @endif

                    {{-- Worksheet Agent: kolektor atas agent-agentnya; admin/owner/pop_admin
                         melihat semua agent dalam scope Region-nya. Syarat admin sama dengan
                         gerbang AgentWorksheetController (collector_worksheet.view) —
                         menu yang tampil tapi halamannya 403 lebih buruk dari tak ada menu. --}}
                    @if(auth()->user()->hasPermission('agent_worksheet.view') && (auth()->user()->isCollector() || auth()->user()->hasPermission('collector_worksheet.view')))
                    <a href="{{ route('agent-worksheet.index') }}" title="Worksheet Agent"
                       aria-current="{{ Request::is('agent-worksheet*') ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ Request::is('agent-worksheet*') ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ Request::is('agent-worksheet*') ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 0 0-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 0 1 5.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 0 1 9.288 0M15 7a3 3 0 1 1-6 0 3 3 0 0 1 6 0z"/>
                            </svg>
                            <span class="sidebar-text truncate">Worksheet Agent</span>
                        </div>
                        @if(($badge_agent_deposit_count ?? 0) > 0)
                        <span data-badge="agent-deposit" title="Setoran agent menunggu Anda hitung" class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 px-1.5 py-0.5 text-[10px] font-semibold leading-none">{{ $badge_agent_deposit_count }}</span>
                        @endif
                    </a>
                    @endif
                </div>
            </div>
            @endif

            {{-- ── Group: JARINGAN & LAPANGAN ── --}}
            @if(auth()->user()->hasPermission('task.view.all') || auth()->user()->hasPermission('task.view.own') || auth()->user()->hasPermission('fop_analytics.view') || auth()->user()->hasPermission('device_retrieval_review.view') || auth()->user()->hasPermission('tickets.view') || auth()->user()->hasPermission('tickets.create') || auth()->user()->hasPermission('tickets.selesai.view') || auth()->user()->hasPermission('tickets.dibatalkan.view') || auth()->user()->hasPermission('tickets.history.view') || auth()->user()->hasPermission('noc_worksheet.view') || auth()->user()->hasPermission('noc_dashboard.view') || auth()->user()->hasPermission('network_nodes.view') || auth()->user()->hasPermission('network_cables.view'))
            <div>
                <div class="sidebar-group-header px-2.5 pt-1 pb-1.5">
                    <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-[0.08em] sidebar-text">Jaringan &amp; Lapangan</p>
                    <div class="sidebar-divider hidden border-t border-slate-200 dark:border-slate-700 my-1.5"></div>
                </div>
                <div class="space-y-1">

                    @if(auth()->user()->hasPermission('task.view.all') || auth()->user()->hasPermission('task.view.own') || auth()->user()->hasPermission('fop_analytics.view') || auth()->user()->hasPermission('device_retrieval_review.view'))
                    @if(auth()->user()->hasPermission('task.view.all') || auth()->user()->hasPermission('fop_analytics.view') || auth()->user()->hasPermission('device_retrieval_review.view'))
                    @php
                        $isTasksActive = Request::is('tasks*') || Request::is('fop*');
                    @endphp
                    <div>
                        <button type="button"
                                onclick="toggleSubmenu('submenu-tasks', 'chevron-tasks')"
                                aria-expanded="{{ $isTasksActive ? 'true' : 'false' }}"
                                aria-controls="submenu-tasks"
                                title="Penjadwalan Teknis"
                                class="sidebar-nav-item {{ $isTasksActive ? 'sidebar-nav-item-active' : '' }}">
                            <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                                <svg class="h-[18px] w-[18px] shrink-0 {{ $isTasksActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m3 17 2 2 4-4"/><path stroke-linecap="round" stroke-linejoin="round" d="m3 7 2 2 4-4"/><path d="M13 6h8"/><path d="M13 12h8"/><path d="M13 18h8"/>
                                </svg>
                                <span class="sidebar-text truncate">Penjadwalan Teknis</span>
                            </div>
                            <div class="sidebar-right-slot flex items-center gap-1.5 shrink-0">
                                @if(($badge_retrieval_review_count ?? 0) > 0)
                                <span class="sidebar-parent-badge font-mono tabular-nums rounded-full bg-rose-600 px-1.5 py-0.5 text-[10px] font-semibold text-white leading-none">{{ $badge_retrieval_review_count }}</span>
                                @endif
                                <svg id="chevron-tasks"
                                     class="chevron-icon h-3.5 w-3.5 shrink-0 {{ $isTasksActive ? 'rotate-180 text-sky-600 dark:text-sky-400' : 'text-slate-400 dark:text-slate-500' }}"
                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </div>
                        </button>
                        <div id="submenu-tasks"
                             class="submenu-container {{ $isTasksActive ? 'is-open' : '' }}">
                            <div class="submenu-inner mt-1 ml-4 border-l border-slate-200 dark:border-slate-700 space-y-0.5 py-0.5">
                                @if(auth()->user()->hasPermission('task.view.all'))
                                <a href="{{ route('fop.dashboard') }}"
                                   aria-current="{{ Request::routeIs('fop.dashboard') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('fop.dashboard') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">FOP Dashboard</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('fop_analytics.view'))
                                <a href="{{ route('fop.analytics') }}"
                                   aria-current="{{ Request::routeIs('fop.analytics') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('fop.analytics') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Dashboard Analitik FOP</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('fop_tasks.view'))
                                <a href="{{ route('fop-tasks.index') }}"
                                   aria-current="{{ Request::routeIs('fop-tasks.index') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('fop-tasks.index') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Task FOP</span>
                                </a>
                                <a href="{{ route('fop-tasks.history') }}"
                                   aria-current="{{ Request::routeIs('fop-tasks.history') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('fop-tasks.history') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Riwayat Task FOP</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('device_retrieval_review.view'))
                                <a href="{{ route('device-retrieval-reviews.index') }}"
                                   aria-current="{{ Request::routeIs('device-retrieval-reviews.*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('device-retrieval-reviews.*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Review Penarikan Alat</span>
                                    @if(($badge_retrieval_review_count ?? 0) > 0)<span data-badge="retrieval-review" class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800 px-1.5 py-0.5 text-[10px] font-semibold leading-none">{{ $badge_retrieval_review_count }}</span>@endif
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('task.view.own'))
                                <a href="{{ route('tasks.own') }}"
                                   aria-current="{{ Request::routeIs('tasks.own') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('tasks.own') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Task Saya</span>
                                </a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @else
                    <a href="{{ route('tasks.own') }}" title="Task Saya"
                       aria-current="{{ Request::routeIs('tasks.own') ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ Request::routeIs('tasks.own') ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ Request::routeIs('tasks.own') ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m3 17 2 2 4-4"/><path d="M13 6h8"/><path d="M13 12h8"/><path d="M13 18h8"/>
                            </svg>
                            <span class="sidebar-text truncate">Task Saya</span>
                        </div>
                    </a>
                    @endif
                    @endif

                    @if(auth()->user()->hasPermission('tickets.view') || auth()->user()->hasPermission('tickets.create') || auth()->user()->hasPermission('tickets.selesai.view') || auth()->user()->hasPermission('tickets.dibatalkan.view') || auth()->user()->hasPermission('tickets.history.view') || auth()->user()->hasPermission('noc_worksheet.view') || auth()->user()->hasPermission('noc_dashboard.view'))
                    @php
                        $isTicketingActive = Request::is('tickets*') || Request::is('noc/*');
                    @endphp
                    <div>
                        <button type="button"
                                onclick="toggleSubmenu('submenu-ticketing', 'chevron-ticketing')"
                                aria-expanded="{{ $isTicketingActive ? 'true' : 'false' }}"
                                aria-controls="submenu-ticketing"
                                title="Ticketing"
                                class="sidebar-nav-item {{ $isTicketingActive ? 'sidebar-nav-item-active' : '' }}">
                            <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                                <svg class="h-[18px] w-[18px] shrink-0 {{ $isTicketingActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 11h3a1 1 0 0 1 1 1v5a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 11h-3a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1h2a1 1 0 0 0 1-1z"/><path stroke-linecap="round" stroke-linejoin="round" d="M3 11a9 9 0 1 1 18 0"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 16v2a4 4 0 0 1-4 4h-5"/>
                                </svg>
                                <span class="sidebar-text truncate">Ticketing</span>
                            </div>
                            <div class="sidebar-right-slot flex items-center gap-1.5 shrink-0">
                                <svg id="chevron-ticketing"
                                     class="chevron-icon h-3.5 w-3.5 shrink-0 {{ $isTicketingActive ? 'rotate-180 text-sky-600 dark:text-sky-400' : 'text-slate-400 dark:text-slate-500' }}"
                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </div>
                        </button>
                        <div id="submenu-ticketing"
                             class="submenu-container {{ $isTicketingActive ? 'is-open' : '' }}">
                            <div class="submenu-inner mt-1 ml-4 border-l border-slate-200 dark:border-slate-700 space-y-0.5 py-0.5">
                                @if(auth()->user()->hasPermission('tickets.create'))
                                <a href="{{ route('tickets.create') }}"
                                   aria-current="{{ Request::routeIs('tickets.create') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('tickets.create') ? 'sidebar-subitem-active' : '' }}">
                                    <span>Worksheet Helpdesk</span>
                                </a>
                                @endif

                                @if(auth()->user()->hasPermission('noc_worksheet.view'))
                                <a href="{{ route('noc.worksheet') }}"
                                   aria-current="{{ Request::routeIs('noc.worksheet*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('noc.worksheet*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Worksheet NOC</span>
                                </a>
                                @endif

                                @if(auth()->user()->hasPermission('noc_dashboard.view'))
                                <a href="{{ route('noc.dashboard') }}"
                                   aria-current="{{ Request::routeIs('noc.dashboard') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('noc.dashboard') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Dashboard NOC</span>
                                </a>
                                @endif

                                @if(auth()->user()->hasPermission('tickets.selesai.view'))
                                <a href="{{ route('tickets.selesai') }}"
                                   aria-current="{{ Request::routeIs('tickets.selesai') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('tickets.selesai') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Ticket Selesai</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('tickets.dibatalkan.view'))
                                <a href="{{ route('tickets.dibatalkan') }}"
                                   aria-current="{{ Request::routeIs('tickets.dibatalkan') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('tickets.dibatalkan') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Ticket Dibatalkan</span>
                                </a>
                                @endif

                                @if(auth()->user()->hasPermission('tickets.history.view'))
                                <a href="{{ route('tickets.history') }}"
                                   aria-current="{{ Request::routeIs('tickets.history') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('tickets.history') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">History Ticketing</span>
                                </a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif

                    @can('network_nodes.view')
                    @php $isNodesActive = Request::routeIs('network.nodes.*') || Request::routeIs('network.node-ports.*'); @endphp
                    <a href="{{ route('network.nodes.index') }}" title="Master Node Jaringan"
                       aria-current="{{ $isNodesActive ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ $isNodesActive ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ $isNodesActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/>
                            </svg>
                            <span class="sidebar-text truncate">Master Node Jaringan</span>
                        </div>
                        @if(($badge_node_attention_count ?? 0) > 0)
                            <span id="node-attention-count" class="sidebar-badge font-mono tabular-nums shrink-0 bg-sky-50 text-sky-700 border border-sky-200 dark:bg-sky-900/30 dark:text-sky-300 dark:border-sky-800 text-[10px] font-semibold px-1.5 py-0.5 rounded-full leading-none" title="Node dengan perangkat baru terpasang">{{ $badge_node_attention_count }}</span>
                        @endif
                    </a>

                    <a href="{{ route('network.map.index') }}" title="Peta Infrastruktur"
                       aria-current="{{ Request::routeIs('network.map.*') ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ Request::routeIs('network.map.*') ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ Request::routeIs('network.map.*') ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/>
                            </svg>
                            <span class="sidebar-text truncate">Peta Infrastruktur</span>
                        </div>
                    </a>
                    @endcan

                    @can('network_cables.view')
                    <a href="{{ route('network.cables.index') }}" title="Master Kabel"
                       aria-current="{{ Request::routeIs('network.cables.*') ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ Request::routeIs('network.cables.*') ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ Request::routeIs('network.cables.*') ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <circle cx="5" cy="6" r="2"/><circle cx="19" cy="18" r="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 6h4a3 3 0 0 1 3 3v6a3 3 0 0 0 3 3"/>
                            </svg>
                            <span class="sidebar-text truncate">Master Kabel</span>
                        </div>
                    </a>
                    @endcan
                </div>
            </div>
            @endif

            {{-- ── Group: LOGISTIK & GUDANG ── --}}
            @if(auth()->user()->hasPermission('warehouse.view') || auth()->user()->hasPermission('warehouse_transfer.view') || auth()->user()->hasPermission('warehouse_issue.view') || auth()->user()->hasPermission('warehouse_custody.view') || auth()->user()->hasPermission('warehouse_traceability.view') || auth()->user()->hasPermission('warehouse_adjustment.create') || auth()->user()->hasPermission('warehouse_reassign.create') || auth()->user()->hasPermission('warehouse_report.view') || auth()->user()->hasPermission('warehouse_report.sold_to_customer.view') || auth()->user()->hasPermission('warehouse_stock_request.view') || auth()->user()->hasPermission('warehouse_pengajuan_barang.view') || auth()->user()->hasPermission('warehouse_pic_gudang.view'))
            <div>
                <div class="sidebar-group-header px-2.5 pt-1 pb-1.5">
                    <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-[0.08em] sidebar-text">Logistik &amp; Gudang</p>
                    <div class="sidebar-divider hidden border-t border-slate-200 dark:border-slate-700 my-1.5"></div>
                </div>
                <div class="space-y-1">

                    @if(auth()->user()->hasPermission('warehouse.view'))
                    <a href="{{ route('warehouse.index') }}" title="Dashboard Gudang"
                       aria-current="{{ Request::is('warehouse') ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ Request::is('warehouse') ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ Request::is('warehouse') ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 7l9-4 9 4-9 4-9-4zm0 0v10l9 4m0-14v14m9-14v10l-9 4"/>
                            </svg>
                            <span class="sidebar-text truncate">Dashboard Gudang</span>
                        </div>
                    </a>
                    @endif

                    {{-- Stok & Mutasi --}}
                    @if(auth()->user()->hasPermission('warehouse.view') || auth()->user()->hasPermission('warehouse_custody.view') || auth()->user()->hasPermission('warehouse_traceability.view') || auth()->user()->hasPermission('warehouse_stock_request.view'))
                    @php
                        $isWarehouseStockActive = Request::is('warehouse/stock*') || Request::is('warehouse/scan*') || Request::is('warehouse/traceability*') || Request::is('warehouse/history*') || Request::is('warehouse/usage*') || Request::is('warehouse/custody*') || Request::is('warehouse/marketing*');
                    @endphp
                    <div>
                        <button type="button"
                                onclick="toggleSubmenu('submenu-warehouse-stock', 'chevron-warehouse-stock')"
                                aria-expanded="{{ $isWarehouseStockActive ? 'true' : 'false' }}"
                                aria-controls="submenu-warehouse-stock"
                                title="Stok & Mutasi"
                                class="sidebar-nav-item {{ $isWarehouseStockActive ? 'sidebar-nav-item-active' : '' }}">
                            <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                                <svg class="h-[18px] w-[18px] shrink-0 {{ $isWarehouseStockActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                                </svg>
                                <span class="sidebar-text truncate">Stok &amp; Mutasi</span>
                            </div>
                            <div class="sidebar-right-slot flex items-center gap-1.5 shrink-0">
                                <svg id="chevron-warehouse-stock"
                                     class="chevron-icon h-3.5 w-3.5 shrink-0 {{ $isWarehouseStockActive ? 'rotate-180 text-sky-600 dark:text-sky-400' : 'text-slate-400 dark:text-slate-500' }}"
                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </div>
                        </button>
                        <div id="submenu-warehouse-stock"
                             class="submenu-container {{ $isWarehouseStockActive ? 'is-open' : '' }}">
                            <div class="submenu-inner mt-1 ml-4 border-l border-slate-200 dark:border-slate-700 space-y-0.5 py-0.5">
                                @if(auth()->user()->hasPermission('warehouse.view'))
                                <a href="{{ route('warehouse.stock.index') }}"
                                   aria-current="{{ Request::is('warehouse/stock*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/stock*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Kelola Stok</span>
                                </a>
                                <a href="{{ route('warehouse.scan.index') }}"
                                   aria-current="{{ Request::is('warehouse/scan*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/scan*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Scan Barang</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('warehouse_traceability.view'))
                                <a href="{{ route('warehouse.traceability.index') }}"
                                   aria-current="{{ Request::is('warehouse/traceability*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/traceability*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Lacak Barang / SN</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('warehouse.view'))
                                <a href="{{ route('warehouse.history.index') }}"
                                   aria-current="{{ Request::is('warehouse/history*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/history*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Riwayat Mutasi</span>
                                </a>
                                <a href="{{ route('warehouse.usage.index') }}"
                                   aria-current="{{ Request::is('warehouse/usage*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/usage*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Pemakaian Material</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('warehouse_custody.view'))
                                <a href="{{ route('warehouse.custody.index') }}"
                                   aria-current="{{ Request::is('warehouse/custody*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/custody*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Barang di Tangan Teknisi</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('warehouse_stock_request.view'))
                                <a href="{{ route('warehouse.marketing.index') }}"
                                   aria-current="{{ Request::is('warehouse/marketing*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/marketing*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Barang Nonoperasional</span>
                                </a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif

                    {{-- Transfer, Retur & Permintaan --}}
                    @if(auth()->user()->hasPermission('warehouse.view') || auth()->user()->hasPermission('warehouse_reassign.create') || (auth()->user()->hasPermission('warehouse_transfer.view') && auth()->user()->hasPermission('warehouse_transfer.receive')) || auth()->user()->hasPermission('warehouse_stock_request.view') || auth()->user()->hasPermission('warehouse_pengajuan_barang.view'))
                    @php
                        $isWarehouseFlowActive = Request::is('warehouse/transfers*') || Request::is('warehouse/stock-requests*') || Request::is('warehouse/pengajuan-barang*') || Request::is('warehouse/returns*') || Request::is('warehouse/retrievals*');
                        $badgeWarehouseTotal = ($badge_transfer_confirmation_count ?? 0) + ($badge_stock_request_count ?? 0) + ($badge_pengajuan_barang_count ?? 0) + ($badge_return_receive_count ?? 0) + ($badge_return_pusat_count ?? 0);
                    @endphp
                    <div>
                        <button type="button"
                                onclick="toggleSubmenu('submenu-warehouse-flow', 'chevron-warehouse-flow')"
                                aria-expanded="{{ $isWarehouseFlowActive ? 'true' : 'false' }}"
                                aria-controls="submenu-warehouse-flow"
                                title="Transfer, Retur & Permintaan"
                                class="sidebar-nav-item {{ $isWarehouseFlowActive ? 'sidebar-nav-item-active' : '' }}">
                            <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                                <svg class="h-[18px] w-[18px] shrink-0 {{ $isWarehouseFlowActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m17 2 4 4-4 4"/><path stroke-linecap="round" stroke-linejoin="round" d="M3 11v-1a4 4 0 0 1 4-4h14"/><path stroke-linecap="round" stroke-linejoin="round" d="m7 22-4-4 4-4"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 13v1a4 4 0 0 1-4 4H3"/>
                                </svg>
                                <span class="sidebar-text truncate">Transfer &amp; Permintaan</span>
                            </div>
                            <div class="sidebar-right-slot flex items-center gap-1.5 shrink-0">
                                @if($badgeWarehouseTotal > 0)
                                <span class="sidebar-parent-badge font-mono tabular-nums rounded-full bg-amber-600 px-1.5 py-0.5 text-[10px] font-semibold text-white leading-none">{{ $badgeWarehouseTotal }}</span>
                                @endif
                                <svg id="chevron-warehouse-flow"
                                     class="chevron-icon h-3.5 w-3.5 shrink-0 {{ $isWarehouseFlowActive ? 'rotate-180 text-sky-600 dark:text-sky-400' : 'text-slate-400 dark:text-slate-500' }}"
                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </div>
                        </button>
                        <div id="submenu-warehouse-flow"
                             class="submenu-container {{ $isWarehouseFlowActive ? 'is-open' : '' }}">
                            <div class="submenu-inner mt-1 ml-4 border-l border-slate-200 dark:border-slate-700 space-y-0.5 py-0.5">
                                @if(auth()->user()->hasPermission('warehouse_transfer.view') && auth()->user()->hasPermission('warehouse_transfer.receive'))
                                <a href="{{ route('warehouse.transfers.pending') }}"
                                   aria-current="{{ Request::routeIs('warehouse.transfers.pending') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::routeIs('warehouse.transfers.pending') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Konfirmasi Transfer</span>
                                    @if(($badge_transfer_confirmation_count ?? 0) > 0)<span data-badge="transfer-confirmation" class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 px-1.5 py-0.5 text-[10px] font-semibold leading-none">{{ $badge_transfer_confirmation_count }}</span>@endif
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('warehouse_stock_request.view'))
                                <a href="{{ route('warehouse.stock-requests.index', ['status' => 'open']) }}"
                                   aria-current="{{ Request::is('warehouse/stock-requests*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/stock-requests*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Permintaan Stok</span>
                                    @if(($badge_stock_request_count ?? 0) > 0)<span data-badge="stock-request" class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 px-1.5 py-0.5 text-[10px] font-semibold leading-none">{{ $badge_stock_request_count }}</span>@endif
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('warehouse_pengajuan_barang.view'))
                                <a href="{{ route('warehouse.pengajuan-barang.index') }}"
                                   aria-current="{{ Request::is('warehouse/pengajuan-barang*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/pengajuan-barang*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Pengajuan Barang</span>
                                    @if(($badge_pengajuan_barang_count ?? 0) > 0)<span data-badge="pengajuan-barang" class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 px-1.5 py-0.5 text-[10px] font-semibold leading-none">{{ $badge_pengajuan_barang_count }}</span>@endif
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('warehouse_reassign.create'))
                                @php $isReturnsModemActive = Request::is('warehouse/returns') || (Request::is('warehouse/returns/*') && ! Request::is('warehouse/returns/from-customer*')); @endphp
                                <a href="{{ route('warehouse.returns.index') }}"
                                   aria-current="{{ $isReturnsModemActive ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ $isReturnsModemActive ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Terima Retur Modem</span>
                                    @if((($badge_return_receive_count ?? 0) + ($badge_return_pusat_count ?? 0)) > 0)<span data-badge="returns-total" class="sidebar-badge font-mono tabular-nums shrink-0 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 px-1.5 py-0.5 text-[10px] font-semibold leading-none">{{ ($badge_return_receive_count ?? 0) + ($badge_return_pusat_count ?? 0) }}</span>@endif
                                </a>
                                <a href="{{ route('warehouse.returns.from-customer.create') }}"
                                   aria-current="{{ Request::is('warehouse/returns/from-customer*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/returns/from-customer*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Terima dari Pelanggan</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('warehouse.view'))
                                <a href="{{ route('warehouse.retrievals.index') }}"
                                   aria-current="{{ Request::is('warehouse/retrievals*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/retrievals*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Riwayat Ambil Alat</span>
                                </a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif

                    {{-- Laporan & PIC Gudang --}}
                    @if(auth()->user()->hasPermission('warehouse_report.view') || auth()->user()->hasPermission('warehouse_report.sold_to_customer.view') || auth()->user()->hasPermission('warehouse_pic_gudang.view'))
                    @php
                        $isWarehouseAdminActive = Request::is('warehouse/reports*') || Request::is('warehouse/pic-gudang*');
                    @endphp
                    <div>
                        <button type="button"
                                onclick="toggleSubmenu('submenu-warehouse-admin', 'chevron-warehouse-admin')"
                                aria-expanded="{{ $isWarehouseAdminActive ? 'true' : 'false' }}"
                                aria-controls="submenu-warehouse-admin"
                                title="Laporan & PIC Gudang"
                                class="sidebar-nav-item {{ $isWarehouseAdminActive ? 'sidebar-nav-item-active' : '' }}">
                            <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                                <svg class="h-[18px] w-[18px] shrink-0 {{ $isWarehouseAdminActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5.586a1 1 0 0 1 .707.293l5.414 5.414a1 1 0 0 1 .293.707V19a2 2 0 0 1-2 2Z"/>
                                </svg>
                                <span class="sidebar-text truncate">Laporan &amp; PIC Gudang</span>
                            </div>
                            <div class="sidebar-right-slot flex items-center gap-1.5 shrink-0">
                                <svg id="chevron-warehouse-admin"
                                     class="chevron-icon h-3.5 w-3.5 shrink-0 {{ $isWarehouseAdminActive ? 'rotate-180 text-sky-600 dark:text-sky-400' : 'text-slate-400 dark:text-slate-500' }}"
                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </div>
                        </button>
                        <div id="submenu-warehouse-admin"
                             class="submenu-container {{ $isWarehouseAdminActive ? 'is-open' : '' }}">
                            <div class="submenu-inner mt-1 ml-4 border-l border-slate-200 dark:border-slate-700 space-y-0.5 py-0.5">
                                @if(auth()->user()->hasPermission('warehouse_report.view'))
                                @php $isWarehouseReportsActive = Request::is('warehouse/reports') || (Request::is('warehouse/reports/*') && ! Request::is('warehouse/reports/sold-to-customer*')); @endphp
                                <a href="{{ route('warehouse.reports.index') }}"
                                   aria-current="{{ $isWarehouseReportsActive ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ $isWarehouseReportsActive ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Laporan Gudang</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('warehouse_report.sold_to_customer.view'))
                                <a href="{{ route('warehouse.reports.sold-to-customer') }}"
                                   aria-current="{{ Request::is('warehouse/reports/sold-to-customer*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/reports/sold-to-customer*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Laporan Barang Terjual</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('warehouse_pic_gudang.view'))
                                <a href="{{ route('warehouse.pic-gudang.index') }}"
                                   aria-current="{{ Request::is('warehouse/pic-gudang*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('warehouse/pic-gudang*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Kelola PIC Gudang</span>
                                </a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif
                </div>
            </div>
            @endif

            {{-- ── Group: PELAPORAN & AUDIT ── --}}
            @if(auth()->user()->hasPermission('reports.view') || auth()->user()->hasPermission('business_report.view') || auth()->user()->hasPermission('cs_report.view') || auth()->user()->hasPermission('collector_report.view') || auth()->user()->hasPermission('collector_payment_report.view') || auth()->user()->hasPermission('modem_sale_reconciliation.view') || auth()->user()->hasPermission('audit_logs.view'))
            <div>
                <div class="sidebar-group-header px-2.5 pt-1 pb-1.5">
                    <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-[0.08em] sidebar-text">Pelaporan &amp; Audit</p>
                    <div class="sidebar-divider hidden border-t border-slate-200 dark:border-slate-700 my-1.5"></div>
                </div>
                <div class="space-y-1">

                    @if(auth()->user()->hasPermission('reports.view') || auth()->user()->hasPermission('business_report.view') || auth()->user()->hasPermission('cs_report.view') || auth()->user()->hasPermission('collector_report.view') || auth()->user()->hasPermission('collector_payment_report.view') || auth()->user()->hasPermission('modem_sale_reconciliation.view'))
                    @php
                        // Laporan Bisnis hidup di bawah /business-development/reports tapi
                        // menunya tetap di grup ini (satu menu per laporan, Home|Bisnis
                        // jadi tab di dalam halaman). Tujuan link: Home kalau user boleh,
                        // kalau tidak Bisnis — supaya pemegang izin Bisnis saja tidak 403.
                        $isReportsActive = Request::is('reports*') || Request::is('business-development/reports*');
                        $canHomeReport = auth()->user()->hasPermission('reports.view');
                        $canBisnisReport = auth()->user()->hasPermission('business_report.view');
                        $canHomeMonthly = auth()->user()->hasPermission('collector_report.view');
                        $laporanRoute = fn (string $suffix, bool $homeOk) => route(($homeOk ? 'reports.' : 'business-development.reports.').$suffix);
                    @endphp
                    <div>
                        <button type="button"
                                onclick="toggleSubmenu('submenu-laporan', 'chevron-laporan')"
                                aria-expanded="{{ $isReportsActive ? 'true' : 'false' }}"
                                aria-controls="submenu-laporan"
                                title="Laporan Operasional"
                                class="sidebar-nav-item {{ $isReportsActive ? 'sidebar-nav-item-active' : '' }}">
                            <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                                <svg class="h-[18px] w-[18px] shrink-0 {{ $isReportsActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3v16a2 2 0 0 0 2 2h16"/><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-5 5-4-4-3 3"/>
                                </svg>
                                <span class="sidebar-text truncate">Laporan Operasional</span>
                            </div>
                            <div class="sidebar-right-slot flex items-center gap-1.5 shrink-0">
                                <svg id="chevron-laporan"
                                     class="chevron-icon h-3.5 w-3.5 shrink-0 {{ $isReportsActive ? 'rotate-180 text-sky-600 dark:text-sky-400' : 'text-slate-400 dark:text-slate-500' }}"
                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </div>
                        </button>
                        <div id="submenu-laporan"
                             class="submenu-container {{ $isReportsActive ? 'is-open' : '' }}">
                            <div class="submenu-inner mt-1 ml-4 border-l border-slate-200 dark:border-slate-700 space-y-0.5 py-0.5">
                                @if(auth()->user()->hasPermission('cs_report.view'))
                                <a href="{{ route('reports.cs.index') }}"
                                   aria-current="{{ Request::is('reports/cs*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('reports/cs*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Laporan CS</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('reports.view'))
                                <a href="{{ route('reports.customers.index') }}"
                                   aria-current="{{ Request::is('reports/customers*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('reports/customers*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Laporan Pelanggan</span>
                                </a>
                                @endif
                                @if($canHomeReport || $canBisnisReport)
                                <a href="{{ $laporanRoute('invoices.index', $canHomeReport) }}"
                                   aria-current="{{ Request::is('reports/invoices*', 'business-development/reports/invoices*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('reports/invoices*', 'business-development/reports/invoices*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Laporan Tagihan</span>
                                </a>
                                <a href="{{ $laporanRoute('payments.index', $canHomeReport) }}"
                                   aria-current="{{ Request::is('reports/payments*', 'business-development/reports/payments*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('reports/payments*', 'business-development/reports/payments*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Laporan Pembayaran</span>
                                </a>
                                @endif
                                @if($canHomeMonthly || $canBisnisReport)
                                <a href="{{ $laporanRoute('collector-monthly.index', $canHomeMonthly) }}"
                                   aria-current="{{ Request::is('reports/collector-monthly*', 'business-development/reports/collector-monthly*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('reports/collector-monthly*', 'business-development/reports/collector-monthly*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Laporan Bulanan Admin</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('collector_payment_report.view'))
                                <a href="{{ route('reports.collector-payments.index') }}"
                                   aria-current="{{ Request::is('reports/collector-payments*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('reports/collector-payments*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Laporan Bayar Kolektor</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('modem_sale_reconciliation.view'))
                                <a href="{{ route('reports.modem-sale-reconciliation.index') }}"
                                   aria-current="{{ Request::is('reports/modem-sale-reconciliation*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('reports/modem-sale-reconciliation*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Rekonsiliasi Modem Terjual</span>
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('reports.view'))
                                <a href="{{ route('reports.imports.index') }}"
                                   aria-current="{{ Request::is('reports/imports*') ? 'page' : 'false' }}"
                                   class="sidebar-subitem {{ Request::is('reports/imports*') ? 'sidebar-subitem-active' : '' }}">
                                    <span class="truncate">Laporan Import Data</span>
                                </a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif

                    @if(auth()->user()->hasPermission('audit_logs.view'))
                    <a href="{{ route('audit-logs.index') }}" title="Audit Log"
                       aria-current="{{ Request::is('audit-logs*') ? 'page' : 'false' }}"
                       class="sidebar-nav-item {{ Request::is('audit-logs*') ? 'sidebar-nav-item-active' : '' }}">
                        <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                            <svg class="h-[18px] w-[18px] shrink-0 {{ Request::is('audit-logs*') ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/>
                            </svg>
                            <span class="sidebar-text truncate">Audit Log</span>
                        </div>
                    </a>
                    @endif
                </div>
            </div>
            @endif

            {{-- ── Group: PENGATURAN & MASTER ── --}}
            @if(auth()->user()->hasPermission('pops.view') || auth()->user()->hasPermission('packages.view') || auth()->user()->hasPermission('master_wilayah.view') || auth()->user()->hasPermission('master_distribusi.view') || auth()->user()->hasPermission('master_status_pelanggan.view') || auth()->user()->hasPermission('sla_timeline.view') || auth()->user()->hasPermission('ticket_issue_categories.view') || auth()->user()->hasPermission('items.view') || auth()->user()->hasPermission('item_categories.view') || auth()->user()->hasPermission('work_tools.view') || auth()->user()->hasPermission('master_rekening.view') || auth()->user()->hasPermission('cable_overage_settings.view') || auth()->user()->hasPermission('receipt_settings.view') || auth()->user()->hasPermission('termination_reasons.view') || auth()->user()->hasPermission('cancel_categories.view') || auth()->user()->hasPermission('package_change_categories.view') || auth()->user()->hasPermission('users.view') || auth()->user()->hasPermission('roles.view'))
            <div>
                <div class="sidebar-group-header px-2.5 pt-1 pb-1.5">
                    <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-[0.08em] sidebar-text">Pengaturan &amp; Master</p>
                    <div class="sidebar-divider hidden border-t border-slate-200 dark:border-slate-700 my-1.5"></div>
                </div>
                <div class="space-y-1">

                    @if(auth()->user()->hasPermission('pops.view') || auth()->user()->hasPermission('packages.view') || auth()->user()->hasPermission('master_wilayah.view') || auth()->user()->hasPermission('master_distribusi.view') || auth()->user()->hasPermission('master_status_pelanggan.view') || auth()->user()->hasPermission('sla_timeline.view') || auth()->user()->hasPermission('ticket_issue_categories.view') || auth()->user()->hasPermission('items.view') || auth()->user()->hasPermission('item_categories.view') || auth()->user()->hasPermission('work_tools.view') || auth()->user()->hasPermission('master_rekening.view') || auth()->user()->hasPermission('cable_overage_settings.view') || auth()->user()->hasPermission('receipt_settings.view') || auth()->user()->hasPermission('termination_reasons.view') || auth()->user()->hasPermission('cancel_categories.view') || auth()->user()->hasPermission('package_change_categories.view'))
                    @php
                        $isMasterActive = Request::is('master*');
                        $hasWilayahLayananMaster = auth()->user()->hasPermission('master_wilayah.view') || auth()->user()->hasPermission('pops.view') || auth()->user()->hasPermission('master_distribusi.view') || auth()->user()->hasPermission('packages.view');
                        $alasanKategoriRoute = collect(['termination_reasons' => 'master.termination-reasons', 'cancel_categories' => 'master.cancel-categories', 'package_change_categories' => 'master.package-change-categories'])
                            ->first(fn ($route, $permission) => auth()->user()->hasPermission($permission.'.view'));
                        $hasOperasionalMaster = auth()->user()->hasPermission('master_status_pelanggan.view') || auth()->user()->hasPermission('sla_timeline.view') || auth()->user()->hasPermission('ticket_issue_categories.view') || filled($alasanKategoriRoute);
                        $hasBarangMaster = auth()->user()->hasPermission('items.view') || auth()->user()->hasPermission('item_categories.view') || auth()->user()->hasPermission('work_tools.view');
                        $hasKeuanganMaster = auth()->user()->hasPermission('master_rekening.view') || auth()->user()->hasPermission('cable_overage_settings.view') || auth()->user()->hasPermission('receipt_settings.view');
                    @endphp
                    <div>
                        <button type="button"
                                onclick="toggleSubmenu('submenu-master', 'chevron-master')"
                                aria-expanded="{{ $isMasterActive ? 'true' : 'false' }}"
                                aria-controls="submenu-master"
                                title="Master Data"
                                class="sidebar-nav-item {{ $isMasterActive ? 'sidebar-nav-item-active' : '' }}">
                            <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                                <svg class="h-[18px] w-[18px] shrink-0 {{ $isMasterActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <ellipse cx="12" cy="5" rx="9" ry="3"/><path stroke-linecap="round" stroke-linejoin="round" d="M3 5V19A9 3 0 0 0 21 19V5"/><path stroke-linecap="round" stroke-linejoin="round" d="M3 12A9 3 0 0 0 21 12"/>
                                </svg>
                                <span class="sidebar-text truncate">Master Data</span>
                            </div>
                            <div class="sidebar-right-slot flex items-center gap-1.5 shrink-0">
                                <svg id="chevron-master"
                                     class="chevron-icon h-3.5 w-3.5 shrink-0 {{ $isMasterActive ? 'rotate-180 text-sky-600 dark:text-sky-400' : 'text-slate-400 dark:text-slate-500' }}"
                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </div>
                        </button>
                        <div id="submenu-master"
                             class="submenu-container {{ $isMasterActive ? 'is-open' : '' }}">
                            <div class="submenu-inner mt-1 ml-4 border-l border-slate-200 dark:border-slate-700 space-y-0.5 py-0.5">
                                @if($hasWilayahLayananMaster)
                                <p class="px-2.5 pt-1 pb-0.5 text-[10px] font-semibold uppercase tracking-[0.06em] text-slate-400 dark:text-slate-500">Wilayah &amp; Paket</p>
                                @if(auth()->user()->hasPermission('master_wilayah.view'))
                                <a href="/master/wilayah" aria-current="{{ Request::is('master/wilayah') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/wilayah') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Data Wilayah</span></a>
                                @endif
                                @if(auth()->user()->hasPermission('pops.view'))
                                <a href="/master/pop" aria-current="{{ Request::is('master/pop*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/pop*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Region</span></a>
                                @endif
                                @if(auth()->user()->hasPermission('master_distribusi.view'))
                                <a href="/master/distribusi" aria-current="{{ Request::is('master/distribusi*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/distribusi*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Distribusi</span></a>
                                @endif
                                @if(auth()->user()->hasPermission('packages.view'))
                                <a href="/master/paket" aria-current="{{ Request::is('master/paket*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/paket*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Paket Internet</span></a>
                                <a href="{{ route('master.package-categories.index') }}" aria-current="{{ Request::is('master/package-categories*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/package-categories*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Kategori Paket</span></a>
                                @endif
                                @endif

                                @if($hasOperasionalMaster)
                                <p class="px-2.5 pt-2 pb-0.5 text-[10px] font-semibold uppercase tracking-[0.06em] text-slate-400 dark:text-slate-500">Operasional &amp; SLA</p>
                                @if(auth()->user()->hasPermission('master_status_pelanggan.view'))
                                <a href="/master/status-langganan" aria-current="{{ Request::is('master/status-langganan') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/status-langganan') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Status Pelanggan</span></a>
                                @endif
                                @if(auth()->user()->hasPermission('sla_timeline.view'))
                                <a href="/master/sla-timeline" aria-current="{{ Request::is('master/sla-timeline*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/sla-timeline*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Timeline SLA</span></a>
                                @endif
                                @if(auth()->user()->hasPermission('ticket_issue_categories.view'))
                                <a href="/master/issue-categories" aria-current="{{ Request::is('master/issue-categories*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/issue-categories*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Kategori Tiket</span></a>
                                @endif
                                @if($alasanKategoriRoute)
                                <a href="{{ route($alasanKategoriRoute.'.index') }}" aria-current="{{ Request::is('master/termination-reasons*', 'master/cancel-categories*', 'master/package-change-categories*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/termination-reasons*', 'master/cancel-categories*', 'master/package-change-categories*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Alasan &amp; Kategori</span></a>
                                @endif
                                @endif

                                @if($hasBarangMaster)
                                <p class="px-2.5 pt-2 pb-0.5 text-[10px] font-semibold uppercase tracking-[0.06em] text-slate-400 dark:text-slate-500">Barang &amp; Peralatan</p>
                                @if(auth()->user()->hasPermission('items.view'))
                                <a href="/master/items" aria-current="{{ Request::is('master/items*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/items*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Item (Barang)</span></a>
                                @endif
                                @if(auth()->user()->hasPermission('item_categories.view'))
                                <a href="/master/item-categories" aria-current="{{ Request::is('master/item-categories*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/item-categories*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Kategori Item</span></a>
                                @endif
                                @if(auth()->user()->hasPermission('work_tools.view'))
                                <a href="/master/work-tools" aria-current="{{ Request::is('master/work-tools*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/work-tools*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Alat Kerja</span></a>
                                @endif
                                @endif

                                @if($hasKeuanganMaster)
                                <p class="px-2.5 pt-2 pb-0.5 text-[10px] font-semibold uppercase tracking-[0.06em] text-slate-400 dark:text-slate-500">Keuangan &amp; Dokumen</p>
                                @if(auth()->user()->hasPermission('master_rekening.view'))
                                <a href="{{ route('master.rekening.index') }}" aria-current="{{ Request::is('master/rekening*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/rekening*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Master Rekening Bank</span></a>
                                @endif
                                @if(auth()->user()->hasPermission('cable_overage_settings.view'))
                                <a href="{{ route('master.over-kabel.index') }}" aria-current="{{ Request::is('master/over-kabel*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/over-kabel*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Pengaturan Over Kabel</span></a>
                                @endif
                                @if(auth()->user()->hasPermission('receipt_settings.view'))
                                <a href="{{ route('master.kwitansi.index') }}" aria-current="{{ Request::is('master/kwitansi*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('master/kwitansi*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Pengaturan Kwitansi</span></a>
                                @endif
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif

                    @if(auth()->user()->hasPermission('users.view') || auth()->user()->hasPermission('roles.view'))
                    @php
                        $isUsersActive = Request::is('users*') || Request::is('roles*');
                    @endphp
                    <div>
                        <button type="button"
                                onclick="toggleSubmenu('submenu-settings', 'chevron-settings')"
                                aria-expanded="{{ $isUsersActive ? 'true' : 'false' }}"
                                aria-controls="submenu-settings"
                                title="Pengguna & RBAC"
                                class="sidebar-nav-item {{ $isUsersActive ? 'sidebar-nav-item-active' : '' }}">
                            <div class="flex items-center gap-2.5 min-w-0 sidebar-item-content">
                                <svg class="h-[18px] w-[18px] shrink-0 {{ $isUsersActive ? 'text-sky-600 dark:text-sky-400' : 'text-slate-500 dark:text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <circle cx="18" cy="15" r="3"/><circle cx="9" cy="7" r="4"/><path stroke-linecap="round" stroke-linejoin="round" d="M10 15H6a4 4 0 0 0-4 4v2"/>
                                </svg>
                                <span class="sidebar-text truncate">Pengguna &amp; RBAC</span>
                            </div>
                            <div class="sidebar-right-slot flex items-center gap-1.5 shrink-0">
                                <svg id="chevron-settings"
                                     class="chevron-icon h-3.5 w-3.5 shrink-0 {{ $isUsersActive ? 'rotate-180 text-sky-600 dark:text-sky-400' : 'text-slate-400 dark:text-slate-500' }}"
                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </div>
                        </button>
                        <div id="submenu-settings"
                             class="submenu-container {{ $isUsersActive ? 'is-open' : '' }}">
                            <div class="submenu-inner mt-1 ml-4 border-l border-slate-200 dark:border-slate-700 space-y-0.5 py-0.5">
                                @if(auth()->user()->hasPermission('users.view'))
                                <a href="/users" aria-current="{{ Request::is('users*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('users*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Manajemen User &amp; Region</span></a>
                                @endif
                                @if(auth()->user()->hasPermission('roles.view'))
                                <a href="{{ route('roles.index') }}" aria-current="{{ Request::is('roles*') ? 'page' : 'false' }}" class="sidebar-subitem {{ Request::is('roles*') ? 'sidebar-subitem-active' : '' }}"><span class="truncate">Role &amp; Permission</span></a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif
                </div>
            </div>
            @endif

        </nav>

        {{-- Sidebar Footer — User Profile (Design.md §3.1: Nama User + Role · Region Scope, 8px radius, solid Sky Blue) --}}
        @php
            $sidebarUser = Auth::user();
            $sidebarRoleLabel = $sidebarUser?->role?->name ?? 'User';
            $sidebarScopeLabel = null;
            if ($sidebarUser) {
                $sidebarAccess = app(\App\Services\EffectiveAccessService::class);
                if ($sidebarAccess->hasAllPopAccess($sidebarUser)) {
                    $sidebarScopeLabel = 'Semua Region';
                } else {
                    $popCount = count($sidebarAccess->getAllowedPopIds($sidebarUser));
                    $sidebarScopeLabel = $popCount > 0 ? "{$popCount} Region" : 'Region Terbatas';
                }
            }
        @endphp
        <div class="p-3 border-t border-slate-200/80 dark:border-slate-700/80 bg-slate-50/70 dark:bg-slate-900/40 shrink-0 sidebar-footer">
            <div class="flex items-center justify-between gap-2 p-2 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 sidebar-footer-box transition-colors hover:border-slate-300 dark:hover:border-slate-600">
                <a href="{{ route('profile.show') }}"
                   class="flex items-center gap-2.5 min-w-0 flex-1 overflow-hidden sidebar-user-info focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-600/40 rounded-lg"
                   title="Profil Saya — {{ $sidebarUser->name ?? 'Administrator' }}">
                    <div class="relative shrink-0">
                        <div class="w-8 h-8 rounded-lg bg-sky-600 text-white font-semibold text-xs flex items-center justify-center">
                            {{ strtoupper(substr($sidebarUser->name ?? 'AD', 0, 2)) }}
                        </div>
                        <span class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 bg-emerald-500 rounded-full ring-2 ring-white dark:ring-slate-800"></span>
                    </div>
                    <div class="min-w-0 sidebar-footer-info">
                        <p class="text-xs font-semibold text-slate-900 dark:text-slate-50 truncate leading-tight">{{ $sidebarUser->name ?? 'Administrator' }}</p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate mt-0.5">{{ $sidebarRoleLabel }}{{ $sidebarScopeLabel ? ' · '.$sidebarScopeLabel : '' }}</p>
                    </div>
                </a>
                <form id="logout-form" action="{{ route('logout') }}" method="POST" class="hidden">@csrf<input type="hidden" name="push_endpoint" value=""></form>
                <button type="button"
                        onclick="event.preventDefault(); window.Confirm('Konfirmasi Keluar', 'Yakin ingin keluar dari sistem?', 'warning', () => document.getElementById('logout-form').submit());"
                        class="p-1.5 text-slate-400 dark:text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-900/30 transition-colors sidebar-footer-info cursor-pointer shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500/40"
                        title="Keluar"
                        aria-label="Keluar dari sistem">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m16 17 5-5-5-5"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 12H9"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                    </svg>
                </button>
            </div>
        </div>
    </aside>

    {{-- Mobile overlay --}}
    <div id="sidebar-backdrop"
         onclick="toggleSidebar()"
         class="fixed inset-0 z-40 bg-slate-900/50 dark:bg-slate-950/70 backdrop-blur-sm hidden md:hidden"></div>

    {{-- ═══════════════════════════════════════════════════════
         MAIN CONTENT AREA
    ═══════════════════════════════════════════════════════ --}}
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">

        {{-- ── Top Navbar (Glass Header) ── --}}
        <header class="glass-header sticky top-0 z-30 border-b border-slate-200/80 dark:border-slate-700 px-4 sm:px-6 h-16 flex items-center justify-between gap-4">

            {{-- Left: Toggle + Breadcrumb --}}
            <div class="flex items-center gap-2 min-w-0">
                {{-- Mobile menu toggle --}}
                <button onclick="toggleSidebar()"
                        aria-label="Buka menu navigasi"
                        class="md:hidden p-2 text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-100 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 12h16M4 6h16M4 18h16"/>
                    </svg>
                </button>

                {{-- Breadcrumb — 3 ruas: Home › {menu} › {halaman} --}}
                <nav aria-label="Breadcrumb" class="flex items-center gap-1.5 text-xs sm:text-sm text-slate-500 dark:text-slate-400 min-w-0">
                    {{-- Panel-left toggle (desktop) --}}
                    <button onclick="toggleDesktopSidebar()"
                            class="hidden md:flex p-2 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-500 hover:text-slate-800 dark:hover:text-slate-400 dark:hover:text-slate-100 transition-colors"
                            title="Toggle Sidebar"
                            aria-label="Perkecil atau perluas navigasi samping">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect width="18" height="18" x="3" y="3" rx="2"/>
                            <path d="M9 3v18"/>
                        </svg>
                    </button>

                    <a href="/" class="hidden sm:flex items-center gap-1 hover:text-slate-700 dark:hover:text-slate-200 transition-colors shrink-0">
                        <span>Home</span>
                    </a>

                    @hasSection('breadcrumb_parent')
                    <svg class="hidden sm:block h-3 w-3 text-slate-300 dark:text-slate-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/>
                    </svg>
                    <a href="@yield('breadcrumb_parent_url', '#')" class="hover:text-slate-700 dark:hover:text-slate-200 transition-colors truncate shrink-0">
                        @yield('breadcrumb_parent')
                    </a>
                    @endif

                    <svg class="hidden sm:block h-3 w-3 text-slate-300 dark:text-slate-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/>
                    </svg>
                    <span aria-current="page" class="font-semibold text-sky-700 dark:text-sky-400 truncate">@yield('page_title', 'Dashboard')</span>
                </nav>
            </div>

            {{-- Center: Global Search (desktop only) — ADHOC-395, docs/plan/rancangan-global-search.md.
                 Komponen `globalSearch` di resources/js/global-search.js; hasil dari
                 route('global-search.index') (partial components/global-search/results). --}}
            {{-- min-w: di 768px breadcrumb menekan kotak sampai ±105px dan teks ketikan tak terlihat (uji browser ADHOC-395). --}}
            <div class="hidden md:block flex-1 min-w-[11rem] max-w-sm lg:max-w-md"
                 x-data="globalSearch({ url: @js(route('global-search.index')) })"
                 @click.outside="close()">
                <div class="relative">
                    <label for="globalSearch" class="sr-only">Pencarian global</label>
                    <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400 dark:text-slate-500 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"/><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.3-4.3"/>
                    </svg>
                    <input type="search" id="globalSearch" autocomplete="off" maxlength="64"
                           x-model="query" @input="onInput()"
                           @focus="if (query.trim().length >= 3 && (html || menu.length || message)) open = true"
                           @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                           @keydown.enter.prevent="choose()" @keydown.escape="escape($event)"
                           role="combobox" aria-controls="globalSearchPanel" :aria-expanded="open.toString()"
                           placeholder="Cari pelanggan, CID, HP, invoice, tiket, SN…"
                           aria-label="Pencarian global"
                           class="w-full h-9 pl-10 pr-3 xl:pr-16 rounded-full border border-slate-200 dark:border-slate-700
                                  bg-white/70 dark:bg-slate-800/70 text-xs text-slate-800 dark:text-slate-100
                                  placeholder-slate-400 dark:placeholder-slate-500
                                  focus:outline-none focus:bg-white dark:focus:bg-slate-800
                                  focus:border-sky-600 dark:focus:border-sky-500
                                  focus:ring-2 focus:ring-sky-600/12 transition-all">
                    {{-- Hint "/" baru dari xl: di 1024px ruangnya memakan teks ketikan (sisa ±77px, uji browser ADHOC-395). --}}
                    <kbd class="hidden xl:block absolute right-3 top-1/2 -translate-y-1/2 font-mono text-[10px] text-slate-400 dark:text-slate-500 border border-slate-200 dark:border-slate-700 rounded px-1.5 py-0.5 bg-slate-50 dark:bg-slate-900" aria-hidden="true">/</kbd>

                    <div id="globalSearchPanel" x-ref="panel" x-show="open" x-cloak x-transition.opacity.duration.100ms
                         role="listbox" aria-label="Hasil pencarian global"
                         class="absolute left-0 top-full mt-2 z-50 w-[max(100%,21rem)] max-w-[calc(100vw-1rem)] max-h-[70vh] overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-lg py-1">
                        <p x-show="loading && !html" class="px-3 py-3 text-xs text-slate-500 dark:text-slate-400">Mencari…</p>
                        <p x-show="message" x-text="message" class="px-3 py-3 text-xs text-amber-700 dark:text-amber-400"></p>
                        <div x-html="html" :class="loading && 'opacity-60'"></div>
                        <template x-if="menu.length">
                            <div class="py-1.5 border-t border-slate-100 dark:border-slate-700/60">
                                <p class="px-3 pb-1 text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500">Menu</p>
                                <template x-for="link in menu" :key="link.url">
                                    <a :href="link.url" data-global-search-item
                                       class="block px-3 py-1.5 rounded-lg mx-1 text-xs font-medium text-slate-800 dark:text-slate-100 hover:bg-sky-50 dark:hover:bg-slate-700/60 data-[active]:bg-sky-50 dark:data-[active]:bg-slate-700/60"
                                       x-text="link.label"></a>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            {{-- Right: Actions --}}
            <div class="flex items-center gap-1 sm:gap-2">
                {{-- Theme Toggle (Desktop only) --}}
                <button onclick="toggleTheme(event)" id="themeToggle" aria-label="Ganti tema" title="Ganti Tema (Ctrl+D / Alt+T)"
                        class="hidden sm:flex items-center justify-center p-2 text-slate-500 dark:text-slate-400 hover:text-sky-600 dark:hover:text-sky-400
                               hover:bg-sky-50 dark:hover:bg-sky-900/30 rounded-lg transition-all duration-200 active:scale-90 focus:outline-none focus:ring-2 focus:ring-sky-500/20">
                    <svg id="themeIconMoon" class="h-5 w-5 theme-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9"/>
                    </svg>
                    <svg id="themeIconSun" class="h-5 w-5 hidden theme-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="4"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>
                    </svg>
                </button>

                {{-- Tautan Pusat Panduan DISEMBUNYIKAN sementara (permintaan user 2026-10-27).
                     Route /manuals, izin, dan datanya tetap utuh — cuma pintu masuk di navbar
                     yang dilepas. Untuk menampilkan lagi, buka komentar blok di bawah.
                <a href="{{ route('manuals.index') }}" aria-label="Pusat Panduan" title="Pusat Panduan" class="flex items-center gap-1 rounded-lg px-2 py-2 text-xs font-semibold text-slate-600 transition-colors hover:bg-sky-50 hover:text-sky-700 dark:text-slate-300 dark:hover:bg-sky-900/30 dark:hover:text-sky-300">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H12v17H6.5A2.5 2.5 0 0 0 4 22V5.5ZM20 5.5A2.5 2.5 0 0 0 17.5 3H12v17h5.5A2.5 2.5 0 0 1 20 22V5.5Z"/></svg>
                    <span class="hidden lg:inline">Panduan</span>
                </a>
                --}}

                {{-- Bantuan & Pintasan Keyboard (Desktop only) --}}
                <button onclick="openHelp()" aria-label="Bantuan dan pintasan keyboard" title="Bantuan (?)"
                        class="hidden sm:flex items-center justify-center p-2 text-slate-500 dark:text-slate-400 hover:text-sky-600 dark:hover:text-sky-400
                               hover:bg-sky-50 dark:hover:bg-sky-900/30 rounded-lg transition-colors">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 17h.01"/>
                    </svg>
                </button>

                {{-- Notifications (Tetap di Navbar Mobile & Desktop) --}}
                <x-notification-dropdown />

                <div class="hidden sm:block h-5 w-px bg-slate-200 dark:bg-slate-700"></div>

                {{-- User Menu --}}
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open" @click.outside="open = false"
                            :aria-expanded="open ? 'true' : 'false'"
                            aria-haspopup="true"
                            class="flex items-center gap-2 py-1 pl-1 pr-2 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors">
                        <span class="sr-only">Menu Pengguna: </span>
                        <span class="w-8 h-8 rounded-lg bg-sky-100 dark:bg-sky-900/40 text-sky-800 dark:text-sky-200
                                     border border-sky-300 dark:border-sky-700 font-bold text-[11px]
                                     flex items-center justify-center">
                            {{ strtoupper(substr(Auth::user()->name ?? 'AD', 0, 2)) }}
                        </span>
                        <span class="hidden lg:flex flex-col items-start leading-tight">
                            <span class="text-xs font-semibold text-slate-800 dark:text-slate-100">{{ Auth::user()->name ?? 'Administrator' }}</span>
                            <span class="text-[10px] text-slate-500 dark:text-slate-400">{{ \App\Support\IndonesianDate::dateTime(now()) }}</span>
                        </span>
                        <svg class="h-3 w-3 text-slate-400 dark:text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                        </svg>
                    </button>

                    {{-- Dropdown --}}
                    <div x-show="open" x-transition:enter="transition ease-out duration-100"
                         x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-75"
                         x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
                         class="absolute right-0 mt-2 w-56 bg-white dark:bg-slate-800 rounded-lg border border-slate-200 dark:border-slate-700 shadow-lg py-1 text-xs z-50"
                         style="display:none">
                        <div class="px-3 py-2 border-b border-slate-100 dark:border-slate-700/60">
                            <p class="font-semibold text-slate-800 dark:text-slate-100">{{ Auth::user()->name ?? 'Administrator' }}</p>
                            <p class="text-[10px] text-slate-400 dark:text-slate-500 mt-0.5">{{ Auth::user()->email ?? 'admin@whusnet.net' }}</p>
                        </div>
                        <a href="{{ route('profile.show') }}" class="w-full px-3 py-2 flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/60 transition-colors">
                            <svg class="h-4 w-4 text-slate-400 dark:text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            Profil Saya
                        </a>
                        <a href="{{ route('profile.show') }}#webpush-settings" class="w-full px-3 py-2 flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/60 transition-colors">
                            <svg class="h-4 w-4 text-slate-400 dark:text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" /></svg>
                            Notifikasi Perangkat
                        </a>
                        @can('qr_scan.view')
                            {{-- Scan QR Internal (2026-08-27) — WAJIB lewat sini (halaman
                                 di dalam app, staf udah pasti login), BUKAN app kamera/
                                 scanner luar. Lihat QrInAppScanController docblock. --}}
                            <a href="{{ route('qr.scan.show') }}"
                               class="w-full px-3 py-2 flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/60 transition-colors">
                                <svg class="h-4 w-4 text-slate-400 dark:text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h4v4H4zM4 16h4v4H4zM16 4h4v4h-4zM4 10h4v4M10 4v4M14 14h6M10 10h4v4h-4zM16 16h4v4h-4z"/></svg>
                                Scan QR
                            </a>
                        @endcan

                        {{-- Switch Theme & Bantuan khusus di Mobile (di bawah Scan QR) --}}
                        <div class="sm:hidden my-1 border-t border-slate-100 dark:border-slate-700/60"></div>
                        <button type="button" onclick="toggleTheme(event)"
                                class="sm:hidden w-full px-3 py-2 flex items-center justify-between text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/60 transition-colors">
                            <div class="flex items-center gap-2.5">
                                <svg class="h-4 w-4 text-slate-400 dark:text-slate-500 dark:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9"/>
                                </svg>
                                <svg class="h-4 w-4 text-amber-400 hidden dark:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <circle cx="12" cy="12" r="4"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>
                                </svg>
                                <span>Ganti Tema</span>
                            </div>
                            <span class="text-[10px] text-slate-400 dark:text-slate-500 font-medium">
                                <span class="dark:hidden">Light</span>
                                <span class="hidden dark:inline">Dark</span>
                            </span>
                        </button>

                        <button type="button" onclick="openHelp(); open = false;"
                                class="sm:hidden w-full px-3 py-2 flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/60 transition-colors">
                            <svg class="h-4 w-4 text-slate-400 dark:text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 17h.01"/>
                            </svg>
                            <span>Bantuan &amp; Pintasan</span>
                        </button>

                        <div class="my-1 border-t border-slate-100 dark:border-slate-700/60"></div>
                        <button onclick="event.preventDefault(); window.Confirm('Konfirmasi Keluar', 'Yakin ingin keluar dari sistem?', 'warning', () => document.getElementById('logout-form').submit());"
                                class="w-full px-3 py-2 flex items-center gap-2.5 text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-900/30 transition-colors">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16 17 5-5-5-5"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 12H9"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/></svg>
                            Keluar
                        </button>
                    </div>
                </div>
            </div>
        </header>

        {{-- Main Dynamic Page Content --}}
        {{-- Peta Infrastruktur butuh kanvas penuh tanpa margin/scroll halaman
             (topologi di-pan di dalam, drawer detail buka-tutup sendiri) —
             satu-satunya rute yang melepas padding+scroll <main> default. --}}
        {{-- data-form-has-errors dibaca resources/js/staged-upload.js: halaman yang tampil
             dengan error = simpan gagal → foto & isian dipulihkan, bukan dibuang.
             Dua bentuk gagal: error validasi ($errors) DAN flash `error` dari catch
             controller ("Terjadi kesalahan: …", tanpa withInput) — yang kedua dulu
             terlewat: uji end-user 2026-12-09, Aktivasi gagal → 3 foto + seluruh
             ketikan teknisi ikut dibuang dari HP.
             data-form-has-old-input: form diisi ulang lewat old()? Kalau tidak (catch
             controller tanpa withInput), draft di HP yang dipasang, bukan disimpan saja.
             Di <main> (ikut ditukar hx-boost), bukan <meta> di <head> yang tidak ditukar. --}}
        <main id="main-content" tabindex="-1" data-form-has-errors="{{ (isset($errors) && $errors->any()) || session()->has('error') ? '1' : '0' }}" data-form-has-old-input="{{ session()->hasOldInput() ? '1' : '0' }}" @if (Request::routeIs('network.map.*')) data-pull-to-refresh="off" @endif class="flex-1 overflow-y-auto scroll-smooth focus:outline-none {{ Request::routeIs('network.map.*') ? '' : 'p-4 sm:p-6 lg:p-5 xl:p-8' }}">
            {{-- Tanpa VAPID_PUBLIC_KEY server, subscribe PASTI gagal — nawarin
                 popup cuma bikin user ketemu error di tiap halaman. --}}
            @if (! Request::routeIs('network.map.*') && filled(config('webpush.vapid.public_key')))
                <x-webpush-banner />
            @endif
            @yield('content')
        </main>
    </div>
</div>

{{-- ═══════════════════════════════════════════════
     Scripts
═══════════════════════════════════════════════ --}}
<script>
    /* ── Sidebar Toggle ── */
    function toggleSidebar() {
        const sidebar = document.getElementById('sidebar');
        const backdrop = document.getElementById('sidebar-backdrop');
        const isHidden = sidebar.classList.contains('-translate-x-full');
        if (isHidden) {
            sidebar.classList.remove('-translate-x-full');
            backdrop && backdrop.classList.remove('hidden');
        } else {
            sidebar.classList.add('-translate-x-full');
            backdrop && backdrop.classList.add('hidden');
        }
    }

    // Tablet/laptop (768–1279px): sidebar ringkas otomatis lewat kelas
    // `sidebar-compact` di <html> (lihat script di <head>). Membukanya cuma
    // sementara (`.expanded`) — sengaja TIDAK menulis localStorage, supaya
    // pilihan collapse desktop (≥1280px) tidak ikut berubah.
    function isCompactSidebar() {
        return document.documentElement.classList.contains('sidebar-compact');
    }

    function toggleDesktopSidebar() {
        const sidebar = document.getElementById('sidebar');
        if (isCompactSidebar()) {
            sidebar.classList.toggle('expanded');
            return;
        }
        sidebar.classList.toggle('collapsed');
        localStorage.setItem('sidebar-collapsed', sidebar.classList.contains('collapsed'));
    }

    function toggleSubmenu(menuId, chevronId) {
        const sidebar = document.getElementById('sidebar');
        if (isCompactSidebar()) {
            // Submenu tak terlihat saat ringkas — buka sidebar dulu (sementara).
            sidebar.classList.add('expanded');
        } else if (sidebar.classList.contains('collapsed')) {
            sidebar.classList.remove('collapsed');
            localStorage.setItem('sidebar-collapsed', 'false');
        }
        const menu = document.getElementById(menuId);
        const chevron = document.getElementById(chevronId);
        if (menu) {
            const isOpen = menu.classList.toggle('is-open');
            chevron && chevron.classList.toggle('rotate-180', isOpen);
            const trigger = document.querySelector(`[aria-controls="${menuId}"]`);
            if (trigger) {
                trigger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            }
        }
    }

    /* ── Restore sidebar collapse state ── */
    (function () {
        if (localStorage.getItem('sidebar-collapsed') === 'true') {
            const sidebar = document.getElementById('sidebar');
            if (sidebar) sidebar.classList.add('collapsed');
        }
    })();

    /* ── Theme Toggle with Circular Reveal Motion & View Transitions API ── */
    function toggleTheme(event) {
        const html = document.documentElement;
        const isDarkNow = html.classList.contains('dark');
        const willBeDark = !isDarkNow;

        const performToggle = () => {
            html.classList.toggle('dark', willBeDark);
            localStorage.setItem('whusnet-theme', willBeDark ? 'dark' : 'light');
            syncThemeIcon(willBeDark);
        };

        const prefersReducedMotion = window.matchMedia('(prefers-color-scheme: reduce)').matches ||
                                     window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (document.startViewTransition && !prefersReducedMotion) {
            let x = window.innerWidth / 2;
            let y = window.innerHeight / 2;

            if (event && (event.clientX !== undefined || (event.touches && event.touches[0]))) {
                x = event.clientX ?? event.touches[0].clientX;
                y = event.clientY ?? event.touches[0].clientY;
            } else {
                const btn = document.getElementById('themeToggle');
                if (btn) {
                    const rect = btn.getBoundingClientRect();
                    x = rect.left + rect.width / 2;
                    y = rect.top + rect.height / 2;
                }
            }

            const endRadius = Math.hypot(
                Math.max(x, window.innerWidth - x),
                Math.max(y, window.innerHeight - y)
            );

            html.classList.add('theme-transitioning');

            const transition = document.startViewTransition(() => {
                performToggle();
            });

            transition.ready.then(() => {
                const clipPath = [
                    `circle(0px at ${x}px ${y}px)`,
                    `circle(${endRadius}px at ${x}px ${y}px)`
                ];

                const animation = html.animate(
                    {
                        clipPath: willBeDark ? clipPath : [...clipPath].reverse()
                    },
                    {
                        duration: 450,
                        easing: 'cubic-bezier(0.4, 0, 0.2, 1)',
                        pseudoElement: willBeDark
                            ? '::view-transition-new(root)'
                            : '::view-transition-old(root)'
                    }
                );

                animation.onfinish = () => {
                    html.classList.remove('theme-transitioning');
                };
            }).catch(() => {
                html.classList.remove('theme-transitioning');
            });
        } else {
            html.classList.add('theme-transitioning-fallback');
            performToggle();
            setTimeout(() => {
                html.classList.remove('theme-transitioning-fallback');
            }, 300);
        }
    }

    function syncThemeIcon(isDark) {
        const moon = document.getElementById('themeIconMoon');
        const sun = document.getElementById('themeIconSun');
        if (!moon || !sun) return;

        if (isDark) {
            moon.classList.add('hidden', 'scale-0', '-rotate-90');
            moon.classList.remove('scale-100', 'rotate-0');

            sun.classList.remove('hidden');
            requestAnimationFrame(() => {
                sun.classList.remove('scale-0', 'rotate-90', 'opacity-0');
                sun.classList.add('scale-100', 'rotate-0', 'opacity-100');
            });
        } else {
            sun.classList.add('hidden', 'scale-0', 'rotate-90');
            sun.classList.remove('scale-100', 'rotate-0');

            moon.classList.remove('hidden');
            requestAnimationFrame(() => {
                moon.classList.remove('scale-0', '-rotate-90', 'opacity-0');
                moon.classList.add('scale-100', 'rotate-0', 'opacity-100');
            });
        }
    }

    /* Init theme icons based on current mode */
    (function () {
        const isDark = document.documentElement.classList.contains('dark');
        syncThemeIcon(isDark);
    })();

    /* Listen to OS changes if user has not set preference */
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', e => {
        if (localStorage.getItem('whusnet-theme')) return;
        document.documentElement.classList.toggle('dark', e.matches);
        syncThemeIcon(e.matches);
    });

    /* ── Bantuan / Pintasan Keyboard ── */
    function setHelpTab(tab) {
        const on  = 'px-3 py-2 text-xs font-semibold border-b-2 transition-colors flex items-center gap-1.5 border-sky-600 dark:border-sky-400 text-sky-600 dark:text-sky-400';
        const off = 'px-3 py-2 text-xs font-semibold border-b-2 transition-colors flex items-center gap-1.5 border-transparent text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-100';
        ['keys', 'actions'].forEach(t => {
            const btn = document.getElementById('helptab-' + t);
            const pane = document.getElementById('helppane-' + t);
            if (btn) { btn.className = t === tab ? on : off; btn.setAttribute('aria-selected', t === tab); }
            if (pane) pane.classList.toggle('hidden', t !== tab);
        });
    }

    function openHelp(tab = 'keys') {
        const template = document.getElementById('shortcuts-modal-template');
        if (template && template.dataset.mounted !== '1') {
            template.dataset.mounted = '1';
            template.parentNode.insertBefore(template.content.cloneNode(true), template);
        }
        setHelpTab(tab);
        const m = document.getElementById('shortcutsModal');
        if (m) m.classList.remove('hidden');
    }

    function closeHelp() {
        const m = document.getElementById('shortcutsModal');
        if (m) m.classList.add('hidden');
    }

    // pageListen, bukan document.addEventListener: script ini dieksekusi ulang
    // tiap navigasi boost. Dulu listener menumpuk ⇒ setelah 2 kali pindah menu
    // Ctrl+D men-toggle tema 2x (alias tidak berubah sama sekali).
    window.pageListen(document, 'keydown', e => {
        const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName)
                    || document.activeElement.isContentEditable;
        // Modal yang belum dipasang (masih di <template>) = tertutup.
        const helpModal = document.getElementById('shortcutsModal');
        const helpOpen = !!helpModal && !helpModal.classList.contains('hidden');

        if (e.key === 'Escape' && helpOpen) { closeHelp(); return; }
        if (e.key === 'Escape') {
            const sidebar = document.getElementById('sidebar');
            if (sidebar && !sidebar.classList.contains('-translate-x-full') && window.innerWidth < 768) {
                toggleSidebar();
                return;
            }
        }
        if (typing) return;

        if ((e.ctrlKey && e.key.toLowerCase() === 'd') || (e.altKey && e.key.toLowerCase() === 't')) {
            e.preventDefault();
            toggleTheme(e);
            return;
        }

        if (e.key === '/') {
            const search = document.getElementById('globalSearch');
            if (search) { e.preventDefault(); search.focus(); }
            return;
        }
        if (e.key === '?') { e.preventDefault(); openHelp(); }
    });
</script>
<script>
    window.confirmAction = function(message, formElement) {
        window.Dialog.show({
            title: 'Konfirmasi',
            message: message,
            icon: 'warning',
            buttons: [
                { text: 'Batal', type: 'secondary' },
                { text: 'Lanjutkan', type: 'primary', onClick: () => {
                    window.Dialog.close();
                    if (formElement && formElement.submit) {
                        if (typeof NProgress !== 'undefined') NProgress.start();
                        formElement.submit();
                    }
                }}
            ]
        });
    };

    window.confirmDelete = function(message, formElement) {
        window.Dialog.show({
            title: 'Konfirmasi Hapus',
            message: message,
            icon: 'error',
            buttons: [
                { text: 'Batal', type: 'secondary' },
                { text: 'Ya, Hapus', type: 'danger', onClick: () => {
                    window.Dialog.close();
                    if (formElement && formElement.submit) {
                        if (typeof NProgress !== 'undefined') NProgress.start();
                        formElement.submit();
                    }
                }}
            ]
        });
    };

    window.Alert = function(title, message, icon = 'info') {
        window.Dialog.show({
            title: title,
            message: message,
            icon: icon,
            buttons: [
                { text: 'Tutup', type: 'secondary', onClick: () => window.Dialog.close() }
            ]
        });
    };

    window.Confirm = function(title, message, icon = 'warning', onConfirm = null, onCancel = null) {
        window.Dialog.show({
            title: title,
            message: message,
            icon: icon,
            buttons: [
                { text: 'Batal', type: 'secondary', onClick: () => {
                    window.Dialog.close();
                    if (typeof onCancel === 'function') onCancel();
                }},
                { text: 'Ya, Lanjutkan', type: 'primary', onClick: () => {
                    window.Dialog.close();
                    if (typeof onConfirm === 'function') onConfirm();
                }}
            ]
        });
    };

    // pageListen: script ini dieksekusi ulang tiap navigasi boost — tanpa itu
    // satu listener konfirmasi bertambah per pindah halaman (ADHOC-297 P8).
    window.pageListen(document, 'submit', function(e) {
        const form = e.target;
        // Baca lewat getAttribute(), JANGAN properti action/method/id milik
        // elemen form: field bernama `action`/`method`/`id` di dalam form menimpa
        // properti itu dengan ELEMEN-nya. Dulu includes() pada properti action melempar
        // TypeError di form ber-field `action` (QR chooser, Reassign gudang…)
        // → listener berhenti sebelum preventDefault() → form terkirim TANPA
        // dialog konfirmasi. Penjaga: DialogKonfirmasiFormBerFieldActionTest.
        const formMethod = (form.getAttribute('method') || 'get').toLowerCase();
        const formAction = form.getAttribute('action') || '';
        if (formMethod === 'get') return;
        if (form.classList.contains('no-confirm') ||
            form.getAttribute('id') === 'logout-form' ||
            formAction.includes('login') || formAction.includes('logout')) {
            return;
        }
        const onsubmitAttr = form.getAttribute('onsubmit');
        if (onsubmitAttr && (onsubmitAttr.includes('confirmAction') || onsubmitAttr.includes('confirmDelete') || onsubmitAttr.includes('Confirm'))) {
            return;
        }
        if (e.defaultPrevented) return;
        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
            e.preventDefault();
            form.reportValidity();
            return;
        }
        e.preventDefault();

        let method = formMethod.toUpperCase();
        const methodInput = form.querySelector('input[name="_method"]');
        if (methodInput) method = methodInput.value.toUpperCase();

        let actionWord = 'menyimpan', title = 'Konfirmasi Simpan', icon = 'warning',
            confirmText = 'Ya, Simpan', confirmType = 'primary';
        if (method === 'DELETE') {
            actionWord = 'menghapus'; title = 'Konfirmasi Hapus'; icon = 'error';
            confirmText = 'Ya, Hapus'; confirmType = 'danger';
        } else if (method === 'PUT' || method === 'PATCH') {
            actionWord = 'mengubah'; title = 'Konfirmasi Ubah'; confirmText = 'Ya, Ubah';
        } else {
            title = 'Konfirmasi Tambah'; confirmText = 'Ya, Lanjutkan';
        }

        let customMessage = null;
        if (e.submitter && e.submitter.getAttribute('data-confirm')) {
            customMessage = e.submitter.getAttribute('data-confirm');
        } else if (form.getAttribute('data-confirm')) {
            customMessage = form.getAttribute('data-confirm');
        }

        window.Dialog.show({
            title: title,
            message: customMessage || `Apakah Anda yakin ingin ${actionWord} data ini?`,
            icon: icon,
            buttons: [
                { text: 'Batal', type: 'secondary', onClick: () => {
                    window.Dialog.close();
                    if (typeof NProgress !== 'undefined') NProgress.done();
                }},
                { text: confirmText, type: confirmType, onClick: () => {
                    window.Dialog.close();
                    // Bukan memanggil submit() milik form: field bernama `submit` menimpanya.
                    HTMLFormElement.prototype.submit.call(form);
                }}
            ]
        });
    });
</script>

{{-- ═══════════════════════════════════════════════
     MODAL BANTUAN & PINTASAN KEYBOARD (global)
═══════════════════════════════════════════════ --}}
<style>
    .kbd {
        font-family: ui-monospace, 'JetBrains Mono', monospace;
        font-size: 10px;
        padding: 2px 6px;
        border-radius: 4px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        white-space: nowrap;
    }
    html.dark .kbd { border-color: #334155; background: #0f172a; color: #cbd5e1; }
</style>
{{-- Modal Bantuan/Pintasan (±215 elemen) disimpan di <template> dan baru
     dipasang openHelp() saat pertama dibuka — dulu ikut di DOM semua halaman
     walau hampir tak pernah dibuka (audit Lighthouse 2026-11-24). --}}
<template id="shortcuts-modal-template">
<div id="shortcutsModal" onclick="closeHelp()" role="dialog" aria-modal="true" aria-labelledby="shortcutsTitle"
     class="hidden fixed inset-0 z-50 bg-slate-900/50 dark:bg-slate-950/70 backdrop-blur-sm flex items-center justify-center p-4">
    <div onclick="event.stopPropagation()" class="bg-white dark:bg-slate-800 rounded-lg max-w-lg w-full max-h-[85vh] flex flex-col shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">

        <div class="px-5 py-3 border-b border-slate-100 dark:border-slate-700/60 flex items-center justify-between shrink-0">
            <h2 id="shortcutsTitle" class="font-bold text-slate-900 dark:text-slate-50 text-sm flex items-center gap-2">
                <svg class="h-4 w-4 text-sky-600 dark:text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 17h.01"/>
                </svg>
                Bantuan
            </h2>
            <button onclick="closeHelp()" aria-label="Tutup" class="text-slate-400 dark:text-slate-500 hover:text-slate-600 dark:hover:text-slate-300">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>

        {{-- Tab bar dalam panel yang sama (border-bottom, bukan card baru) --}}
        <div class="flex border-b border-slate-100 dark:border-slate-700/60 px-2 shrink-0" role="tablist">
            <button onclick="setHelpTab('keys')" id="helptab-keys" role="tab"
                    class="px-3 py-2 text-xs font-semibold border-b-2 transition-colors flex items-center gap-1.5">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect width="20" height="16" x="2" y="4" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M6 8h.01M10 8h.01M14 8h.01M18 8h.01M8 12h.01M12 12h.01M16 12h.01M7 16h10"/></svg>
                Pintasan
            </button>
            <button onclick="setHelpTab('actions')" id="helptab-actions" role="tab"
                    class="px-3 py-2 text-xs font-semibold border-b-2 transition-colors flex items-center gap-1.5">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m3 17 2 2 4-4"/><path d="M13 6h8"/><path d="M13 12h8"/><path d="M13 18h8"/></svg>
                Tombol Aksi
            </button>
        </div>

        <div class="overflow-y-auto p-5 text-xs text-slate-600 dark:text-slate-300">

            {{-- TAB: PINTASAN --}}
            <div id="helppane-keys" role="tabpanel" aria-labelledby="helptab-keys" class="space-y-5">
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500 mb-2">Worksheet Ticketing (Helpdesk &amp; NOC)</p>
                    <dl class="space-y-1.5">
                        <div class="flex justify-between gap-4"><dt>Buka / toggle form tiket baru</dt><dd><kbd class="kbd">N</kbd> / <kbd class="kbd">Alt</kbd>+<kbd class="kbd">N</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt>Tutup panel form / batalkan aksi</dt><dd><kbd class="kbd">Esc</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt>Simpan &amp; buat tiket baru</dt><dd><kbd class="kbd">Ctrl</kbd>+<kbd class="kbd">Enter</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt>Pilih pelanggan teratas di pencarian</dt><dd><kbd class="kbd">Enter</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt>Pindah baris tiket aktif</dt><dd><kbd class="kbd">&uarr;</kbd> <kbd class="kbd">&darr;</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt>Pindah tab antrean (Ticket / NOC / FOP)</dt><dd><kbd class="kbd">&larr;</kbd> <kbd class="kbd">&rarr;</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt>Buka detail drawer tiket</dt><dd><kbd class="kbd">Enter</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span> Quick: Selesaikan tiket</dt><dd><kbd class="kbd">C</kbd> &rarr; <kbd class="kbd">Enter</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0"></span> Quick: Eskalasi ke NOC</dt><dd><kbd class="kbd">V</kbd> &rarr; <kbd class="kbd">Enter</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-indigo-500 shrink-0"></span> Quick: Teruskan ke FOP</dt><dd><kbd class="kbd">B</kbd> &rarr; <kbd class="kbd">Enter</kbd></dd></div>
                    </dl>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500 mb-2">Tabel (List Pelanggan)</p>
                    <dl class="space-y-1.5">
                        <div class="flex justify-between gap-4"><dt>Pindah baris</dt><dd><kbd class="kbd">&uarr;</kbd> <kbd class="kbd">&darr;</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt>Baris pertama / terakhir</dt><dd><kbd class="kbd">Home</kbd> <kbd class="kbd">End</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt>Halaman sebelum / sesudah</dt><dd><kbd class="kbd">PgUp</kbd> <kbd class="kbd">PgDn</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt>Buka menu aksi baris</dt><dd><kbd class="kbd">Enter</kbd></dd></div>
                    </dl>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500 mb-2">Global</p>
                    <dl class="space-y-1.5">
                        <div class="flex justify-between gap-4"><dt>Fokus pencarian global</dt><dd><kbd class="kbd">/</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt>Ganti tema Light/Dark</dt><dd><kbd class="kbd">Ctrl</kbd>+<kbd class="kbd">D</kbd> / <kbd class="kbd">Alt</kbd>+<kbd class="kbd">T</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt>Tutup menu / modal</dt><dd><kbd class="kbd">Esc</kbd></dd></div>
                        <div class="flex justify-between gap-4"><dt>Buka bantuan ini</dt><dd><kbd class="kbd">?</kbd></dd></div>
                    </dl>
                </div>
                <p class="text-[11px] text-slate-400 dark:text-slate-500 border-t border-slate-100 dark:border-slate-700/60 pt-3">
                    Pintasan tabel &amp; worksheet tidak aktif saat kursor berada di kolom isian &mdash;
                    kecuali <kbd class="kbd">Alt</kbd>+<kbd class="kbd">N</kbd> (toggle form) dan <kbd class="kbd">Ctrl</kbd>+<kbd class="kbd">Enter</kbd> (submit tiket) yang berlaku di mana saja.
                </p>
            </div>

            {{-- TAB: TOMBOL AKSI --}}
            <div id="helppane-actions" role="tabpanel" aria-labelledby="helptab-actions" class="hidden space-y-5">
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500 mb-2">Menu Aksi Baris &mdash; tombol [&hellip;] di kolom paling kanan</p>
                    <dl class="space-y-2.5">
                        <div class="flex gap-3">
                            <svg class="h-4 w-4 text-slate-400 dark:text-slate-500 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0"/><circle cx="12" cy="12" r="3"/></svg>
                            <div><dt class="font-semibold text-slate-800 dark:text-slate-100">Lihat Detail</dt>
                                 <dd>Buka halaman pelanggan: layanan, riwayat tagihan, tiket, dan perangkat.</dd></div>
                        </div>
                        <div class="flex gap-3">
                            <svg class="h-4 w-4 text-slate-400 dark:text-slate-500 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 20h9"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                            <div><dt class="font-semibold text-slate-800 dark:text-slate-100">Edit Data</dt>
                                 <dd>Ubah identitas, alamat, paket, dan harga. Perubahan masuk audit log.</dd></div>
                        </div>
                        <div class="flex gap-3">
                            <svg class="h-4 w-4 text-slate-400 dark:text-slate-500 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7"/><path stroke-linecap="round" stroke-linejoin="round" d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect width="12" height="8" x="6" y="14" rx="1"/></svg>
                            <div><dt class="font-semibold text-slate-800 dark:text-slate-100">Cetak Tagihan</dt>
                                 <dd>Hasilkan PDF invoice periode berjalan. Tidak mengubah status bayar.</dd></div>
                        </div>
                        <div class="flex gap-3">
                            <svg class="h-4 w-4 text-emerald-500 mt-0.5 shrink-0" viewBox="0 0 24 24" fill="currentColor"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.16-.17.2-.35.22-.64.08-.3-.15-1.26-.47-2.4-1.48-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.14.3-.35.44-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.22 3.07c.15.2 2.1 3.2 5.08 4.49.7.3 1.26.49 1.7.63.7.22 1.36.19 1.87.11.57-.08 1.76-.72 2-1.41.25-.7.25-1.29.18-1.41-.08-.13-.27-.2-.57-.35M12.05 21.8h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26C2.16 6.45 6.6 2.02 12.05 2.02a9.82 9.82 0 0 1 6.99 2.9 9.83 9.83 0 0 1 2.89 6.99c0 5.45-4.44 9.89-9.88 9.89"/></svg>
                            <div><dt class="font-semibold text-slate-800 dark:text-slate-100">Kirim WhatsApp</dt>
                                 <dd>Buka percakapan ke nomor pelanggan untuk pengingat tagihan.</dd></div>
                        </div>
                        <div class="flex gap-3">
                            <svg class="h-4 w-4 text-amber-600 dark:text-amber-400 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="m4.9 4.9 14.2 14.2"/></svg>
                            <div><dt class="font-semibold text-amber-700 dark:text-amber-300">Isolir Layanan &mdash; bisa dibatalkan</dt>
                                 <dd>Blokir akses internet sementara. Pelanggan tetap terdaftar dan tagihan tetap berjalan. Butuh konfirmasi; untuk mengembalikan buka menu yang sama &rarr; <em>Buka Isolir</em>.</dd></div>
                        </div>
                        <div class="flex gap-3">
                            <svg class="h-4 w-4 text-rose-600 dark:text-rose-400 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18"/><path stroke-linecap="round" stroke-linejoin="round" d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                            <div><dt class="font-semibold text-rose-700 dark:text-rose-300">Terminasi &mdash; permanen</dt>
                                 <dd>Putus langganan dan keluarkan dari billing aktif. Butuh konfirmasi dan <strong>tidak bisa dibatalkan</strong> dari halaman ini.</dd></div>
                        </div>
                    </dl>
                </div>
                <div class="border-t border-slate-100 dark:border-slate-700/60 pt-4">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500 mb-2">Aksi Cepat Ticketing (Quick Dispatch)</p>
                    <dl class="space-y-2.5">
                        <div class="flex gap-3">
                            <svg class="h-4 w-4 text-emerald-600 dark:text-emerald-400 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                            <div><dt class="font-semibold text-slate-800 dark:text-slate-100">Selesaikan Tiket (<kbd class="kbd">C</kbd>)</dt>
                                 <dd>Menutup tiket yang selesai ditangani Helpdesk/NOC secara tuntas dengan catatan penyelesaian.</dd></div>
                        </div>
                        <div class="flex gap-3">
                            <svg class="h-4 w-4 text-amber-600 dark:text-amber-400 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8-8 8-4-4-6 6"/></svg>
                            <div><dt class="font-semibold text-slate-800 dark:text-slate-100">Eskalasi ke NOC (<kbd class="kbd">V</kbd>)</dt>
                                 <dd>Memindahkan penanganan tiket ke tim NOC untuk investigasi jaringan atau konfigurasi teknis.</dd></div>
                        </div>
                        <div class="flex gap-3">
                            <svg class="h-4 w-4 text-indigo-600 dark:text-indigo-400 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.199l-4-4m0 0l-4 4m4-4V3"/></svg>
                            <div><dt class="font-semibold text-slate-800 dark:text-slate-100">Teruskan ke FOP (<kbd class="kbd">B</kbd>)</dt>
                                 <dd>Menerbitkan tugas kunjungan lapangan ke tim teknisi FOP untuk pengecekan fisik/kabel di lokasi.</dd></div>
                        </div>
                    </dl>
                </div>
                <div class="border-t border-slate-100 dark:border-slate-700/60 pt-4">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500 mb-2">Aksi Massal</p>
                    <p class="mb-2">Centang kotak di kiri baris &mdash; atau kotak di baris judul untuk memilih seluruh baris
                       <em>di halaman yang sedang tampil</em> &mdash; lalu pakai bilah biru yang muncul di atas tabel.</p>
                    <p class="text-[11px] text-slate-400 dark:text-slate-500">
                       Centang di baris judul sengaja tidak menyapu seluruh hasil filter: memilih ribuan baris
                       yang tidak terlihat terlalu berisiko untuk aksi seperti Isolir.
                    </p>
                </div>
                <div class="border-t border-slate-100 dark:border-slate-700/60 pt-4">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500 mb-2">Membaca Kolom Tagihan</p>
                    <dl class="space-y-1.5">
                        <div class="flex justify-between gap-4"><dt>Nominal hijau + &ldquo;Lunas&rdquo;</dt><dd class="text-emerald-600 dark:text-emerald-400">sudah dibayar</dd></div>
                        <div class="flex justify-between gap-4"><dt>Nominal netral + &ldquo;Belum dibayar&rdquo;</dt><dd class="text-slate-500 dark:text-slate-400">belum jatuh tempo</dd></div>
                        <div class="flex justify-between gap-4"><dt>Nominal &amp; tanggal merah</dt><dd class="text-rose-600 dark:text-rose-400">sudah lewat tempo</dd></div>
                    </dl>
                </div>
            </div>
        </div>
    </div>
</div>
</template>

<script>
    /*
     * Masking nominal rupiah: kasir mengetik 150000, layar menampilkan 150.000.
     *
     * Dipasang di layout (bukan resources/js) supaya berlaku di semua form uang
     * tanpa build step, sejalan dengan Alpine & banner realtime di atas.
     *
     * Input bertanda `data-rupiah` WAJIB `type="text"` — `type="number"` menolak
     * titik dan mengosongkan sendiri isinya begitu formatnya "tidak valid".
     *
     * Nilai dikembalikan ke angka polos SAAT SUBMIT, jadi payload tetap
     * `150000`. Server tetap menormalkan sendiri lewat `App\Support\RupiahInput`
     * — nominal uang tidak boleh bergantung pada JS yang jalan.
     */
    (function () {
        // Script ini ada di <body> ⇒ dieksekusi ULANG tiap navigasi hx-boost
        // (ADHOC-297 P3). Listener `input`/`submit` di document cukup sekali per
        // tab — dulu tiap navigasi menambah sepasang lagi. Kunjungan berikutnya
        // cuma perlu memformat nilai awal kolom [data-rupiah] halaman baru.
        if (window.__rupiahBound) {
            window.onPageReady(() => window.formatInputRupiah());
            return;
        }
        window.__rupiahBound = true;

        const digitSebelumKursor = (teks, posisi) => (teks.slice(0, posisi).match(/\d/g) || []).length;

        const format = (mentah) => {
            // Satu koma desimal saja; sisanya dibuang supaya "1,5,7" tak lahir.
            const [utuhMentah, ...ekor] = mentah.replace(/[^\d,]/g, '').split(',');
            // Nol di depan dibuang ("05" → "5", "0150000" → "150.000"): kolom
            // default "0" dulu harus dihapus manual dulu, kalau tidak hasil
            // ketikan jadi "05"/"50". Satu "0" tetap dipertahankan kalau memang
            // cuma itu isinya (atau sebelum koma: "0,5").
            const utuh = utuhMentah.replace(/^0+(?=\d)/, '');
            const ribuan = utuh.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

            if (ekor.length === 0) return ribuan;

            return ribuan + ',' + ekor.join('').slice(0, 2);
        };

        /*
         * Nilai yang DATANG DARI SERVER ambigu, sementara ketikan tidak.
         *
         * Saat mengetik, titik selalu berarti pemisah ribuan — itulah kenapa
         * format() membuangnya. Tapi `old()` sesudah validasi gagal berisi
         * bentuk MESIN hasil RupiahInput, di mana titik justru desimal:
         * `150000.50`. Melewatkannya ke format() menghasilkan `15.000.050` —
         * seratus kali lipat, langsung terkirim ulang saat pengguna menekan
         * simpan lagi. Titik desimal karena itu dikenali lebih dulu di sini,
         * dengan aturan yang SAMA seperti App\Support\RupiahInput di server:
         * hanya `\d+.\d{1,2}` tanpa koma yang dianggap desimal.
         */
        const dariServer = (nilai) => {
            const teks = String(nilai ?? '').trim();

            // Ekor float JS (`22262903.23 - 1.49` = "22262901.740000002",
            // potong saldo di modal Bayar Cepat): ≥4 digit setelah titik tak
            // mungkin ribuan (grup ribuan selalu 3 digit), jadi dibulatkan ke
            // 2 desimal. Dulu jatuh ke format() → titik dibuang → nominal
            // membengkak miliaran kali lipat, ditolak 422 (laporan user
            // 2026-12-01, I1X13ARQ000001).
            if (/^-?\d+\.\d{4,}$/.test(teks)) {
                return (Math.round(parseFloat(teks) * 100) / 100).toFixed(2).replace('.', ',');
            }

            return /^-?\d+\.\d{1,2}$/.test(teks) ? teks.replace('.', ',') : teks;
        };

        // Sisipkan teks di posisi kursor/seleksi lalu biarkan listener `input`
        // (rapikan) memformat ulang — dipakai numpad "." dan tempel di bawah.
        const sisipkan = (input, teks) => {
            const mulai = input.selectionStart ?? input.value.length;
            const selesai = input.selectionEnd ?? mulai;
            input.value = input.value.slice(0, mulai) + teks + input.value.slice(selesai);
            const kursor = mulai + teks.length;
            input.setSelectionRange(kursor, kursor);
            input.dispatchEvent(new Event('input', { bubbles: true }));
        };

        window.Rupiah = {
            format,
            /** Nilai bawaan/`old()` dari server → tampilan bermasking. */
            formatDariServer: (nilai) => format(dariServer(nilai)),
            /** "150.000,50" → "150000.50" — bentuk yang dikirim ke server. */
            polos: (nilai) => String(nilai ?? '').replace(/[^\d,-]/g, '').replace(',', '.'),
            /** Angka siap hitung; NaN kalau kosong/bukan angka. */
            angka: (nilai) => parseFloat(window.Rupiah.polos(nilai)),
            /**
             * Lucuti masking SEMUA kolom `[data-rupiah]` di satu form — dipakai
             * pemanggil yang submit programatik (`form.submit()`), yang TIDAK
             * memicu event `submit` sehingga listener capture-phase di bawah
             * (yang biasanya menangani ini) tidak pernah jalan. Tanpa ini,
             * server menerima "150.000,50" bukan "150000.50".
             */
            normalisasiForm: (form) => {
                form.querySelectorAll('[data-rupiah]').forEach((input) => {
                    input.value = window.Rupiah.polos(input.value);
                });
            },
        };

        const rapikan = (input) => {
            const sebelum = input.value;
            const posisi = input.selectionStart ?? sebelum.length;
            // Nol depan yang dibuang format() ikut dikurangkan dari hitungan
            // digit sebelum kursor — tanpa ini kursor meloncat satu digit ke
            // kanan setiap kali "0" di depan hilang.
            const nolDepanTerbuang = (sebelum.replace(/[^\d,]/g, '').split(',')[0].match(/^0+(?=\d)/) || [''])[0].length;
            const digit = Math.max(0, digitSebelumKursor(sebelum, posisi) - nolDepanTerbuang);

            input.value = format(sebelum);

            // Kursor dikembalikan berdasarkan JUMLAH DIGIT sebelumnya, bukan
            // indeks karakter: titik yang baru disisipkan menggeser indeks dan
            // kursor akan meloncat ke tempat yang salah saat menyunting tengah.
            let hitung = 0;
            let target = input.value.length;
            for (let i = 0; i < input.value.length; i++) {
                if (/\d/.test(input.value[i])) hitung++;
                if (hitung === digit) { target = i + 1; break; }
            }
            // Tak ada digit di kiri kursor ⇒ kursor sebelum digit pertama (mis.
            // habis hapus digit pertama), bukan dilempar ke ujung kanan.
            if (digit === 0) {
                const digitPertama = input.value.search(/\d/);
                target = digitPertama === -1 ? input.value.length : digitPertama;
            }

            if (document.activeElement === input) {
                input.setSelectionRange(target, target);
            }
        };

        const kolomRupiah = (el) => el instanceof HTMLInputElement && el.matches('[data-rupiah]');
        // "0" / "0,00" — nilai bawaan yang mestinya langsung tertimpa ketikan.
        // Sengaja BUKAN "0," (orang sedang mengetik desimal "0,5").
        const masihNol = (nilai) => /^[0.\s]+(,00)?$/.test(nilai);

        // Kolom yang masih nol: ketikan digit pertama MENGGANTI nolnya, di mana
        // pun kursornya. Tanpa ini klik di kiri "0" lalu ketik 5 jadi "50".
        document.addEventListener('beforeinput', (e) => {
            if (! kolomRupiah(e.target) || e.inputType !== 'insertText' || ! /^\d+$/.test(e.data ?? '')) return;
            if (! masihNol(e.target.value)) return;

            e.preventDefault();
            e.target.value = format(e.data);
            e.target.setSelectionRange(e.target.value.length, e.target.value.length);
            e.target.dispatchEvent(new Event('input', { bubbles: true }));
        });

        // Backspace/Delete tepat di sebelah titik ribuan: hapus DIGIT di
        // baliknya. Sebelumnya yang terhapus cuma titiknya, lalu format()
        // memasangnya lagi — kelihatan seperti tombol hapus tidak jalan,
        // nominal di tengah tidak bisa diedit.
        document.addEventListener('keydown', (e) => {
            const input = e.target;
            if (! kolomRupiah(input) || (e.key !== 'Backspace' && e.key !== 'Delete')) return;
            const posisi = input.selectionStart;
            if (posisi === null || posisi !== input.selectionEnd) return;

            if (e.key === 'Backspace' && input.value[posisi - 1] === '.') {
                input.setSelectionRange(posisi - 1, posisi - 1);
            } else if (e.key === 'Delete' && input.value[posisi] === '.') {
                input.setSelectionRange(posisi + 1, posisi + 1);
            }
        });

        // Tombol "." di NUMPAD = desimal (laporan user 2026-12-01: kasir
        // mengetik 22262903[.]23 di numpad → 2.226.290.323 → ditolak 422).
        // Sengaja HANYA numpad: titik keyboard utama tetap ribuan, karena
        // kasir yang biasa mengetik "150.000" akan tercatat Rp 150 TANPA
        // error kalau titik itu dibaca desimal — jauh lebih berbahaya.
        document.addEventListener('keydown', (e) => {
            if (! kolomRupiah(e.target) || e.code !== 'NumpadDecimal') return;
            e.preventDefault();
            const input = e.target;
            if (input.value.includes(',')) return;
            sisipkan(input, ',');
            // rapikan() menaruh kursor berdasarkan JUMLAH DIGIT, jadi koma yang
            // baru disisipkan berakhir di kanan kursor — digit sen berikutnya
            // akan masuk ke bagian rupiah. Kursor dipindah ke balik koma.
            const sesudahKoma = input.value.indexOf(',') + 1;
            input.setSelectionRange(sesudahKoma, sesudahKoma);
        });

        // Tempel: bentuk mesin `22262903.23` (1–2 digit setelah satu titik,
        // tanpa koma — tak mungkin ribuan) dibaca desimal, aturan SAMA dengan
        // dariServer() & App\Support\RupiahInput. Bentuk lain ("150.000",
        // "Rp 1.500.000,50") ditempel apa adanya lalu dirapikan seperti ketikan.
        document.addEventListener('paste', (e) => {
            if (! kolomRupiah(e.target)) return;
            const teks = (e.clipboardData?.getData('text') ?? '').replace(/[\s ]|Rp/gi, '');
            e.preventDefault();
            sisipkan(e.target, /^-?\d+\.\d{1,2}$/.test(teks) ? teks.replace('.', ',') : teks);
        });

        // Fokus ke kolom bernilai nol ⇒ isinya terseleksi, siap ditimpa.
        document.addEventListener('focusin', (e) => {
            if (kolomRupiah(e.target) && masihNol(e.target.value)) {
                const input = e.target;
                requestAnimationFrame(() => input.select());
            }
        });

        document.addEventListener('input', (e) => {
            if (kolomRupiah(e.target)) {
                rapikan(e.target);
            }
        });

        // Format nilai awal (hasil `old()` atau nilai bawaan server) — lewat
        // formatDariServer, bukan format(), karena bentuk mesin bisa membawa
        // titik desimal.
        const formatAwal = () => document.querySelectorAll('[data-rupiah]').forEach((input) => {
            if (input.value !== '') input.value = window.Rupiah.formatDariServer(input.value);
        });

        // onPageReady, bukan DOMContentLoaded — event itu tak pernah nyala lagi
        // setelah navigasi boost, jadi nilai old()/bawaan server tampil polos.
        window.onPageReady(formatAwal);
        // Tersedia untuk markup yang disisipkan SESUDAH halaman termuat.
        // Pemanggil AJAX yang ada sekarang (modal Bayar Cepat, tabel batch,
        // modal Hub pelanggan) memformat fieldnya masing-masing saat mengisi.
        window.formatInputRupiah = formatAwal;

        // Capture phase: normalisasi harus selesai sebelum handler submit lain
        // (mis. pengumpul baris batch) membaca nilainya.
        document.addEventListener('submit', (e) => {
            if (!(e.target instanceof HTMLFormElement)) return;
            window.Rupiah.normalisasiForm(e.target);
        }, true);
    })();
</script>

@yield('scripts')
@stack('scripts')

<x-toast />
<x-dialog />

{{-- ══ Indikator koneksi realtime ═══════════════════════════════════════════
     Sepuluh layar bergantung pada Echo (dashboard FOP, papan FOP task, task
     teknisi, dashboard & worksheet NOC, ticketing, antrean verifikasi, daftar
     tagihan, detail pelanggan, lonceng notifikasi). Sebelum ini tak ada satu
     pun yang memberi tahu kalau koneksinya putus — layar tampak normal sambil
     menampilkan data basi.

     Sejak queue pindah ke redis, taruhannya naik: event `ShouldBroadcast`
     lewat Horizon, jadi ada DUA titik kegagalan (Reverb mati atau Horizon
     mati) dengan gejala yang sama persis — diam.

     Ditaruh di layout, bukan di `resources/js/echo.js`, supaya tidak butuh
     `npm run build` untuk aktif. Menunggu `echo:ready` yang memang sudah
     di-dispatch echo.js.
--}}
<div id="realtime-offline-banner"
     class="hidden fixed bottom-4 left-1/2 -translate-x-1/2 z-[60] max-w-[calc(100%-2rem)]
            flex items-center gap-2.5 px-4 py-2.5 rounded-xl shadow-lg
            bg-amber-50 text-amber-900 border border-amber-200
            dark:bg-amber-950/90 dark:text-amber-200 dark:border-amber-800">
    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>
    </svg>
    <span class="text-xs font-semibold">
        Koneksi realtime terputus — data di halaman ini mungkin tertinggal.
    </span>
    <button type="button" onclick="window.location.reload()"
            class="text-xs font-bold underline underline-offset-2 hover:opacity-80 cursor-pointer shrink-0">
        Muat ulang
    </button>
</div>

<script>
    (function () {
        // Script ini dieksekusi ulang tiap navigasi hx-boost, sedangkan koneksi
        // pusher hidup sepanjang tab. Dulu tiap kunjungan menambah satu
        // `bind('state_change')` (menumpuk + menahan elemen banner halaman lama),
        // dan banner baru selalu tersembunyi walau koneksi masih putus.
        // Sekarang: bind sekali per tab, elemen banner dicari ulang tiap kali,
        // dan kunjungan berikutnya cuma menyamakan tampilan banner baru.
        const banner = () => document.getElementById('realtime-offline-banner');
        if (window.__realtimeBanner) {
            window.__realtimeBanner.sync();
            return;
        }

        // Jangan langsung berteriak saat halaman baru dibuka: koneksi WebSocket
        // wajar melewati `connecting` sebentar. Banner cuma muncul kalau putusnya
        // BERTAHAN — kalau tidak, tiap kali membuka halaman admin melihat
        // peringatan yang langsung hilang, dan lama-lama peringatan itu diabaikan
        // justru saat benar-benar penting.
        const TUNDA_MS = 8000;
        let timer = null;
        let terlihat = false;

        const tampilkan = () => {
            terlihat = true;
            banner()?.classList.remove('hidden');
        };
        const sembunyikan = () => {
            clearTimeout(timer);
            timer = null;
            terlihat = false;
            banner()?.classList.add('hidden');
        };

        window.__realtimeBanner = {
            sync: () => banner()?.classList.toggle('hidden', !terlihat),
        };

        const tandaiPutus = () => {
            if (timer) return;
            timer = setTimeout(tampilkan, TUNDA_MS);
        };

        const pasang = () => {
            const pusher = window.Echo?.connector?.pusher;
            if (!pusher) return;

            pusher.connection.bind('state_change', (states) => {
                if (states.current === 'connected') {
                    sembunyikan();
                } else if (['unavailable', 'disconnected', 'failed'].includes(states.current)) {
                    tandaiPutus();
                }
            });

            // Halaman yang dibuka saat server WebSocket sudah mati tidak pernah
            // mengalami `state_change` ke `connected`, jadi keadaan awal ikut
            // diperiksa — kalau tidak, justru kasus paling parah yang senyap.
            if (['unavailable', 'disconnected', 'failed'].includes(pusher.connection.state)) {
                tandaiPutus();
            }
        };

        if (window.Echo) {
            pasang();
        } else {
            window.addEventListener('echo:ready', pasang, { once: true });
        }
    })();
</script>

<script>
    /*
     * Badge "Verifikasi Registrasi" realtime. Dulu angkanya cuma dihitung View
     * Composer saat render, jadi registrasi baru baru kelihatan setelah user
     * pindah halaman. Sekarang tiap RegistrationVerificationQueueChanged di Region
     * yang kelihatan user ⇒ ambil ulang angkanya dari server (lolos permission
     * + Region scope) lalu tulis ke badge menu & badge induk "Pelanggan".
     *
     * Subscribe SEKALI per tab (pola sama lonceng notifikasi): script ini
     * dieksekusi ulang tiap navigasi hx-boost, sedangkan channel Echo hidup
     * sepanjang tab. Elemen badge dicari ulang tiap event karena <body>
     * terganti tiap navigasi.
     */
    (function () {
        const badge = () => document.getElementById('badge-registration-verification');
        const el = badge();
        if (!el || window.__registrationBadgeBound) {
            return;
        }

        const popIds = JSON.parse(el.dataset.popIds || '[]');
        if (popIds.length === 0) {
            return;
        }

        const setCount = (target, count) => {
            target.textContent = count;
            target.classList.toggle('hidden', count <= 0);
        };

        let timer = null;
        const refresh = () => {
            // Debounce: beberapa event berdekatan (approve beruntun, pindah Region
            // = 2 event) cukup satu fetch.
            clearTimeout(timer);
            timer = setTimeout(async () => {
                const current = badge();
                if (!current) {
                    return;
                }
                try {
                    const response = await fetch(current.dataset.countUrl, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    if (!response.ok) {
                        return;
                    }
                    const { count } = await response.json();

                    // Badge induk = jumlah beberapa antrean; yang berubah di
                    // sini cuma bagian registrasi, jadi geser pakai selisih.
                    const previous = parseInt(current.textContent, 10) || 0;
                    const parent = document.getElementById('badge-pelanggan-total');
                    if (parent) {
                        setCount(parent, Math.max(0, (parseInt(parent.textContent, 10) || 0) + count - previous));
                    }
                    setCount(current, count);
                } catch (e) {
                    // Gagal jaringan ⇒ biarkan angka lama; navigasi berikutnya
                    // merender angka terbaru dari server.
                }
            }, 300);
        };

        const attach = () => {
            if (window.__registrationBadgeBound || typeof window.Echo === 'undefined') {
                return;
            }
            window.__registrationBadgeBound = true;
            popIds.forEach((popId) => {
                window.Echo.private('registration-verifications.' + popId)
                    .listen('.RegistrationVerificationQueueChanged', refresh);
            });
        };

        if (typeof window.Echo !== 'undefined') {
            attach();
        } else {
            window.addEventListener('echo:ready', attach, { once: true });
        }
    })();
</script>

<script>
    /*
     * Badge "Antrean Isolir"/Monitoring Isolir realtime
     * (docs/plan/Rancangan_Monitoring_Isolir_Pelanggan.md §21 Tahap 5) —
     * tanpa ini, angkanya cuma dihitung View Composer saat render, jadi baru
     * berubah setelah user pindah halaman (pola sama dengan badge Verifikasi
     * Registrasi di atas). Tiga pemicu yang bisa mengubah isi antrean:
     *   - CustomerVerificationStatusChanged di `customers-list.{popId}` —
     *     isolir/aktifkan kembali (broadcast fitur lain, didengarkan ulang).
     *   - InvoiceStatusUpdated di `invoices.{popId}` — piutang lunas
     *     (broadcast fitur lain, didengarkan ulang).
     *   - IsolationCaseQueueChanged di `isolation-cases.{popId}` — tandai
     *     manual/batalkan kasus, JALUR YANG TIDAK mengubah status layanan
     *     atau invoice, jadi butuh event khusus sendiri (tidak tercakup dua
     *     broadcast di atas).
     */
    (function () {
        const badge = () => document.getElementById('badge-isolir-queue');
        const el = badge();
        if (!el || window.__isolirQueueBadgeBound) {
            return;
        }

        const popIds = JSON.parse(el.dataset.popIds || '[]');
        // Hanya channel yang izinnya dipegang user (App\Support\
        // IsolirQueueRealtimeChannels) — dulu ketiganya selalu di-subscribe
        // ⇒ 403 per Region di setiap halaman untuk role tanpa invoices.view.
        const channels = JSON.parse(el.dataset.channels || '{}');
        if (popIds.length === 0 || Object.keys(channels).length === 0) {
            return;
        }

        const setCount = (target, count) => {
            target.textContent = count;
            target.classList.toggle('hidden', count <= 0);
        };

        let timer = null;
        const refresh = () => {
            clearTimeout(timer);
            timer = setTimeout(async () => {
                const current = badge();
                if (!current) {
                    return;
                }
                try {
                    const response = await fetch(current.dataset.countUrl, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    if (!response.ok) {
                        return;
                    }
                    const { count } = await response.json();
                    setCount(current, count);
                } catch (e) {
                    // Gagal jaringan ⇒ biarkan angka lama; navigasi berikutnya
                    // merender angka terbaru dari server.
                }
            }, 300);
        };

        const attach = () => {
            if (window.__isolirQueueBadgeBound || typeof window.Echo === 'undefined') {
                return;
            }
            window.__isolirQueueBadgeBound = true;
            popIds.forEach((popId) => {
                Object.entries(channels).forEach(([prefix, event]) => {
                    window.Echo.private(prefix + '.' + popId).listen(event, refresh);
                });
            });
        };

        if (typeof window.Echo !== 'undefined') {
            attach();
        } else {
            window.addEventListener('echo:ready', attach, { once: true });
        }
    })();
</script>
</body>
</html>
