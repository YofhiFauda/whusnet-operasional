{{--
    Drawer kanan "Tinjau Rekomendasi Teknisi NOC" di papan /fop-tasks
    (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md). Dibuka lewat event
    window `open-recommendation-drawer` { url } dari badge
    (fop_tasks.partials.recommendation-badge).

    SENGAJA fetch JSON, bukan form POST + redirect: aturan CLAUDE.md
    "mutasi data → halaman sendiri" ada karena back()->withErrors() menutup
    modal/drawer dan error hilang. Di sini error 422 dirender DI DALAM drawer
    dan drawer tetap terbuka, jadi alasan aturan itu tidak berlaku. Halaman
    penuh fop-tasks/{id}/recommendation tetap ada untuk tautan notifikasi.

    Semua URL datang dari payload server (route()), klien tidak merakit path
    (PostTargetRenderedServerSideTest).

    Responsif: HP (<640px) layar penuh dengan tombol aksi menempel di bawah
    (aman dari home-indicator lewat safe-area); tablet 28rem; laptop 32rem;
    desktop lebar 36rem. Fokus dikunci di panel (x-trap), Esc menutup.
--}}
<div x-data="fopRecommendationDrawer()" @open-recommendation-drawer.window="openFrom($event.detail.url)">
    <template x-teleport="body">
        <div x-show="open" x-cloak
             class="fixed inset-0 z-[9998] overflow-hidden"
             role="dialog" aria-modal="true" aria-labelledby="recommendation-drawer-title"
             @keydown.escape.window="open && close()">
            <div x-show="open" @click="close()"
                 x-transition:enter="transition-opacity ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                 x-transition:leave="transition-opacity ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                 class="absolute inset-0 bg-slate-900/60 backdrop-blur-xs" aria-hidden="true"></div>

            <div class="absolute inset-y-0 right-0 flex max-w-full sm:pl-10 pointer-events-none">
                <div x-show="open" x-trap.noscroll="open"
                     x-transition:enter="transform transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
                     x-transition:leave="transform transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
                     data-recommendation-drawer-panel
                     class="pointer-events-auto w-screen sm:max-w-md lg:max-w-lg xl:max-w-xl h-dvh flex flex-col bg-white dark:bg-slate-900 border-l border-slate-200 dark:border-slate-800 shadow-2xl">

                    {{-- Header --}}
                    <div class="px-4 sm:px-5 py-3.5 sm:py-4 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/60 flex items-start justify-between gap-3 shrink-0">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold border"
                                      :class="statusClass()" x-text="data.status_label || 'Memuat…'"></span>
                                <span class="font-mono text-slate-500 dark:text-slate-400" x-text="data.task_number"></span>
                            </div>
                            <h2 id="recommendation-drawer-title" class="mt-1 text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100 leading-snug break-words" x-text="data.tugas || 'Rekomendasi Teknisi'"></h2>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 break-words">
                                <span x-text="data.ticket_number"></span><span x-show="data.ticket_number && data.pop"> · </span><span x-text="data.pop"></span>
                            </p>
                        </div>
                        <button type="button" @click="close()" aria-label="Tutup (Esc)"
                                class="p-2 -m-1 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-200/60 dark:hover:bg-slate-700/60 transition-colors cursor-pointer shrink-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    {{-- Isi (scroll sendiri) --}}
                    <div class="flex-1 overflow-y-auto overscroll-contain px-4 sm:px-5 py-4 space-y-4 text-xs">
                        <div x-show="loading && !data.id" class="space-y-2" aria-live="polite">
                            <div class="h-16 rounded-lg bg-slate-100 dark:bg-slate-800 animate-pulse"></div>
                            <div class="h-24 rounded-lg bg-slate-100 dark:bg-slate-800 animate-pulse"></div>
                        </div>

                        <div x-show="generalError" role="alert"
                             class="rounded-lg border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 px-3 py-2.5 text-red-700 dark:text-red-400 font-medium" x-text="generalError"></div>

                        <template x-if="data.id">
                            <div class="space-y-4">
                                {{-- Usulan NOC --}}
                                <section class="rounded-lg border border-slate-200 dark:border-slate-700 overflow-hidden">
                                    <h3 class="px-3 py-2 bg-slate-50 dark:bg-slate-800/50 border-b border-slate-200 dark:border-slate-700 text-[10px] font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300">Usulan NOC</h3>
                                    <dl class="grid grid-cols-2 gap-x-3 gap-y-2.5 p-3">
                                        <div class="min-w-0">
                                            <dt class="text-[10px] uppercase tracking-wider text-slate-400">Oleh</dt>
                                            <dd class="font-medium text-slate-800 dark:text-slate-200 break-words" x-text="data.recommender || '—'"></dd>
                                        </div>
                                        <div class="min-w-0">
                                            <dt class="text-[10px] uppercase tracking-wider text-slate-400">Waktu</dt>
                                            <dd class="font-medium text-slate-800 dark:text-slate-200" x-text="data.recommended_at || '—'"></dd>
                                        </div>
                                        <div class="min-w-0">
                                            <dt class="text-[10px] uppercase tracking-wider text-slate-400">Tanggal usulan</dt>
                                            <dd class="font-medium text-slate-800 dark:text-slate-200" x-text="data.recommended_date_label || '—'"></dd>
                                        </div>
                                        <div class="min-w-0 col-span-2 sm:col-span-1">
                                            <dt class="text-[10px] uppercase tracking-wider text-slate-400">Keluhan</dt>
                                            <dd class="font-medium text-slate-800 dark:text-slate-200 break-words" x-text="data.issue || '—'"></dd>
                                        </div>
                                    </dl>
                                    <div x-show="data.status !== 'menunggu'" class="border-t border-slate-200 dark:border-slate-700 px-3 py-2.5 text-slate-600 dark:text-slate-300">
                                        Ditinjau <span class="font-semibold" x-text="data.reviewer || 'sistem'"></span> · <span x-text="data.reviewed_at || '—'"></span>
                                        <p x-show="data.reject_reason" class="mt-1">Alasan: <span class="font-semibold" x-text="data.reject_reason"></span></p>
                                    </div>
                                </section>

                                {{-- Teknisi usulan + ketersediaan --}}
                                <section class="rounded-lg border border-slate-200 dark:border-slate-700 overflow-hidden">
                                    <div class="px-3 py-2 bg-slate-50 dark:bg-slate-800/50 border-b border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-2">
                                        <h3 class="text-[10px] font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300">Teknisi Usulan</h3>
                                        <span class="text-[10px] text-slate-500 dark:text-slate-400">
                                            Ketersediaan <span class="font-semibold" x-text="data.review_date_label"></span>
                                            <span x-show="loading" class="ml-1 animate-pulse">memuat…</span>
                                        </span>
                                    </div>
                                    <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                                        <template x-for="tech in data.technicians" :key="tech.id">
                                            <li class="px-3 py-2.5 flex flex-wrap items-center justify-between gap-2">
                                                <span class="font-medium text-slate-800 dark:text-slate-200 break-words min-w-0" x-text="tech.name"></span>
                                                <span class="px-1.5 py-0.5 rounded border text-[10px] whitespace-nowrap" :class="loadClass(tech)" :title="(tech.task_numbers || []).join(', ')" x-text="loadLabel(tech)"></span>
                                            </li>
                                        </template>
                                        <li x-show="(data.technicians || []).length === 0" class="px-3 py-2.5 text-slate-500">Teknisi usulan sudah tidak ditemukan.</li>
                                    </ul>
                                </section>

                                {{-- Form keputusan (hanya pemegang fop_tasks.review & masih menunggu) --}}
                                <template x-if="data.can_review">
                                    <section class="rounded-lg border border-slate-200 dark:border-slate-700 p-3 space-y-3">
                                        <div>
                                            <label for="recommendation-drawer-date" class="block text-[10px] font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1">Tanggal jadwal (boleh dikoreksi)</label>
                                            <input id="recommendation-drawer-date" type="date" x-model="date" :min="data.min_date" @change="reload()"
                                                   class="w-full sm:w-auto rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-sm">
                                            <p x-show="errors.task_date" class="mt-1 text-red-600 font-medium" x-text="(errors.task_date || [])[0]"></p>
                                        </div>

                                        {{-- x-show biasa, BUKAN x-collapse: x-collapse mengunci tinggi
                                             wadah sehingga pesan error 422 yang muncul belakangan
                                             terpotong tak terlihat (uji browser HP 2026-12-09). --}}
                                        <div x-show="mode === 'reject'" aria-live="polite">
                                            <label for="recommendation-drawer-reason" class="block text-[10px] font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1">Alasan penolakan (wajib)</label>
                                            <textarea id="recommendation-drawer-reason" x-ref="reason" x-model="reason" rows="3" maxlength="500"
                                                      class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-sm"></textarea>
                                            <p x-show="errors.reason" class="mt-1 text-red-600 font-medium" x-text="(errors.reason || [])[0]"></p>
                                            <p class="mt-1 text-slate-500">Task tetap Draft — assign teknisi dari papan setelah ini.</p>
                                        </div>
                                    </section>
                                </template>
                            </div>
                        </template>
                    </div>

                    {{-- Footer aksi — menempel di bawah, area jempol di HP --}}
                    <div class="shrink-0 border-t border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-4 sm:px-5 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                        <template x-if="data.can_review">
                            <div class="grid grid-cols-2 gap-2">
                                <template x-if="mode !== 'reject'">
                                    <button type="button" @click="mode = 'reject'; errors = {}; $nextTick(() => $refs.reason?.focus())" :disabled="busy"
                                            class="px-4 py-2.5 rounded-lg border border-red-300 dark:border-red-800 text-red-700 dark:text-red-400 text-sm font-bold hover:bg-red-50 dark:hover:bg-red-950/30 disabled:opacity-60 cursor-pointer">Tolak</button>
                                </template>
                                <template x-if="mode === 'reject'">
                                    <button type="button" @click="mode = null; errors = {}" :disabled="busy"
                                            class="px-4 py-2.5 rounded-lg border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-200 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-slate-800 disabled:opacity-60 cursor-pointer">Kembali</button>
                                </template>
                                <template x-if="mode !== 'reject'">
                                    <button type="button" @click="submit('approve')" :disabled="busy"
                                            class="px-4 py-2.5 rounded-lg bg-green-600 hover:bg-green-700 text-white text-sm font-bold disabled:opacity-60 cursor-pointer"
                                            x-text="busy ? 'Memproses…' : 'Setujui & Jadwalkan'"></button>
                                </template>
                                <template x-if="mode === 'reject'">
                                    <button type="button" @click="submit('reject')" :disabled="busy"
                                            class="px-4 py-2.5 rounded-lg bg-red-600 hover:bg-red-700 text-white text-sm font-bold disabled:opacity-60 cursor-pointer"
                                            x-text="busy ? 'Memproses…' : 'Kirim Penolakan'"></button>
                                </template>
                            </div>
                        </template>
                        <div class="flex items-center justify-between gap-2" :class="data.can_review ? 'mt-2' : ''">
                            <a :href="data.urls?.history" x-show="data.urls" class="text-[11px] font-semibold text-sky-600 hover:underline">Detail & riwayat task</a>
                            <button type="button" x-show="!data.can_review" @click="close()"
                                    class="ml-auto px-4 py-2 rounded-lg border border-slate-300 dark:border-slate-600 text-sm font-semibold cursor-pointer">Tutup</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
    // function (bukan const) — skrip halaman dijalankan ulang tiap navigasi
    // boost; deklarasi const level-atas melempar "already declared" (ADHOC-369).
    function fopRecommendationDrawer() {
        return {
            open: false,
            loading: false,
            busy: false,
            data: {},
            date: '',
            mode: null,
            reason: '',
            errors: {},
            generalError: '',

            async openFrom(url) {
                Object.assign(this, { open: true, data: {}, mode: null, reason: '', errors: {}, generalError: '', date: '' });
                await this.fetchPayload(url);
                this.date = this.data.review_date || '';
            },

            close() {
                this.open = false;
            },

            reload() {
                if (!this.data.urls || !this.date) return;
                const url = new URL(this.data.urls.show, window.location.origin);
                url.searchParams.set('date', this.date);
                this.errors = {};
                this.fetchPayload(url.toString(), true);
            },

            async fetchPayload(url, keepMode = false) {
                this.loading = true;
                this.generalError = '';
                try {
                    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    const body = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        this.generalError = body.message || 'Gagal memuat rekomendasi.';
                        return;
                    }
                    const mode = this.mode;
                    this.data = body;
                    if (keepMode) this.mode = mode;
                } catch (e) {
                    this.generalError = 'Gangguan jaringan saat memuat rekomendasi.';
                } finally {
                    this.loading = false;
                }
            },

            async submit(action) {
                const url = this.data.urls?.[action];
                if (!url || this.busy) return;

                this.busy = true;
                this.errors = {};
                this.generalError = '';
                const payload = action === 'approve' ? { task_date: this.date } : { reason: this.reason.trim() };

                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                        body: JSON.stringify(payload),
                    });
                    const body = await res.json().catch(() => ({}));

                    if (res.status === 422) {
                        this.errors = body.errors || {};
                        // Error yang bukan milik satu field (mis. teknisi nonaktif,
                        // sudah ditinjau orang lain) ditampilkan sebagai banner.
                        const fieldKeys = ['task_date', 'reason'];
                        const other = Object.entries(this.errors).filter(([k]) => !fieldKeys.includes(k)).flatMap(([, v]) => v);
                        this.generalError = other.length ? other.join(' ') : '';
                        return;
                    }
                    if (!res.ok) {
                        this.generalError = body.message || 'Aksi gagal, silakan coba lagi.';
                        return;
                    }

                    this.afterDecision(body);
                } catch (e) {
                    this.generalError = 'Gangguan jaringan saat mengirim keputusan.';
                } finally {
                    this.busy = false;
                }
            },

            afterDecision(body) {
                window.Toast?.success('Berhasil', body.message);
                if ((body.team_conflicts || []).length) {
                    window.Toast?.warning('Peringatan', 'Ada konflik tim harian — cek tombol Konflik Team di papan.');
                }

                document.querySelectorAll(`[data-recommendation-badge="${body.fop_task_id}"]`).forEach((el) => el.remove());
                document.querySelectorAll('[data-recommendation-pending-count]').forEach((el) => { el.textContent = body.pending_count; });
                if (body.pending_count === 0 && !new URLSearchParams(window.location.search).has('recommendation')) {
                    document.querySelectorAll('[data-recommendation-filter]').forEach((el) => el.remove());
                }

                // Sel Teknisi/Team/Status baris tabel di-refresh di tempat
                // (fopTaskPageHandler.refreshFopTaskRow) — sama dengan jalur Echo.
                const page = document.querySelector('[x-data="fopTaskPageHandler()"]');
                const handler = page && window.Alpine ? window.Alpine.$data(page) : null;
                handler?.refreshFopTaskRow?.(body.fop_task_id);

                this.close();
            },

            statusClass() {
                return {
                    menunggu: 'bg-amber-50 dark:bg-amber-900/20 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-800',
                    disetujui: 'bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 border-green-200 dark:border-green-800',
                    ditolak: 'bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-400 border-red-200 dark:border-red-800',
                }[this.data.status] || 'bg-slate-50 text-slate-500 border-slate-200';
            },

            loadLabel(tech) {
                if (tech.task_count === null) return 'Tidak aktif / bukan teknisi';
                return tech.task_count === 0 ? 'Standby (0 task)' : `${tech.task_count} task lain`;
            },

            loadClass(tech) {
                if (tech.task_count === null) return 'bg-red-50 text-red-700 border-red-200';
                if (tech.task_count === 0) return 'bg-green-50 text-green-700 border-green-200';
                return tech.task_count <= 2 ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-red-50 text-red-700 border-red-200';
            },
        };
    }
</script>
