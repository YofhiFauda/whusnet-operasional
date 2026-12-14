@extends('layouts.app')

{{-- List Request Upgrade/Downgrade paket — CS mengajukan, NOC eksekusi dari sini. --}}
@section('title', 'Request Upgrade/Downgrade - Whusnet Operasional')
@section('page_title', 'Request Upgrade/Downgrade')

@php
    $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $filters = ['menunggu' => 'Menunggu', 'dieksekusi' => 'Dieksekusi', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan', 'semua' => 'Semua'];
    $canExecute = auth()->user()->hasPermission('customers.package_change_requests.approve');
    $item = fn (string $tone) => 'w-full text-left px-3.5 py-2 text-xs font-semibold flex items-center gap-2.5 transition-colors cursor-pointer '.match ($tone) {
        'emerald' => 'text-emerald-600 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/40',
        'rose' => 'text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40',
        default => 'text-sky-600 dark:text-sky-400 hover:bg-sky-50 dark:hover:bg-sky-950/40',
    };
    $icon = fn (string $path) => '<svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="'.$path.'"/></svg>';
@endphp

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-text-main tracking-tight">Request Upgrade/Downgrade Paket</h1>
            <p class="text-xs text-text-muted mt-1">Diajukan CS. Paket & tagihan baru berubah saat NOC mengeksekusi.
                <span class="font-semibold text-amber-600 dark:text-amber-400">{{ $pendingCount }} menunggu eksekusi.</span></p>
        </div>
        @if(auth()->user()->hasPermission('customers.package_change_requests.create'))
        <a href="{{ route('package-change-requests.pick-customer') }}" class="self-start sm:self-auto px-4 py-2 text-xs font-bold uppercase tracking-wider text-white bg-sky-600 hover:bg-sky-700 rounded-lg whitespace-nowrap">+ Ajukan Request</a>
        @endif
    </div>

    {{-- Eksekusi dari baris yang gagal (mis. upgrade diblok tunggakan) kembali ke sini. --}}
    @error('request')<div class="text-xs text-rose-700 bg-rose-50 dark:bg-rose-500/10 dark:text-rose-300 border border-rose-200 dark:border-rose-500/20 rounded-lg px-4 py-3">{{ $message }}</div>@enderror

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3 border-b border-border">
        <div class="flex gap-1 overflow-x-auto">
            @foreach($filters as $key => $label)
            <a href="{{ route('package-change-requests.index', ['status' => $key, 'q' => $q ?: null]) }}"
               class="px-4 py-2.5 text-xs font-semibold border-b-2 whitespace-nowrap {{ $status === $key ? 'border-amber-500 text-amber-600 dark:text-amber-400' : 'border-transparent text-text-muted hover:text-text-main' }}">
                {{ $label }}
            </a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('package-change-requests.index') }}" class="pb-2">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="search" name="q" value="{{ $q }}" placeholder="Cari nama / CID…" class="w-full sm:w-56 px-3 py-1.5 text-xs border border-border rounded-lg bg-surface text-text-main">
        </form>
    </div>

    <div class="bg-surface border border-border rounded-xl shadow-2xs overflow-x-auto">
        <table class="w-full text-xs">
            <thead class="bg-surface-muted/50 text-[10px] uppercase tracking-wider text-text-muted">
                <tr>
                    <th class="px-4 py-3 text-left">Diajukan</th>
                    <th class="px-4 py-3 text-left">Pelanggan</th>
                    <th class="px-4 py-3 text-left">Region</th>
                    <th class="px-4 py-3 text-left">Jenis</th>
                    <th class="px-4 py-3 text-left">Paket Lama → Baru</th>
                    <th class="px-4 py-3 text-left">CS</th>
                    <th class="px-4 py-3 text-left">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse($requests as $changeRequest)
                <tr>
                    <td class="px-4 py-3 font-mono whitespace-nowrap">{{ $changeRequest->requested_at->format('d/m/Y H:i') }}</td>
                    <td class="px-4 py-3"><span class="font-semibold text-text-main">{{ $changeRequest->customer?->full_name }}</span><br><span class="font-mono text-text-muted">{{ $changeRequest->customer?->cid }}</span></td>
                    <td class="px-4 py-3">{{ $changeRequest->pop?->name }}</td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold {{ $changeRequest->isUpgrade() ? 'bg-sky-50 text-sky-700 dark:bg-sky-950/30 dark:text-sky-300' : 'bg-violet-50 text-violet-700 dark:bg-violet-950/30 dark:text-violet-300' }}">{{ $changeRequest->directionLabel() }}</span>
                    </td>
                    <td class="px-4 py-3">
                        <span class="text-text-muted">{{ $changeRequest->fromPackage?->display_label ?? '-' }} ({{ $rupiah($changeRequest->from_monthly_price) }})</span><br>
                        <span class="font-semibold text-text-main">→ {{ $changeRequest->toPackage?->display_label }} ({{ $rupiah($changeRequest->to_monthly_price) }})</span>
                    </td>
                    <td class="px-4 py-3">{{ $changeRequest->requester?->name }}</td>
                    <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-md border text-[10px] font-bold {{ $changeRequest->status->badgeClass() }}">{{ $changeRequest->status->label() }}</span></td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        <x-row-action-menu>
                            <div class="py-1">
                                <a href="{{ route('package-change-requests.show', $changeRequest->id) }}" role="menuitem" class="{{ $item('sky') }}">
                                    {!! $icon('M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z') !!}
                                    <span>Detail & Rincian Tagihan</span>
                                </a>
                            </div>
                            @if($canExecute && $changeRequest->isPending())
                            <div class="py-1">
                                <form action="{{ route('package-change-requests.execute', $changeRequest->id) }}" method="POST"
                                      data-confirm="Eksekusi {{ $changeRequest->directionLabel() }} {{ $changeRequest->customer?->full_name }} ke {{ $changeRequest->toPackage?->display_label }}? Paket langsung berubah dan tagihan periode ini dihitung ulang.">
                                    @csrf
                                    <input type="hidden" name="kembali" value="index">
                                    <button type="submit" role="menuitem" class="{{ $item('emerald') }}">
                                        {!! $icon('M5 13l4 4L19 7') !!}
                                        <span>Eksekusi</span>
                                    </button>
                                </form>
                                {{-- Tolak butuh alasan → buka Detail dengan form tolak terbuka. --}}
                                <a href="{{ route('package-change-requests.show', ['packageChangeRequest' => $changeRequest->id, 'aksi' => 'tolak']) }}" role="menuitem" class="{{ $item('rose') }}">
                                    {!! $icon('M6 18L18 6M6 6l12 12') !!}
                                    <span>Tolak</span>
                                </a>
                            </div>
                            @endif
                        </x-row-action-menu>
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="px-6 py-8 text-center text-text-muted">Tidak ada request.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $requests->links() }}
</div>
@endsection
