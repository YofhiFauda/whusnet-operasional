@extends('layouts.app')

{{-- Ajukan Request dari List — langkah 1: cari pelanggan, lalu ke halaman ajukan miliknya. --}}
@section('title', 'Ajukan Upgrade/Downgrade - Whusnet Operasional')
@section('page_title', 'Ajukan Upgrade/Downgrade')
@section('breadcrumb_parent', 'Request Upgrade/Downgrade')
@section('breadcrumb_parent_url', route('package-change-requests.index'))

@php
    $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
@endphp

@section('content')
<div class="max-w-3xl space-y-5">
    <div>
        <h1 class="text-xl sm:text-2xl font-bold text-text-main tracking-tight">Ajukan Upgrade/Downgrade Paket</h1>
        <p class="text-xs text-text-muted mt-1">Cari pelanggan yang ingin ganti paket, lalu pilih.</p>
    </div>

    <form method="GET" action="{{ route('package-change-requests.pick-customer') }}" class="flex gap-2">
        <input type="search" name="q" value="{{ $q }}" autofocus placeholder="Nama, CID, kode registrasi, atau nomor HP…"
               class="flex-1 px-3 py-2 text-xs border border-border rounded-lg bg-surface text-text-main">
        <button type="submit" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-white bg-sky-600 hover:bg-sky-700 rounded-lg cursor-pointer">Cari</button>
    </form>

    @if($q !== '' && mb_strlen($q) < 2)
    <p class="text-xs text-text-muted">Ketik minimal 2 karakter.</p>
    @elseif($q !== '')
    <div class="bg-surface border border-border rounded-xl shadow-2xs overflow-x-auto">
        <table class="w-full text-xs">
            <thead class="bg-surface-muted/50 text-[10px] uppercase tracking-wider text-text-muted">
                <tr>
                    <th class="px-4 py-3 text-left">Pelanggan</th>
                    <th class="px-4 py-3 text-left">Region</th>
                    <th class="px-4 py-3 text-left">Paket Sekarang</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse($customers as $customer)
                <tr>
                    <td class="px-4 py-3"><span class="font-semibold text-text-main">{{ $customer->full_name }}</span><br><span class="font-mono text-text-muted">{{ $customer->cid ?: $customer->customer_code }}</span></td>
                    <td class="px-4 py-3">{{ $customer->pop?->name }}</td>
                    <td class="px-4 py-3">{{ $customer->customerService->internetPackage?->display_label ?? $customer->customerService->package_name_snapshot }}<br><span class="text-text-muted">{{ $rupiah($customer->customerService->monthly_price) }}/bulan</span></td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        @if(isset($pendingCustomerIds[$customer->id]))
                        <a href="{{ route('package-change-requests.show', $pendingCustomerIds[$customer->id]) }}" class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 hover:underline">Sudah ada request menunggu</a>
                        @else
                        <a href="{{ route('package-change-requests.create', $customer->id) }}" class="px-3 py-1.5 text-[11px] font-bold text-white bg-sky-600 hover:bg-sky-700 rounded-lg">Pilih</a>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="4" class="px-6 py-8 text-center text-text-muted">Tidak ada pelanggan berlayanan yang cocok dengan "{{ $q }}".</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($customers->count() >= 25)
    <p class="text-[11px] text-text-muted">Menampilkan 25 hasil pertama — perjelas kata kunci kalau pelanggan belum terlihat.</p>
    @endif
    @endif
</div>
@endsection
