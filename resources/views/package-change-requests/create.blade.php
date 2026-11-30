@extends('layouts.app')

{{-- Ajukan Upgrade/Downgrade — halaman create tersendiri (mutasi data, pola 2 CLAUDE.md). --}}
@section('title', 'Ajukan Upgrade/Downgrade - Whusnet Operasional')
@section('page_title', 'Ajukan Upgrade/Downgrade')
@section('breadcrumb_parent', $customer->full_name)
@section('breadcrumb_parent_url', route('customers.show', $customer))

@php
    $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $service = $customer->customerService;
    $currentPrice = (float) $service->monthly_price;
@endphp

@section('content')
<div class="max-w-2xl space-y-5">
    <div>
        <h1 class="text-xl sm:text-2xl font-bold text-text-main tracking-tight">Ajukan Upgrade/Downgrade Paket</h1>
        <p class="text-xs text-text-muted mt-1">{{ $customer->full_name }} · {{ $customer->cid }}</p>
    </div>

    @if($pending)
    <div class="text-xs text-amber-800 bg-amber-50 dark:bg-amber-500/10 dark:text-amber-300 border border-amber-200 dark:border-amber-500/20 rounded-lg px-4 py-3">
        Pelanggan ini masih punya request yang menunggu eksekusi NOC.
        <a href="{{ route('package-change-requests.show', $pending->id) }}" class="font-semibold underline">Lihat request</a>
    </div>
    @else
    <form action="{{ route('package-change-requests.store', $customer->id) }}" method="POST" class="bg-surface border border-border rounded-xl shadow-2xs p-6 space-y-4"
          x-data="{ selected: @js((string) old('internet_package_id', '')), prices: @js($packages->pluck('monthly_price', 'id')->map(fn ($p) => (float) $p)) }">
        @csrf
        <div>
            <span class="block text-[10px] font-bold text-text-muted uppercase tracking-wider">Paket sekarang</span>
            <p class="text-sm font-semibold text-text-main mt-1">{{ $service->internetPackage?->display_label ?? $service->package_name_snapshot }} — {{ $rupiah($currentPrice) }}/bulan</p>
        </div>

        <div>
            <label for="internet_package_id" class="block text-[10px] font-bold text-text-muted uppercase tracking-wider">Paket baru</label>
            <select name="internet_package_id" id="internet_package_id" required x-model="selected" class="mt-1 w-full text-xs px-3 py-2 border border-border rounded-lg bg-surface text-text-main">
                <option value="">Pilih paket baru…</option>
                @foreach($packages as $package)
                <option value="{{ $package->id }}">{{ $package->display_label }} — {{ $package->download_speed_mbps }}/{{ $package->upload_speed_mbps }} Mbps — {{ $rupiah($package->monthly_price) }}</option>
                @endforeach
            </select>
            @error('internet_package_id')<p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>@enderror
            <p x-show="selected" x-cloak class="text-[11px] mt-1 font-semibold"
               :class="prices[selected] > {{ $currentPrice }} ? 'text-sky-600 dark:text-sky-400' : 'text-violet-600 dark:text-violet-400'"
               x-text="prices[selected] > {{ $currentPrice }} ? 'Upgrade' : 'Downgrade'"></p>
        </div>

        <div>
            <label for="category_id" class="block text-[10px] font-bold text-text-muted uppercase tracking-wider">Kategori</label>
            <select name="category_id" id="category_id" required class="mt-1 w-full text-xs px-3 py-2 border border-border rounded-lg bg-surface text-text-main">
                <option value="">Pilih kategori…</option>
                @foreach(\App\Models\PackageChangeCategory::query()->active()->ordered()->get(['id', 'name']) as $category)
                <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            @error('category_id')<p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="notes" class="block text-[10px] font-bold text-text-muted uppercase tracking-wider">Catatan untuk NOC (opsional)</label>
            <textarea name="notes" id="notes" rows="3" class="mt-1 w-full px-3 py-2 border border-border rounded-lg text-xs bg-surface text-text-main" placeholder="Mis. permintaan pelanggan via WhatsApp">{{ old('notes') }}</textarea>
            @error('notes')<p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>@enderror
        </div>

        <p class="text-[11px] text-text-muted">Paket belum berubah saat diajukan. Saat NOC mengeksekusi, paket baru berlaku mulai besoknya dan tagihan periode ini dihitung ulang prorata (selisih upgrade = Tagihan "Upgrade Paket", kelebihan downgrade = deposit).</p>

        <div class="flex gap-2">
            <button type="submit" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-white bg-sky-600 hover:bg-sky-700 rounded-lg cursor-pointer">Ajukan Request</button>
            <a href="{{ route('customers.show', $customer) }}" class="px-4 py-2 text-xs font-semibold text-text-secondary border border-border rounded-lg">Batal</a>
        </div>
    </form>
    @endif
</div>
@endsection
