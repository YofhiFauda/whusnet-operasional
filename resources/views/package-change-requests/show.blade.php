@extends('layouts.app')

{{-- Detail Request Upgrade/Downgrade. Eksekusi/Tolak/Batalkan = aksi lanjutan di
     halaman Detail miliknya sendiri → inline toggle Alpine (pola 3 CLAUDE.md). --}}
@section('title', 'Request Upgrade/Downgrade - Whusnet Operasional')
@section('page_title', 'Request Upgrade/Downgrade')
@section('breadcrumb_parent', 'Request Upgrade/Downgrade')
@section('breadcrumb_parent_url', route('package-change-requests.index'))

@php
    $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $user = auth()->user();
    $canExecute = $user->hasPermission('customers.package_change_requests.approve');
    $canCancel = $user->hasPermission('customers.package_change_requests.cancel');
    $row = fn ($label, $value) => '<div class="flex justify-between gap-4 py-2"><dt class="text-text-muted">'.e($label).'</dt><dd class="font-medium text-text-main text-right">'.e($value).'</dd></div>';
    $cr = $changeRequest;
@endphp

@section('content')
<div class="space-y-6" x-data="{ mode: @js($errors->has('handling_note') || request('aksi') === 'tolak' ? 'reject' : null) }">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-text-main tracking-tight">{{ $cr->directionLabel() }} Paket #{{ $cr->id }}</h1>
            <p class="text-xs text-text-muted mt-1">
                <a href="{{ route('customers.show', $cr->customer) }}" class="hover:underline">{{ $cr->customer->full_name }}</a> · {{ $cr->customer->cid }} · {{ $cr->pop?->name }}
            </p>
        </div>
        <span class="self-start px-2.5 py-1 rounded-md border text-xs font-bold {{ $cr->status->badgeClass() }}">{{ $cr->status->label() }}</span>
    </div>

    @error('request')<div class="text-xs text-rose-700 bg-rose-50 dark:bg-rose-500/10 dark:text-rose-300 border border-rose-200 dark:border-rose-500/20 rounded-lg px-4 py-3">{{ $message }}</div>@enderror

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-surface border border-border rounded-xl shadow-2xs p-6">
                <h2 class="text-xs font-bold text-text-main uppercase tracking-wider mb-3">Data Request</h2>
                <dl class="text-xs divide-y divide-border">
                    {!! $row('Paket lama', ($cr->fromPackage?->display_label ?? '-').' · '.$rupiah($cr->from_monthly_price)) !!}
                    {!! $row('Paket baru', ($cr->toPackage?->display_label ?? '-').' · '.$rupiah($cr->to_monthly_price)) !!}
                    {!! $row('Diajukan oleh', ($cr->requester?->name ?? '-').' · '.$cr->requested_at->format('d/m/Y H:i')) !!}
                    {!! $row('Kategori', $cr->category?->name ?? 'Tanpa Kategori') !!}
                    @if($cr->notes)
                    {!! $row('Catatan CS', $cr->notes) !!}
                    @endif
                    @if($cr->handled_at)
                    {!! $row($cr->status->label().' oleh', ($cr->handler?->name ?? '-').' · '.$cr->handled_at->format('d/m/Y H:i')) !!}
                    @endif
                    @if($cr->handling_note)
                    {!! $row('Alasan', $cr->handling_note) !!}
                    @endif
                </dl>
            </div>

            @if($cr->isPending() && ($canExecute || $canCancel))
            <div class="bg-surface border border-border rounded-xl shadow-2xs p-6 space-y-4">
                <h2 class="text-xs font-bold text-text-main uppercase tracking-wider">Tindak Lanjut</h2>
                <div class="flex flex-wrap gap-2" x-show="mode === null">
                    @if($canExecute)
                    <button type="button" @click="mode = 'execute'" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg cursor-pointer">Eksekusi</button>
                    <button type="button" @click="mode = 'reject'" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/30 cursor-pointer">Tolak</button>
                    @endif
                    @if($canCancel)
                    <button type="button" @click="mode = 'cancel'" class="px-4 py-2 text-xs font-semibold text-text-secondary border border-border rounded-lg cursor-pointer">Batalkan Request</button>
                    @endif
                </div>

                {{-- `no-confirm`: langkah inline ini SUDAH konfirmasinya (hindari dialog dobel). --}}
                @if($canExecute)
                <form x-show="mode === 'execute'" x-cloak action="{{ route('package-change-requests.execute', $cr->id) }}" method="POST" class="space-y-3 no-confirm">
                    @csrf
                    <p class="text-xs text-text-main">Paket pelanggan langsung diganti ke <strong>{{ $cr->toPackage?->display_label }}</strong> dan tagihan dihitung sesuai rincian di samping.</p>
                    <div class="flex gap-2">
                        <button type="submit" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg cursor-pointer">Ya, Eksekusi</button>
                        <button type="button" @click="mode = null" class="px-4 py-2 text-xs font-semibold text-text-secondary border border-border rounded-lg cursor-pointer">Batal</button>
                    </div>
                </form>

                <form x-show="mode === 'reject'" x-cloak action="{{ route('package-change-requests.reject', $cr->id) }}" method="POST" class="space-y-3 no-confirm">
                    @csrf
                    <label for="handling_note" class="block text-[10px] font-bold text-text-muted uppercase tracking-wider">Alasan penolakan</label>
                    <textarea name="handling_note" id="handling_note" rows="3" required class="w-full px-3 py-2 border border-border rounded-lg text-xs bg-surface text-text-main" placeholder="Mis. kapasitas ODP tidak cukup untuk paket ini">{{ old('handling_note') }}</textarea>
                    @error('handling_note')<p class="text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    <div class="flex gap-2">
                        <button type="submit" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-white bg-rose-600 hover:bg-rose-700 rounded-lg cursor-pointer">Tolak Request</button>
                        <button type="button" @click="mode = null" class="px-4 py-2 text-xs font-semibold text-text-secondary border border-border rounded-lg cursor-pointer">Batal</button>
                    </div>
                </form>
                @endif

                @if($canCancel)
                <form x-show="mode === 'cancel'" x-cloak action="{{ route('package-change-requests.cancel', $cr->id) }}" method="POST" class="space-y-3 no-confirm">
                    @csrf
                    <label for="cancel_note" class="block text-[10px] font-bold text-text-muted uppercase tracking-wider">Alasan pembatalan (opsional)</label>
                    <textarea name="handling_note" id="cancel_note" rows="2" class="w-full px-3 py-2 border border-border rounded-lg text-xs bg-surface text-text-main" placeholder="Mis. pelanggan berubah pikiran"></textarea>
                    <div class="flex gap-2">
                        <button type="submit" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-white bg-slate-600 hover:bg-slate-700 rounded-lg cursor-pointer">Ya, Batalkan</button>
                        <button type="button" @click="mode = null" class="px-4 py-2 text-xs font-semibold text-text-secondary border border-border rounded-lg cursor-pointer">Kembali</button>
                    </div>
                </form>
                @endif
            </div>
            @endif
        </div>

        <div class="space-y-6">
            <div class="bg-surface border border-border rounded-xl shadow-2xs p-6">
                <h2 class="text-xs font-bold text-text-main uppercase tracking-wider mb-3">Rincian Tagihan</h2>
                @if(! $cr->isPending())
                    @if($cr->packageChange)
                    <dl class="text-xs divide-y divide-border">
                        {{-- Baris periode di muka (ADHOC-346) = tagihan bulan berjalan belum terbit saat dieksekusi. --}}
                        {!! $row($cr->packageChange->is_advance_period ? 'Periode (tagihan bulan depan)' : 'Periode', $cr->packageChange->billing_period) !!}
                        {!! $row('Berlaku mulai', $cr->packageChange->effective_date?->format('d/m/Y') ?? '-') !!}
                        {!! $row('Total paket periode ini', $rupiah($cr->packageChange->total_recomputed)) !!}
                    </dl>
                    @else
                    <p class="text-xs text-text-muted">{{ $cr->status === \App\Enums\PackageChangeRequestStatus::DIEKSEKUSI ? 'Tagihan periode ini belum terbit saat dieksekusi — harga baru berlaku penuh mulai tagihan berikutnya.' : 'Paket tidak berubah.' }}</p>
                    @endif
                @elseif($previewError)
                    <p class="text-xs text-rose-700 dark:text-rose-300">{{ $previewError }}</p>
                @elseif($preview && ! $preview['has_current_invoice'])
                    <p class="text-xs text-text-muted">Tagihan periode {{ \App\Support\IndonesianDate::periode($preview['billing_period']) }} belum terbit — harga baru berlaku penuh mulai tagihan berikutnya.</p>
                    @include('package-change-requests.partials._advance_periods', ['preview' => $preview, 'row' => $row, 'rupiah' => $rupiah])
                @elseif($preview)
                    <p class="text-[11px] text-text-muted mb-2">Jika dieksekusi hari ini · {{ $preview['invoice_number'] }} ({{ $preview['days_in_period'] }} hari)</p>
                    <dl class="text-xs divide-y divide-border">
                        @foreach($preview['segments'] as $segment)
                        {!! $row($segment['package_name'].' × '.$segment['days'].' hari', $rupiah($segment['amount'])) !!}
                        @endforeach
                        {!! $row('Total biaya paket periode ini', $rupiah($preview['subtotal_paket'])) !!}
                        @if($preview['paket_sudah_dibayar'] !== null)
                        {!! $row('Sudah dibayar untuk paket', $rupiah($preview['paket_sudah_dibayar'])) !!}
                        @endif
                        @if(($preview['sisa_tagih'] ?? 0) > 0)
                        {!! $row($preview['is_prepaid'] ? 'Selisih upgrade (tagihan baru)' : 'Sisa tagihan', $rupiah($preview['sisa_tagih'])) !!}
                        @endif
                        @if(($preview['deposit_baru'] ?? 0) > 0)
                        {!! $row('Kelebihan → jadi deposit', $rupiah($preview['deposit_baru'])) !!}
                        @endif
                    </dl>
                    @include('package-change-requests.partials._advance_periods', ['preview' => $preview, 'row' => $row, 'rupiah' => $rupiah])
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
