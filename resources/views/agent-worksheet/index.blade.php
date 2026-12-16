@extends('layouts.app')

@section('title', 'Worksheet Agent - Whusnet Operasional')
@section('page_title', 'Worksheet Agent')

@section('content')
    @include('partials.collector-realtime', ['channels' => $activityChannels, 'audiens' => 'admin'])

<div class="space-y-4 max-w-full pb-16" id="live-content">
    <div class="space-y-1">
        <h1 class="text-lg sm:text-xl font-bold text-text-main tracking-tight leading-tight">Worksheet Agent</h1>
        <p class="text-xs text-text-muted leading-normal">
            @if ($isKolektor)
                Bagi pelanggan Anda ke agent, pantau uang yang mereka pegang, dan hitung setoran mereka.
            @else
                Semua agent penagih dalam region Anda, beserta kolektor induk, uang yang mereka pegang, dan setoran yang menunggu dihitung induknya.
            @endif
        </p>
    </div>

    {{-- Pesan sukses tampil sebagai toast global (components/toast). --}}

    <div class="bg-surface border border-border rounded-lg overflow-hidden shadow-xs">
        <div class="p-3.5 border-b border-border bg-surface-muted/30 flex items-center justify-between gap-3">
            <h3 class="text-xs font-semibold text-text-main uppercase tracking-wider">{{ $isKolektor ? 'Agent Saya' : 'Daftar Agent' }} ({{ $agents->count() }})</h3>
            @if ($isKolektor)
                <span class="text-[11px] text-text-muted">Pelanggan belum dibagikan: <strong class="text-text-main">{{ $unassignedCount }}</strong></span>
            @endif
        </div>

        <div class="divide-y divide-border">
            @forelse ($agents as $row)
                <a href="{{ $row['new_deposits'] > 0 ? route('agent-worksheet.show', ['agent' => $row['user']->id, 'tab' => 'setoran']) : route('agent-worksheet.show', $row['user']->id) }}"
                   class="p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 hover:bg-surface-muted/40 transition-colors">
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <span class="text-sm font-semibold text-text-main truncate">{{ $row['user']->name }}</span>
                            @include('partials.new-deposit-badge', ['count' => $row['new_deposits']])
                        </div>
                        <div class="text-[11px] text-text-muted">
                            {{ $row['customers'] }} pelanggan
                            @unless ($isKolektor)
                                · induk: <span class="text-text-main">{{ $row['parent']?->name ?? '-' }}</span>
                            @endunless
                        </div>
                        @if ($row['pending'] > 0)
                            <span class="inline-flex mt-1 px-1.5 py-0.5 text-[10px] font-semibold rounded border bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800">{{ $row['pending'] }} setoran menunggu dihitung</span>
                        @endif
                    </div>
                    <div class="flex items-center gap-4 text-xs">
                        <div class="text-right">
                            <div class="text-text-muted">Saldo belum disetor</div>
                            <div class="font-semibold text-text-main">Rp{{ number_format($row['balance'], 0, ',', '.') }}</div>
                        </div>
                        <div class="text-right">
                            <div class="text-text-muted">Kurang setor</div>
                            <div class="font-semibold {{ $row['shortfall'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-text-main' }}">Rp{{ number_format($row['shortfall'], 0, ',', '.') }}</div>
                        </div>
                    </div>
                </a>
            @empty
                <div class="p-8 text-center text-xs text-text-muted">
                    @if ($isKolektor)
                        Anda belum punya agent. Minta admin membuat akun agent dengan Anda sebagai kolektor induk.
                    @else
                        Belum ada agent di region Anda. Buat user ber-role Agent dan pilih kolektor induknya di menu Users.
                    @endif
                </div>
            @endforelse
        </div>
    </div>
</div>
@endsection
