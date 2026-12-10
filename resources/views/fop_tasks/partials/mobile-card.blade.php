{{-- ══════════════════════════════════════════════════════════════
     FOP TASK — MOBILE CARD COMPONENT
     Desain khusus layar sentuh (mobile & small tablet < 768px):
     - Touch targets ergonomis (min 40px-44px)
     - Hierarki visual jelas (Kategori, Nomor Task, Status, SLA, Judul, Pelanggan)
     - Quick Action Bar: Call, Maps, WhatsApp, Switch, Edit, Detail, Cancel
     - Terintegrasi dengan Alpine.js handler fopTaskPageHandler()
     ══════════════════════════════════════════════════════════════ --}}
@php
    $isHistory = $isHistory ?? false;
    $ticket = $task->relationLoaded('ticket') ? $task->ticket : null;
    $customer = $task->relationLoaded('customer') ? $task->customer : null;
    $taskRelation = $task->relationLoaded('task') ? $task->task : null;
    $villageRelation = $task->relationLoaded('village') ? $task->village : null;
    $popRelation = $task->relationLoaded('pop') ? $task->pop : null;
    $teamRelation = $task->relationLoaded('team') ? $task->team : null;
    $technicians = $task->relationLoaded('technicians') ? $task->technicians : collect([]);

    // Lapor Nanti terkunci ke teknisi — semua aksi FOP (switch, cancel, edit,
    // hapus, prioritas) dimatikan; server juga nolak (abortIfReportDeferred).
    $lockedFromFop = $task->status->isLockedFromFop();
    $canDeleteTask = !in_array($task->category->value, ['SURVEY', 'PSB'], true) && !$ticket && !$isHistory && !$lockedFromFop;

    // Pelanggan & Kontak (dari ticket atau customer relation)
    $customerName = $ticket?->customer_name ?? ($customer?->full_name ?? null);
    $customerPhone = $ticket?->customer_phone ?? ($customer?->primary_phone ?? null);
    $customerCid = ($ticket && $ticket->relationLoaded('customer') ? $ticket->customer?->cid : null)
        ?? ($customer?->cid ?? null);
    $customerAddress = $ticket?->customer_address ?? ($customer?->address ?? null);
    $customerLat = $ticket?->customer_latitude ?? ($customer?->latitude ?? null);
    $customerLng = $ticket?->customer_longitude ?? ($customer?->longitude ?? null);

    // Status Logic
    $statusValue = $task->status->value;
    $statusLabel = $taskRelation
        ? $taskRelation->status->label()
        : ($statusValue === 'draft' ? 'Belum Ditugaskan' : $task->status->label());
    $statusClasses = $taskRelation
        ? $taskRelation->status->displayBadgeClasses()
        : ($statusValue === 'draft' ? 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/70' : $task->status->displayBadgeClasses());

    // Urgency & Visual Indicator
    $isTaskToday = !$isHistory && $task->task_date && $task->task_date->isToday();
    $isTaskOverdue = !$isHistory && $task->task_date && $task->task_date->isPast() && !$task->task_date->isToday() && !in_array($task->status->value, ['selesai', 'dibatalkan'], true);
@endphp

<article class="bg-white dark:bg-slate-800/95 border {{ $isTaskOverdue ? 'border-l-4 border-l-rose-500 border-slate-200/90 dark:border-slate-700/80' : ($isTaskToday ? 'border-l-4 border-l-amber-500 border-slate-200/90 dark:border-slate-700/80' : 'border-slate-200/90 dark:border-slate-700/80') }} rounded-2xl p-4 shadow-xs hover:shadow-md transition-all duration-200 motion-reduce:transition-none flex flex-col gap-3 relative overflow-hidden"
     id="fop-task-card-{{ $task->id }}"
     data-pop-id="{{ $task->pop_id }}">

    {{-- ══ 1. Card Header: Checkbox, Kategori, Task Number, Status ══ --}}
    <div class="flex items-start justify-between gap-2 border-b border-slate-100 dark:border-slate-700/60 pb-2.5">
        <div class="flex items-center gap-2 flex-wrap">
            @if(!$isHistory)
                <input type="checkbox"
                       aria-label="Pilih task {{ $task->task_number }}"
                       value="{{ $task->id }}"
                       :checked="selectedTaskIds.includes({{ $task->id }})"
                       @click.stop="toggleSelectTask({{ $task->id }})"
                       class="w-4 h-4 rounded-md border-slate-300 dark:border-slate-600 dark:bg-slate-700 text-sky-600 focus-visible:ring-2 focus-visible:ring-sky-500 cursor-pointer">
            @endif
            <span class="px-2 py-0.5 rounded-md text-[11px] font-bold tracking-wide border {{ $task->category instanceof \App\Enums\TaskType ? $task->category->badgeClasses() : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-400' }}">
                {{ $task->category instanceof \App\Enums\TaskType ? $task->category->value : $task->category }}
            </span>
            <span class="text-xs font-mono font-semibold text-slate-500 dark:text-slate-400">
                {{ $task->task_number }}
            </span>
        </div>

        <div class="flex items-center gap-1.5 shrink-0" id="mobile-status-cell-{{ $task->id }}">
            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border {{ $statusClasses }}">
                @if($statusValue === 'in_progress')
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse shrink-0" aria-hidden="true"></span>
                @endif
                {{ $statusLabel }}
            </span>
        </div>
    </div>

    {{-- ══ 2. Jadwal & SLA Notice (Jika Ada) ══ --}}
    @if(! $isHistory && $task->isScheduledPastClientDate())
        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-50 dark:bg-amber-900/20 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800/40">Jadwal lewat batas SLA</span>
    @endif
    @if($task->client_request_date && !$isHistory)
        <div class="flex items-center gap-1.5 text-xs">
            @if($task->client_request_date->lte(\Illuminate\Support\Carbon::today()))
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800/50">
                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse shrink-0" aria-hidden="true"></span>
                    <span>JADWAL HARI INI</span>
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-medium bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800/50">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                    <span>Permintaan: {{ $task->client_request_date->format('d/m/Y') }}</span>
                </span>
            @endif
        </div>
    @elseif(!$isHistory && $task->relationLoaded('customer') && !$task->isScheduledForFutureClientDate())
        <div class="flex items-center">
            <x-countdown-timer
                deadline="{{ $task->slaDeadline()->toIso8601String() }}"
                :total-seconds="$task->slaTotalSeconds()"
                label="SLA {{ $task->category->label() }}"
                :compact="true"
            />
        </div>
    @endif

    {{-- ══ 3. Judul Tugas & Info Pelanggan ══ --}}
    <div class="space-y-1.5">
        <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 leading-snug">
            {{ $task->tugas }}
        </h3>

        @if($customerName || $customerCid)
            <div class="flex items-center gap-2 flex-wrap text-xs text-slate-600 dark:text-slate-300">
                <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                </svg>
                <span class="font-semibold">{{ $customerName ?? 'Pelanggan' }}</span>
                @if($customerCid)
                    <span class="font-mono text-[11px] text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-700/60 px-1.5 py-0.5 rounded-md border border-slate-200/70 dark:border-slate-600/60">CID: {{ $customerCid }}</span>
                @endif
            </div>
        @endif
    </div>

    {{-- ══ 4. Issue / Gangguan / Alasan Batal ══ --}}
    @if($task->status->value === 'dibatalkan' && $task->cancel_reason)
        <div class="flex items-start gap-2 p-2.5 rounded-xl bg-rose-50/80 dark:bg-rose-950/30 border border-rose-200/70 dark:border-rose-900/40 text-rose-700 dark:text-rose-300 text-xs">
            <svg class="w-4 h-4 text-rose-500 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <div class="flex-1 leading-snug">
                <span class="font-bold">Alasan Batal:</span> {{ $task->cancel_reason }}
            </div>
        </div>
    @elseif($task->issue)
        <div class="flex items-start gap-2 p-2.5 rounded-xl bg-rose-50/80 dark:bg-rose-950/30 border border-rose-200/70 dark:border-rose-900/40 text-rose-700 dark:text-rose-300 text-xs">
            <svg class="w-4 h-4 text-rose-500 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
            </svg>
            <div class="flex-1 leading-snug">
                <span class="font-bold">Issue:</span> {{ $task->issue }}
            </div>
        </div>
    @endif

    {{-- ══ 5. Metadata Grid: Area, Tanggal, Prioritas, Tim ══ --}}
    <div class="grid grid-cols-2 gap-2.5 text-xs bg-slate-50/90 dark:bg-slate-900/50 p-3 rounded-xl border border-slate-200/60 dark:border-slate-700/60">
        <div>
            @if($isHistory)
                <span class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Area</span>
                <span class="font-medium text-slate-800 dark:text-slate-200 truncate block mt-0.5" title="{{ $villageRelation?->name ?? '—' }}">
                    {{ $villageRelation?->name ?? '—' }}
                </span>
            @else
                <span class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Cabang</span>
                <span class="font-medium text-slate-800 dark:text-slate-200 truncate block mt-0.5" title="{{ $popRelation?->name ?? '—' }}">
                    {{ $popRelation?->name ?? '—' }}
                </span>
            @endif
        </div>

        <div>
            <span class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Tanggal Task</span>
            <span class="font-mono font-medium text-slate-800 dark:text-slate-200 block mt-0.5">
                {{ $task->task_date ? $task->task_date->format('d/m/Y H:i') : '—' }}
            </span>
        </div>

        <div class="col-span-2 flex items-center justify-between gap-2 pt-2 border-t border-slate-200/70 dark:border-slate-700/60">
            <div class="flex items-center gap-1.5">
                <span class="text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Prioritas:</span>
                @if($canEditFopTaskType && !$isHistory && !$lockedFromFop)
                    <select aria-label="Prioritas {{ $task->task_number }}" @change="updatePriority({{ $task->id }}, $event.target.value)"
                            x-data="{ currentPriority: '{{ $task->priority->value }}' }"
                            x-model="currentPriority"
                            class="text-xs font-semibold rounded-lg border px-2.5 py-1 outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40 transition-colors cursor-pointer dark:bg-slate-800 dark:text-slate-200"
                            :class="{
                                'border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800': currentPriority === 'low',
                                'border-yellow-300 dark:border-yellow-700/60 text-yellow-800 dark:text-yellow-300 bg-yellow-50 dark:bg-yellow-950/40': currentPriority === 'Medium',
                                'border-orange-300 dark:border-orange-700/60 text-orange-800 dark:text-orange-300 bg-orange-50 dark:bg-orange-950/40': currentPriority === 'High',
                                'border-rose-300 dark:border-rose-700/60 text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-950/40 font-bold': currentPriority === 'Urgent'
                            }">
                        <option value="low">Low</option>
                        <option value="Medium">Medium</option>
                        <option value="High">High</option>
                        <option value="Urgent">Urgent</option>
                    </select>
                @else
                    <span class="font-bold text-xs {{ $task->priority->value === 'Urgent' ? 'text-rose-600 dark:text-rose-400' : ($task->priority->value === 'High' ? 'text-orange-600 dark:text-orange-400' : ($task->priority->value === 'Medium' ? 'text-yellow-600 dark:text-yellow-400' : 'text-slate-600 dark:text-slate-400')) }}">
                        {{ $task->priority->value }}
                    </span>
                @endif
            </div>

            {{-- Team Tag --}}
            <div id="mobile-team-cell-{{ $task->id }}">
                @if($teamRelation)
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-lg text-[11px] font-semibold bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800/60">
                        <svg class="w-3 h-3 text-sky-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span>{{ $teamRelation->name }}</span>
                    </span>
                @elseif(!$isHistory && $technicians->count() === 1)
                    <button type="button"
                            @click="openTeamSelectionModal({{ $task->id }}, '{{ $task->task_number }}', '{{ addslashes($task->tugas) }}', '{{ $task->task_date?->format('Y-m-d') }}')"
                            class="inline-flex items-center gap-1 text-xs text-sky-600 dark:text-sky-400 hover:underline font-semibold cursor-pointer">
                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" /></svg>
                        <span>Masukkan Tim</span>
                    </button>
                @elseif(!$isHistory)
                    @php
                        $taskDate = $task->task_date?->toDateString();
                        $techIds = $technicians->pluck('id')->all();
                        $candidates = \App\Models\FopTaskTeam::whereDate('work_date', $taskDate)
                            ->whereHas('members', fn($q) => $q->whereIn('users.id', $techIds))
                            ->get()
                            ->map(fn($t) => ['team_id' => $t->id, 'team_name' => $t->name])
                            ->all();
                    @endphp
                    @if(count($candidates) >= 2)
                        <button type="button"
                                @click="triggerConflictModal({{ $task->id }}, '{{ $task->task_number }}', {{ json_encode($candidates) }})"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[11px] font-bold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-900/50 cursor-pointer">
                            <svg class="w-3.5 h-3.5 text-rose-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            <span>Konflik Tim</span>
                        </button>
                    @else
                        <span class="text-slate-400 dark:text-slate-500 text-xs">—</span>
                    @endif
                @endif
            </div>
        </div>
    </div>

    {{-- ══ 6. Teknisi Bertugas ══ --}}
    <div class="space-y-1.5" id="mobile-tech-cell-{{ $task->id }}">
        <span class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Teknisi Bertugas</span>
        <div class="flex flex-wrap gap-1.5 items-center">
            @forelse($technicians as $tech)
                @if(!$isHistory && !$lockedFromFop)
                    <button type="button"
                            @click="openSwitchModal({{ $task->id }}, '{{ $task->task_number }}', @js($task->tugas), '{{ $task->task_date?->toDateString() }}', {{ $tech->id }}, @js($tech->name))"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-sky-50 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800/60 hover:bg-sky-100 dark:hover:bg-sky-900/50 transition-colors shadow-2xs cursor-pointer"
                            title="{{ $tech->name }} — tap untuk switch teknisi">
                        <span class="w-2 h-2 rounded-full bg-sky-500"></span>
                        <span>{{ $tech->name }}</span>
                        <svg class="w-3 h-3 text-sky-500 ml-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" /></svg>
                    </button>
                @else
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-700/60 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                        <span class="w-2 h-2 rounded-full bg-slate-400"></span>
                        <span>{{ $tech->name }}</span>
                    </span>
                @endif
            @empty
                <span class="text-slate-500 dark:text-slate-400 text-xs italic">Belum ada teknisi yang di-assign</span>
            @endforelse
            @unless($isHistory)
                @include('fop_tasks.partials.recommendation-badge', ['task' => $task])
            @endunless
        </div>
    </div>

    {{-- ══ 7. Quick Touch Actions (Thumb-Zone Ergonomic Footer) ══ --}}
    <div class="pt-2.5 border-t border-slate-100 dark:border-slate-700/60 flex items-center justify-between gap-2 flex-wrap">
        {{-- Direct Contact & Navigation Shortcuts --}}
        <div class="flex items-center gap-1.5">
            @if($customerPhone)
                <a href="tel:{{ $customerPhone }}"
                   class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60 hover:bg-emerald-100 transition-colors shadow-2xs"
                   title="Telepon: {{ $customerPhone }}"
                   aria-label="Telepon {{ $customerPhone }}">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                    </svg>
                </a>
            @endif

            @if($customerLat && $customerLng)
                <a href="https://www.google.com/maps/search/?api=1&query={{ $customerLat }},{{ $customerLng }}" target="_blank" rel="noopener"
                   class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800/60 hover:bg-sky-100 transition-colors shadow-2xs"
                   title="Buka Lokasi Google Maps"
                   aria-label="Buka Lokasi Google Maps">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                </a>
            @elseif($customerAddress || $villageRelation)
                <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode(($customerAddress ?? '').' '.($villageRelation?->name ?? '')) }}" target="_blank" rel="noopener"
                   class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-700/60 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-600 hover:bg-slate-200 transition-colors shadow-2xs"
                   title="Cari Alamat di Peta"
                   aria-label="Cari Alamat di Peta">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                    </svg>
                </a>
            @endif

            {{-- WhatsApp Dispatch Format Copy Shortcut --}}
            <button type="button"
                    @click="copyWhatsAppFormat({
                        task_number: '{{ $task->task_number }}',
                        tugas: @js($task->tugas),
                        category: '{{ $task->category instanceof \App\Enums\TaskType ? $task->category->value : $task->category }}',
                        priority: '{{ $task->priority->value }}',
                        customer_name: @js($customerName ?? '—'),
                        cid: '{{ $customerCid ?? '—' }}',
                        phone: '{{ $customerPhone ?? '—' }}',
                        address: @js($customerAddress ?? ($villageRelation?->name ?? '—')),
                        village: @js($villageRelation?->name ?? '—'),
                        odp: '{{ $ticket?->customer_odp ?? '—' }}',
                        issue: @js($task->issue ?? ($ticket?->detail_keluhan ?? '—')),
                        lat: '{{ $customerLat ?? '' }}',
                        lng: '{{ $customerLng ?? '' }}'
                    })"
                    class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60 hover:bg-emerald-100 transition-colors shadow-2xs cursor-pointer"
                    title="Salin Format Pesan WhatsApp Dispatch"
                    aria-label="Salin Format WhatsApp {{ $task->task_number }}">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3" />
                </svg>
            </button>
        </div>

        {{-- Main Task Action Buttons --}}
        <div class="flex items-center gap-1.5 ml-auto">
            @if(!$isHistory)
                @can('fop_tasks.cancel')
                    @if(!in_array($statusValue, ['selesai', 'dibatalkan']) && !in_array($task->category->value, ['SURVEY', 'PSB']) && !$lockedFromFop)
                        <button type="button"
                                @click="openCancelModal({{ $task->id }}, '{{ $task->task_number }}')"
                                class="px-2.5 py-1.5 rounded-xl text-xs font-semibold bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300 border border-rose-200 dark:border-rose-900/50 hover:bg-rose-100 transition-colors cursor-pointer">
                            Cancel
                        </button>
                    @endif
                @endcan
            @endif

            <a href="{{ route('fop-tasks.history.show', $task->id) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-slate-100 dark:bg-slate-700/70 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-600 hover:bg-slate-200 transition-colors shadow-2xs">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                <span>Detail</span>
            </a>

            @if(!$isHistory && !$lockedFromFop)
                <button type="button"
                        @click="openEditModal({{ json_encode($task->editModalPayload()) }}, {{ json_encode($technicians->pluck('id')) }}, '{{ route('fop-tasks.update', $task->id) }}')"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-sky-50 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800/60 hover:bg-sky-100 transition-colors shadow-2xs cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                    <span>Edit</span>
                </button>

                @if($canDeleteTask)
                    <form action="{{ route('fop-tasks.destroy', $task->id) }}" method="POST" data-confirm="Apakah Anda yakin ingin menghapus Task FOP ini?" class="inline-block">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="p-2 rounded-xl text-rose-600 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-900/50 hover:bg-rose-100 transition-colors shadow-2xs cursor-pointer" title="Hapus" aria-label="Hapus {{ $task->task_number }}">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                        </button>
                    </form>
                @endif
            @endif
        </div>
    </div>
</article>
