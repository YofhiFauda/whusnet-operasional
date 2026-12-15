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
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
        <h3 class="text-slate-800 dark:text-slate-200 text-sm font-semibold">Daftar dan filter {{ $pageTitle }}</h3>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Tagihan berasal dari pelanggan aktif dan layanan pelanggan yang sudah tersimpan.</p>
    </div>
    <div class="flex items-center gap-2">
        @if(auth()->user()->hasPermission('collector_worksheet.view'))
            <a href="{{ route('collector-worksheet.index') }}" class="inline-flex items-center gap-1.5 px-4 py-2 border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-lg transition-colors text-xs font-semibold focus:outline-none">
                Kolektor
            </a>
        @endif
        <a href="/customers" class="inline-flex items-center gap-1.5 px-4 py-2 border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-lg transition-colors text-xs font-semibold focus:outline-none">
            Buka Data Pelanggan
        </a>
        @can('invoices.create')
            <a href="{{ route('invoices.create') }}" class="inline-flex items-center gap-1.5 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg transition-colors text-xs font-semibold focus:outline-none">
                + Buat Tagihan
            </a>
        @endcan
    </div>
</div>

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
<div class="flex flex-col sm:flex-row bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl overflow-hidden mb-4">
    <div class="flex-1 min-w-0 px-5 py-3.5">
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
    <div class="flex-1 min-w-0 px-5 py-3.5 border-t sm:border-t-0 sm:border-l border-slate-200 dark:border-slate-700 flex flex-col justify-between gap-2">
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
    <div class="mb-4 flex items-center justify-between gap-3 rounded-lg border border-orange-200 dark:border-orange-500/30 bg-orange-50 dark:bg-orange-500/10 px-4 py-2.5 text-xs text-orange-800 dark:text-orange-300">
        <span>Menampilkan <strong>tunggakan bulan lalu</strong> saja (tagihan bulan ini disembunyikan).</span>
        <a href="{{ route('invoices.belum-lunas', array_diff_key(request()->query(), ['tunggakan' => true, 'page' => true])) }}" class="font-semibold hover:underline">Tampilkan semua</a>
    </div>
@endif

<div class="mb-4">
    <form action="{{ $formAction }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
        <div>
            <label for="search" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1.5">Cari tagihan</label>
            <input type="text" name="search" id="search" value="{{ $search }}" placeholder="Cari Nama, No. Tagihan, atau ID Invoice Lama..." class="w-full font-sans text-sm px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-200 focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25">
        </div>

        <div>
            <label for="pop_id" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1.5">Region</label>
            <select name="pop_id" id="pop_id" class="w-full font-sans text-sm px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-200 focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25">
                <option value="">Semua Region</option>
                @foreach($pops as $pop)
                    <option value="{{ $pop->id }}" {{ (string) $popId === (string) $pop->id ? 'selected' : '' }}>{{ $pop->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="billing_period" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1.5">Periode</label>
            <input type="month" name="billing_period" id="billing_period" value="{{ $billingPeriod }}" class="w-full font-sans text-sm px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-200 focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25">
        </div>

        <div>
            <label for="invoice_type" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1.5">Jenis tagihan</label>
            <select name="invoice_type" id="invoice_type" class="w-full font-sans text-sm px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-200 focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25">
                <option value="">Semua Jenis</option>
                <option value="awal" {{ ($invoiceType ?? '') === 'awal' ? 'selected' : '' }}>Aktivasi</option>
                <option value="bulanan" {{ ($invoiceType ?? '') === 'bulanan' ? 'selected' : '' }}>Tagihan Bulanan Rutin</option>
                <option value="manual" {{ ($invoiceType ?? '') === 'manual' ? 'selected' : '' }}>Tagihan Manual</option>
            </select>
        </div>

        <div>
            <label for="status" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1.5">Status</label>
            <select name="status" id="status" class="w-full font-sans text-sm px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-200 focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25">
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

        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-sky-600 hover:bg-sky-700 text-white text-sm font-medium py-2 px-4 rounded-lg transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-sky-500/25">
                Filter
            </button>
            <a href="{{ $formAction }}" class="bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 text-sm font-medium py-2 px-4 rounded-lg transition-colors cursor-pointer text-center focus:outline-none">
                Reset
            </a>
        </div>
        @if($showArrearsOnly ?? false)
            <input type="hidden" name="tunggakan" value="1">
        @endif
    </form>
</div>

@php
    // ADHOC-95 §3 menyembunyikan badge status di halaman Tagihan Belum Lunas,
    // tapi kolomnya dulu tertinggal → kolom STATUS kosong. Kolom dihapus utuh
    // di halaman ini (header + sel + colspan). Bedanya Belum Dibayar vs
    // Sebagian tetap terbaca dari tombol "Bayar"/"Bayar Cicil" & filter Status.
    $showStatusColumn = ($statusGroup ?? '') !== 'belum_lunas';
    $columnCount = $showStatusColumn ? 9 : 8;
@endphp
<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full border-collapse text-left text-sm text-slate-700 dark:text-slate-200">
            <thead>
                <tr class="bg-slate-50/50 dark:bg-slate-700/50 border-b border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400 font-semibold text-xs">
                    <th class="px-6 py-3.5 w-12 text-center">No</th>
                    <x-sortable-th sort-key="invoice_number" label="No. tagihan" class="px-6 py-3.5" :current-sort="$activeSort" :current-dir="request()->query('dir', 'asc')" />
                    <x-sortable-th sort-key="customer" label="Pelanggan" class="px-6 py-3.5" :current-sort="$activeSort" :current-dir="request()->query('dir', 'asc')" />
                    <x-sortable-th sort-key="pop" label="Region" class="px-6 py-3.5" :current-sort="$activeSort" :current-dir="request()->query('dir', 'asc')" />
                    <x-sortable-th sort-key="billing_period" label="Periode" class="px-6 py-3.5" :current-sort="$activeSort" :current-dir="request()->query('dir', 'asc')" />
                    <x-sortable-th sort-key="total_amount" label="Total" align="center" class="px-6 py-3.5" :current-sort="$activeSort" :current-dir="request()->query('dir', 'asc')" />
                    <x-sortable-th sort-key="remaining_amount" label="Sisa" align="center" class="px-6 py-3.5" :current-sort="$activeSort" :current-dir="request()->query('dir', 'asc')" />
                    @if($showStatusColumn)
                        <x-sortable-th sort-key="invoice_status" label="Status" align="center" class="px-6 py-3.5" :current-sort="$activeSort" :current-dir="request()->query('dir', 'asc')" />
                    @endif
                    <th class="px-6 py-3.5 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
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
                    <tr class="hover:bg-slate-50/45 dark:hover:bg-slate-700/25 transition-colors" id="invoice-row-{{ $invoice->id }}">
                        <td class="px-6 py-3.5 text-center text-slate-400 dark:text-slate-500 data-text">{{ ($invoices->currentPage() - 1) * $invoices->perPage() + $loop->iteration }}</td>
                        <td class="px-6 py-3.5 whitespace-nowrap">
                            <div class="flex items-center gap-1.5">
                                @if($isInstallment)
                                    <button type="button"
                                            class="p-0.5 rounded text-slate-400 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700/50 transition-colors focus:outline-none cursor-pointer"
                                            data-expanded="false"
                                            onclick="toggleInstallments({{ $invoice->id }}, this)"
                                            title="Lihat riwayat cicilan">
                                        <svg class="h-4 w-4 transform transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                        </svg>
                                    </button>
                                @else
                                    <span class="w-5 inline-block"></span>
                                @endif
                                <a href="{{ route('invoices.show', $invoice->id) }}"
                                   class="font-mono font-bold {{ $invoiceNumberColor }}"
                                   @if($hasPiutang) title="Pelanggan memiliki piutang" @endif>{{ $invoice->invoice_number }}</a>
                            </div>
                            <div class="flex items-center flex-wrap gap-1.5 mt-1">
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
                        <td class="px-6 py-3.5 whitespace-nowrap">
                            <div class="font-semibold text-slate-900 dark:text-slate-200">{{ $invoice->customer->full_name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-400 dark:text-slate-500 font-mono">{{ $invoice->customer->cid ?? $invoice->customer->customer_code ?? '-' }}</div>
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
                        <td class="px-6 py-3.5 whitespace-nowrap font-medium text-slate-800 dark:text-slate-200">{{ $invoice->pop->name ?? '-' }}</td>
                        <td class="px-6 py-3.5 whitespace-nowrap font-mono">{{ \App\Support\IndonesianDate::periode($invoice->billing_period) }}</td>
                        {{-- Tampilan dibulatkan ke rupiah (permintaan user 2026-12-01), sama
                             dengan kartu ringkasan di atas. HANYA tampilan — nominal yang
                             dikirim ke modal Bayar Cepat tetap `data-remaining` asli. --}}
                        <td class="px-6 py-3.5 text-right tabular-nums font-semibold">Rp {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}</td>
                        <td class="px-6 py-3.5 text-right tabular-nums" id="invoice-remaining-{{ $invoice->id }}">Rp {{ number_format((float) $invoice->remaining_amount, 0, ',', '.') }}</td>
                        {{-- ADHOC-95 §3: di halaman Tagihan Belum Lunas badge — dan kini
                             kolomnya — TIDAK dirender sama sekali. Lihat $showStatusColumn. --}}
                        @if($showStatusColumn)
                            <td class="px-6 py-3.5 text-center">
                                <span id="invoice-status-badge-{{ $invoice->id }}" class="px-2 py-0.5 text-[11px] font-bold rounded-full border {{ $badgeClass }}">
                                    {{ $invoice->invoice_status->label() }}
                                </span>
                            </td>
                        @endif
                        <td class="px-6 py-3.5 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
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
                                                class="inline-flex items-center px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg transition-colors text-xs font-semibold cursor-pointer">
                                            {{ $invoice->invoice_status->value === 'sebagian' ? 'Bayar Cicil' : 'Bayar' }}
                                        </button>
                                    </span>
                                @endcan
                                @if($invoice->invoice_status->value === 'lunas' && auth()->user()->hasPermission('payments.view') && $latestInvoicePayment)
                                    <a href="{{ route('payments.receipt', $latestInvoicePayment->id) }}" target="_blank" class="inline-flex items-center gap-1 px-2.5 py-1.5 border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 hover:bg-sky-100 dark:hover:bg-sky-900/60 rounded-lg transition-colors text-xs font-semibold" title="Cetak Struk Pembayaran Terakhir">
                                        <svg class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-5a2 2 0 00-2-2H5a2 2 0 00-2 2v5a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4"/></svg>
                                        <span>Struk</span>
                                    </a>
                                @endif
                                <a href="{{ route('invoices.show', $invoice->id) }}" class="inline-flex items-center px-3 py-1.5 border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-lg transition-colors text-xs font-semibold">
                                    Detail
                                </a>
                            </div>
                        </td>
                    </tr>

                    @if($isInstallment)
                        @php $runningPaid = 0.0; $invoiceTotal = round((float) $invoice->total_amount, 2); @endphp
                        @foreach($invoice->payments as $installment)
                            @php $runningPaid = round($runningPaid + (float) $installment->amount, 2); @endphp
                            <tr class="hidden bg-slate-50/60 dark:bg-slate-900/40 installment-row-{{ $invoice->id }}">
                                <td colspan="{{ $columnCount }}" class="px-6 py-2.5">
                                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 pl-8 text-xs">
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
                    <tr>
                        <td colspan="{{ $columnCount }}" class="px-6 py-10 text-center text-sm text-slate-500 dark:text-slate-400">Belum ada tagihan yang sesuai filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <x-list-pagination :paginator="$invoices" label="tagihan" class="px-6 py-4 border-t border-slate-100 dark:border-slate-700" />
</div>

@include('payments.partials.quick-payment-modal')

{{-- Sengaja DI LUAR @can('payments.create'): expand riwayat cicilan cuma
     membaca data, tak ada hubungannya dengan hak mencatat pembayaran. --}}
@push('scripts')
    <script>
        function toggleInstallments(invoiceId, button) {
            const expanded = button.getAttribute('data-expanded') === 'true';
            button.setAttribute('data-expanded', expanded ? 'false' : 'true');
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
