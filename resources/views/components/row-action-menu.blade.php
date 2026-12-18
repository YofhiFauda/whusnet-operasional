@props(['label' => 'Aksi', 'block' => false])

{{-- Tombol "Aksi ▾" per baris + dropdown pilihan aksi — konsep sama dengan
     Aksi Worksheet NOC (noc/worksheet.blade.php), permintaan user 2026-11-30.

     Bedanya SENGAJA: menu `position: fixed` dihitung dari posisi tombol,
     BUKAN `absolute`. Tabel list dibungkus `overflow-x-auto`/`overflow-hidden`
     — dropdown absolute di baris paling bawah ikut terpotong wadahnya. Kalau
     ruang di bawah tombol tidak cukup, menu membuka ke ATAS. Ditutup saat
     scroll/resize supaya tidak melayang terpisah dari tombolnya — scroll
     didengar di fase CAPTURE karena yang di-scroll panel konten (html
     overflow-hidden), bukan window; event scroll tidak bubble.

     Isi menu (slot) = link / <form> biasa. Form di dalamnya tetap di DOM saat
     menu tertutup (x-show), jadi `confirmAction(..., this)` → `form.submit()`
     tetap jalan walau menu sudah menutup duluan.

     SATU menu terbuka sekaligus: tombol pakai `@click.stop` (supaya klik
     tidak bocor ke handler baris/kartu), akibatnya `@click.outside` menu
     LAIN tidak pernah dengar klik itu — dulu buka Aksi baris 2 membiarkan
     menu baris 1 tetap terbuka, menumpuk (bug Monitoring Isolir 2026-12-17).
     Jadi tiap menu yang dibuka mengumumkan `row-action-menu:open` berisi
     id-nya, dan menu lain menutup diri. --}}
<div x-data="{
        open: false,
        top: 0,
        left: 0,
        uid: Math.random().toString(36).slice(2),
        toggle(event) {
            const rect = event.currentTarget.getBoundingClientRect();
            this.open = ! this.open;
            if (! this.open) return;
            window.dispatchEvent(new CustomEvent('row-action-menu:open', { detail: this.uid }));
            this.$nextTick(() => {
                const menu = this.$refs.menu;
                const width = menu.offsetWidth;
                const height = menu.offsetHeight;
                this.left = Math.min(Math.max(8, rect.right - width), window.innerWidth - width - 8);
                this.top = rect.bottom + 6 + height > window.innerHeight
                    ? Math.max(8, rect.top - 6 - height)
                    : rect.bottom + 6;
            });
        },
     }"
     @row-action-menu:open.window="if ($event.detail !== uid) open = false"
     @keydown.escape.window="open = false"
     @scroll.window.capture="open = false"
     @resize.window="open = false"
     {{ $attributes->class([$block ? 'flex-1 sm:flex-none flex' : 'inline-block', 'text-left']) }}>
    <button type="button" @click.stop="toggle($event)" :aria-expanded="open" aria-haspopup="menu"
            class="{{ $block ? 'w-full h-10 justify-center' : 'py-1' }} px-2.5 rounded-lg border border-slate-200/60 dark:border-slate-700/60 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700/60 text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white text-xs font-semibold inline-flex items-center gap-1 transition-all shadow-2xs cursor-pointer">
        <span>{{ $label }}</span>
        <svg class="w-3.5 h-3.5 text-slate-400 dark:text-slate-500 transition-transform duration-200" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>

    <div x-ref="menu"
         x-show="open"
         x-cloak
         role="menu"
         @click.outside="open = false"
         @click="open = false"
         :style="`top: ${top}px; left: ${left}px`"
         x-transition:enter="transition ease-out duration-100"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100"
         x-transition:leave="transition ease-in duration-75"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95"
         class="fixed z-50 w-56 rounded-xl border border-slate-200/70 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-xl py-1.5 divide-y divide-slate-100 dark:divide-slate-700/80 text-left whitespace-normal">
        {{ $slot }}
    </div>
</div>
