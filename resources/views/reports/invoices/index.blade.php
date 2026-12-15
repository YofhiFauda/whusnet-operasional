@extends('layouts.app')

{{-- Satu view untuk dua segmen (Home `/reports/invoices`, Bisnis
     `/business-development/reports/invoices`). Semua URL lewat
     $segment->routeName() supaya filter/export tidak menyeberang segmen. --}}
@section('title', 'Laporan Tagihan '.$segment->label().' - Whusnet Operasional')
@section('page_title', 'Laporan Tagihan '.$segment->label())

@section('content')
@include('reports._segment-tabs', ['suffix' => 'invoices.index', 'homePermission' => 'reports.view'])
@php
    $statusBadges = [
        'belum_dibayar' => 'bg-rose-50 dark:bg-rose-900/20 text-rose-700 dark:text-rose-400 border-rose-200 dark:border-rose-800/50',
        'sebagian' => 'bg-amber-50 dark:bg-amber-900/20 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-800/50',
        'lunas' => 'bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 border-green-200 dark:border-green-800/50',
        'batal' => 'bg-slate-100 dark:bg-slate-700/50 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-700',
        'tak_tertagih' => 'bg-rose-50 dark:bg-rose-900/20 text-rose-700 dark:text-rose-400 border-rose-200 dark:border-rose-800/50',
    ];
    $statusLabels = [
        'belum_dibayar' => 'Belum Dibayar',
        'sebagian' => 'Sebagian',
        'lunas' => 'Lunas',
        'batal' => 'Batal',
        'tak_tertagih' => 'Tak Tertagih',
    ];
@endphp

<div class="space-y-6">
    <!-- Summary Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
        <!-- Card Total Tagihan -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-5 shadow-sm flex items-center gap-4">
            <div class="h-12 w-12 rounded-full bg-sky-50 dark:bg-sky-900/20 flex items-center justify-center text-sky-600 shrink-0">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 14h6m-6 4h6M5 3h14a2 2 0 012 2v16l-3-2-3 2-3-2-3 2-3-2-3 2V5a2 2 0 012-2z" />
                </svg>
            </div>
            <div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Tagihan</p>
                <h3 class="text-xl font-bold text-slate-900 dark:text-slate-100 mt-0.5">Rp {{ number_format($totalAmountSum, 0, ',', '.') }}</h3>
            </div>
        </div>

        <!-- Card Total Terbayar -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-5 shadow-sm flex items-center gap-4">
            <div class="h-12 w-12 rounded-full bg-green-50 dark:bg-green-900/20 flex items-center justify-center text-green-600 dark:text-green-400 shrink-0">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Terbayar</p>
                <h3 class="text-xl font-bold text-slate-900 dark:text-slate-100 mt-0.5">Rp {{ number_format($totalPaidSum, 0, ',', '.') }}</h3>
            </div>
        </div>

        <!-- Card Total Tunggakan -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-5 shadow-sm flex items-center gap-4">
            <div class="h-12 w-12 rounded-full bg-rose-50 dark:bg-rose-900/20 flex items-center justify-center text-rose-600 dark:text-rose-400 shrink-0">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
            </div>
            <div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Tunggakan</p>
                <h3 class="text-xl font-bold text-slate-900 dark:text-slate-100 mt-0.5">Rp {{ number_format($totalTunggakanSum, 0, ',', '.') }}</h3>
            </div>
        </div>
    </div>

    <!-- Filter Card -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-5 shadow-sm">
        <form method="GET" action="{{ route($segment->routeName('invoices.index')) }}" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                <!-- Filter Region -->
                <div>
                    <label for="pop_id" class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Region</label>
                    <select id="pop_id" name="pop_id" class="w-full rounded-md border-slate-300 dark:border-slate-600 text-sm focus:border-sky-500 focus:ring-sky-500">
                        <option value="">Semua Region Akses</option>
                        @foreach($pops as $pop)
                            <option value="{{ $pop->id }}" @selected((string)$popId === (string)$pop->id)>
                                {{ $pop->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <!-- Filter Periode Tagihan -->
                <div>
                    <label for="billing_period" class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Periode Tagihan</label>
                    <input id="billing_period" type="month" name="billing_period" value="{{ $billingPeriod }}" class="w-full rounded-md border-slate-300 dark:border-slate-600 text-sm focus:border-sky-500 focus:ring-sky-500">
                </div>

                <!-- Filter Status Tagihan -->
                <div>
                    <label for="status" class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Status Tagihan</label>
                    <select id="status" name="status" class="w-full rounded-md border-slate-300 dark:border-slate-600 text-sm focus:border-sky-500 focus:ring-sky-500">
                        <option value="">Semua Status</option>
                        @foreach($allowedStatuses as $item)
                            <option value="{{ $item }}" @selected($status === $item)>
                                {{ $statusLabels[$item] }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <!-- Filter Tanggal Terbit Dari -->
                <div>
                    <label for="start_date" class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Terbit Dari</label>
                    <input id="start_date" type="date" name="start_date" value="{{ $startDate }}" class="w-full rounded-md border-slate-300 dark:border-slate-600 text-sm focus:border-sky-500 focus:ring-sky-500">
                </div>

                <!-- Filter Tanggal Terbit Sampai -->
                <div>
                    <label for="end_date" class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Terbit Sampai</label>
                    <input id="end_date" type="date" name="end_date" value="{{ $endDate }}" class="w-full rounded-md border-slate-300 dark:border-slate-600 text-sm focus:border-sky-500 focus:ring-sky-500">
                </div>
            </div>

            <!-- Additional Filters & Action Buttons -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center pt-4 border-t border-slate-100 dark:border-slate-700/50 gap-4">
                <!-- Toggle Tunggakan -->
                <div class="flex items-center">
                    <input id="show_tunggakan" type="checkbox" name="show_tunggakan" value="1" @checked($showTunggakan) class="h-4 w-4 rounded border-slate-300 dark:border-slate-600 text-sky-600 focus:ring-sky-500">
                    <label for="show_tunggakan" class="ml-2 text-sm font-medium text-slate-700 dark:text-slate-300">Hanya Tampilkan Tunggakan (Piutang: periode sebelum bulan ini)</label>
                </div>

                <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
                    <button type="submit" class="w-full sm:w-auto inline-flex justify-center items-center rounded-md bg-sky-600 dark:bg-sky-500 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-700 transition-colors shadow-sm focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-2">
                        <svg class="mr-2 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                        </svg>
                        Filter Laporan
                    </button>
                    <a href="{{ route($segment->routeName('invoices.index')) }}" class="w-full sm:w-auto inline-flex justify-center items-center rounded-md border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-4 py-2 text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50 dark:hover:bg-slate-800/50 transition-colors shadow-sm focus:outline-none">
                        Reset
                    </a>
                    <a href="{{ route($segment->routeName('invoices.export'), request()->query()) }}" hx-boost="false" class="w-full sm:w-auto inline-flex justify-center items-center rounded-md bg-emerald-600 dark:bg-emerald-500 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 transition-colors shadow-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2">
                        <svg class="mr-2 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                        </svg>
                        Export CSV
                    </a>
                    <a href="{{ route($segment->routeName('invoices.export-xlsx'), request()->query()) }}" hx-boost="false" class="w-full sm:w-auto inline-flex justify-center items-center rounded-md bg-teal-600 dark:bg-teal-500 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-700 transition-colors shadow-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:ring-offset-2">
                        <svg class="mr-2 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                        </svg>
                        Export XLSX
                    </a>
                </div>
            </div>
        </form>
    </div>

    <!-- Data Table Card -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg shadow-sm overflow-hidden">
        <!-- Table Header Info -->
        <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">Rincian Laporan Tagihan</h3>
            <span class="inline-flex items-center rounded-md bg-sky-100 dark:bg-sky-900/40 px-2.5 py-0.5 text-xs font-semibold text-sky-800 dark:text-sky-300">
                Total: {{ $invoices->total() }} Tagihan
            </span>
        </div>

        <!-- Table View -->
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-sm">
                <thead>
                    <tr class="text-left text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-800/50 border-b border-slate-200 dark:border-slate-700">
                        <th class="px-6 py-3">No. Invoice</th>
                        <th class="px-6 py-3">Pelanggan</th>
                        <th class="px-6 py-3">Region</th>
                        <th class="px-6 py-3">Periode</th>
                        <th class="px-6 py-3 text-center">Tanggal</th>
                        <th class="px-6 py-3 text-right">Tagihan</th>
                        <th class="px-6 py-3 text-right">Terbayar</th>
                        <th class="px-6 py-3 text-right">Sisa Tagihan</th>
                        <th class="px-6 py-3 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50 bg-white dark:bg-slate-800">
                    @forelse($invoices as $invoice)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/50 dark:hover:bg-slate-800/50 transition-colors">
                            <td class="px-6 py-4 font-semibold text-slate-800 dark:text-slate-200 whitespace-nowrap">
                                <a href="{{ route('invoices.show', $invoice->id) }}" class="text-sky-600 hover:text-sky-800 dark:hover:text-sky-300 hover:underline">
                                    {{ $invoice->invoice_number }}
                                </a>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($invoice->customer)
                                    <div class="font-bold text-slate-900 dark:text-slate-100">{{ $invoice->customer->full_name }}</div>
                                    <div class="text-xs text-slate-500 dark:text-slate-400">{{ $invoice->customer->customer_code }}</div>
                                @else
                                    <span class="text-slate-400 dark:text-slate-500">-</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-slate-700 dark:text-slate-300 whitespace-nowrap">
                                {{ $invoice->pop->name ?? '-' }}
                            </td>
                            <td class="px-6 py-4 text-slate-700 dark:text-slate-300 whitespace-nowrap">
                                {{ \App\Support\IndonesianDate::periode($invoice->billing_period) }}
                            </td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-400 whitespace-nowrap text-center text-xs">
                                <div>Terbit: {{ $invoice->issue_date ? $invoice->issue_date->format('d/m/Y') : '-' }}</div>
                                <div class="text-slate-400 dark:text-slate-500 mt-0.5">Tempo: {{ $invoice->due_date ? $invoice->due_date->format('d/m/Y') : '-' }}</div>
                            </td>
                            <td class="px-6 py-4 text-right font-medium text-slate-900 dark:text-slate-100 whitespace-nowrap">
                                Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}
                            </td>
                            <td class="px-6 py-4 text-right font-medium text-green-600 dark:text-green-400 whitespace-nowrap">
                                Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}
                            </td>
                            <td class="px-6 py-4 text-right font-bold {{ $invoice->remaining_amount > 0 && $invoice->invoice_status->value !== 'batal' ? 'text-rose-600 dark:text-rose-400' : 'text-slate-500 dark:text-slate-400' }} whitespace-nowrap">
                                Rp {{ number_format($invoice->remaining_amount, 0, ',', '.') }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <div class="flex flex-col items-center gap-1">
                                    <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $statusBadges[$invoice->invoice_status->value] ?? 'bg-slate-50 dark:bg-slate-800/50 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-700' }}">
                                        {{ $statusLabels[$invoice->invoice_status->value] ?? $invoice->invoice_status->label() }}
                                    </span>
                                    {{-- Piutang vs Bulanan berjalan (ADHOC-84 §8.2) — cuma
                                         bermakna untuk tagihan yang masih nunggak. --}}
                                    @if($invoice->remaining_amount > 0)
                                        <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $invoice->isPiutang() ? 'bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-500/20' : 'bg-sky-50 dark:bg-sky-500/10 text-sky-700 dark:text-sky-400 border-sky-200 dark:border-sky-500/20' }}">
                                            {{ $invoice->isPiutang() ? 'Piutang' : 'Bulanan Berjalan' }}
                                        </span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-10 text-center text-slate-500 dark:text-slate-400">
                                <svg class="mx-auto h-12 w-12 text-slate-400 dark:text-slate-500 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                                </svg>
                                Tidak ada data tagihan yang cocok dengan kriteria filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination Footer -->
        @if($invoices->hasPages())
            <div class="px-6 py-4 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50">
                {{ $invoices->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
