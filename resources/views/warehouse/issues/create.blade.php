@extends('layouts.app')

@section('title', 'Serah Terima Barang ke Teknisi - Whusnet Operasional')
@section('page_title', 'Serah Terima ke Teknisi')

@section('content')

@php
    $user = auth()->user();
    $canViewWarehouse = $user?->hasPermission('warehouse.view') ?? false;
    $canViewCustody = $user?->hasPermission('warehouse_custody.view') ?? false;
    $canViewTraceability = $user?->hasPermission('warehouse_traceability.view') ?? false;
    $canViewReport = $user?->hasPermission('warehouse_report.view') ?? false;
    $canViewStockRequest = $user?->hasPermission('warehouse_stock_request.view') ?? false;
    $canReceive = $user?->hasPermission('warehouse_transfer.create') ?? false;
    $canTransfer = $user?->hasPermission('warehouse_transfer.create') ?? false;
    $canIssue = $user?->hasPermission('warehouse_issue.create') ?? false;
    $canAdjust = $user?->hasPermission('warehouse_adjustment.create') ?? false;

    $serializedItems = $items->where('tracking_type', \App\Enums\TrackingType::SERIALIZED)->values();
    $serializedCategoryOptions = $serializedItems
        ->pluck('category')
        ->filter()
        ->unique('id')
        ->sortBy('name')
        ->values();

    $itemOptions = collect($items)->map(fn ($item) => [
        'id' => $item->id,
        'code' => $item->code,
        'name' => $item->name,
        'label' => "{$item->code} — {$item->name}",
        'tracking_type' => $item->tracking_type->value,
        'unit' => $item->pack_size ? 'Pack' : $item->unit,
        'pack_size' => $item->pack_size,
        'category_id' => $item->item_category_id,
        'category_name' => $item->category?->name ?? 'Tanpa Kategori',
    ])->values();

    $categoryOptions = collect($items)
        ->pluck('category')
        ->filter()
        ->unique('id')
        ->sortBy('name')
        ->map(fn ($category) => ['id' => $category->id, 'name' => $category->name])
        ->values();
@endphp

<div x-data="warehouseIssueManager(
        @js($itemOptions),
        @js($categoryOptions),
        @js(old('lines', [])),
        @js(route('warehouse.issues.available-stock')),
        '{{ old('cabang_pop_id', request()->query('pop_id', '')) }}',
        '{{ old('technician_id', request()->query('technician_id', '')) }}'
     )"
     @pick-serial.window="onPickSerial($event.detail)"
     @pick-qty.window="onPickQty($event.detail)"
     @pick-roll.window="onPickRoll($event.detail)"
     @barcode-detected.window="$event.detail.target === 'issue-dispatch' && onScan($event.detail.code)"
     class="space-y-4 pb-0 sm:pb-0 lg:pb-8">

    {{-- Header terpadu Gudang (Desktop & Mobile Responsive - Naked Header) --}}
    <x-warehouse.header
        active="stock"
        title="Serah ke Teknisi"
        subtitle="Penyerahan material / ONT Region $\rightarrow$ Teknisi Lapangan"
        backUrl="{{ route('warehouse.stock.index') }}"
    />

    <form id="issue-form" action="{{ route('warehouse.issues.store') }}" method="POST">
        @csrf

        {{-- ========================================================
             SINGLE CONTAINER PANEL (Card Budget = 1)
             Sesuai Design.md §1.3, §10.1 & §10.3: Seluruh form
             transaksi gudang berada dalam SATU panel dengan divider 1px.
             ======================================================== --}}
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg shadow-xs overflow-hidden">
            
            <div class="grid grid-cols-1 lg:grid-cols-12 items-stretch">
                
                {{-- ========================================================
                     KOLOM UTAMA (KIRI - LG: 8 KOLOM)
                     Gudang Region, Teknisi, Asisten Dispatch & Rincian Barang
                     ======================================================== --}}
                <div class="lg:col-span-8 flex flex-col justify-between">
                    <div>
                        
                        {{-- 1. IDENTITAS PENYERAHAN BARANG KE TEKNISI --}}
                        <div class="p-4 sm:p-5 border-b border-slate-200 dark:border-slate-700">
                            <div class="flex items-center justify-between mb-3">
                                <h3 class="text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider flex items-center gap-1.5">
                                    <span class="w-1.5 h-1.5 rounded-full bg-sky-600"></span>
                                    <span>Identitas Penyerahan Barang (Custody)</span>
                                </h3>
                                <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400">
                                    {{ now()->format('d/m/Y') }}
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                {{-- Gudang Region Asal --}}
                                <div>
                                    <label for="cabang_pop_id" class="block mb-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200 flex items-center justify-between">
                                        <span>Gudang Region Asal <span class="text-rose-500">*</span></span>
                                        <span class="text-[9px] font-mono font-semibold px-1.5 py-0.5 rounded-full bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800">REGION</span>
                                    </label>
                                    <div class="relative">
                                        <select name="cabang_pop_id" id="cabang_pop_id" x-model="cabangPopId" @change="onCabangChange()" required
                                                class="w-full min-h-[42px] text-xs font-semibold pl-9 pr-8 py-2.5 border border-slate-200 dark:border-slate-700 rounded-lg bg-slate-50/60 dark:bg-slate-900/60 text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 transition-colors cursor-pointer">
                                            <option value="">— Pilih Gudang Region —</option>
                                            @foreach($cabangPops as $pop)
                                            <option value="{{ $pop->id }}">
                                                {{ $pop->name }} (Region)
                                            </option>
                                            @endforeach
                                        </select>
                                        <svg class="w-4 h-4 text-sky-600 dark:text-sky-400 absolute left-3 top-3 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21"/>
                                        </svg>
                                    </div>
                                </div>

                                {{-- Teknisi Lapangan Penerima --}}
                                <div>
                                    <label for="technician_id" class="block mb-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200 flex items-center justify-between">
                                        <span>Teknisi Lapangan Penerima <span class="text-rose-500">*</span></span>
                                        <span class="text-[9px] font-mono font-semibold px-1.5 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">TEKNISI / FOP</span>
                                    </label>
                                    <div class="relative">
                                        <select name="technician_id" id="technician_id" x-model="technicianId" required
                                                class="w-full min-h-[42px] text-xs font-semibold pl-9 pr-8 py-2.5 border border-slate-200 dark:border-slate-700 rounded-lg bg-slate-50/60 dark:bg-slate-900/60 text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 transition-colors cursor-pointer">
                                            <option value="">— Pilih Teknisi Penerima —</option>
                                            @foreach($technicians as $technician)
                                            <option value="{{ $technician->id }}">
                                                {{ $technician->name }}{{ $technician->relationLoaded('role') && $technician->role ? ' ('.strtoupper($technician->role->name).')' : '' }}
                                            </option>
                                            @endforeach
                                        </select>
                                        <svg class="w-4 h-4 text-slate-500 dark:text-slate-400 absolute left-3 top-3 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/>
                                        </svg>
                                    </div>
                                    {{-- PIC Gudang boleh memilih dirinya sendiri (2026-11-14) — beri
                                         tahu bahwa transaksinya tercatat & dipantau Pusat. Role lain
                                         tetap ditolak service kalau memilih diri sendiri. --}}
                                    @if(auth()->user()->role?->code === 'pic_gudang')
                                    <p x-show="technicianId == '{{ auth()->id() }}'" x-cloak class="mt-1.5 text-[11px] font-medium text-amber-700 dark:text-amber-300">
                                        Anda mengeluarkan barang untuk diri sendiri. Transaksi ini ditandai dan dipantau Pusat di Laporan Gudang.
                                    </p>
                                    @endif
                                </div>
                            </div>

                            {{-- Catatan Dokumen (Optional) --}}
                            <div class="mt-3.5">
                                <label for="notes" class="block mb-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    Catatan / Keperluan Serah Terima <span class="text-slate-400 font-normal">(Opsional)</span>
                                </label>
                                <div class="relative">
                                    <input type="text" name="notes" id="notes" value="{{ old('notes') }}" placeholder="mis. Material instalasi 3 pelanggan baru Siman"
                                           class="w-full min-h-[42px] text-xs pl-9 pr-3 py-2.5 border border-slate-200 dark:border-slate-700 rounded-lg bg-slate-50/60 dark:bg-slate-900/60 text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 transition-colors">
                                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-3 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10"/>
                                    </svg>
                                </div>
                            </div>

                            {{-- Tanggal Transaksi opsional: kosong = hari ini. --}}
                            <x-warehouse.transaction-date-field action="Serah terima ke teknisi" />
                        </div>

                        {{-- 2. ASISTEN DISPATCH CEPAT (COLLAPSIBLE SECTION) --}}
                        <div class="p-4 sm:p-5 border-b border-slate-200 dark:border-slate-700 bg-slate-50/40 dark:bg-slate-900/30"
                             x-data="{
                                assistantMode: '',
                                bulkInput: '',
                                bulkParsedCount: 0,
                                
                                updateBulkCount() {
                                    const codes = (this.bulkInput || '').split(/[\r\n,]+/).map(s => s.trim()).filter(s => s.length > 0);
                                    this.bulkParsedCount = codes.length;
                                },
                                submitBulk() {
                                    if (! cabangPopId) {
                                        window.Toast?.warning('Pilih Gudang Region', 'Pilih Gudang Region terlebih dahulu sebelum memproses nomor seri.');
                                        return;
                                    }
                                    processBulk(this.bulkInput);
                                    this.bulkInput = '';
                                    this.bulkParsedCount = 0;
                                }
                             }">
                            
                            {{-- Mode Switcher Bar --}}
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <span class="text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider flex items-center gap-1.5">
                                    <span class="w-1.5 h-1.5 rounded-full bg-sky-600"></span>
                                    <span>Asisten Dispatch Cepat</span>
                                </span>

                                <div class="inline-flex p-1 bg-slate-100 dark:bg-slate-900/80 rounded-lg border border-slate-200 dark:border-slate-700">
                                    <button type="button" @click="assistantMode = assistantMode === 'camera' ? '' : 'camera'"
                                            :class="assistantMode === 'camera' ? 'bg-white dark:bg-slate-800 text-sky-600 dark:text-sky-400 shadow-xs font-semibold' : 'text-slate-600 dark:text-slate-400 font-medium hover:text-slate-900 dark:hover:text-slate-200'"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs rounded-lg transition-colors cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.174C3.244 7.54 2.5 8.352 2.5 9.318v9.132a2.25 2.25 0 002.25 2.25h14.5a2.25 2.25 0 002.25-2.25V9.318c0-.966-.744-1.778-1.552-1.914a48.11 48.11 0 00-1.134-.174 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0z"/></svg>
                                        <span>Scan Kamera</span>
                                    </button>
                                    <button type="button" @click="assistantMode = assistantMode === 'bulk' ? '' : 'bulk'"
                                            :class="assistantMode === 'bulk' ? 'bg-white dark:bg-slate-800 text-sky-600 dark:text-sky-400 shadow-xs font-semibold' : 'text-slate-600 dark:text-slate-400 font-medium hover:text-slate-900 dark:hover:text-slate-200'"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs rounded-lg transition-colors cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        <span>Bulk Paste</span>
                                    </button>
                                </div>
                            </div>

                            {{-- Warning jika belum pilih Gudang Region --}}
                            <div x-show="!cabangPopId" class="mt-3 p-3 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-xs text-amber-800 dark:text-amber-300 flex items-center gap-2">
                                <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                                <span>Pilih <strong>Gudang Region</strong> di atas untuk memuat data stok fisik dan mengaktifkan scanner.</span>
                            </div>

                            {{-- Collapsible Assistant Drawer Container --}}
                            <div x-show="cabangPopId && assistantMode !== ''" x-cloak x-collapse.duration.200ms class="mt-3.5 pt-3.5 border-t border-slate-200 dark:border-slate-700">
                                {{-- Drawer Mode 1: Scan Kamera Barcode --}}
                                <div x-show="assistantMode === 'camera'"
                                     x-transition:enter="transition-opacity ease-out duration-150"
                                     x-transition:enter-start="opacity-0"
                                     x-transition:enter-end="opacity-100"
                                     class="space-y-3">
                                    <div class="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                                        <span>Arahkan kamera ke barcode SN modem / ONT yang siap diserahkan ke teknisi.</span>
                                        <span class="text-[11px] font-mono text-sky-600 dark:text-sky-400 font-bold" x-text="availableStockItems.length + ' Jenis Item Tersedia'"></span>
                                    </div>

                                    <x-warehouse.barcode-scanner target="issue-dispatch" />
                                </div>

                                {{-- Drawer Mode 2: Bulk Paste Banyak SN --}}
                                <div x-show="assistantMode === 'bulk'"
                                     x-transition:enter="transition-opacity ease-out duration-150"
                                     x-transition:enter-start="opacity-0"
                                     x-transition:enter-end="opacity-100"
                                     class="space-y-3">
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <label class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                                Tempel Daftar Nomor Seri (1 per baris atau dipisahkan koma)
                                            </label>
                                            <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded-full"
                                                  :class="bulkParsedCount > 0 ? 'bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800' : 'bg-slate-100 dark:bg-slate-800 text-slate-400'"
                                                  x-text="bulkParsedCount + ' SN Terdeteksi'"></span>
                                        </div>
                                        <textarea x-model="bulkInput" @input="updateBulkCount()" rows="3"
                                                  placeholder="Tempel nomor seri di sini...&#10;FHTT0019284&#10;ZTEG0092811"
                                                  class="w-full font-mono text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500"></textarea>
                                        
                                        <div class="mt-2 flex items-center justify-between gap-3">
                                            <p class="text-[10px] text-slate-400">Sistem otomatis mencocokkan SN dengan stok fisik di Gudang Region ini.</p>
                                            <button type="button" @click="submitBulk()" :disabled="bulkParsedCount === 0"
                                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-sky-600 hover:bg-sky-700 disabled:bg-slate-200 dark:disabled:bg-slate-800 disabled:text-slate-400 text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer shrink-0">
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                                <span>Proses Batch SN</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Mismatch Alert Banner --}}
                            <div x-show="mismatches.length > 0" x-cloak class="mt-3 bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 rounded-lg p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <div class="flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                                        <p class="text-xs font-semibold text-rose-800 dark:text-rose-300">SN Tidak Ditemukan di Stok Region Ini</p>
                                    </div>
                                    <button type="button" @click="mismatches = []" class="text-[10px] font-semibold text-rose-500 hover:text-rose-600 cursor-pointer">Tutup</button>
                                </div>
                                <p class="text-[11px] text-rose-700/90 dark:text-rose-400 mb-2">
                                    Nomor seri berikut tidak berstatus <em>AVAILABLE</em> di Gudang Region yang dipilih:
                                </p>
                                <div class="flex flex-wrap gap-1">
                                    <template x-for="code in mismatches" :key="code">
                                        <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded-md bg-rose-100 dark:bg-rose-900/50 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800" x-text="code"></span>
                                    </template>
                                </div>
                            </div>
                        </div>

                        {{-- 3. DAFTAR BARIS BARANG YANG DISERAHKAN --}}
                        <div class="p-4 sm:p-5 space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100 dark:border-slate-700/60">
                                <div class="flex items-center gap-2">
                                    <h3 class="text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider flex items-center gap-1.5">
                                        <span class="w-1.5 h-1.5 rounded-full bg-sky-600"></span>
                                        <span>Rincian Barang yang Diserahkan</span>
                                    </h3>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold font-mono bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700"
                                          x-text="rows.length + ' Item'"></span>
                                </div>

                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button type="button" @click="$dispatch('open-stock-sheet', { tab: 'stock' })"
                                            class="inline-flex items-center gap-1.5 px-3 min-h-[36px] lg:min-h-0 lg:py-1.5 text-xs font-semibold text-white bg-sky-600 hover:bg-sky-700 rounded-lg transition-colors shadow-xs cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/></svg>
                                        <span>Pilih dari Stok</span>
                                    </button>
                                    <button type="button" @click="addRow()"
                                            class="inline-flex items-center gap-1.5 px-3 min-h-[36px] lg:min-h-0 lg:py-1.5 text-xs font-semibold text-sky-700 dark:text-sky-300 bg-sky-50 hover:bg-sky-100 dark:bg-sky-950/60 dark:hover:bg-sky-900/60 border border-sky-200 dark:border-sky-800 rounded-lg transition-colors shadow-xs cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                        <span class="hidden sm:inline">Tambah Item</span><span class="sm:hidden">Manual</span>
                                    </button>
                                </div>
                            </div>

                            {{-- Empty State --}}
                            <template x-if="rows.length === 0">
                                <div class="py-10 px-4 text-center border-2 border-dashed border-slate-200 dark:border-slate-700/80 rounded-lg bg-slate-50/50 dark:bg-slate-900/30">
                                    <h4 class="text-xs font-semibold text-slate-700 dark:text-slate-200">Belum ada barang pada pengeluaran ini</h4>
                                    <p class="text-[11px] text-slate-400 mt-0.5">Gunakan asisten di atas, pilih chip dari stok region, atau tambah item manual.</p>
                                    <div class="mt-3 flex flex-wrap items-center justify-center gap-2">
                                        <button type="button" @click="$dispatch('open-stock-sheet', { tab: 'stock' })" class="inline-flex items-center gap-1.5 px-4 min-h-[40px] bg-sky-600 hover:bg-sky-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-xs cursor-pointer">
                                            <span>Pilih dari Stok</span>
                                        </button>
                                        <button type="button" @click="addRow()" class="inline-flex items-center gap-1.5 px-3.5 min-h-[40px] lg:min-h-0 lg:py-1.5 text-xs font-semibold rounded-lg transition-colors shadow-xs cursor-pointer bg-white dark:bg-slate-800 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                            <span>Tambah Item Pertama</span>
                                        </button>
                                    </div>
                                </div>
                            </template>

                            {{-- Repeatable Rows --}}
                            <div class="space-y-3.5">
                                <template x-for="(row, index) in rows" :key="index">
                                    <div class="bg-slate-50/70 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5 sm:p-4 space-y-3 transition-colors">
                                        
                                        {{-- Baris Header --}}
                                        <div class="flex items-center justify-between">
                                            <div class="flex items-center gap-2">
                                                <span class="w-6 h-6 rounded-md bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 font-mono text-xs font-semibold flex items-center justify-center border border-slate-200 dark:border-slate-700 shadow-xs" x-text="index + 1"></span>
                                                <span class="text-xs font-semibold text-slate-800 dark:text-slate-200">Baris #<span x-text="index + 1"></span></span>

                                                <template x-if="row.tracking_type === 'serialized'">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800">
                                                        SERIALIZED (SN)
                                                    </span>
                                                </template>
                                                <template x-if="row.tracking_type === 'quantity'">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                                        REGULER
                                                    </span>
                                                </template>
                                                <template x-if="row.tracking_type === 'roll'">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                                                        ROLL KABEL
                                                    </span>
                                                </template>
                                            </div>

                                            <button type="button" @click="removeRow(index)" class="p-1.5 text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 rounded-lg transition-colors cursor-pointer" title="Hapus baris">
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3" />
                                                </svg>
                                            </button>
                                        </div>

                                        {{-- Dropdown Kategori & Barang --}}
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                            <div>
                                                <label class="block mb-1 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Kategori</label>
                                                <select x-model="row.category_id" @change="row.item_id = ''; row.tracking_type = ''; row.unit = '';"
                                                        class="w-full min-h-[42px] text-xs font-semibold px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
                                                    <option value="">-- Semua Kategori --</option>
                                                    <template x-for="cat in categoryOptions" :key="cat.id">
                                                        <option :value="cat.id" x-text="cat.name"></option>
                                                    </template>
                                                </select>
                                            </div>
                                            <div>
                                                <label class="block mb-1 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Nama Barang <span class="text-rose-500">*</span></label>
                                                <select :name="`lines[${index}][item_id]`" x-model="row.item_id" @change="onItemChange(index)" required
                                                        class="w-full min-h-[42px] text-xs font-semibold px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
                                                    <option value="">— Pilih Barang —</option>
                                                    <template x-for="opt in filteredItemOptions(row)" :key="opt.id">
                                                        <option :value="opt.id" x-text="opt.label"></option>
                                                    </template>
                                                </select>
                                            </div>
                                        </div>

                                        {{-- Mode 1: Serialized Item --}}
                                        <template x-if="row.tracking_type === 'serialized'">
                                            <div class="bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3 space-y-2.5">
                                                <div class="flex items-center justify-between">
                                                    <label class="text-[10px] font-semibold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                                                        Daftar Nomor Seri yang Diserahkan (1 Baris per Unit)
                                                    </label>
                                                    <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded-full"
                                                          :class="serialCount(row) > 0 ? 'bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800' : 'bg-slate-200 dark:bg-slate-700 text-slate-500'"
                                                          x-text="serialCount(row) + ' Unit SN'"></span>
                                                </div>

                                                {{-- SN terpilih tampil sebagai chip (klik = lepas) — umpan balik
                                                     utama di form; textarea di bawah tetap untuk input manual. --}}
                                                <div class="flex flex-wrap gap-1.5" x-show="serialCount(row) > 0">
                                                    <template x-for="code in splitCodes(row.serial_numbers)" :key="code">
                                                        <button type="button" @click="unpickCode(row.item_id, 'serial_numbers', code)"
                                                                class="inline-flex items-center gap-1 pl-2 pr-1.5 py-1 rounded-md bg-sky-600 hover:bg-sky-700 text-white text-[11px] font-mono font-bold cursor-pointer"
                                                                :aria-label="'Lepas ' + code" title="Klik untuk melepas">
                                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                                            <span x-text="code"></span>
                                                            <svg class="w-3 h-3 opacity-80" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                                        </button>
                                                    </template>
                                                </div>
                                                <textarea :name="`lines[${index}][serial_numbers]`" x-model="row.serial_numbers" rows="2" required
                                                          placeholder="ZTEG00123&#10;ZTEG00124"
                                                          class="w-full text-xs font-mono px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500"></textarea>
                                                <p class="text-[10px] text-slate-400">Ketik/tempel SN manual di sini, atau pakai tombol "Pilih dari Stok". Klik chip biru untuk melepas.</p>
                                            </div>
                                        </template>

                                        {{-- Mode 2: Quantity Item --}}
                                        <template x-if="row.tracking_type !== 'serialized' && row.tracking_type !== 'roll' && row.tracking_type !== ''">
                                            <div class="bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3 space-y-2.5">
                                                <input type="hidden" :name="`lines[${index}][lot_no]`" x-model="row.lot_no">
                                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 items-end">
                                                    <div>
                                                        <label class="block mb-1 text-[10px] font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                                                            <span>Jumlah (</span><span class="text-sky-600 dark:text-sky-400" x-text="row.unit || 'Unit'"></span><span>)</span> <span class="text-rose-500">*</span>
                                                        </label>
                                                        <input type="number" step="0.01" min="0.01" :name="`lines[${index}][qty]`" x-model="row.qty" required placeholder="0.00"
                                                               class="w-full min-h-[42px] px-3 py-2 text-xs font-mono font-semibold border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
                                                    </div>

                                                    <template x-if="row.lot_no">
                                                        <div class="text-[11px] text-slate-500 dark:text-slate-400 self-center">
                                                            Lot: <span class="font-mono font-semibold text-slate-700 dark:text-slate-300" x-text="row.lot_no"></span>
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>
                                        </template>

                                        {{-- Mode 3: Roll Kabel --}}
                                        <template x-if="row.tracking_type === 'roll'">
                                            <div class="bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3 space-y-2.5">
                                                <div class="flex items-center justify-between">
                                                    <label class="text-[10px] font-semibold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                                                        Daftar Roll ID yang Diserahkan (1 Baris per Roll)
                                                    </label>
                                                    <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded-full"
                                                          :class="rollCount(row) > 0 ? 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800' : 'bg-slate-200 dark:bg-slate-700 text-slate-500'"
                                                          x-text="rollCount(row) + ' Roll'"></span>
                                                </div>

                                                {{-- Roll terpilih tampil sebagai chip (klik = lepas). --}}
                                                <div class="flex flex-wrap gap-1.5" x-show="rollCount(row) > 0">
                                                    <template x-for="code in splitCodes(row.roll_codes)" :key="code">
                                                        <button type="button" @click="unpickCode(row.item_id, 'roll_codes', code)"
                                                                class="inline-flex items-center gap-1 pl-2 pr-1.5 py-1 rounded-md bg-amber-600 hover:bg-amber-700 text-white text-[11px] font-mono font-bold cursor-pointer"
                                                                :aria-label="'Lepas ' + code" title="Klik untuk melepas">
                                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                                            <span x-text="code"></span>
                                                            <svg class="w-3 h-3 opacity-80" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                                        </button>
                                                    </template>
                                                </div>
                                                <textarea :name="`lines[${index}][roll_codes]`" x-model="row.roll_codes" rows="2" required
                                                          placeholder="WR-ROLL-FO-20260915-000001"
                                                          class="w-full text-xs font-mono px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"></textarea>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>

                    </div>

                    {{-- Action Footer Bar Desktop (Left bottom) --}}
                    <div class="p-4 sm:p-5 border-t border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/30 flex items-center justify-between gap-3 flex-wrap">
                        <a href="{{ route('warehouse.stock.index') }}"
                           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
                            <span>Kembali ke Stok</span>
                        </a>

                        <div class="hidden lg:flex items-center gap-2">
                            <button type="submit" form="issue-form"
                                    :disabled="!isFormValid"
                                    class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-sky-600 hover:bg-sky-700 disabled:bg-slate-200 dark:disabled:bg-slate-800 disabled:text-slate-400 dark:disabled:text-slate-600 text-white rounded-lg text-xs font-semibold shadow-xs transition-colors cursor-pointer disabled:cursor-not-allowed">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                <span>Serahkan Barang Sekarang</span>
                            </button>
                        </div>
                    </div>

                </div>

                {{-- ========================================================
                     KOLOM SIDEBAR (DESKTOP - LG: 4 KOLOM)
                     Divided with 1px border (lg:border-l), NOT a separate card!
                     ======================================================== --}}
                {{-- Mobile/tablet: seluruh isi kolom ini (ringkasan, checklist, stok,
                     peringatan transfer pending, tombol serahkan) sudah ada di
                     x-warehouse.stock-picker-sheet. Dirender juga di < lg =
                     halaman dobel panjang & 3 tombol Serahkan. --}}
                <div class="hidden lg:block lg:col-span-4 lg:border-l border-slate-200 dark:border-slate-700 bg-slate-50/40 dark:bg-slate-900/20 p-5 sm:p-6 space-y-5">
                    
                    {{-- Header Ringkasan --}}
                    <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-slate-700">
                        <h4 class="text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider flex items-center gap-1.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-sky-600"></span>
                            <span>Ringkasan Pengeluaran</span>
                        </h4>
                        <span class="text-[10px] font-bold font-mono px-2 py-0.5 rounded-full bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800">
                            LIVE
                        </span>
                    </div>

                    {{-- Breakdown Metrik --}}
                    <div class="grid grid-cols-2 gap-2 text-center">
                        <div class="p-3 rounded-lg bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-slate-700">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400">Jenis Barang</span>
                            <span class="mt-1 block text-sm font-bold font-mono text-slate-800 dark:text-slate-100" x-text="validItemCount + ' Item'">0 Item</span>
                        </div>
                        <div class="p-3 rounded-lg bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-slate-700">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400">Total SN</span>
                            <span class="mt-1 block text-sm font-bold font-mono text-sky-600 dark:text-sky-400" x-text="totalSnCount + ' Unit'">0 Unit</span>
                        </div>
                        <div class="col-span-2 p-2.5 rounded-lg bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-slate-700 flex items-center justify-between text-xs">
                            <span class="text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Total Qty Reguler / Lot:</span>
                            <span class="font-mono font-bold text-slate-800 dark:text-slate-200" x-text="totalQtyCount + ' Qty'">0 Qty</span>
                        </div>
                    </div>

                    {{-- Status Checklist Kelengkapan Form --}}
                    <div class="p-4 bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-slate-700 rounded-lg space-y-2">
                        <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Status Validasi Custody</span>
                        <div class="space-y-1.5 text-xs">
                            <div class="flex items-center gap-2">
                                <span :class="cabangPopId ? 'text-emerald-500 font-bold' : 'text-slate-300 dark:text-slate-600'">✓</span>
                                <span :class="cabangPopId ? 'text-slate-700 dark:text-slate-200 font-medium' : 'text-slate-400'">Gudang Region Terpilih</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <span :class="technicianId ? 'text-emerald-500 font-bold' : 'text-slate-300 dark:text-slate-600'">✓</span>
                                <span :class="technicianId ? 'text-slate-700 dark:text-slate-200 font-medium' : 'text-slate-400'">Teknisi Penerima Terpilih</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <span :class="validItemCount > 0 ? 'text-emerald-500 font-bold' : 'text-slate-300 dark:text-slate-600'">✓</span>
                                <span :class="validItemCount > 0 ? 'text-slate-700 dark:text-slate-200 font-medium' : 'text-slate-400'">Minimal 1 Baris Barang</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <span :class="isDetailsComplete ? 'text-emerald-500 font-bold' : 'text-slate-300 dark:text-slate-600'">✓</span>
                                <span :class="isDetailsComplete ? 'text-slate-700 dark:text-slate-200 font-medium' : 'text-slate-400'">Nomor Seri / Qty Lengkap</span>
                            </div>
                        </div>
                    </div>

                    {{-- Peringatan Transfer Pending Region --}}
                    <div x-show="pendingTransferCount > 0" x-cloak
                         class="p-3 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-xs text-amber-800 dark:text-amber-300 space-y-1">
                        <div class="flex items-center gap-1.5 font-bold">
                            <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                            <span>Ada <span class="font-mono" x-text="pendingTransferCount"></span> Transfer Belum Dikonfirmasi</span>
                        </div>
                        <p class="text-[11px] text-amber-700/90 dark:text-amber-400">
                            Stok dari transfer yang masih berstatus <em>In-Transit</em> belum bisa dikeluarkan ke teknisi sampai Anda mengonfirmasi penerimaan transfer fisik di region ini.
                        </p>
                    </div>

                    {{-- BARANG TERPILIH + PEMBUKA PEMILIH STOK
                         Dulu di sini ada panel chip stok selebar sidebar (± 380px,
                         tinggi terbatas) — sempit untuk gudang besar, dan hasil
                         pilihan cuma masuk textarea. Sekarang pemilihan lewat dialog
                         lebar (stock-picker-sheet), sidebar menampilkan hasilnya. --}}
                    <div class="p-4 bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-slate-700 rounded-lg space-y-3">
                        <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-slate-700/60">
                            <h4 class="text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-sky-600"></span>
                                <span>Barang Terpilih</span>
                            </h4>
                            <span class="min-w-[22px] px-1.5 py-0.5 rounded-full text-[10px] font-mono font-bold text-center"
                                  :class="validItemCount > 0 ? 'bg-sky-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-500'"
                                  x-text="pickedUnitCount()"></span>
                        </div>

                        <button type="button" @click="$dispatch('open-stock-sheet', { tab: 'stock' })"
                                :disabled="!cabangPopId"
                                class="w-full min-h-[44px] inline-flex items-center justify-between gap-2 px-3.5 py-2 rounded-lg border-2 border-dashed border-sky-300 dark:border-sky-700 bg-sky-50/60 dark:bg-sky-950/30 text-sky-700 dark:text-sky-300 hover:bg-sky-100 dark:hover:bg-sky-900/40 hover:border-sky-400 disabled:opacity-50 disabled:cursor-not-allowed transition-colors cursor-pointer">
                            <span class="inline-flex items-center gap-2 text-xs font-semibold">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/></svg>
                                <span>Pilih Barang dari Stok</span>
                            </span>
                            <span class="text-[10px] font-mono text-sky-600/80 dark:text-sky-400/80"
                                  x-text="!cabangPopId ? 'pilih gudang region' : (loadingStock ? 'memuat…' : availableStockItems.length + ' jenis tersedia')"></span>
                        </button>

                        <div class="max-h-[50vh] overflow-y-auto pr-1">
                            <x-warehouse.picked-items-list size="compact">Klik "Pilih Barang dari Stok", scan, atau tempel SN.</x-warehouse.picked-items-list>
                        </div>
                    </div>

                    {{-- CTA Button Desktop --}}
                    <div>
                        <button type="submit" form="issue-form"
                                :disabled="!isFormValid"
                                class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-sky-600 hover:bg-sky-700 disabled:bg-slate-200 dark:disabled:bg-slate-800 disabled:text-slate-400 dark:disabled:text-slate-600 text-white rounded-lg text-xs font-semibold shadow-xs transition-colors cursor-pointer disabled:cursor-not-allowed">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                            <span>Serahkan Barang Sekarang</span>
                        </button>
                    </div>

                    {{-- SOP Box Singkat --}}
                    <div class="p-3.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white/60 dark:bg-slate-900/50 space-y-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                        <span class="block font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300 text-[10px]">Ketentuan Custody:</span>
                        <p>&bull; <strong>Custody Teknisi:</strong> Status perangkat SN otomatis berubah ke <em>IN_CUSTODY</em> di tangan teknisi.</p>
                        <p>&bull; <strong>Tanggung Jawab:</strong> Teknisi bertanggung jawab penuh sampai barang terpasang ke pelanggan atau dikembalikan.</p>
                    </div>

                </div>

            </div>

        </div>

        {{-- Ruang kosong supaya konten terakhir tidak tertutup bar bawah (mobile/tablet) --}}
        <div class="h-24 lg:hidden" aria-hidden="true"></div>

        <x-warehouse.stock-picker-sheet
            pop="cabangPopId"
            form="issue-form"
            title="Rincian Serah Terima & Pilih Barang"
            submit-label="Serahkan Barang Sekarang"
            submit-short="Serahkan"
            stock-title="Stok di Region Ini"
            bar-hint="(cabangPopId ? 'Region ✓' : 'Pilih region') + ' • ' + (technicianId ? 'Teknisi ✓' : 'Pilih teknisi')"
            empty-pop-text="Pilih Gudang Region di form untuk memuat stok siap serah."
            empty-stock-text="Stok fisik kosong di gudang region ini.">
            <x-slot:status>
                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-[11px] font-semibold border"
                      :class="cabangPopId ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300' : 'bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-400'">
                    <span x-text="cabangPopId ? '✓' : '○'"></span> Region
                </span>
                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-[11px] font-semibold border"
                      :class="technicianId ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300' : 'bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-400'">
                    <span x-text="technicianId ? '✓' : '○'"></span> Teknisi
                </span>
                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-[11px] font-semibold border"
                      :class="validItemCount > 0 ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300' : 'bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-400'">
                    <span x-text="validItemCount > 0 ? '✓' : '○'"></span> Barang
                </span>
                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-[11px] font-semibold border"
                      :class="isDetailsComplete ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300' : 'bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-400'">
                    <span x-text="isDetailsComplete ? '✓' : '○'"></span> SN/Qty lengkap
                </span>
            </x-slot:status>
            <x-slot:notice>
                {{-- Peringatan transfer pending ikut ke drawer: sidebar desktop
                     tidak dirender di < lg, padahal info ini menjelaskan kenapa
                     stok yang "harusnya ada" tidak muncul di daftar. --}}
                <div x-show="pendingTransferCount > 0" x-cloak
                     class="p-3 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-xs text-amber-800 dark:text-amber-300">
                    <p class="font-bold">Ada <span class="font-mono" x-text="pendingTransferCount"></span> transfer belum dikonfirmasi</p>
                    <p class="mt-0.5 text-[11px] text-amber-700/90 dark:text-amber-400">Stok In-Transit belum bisa diserahkan sampai penerimaan transfer dikonfirmasi.</p>
                </div>
            </x-slot:notice>
        </x-warehouse.stock-picker-sheet>

    </form>
</div>

@push('scripts')
<script>
function warehouseIssueManager(itemOptions, categoryOptions, oldRows, stockEndpoint, initialCabangPopId, initialTechnicianId) {
    // Mixin picker (toggle chip + state terpilih) dari x-warehouse.stock-quick-picker.
    return Object.assign({
        itemOptions: itemOptions,
        categoryOptions: categoryOptions,
        stockEndpoint: stockEndpoint,
        cabangPopId: initialCabangPopId || '',
        technicianId: initialTechnicianId || '',
        loadingStock: false,
        availableStockItems: [],
        pendingTransferCount: 0,
        stockSearchQuery: '',
        mismatches: [],
        rows: [],

        init() {
            // 1. Rehidrasi data old() jika form gagal validasi
            if (oldRows && Object.keys(oldRows).length > 0) {
                Object.values(oldRows).forEach((old, i) => {
                    this.rows.push({
                        item_id: old.item_id || '',
                        category_id: '',
                        tracking_type: '',
                        unit: '',
                        qty: old.qty || '',
                        lot_no: old.lot_no || '',
                        serial_numbers: old.serial_numbers || '',
                        roll_codes: old.roll_codes || '',
                    });
                    this.onItemChange(i, false);
                });
            } else {
                // 2. Baca query string shortcut
                const params = new URLSearchParams(window.location.search);
                const itemId = params.get('item_id');

                this.addRow();

                if (itemId) {
                    this.rows[0].item_id = itemId;
                    this.rows[0].lot_no = params.get('lot_no') || '';
                    this.onItemChange(0, false);

                    const serial = params.get('serial');
                    if (serial && this.rows[0].tracking_type === 'serialized') {
                        this.rows[0].serial_numbers = serial;
                    }
                }
            }

            // 3. Load stok awal jika gudang region sudah terisi
            if (this.cabangPopId) {
                this.loadAvailableStock(this.cabangPopId);
            }
        },

        onCabangChange() {
            this.loadAvailableStock(this.cabangPopId);
        },

        loadAvailableStock(popId) {
            this.mismatches = [];

            if (! popId) {
                this.availableStockItems = [];
                this.pendingTransferCount = 0;
                return;
            }

            this.loadingStock = true;
            fetch(`${this.stockEndpoint}?pop_id=${popId}`, { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(data => {
                    this.availableStockItems = data.items || [];
                    this.pendingTransferCount = data.pending_transfer_count || 0;
                })
                .catch(() => { this.availableStockItems = []; this.pendingTransferCount = 0; })
                .finally(() => { this.loadingStock = false; });
        },

        get filteredAvailableStock() {
            const q = (this.stockSearchQuery || '').trim().toLowerCase();
            if (! q) {
                return this.availableStockItems;
            }
            return this.availableStockItems.filter(item => {
                if ((item.name || '').toLowerCase().includes(q)) return true;
                if ((item.code || '').toLowerCase().includes(q)) return true;
                if (Array.isArray(item.serials) && item.serials.some(sn => (sn || '').toLowerCase().includes(q))) return true;
                if (Array.isArray(item.lots) && item.lots.some(l => ((l.lot_no || '') + '').toLowerCase().includes(q))) return true;
                if (Array.isArray(item.rolls) && item.rolls.some(r => ((r.roll_code || '') + '').toLowerCase().includes(q))) return true;
                return false;
            });
        },

        filteredSerials(item) {
            if (! Array.isArray(item.serials)) return [];
            const q = (this.stockSearchQuery || '').trim().toLowerCase();
            if (! q) return item.serials;
            const matchesNameOrCode = (item.name || '').toLowerCase().includes(q) || (item.code || '').toLowerCase().includes(q);
            if (matchesNameOrCode) return item.serials;
            return item.serials.filter(sn => (sn || '').toLowerCase().includes(q));
        },

        filteredLots(item) {
            if (! Array.isArray(item.lots)) return [];
            const q = (this.stockSearchQuery || '').trim().toLowerCase();
            if (! q) return item.lots;
            const matchesNameOrCode = (item.name || '').toLowerCase().includes(q) || (item.code || '').toLowerCase().includes(q);
            if (matchesNameOrCode) return item.lots;
            return item.lots.filter(l => ((l.lot_no || '') + '').toLowerCase().includes(q));
        },

        filteredRolls(item) {
            if (! Array.isArray(item.rolls)) return [];
            const q = (this.stockSearchQuery || '').trim().toLowerCase();
            if (! q) return item.rolls;
            const matchesNameOrCode = (item.name || '').toLowerCase().includes(q) || (item.code || '').toLowerCase().includes(q);
            if (matchesNameOrCode) return item.rolls;
            return item.rolls.filter(r => ((r.roll_code || '') + '').toLowerCase().includes(q));
        },

        addRow() {
            this.rows.push({
                item_id: '',
                category_id: '',
                tracking_type: '',
                unit: '',
                qty: '',
                lot_no: '',
                serial_numbers: '',
                roll_codes: '',
            });
        },

        removeRow(index) {
            this.rows.splice(index, 1);
        },

        filteredItemOptions(row) {
            if (! row.category_id) return this.itemOptions;
            return this.itemOptions.filter(o => String(o.category_id) === String(row.category_id));
        },

        onItemChange(index, resolveLot = true) {
            const row = this.rows[index];
            const opt = this.itemOptions.find(o => String(o.id) === String(row.item_id));

            if (opt) {
                row.tracking_type = opt.tracking_type;
                row.unit = opt.unit;
                row.category_id = opt.category_id ?? '';
            }

            if (! resolveLot) {
                return;
            }

            const stock = this.availableStockItems.find(i => String(i.item_id) === String(row.item_id));
            row.lot_no = (stock && Array.isArray(stock.lots) && stock.lots.length === 1) ? (stock.lots[0].lot_no || '') : '';
        },

        serialCount(row) {
            return (row.serial_numbers || '')
                .split(/[\r\n,]+/)
                .map(s => s.trim())
                .filter(s => s.length > 0)
                .length;
        },

        rollCount(row) {
            return (row.roll_codes || '')
                .split(/[\r\n,]+/)
                .map(s => s.trim())
                .filter(s => s.length > 0)
                .length;
        },

        get validItemCount() {
            return this.rows.filter(r => r.item_id).length;
        },

        get totalSnCount() {
            return this.rows
                .filter(r => r.tracking_type === 'serialized')
                .reduce((sum, r) => sum + this.serialCount(r), 0);
        },

        get totalQtyCount() {
            return this.rows
                .filter(r => r.tracking_type !== 'serialized')
                .reduce((sum, r) => sum + (parseFloat(r.qty) || 0), 0);
        },

        get isDetailsComplete() {
            if (this.validItemCount === 0) return false;
            return this.rows.every(r => {
                if (!r.item_id) return true;
                if (r.tracking_type === 'serialized' && this.serialCount(r) === 0) return false;
                if (r.tracking_type === 'roll' && this.rollCount(r) === 0) return false;
                if (r.tracking_type !== 'serialized' && r.tracking_type !== 'roll' && (!r.qty || parseFloat(r.qty) <= 0)) return false;
                return true;
            });
        },

        get isFormValid() {
            if (!this.cabangPopId) return false;
            if (!this.technicianId) return false;
            if (this.validItemCount === 0) return false;
            return this.isDetailsComplete;
        },

        matchStockCode(code) {
            return this.availableStockItems.find(item => Array.isArray(item.serials) && item.serials.includes(code));
        },

        findEmptyRow() {
            return this.rows.find(r => !r.item_id);
        },

        onPickSerial(detail) {
            let row = this.rows.find(r => String(r.item_id) === String(detail.itemId));

            if (! row) {
                row = this.findEmptyRow();
                if (! row) {
                    this.addRow();
                    row = this.rows[this.rows.length - 1];
                }
                row.item_id = detail.itemId;
                this.onItemChange(this.rows.indexOf(row));
            }

            const existing = (row.serial_numbers || '')
                .split(/[\r\n,]+/)
                .map(s => s.trim())
                .filter(s => s.length > 0);

            if (! existing.includes(detail.serialNumber)) {
                existing.push(detail.serialNumber);
                row.serial_numbers = existing.join('\n');
            }
        },

        onPickQty(detail) {
            let row = this.rows.find(r => String(r.item_id) === String(detail.itemId) && (r.lot_no || '') === (detail.lotNo || ''));

            if (! row) {
                row = this.findEmptyRow();
                if (! row) {
                    this.addRow();
                    row = this.rows[this.rows.length - 1];
                }
                row.item_id = detail.itemId;
                this.onItemChange(this.rows.indexOf(row));
            }

            row.lot_no = detail.lotNo || '';
            // `detail.qty` dari "Stok Tersedia" itu saldo lot dalam pcs —
            // tapi input Pack di baris form ini mengharapkan jumlah Pack
            // (lihat `onItemChange`/label unit di atas). Tanpa konversi,
            // quick-pick nempelin angka pcs langsung ke field Pack
            // (ketindihan pack_size kali lipat kalau staf tak sadar).
            const opt = this.itemOptions.find(o => String(o.id) === String(detail.itemId));
            row.qty = (opt && opt.pack_size) ? (detail.qty / opt.pack_size) : detail.qty;
        },

        onPickRoll(detail) {
            let row = this.rows.find(r => String(r.item_id) === String(detail.itemId));

            if (! row) {
                row = this.findEmptyRow();
                if (! row) {
                    this.addRow();
                    row = this.rows[this.rows.length - 1];
                }
                row.item_id = detail.itemId;
                this.onItemChange(this.rows.indexOf(row));
            }

            const existing = (row.roll_codes || '')
                .split(/[\r\n,]+/)
                .map(s => s.trim())
                .filter(s => s.length > 0);

            if (! existing.includes(detail.rollCode)) {
                existing.push(detail.rollCode);
                row.roll_codes = existing.join('\n');
            }
        },

        onScan(code) {
            const match = this.matchStockCode(code);

            if (match) {
                this.onPickSerial({ itemId: match.item_id, serialNumber: code });
                window.Toast?.success('SN Terinput', `"${code}" (${match.name}) masuk daftar serah terima.`, 2000);
                return;
            }

            if (! this.mismatches.includes(code)) {
                this.mismatches.push(code);
            }

            window.Toast?.warning('SN Tidak Ditemukan', `"${code}" bukan stok Gudang Region yang dipilih.`);
        },

        processBulk(input) {
            const lines = (input || '').split(/[\r\n,]+/).map(s => s.trim()).filter(s => s.length > 0);
            let matched = 0;
            let mismatched = 0;

            lines.forEach(code => {
                const match = this.matchStockCode(code);

                if (match) {
                    this.onPickSerial({ itemId: match.item_id, serialNumber: code });
                    matched++;
                    return;
                }

                if (! this.mismatches.includes(code)) {
                    this.mismatches.push(code);
                }

                mismatched++;
            });

            if (matched > 0 || mismatched > 0) {
                window.Toast?.success('Batch Diproses', `${matched} SN masuk daftar serah terima` + (mismatched > 0 ? `, ${mismatched} tidak ditemukan di stok.` : '.'));
            }
        }
    }, warehouseStockPickerMixin());
}
</script>
@endpush

@vite(['resources/js/barcode-scan.js'])

@endsection
