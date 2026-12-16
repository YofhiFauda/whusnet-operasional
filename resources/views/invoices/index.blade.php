@extends('layouts.app')

@php
    $pageTitle = 'Daftar Tagihan';
    $formAction = route('invoices.index');
    if (isset($statusGroup) && $statusGroup !== '') {
        if ($statusGroup === 'lunas') {
            $pageTitle = 'Tagihan Lunas';
            $formAction = route('invoices.lunas');
        } elseif ($statusGroup === 'belum_lunas') {
            $pageTitle = 'Tagihan Belum Lunas';
            $formAction = route('invoices.belum-lunas');
        }
    }
@endphp

@section('title', $pageTitle . ' - Whusnet Operasional')
@section('page_title', $pageTitle)

@section('content')
@php
    // Kelas kontrol bersama (Design.md §1.5 radius 8px, §1.8 filter bar).
    // Tinggi 40px di HP (target sentuh), 36px mulai md — tabel operator
    // di laptop tetap rapat, jari di HP tetap kena.
    $btnSecondary = 'inline-flex items-center justify-center gap-1.5 h-10 md:h-9 px-3.5 border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-lg transition-colors text-xs font-semibold cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40';
    $btnPrimary = 'inline-flex items-center justify-center gap-1.5 h-10 md:h-9 px-4 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg transition-colors text-xs font-semibold cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900';
    $fieldClass = 'w-full h-10 md:h-9 font-sans text-sm px-3 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-200 focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25';
    // Jumlah filter di luar kotak cari — badge tombol [Filter] di HP supaya
    // operator tahu daftar sedang tersaring walau panel filternya tertutup.
    $activeFilterCount = collect([$popId, $billingPeriod, $invoiceType ?? '', $status])
        ->filter(fn ($v) => $v !== '' && $v !== null)
        ->count();
@endphp

{{-- Page header naked (Design.md §1.7). Tombol utama "Buat Tagihan" pindah
     ke FAB di HP (§16.2) supaya baris aksi atas tidak berdesakan. --}}
<div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-3 lg:gap-4 mb-5">
    <div class="min-w-0">
        <h1 class="text-xl md:text-[22px] font-bold leading-tight text-slate-900 dark:text-slate-100">{{ $pageTitle }}</h1>
        <p class="text-[13px] text-slate-500 dark:text-slate-400 mt-1">Tagihan berasal dari pelanggan aktif dan layanan pelanggan yang sudah tersimpan.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2 shrink-0">
        @if(auth()->user()->hasPermission('collector_worksheet.view'))
            <a href="{{ route('collector-worksheet.index') }}" class="{{ $btnSecondary }} flex-1 md:flex-none">
                Kolektor
            </a>
        @endif
        <a href="/customers" class="{{ $btnSecondary }} flex-1 md:flex-none">
            Buka Data Pelanggan
        </a>
        @can('invoices.create')
            <a href="{{ route('invoices.create') }}" class="{{ $btnPrimary }} max-md:hidden">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Buat Tagihan
            </a>
        @endcan
    </div>
</div>

@can('invoices.create')
    <a href="{{ route('invoices.create') }}"
       aria-label="Buat tagihan"
       class="md:hidden fixed right-4 bottom-[calc(env(safe-area-inset-bottom)+1rem)] z-30 inline-flex items-center justify-center w-14 h-14 rounded-full bg-sky-600 hover:bg-sky-700 active:scale-95 text-white shadow-lg shadow-slate-900/20 transition-transform focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900">
        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
    </a>
@endcan

@php
    $progressPercent = $billingProgress['percent'];
    $progressBarClass = match (true) {
        $progressPercent === null => 'bg-slate-300 dark:bg-slate-600',
        $progressPercent >= 80 => 'bg-emerald-500',
        $progressPercent >= 50 => 'bg-sky-500',
        default => 'bg-amber-500',
    };
    $arrearsLinkParams = array_filter(['tunggakan' => 1, 'pop_id' => $popId, 'invoice_type' => $invoiceType ?? ''], fn ($v) => $v !== '' && $v !== null);
@endphp
{{-- Ringkasan flat (Design.md §1.6): satu bar, dua kolom dipisah divider.
     Bukan dua kartu berbingkai warna. Warna hanya pada bar progres & tautan. --}}
<div class="flex flex-col md:flex-row bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl overflow-hidden mb-4">
    <div class="flex-1 min-w-0 px-4 md:px-5 py-3.5">
        <div class="flex items-center justify-between gap-3">
            <span class="text-xs font-medium text-slate-500 dark:text-slate-400">Penagihan {{ $billingProgress['period_label'] }}</span>
            <span class="text-xs font-semibold font-mono text-slate-700 dark:text-slate-300">{{ $progressPercent === null ? '-' : $progressPercent.'%' }}</span>
        </div>
        <div class="flex flex-wrap items-baseline gap-x-2 mt-1">
            <span class="text-lg font-semibold text-slate-900 dark:text-slate-100 tabular-nums">Rp {{ number_format($billingProgress['collected'], 0, ',', '.') }}</span>
            <span class="text-xs text-slate-500 dark:text-slate-400">sudah masuk dari Rp {{ number_format($billingProgress['billed'], 0, ',', '.') }} yang ditagih</span>
        </div>
        <div class="mt-2.5 h-1.5 rounded-full bg-slate-100 dark:bg-slate-700 overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progressPercent ?? 0 }}" aria-label="Persentase tagihan terbayar">
            <div class="h-full rounded-full {{ $progressBarClass }}" style="width: {{ min(100, $progressPercent ?? 0) }}%"></div>
        </div>
    </div>

    {{-- Tunggakan = piutang periode sebelum bulan berjalan. --}}
    <div class="flex-1 min-w-0 px-4 md:px-5 py-3.5 border-t md:border-t-0 md:border-l border-slate-200 dark:border-slate-700 flex flex-col justify-between gap-2">
        <div>
            <span class="block text-xs font-medium text-slate-500 dark:text-slate-400">Tunggakan Bulan Lalu</span>
            <div class="flex flex-wrap items-baseline gap-x-2 mt-1">
                <span class="text-lg font-semibold text-slate-900 dark:text-slate-100 tabular-nums">Rp {{ number_format($arrearsSummary['amount'], 0, ',', '.') }}</span>
                <span class="text-xs text-slate-500 dark:text-slate-400">
                    @if($arrearsSummary['customer_count'] > 0)
                        {{ number_format($arrearsSummary['customer_count'], 0, ',', '.') }} pelanggan belum bayar
                    @else
                        Tidak ada tunggakan
                    @endif
                </span>
            </div>
        </div>
        @if($arrearsSummary['customer_count'] > 0)
            <a href="{{ route('invoices.belum-lunas', $arrearsLinkParams) }}" class="self-start text-xs font-semibold text-sky-700 dark:text-sky-400 hover:underline">Lihat daftar &rarr;</a>
        @endif
    </div>
</div>

@if($showArrearsOnly ?? false)
    <div class="mb-4 flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5 rounded-lg border border-orange-200 dark:border-orange-500/30 bg-orange-50 dark:bg-orange-500/10 px-4 py-2.5 text-xs text-orange-800 dark:text-orange-300">
        <span>Menampilkan <strong>tunggakan bulan lalu</strong> saja (tagihan bulan ini disembunyikan).</span>
        <a href="{{ route('invoices.belum-lunas', array_diff_key(request()->query(), ['tunggakan' => true, 'page' => true])) }}" class="font-semibold hover:underline">Tampilkan semua</a>
    </div>
@endif

{{-- Filter bar naked (Design.md §1.8). Di HP (< md) cuma kotak cari + tombol
     [Filter] yang membuka bottom sheet (§16.2); mulai md semua field tampil
     sebaris. Satu <form> yang sama di semua ukuran — sheet cuma beda posisi
     (fixed vs `md:contents`), jadi tidak ada field ganda yang bisa saling
     menimpa nilai saat submit. --}}
<form action="{{ $formAction }}" method="GET"
      x-data="{ sheetOpen: false }"
      @keydown.escape.window="sheetOpen = false"
      class="mb-4 flex flex-col gap-3 md:grid md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-[minmax(0,1.6fr)_repeat(4,minmax(0,1fr))_auto] md:items-end">
    <div class="flex items-end gap-2 md:col-span-2 lg:col-span-4 xl:col-span-1">
        <div class="flex-1 min-w-0">
            <label for="search" class="max-md:sr-only block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1.5">Cari tagihan</label>
            <input type="search" name="search" id="search" value="{{ $search }}" placeholder="Nama, no. tagihan, ID invoice lama" class="{{ $fieldClass }}">
        </div>
        <button type="button"
                @click="sheetOpen = true"
                aria-controls="invoice-filter-sheet"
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

    <div id="invoice-filter-sheet"
         role="group" aria-label="Filter tagihan"
         :class="{ 'max-md:flex!': sheetOpen }"
         class="max-md:hidden max-md:fixed max-md:inset-x-0 max-md:bottom-0 max-md:z-[60] max-md:flex-col max-md:max-h-[85dvh] max-md:bg-white max-md:dark:bg-slate-800 max-md:border-t max-md:border-slate-200 max-md:dark:border-slate-700 max-md:rounded-t-xl max-md:shadow-2xl md:contents">
        <div class="md:hidden flex items-center justify-between gap-3 px-4 py-3 border-b border-slate-200 dark:border-slate-700">
            <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">Filter tagihan</span>
            <button type="button" @click="sheetOpen = false" aria-label="Tutup filter"
                    class="inline-flex items-center justify-center w-10 h-10 -mr-2 rounded-lg text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-700 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="max-md:grid max-md:grid-cols-1 sm:max-md:grid-cols-2 max-md:gap-3 max-md:px-4 max-md:py-4 max-md:overflow-y-auto md:contents">
        <div>
            <label for="pop_id" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1.5">Region</label>
            <select name="pop_id" id="pop_id" class="{{ $fieldClass }}">
                <option value="">Semua Region</option>
                @foreach($pops as $pop)
                    <option value="{{ $pop->id }}" {{ (string) $popId === (string) $pop->id ? 'selected' : '' }}>{{ $pop->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="billing_period" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1.5">Periode</label>
            <input type="month" name="billing_period" id="billing_period" value="{{ $billingPeriod }}" class="{{ $fieldClass }}">
        </div>

        <div>
            <label for="invoice_type" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1.5">Jenis tagihan</label>
            <select name="invoice_type" id="invoice_type" class="{{ $fieldClass }}">
                <option value="">Semua Jenis</option>
                <option value="awal" {{ ($invoiceType ?? '') === 'awal' ? 'selected' : '' }}>Aktivasi</option>
                <option value="bulanan" {{ ($invoiceType ?? '') === 'bulanan' ? 'selected' : '' }}>Tagihan Bulanan Rutin</option>
                <option value="manual" {{ ($invoiceType ?? '') === 'manual' ? 'selected' : '' }}>Tagihan Manual</option>
            </select>
        </div>

        <div>
            <label for="status" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1.5">Status</label>
            <select name="status" id="status" class="{{ $fieldClass }}">
                <option value="">Semua Status</option>
                @foreach($allowedStatuses as $invoiceStatus)
                    @if(!isset($statusGroup) || $statusGroup === '' || 
                        ($statusGroup === 'lunas' && $invoiceStatus === 'lunas') || 
                        ($statusGroup === 'belum_lunas' && ($invoiceStatus === 'belum_dibayar' || $invoiceStatus === 'sebagian')))
                        <option value="{{ $invoiceStatus }}" {{ $status === $invoiceStatus ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $invoiceStatus)) }}</option>
                    @endif
                @endforeach
            </select>
        </div>
        </div>

        {{-- Di HP jadi footer sheet (tetap terlihat walau isi sheet di-scroll). --}}
        <div class="flex gap-2 max-md:px-4 max-md:pt-3 max-md:pb-[max(0.75rem,env(safe-area-inset-bottom))] max-md:border-t max-md:border-slate-200 max-md:dark:border-slate-700 md:col-span-2 lg:col-span-4 md:justify-end xl:col-span-1">
            <a href="{{ $formAction }}" class="{{ $btnSecondary }} max-md:flex-1">
                Reset
            </a>
            <button type="submit" class="{{ $btnPrimary }} max-md:flex-1">
                Terapkan
            </button>
        </div>
    </div>

    @if($showArrearsOnly ?? false)
        <input type="hidden" name="tunggakan" value="1">
    @endif
</form>

@php
    // ADHOC-95 §3 menyembunyikan badge status di halaman Tagihan Belum Lunas,
    // tapi kolomnya dulu tertinggal → kolom STATUS kosong. Kolom dihapus utuh
    // di halaman ini (header + sel + colspan). Bedanya Belum Dibayar vs
    // Sebagian tetap terbaca dari tombol "Bayar"/"Bayar Cicil" & filter Status.
    $showStatusColumn = ($statusGroup ?? '') !== 'belum_lunas';
    $columnCount = $showStatusColumn ? 9 : 8;

    // Responsif tanpa geser horizontal & tanpa sticky (permintaan user
    // 2026-12-16). Tetap SATU markup, BUKAN tabel + kartu terpisah: baris
    // dipatch realtime lewat id (invoice-row-*, invoice-remaining-*,
    // invoice-status-badge-*, invoice-pay-btn-*) — markup ganda = id ganda.
    // Ambang = container query atas LEBAR PANEL (`@container`), bukan
    // viewport, karena lebar sidebar berubah di ukuran layar yang sama
    // (72px ringkas otomatis di 768–1279, 256px kalau dibuka/desktop).
    //   panel ≥ 90rem   : tabel, semua kolom
    //   panel 64–90rem  : tabel; No. urut & Region dilipat (Region → sub-teks Pelanggan)
    //   panel 52–64rem  : tabel; + Periode & Total dilipat (Periode → sub-teks
    //                     No. tagihan, Total → "dari Rp …" di bawah Sisa)
    //   panel < 52rem   : <table>/<tbody> jadi block, tiap <tr> jadi GRID
    //                     (kartu). Tombol aksi dibungkus satu tombol [Aksi] yang
    //                     membuka pop-up melayang (di-teleport ke <body>, lihat
    //                     #invoice-aksi-popover). Header kolom disembunyikan; urut
    //                     tetap lewat URL / layar lebar.
    //     < 40rem (HP)  : [tagihan | Aksi] / [pelanggan] / [sisa | status]
    //     40–52 (tablet): [tagihan | pelanggan | sisa+status | Aksi]
    $cellPad = 'px-3 md:px-4 @min-[90rem]:px-6 py-3 @max-[52rem]:p-0!';
    $sortDir = request()->query('dir', 'asc');
@endphp
<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 @container rounded-xl overflow-hidden @can('invoices.create') max-md:mb-20 @endcan">
    {{-- [contain:paint] WAJIB: tanpa ini, di browser HP lebar tabel bisa
         "bocor" ke layout viewport walau wadahnya overflow-x-auto — Chrome
         Android melebarkan viewport (425 → 648px) lalu zoom-out seluruh
         halaman jadi ±0,65×, sisi kanan kosong. Tidak terlihat di DevTools
         desktop tanpa emulasi mobile. Dibuktikan Playwright isMobile 2026-12-16. --}}
    <div class="overflow-x-auto overscroll-x-contain [contain:paint]">
        <table class="w-full border-collapse text-left text-sm text-slate-700 dark:text-slate-200 @max-[52rem]:block">
            <thead class="@max-[52rem]:hidden">
                <tr class="bg-slate-50 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400 font-semibold text-xs">
                    <th scope="col" class="{{ $cellPad }} hidden @min-[90rem]:table-cell w-12 text-center">No</th>
                    <x-sortable-th sort-key="invoice_number" label="No. tagihan" class="{{ $cellPad }}" :current-sort="$activeSort" :current-dir="$sortDir" />
                    <x-sortable-th sort-key="customer" label="Pelanggan" class="{{ $cellPad }}" :current-sort="$activeSort" :current-dir="$sortDir" />
                    <x-sortable-th sort-key="pop" label="Region" class="{{ $cellPad }} hidden @min-[90rem]:table-cell" :current-sort="$activeSort" :current-dir="$sortDir" />
                    <x-sortable-th sort-key="billing_period" label="Periode" class="{{ $cellPad }} hidden @min-[64rem]:table-cell" :current-sort="$activeSort" :current-dir="$sortDir" />
                    <x-sortable-th sort-key="total_amount" label="Total" align="right" class="{{ $cellPad }} hidden @min-[64rem]:table-cell" :current-sort="$activeSort" :current-dir="$sortDir" />
                    <x-sortable-th sort-key="remaining_amount" label="Sisa" align="right" class="{{ $cellPad }}" :current-sort="$activeSort" :current-dir="$sortDir" />
                    @if($showStatusColumn)
                        <x-sortable-th sort-key="invoice_status" label="Status" align="center" class="{{ $cellPad }}" :current-sort="$activeSort" :current-dir="$sortDir" />
                    @endif
                    <th scope="col" class="{{ $cellPad }} text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50 @max-[52rem]:block">
                @forelse($invoices as $invoice)
                    @php
                        $badgeClass = match($invoice->invoice_status->value) {
                            'lunas' => 'bg-green-50 dark:bg-green-500/10 text-green-700 dark:text-green-400 border-green-100 dark:border-green-500/20',
                            'sebagian' => 'bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 border-amber-100 dark:border-amber-500/20',
                            'batal' => 'bg-red-50 dark:bg-red-500/10 text-red-700 dark:text-red-400 border-red-100 dark:border-red-500/20',
                            default => 'bg-slate-50 dark:bg-slate-500/10 text-slate-700 dark:text-slate-300 border-slate-100 dark:border-slate-500/20',
                        };

                        $hasPiutang = $invoice->isPiutang() || (isset($customerIdsWithPiutang) && isset($customerIdsWithPiutang[$invoice->customer_id]));
                        $invoiceNumberColor = $hasPiutang
                            ? 'text-rose-600 dark:text-rose-400 hover:text-rose-800 dark:hover:text-rose-300'
                            : 'text-sky-700 dark:text-sky-400 hover:text-sky-900 dark:hover:text-sky-300';

                        // Baris induk dapat tombol expand HANYA selama tagihan
                        // masih dicicil. Begitu lunas, riwayat cicilan tak lagi
                        // ditumpuk di list — cukup Total & Sisa (§D-4); rincian
                        // lengkapnya ada di halaman Detail tagihan.
                        $isInstallment = $invoice->invoice_status->value === 'sebagian'
                            && $invoice->payments->isNotEmpty();
                        // Invoice TIDAK punya relasi latestPayment (itu cuma ada di
                        // Customer) — ambil dari koleksi payments yang sudah dimuat
                        // terurut payment_date ASC, jadi tinggal last().
                        $latestInvoicePayment = $invoice->payments->last();
                        $lapanganPayment = $invoice->payments->whereNotNull('collected_by')->last();
                    @endphp
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/40 transition-colors @max-[52rem]:grid @max-[52rem]:gap-x-3 @max-[52rem]:gap-y-2 @max-[52rem]:px-4 @max-[52rem]:py-3.5 @max-[40rem]:grid-cols-[minmax(0,1fr)_auto] @max-[40rem]:[grid-template-areas:'inv_aksi'_'cust_cust'_'sisa_status'] @min-[40rem]:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_8.5rem_auto] @min-[40rem]:[grid-template-areas:'inv_cust_sisa_aksi'_'inv_cust_status_aksi']"
                        id="invoice-row-{{ $invoice->id }}">
                        <td class="{{ $cellPad }} hidden @min-[90rem]:table-cell text-center text-slate-400 dark:text-slate-500 data-text">{{ ($invoices->currentPage() - 1) * $invoices->perPage() + $loop->iteration }}</td>
                        <td class="{{ $cellPad }} whitespace-nowrap @max-[52rem]:block @max-[52rem]:[grid-area:inv] @max-[52rem]:min-w-0">
                            <div class="flex items-center gap-1.5">
                                @if($isInstallment)
                                    <button type="button"
                                            class="-m-2 p-2 rounded-lg text-slate-400 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700/50 transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40"
                                            data-expanded="false"
                                            aria-expanded="false"
                                            onclick="toggleInstallments({{ $invoice->id }}, this)"
                                            aria-label="Riwayat cicilan {{ $invoice->invoice_number }}"
                                            title="Lihat riwayat cicilan">
                                        <svg class="h-4 w-4 transform transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                        </svg>
                                    </button>
                                @else
                                    <span class="w-4 inline-block @max-[52rem]:hidden"></span>
                                @endif
                                <a href="{{ route('invoices.show', $invoice->id) }}"
                                   class="font-mono font-bold truncate {{ $invoiceNumberColor }}"
                                   @if($hasPiutang) title="Pelanggan memiliki piutang" @endif>{{ $invoice->invoice_number }}</a>
                            </div>
                            {{-- Kolom Periode dilipat ke sini kalau panel < 64rem. --}}
                            <div class="@min-[64rem]:hidden mt-0.5 pl-5.5 @max-[52rem]:pl-0 text-xs text-slate-500 dark:text-slate-400">Periode <span class="font-mono">{{ \App\Support\IndonesianDate::periode($invoice->billing_period) }}</span></div>
                            <div class="flex items-center flex-wrap gap-1.5 mt-1 @max-[52rem]:whitespace-normal">
                                @if($invoice->old_invoice_id || $invoice->old_cost_id)
                                <span title="Data Migrasi (ID Lama: {{ $invoice->old_invoice_id ?: $invoice->old_cost_id }})" class="px-1.5 py-0.5 text-[11px] font-bold rounded border bg-sky-50 dark:bg-sky-500/10 text-sky-700 dark:text-sky-400 border-sky-200 dark:border-sky-500/20">
                                    Migrasi #{{ $invoice->old_invoice_id ?: $invoice->old_cost_id }}
                                </span>
                                @endif
                                @if($invoice->invoice_type)
                                <span class="px-1.5 py-0.5 text-[11px] font-bold rounded border bg-sky-50 dark:bg-sky-500/10 text-sky-700 dark:text-sky-400 border-sky-100 dark:border-sky-500/20">
                                    {{ $invoice->invoice_type->label() }}
                                </span>
                                @endif
                                {{-- Sub-jenis Tagihan Manual (ADHOC-70/69) — tanpa ini, denda
                                     Putus Langganan gak bisa dibedakan dari Tagihan Manual
                                     "Lainnya" biasa di daftar ini. --}}
                                @if($invoice->manual_subtype_name)
                                <span class="px-1.5 py-0.5 text-[11px] font-bold rounded border bg-rose-50 dark:bg-rose-500/10 text-rose-700 dark:text-rose-400 border-rose-100 dark:border-rose-500/20">
                                    {{ $invoice->manual_subtype_name }}
                                </span>
                                @elseif($invoice->manual_category)
                                <span class="px-1.5 py-0.5 text-[11px] font-bold rounded border bg-slate-50 dark:bg-slate-500/10 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-500/20">
                                    {{ $invoice->manual_category->label() }}
                                </span>
                                @endif
                            </div>
                        </td>
                        <td class="{{ $cellPad }} @min-[52rem]:min-w-44 @min-[52rem]:whitespace-nowrap @max-[52rem]:block @max-[52rem]:[grid-area:cust] @max-[52rem]:min-w-0">
                            <div class="font-semibold text-slate-900 dark:text-slate-200">{{ $invoice->customer->full_name ?? '-' }}</div>
                            <div class="text-xs text-slate-500 dark:text-slate-400 font-mono">{{ $invoice->customer->cid ?? $invoice->customer->customer_code ?? '-' }}</div>
                            {{-- Kolom Region dilipat ke sini kalau panel < 90rem. --}}
                            <div class="@min-[90rem]:hidden text-xs text-slate-500 dark:text-slate-400">{{ $invoice->pop->name ?? '-' }}</div>
                            @if($invoice->customer && $invoice->customer->collector_id)
                                <span class="inline-flex items-center mt-1 px-1.5 py-0.5 text-[11px] font-bold rounded border bg-violet-50 dark:bg-violet-500/10 text-violet-700 dark:text-violet-400 border-violet-100 dark:border-violet-500/20">
                                    Kolektor: {{ $invoice->customer->collector?->name ?? '-' }}
                                </span>
                            @endif
                            {{-- Siapa yang FAKTANYA menagih pembayaran lapangan terakhir (ADHOC-122). --}}
                            @if($lapanganPayment)
                                <span class="inline-flex items-center mt-1 px-1.5 py-0.5 text-[11px] font-bold rounded border {{ $lapanganPayment->collected_by_role === \App\Enums\CollectorRole::TEKNISI->value ? 'bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 border-amber-100 dark:border-amber-500/20' : 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-100 dark:border-emerald-500/20' }}">
                                    Dibayar {{ $lapanganPayment->collected_by_role === \App\Enums\CollectorRole::TEKNISI->value ? 'Teknisi' : 'Kolektor' }}: {{ $lapanganPayment->collector?->name ?? '-' }}
                                </span>
                            @endif
                        </td>
                        <td class="{{ $cellPad }} hidden @min-[90rem]:table-cell whitespace-nowrap font-medium text-slate-800 dark:text-slate-200">{{ $invoice->pop->name ?? '-' }}</td>
                        <td class="{{ $cellPad }} hidden @min-[64rem]:table-cell whitespace-nowrap font-mono">{{ \App\Support\IndonesianDate::periode($invoice->billing_period) }}</td>
                        {{-- Tampilan dibulatkan ke rupiah (permintaan user 2026-12-01), sama
                             dengan kartu ringkasan di atas. HANYA tampilan — nominal yang
                             dikirim ke modal Bayar Cepat tetap `data-remaining` asli. --}}
                        <td class="{{ $cellPad }} hidden @min-[64rem]:table-cell whitespace-nowrap text-right tabular-nums font-semibold">Rp {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}</td>
                        {{-- id di <span>, bukan <td>: patch realtime menimpa textContent,
                             dan sel ini juga memuat label & sub-teks Total yang tak boleh ikut terhapus. --}}
                        <td class="{{ $cellPad }} whitespace-nowrap text-right tabular-nums @max-[52rem]:block @max-[52rem]:[grid-area:sisa] @max-[40rem]:text-left">
                            <span class="@min-[52rem]:hidden text-xs text-slate-500 dark:text-slate-400">Sisa</span>
                            <span id="invoice-remaining-{{ $invoice->id }}" class="@max-[52rem]:font-semibold @max-[52rem]:text-slate-900 dark:@max-[52rem]:text-slate-100">Rp {{ number_format((float) $invoice->remaining_amount, 0, ',', '.') }}</span>
                            <div class="@min-[64rem]:hidden text-xs text-slate-500 dark:text-slate-400">dari Rp {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}</div>
                        </td>
                        {{-- ADHOC-95 §3: di halaman Tagihan Belum Lunas badge — dan kini
                             kolomnya — TIDAK dirender sama sekali. Lihat $showStatusColumn. --}}
                        @if($showStatusColumn)
                            <td class="{{ $cellPad }} whitespace-nowrap text-center @max-[52rem]:block @max-[52rem]:[grid-area:status] @max-[52rem]:text-right @max-[40rem]:self-center">
                                <span id="invoice-status-badge-{{ $invoice->id }}" class="px-2 py-0.5 text-[11px] font-bold rounded-full border {{ $badgeClass }}">
                                    {{ $invoice->invoice_status->label() }}
                                </span>
                            </td>
                        @endif
                        {{-- Panel < 52rem: tombol langsung disembunyikan, diganti satu
                             tombol [Aksi] yang membuka pop-up melayang (#invoice-aksi-popover,
                             di-teleport ke <body> — di dalam panel ia terpotong
                             overflow/contain:paint). Pop-up TIDAK menggandakan tombol Bayar:
                             "Bayar" di pop-up meng-klik tombol asli di bawah, jadi id
                             invoice-pay-btn-* (dipatch realtime) & target POST server-side
                             tetap satu. Status lunas dibaca dari kelas `hidden` wadah asli
                             saat pop-up dibuka, jadi ikut berubah lewat realtime. --}}
                        <td class="{{ $cellPad }} text-right whitespace-nowrap @max-[52rem]:block @max-[52rem]:p-0! @max-[52rem]:[grid-area:aksi] @max-[52rem]:self-start">
                            <button type="button"
                                    data-invoice-id="{{ $invoice->id }}"
                                    data-invoice-number="{{ $invoice->invoice_number }}"
                                    data-detail-url="{{ route('invoices.show', $invoice->id) }}"
                                    @if($invoice->invoice_status->value === 'lunas' && auth()->user()->hasPermission('payments.view') && $latestInvoicePayment)
                                        data-receipt-url="{{ route('payments.receipt', $latestInvoicePayment->id) }}"
                                    @endif
                                    onclick="window.dispatchEvent(new CustomEvent('invoice-aksi', { detail: { trigger: this } }))"
                                    aria-haspopup="menu"
                                    aria-expanded="false"
                                    aria-label="Aksi tagihan {{ $invoice->invoice_number }}"
                                    class="hidden @max-[52rem]:inline-flex items-center gap-1 h-10 px-3 group border border-sky-300 dark:border-sky-500/50 bg-sky-50 dark:bg-sky-500/10 hover:bg-sky-100 dark:hover:bg-sky-500/20 hover:border-sky-400 aria-expanded:bg-sky-100 dark:aria-expanded:bg-sky-500/20 aria-expanded:border-sky-500 shadow-xs text-sky-700 dark:text-sky-300 rounded-lg transition-colors text-sm font-semibold cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40">
                                Aksi
                                <svg class="w-4 h-4 transition-transform group-aria-expanded:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div id="invoice-actions-{{ $invoice->id }}" class="inline-flex items-center gap-1.5 @max-[52rem]:hidden">
                                @can('payments.create')
                                    <span id="invoice-pay-btn-{{ $invoice->id }}" class="{{ in_array($invoice->invoice_status->value, ['lunas', 'batal'], true) ? 'hidden' : '' }}">
                                        <button type="button"
                                                data-invoice-id="{{ $invoice->id }}"
                                                data-invoice-number="{{ $invoice->invoice_number }}"
                                                data-remaining="{{ (float) $invoice->remaining_amount }}"
                                                {{-- Target POST dirender server-side; modal TIDAK boleh merakit
                                                     `/invoices/${id}/payments` sendiri. ADHOC-20 langkah 3. --}}
                                                data-payment-store-url="{{ route('invoices.payments.store', $invoice->id) }}"
                                                onclick="openQuickPaymentModal(parseInt(this.dataset.invoiceId, 10), this.dataset.invoiceNumber, parseFloat(this.dataset.remaining), this.dataset.paymentStoreUrl)"
                                                class="inline-flex items-center justify-center h-8 px-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg transition-colors text-xs font-semibold cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40">
                                            {{ $invoice->invoice_status->value === 'sebagian' ? 'Bayar Cicil' : 'Bayar' }}
                                        </button>
                                    </span>
                                @endcan
                                @if($invoice->invoice_status->value === 'lunas' && auth()->user()->hasPermission('payments.view') && $latestInvoicePayment)
                                    <a href="{{ route('payments.receipt', $latestInvoicePayment->id) }}" target="_blank" class="inline-flex items-center justify-center gap-1 h-8 px-2.5 border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 hover:bg-sky-100 dark:hover:bg-sky-900/60 rounded-lg transition-colors text-xs font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40" title="Cetak Struk Pembayaran Terakhir">
                                        <svg class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-5a2 2 0 00-2-2H5a2 2 0 00-2 2v5a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4"/></svg>
                                        <span>Struk</span>
                                    </a>
                                @endif
                                <a href="{{ route('invoices.show', $invoice->id) }}" class="inline-flex items-center justify-center h-8 px-3 border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-lg transition-colors text-xs font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40">
                                    Detail
                                </a>
                            </div>
                        </td>
                    </tr>

                    @if($isInstallment)
                        @php $runningPaid = 0.0; $invoiceTotal = round((float) $invoice->total_amount, 2); @endphp
                        @foreach($invoice->payments as $installment)
                            @php $runningPaid = round($runningPaid + (float) $installment->amount, 2); @endphp
                            <tr class="hidden bg-slate-50/60 dark:bg-slate-900/40 @max-[52rem]:[&:not(.hidden)]:block installment-row-{{ $invoice->id }}">
                                <td colspan="{{ $columnCount }}" class="px-3 md:px-4 @min-[90rem]:px-6 py-2.5 @max-[52rem]:block">
                                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 pl-5.5 md:pl-8 @max-[52rem]:pl-1 text-xs">
                                        <span class="font-semibold text-slate-700 dark:text-slate-200">Cicilan Ke-{{ $loop->iteration }}</span>
                                        <a href="{{ route('payments.show', $installment->id) }}" class="font-mono text-sky-700 dark:text-sky-400 hover:underline">{{ $installment->payment_number }}</a>
                                        <span class="text-slate-500 dark:text-slate-400">{{ optional($installment->payment_date)->format('d/m/Y') }}</span>
                                        <span class="px-1.5 py-0.5 text-[11px] font-bold rounded border bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-100 dark:border-emerald-500/20">
                                            {{ strtoupper($installment->payment_method) }}
                                        </span>
                                        <span class="px-1.5 py-0.5 text-[11px] font-bold rounded border bg-violet-50 dark:bg-violet-500/10 text-violet-700 dark:text-violet-400 border-violet-100 dark:border-violet-500/20">
                                            {{ $installment->collector?->name ?? 'Langsung' }}
                                        </span>
                                        <span class="font-mono font-semibold text-slate-900 dark:text-slate-100">Rp {{ number_format((float) $installment->amount, 0, ',', '.') }}</span>
                                        @if((float) $installment->overpay_amount > 0)
                                            <span class="text-[11px] font-semibold text-amber-600 dark:text-amber-400" title="Uang lebih dari pelanggan — catatan saja, tidak menambah pembayaran tagihan">
                                                +{{ number_format((float) $installment->overpay_amount, 0, ',', '.') }} lebih
                                            </span>
                                        @endif
                                        <span class="text-slate-500 dark:text-slate-400">
                                            Sisa setelah ini: <span class="font-mono">Rp {{ number_format(max(0, round($invoiceTotal - $runningPaid, 2)), 0, ',', '.') }}</span>
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    @endif
                @empty
                    <tr class="@max-[52rem]:block">
                        <td colspan="{{ $columnCount }}" class="@max-[52rem]:block px-6 py-10 text-center text-sm text-slate-500 dark:text-slate-400">Belum ada tagihan yang sesuai filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <x-list-pagination :paginator="$invoices" label="tagihan" class="px-4 @min-[90rem]:px-6 py-4 border-t border-slate-100 dark:border-slate-700" />
</div>

{{-- Pop-up [Aksi] untuk panel < 52rem (HP/tablet). SATU untuk seluruh daftar,
     di-teleport ke <body>: kalau diletakkan per baris di dalam panel, ia
     terpotong wadah tabel (overflow + contain:paint — wajib, lihat di atas).
     Isinya dibaca dari data-* tombol pemicu (URL dirender server) dan dari
     tombol Bayar asli di baris itu — tidak ada tombol Bayar/target POST kedua. --}}
<div x-data="{
        isOpen: false, trigger: null, invoiceId: null, invoiceNumber: '',
        detailUrl: '', receiptUrl: '', canPay: false, payLabel: 'Bayar', top: 0, left: 0,
        open(trigger) {
            if (this.isOpen && this.trigger === trigger) { this.close(); return; }
            this.close();
            const payWrap = document.getElementById('invoice-pay-btn-' + trigger.dataset.invoiceId);
            this.trigger = trigger;
            this.invoiceId = trigger.dataset.invoiceId;
            this.invoiceNumber = trigger.dataset.invoiceNumber;
            this.detailUrl = trigger.dataset.detailUrl;
            this.receiptUrl = trigger.dataset.receiptUrl || '';
            this.canPay = !!payWrap && !payWrap.classList.contains('hidden');
            this.payLabel = payWrap ? payWrap.querySelector('button').textContent.trim() : 'Bayar';
            trigger.setAttribute('aria-expanded', 'true');
            this.isOpen = true;
            this.$nextTick(() => { this.place(); [...this.$refs.menu.querySelectorAll('[role=menuitem]')].find((item) => item.offsetParent)?.focus(); });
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
        pay() {
            const button = document.querySelector('#invoice-pay-btn-' + this.invoiceId + ' button');
            this.close();
            button?.click();
        },
     }"
     @invoice-aksi.window="open($event.detail.trigger)"
     @resize.window="close()"
     @keydown.escape.window="if (isOpen) { const t = trigger; close(); t?.focus(); }">
    <template x-teleport="body">
        <div x-show="isOpen" x-cloak class="fixed inset-0 z-[70]">
            {{-- Lapisan transparan: tap di luar menutup; geser/scroll juga menutup
                 supaya pop-up tak tertinggal jauh dari tombolnya. --}}
            <div class="absolute inset-0" @click="close()" @wheel.passive="close()" @touchmove.passive="close()"></div>
            <div id="invoice-aksi-popover" x-ref="menu" role="menu" :aria-label="'Aksi tagihan ' + invoiceNumber"
                 :style="`top: ${top}px; left: ${left}px`"
                 x-show="isOpen"
                 x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                 x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                 class="absolute w-56 origin-top-right rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-lg p-1.5">
                <div class="px-3 pt-1.5 pb-2 text-xs font-mono font-bold text-slate-500 dark:text-slate-400 truncate" x-text="invoiceNumber"></div>
                <button type="button" role="menuitem" x-show="canPay" @click="pay()"
                        class="flex w-full items-center gap-2.5 h-11 px-3 rounded-lg text-sm font-semibold text-sky-700 dark:text-sky-300 hover:bg-sky-50 dark:hover:bg-sky-500/10 focus:outline-none focus-visible:bg-sky-50 dark:focus-visible:bg-sky-500/10 cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                    <span x-text="payLabel"></span>
                </button>
                <a role="menuitem" x-show="receiptUrl" :href="receiptUrl" target="_blank" @click="close()"
                   class="flex w-full items-center gap-2.5 h-11 px-3 rounded-lg text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 focus:outline-none focus-visible:bg-slate-50 dark:focus-visible:bg-slate-700">
                    <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-5a2 2 0 00-2-2H5a2 2 0 00-2 2v5a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4"/></svg>
                    Cetak Struk
                </a>
                <a role="menuitem" :href="detailUrl" @click="close()"
                   class="flex w-full items-center gap-2.5 h-11 px-3 rounded-lg text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 focus:outline-none focus-visible:bg-slate-50 dark:focus-visible:bg-slate-700">
                    <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Detail Tagihan
                </a>
            </div>
        </div>
    </template>
</div>

@include('payments.partials.quick-payment-modal')

{{-- Sengaja DI LUAR @can('payments.create'): expand riwayat cicilan cuma
     membaca data, tak ada hubungannya dengan hak mencatat pembayaran. --}}
@push('scripts')
    <script>
        function toggleInstallments(invoiceId, button) {
            const expanded = button.getAttribute('data-expanded') === 'true';
            button.setAttribute('data-expanded', expanded ? 'false' : 'true');
            button.setAttribute('aria-expanded', expanded ? 'false' : 'true');
            button.querySelector('svg').classList.toggle('rotate-90', !expanded);

            document.querySelectorAll('.installment-row-' + invoiceId).forEach((row) => {
                row.classList.toggle('hidden', expanded);
            });
        }
    </script>
@endpush

{{-- Realtime tanpa reload: patch baris invoice di tempat begitu payment
     tercatat, baik dari aksi sendiri (event `payment-recorded` dari modal)
     maupun dari user lain di Region yang sama (broadcast Reverb
     App\Events\InvoiceStatusUpdated). Baris cicilan baru tetap butuh buka
     ulang/expand — di luar cakupan Fase 1 (docs/plan/analisa-realtime-spa-
     operasional.md §2.1 no. 2 & 11). --}}
@push('scripts')
    <script>
        var HIDE_INVOICE_STATUS_BADGE = @json(($statusGroup ?? '') === 'belum_lunas');

        var INVOICE_STATUS_LABELS = {
            belum_dibayar: 'Belum Dibayar',
            sebagian: 'Sebagian',
            lunas: 'Lunas',
            batal: 'Batal',
        };

        var INVOICE_STATUS_BADGE_CLASSES = {
            lunas: 'bg-green-50 dark:bg-green-500/10 text-green-700 dark:text-green-400 border-green-100 dark:border-green-500/20',
            sebagian: 'bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 border-amber-100 dark:border-amber-500/20',
            batal: 'bg-red-50 dark:bg-red-500/10 text-red-700 dark:text-red-400 border-red-100 dark:border-red-500/20',
            belum_dibayar: 'bg-slate-50 dark:bg-slate-500/10 text-slate-700 dark:text-slate-300 border-slate-100 dark:border-slate-500/20',
        };

        function applyInvoiceUpdate(data) {
            const row = document.getElementById('invoice-row-' + data.invoice_id);
            if (!row) {
                return false;
            }

            // Halaman Tagihan Belum Lunas: begitu tagihan lunas/batal, baris
            // sudah TIDAK cocok filter halaman ini — dihapus langsung, bukan
            // cuma disembunyikan tombol Bayar-nya (bug: pelanggan yang baru
            // dibayar masih kelihatan nyangkut di daftar tanpa reload, 2026-11-18).
            if (HIDE_INVOICE_STATUS_BADGE && (data.invoice_status === 'lunas' || data.invoice_status === 'batal')) {
                row.remove();

                const tbody = document.querySelector('table tbody');
                if (tbody && tbody.querySelectorAll('tr[id^="invoice-row-"]').length === 0) {
                    const emptyRow = document.createElement('tr');
                    emptyRow.innerHTML = `<td colspan="{{ $columnCount }}" class="px-6 py-10 text-center text-sm text-slate-500 dark:text-slate-400">Belum ada tagihan yang sesuai filter.</td>`;
                    tbody.appendChild(emptyRow);
                }

                return true;
            }

            const remainingCell = document.getElementById('invoice-remaining-' + data.invoice_id);
            if (remainingCell) {
                remainingCell.textContent = 'Rp ' + Number(data.remaining_amount).toLocaleString('id-ID', { maximumFractionDigits: 0 });
            }

            // Mode Tagihan Belum Lunas: badge sengaja tak dirender (lihat
            // Blade di atas) — patch realtime juga tidak boleh memunculkannya
            // lagi. Cek eksplisit, bukan cuma andalkan elemen yang tak ada,
            // supaya kode patch berikutnya yang MEMBUAT badge tetap patuh.
            const badge = HIDE_INVOICE_STATUS_BADGE ? null : document.getElementById('invoice-status-badge-' + data.invoice_id);
            if (badge) {
                badge.textContent = data.invoice_status_label || INVOICE_STATUS_LABELS[data.invoice_status] || data.invoice_status;
                badge.className = 'px-2 py-0.5 text-[11px] font-bold rounded-full border ' +
                    (INVOICE_STATUS_BADGE_CLASSES[data.invoice_status] || INVOICE_STATUS_BADGE_CLASSES.belum_dibayar);
            }

            const payBtnWrap = document.getElementById('invoice-pay-btn-' + data.invoice_id);
            if (payBtnWrap) {
                const settled = data.invoice_status === 'lunas' || data.invoice_status === 'batal';
                payBtnWrap.classList.toggle('hidden', settled);

                const btn = payBtnWrap.querySelector('button');
                if (btn && !settled) {
                    btn.dataset.remaining = data.remaining_amount;
                    btn.textContent = data.invoice_status === 'sebagian' ? 'Bayar Cicil' : 'Bayar';
                }
            }

            return true;
        }

        // Aksi sendiri lewat modal Bayar Cepat — lihat quick-payment-modal.blade.php.
        window.pageListen(document, 'payment-recorded', function (e) {
            if (applyInvoiceUpdate(e.detail)) {
                e.preventDefault();
            }
        });

        // Aksi user lain di Region yang sama, lewat Reverb.
        // onPageReady, bukan DOMContentLoaded: event itu cuma nyala sekali per
        // tab — buka halaman ini lewat navigasi boost ⇒ listener tak pernah
        // terpasang dan update realtime mati diam-diam (ADHOC-297 P4).
        window.onPageReady(function () {
            if (typeof window.Echo === 'undefined' || !window.Echo) {
                return;
            }

            const popIds = @json($invoices->pluck('pop_id')->unique()->values());
            popIds.forEach(function (popId) {
                window.pageEcho('invoices.' + popId)
                    .listen('.InvoiceStatusUpdated', applyInvoiceUpdate);
            });
        });
    </script>
@endpush
@endsection
