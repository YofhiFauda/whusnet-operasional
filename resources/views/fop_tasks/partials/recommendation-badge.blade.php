{{-- Badge rekomendasi teknisi NOC yang menunggu tinjauan — dipakai baris tabel
     (row-cells) DAN kartu mobile (mobile-card) supaya FOP di HP juga melihatnya.
     Klik = buka drawer tinjau (fop_tasks.partials.recommendation-drawer).

     SENGAJA <button>, bukan <a href> + @click.prevent: uji browser 2026-12-09
     di HP, navigasi hx-boost menangkap klik <a> lebih dulu dari Alpine →
     pindah ke halaman penuh, drawer tak pernah terbuka. URL dirender server
     (data-url), klien tidak merakit path.
     docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md --}}
@if($task->hasPendingRecommendation())
    <button type="button"
            data-recommendation-badge="{{ $task->id }}"
            data-url="{{ route('fop-tasks.recommendation.show', $task) }}"
            @click="window.dispatchEvent(new CustomEvent('open-recommendation-drawer', { detail: { url: $el.dataset.url } }))"
            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60 hover:bg-amber-100 dark:hover:bg-amber-900/50 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500/40"
            title="NOC merekomendasikan teknisi — klik untuk meninjau">
        Rekomendasi NOC ({{ count($task->recommended_technician_ids ?? []) }})
    </button>
@endif
