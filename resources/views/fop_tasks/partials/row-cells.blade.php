{{-- Tiga <td> ini (Teknisi, Team, Status) sengaja dipisah dari fop_tasks/index.blade.php
     biar bisa di-refetch per baris lewat fop-tasks.row saat App\Events\FopTaskUpdated
     masuk (Echo) — ganti setTimeout(reload) lama (docs/plan/analisa-realtime-spa-
     operasional.md §2.2 no. 13). Dipakai DUA cara: render awal (@include di
     index.blade.php) dan fragment mentah lewat FopTaskController::row(). Tombol di
     sini pakai @click Alpine (bukan onclick) — kalau di-inject lewat fetch, WAJIB
     dipanggil window.Alpine.initTree() setelahnya biar directive-nya kebind. --}}
<td class="px-3.5 py-3 align-top" id="tech-cell-{{ $task->id }}">
    <div class="flex flex-wrap gap-1.5 items-center min-w-[156px]">
        @php
            // Lapor Nanti terkunci ke teknisi — switch/cancel dinonaktifkan di
            // sini, dan FopTaskController::abortIfReportDeferred() nolak kalau
            // tetap dipaksa lewat request langsung.
            $lockedFromFop = $task->status->isLockedFromFop();
            $visibleTechs = $task->technicians->take(2);
            $hiddenTechsCount = $task->technicians->count() - 2;
        @endphp
        @forelse($visibleTechs as $tech)
            @php
                // Ambil nama depan saja untuk menghemat ruang
                $firstName = explode(' ', trim($tech->name))[0];
                $initial = strtoupper(mb_substr(trim($tech->name), 0, 1));
            @endphp
            <button type="button" @disabled($lockedFromFop)
                @click="openSwitchModal({{ $task->id }}, '{{ $task->task_number }}', @js($task->tugas), '{{ $task->task_date?->toDateString() }}', {{ $tech->id }}, @js($tech->name))"
                class="group/tech inline-flex items-center gap-1.5 pl-1 pr-2 py-0.5 rounded-full text-[11px] font-medium bg-sky-50/90 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300 border border-sky-200/80 dark:border-sky-800/60 hover:bg-sky-100 dark:hover:bg-sky-900/60 hover:border-sky-300 dark:hover:border-sky-700 transition-all duration-150 cursor-pointer disabled:cursor-not-allowed disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40"
                title="{{ $tech->name }} — klik untuk Switch Teknisi">
                <span class="w-4 h-4 rounded-full bg-sky-600/15 dark:bg-sky-400/20 text-sky-700 dark:text-sky-300 text-[9px] font-bold flex items-center justify-center shrink-0">{{ $initial }}</span>
                <span>{{ \Illuminate\Support\Str::limit($firstName, 12) }}</span>
                @if(!$lockedFromFop)
                    <svg class="w-2.5 h-2.5 text-sky-500/70 opacity-0 group-hover/tech:opacity-100 transition-opacity duration-150 -ml-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                    </svg>
                @endif
            </button>
        @empty
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium bg-slate-100/80 dark:bg-slate-700/50 text-slate-500 dark:text-slate-400 border border-dashed border-slate-300 dark:border-slate-600">
                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                Belum di-assign
            </span>
        @endforelse

        @if($hiddenTechsCount > 0)
            <div class="relative" x-data="{ openHidden: false }">
                <button type="button" @click="openHidden = !openHidden"
                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 dark:bg-slate-700/70 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-600 hover:bg-slate-200 dark:hover:bg-slate-600 transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40"
                    title="Lihat {{ $hiddenTechsCount }} teknisi lainnya">
                    +{{ $hiddenTechsCount }}
                </button>
                <div x-show="openHidden"
                     @click.away="openHidden = false"
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                     x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-100"
                     x-transition:leave-start="opacity-100 scale-100"
                     x-transition:leave-end="opacity-0 scale-95"
                     class="absolute z-40 mt-1.5 min-w-[168px] bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-lg py-1.5"
                     style="display: none;">
                    <p class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500 border-b border-slate-100 dark:border-slate-700/60">Teknisi Lainnya</p>
                    @foreach($task->technicians->skip(2) as $tech)
                        <button type="button" @disabled($lockedFromFop)
                            @click="openSwitchModal({{ $task->id }}, '{{ $task->task_number }}', @js($task->tugas), '{{ $task->task_date?->toDateString() }}', {{ $tech->id }}, @js($tech->name)); openHidden = false"
                            class="w-full text-left px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 hover:bg-sky-50 dark:hover:bg-sky-950/40 hover:text-sky-700 dark:hover:text-sky-300 transition-colors cursor-pointer disabled:cursor-not-allowed disabled:opacity-60 flex items-center justify-between gap-2">
                            <span>{{ $tech->name }}</span>
                            @if(!$lockedFromFop)
                                <svg class="w-3 h-3 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                                </svg>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
        {{-- Rekomendasi teknisi dari NOC yang menunggu keputusan FOP
             (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md). Task tetap
             Draft tanpa teknisi sampai disetujui — badge ini satu-satunya
             penanda di papan. --}}
        @include('fop_tasks.partials.recommendation-badge', ['task' => $task])
    </div>
</td>
<td class="px-3.5 py-3 whitespace-nowrap align-top" id="team-cell-{{ $task->id }}">
    @if($task->team)
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/50">
            <svg class="w-3 h-3 text-sky-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            {{ $task->team->name }}
        </span>
    @elseif($task->technicians->count() === 1)
        <button type="button"
                @click="openTeamSelectionModal({{ $task->id }}, '{{ $task->task_number }}', '{{ addslashes($task->tugas) }}', '{{ $task->task_date?->format('Y-m-d') }}')"
                class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[11px] font-medium text-sky-700 dark:text-sky-300 bg-sky-50/70 dark:bg-sky-950/30 border border-dashed border-sky-300 dark:border-sky-700 hover:bg-sky-100 dark:hover:bg-sky-900/50 transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40">
            <svg class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
            </svg>
            Masukkan ke Team
        </button>
    @else
        @php
            $taskDate = $task->task_date?->toDateString();
            $techIds = $task->technicians->pluck('id')->all();
            $candidates = \App\Models\FopTaskTeam::whereDate('work_date', $taskDate)
                ->whereHas('members', fn($q) => $q->whereIn('users.id', $techIds))
                ->get()
                ->map(fn($t) => ['team_id' => $t->id, 'team_name' => $t->name])
                ->all();
        @endphp
        @if(count($candidates) >= 2)
            <button type="button"
                    @click="triggerConflictModal({{ $task->id }}, '{{ $task->task_number }}', {{ json_encode($candidates) }})"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800/50 hover:bg-rose-100 dark:hover:bg-rose-900/50 transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500/40"
                    title="Klik untuk memilih team">
                <svg class="w-3.5 h-3.5 text-rose-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
                <span>Konflik Roster</span>
            </button>
        @else
            <span class="text-slate-300 dark:text-slate-600 text-xs">—</span>
        @endif
    @endif
</td>
<td class="px-3.5 py-3 whitespace-nowrap align-top" id="status-cell-{{ $task->id }}">
    @php
        // FopTask.status share vocab persis sama TaskStatus (unifikasi
        // 2026-07-20) — kalau udah ada Task eksekusi terhubung, pakai label/
        // badge dari situ. Kalau belum (FopTask
        // standalone, task_id null, masih 'draft' — belum ada teknisi
        // di-assign), pakai punya FopTask sendiri, dikasih label khusus biar
        // gak nyesatin ("draft" doang kurang jelas buat FOP).
        $statusValue = $task->status->value;
        $statusLabel = $task->task
            ? $task->task->status->label()
            : ($statusValue === 'draft' ? 'Belum Ditugaskan' : $task->status->label());
        $statusClasses = $task->task
            ? $task->task->status->displayBadgeClasses()
            : ($statusValue === 'draft' ? 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/70' : $task->status->displayBadgeClasses());
    @endphp
    <div class="flex flex-col gap-1.5 items-start">
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold border w-fit {{ $statusClasses }}"
              title="Status realtime — mengikuti progres laporan teknisi">
            @if($statusValue === 'in_progress')
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse shrink-0" aria-hidden="true"></span>
            @endif
            {{ $statusLabel }}
        </span>
        @can('fop_tasks.cancel')
            @if(!in_array($statusValue, ['selesai', 'dibatalkan']) && !in_array($task->category->value, ['SURVEY', 'PSB']) && ! $task->status->isLockedFromFop())
                <button type="button"
                        @click="openCancelModal({{ $task->id }}, '{{ $task->task_number }}')"
                        class="inline-flex items-center gap-1 text-[10px] font-medium text-rose-600 dark:text-rose-400 hover:text-rose-700 dark:hover:text-rose-300 hover:underline px-1 transition-colors cursor-pointer">
                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                    <span>Batalkan</span>
                </button>
            @endif
        @endcan
    </div>
</td>
