@extends('layouts.app')

@section('title', 'Kabel '.$cable->code.' - Whusnet Operasional')
@section('page_title', 'Detail Kabel')

@section('content')
@php
    $meters = \App\Models\InfrastructureCable::meters(...);
    $manualTargets = $cable->status->manualTargets();
@endphp
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <a href="{{ route('network.cables.index') }}" class="text-xs font-bold text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200">← Kembali ke Master Kabel</a>
    @can('network_cables.update')
        <a href="{{ route('network.cables.edit', $cable) }}" class="px-4 py-2 rounded-md text-sm font-semibold border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800">Ubah data kabel</a>
    @endcan
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 space-y-6">
        <section class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wide">Kabel</p>
                    <h2 class="font-mono text-lg font-bold text-slate-800 dark:text-slate-100">{{ $cable->code }}</h2>
                </div>
                <span class="inline-flex px-2.5 py-1 text-xs font-semibold rounded-full {{ $cable->status->badgeClass() }}">{{ $cable->status->label() }}</span>
            </div>

            {{-- Kalimat utama yang diminta user: "dari A ke B pakai kabel X sepanjang N meter". --}}
            <p class="mt-4 text-sm text-slate-700 dark:text-slate-200">
                Dari <a href="{{ route('network.nodes.show', $cable->endA) }}" class="font-semibold text-sky-700 dark:text-sky-400 hover:underline">{{ $cable->endA->code }}</a>
                ke <a href="{{ route('network.nodes.show', $cable->endB) }}" class="font-semibold text-sky-700 dark:text-sky-400 hover:underline">{{ $cable->endB->code }}</a>
                · jenis {{ $cable->cableItem?->code ?? 'belum diisi' }}{{ $cable->core_count ? ' ('.$cable->core_count.' core)' : '' }}
                · terpasang <b>{{ $meters($installedMeters) }}</b>
                @if($cable->design_length_m !== null)
                    <span class="text-slate-400">(rencana {{ $meters((float) $cable->design_length_m) }})</span>
                @endif
            </p>
            <dl class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div><dt class="text-slate-400">Ujung A (pemasok)</dt><dd class="text-slate-700 dark:text-slate-300">{{ $cable->endA->path_label ?? $cable->endA->code }}</dd></div>
                <div><dt class="text-slate-400">Ujung B (penerima)</dt><dd class="text-slate-700 dark:text-slate-300">{{ $cable->endB->path_label ?? $cable->endB->code }}</dd></div>
                <div><dt class="text-slate-400">Cabang</dt><dd class="text-slate-700 dark:text-slate-300">{{ $cable->pop?->name }}</dd></div>
                <div><dt class="text-slate-400">Dibuat</dt><dd class="text-slate-700 dark:text-slate-300">{{ $cable->creator?->name ?? '—' }} · {{ \App\Helpers\FormatHelper::datetime($cable->created_at) }}</dd></div>
            </dl>
            @if($cable->notes)
                <p class="mt-3 text-xs text-slate-500 dark:text-slate-400 whitespace-pre-line">{{ $cable->notes }}</p>
            @endif
        </section>

        <section class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg shadow-sm">
            <h3 class="px-6 pt-5 text-sm font-bold text-slate-800 dark:text-slate-200">Riwayat pekerjaan kabel</h3>
            @if($actions->isEmpty())
                <p class="px-6 py-5 text-xs text-slate-400">Belum ada laporan teknisi untuk kabel ini.</p>
            @else
                <ul class="divide-y divide-slate-100 dark:divide-slate-700/50 mt-3">
                    @foreach($actions as $action)
                        <li class="px-6 py-3 text-xs">
                            <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $action->actionLabel() }}</span>
                            · {{ $action->task?->task_number }} · {{ $action->technician?->name }} · {{ \App\Helpers\FormatHelper::datetime($action->performed_at) }}
                            @if($action->result_note)<p class="text-slate-500 dark:text-slate-400 mt-0.5">{{ $action->result_note }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg shadow-sm">
            <h3 class="px-6 pt-5 text-sm font-bold text-slate-800 dark:text-slate-200">Mutasi meter (ledger)</h3>
            @if($ledger->isEmpty())
                <p class="px-6 py-5 text-xs text-slate-400">Belum ada meter roll yang dipasang ke kabel ini.</p>
            @else
                <ul class="divide-y divide-slate-100 dark:divide-slate-700/50 mt-3">
                    @foreach($ledger as $transaction)
                        <li class="px-6 py-3 text-xs text-slate-600 dark:text-slate-300">
                            <span class="font-mono">{{ $transaction->reference_number }}</span> · {{ $transaction->type->value }}
                            · {{ $transaction->lot_no }} · {{ $meters((float) $transaction->qty) }}
                            @if($transaction->fopTask) · {{ $transaction->fopTask->task_number }} @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <aside class="space-y-6">
        <section class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-5 shadow-sm">
            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Meter per roll</h3>
            @forelse($rolls as $roll)
                <p class="mt-2 text-xs text-slate-600 dark:text-slate-300"><span class="font-mono">{{ $roll->lot_no }}</span> · {{ $roll->item?->code }} · {{ $meters((float) $roll->qty) }}</p>
            @empty
                <p class="mt-2 text-xs text-slate-400">Belum ada.</p>
            @endforelse
        </section>

        @can('network_cables.update')
            @if($manualTargets !== [])
                {{-- Aksi lanjutan di halaman Detail = inline toggle (pola #3 CLAUDE.md). --}}
                <section x-data="{ open: false }" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Ubah status</h3>
                        <button type="button" @click="open = !open" class="text-xs font-semibold text-sky-700 dark:text-sky-400" x-text="open ? 'Tutup' : 'Ubah'"></button>
                    </div>
                    <p class="text-[11px] text-slate-400 mt-1">Kabel rencana menjadi aktif lewat laporan teknisi "Pasang kabel", bukan dari sini.</p>
                    <form x-show="open" x-cloak action="{{ route('network.cables.status', $cable) }}" method="POST" class="mt-3 space-y-3">
                        @csrf
                        @method('PATCH')
                        <select name="status" required class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-md text-sm bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200">
                            @foreach($manualTargets as $target)
                                <option value="{{ $target->value }}">{{ $target->label() }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="note" maxlength="500" placeholder="Alasan (mis. putus tertabrak truk)"
                               class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-md text-sm bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200">
                        @error('status') <p class="text-[11px] text-rose-500 font-semibold">{{ $message }}</p> @enderror
                        <button type="submit" class="w-full px-4 py-2 rounded-md text-sm font-semibold text-white bg-sky-600 hover:bg-sky-700">Simpan status</button>
                    </form>
                </section>
            @endif
        @endcan
    </aside>
</div>
@endsection
