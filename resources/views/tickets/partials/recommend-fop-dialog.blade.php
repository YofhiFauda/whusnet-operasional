{{--
    Dialog "Kirim ke FOP" + rekomendasi teknisi NOC
    (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md §5.2).

    Hanya di-@include untuk pemegang `tickets.recommend` — selain itu halaman
    tetap memakai dialog konfirmasi generik (window.confirmTicketAction).
    Dibuka lewat window.openRecommendFopDialog({ code, onConfirm }); dialog ini
    cuma MENGUMPULKAN isian, pengiriman tetap dilakukan pemanggil ke URL
    tickets.escalate yang dirender server (aturan PostTargetRenderedServerSideTest).
--}}
<div x-data="recommendFopDialog(@js(route('tickets.recommendation-technicians')))"
     x-on:open-recommend-fop.window="open($event.detail)"
     x-on:keydown.escape.window="if (show) close()"
     x-show="show" x-cloak
     class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-900/50 p-4"
     role="dialog" aria-modal="true" aria-labelledby="recommend-fop-title">
    <div @click.outside="close()" class="w-full max-w-lg rounded-lg bg-surface border border-border shadow-xl flex flex-col max-h-[90vh]">
        <div class="px-5 py-3 border-b border-border">
            <h2 id="recommend-fop-title" class="text-sm font-bold text-text-main">Kirim Tiket ke FOP</h2>
            <p class="text-xs text-text-muted mt-0.5" x-text="`Eskalasi tiket ${code} ke tim FOP lapangan.`"></p>
        </div>

        <div class="px-5 py-4 space-y-4 overflow-y-auto text-xs">
            <div>
                <label for="recommend-fop-reason" class="block font-bold text-text-secondary mb-1 uppercase tracking-wider">Catatan untuk FOP (opsional)</label>
                <textarea id="recommend-fop-reason" x-model="reason" rows="2" maxlength="1000"
                    class="w-full rounded-lg border border-border bg-background p-2.5 text-text-main focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500"></textarea>
            </div>

            <label class="flex items-center gap-2 font-semibold text-text-main cursor-pointer">
                <input type="checkbox" x-model="withRecommendation" @change="if (withRecommendation && technicians.length === 0) load()" class="rounded border-border">
                Sertakan rekomendasi teknisi
            </label>

            <div x-show="withRecommendation" x-collapse class="space-y-3">
                <div>
                    <label for="recommend-fop-date" class="block font-bold text-text-secondary mb-1 uppercase tracking-wider">Tanggal usulan</label>
                    <input id="recommend-fop-date" type="date" x-model="date" :min="today" @change="load()"
                        class="rounded-lg border border-border bg-background px-2.5 py-1.5 text-text-main">
                    <p class="text-[10px] text-text-muted mt-1">FOP boleh mengoreksi tanggal saat menyetujui.</p>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <span class="font-bold text-text-secondary uppercase tracking-wider">Teknisi</span>
                        <span class="text-[10px] text-text-muted" x-text="`${selected.length} dipilih`"></span>
                    </div>
                    <input type="search" x-model="search" placeholder="Cari teknisi..."
                        class="w-full mb-2 rounded-lg border border-border bg-background px-2.5 py-1.5 text-text-main">
                    <div class="border border-border rounded-lg max-h-56 overflow-y-auto divide-y divide-border">
                        <p x-show="loading" class="px-3 py-2 text-text-muted">Memuat ketersediaan teknisi...</p>
                        <template x-for="tech in filtered" :key="tech.id">
                            <label class="flex items-center justify-between gap-2 px-3 py-2 cursor-pointer hover:bg-surface-muted">
                                <span class="flex items-center gap-2">
                                    <input type="checkbox" :value="tech.id" x-model.number="selected" class="rounded border-border">
                                    <span class="text-text-main" x-text="tech.name"></span>
                                </span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded border"
                                    :class="tech.task_count === 0 ? 'bg-green-50 text-green-700 border-green-200' : (tech.task_count <= 2 ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-red-50 text-red-700 border-red-200')"
                                    x-text="tech.task_count === 0 ? 'Standby' : `${tech.task_count} task`"></span>
                            </label>
                        </template>
                        <p x-show="!loading && filtered.length === 0" class="px-3 py-2 text-text-muted">Tidak ada teknisi.</p>
                    </div>
                </div>
                <p x-show="error" x-text="error" class="text-rose-600 font-semibold"></p>
            </div>
        </div>

        <div class="px-5 py-3 border-t border-border flex justify-end gap-2">
            <button type="button" @click="close()" class="px-4 py-2 rounded-lg border border-border text-xs font-semibold text-text-main hover:bg-surface-muted">Batal</button>
            <button type="button" @click="confirm()" class="px-4 py-2 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold">Kirim ke FOP</button>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
    function recommendFopDialog(techniciansUrl) {
        const today = new Date().toLocaleDateString('en-CA');

        return {
            show: false,
            code: '',
            onConfirm: null,
            reason: '',
            withRecommendation: false,
            today,
            date: today,
            technicians: [],
            selected: [],
            search: '',
            loading: false,
            error: '',

            get filtered() {
                const q = this.search.trim().toLowerCase();
                return q ? this.technicians.filter(t => t.name.toLowerCase().includes(q)) : this.technicians;
            },

            open({ code, onConfirm }) {
                Object.assign(this, {
                    show: true, code, onConfirm, reason: '', withRecommendation: false,
                    date: today, selected: [], search: '', error: '', technicians: [],
                });
            },

            close() {
                this.show = false;
            },

            async load() {
                this.loading = true;
                this.error = '';
                try {
                    const url = new URL(techniciansUrl, window.location.origin);
                    url.searchParams.set('date', this.date);
                    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    const body = await res.json();
                    if (!res.ok) {
                        this.error = body.message || 'Gagal memuat daftar teknisi.';
                        return;
                    }
                    this.technicians = body.technicians;
                } catch (e) {
                    this.error = 'Gangguan jaringan saat memuat daftar teknisi.';
                } finally {
                    this.loading = false;
                }
            },

            confirm() {
                const payload = { reason: this.reason.trim() };

                if (this.withRecommendation) {
                    if (this.selected.length === 0) {
                        this.error = 'Pilih minimal satu teknisi, atau matikan rekomendasi.';
                        return;
                    }
                    if (!this.date || this.date < today) {
                        this.error = 'Tanggal usulan tidak boleh sebelum hari ini.';
                        return;
                    }
                    payload.recommended_technicians = [...this.selected];
                    payload.recommended_task_date = this.date;
                }

                this.close();
                this.onConfirm?.(payload);
            },
        };
    }

    window.openRecommendFopDialog = (detail) => window.dispatchEvent(new CustomEvent('open-recommend-fop', { detail }));
</script>
@endpush
@endonce
