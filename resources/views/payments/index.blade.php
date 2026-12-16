@extends('layouts.app')

@section('title', 'Riwayat Transaksi Pembayaran')
@section('page_title', 'Riwayat Transaksi Pembayaran')

@section('content')
{{-- Menu [Aksi] per baris = pop-up melayang, SAMA dengan halaman Tagihan
     (#invoice-aksi-popover) — permintaan user 2026-12-16; dulu action sheet
     modal, dua halaman dua pola. Satu pop-up untuk seluruh daftar, di-teleport
     ke <body> supaya tak terpotong wadah tabel (overflow + contain:paint).
     Posisi rata kanan di bawah tombol, naik ke atas kalau tak muat (Design.md §6.3). --}}
<div class="space-y-5" x-data="{
    isOpen: false, trigger: null, item: {}, top: 0, left: 0,
    open(trigger, data) {
        if (this.isOpen && this.trigger === trigger) { this.close(); return; }
        this.close();
        this.trigger = trigger;
        this.item = data;
        trigger.setAttribute('aria-expanded', 'true');
        this.isOpen = true;
        this.$nextTick(() => { this.place(); this.$refs.menu.querySelector('[role=menuitem]')?.focus(); });
    },
    place() {
        const rect = this.trigger.getBoundingClientRect();
        const menu = this.$refs.menu;
        const gap = 6, edge = 8;
        this.left = Math.min(Math.max(edge, rect.right - menu.offsetWidth), window.innerWidth - menu.offsetWidth - edge);
        const below = rect.bottom + gap;
        this.top = below + menu.offsetHeight > window.innerHeight - edge
            ? Math.max(edge, rect.top - gap - menu.offsetHeight)
            : below;
    },
    close() {
        if (!this.isOpen) { return; }
        this.isOpen = false;
        this.trigger?.setAttribute('aria-expanded', 'false');
    },
}"
     @resize.window="close()"
     @keydown.escape.window="if (isOpen) { const t = trigger; close(); t?.focus(); }">
    <!-- Layer 1: Naked Page Header (tanpa pembungkus card) -->
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-text-main tracking-tight">Riwayat Transaksi Pembayaran</h1>
            <p class="text-xs text-text-muted mt-1">
                Seluruh riwayat transaksi pembayaran tagihan pelanggan ISP terhubung dengan Invoice & Region.
            </p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('payments.overpay') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 max-md:h-10 border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 hover:bg-amber-100 dark:hover:bg-amber-500/20 text-amber-700 dark:text-amber-300 rounded-lg transition-colors text-xs font-semibold">
                <svg class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>Lebih Bayar</span>
            </a>
            <a href="{{ route('invoices.belum-lunas') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 max-md:h-10 border border-border bg-surface hover:bg-surface-muted text-text-main rounded-lg transition-colors text-xs font-semibold">
                <svg class="w-3.5 h-3.5 text-text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <span>Tagihan</span>
            </a>
        </div>
    </div>

    <!-- Layer 2: Flat Summary Strip (Satu strip datar dengan divider, BUKAN 4 card terpisah) -->
    {{-- HP: 2×2 (dulu 4 baris bertumpuk ±300px). Pemisah 1px = gap-px di atas latar garis. --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-px bg-border border border-border rounded-xl overflow-hidden">
        <!-- Col 1: Total Transaksi -->
        <div class="bg-surface p-3.5 sm:p-4 flex flex-col justify-between gap-1 min-w-0">
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium text-text-muted">Total transaksi</span>
                <span class="text-sky-600 dark:text-sky-400">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                    </svg>
                </span>
            </div>
            <div class="flex items-baseline justify-between mt-1">
                <span class="text-xl sm:text-2xl font-bold font-mono text-text-main tabular-nums">{{ number_format($payments->total()) }}</span>
                <span class="text-[11px] text-text-muted">transaksi</span>
            </div>
        </div>

        <!-- Col 2: Nominal Halaman Ini -->
        <div class="bg-surface p-3.5 sm:p-4 flex flex-col justify-between gap-1 min-w-0">
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium text-text-muted">Nominal hal. ini</span>
                <span class="text-emerald-600 dark:text-emerald-400">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                </span>
            </div>
            <div class="mt-1">
                <span class="text-lg sm:text-xl font-bold font-mono text-emerald-600 dark:text-emerald-400 tabular-nums">
                    Rp {{ number_format((float) $payments->sum('amount'), 0, ',', '.') }}
                </span>
            </div>
        </div>

        <!-- Col 3: Rincian Metode Bayar Halaman Ini -->
        <div class="bg-surface p-3.5 sm:p-4 flex flex-col justify-between gap-1 min-w-0">
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium text-text-muted">Metode hal. ini</span>
                <span class="text-violet-600 dark:text-violet-400">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                    </svg>
                </span>
            </div>
            @php
                $cashCount = $payments->filter(fn($p) => strtolower($p->payment_method) === 'cash')->count();
                $transferCount = $payments->filter(fn($p) => strtolower($p->payment_method) === 'transfer')->count();
                $saldoCount = $payments->filter(fn($p) => strtolower($p->payment_method) === 'saldo' || (float)$p->balance_used_amount > 0)->count();
            @endphp
            <div class="flex items-center gap-2.5 mt-1 text-xs flex-wrap">
                <span class="inline-flex items-center gap-1 text-emerald-600 dark:text-emerald-400 font-semibold font-mono text-[11px] tabular-nums">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Cash: {{ $cashCount }}
                </span>
                <span class="inline-flex items-center gap-1 text-sky-600 dark:text-sky-400 font-semibold font-mono text-[11px] tabular-nums">
                    <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span> Transfer: {{ $transferCount }}
                </span>
                <span class="inline-flex items-center gap-1 text-purple-600 dark:text-purple-400 font-semibold font-mono text-[11px] tabular-nums">
                    <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span> Saldo: {{ $saldoCount }}
                </span>
            </div>
        </div>

        <!-- Col 4: Lebih Bayar Halaman Ini -->
        <div class="bg-surface p-3.5 sm:p-4 flex flex-col justify-between gap-1 min-w-0">
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium text-text-muted">Lebih bayar hal. ini</span>
                <span class="text-amber-600 dark:text-amber-400">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </span>
            </div>
            <div class="mt-1">
                <span class="text-lg sm:text-xl font-bold font-mono text-amber-600 dark:text-amber-400 tabular-nums">
                    Rp {{ number_format((float) $payments->sum('overpay_amount'), 0, ',', '.') }}
                </span>
            </div>
        </div>
    </div>

    <!-- Layer 2.5: Naked Filter Bar (Filter Bar tanpa pembungkus card) -->
    @php
        $fieldClass = 'w-full h-10 md:h-9 px-3 text-sm border border-border rounded-lg bg-surface text-text-main focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20 placeholder:text-text-muted transition-colors';
        $btnSecondary = 'inline-flex items-center justify-center gap-1.5 h-10 md:h-9 px-3.5 border border-border bg-surface hover:bg-surface-muted text-text-main rounded-lg transition-colors text-xs font-semibold cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40';
        $btnPrimary = 'inline-flex items-center justify-center gap-1.5 h-10 md:h-9 px-4 bg-primary hover:bg-primary-hover text-white rounded-lg transition-colors text-xs font-semibold cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40';
        // Badge jumlah filter di tombol [Filter] HP — operator tahu daftar
        // sedang tersaring walau panelnya tertutup. Hanya field yang ada di form.
        $activeFilterCount = collect([$dateFrom, $dateTo, $popId, $method])->filter(fn ($v) => $v !== '' && $v !== null)->count();
        $hasActiveFilter = $search !== '' || $popId !== '' || $dateFrom !== '' || $dateTo !== '' || $method !== '' || $status !== '' || $invoiceType !== '';
    @endphp
    {{-- Pola sama dengan halaman Tagihan: di HP (< md) cuma kotak cari + tombol
         [Filter] yang membuka bottom sheet; mulai md semua field sebaris. SATU
         <form>, field tidak diduplikasi — sheet cuma beda posisi (fixed vs
         `md:contents`), jadi tak ada dua nilai `pop_id` yang saling menimpa. --}}
    <form action="{{ route('payments.index') }}" method="GET"
          x-data="{ sheetOpen: false }"
          @keydown.escape.window="sheetOpen = false"
          class="space-y-3">
        <div class="flex flex-col gap-3 md:grid md:grid-cols-4 lg:grid-cols-6 md:items-end">
            <div class="flex items-end gap-2 md:col-span-4 lg:col-span-2">
                <div class="flex-1 min-w-0">
                    <label for="search" class="max-md:sr-only block text-xs font-medium text-text-muted mb-1.5">Cari pembayaran</label>
                    <input type="search" name="search" id="search" value="{{ $search }}"
                           placeholder="No. bayar, invoice, nama, CID, HP, rekening"
                           class="{{ $fieldClass }}">
                </div>
                <button type="button"
                        @click="sheetOpen = true"
                        aria-controls="payment-filter-sheet"
                        :aria-expanded="sheetOpen.toString()"
                        class="{{ $btnSecondary }} md:hidden shrink-0">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4h18l-7 8.5V19l-4 2v-8.5L3 4z"/></svg>
                    Filter
                    @if($activeFilterCount > 0)
                        <span class="inline-flex items-center justify-center min-w-5 h-5 px-1.5 rounded-full bg-sky-600 text-white text-[11px] font-semibold tabular-nums">{{ $activeFilterCount }}</span>
                    @endif
                </button>
            </div>

            {{-- Latar gelap bottom sheet — HP saja. --}}
            <div x-show="sheetOpen" x-cloak x-transition.opacity
                 @click="sheetOpen = false"
                 class="md:hidden fixed inset-0 z-[55] bg-slate-900/50 dark:bg-slate-950/75"
                 style="display: none;"></div>

            <div id="payment-filter-sheet"
                 role="group" aria-label="Filter pembayaran"
                 :class="{ 'max-md:flex!': sheetOpen }"
                 class="max-md:hidden max-md:fixed max-md:inset-x-0 max-md:bottom-0 max-md:z-[60] max-md:flex-col max-md:max-h-[85dvh] max-md:bg-white max-md:dark:bg-slate-800 max-md:border-t max-md:border-slate-200 max-md:dark:border-slate-700 max-md:rounded-t-xl max-md:shadow-2xl md:contents">
                <div class="md:hidden flex items-center justify-between gap-3 px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                    <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">Filter pembayaran</span>
                    <button type="button" @click="sheetOpen = false" aria-label="Tutup filter"
                            class="inline-flex items-center justify-center w-10 h-10 -mr-2 rounded-lg text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-700 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="max-md:grid max-md:grid-cols-1 sm:max-md:grid-cols-2 max-md:gap-3 max-md:px-4 max-md:py-4 max-md:overflow-y-auto md:contents">
                    <div>
                        <label for="date_from" class="block text-xs font-medium text-text-muted mb-1.5">Dari tanggal</label>
                        <input type="date" name="date_from" id="date_from" value="{{ $dateFrom }}" class="{{ $fieldClass }} font-mono">
                    </div>
                    <div>
                        <label for="date_to" class="block text-xs font-medium text-text-muted mb-1.5">Sampai tanggal</label>
                        <input type="date" name="date_to" id="date_to" value="{{ $dateTo }}" class="{{ $fieldClass }} font-mono">
                    </div>
                    <div>
                        <label for="pop_id" class="block text-xs font-medium text-text-muted mb-1.5">Region</label>
                        <select name="pop_id" id="pop_id" class="{{ $fieldClass }}">
                            <option value="">Semua Region</option>
                            @foreach($pops as $pop)
                                <option value="{{ $pop->id }}" {{ (string) $popId === (string) $pop->id ? 'selected' : '' }}>
                                    {{ $pop->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="method" class="block text-xs font-medium text-text-muted mb-1.5">Metode bayar</label>
                        <select name="method" id="method" class="{{ $fieldClass }}">
                            <option value="">Semua Metode</option>
                            @foreach($allowedMethods as $paymentMethod)
                                <option value="{{ $paymentMethod }}" {{ $method === $paymentMethod ? 'selected' : '' }}>
                                    {{ strtoupper($paymentMethod) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- Footer sheet HP (tetap terlihat walau isi sheet di-scroll). Mulai md
                     tombol yang sama ada di toolbar di bawah. --}}
                <div class="md:hidden flex gap-2 px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] border-t border-slate-200 dark:border-slate-700">
                    <a href="{{ route('payments.index') }}" class="{{ $btnSecondary }} flex-1">Reset</a>
                    <button type="submit" class="{{ $btnPrimary }} flex-1">Terapkan</button>
                </div>
            </div>
        </div>

        <!-- Filter Stats & Action Toolbar -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2 flex-wrap text-xs text-text-muted">
                <span>Menampilkan <strong class="text-text-main font-mono">{{ $payments->firstItem() ?? 0 }}</strong> - <strong class="text-text-main font-mono">{{ $payments->lastItem() ?? 0 }}</strong> dari <strong class="text-text-main font-mono">{{ $payments->total() }}</strong> pembayaran</span>
                @if($hasActiveFilter)
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-primary/10 text-primary border border-primary/20">
                        Filter Aktif
                    </span>
                    <a href="{{ route('payments.index') }}" class="md:hidden font-semibold text-primary hover:underline">Reset</a>
                @endif
            </div>

            <div class="max-md:hidden flex items-center gap-2">
                @if($hasActiveFilter)
                    <a href="{{ route('payments.index') }}" class="{{ $btnSecondary }}">
                        <svg class="w-3.5 h-3.5 text-text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        <span>Reset Filter</span>
                    </a>
                @endif
                <button type="submit" class="{{ $btnPrimary }}">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/></svg>
                    <span>Terapkan Filter</span>
                </button>
            </div>
        </div>
    </form>

    <!-- Layer 3 & 4: Table Panel & Pagination (Card Budget = 1, Satu Panel untuk Tabel & Paginasi) -->
    @php
        // Responsif tanpa geser horizontal & tanpa sticky — pola sama dengan
        // halaman Tagihan (ADHOC-387). Satu markup, BUKAN tabel + kartu terpisah,
        // supaya tiap baris tetap satu sumber. Ambang = container query atas
        // LEBAR PANEL (`@container`), bukan viewport: lebar sidebar berubah di
        // ukuran layar yang sama (72px ringkas otomatis 768–1279, 256px desktop).
        //   panel ≥ 90rem : tabel, semua kolom
        //   panel 72–90rem: No. urut, Region & Penerima dilipat
        //                   (Region → sub-teks Pelanggan, Penerima → sub-teks Metode)
        //   panel 52–72rem: + No. Invoice & Tanggal dilipat ke sub-teks No. Transaksi
        //   panel < 52rem : <table>/<tbody> jadi block, tiap <tr> jadi GRID (kartu);
        //                   header kolom disembunyikan, urut tetap lewat URL / layar lebar.
        //     < 40rem (HP)  : [transaksi | Aksi] / [pelanggan] / [metode | nominal]
        //     40–52 (tablet): [transaksi | pelanggan | nominal+metode | Aksi]
        // Tombol [Aksi] sudah membuka action sheet (modal teleport) — tak perlu diubah.
        $cellPad = 'px-3 @min-[90rem]:px-4 py-3 @max-[52rem]:p-0!';
        $sortDir = request()->query('dir', 'asc');
    @endphp
    <div class="bg-surface border border-border @container rounded-xl overflow-hidden shadow-xs">
        {{-- [contain:paint] WAJIB: tanpa ini, di browser HP lebar tabel bisa
             "bocor" ke layout viewport walau wadahnya overflow-x-auto — Chrome
             Android melebarkan viewport lalu zoom-out seluruh halaman (bug yang
             sama di halaman Tagihan, dibuktikan Playwright isMobile 2026-12-16). --}}
        <div class="overflow-x-auto overscroll-x-contain [contain:paint]">
            <table class="w-full border-collapse text-left text-xs text-text-secondary @max-[52rem]:block">
                <thead class="@max-[52rem]:hidden">
                    <tr class="bg-surface-muted/60 border-b border-border text-text-muted font-bold text-[10px] uppercase tracking-wider">
                        <th class="{{ $cellPad }} hidden @min-[90rem]:table-cell w-10 text-center">No</th>
                        <x-sortable-th sort-key="payment_number" label="No. Transaksi" class="{{ $cellPad }}" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <x-sortable-th sort-key="invoice" label="No. Invoice" class="{{ $cellPad }} hidden @min-[72rem]:table-cell" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <x-sortable-th sort-key="customer" label="Pelanggan" class="{{ $cellPad }}" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <x-sortable-th sort-key="pop" label="Region" class="{{ $cellPad }} hidden @min-[90rem]:table-cell" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <x-sortable-th sort-key="payment_date" label="Tanggal" class="{{ $cellPad }} hidden @min-[72rem]:table-cell" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <x-sortable-th sort-key="payment_method" label="Metode" class="{{ $cellPad }}" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <th class="{{ $cellPad }} hidden @min-[90rem]:table-cell">Penerima / Kolektor</th>
                        <x-sortable-th sort-key="amount" label="Nominal (Rp)" align="right" class="{{ $cellPad }}" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <th class="{{ $cellPad }} text-right w-16">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border @max-[52rem]:block">
                    @forelse($payments as $payment)
                        @php
                            $statusVal = is_object($payment->payment_status) ? $payment->payment_status->value : $payment->payment_status;
                            $statusLabel = is_object($payment->payment_status) ? $payment->payment_status->label() : ucwords(str_replace('_', ' ', $payment->payment_status));

                            $badgeClass = match($statusVal) {
                                'valid' => 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800',
                                'ditolak' => 'bg-red-50 dark:bg-red-950/60 text-red-700 dark:text-red-400 border-red-200 dark:border-red-800',
                                default => 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-800',
                            };

                            $isSaldoSettled = strtolower($payment->payment_method) === 'saldo' || ((float)$payment->balance_used_amount > 0 && (float)$payment->balance_used_amount >= (float)$payment->amount);
                        @endphp
                        <tr class="hover:bg-surface-muted/50 transition-colors @max-[52rem]:grid @max-[52rem]:gap-x-3 @max-[52rem]:gap-y-2 @max-[52rem]:px-4 @max-[52rem]:py-3.5 @max-[40rem]:grid-cols-[minmax(0,1fr)_auto] @max-[40rem]:[grid-template-areas:'trx_aksi'_'cust_cust'_'metode_nominal'] @min-[40rem]:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,11rem)_auto] @min-[40rem]:[grid-template-areas:'trx_cust_nominal_aksi'_'trx_cust_metode_aksi']">
                            <td class="{{ $cellPad }} hidden @min-[90rem]:table-cell text-center text-text-muted font-mono">{{ ($payments->currentPage() - 1) * $payments->perPage() + $loop->iteration }}</td>

                            <!-- Payment Number (+ No. Invoice & Tanggal dilipat ke sini kalau panel < 72rem) -->
                            <td class="{{ $cellPad }} whitespace-nowrap @max-[52rem]:block @max-[52rem]:[grid-area:trx] @max-[52rem]:min-w-0">
                                <a href="{{ route('payments.show', $payment->id) }}" class="block truncate font-mono font-bold text-primary hover:text-primary-hover transition-colors">
                                    {{ $payment->payment_number }}
                                </a>
                                <div class="@min-[72rem]:hidden mt-0.5 space-y-0.5 text-xs text-text-muted">
                                    @if($payment->invoice)
                                        <a href="{{ route('invoices.show', $payment->invoice_id) }}" class="block truncate font-mono hover:text-primary transition-colors">{{ $payment->invoice->invoice_number }}</a>
                                    @endif
                                    <div class="font-mono">{{ optional($payment->payment_date)->format('d/m/Y') }}</div>
                                </div>
                                @if($payment->old_payment_id)
                                    <div class="mt-0.5">
                                        <span title="Data Migrasi (ID Bayar Lama: {{ $payment->old_payment_id }})" class="inline-flex items-center px-1.5 py-0.5 text-[9px] font-bold rounded border bg-primary/10 text-primary border-primary/20">
                                            Migrasi #{{ $payment->old_payment_id }}
                                        </span>
                                    </div>
                                @endif
                            </td>

                            <!-- Invoice Number -->
                            <td class="{{ $cellPad }} hidden @min-[72rem]:table-cell whitespace-nowrap">
                                @if($payment->invoice)
                                    <a href="{{ route('invoices.show', $payment->invoice_id) }}" class="font-mono font-semibold text-text-main hover:text-primary transition-colors flex items-center gap-1">
                                        <svg class="w-3 h-3 text-text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                        </svg>
                                        <span>{{ $payment->invoice->invoice_number }}</span>
                                    </a>
                                @else
                                    <span class="text-text-muted italic">-</span>
                                @endif
                            </td>

                            <!-- Customer -->
                            <td class="{{ $cellPad }} @min-[72rem]:whitespace-nowrap @max-[52rem]:block @max-[52rem]:[grid-area:cust] @max-[52rem]:min-w-0">
                                <div class="font-semibold text-text-main">{{ $payment->customer->full_name ?? '-' }}</div>
                                <div class="text-[10px] text-text-muted font-mono flex items-center gap-1">
                                    <span>CID: {{ $payment->customer->cid ?? $payment->customer->customer_code ?? '-' }}</span>
                                </div>
                                {{-- Kolom Region dilipat ke sini kalau panel < 90rem. --}}
                                <div class="@min-[90rem]:hidden text-xs text-text-muted">{{ $payment->pop->name ?? '-' }}</div>
                            </td>

                            <!-- Region -->
                            <td class="{{ $cellPad }} hidden @min-[90rem]:table-cell whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-surface-muted text-text-secondary border border-border">
                                    {{ $payment->pop->name ?? '-' }}
                                </span>
                            </td>

                            <!-- Payment Date -->
                            <td class="{{ $cellPad }} hidden @min-[72rem]:table-cell whitespace-nowrap font-mono text-text-secondary">
                                {{ optional($payment->payment_date)->format('d/m/Y') }}
                            </td>

                            <!-- Payment Method (+ Penerima dilipat ke sini kalau panel < 90rem) -->
                            <td class="{{ $cellPad }} @min-[72rem]:whitespace-nowrap @max-[52rem]:block @max-[52rem]:[grid-area:metode] @max-[52rem]:min-w-0 @max-[40rem]:self-center @min-[40rem]:@max-[52rem]:text-right">
                                @if(strtolower($payment->payment_method) === 'transfer')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-bold rounded border bg-sky-50 dark:bg-sky-500/10 text-sky-700 dark:text-sky-400 border-sky-200 dark:border-sky-500/20 w-fit max-w-full text-left">
                                        <svg class="w-3 h-3 text-sky-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                        </svg>
                                        <span>{{ $payment->bankAccount?->label ?? ($payment->bank_name ? $payment->bank_name.($payment->account_number ? ' - '.$payment->account_number : '') : 'Transfer Bank') }}</span>
                                    </span>
                                @elseif(strtolower($payment->payment_method) === 'cash')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-bold rounded border uppercase tracking-wider bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-500/20">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        CASH
                                    </span>
                                @elseif(strtolower($payment->payment_method) === 'kolektor')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-bold rounded border uppercase tracking-wider bg-violet-50 dark:bg-violet-500/10 text-violet-700 dark:text-violet-400 border-violet-200 dark:border-violet-500/20">
                                        <span class="w-1.5 h-1.5 rounded-full bg-violet-500"></span>
                                        KOLEKTOR
                                    </span>
                                @elseif(strtolower($payment->payment_method) === 'saldo')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-bold rounded border bg-purple-50 dark:bg-purple-950/50 text-purple-700 dark:text-purple-300 border-purple-200 dark:border-purple-800/60">
                                        <svg class="w-3 h-3 text-purple-600 dark:text-purple-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        <span>Lunas dari Saldo</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-bold rounded border uppercase tracking-wider bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700">
                                        {{ strtoupper($payment->payment_method) }}
                                    </span>
                                @endif
                                {{-- Kolom Penerima / Kolektor dilipat ke sini kalau panel < 90rem. --}}
                                <div class="@min-[90rem]:hidden mt-1 text-xs text-text-muted">
                                    @if($payment->collector)
                                        {{ $payment->collected_by_role === \App\Enums\CollectorRole::TEKNISI->value ? 'Teknisi' : 'Kolektor' }}: {{ $payment->collector->name }}
                                    @else
                                        Bayar Langsung
                                    @endif
                                </div>
                            </td>

                            <!-- Receiver / Collector -->
                            <td class="{{ $cellPad }} hidden @min-[90rem]:table-cell whitespace-nowrap">
                                @if($payment->collector)
                                    <div class="flex flex-col">
                                        @if($payment->collected_by_role === \App\Enums\CollectorRole::TEKNISI->value)
                                            <span class="px-2 py-0.5 text-[10px] font-bold rounded-full border bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-500/20 w-fit">
                                                Teknisi: {{ $payment->collector->name }}
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 text-[10px] font-bold rounded-full border bg-violet-50 dark:bg-violet-500/10 text-violet-700 dark:text-violet-400 border-violet-200 dark:border-violet-500/20 w-fit">
                                                Kolektor: {{ $payment->collector->name }}
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-text-muted text-[11px]">Bayar Langsung</span>
                                @endif
                            </td>

                            <!-- Amount & Overpay -->
                            <td class="{{ $cellPad }} text-right font-mono whitespace-nowrap tabular-nums @max-[52rem]:block @max-[52rem]:[grid-area:nominal] @max-[52rem]:self-center">
                                <div class="font-bold text-text-main text-xs @max-[52rem]:text-sm">
                                    Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}
                                </div>
                                @if((float) $payment->overpay_amount > 0)
                                    <span class="inline-block text-[10px] font-bold text-amber-600 dark:text-amber-400" title="Uang lebih yang diserahkan pelanggan">
                                        +{{ number_format((float) $payment->overpay_amount, 0, ',', '.') }} lebih
                                    </span>
                                @endif
                                @if((float) $payment->balance_used_amount > 0 && strtolower($payment->payment_method) !== 'saldo')
                                    <div class="text-[10px] font-semibold text-purple-600 dark:text-purple-400">
                                        (Pakai Saldo: Rp {{ number_format((float) $payment->balance_used_amount, 0, ',', '.') }})
                                    </div>
                                @endif
                            </td>

                            <!-- Action Icon & Modal Trigger -->
                            <td class="{{ $cellPad }} text-right whitespace-nowrap @max-[52rem]:block @max-[52rem]:[grid-area:aksi] @max-[52rem]:self-start">
                                <button type="button"
                                        aria-label="Aksi pembayaran {{ $payment->payment_number }}"
                                        @click="open($el, {
                                            paymentNumber: '{{ $payment->payment_number }}',
                                            customerName: '{{ addslashes($payment->customer->full_name ?? '-') }}',
                                            invoiceNumber: '{{ $payment->invoice->invoice_number ?? '' }}',
                                            showUrl: '{{ route('payments.show', $payment->id) }}',
                                            receiptUrl: '{{ route('payments.receipt', $payment->id) }}',
                                            invoiceUrl: '{{ $payment->invoice_id ? route('invoices.show', $payment->invoice_id) : '' }}',
                                            customerUrl: '{{ $payment->customer_id ? route('customers.show', $payment->customer_id) : '' }}',
                                            editUrl: '{{ (auth()->user()->can('payments.update') && $payment->isEditable()) ? route('payments.edit', $payment->id) : '' }}',
                                            statusLabel: '{{ $statusLabel }}',
                                            badgeClass: '{{ $badgeClass }}'
                                        })"
                                        aria-haspopup="menu"
                                        aria-expanded="false"
                                        {{-- Bentuk tombol Aksi SAMA dengan halaman Tagihan (permintaan user
                                             2026-12-16): tabel = ikon ⋯ saja 32px (judul kolom "Aksi" sudah
                                             jadi labelnya); kartu < 52rem = "Aksi ▾" 40px (tak ada judul kolom; panah
                                             = tanda membuka menu, berputar saat terbuka). Warna sky lembut —
                                             dulu putih-abu, user lapor tombolnya tak terlihat; bukan sky solid
                                             karena itu milik aksi utama (Bayar). --}}
                                        class="inline-flex items-center justify-center gap-1 w-8 h-8 @max-[52rem]:w-auto @max-[52rem]:h-10 @max-[52rem]:px-3 group border border-sky-300 dark:border-sky-500/50 bg-sky-50 dark:bg-sky-500/10 hover:bg-sky-100 dark:hover:bg-sky-500/20 hover:border-sky-400 aria-expanded:bg-sky-100 dark:aria-expanded:bg-sky-500/20 aria-expanded:border-sky-500 shadow-xs text-sky-700 dark:text-sky-300 rounded-lg transition-colors text-xs @max-[52rem]:text-sm font-semibold cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40"
                                        title="Aksi pembayaran">
                                    <span class="hidden @max-[52rem]:inline">Aksi</span>
                                    <svg class="w-4 h-4 @max-[52rem]:hidden" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h.01M12 12h.01M19 12h.01"/></svg><svg class="hidden @max-[52rem]:block w-4 h-4 transition-transform group-aria-expanded:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr class="@max-[52rem]:block">
                            <td colspan="10" class="px-6 py-12 text-center text-text-muted @max-[52rem]:block">
                                <div class="max-w-xs mx-auto space-y-2">
                                    <svg class="w-10 h-10 mx-auto text-text-muted/40" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l4-2 4 2 4-2 4 2z" />
                                    </svg>
                                    <p class="text-xs font-semibold text-text-main">Tidak ada pembayaran ditemukan</p>
                                    <p class="text-[11px] text-text-muted">Coba ubah kata kunci pencarian atau tanggal filter di atas.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-list-pagination :paginator="$payments" label="pembayaran" class="px-4 py-3 border-t border-border bg-surface-muted/30" />
    </div>

    {{-- Pop-up [Aksi] — lihat komentar di atas x-data. URL semua dari server (data tombol). --}}
    <template x-teleport="body">
        <div x-show="isOpen" x-cloak class="fixed inset-0 z-[70]">
            {{-- Lapisan transparan: tap di luar menutup; geser/scroll juga menutup
                 supaya pop-up tak tertinggal jauh dari tombolnya. --}}
            <div class="absolute inset-0" @click="close()" @wheel.passive="close()" @touchmove.passive="close()"></div>
            <div id="payment-aksi-popover" x-ref="menu" role="menu" :aria-label="'Aksi pembayaran ' + item.paymentNumber"
                 :style="`top: ${top}px; left: ${left}px`"
                 x-show="isOpen"
                 x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                 x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                 class="absolute w-60 origin-top-right rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-lg p-1.5">
                {{-- Header: nomor + status + pelanggan — menu melayang jauh dari
                     barisnya, tanpa ini user bisa salah sangka baris mana (§6.3). --}}
                <div class="px-3 pt-1.5 pb-2 space-y-0.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-mono font-bold text-slate-500 dark:text-slate-400 truncate" x-text="item.paymentNumber"></span>
                        <span class="shrink-0 px-2 py-0.5 rounded-full text-[11px] font-bold border" :class="item.badgeClass" x-text="item.statusLabel"></span>
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 truncate" x-text="item.customerName"></div>
                </div>
                <a role="menuitem" :href="item.showUrl" @click="close()"
                   class="flex w-full items-center gap-2.5 h-11 px-3 rounded-lg text-sm font-semibold text-sky-700 dark:text-sky-300 hover:bg-sky-50 dark:hover:bg-sky-500/10 focus:outline-none focus-visible:bg-sky-50 dark:focus-visible:bg-sky-500/10">
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    Detail Pembayaran
                </a>
                <a role="menuitem" :href="item.receiptUrl" target="_blank" @click="close()"
                   class="flex w-full items-center gap-2.5 h-11 px-3 rounded-lg text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 focus:outline-none focus-visible:bg-slate-50 dark:focus-visible:bg-slate-700">
                    <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-5a2 2 0 00-2-2H5a2 2 0 00-2 2v5a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4"/></svg>
                    Cetak Struk
                </a>
                <a role="menuitem" x-show="item.editUrl" :href="item.editUrl" @click="close()"
                   class="flex w-full items-center gap-2.5 h-11 px-3 rounded-lg text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 focus:outline-none focus-visible:bg-slate-50 dark:focus-visible:bg-slate-700">
                    <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
                    Edit Pembayaran
                </a>
                <div class="my-1 border-t border-slate-100 dark:border-slate-700" x-show="item.invoiceUrl || item.customerUrl"></div>
                <a role="menuitem" x-show="item.invoiceUrl" :href="item.invoiceUrl" @click="close()"
                   class="flex w-full items-center gap-2.5 h-11 px-3 rounded-lg text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 focus:outline-none focus-visible:bg-slate-50 dark:focus-visible:bg-slate-700">
                    <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Detail Tagihan
                </a>
                <a role="menuitem" x-show="item.customerUrl" :href="item.customerUrl" @click="close()"
                   class="flex w-full items-center gap-2.5 h-11 px-3 rounded-lg text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 focus:outline-none focus-visible:bg-slate-50 dark:focus-visible:bg-slate-700">
                    <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    Profil Pelanggan
                </a>
            </div>
        </div>
    </template>

</div>
@endsection
