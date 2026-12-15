@props(['searchHint' => 'Ketik untuk mencari…'])
{{-- Dropdown yang bisa diklik DAN dicari, membungkus SATU <select> asli di
     slot. Logika: resources/js/select-search.js (Alpine `selectSearch`).

     Select tetap nilai form & sumber opsi (termasuk <optgroup>): komponen ini
     cuma menyembunyikannya (sr-only) lalu menulis `select.value` + memicu
     `change` saat opsi dipilih, jadi skrip halaman yang membaca select
     (data-price, toggle FAB, modal Ganti Paket, x-package-summary) tetap jalan.
     Tanpa JS select bawaan yang tampil. Taruh pesan @error & kartu ringkasan
     DI LUAR komponen ini. --}}
<div x-data="selectSearch({ searchHint: @js($searchHint) })"
     {{ $attributes->merge(['class' => 'relative']) }}
     @click.outside="close()"
     @keydown.escape.stop="close()">
    {{ $slot }}

    <div class="relative" x-cloak>
        <input type="text"
               x-ref="input"
               role="combobox"
               autocomplete="off"
               aria-autocomplete="list"
               :aria-expanded="open.toString()"
               :aria-controls="uid"
               :class="inputClass"
               :placeholder="open ? searchHint : emptyLabel"
               :value="open ? query : selectedLabel"
               @focus="openList()"
               @click="openList()"
               @input="onType($event)"
               @keydown.down.prevent="move(1)"
               @keydown.up.prevent="move(-1)"
               @keydown.enter.prevent="pickActive()"
               @keydown.tab="close()">
        <button type="button" tabindex="-1" @mousedown.prevent="toggle()"
                class="absolute inset-y-0 right-0 flex items-center px-2.5 text-slate-400 dark:text-slate-500"
                aria-label="Buka daftar">
            <svg class="h-3.5 w-3.5 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
            </svg>
        </button>
    </div>

    {{-- z-40: footer navigasi wizard (fixed di mobile) pakai z-30 — lihat x-combobox. --}}
    <div x-show="open" x-cloak x-ref="list" :id="uid" role="listbox"
         class="absolute z-40 mt-1 w-full max-h-72 overflow-y-auto rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-lg py-1 text-xs">
        <template x-for="group in groups" :key="group.group">
            <div role="group" :aria-label="group.group">
                <p x-show="group.group" x-text="group.group"
                   class="sticky top-0 bg-slate-50 dark:bg-slate-800 px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400"></p>
                <template x-for="option in group.options" :key="option.value">
                    <button type="button" role="option"
                            :aria-selected="(option.value === select()?.value).toString()"
                            :data-active="(indexOf(option) === active).toString()"
                            @mousedown.prevent="choose(option)"
                            @mouseenter="active = indexOf(option)"
                            :class="indexOf(option) === active ? 'bg-sky-50 dark:bg-sky-900/40' : ''"
                            class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-slate-800 dark:text-slate-100">
                        <span x-text="option.label"></span>
                        <svg x-show="option.value === select()?.value" class="h-3.5 w-3.5 shrink-0 text-sky-600 dark:text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                    </button>
                </template>
            </div>
        </template>

        <p x-show="matches.length === 0" class="px-3 py-2 text-[11px] text-slate-400 dark:text-slate-500">Tidak ada yang cocok dengan pencarian ini.</p>
    </div>
</div>
