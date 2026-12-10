@extends('layouts.app')

@section('title', 'Task FOP')

@section('content')
<div x-data="fopTaskPageHandler()" x-init="initTeamConflicts(); initFopTaskEchoListeners()" x-effect="document.body.classList.toggle('overflow-hidden', modal.open || teamConflictModal.open || teamSelectionModal.open || switchTechModal.open || cancelModal.open || filterDrawerOpen || bulkTeamModal.open)" class="px-3 sm:px-4 py-4 sm:py-6 max-w-12xl mx-auto space-y-4 sm:space-y-5 pb-20 md:pb-6">

    {{-- ══ Page Header ══ --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-4 py-1">
        <div>
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-lg bg-sky-500/10 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0">
                    <svg class="w-4.5 h-4.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                    </svg>
                </div>
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-slate-100 tracking-tight font-ui">Task FOP</h1>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1 font-ui">Kelola penugasan, status, dan prioritas task FOP yang sedang berjalan.</p>
            {{-- Filter cepat rekomendasi teknisi NOC (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md) --}}
            @php $filteringRecommendation = request('recommendation') === 'menunggu'; @endphp
            @if(($pendingRecommendationCount ?? 0) > 0 || $filteringRecommendation)
                <a href="{{ $filteringRecommendation ? route('fop-tasks.index') : route('fop-tasks.index', ['recommendation' => 'menunggu']) }}"
                   data-recommendation-filter
                   class="inline-flex items-center gap-1.5 mt-2 px-2.5 py-1 rounded-full text-[11px] font-semibold border transition-colors {{ $filteringRecommendation ? 'bg-amber-600 text-white border-amber-600 hover:bg-amber-700' : 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800/60 hover:bg-amber-100' }}">
                    Rekomendasi NOC menunggu tinjauan: <span data-recommendation-pending-count>{{ $pendingRecommendationCount }}</span>
                    @if($filteringRecommendation) <span aria-hidden="true">✕</span> @endif
                </a>
            @endif
        </div>
        
        {{-- Desktop Action Buttons --}}
        <div class="hidden sm:flex items-center gap-2">
            <button x-show="teamConflictModal.conflicts.length > 0" @click="teamConflictModal.open = true"
                    class="inline-flex items-center gap-2 bg-amber-50 dark:bg-amber-900/20 hover:bg-amber-100 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800/50 text-sm font-medium px-4 py-2 rounded-lg transition-colors shadow-2xs font-ui cursor-pointer"
                    style="display: none;">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                </svg>
                <span>Konflik Team (<span x-text="teamConflictModal.conflicts.length"></span>)</span>
            </button>
            <button @click="openCreateModal()"
                    class="inline-flex items-center gap-2 bg-sky-600 hover:bg-sky-700 text-white text-sm font-semibold px-4 py-2 rounded-lg transition-colors shadow-2xs font-ui cursor-pointer">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                Tambah Task FOP
            </button>
        </div>
    </div>

    @php
        $activeFiltersCount = count(array_filter(request()->only(['category', 'priority', 'pop_id', 'team_id'])));
        $currentStatus = request('status', '');
    @endphp

    {{-- ══ Interactive Team Roster Strip (Hari Ini) ══ --}}
    @if(isset($todayTeams) && $todayTeams->isNotEmpty())
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl p-3 sm:p-4 shadow-2xs font-ui">
            <div class="flex items-center justify-between mb-2.5">
                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Tim Kerja Hari Ini ({{ now()->translatedFormat('l, d M Y') }})</h2>
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">
                    <span class="font-bold text-slate-700 dark:text-slate-200">{{ $todayTeams->count() }}</span> Tim Aktif
                    @php
                        $standbyCount = $technicians->filter(fn($t) => ($t->today_task_count ?? 0) === 0)->count();
                    @endphp
                    @if($standbyCount > 0)
                        &middot; <span class="text-emerald-600 dark:text-emerald-400 font-semibold">{{ $standbyCount }} Teknisi Standby</span>
                    @endif
                </div>
            </div>
            <div class="flex items-center gap-2.5 overflow-x-auto pb-1 custom-scrollbar">
                @foreach($todayTeams as $teamItem)
                    @php
                        $isTeamSelected = request('team_id') == $teamItem['id'];
                    @endphp
                    <a href="{{ $isTeamSelected ? route('fop-tasks.index', request()->except(['team_id', 'page'])) : route('fop-tasks.index', array_merge(request()->except(['page']), ['team_id' => $teamItem['id']])) }}"
                       class="group shrink-0 p-2.5 rounded-lg border transition-all cursor-pointer text-left min-w-[170px] sm:min-w-[200px] {{ $isTeamSelected ? 'bg-sky-50 dark:bg-sky-950/40 border-sky-400 dark:border-sky-600 ring-2 ring-sky-500/20 shadow-xs' : 'bg-slate-50 dark:bg-slate-800/60 border-slate-200 dark:border-slate-700 hover:border-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700/50' }}">
                        <div class="flex items-center justify-between gap-1.5 mb-1.5">
                            <span class="text-xs font-bold text-slate-900 dark:text-slate-100 group-hover:text-sky-600 dark:group-hover:text-sky-400 transition-colors">{{ $teamItem['name'] }}</span>
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-mono font-bold {{ $teamItem['task_count'] > 0 ? 'bg-sky-100 dark:bg-sky-900/40 text-sky-700 dark:text-sky-300' : 'bg-slate-200 dark:bg-slate-700 text-slate-600' }}">{{ $teamItem['task_count'] }} Task</span>
                        </div>
                        <div class="flex flex-wrap gap-1">
                            @foreach($teamItem['members'] as $m)
                                <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[10px] bg-white dark:bg-slate-700 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-600 font-medium">
                                    {{ explode(' ', trim($m['name']))[0] }}
                                </span>
                            @endforeach
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ══ Quick Segmented Status Tabs (Horizontal Scroll on Mobile) ══ --}}
    <div class="flex items-center gap-2 overflow-x-auto pb-1 scrollbar-none -mx-1 px-1">
        <a href="{{ route('fop-tasks.index', array_merge(request()->except(['status', 'page']), ['status' => ''])) }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all shadow-2xs {{ empty($currentStatus) ? 'bg-sky-600 text-white shadow-sky-600/20' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-50' }}">
            <span>Semua Aktif</span>
            <span class="text-[10px] px-1.5 py-0.2 rounded-full {{ empty($currentStatus) ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-700 text-slate-500' }} font-mono">{{ $fopTasks->total() }}</span>
        </a>

        <a href="{{ route('fop-tasks.index', array_merge(request()->except(['status', 'page']), ['status' => 'terjadwal'])) }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all shadow-2xs {{ $currentStatus === 'terjadwal' ? 'bg-blue-600 text-white shadow-blue-600/20' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-50' }}">
            <span class="w-2 h-2 rounded-full bg-blue-400"></span>
            <span>Terjadwal</span>
        </a>

        <a href="{{ route('fop-tasks.index', array_merge(request()->except(['status', 'page']), ['status' => 'in_progress'])) }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all shadow-2xs {{ $currentStatus === 'in_progress' ? 'bg-amber-600 text-white shadow-amber-600/20' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-50' }}">
            <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
            <span>Sedang Dikerjakan</span>
        </a>

        <a href="{{ route('fop-tasks.index', array_merge(request()->except(['status', 'page']), ['status' => 'pending'])) }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all shadow-2xs {{ $currentStatus === 'pending' ? 'bg-yellow-600 text-white shadow-yellow-600/20' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-50' }}">
            <span class="w-2 h-2 rounded-full bg-yellow-400"></span>
            <span>Pending</span>
        </a>

        {{-- Lapor Nanti sengaja tab terpisah dari Pending: bukan antrian jadwal
             ulang, cuma buat dipantau (terkunci ke teknisi). --}}
        <a href="{{ route('fop-tasks.index', array_merge(request()->except(['status', 'page']), ['status' => 'lapor_nanti'])) }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all shadow-2xs {{ $currentStatus === 'lapor_nanti' ? 'bg-violet-600 text-white shadow-violet-600/20' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-50' }}">
            <span class="w-2 h-2 rounded-full bg-violet-400"></span>
            <span>Lapor Nanti</span>
        </a>

        <button x-show="teamConflictModal.conflicts.length > 0"
                @click="teamConflictModal.open = true"
                type="button"
                class="inline-flex sm:hidden items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold whitespace-nowrap bg-red-50 text-red-700 border border-red-200 dark:bg-red-950/40 dark:text-red-400 dark:border-red-900/50 animate-pulse cursor-pointer">
            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
            <span>Konflik (<span x-text="teamConflictModal.conflicts.length"></span>)</span>
        </button>
    </div>

    {{-- ══ Mobile Search & Filter Trigger Bar (Mobile View) ══ --}}
    <div class="block md:hidden">
        <form method="GET" action="{{ route('fop-tasks.index') }}" class="flex items-center gap-2">
            @if(request('status'))
                <input type="hidden" name="status" value="{{ request('status') }}">
            @endif
            @if(request('category'))
                <input type="hidden" name="category" value="{{ request('category') }}">
            @endif
            @if(request('priority'))
                <input type="hidden" name="priority" value="{{ request('priority') }}">
            @endif
            @if(request('pop_id'))
                <input type="hidden" name="pop_id" value="{{ request('pop_id') }}">
            @endif
            @if(request('team_id'))
                <input type="hidden" name="team_id" value="{{ request('team_id') }}">
            @endif

            <div class="relative flex-1">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari task, nama, atau issue..."
                       class="w-full text-xs pl-8 pr-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 placeholder:text-slate-400 focus:border-sky-500 focus:ring-1 focus:ring-sky-500 outline-none shadow-2xs font-ui">
                <svg class="w-4 h-4 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
            </div>

            <button type="button" @click="filterDrawerOpen = true"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 transition-colors shadow-2xs shrink-0 cursor-pointer">
                <svg class="w-4 h-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                </svg>
                <span>Filter</span>
                @if($activeFiltersCount > 0)
                    <span class="w-4 h-4 rounded-full bg-sky-600 text-white text-[10px] font-bold flex items-center justify-center">{{ $activeFiltersCount }}</span>
                @endif
            </button>
        </form>
    </div>

    {{-- ══ Desktop Filters Form (Desktop View) ══ --}}
    {{-- Dipasang hanya >=768px (±530 elemen, 518 opsi Desa) — mobile memakai
         drawer Filter. Pemasang: skrip di bawah tabel desktop. --}}
    <template data-mount-when="(min-width: 768px)">
    <form method="GET" action="{{ route('fop-tasks.index') }}" class="hidden md:flex flex-col gap-3 pb-2">
        <div class="grid grid-cols-2 md:grid-cols-6 gap-3">
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1.5 font-ui">Pencarian</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari Task..." class="w-full text-xs border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none placeholder:text-slate-400 text-slate-800 dark:text-slate-100 font-ui bg-white dark:bg-slate-800 shadow-2xs">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1.5 font-ui">Kategori</label>
                <select name="category" class="w-full text-xs border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 font-ui shadow-2xs">
                    <option value="">Semua</option>
                    @foreach($categories as $key => $val)
                        <option value="{{ $key }}" {{ request('category') === $key ? 'selected' : '' }}>{{ $key }} - {{ $val }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1.5 font-ui">Status</label>
                <select name="status" class="w-full text-xs border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 font-ui shadow-2xs">
                    <option value="">Semua (Aktif)</option>
                    <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>Draft</option>
                    <option value="terjadwal" {{ request('status') === 'terjadwal' ? 'selected' : '' }}>Terjadwal</option>
                    <option value="in_progress" {{ request('status') === 'in_progress' ? 'selected' : '' }}>Sedang Dikerjakan</option>
                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                    <option value="lapor_nanti" {{ request('status') === 'lapor_nanti' ? 'selected' : '' }}>Lapor Nanti</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1.5 font-ui">Prioritas</label>
                <select name="priority" class="w-full text-xs border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 font-ui shadow-2xs">
                    <option value="">Semua</option>
                    <option value="low" {{ request('priority') === 'low' ? 'selected' : '' }}>Low</option>
                    <option value="Medium" {{ request('priority') === 'Medium' ? 'selected' : '' }}>Medium</option>
                    <option value="High" {{ request('priority') === 'High' ? 'selected' : '' }}>High</option>
                    <option value="Urgent" {{ request('priority') === 'Urgent' ? 'selected' : '' }}>Urgent</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1.5 font-ui">Cabang</label>
                <select name="pop_id" class="w-full text-xs border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 font-ui shadow-2xs">
                    <option value="">Semua</option>
                    @foreach($cabangPops as $p)
                        <option value="{{ $p->id }}" {{ request('pop_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1.5 font-ui">Team</label>
                <select name="team_id" class="w-full text-xs border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 font-ui shadow-2xs">
                    <option value="">Semua</option>
                    @foreach($teams as $t)
                        <option value="{{ $t['id'] }}" {{ request('team_id') == $t['id'] ? 'selected' : '' }}>{{ $t['name'] }} ({{ $t['work_date'] }})</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="flex items-center justify-between mt-1">
            <span class="text-xs text-slate-500 dark:text-slate-400 font-ui">Menampilkan <span class="font-semibold text-slate-700 dark:text-slate-300 font-data">{{ $fopTasks->count() }}</span> dari <span class="font-semibold text-slate-700 dark:text-slate-300 font-data">{{ $fopTasks->total() }}</span> data</span>
            <div class="flex items-center gap-3">
                @if(request()->anyFilled(['search', 'category', 'status', 'priority', 'pop_id', 'team_id']))
                    <a href="{{ route('fop-tasks.index') }}" class="text-xs font-semibold text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 transition-colors font-ui">Reset</a>
                @endif
                <button type="submit" class="bg-slate-800 hover:bg-slate-900 text-white dark:bg-slate-700 dark:hover:bg-slate-600 text-xs font-semibold px-4 py-2 rounded-lg transition-colors font-ui shadow-2xs cursor-pointer">Filter</button>
            </div>
        </div>
    </form>
    </template>

    {{-- ══ Mobile Filter Drawer (Slide-Up Bottom Sheet on Mobile) ══ --}}
    {{-- Dipasang saat pertama dibuka — lihat initDeferredPanels(). --}}
    <template x-if="filterDrawerMounted">
    <div x-show="filterDrawerOpen"
         class="fixed inset-0 z-50 overflow-hidden flex items-end md:hidden p-0"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         style="display: none;">
        
        <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs" @click="filterDrawerOpen = false"></div>

        <div class="bg-surface border-t border-border w-full rounded-t-2xl shadow-2xl relative z-10 max-h-[85dvh] flex flex-col overflow-hidden font-ui"
             @click.away="filterDrawerOpen = false"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="translate-y-full"
             x-transition:enter-end="translate-y-0"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="translate-y-0"
             x-transition:leave-end="translate-y-full">

            <div class="px-5 py-3.5 border-b border-border flex items-center justify-between bg-surface-muted rounded-t-2xl shrink-0">
                <h3 class="text-sm font-bold text-text-main font-ui">Filter Task FOP</h3>
                <button type="button" @click="filterDrawerOpen = false" class="text-text-muted hover:text-text-main p-1 cursor-pointer">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form method="GET" action="{{ route('fop-tasks.index') }}" class="flex flex-col flex-1 min-h-0 overflow-hidden">
                <div class="p-5 overflow-y-auto space-y-4 flex-1 min-h-0 custom-scrollbar font-ui overscroll-contain">
                    @if(request('status'))
                        <input type="hidden" name="status" value="{{ request('status') }}">
                    @endif

                    <div>
                        <label class="block text-xs font-semibold text-text-secondary uppercase tracking-wider mb-1.5">Pencarian</label>
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari task / pelanggan..." class="w-full text-sm border border-border rounded-lg px-3 py-2 bg-surface text-text-main focus:ring-1 focus:ring-primary outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-text-secondary uppercase tracking-wider mb-1.5">Kategori</label>
                        <select name="category" class="w-full text-sm border border-border rounded-lg px-3 py-2 bg-surface text-text-main focus:ring-1 focus:ring-primary outline-none">
                            <option value="">Semua Kategori</option>
                            @foreach($categories as $key => $val)
                                <option value="{{ $key }}" {{ request('category') === $key ? 'selected' : '' }}>{{ $key }} - {{ $val }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-text-secondary uppercase tracking-wider mb-1.5">Prioritas</label>
                        <select name="priority" class="w-full text-sm border border-border rounded-lg px-3 py-2 bg-surface text-text-main focus:ring-1 focus:ring-primary outline-none">
                            <option value="">Semua Prioritas</option>
                            <option value="low" {{ request('priority') === 'low' ? 'selected' : '' }}>Low</option>
                            <option value="Medium" {{ request('priority') === 'Medium' ? 'selected' : '' }}>Medium</option>
                            <option value="High" {{ request('priority') === 'High' ? 'selected' : '' }}>High</option>
                            <option value="Urgent" {{ request('priority') === 'Urgent' ? 'selected' : '' }}>Urgent</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-text-secondary uppercase tracking-wider mb-1.5">Cabang</label>
                        <select name="pop_id" class="w-full text-sm border border-border rounded-lg px-3 py-2 bg-surface text-text-main focus:ring-1 focus:ring-primary outline-none">
                            <option value="">Semua Cabang</option>
                            @foreach($cabangPops as $p)
                                <option value="{{ $p->id }}" {{ request('pop_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-text-secondary uppercase tracking-wider mb-1.5">Team</label>
                        <select name="team_id" class="w-full text-sm border border-border rounded-lg px-3 py-2 bg-surface text-text-main focus:ring-1 focus:ring-primary outline-none">
                            <option value="">Semua Team</option>
                            @foreach($teams as $t)
                                <option value="{{ $t['id'] }}" {{ request('team_id') == $t['id'] ? 'selected' : '' }}>{{ $t['name'] }} ({{ $t['work_date'] }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="px-5 py-3.5 border-t border-border bg-surface-muted flex items-center justify-between gap-3 shrink-0">
                    <a href="{{ route('fop-tasks.index') }}" class="btn-secondary text-xs cursor-pointer">Reset</a>
                    <button type="submit" class="btn-primary text-xs cursor-pointer">Terapkan Filter</button>
                </div>
            </form>
        </div>
    </div>
    </template>

    {{-- ══ MOBILE TASK FEED (< 768px) ══ --}}
    {{-- Kartu (<768px) dan tabel (>=768px) dulu SAMA-SAMA dirender walau cuma
         satu yang tampil — ±1.400 elemen tersembunyi + direktif Alpine di tiap
         viewport (audit Lighthouse 2026-11-24). Sekarang di <template
         data-mount-when> dan dipasang sesuai lebar layar oleh skrip di bawah
         tabel; resize melintasi 768px memasang sisi lainnya sekali. --}}
    <div class="block md:hidden space-y-3.5" id="fop-tasks-mobile-feed">
        <template data-mount-when="(max-width: 767.98px)">
        @forelse($fopTasks as $task)
            @include('fop_tasks.partials.mobile-card', ['task' => $task, 'isHistory' => false])
        @empty
            <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl p-8 text-center text-slate-500 dark:text-slate-400">
                <svg class="w-10 h-10 mx-auto mb-3 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                </svg>
                <p class="text-xs font-bold text-slate-700 dark:text-slate-300 font-ui">Tidak ada task FOP aktif.</p>
                <p class="text-[11px] mt-1 text-slate-400 dark:text-slate-500 font-ui">Silakan buat task baru atau sesuaikan filter pencarian.</p>
            </div>
        @endforelse
        </template>
    </div>

    {{-- ══ DESKTOP TABLE PANEL (>= 768px) ══ --}}
    <div class="hidden md:block bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse" id="fopTaskTable">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-800/50 border-b border-slate-200 dark:border-slate-700 text-[11px] font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider">
                        <th class="w-8 px-2.5 py-2.5 text-center">
                            <input type="checkbox" @change="toggleSelectAll($event.target.checked)" :checked="isAllSelected()" class="w-3.5 h-3.5 rounded border-slate-300 dark:border-slate-600 dark:bg-slate-700 text-sky-600 focus:ring-sky-500 cursor-pointer">
                        </th>
                        @php $sortDir = request()->query('dir', 'asc'); @endphp
                        <x-sortable-th sort-key="category" label="Kategori" class="px-3 py-2.5" :current-sort="$activeSort" :current-dir="$sortDir" />
                        {{-- Tugas digeser ke posisi 3 (sebelum Tanggal) — sticky 3 kolom pertama
                             (CSS #fopTaskTable di resources/css/app.css) butuh kolom fixed
                             SALING NEMPEL dari kiri, jangan dibalik lagi ke urutan lama. --}}
                        <x-sortable-th sort-key="tugas" label="Tugas" class="px-3 py-2.5" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <x-sortable-th sort-key="task_date" label="Tanggal" class="px-3 py-2.5" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <x-sortable-th sort-key="area" label="Cabang" class="px-3 py-2.5" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <x-sortable-th sort-key="issue" label="Issue" class="px-3 py-2.5" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <th class="px-3 py-2.5">Teknisi</th>
                        <x-sortable-th sort-key="team" label="Team" class="px-3 py-2.5" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <x-sortable-th sort-key="status" label="Status" class="px-3 py-2.5" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <x-sortable-th sort-key="priority" label="Prioritas" class="px-3 py-2.5" :current-sort="$activeSort" :current-dir="$sortDir" />
                        <th class="px-3 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50 text-[11px] text-slate-700 dark:text-slate-300 font-ui">
                    <template data-mount-when="(min-width: 768px)">
                    @forelse($fopTasks as $task)
                        @php
                            $isTaskToday = $task->task_date && $task->task_date->isToday();
                            $isOverdue = $task->task_date && $task->task_date->isPast() && !in_array($task->status->value, ['selesai', 'dibatalkan']);
                        @endphp
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors align-top {{ $isOverdue ? 'border-l-4 border-l-rose-500 bg-rose-50/10 dark:bg-rose-950/20' : ($isTaskToday ? 'border-l-4 border-l-amber-500 bg-amber-50/15 dark:bg-amber-950/20' : '') }}" id="fop-task-row-{{ $task->id }}" data-pop-id="{{ $task->pop_id }}">
                            <td class="w-8 px-2.5 py-2 text-center" @click.stop>
                                <input type="checkbox" :checked="selectedTaskIds.includes({{ $task->id }})" @change="toggleSelectTask({{ $task->id }})" class="w-3.5 h-3.5 rounded border-slate-300 dark:border-slate-600 dark:bg-slate-700 text-sky-600 focus:ring-sky-500 cursor-pointer">
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-medium border {{ $task->category instanceof \App\Enums\TaskType ? $task->category->badgeClasses() : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-400' }}">
                                    {{ $task->category instanceof \App\Enums\TaskType ? $task->category->value : $task->category }}
                                </span>
                            </td>
                            <td class="px-3 py-2 min-w-[200px] whitespace-normal leading-tight">
                                <span class="font-medium text-slate-800 dark:text-slate-200">{{ $task->tugas }}</span>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap text-slate-600 dark:text-slate-400">
                                {{ $task->task_date ? $task->task_date->format('d/m/Y H:i') : '—' }}
                                @if($task->client_request_date)
                                    <br>
                                    @if($task->client_request_date->lte(\Illuminate\Support\Carbon::today()))
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-semibold bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-400 border border-red-100 dark:border-red-800/30 mt-0.5 animate-pulse">
                                            JADWAL HARI INI
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-medium bg-slate-50 dark:bg-slate-800/50 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700 mt-0.5">
                                            Permintaan — {{ $task->client_request_date->format('d/m/Y') }}
                                        </span>
                                    @endif
                                    @if($task->isScheduledPastClientDate())
                                        <br>
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-semibold bg-amber-50 dark:bg-amber-900/20 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800/40 mt-0.5">Jadwal lewat batas SLA</span>
                                    @endif
                                @endif
                            </td>
                            <td class="px-3 py-2 whitespace-normal leading-tight text-slate-600 dark:text-slate-400 min-w-[120px]">
                                {{ $task->pop?->name ?? '—' }}
                            </td>
                            <td class="px-3 py-2 min-w-[150px] whitespace-normal leading-tight text-red-600 dark:text-red-400">
                                {{ $task->issue ?? '—' }}
                            </td>
                            @include('fop_tasks.partials.row-cells', ['task' => $task])
                            @php
                                $canDeleteTask = !in_array($task->category->value, ['SURVEY', 'PSB'], true) && !$task->ticket;
                                // Lapor Nanti terkunci ke teknisi — Edit/Hapus/Prioritas disembunyikan.
                                $lockedFromFop = $task->status->isLockedFromFop();
                            @endphp
                            <td class="px-3 py-2 whitespace-nowrap">
                                @if($task->isScheduledForFutureClientDate())
                                    <span class="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded-full border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 mb-1">
                                        <svg class="h-3 w-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                        </svg>
                                        Dijadwalkan {{ \App\Support\IndonesianDate::date($task->client_request_date) }}
                                    </span>
                                @endif

                                @if($canEditFopTaskType && ! $lockedFromFop)
                                    <select @change="updatePriority({{ $task->id }}, $event.target.value)"
                                            x-data="{ currentPriority: '{{ $task->priority->value }}' }"
                                            x-model="currentPriority"
                                            class="text-[11px] font-medium rounded border px-2 py-1 outline-none focus:ring-1 focus:ring-blue-500 w-24 transition-colors duration-200 dark:bg-slate-800 dark:text-slate-200"
                                            :class="{
                                                'border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/80': currentPriority === 'low',
                                                'border-yellow-300 dark:border-yellow-700/60 text-yellow-800 dark:text-yellow-300 bg-yellow-50 dark:bg-yellow-950/40': currentPriority === 'Medium',
                                                'border-orange-300 dark:border-orange-700/60 text-orange-800 dark:text-orange-300 bg-orange-50 dark:bg-orange-950/40': currentPriority === 'High',
                                                'border-red-300 dark:border-red-700/60 text-red-700 dark:text-red-400 bg-red-50 dark:bg-red-900/30 font-bold': currentPriority === 'Urgent'
                                            }">
                                        <option value="low">Low</option>
                                        <option value="Medium">Medium</option>
                                        <option value="High">High</option>
                                        <option value="Urgent">Urgent</option>
                                    </select>
                                @elseif(! $task->isScheduledForFutureClientDate())
                                    <x-countdown-timer
                                        deadline="{{ $task->slaDeadline()->toIso8601String() }}"
                                        :total-seconds="$task->slaTotalSeconds()"
                                        label="SLA {{ $task->category->label() }}"
                                        :compact="true"
                                    />
                                @endif
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button" @click="copyWhatsAppFormat({
                                        task_number: '{{ $task->task_number }}',
                                        category: '{{ $task->category instanceof \App\Enums\TaskType ? $task->category->value : $task->category }}',
                                        tugas: @js($task->tugas),
                                        customer_name: @js($task->customer?->full_name ?? $task->ticket?->customer_name ?? $task->tugas),
                                        cid: '{{ $task->customer?->cid ?? $task->ticket?->customer?->cid ?? '—' }}',
                                        phone: '{{ $task->customer?->primary_phone ?? $task->ticket?->customer_phone ?? '—' }}',
                                        address: @js($task->customer?->address ?? $task->ticket?->customer_address ?? '—'),
                                        village: @js($task->village?->name ?? '—'),
                                        odp: '{{ $task->ticket?->customer_odp ?? '—' }}',
                                        issue: @js($task->issue ?? $task->ticket?->detail_keluhan ?? '—'),
                                        lat: '{{ $task->customer?->latitude ?? $task->ticket?->customer_latitude ?? '' }}',
                                        lng: '{{ $task->customer?->longitude ?? $task->ticket?->customer_longitude ?? '' }}'
                                    })"
                                    class="text-slate-400 dark:text-slate-400 hover:text-emerald-600 dark:hover:text-emerald-400 transition-colors bg-slate-100 dark:bg-slate-700/60 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 p-1.5 rounded cursor-pointer"
                                    title="Salin Format WA ke Teknisi">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                        </svg>
                                    </button>
                                    <a href="{{ route('fop-tasks.history.show', $task->id) }}"
                                       class="text-slate-400 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 transition-colors bg-slate-100 dark:bg-slate-700/60 hover:bg-slate-200 dark:hover:bg-slate-600 p-1.5 rounded"
                                       title="Detail Task">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </a>
                                    @if($lockedFromFop)
                                    <span class="text-[10px] font-semibold px-2 py-1 rounded border border-violet-200 text-violet-700 bg-violet-50 dark:border-violet-800/50 dark:text-violet-400 dark:bg-violet-900/20"
                                          title="Lapor Nanti — terkunci sampai teknisi mengirim laporan">
                                        Terkunci
                                    </span>
                                    @else
                                    <button @click="openEditModal({{ json_encode($task->editModalPayload()) }}, {{ json_encode($task->technicians->pluck('id')) }}, '{{ route('fop-tasks.update', $task->id) }}')"
                                            class="text-slate-400 dark:text-slate-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors bg-slate-100 dark:bg-slate-700/60 hover:bg-blue-50 dark:hover:bg-blue-950/40 p-1.5 rounded cursor-pointer"
                                            title="Edit">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                    </button>
                                    @if($canDeleteTask)
                                    <form action="{{ route('fop-tasks.destroy', $task->id) }}" method="POST" data-confirm="Apakah Anda yakin ingin menghapus Task FOP ini?" class="inline-block">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-slate-400 dark:text-slate-400 hover:text-red-600 dark:hover:text-red-400 transition-colors bg-slate-100 dark:bg-slate-700/60 hover:bg-red-50 dark:hover:bg-red-900/40 p-1.5 rounded cursor-pointer" title="Hapus">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </form>
                                    @elseif($task->ticket)
                                    <button type="button" disabled
                                            class="text-slate-300 dark:text-slate-600 bg-slate-50 dark:bg-slate-800/40 p-1.5 rounded cursor-not-allowed"
                                            title="Task dari Ticketing gak bisa dihapus — batalkan lewat Cancel kalau salah input.">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                    @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="px-3 py-10 text-center text-slate-500 dark:text-slate-400">
                                <svg class="w-8 h-8 mx-auto mb-3 text-slate-300 dark:text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                </svg>
                                <p class="text-[11px] font-medium">Tidak ada data task FOP.</p>
                                <p class="text-[10px] mt-1 text-slate-400 dark:text-slate-500">Silakan buat task baru atau ubah filter pencarian.</p>
                            </td>
                        </tr>
                    @endforelse
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        // Sticky kolom 1-3 tabel Task FOP (CSS di resources/css/app.css,
        // selector #fopTaskTable) — sama pola dengan List Pelanggan
        // (#customerTable), cuma 3 kolom (checkbox, Kategori, Tugas) & ambang
        // 768px karena tabel ini gak ikut disembunyikan di tablet portrait.
        // Gak ada drag-drop kolom di sini, tapi lebar kolom-1/2 tetap dibaca
        // dinamis lewat ResizeObserver (bukan angka fix) karena isinya beda2
        // per baris — --col1-w = offset kolom ke-2, --col12-w = offset kolom
        // ke-3 (kumulatif lebar kolom 1+2).
        (function () {
            const fopTable = document.getElementById('fopTaskTable');
            const headerCells = fopTable?.tHead?.rows[0]?.cells;
            const col1 = headerCells?.[0];
            const col2 = headerCells?.[1];
            if (col1 && col2 && typeof ResizeObserver !== 'undefined') {
                const sync = () => {
                    fopTable.style.setProperty('--col1-w', col1.offsetWidth + 'px');
                    fopTable.style.setProperty('--col12-w', (col1.offsetWidth + col2.offsetWidth) + 'px');
                };
                new ResizeObserver(sync).observe(col1);
                new ResizeObserver(sync).observe(col2);
                sync();
            }
        })();

        // Pasang kartu/tabel sesuai lebar layar — lihat komentar di atas
        // #fop-tasks-mobile-feed. Sinkron (sebelum Alpine start) supaya isi
        // yang terpasang ikut diinisialisasi komponen halaman; pemasangan
        // belakangan (resize) diinisialisasi MutationObserver Alpine.
        (function () {
            document.querySelectorAll('template[data-mount-when]').forEach(function (template) {
                const media = window.matchMedia(template.dataset.mountWhen);
                const mount = function () {
                    if (template.dataset.mounted === '1') {
                        return;
                    }
                    template.dataset.mounted = '1';
                    template.parentNode.insertBefore(template.content.cloneNode(true), template);
                };
                if (media.matches) {
                    mount();
                } else {
                    window.pageListen(media, 'change', function (event) {
                        if (event.matches) {
                            mount();
                        }
                    });
                }
            });
        })();
    </script>

    {{-- Pagination Links --}}
    @if($fopTasks->hasPages())
        <div class="mt-4">
            {{ $fopTasks->links() }}
        </div>
    @endif

    {{-- ══ Mobile Floating Action Button (FAB) on Mobile Screens ══ --}}
    <div class="fixed bottom-5 right-4 z-40 md:hidden flex flex-col items-end gap-2.5">
        <button x-show="teamConflictModal.conflicts.length > 0"
                @click="teamConflictModal.open = true"
                type="button"
                class="inline-flex items-center gap-2 bg-amber-500 text-white font-bold text-xs px-3.5 py-2.5 rounded-full shadow-lg shadow-amber-500/30 animate-bounce cursor-pointer"
                style="display: none;">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
            </svg>
            <span><span x-text="teamConflictModal.conflicts.length"></span> Konflik</span>
        </button>

        <button @click="openCreateModal()"
                type="button"
                class="inline-flex items-center gap-2 bg-sky-600 hover:bg-sky-700 text-white font-bold text-sm px-4 py-3 rounded-full shadow-xl shadow-sky-600/30 cursor-pointer active:scale-95 transition-transform">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
            </svg>
            <span>Tambah Task</span>
        </button>
    </div>

    {{-- ══ CREATE/EDIT TASK MODAL (Adaptive Fullscreen Mobile & Desktop Dialog) ══ --}}
    {{--
        h-dvh WAJIB di wrapper ini, BUKAN di kotak modal di bawahnya. `fixed inset-0`
        di-size browser mobile pakai large viewport, sedangkan unit dvh pakai
        small/dynamic viewport — begitu kotak modal punya height eksplisit sendiri
        (dulu: h-dvh di situ juga), flexbox `items-stretch` diabaikan (item dengan
        cross-size definit gak di-stretch) dan modal berhenti duluan sebelum dasar
        layar sungguhan, nyisain celah kosong di bawah footer sebesar toolbar browser.
        Samakan sumber tinggi di satu tempat (wrapper), kotak modal tinggal ngikut
        lewat stretch.
    --}}
    {{-- Dipasang saat pertama dibuka — lihat initDeferredPanels(). --}}
    <template x-if="modalMounted">
    <div x-show="modal.open"
         class="fixed inset-0 z-50 flex items-stretch md:items-center justify-center p-0 md:p-4 overflow-hidden h-dvh md:h-auto"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         style="display: none;">

        <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs" @click="modal.open = false"></div>

        <div class="bg-surface border-0 md:border border-border w-full md:h-auto max-w-full md:max-w-2xl lg:max-w-3xl rounded-none md:rounded-xl shadow-2xl relative z-10 max-h-dvh md:max-h-[85vh] flex flex-col overflow-hidden font-ui"
             @click.away="modal.open = false"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="translate-y-full md:translate-y-4 md:scale-95 md:opacity-0"
             x-transition:enter-end="translate-y-0 md:translate-y-0 md:scale-100 md:opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="translate-y-0 md:translate-y-0 md:scale-100 md:opacity-100"
             x-transition:leave-end="translate-y-full md:translate-y-4 md:scale-95 md:opacity-0">

            <div class="px-5 py-3.5 border-b border-border flex items-center justify-between bg-surface-muted rounded-none md:rounded-t-xl shrink-0">
                <h3 class="text-sm font-bold text-text-main font-ui" x-text="modal.isEdit ? 'Edit Task FOP' : 'Tambah Task FOP'"></h3>
                <button type="button" @click="modal.open = false" class="text-text-muted hover:text-text-main transition-colors p-1 cursor-pointer">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            {{--
                hx-boost="false" WAJIB. `<body hx-boost="true">` (layouts/app.blade.php)
                nge-boost form ini saat htmx pertama proses DOM — waktu itu modal masih
                tertutup, formAction masih default (route store, "/fop-tasks" tanpa id).
                htmx nyimpen target itu di cache internalnya dan TIDAK baca ulang attribute
                `action` pas Alpine update-nya belakangan (openEditModal() ganti ke
                "/fop-tasks/{id}"). Akibatnya: DOM attribute kelihatan benar, tapi XHR
                yang beneran jalan tetep ke URL store lama → 405 (bug "assign teknisi
                simpan tidak terjadi apa-apa", ditemukan 2026-11-09). Form ini sudah
                dihandle penuh oleh @submit Alpine di bawah, gak butuh boost htmx.
            --}}
            <form :action="formAction" method="POST" enctype="multipart/form-data" hx-boost="false"
                  class="flex flex-col flex-1 min-h-0 overflow-hidden"
                  @submit="
                      if (!$el.getAttribute('action')) {
                          $event.preventDefault();
                          if (window.Toast) {
                              window.Toast.error('Aksi Gagal', 'Target penyimpanan task tidak dikenal. Tutup modal dan muat ulang halaman.');
                          }
                          return;
                      }
                      isSubmitting = true;
                  ">
                <div class="p-4 sm:p-5 overflow-y-auto space-y-4 flex-1 min-h-0 custom-scrollbar font-ui overscroll-contain">
                    @csrf
                    <template x-if="modal.isEdit">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Tipe Task <span class="text-error">*</span></label>
                            <select name="category" x-model="modal.data.category"
                                    @change="onCategoryChange(); resetInfraScope(); infraScope.ready = true; if (isInfraCategory && modal.data.pop_id) loadInfraScopeLevel('mini_pop', modal.data.pop_id)"
                                    :disabled="isEditingLockedSurveyPsb || isEditingLinkedTicket || (modal.isEdit && !canEditCategory)"
                                    required
                                    class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted">
                                <option value="">Pilih Tipe</option>
                                <template x-for="[key, val] in Object.entries(availableCategories)" :key="key">
                                    <option :value="key" x-text="key + ' - ' + val"></option>
                                </template>
                            </select>
                            <template x-if="isEditingLockedSurveyPsb || isEditingLinkedTicket || (modal.isEdit && !canEditCategory)">
                                <input type="hidden" name="category" :value="modal.data.category">
                            </template>
                            <p class="mt-1 text-[10px] text-text-muted" x-show="isEditingLockedSurveyPsb && modal.data.category !== 'DEAC'">Task Survey/Pemasangan tidak bisa diedit dari sini — hanya lewat alur Registrasi Pelanggan.</p>
                            <p class="mt-1 text-[10px] text-text-muted" x-show="isEditingLockedSurveyPsb && modal.data.category === 'DEAC'">Task Ambil Modem tidak bisa diedit dari sini — asalnya dari tombol "Ambil Alat" di List Putus Langganan.</p>
                            <p class="mt-1 text-[10px] text-text-muted" x-show="isEditingLinkedTicket">Tipe gak bisa diubah — task ini nyambung ke Ticket, tipe-nya ngikut tipe ticket-nya.</p>
                            <p class="mt-1 text-[10px] text-text-muted" x-show="!isEditingLockedSurveyPsb && !isEditingLinkedTicket && modal.isEdit && !canEditCategory">Anda tidak punya izin ubah tipe task.</p>
                            <p class="mt-1 text-[10px] text-text-muted" x-show="!modal.isEdit && !isTicketMode">Survey &amp; Pemasangan Baru otomatis dibuat saat Registrasi Pelanggan. Ambil Modem otomatis dibuat lewat tombol "Ambil Alat" di List Putus Langganan.</p>
                            <p class="mt-1 text-[10px] text-primary font-medium" x-show="isTicketMode && !modal.isEdit">Tipe ini ikut alur Ticketing — cari pelanggan lewat CID di bawah, data pelanggan terisi otomatis.</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Tanggal & Waktu <span class="text-error">*</span></label>
                            <input type="datetime-local" name="task_date" x-model="modal.data.task_date" @change="onTaskDateChange()" required class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted font-mono">
                        </div>
                    </div>

                    {{-- POP/Desa: cuma buat tipe non-Ticketing --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" x-show="!isTicketMode">
                        <div>
                            <label class="block text-xs font-semibold text-text-secondary mb-1">POP / Cabang <span class="text-error">*</span></label>
                            <select name="pop_id" x-model="modal.data.pop_id" @change="resetInfraScope(); infraScope.ready = true; if (isInfraCategory) loadInfraScopeLevel('mini_pop', modal.data.pop_id)" :disabled="isEditingLockedSurveyPsb" :required="!isTicketMode" class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted">
                                <option value="">Pilih Cabang</option>
                                <template x-for="pop in (isInfraCategory ? cabangPopsData : popsData)" :key="pop.id">
                                    <option :value="String(pop.id)" x-text="pop.name"></option>
                                </template>
                            </select>
                        </div>
                        {{-- ADHOC-330: pekerjaan jaringan menempel ke titik/kabel, bukan desa
                             pelanggan — Desa disembunyikan & tidak dikirim untuk O-REQ/INFR. --}}
                        <div x-show="!isInfraCategory">
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Area (Desa) <span class="text-error">*</span></label>
                            <select name="village_id" x-model="modal.data.village_id" :disabled="isEditingLockedSurveyPsb || isInfraCategory" :required="!isTicketMode && !isInfraCategory" class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted">
                                <option value="">Pilih Desa</option>
                                @foreach($villages as $v)
                                    <option value="{{ $v->id }}">{{ $v->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Akar scope hanya INFR REQ (rancangan hierarki §10.3): pilihan
                         terdalam yang terisi menjadi batas subtree laporan teknisi.
                         Opsi dari server per induk; kosong = scope berhenti di tingkat atasnya.
                         O-REQ tidak punya card ini — dikunci ke Cabang saja. --}}
                    <div x-show="isInfrPlanCategory && !isTicketMode" x-cloak class="border border-border rounded-lg px-3 py-3"
                         data-scope-options-url="{{ route('fop-tasks.infrastructure-scope-options') }}" x-ref="infraScopeBox">
                        {{-- Dulu "Lokasi kerja (akar scope)" + 5 dropdown wajib klik: istilah
                             kode & jaringan yang tidak dipahami FOP, sering salah pilih titik
                             (temuan user 2026-11-24, ADHOC-323). Sekarang satu kotak cari +
                             satu kalimat hasil; dropdown bertingkat cuma cadangan "Pilih manual".
                             Aturan area kerja TIDAK berubah — nilai tetap dikirim lewat hidden
                             scope_*_id di bawah. --}}
                        {{-- ADHOC-326: FOP bisa menjadwalkan ke KABEL (A → B). Area kerja
                             dihitung server dari kedua ujung — FOP tidak memilih area
                             manual, karena area salah pilih (cuma ODP A) itulah yang
                             membuat laporan kabel ODP A → ODP B buntu.
                             --}}
                        <fieldset class="mb-3">
                            <legend class="block text-xs font-semibold text-text-secondary">Yang dikerjakan</legend>
                            <div class="mt-1 flex flex-wrap gap-4 text-sm text-text-main">
                                <label class="inline-flex items-center gap-1.5"><input type="radio" value="point" x-model="infraWorkMode" @change="chooseInfraWorkMode('point')"> Titik jaringan</label>
                                <label class="inline-flex items-center gap-1.5"><input type="radio" value="cable" x-model="infraWorkMode" @change="chooseInfraWorkMode('cable')"> Kabel</label>
                            </div>
                        </fieldset>
                        <div x-show="infraWorkMode === 'cable'" x-cloak>
                            <label for="infra-cable-search" class="block text-xs font-semibold text-text-secondary">Kabel</label>
                            <p class="mt-0.5 text-[11px] text-text-muted">Ketik kode kabel atau kode ODP/node ujungnya. Kabel baru dibuat dulu di Master Kabel.</p>
                            <div class="relative mt-2" @click.outside="infraCable.open = false">
                                <input type="search" id="infra-cable-search" x-model="infraCable.q" @input.debounce.300ms="searchInfraCable()"
                                       @focus="searchInfraCable()"
                                       @keydown.enter.prevent @keydown.escape="infraCable.open = false"
                                       :disabled="!modal.data.pop_id" autocomplete="off" placeholder="Contoh: DC-8C-I1-1 · ODP I1-1"
                                       class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted">
                                <div x-show="infraCable.open" x-cloak class="absolute z-30 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-border bg-surface shadow-lg">
                                    <template x-for="option in infraCable.results" :key="option.id">
                                        <button type="button" @click="chooseInfraCable(option)" class="block w-full px-3 py-2 text-left hover:bg-surface-muted">
                                            <span class="block text-sm font-medium text-text-main font-mono" x-text="option.code"></span>
                                            <span class="block text-[11px] text-text-muted" x-text="option.route + ' · ' + option.status"></span>
                                        </button>
                                    </template>
                                    <p x-show="infraCable.searched && !infraCable.results.length" class="px-3 py-2 text-xs text-text-muted">Kabel tidak ditemukan di Cabang ini.</p>
                                </div>
                            </div>
                            <div class="mt-3" role="status" aria-live="polite">
                                <template x-if="infraCable.picked">
                                    <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200">
                                        <p class="font-semibold">✅ Teknisi bekerja di kabel <span x-text="infraCable.picked.label"></span></p>
                                        <p class="mt-1">Teknisi boleh mencatat di kedua ujung kabel; area kerja diatur otomatis.</p>
                                        <button type="button" @click="infraCable.picked = null" class="mt-1 text-[11px] font-medium underline">Hapus pilihan</button>
                                    </div>
                                </template>
                                <p x-show="!infraCable.picked" class="rounded-lg border border-border bg-surface-muted px-3 py-2 text-xs text-text-secondary">Belum ada kabel dipilih.</p>
                            </div>
                        </div>
                        <div x-show="infraWorkMode === 'point'">
                        <label for="infra-scope-search" class="block text-xs font-semibold text-text-secondary">Titik yang dikerjakan</label>
                        <p class="mt-0.5 text-[11px] text-text-muted">Ketik nama Mini POP, OLT/Switch, Slot, PON, atau ODP tempat teknisi bekerja. Boleh beberapa kata, mis. "OLT4 PON 1".</p>
                        <div class="relative mt-2" @click.outside="infraScopeSearch.open = false">
                            <input type="search" id="infra-scope-search" x-model="infraScopeSearch.q" @input.debounce.300ms="searchInfraScope()"
                                   @focus="infraScopeSearch.open = infraScopeSearch.results.length > 0" @keydown.enter.prevent @keydown.escape="infraScopeSearch.open = false"
                                   :disabled="!modal.data.pop_id" autocomplete="off" placeholder="Contoh: ODP I1-1 · OLT4 · OLT4 PON 1"
                                   class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted">
                            <div x-show="infraScopeSearch.open" x-cloak class="absolute z-30 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-border bg-surface shadow-lg">
                                <template x-for="option in infraScopeSearch.results" :key="option.type + '-' + option.id">
                                    <button type="button" @click="applyInfraScopePath(option.path)" class="block w-full px-3 py-2 text-left hover:bg-surface-muted">
                                        <span class="flex items-center gap-2">
                                            <span class="shrink-0 rounded bg-surface-muted px-1.5 py-0.5 text-[10px] font-semibold uppercase text-text-secondary" x-text="infraScopeTypeName(option.type)"></span>
                                            <span class="text-sm font-medium text-text-main" x-text="infraScopeTitle(option.label)"></span>
                                        </span>
                                        <span class="block text-[11px] text-text-muted" x-text="infraScopeTrail(option.label)"></span>
                                    </button>
                                </template>
                                <p x-show="infraScopeSearch.searched && !infraScopeSearch.results.length" class="px-3 py-2 text-xs text-text-muted">Tidak ditemukan. Coba ketik sebagian nama saja, mis. "I1-1".</p>
                            </div>
                            <p x-show="!modal.data.pop_id" class="mt-1 text-[11px] text-text-muted">Pilih Cabang dulu.</p>
                        </div>
                        <div x-show="modal.data.pop_id" class="mt-3" role="status" aria-live="polite">
                            <p x-show="!infraScope.ready" class="text-[11px] text-text-muted">Memuat pilihan…</p>
                            <template x-if="infraScope.ready && infraScopeChosen()">
                                <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200">
                                    <p class="font-semibold">✅ Teknisi bekerja di <span x-text="infraScopeChosen().title"></span></p>
                                    <p class="mt-0.5 text-[11px] opacity-80" x-text="'(' + infraScopeChosen().trail + ')'"></p>
                                    <p class="mt-1">Teknisi juga boleh mencatat di titik yang menempel di <span x-text="infraScopeChosen().title"></span>.</p>
                                    {{-- ADHOC-325: area ODP A sudah cukup untuk kabel ODP A → ODP B
                                         satu PON (B otomatis jadi anak A saat laporan) — FOP tidak
                                         perlu melebarkan area ke PON. --}}
                                    <p x-show="infraScopeChosen().level === 'odp'" class="mt-1">Termasuk menyambung kabel dari <span x-text="infraScopeChosen().title"></span> ke ODP lain di PON yang sama.</p>
                                    <button type="button" @click="clearInfraScope()" class="mt-1 text-[11px] font-medium underline">Hapus pilihan</button>
                                </div>
                            </template>
                            {{-- T6 ADHOC-331 (disetujui user 2026-11-28): area di PON 1 padahal
                                 ODP targetnya sudah ada → teknisi menebak ODP mana (TASK-000327).
                                 Saran, bukan wajib: satu klik menurunkan area ke titik target. --}}
                            <div x-show="infraScope.ready && infraScopeDeeper()" x-cloak class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
                                <p class="font-semibold"><span x-text="infraScopeChosen()?.title"></span> punya <span x-text="infraScopeDeeper()?.total"></span> <span x-text="infraScopeDeeper()?.name"></span>. Pilih <span x-text="infraScopeDeeper()?.name"></span> targetnya supaya teknisi tidak menebak:</p>
                                <div class="mt-1.5 flex flex-wrap gap-1.5">
                                    <template x-for="option in (infraScopeDeeper()?.options || [])" :key="option.id">
                                        <button type="button" @click="pickInfraScopeDeeper(option)" class="rounded border border-amber-300 bg-white px-2 py-1 font-medium text-amber-900 hover:bg-amber-100 dark:border-amber-800 dark:bg-transparent dark:text-amber-100" x-text="option.label"></button>
                                    </template>
                                </div>
                                <p x-show="infraScopeDeeper()?.total > infraScopeDeeper()?.options.length" class="mt-1">Lainnya: ketik namanya di kotak cari di atas.</p>
                                <p class="mt-1 opacity-80">Biarkan bila pekerjaannya memang di <span x-text="infraScopeChosen()?.title"></span> sendiri.</p>
                            </div>
                            <p x-show="infraScope.ready && !infraScopeChosen()" class="rounded-lg border border-border bg-surface-muted px-3 py-2 text-xs text-text-secondary">
                                Belum dipilih. Tanpa pilihan, teknisi boleh mencatat di seluruh Cabang <span x-text="infraScopeCabangName()"></span>.
                            </p>
                        </div>
                        <details class="mt-3 text-[11px] text-text-secondary">
                            <summary class="cursor-pointer font-medium text-primary">Pilih manual</summary>
                            <div class="mt-2 grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <template x-for="level in infraScopeLevels" :key="level">
                                    <label class="block text-[11px] font-medium text-text-secondary">
                                        <span x-text="infraScopeNames[level]"></span>
                                        <select x-model="infraScope.values[level]" @change="infraScopeChanged(level)"
                                                :disabled="!infraScopeEnabled(level)"
                                                class="mt-1 w-full text-sm bg-surface text-text-main border border-border rounded-lg px-2 py-1.5 disabled:bg-surface-muted disabled:text-text-muted">
                                            <option value="" x-text="infraScopeNoneLabel(level)"></option>
                                            <template x-for="option in infraScope.states[level].options" :key="option.id">
                                                <option :value="String(option.id)" x-text="option.label" :selected="String(option.id) === infraScope.values[level]"></option>
                                            </template>
                                        </select>
                                    </label>
                                </template>
                            </div>
                        </details>
                        </div>
                        {{-- Tindakan (ADHOC-330, wajib sejak 2026-12-08): ditetapkan FOP, teknisi
                             hanya mengisi detailnya. fieldset disabled = tidak terkirim untuk O-REQ. --}}
                        <fieldset x-show="isInfrPlanCategory" :disabled="!isInfrPlanCategory" class="mt-4 border-t border-border pt-3">
                            <legend class="block text-xs font-semibold text-text-secondary">Tindakan <span class="text-error">*</span></legend>
                            <p class="mt-0.5 text-[11px] text-text-muted">Teknisi hanya mengisi detail tindakan ini di laporan (barang, kabel, atau port).</p>
                            <select name="infra_plan_action_type" x-model="modal.data.infra_plan_action_type" :required="isInfrPlanCategory"
                                    class="mt-2 w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary">
                                <option value="">Pilih tindakan</option>
                                <template x-for="action in infraPlanActions" :key="action.value">
                                    <option :value="action.value" x-text="action.label" :selected="action.value === modal.data.infra_plan_action_type"></option>
                                </template>
                            </select>
                            {{-- T6: tindakan kabel tanpa kabel terpilih = teknisi mencari ruas sendiri. --}}
                            <div x-show="infraPlanNeedsCable()" x-cloak class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
                                <p>Tindakan kabel: pilih kabelnya supaya teknisi langsung tahu ruas mana yang dikerjakan.</p>
                                <button type="button" x-show="infraWorkMode !== 'cable'" @click="chooseInfraWorkMode('cable')" class="mt-1 font-semibold underline">Pilih kabel</button>
                            </div>
                        </fieldset>
                        {{-- Kabel dikirim kosong saat mode Titik supaya pilihan kabel lama
                             di modal Edit benar-benar terhapus (server: kabel menang atas titik). --}}
                        <input type="hidden" name="scope_infrastructure_cable_id" :value="infraWorkMode === 'cable' && infraCable.picked ? infraCable.picked.id : ''" :disabled="!isInfrPlanCategory || isTicketMode || !((infraWorkMode === 'cable' && infraCable.picked) || infraScope.ready)">
                        {{-- Hidden scope HANYA dikirim setelah dropdown selesai dimuat
                             (infraScope.ready). Tanpa ini, simpan cepat di modal Edit
                             sebelum fetch async selesai mengirim semua tingkat kosong dan
                             server melebarkan akar scope ke POP Cabang diam-diam. --}}
                        <template x-if="isInfrPlanCategory && !isTicketMode && infraScope.ready">
                            <div>
                                <template x-for="level in infraScopeLevels" :key="'hidden-'+level">
                                    <input type="hidden" :name="'scope_' + level + '_id'" :value="infraScope.values[level]">
                                </template>
                            </div>
                        </template>
                    </div>

                    {{-- Tugas/Issue generik: cuma buat tipe non-Ticketing --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" x-show="!isTicketMode">
                        <div class="relative" @click.away="customerSearchResults = []">
                            {{-- ADHOC-330: INFR tidak punya pelanggan — judul boleh kosong,
                                 server menyusunnya dari rencana + titik/kabel. --}}
                            <label class="block text-xs font-semibold text-text-secondary mb-1">
                                <span x-show="!isInfrPlanCategory">Penugasan / Pelanggan <span class="text-error">*</span></span>
                                <span x-show="isInfrPlanCategory" x-cloak>Judul tugas <span class="font-normal text-text-muted">(opsional — kosong = dibuat otomatis)</span></span>
                            </label>
                            <input type="text" name="tugas" x-model="modal.data.tugas"
                                   @input.debounce.300ms="if (!isInfrPlanCategory) searchCustomer()"
                                   @keydown.escape="customerSearchResults = []"
                                   autocomplete="off"
                                   :disabled="isEditingLockedSurveyPsb"
                                   :required="!isTicketMode && !isInfrPlanCategory"
                                   :placeholder="isInfrPlanCategory ? 'Mis. Pasang ODP baru · ODP-A' : 'Ketik tugas / nama...'" class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted">

                            <div x-show="!isEditingLockedSurveyPsb && customerSearchResults.length > 0" class="absolute z-50 w-full bg-surface border border-border rounded-lg mt-1 max-h-48 overflow-y-auto shadow-lg" style="display: none;">
                                <template x-for="c in customerSearchResults" :key="c.id">
                                    <button type="button" @click="selectCustomer(c)" class="w-full text-left px-3 py-2 text-sm bg-surface hover:bg-surface-muted text-text-main border-b border-border last:border-0 outline-none">
                                        <span class="font-medium text-text-secondary" x-text="c.label"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Issue / Masalah <span class="text-error">*</span></label>
                            <input type="text" name="issue" x-model="modal.data.issue" placeholder="Contoh: FO CUT..." :required="!isTicketMode" class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted">
                        </div>
                    </div>

                    <input type="hidden" name="customer_id" :value="modal.data.customer_id">
                    <input type="hidden" name="origin" value="fop_tasks">
                    <input type="hidden" name="type" :value="modal.data.category" :disabled="!isTicketMode">

                    {{-- Mode Ticketing (MTN/C-REQ): CID lookup + panel auto-fill --}}
                    <div x-show="isTicketMode" class="space-y-4">
                        <div class="relative" @click.away="ticketCustomerResults = []" x-show="!isEditingLinkedTicket">
                            <label class="block text-xs font-semibold text-text-secondary mb-1">CID / Pelanggan <span class="text-error">*</span></label>
                            <input type="text" x-model="ticketCidQuery" @input.debounce.300ms="searchTicketCustomer()"
                                   :disabled="ticketSelectedCustomer !== null"
                                   placeholder="Ketik CID atau nama pelanggan..."
                                   class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted">

                            <div x-show="ticketCustomerResults.length > 0 && !ticketSelectedCustomer" class="absolute z-50 w-full bg-surface border border-border rounded-lg mt-1 max-h-48 overflow-y-auto shadow-lg" style="display: none;">
                                <template x-for="c in ticketCustomerResults" :key="c.id">
                                    <button type="button" @click="pickTicketCustomer(c)" class="w-full text-left px-3 py-2 text-sm bg-surface hover:bg-surface-muted text-text-main border-b border-border last:border-0 outline-none">
                                        <span x-text="c.label"></span>
                                    </button>
                                </template>
                            </div>
                            <p x-show="ticketSearching" class="text-[10px] text-text-muted mt-1">Mencari...</p>
                        </div>

                        <p class="text-xs font-medium text-text-secondary" x-show="isEditingLinkedTicket">
                            CID / Pelanggan <span class="text-[10px] font-normal text-text-muted">(terkunci ke Ticket <span class="font-mono" x-text="modal.data.ticket?.ticket_number"></span> — ganti pelanggan lewat Ticketing)</span>
                        </p>

                        <div x-show="ticketSelectedCustomer" class="border border-border rounded-lg bg-surface-muted overflow-hidden">
                            <div class="flex items-center justify-between px-3 py-2 bg-surface border-b border-border">
                                <span class="text-xs font-semibold text-text-secondary">Data Pelanggan</span>
                                <button type="button" @click="clearTicketCustomer()" class="text-xs text-primary hover:underline font-semibold" x-show="!isEditingLinkedTicket">Ganti</button>
                            </div>
                            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2 p-3 text-xs">
                                <div><dt class="text-text-muted">CID</dt><dd class="font-medium text-text-main" x-text="ticketSelectedCustomer?.cid || '—'"></dd></div>
                                <div><dt class="text-text-muted">Nama</dt><dd class="font-medium text-text-main" x-text="ticketSelectedCustomer?.nama || '—'"></dd></div>
                                <div class="sm:col-span-2"><dt class="text-text-muted">Alamat</dt><dd class="font-medium text-text-main" x-text="ticketSelectedCustomer?.alamat || '—'"></dd></div>
                                <div><dt class="text-text-muted">No. HP</dt><dd class="font-medium text-text-main" x-text="ticketSelectedCustomer?.no_hp || '—'"></dd></div>
                                <div><dt class="text-text-muted">POP / Cabang</dt><dd class="font-medium text-text-main" x-text="ticketSelectedCustomer?.pop || '—'"></dd></div>
                                <div><dt class="text-text-muted">ODP</dt><dd class="font-medium text-text-main" x-text="ticketSelectedCustomer?.odp || '—'"></dd></div>
                                <div><dt class="text-text-muted">Paket</dt><dd class="font-medium text-text-main" x-text="ticketSelectedCustomer?.paket || '—'"></dd></div>
                                <div><dt class="text-text-muted">Perangkat Pelanggan</dt><dd class="font-medium text-text-main" x-text="ticketSelectedCustomer?.perangkat || '—'"></dd></div>
                                <div>
                                    <dt class="text-text-muted">Koordinat</dt>
                                    <dd class="font-medium text-text-main">
                                        <template x-if="ticketSelectedCustomer?.maps_url">
                                            <a :href="ticketSelectedCustomer.maps_url" target="_blank" rel="noopener" class="text-primary hover:underline font-medium" x-text="ticketSelectedCustomer.koordinat"></a>
                                        </template>
                                        <template x-if="!ticketSelectedCustomer?.maps_url"><span>—</span></template>
                                    </dd>
                                </div>
                            </dl>
                        </div>

                        <div x-show="!modal.isEdit">
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Detail Keluhan <span class="text-error">*</span></label>
                            <textarea name="detail_keluhan" x-model="modal.data.detail_keluhan" rows="3" :required="isTicketMode && !modal.isEdit" maxlength="2000" placeholder="Jelaskan keluhan pelanggan..." class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary"></textarea>
                        </div>
                        <div x-show="!modal.isEdit">
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Catatan Teknis</label>
                            <textarea name="catatan_teknis" x-model="modal.data.catatan_teknis" rows="2" maxlength="2000" placeholder="Redaman, indikasi penyebab, dll (opsional)" class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary"></textarea>
                        </div>
                        <div x-show="modal.isEdit">
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Detail Keluhan</label>
                            <div class="w-full text-sm text-text-main bg-surface-muted border border-border rounded-lg px-3 py-2 whitespace-pre-line" x-text="modal.data.detail_keluhan || '—'"></div>
                        </div>
                        <div x-show="modal.isEdit">
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Catatan Teknis</label>
                            <div class="w-full text-sm text-text-main bg-surface-muted border border-border rounded-lg px-3 py-2 whitespace-pre-line" x-text="modal.data.catatan_teknis || '—'"></div>
                        </div>
                        <div x-show="!modal.isEdit">
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Lampiran</label>
                            <input type="file" name="attachments[]" multiple accept="image/*,application/pdf"
                                   class="w-full text-xs text-text-secondary file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-surface-muted file:text-text-main hover:file:bg-border file:cursor-pointer">
                            <p class="text-[10px] text-text-muted mt-1">Maks. 5 file, tiap file maks. {{ \App\Support\UploadLimit::label() }}. Format: JPG, PNG, WEBP, PDF.</p>
                        </div>
                    </div>

                    {{-- ══ TEKNISI & PENJADWALAN SECTION (UX TERPADU & REALTIME WORKLOAD) ══ --}}
                    <div class="border border-border/80 rounded-xl bg-surface-muted/30 p-4 space-y-3.5 shadow-2xs">
                        
                        {{-- Section Header & Realtime Workload Summary Bar --}}
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-2.5 border-b border-border/60">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="inline-flex items-center justify-center w-5 h-5 rounded-md bg-primary/10 text-primary text-xs font-bold">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                                        </svg>
                                    </span>
                                    <label class="text-xs font-bold text-text-main uppercase tracking-wider">
                                        Pilih &amp; Jadwalkan Teknisi <span class="text-error normal-case" x-show="techsRequired">*</span>
                                    </label>
                                </div>
                                <p class="text-[11px] text-text-muted mt-0.5 flex items-center gap-1.5 font-medium flex-wrap">
                                    <span>Jadwal:</span>
                                    <span class="font-bold text-text-secondary font-mono" x-text="formatDatePreview(modal.data.task_date)"></span>
                                    <span x-show="techAvailabilityLoading" class="inline-flex items-center gap-1 text-[10px] text-primary">
                                        <svg class="animate-spin w-3 h-3" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                        Memeriksa ketersediaan...
                                    </span>
                                </p>
                            </div>

                            {{-- Availability Pills on that Date --}}
                            <div class="flex items-center gap-1.5 text-[11px] shrink-0">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 font-semibold border border-emerald-500/20">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    <span x-text="techSummary.free + ' Standby'"></span>
                                </span>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-500/10 text-amber-700 dark:text-amber-400 font-semibold border border-amber-500/20">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                    <span x-text="techSummary.medium + ' Terjadwal'"></span>
                                </span>
                                <span x-show="techSummary.busy > 0" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-500/10 text-rose-700 dark:text-rose-400 font-semibold border border-rose-500/20">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                    <span x-text="techSummary.busy + ' Padat'"></span>
                                </span>
                            </div>
                        </div>

                        {{-- Quick Team Presets (If teams exist on that date) --}}
                        <div x-show="dateTeams.length > 0" class="space-y-1.5 bg-surface/60 border border-border/70 rounded-lg p-2.5">
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="font-semibold text-text-secondary flex items-center gap-1">
                                    <span>⚡ Tim Terjadwal di Tanggal Ini:</span>
                                    <span class="text-text-muted font-normal">(1-klik untuk pilih seluruh tim)</span>
                                </span>
                            </div>
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <template x-for="tm in dateTeams" :key="tm.id">
                                    <button type="button" @click="toggleTeam(tm)"
                                            :class="isTeamSelected(tm) 
                                                ? 'bg-primary text-white border-primary shadow-xs ring-2 ring-primary/20' 
                                                : 'bg-surface hover:bg-surface-muted text-text-secondary border-border hover:border-primary/50'"
                                            class="px-2.5 py-1 rounded-lg text-xs font-medium border transition-all flex items-center gap-1.5 cursor-pointer">
                                        <svg x-show="isTeamSelected(tm)" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                        </svg>
                                        <span class="font-bold" x-text="tm.name"></span>
                                        <span class="text-[10px] opacity-80" x-text="'(' + tm.member_names.join(', ') + ')'"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        {{-- Filter Tabs & Search Bar --}}
                        <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2 pt-0.5">
                            {{-- Search Input --}}
                            <div class="relative flex-1">
                                <input type="text" x-model="searchTech" placeholder="Cari nama teknisi..."
                                       class="w-full text-xs bg-surface text-text-main border border-border rounded-lg pl-8 pr-7 py-1.5 outline-none focus:border-primary focus:ring-1 focus:ring-primary">
                                <svg class="w-3.5 h-3.5 text-text-muted absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                </svg>
                                <button type="button" x-show="searchTech" @click="searchTech = ''" class="absolute right-2 top-1/2 -translate-y-1/2 text-text-muted hover:text-text-main p-0.5">
                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                                </button>
                            </div>

                            {{-- Filter Pills --}}
                            <div class="flex items-center gap-1 overflow-x-auto pb-0.5 custom-scrollbar shrink-0 text-xs">
                                <button type="button" @click="techFilter = 'all'"
                                        :class="techFilter === 'all' ? 'bg-surface text-text-main font-bold shadow-xs border-border' : 'text-text-muted hover:text-text-secondary border-transparent'"
                                        class="px-2 py-1 rounded-md border text-[11px] transition-colors cursor-pointer">
                                    Semua (<span x-text="availableTechList.length"></span>)
                                </button>
                                <button type="button" @click="techFilter = 'free'"
                                        :class="techFilter === 'free' ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 font-bold border-emerald-300 dark:border-emerald-800' : 'text-text-muted hover:text-emerald-600 border-transparent'"
                                        class="px-2 py-1 rounded-md border text-[11px] transition-colors cursor-pointer">
                                    🟢 Standby (<span x-text="techSummary.free"></span>)
                                </button>
                                <button type="button" @click="techFilter = 'selected'"
                                        :class="techFilter === 'selected' ? 'bg-primary/10 text-primary font-bold border-primary/30' : 'text-text-muted hover:text-primary border-transparent'"
                                        class="px-2 py-1 rounded-md border text-[11px] transition-colors cursor-pointer">
                                    ✓ Terpilih (<span x-text="modal.techs.length"></span>)
                                </button>
                                
                                <template x-if="techSummary.free > 0 && modal.techs.length === 0">
                                    <button type="button" @click="selectStandbyTechs()" class="text-[10px] text-primary hover:underline font-semibold ml-1 cursor-pointer">
                                        + Pilih Standby
                                    </button>
                                </template>
                            </div>
                        </div>

                        {{-- Interactive Technician Cards Grid --}}
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-66 overflow-y-auto pr-1 custom-scrollbar">
                            <template x-for="tech in filteredTechList" :key="tech.id">
                                <div @click="toggleTech(tech.id)"
                                     :class="modal.techs.includes(tech.id)
                                         ? 'border-primary bg-primary/5 dark:bg-primary/10 ring-1 ring-primary/40 shadow-xs'
                                         : 'border-border bg-surface hover:bg-surface-muted/60 hover:border-border/80'"
                                     class="relative flex items-center justify-between p-2.5 rounded-xl border transition-all cursor-pointer group">
                                    
                                    {{-- Left: Checkbox & Avatar & Info --}}
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        {{-- Custom Checkbox --}}
                                        <div class="w-4 h-4 rounded border flex items-center justify-center transition-colors shrink-0"
                                             :class="modal.techs.includes(tech.id) ? 'bg-primary border-primary text-white' : 'border-border bg-surface group-hover:border-primary/60'">
                                            <svg x-show="modal.techs.includes(tech.id)" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" />
                                            </svg>
                                        </div>

                                        {{-- Avatar Initials with Colored Status Dot --}}
                                        <div class="relative shrink-0">
                                            <div class="w-8 h-8 rounded-lg bg-surface-muted border border-border flex items-center justify-center text-xs font-bold text-text-secondary font-ui"
                                                 x-text="getTechInitials(tech.name)">
                                            </div>
                                            <span class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full border-2 border-surface"
                                                  :class="{
                                                      'bg-emerald-500': tech.status_level === 'free',
                                                      'bg-amber-500': tech.status_level === 'medium',
                                                      'bg-rose-500': tech.status_level === 'busy'
                                                  }"></span>
                                        </div>

                                        {{-- Name & Active Tasks count --}}
                                        <div class="min-w-0">
                                            <p class="text-xs font-bold text-text-main truncate" x-text="tech.name"></p>
                                            <p class="text-[10px] text-text-muted truncate" x-show="tech.tasks && tech.tasks.length > 0">
                                                <span x-text="tech.tasks.map(t => (t.time ? t.time + ' ' : '') + t.tugas).join('; ')"></span>
                                            </p>
                                            <p class="text-[10px] text-emerald-600 dark:text-emerald-400 font-medium" x-show="!tech.tasks || tech.tasks.length === 0">
                                                Tidak ada task terjadwal
                                            </p>
                                        </div>
                                    </div>

                                    {{-- Right: Status Badge --}}
                                    <div class="shrink-0 ml-2">
                                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold font-ui inline-flex items-center gap-1"
                                              :class="{
                                                  'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/40': tech.status_level === 'free',
                                                  'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800/40': tech.status_level === 'medium',
                                                  'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-400 border border-rose-200 dark:border-rose-800/40': tech.status_level === 'busy'
                                              }">
                                            <span x-text="tech.task_count + ' task'"></span>
                                        </span>
                                    </div>
                                </div>
                            </template>

                            <div x-show="filteredTechList.length === 0" class="col-span-full py-6 text-center text-xs text-text-muted">
                                Tidak ada teknisi yang cocok dengan pencarian/filter.
                            </div>
                        </div>

                        {{-- Selected Technicians Tray & Summary Strip --}}
                        <div class="pt-2 border-t border-border/60 flex flex-col gap-2">
                            <div class="flex items-center justify-between text-xs">
                                <div class="flex items-center gap-1.5 font-medium">
                                    <span class="text-text-secondary">Teknisi Terpilih:</span>
                                    <span class="font-bold font-mono px-2 py-0.5 rounded-md text-xs"
                                          :class="modal.techs.length > 0 ? 'bg-primary/10 text-primary' : 'bg-surface-muted text-text-muted'"
                                          x-text="modal.techs.length + ' Orang'"></span>
                                </div>
                                <button type="button" x-show="modal.techs.length > 0" @click="clearAllTechs()" class="text-[11px] text-text-muted hover:text-error transition-colors cursor-pointer font-medium">
                                    Kosongkan Pilihan
                                </button>
                            </div>

                            {{-- Badges of Selected Technicians --}}
                            <div x-show="modal.techs.length > 0" class="flex items-center gap-1.5 flex-wrap">
                                <template x-for="techId in modal.techs" :key="techId">
                                    <span class="inline-flex items-center gap-1.5 bg-surface border border-primary/30 text-text-main text-xs font-semibold px-2.5 py-1 rounded-lg shadow-2xs">
                                        <span class="w-1.5 h-1.5 rounded-full bg-primary"></span>
                                        <span x-text="getTechName(techId)"></span>
                                        <button type="button" @click.stop="toggleTech(techId)" class="text-text-muted hover:text-error transition-colors p-0.5 rounded ml-0.5 cursor-pointer">
                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" /></svg>
                                        </button>
                                    </span>
                                </template>
                            </div>

                            {{-- Warning if any selected technician is busy --}}
                            <template x-for="warn in selectedTechWarnings" :key="warn.id">
                                <div class="flex items-center gap-1.5 text-[11px] text-amber-700 dark:text-amber-300 bg-amber-500/10 border border-amber-500/20 px-2.5 py-1.5 rounded-lg">
                                    <svg class="w-3.5 h-3.5 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                    <span x-text="warn.message"></span>
                                </div>
                            </template>
                        </div>

                        {{-- Hidden form inputs to send array to backend --}}
                        <template x-for="tId in modal.techs" :key="'input-' + tId">
                            <input type="hidden" name="technicians[]" :value="tId">
                        </template>
                        <input type="hidden" :required="techsRequired && modal.techs.length === 0" class="absolute w-0 h-0 opacity-0" name="technicians_required">
                        <p class="mt-1 text-[10px] text-text-muted" x-show="isTicketMode && !modal.isEdit">Teknisi opsional di sini — kosongkan buat masuk sebagai Ticket Masuk dulu, di-assign belakangan.</p>
                        <p class="mt-1 text-[10px] text-text-muted" x-show="!isTicketMode && !techsRequired">Teknisi opsional — kosongkan untuk simpan sebagai Draft, jadwalkan teknisinya belakangan lewat Edit.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div x-show="!isTicketMode">
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Status <span x-show="!modal.isEdit" class="text-error">*</span></label>
                            <template x-if="!modal.isEdit">
                                <select name="status" x-model="modal.data.status" :required="!isTicketMode" class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted">
                                    <option value="terjadwal">Terjadwal</option>
                                    <option value="pending">Pending</option>
                                </select>
                            </template>
                            <template x-if="modal.isEdit">
                                <div>
                                    <span class="inline-flex items-center px-2.5 py-1.5 rounded-lg text-xs font-medium border w-fit"
                                          :class="{
                                              'border-blue-200 dark:border-blue-800/50 text-blue-700 dark:text-blue-400 bg-blue-50 dark:bg-blue-900/20': modal.data.status === 'terjadwal',
                                              'border-amber-200 dark:border-amber-800/50 text-amber-700 dark:text-amber-400 bg-amber-50 dark:bg-amber-900/20': modal.data.status === 'in_progress',
                                              'border-yellow-200 dark:border-yellow-800/50 text-yellow-700 dark:text-yellow-400 bg-yellow-50 dark:bg-yellow-900/20': modal.data.status === 'pending',
                                              'border-green-200 dark:border-green-800/50 text-green-700 dark:text-green-400 bg-green-50 dark:bg-green-900/20': modal.data.status === 'selesai',
                                              'border-red-200 dark:border-red-800/50 text-red-700 dark:text-red-400 bg-red-50 dark:bg-red-900/20': modal.data.status === 'dibatalkan',
                                              'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/70': modal.data.status === 'draft',
                                          }"
                                          x-text="modal.data.status"></span>
                                    <p class="text-[10px] text-text-muted mt-1">Status realtime — otomatis mengikuti status Task teknisi.</p>
                                    <input type="hidden" name="status" :value="modal.data.status">
                                </div>
                            </template>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Prioritas <span class="text-error">*</span></label>
                            <select name="priority" x-model="modal.data.priority"
                                    :disabled="modal.isEdit && !canEditCategory"
                                    required class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted">
                                <option value="low">Low</option>
                                <option value="Medium">Medium</option>
                                <option value="High">High</option>
                                <option value="Urgent">Urgent</option>
                            </select>
                            <template x-if="modal.isEdit && !canEditCategory">
                                <input type="hidden" name="priority" :value="modal.data.priority">
                            </template>
                        </div>
                    </div>

                    <div x-show="!isTicketMode && modal.data.status === 'pending'" class="space-y-3 bg-surface-muted border border-border rounded-lg p-3" style="display: none;">
                        <div>
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Alasan Pending <span class="text-error">*</span></label>
                            <input type="text" name="pending_reason" x-model="modal.data.pending_reason" :required="!isTicketMode && modal.data.status === 'pending'" class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted">
                        </div>
                    </div>

                    <div class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Tanggal Permintaan Pelanggan <span class="text-text-muted font-normal">(opsional)</span></label>
                            <input type="date" name="client_request_date" x-model="modal.data.client_request_date" class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted font-mono">
                            <p class="mt-1 text-[10px] text-warning" x-show="isScheduleBeyondRequestSla()" style="display: none;">Jadwal melewati batas SLA dari tanggal permintaan pelanggan.</p>
                        </div>
                        <div x-show="modal.isEdit && modal.data.client_request_date_original && modal.data.client_request_date !== modal.data.client_request_date_original" style="display: none;">
                            <label class="block text-xs font-semibold text-text-secondary mb-1">Alasan Ganti Tanggal <span class="text-error">*</span></label>
                            <input type="text" name="client_request_reason" x-model="modal.data.client_request_reason" maxlength="500"
                                   :required="modal.isEdit && !!modal.data.client_request_date_original && modal.data.client_request_date !== modal.data.client_request_date_original"
                                   class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary">
                        </div>
                    </div>

                    <div x-show="!isTicketMode">
                        <label class="block text-xs font-semibold text-text-secondary mb-1">Catatan</label>
                        <textarea name="notes" x-model="modal.data.notes" rows="2" class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-surface-muted disabled:text-text-muted"></textarea>
                    </div>
                </div>

                <div class="px-5 py-3.5 border-t border-border bg-surface-muted flex items-center justify-end gap-3 rounded-b-none md:rounded-b-xl shrink-0">
                    <button type="button" @click="modal.open = false" class="btn-secondary text-xs cursor-pointer">Batal</button>
                    <button type="submit" :disabled="isSubmitting" class="btn-primary text-xs disabled:opacity-50 cursor-pointer">
                        <span x-show="!isSubmitting">Simpan</span>
                        <span x-show="isSubmitting">Menyimpan...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    </template>

    {{-- ══ CANCEL TASK MODAL (Adaptive Mobile Bottom-Sheet) ══ --}}
    <div x-show="cancelModal.open"
         class="fixed inset-0 z-50 overflow-hidden md:overflow-y-auto flex items-end md:items-center justify-center p-0 md:p-4"
         x-transition:enter="transition ease-out duration-200" 
         x-transition:enter-start="opacity-0" 
         x-transition:enter-end="opacity-100" 
         x-transition:leave="transition ease-in duration-150" 
         x-transition:leave-start="opacity-100" 
         x-transition:leave-end="opacity-0"
         style="display: none;">
        
        <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs" @click="cancelModal.open = false"></div>

        <div class="bg-surface border-t md:border border-border w-full max-w-md rounded-t-2xl md:rounded-xl shadow-2xl relative z-10 max-h-[85dvh] md:max-h-[85vh] flex flex-col overflow-hidden font-ui" 
             @click.away="cancelModal.open = false"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="translate-y-full md:translate-y-4 md:scale-95"
             x-transition:enter-end="translate-y-0 md:translate-y-0 md:scale-100">

            <div class="px-5 py-3.5 border-b border-border flex items-center justify-between bg-surface-muted rounded-t-2xl md:rounded-t-xl shrink-0">
                <h3 class="text-sm font-bold text-text-main">Batalkan Task <span class="font-mono" x-text="cancelModal.taskNumber"></span></h3>
                <button type="button" @click="cancelModal.open = false" class="text-text-muted hover:text-text-main p-1 cursor-pointer">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="p-5 space-y-3 overflow-y-auto flex-1 min-h-0 custom-scrollbar overscroll-contain">
                <p class="text-xs text-text-muted">Task akan dibatalkan. Tindakan ini tidak dapat dibatalkan.</p>
                <div>
                    <label class="block text-xs font-semibold text-text-secondary mb-1">Alasan Pembatalan <span class="text-error">*</span></label>
                    <textarea x-model="cancelModal.reason" rows="3" class="w-full text-xs border border-border rounded-lg px-3 py-2 bg-surface text-text-main outline-none focus:ring-1 focus:ring-primary" placeholder="Contoh: Data ganda, pelanggan batal, salah input POP, dll."></textarea>
                </div>
            </div>
            
            <div class="px-5 py-3.5 border-t border-border bg-surface-muted flex items-center justify-end gap-2.5 rounded-b-none md:rounded-b-xl shrink-0">
                <button type="button" @click="cancelModal.open = false" class="btn-secondary text-xs cursor-pointer">Batal</button>
                <button type="button" :disabled="cancelModal.isSubmitting || !cancelModal.reason.trim()"
                        @click="submitCancelModal()"
                        class="text-xs px-4 py-2 rounded-lg font-semibold text-white disabled:opacity-50 cursor-pointer" style="background:var(--color-error);">
                    <span x-show="!cancelModal.isSubmitting">Ya, Batalkan Task</span>
                    <span x-show="cancelModal.isSubmitting">Membatalkan...</span>
                </button>
            </div>
        </div>
    </div>

    {{-- ══ KONFLIK TEAM MODAL (Adaptive Mobile Bottom-Sheet) ══ --}}
    <div x-show="teamConflictModal.open"
         class="fixed inset-0 z-50 overflow-hidden md:overflow-y-auto flex items-end md:items-center justify-center p-0 md:p-4"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         style="display: none;">

        <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs" @click="teamConflictModal.open = false"></div>

        <div class="bg-surface border-t md:border border-border w-full max-w-lg rounded-t-2xl md:rounded-xl shadow-2xl relative z-10 max-h-[85dvh] md:max-h-[85vh] flex flex-col overflow-hidden font-ui"
             @click.away="teamConflictModal.open = false"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="translate-y-full md:translate-y-4 md:scale-95"
             x-transition:enter-end="translate-y-0 md:translate-y-0 md:scale-100">

            <div class="px-5 py-3.5 border-b border-border flex items-center justify-between bg-surface-muted rounded-t-2xl md:rounded-t-xl shrink-0">
                <h3 class="text-sm font-bold text-text-main">Konflik Tim Terdeteksi</h3>
                <button type="button" @click="teamConflictModal.open = false" class="text-text-muted hover:text-text-main p-1 cursor-pointer">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="p-5 overflow-y-auto space-y-4 flex-1 min-h-0 custom-scrollbar overscroll-contain pb-[max(1.25rem,env(safe-area-inset-bottom))] md:pb-5">
                <template x-for="c in teamConflictModal.conflicts" :key="c.task_id">
                    <div class="border border-border rounded-lg p-3 bg-surface-muted/40">
                        <p class="text-xs text-text-secondary mb-2.5">
                            Task <span class="font-bold text-text-main font-mono" x-text="c.task_number"></span> menugaskan teknisi yang masing-masing sudah ada di tim berbeda. Taruh di tim mana?
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="cand in c.candidates" :key="cand.team_id">
                                <button type="button" @click="resolveTeamConflict(c.task_id, cand.team_id)" class="btn-primary text-xs py-1.5 px-3 cursor-pointer" x-text="cand.team_name"></button>
                            </template>
                            <button type="button" @click="resolveTeamConflict(c.task_id, null)" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">Buat Tim Baru</button>
                        </div>
                    </div>
                </template>
                <p x-show="teamConflictModal.conflicts.length === 0" class="text-xs text-text-muted text-center py-3">Tidak ada konflik.</p>
            </div>
        </div>
    </div>

    {{-- ══ PEMILIHAN TEAM MODAL (Adaptive Mobile Bottom-Sheet) ══ --}}
    <div x-show="teamSelectionModal.open"
         class="fixed inset-0 z-50 overflow-hidden md:overflow-y-auto flex items-end md:items-center justify-center p-0 md:p-4"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         style="display: none;">

        <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs" @click="teamSelectionModal.open = false"></div>

        <div class="bg-surface border-t md:border border-border w-full max-w-lg rounded-t-2xl md:rounded-xl shadow-2xl relative z-10 max-h-[85dvh] md:max-h-[85vh] flex flex-col overflow-hidden font-ui"
             @click.away="teamSelectionModal.open = false"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="translate-y-full md:translate-y-4 md:scale-95"
             x-transition:enter-end="translate-y-0 md:translate-y-0 md:scale-100">

            <div class="px-5 py-3.5 border-b border-border flex items-center justify-between bg-surface-muted rounded-t-2xl md:rounded-t-xl shrink-0">
                <h3 class="text-sm font-bold text-text-main">Pilih Tim untuk Task</h3>
                <button type="button" @click="teamSelectionModal.open = false" class="text-text-muted hover:text-text-main p-1 cursor-pointer">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="p-5 overflow-y-auto space-y-4 flex-1 min-h-0 custom-scrollbar overscroll-contain">
                <div class="border border-border rounded-lg p-3 bg-surface-muted/50">
                    <p class="text-xs text-text-secondary leading-relaxed">
                        Pilih tim kerja pada tanggal <span class="font-semibold text-text-main" x-text="teamSelectionModal.taskDate"></span> untuk memasukkan task <span class="font-semibold text-text-main font-mono" x-text="teamSelectionModal.taskNumber"></span> (<span x-text="teamSelectionModal.taskTugas"></span>):
                    </p>
                </div>

                <div class="space-y-2">
                    <label class="block text-xs font-semibold text-text-secondary uppercase tracking-wider mb-2">Tim Tersedia</label>
                    <div class="flex flex-col gap-2">
                        <template x-for="t in teamSelectionModal.teams" :key="t.id">
                            <button type="button" 
                                    @click="assignToTeam(teamSelectionModal.taskId, t.id); teamSelectionModal.open = false" 
                                    class="w-full text-left px-4 py-3 border border-border rounded-lg hover:bg-surface-muted hover:border-primary/50 transition-colors flex items-center justify-between group cursor-pointer">
                                <div>
                                    <span class="text-xs font-bold text-text-main group-hover:text-primary transition-colors" x-text="t.name"></span>
                                    <div class="flex items-center gap-1.5 mt-1">
                                        <template x-for="m in t.members" :key="m.id">
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-sky-50 dark:bg-sky-900/20 text-sky-700 dark:text-sky-400 border border-sky-100 dark:border-sky-800/30" x-text="m.name"></span>
                                        </template>
                                    </div>
                                </div>
                                <svg class="w-4 h-4 text-text-muted group-hover:text-primary transition-colors" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                </svg>
                            </button>
                        </template>
                        <p x-show="teamSelectionModal.teams.length === 0" class="text-xs text-text-muted text-center py-4 bg-surface-muted/30 border border-dashed border-border rounded-lg">
                            Tidak ada tim kerja pada tanggal ini.
                        </p>
                    </div>
                </div>
            </div>

            <div class="px-5 py-3.5 border-t border-border bg-surface-muted shrink-0 rounded-b-none md:rounded-b-xl">
                <button type="button" @click="assignToTeam(teamSelectionModal.taskId, null); teamSelectionModal.open = false" class="btn-primary text-xs w-full py-2.5 flex justify-center items-center gap-2 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    Buat Tim Baru
                </button>
            </div>
        </div>
    </div>

    {{-- ══ SWITCH TEKNISI MODAL (Adaptive Mobile Bottom-Sheet) ══ --}}
    <div x-show="switchTechModal.open"
         class="fixed inset-0 z-50 overflow-hidden md:overflow-y-auto flex items-end md:items-center justify-center p-0 md:p-4"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         style="display: none;">

        <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs" @click="switchTechModal.open = false"></div>

        <div class="bg-surface border-t md:border border-border w-full max-w-md rounded-t-2xl md:rounded-xl shadow-2xl relative z-10 max-h-[85dvh] md:max-h-[85vh] flex flex-col overflow-hidden font-ui"
             @click.away="switchTechModal.open = false"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="translate-y-full md:translate-y-4 md:scale-95"
             x-transition:enter-end="translate-y-0 md:translate-y-0 md:scale-100">

            <div class="px-5 py-3.5 border-b border-border flex items-center justify-between bg-surface-muted rounded-t-2xl md:rounded-t-xl shrink-0">
                <h3 class="text-sm font-bold text-text-main">Switch Teknisi antar Team</h3>
                <button type="button" @click="switchTechModal.open = false" class="text-text-muted hover:text-text-main p-1 cursor-pointer">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="p-5 space-y-4 overflow-y-auto flex-1 min-h-0 custom-scrollbar overscroll-contain">
                <p class="text-xs text-text-secondary leading-relaxed bg-surface-muted p-3 rounded-lg border border-border">
                    Pindahkan <span class="font-bold text-text-main" x-text="switchTechModal.technicianName"></span>
                    dari task <span class="font-bold text-text-main font-mono" x-text="switchTechModal.fromTaskNumber"></span>
                    (<span x-text="switchTechModal.fromTaskTugas"></span>) ke task lain — wajib pilih pengganti supaya task asal gak kosong teknisi.
                </p>

                <div>
                    <label class="block text-xs font-semibold text-text-secondary mb-1">Task Tujuan <span class="text-error">*</span></label>
                    <select x-model="switchTechModal.toTaskId" :disabled="switchTechModal.targetsLoading" class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary disabled:opacity-60">
                        <option value="" x-text="switchTechModal.targetsLoading ? 'Memuat task…' : '— Pilih Task Tujuan —'"></option>
                        <template x-for="t in switchTargetTasks" :key="t.id">
                            <option :value="t.id" x-text="t.task_number + ' — ' + t.tugas"></option>
                        </template>
                    </select>
                    <p class="mt-1 text-[10px] text-error" x-show="switchTechModal.targetsError" x-cloak>Gagal memuat daftar task. Tutup lalu buka lagi modal ini.</p>
                    <p class="mt-1 text-[10px] text-text-muted" x-show="!switchTechModal.targetsLoading && !switchTechModal.targetsError && switchTargetTasks.length === 0">Gak ada task lain di tanggal yang sama (<span x-text="switchTechModal.fromTaskDate"></span>) buat dijadikan tujuan.</p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-text-secondary mb-1">Pengganti di Task Asal <span class="text-error">*</span></label>
                    <select x-model="switchTechModal.replacementId" class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary">
                        <option value="">— Pilih Pengganti —</option>
                        <template x-for="t in switchReplacementCandidates" :key="t.id">
                            <option :value="t.id" x-text="t.name"></option>
                        </template>
                    </select>
                </div>
            </div>

            <div class="px-5 py-3.5 border-t border-border bg-surface-muted flex items-center justify-end gap-3 rounded-b-none md:rounded-b-xl shrink-0">
                <button type="button" @click="switchTechModal.open = false" class="btn-secondary text-xs cursor-pointer">Batal</button>
                <button type="button" :disabled="switchTechModal.isSubmitting || !switchTechModal.toTaskId || !switchTechModal.replacementId"
                        @click="submitSwitchTechnician()" class="btn-primary text-xs disabled:opacity-50 cursor-pointer">
                    <span x-show="!switchTechModal.isSubmitting">Switch Sekarang</span>
                    <span x-show="switchTechModal.isSubmitting">Memproses...</span>
                </button>
            </div>
        </div>
    </div>

    {{-- ══ Floating Bulk Action Bar (Muncul saat ada task terpilih) ══ --}}
    <div x-show="selectedTaskIds.length > 0"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="translate-y-full opacity-0"
         x-transition:enter-end="translate-y-0 opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="translate-y-0 opacity-100"
         x-transition:leave-end="translate-y-full opacity-0"
         class="fixed bottom-6 inset-x-0 z-40 flex justify-center px-4 pointer-events-none"
         style="display: none;">
        <div class="bg-slate-900/95 dark:bg-slate-950/95 text-white backdrop-blur-md px-4 sm:px-5 py-3 rounded-2xl shadow-2xl border border-slate-700/80 flex items-center gap-3 sm:gap-4 pointer-events-auto max-w-xl w-full justify-between font-ui">
            <div class="flex items-center gap-2">
                <span class="w-6 h-6 rounded-full bg-sky-500 text-white text-xs font-bold flex items-center justify-center font-mono" x-text="selectedTaskIds.length"></span>
                <span class="text-xs sm:text-sm font-semibold">Task Terpilih</span>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="openBulkTeamModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-sky-600 hover:bg-sky-500 text-white shadow-xs cursor-pointer transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                    <span>Masukkan ke Tim...</span>
                </button>
                <button type="button" @click="selectedTaskIds = []" class="text-xs text-slate-400 hover:text-white px-2 py-1.5 transition-colors cursor-pointer">
                    Batal
                </button>
            </div>
        </div>
    </div>

    {{-- ══ Modal Bulk Assign Team ══ --}}
    <div x-show="bulkTeamModal.open"
         class="fixed inset-0 z-50 overflow-hidden md:overflow-y-auto flex items-end md:items-center justify-center p-0 md:p-4"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         style="display: none;">
        <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs" @click="bulkTeamModal.open = false"></div>
        <div class="bg-surface border-t md:border border-border w-full max-w-md rounded-t-2xl md:rounded-xl shadow-2xl relative z-10 max-h-[85dvh] md:max-h-[85vh] flex flex-col overflow-hidden font-ui"
             @click.away="bulkTeamModal.open = false"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="translate-y-full md:translate-y-4 md:scale-95"
             x-transition:enter-end="translate-y-0 md:translate-y-0 md:scale-100">
            <div class="px-5 py-3.5 border-b border-border flex items-center justify-between bg-surface-muted rounded-t-2xl md:rounded-t-xl shrink-0">
                <h3 class="text-sm font-bold text-text-main">Tugaskan Massal ke Tim</h3>
                <button type="button" @click="bulkTeamModal.open = false" class="text-text-muted hover:text-text-main p-1 cursor-pointer">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="p-5 space-y-3 overflow-y-auto flex-1 min-h-0 custom-scrollbar overscroll-contain">
                <p class="text-xs text-text-muted mb-2">Pilih tim tujuan untuk <span class="font-bold text-text-main font-mono" x-text="selectedTaskIds.length"></span> task yang dipilih.</p>
                <div>
                    <label class="block text-xs font-semibold text-text-secondary mb-1">Pilih Tim <span class="text-error">*</span></label>
                    <select x-model="bulkTeamModal.selectedTeamId" class="w-full text-sm bg-surface text-text-main border border-border rounded-lg px-3 py-2 outline-none focus:border-primary focus:ring-1 focus:ring-primary">
                        <option value="">— Pilih Tim —</option>
                        <option value="__new__">+ Buat Tim Baru</option>
                        @foreach($teams as $t)
                            <option value="{{ $t['id'] }}">{{ $t['name'] }} ({{ $t['work_date'] }}) · {{ $t['task_count'] }} Task</option>
                        @endforeach
                    </select>
                    <p x-show="bulkTeamModal.selectedTeamId === '__new__'" class="text-xs text-text-muted mt-1">
                        Tim baru dibuat untuk tanggal jadwal task yang dipilih — semua task harus bertanggal sama.
                    </p>
                </div>
            </div>

            <div class="px-5 py-3.5 border-t border-border bg-surface-muted flex items-center justify-end gap-2.5 rounded-b-none md:rounded-b-xl shrink-0">
                <button type="button" @click="bulkTeamModal.open = false" class="btn-secondary text-xs cursor-pointer">Batal</button>
                <button type="button" :disabled="bulkTeamModal.isSubmitting || !bulkTeamModal.selectedTeamId" @click="submitBulkAssignTeam()" class="btn-primary text-xs disabled:opacity-50 cursor-pointer">
                    <span x-show="!bulkTeamModal.isSubmitting">Tugaskan Sekarang</span>
                    <span x-show="bulkTeamModal.isSubmitting">Memproses...</span>
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Drawer tinjau rekomendasi teknisi NOC — di luar komponen halaman (punya x-data
     sendiri, teleport ke body). --}}
@include('fop_tasks.partials.recommendation-drawer')

<script>
    function fopTaskPageHandler() {
        return {
            isSubmitting: false,
            filterDrawerOpen: false,
            searchTech: '',
            customerSearchResults: [],
            isSearchingCustomer: false,
            ticketValues: @json(\App\Enums\TaskType::customerTicketValues()),
            ticketCidQuery: '',
            ticketCustomerResults: [],
            ticketSelectedCustomer: null,
            ticketSearching: false,
            selectedTaskIds: [],
            pageTaskIds: @json($fopTasks->pluck('id')),

            isAllSelected() {
                return this.pageTaskIds.length > 0 && this.pageTaskIds.every(id => this.selectedTaskIds.includes(id));
            },

            toggleSelectAll(checked) {
                if (checked) {
                    this.selectedTaskIds = [...new Set([...this.selectedTaskIds, ...this.pageTaskIds])];
                } else {
                    this.selectedTaskIds = this.selectedTaskIds.filter(id => !this.pageTaskIds.includes(id));
                }
            },

            toggleSelectTask(id) {
                if (this.selectedTaskIds.includes(id)) {
                    this.selectedTaskIds = this.selectedTaskIds.filter(item => item !== id);
                } else {
                    this.selectedTaskIds.push(id);
                }
            },

            bulkTeamModal: {
                open: false,
                selectedTeamId: '',
                isSubmitting: false,
            },

            openBulkTeamModal() {
                if (this.selectedTaskIds.length === 0) return;
                this.bulkTeamModal = {
                    open: true,
                    selectedTeamId: '',
                    isSubmitting: false,
                };
            },

            submitBulkAssignTeam() {
                if (!this.bulkTeamModal.selectedTeamId || this.selectedTaskIds.length === 0) return;
                this.bulkTeamModal.isSubmitting = true;
                const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

                fetch('{{ route("fop-tasks.bulk-assign-team") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token
                    },
                    body: JSON.stringify({
                        task_ids: this.selectedTaskIds,
                        team_id: this.bulkTeamModal.selectedTeamId === '__new__' ? null : this.bulkTeamModal.selectedTeamId
                    })
                })
                .then(res => res.json())
                .then(data => {
                    this.bulkTeamModal.isSubmitting = false;
                    if (data.success) {
                        this.showToast('success', data.message);
                        this.bulkTeamModal.open = false;
                        // FopTaskUpdated sudah di-dispatch server-side per task (ShouldBroadcastNow),
                        // jadi cukup tarik ulang baris yang barusan di-assign — gak perlu reload penuh.
                        const refreshedTaskIds = [...this.selectedTaskIds];
                        this.selectedTaskIds = [];
                        refreshedTaskIds.forEach(id => this.refreshFopTaskRow(id));
                    } else {
                        this.showToast('error', data.message || 'Gagal menugaskan task ke tim.');
                    }
                })
                .catch(() => {
                    this.bulkTeamModal.isSubmitting = false;
                    this.showToast('error', 'Terjadi kesalahan jaringan.');
                });
            },

            copyWhatsAppFormat(data) {
                const mapsUrl = data.lat && data.lng 
                    ? `https://maps.google.com/?q=${data.lat},${data.lng}`
                    : (data.address ? `https://maps.google.com/?q=${encodeURIComponent(data.address + ' ' + (data.village || ''))}` : '—');
                
                const lines = [
                    `*📌 PENUGASAN TASK FOP (${data.category})*`,
                    `*No Task:* ${data.task_number}`,
                    `*Pelanggan:* ${data.customer_name}`,
                    `*CID:* ${data.cid || '—'}`,
                    `*No HP:* ${data.phone || '—'}`,
                    `*Alamat:* ${data.address || '—'} (${data.village || '—'})`,
                    `*ODP:* ${data.odp || '—'}`,
                    `*Tugas:* ${data.tugas}`,
                    `*Issue/Keluhan:* ${data.issue || '—'}`,
                    `*Maps:* ${mapsUrl}`,
                ];
                
                const text = lines.join('\n');
                
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(() => {
                        this.showToast('success', 'Format WA berhasil disalin ke clipboard!');
                    }).catch(() => {
                        this.fallbackCopyText(text);
                    });
                } else {
                    this.fallbackCopyText(text);
                }
            },

            fallbackCopyText(text) {
                const textArea = document.createElement("textarea");
                textArea.value = text;
                textArea.style.position = "fixed";
                textArea.style.left = "-999999px";
                document.body.appendChild(textArea);
                textArea.focus();
                textArea.select();
                try {
                    document.execCommand('copy');
                    this.showToast('success', 'Format WA berhasil disalin ke clipboard!');
                } catch (err) {
                    this.showToast('error', 'Gagal menyalin format WA.');
                }
                document.body.removeChild(textArea);
            },
            modal: {
                open: false,
                isEdit: false,
                updateUrl: '',
                data: {
                    id: '', task_number: '', task_date: '', category: '', tugas: '',
                    customer_id: '', village_id: '', pop_id: '', issue: '', notes: '',
                    detail_keluhan: '', catatan_teknis: '',
                    ticket: null,
                    status: 'terjadwal', priority: 'low', pending_reason: '', client_request_date: ''
                },
                techs: [],
                originalTechCount: 0
            },

            get isEditingLinkedTicket() {
                return this.modal.isEdit && this.modal.data.ticket !== null;
            },

            // ── Akar scope O-REQ/INFR-REQ ─────────────────────────────
            infraScopeLevels: ['mini_pop', 'device', 'slot', 'port', 'odp'],
            infraScopeNames: { mini_pop: 'Mini POP', device: 'Perangkat (OLT/Switch)', slot: 'Slot kartu', port: 'PON / Port', odp: 'ODP' },
            infraScope: {
                ready: false,
                values: { mini_pop: '', device: '', slot: '', port: '', odp: '' },
                states: {
                    mini_pop: { options: [], disabled: false }, device: { options: [], disabled: false },
                    slot: { options: [], disabled: false }, port: { options: [], disabled: false }, odp: { options: [], disabled: false },
                },
            },

            popsData: @json($pops->map->only(['id', 'name'])->values()),
            cabangPopsData: @json($cabangPops->map->only(['id', 'name'])->values()),
            infraPlanActions: @json($infraPlanOptions['actions']),

            // Rencana kerja hanya INFR REQ — O-REQ tidak punya baris tindakan.
            get isInfrPlanCategory() {
                return this.modal.data.category === 'INFR REQ';
            },

            get isInfraCategory() {
                return ['O-REQ', 'INFR REQ'].includes(this.modal.data.category);
            },

            infraScopeEnabled(level) {
                const index = this.infraScopeLevels.indexOf(level);
                if (!this.modal.data.pop_id || this.infraScope.states[level].disabled) return false;
                return this.infraScopeLevels.slice(0, index).every((parent) => this.infraScope.values[parent] !== '');
            },

            resetInfraScope(fromIndex = 0) {
                this.infraScopeLevels.slice(fromIndex).forEach((level) => {
                    this.infraScope.values[level] = '';
                    this.infraScope.states[level] = { options: [], disabled: false };
                });
                // Reset penuh = ganti Cabang/Tipe Task/buka modal: hasil cari
                // lama milik pilihan sebelumnya, dibuang.
                if (fromIndex === 0) {
                    this.infraScopeSearch = { q: '', results: [], open: false, searched: false };
                    // Kabel milik Cabang tertentu — ganti Cabang/Tipe = pilihan kabel gugur.
                    this.infraCable = { q: '', results: [], open: false, searched: false, picked: null };
                }
            },

            // ── Kabel yang dikerjakan (ADHOC-326) ──
            infraWorkMode: 'point',
            infraCableSearchUrl: @json(route('network.cables.search')),
            infraCable: { q: '', results: [], open: false, searched: false, picked: null },

            chooseInfraWorkMode(mode) {
                this.infraWorkMode = mode;
                if (mode === 'point') this.infraCable = { q: '', results: [], open: false, searched: false, picked: null };
            },

            async searchInfraCable() {
                const q = this.infraCable.q.trim();
                if (!this.modal.data.pop_id) return;
                const url = new URL(this.infraCableSearchUrl, window.location.origin);
                url.searchParams.set('pop', this.modal.data.pop_id);
                if (q !== '') url.searchParams.set('q', q);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                const data = response.ok ? await response.json() : { options: [] };
                if (this.infraCable.q.trim() !== q) return;
                this.infraCable.results = data.options || [];
                this.infraCable.searched = true;
                this.infraCable.open = true;
            },

            chooseInfraCable(option) {
                this.infraCable.picked = { id: option.id, label: option.label };
                this.infraCable.q = '';
                this.infraCable.open = false;
            },

            // ── Titik yang dikerjakan (ADHOC-323): cari titik + kalimat hasil ──
            infraScopeSearchUrl: @json(route('fop-tasks.infrastructure-scope-search')),
            infraScopeSearch: { q: '', results: [], open: false, searched: false },

            infraScopeCabangName() {
                return this.cabangPopsData.concat(this.popsData).find((pop) => String(pop.id) === String(this.modal.data.pop_id))?.name || '';
            },

            infraScopeTypeName(type) {
                return {
                    mini_pop: 'Mini POP', olt_chassis: 'OLT', switch_mini_pop: 'Switch',
                    olt_slot: 'Slot', switch_slot: 'Slot', olt_pon: 'PON', switch_port: 'Port', odp: 'ODP',
                }[type] || 'Titik';
            },

            // Label hasil cari = breadcrumb "Caruban → I1 → OLT4 → PON 1 → ODP I1-1":
            // nama titik ditonjolkan, jalurnya jadi keterangan kecil.
            infraScopeTitle(label) {
                return String(label || '').split(' → ').pop();
            },

            infraScopeTrail(label) {
                const parts = String(label || '').split(' → ');
                parts.pop();
                return parts.join(' › ');
            },

            // Titik terdalam yang terpilih di dropdown (sumber nilai yang dikirim)
            // → { title, trail } untuk kalimat "Teknisi bekerja di …"; null = belum dipilih.
            infraScopeChosen() {
                const trail = [this.infraScopeCabangName()];
                let title = null;
                let chosenLevel = null;
                for (const level of this.infraScopeLevels) {
                    const value = this.infraScope.values[level];
                    if (!value) break;
                    const label = this.infraScope.states[level].options.find((option) => String(option.id) === value)?.label ?? '…';
                    if (title !== null) trail.push(title);
                    title = label;
                    chosenLevel = level;
                }
                return title === null ? null : { title, level: chosenLevel, trail: trail.filter(Boolean).join(' › ') };
            },

            // T6 ADHOC-331: titik terpilih masih punya tingkat lebih dalam (mis.
            // PON 1 punya 2 ODP) → sarankan targetnya. Opsi tingkat berikut
            // sudah dimuat dropdown "Pilih manual" (fillInfraScopeLevels /
            // infraScopeChanged), jadi tidak ada fetch tambahan. Hanya INFR —
            // O-REQ pekerjaan kantor. Null = tidak ada saran.
            infraScopeDeeper() {
                if (!this.isInfrPlanCategory || this.infraWorkMode !== 'point') return null;
                const chosen = this.infraScopeChosen();
                if (!chosen) return null;
                const next = this.infraScopeLevels[this.infraScopeLevels.indexOf(chosen.level) + 1];
                const state = next ? this.infraScope.states[next] : null;
                if (!state || state.disabled || !(state.options || []).length) return null;
                return { level: next, name: this.infraScopeNames[next], options: state.options.slice(0, 8), total: state.options.length };
            },

            pickInfraScopeDeeper(option) {
                const deeper = this.infraScopeDeeper();
                if (!deeper) return;
                this.infraScope.values[deeper.level] = String(option.id);
                this.infraScopeChanged(deeper.level);
            },

            infraPlanNeedsCable() {
                return this.isInfrPlanCategory
                    && String(this.modal.data.infra_plan_action_type || '').startsWith('cable_')
                    && !(this.infraWorkMode === 'cable' && this.infraCable.picked);
            },

            clearInfraScope() {
                this.resetInfraScope();
                this.infraScope.ready = true;
                if (this.modal.data.pop_id) this.loadInfraScopeLevel('mini_pop', this.modal.data.pop_id);
            },

            // "Semua di OLT4" lebih jelas daripada "Tidak dipilih (berhenti di atas)".
            infraScopeNoneLabel(level) {
                if (this.infraScope.states[level].disabled) return 'Tidak tersedia';
                const index = this.infraScopeLevels.indexOf(level);
                let parentLabel = null;
                if (index === 0) {
                    parentLabel = this.infraScopeCabangName();
                } else {
                    const parent = this.infraScopeLevels[index - 1];
                    parentLabel = this.infraScope.states[parent].options.find((option) => String(option.id) === this.infraScope.values[parent])?.label;
                }
                return parentLabel ? `Semua di ${parentLabel}` : 'Semua di tingkat atas';
            },

            async searchInfraScope() {
                const q = this.infraScopeSearch.q.trim();
                if (q.length < 2 || !this.modal.data.pop_id) {
                    this.infraScopeSearch = { q: this.infraScopeSearch.q, results: [], open: false, searched: false };
                    return;
                }
                const url = new URL(this.infraScopeSearchUrl, window.location.origin);
                url.searchParams.set('pop_id', this.modal.data.pop_id);
                url.searchParams.set('q', q);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                const data = response.ok ? await response.json() : { options: [] };
                if (this.infraScopeSearch.q.trim() !== q) return; // ketikan sudah berubah
                this.infraScopeSearch.results = data.options || [];
                this.infraScopeSearch.searched = true;
                this.infraScopeSearch.open = true;
            },

            // Isi dropdown berurutan dari induk ke anak — tiap tingkat dimuat
            // dulu dari server supaya opsi & nilai tetap sah (bukan disuntik).
            async fillInfraScopeLevels(chosen) {
                await this.loadInfraScopeLevel('mini_pop', this.modal.data.pop_id);
                for (let index = 0; index < this.infraScopeLevels.length; index++) {
                    const level = this.infraScopeLevels[index];
                    if (!chosen[level]) break;
                    this.infraScope.values[level] = chosen[level];
                    const next = this.infraScopeLevels[index + 1];
                    if (next) await this.loadInfraScopeLevel(next, chosen[level]);
                }
            },

            async applyInfraScopePath(path) {
                const chosen = {};
                this.infraScopeLevels.forEach((level) => { if (path?.[level]) chosen[level] = String(path[level].id); });
                this.resetInfraScope();
                this.infraScope.ready = false;
                try {
                    await this.fillInfraScopeLevels(chosen);
                } finally {
                    this.infraScope.ready = true;
                }
            },

            // URL dari data komponen, bukan $refs.infraScopeBox: kotak itu ada
            // di modal yang baru dipasang saat pertama dibuka, sedangkan
            // openEditModal() memanggil initInfraScope() di tick yang sama.
            infraScopeOptionsUrl: @json(route('fop-tasks.infrastructure-scope-options')),

            async loadInfraScopeLevel(level, parent) {
                const base = this.infraScopeOptionsUrl;
                if (!base || !this.modal.data.pop_id || !parent) return;
                const url = new URL(base, window.location.origin);
                url.searchParams.set('pop_id', this.modal.data.pop_id);
                url.searchParams.set('level', level);
                url.searchParams.set('parent', parent);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                const data = response.ok ? await response.json() : { options: [], disabled: true };
                this.infraScope.states[level] = { options: data.options, disabled: data.disabled };
            },

            infraScopeChanged(level) {
                this.infraScope.ready = true;
                const index = this.infraScopeLevels.indexOf(level);
                this.resetInfraScope(index + 1);
                const value = this.infraScope.values[level];
                const next = this.infraScopeLevels[index + 1];
                if (value && next) this.loadInfraScopeLevel(next, value);
            },

            // Isi ulang dropdown dari snapshot scope task (edit) — level
            // diturunkan dari jenis leluhur, bukan dari label.
            async initInfraScope(snapshot) {
                this.resetInfraScope();
                this.infraScope.ready = false;
                if (!this.isInfraCategory || !this.modal.data.pop_id) return;
                try {
                    await this.restoreInfraScope(snapshot);
                    this.infraScope.ready = true;
                } catch (error) {
                    // Gagal memuat: scope lama TIDAK dikirim (ready tetap false),
                    // server mempertahankan akar yang tersimpan.
                    this.showToast?.('error', 'Gagal memuat titik yang dikerjakan; pilihan lama tetap dipakai.');
                }
            },

            async restoreInfraScope(snapshot) {
                const chosen = {};
                let afterPort = false;
                (snapshot?.ancestors || []).forEach((ancestor) => {
                    if (ancestor.kind === 'mini_pop') chosen.mini_pop = String(ancestor.id);
                    if (ancestor.kind === 'slot') chosen.slot = String(ancestor.id);
                    if (ancestor.kind === 'port') { chosen.port = String(ancestor.id); afterPort = true; }
                    if (ancestor.kind === 'node') chosen[afterPort ? 'odp' : 'device'] = String(ancestor.id);
                });
                await this.fillInfraScopeLevels(chosen);
            },

            cancelModal: {
                open: false,
                taskId: null,
                taskNumber: '',
                reason: '',
                isSubmitting: false,
            },

            openCancelModal(taskId, taskNumber) {
                this.cancelModal = {
                    open: true,
                    taskId: taskId,
                    taskNumber: taskNumber,
                    reason: '',
                    isSubmitting: false,
                };
            },

            submitCancelModal() {
                if (!this.cancelModal.reason.trim()) return;
                this.cancelModal.isSubmitting = true;
                const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                fetch(`{{ url('/fop-tasks') }}/${this.cancelModal.taskId}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token
                    },
                    body: JSON.stringify({
                        _method: 'PUT',
                        status: 'dibatalkan',
                        cancel_reason: this.cancelModal.reason.trim()
                    })
                })
                .then(res => res.json())
                .then(data => {
                    this.cancelModal.isSubmitting = false;
                    if (data.success) {
                        this.showToast('success', data.message);
                        this.cancelModal.open = false;
                        this.refreshFopTaskRow(this.cancelModal.taskId);
                    } else {
                        this.showToast('error', data.message || 'Gagal membatalkan task.');
                    }
                })
                .catch(() => {
                    this.cancelModal.isSubmitting = false;
                    this.showToast('error', 'Terjadi kesalahan jaringan.');
                });
            },

            // Kandidat "Task Tujuan" diambil per tanggal saat modal Switch
            // Teknisi dibuka (FopTaskController::switchTargets) — dulu SEMUA
            // task aktif di-embed di sini (±430 KB HTML di data 50k).
            switchTargetsUrl: @json(route('fop-tasks.switch-targets')),
            switchTargetsByDate: {},
            techniciansData: @json($technicians),
            techFilter: 'all',
            searchTech: '',
            techAvailabilityLoading: false,
            dateAvailability: {
                date: '',
                technicians: [],
                teams: [],
                summary: { total: 0, free: 0, medium: 0, busy: 0 }
            },
            teamConflictModal: {
                open: false,
                conflicts: @json($teamConflicts)
            },

            teamSelectionModal: {
                open: false,
                taskId: null,
                taskNumber: '',
                taskTugas: '',
                taskDate: '',
                teams: []
            },

            openTeamSelectionModal(taskId, taskNumber, taskTugas, taskDate) {
                const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                fetch(`{{ url('/fop-tasks') }}/${taskId}/available-teams?date=${taskDate}`, {
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token }
                })
                .then(res => res.json())
                .then(data => {
                    this.teamSelectionModal = {
                        open: true,
                        taskId: taskId,
                        taskNumber: taskNumber,
                        taskTugas: taskTugas,
                        taskDate: taskDate,
                        teams: data.teams || []
                    };
                })
                .catch(() => this.showToast('error', 'Gagal memuat tim yang tersedia.'));
            },

            switchTechModal: {
                open: false,
                technicianId: '',
                technicianName: '',
                fromTaskId: '',
                fromTaskNumber: '',
                fromTaskTugas: '',
                fromTaskDate: '',
                toTaskId: '',
                replacementId: '',
                isSubmitting: false,
                targetsLoading: false,
                targetsError: false,
            },

            openSwitchModal(taskId, taskNumber, taskTugas, taskDate, techId, techName) {
                this.switchTechModal = {
                    open: true,
                    technicianId: techId,
                    technicianName: techName,
                    fromTaskId: taskId,
                    fromTaskNumber: taskNumber,
                    fromTaskTugas: taskTugas,
                    fromTaskDate: taskDate,
                    toTaskId: '',
                    replacementId: '',
                    isSubmitting: false,
                    targetsLoading: false,
                    targetsError: false,
                };
                this.loadSwitchTargets(taskDate);
            },

            // Selalu ambil ulang per pembukaan modal (bukan cache lintas
            // pembukaan): task tujuan bisa berubah sejak halaman dimuat, dan
            // versi embed lama juga cuma sesegar saat halaman dirender.
            async loadSwitchTargets(date) {
                if (!date) {
                    this.switchTargetsByDate = {};
                    return;
                }
                this.switchTechModal.targetsLoading = true;
                try {
                    const url = new URL(this.switchTargetsUrl, window.location.origin);
                    url.searchParams.set('date', date);
                    const res = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }
                    const data = await res.json();
                    this.switchTargetsByDate = { [date]: data.tasks || [] };
                } catch (e) {
                    this.switchTargetsByDate = {};
                    // Tanggal modal sudah berganti ⇒ abaikan galat respons lama.
                    if (this.switchTechModal.fromTaskDate === date) {
                        this.switchTechModal.targetsError = true;
                    }
                } finally {
                    if (this.switchTechModal.fromTaskDate === date) {
                        this.switchTechModal.targetsLoading = false;
                    }
                }
            },

            get switchTargetTasks() {
                return (this.switchTargetsByDate[this.switchTechModal.fromTaskDate] || [])
                    .filter(t => t.id !== this.switchTechModal.fromTaskId);
            },

            get switchReplacementCandidates() {
                return this.techniciansData.filter(t => t.id !== this.switchTechModal.technicianId);
            },

            submitSwitchTechnician() {
                if (!this.switchTechModal.toTaskId || !this.switchTechModal.replacementId) return;
                this.switchTechModal.isSubmitting = true;
                const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                fetch('{{ route('fop-tasks.switch-technician') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token
                    },
                    body: JSON.stringify({
                        technician_id: this.switchTechModal.technicianId,
                        from_task_id: this.switchTechModal.fromTaskId,
                        to_task_id: this.switchTechModal.toTaskId,
                        replacement_technician_id: this.switchTechModal.replacementId,
                    })
                })
                .then(res => res.json())
                .then(data => {
                    this.switchTechModal.isSubmitting = false;
                    if (data.success) {
                        this.showToast('success', data.message);
                        this.refreshFopTaskRow(this.switchTechModal.fromTaskId);
                        this.refreshFopTaskRow(this.switchTechModal.toTaskId);
                        this.switchTechModal.open = false;
                    } else {
                        this.showToast('error', data.message || 'Gagal switch teknisi.');
                    }
                })
                .catch(() => {
                    this.switchTechModal.isSubmitting = false;
                    this.showToast('error', 'Terjadi kesalahan jaringan.');
                });
            },

            allCategoriesData: @json($categories),
            manualCategoriesData: @json($manualCategories),
            autoOnlyCategoryValues: @json(\App\Enums\TaskType::autoOnlyValues()),
            canEditCategory: @json($canEditFopTaskType),

            get isEditingLockedSurveyPsb() {
                return this.modal.isEdit && this.autoOnlyCategoryValues.includes(this.modal.data.category);
            },

            get availableCategories() {
                return this.modal.isEdit ? this.allCategoriesData : this.manualCategoriesData;
            },

            triggerConflictModal(taskId, taskNumber, candidates) {
                this.teamConflictModal.conflicts = [{
                    task_id: taskId,
                    task_number: taskNumber,
                    candidates: candidates
                }];
                this.teamConflictModal.open = true;
            },

            initTeamConflicts() {
                if (this.teamConflictModal.conflicts.length > 0) {
                    this.teamConflictModal.open = true;
                }
                this.initDeferredPanels();
            },

            // Modal Tambah/Edit (±720 elemen, termasuk ±520 opsi Desa) dan
            // drawer Filter mobile (±610 elemen) dulu ikut di DOM sejak awal
            // walau jarang dibuka — Alpine harus menginisialisasi semuanya
            // sebelum halaman responsif (audit Lighthouse 2026-11-24: TBT
            // mobile 620 ms). Sekarang di <template x-if="…Mounted"> dan
            // dipasang SEKALI saat pertama dibuka, lalu dibiarkan (state form
            // & transisi tutup tetap utuh untuk pembukaan berikutnya).
            // Semua pembuka cukup mengubah modal.open/filterDrawerOpen — watcher
            // ini yang memasangnya, jadi tidak ada pembuka yang terlewat.
            modalMounted: false,
            filterDrawerMounted: false,

            // Pembukaan PERTAMA: pasang dalam keadaan tertutup, baru buka di task
            // berikutnya (setTimeout 0). Klik yang membuka masih merambat ke
            // window saat isi <template x-if> terpasang — @click.away kotak
            // modal/drawer yang baru lahir menangkap klik itu dan langsung
            // menutupnya lagi (modal "tidak mau terbuka" di klik pertama).
            initDeferredPanels() {
                this.$watch('modal.open', (open) => {
                    if (!open || this.modalMounted) return;
                    this.modal.open = false;
                    this.modalMounted = true;
                    setTimeout(() => { this.modal.open = true; }, 0);
                });
                this.$watch('filterDrawerOpen', (open) => {
                    if (!open || this.filterDrawerMounted) return;
                    this.filterDrawerOpen = false;
                    this.filterDrawerMounted = true;
                    setTimeout(() => { this.filterDrawerOpen = true; }, 0);
                });
            },

            resolveTeamConflict(taskId, teamId) {
                const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                fetch(`{{ url('/fop-tasks') }}/${taskId}/assign-to-team`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token
                    },
                    body: JSON.stringify({ team_id: teamId })
                })
                .then(res => res.json())
                .then(data => {
                    this.teamConflictModal.conflicts = this.teamConflictModal.conflicts.filter(c => c.task_id !== taskId);
                    if (this.teamConflictModal.conflicts.length === 0) this.teamConflictModal.open = false;
                    this.showToast('success', data.message);
                    this.refreshFopTaskRow(taskId);
                })
                .catch(() => this.showToast('error', 'Terjadi kesalahan jaringan.'));
            },

            assignToTeam(taskId, teamId) {
                if (teamId === undefined) return;
                const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                fetch(`{{ url('/fop-tasks') }}/${taskId}/assign-to-team`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token
                    },
                    body: JSON.stringify({ team_id: teamId })
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        this.showToast('success', data.message);
                        this.refreshFopTaskRow(taskId);
                    } else {
                        if (data.team_conflicts && data.team_conflicts.length > 0) {
                            this.teamConflictModal.conflicts = data.team_conflicts;
                            this.teamConflictModal.open = true;
                            this.showToast('warning', 'Konflik team terdeteksi.');
                        } else {
                            this.showToast('error', data.message || 'Gagal memasukkan ke Team.');
                        }
                    }
                })
                .catch(() => this.showToast('error', 'Terjadi kesalahan jaringan.'));
            },

            getTechName(id) {
                const fromDate = (this.dateAvailability.technicians || []).find(t => t.id == id);
                if (fromDate) return fromDate.name;
                const tech = this.techniciansData.find(t => t.id == id);
                return tech ? tech.name : `Teknisi #${id}`;
            },

            formatDatePreview(dtString) {
                if (!dtString) return '—';
                try {
                    const d = new Date(dtString);
                    if (isNaN(d.getTime())) return dtString;
                    const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
                    const pad = n => String(n).padStart(2, '0');
                    return `${days[d.getDay()]}, ${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear()} (${pad(d.getHours())}:${pad(d.getMinutes())} WIB)`;
                } catch (e) {
                    return dtString;
                }
            },

            getTechInitials(name) {
                if (!name) return '??';
                const parts = name.trim().split(/\s+/);
                if (parts.length >= 2) {
                    return (parts[0][0] + parts[1][0]).toUpperCase();
                }
                return name.slice(0, 2).toUpperCase();
            },

            get availableTechList() {
                if (this.dateAvailability.technicians && this.dateAvailability.technicians.length > 0) {
                    return this.dateAvailability.technicians;
                }
                return this.techniciansData.map(t => {
                    const cnt = t.today_task_count ?? 0;
                    return {
                        id: t.id,
                        name: t.name,
                        task_count: cnt,
                        status_level: cnt === 0 ? 'free' : (cnt <= 2 ? 'medium' : 'busy'),
                        status_label: cnt === 0 ? 'Standby (0 task)' : (cnt <= 2 ? `Normal (${cnt} task)` : `Padat (${cnt} task)`),
                        tasks: []
                    };
                });
            },

            get filteredTechList() {
                const list = this.availableTechList;
                const query = this.searchTech.trim().toLowerCase();
                return list.filter(tech => {
                    if (query && !tech.name.toLowerCase().includes(query)) {
                        return false;
                    }
                    if (this.techFilter === 'free') {
                        return tech.status_level === 'free';
                    }
                    if (this.techFilter === 'medium') {
                        return tech.status_level === 'medium';
                    }
                    if (this.techFilter === 'busy') {
                        return tech.status_level === 'busy';
                    }
                    if (this.techFilter === 'selected') {
                        return this.modal.techs.includes(tech.id);
                    }
                    return true;
                });
            },

            get techSummary() {
                if (this.dateAvailability.summary && this.dateAvailability.summary.total > 0) {
                    return this.dateAvailability.summary;
                }
                const list = this.availableTechList;
                return {
                    total: list.length,
                    free: list.filter(t => t.status_level === 'free').length,
                    medium: list.filter(t => t.status_level === 'medium').length,
                    busy: list.filter(t => t.status_level === 'busy').length,
                };
            },

            get dateTeams() {
                return this.dateAvailability.teams || [];
            },

            get selectedTechWarnings() {
                const warnings = [];
                const list = this.availableTechList;
                this.modal.techs.forEach(id => {
                    const tech = list.find(t => t.id == id);
                    if (tech && tech.task_count >= 3) {
                        warnings.push({
                            id: tech.id,
                            message: `Teknisi ${tech.name} sudah memiliki ${tech.task_count} task terjadwal pada tanggal ini.`
                        });
                    }
                });
                return warnings;
            },

            async fetchTechAvailability(dateStr, excludeTaskId = null) {
                if (!dateStr) return;
                this.techAvailabilityLoading = true;
                try {
                    const url = `{{ route('fop-tasks.technicians-availability') }}?date=${encodeURIComponent(dateStr)}&exclude_task_id=${excludeTaskId || ''}`;
                    const res = await fetch(url, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    if (res.ok) {
                        const data = await res.json();
                        this.dateAvailability = data;
                    }
                } catch (e) {
                    // Fail silently
                } finally {
                    this.techAvailabilityLoading = false;
                }
            },

            onTaskDateChange() {
                if (!this.modal.data.task_date) return;
                const datePart = this.modal.data.task_date.slice(0, 10);
                this.fetchTechAvailability(datePart, this.modal.isEdit ? this.modal.data.id : null);
            },

            toggleTeam(team) {
                if (!team || !team.member_ids) return;
                const isAllSelected = this.isTeamSelected(team);
                if (isAllSelected) {
                    this.modal.techs = this.modal.techs.filter(id => !team.member_ids.includes(id));
                } else {
                    const merged = new Set([...this.modal.techs, ...team.member_ids]);
                    this.modal.techs = Array.from(merged);
                }
            },

            isTeamSelected(team) {
                if (!team || !team.member_ids || team.member_ids.length === 0) return false;
                return team.member_ids.every(id => this.modal.techs.includes(id));
            },

            selectStandbyTechs() {
                const freeTechs = this.availableTechList.filter(t => t.status_level === 'free');
                const merged = new Set([...this.modal.techs, ...freeTechs.map(t => t.id)]);
                this.modal.techs = Array.from(merged);
            },

            clearAllTechs() {
                this.modal.techs = [];
            },

            async searchCustomer() {
                this.modal.data.customer_id = '';
                if (this.modal.data.tugas.length < 2) { 
                    this.customerSearchResults = []; 
                    return; 
                }
                try {
                    const res = await fetch(`/api/tasks/search-customers?q=${encodeURIComponent(this.modal.data.tugas)}`, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    this.customerSearchResults = await res.json();
                } catch (e) { 
                    this.customerSearchResults = []; 
                }
            },
            
            selectCustomer(c) {
                this.modal.data.tugas = c.label;
                this.modal.data.customer_id = c.id;
                if (c.pop_id) { this.modal.data.pop_id = c.pop_id; }
                if (c.village_id) { this.modal.data.village_id = c.village_id; }
                this.customerSearchResults = [];
            },

            async searchTicketCustomer() {
                const q = this.ticketCidQuery.trim();
                if (q.length < 2) {
                    this.ticketCustomerResults = [];
                    return;
                }
                this.ticketSearching = true;
                try {
                    // FOP gak pegang `tickets.create` (CLAUDE.md RBAC), jadi gak
                    // bisa lewat tickets.lookup-customer — pakai tasks.search-customers
                    // (guard task.lookup) yang sudah dibentuk sama persis.
                    const res = await fetch(`{{ route('tasks.search-customers') }}?q=${encodeURIComponent(q)}`, {
                        headers: { 'Accept': 'application/json' },
                    });
                    this.ticketCustomerResults = res.ok ? await res.json() : [];
                } catch (e) {
                    this.ticketCustomerResults = [];
                } finally {
                    this.ticketSearching = false;
                }
            },

            pickTicketCustomer(c) {
                this.ticketSelectedCustomer = c;
                this.ticketCidQuery = c.label;
                this.ticketCustomerResults = [];
                this.modal.data.customer_id = c.id;
            },

            clearTicketCustomer() {
                this.ticketSelectedCustomer = null;
                this.ticketCidQuery = '';
                this.ticketCustomerResults = [];
                this.modal.data.customer_id = '';
            },

            // Teknisi cuma wajib saat Edit task yang SUDAH punya teknisi: update()
            // menganggap request tanpa technicians[] = "tidak berubah", jadi
            // mengosongkan semua teknisi di sini bakal gagal diam-diam. Task baru
            // & Draft yang belum di-assign boleh disimpan tanpa teknisi.
            get techsRequired() {
                return this.modal.isEdit && (this.modal.originalTechCount || 0) > 0;
            },

            get isTicketMode() {
                return this.ticketValues.includes(this.modal.data.category);
            },

            onCategoryChange() {
                if (this.isInfraCategory && this.modal.data.pop_id && !this.cabangPopsData.some(pop => String(pop.id) === String(this.modal.data.pop_id))) {
                    this.modal.data.pop_id = '';
                }
                // Card scope (titik/kabel) cuma milik INFR REQ — reset state O-REQ.
                if (!this.isInfrPlanCategory) {
                    this.infraWorkMode = 'point';
                }
                if (this.isTicketMode) {
                    this.modal.data.tugas = '';
                    this.modal.data.issue = '';
                    this.modal.data.pop_id = '';
                    this.modal.data.village_id = '';
                } else {
                    this.clearTicketCustomer();
                    this.modal.data.detail_keluhan = '';
                    this.modal.data.catatan_teknis = '';
                }
            },

            toggleTech(id) {
                const idx = this.modal.techs.indexOf(id);
                if (idx > -1) {
                    this.modal.techs.splice(idx, 1);
                } else {
                    this.modal.techs.push(id);
                }
            },

            openCreateModal() {
                this.modal.isEdit = false;
                this.modal.updateUrl = '';
                this.clearTicketCustomer();
                const nowIso = new Date().toISOString().slice(0, 16);
                this.modal.data = {
                    id: '',
                    task_number: '',
                    task_date: nowIso,
                    category: '',
                    tugas: '',
                    customer_id: '',
                    village_id: '',
                    pop_id: '',
                    issue: '',
                    notes: '',
                    detail_keluhan: '',
                    catatan_teknis: '',
                    ticket: null,
                    status: 'terjadwal',
                    priority: 'low',
                    pending_reason: '',
                    client_request_date: '',
                    infra_plan_action_type: ''
                };
                this.modal.techs = [];
                this.modal.originalTechCount = 0;
                this.customerSearchResults = [];
                this.searchTech = '';
                this.techFilter = 'all';
                this.resetInfraScope();
                this.infraWorkMode = 'point';
                this.infraScope.ready = true;
                this.modal.open = true;
                this.fetchTechAvailability(nowIso.slice(0, 10));
            },

            // SLA mulai di tanggal permintaan selama N hari (N dari server).
            // Task baru belum punya N — tidak diperingatkan.
            isScheduleBeyondRequestSla() {
                const { client_request_date: from, client_request_sla_days: days, task_date: scheduled } = this.modal.data;
                if (!from || !days || !scheduled) return false;
                const last = new Date(`${from}T00:00:00Z`);
                last.setUTCDate(last.getUTCDate() + days - 1);

                return scheduled.slice(0, 10) > last.toISOString().slice(0, 10);
            },
            openEditModal(task, techIds, updateUrl) {
                this.modal.isEdit = true;
                this.modal.updateUrl = updateUrl || '';
                this.customerSearchResults = [];
                this.searchTech = '';
                this.techFilter = 'all';

                let dateStr = '';
                if (task.task_date) {
                    const d = new Date(task.task_date);
                    if (!isNaN(d.getTime())) {
                        const pad = n => String(n).padStart(2, '0');
                        dateStr = `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
                    }
                }

                const reqDateStr = (task.client_request_date || '').slice(0, 10);

                const ticket = task.ticket || null;
                if (ticket) {
                    const ticketCust = ticket.customer || null;
                    const popObj = ticketCust?.pop || null;
                    const popName = popObj?.name || '';
                    const coords = (ticket.customer_latitude && ticket.customer_longitude)
                        ? `${ticket.customer_latitude}, ${ticket.customer_longitude}`
                        : '';
                    const mapsUrl = coords ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(coords)}` : '';

                    this.ticketSelectedCustomer = {
                        id: ticketCust?.id ?? ticket.customer_id,
                        cid: ticketCust?.cid || '—',
                        nama: ticket.customer_name || '—',
                        alamat: ticket.customer_address || '—',
                        no_hp: ticket.customer_phone || '—',
                        pop: popName || '—',
                        odp: ticket.customer_odp || '—',
                        paket: ticket.customer_package || '—',
                        perangkat: ticket.customer_device || '—',
                        koordinat: coords || '—',
                        maps_url: mapsUrl,
                        label: `${ticketCust?.cid || ''} - ${ticket.customer_name || ''}`.trim(),
                    };
                    this.ticketCidQuery = this.ticketSelectedCustomer.label;
                } else {
                    this.clearTicketCustomer();
                }

                this.modal.data = {
                    id: task.id,
                    task_number: task.task_number || '',
                    task_date: dateStr,
                    category: task.category?.value ?? task.category,
                    tugas: task.tugas || '',
                    customer_id: task.customer_id || '',
                    village_id: task.village_id || '',
                    pop_id: task.pop_id || '',
                    issue: task.issue || '',
                    notes: task.notes || '',
                    detail_keluhan: ticket ? (ticket.detail_keluhan || '') : '',
                    catatan_teknis: ticket ? (ticket.catatan_teknis || '') : '',
                    ticket: ticket,
                    status: task.status?.value ?? task.status,
                    priority: task.priority?.value ?? task.priority,
                    pending_reason: task.pending_reason || '',
                    client_request_date: reqDateStr,
                    client_request_date_original: reqDateStr,
                    client_request_sla_days: task.client_request_sla_days,
                    client_request_reason: '',
                    infra_plan_action_type: task.infra_plan_action_type || ''
                };
                this.modal.techs = techIds ? [...techIds] : [];
                this.modal.originalTechCount = this.modal.techs.length;
                this.modal.open = true;
                this.initInfraScope(task.scope_snapshot || null);
                this.infraCable = { q: '', results: [], open: false, searched: false, picked: task.scope_cable || null };
                // Kabel cuma dipilih lewat UI untuk INFR REQ (lihat onCategoryChange) —
                // O-REQ lama yang kepaksa punya scope_cable tetap dibuka sebagai titik.
                this.infraWorkMode = (task.category?.value ?? task.category) === 'INFR REQ' && task.scope_cable ? 'cable' : 'point';
                if (dateStr) {
                    this.fetchTechAvailability(dateStr.slice(0, 10), task.id);
                }
            },

            get formAction() {
                if (this.modal.isEdit) {
                    return this.modal.updateUrl;
                }
                if (this.isTicketMode) {
                    return '{{ route('tickets.store') }}';
                }
                return '{{ route('fop-tasks.store') }}';
            },

            updatePriority(taskId, newPriority) {
                const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                fetch(`{{ url('/fop-tasks') }}/${taskId}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token
                    },
                    body: JSON.stringify({
                        _method: 'PUT',
                        priority: newPriority
                    })
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        this.showToast('success', 'Prioritas berhasil diubah.');
                    } else {
                        this.showToast('error', data.message || 'Gagal mengubah prioritas.');
                    }
                })
                .catch(() => this.showToast('error', 'Terjadi kesalahan jaringan.'));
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

            refreshFopTaskRow(taskId) {
                const row = document.getElementById('fop-task-row-' + taskId);
                const card = document.getElementById('fop-task-card-' + taskId);
                if (!row && !card) return;

                fetch(`{{ url('/fop-tasks') }}/${taskId}/row`, {
                    headers: {
                        'Accept': 'text/html',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                }).then(res => {
                    if (res.status === 204) {
                        if (row) row.remove();
                        if (card) card.remove();
                        return null;
                    }
                    return res.text();
                }).then(html => {
                    if (!html) return;

                    const wrapper = document.createElement('table');
                    wrapper.innerHTML = '<tbody><tr>' + html + '</tr></tbody>';

                    if (row) {
                        ['tech', 'team', 'status'].forEach(part => {
                            const fresh = wrapper.querySelector('#' + part + '-cell-' + taskId);
                            const current = row.querySelector('#' + part + '-cell-' + taskId);
                            if (fresh && current) {
                                current.replaceWith(fresh);
                            }
                        });
                        if (window.Alpine) {
                            window.Alpine.initTree(row);
                        }
                    }

                    if (card && window.Alpine) {
                        window.Alpine.initTree(card);
                    }
                }).catch(() => {
                    // Diam-diam gagal — gak ganggu kerjaan FOP.
                });
            },

            initFopTaskEchoListeners() {
                if (typeof window.Echo === 'undefined' || !window.Echo) return;

                // Dari server, bukan [data-pop-id] di DOM: baris tabel/kartu
                // dipasang sesuai lebar layar, jadi DOM tak lagi selalu memuat
                // keduanya.
                const popIds = @json($fopTasks->pluck('pop_id')->filter()->unique()->values());

                popIds.forEach(popId => {
                    window.pageEcho('fop-tasks.' + popId)
                        .listen('.FopTaskUpdated', (e) => this.refreshFopTaskRow(e.fop_task_id))
                        .listen('TaskStarted', (e) => { if (e.fop_task_id) this.refreshFopTaskRow(e.fop_task_id); })
                        .listen('TaskCompleted', (e) => { if (e.fop_task_id) this.refreshFopTaskRow(e.fop_task_id); });
                });
            }
        };
    }
</script>
@endsection
