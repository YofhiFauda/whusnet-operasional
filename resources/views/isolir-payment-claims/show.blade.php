@extends('layouts.app')

{{-- Detail Klaim Bayar NOC. Approve/Tolak = aksi lanjutan di halaman Detail
     miliknya sendiri → inline toggle Alpine (pola 3 CLAUDE.md), bukan modal. --}}
@section('title', 'Klaim Bayar NOC - Whusnet Operasional')
@section('page_title', 'Klaim Bayar NOC')
@section('breadcrumb_parent', 'Verifikasi Bayar NOC')
@section('breadcrumb_parent_url', route('isolir-payment-claims.index'))

@php
    $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $canApprove = auth()->user()->hasPermission('customers.isolir_payment_claims.approve');
    $row = fn ($label, $value) => '<div class="flex justify-between gap-4 py-2"><dt class="text-text-muted">'.e($label).'</dt><dd class="font-medium text-text-main text-right">'.e($value).'</dd></div>';
@endphp

@section('content')
{{-- `?aksi=tolak` — shortcut "Tolak" dari list membuka form tolak langsung. --}}
<div class="space-y-6" x-data="{ mode: @js($errors->has('rejection_reason') || request('aksi') === 'tolak' ? 'reject' : null) }">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-text-main tracking-tight">Klaim Bayar NOC #{{ $claim->id }}</h1>
            <p class="text-xs text-text-muted mt-1">{{ $claim->customer->full_name }} · {{ $claim->customer->cid }} · Kasus {{ $claim->isolationCase->case_number }}</p>
        </div>
        <span class="self-start px-2.5 py-1 rounded-md border text-xs font-bold {{ $claim->status->badgeClass() }}">{{ $claim->status->label() }}</span>
    </div>

    @if($errors->has('claim'))
    <div class="text-xs text-rose-700 bg-rose-50 dark:bg-rose-500/10 dark:text-rose-300 border border-rose-200 dark:border-rose-500/20 rounded-lg px-4 py-3">{{ $errors->first('claim') }}</div>
    @endif
    @foreach(['amount', 'payment_date', 'use_balance_amount'] as $field)
        @error($field)<div class="text-xs text-rose-700 bg-rose-50 dark:bg-rose-500/10 dark:text-rose-300 border border-rose-200 dark:border-rose-500/20 rounded-lg px-4 py-3">{{ $message }}</div>@enderror
    @endforeach

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-surface border border-border rounded-xl shadow-2xs p-6">
                <h2 class="text-xs font-bold text-text-main uppercase tracking-wider mb-3">Data Klaim</h2>
                <dl class="text-xs divide-y divide-border">
                    {!! $row('Nominal', $rupiah($claim->amount)) !!}
                    {!! $row('Metode', $claim->payment_method->label()) !!}
                    @if($claim->bankAccount)
                    {!! $row('Rekening tujuan', $claim->bankAccount->bank_name.' · '.$claim->bankAccount->account_number) !!}
                    @endif
                    @if($claim->sender_name)
                    {!! $row('Nama pengirim', $claim->sender_name) !!}
                    @endif
                    {!! $row('Waktu diterima', $claim->received_at->format('d/m/Y H:i')) !!}
                    {!! $row('Dicatat oleh', ($claim->claimer?->name ?? '-').' · '.$claim->claimed_at->format('d/m/Y H:i')) !!}
                    @if($claim->verified_at)
                    {!! $row('Diverifikasi oleh', ($claim->verifier?->name ?? '-').' · '.$claim->verified_at->format('d/m/Y H:i')) !!}
                    @endif
                    @if($claim->rejection_reason)
                    {!! $row('Alasan ditolak', $claim->rejection_reason) !!}
                    @endif
                    @if($claim->notes)
                    {!! $row('Catatan NOC', $claim->notes) !!}
                    @endif
                </dl>
                @if($claim->proof_path)
                <a href="{{ route('isolir-payment-claims.proof', $claim->id) }}" target="_blank" class="inline-block mt-4 px-3 py-1.5 text-xs font-semibold text-sky-600 dark:text-sky-400 border border-sky-200 dark:border-sky-800 rounded-lg hover:bg-sky-50 dark:hover:bg-sky-950/30">Lihat Bukti</a>
                @endif
            </div>

            @if($canApprove && $claim->isPending())
            <div class="bg-surface border border-border rounded-xl shadow-2xs p-6 space-y-4">
                <h2 class="text-xs font-bold text-text-main uppercase tracking-wider">Verifikasi</h2>
                <p class="text-xs text-text-muted">Cocokkan dengan mutasi rekening / uang tunai yang diserahkan NOC sebelum memutuskan.</p>
                <div class="flex flex-wrap gap-2" x-show="mode === null">
                    <button type="button" @click="mode = 'approve'" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg cursor-pointer">Setujui</button>
                    <button type="button" @click="mode = 'reject'" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/30 cursor-pointer">Tolak</button>
                </div>

                {{-- `no-confirm`: langkah inline "Ya, Setujui"/"Tolak Klaim" ini
                     SUDAH konfirmasinya — tanpa itu dialog global muncul lagi
                     (konfirmasi dobel). Tanpa flag `submitting` Alpine (bug
                     tombol mati setelah Batal, 2026-11-30); approve/tolak kedua
                     ditolak server ("sudah diproses"). --}}
                <form x-show="mode === 'approve'" x-cloak action="{{ route('isolir-payment-claims.approve', $claim->id) }}" method="POST" class="space-y-3 no-confirm">
                    @csrf
                    <p class="text-xs text-text-main">Pembayaran {{ $rupiah($claim->amount) }} akan dicatat <strong>sah</strong> dan tagihan di samping dilunasi.</p>
                    <div class="flex gap-2">
                        <button type="submit" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg cursor-pointer">Ya, Setujui</button>
                        <button type="button" @click="mode = null" class="px-4 py-2 text-xs font-semibold text-text-secondary border border-border rounded-lg cursor-pointer">Batal</button>
                    </div>
                </form>

                <form x-show="mode === 'reject'" x-cloak action="{{ route('isolir-payment-claims.reject', $claim->id) }}" method="POST" class="space-y-3 no-confirm">
                    @csrf
                    <label for="rejection_reason" class="block text-[10px] font-bold text-text-muted uppercase tracking-wider">Alasan penolakan</label>
                    <textarea name="rejection_reason" id="rejection_reason" rows="3" required class="w-full px-3 py-2 border border-border rounded-lg text-xs bg-surface text-text-main" placeholder="Mis. transfer tidak ada di mutasi rekening">{{ old('rejection_reason') }}</textarea>
                    @error('rejection_reason')<p class="text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    <p class="text-xs text-rose-700 dark:text-rose-300">Tagihan tetap terbuka dan pelanggan masuk antrean <strong>Siap Isolir</strong> NOC.</p>
                    <div class="flex gap-2">
                        <button type="submit" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-white bg-rose-600 hover:bg-rose-700 rounded-lg cursor-pointer">Tolak Klaim</button>
                        <button type="button" @click="mode = null" class="px-4 py-2 text-xs font-semibold text-text-secondary border border-border rounded-lg cursor-pointer">Batal</button>
                    </div>
                </form>
            </div>
            @endif
        </div>

        <div class="space-y-6">
            <div class="bg-surface border border-border rounded-xl shadow-2xs overflow-hidden">
                <div class="px-6 py-4 border-b border-border bg-surface-muted/30">
                    <h2 class="text-xs font-bold text-text-main uppercase tracking-wider">Tagihan Klaim</h2>
                </div>
                <ul class="divide-y divide-border">
                    @foreach($invoices as $invoice)
                    <li class="px-6 py-3 flex items-center justify-between text-xs">
                        <span><span class="font-mono">{{ $invoice->invoice_number }}</span><br><span class="text-text-muted">{{ \App\Support\IndonesianDate::periode($invoice->billing_period) }} · {{ $invoice->invoice_status->label() }}</span></span>
                        <span class="font-mono">sisa {{ $rupiah($invoice->remaining_amount) }}</span>
                    </li>
                    @endforeach
                </ul>
            </div>

            <div class="bg-surface border border-border rounded-xl shadow-2xs p-6">
                <h2 class="text-xs font-bold text-text-main uppercase tracking-wider mb-3">Timeline Kasus</h2>
                <ol class="space-y-3 text-xs">
                    @foreach($claim->isolationCase->events->take(10) as $event)
                    <li>
                        <p class="font-semibold text-text-main">{{ $event->event_type->label() }}</p>
                        <p class="text-text-muted">{{ $event->occurred_at?->format('d/m/Y H:i') }} · {{ $event->actor?->name ?? 'Sistem' }}</p>
                        @if($event->description)<p class="text-text-secondary">{{ $event->description }}</p>@endif
                    </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </div>
</div>
@endsection
