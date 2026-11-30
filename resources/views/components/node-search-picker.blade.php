{{--
    "Cari Titik" (F3 analisa skala 10k): combobox pencarian node di SERVER.
    Server mengembalikan `{options: [{id, label, ...}]}` maksimal 20 baris —
    tidak ada daftar seluruh node di halaman. URL dirender server (`route()`),
    klien hanya menambah `q`.

    Mode form (default): menyimpan id ke input tersembunyi `$name` (+ label ke
    `{$name}_label` untuk ditampilkan ulang setelah submit GET).
    Mode tautan (`$navigate`): memilih hasil membuka `option[$navigate]`.
--}}
@props([
    'name' => 'node_id',
    'searchUrl',
    'value' => null,
    'label' => null,
    'placeholder' => 'Cari kode atau nama titik…',
    'navigate' => null,
    'inputClass' => 'w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-xs text-slate-700 dark:text-slate-200',
])
<div x-data="{
        q: '', results: [], open: false, loading: false, searched: false,
        picked: @js($value !== null && $value !== '' ? ['id' => $value, 'label' => $label ?: ('#'.$value)] : null),
        async search() {
            const term = this.q.trim();
            if (term.length < 2) { this.results = []; this.searched = false; return; }
            this.loading = true;
            try {
                const url = new URL(@js($searchUrl), window.location.origin);
                url.searchParams.set('q', term);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (this.q.trim() !== term) return;
                this.results = response.ok ? (await response.json()).options : [];
                this.searched = true;
                this.open = true;
            } finally { this.loading = false; }
        },
        choose(option) {
            @if($navigate)
                if (option[@js($navigate)]) window.location.href = option[@js($navigate)];
            @else
                this.picked = option;
                this.q = '';
                this.open = false;
                this.$nextTick(() => this.$dispatch('node-picked', option));
            @endif
        },
        clear() { this.picked = null; this.$nextTick(() => this.$dispatch('node-picked', null)); },
    }" {{ $attributes->merge(['class' => 'relative']) }}>
    @unless($navigate)
        <input type="hidden" name="{{ $name }}" :value="picked ? picked.id : ''">
        <input type="hidden" name="{{ $name }}_label" :value="picked ? picked.label : ''">
        <div x-show="picked" x-cloak class="flex items-center justify-between gap-2 {{ $inputClass }}">
            <span class="truncate" x-text="picked?.label"></span>
            <button type="button" @click="clear()" class="shrink-0 text-slate-400 hover:text-red-500" aria-label="Hapus pilihan titik">✕</button>
        </div>
    @endunless
    <input type="search" x-model="q" x-show="{{ $navigate ? 'true' : '!picked' }}" @input.debounce.300ms="search()" @keydown.escape="open = false"
           autocomplete="off" placeholder="{{ $placeholder }}" class="{{ $inputClass }}">
    <div x-show="open && q.trim().length >= 2" x-cloak @click.outside="open = false"
         class="absolute z-30 mt-1 max-h-72 w-full min-w-64 overflow-y-auto rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 shadow-lg">
        <p x-show="loading" class="px-3 py-2 text-xs text-slate-400">Mencari…</p>
        <p x-show="!loading && searched && results.length === 0" class="px-3 py-2 text-xs text-slate-400">Tidak ada titik cocok.</p>
        <template x-for="option in results" :key="option.id">
            <button type="button" @click="choose(option)" class="block w-full border-b border-slate-100 dark:border-slate-700 px-3 py-2 text-left text-xs last:border-b-0 hover:bg-slate-50 dark:hover:bg-slate-700">
                <span class="block text-slate-700 dark:text-slate-200" x-text="option.label"></span>
                <span x-show="option.pop || option.type" class="block text-[11px] text-slate-400" x-text="[option.pop, option.type].filter(Boolean).join(' · ')"></span>
            </button>
        </template>
    </div>
</div>
