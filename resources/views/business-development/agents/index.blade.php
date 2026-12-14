@extends('layouts.app')

@section('title', 'Daftar Agent')
@section('page_title', 'Daftar Agent')
@section('breadcrumb_parent_url', route('business-development.agents.index'))

{{--
    Daftar Agent — baca-saja (rancangan-satu-master-agent.md §5.5). Isinya akun
    agent penagih (user role `agent`); agent dibuat admin di menu Users. Tak ada
    tombol tambah/ubah di sini: jalur tulis kedua akan membelah data agent lagi.
--}}
@section('content')
<div x-data="{ showGuide: false }">

    {{-- ── LAYER 1: PAGE HEADER ── --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-5">
        <div class="space-y-1">
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                    Daftar Agent
                </h1>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border border-sky-200/80 dark:border-sky-800/60 font-mono">
                    {{ number_format($agents->total()) }} Agent
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 max-w-3xl">
                Akun agent penagih beserta jumlah pelanggan yang dia bawa (referral) dan yang dia tagih. Agent dibuat admin di menu Users (role Agent). Halaman ini hanya untuk melihat.
            </p>
        </div>

        <div class="flex items-center gap-2.5 self-start sm:self-center shrink-0">
            <button type="button"
                    @click="showGuide = !showGuide"
                    class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/60 transition-colors shadow-2xs cursor-pointer">
                <svg class="w-4 h-4 text-slate-400 dark:text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span x-text="showGuide ? 'Tutup Panduan' : 'Panduan Modul'"></span>
            </button>
        </div>
    </div>

    {{-- ── PANDUAN (COLLAPSIBLE) ── --}}
    <div x-show="showGuide" x-cloak
         class="mb-5 p-4 rounded-lg bg-sky-50/60 dark:bg-sky-950/30 border border-sky-200/80 dark:border-sky-900/50 text-slate-700 dark:text-slate-300 text-xs">
        <div class="font-semibold text-slate-900 dark:text-slate-100 mb-1.5">Ketentuan Daftar Agent</div>
        <ul class="list-disc list-inside space-y-1 text-slate-600 dark:text-slate-300">
            <li><strong class="text-slate-800 dark:text-slate-200">Satu identitas:</strong> agent = akun agent penagih di bawah kolektor. Akun yang sama dipilih sebagai "Agent" saat mendaftarkan pelanggan referral.</li>
            <li><strong class="text-slate-800 dark:text-slate-200">Tambah/ubah agent:</strong> lewat menu Users (role Agent, wajib kolektor induk), oleh admin.</li>
            <li><strong class="text-slate-800 dark:text-slate-200">Status Aktif:</strong> hanya agent aktif yang muncul di pilihan formulir pendaftaran pelanggan.</li>
            <li><strong class="text-slate-800 dark:text-slate-200">Hitungan pelanggan:</strong> dibatasi Region yang boleh Anda lihat.</li>
        </ul>
    </div>

    {{-- ── LAYER 2: SUMMARY STRIP ── --}}
    <div class="grid grid-cols-3 bg-white dark:bg-slate-800 border border-slate-200/70 dark:border-slate-700/60 rounded-lg shadow-2xs mb-5 overflow-hidden">
        <div class="p-3.5 sm:p-4 border-r border-slate-200/60 dark:border-slate-700/50">
            <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Total Agent</span>
            <span class="block mt-1 text-xl sm:text-2xl font-bold font-mono text-slate-900 dark:text-slate-100">{{ number_format($totalActive + $totalInactive) }}</span>
        </div>
        <div class="p-3.5 sm:p-4 border-r border-slate-200/60 dark:border-slate-700/50">
            <span class="block text-[10px] font-semibold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Agent Aktif</span>
            <span class="block mt-1 text-xl sm:text-2xl font-bold font-mono text-emerald-600 dark:text-emerald-400">{{ number_format($totalActive) }}</span>
        </div>
        <div class="p-3.5 sm:p-4">
            <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Agent Nonaktif</span>
            <span class="block mt-1 text-xl sm:text-2xl font-bold font-mono text-slate-600 dark:text-slate-300">{{ number_format($totalInactive) }}</span>
        </div>
    </div>

    {{-- ── LAYER 3: FILTER BAR ── --}}
    <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 mb-4">
        <form method="GET" action="{{ route('business-development.agents.index') }}" class="flex-1 max-w-md flex items-center gap-2">
            <div class="relative flex-1">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
                <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama atau telepon agent..."
                       class="w-full pl-9 pr-3 py-2 text-xs sm:text-sm font-medium border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 transition-all shadow-2xs">
            </div>
            <button type="submit"
                    class="px-3 py-2 text-xs font-medium rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/60 transition-colors shadow-2xs cursor-pointer shrink-0">
                Cari
            </button>
        </form>

        @if($search)
        <div class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
            <span>Filter pencarian: <strong class="text-slate-700 dark:text-slate-200 font-mono">"{{ $search }}"</strong></span>
            <a href="{{ route('business-development.agents.index') }}" class="text-sky-600 dark:text-sky-400 hover:underline font-semibold">Reset</a>
        </div>
        @endif
    </div>

    {{-- ── LAYER 4: DATA ── --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200/70 dark:border-slate-700/60 rounded-lg shadow-2xs overflow-hidden">
        {{-- DESKTOP --}}
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/80 dark:bg-slate-900/40 border-b border-slate-200/70 dark:border-slate-700/60 text-slate-500 dark:text-slate-400 uppercase text-[10px] font-bold tracking-wider">
                        <th class="px-4 py-3">Nama Agent</th>
                        <th class="px-4 py-3 w-40">Telepon</th>
                        <th class="px-4 py-3 w-44">Kolektor Induk</th>
                        <th class="px-4 py-3 w-40">Region</th>
                        <th class="px-4 py-3 w-28">Status</th>
                        <th class="px-4 py-3 w-28 text-right">Referral</th>
                        <th class="px-4 py-3 w-28 text-right">Ditagih</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                    @forelse($agents as $agent)
                        @php
                            $regionNames = $agent->roleScopes->flatMap->targets->map->pop->filter()->pluck('name')->unique()->implode(', ');
                            $isActive = $agent->status === \App\Enums\UserStatus::ACTIVE;
                        @endphp
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-900/40 transition-colors">
                            <td class="px-4 py-3.5 font-semibold text-slate-900 dark:text-slate-100 text-xs sm:text-sm">{{ $agent->name }}</td>
                            <td class="px-4 py-3.5 font-mono text-slate-700 dark:text-slate-300">{{ $agent->phone ?: '—' }}</td>
                            <td class="px-4 py-3.5 text-slate-700 dark:text-slate-300">{{ $agent->parentCollector?->name ?? '—' }}</td>
                            <td class="px-4 py-3.5 text-slate-700 dark:text-slate-300">{{ $regionNames ?: '—' }}</td>
                            <td class="px-4 py-3.5">
                                @if($isActive)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80 dark:border-emerald-800/60">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Aktif
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200/80 dark:border-slate-700">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>Nonaktif
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-right font-mono font-semibold text-slate-900 dark:text-slate-100" data-referral-count="{{ $agent->referred_customers_count }}">{{ number_format($agent->referred_customers_count) }}</td>
                            <td class="px-4 py-3.5 text-right font-mono font-semibold text-slate-900 dark:text-slate-100" data-collected-count="{{ $agent->collected_customers_count }}">{{ number_format($agent->collected_customers_count) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-12 text-center text-xs text-slate-500 dark:text-slate-400">
                                @if($search)
                                    Tidak ditemukan agent yang cocok dengan kata kunci <span class="font-mono font-semibold">"{{ $search }}"</span>.
                                @else
                                    Belum ada akun agent. Agent dibuat admin di menu Users (role Agent).
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- MOBILE --}}
        <div class="block md:hidden divide-y divide-slate-100 dark:divide-slate-700/60">
            @forelse($agents as $agent)
                @php
                    $regionNames = $agent->roleScopes->flatMap->targets->map->pop->filter()->pluck('name')->unique()->implode(', ');
                    $isActive = $agent->status === \App\Enums\UserStatus::ACTIVE;
                @endphp
                <div class="p-4 space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-semibold text-slate-900 dark:text-slate-100 text-sm">{{ $agent->name }}</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $regionNames ?: '—' }}</div>
                        </div>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $isActive ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80 dark:border-emerald-800/60' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200/80 dark:border-slate-700' }}">
                            {{ $isActive ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <div class="grid grid-cols-2 gap-2 text-xs bg-slate-50 dark:bg-slate-900/40 p-2.5 rounded-lg border border-slate-100 dark:border-slate-800">
                        <div>
                            <span class="text-[10px] uppercase font-semibold text-slate-400 block">Telepon</span>
                            <span class="font-mono text-slate-800 dark:text-slate-200">{{ $agent->phone ?: '—' }}</span>
                        </div>
                        <div>
                            <span class="text-[10px] uppercase font-semibold text-slate-400 block">Kolektor Induk</span>
                            <span class="text-slate-800 dark:text-slate-200">{{ $agent->parentCollector?->name ?? '—' }}</span>
                        </div>
                        <div>
                            <span class="text-[10px] uppercase font-semibold text-slate-400 block">Referral</span>
                            <span class="font-mono font-semibold text-slate-800 dark:text-slate-200">{{ number_format($agent->referred_customers_count) }}</span>
                        </div>
                        <div>
                            <span class="text-[10px] uppercase font-semibold text-slate-400 block">Ditagih</span>
                            <span class="font-mono font-semibold text-slate-800 dark:text-slate-200">{{ number_format($agent->collected_customers_count) }}</span>
                        </div>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-slate-400 dark:text-slate-500 text-xs">Belum ada akun agent.</div>
            @endforelse
        </div>

        @if($agents->hasPages())
        <div class="p-3.5 sm:p-4 border-t border-slate-200/70 dark:border-slate-700/60 bg-slate-50/40 dark:bg-slate-900/20">
            {{ $agents->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
