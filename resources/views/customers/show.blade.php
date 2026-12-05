@extends('layouts.app')

@section('title', 'Detail Pelanggan: ' . $customer->full_name . ' — Whusnet Operasional')
@section('page_title', 'Detail Pelanggan')

@section('content')
@php
    $completeness = $customer->dataCompleteness();
    $missingRequiredLabels = array_values($completeness['missing_required']);
    $missingOptionalLabels = array_values($completeness['missing_optional']);
    $regDate = \App\Support\IndonesianDate::date($customer->registration_date);
    $latestInvoice = $customer->invoices->first();

    $monthlyPrice  = (float)($customer->customerService?->monthly_price ?? ($customer->internetPackage?->monthly_price ?? 0));
    $discount      = (float)($customer->customerService?->discount ?? ($customer->discount_amount ?? 0));
    $otherFee      = (float)($customer->customerService?->other_fee ?? 0);
    $ppnPercent    = $customer->customerService ? (float)$customer->customerService->ppn : (float)($customer->tax_percent ?? 0);

    $discountedPrice = max(0, $monthlyPrice - $discount);
    $ppnAmount       = round($discountedPrice * ($ppnPercent / 100), 2);
    // $otherFee SENGAJA TIDAK ikut $totalBill (2026-09-14) — Tagihan Bulanan
    // murni harga+PPN, sama seperti GenerateMonthlyInvoicesCommand &
    // CustomerController::store()/update(). $otherFee (materai dkk) cuma
    // sekali di Tagihan Awal/Registrasi, ditampilkan terpisah di breakdown
    // di bawah (tab Billing), bukan ditambah ke total di sini.
    $totalBill       = $customer->customerService
        ? (float)$customer->customerService->total_monthly_bill
        : ($discountedPrice + $ppnAmount);

    $isActive = in_array($customer->status, ['active', 'suspended']) || $customer->data_completeness_status === 'siap_billing';
@endphp

<!-- LAYER 1: NAKED PAGE HEADER (Strict Design System Rule: No card wrapper) -->
<div class="flex flex-col xl:flex-row xl:items-start xl:justify-between gap-4 mb-5 sm:mb-6">
    <div class="space-y-2 flex-1 min-w-0">
        <div class="flex items-center gap-2 sm:gap-2.5 flex-wrap">
            <h1 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-slate-50 tracking-tight leading-tight">
                {{ $customer->full_name }}
            </h1>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-semibold {{ $customer->subscriptionStatus?->badgeClasses() ?? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800' }}">
                ● Status: {{ $customer->subscriptionStatus->name ?? Str::headline($customer->status) }}
            </span>
            <div class="inline-flex items-center gap-1 bg-slate-100 dark:bg-slate-700/80 px-2 py-0.5 rounded text-xs font-mono font-medium text-slate-700 dark:text-slate-300 border border-slate-200/60 dark:border-slate-600/60">
                <span>{{ $displayIdLabel ?? 'CID' }}: {{ $displayId }}</span>
                <button type="button" onclick="copyText('{{ $displayId }}', 'CID')" class="text-slate-500 dark:text-slate-400 hover:text-sky-600 dark:hover:text-sky-400 ml-1 cursor-pointer transition-colors" title="Salin CID" aria-label="Salin CID">
                    <i class="fa-regular fa-copy"></i>
                </button>
            </div>
            @if($customer->collector)
                <span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-semibold bg-violet-50 dark:bg-violet-500/10 text-violet-700 dark:text-violet-400 border border-violet-200 dark:border-violet-500/20" title="Kolektor yang rutin menagih pelanggan ini">
                    <i class="fa-solid fa-user-tag mr-1 text-[10px] opacity-70"></i>
                    Kolektor: {{ $customer->collector->name }}
                </span>
            @else
                <span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-semibold bg-slate-50 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                    Belum Ada Kolektor
                </span>
            @endif

            {{-- Kabel melintang jalan (ADHOC-205): rute belum ditarik wajib dibereskan
                 saat Deact. Badge ini supaya terlihat tanpa harus buka tab Pemasangan. --}}
            @if($openCableCrossingCount > 0)
                <span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-semibold bg-amber-50 dark:bg-amber-500/10 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-500/30" title="Kabel melintang jalan yang belum selesai. Wajib ditarik saat Deact.">
                    <i class="fa-solid fa-triangle-exclamation mr-1 text-[10px] opacity-70"></i>
                    Kabel melintang: {{ $openCableCrossingCount }}
                </span>
            @endif

            {{-- Saldo Pelanggan (ADHOC-92) — pengganti badge "Lebih Bayar" lama.
                 Beda dari total overpay historis: ini saldo AKTIF (SUM kredit −
                 SUM debit), otomatis dipakai untuk tagihan Bulanan berikutnya
                 begitu terbit (FIFO periode terlama). Bukan sekadar catatan. --}}
            @can('customer_balance.view')
                @if($customerBalance > 0)
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-semibold bg-sky-50 dark:bg-sky-500/10 text-sky-700 dark:text-sky-400 border border-sky-200 dark:border-sky-500/20" title="Saldo aktif pelanggan ini — otomatis dipakai untuk tagihan Bulanan berikutnya begitu terbit (FIFO periode terlama dulu). Lihat riwayat di tab Billing.">
                        <i class="fa-solid fa-wallet mr-1 text-[10px] opacity-70"></i>
                        Saldo: Rp {{ number_format($customerBalance, 0, ',', '.') }}
                    </span>
                @endif
            @endcan
        </div>
        <div class="flex items-center gap-x-3 gap-y-1.5 flex-wrap text-xs text-slate-500 dark:text-slate-400">
            <span class="inline-flex items-center gap-1.5">
                <i class="fa-solid fa-wifi text-sky-500 text-[11px]"></i>
                <span>Paket: <strong class="text-slate-800 dark:text-slate-200 font-semibold">{{ $customer->internetPackage?->display_label ?? 'Belum Ada Paket' }}</strong></span>
                <span class="text-slate-500 dark:text-slate-400 font-mono">(Rp {{ number_format($totalBill, 0, ',', '.') }}/bln)</span>
            </span>
            <span class="hidden sm:inline text-slate-300 dark:text-slate-700">•</span>
            <span class="inline-flex items-center gap-1.5">
                <i class="fa-solid fa-network-wired text-indigo-500 text-[11px]"></i>
                <span>{{ $customer->pop->name ?? 'POP Belum Set' }}</span>
                <span class="text-slate-500 dark:text-slate-400">({{ $customer->miniPop->name ?? 'Mini POP Belum Set' }})</span>
            </span>
            <span class="hidden sm:inline text-slate-300 dark:text-slate-700">•</span>
            <span class="inline-flex items-center gap-1.5 text-slate-500 dark:text-slate-400">
                <i class="fa-regular fa-calendar-check text-[11px]"></i>
                <span>Terdaftar sejak {{ $regDate }}</span>
            </span>
        </div>
    </div>
    <div class="flex items-center gap-2 shrink-0 flex-wrap w-full xl:w-auto pt-1 xl:pt-0">
        @can('customers.detail.installation.activate')
            @php
                // task_type di-cast ke enum TaskType di model Task — whereIn()
                // harus dibandingkan ke case enum-nya, bukan ->value, kalau
                // tidak loose-compare-nya gak pernah match (enum instance
                // tidak == string) dan $hasWorkflowTask selalu false.
                $hasWorkflowTask = isset($customerTasks) && $customerTasks->whereIn('task_type', [\App\Enums\TaskType::SURVEY, \App\Enums\TaskType::PEMASANGAN])->isNotEmpty();
                $isProvenLegacyActive = $customer->old_customer_id && $customer->customerService?->request_status === 'ACTIVE';
            @endphp
            @if($customer->data_completeness_status !== 'siap_billing' && $customer->status !== 'active' && !$hasWorkflowTask && $isProvenLegacyActive)
                <form action="{{ route('customers.activate', $customer->id) }}" method="POST" class="inline" onsubmit="event.preventDefault(); window.confirmAction('Pelanggan ini belum aktif lewat proses verifikasi normal. Aktifkan manual sekarang? CID akan dibuat dan tagihan pertama akan diterbitkan.', this);">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3 sm:px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 disabled:cursor-not-allowed text-white rounded-lg transition-all active:scale-[0.98] text-xs font-semibold shadow-xs cursor-pointer"
                            title="Khusus pelanggan migrasi lama."
                            @if(!$completeness['is_ready_billing']) disabled title="Data profil belum lengkap untuk diaktifkan" @endif>
                        <i class="fa-solid fa-circle-check"></i>
                        <span>Aktivasi Manual</span>
                    </button>
                </form>
            @endif
        @endcan

        {{-- Halaman Edit digerbangi customers.update (routes/web.php), terpisah
             dari customers.detail.view yang membuka halaman ini. Role yang cuma
             boleh melihat Detail dulu tetap dapat tombol ini → klik = 403. --}}
        @can('customers.update')
            <a href="{{ route('customers.edit', $customer->id) }}" class="inline-flex items-center gap-1.5 px-3 sm:px-3.5 py-2 bg-sky-600 hover:bg-sky-700 text-white rounded-lg transition-all active:scale-[0.98] text-xs font-semibold shadow-xs">
                <i class="fa-solid fa-pen-to-square"></i>
                <span>Edit Profil</span>
            </a>
        @endcan

        @can('customers.qr.view')
            <a href="{{ route('customers.qr.show', $customer->id) }}" class="inline-flex items-center gap-1.5 px-3 sm:px-3.5 py-2 border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700/50 text-slate-700 dark:text-slate-300 rounded-lg transition-all active:scale-[0.98] text-xs font-semibold shadow-2xs">
                <i class="fa-solid fa-qrcode text-slate-500 dark:text-slate-400"></i>
                <span>QR Pelanggan</span>
            </a>
        @endcan

        @can('invoices.create')
            @if($isActive && $customer->customerService)
                <a href="{{ route('invoices.create', ['customer_id' => $customer->id]) }}" class="inline-flex items-center gap-1.5 px-3 sm:px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg transition-all active:scale-[0.98] text-xs font-semibold shadow-xs">
                    <i class="fa-solid fa-plus"></i>
                    <span>Buat Tagihan</span>
                </a>
            @endif
        @endcan

        @can('customers.detail.installation.validate')
            <button type="button" x-data @click="$dispatch('open-modal', 'network-assignment')" class="inline-flex items-center gap-1.5 px-3 sm:px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg transition-all active:scale-[0.98] text-xs font-semibold shadow-xs cursor-pointer">
                <i class="fa-solid fa-diagram-project"></i>
                <span>Atur Mini POP</span>
            </button>
        @endcan

        <a href="{{ route('customers.index') }}" class="inline-flex items-center gap-1.5 px-3 sm:px-3.5 py-2 border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700/50 text-slate-700 dark:text-slate-300 rounded-lg transition-all active:scale-[0.98] text-xs font-semibold shadow-2xs">
            <i class="fa-solid fa-arrow-left text-slate-500 dark:text-slate-400"></i>
            <span>Kembali</span>
        </a>
    </div>
</div>

<!-- LAYER 3: SINGLE UNIFIED DETAIL PANEL (Card Budget = 1) -->
<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg shadow-sm overflow-hidden">

    <!-- SECTION A: QUICK METRIC STRIP (Responsive hairline grid for Mobile, Tablet, & Desktop) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-px bg-slate-200 dark:bg-slate-700 border-b border-slate-200 dark:border-slate-700">
        <div class="p-3.5 sm:p-4 bg-white dark:bg-slate-800 flex flex-col justify-center min-w-0">
            <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">LANGGANAN & BIAYA</span>
            <span class="text-xs font-bold text-slate-900 dark:text-slate-100 mt-1 truncate" title="{{ $customer->internetPackage->name ?? 'Belum Ada Paket' }}">
                {{ $customer->internetPackage->name ?? 'Belum Ada Paket' }}
            </span>
            <span class="text-xs font-mono font-semibold text-sky-600 dark:text-sky-400">Rp {{ number_format($totalBill, 0, ',', '.') }}/bln (Nett)</span>
        </div>
        <div class="p-3.5 sm:p-4 bg-white dark:bg-slate-800 flex flex-col justify-center min-w-0">
            <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">PPPOE</span>
            @php
                $pppoeShown = $customer->customerDevice?->pppoe_username ?: ($customer->customerTechnicalDetail?->pppoe_username ?: ($customer->customerService?->pppoe_username ?: ($customer->pppoe_username ?? '-')));
                $pppoeWarning = \App\Services\CustomerCidService::pppoeMismatchWarning($customer, $pppoeShown);
            @endphp
            <div class="flex items-center gap-1.5 mt-1 font-mono text-xs font-semibold text-slate-900 dark:text-slate-100 truncate" title="{{ $pppoeShown }}">
                <span class="truncate">{{ $pppoeShown }}</span>
            </div>
            @if($pppoeWarning)
                <span class="text-[11px] text-amber-600 dark:text-amber-400 mt-1 leading-snug">{{ $pppoeWarning }}</span>
            @endif
        </div>
        <div class="p-3.5 sm:p-4 bg-white dark:bg-slate-800 flex flex-col justify-center min-w-0">
            <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">MODEM ONT & SIGNAL</span>
            <span class="text-xs font-mono font-semibold text-slate-900 dark:text-slate-100 mt-1 truncate" title="{{ $customer->ont_sn ?? ($customer->customerDevice->ont_sn ?? 'Belum Terpasang') }}">
                {{ $customer->ont_sn ?? ($customer->customerDevice->ont_sn ?? 'Belum Terpasang') }}
            </span>
            <span class="text-[11px] font-mono text-emerald-600 dark:text-emerald-400 font-semibold">Redaman: {{ $customer->customerTechnicalDetail->fiber_signal ?? ($customer->customerDevice->signal_power ?? '-') }}</span>
            <x-warehouse.acquisition-badge :device="$customer->customerDevice" class="mt-1.5 self-start" />
        </div>
        <div class="p-3.5 sm:p-4 bg-white dark:bg-slate-800 flex flex-col justify-center min-w-0">
            <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">BILLING & TAGIHAN</span>
            @if($latestInvoice)
                <span class="text-xs font-bold text-emerald-600 dark:text-emerald-400 mt-1 truncate" title="{{ $latestInvoice->invoice_number }} ({{ $latestInvoice->invoice_status->label() }})">
                    {{ $latestInvoice->invoice_number }} ({{ $latestInvoice->invoice_status->label() }})
                </span>
            @else
                <span class="text-xs font-bold text-slate-500 dark:text-slate-400 mt-1">Belum Ada Tagihan</span>
            @endif
            <span class="text-[11px] text-slate-500">Jatuh Tempo: {{ $customer->customerService?->due_date ? 'Tgl ' . \Carbon\Carbon::parse($customer->customerService->due_date)->day . ' Per Bulan' : '-' }}</span>
        </div>
        <div class="p-3.5 sm:p-4 bg-white dark:bg-slate-800 flex flex-col justify-center min-w-0 sm:col-span-2 lg:col-span-1">
            <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">KELENGKAPAN PROFIL</span>
            <div class="flex items-center justify-between mt-1">
                <span class="text-xs font-bold {{ count($completeness['missing_required']) > 0 ? 'text-rose-600' : (count($completeness['missing_optional']) > 0 ? 'text-amber-600' : 'text-emerald-600') }}">{{ $completeness['percentage'] }}% Lengkap</span>
                <span class="text-[10px] font-mono text-slate-500 dark:text-slate-400">{{ $completeness['filled_count'] }}/{{ $completeness['total_count'] }} Parameter</span>
            </div>
            <div class="w-full bg-slate-200 dark:bg-slate-700 rounded-full h-1.5 mt-1.5 overflow-hidden">
                <div class="{{ count($completeness['missing_required']) > 0 ? 'bg-rose-500' : (count($completeness['missing_optional']) > 0 ? 'bg-amber-500' : 'bg-emerald-500') }} h-full rounded-full transition-all duration-300" style="width: {{ $completeness['percentage'] }}%"></div>
            </div>
        </div>
    </div>

    <!-- SECTION C: SEARCH & EXACT 15-TAB NAV BAR -->
    <div class="border-b border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800">
        <!-- Omni-Search Bar & Mode Toggle (Fully Responsive for Mobile/Tablet/Desktop) -->
        <div class="p-3 sm:p-4 border-b border-slate-200 dark:border-slate-700 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
            <div class="relative flex-1 min-w-0">
                <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-500 dark:text-slate-400 text-xs"></i>
                <label for="omni-search" class="sr-only">Cari di seluruh tab</label>
                <input type="text" id="omni-search" onkeyup="filterContent()" placeholder="⚡ Cari apapun di seluruh tab (contoh: IP, ZTE, PPPoE, Speedtest, NIK, Prorate, Tiang, Kontrak)..."
                       class="w-full pl-9 pr-10 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 transition-all">
                <button type="button" onclick="clearSearch()" id="clear-search-btn" aria-label="Hapus pencarian" class="hidden absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 dark:text-slate-400 hover:text-slate-600 text-xs cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="flex items-center gap-1 bg-slate-100 dark:bg-slate-900 p-1 rounded-lg border border-slate-200 dark:border-slate-700 text-xs shrink-0 self-start sm:self-auto">
                <button type="button" onclick="setViewMode('tabs')" id="view-mode-tabs" class="px-2.5 sm:px-3 py-1.5 rounded-md font-semibold bg-white dark:bg-slate-800 text-sky-600 shadow-xs transition-all cursor-pointer whitespace-nowrap text-[11px] sm:text-xs">
                    📑 <span class="hidden sm:inline">Mode </span>Tab (15)
                </button>
                <button type="button" onclick="setViewMode('all')" id="view-mode-all" class="px-2.5 sm:px-3 py-1.5 rounded-md font-semibold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-100 transition-all cursor-pointer whitespace-nowrap text-[11px] sm:text-xs">
                    ⚡ All-In-One<span class="hidden md:inline"> (Scroll)</span>
                </button>
            </div>
        </div>

        <!-- 15 Tab Buttons Nav with Smooth Scroll & Touch Support -->
        <div id="tab-nav-wrapper" role="tablist" aria-label="Bagian detail pelanggan" class="overflow-x-auto no-scrollbar [scrollbar-width:none] [-ms-overflow-style:none] [&::-webkit-scrollbar]:hidden scroll-smooth flex border-b border-slate-200 dark:border-slate-700 px-2 bg-slate-50/50 dark:bg-slate-900/30 touch-pan-x">
            <button type="button" onclick="switchTab('ringkasan')" id="tab-btn-ringkasan" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-sky-600 text-sky-600 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="true" aria-controls="tab-content-ringkasan">Ringkasan (Overview)</button>
            @if(auth()->user()->hasPermission('customers.detail.identity.view'))
            <button type="button" onclick="switchTab('identitas')" id="tab-btn-identitas" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-identitas">Identitas</button>
            @endif
            @if(auth()->user()->hasPermission('customers.detail.address.view'))
            <button type="button" onclick="switchTab('alamat')" id="tab-btn-alamat" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-alamat">Alamat</button>
            @endif
            <button type="button" onclick="switchTab('pop')" id="tab-btn-pop" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-pop">POP/Cabang</button>
            @if(auth()->user()->hasPermission('customers.detail.survey.view'))
            <button type="button" onclick="switchTab('survey')" id="tab-btn-survey" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-survey">Survey</button>
            @endif
            @if(auth()->user()->hasPermission('customers.detail.installation.view'))
            <button type="button" onclick="switchTab('pemasangan')" id="tab-btn-pemasangan" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-pemasangan">Pemasangan</button>
            @endif
            @if(auth()->user()->hasPermission('customers.detail.devices.view'))
            <button type="button" onclick="switchTab('perangkat')" id="tab-btn-perangkat" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-perangkat">Perangkat</button>
            @endif
            @if(auth()->user()->hasPermission('customers.detail.packages.view'))
            <button type="button" onclick="switchTab('paket-layanan')" id="tab-btn-paket-layanan" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-paket-layanan">Paket & Layanan</button>
            @endif
            <button type="button" onclick="switchTab('billing')" id="tab-btn-billing" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-billing">Billing</button>
            <button type="button" onclick="switchTab('tagihan')" id="tab-btn-tagihan" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-tagihan">Tagihan</button>
            <button type="button" onclick="switchTab('pembayaran')" id="tab-btn-pembayaran" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-pembayaran">Pembayaran</button>
            @if(auth()->user()->hasPermission('customers.detail.documents.view'))
            <button type="button" onclick="switchTab('dokumen')" id="tab-btn-dokumen" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-dokumen">Dokumen & Berkas</button>
            @endif
            <button type="button" onclick="switchTab('riwayat-ticketing')" id="tab-btn-riwayat-ticketing" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-riwayat-ticketing">Riwayat Ticketing</button>
            <button type="button" onclick="switchTab('riwayat-perubahan')" id="tab-btn-riwayat-perubahan" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-riwayat-perubahan">Riwayat Perubahan</button>
            @if($customer->customerTechnicalDetail)
            <button type="button" onclick="switchTab('teknis-lama')" id="tab-btn-teknis-lama" class="tab-button px-3.5 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap cursor-pointer transition-colors" role="tab" aria-selected="false" aria-controls="tab-content-teknis-lama">Detail Teknis Lama</button>
            @endif
        </div>
    </div>

    <!-- SECTION D: UNIFIED DETAILS BODY (All Data Tabs) -->
    <div class="p-2 md:p-6 text-xs" id="details-container">

        {{-- Router hash generik: dipakai redirect sehabis aksi (mis. upload
             dokumen) yang nempelin "#<tab-id>" di URL supaya halaman ini
             mendarat langsung di tab yang relevan, bukan selalu Ringkasan.
             Niru pola x-init '#terminate' di Tab Paket & Layanan (bagian
             "Putus Langganan") — x-init dijamin jalan SETELAH Alpine siap,
             beda dari taruh langsung di <script> biasa yang bisa duluan
             dari Alpine.store ter-registrasi (lihat mountTab() di
             @section('scripts')). --}}
        <div x-data x-init="
            const hashTab = window.location.hash.slice(1);
            if (hashTab && document.getElementById('tab-content-' + hashTab) && document.getElementById('tab-btn-' + hashTab)) {
                switchTab(hashTab);
            }
        "></div>

        <!-- TAB 1: RINGKASAN (OVERVIEW) -->
        <div id="tab-content-ringkasan" class="tab-content space-y-6 searchable-section" role="tabpanel" aria-labelledby="tab-btn-ringkasan">
            <!-- Completeness Overview Banner -->
            <div class="border {{ count($completeness['missing_required']) > 0 ? 'border-rose-200 dark:border-rose-800 bg-rose-50/40 dark:bg-rose-950/20' : (count($completeness['missing_optional']) > 0 ? 'border-amber-200 dark:border-amber-800 bg-amber-50/40 dark:bg-amber-950/20' : 'border-emerald-200 dark:border-emerald-800 bg-emerald-50/40 dark:bg-emerald-950/20') }} rounded-lg p-5">
                <div class="flex items-center justify-between mb-2">
                    <h2 class="text-xs font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wider">Kelengkapan Data Profil Pelanggan</h2>
                    <span class="text-xs font-semibold text-slate-500">Persentase Terisi: <strong class="text-sky-600 font-bold">{{ $completeness['percentage'] }}%</strong></span>
                </div>
                <div class="flex items-center gap-3 flex-wrap">
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold {{ count($completeness['missing_required']) > 0 ? 'bg-rose-100 text-rose-700 border border-rose-300' : (count($completeness['missing_optional']) > 0 ? 'bg-amber-100 text-amber-700 border border-amber-300' : 'bg-emerald-100 text-emerald-700 border border-emerald-300') }}">
                        ● {{ Str::headline($customer->data_completeness_status) }}
                    </span>
                    <span class="text-xs text-slate-600 dark:text-slate-300">
                        Profil data terisi <strong class="{{ count($completeness['missing_required']) > 0 ? 'text-rose-600' : 'text-emerald-600' }} font-bold">{{ $completeness['percentage'] }}%</strong> dari total {{ $completeness['total_count'] }} parameter evaluasi sistem.
                    </span>
                </div>
            </div>

            <!-- CARD TIMELINE PROSES ALUR PENGERJAAN -->
            <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-5 bg-white dark:bg-slate-800">
                <div class="flex flex-wrap gap-2 items-center justify-between mb-3">
                    <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">CARD TIMELINE PROSES ALUR PENGERJAAN</span>
                    <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded border {{ $customer->status === 'active' ? 'text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/50 border-emerald-200 dark:border-emerald-800' : 'text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-700 border-slate-200 dark:border-slate-600' }}">
                        {{ Str::headline($customer->status) }}
                    </span>
                </div>

                @if(! empty($timelineAnomaly))
                    <p class="text-[10px] text-amber-600 dark:text-amber-400 mb-3 italic">
                        Catatan: tanggal registrasi tercatat lebih akhir dari tanggal survey/pemasangan — anomali data hasil migrasi legacy, bukan kesalahan tampilan.
                    </p>
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    @foreach(($timeline ?? []) as $index => $step)
                        @php
                            $stepTone = match($step['status']) {
                                'completed' => 'bg-emerald-50/60 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800',
                                'current' => 'bg-sky-50/60 dark:bg-sky-950/30 border-sky-200 dark:border-sky-800',
                                'warning' => 'bg-amber-50/60 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800',
                                'danger' => 'bg-rose-50/60 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800',
                                default => 'bg-slate-50 dark:bg-slate-900/40 border-slate-200 dark:border-slate-700',
                            };
                            $stepIcon = match($step['status']) {
                                'completed' => 'fa-circle-check text-emerald-500',
                                'current' => 'fa-circle-half-stroke text-sky-500',
                                'warning' => 'fa-triangle-exclamation text-amber-500',
                                'danger' => 'fa-circle-xmark text-rose-500',
                                default => 'fa-circle text-slate-300 dark:text-slate-600',
                            };
                        @endphp
                        <div class="p-3 rounded-lg border {{ $stepTone }}">
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <span class="text-[10px] font-bold uppercase {{ $step['status'] === 'completed' ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-600 dark:text-slate-300' }}">
                                    {{ $index + 1 }}. {{ $step['step'] }}
                                </span>
                                <i class="fa-solid {{ $stepIcon }} text-xs"></i>
                            </div>
                            <span class="block text-xs font-bold text-slate-900 dark:text-slate-100">{{ $step['date'] }}</span>
                            <span class="block text-[10px] font-semibold text-slate-600 dark:text-slate-300">{{ $step['title'] }}</span>
                            <span class="block text-[10px] text-slate-500 font-mono truncate" title="{{ $step['notes'] }}">{{ $step['notes'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- CARD RINGKASAN WAKTU & PENANGGUNG JAWAB PER TAHAP -->
            @php
                $timelineDateFields = [
                    'registration_at' => 'Registrasi & Input Pelanggan',
                    'survey_at' => 'Survey Lokasi',
                    'admin_filter_at' => 'Review & Filter Admin',
                    'installation_at' => 'Proses Pemasangan Perangkat',
                    'activation_at' => 'Aktivasi Layanan & Verifikasi Final',
                ];
                $canCorrectTimeline = auth()->user()->hasPermission('customers.detail.timeline.update');
                $timelineHasErrors = $errors->hasAny(array_merge(array_keys($timelineDateFields), ['timeline', 'reason']));
            @endphp
            <div class="border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden bg-white dark:bg-slate-800 shadow-sm"
                 x-data="{ editTimeline: @js($timelineHasErrors) }">
                <div class="px-5 py-3.5 bg-slate-50/70 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-xs font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wider">
                            <i class="fa-solid fa-clock-rotate-left text-sky-600 mr-1.5"></i> Ringkasan Waktu &amp; Penanggung Jawab Per Tahap Workflow
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">Rekapitulasi timestamp eksekusi dan PIC penanggung jawab dari tahap pendaftaran hingga verifikasi aktivasi.</p>
                    </div>
                    @if($canCorrectTimeline)
                        <button type="button" @click="editTimeline = !editTimeline"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors cursor-pointer">
                            <i class="fa-solid fa-pen-to-square text-sky-600"></i>
                            <span x-text="editTimeline ? 'Tutup Koreksi' : 'Koreksi Tanggal'">Koreksi Tanggal</span>
                        </button>
                    @endif
                </div>

                @if($canCorrectTimeline)
                    {{-- Koreksi Tanggal Tahapan (ADHOC-342) — inline toggle (pola 3:
                         aksi lanjutan di halaman Detail miliknya sendiri). Kosongkan
                         field = tanggal tahap itu tidak diubah. --}}
                    <form x-show="editTimeline" x-cloak method="POST"
                          action="{{ route('customers.timeline-dates.update', $customer) }}"
                          class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-sky-50/40 dark:bg-slate-900/40 space-y-4">
                        @csrf
                        @method('PUT')
                        <p class="text-[11px] text-slate-600 dark:text-slate-300">
                            Samakan tanggal tahap dengan data resmi. Field yang dikosongkan tidak diubah.
                            Tagihan yang sudah terbit <span class="font-semibold">tidak</span> ikut berubah; tanggal aktivasi hanya bisa dikoreksi setelah Verifikasi Final.
                        </p>
                        @error('timeline')
                            <p class="text-[11px] text-rose-600">{{ $message }}</p>
                        @enderror
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            @foreach($timelineDateFields as $field => $label)
                                <div>
                                    <label for="timeline_{{ $field }}" class="block mb-1 font-bold uppercase text-[10px] tracking-wide text-slate-600 dark:text-slate-300">{{ $label }}</label>
                                    <input type="datetime-local" name="{{ $field }}" id="timeline_{{ $field }}"
                                           value="{{ old($field, $timelineDateDefaults[$field] ?? null) }}"
                                           max="{{ now()->format('Y-m-d\TH:i') }}"
                                           class="w-full text-xs px-3 py-2 border @error($field) border-rose-500 @else border-slate-200 dark:border-slate-700 @enderror rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">
                                    @error($field)
                                        <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endforeach
                        </div>
                        <div>
                            <label for="timeline_reason" class="block mb-1 font-bold uppercase text-[10px] tracking-wide text-slate-600 dark:text-slate-300">Alasan Koreksi <span class="text-rose-500">*</span></label>
                            <textarea name="reason" id="timeline_reason" rows="2" required maxlength="500"
                                      placeholder="Mis. disamakan dengan Excel data resmi cabang"
                                      class="w-full text-xs px-3 py-2 border @error('reason') border-rose-500 @else border-slate-200 dark:border-slate-700 @enderror rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">{{ old('reason') }}</textarea>
                            @error('reason')
                                <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" @click="editTimeline = false" class="px-3.5 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 cursor-pointer">Batal</button>
                            <button type="submit" class="px-3.5 py-2 bg-sky-600 hover:bg-sky-700 text-white rounded-lg text-xs font-semibold shadow-sm cursor-pointer">Simpan Koreksi</button>
                        </div>
                    </form>
                @endif

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50/40 dark:bg-slate-900/30 border-b border-slate-200 dark:border-slate-700 text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                <th class="px-5 py-3">Tahap Alur Workflow</th>
                                <th class="px-5 py-3">Waktu &amp; Tanggal Eksekusi</th>
                                <th class="px-5 py-3">Penanggung Jawab (PIC)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                            @php
                                // Class ditulis literal, BUKAN "bg-{$accent}-100": Tailwind 4
                                // memindai teks sumber, jadi class yang dirakit lewat
                                // interpolasi tidak akan pernah ikut ter-generate.
                                $accentClasses = [
                                    'sky' => 'bg-sky-100 dark:bg-sky-950 text-sky-600 dark:text-sky-400',
                                    'indigo' => 'bg-indigo-100 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400',
                                    'amber' => 'bg-amber-100 dark:bg-amber-950 text-amber-600 dark:text-amber-400',
                                    'purple' => 'bg-purple-100 dark:bg-purple-950 text-purple-600 dark:text-purple-400',
                                    'emerald' => 'bg-emerald-100 dark:bg-emerald-950 text-emerald-600 dark:text-emerald-400',
                                ];
                            @endphp
                            @foreach(($workflowStages ?? []) as $stage)
                                @php
                                    $accent = $accentClasses[$stage['accent']] ?? 'bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300';
                                    $waktu = $stage['at']
                                        ? \App\Support\IndonesianDate::dateTimeWithSeconds($stage['at'])
                                        : ($stage['date_fallback'] ?: null);
                                    $initials = $stage['pic']
                                        ? strtoupper(mb_substr(preg_replace('/[^\p{L}]/u', '', $stage['pic']), 0, 2))
                                        : '—';
                                @endphp
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-900/30 transition-colors">
                                    <td class="px-5 py-3">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-6 h-6 shrink-0 rounded-full {{ $accent }} flex items-center justify-center font-bold text-[10px]">{{ $stage['no'] }}</span>
                                            <div>
                                                <span class="block text-xs font-bold text-slate-900 dark:text-slate-100 searchable-text">{{ $stage['title'] }}</span>
                                                <span class="block text-[10px] text-slate-500 dark:text-slate-400 font-mono">{{ $stage['subtitle'] }}</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3 font-mono searchable-text {{ $waktu ? 'text-slate-700 dark:text-slate-300' : 'text-slate-500 dark:text-slate-400' }}">
                                        {{ $waktu ?: 'Belum tercatat' }}
                                    </td>
                                    <td class="px-5 py-3">
                                        @if($stage['pic'])
                                            <div class="flex items-center gap-2">
                                                <div class="w-6 h-6 shrink-0 rounded-full {{ $accent }} flex items-center justify-center font-bold text-[10px]">{{ $initials }}</div>
                                                <div>
                                                    <span class="block text-xs font-semibold text-slate-800 dark:text-slate-200 searchable-text">{{ $stage['pic'] }}</span>
                                                </div>
                                            </div>
                                        @else
                                            <span class="text-slate-500 dark:text-slate-400">Belum ada PIC</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Active Subscription card -->
                <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-4 bg-slate-50/50 dark:bg-slate-900/30">
                    <span class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">LANGGANAN AKTIF</span>
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->internetPackage?->display_label ?? 'Belum Ada Paket' }}</h3>
                    <p class="text-xs text-slate-500 mt-1">Kategori: {{ $customer->internetPackage->category ?? '-' }}</p>
                    <div class="flex items-baseline mt-3">
                        <span class="text-lg font-bold text-slate-900 dark:text-slate-100 font-mono searchable-text">Rp {{ number_format($totalBill, 0, ',', '.') }}</span>
                        <span class="text-[10px] text-slate-500 dark:text-slate-400 ml-1">/bulan (Nett)</span>
                    </div>
                </div>
                
                <!-- Address Card -->
                <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-4 bg-slate-50/50 dark:bg-slate-900/30">
                    <span class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">ALAMAT INSTALASI</span>
                    <p class="text-xs text-slate-800 dark:text-slate-200 font-semibold leading-relaxed searchable-text">{{ $customer->address ?? 'Belum diisi' }}</p>
                    <p class="text-[10px] text-slate-500 mt-1.5 searchable-text">
                        Kel. {{ $customer->village->name ?? ($customer->customerAddress->village ?? '-') }}, 
                        Kec. {{ $customer->district->name ?? ($customer->customerAddress->district ?? '-') }}, 
                        Kota/Kab. {{ $customer->city->name ?? ($customer->customerAddress->city ?? '-') }}
                    </p>
                    <div class="mt-2.5 flex items-center gap-1.5 font-mono text-[10px] text-slate-500 searchable-text">
                        <i class="fa-solid fa-location-dot text-sky-600"></i>
                        <span>Lat/Long: {{ $customer->latitude ?? ($customer->customerAddress->latitude ?? '-') }}, {{ $customer->longitude ?? ($customer->customerAddress->longitude ?? '-') }}</span>
                    </div>
                </div>
            </div>

            <!-- Technical summary card -->
            <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-5">
                <span class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-3">RINGKASAN TEKNIS JARINGAN</span>
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-6 gap-4 text-xs">
                    <div>
                        <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase">NOMOR CID / REQ ID</span>
                        <span class="font-mono font-bold text-sky-600 dark:text-sky-400 searchable-text">{{ $displayId }}</span>
                    </div>
                    <div>
                        <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase">POP CABANG</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200 searchable-text">{{ $customer->pop->name ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase">MINI POP (OLT)</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200 searchable-text">{{ $customer->miniPop->name ?? 'Belum di-assign' }}</span>
                    </div>
                    <div>
                        <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase">DISTRIBUSI ODP</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200 searchable-text">{{ $customer->distribution->code ?? 'Belum di-assign' }}</span>
                    </div>
                    <div>
                        <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase">ONT SERIAL NUMBER</span>
                        <span class="font-mono font-semibold text-slate-800 dark:text-slate-200 searchable-text">{{ $customer->ont_sn ?? '-' }}</span>
                    </div>
                </div>
            </div>

            <!-- Missing Fields Alert if applicable -->
            @if(count($completeness['missing_required']) > 0 || count($completeness['missing_optional']) > 0)
            <div class="border border-amber-200 dark:border-amber-800 rounded-lg p-5 bg-amber-50/40 dark:bg-amber-950/20">
                <span class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">PARAMETER YANG BELUM LENGKAP</span>
                <div class="space-y-3 text-xs">
                    @if(count($completeness['missing_required']) > 0)
                    <div>
                        <span class="font-semibold text-rose-600 block mb-1">Field Wajib (Mencegah Layanan Aktif/Billing):</span>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($missingRequiredLabels as $label)
                                <span class="px-2.5 py-0.5 bg-rose-50 text-rose-600 border border-rose-200 rounded text-[10px] font-mono">{{ $label }}</span>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    @if(count($completeness['missing_optional']) > 0)
                    <div>
                        <span class="font-semibold text-amber-600 block mb-1">Field Opsional/Teknis:</span>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($missingOptionalLabels as $label)
                                <span class="px-2.5 py-0.5 bg-amber-50 text-amber-600 border border-amber-200 rounded text-[10px] font-mono dark:bg-red-950 dark:border-red-200 dark:text-white">{{ $label }}</span>
                            @endforeach
                        </div>
                    </div>
                    @endif
                </div>
            </div>
            @endif
        </div>

        <!-- TAB 2: IDENTITAS -->
        @if(auth()->user()->hasPermission('customers.detail.identity.view'))
        <div id="tab-content-identitas" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-identitas">
        <template x-if="$store.tabState.mounted.includes('identitas') || $store.tabState.searchActive">
        <div class="space-y-6 searchable-section">
            <div class="border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-50/50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700">
                    <span class="text-xs font-bold text-slate-900 dark:text-slate-100">Formulir Identitas Pelanggan</span>
                </div>
                <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4 text-xs">
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">ID Registrasi (Permanen)</span>
                        <span class="font-mono font-bold text-sky-600 dark:text-sky-400 searchable-text">{{ $customer->customer_code }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Nama Lengkap</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->full_name }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Nomor Identitas (NIK)</span>
                        <span class="font-mono font-medium text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->identity_number ?? 'Belum diisi' }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Jenis Kelamin</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->gender?->label() ?? 'Belum diisi' }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Nomor HP Utama</span>
                        <span class="font-mono font-medium text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->primary_phone ?? 'Belum diisi' }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Nomor HP Alternatif</span>
                        <span class="font-mono font-medium text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->alternative_phone ?? 'Belum diisi' }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Alamat Email</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->email ?? 'Belum diisi' }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between md:col-span-2">
                        <span class="text-slate-500 dark:text-slate-400">Tanggal Registrasi</span>
                        <span class="font-mono font-medium text-slate-900 dark:text-slate-100 searchable-text">{{ $regDate }}</span>
                    </div>
                </div>
            </div>

            <div class="border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-50/50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700">
                    <span class="text-xs font-bold text-slate-900 dark:text-slate-100">Informasi Referral & Sales</span>
                </div>
                <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-6 text-xs">
                    <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-4 bg-slate-50/50 dark:bg-slate-900/30">
                        <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase">ID SALES</span>
                        {{-- Skema 3 (2026-09-12) — FK jadi sumber utama, kode lama (varchar) fallback data legacy. --}}
                        <span class="font-mono font-medium text-slate-900 dark:text-slate-100 mt-1 block searchable-text">{{ $customer->salesUser?->name ?? $customer->sales_code ?? '-' }}</span>
                    </div>
                    <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-4 bg-slate-50/50 dark:bg-slate-900/30">
                        <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase">AGENT</span>
                        <span class="font-mono font-medium text-slate-900 dark:text-slate-100 mt-1 block searchable-text">{{ $customer->agent?->name ?? $customer->agent_code ?? '-' }}</span>
                    </div>
                    <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-4 bg-slate-50/50 dark:bg-slate-900/30">
                        <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase">REFERRAL PELANGGAN</span>
                        <span class="font-mono font-medium text-slate-900 dark:text-slate-100 mt-1 block searchable-text">{{ $customer->referralCustomer?->full_name ?? $customer->referral_customer_code ?? '-' }}</span>
                    </div>
                </div>
            </div>
        </div>
        </template>
        </div>
        @endif

        <!-- TAB 3: ALAMAT -->
        @if(auth()->user()->hasPermission('customers.detail.address.view'))
        <div id="tab-content-alamat" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-alamat">
        <template x-if="$store.tabState.mounted.includes('alamat') || $store.tabState.searchActive">
        <div class="space-y-6 searchable-section">
            <div class="border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
                @php
                    $lat = $customer->latitude ?? ($customer->customerAddress->latitude ?? null);
                    $lng = $customer->longitude ?? ($customer->customerAddress->longitude ?? null);
                @endphp
                <div class="px-5 py-3.5 bg-slate-50/50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700 flex flex-wrap gap-2 justify-between items-center">
                    <span class="text-xs font-bold text-slate-900 dark:text-slate-100">Alamat Instalasi Detail</span>
                    @if($lat && $lng)
                        <a href="https://maps.google.com/?q={{ $lat }},{{ $lng }}" target="_blank" rel="noopener" class="text-xs text-sky-600 font-semibold hover:underline">Buka di Google Maps ↗</a>
                    @endif
                </div>
                <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4 text-xs">
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between md:col-span-2">
                        <span class="text-slate-500 dark:text-slate-400">Alamat Lengkap</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 text-right searchable-text">{{ $customer->address ?? 'Belum diisi' }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Desa / Kelurahan</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->village->name ?? ($customer->customerAddress->village ?? 'Belum diisi') }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Kecamatan</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->district->name ?? ($customer->customerAddress->district ?? 'Belum diisi') }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Kota / Kabupaten</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->city->name ?? ($customer->customerAddress->city ?? 'Belum diisi') }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Provinsi</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->customerAddress->province ?? 'Jawa Timur' }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Garis Lintang (Latitude)</span>
                        <span class="font-mono font-medium text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->latitude ?? ($customer->customerAddress->latitude ?? 'Belum diisi') }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Garis Bujur (Longitude)</span>
                        <span class="font-mono font-medium text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->longitude ?? ($customer->customerAddress->longitude ?? 'Belum diisi') }}</span>
                    </div>
                </div>
            </div>
        </div>
        </template>
        </div>
        @endif

        <!-- TAB 4: POP/CABANG -->
        <div id="tab-content-pop" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-pop">
        <template x-if="$store.tabState.mounted.includes('pop') || $store.tabState.searchActive">
        <div class="space-y-6 searchable-section">
            <div class="border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-50/50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700 flex justify-between items-center">
                    <span class="text-xs font-bold text-slate-900 dark:text-slate-100">Data POP / Cabang Terkoneksi</span>
                    @can('customers.detail.installation.validate')
                    <button type="button" x-data @click="$dispatch('open-modal', 'network-assignment')" class="text-xs text-sky-600 font-semibold hover:underline cursor-pointer">Ubah Penugasan POP →</button>
                    @endcan
                </div>
                @if($customer->pop)
                <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4 text-xs">
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Nama POP / Cabang</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->pop->name }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Kode Cabang</span>
                        <span class="font-mono font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->pop->code }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Tipe Cabang</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 uppercase text-[10px] tracking-wider searchable-text">{{ $customer->pop->type }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Status POP</span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-600 border border-emerald-200 uppercase">
                            {{ $customer->pop->status ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between md:col-span-2">
                        <span class="text-slate-500 dark:text-slate-400">Alamat Kantor POP</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 text-right searchable-text">
                            {{ $customer->pop->address }}, Kel. {{ $customer->pop->village }}, Kec. {{ $customer->pop->district }}, {{ $customer->pop->city }}
                        </span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Penanggung Jawab (PIC)</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->pop->pic_name ?? 'Belum ditentukan' }}</span>
                    </div>
                    <div class="py-1.5 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Nomor HP PIC</span>
                        <span class="font-mono font-medium text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->pop->pic_phone ?? 'Belum ditentukan' }}</span>
                    </div>
                </div>
                @else
                <div class="p-8 text-center text-slate-500 dark:text-slate-400 text-xs">
                    Belum ada POP/Cabang yang di-assign untuk pelanggan ini.
                </div>
                @endif
            </div>

            {{-- Lokasi jaringan tepat (temuan user 22-10-2026: drill-down manual
                 OLT->Slot->PON->ODP gak kepraktisan kalau satu Cabang punya
                 puluhan ODP) — satu baris jawab "pelanggan ini nempel di mana". --}}
            @can('network_nodes.view')
            <div class="border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-50/50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700">
                    <span class="text-xs font-bold text-slate-900 dark:text-slate-100">Lokasi Jaringan</span>
                </div>
                @if($customerNetworkLocation)
                <div class="p-5 space-y-3 text-xs">
                    <div class="flex flex-wrap items-center gap-1.5 font-mono">
                        @if($customerNetworkLocation['olt'])
                            <a href="{{ route('network.nodes.show', $customerNetworkLocation['olt']) }}" class="rounded border border-slate-200 dark:border-slate-700 px-2 py-1 font-semibold text-slate-800 dark:text-slate-100 hover:border-sky-500 hover:text-sky-700">{{ $customerNetworkLocation['olt']->code }}</a>
                            <span class="text-slate-300">→</span>
                            <a href="{{ route('network.infrastructure-slots.show', $customerNetworkLocation['slot']) }}" class="rounded border border-slate-200 dark:border-slate-700 px-2 py-1 text-slate-700 dark:text-slate-200 hover:border-sky-500 hover:text-sky-700">{{ $customerNetworkLocation['slot']->displayName() }}</a>
                            <span class="text-slate-300">→</span>
                            <a href="{{ route('network.infrastructure-ports.show', $customerNetworkLocation['pon']) }}" class="rounded border border-slate-200 dark:border-slate-700 px-2 py-1 text-slate-700 dark:text-slate-200 hover:border-sky-500 hover:text-sky-700">{{ $customerNetworkLocation['pon']->displayName() }}</a>
                            <span class="text-slate-300">→</span>
                        @else
                            <span class="rounded border border-amber-200 bg-amber-50 px-2 py-1 text-amber-700 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300">OLT/Slot/PON belum terhubung</span>
                            <span class="text-slate-300">→</span>
                        @endif
                        <a href="{{ route('network.nodes.show', $customerNetworkLocation['odp']) }}" class="rounded border border-slate-200 dark:border-slate-700 px-2 py-1 font-semibold text-slate-800 dark:text-slate-100 hover:border-sky-500 hover:text-sky-700">{{ $customerNetworkLocation['odp']->code }}</a>
                        <span class="text-slate-300">·</span>
                        <span class="text-slate-500">Port {{ $customerNetworkLocation['port_number'] }}</span>
                    </div>
                </div>
                @else
                <div class="p-8 text-center text-slate-500 dark:text-slate-400 text-xs">
                    Belum ada assignment port ODP aktif untuk pelanggan ini.
                </div>
                @endif
            </div>
            @endcan
        </div>
        </template>
        </div>

        <!-- TAB 5: SURVEY -->
        @if(auth()->user()->hasPermission('customers.detail.survey.view'))
        <div id="tab-content-survey" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-survey">
        <template x-if="$store.tabState.mounted.includes('survey') || $store.tabState.searchActive">
        <div class="space-y-6 searchable-section">
            @include('customers.tabs._survey')
        </div>
        </template>
        </div>
        @endif

        <!-- TAB 6: PEMASANGAN -->
        @if(auth()->user()->hasPermission('customers.detail.installation.view'))
        <div id="tab-content-pemasangan" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-pemasangan">
        <template x-if="$store.tabState.mounted.includes('pemasangan') || $store.tabState.searchActive">
        <div class="space-y-6 searchable-section">
            @include('customers.tabs._installation')
        </div>
        </template>
        </div>
        @endif

        <!-- TAB 7: PERANGKAT -->
        @if(auth()->user()->hasPermission('customers.detail.devices.view'))
        <div id="tab-content-perangkat" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-perangkat">
        <template x-if="$store.tabState.mounted.includes('perangkat') || $store.tabState.searchActive">
        <div class="space-y-6 searchable-section">
            @include('customers.tabs._device')
        </div>
        </template>
        </div>
        @endif

        <!-- TAB 8: PAKET & LAYANAN -->
        @if(auth()->user()->hasPermission('customers.detail.packages.view'))
        <div id="tab-content-paket-layanan" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-paket-layanan">
        <template x-if="$store.tabState.mounted.includes('paket-layanan') || $store.tabState.searchActive">
        <div class="space-y-6 searchable-section">
            <div class="border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-50/50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700">
                    <span class="text-xs font-bold text-slate-900 dark:text-slate-100">Paket Internet & Status Layanan Jaringan</span>
                </div>
                <div class="p-5 space-y-5">
                    @if($customer->internetPackage)
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-3 bg-slate-50/50 dark:bg-slate-900/30">
                            <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase">KODE LAYANAN</span>
                            <span class="font-mono font-semibold text-slate-900 dark:text-slate-100 mt-1 block searchable-text">{{ $customer->internetPackage->display_label }}</span>
                        </div>
                        <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-3 bg-slate-50/50 dark:bg-slate-900/30">
                            <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase">KATEGORI LAYANAN</span>
                            <span class="font-semibold text-slate-900 dark:text-slate-100 mt-1 block searchable-text">{{ $customer->internetPackage->category }}</span>
                        </div>
                        <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-3 bg-slate-50/50 dark:bg-slate-900/30">
                            <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase">KECEPATAN (BANDWIDTH)</span>
                            <span class="font-mono font-semibold text-sky-600 dark:text-sky-400 mt-1 block searchable-text">
                                {{ $customer->internetPackage->download_speed_mbps }} Mbps Down / {{ $customer->internetPackage->upload_speed_mbps }} Mbps Up
                            </span>
                        </div>
                        <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-3 bg-slate-50/50 dark:bg-slate-900/30">
                            <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase">JENIS KONTRAK</span>
                            <span class="font-semibold text-slate-900 dark:text-slate-100 mt-1 block searchable-text">Rutin Bulanan</span>
                        </div>
                    </div>
                    @else
                    <div class="p-4 text-center text-slate-500 dark:text-slate-400">
                        Belum ada paket internet yang terpilih.
                    </div>
                    @endif

                    @if($customer->customerService && auth()->user()->hasPermission('customers.package_change_requests.create'))
                    {{-- Request Upgrade/Downgrade (2026-11-30): CS mengajukan, NOC
                         mengeksekusi dari List — paket belum berubah saat diajukan. --}}
                    <div class="flex items-center justify-between border border-slate-200 dark:border-slate-700 rounded-lg p-4 bg-slate-50/50 dark:bg-slate-900/30">
                        <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">REQUEST UPGRADE / DOWNGRADE KE NOC</span>
                        <a href="{{ route('package-change-requests.create', $customer->id) }}" class="text-[11px] font-bold text-sky-600 hover:text-sky-700 dark:text-sky-400">Ajukan</a>
                    </div>
                    @endif

                    @if($customer->customerService && auth()->user()->hasPermission('customers.detail.packages.change'))
                    {{-- Rincian prorate (babak "kenapa nominalnya gak bulat?", 2026-11-02):
                         `CustomerPackageService::change()` (ADHOC-68) menimpa ULANG invoice
                         periode berjalan kalau sudah terbit — bukan "berlaku bulan depan
                         doang" seperti teks lama di sini. Panel di bawah manggil
                         `customers.package.preview` (GET, view-only) tiap pilihan paket
                         berubah, nunjukin breakdown "Prorate Paket Lama + Prorate Paket
                         Baru" (docs/plan/billing/upgrade-downgrade/Skema-downgrade-dan-upgrade.md)
                         SEBELUM submit — biar gak kaget kayak laporan user "110k kok jadi
                         109.645". --}}
                    <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-4 bg-slate-50/50 dark:bg-slate-900/30"
                         x-data="gantiPaketPanel('{{ route('customers.package.preview', $customer) }}')">
                        <div class="flex items-center justify-between">
                            <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">GANTI PAKET INTERNET</span>
                            <template x-if="!open">
                                <button type="button" @click="open = true" class="text-[11px] font-bold text-sky-600 hover:text-sky-700 dark:text-sky-400">Ganti Paket</button>
                            </template>
                        </div>
                        <template x-if="open">
                            <div class="mt-3 space-y-2">
                                <form action="{{ route('customers.package.update', $customer) }}" method="POST" class="flex flex-col sm:flex-row gap-2">
                                    @csrf
                                    @method('PUT')
                                    <select name="internet_package_id" required x-model="selectedId" @change="loadPreview()" class="flex-1 text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900/60 text-slate-800 dark:text-slate-200">
                                        <option value="">Pilih paket baru...</option>
                                        @foreach($availablePackages as $package)
                                        <option value="{{ $package->id }}" @selected($customer->customerService->internet_package_id === $package->id)>{{ $package->name }} — {{ $package->download_speed_mbps }}/{{ $package->upload_speed_mbps }} Mbps — Rp {{ number_format((float) $package->monthly_price, 0, ',', '.') }}</option>
                                        @endforeach
                                    </select>
                                    {{-- Kategori ganti paket — dipakai Laporan CS (PackageChangeCategory). --}}
                                    <select name="category_id" required class="sm:w-44 text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900/60 text-slate-800 dark:text-slate-200">
                                        <option value="">Kategori...</option>
                                        @foreach(\App\Models\PackageChangeCategory::query()->active()->ordered()->get(['id', 'name']) as $category)
                                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                                        @endforeach
                                    </select>
                                    <div class="flex gap-2">
                                        <button type="submit" class="px-4 py-2 bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold rounded-lg whitespace-nowrap">Simpan</button>
                                        <button type="button" @click="open = false" class="px-4 py-2 text-xs font-semibold text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800">Batal</button>
                                    </div>
                                </form>

                                <div x-show="selectedId" x-cloak>
                                    <button type="button" @click="showDetail = !showDetail" class="text-[10px] font-bold text-slate-500 hover:text-sky-600 dark:text-slate-400 dark:hover:text-sky-400 inline-flex items-center gap-1">
                                        <svg class="w-3 h-3 transition-transform" :class="showDetail ? 'rotate-90' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                        <span x-show="loading">Menghitung rincian tagihan…</span>
                                        <span x-show="!loading">Lihat rincian tagihan periode ini</span>
                                    </button>

                                    <div x-show="showDetail && preview" x-cloak class="mt-2 p-3 rounded-lg border border-sky-100 dark:border-sky-900/40 bg-sky-50/60 dark:bg-sky-950/20 text-[11px] text-slate-700 dark:text-slate-300 space-y-1.5">
                                        <template x-if="preview && !preview.has_current_invoice">
                                            <p>Belum ada tagihan periode ini — harga baru langsung berlaku penuh mulai tagihan periode berikutnya, tanpa prorate.</p>
                                        </template>
                                        <template x-if="preview && preview.has_current_invoice">
                                            <div class="space-y-1.5">
                                                <p class="font-bold text-slate-900 dark:text-white">Tagihan periode <span x-text="preview.billing_period"></span> (prorate ganti paket):</p>
                                                <template x-for="segment in preview.segments" :key="segment.package_name + '-' + segment.days + '-' + segment.monthly_price">
                                                    <div class="flex items-center justify-between gap-2">
                                                        <span x-text="segment.package_name + ' — ' + segment.days + ' hari'"></span>
                                                        <span class="font-mono shrink-0" x-text="formatRupiah(segment.amount)"></span>
                                                    </div>
                                                </template>
                                                {{-- Biaya paket ditonjolkan, biaya aktivasi dipisah: aktivasi cuma
                                                     dibayar sekali dan tidak dihitung ulang saat ganti paket. Dulu
                                                     yang tampil total invoice AWAL (mis. 1.949.000) sehingga terkesan
                                                     ganti paket ikut "harga aktivasi" (laporan user 2026-11-28). --}}
                                                <div class="flex items-center justify-between gap-2 border-t border-sky-200 dark:border-sky-900/50 pt-1 font-bold">
                                                    <span>Total biaya paket periode ini</span>
                                                    <span class="font-mono shrink-0" x-text="formatRupiah(preview.subtotal_paket)"></span>
                                                </div>

                                                {{-- Prabayar (tagihan periode ini lunas): tagihan itu tidak disentuh.
                                                     Porsi paket yang sudah dibayar ditampilkan supaya asal selisih
                                                     jelas — total paket baru − sudah dibayar = tagihan Upgrade Paket
                                                     (TAG) / deposit (keputusan user 2026-11-28). Sama dengan
                                                     renderPackagePreview() di resources/js/customer-list.js. --}}
                                                <template x-if="preview.is_prepaid">
                                                    <div class="space-y-1.5">
                                                        <div class="flex items-center justify-between gap-2">
                                                            <span>Sudah dibayar untuk paket periode ini</span>
                                                            <span class="font-mono shrink-0" x-text="'− ' + formatRupiah(preview.paket_sudah_dibayar)"></span>
                                                        </div>
                                                        <template x-if="preview.deposit_baru > 0">
                                                            <div class="flex items-center justify-between gap-2 border-t border-sky-200 dark:border-sky-900/50 pt-1 font-bold text-emerald-600 dark:text-emerald-400">
                                                                <span>Kelebihan → jadi deposit</span>
                                                                <span class="font-mono shrink-0" x-text="formatRupiah(preview.deposit_baru)"></span>
                                                            </div>
                                                        </template>
                                                        <template x-if="preview.deposit_baru <= 0">
                                                            <div class="flex items-center justify-between gap-2 border-t border-sky-200 dark:border-sky-900/50 pt-1 font-bold text-sky-700 dark:text-sky-300">
                                                                <span x-text="preview.sisa_tagih > 0 ? 'Selisih upgrade (tagihan baru)' : 'Selisih'"></span>
                                                                <span class="font-mono shrink-0" x-text="formatRupiah(preview.sisa_tagih)"></span>
                                                            </div>
                                                        </template>
                                                        <p class="text-slate-500 dark:text-slate-400" x-text="preview.deposit_baru > 0 ? 'Saldo memotong tagihan berikutnya. Tidak ada tagihan baru.' : (preview.sisa_tagih > 0 ? 'Terbit sebagai tagihan &quot;Upgrade Paket&quot; bernomor TAG-….' : '')"></p>
                                                        <p class="text-slate-500 dark:text-slate-400">Tagihan <span class="font-mono" x-text="preview.invoice_number"></span> sudah lunas dan tidak diubah.</p>
                                                        <template x-if="preview.one_time_fees > 0">
                                                            <div class="flex items-center justify-between gap-2 text-slate-500 dark:text-slate-400">
                                                                <span>Biaya aktivasi (sudah lunas, tidak ditagih ulang)</span>
                                                                <span class="font-mono shrink-0" x-text="formatRupiah(preview.one_time_fees)"></span>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </template>

                                                {{-- Pascabayar: dihitung ulang di tempat. Uang yang sudah masuk
                                                     menutup tagihan utuh (paket + biaya aktivasi), jadi pengurangnya
                                                     dari total tagihan, bukan total paket. --}}
                                                <template x-if="!preview.is_prepaid">
                                                    <div class="space-y-1.5">
                                                        <template x-if="preview.one_time_fees > 0">
                                                            <div class="space-y-1.5">
                                                                <div class="flex items-center justify-between gap-2 text-slate-500 dark:text-slate-400">
                                                                    <span>Biaya aktivasi (sekali bayar, tidak berubah)</span>
                                                                    <span class="font-mono shrink-0" x-text="formatRupiah(preview.one_time_fees)"></span>
                                                                </div>
                                                                <div class="flex items-center justify-between gap-2 border-t border-sky-200 dark:border-sky-900/50 pt-1 font-bold">
                                                                    <span>Total tagihan periode ini</span>
                                                                    <span class="font-mono shrink-0" x-text="formatRupiah(preview.total_invoice_periode)"></span>
                                                                </div>
                                                            </div>
                                                        </template>
                                                        <template x-if="preview.previously_paid > 0">
                                                            <div class="flex items-center justify-between gap-2">
                                                                <span>Sudah dibayar (tagihan <span class="font-mono" x-text="preview.invoice_number"></span>)</span>
                                                                <span class="font-mono shrink-0" x-text="'− ' + formatRupiah(preview.previously_paid)"></span>
                                                            </div>
                                                        </template>
                                                        <div class="flex items-center justify-between gap-2 border-t border-sky-200 dark:border-sky-900/50 pt-1 font-bold" :class="preview.deposit_baru > 0 ? 'text-emerald-600 dark:text-emerald-400' : ''">
                                                            <span x-text="preview.deposit_baru > 0 ? 'Kelebihan → jadi deposit' : 'Sisa yang harus dibayar'"></span>
                                                            <span class="font-mono shrink-0" x-text="formatRupiah(preview.deposit_baru > 0 ? preview.deposit_baru : preview.sisa_tagih)"></span>
                                                        </div>
                                                        <p class="text-slate-500 dark:text-slate-400">Tagihan <span class="font-mono" x-text="preview.invoice_number"></span> belum lunas — nominalnya dihitung ulang.</p>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>

                                        {{-- Tagihan bulan depan yang sudah terbit (ADHOC-346): sebulan penuh
                                             paket baru. Lunas → selisih masuk tagihan Upgrade Paket / deposit;
                                             belum lunas → dihitung ulang. Dulu tidak pernah disentuh sehingga
                                             selisih bayar di muka tak tertagih. Sama dengan
                                             renderAdvancePeriodsPkg() di resources/js/customer-list.js. --}}
                                        <template x-if="preview && preview.advance_periods && preview.advance_periods.length">
                                            <div class="space-y-1.5 border-t border-sky-200 dark:border-sky-900/50 pt-1.5">
                                                <p class="font-bold text-slate-900 dark:text-white">Tagihan bulan depan yang sudah terbit (sebulan penuh paket baru):</p>
                                                <template x-for="period in preview.advance_periods" :key="period.invoice_number">
                                                    <div class="flex items-center justify-between gap-2">
                                                        <span x-text="period.billing_period + ' · ' + period.invoice_number + (period.is_prepaid ? ' (lunas)' : ' (belum lunas)')"></span>
                                                        <span class="font-mono shrink-0" x-text="period.is_prepaid
                                                            ? (period.sisa_tagih > 0 ? '+ ' + formatRupiah(period.sisa_tagih) + ' (Upgrade Paket)' : (period.deposit_baru > 0 ? formatRupiah(period.deposit_baru) + ' → deposit' : 'tidak berubah'))
                                                            : formatRupiah(period.total_tagihan) + ' → ' + formatRupiah(period.total_baru)"></span>
                                                    </div>
                                                </template>
                                                <template x-if="preview.surcharge_total > 0">
                                                    <div class="flex items-center justify-between gap-2 border-t border-sky-200 dark:border-sky-900/50 pt-1 font-bold text-sky-700 dark:text-sky-300">
                                                        <span>Total tagihan "Upgrade Paket" (semua periode)</span>
                                                        <span class="font-mono shrink-0" x-text="formatRupiah(preview.surcharge_total)"></span>
                                                    </div>
                                                </template>
                                                <p class="text-slate-500 dark:text-slate-400">Tagihan yang sudah lunas tidak diubah; yang belum lunas dihitung ulang ke harga paket baru.</p>
                                            </div>
                                        </template>
                                    </div>
                                    <p x-show="error" x-text="error" class="mt-2 text-rose-600 dark:text-rose-400"></p>
                                </div>
                            </div>
                        </template>
                        <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-2" x-show="open" x-cloak>Hari ini masih dihitung paket lama; paket baru berlaku mulai besok. Tagihan periode ini yang sudah lunas tidak diubah — selisih upgrade terbit sebagai tagihan "Upgrade Paket" (TAG), kelebihan downgrade jadi deposit. Yang belum lunas dihitung ulang prorata. Harga penuh paket baru berlaku mulai tagihan bulan depan — termasuk tagihan bulan depan yang sudah terbit/dibayar di muka.</p>
                    </div>
                    @endif

                    {{-- Putus Langganan — inline toggle Alpine di halaman Detail miliknya
                         sendiri (bukan modal, bukan halaman baru), sama pola dengan
                         "Ganti Paket" di atas. Sebelumnya tombol "Putus Langganan" di
                         Quick Hub List cuma window.location ke '#terminate' tanpa ada
                         elemen id="terminate" sama sekali di sini — link mati, form
                         terminasi gak pernah dirender. x-init di bawah baca hash URL
                         DAN $errors->has('termination_reason_id') (kalau validasi server
                         gagal, biar panelnya otomatis kebuka lagi pas redirect back).
                         Field nominal denda cuma dirender kalau
                         $terminationPenaltyEligible (masa langganan <=1 tahun, dihitung
                         server) — ADHOC-69 §3.1: masa >1 tahun TIDAK ada field-nya sama
                         sekali, bukan field kosong/nonaktif. --}}
                    @if($customer->customerService && auth()->user()->hasPermission('customers.deactivate') && in_array($customer->status, ['active', 'suspended'], true))
                    <div id="terminate" class="border border-rose-200 dark:border-rose-900/40 rounded-lg p-4 bg-rose-50/40 dark:bg-rose-950/20"
                         x-data="{ terminateOpen: {{ $errors->has('termination_reason_id') ? 'true' : 'false' }} }"
                         x-init="if (window.location.hash === '#terminate' || terminateOpen) {
                            terminateOpen = true;
                            switchTab('paket-layanan');
                            $nextTick(() => $el.scrollIntoView({ behavior: 'smooth', block: 'center' }));
                         }">
                        <div class="flex items-center justify-between">
                            <span class="block text-[9px] font-bold text-rose-500 uppercase tracking-wider">REQUEST PUTUS LANGGANAN</span>
                            <template x-if="!terminateOpen">
                                <button type="button" @click="terminateOpen = true" class="text-[11px] font-bold text-rose-600 hover:text-rose-700 dark:text-rose-400">Request Putus Langganan</button>
                            </template>
                        </div>
                        <template x-if="terminateOpen">
                            <form action="{{ route('customers.terminate', $customer) }}" method="POST" class="mt-3 space-y-2"
                                  onsubmit="event.preventDefault(); window.confirmDelete(@js('Yakin memutuskan langganan pelanggan '.($customer->full_name).'? Layanan akan dihentikan permanen dan tidak bisa diaktifkan lagi lewat toggle Isolir.'), this);">
                                @csrf
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Alasan Putus <span class="text-rose-500">*</span></label>
                                    <select name="termination_reason_id" required
                                            @if($terminationPenaltyEligible)
                                            onchange="const opt=this.selectedOptions[0]; const f=this.closest('form').querySelector('[name=penalty_amount]'); if(f && opt && opt.dataset.default !== undefined){ f.value = opt.dataset.default; window.formatInputRupiah && window.formatInputRupiah(); }"
                                            @endif
                                            class="w-full text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900/60 text-slate-800 dark:text-slate-200">
                                        <option value="">-- Pilih Alasan --</option>
                                        @foreach($terminationReasons as $reason)
                                        <option value="{{ $reason->id }}" data-default="{{ (int) $reason->default_penalty_amount }}" {{ old('termination_reason_id') == $reason->id ? 'selected' : '' }}>{{ $reason->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('termination_reason_id')
                                        <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                                    @enderror
                                </div>

                                @if($terminationPenaltyEligible)
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Nominal Denda <span class="text-rose-500">*</span></label>
                                    <input type="text" inputmode="decimal" name="penalty_amount" data-rupiah required value="{{ old('penalty_amount', 0) }}"
                                           class="w-full text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900/60 text-slate-800 dark:text-slate-200">
                                    <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">Masa langganan pelanggan ini &le;1 tahun — denda wajib diisi (boleh 0). Nilai diprefill dari alasan terpilih, tapi tetap wajib dikonfirmasi/diubah sebelum submit.</p>
                                    @error('penalty_amount')
                                        <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                                    @enderror
                                </div>
                                @else
                                <p class="text-[10px] text-emerald-600 dark:text-emerald-400">Masa langganan pelanggan ini &gt;1 tahun — tidak ada denda putus langganan.</p>
                                @endif

                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Catatan Tambahan (opsional)</label>
                                    <textarea name="termination_note" rows="2" maxlength="1000" placeholder="Detail lebih spesifik, opsional..."
                                              class="w-full text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900/60 text-slate-800 dark:text-slate-200">{{ old('termination_note') }}</textarea>
                                    @error('termination_note')
                                        <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- ADHOC-87, disederhanakan 2026-09-24: pembebasan tagihan
                                     SENGAJA bukan lagi bagian form ini (dulu ada dropdown
                                     "Bebaskan Tagihan Periode" di sini). Satu pintu: aksi
                                     "Bebaskan Tagihan Periode" terpisah di bawah (bisa dipakai
                                     sebelum ATAU sesudah putus). --}}

                                <div class="flex gap-2">
                                    <button type="submit" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-lg whitespace-nowrap">Putuskan Langganan</button>
                                    <button type="button" @click="terminateOpen = false" class="px-4 py-2 text-xs font-semibold text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800">Batal</button>
                                </div>
                            </form>
                        </template>
                        <p class="text-[10px] text-rose-500/80 mt-2" x-show="terminateOpen" x-cloak>Tindakan permanen — status pelanggan jadi Terminated/Berhenti. Beda dengan Isolir yang masih bisa diaktifkan kembali.</p>
                    </div>
                    @endif

                    {{-- Cuti Berlangganan / Bebaskan Tagihan Periode (ADHOC-87, disederhanakan
                         2026-09-24) — SATU-SATUNYA pintu ke BillingPeriodWaiverService sekarang.
                         Independen dari Request Putus Langganan di atas (beda form, beda
                         endpoint) — status pelanggan cuma berubah kalau memang lewat form Putus
                         Langganan sendiri, bukan lewat sini. Sengaja tetap ditampilkan untuk
                         pelanggan yang SUDAH putus juga (G6 BillingPeriodWaiverService) — buat
                         bersihin tagihan yang kelupaan dibebaskan sebelum diputus. --}}
                    @if($customer->customerService && auth()->user()->hasPermission('billing_waivers.create') && in_array($customer->status, ['active', 'suspended', 'terminated'], true))
                    <div class="border border-amber-200 dark:border-amber-900/40 rounded-lg p-4 bg-amber-50/40 dark:bg-amber-950/20"
                         x-data="{ leaveOpen: {{ $errors->has('periods') ? 'true' : 'false' }} }">
                        <div class="flex items-center justify-between">
                            <span class="block text-[9px] font-bold text-amber-600 uppercase tracking-wider">CUTI BERLANGGANAN / BEBASKAN TAGIHAN</span>
                            <template x-if="!leaveOpen">
                                <button type="button" @click="leaveOpen = true" class="text-[11px] font-bold text-amber-600 hover:text-amber-700 dark:text-amber-400">Cuti Berlangganan</button>
                            </template>
                        </div>
                        <template x-if="leaveOpen">
                            <form action="{{ route('billing-waivers.store', $customer) }}" method="POST" class="mt-3 space-y-2">
                                @csrf
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Bebaskan Tagihan Periode <span class="text-rose-500">*</span></label>
                                    <div class="space-y-1 max-h-32 overflow-y-auto border border-slate-200 dark:border-slate-700 rounded-lg p-2 bg-white dark:bg-slate-900/60">
                                        @forelse($leaveWaiverPeriods as $row)
                                        <label class="flex items-center gap-2 text-[11px] {{ $row['eligible'] ? 'text-slate-700 dark:text-slate-200' : 'text-slate-500 dark:text-slate-500' }}">
                                            <input type="checkbox" name="periods[]" value="{{ $row['billing_period'] }}"
                                                   {{ $row['eligible'] ? '' : 'disabled' }}
                                                   class="rounded border-slate-300 dark:border-slate-600">
                                            <span class="font-mono">{{ $row['billing_period'] }}</span>
                                            @if($row['invoice'])
                                            <span>— Rp {{ number_format((float) $row['invoice']->total_amount, 0, ',', '.') }} (sudah terbit)</span>
                                            @else
                                            <span class="text-slate-500 dark:text-slate-400">(belum terbit)</span>
                                            @endif
                                            @if(! $row['eligible'])
                                            <span class="italic">({{ $row['reason'] }})</span>
                                            @endif
                                        </label>
                                        @empty
                                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Tidak ada periode yang bisa dibebaskan.</p>
                                        @endforelse
                                    </div>
                                    @error('periods')
                                        <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Catatan <span class="text-rose-500">*</span></label>
                                    <textarea name="reason" rows="2" required maxlength="1000" placeholder="Mis. pelanggan minta cuti September, kembali Oktober..."
                                              class="w-full text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900/60 text-slate-800 dark:text-slate-200">{{ old('reason') }}</textarea>
                                    @error('reason')
                                        <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div class="flex gap-2">
                                    <button type="submit" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold rounded-lg whitespace-nowrap">Bebaskan Tagihan</button>
                                    <button type="button" @click="leaveOpen = false" class="px-4 py-2 text-xs font-semibold text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800">Batal</button>
                                </div>
                            </form>
                        </template>
                        <p class="text-[10px] text-amber-600/80 dark:text-amber-400/70 mt-2" x-show="leaveOpen" x-cloak>Status pelanggan TIDAK berubah — cuma tagihan periode terpilih yang dibebaskan. Cuti tidak otomatis mengisolir koneksi; pakai toggle Isolir terpisah kalau perlu mematikan layanan.</p>
                    </div>
                    @endif

                    <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-4 bg-slate-50/50 dark:bg-slate-900/30">
                        <span class="block text-[9px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">INTEGRASI TEKNIS JARINGAN</span>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-3 font-mono text-xs">
                            <div class="flex justify-between py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-500 dark:text-slate-400">ONT Serial Number</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->ont_sn ?? 'Belum terpasang' }}</span>
                            </div>
                            <div class="flex justify-between py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-500 dark:text-slate-400">Nama Perangkat OLT</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->olt_code ?? 'Belum diisi' }}</span>
                            </div>
                            <div class="flex justify-between py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-500 dark:text-slate-400">Nomor OLT [CID Generator]</span>
                                <span class="font-bold text-sky-600 searchable-text">{{ $displayId }}</span>
                            </div>
                            <div class="flex justify-between py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-500 dark:text-slate-400">Kode Kotak ODP</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->odp_code ?? 'Belum terhubung' }}</span>
                            </div>
                            <div class="flex justify-between py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-500 dark:text-slate-400">VLAN ID Jaringan</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->vlan_id ?? 'Belum ditentukan' }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        </template>
        </div>
        @endif

        <!-- TAB 9: BILLING -->
        <div id="tab-content-billing" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-billing">
        <template x-if="$store.tabState.mounted.includes('billing') || $store.tabState.searchActive">
        <div class="space-y-6 searchable-section">
            <div class="border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-50/50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700">
                    <span class="text-xs font-bold text-slate-900 dark:text-slate-100">Rincian Biaya Bulanan, Biaya Pemasangan Awal & Billing Cycle</span>
                </div>
                <div class="p-5 space-y-6 text-xs">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                    <div>
                        <span class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-4">BREAKDOWN BIAYA NETT BULANAN</span>
                        <div class="space-y-3 font-mono text-xs">
                            <div class="flex justify-between text-slate-500">
                                <span>Harga Paket Internet</span>
                                <span>Rp {{ number_format($monthlyPrice, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between text-emerald-600 font-semibold">
                                <span>Potongan Diskon</span>
                                <span>- Rp {{ number_format($discount, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between text-slate-500">
                                <span>PPN ({{ number_format($ppnPercent, 0) }}%)</span>
                                <span>Rp {{ number_format($ppnAmount, 0, ',', '.') }}</span>
                            </div>
                            @if($otherFee > 0)
                            <div class="flex justify-between text-slate-500">
                                <span>Biaya Lain</span>
                                <span>Rp {{ number_format($otherFee, 0, ',', '.') }}</span>
                            </div>
                            @endif
                            <hr class="border-dashed border-slate-200 dark:border-slate-700">
                            <div class="flex justify-between text-xs font-bold text-slate-900 dark:text-slate-100">
                                <span>Total Biaya Per Bulan</span>
                                <span class="text-sky-600">Rp {{ number_format($totalBill, 0, ',', '.') }}</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <span class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-4">MASA AKTIF & PERIODE</span>
                        <div class="space-y-3 text-xs">
                            <div class="flex justify-between py-1.5 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-500 dark:text-slate-400">Tanggal Aktivasi Layanan</span>
                                <span class="font-mono font-semibold text-slate-900 dark:text-slate-100 searchable-text">
                                    {{ $customer->customerService?->activation_date ? \App\Support\IndonesianDate::date($customer->customerService->activation_date) : 'Belum diaktivasi' }}
                                </span>
                            </div>
                            @if($customer->customerService?->activation_time)
                            <div class="flex justify-between py-1.5 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-500 dark:text-slate-400">Waktu Aktivasi</span>
                                <span class="font-mono font-semibold text-slate-900 dark:text-slate-100 searchable-text">
                                    {{ substr($customer->customerService->activation_time, 0, 5) }} WIB
                                </span>
                            </div>
                            @endif
                            @if($customer->customerService?->activated_by_name || $customer->customerService?->activatedBy)
                            <div class="flex justify-between py-1.5 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-500 dark:text-slate-400">Petugas Aktivasi</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">
                                    {{ $customer->customerService->activatedBy->name ?? $customer->customerService->activated_by_name ?? '-' }}
                                </span>
                            </div>
                            @endif
                            <div class="flex justify-between py-1.5 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-500 dark:text-slate-400">Tanggal Jatuh Tempo Bulanan</span>
                                <span class="font-mono font-semibold text-slate-900 dark:text-slate-100 searchable-text">
                                    {{ $customer->customerService?->due_date ? \App\Support\IndonesianDate::date($customer->customerService->due_date) : 'Belum ditentukan' }}
                                </span>
                            </div>
                            <div class="flex justify-between py-1.5 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-500 dark:text-slate-400">Siklus Billing</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100 capitalize searchable-text">
                                    {{ $customer->customerService?->billing_cycle ?? 'Monthly' }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- RINCIAN TAGIHAN AWAL / REGISTRASI. Dulu ada kolom "Kolom di Sistem"
                     berisi nama kolom DB (prorate_amount, extra_installation_fee, …) —
                     bahasa teknis yang gak berarti buat CS/admin (laporan user
                     2026-11-14). Sumber utama baris invoice_items (ADHOC-60, sama
                     dengan Detail Tagihan — termasuk Pembelian Modem); tagihan lama
                     tanpa baris jatuh ke kolom biaya lama dengan keterangan biasa. --}}
                @php
                    $initialInvoice = $customer->invoices->first(fn ($inv) => $inv->invoice_type?->value === 'awal');
                @endphp
                @if($initialInvoice)
                    @php
                        $initialRows = $initialInvoice->items->isNotEmpty()
                            ? $initialInvoice->items->map(fn ($item) => [
                                'label' => $item->subcategory_name_snapshot,
                                'note' => $item->description ?: $item->category_name_snapshot,
                                'value' => (float) $item->amount,
                            ])->all()
                            : [
                                ['label' => 'Tagihan Prorata Bulan Pertama', 'note' => 'Proporsional dari tanggal aktivasi sampai akhir periode', 'value' => (float) $initialInvoice->prorate_amount],
                                ['label' => 'Jasa Instalasi & Pemasangan', 'note' => 'Biaya pemasangan sesuai paket', 'value' => (float) $initialInvoice->extra_installation_fee],
                                ['label' => 'Biaya Kabel Tambahan', 'note' => 'Kabel di luar jarak standar', 'value' => (float) $initialInvoice->extra_cable_fee],
                                ['label' => 'Tambahan Tiang', 'note' => 'Tiang penambat tambahan', 'value' => (float) $initialInvoice->extra_pole_fee],
                                ['label' => 'Biaya Lain-lain', 'note' => 'Materai / biaya lain', 'value' => (float) $initialInvoice->other_fee],
                            ];
                        $initialAfterDiscount = max(0, (float) $initialInvoice->subtotal - (float) $initialInvoice->discount);
                        $initialPpnAmount = round($initialAfterDiscount * ((float) $initialInvoice->ppn / 100), 2);
                    @endphp
                    <div class="pt-4 border-t border-slate-200 dark:border-slate-700">
                        <div class="flex flex-wrap gap-2 items-center justify-between mb-3">
                            <span class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                RINCIAN TAGIHAN AWAL / REGISTRASI ({{ $initialInvoice->invoice_number }})
                            </span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold border uppercase tracking-wide {{ $initialInvoice->invoice_status->value === 'lunas' ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800' : 'bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400 border-amber-200 dark:border-amber-800' }}">
                                {{ $initialInvoice->invoice_status->label() }}
                            </span>
                        </div>
                        <div class="overflow-x-auto border border-slate-200 dark:border-slate-700 rounded-lg">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="bg-slate-50/60 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700 text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase">
                                        <th class="px-4 py-2">Komponen Biaya Awal</th>
                                        <th class="px-4 py-2">Keterangan</th>
                                        <th class="px-4 py-2 text-right">Nominal Biaya</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200 dark:divide-slate-700 font-mono">
                                    @foreach($initialRows as $row)
                                        @if($row['value'] > 0)
                                            <tr>
                                                <td class="px-4 py-2 font-sans font-semibold text-slate-900 dark:text-slate-100">{{ $row['label'] }}</td>
                                                <td class="px-4 py-2 font-sans text-slate-500">{{ $row['note'] }}</td>
                                                <td class="px-4 py-2 text-right font-bold text-slate-900 dark:text-slate-100 searchable-text">Rp {{ number_format($row['value'], 0, ',', '.') }}</td>
                                            </tr>
                                        @endif
                                    @endforeach
                                    <tr class="bg-slate-50/40 dark:bg-slate-900/30">
                                        <td class="px-4 py-2 font-sans font-semibold text-slate-900 dark:text-slate-100" colspan="2">Subtotal</td>
                                        <td class="px-4 py-2 text-right font-bold text-slate-900 dark:text-slate-100 searchable-text">Rp {{ number_format((float) $initialInvoice->subtotal, 0, ',', '.') }}</td>
                                    </tr>
                                    @if((float) $initialInvoice->discount > 0)
                                    <tr class="text-emerald-600 dark:text-emerald-400">
                                        <td class="px-4 py-2 font-sans font-semibold" colspan="2">Potongan Diskon</td>
                                        <td class="px-4 py-2 text-right font-bold searchable-text">- Rp {{ number_format((float) $initialInvoice->discount, 0, ',', '.') }}</td>
                                    </tr>
                                    @endif
                                    <tr>
                                        {{-- invoices.ppn = PERSEN, bukan rupiah (dulu ditampilkan "Rp 11,00"). --}}
                                        <td class="px-4 py-2 font-sans font-semibold text-slate-900 dark:text-slate-100" colspan="2">PPN{{ (float) $initialInvoice->ppn > 0 ? ' '.rtrim(rtrim(number_format((float) $initialInvoice->ppn, 2, ',', '.'), '0'), ',').'%' : '' }}</td>
                                        <td class="px-4 py-2 text-right {{ (float) $initialInvoice->ppn > 0 ? 'font-bold text-slate-900 dark:text-slate-100' : 'font-sans text-slate-500 dark:text-slate-400' }} searchable-text">
                                            {{ (float) $initialInvoice->ppn > 0 ? 'Rp '.number_format($initialPpnAmount, 0, ',', '.') : 'Tidak dikenakan' }}
                                        </td>
                                    </tr>
                                    <tr class="bg-slate-100/60 dark:bg-slate-700/60 font-bold">
                                        <td class="px-4 py-2 font-sans text-slate-900 dark:text-slate-100" colspan="2">TOTAL PEMBAYARAN REGISTRASI AWAL</td>
                                        <td class="px-4 py-2 text-right text-sky-600 dark:text-sky-400 text-sm searchable-text">Rp {{ number_format((float) $initialInvoice->total_amount, 0, ',', '.') }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
                </div>
            </div>
        </div>
        </template>
        </div>

        <!-- TAB 10: TAGIHAN -->
        <div id="tab-content-tagihan" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-tagihan">
        <template x-if="$store.tabState.mounted.includes('tagihan') || $store.tabState.searchActive">
        <div class="space-y-6 searchable-section">
            <div class="px-5 py-3.5 bg-slate-50/60 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-xs font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wider">Riwayat Tagihan Pelanggan</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Daftar invoice tagihan bulanan yang diterbitkan secara manual maupun sistem.</p>
                </div>
                @can('invoices.create')
                    @if($isActive && $customer->customerService)
                        <a href="{{ route('invoices.create', ['customer_id' => $customer->id]) }}" class="px-3.5 py-2 bg-sky-600 hover:bg-sky-700 text-white rounded-lg text-xs font-semibold shadow-sm inline-flex items-center gap-1.5 shrink-0 transition-colors">
                            <i class="fa-solid fa-plus text-xs"></i> Buat Tagihan Manual
                        </a>
                    @endif
                @endcan
            </div>

            @if($customer->invoices && $customer->invoices->count() > 0)
                @php
                    $invoicesAwal = $customer->invoices->filter(fn($inv) => $inv->invoice_type?->value === 'awal');
                    $invoicesBulanan = $customer->invoices->filter(fn($inv) => $inv->invoice_type?->value === 'bulanan');
                @endphp

                @foreach ([
                    ['title' => 'Tagihan Awal / Registrasi', 'rows' => $invoicesAwal, 'badge' => 'bg-amber-50 text-amber-600 border-amber-200'],
                    ['title' => 'Tagihan Bulanan', 'rows' => $invoicesBulanan, 'badge' => 'bg-sky-50 text-sky-600 border-sky-200'],
                ] as $group)
                    <div class="{{ !$loop->first ? 'mt-6' : '' }}">
                        <h3 class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">{{ $group['title'] }} ({{ $group['rows']->count() }})</h3>
                        @if($group['rows']->count() > 0)
                            <div class="overflow-x-auto border border-slate-200 dark:border-slate-700 rounded-lg shadow-sm">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="bg-slate-50/60 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700 font-semibold text-slate-500 dark:text-slate-400 uppercase text-[10px]">
                                            <th class="px-4 py-3">No. Tagihan</th>
                                            <th class="px-4 py-3">Jenis</th>
                                            <th class="px-4 py-3">Periode</th>
                                            <th class="px-4 py-3">Tanggal Terbit</th>
                                            <th class="px-4 py-3">Jatuh Tempo</th>
                                            <th class="px-4 py-3 text-right">Total Tagihan</th>
                                            <th class="px-4 py-3 text-center">Status</th>
                                            <th class="px-4 py-3">Dibuat Oleh</th>
                                            @can('payments.create')
                                                <th class="px-4 py-3 text-center">Aksi</th>
                                            @endcan
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700 text-slate-700 dark:text-slate-300 font-mono">
                                        @foreach($group['rows'] as $invoice)
                                            <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-900/30 transition-colors" id="invoice-row-{{ $invoice->id }}">
                                                <td class="px-4 py-3 font-bold text-slate-900 dark:text-slate-100 searchable-text">
                                                    @can('invoices.view')
                                                        <a href="{{ route('invoices.show', $invoice->id) }}" class="text-sky-600 hover:underline">{{ $invoice->invoice_number }}</a>
                                                    @else
                                                        {{ $invoice->invoice_number }}
                                                    @endcan
                                                </td>
                                                <td class="px-4 py-3 font-sans">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold border uppercase tracking-wide {{ $group['badge'] }}">
                                                        {{ $invoice->invoice_type?->label() ?? ucfirst((string) $invoice->invoice_type) }}
                                                    </span>
                                                </td>
                                                <td class="px-4 py-3 searchable-text">{{ $invoice->billing_period }}</td>
                                                <td class="px-4 py-3 font-sans searchable-text">{{ \App\Support\IndonesianDate::date($invoice->issue_date) }}</td>
                                                <td class="px-4 py-3 font-sans searchable-text">{{ \App\Support\IndonesianDate::date($invoice->due_date) }}</td>
                                                <td class="px-4 py-3 text-right font-semibold searchable-text">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</td>
                                                <td class="px-4 py-3 text-center font-sans">
                                                    @php
                                                        $statusClass = match($invoice->invoice_status->value) {
                                                            'lunas' => 'bg-emerald-50 text-emerald-600 border-emerald-200',
                                                            'sebagian' => 'bg-sky-50 text-sky-600 border-sky-200',
                                                            'belum_dibayar' => 'bg-amber-50 text-amber-600 border-amber-200',
                                                            'batal' => 'bg-rose-50 text-rose-600 border-rose-200',
                                                            default => 'bg-slate-100 text-slate-600 border-slate-200',
                                                        };
                                                        $statusLabel = $invoice->invoice_status->label();
                                                    @endphp
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold border uppercase tracking-wide {{ $statusClass }}" id="invoice-status-badge-{{ $invoice->id }}">
                                                        {{ $statusLabel }}
                                                    </span>
                                                </td>
                                                <td class="px-4 py-3 text-slate-500 dark:text-slate-400 font-sans searchable-text">{{ $invoice->creator->name ?? 'System' }}</td>
                                                @can('payments.create')
                                                    @php $settled = in_array($invoice->invoice_status->value, ['lunas', 'batal'], true); @endphp
                                                    <td class="px-4 py-3 text-center font-sans" id="invoice-pay-btn-{{ $invoice->id }}">
                                                        <button type="button"
                                                                data-invoice-id="{{ $invoice->id }}"
                                                                data-invoice-number="{{ $invoice->invoice_number }}"
                                                                data-remaining="{{ (float) $invoice->remaining_amount }}"
                                                                {{-- Target POST dirender server-side (ADHOC-20 langkah 3). --}}
                                                                data-payment-store-url="{{ route('invoices.payments.store', $invoice->id) }}"
                                                                onclick="openQuickPaymentModal(parseInt(this.dataset.invoiceId, 10), this.dataset.invoiceNumber, parseFloat(this.dataset.remaining), this.dataset.paymentStoreUrl)"
                                                                class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[10px] font-bold uppercase tracking-wide shadow-sm cursor-pointer {{ $settled ? 'hidden' : '' }}">
                                                            Bayar
                                                        </button>
                                                        <span class="text-slate-500 dark:text-slate-400 text-[10px] {{ $settled ? '' : 'hidden' }}">—</span>
                                                    </td>
                                                @endcan
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="py-6 text-center text-slate-500 dark:text-slate-400 bg-slate-50/50 dark:bg-slate-900/30 border border-dashed border-slate-200 dark:border-slate-700 rounded-lg text-xs">
                                Belum ada {{ strtolower($group['title']) }}.
                            </div>
                        @endif
                    </div>
                @endforeach
            @else
                <div class="py-12 text-center text-slate-500 dark:text-slate-400 bg-slate-50/50 dark:bg-slate-900/30 border border-dashed border-slate-200 dark:border-slate-700 rounded-lg">
                    <i class="fa-solid fa-file-invoice text-3xl mb-2 text-slate-300"></i>
                    <h3 class="text-xs font-bold text-slate-900 dark:text-slate-100">Belum Ada Tagihan Terbit</h3>
                    <p class="text-[11px] text-slate-500 mt-1">Gunakan tombol "Buat Tagihan Manual" untuk membuat invoice pertama pelanggan.</p>
                </div>
            @endif

            {{-- Riwayat Pembebasan Tagihan (ADHOC-87) — Request Putus Langganan
                 & Cuti Berlangganan, dua pintu satu tabel. --}}
            @if($activeBillingWaivers->isNotEmpty())
            <div class="mt-6">
                <h3 class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Riwayat Pembebasan Tagihan ({{ $activeBillingWaivers->count() }})</h3>
                <div class="overflow-x-auto border border-slate-200 dark:border-slate-700 rounded-lg shadow-sm">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50/60 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700 font-semibold text-slate-500 dark:text-slate-400 uppercase text-[10px]">
                                <th class="px-4 py-3">Periode</th>
                                <th class="px-4 py-3">Sumber</th>
                                <th class="px-4 py-3">Catatan</th>
                                <th class="px-4 py-3">Dibebaskan Oleh</th>
                                <th class="px-4 py-3">Kapan</th>
                                @can('billing_waivers.delete')
                                <th class="px-4 py-3 text-center">Aksi</th>
                                @endcan
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 dark:divide-slate-700 text-slate-700 dark:text-slate-300 font-mono">
                            @foreach($activeBillingWaivers as $waiver)
                            <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-900/30 transition-colors">
                                <td class="px-4 py-3 font-bold">{{ $waiver->billing_period }}</td>
                                <td class="px-4 py-3 font-sans">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold border uppercase tracking-wide {{ $waiver->source->value === 'termination' ? 'bg-rose-50 text-rose-600 border-rose-200' : 'bg-amber-50 text-amber-600 border-amber-200' }}">
                                        {{ $waiver->source->label() }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-sans max-w-xs">{{ $waiver->reason }}</td>
                                <td class="px-4 py-3 font-sans">{{ $waiver->creator->name ?? '-' }}</td>
                                <td class="px-4 py-3 font-sans">{{ \App\Support\IndonesianDate::date($waiver->created_at) }}</td>
                                @can('billing_waivers.delete')
                                <td class="px-4 py-3 text-center font-sans">
                                    <form action="{{ route('billing-waivers.destroy', $waiver) }}" method="POST" class="inline-flex items-center gap-1"
                                          onsubmit="event.preventDefault(); const alasan = prompt('Alasan mencabut pembebasan periode {{ $waiver->billing_period }}:'); if (alasan === null || alasan.trim() === '') return; this.querySelector('[name=reason]').value = alasan; this.submit();">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="reason" value="">
                                        <button type="submit" class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-rose-600 border border-rose-200 dark:border-rose-800 rounded hover:bg-rose-50 dark:hover:bg-rose-950/30 cursor-pointer">
                                            Cabut
                                        </button>
                                    </form>
                                </td>
                                @endcan
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-1.5">Mencabut TIDAK menghidupkan kembali invoice yang sudah dibatalkan — jalankan generator tagihan bulanan untuk periode itu kalau perlu ditagih ulang.</p>
            </div>
            @endif
        </div>
        </template>
        </div>

        <!-- TAB 11: PEMBAYARAN -->
        <div id="tab-content-pembayaran" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-pembayaran">
        <template x-if="$store.tabState.mounted.includes('pembayaran') || $store.tabState.searchActive">
        <div class="space-y-6 searchable-section">
            {{-- Kartu Saldo Pelanggan (ADHOC-92) — saldo aktif + perkiraan
                 "cukup N bulan" + riwayat ledger. Gerbang permission sendiri
                 (`customer_balance.view`), terpisah dari `payments.view` yang
                 menggerbang tab ini — sales/teknisi yang kebetulan punya akses
                 tab Pembayaran tidak otomatis lihat saldo. --}}
            @can('customer_balance.view')
            <div class="border border-sky-200 dark:border-sky-500/20 bg-sky-50/60 dark:bg-sky-500/10 rounded-lg p-4 space-y-3">
                <div class="flex items-center justify-between flex-wrap gap-2">
                    <div>
                        <h2 class="text-xs font-bold text-sky-900 dark:text-sky-300 uppercase tracking-wider">Saldo Pelanggan</h2>
                        <p class="text-[11px] text-sky-700/80 dark:text-sky-400/80 mt-0.5">Otomatis dipakai untuk tagihan Bulanan berikutnya begitu terbit (FIFO periode terlama dulu).</p>
                    </div>
                    <div class="text-right">
                        <p class="text-lg font-bold font-mono text-sky-900 dark:text-sky-300">Rp {{ number_format($customerBalance, 0, ',', '.') }}</p>
                        @if($customerBalance > 0 && $totalBill > 0)
                            <p class="text-[10px] text-sky-700/80 dark:text-sky-400/80">≈ cukup {{ floor($customerBalance / $totalBill) }} bulan tagihan (Rp {{ number_format($totalBill, 0, ',', '.') }}/bln)</p>
                        @endif
                    </div>
                </div>

                @if($customerBalanceMutations->isNotEmpty())
                <div class="overflow-x-auto border border-sky-200/60 dark:border-sky-500/20 rounded-lg">
                    <table class="w-full text-left border-collapse text-[11px]">
                        <thead>
                            <tr class="bg-sky-50 dark:bg-sky-500/10 border-b border-sky-200/60 dark:border-sky-500/20 font-semibold text-sky-700/70 dark:text-sky-400/70 uppercase text-[9px]">
                                <th class="px-3 py-2">Tanggal</th>
                                <th class="px-3 py-2">Sumber</th>
                                <th class="px-3 py-2">Tagihan</th>
                                <th class="px-3 py-2 text-right">Mutasi</th>
                                <th class="px-3 py-2">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-sky-200/40 dark:divide-sky-500/10 font-mono">
                            @foreach($customerBalanceMutations as $mutation)
                                <tr>
                                    <td class="px-3 py-2 font-sans">{{ $mutation->created_at->format('d/m/Y') }}</td>
                                    <td class="px-3 py-2 font-sans">{{ $mutation->source?->label() ?? '-' }}</td>
                                    <td class="px-3 py-2 font-sans">{{ $mutation->payment?->invoice?->invoice_number ?? '-' }}</td>
                                    <td class="px-3 py-2 text-right font-semibold {{ $mutation->type->value === 'credit' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                        {{ $mutation->type->value === 'credit' ? '+' : '-' }}Rp {{ number_format((float) $mutation->amount, 0, ',', '.') }}
                                    </td>
                                    <td class="px-3 py-2 font-sans text-slate-500 dark:text-slate-400">{{ $mutation->note }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
            @endcan

            <div class="px-5 py-3.5 bg-slate-50/60 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-xs font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wider">Riwayat Pembayaran Pelanggan</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Pembayaran yang terhubung ke invoice pelanggan ini.</p>
                </div>
            </div>

            {{-- Pembayaran yang dikembalikan disembunyikan dari daftar. --}}
            @php $listedPayments = $customer->payments?->where('payment_status', \App\Enums\PaymentStatus::VALID) ?? collect(); @endphp
            @if($listedPayments->count() > 0)
                <div class="overflow-x-auto border border-slate-200 dark:border-slate-700 rounded-lg shadow-sm">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50/60 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700 font-semibold text-slate-500 dark:text-slate-400 uppercase text-[10px]">
                                <th class="px-4 py-3">No. Pembayaran</th>
                                <th class="px-4 py-3">No. Tagihan</th>
                                <th class="px-4 py-3">Tanggal</th>
                                <th class="px-4 py-3">Metode</th>
                                <th class="px-4 py-3 text-right">Nominal</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Bukti</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 dark:divide-slate-700 font-mono">
                            @foreach($listedPayments as $payment)
                                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-900/30 transition-colors">
                                    <td class="px-4 py-3 font-bold text-slate-900 dark:text-slate-100 searchable-text">{{ $payment->payment_number }}</td>
                                    <td class="px-4 py-3 searchable-text">
                                        @can('invoices.view')
                                            <a href="{{ route('invoices.show', $payment->invoice_id) }}" class="text-sky-600 hover:underline">{{ $payment->invoice->invoice_number ?? '-' }}</a>
                                        @else
                                            {{ $payment->invoice->invoice_number ?? '-' }}
                                        @endcan
                                    </td>
                                    <td class="px-4 py-3 font-sans searchable-text">{{ \App\Support\IndonesianDate::date($payment->payment_date) }}</td>
                                    <td class="px-4 py-3 font-sans uppercase searchable-text">
                                        {{-- SALDO (ADHOC-92) diberi label sendiri — dana ini bukan uang
                                             tunai/transfer yang diterima. Metode lain TETAP uppercase mentah
                                             seperti sebelumnya (jangan diseragamkan pakai label(), itu
                                             mengubah tampilan metode lain yang sudah dites di tempat lain). --}}
                                        @if(\App\Enums\PaymentMethod::tryFrom((string) $payment->payment_method) === \App\Enums\PaymentMethod::SALDO)
                                            Saldo Pelanggan
                                        @else
                                            {{ strtoupper((string) $payment->payment_method) }}
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right font-semibold text-slate-900 dark:text-slate-100 searchable-text">
                                        Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}
                                        @if((float) $payment->overpay_amount > 0)
                                            <span class="block text-[10px] font-semibold text-sky-600 dark:text-sky-400" title="Uang lebih yang diserahkan pelanggan — catatan saja, tidak menambah pembayaran tagihan">
                                                +{{ number_format((float) $payment->overpay_amount, 0, ',', '.') }} lebih
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 font-sans">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold border uppercase tracking-wide bg-emerald-50 text-emerald-600 border-emerald-200">
                                            {{ $payment->payment_status->label() }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 font-sans">
                                        @if($payment->proof_file)
                                            <a href="{{ asset('storage/' . $payment->proof_file) }}" target="_blank" class="text-sky-600 hover:underline font-semibold">Lihat bukti ↗</a>
                                        @else
                                            <span class="text-slate-500 dark:text-slate-400">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="py-12 text-center text-slate-500 dark:text-slate-400 bg-slate-50/50 dark:bg-slate-900/30 border border-dashed border-slate-200 dark:border-slate-700 rounded-lg">
                    <i class="fa-solid fa-receipt text-3xl mb-2 text-slate-300"></i>
                    <h3 class="text-xs font-bold text-slate-900 dark:text-slate-100">Belum Ada Riwayat Pembayaran</h3>
                    <p class="text-[11px] text-slate-500 mt-1">Pembayaran akan tampil setelah kasir/finance mencatat pembayaran invoice.</p>
                </div>
            @endif
        </div>
        </template>
        </div>

        <!-- TAB 12: DOKUMEN & BERKAS -->
        <div id="tab-content-dokumen" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-dokumen">
        <template x-if="$store.tabState.mounted.includes('dokumen') || $store.tabState.searchActive">
        <div class="space-y-6 searchable-section">
            @if(auth()->user()->hasPermission('customers.detail.documents.view'))
                <div class="px-5 py-3.5 bg-slate-50/60 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h2 class="text-xs font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wider">LAMPIRAN DOKUMEN PENDUKUNG</h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">Dokumen disimpan aman & private sesuai hak akses permission sistem.</p>
                    </div>
                    {{-- Gerbang = permission route customers.documents.store (Role Matrix).
                         Dulu numpang `upload_customer_documents` (PermissionSeeder lama, di luar
                         matrix) — role yang diberi Upload Dokumen di matrix malah gak lihat tombolnya. --}}
                    @if(auth()->user()->hasPermission('customers.detail.documents.upload'))
                    <button type="button" onclick="openModal('document-upload-modal')" class="px-3.5 py-2 bg-sky-600 hover:bg-sky-700 text-white rounded-lg text-xs font-semibold shadow-sm inline-flex items-center gap-1.5 shrink-0 cursor-pointer transition-colors">
                        <i class="fa-solid fa-cloud-arrow-up text-xs"></i> Upload Dokumen Baru
                    </button>
                    @endif
                </div>

                {{-- Duplikasi read-only dari Tab Survey & Tab Pemasangan — satu
                     tempat buat verifikasi cepat tanpa pindah tab. Sumber data
                     TETAP survey/installation terakhir & customerTechnicalDetail,
                     bukan kolom/tabel baru — jangan duplikasi datanya juga.
                     $latestSurvey/$latestInstallation REUSE variabel yang sudah
                     dihitung CustomerController::show() (sortByDesc('id') dari
                     koleksi yang sudah di-load) — JANGAN query sendiri lagi di
                     sini: query baru bisa beda "terakhir" dari Ringkasan kalau
                     dua baris punya created_at sama (umum di data import),
                     dan nambah 2 query percuma tiap page load. --}}
                <div>
                    <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">FOTO LAPANGAN (SURVEY & PEMASANGAN)</span>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        @foreach ([
                            ['path' => $latestSurvey?->survey_photo, 'title' => 'Foto ODP (Survey)', 'icon' => 'fa-network-wired'],
                            ['path' => $latestSurvey?->house_photo, 'title' => 'Foto Rumah Pelanggan', 'icon' => 'fa-house-user'],
                            ['path' => $latestInstallation?->installation_photo, 'title' => 'FOTO PEMASANGAN LAPANGAN', 'icon' => 'fa-wifi'],
                            ['path' => $latestInstallation?->signature_photo, 'title' => 'FOTO TTD PELANGGAN', 'icon' => 'fa-signature'],
                            ['path' => $customer->customerTechnicalDetail?->speedtest_photo, 'title' => 'FOTO BUKTI SPEED TEST', 'icon' => 'fa-gauge-high'],
                        ] as $photo)
                            <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-3 bg-slate-50 dark:bg-slate-900/40 text-center">
                                @php $url = foto_publik($photo['path']); @endphp
                                @if($url)
                                    <div class="h-32 rounded mb-2 overflow-hidden bg-slate-200 dark:bg-slate-700">
                                        <img src="{{ $url }}" alt="{{ $photo['title'] }}" class="w-full h-32 object-cover">
                                    </div>
                                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">{{ $photo['title'] }}</span>
                                    <a href="{{ $url }}" target="_blank" class="text-[10px] text-sky-600 font-bold hover:underline">Lihat Full Resolusi ↗</a>
                                @elseif($photo['path'])
                                    <div class="h-32 bg-slate-200 dark:bg-slate-700 rounded mb-2 flex flex-col items-center justify-center text-slate-500">
                                        <i class="fa-solid fa-triangle-exclamation text-3xl mb-1 text-yellow-500"></i>
                                        <span class="text-[10px] font-mono">FILE TIDAK ADA</span>
                                    </div>
                                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">{{ $photo['title'] }}</span>
                                    <span class="text-[10px] text-yellow-600 dark:text-yellow-400 font-semibold">Berkas hilang di penyimpanan</span>
                                @else
                                    <div class="h-32 bg-slate-200 dark:bg-slate-700 rounded mb-2 flex flex-col items-center justify-center text-slate-500">
                                        <i class="fa-solid {{ $photo['icon'] }} text-3xl mb-1 text-slate-400"></i>
                                        <span class="text-[10px] font-mono">TIDAK ADA FILE</span>
                                    </div>
                                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">{{ $photo['title'] }}</span>
                                    <span class="text-[10px] text-slate-400 font-semibold">Belum diunggah</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>

                @if($customer->documents->isNotEmpty())
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                        @foreach($customer->documents->sortByDesc('created_at') as $document)
                            <div class="border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden flex flex-col justify-between hover:border-sky-500 transition-colors shadow-sm bg-white dark:bg-slate-800">
                                {{-- Dokumen PDF (mis. FAB) dulu cuma ikon statis "PDF FILE" —
                                     tidak bisa dipratinjau (laporan user 2026-11-14). Sekarang
                                     thumbnail halaman pertama lewat <object> (fallback ikon kalau
                                     browser, mis. Chrome HP, tidak bisa render PDF inline) dan klik
                                     kartu membuka modal pratinjau (aksi view-only = modal). --}}
                                <button type="button"
                                        onclick="openDocumentPreview(this)"
                                        data-url="{{ route('customers.documents.show', $document->id) }}"
                                        data-image="{{ $document->isImage() ? '1' : '0' }}"
                                        data-title="{{ $document->typeLabel() }}"
                                        class="relative p-4 bg-slate-50/50 dark:bg-slate-900/50 flex items-center justify-center h-36 border-b border-slate-200 dark:border-slate-700 cursor-zoom-in w-full"
                                        title="Pratinjau {{ $document->typeLabel() }}">
                                    @if($document->isImage())
                                        <img src="{{ route('customers.documents.show', $document->id) }}" alt="{{ $document->typeLabel() }}" class="max-h-28 max-w-full rounded object-contain shadow-sm">
                                    @else
                                        <object data="{{ route('customers.documents.show', $document->id) }}#toolbar=0&navpanes=0&view=FitH" type="application/pdf" class="w-full h-28 rounded bg-white pointer-events-none" tabindex="-1" aria-hidden="true">
                                            <div class="h-24 w-24 mx-auto bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 rounded-lg flex flex-col items-center justify-center text-rose-600 shadow-sm">
                                                <i class="fa-solid fa-file-pdf text-3xl mb-1"></i>
                                                <span class="text-[10px] font-bold">PDF FILE</span>
                                            </div>
                                        </object>
                                    @endif
                                </button>
                                <div class="p-3 flex items-center justify-between gap-3 text-xs">
                                    <div class="min-w-0">
                                        <span class="block text-xs font-semibold text-slate-900 dark:text-slate-100 truncate searchable-text">{{ $document->typeLabel() }}</span>
                                        <span class="block text-[10px] text-slate-500 dark:text-slate-400 font-mono mt-0.5">{{ $document->created_at?->format('d/m/Y H:i') }}</span>
                                        <span class="block text-[10px] text-slate-500 dark:text-slate-400 truncate">Upload: {{ $document->uploader?->name ?? '-' }}</span>
                                    </div>
                                    <a href="{{ route('customers.documents.show', $document->id) }}" target="_blank" class="shrink-0 p-1.5 text-sky-600 hover:bg-slate-100 dark:hover:bg-slate-700 rounded" title="Buka Dokumen">
                                        <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="py-12 text-center text-slate-500 dark:text-slate-400 bg-slate-50/50 dark:bg-slate-900/30 border border-dashed border-slate-200 dark:border-slate-700 rounded-lg">
                        <i class="fa-solid fa-folder-open text-3xl mb-2 text-slate-300"></i>
                        <h3 class="text-xs font-bold text-slate-900 dark:text-slate-100">Belum Ada Dokumen</h3>
                        <p class="text-[11px] text-slate-500 mt-1">Dokumen rumah, kontrak, survey, dan foto pemasangan akan tampil di sini setelah diupload.</p>
                    </div>
                @endif
            @else
                <div class="py-12 text-center text-slate-500 dark:text-slate-400 bg-slate-50/50 dark:bg-slate-900/30 border border-dashed border-slate-200 dark:border-slate-700 rounded-lg">
                    <h3 class="text-xs font-bold text-slate-900 dark:text-slate-100">Akses dokumen dibatasi</h3>
                    <p class="text-[11px] text-slate-500 mt-1">User Anda tidak memiliki permission untuk melihat dokumen pelanggan.</p>
                </div>
            @endif
        </div>
        </template>
        </div>

        <!-- TAB 13: RIWAYAT TICKETING -->
        <div id="tab-content-riwayat-ticketing" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-riwayat-ticketing">
            <template x-if="$store.tabState.mounted.includes('riwayat-ticketing') || $store.tabState.searchActive">
            <div class="space-y-6 searchable-section">
                @include('customers.tabs._riwayat_ticketing')
            </div>
            </template>
        </div>

        <!-- TAB 14: RIWAYAT PERUBAHAN -->
        <div id="tab-content-riwayat-perubahan" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-riwayat-perubahan">
            <template x-if="$store.tabState.mounted.includes('riwayat-perubahan') || $store.tabState.searchActive">
            <div class="space-y-6 searchable-section">
                @include('customers.tabs._riwayat_perubahan')
            </div>
            </template>
        </div>

        <!-- TAB 15: DETAIL TEKNIS LAMA -->
        @if($customer->customerTechnicalDetail)
        <div id="tab-content-teknis-lama" class="tab-content hidden" role="tabpanel" aria-labelledby="tab-btn-teknis-lama">
            <template x-if="$store.tabState.mounted.includes('teknis-lama') || $store.tabState.searchActive">
            <div class="space-y-6 searchable-section">
            <div class="border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-50/50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700">
                    <span class="text-xs font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wider">Detail Teknis Jaringan Lama (Hasil Migrasi Database)</span>
                </div>
                <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4 text-xs">
                    <div class="py-2 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">ID Report Lama</span>
                        <span class="font-mono font-bold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->customerTechnicalDetail->old_report_id ?? '-' }}</span>
                    </div>
                    <div class="py-2 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">ID Request/Layanan Lama</span>
                        <span class="font-mono font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->customerTechnicalDetail->old_request_id ?? '-' }}</span>
                    </div>
                    <div class="py-2 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Tipe Koneksi Jaringan</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->customerTechnicalDetail->connection_type ?? '-' }}</span>
                    </div>
                    <div class="py-2 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">ONT Serial Number</span>
                        <span class="font-mono font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->customerTechnicalDetail->router_or_ont_serial ?? '-' }}</span>
                    </div>
                    <div class="py-2 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Nomor ODP / Port</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $customer->customerTechnicalDetail->odp_number ?? '-' }} / {{ $customer->customerTechnicalDetail->odp_port ?? '-' }}</span>
                    </div>
                    <div class="py-2 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Redaman Optik Kabel</span>
                        <span class="font-mono font-bold text-sky-600 searchable-text">{{ $customer->customerTechnicalDetail->fiber_signal ?? '-' }}</span>
                    </div>
                    <div class="py-2 border-b border-slate-100 dark:border-slate-700/50 flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Hasil Test Speed</span>
                        <span class="font-mono font-bold text-emerald-600 searchable-text">{{ $customer->customerTechnicalDetail->test_download ?? '-' }} Mbps Down / {{ $customer->customerTechnicalDetail->test_upload ?? '-' }} Mbps Up</span>
                    </div>
                </div>
            </div>
            </div>
            </template>
        </div>
        @endif

    </div>
</div>

<!-- TOAST NOTIFICATION -->
<div id="toast" class="fixed bottom-5 right-5 z-50 bg-slate-900 text-white text-xs px-4 py-2.5 rounded-lg shadow-lg flex items-center gap-2 transition-all duration-300 translate-y-10 opacity-0 pointer-events-none">
    <i class="fa-solid fa-circle-check text-emerald-400"></i>
    <span id="toast-message">Disalin!</span>
</div>

<!-- MODALS SECTION -->

<!-- MODAL: Document Upload Modal -->
{{-- Modal pratinjau dokumen (gambar & PDF) — satu modal untuk semua kartu
     di tab Dokumen & Berkas, diisi openDocumentPreview(). SENGAJA di luar
     @if izin upload: pratinjau = izin lihat dokumen, bukan izin upload. --}}
<div id="document-preview-modal" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-3 sm:p-6 hidden" onclick="if (event.target === this) closeDocumentPreview()">
    <div class="bg-white dark:bg-slate-900 rounded-xl shadow-xl w-full max-w-4xl h-[85vh] flex flex-col overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3">
            <h3 id="document-preview-title" class="text-sm font-bold text-slate-900 dark:text-slate-100 truncate">Pratinjau Dokumen</h3>
            <div class="flex items-center gap-2 shrink-0">
                <a id="document-preview-open" href="#" target="_blank" rel="noopener" class="px-3 py-1.5 text-xs font-semibold text-sky-600 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg">Buka di tab baru ↗</a>
                <button type="button" onclick="closeDocumentPreview()" aria-label="Tutup" class="p-1.5 text-slate-500 dark:text-slate-400 hover:text-slate-700 cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        </div>
        <div id="document-preview-body" class="flex-1 min-h-0 bg-slate-100 dark:bg-slate-950 flex items-center justify-center"></div>
    </div>
</div>

@if(auth()->user()->hasPermission('customers.detail.documents.upload'))
<div id="document-upload-modal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
    <div class="bg-white dark:bg-slate-800 rounded-lg shadow-xl border border-slate-200 dark:border-slate-700 w-full max-w-md overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
            <h2 class="text-xs font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wider">Upload Dokumen Pelanggan Baru</h2>
            <button type="button" onclick="closeModal('document-upload-modal')" aria-label="Tutup" class="text-slate-500 dark:text-slate-400 hover:text-slate-600 cursor-pointer">
                <i class="fa-solid fa-xmark text-base"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('customers.documents.store', ['customer' => $customer->id]) }}" enctype="multipart/form-data">
            @csrf
            <div class="p-5 space-y-4 text-xs">
                <div>
                    <label for="document_type" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Dokumen</label>
                    <select name="document_type" id="document_type" class="w-full text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200" required>
                        @foreach(\App\Enums\DocumentType::cases() as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="document_file" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">File Gambar / PDF</label>
                    <input type="file" name="document_file" id="document_file" accept="image/*,application/pdf" class="w-full text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200" required>
                    <x-upload-limit-hint format="Gambar / PDF" />
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-200 dark:border-slate-700">
                    <button type="button" onclick="closeModal('document-upload-modal')" class="px-4 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-700 dark:text-slate-300 cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 bg-sky-600 hover:bg-sky-700 text-white font-semibold rounded-lg shadow-sm cursor-pointer">Upload File</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endif

@include('payments.partials.quick-payment-modal')

{{-- Realtime tanpa reload buat tab Tagihan — sama pola dengan
     invoices/index.blade.php. Tabel di sini gak nampilin kolom Sisa,
     jadi cuma badge status & tombol Bayar yang perlu di-patch. --}}
@push('scripts')
    <script>
        /* Panel rincian prorate "Ganti Paket" (tab Paket & Layanan) — fetch
           GET view-only `customers.package.preview`, dirender server-side per
           pelanggan lewat route() di x-data (ADHOC-20 langkah 3, bukan rakitan
           client). Global function, bukan Alpine.data(), konsisten pola
           materialRows()/comboBox() di komponen lain repo ini. */
        function gantiPaketPanel(previewUrl) {
            return {
                open: false,
                showDetail: false,
                loading: false,
                selectedId: '',
                preview: null,
                error: null,
                loadPreview() {
                    this.preview = null;
                    this.error = null;
                    if (!this.selectedId) {
                        return;
                    }
                    this.loading = true;
                    fetch(previewUrl + '?internet_package_id=' + encodeURIComponent(this.selectedId), {
                        headers: { Accept: 'application/json' },
                    })
                        .then((res) => {
                            if (!res.ok) {
                                throw new Error('Gagal memuat rincian');
                            }
                            return res.json();
                        })
                        .then((data) => {
                            this.preview = data;
                            this.showDetail = true;
                        })
                        .catch(() => {
                            this.error = 'Gagal memuat rincian tagihan. Coba pilih ulang paketnya.';
                        })
                        .finally(() => {
                            this.loading = false;
                        });
                },
            };
        }

        function formatRupiah(value) {
            if (value === null || value === undefined) {
                return '-';
            }
            return 'Rp ' + Number(value).toLocaleString('id-ID', { maximumFractionDigits: 0 });
        }

        const CUSTOMER_INVOICE_STATUS_LABELS = {
            belum_dibayar: 'Belum Dibayar',
            sebagian: 'Sebagian',
            lunas: 'Lunas',
            batal: 'Batal',
        };

        const CUSTOMER_INVOICE_STATUS_BADGE_CLASSES = {
            lunas: 'bg-emerald-50 text-emerald-600 border-emerald-200',
            sebagian: 'bg-sky-50 text-sky-600 border-sky-200',
            belum_dibayar: 'bg-amber-50 text-amber-600 border-amber-200',
            batal: 'bg-rose-50 text-rose-600 border-rose-200',
        };

        function applyCustomerInvoiceUpdate(data) {
            const row = document.getElementById('invoice-row-' + data.invoice_id);
            if (!row) {
                return false;
            }

            const badge = document.getElementById('invoice-status-badge-' + data.invoice_id);
            if (badge) {
                badge.textContent = data.invoice_status_label || CUSTOMER_INVOICE_STATUS_LABELS[data.invoice_status] || data.invoice_status;
                badge.className = 'inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold border uppercase tracking-wide ' +
                    (CUSTOMER_INVOICE_STATUS_BADGE_CLASSES[data.invoice_status] || CUSTOMER_INVOICE_STATUS_BADGE_CLASSES.belum_dibayar);
            }

            const payCell = document.getElementById('invoice-pay-btn-' + data.invoice_id);
            if (payCell) {
                const settled = data.invoice_status === 'lunas' || data.invoice_status === 'batal';
                const btn = payCell.querySelector('button');
                const dash = payCell.querySelector('span');
                if (btn) {
                    btn.classList.toggle('hidden', settled);
                    if (!settled) {
                        btn.dataset.remaining = data.remaining_amount;
                    }
                }
                if (dash) {
                    dash.classList.toggle('hidden', !settled);
                }
            }

            return true;
        }

        // Aksi sendiri lewat modal Bayar Cepat.
        window.pageListen(document, 'payment-recorded', function (e) {
            if (applyCustomerInvoiceUpdate(e.detail)) {
                e.preventDefault();
            }
        });

        // Aksi user lain di POP yang sama, lewat Reverb.
        // onPageReady, bukan DOMContentLoaded: event itu cuma nyala sekali per
        // tab — buka halaman ini lewat navigasi boost ⇒ listener tak pernah
        // terpasang dan update realtime mati diam-diam (ADHOC-297 P4).
        // Hanya bila user memegang invoices.view (gate channel invoices.{pop}
        // di routes/channels.php). Halaman ini dibuka dengan
        // customers.detail.view; dulu tetap subscribe ⇒ FOP/Sales/CS kena 403
        // tiap buka detail (audit Coolify 2026-11-24).
        @if(auth()->user()->hasPermission('invoices.view'))
        window.onPageReady(function () {
            if (typeof window.Echo === 'undefined' || !window.Echo) {
                return;
            }

            window.pageEcho('invoices.{{ $customer->pop_id }}')
                .listen('.InvoiceStatusUpdated', applyCustomerInvoiceUpdate);
        });
        @endif
    </script>
@endpush

<!-- MODAL: Network Assignment -->
@if(auth()->user()->hasPermission('customers.detail.installation.validate'))
<x-ui.modal name="network-assignment" title="Atur Mini POP & Distribusi" maxWidth="sm">
    <div x-data="{ miniPopId: '{{ old('mini_pop_id', $customer->mini_pop_id) }}' }">
        <div class="pb-3 mb-4 border-b border-slate-200 dark:border-slate-700 space-y-1">
            <div class="flex justify-between items-start">
                <div>
                    <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider block">Pelanggan</span>
                    <span class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ $customer->full_name }}</span>
                </div>
                <div class="text-right">
                    <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider block">ID Jaringan</span>
                    <span class="font-mono text-xs text-sky-600 font-bold bg-slate-100 dark:bg-slate-700 px-1.5 py-0.5 rounded">{{ $displayId }}</span>
                </div>
            </div>
            <div class="text-xs text-slate-500 pt-1 flex items-center gap-1">
                <span>Cabang: <strong class="text-slate-700 dark:text-slate-300 font-semibold">{{ $customer->pop->name ?? '-' }} ({{ $customer->pop->pop_code ?? '' }})</strong></span>
            </div>
        </div>

        <form action="{{ route('customers.network-assignment.update', $customer) }}" method="POST" class="space-y-4">
            @csrf
            @method('PUT')

            <div class="space-y-1.5">
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500">Mini POP (OLT)</label>
                <select name="mini_pop_id" x-model="miniPopId" class="w-full text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200 outline-none cursor-pointer">
                    <option value="">— Belum di-assign —</option>
                    @foreach($availableMiniPops as $miniPop)
                        <option value="{{ $miniPop->id }}">[{{ $miniPop->pop_code }}] {{ $miniPop->name }}</option>
                    @endforeach
                </select>
                @if($availableMiniPops->isEmpty())
                    <div class="text-[11px] text-amber-600 mt-1">
                        Belum ada Mini POP terdaftar di bawah Cabang POP ini.
                    </div>
                @endif
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500">Distribusi</label>
                <select name="distribution_id" class="w-full text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200 outline-none cursor-pointer">
                    <option value="">— Belum di-assign —</option>
                    @foreach($availableDistributions as $dist)
                        <option value="{{ $dist->id }}"
                                x-show="miniPopId == {{ $dist->pop_id }}"
                                {{ old('distribution_id', $customer->distribution_id) == $dist->id ? 'selected' : '' }}>
                            [{{ $dist->code }}] {{ $dist->name }}
                        </option>
                    @endforeach
                </select>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Daftar Distribusi otomatis mengikuti Mini POP yang dipilih di atas.</p>
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700 mt-4">
                <button type="button" @click="$dispatch('close-modal', 'network-assignment')"
                        class="text-xs font-semibold px-4 py-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 cursor-pointer">Batal</button>
                <button type="submit" class="text-xs font-semibold px-5 py-2 rounded-lg text-white bg-indigo-600 hover:bg-indigo-700 shadow-sm cursor-pointer">Simpan</button>
            </div>
        </form>
    </div>
</x-ui.modal>
@endif
@endsection

@section('scripts')
<script>
    // 14 dari 15 tab dirender LAZY lewat <template x-if> (lihat
    // $store.tabState di bawah) — tab yang belum pernah dibuka TIDAK ada di
    // DOM sama sekali (bukan cuma disembunyikan `hidden`), supaya DOM size
    // halaman ini gak langsung ~2000 elemen di awal (audit Lighthouse
    // "Avoid an excessive DOM size"). Begitu sebuah tab pernah dibuka lewat
    // switchTab(), dia TETAP termount selamanya (searchable-section-nya
    // harus selalu bisa discan ulang kalau omni-search dipakai lagi) — tidak
    // ada logic unmount balik.
    //
    // `searchActive` pengecualian terpisah: begitu true (dipicu ketik di
    // omni-search ATAU klik mode "All-In-One"), SEMUA tab langsung termount
    // sekaligus — fitur cari-di-semua-tab butuh seluruh teks ada di DOM buat
    // discan. Ini SEKALI JALAN (gak pernah balik ke false) — menghindari
    // kompleksitas unmount-saat-query-dikosongkan demi korbankan sedikit
    // penghematan DOM buat user yang pernah search sekali.
    // Registrasi dibungkus fungsi yang CEK dulu `window.Alpine` — lihat
    // alasan lengkap di components/ui/pop-filter.blade.php.
    (function () {
        const register = () => {
            Alpine.store('tabState', { mounted: ['ringkasan'], searchActive: false });
        };

        if (window.Alpine) {
            register();
        } else {
            document.addEventListener('alpine:init', register, { once: true });
        }
    })();

    function mountTab(tabId) {
        const store = window.Alpine && Alpine.store('tabState');
        if (store && ! store.mounted.includes(tabId)) {
            store.mounted.push(tabId);
        }
    }

    function mountAllTabs() {
        const store = window.Alpine && Alpine.store('tabState');
        if (store) {
            store.searchActive = true;
        }
    }

    // `var`, BUKAN `let`: hx-boost nge-swap SELURUH <body> tiap nav, script
    // ini ikut ter-insert ulang tiap balik ke halaman detail pelanggan ini
    // — `let` top-level gak bisa redeclare (lihat bug formToastLock/
    // selectedCustomerData, 2026-11-04).
    var currentViewMode = 'tabs'; // 'tabs' or 'all'

    function switchTab(tabId) {
        if (currentViewMode === 'all') {
            setViewMode('tabs');
        }

        mountTab(tabId);

        // Alpine.nextTick: tunggu <template x-if> tab yang baru di-mount
        // benar-benar masuk DOM dulu sebelum di-unhide, kalau tidak sempat
        // ke-skip satu frame kosong.
        Alpine.nextTick(() => {
            // Hide all tab panels
            document.querySelectorAll('.tab-content').forEach(el => {
                el.classList.add('hidden');
            });

            // Show active tab panel
            const activeTab = document.getElementById('tab-content-' + tabId);
            if (activeTab) {
                activeTab.classList.remove('hidden');
            }
        });

        // Reset active state for tab buttons
        document.querySelectorAll('.tab-button').forEach(btn => {
            btn.classList.remove('border-sky-600', 'text-sky-600');
            btn.classList.add('border-transparent', 'text-slate-500');
            btn.setAttribute('aria-selected', 'false');
        });

        // Add active state to clicked tab button
        const activeBtn = document.getElementById('tab-btn-' + tabId);
        if (activeBtn) {
            activeBtn.classList.add('border-sky-600', 'text-sky-600');
            activeBtn.classList.remove('border-transparent', 'text-slate-500');
            activeBtn.setAttribute('aria-selected', 'true');
            activeBtn.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
        }
    }

    function setViewMode(mode) {
        currentViewMode = mode;
        const btnTabs = document.getElementById('view-mode-tabs');
        const btnAll = document.getElementById('view-mode-all');
        const navWrapper = document.getElementById('tab-nav-wrapper');

        if (mode === 'all') {
            mountAllTabs();
            Alpine.nextTick(() => {
                document.querySelectorAll('.tab-content').forEach(el => {
                    el.classList.remove('hidden');
                });
            });
            if (navWrapper) navWrapper.classList.add('hidden');

            if (btnAll) {
                btnAll.classList.add('bg-white', 'dark:bg-slate-800', 'text-sky-600', 'shadow-sm');
                btnAll.classList.remove('text-slate-600', 'dark:text-slate-400');
            }
            if (btnTabs) {
                btnTabs.classList.remove('bg-white', 'dark:bg-slate-800', 'text-sky-600', 'shadow-sm');
                btnTabs.classList.add('text-slate-600', 'dark:text-slate-400');
            }
        } else {
            if (navWrapper) navWrapper.classList.remove('hidden');
            if (btnTabs) {
                btnTabs.classList.add('bg-white', 'dark:bg-slate-800', 'text-sky-600', 'shadow-sm');
                btnTabs.classList.remove('text-slate-600', 'dark:text-slate-400');
            }
            if (btnAll) {
                btnAll.classList.remove('bg-white', 'dark:bg-slate-800', 'text-sky-600', 'shadow-sm');
                btnAll.classList.add('text-slate-600', 'dark:text-slate-400');
            }
            switchTab('ringkasan');
        }
    }

    function filterContent() {
        const query = document.getElementById('omni-search')?.value.toLowerCase().trim() || '';
        const clearBtn = document.getElementById('clear-search-btn');

        // Nyari butuh SEMUA tab ter-mount dulu (teks tab yang belum pernah
        // dibuka belum ada di DOM sama sekali — lihat komentar $store.tabState
        // di atas). Alpine.nextTick supaya querySelectorAll di bawah baca DOM
        // yang sudah lengkap, bukan yang masih separuh jalan ke-mount.
        if (query.length > 0) {
            mountAllTabs();
        }

        Alpine.nextTick(() => {
            const sections = document.querySelectorAll('.searchable-section');

            if (query.length > 0) {
                if (clearBtn) clearBtn.classList.remove('hidden');
                if (currentViewMode === 'tabs') {
                    document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('hidden'));
                }
            } else {
                if (clearBtn) clearBtn.classList.add('hidden');
                if (currentViewMode === 'tabs') {
                    switchTab('ringkasan');
                }
            }

            sections.forEach(sec => {
                if (query === '') {
                    if (currentViewMode === 'all') sec.classList.remove('hidden');
                } else {
                    const text = sec.innerText.toLowerCase();
                    if (text.includes(query)) {
                        sec.classList.remove('hidden');
                    } else {
                        sec.classList.add('hidden');
                    }
                }
            });
        });
    }

    function clearSearch() {
        const input = document.getElementById('omni-search');
        if (input) {
            input.value = '';
            filterContent();
            input.focus();
        }
    }

    function copyText(text, label) {
        if (!text) return;
        navigator.clipboard.writeText(text).then(() => {
            const toast = document.getElementById('toast');
            const msg = document.getElementById('toast-message');
            if (msg) msg.innerText = label + ' disalin: ' + text;
            if (toast) {
                toast.classList.remove('translate-y-10', 'opacity-0', 'pointer-events-none');
                setTimeout(() => {
                    toast.classList.add('translate-y-10', 'opacity-0', 'pointer-events-none');
                }, 2500);
            }
        });
    }

    function openModal(id) { document.getElementById(id)?.classList.remove('hidden'); }

    // Pratinjau dokumen pelanggan. URL datang dari data-url yang dirender
    // server (route customers.documents.show — cek permission + POP scope),
    // klien tidak merakit path sendiri. Elemen dibangun lewat DOM, bukan
    // innerHTML, supaya judul dokumen tidak pernah ditafsirkan sebagai HTML.
    function openDocumentPreview(trigger) {
        const url = trigger.dataset.url;
        const body = document.getElementById('document-preview-body');
        body.replaceChildren();

        if (trigger.dataset.image === '1') {
            const img = document.createElement('img');
            img.src = url;
            img.alt = trigger.dataset.title;
            img.className = 'max-h-full max-w-full object-contain';
            body.appendChild(img);
        } else {
            const viewer = document.createElement('object');
            viewer.data = url;
            viewer.type = 'application/pdf';
            viewer.className = 'w-full h-full';
            const fallback = document.createElement('p');
            fallback.className = 'p-6 text-xs text-slate-500 text-center';
            fallback.textContent = 'Browser ini tidak bisa menampilkan PDF langsung — gunakan "Buka di tab baru".';
            viewer.appendChild(fallback);
            body.appendChild(viewer);
        }

        document.getElementById('document-preview-title').textContent = trigger.dataset.title;
        document.getElementById('document-preview-open').href = url;
        openModal('document-preview-modal');
    }

    function closeDocumentPreview() {
        document.getElementById('document-preview-body').replaceChildren();
        document.getElementById('document-preview-modal')?.classList.add('hidden');
    }
    function closeModal(id) { document.getElementById(id)?.classList.add('hidden'); }

    // Modal milik partial tab Pemasangan & Perangkat. Sebelumnya fungsi ini HANYA
    // ada di customers/fieldwork.blade.php, jadi tombol "Isi Data Pemasangan" /
    // "Isi Laporan Uji" / "Isi Ubah Data Perangkat" di halaman Detail Pelanggan
    // memanggil fungsi yang tidak pernah terdefinisi — klik tidak melakukan apa pun.
    function openInstallationModal() { openModal('installation-modal'); }
    function closeInstallationModal() { closeModal('installation-modal'); }
    function openTestReportModal() { openModal('test-report-modal'); }
    function closeTestReportModal() { closeModal('test-report-modal'); }
    function openDeviceModal() { openModal('device-modal'); }
    function closeDeviceModal() { closeModal('device-modal'); }
    function openAdditionalDeviceModal() { openModal('additional-device-modal'); }
    function closeAdditionalDeviceModal() { closeModal('additional-device-modal'); }

</script>
@endsection
