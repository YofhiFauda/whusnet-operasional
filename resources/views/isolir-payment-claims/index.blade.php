@extends('layouts.app')

{{-- Antrean verifikasi Klaim Bayar NOC (docs/superpowers/specs/2026-11-30-klaim-bayar-noc-isolir-design.md). --}}
@section('title', 'Verifikasi Bayar NOC - Whusnet Operasional')
@section('page_title', 'Verifikasi Bayar NOC')

@php
    $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $filters = ['menunggu_verifikasi' => 'Menunggu', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan', 'semua' => 'Semua'];
    $canApprove = auth()->user()->hasPermission('customers.isolir_payment_claims.approve');
    // Gaya item menu Aksi — sama dengan customers/isolir-queue/_row-actions.
    $item = fn (string $tone) => 'w-full text-left px-3.5 py-2 text-xs font-semibold flex items-center gap-2.5 transition-colors cursor-pointer '.match ($tone) {
        'emerald' => 'text-emerald-600 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/40',
        'rose' => 'text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40',
        default => 'text-sky-600 dark:text-sky-400 hover:bg-sky-50 dark:hover:bg-sky-950/40',
    };
    $icon = fn (string $path) => '<svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="'.$path.'"/></svg>';
@endphp

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-xl sm:text-2xl font-bold text-text-main tracking-tight">Verifikasi Bayar NOC</h1>
        <p class="text-xs text-text-muted mt-1">Pembayaran pelanggan isolir yang diterima NOC di luar jam kerja admin. Uangnya baru sah setelah disetujui.
            <span class="font-semibold text-amber-600 dark:text-amber-400">{{ $pendingCount }} menunggu verifikasi.</span></p>
    </div>

    {{-- Approve dari baris yang gagal (mis. klaim sudah diproses orang lain)
         kembali ke list ini lewat back()->withErrors(). --}}
    @foreach(['claim', 'amount', 'payment_date', 'use_balance_amount'] as $field)
        @error($field)<div class="text-xs text-rose-700 bg-rose-50 dark:bg-rose-500/10 dark:text-rose-300 border border-rose-200 dark:border-rose-500/20 rounded-lg px-4 py-3">{{ $message }}</div>@enderror
    @endforeach

    <div class="flex gap-1 border-b border-border overflow-x-auto">
        @foreach($filters as $key => $label)
        <a href="{{ route('isolir-payment-claims.index', ['status' => $key]) }}"
           class="px-4 py-2.5 text-xs font-semibold border-b-2 whitespace-nowrap {{ $status === $key ? 'border-amber-500 text-amber-600 dark:text-amber-400' : 'border-transparent text-text-muted hover:text-text-main' }}">
            {{ $label }}
        </a>
        @endforeach
    </div>

    <div class="bg-surface border border-border rounded-xl shadow-2xs overflow-x-auto">
        <table class="w-full text-xs">
            <thead class="bg-surface-muted/50 text-[10px] uppercase tracking-wider text-text-muted">
                <tr>
                    <th class="px-4 py-3 text-left">Diterima</th>
                    <th class="px-4 py-3 text-left">Pelanggan</th>
                    <th class="px-4 py-3 text-left">Region</th>
                    <th class="px-4 py-3 text-right">Nominal</th>
                    <th class="px-4 py-3 text-left">Metode</th>
                    <th class="px-4 py-3 text-left">NOC</th>
                    <th class="px-4 py-3 text-left">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse($claims as $claim)
                <tr>
                    <td class="px-4 py-3 font-mono whitespace-nowrap">{{ $claim->received_at->format('d/m/Y H:i') }}</td>
                    <td class="px-4 py-3"><span class="font-semibold text-text-main">{{ $claim->customer?->full_name }}</span><br><span class="font-mono text-text-muted">{{ $claim->customer?->cid }}</span></td>
                    <td class="px-4 py-3">{{ $claim->pop?->name }}</td>
                    <td class="px-4 py-3 text-right font-mono font-semibold">{{ $rupiah($claim->amount) }}</td>
                    <td class="px-4 py-3">{{ $claim->payment_method->label() }}</td>
                    <td class="px-4 py-3">{{ $claim->claimer?->name }}</td>
                    <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-md border text-[10px] font-bold {{ $claim->status->badgeClass() }}">{{ $claim->status->label() }}</span></td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        {{-- Menu Aksi ▾ (konsep Worksheet NOC, 2026-11-30). --}}
                        <x-row-action-menu>
                            <div class="py-1">
                                <a href="{{ route('isolir-payment-claims.show', $claim->id) }}" role="menuitem" class="{{ $item('sky') }}">
                                    {!! $icon('M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z') !!}
                                    <span>Detail & Bukti</span>
                                </a>
                            </div>
                            @if($canApprove && $claim->isPending())
                            <div class="py-1">
                                {{-- Setujui langsung dari baris: dialog konfirmasi global
                                     (data-confirm) memuat nominal + NOC penerima. --}}
                                <form action="{{ route('isolir-payment-claims.approve', $claim->id) }}" method="POST"
                                      data-confirm="Setujui pembayaran {{ $rupiah($claim->amount) }} ({{ $claim->payment_method->label() }}) dari {{ $claim->customer?->full_name }} yang diterima {{ $claim->claimer?->name }}? Pembayaran dicatat sah dan tagihan dilunasi.">
                                    @csrf
                                    <input type="hidden" name="kembali" value="index">
                                    <button type="submit" role="menuitem" class="{{ $item('emerald') }}">
                                        {!! $icon('M5 13l4 4L19 7') !!}
                                        <span>Setujui</span>
                                    </button>
                                </form>
                                {{-- Tolak butuh alasan + idealnya lihat bukti dulu → buka
                                     Detail dengan form tolak langsung terbuka (bukan modal di
                                     atas list: gagal validasi harus kembali ke form-nya). --}}
                                <a href="{{ route('isolir-payment-claims.show', ['claim' => $claim->id, 'aksi' => 'tolak']) }}" role="menuitem" class="{{ $item('rose') }}">
                                    {!! $icon('M6 18L18 6M6 6l12 12') !!}
                                    <span>Tolak</span>
                                </a>
                            </div>
                            @endif
                        </x-row-action-menu>
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="px-6 py-8 text-center text-text-muted">Tidak ada klaim.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $claims->links() }}
</div>
@endsection
