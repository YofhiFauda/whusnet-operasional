@extends('layouts.app')

@section('title', 'FOP Dashboard')
@section('page_title', 'FOP Dashboard')
@section('breadcrumb_parent', 'Dashboard')
@section('breadcrumb_parent_url', '/')

@section('content')
<div x-data="fopDashboardHandler()" class="flex flex-col gap-4 sm:gap-5 max-w-screen-5xl mx-auto font-sans text-text-main px-1 sm:px-0">

    {{-- ══ Page Header ══════════════════════════════════════════════ --}}
    <div class="page-header flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
        <div class="page-header-left">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-primary/10 text-primary flex items-center justify-center shrink-0 shadow-2xs">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                    </svg>
                </div>
                <div>
                    <h1 class="text-xl font-bold text-text-main leading-tight tracking-tight font-sans">FOP Dashboard</h1>
                    <p class="text-xs text-text-muted mt-0.5 font-sans">Monitoring terpadu modul lapangan, armada teknisi, material, & SLA · {{ now()->translatedFormat('l, d/m/Y') }}</p>
                </div>
            </div>
        </div>
        <div class="flex items-center gap-2.5 flex-wrap">
            {{-- Dual Mode Switcher: Operasional Harian vs Rekapitulasi Analitik --}}
            <div class="inline-flex rounded-lg border border-border bg-surface p-1 shadow-2xs">
                <span class="px-2.5 py-1 text-xs font-bold rounded-md bg-primary text-white">Operasional Harian</span>
                @can('fop_analytics.view')
                <a href="{{ route('fop.analytics') }}" class="px-2.5 py-1 text-xs font-medium text-text-muted hover:text-text-main transition-colors">Rekapitulasi &amp; Analitik</a>
                @endcan
            </div>

            <a href="{{ route('fop-tasks.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 bg-surface border border-border text-text-main rounded-lg hover:bg-surface-muted transition-colors shadow-2xs font-sans">
                <svg class="w-4 h-4 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" /></svg>
                <span>Kelola Task FOP</span>
            </a>
        </div>
    </div>

    {{-- ══ ZONA 1: Emergency Incident Ticker ════════════════════════ --}}
    @include('fop.partials._emergency_ticker')

    {{-- ══ ZONA 2: Operational Health Pulse (Hero Metrics) ═════════ --}}
    @include('fop.partials._hero_metrics')

    {{-- ══ ZONA 3: Customer Delivery Pipeline (Stepper Funnel) ═════ --}}
    @include('fop.partials._pipeline_funnel')

    {{-- ══ ZONA 4: Two-Column Unified Command Grid ═════════════════ --}}
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">

        {{-- ── Left Column (Tactical Board - 7 Cols / ~58%) ──────────── --}}
        <div class="xl:col-span-7 flex flex-col gap-4">

            {{-- Tactical Tab Switcher Bar --}}
            <div class="flex items-center justify-between bg-surface border border-border rounded-xl p-1.5 shadow-2xs">
                <div class="flex items-center gap-1 flex-wrap">
                    <button type="button"
                            @click="activeTacticalTab = 'teams'"
                            :class="activeTacticalTab === 'teams' ? 'bg-primary text-white shadow-xs font-bold' : 'text-text-secondary hover:bg-surface-muted font-medium'"
                            class="px-3 py-1.5 rounded-lg text-xs transition-all flex items-center gap-1.5 cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                        <span>Team FOP Aktif</span>
                        <span class="text-[10px] px-1.5 py-0.2 rounded-full" :class="activeTacticalTab === 'teams' ? 'bg-white/20 text-white' : 'bg-surface-muted text-text-muted'">
                            {{ $activeFopTeams->count() }}
                        </span>
                    </button>

                    <button type="button"
                            @click="activeTacticalTab = 'survey'"
                            :class="activeTacticalTab === 'survey' ? 'bg-primary text-white shadow-xs font-bold' : 'text-text-secondary hover:bg-surface-muted font-medium'"
                            class="px-3 py-1.5 rounded-lg text-xs transition-all flex items-center gap-1.5 cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" /></svg>
                        <span>Antrean Survey</span>
                        <span class="text-[10px] px-1.5 py-0.2 rounded-full" :class="activeTacticalTab === 'survey' ? 'bg-white/20 text-white' : 'bg-surface-muted text-text-muted'">
                            {{ $surveyQueue->count() }}
                        </span>
                    </button>

                    <button type="button"
                            @click="activeTacticalTab = 'tickets'"
                            :class="activeTacticalTab === 'tickets' ? 'bg-primary text-white shadow-xs font-bold' : 'text-text-secondary hover:bg-surface-muted font-medium'"
                            class="px-3 py-1.5 rounded-lg text-xs transition-all flex items-center gap-1.5 cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                        <span>Tiket Gangguan & C-REQ</span>
                        <span class="text-[10px] px-1.5 py-0.2 rounded-full" :class="activeTacticalTab === 'tickets' ? 'bg-white/20 text-white' : 'bg-surface-muted text-text-muted'">
                            {{ $fieldTickets->count() }}
                        </span>
                    </button>
                </div>

                <div class="hidden sm:flex items-center gap-2 pr-2 text-[10px] text-text-muted">
                    <span class="inline-block w-2 h-2 rounded-full bg-success"></span>
                    <span>Live Command</span>
                </div>
            </div>

            {{-- 1. TAB CONTENT: Team FOP Aktif (Drag & Drop Board) --}}
            <div x-show="activeTacticalTab === 'teams'" class="flex flex-col gap-3">
                <div id="fop-teams-board" class="flex flex-col gap-3">
                    <div class="flex items-center justify-between">
                        <p class="text-[10px] font-bold uppercase tracking-widest text-text-muted font-sans">Team FOP Aktif Hari Ini</p>
                        <a href="{{ route('fop-tasks.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:text-primary-hover transition-colors cursor-pointer">
                            <span>Kelola Tim & Jadwal</span>
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                            </svg>
                        </a>
                    </div>
                    @if($activeFopTeams->count() > 0)
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        @foreach($activeFopTeams as $team)
                        {{-- Event baris task DIDELEGASIKAN ke kartu ini (onBoardDragStart/
                             onBoardClick membaca data-* baris). Dulu tiap baris membawa
                             @dragstart/@dragend/@click + :class reaktif yang bergantung pada
                             `dragging` — di data 50k (87 tim, 545 task) itu ±2.700 directive
                             yang di-init Alpine saat load dan 545 ekspresi :class yang
                             dievaluasi ulang tiap drag dimulai (audit Lighthouse 2026-11-24,
                             TBT 3,4 s). --}}
                        <div @dragover.prevent="onTeamDragOver({{ $team['id'] }})"
                             @dragleave="onTeamDragLeave({{ $team['id'] }})"
                             @drop.prevent="onTeamDrop({{ $team['id'] }})"
                             @dragstart="onBoardDragStart($event, {{ $team['id'] }})"
                             @dragend="endTaskDrag()"
                             :class="dragOverTeamId === {{ $team['id'] }} ? 'border-primary ring-4 ring-primary/10 bg-primary/5 shadow-md scale-[1.01]' : 'border-border bg-surface shadow-xs'"
                             class="flex flex-col border rounded-xl overflow-hidden hover:shadow-md hover:border-primary-border/60 transition-all duration-200">

                            {{-- Header: nama team + tanggal --}}
                            <button type="button" @click="openTeamDetail({{ $team['id'] }})"
                                    class="text-left px-4 py-3 border-b border-border bg-surface-muted hover:bg-slate-200/50 dark:hover:bg-slate-700/50 flex items-center justify-between shrink-0 cursor-pointer transition-colors duration-150">
                                <div>
                                    <span class="text-xs font-bold text-text-main font-sans">{{ $team['name'] }}</span>
                                    <span class="text-[10px] text-text-muted font-mono block mt-0.5">{{ $team['completed_tasks'] }}/{{ $team['total_tasks'] }} Selesai ({{ $team['progress_percent'] }}%)</span>
                                </div>
                                <span class="text-[10px] text-text-muted font-medium font-sans bg-surface px-2 py-0.5 rounded border border-border shadow-xs">{{ $team['work_date'] }}</span>
                            </button>

                            {{-- Body: list task (draggable di Desktop / Tap-to-move di Mobile) --}}
                            <div class="p-3 sm:p-4 flex-1 flex flex-col gap-2 max-h-56 overflow-y-auto custom-scrollbar"
                                 @click="onBoardClick($event, {{ $team['id'] }})">
                                @forelse($team['tasks'] as $t)
                                <div draggable="{{ $t['draggable'] ? 'true' : 'false' }}"
                                     data-board-task="{{ $t['fop_task_id'] }}"
                                     data-tugas="{{ $t['tugas'] }}"
                                     @if($t['draggable']) data-draggable @endif
                                     class="flex items-center justify-between text-[11px] rounded-lg p-2 sm:px-2.5 sm:py-2 border transition-all duration-150 shadow-xs {{ $t['draggable'] ? 'cursor-grab hover:bg-slate-100 dark:hover:bg-slate-700/50 border-border hover:border-primary/30' : 'cursor-not-allowed bg-slate-50 dark:bg-slate-800/50 border-slate-200 dark:border-slate-700 opacity-60' }}">
                                    <div class="flex items-center gap-2 truncate flex-1 mr-1">
                                        @if($t['draggable'])
                                        <svg class="hidden md:block h-3.5 w-3.5 text-text-disabled shrink-0 cursor-grab" aria-hidden="true"><use href="#fop-icon-grip"/></svg>
                                        @endif
                                        <div class="flex flex-col gap-0.5 truncate flex-1">
                                            <span class="text-text-main font-semibold truncate">{{ $t['tugas'] }}</span>
                                            <span class="text-[9px] text-text-muted truncate font-sans">{{ $t['customer_name'] }}</span>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-1.5 shrink-0 ml-1">
                                        <span class="text-[9px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full border font-sans"
                                            style="{{ $taskStatusStyles[$t['status_value']] }}">
                                            {{ $t['status'] }}
                                        </span>

                                        @if($t['draggable'] && $activeFopTeams->count() > 1)
                                        {{-- Dibuka buat semua ukuran layar (dulu md:hidden, cuma mobile) —
                                             drag masih jalan di desktop, tapi tombol ini jadi jalur cepat
                                             tanpa drag: gak perlu geser kursor pas-pasan ke tim yang jauh
                                             (apalagi kalau di luar viewport). Reuse flow mobile yang sama.
                                             `draggable="false"` WAJIB: parent row-nya draggable="true"
                                             buat drag-drop, dan algoritma drag HTML5 nganggep seluruh
                                             descendant ikut jadi area sumber drag kecuali di-opt-out
                                             eksplisit — tanpa ini mousedown di icon ketangkep drag-intent
                                             duluan, click gak pernah sempat fire. --}}
                                        <button type="button"
                                                draggable="false"
                                                data-board-switch
                                                class="p-1 rounded-md bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800 shrink-0 cursor-pointer shadow-2xs"
                                                title="Pindahkan ke Tim Lain">
                                            <svg class="w-3.5 h-3.5" aria-hidden="true"><use href="#fop-icon-switch"/></svg>
                                        </button>
                                        @endif
                                    </div>
                                </div>
                                @empty
                                <div class="flex flex-col items-center justify-center py-6 text-text-muted">
                                    <svg class="h-6 w-6 text-text-disabled mb-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0a2 2 0 01-2 2H6a2 2 0 01-2-2m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5" />
                                    </svg>
                                    <p class="text-[10px] italic font-sans">Belum ada pengerjaan hari ini</p>
                                </div>
                                @endforelse
                            </div>

                            {{-- Footer: avatar teknisi + total --}}
                            <button type="button" @click="openTeamDetail({{ $team['id'] }})"
                                    class="text-left px-4 py-3 border-t border-border bg-surface hover:bg-surface-muted flex items-center justify-between shrink-0 cursor-pointer transition-colors duration-150">
                                <div class="flex items-center -space-x-2">
                                    @foreach($team['members']->take(4) as $member)
                                    <span class="h-6 w-6 rounded-full bg-primary text-white border-2 border-surface flex items-center justify-center text-[9px] font-bold tracking-tight font-sans shadow-xs" title="{{ $member['name'] }}">
                                        {{ $member['initials'] }}
                                    </span>
                                    @endforeach
                                    @if($team['members']->count() > 4)
                                    <span class="h-6 w-6 rounded-full bg-slate-200 text-slate-700 dark:text-slate-300 border-2 border-surface flex items-center justify-center text-[9px] font-bold font-sans shadow-xs">
                                        +{{ $team['members']->count() - 4 }}
                                    </span>
                                    @endif
                                </div>
                                <span class="text-[10px] text-text-muted font-sans font-medium">{{ $team['members']->count() }} Teknisi · {{ $team['total_tasks'] }} Task</span>
                            </button>
                        </div>
                        @endforeach
                    </div>
                    @else
                    <div class="bg-surface border border-border rounded-xl flex flex-col items-center justify-center py-12 text-text-muted shadow-xs">
                        <svg class="h-10 w-10 text-text-disabled mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        <p class="text-sm font-medium font-sans">Belum ada tim dengan task aktif.</p>
                        <p class="text-xs text-text-muted mt-0.5 font-sans">Jadwalkan task di Task FOP untuk mengaktifkan tim.</p>
                    </div>
                    @endif
                </div>
            </div>

            {{-- 2. TAB CONTENT: Antrean Survey (Preserved for compatibility) --}}
            {{-- Dipasang saat tab PERTAMA dibuka: tab ini tersembunyi secara default
                 tapi dulu tetap ±2.300 elemen (kartu mobile + tabel desktop) dan 100
                 countdown-timer yang ber-setInterval tiap detik sejak load. Event
                 realtime yang datang sebelum tab dibuka ditandai `surveyStale` lalu
                 disegarkan sekali saat dipasang (lihat initDeferredSurvey). --}}
            <div x-show="activeTacticalTab === 'survey'">
              <template x-if="surveyMounted">
              <div class="flex flex-col gap-3">
                <div class="flex items-center justify-between">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-text-muted font-sans">Antrean Survey (Batas Respon 1×24 Jam)</p>
                </div>

                <div id="antrian-survey-container" class="bg-surface border border-border rounded-xl shadow-xs overflow-hidden">
                    @if($surveyQueue->count() > 0)

                    {{-- Mobile Card List (< 768px) --}}
                    <div class="block md:hidden divide-y divide-border">
                        @foreach($surveyQueue as $item)
                        <div class="p-3.5 flex flex-col gap-2">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <p class="font-bold text-text-main text-xs font-sans">{{ $item['name'] }}</p>
                                    <p class="text-[10px] font-mono text-text-muted font-semibold">{{ $item['cid'] }} · {{ $item['pop_name'] }}</p>
                                </div>
                                <a href="{{ route('customers.show', $item['id']) }}"
                                   class="inline-flex items-center gap-1 text-[11px] font-bold px-2.5 py-1 border border-border rounded-lg bg-surface hover:bg-surface-muted text-text-secondary hover:text-text-main shadow-2xs">
                                    <span>Detail</span>
                                    <svg class="h-3 w-3 text-text-disabled" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                                </a>
                            </div>
                            <div class="flex items-center justify-between gap-2 text-xs pt-1 border-t border-border/50">
                                <span class="text-[10px] text-text-muted">{{ $item['registered_at'] }}</span>
                                <x-countdown-timer
                                    deadline="{{ $item['deadline_iso'] }}"
                                    :total-seconds="$item['total_seconds']"
                                    label="Sisa Waktu"
                                    :compact="true"
                                />
                            </div>
                        </div>
                        @endforeach
                    </div>

                    {{-- Desktop Table (>= 768px) --}}
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-border bg-surface-muted">
                                    <th class="px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-text-muted font-sans w-2/5">Pelanggan</th>
                                    <th class="px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-text-muted font-sans w-1/5">Region</th>
                                    <th class="px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-text-muted font-sans w-1/5">Terdaftar</th>
                                    <th class="px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-text-muted font-sans w-1/5">Sisa Waktu Survey</th>
                                    <th class="px-4 py-3 w-[80px]"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach($surveyQueue as $item)
                                <tr class="hover:bg-surface-muted/50 transition-colors duration-150">
                                    <td class="px-4 py-3">
                                        <div class="flex flex-col gap-0.5">
                                            <p class="font-bold text-text-main text-xs font-sans">{{ $item['name'] }}</p>
                                            <p class="text-[10px] font-mono text-text-muted font-semibold tracking-tight">{{ $item['cid'] }}</p>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-text-secondary text-xs font-sans font-medium">{{ $item['pop_name'] }}</td>
                                    <td class="px-4 py-3 text-text-muted text-xs font-sans">{{ $item['registered_at'] }}</td>
                                    <td class="px-4 py-3">
                                        <x-countdown-timer
                                            deadline="{{ $item['deadline_iso'] }}"
                                            :total-seconds="$item['total_seconds']"
                                            label="Sisa Waktu"
                                        />
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('customers.show', $item['id']) }}"
                                           class="inline-flex items-center gap-1 text-[11px] font-bold px-2.5 py-1.5 border border-border rounded-lg bg-surface hover:bg-surface-muted text-text-secondary hover:text-text-main shadow-2xs transition-all duration-150 cursor-pointer">
                                            <span>Detail</span>
                                            <svg class="h-3.5 w-3.5 text-text-disabled" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                            </svg>
                                        </a>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @else
                    <div class="flex flex-col items-center justify-center py-12 text-text-muted">
                        <svg class="h-10 w-10 text-text-disabled mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <p class="text-sm font-medium font-sans">Tidak ada pelanggan dalam antrean survey.</p>
                        <p class="text-xs text-text-muted mt-0.5 font-sans">Semua pendaftaran survey telah dijadwalkan.</p>
                    </div>
                    @endif
                </div>
              </div>
              </template>
            </div>

            {{-- 3. TAB CONTENT: Tiket Gangguan & C-REQ --}}
            <div x-show="activeTacticalTab === 'tickets'" class="flex flex-col gap-3">
                @include('fop.partials._tickets_telemetry')
            </div>

        </div>

        {{-- ── Right Column (Telemetry & Resources - 5 Cols / ~42%) ──── --}}
        <div class="xl:col-span-5 flex flex-col gap-4">

            {{-- Perkiraan 7 hari (tiket) + PSB terjadwal — berdampingan dengan beban hari ini --}}
            @include('fop.partials._load_forecast')

            {{-- Radar Teknisi & Workload Status --}}
            @include('fop.partials._technician_radar')

            {{-- Pemakaian Material & Modem Transit --}}
            @include('fop.partials._inventory_telemetry')

            {{-- Rincian Pemakaian Material & Alat Kerja Hari Ini (siapa, pelanggan/infra) --}}
            @include('fop.partials._material_usage_detail')

            {{-- Ringkasan Titik Jaringan Distribusi (ODC / ODP) --}}
            @include('fop.partials._distribution_glance')

        </div>

    </div>

    {{-- Sprite ikon baris papan: dulu path SVG grip (±560 karakter) & ikon
         pindah ditulis ulang di SETIAP baris task (545 baris di data 50k). --}}
    <svg class="hidden" aria-hidden="true">
        <symbol id="fop-icon-grip" viewBox="0 0 24 24" fill="currentColor"><path d="M8.5 6a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm5 0a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm5 0a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm-10 6a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm5 0a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm5 0a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm-10 6a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm5 0a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm5 0a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0z"/></symbol>
        <symbol id="fop-icon-switch" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"><path d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></symbol>
    </svg>

    {{-- JSON Payload for Alpine Teams State --}}
    <script type="application/json" id="fop-teams-json">@json($activeFopTeams)</script>

    {{-- ══ Step 1 Modal: Pilih Tim Tujuan untuk Switch (Mobile & Desktop) ══
         Dulu `md:hidden` — modal CSS-nya disembunyikan begitu lewat breakpoint
         md, padahal trigger-nya (tombol "Pindahkan ke Tim Lain") sekarang
         tampil di semua ukuran layar juga. Akibatnya klik tombol di desktop
         cuma ubah state Alpine tanpa modal pernah kelihatan. --}}
    <div x-show="mobileSwitchSelectTeamModal.open"
         class="fixed inset-0 z-50 overflow-hidden flex items-end p-0"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         style="display: none;">

        <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs" @click="mobileSwitchSelectTeamModal.open = false"></div>

        <div class="bg-surface border-t border-border w-full rounded-t-2xl shadow-2xl relative z-10 max-h-[85dvh] flex flex-col overflow-hidden font-sans pb-[max(0.75rem,env(safe-area-inset-bottom))]"
             @click.away="mobileSwitchSelectTeamModal.open = false"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="translate-y-full"
             x-transition:enter-end="translate-y-0">

            <div class="w-12 h-1.5 bg-slate-300 dark:bg-slate-600 rounded-full mx-auto my-2 shrink-0"></div>

            <div class="px-5 py-3.5 border-b border-border flex items-center justify-between bg-surface-muted shrink-0">
                <div>
                    <h3 class="text-sm font-bold text-text-main">Pindahkan Task ke Tim Lain</h3>
                    <p class="text-[11px] text-text-muted truncate mt-0.5" x-text="mobileSwitchSelectTeamModal.tugas"></p>
                </div>
                <button type="button" @click="mobileSwitchSelectTeamModal.open = false" class="text-text-muted hover:text-text-main p-1 cursor-pointer">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="p-5 overflow-y-auto space-y-3 flex-1 custom-scrollbar">
                <label class="block text-xs font-semibold text-text-secondary uppercase tracking-wider">Pilih Tim Tujuan</label>
                {{-- x-if: tanpa ini daftar tim (87 tombol di data 50k) dirender
                     sejak load walau modal tertutup. --}}
                <template x-if="mobileSwitchSelectTeamModal.open">
                <div class="flex flex-col gap-2">
                    <template x-for="team in teamsData.filter(t => t.id !== mobileSwitchSelectTeamModal.fromTeamId)" :key="team.id">
                        <button type="button"
                                @click="selectTargetTeamForMobileSwitch(team.id)"
                                class="w-full text-left p-3 border border-border rounded-lg bg-surface hover:bg-surface-muted transition-colors flex items-center justify-between cursor-pointer">
                            <div>
                                <span class="text-xs font-bold text-text-main" x-text="team.name"></span>
                                <p class="text-[10px] text-text-muted mt-0.5" x-text="team.members.map(m => m.name).join(', ') || 'Belum ada anggota'"></p>
                            </div>
                            <svg class="w-4 h-4 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                        </button>
                    </template>
                </div>
                </template>
            </div>
        </div>
    </div>

    {{-- ══ TEAM DETAIL MODAL (Adaptive Mobile Bottom-Sheet & Desktop Dialog) ══ --}}
    <div x-show="teamDetail.open"
         class="fixed inset-0 z-50 overflow-hidden md:overflow-y-auto flex items-end md:items-center justify-center p-0 md:p-4"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         style="display: none;">

        <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs" @click="teamDetail.open = false"></div>

        <div class="bg-surface border-t md:border border-border w-full max-w-lg rounded-t-2xl md:rounded-xl shadow-2xl relative z-10 max-h-[90dvh] md:max-h-[85vh] flex flex-col overflow-hidden font-sans"
             x-show="teamDetail.open"
             @click.away="teamDetail.open = false"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="translate-y-full md:translate-y-4 md:scale-95"
             x-transition:enter-end="translate-y-0 md:translate-y-0 md:scale-100">

            <template x-if="teamDetail.data">
                <div class="flex flex-col flex-1 overflow-hidden">
                    <div class="w-12 h-1.5 bg-slate-300 dark:bg-slate-600 rounded-full mx-auto my-2 shrink-0 md:hidden"></div>

                    {{-- Modal Header --}}
                    <div class="px-5 py-3.5 border-b border-border flex items-center justify-between bg-surface-muted shrink-0">
                        <div>
                            <h3 class="text-sm font-bold text-text-main font-sans" x-text="teamDetail.data.name"></h3>
                            <p class="text-[10px] text-text-muted font-medium font-sans mt-0.5" x-text="teamDetail.data.work_date"></p>
                        </div>
                        <button type="button" @click="teamDetail.open = false" class="text-text-disabled hover:text-text-main transition-colors p-1 cursor-pointer">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    {{-- Modal Body --}}
                    <div class="p-5 overflow-y-auto space-y-4 flex-1 custom-scrollbar">
                        {{-- Progress ringkasan --}}
                        <div class="bg-surface-muted border border-border rounded-lg p-3.5">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-xs font-bold text-text-secondary uppercase tracking-wider font-sans">Progress Team</span>
                                <span class="text-xs font-bold font-mono text-text-main" x-text="teamDetail.data.completed_tasks + '/' + teamDetail.data.total_tasks + ' Selesai'"></span>
                            </div>
                            <div class="h-2.5 bg-slate-200 dark:bg-slate-700 rounded-full overflow-hidden shadow-inner">
                                <div class="h-full rounded-full transition-all duration-300"
                                     :style="`width: ${teamDetail.data.progress_percent}%; background: ${teamDetail.data.progress_percent === 100 ? 'var(--color-success)' : 'var(--color-primary)'}`">
                                </div>
                            </div>
                        </div>

                        {{-- List Task --}}
                        <div>
                            <h4 class="text-[10px] font-bold text-text-muted uppercase tracking-widest mb-2 font-sans">Task dalam Team</h4>
                            <div class="border border-border rounded-lg bg-surface divide-y divide-border overflow-hidden shadow-2xs">
                                <template x-for="t in teamDetail.data.tasks" :key="t.fop_task_id">
                                    <a :href="t.task_id ? `{{ url('/tasks') }}/${t.task_id}` : '#'"
                                       class="block p-3.5 hover:bg-surface-muted transition-colors duration-150 cursor-pointer"
                                       :class="!t.task_id ? 'pointer-events-none opacity-60' : ''">

                                        <div class="flex items-start justify-between gap-2 mb-2">
                                            <span class="px-2 py-0.5 rounded text-[9px] font-bold uppercase tracking-wider border font-sans"
                                                  :class="categoryBadges[t.category_label]"
                                                  x-text="t.category_label">
                                            </span>
                                            <div class="flex items-center gap-1.5 shrink-0 font-sans">
                                                <span class="text-[10px] font-mono text-text-muted font-semibold" x-text="t.task_number"></span>
                                                <span class="text-[9px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full border font-sans"
                                                      :style="taskStatusStyles[t.status_value]"
                                                      x-text="t.status">
                                                </span>
                                            </div>
                                        </div>

                                        <div class="mb-1">
                                            <h5 class="text-xs font-bold text-text-main font-sans" x-text="t.tugas"></h5>
                                            <p class="text-[11px] text-text-secondary font-medium font-sans" x-text="t.customer_name"></p>
                                        </div>

                                        <div class="mb-2" x-show="t.customer_address">
                                            <p class="text-[11px] text-text-muted font-sans leading-relaxed" x-text="t.customer_address"></p>
                                        </div>

                                        <div class="pt-2.5 border-t border-border/60 flex items-center justify-between">
                                            <div class="flex items-center gap-1 text-[10px] text-text-muted font-sans">
                                                <svg class="h-3.5 w-3.5 text-text-disabled shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                                </svg>
                                                <span class="font-semibold text-text-secondary" x-text="t.technicians.join(', ') || 'Belum ada PIC'"></span>
                                            </div>
                                            <span class="text-[10px] font-bold text-primary hover:text-primary-hover font-sans inline-flex items-center gap-0.5">
                                                <span>Detail</span>
                                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                                            </span>
                                        </div>
                                    </a>
                                </template>
                                <div x-show="teamDetail.data.tasks.length === 0" class="text-xs text-text-muted italic text-center py-6 font-sans">Belum ada task.</div>
                            </div>
                        </div>
                    </div>

                    {{-- Modal Footer --}}
                    <div class="px-5 py-3 border-t border-border bg-surface-muted flex justify-end shrink-0 pb-[max(0.75rem,env(safe-area-inset-bottom))] md:pb-3">
                        <a href="{{ route('fop-tasks.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:text-primary-hover transition-colors cursor-pointer">
                            <span>Kelola di Task FOP</span>
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                        </a>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- ══ SWITCH TEAM MODAL (Adaptive Mobile Bottom-Sheet & Desktop Dialog) ══ --}}
    <div x-show="switchTeamModal.open"
         class="fixed inset-0 z-50 overflow-hidden md:overflow-y-auto flex items-end md:items-center justify-center p-0 md:p-4"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         style="display: none;">

        <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs" @click="switchTeamModal.open = false"></div>

        <div class="bg-surface border-t md:border border-border w-full max-w-md rounded-t-2xl md:rounded-xl shadow-2xl relative z-10 max-h-[90dvh] md:max-h-[85vh] flex flex-col overflow-hidden font-sans"
             @click.away="switchTeamModal.open = false"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="translate-y-full md:translate-y-4 md:scale-95"
             x-transition:enter-end="translate-y-0 md:translate-y-0 md:scale-100">

            <div class="w-12 h-1.5 bg-slate-300 dark:bg-slate-600 rounded-full mx-auto my-2 shrink-0 md:hidden"></div>

            <div class="px-5 py-3.5 border-b border-border flex items-center justify-between bg-surface-muted shrink-0">
                <h3 class="text-sm font-bold text-text-main font-sans">Pindahkan Task ke Team Lain</h3>
                <button type="button" @click="switchTeamModal.open = false" class="text-text-disabled hover:text-text-main transition-colors cursor-pointer p-1">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="p-5 space-y-4 font-sans overflow-y-auto flex-1 custom-scrollbar">
                <p class="text-xs text-text-secondary leading-relaxed bg-primary-soft/50 p-3 rounded-lg border border-primary-border">
                    Pindahkan task <span class="font-bold text-text-main font-mono" x-text="switchTeamModal.tugas"></span> dari
                    <span class="font-bold text-text-main" x-text="switchTeamModal.fromTeamName"></span> ke
                    <span class="font-bold text-text-main" x-text="switchTeamModal.toTeamName"></span>.
                </p>

                <div class="relative" x-data="{ openTechDropdown: false }">
                    <label class="block text-[10px] font-bold text-text-muted uppercase tracking-widest mb-1.5 font-sans">
                        Teknisi Pengerjaan di Team Tujuan
                    </label>
                    <div @click="openTechDropdown = true" @click.away="openTechDropdown = false"
                         class="min-h-[38px] w-full border border-border rounded-lg bg-surface px-2 py-1.5 focus-within:border-primary focus-within:ring-1 focus-within:ring-primary cursor-text flex items-center gap-1.5 flex-wrap transition-all duration-150">
                        <template x-for="techId in switchTeamModal.technicianIds" :key="techId">
                            <span class="inline-flex items-center gap-1 bg-primary-soft text-primary-hover border border-primary-border text-[11px] font-semibold px-2.5 py-0.5 rounded-full shadow-2xs">
                                <span x-text="switchTeamModal.toTeamMembers.find(m => m.id === techId)?.name"></span>
                                <button type="button" @click.stop="toggleSwitchTeamTech(techId)" class="hover:text-error transition-colors cursor-pointer p-0.5">
                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </span>
                        </template>
                        <input type="text" x-model="switchTeamModal.searchTech" @focus="openTechDropdown = true"
                               placeholder="Cari teknisi..." class="flex-1 min-w-[120px] outline-none text-xs bg-transparent border-none p-0 focus:ring-0 text-text-main placeholder-text-muted/60">
                    </div>

                    <div x-show="openTechDropdown" class="absolute z-50 w-full bg-surface border border-border rounded-lg shadow-lg mt-1 max-h-40 overflow-y-auto divide-y divide-border" style="display: none;">
                        <template x-for="member in switchTeamModal.toTeamMembers" :key="member.id">
                            <label class="flex items-center gap-2.5 px-3 py-2 bg-surface hover:bg-surface-muted cursor-pointer transition-colors duration-100"
                                   x-show="switchTeamModal.searchTech === '' || member.name.toLowerCase().includes(switchTeamModal.searchTech.toLowerCase())">
                                <input type="checkbox"
                                       :checked="switchTeamModal.technicianIds.includes(member.id)"
                                       @change="toggleSwitchTeamTech(member.id)"
                                       class="w-4 h-4 rounded border-border text-primary focus:ring-primary/20 cursor-pointer">
                                <span class="text-xs text-text-secondary font-medium" x-text="member.name"></span>
                            </label>
                        </template>
                        <p x-show="switchTeamModal.toTeamMembers.length === 0" class="px-3 py-2.5 text-xs text-text-disabled italic text-center font-sans">Team tujuan belum punya anggota.</p>
                    </div>
                    <p class="text-[11px] text-text-muted mt-1.5 font-sans leading-relaxed">Hanya menampilkan anggota Team tujuan. Teknisi lama akan digantikan.</p>
                </div>
            </div>

            <div class="px-5 py-3.5 border-t border-border bg-surface-muted flex justify-end gap-2.5 shrink-0 pb-[max(0.75rem,env(safe-area-inset-bottom))] md:pb-3.5">
                <button type="button" @click="switchTeamModal.open = false" class="btn-secondary text-xs cursor-pointer">
                    Batal
                </button>
                <button type="button" @click="submitSwitchTeam()"
                        :disabled="switchTeamModal.technicianIds.length === 0 || switchTeamModal.isSubmitting"
                        class="btn-primary text-xs disabled:opacity-50 cursor-pointer">
                    <span x-show="!switchTeamModal.isSubmitting">Konfirmasi Pindah</span>
                    <span x-show="switchTeamModal.isSubmitting">Memproses...</span>
                </button>
            </div>
        </div>
    </div>

</div>

@push('scripts')
<script>
function fopDashboardHandler() {
    return {
        activeTacticalTab: 'teams',
        // Diisi di init() dari <script type="application/json" id="fop-teams-json">.
        // Dulu payload yang sama juga ditulis di sini sebagai literal JS —
        // dua salinan (±390 KB masing-masing di data 50k), dan literal JS jauh
        // lebih mahal di-parse daripada JSON.parse.
        teamsData: [],
        taskStatusStyles: @json($taskStatusStyles),
        categoryBadges: @json($categoryBadges),
        surveyMounted: false,
        surveyStale: false,
        _draggedRow: null,
        teamDetail: { open: false, data: null },
        dragOverTeamId: null,
        dragging: null,
        mobileSwitchSelectTeamModal: {
            open: false,
            fopTaskId: null,
            fromTeamId: null,
            tugas: '',
        },
        switchTeamModal: {
            open: false,
            fopTaskId: null,
            fromTeamId: null,
            fromTeamName: '',
            toTeamId: null,
            toTeamName: '',
            toTeamMembers: [],
            tugas: '',
            technicianIds: [],
            searchTech: '',
            isSubmitting: false,
        },

        openTeamDetail(id) {
            this.teamDetail.data = this.teamsData.find(t => t.id === id) || null;
            this.teamDetail.open = true;
        },

        openMobileSwitchTeamModal(fopTaskId, fromTeamId, tugas) {
            this.mobileSwitchSelectTeamModal = {
                open: true,
                fopTaskId: fopTaskId,
                fromTeamId: fromTeamId,
                tugas: tugas,
            };
        },

        selectTargetTeamForMobileSwitch(toTeamId) {
            this.mobileSwitchSelectTeamModal.open = false;
            const fromTeam = this.teamsData.find(t => t.id === this.mobileSwitchSelectTeamModal.fromTeamId);
            const toTeam = this.teamsData.find(t => t.id === toTeamId);
            if (!toTeam) return;

            this.switchTeamModal = {
                open: true,
                fopTaskId: this.mobileSwitchSelectTeamModal.fopTaskId,
                fromTeamId: this.mobileSwitchSelectTeamModal.fromTeamId,
                fromTeamName: fromTeam ? fromTeam.name : '',
                toTeamId: toTeam.id,
                toTeamName: toTeam.name,
                toTeamMembers: toTeam.members,
                tugas: this.mobileSwitchSelectTeamModal.tugas,
                technicianIds: [],
                searchTech: '',
                isSubmitting: false,
            };
        },

        // ── Delegasi event baris task papan (lihat komentar di kartu tim) ──
        onBoardClick(event, teamId) {
            const row = event.target.closest('[data-board-task]');
            if (!row) return;
            if (event.target.closest('[data-board-switch]')) {
                this.openMobileSwitchTeamModal(Number(row.dataset.boardTask), teamId, row.dataset.tugas);
                return;
            }
            this.openTeamDetail(teamId);
        },

        onBoardDragStart(event, teamId) {
            const row = event.target.closest?.('[data-board-task]');
            if (!row || !row.hasAttribute('data-draggable')) {
                event.preventDefault();
                return;
            }
            this.startTaskDrag(event, Number(row.dataset.boardTask), teamId, row.dataset.tugas);
            this._draggedRow = row;
            row.classList.add('opacity-40', 'border-dashed');
        },

        // ── Drag & Drop: Switch Task antar Team (Desktop) ───────────
        startTaskDrag(event, fopTaskId, fromTeamId, tugas) {
            this.dragging = { fopTaskId, fromTeamId, tugas };
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', String(fopTaskId));
        },

        // Native HTML5 drag & drop TIDAK auto-scroll begitu card tujuan
        // (mis. Team di baris paling bawah) ada di luar viewport — cursor
        // cuma mengirim event `dragover`, bukan `mousemove`, jadi gak ada
        // cara lain mendeteksi posisi kursor saat drag berlangsung selain
        // listener ini. Scroll target HARUS #main-content, bukan window:
        // layouts/app.blade.php bikin <html>/<body> `overflow-hidden`,
        // scrollbar beneran ada di <main id="main-content"> (overflow-y-auto)
        // — window.scrollBy() di sini cuma no-op. Dipasang sekali di window
        // (lihat initEchoListeners/init) supaya tetap kebaca walau cursor
        // lewat di atas card/children lain, jalan terus selama `dragging`
        // truthy, berhenti otomatis begitu endTaskDrag() mengosongkan
        // `dragging`.
        autoScrollOnDragOver(event) {
            if (!this.dragging) return;
            const scrollEl = document.getElementById('main-content');
            if (!scrollEl) return;
            const edge = 90;
            const maxSpeed = 22;
            const y = event.clientY;
            const vh = window.innerHeight;

            if (y < edge) {
                scrollEl.scrollBy(0, -Math.ceil(((edge - y) / edge) * maxSpeed));
            } else if (y > vh - edge) {
                scrollEl.scrollBy(0, Math.ceil(((y - (vh - edge)) / edge) * maxSpeed));
            }
        },

        endTaskDrag() {
            this._draggedRow?.classList.remove('opacity-40', 'border-dashed');
            this._draggedRow = null;
            this.dragging = null;
            this.dragOverTeamId = null;
        },

        onTeamDragOver(teamId) {
            if (!this.dragging || this.dragging.fromTeamId === teamId) return;
            this.dragOverTeamId = teamId;
        },

        onTeamDragLeave(teamId) {
            if (this.dragOverTeamId === teamId) this.dragOverTeamId = null;
        },

        onTeamDrop(toTeamId) {
            this.dragOverTeamId = null;
            if (!this.dragging || this.dragging.fromTeamId === toTeamId) {
                this.dragging = null;
                return;
            }

            const fromTeam = this.teamsData.find(t => t.id === this.dragging.fromTeamId);
            const toTeam = this.teamsData.find(t => t.id === toTeamId);
            if (!toTeam) {
                this.dragging = null;
                return;
            }

            this.switchTeamModal = {
                open: true,
                fopTaskId: this.dragging.fopTaskId,
                fromTeamId: this.dragging.fromTeamId,
                fromTeamName: fromTeam ? fromTeam.name : '',
                toTeamId: toTeam.id,
                toTeamName: toTeam.name,
                toTeamMembers: toTeam.members,
                tugas: this.dragging.tugas,
                technicianIds: [],
                searchTech: '',
                isSubmitting: false,
            };
            this.dragging = null;
        },

        toggleSwitchTeamTech(id) {
            const index = this.switchTeamModal.technicianIds.indexOf(id);
            if (index > -1) {
                this.switchTeamModal.technicianIds.splice(index, 1);
            } else {
                this.switchTeamModal.technicianIds.push(id);
                this.switchTeamModal.searchTech = '';
            }
        },

        submitSwitchTeam() {
            if (this.switchTeamModal.technicianIds.length === 0) return;
            this.switchTeamModal.isSubmitting = true;
            const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            fetch(`{{ url('/fop-tasks') }}/${this.switchTeamModal.fopTaskId}/switch-team`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token
                },
                body: JSON.stringify({
                    to_team_id: this.switchTeamModal.toTeamId,
                    technician_ids: this.switchTeamModal.technicianIds,
                })
            })
            .then(res => res.json())
            .then(data => {
                this.switchTeamModal.isSubmitting = false;
                if (data.success) {
                    this.showToast('success', data.message);
                    this.switchTeamModal.open = false;
                    this.refreshTeamsBoard();
                } else {
                    this.showToast('error', data.message || 'Gagal memindahkan task.');
                }
            })
            .catch(() => {
                this.switchTeamModal.isSubmitting = false;
                this.showToast('error', 'Terjadi kesalahan jaringan.');
            });
        },

        showToast(type, message) {
            if (window.Toast) {
                if (type === 'success') window.Toast.success('Berhasil', message);
                else if (type === 'error') window.Toast.error('Gagal', message);
                else if (type === 'warning') window.Toast.warning('Peringatan', message);
                else window.Toast.info('Informasi', message);
            } else {
                alert(message);
            }
        },

        init() {
            this.teamsData = this.readTeamsJson(document);
            this.initDeferredSurvey();
            this.initEchoListeners();
            window.pageListen(window, 'dragover', (e) => this.autoScrollOnDragOver(e));
        },

        readTeamsJson(doc) {
            const el = doc.getElementById('fop-teams-json');
            if (!el) return [];
            try { return JSON.parse(el.textContent); } catch (e) { return []; }
        },

        initDeferredSurvey() {
            this.$watch('activeTacticalTab', (tab) => {
                if (tab !== 'survey' || this.surveyMounted) return;
                this.surveyMounted = true;
                if (this.surveyStale) {
                    this.surveyStale = false;
                    this.$nextTick(() => this.refreshDashboardContainers());
                }
            });
        },

        // Container yang dipasang tertunda (tab Antrean Survey) ada di dalam
        // <template> pada halaman hasil fetch — getElementById dokumen tidak
        // menembus template.content, jadi cari juga di sana.
        findInFetchedDoc(doc, id) {
            const direct = doc.getElementById(id);
            if (direct) return direct;
            for (const tpl of doc.querySelectorAll('template')) {
                const found = tpl.content.querySelector('#' + id);
                if (found) return found;
            }
            return null;
        },

        initEchoListeners() {
            const popIds = @json($pops->pluck('id'));
            const bind = () => {
                popIds.forEach(popId => {
                    window.pageEcho(`fop.${popId}`)
                        .listen('TaskStarted', () => this.refreshTaskStats())
                        .listen('TaskCompleted', () => this.refreshTaskStats())
                        .listen('SurveyStarted', () => this.refreshDashboardContainers())
                        .listen('SurveyCompleted', () => this.refreshDashboardContainers())
                        .listen('InstallationStarted', () => this.refreshDashboardContainers())
                        .listen('InstallationCompleted', () => this.refreshDashboardContainers());
                });
            };

            if (window.Echo) {
                bind();
            } else {
                window.addEventListener('echo:ready', bind, { once: true });
            }
        },

        /**
         * TaskStarted/TaskCompleted — paling sering kejadian (tiap teknisi
         * mulai/selesai task sepanjang hari), jadi dikeluarkan dari
         * fetch(window.location.href) penuh ke endpoint sempit
         * fop.dashboard.panels (reuse cache stat 30s + partial existing,
         * bukan render ulang seluruh index()). Container lain
         * (antrian-survey/emergency-ticker/customer-pipeline-funnel) BELUM
         * dikonversi — tetap lewat refreshDashboardContainers() di bawah.
         */
        async refreshTaskStats() {
            try {
                const res = await fetch(`{{ route('fop.dashboard.panels') }}?targets=stat-cards,status-teknisi`);
                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');

                ['stat-cards-container', 'status-teknisi-container'].forEach(id => {
                    const el = document.getElementById(id);
                    const newEl = doc.getElementById(id);
                    if (el && newEl) {
                        el.innerHTML = newEl.innerHTML;
                        if (window.Alpine) window.Alpine.initTree(el);
                    }
                });
            } catch (e) {
                console.error('Auto-refresh error:', e);
            }
        },

        async refreshDashboardContainers() {
            try {
                const res = await fetch(window.location.href);
                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');

                if (!this.surveyMounted) this.surveyStale = true;

                ['stat-cards-container', 'antrian-survey-container', 'status-teknisi-container', 'emergency-ticker-container', 'customer-pipeline-funnel'].forEach(id => {
                    const el = document.getElementById(id);
                    const newEl = this.findInFetchedDoc(doc, id);
                    if (el && newEl) el.innerHTML = newEl.innerHTML;
                });
            } catch (e) {
                console.error('Auto-refresh error:', e);
            }
        },

        async refreshTeamsBoard() {
            try {
                const res = await fetch(window.location.href);
                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');

                const newBoard = doc.getElementById('fop-teams-board');
                const currentBoard = document.getElementById('fop-teams-board');
                if (doc.getElementById('fop-teams-json')) {
                    this.teamsData = this.readTeamsJson(doc);
                }

                if (newBoard && currentBoard && window.Alpine) {
                    currentBoard.outerHTML = newBoard.outerHTML;
                    window.Alpine.initTree(document.getElementById('fop-teams-board'));
                } else {
                    window.location.reload();
                }
            } catch (e) {
                console.error('Auto-refresh error:', e);
                window.location.reload();
            }
        },

    };
}
</script>
@endpush
@endsection
