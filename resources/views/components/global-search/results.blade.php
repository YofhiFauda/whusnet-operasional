{{--
    Isi dropdown Global Search (ADHOC-395) — dirender GlobalSearchController,
    disisipkan komponen Alpine `globalSearch` (resources/js/global-search.js).
    Setiap tautan bertanda `data-global-search-item` supaya bisa dipilih ↑/↓/Enter.
    Grup Menu TIDAK dari sini: disusun klien dari tautan sidebar yang sudah
    dirender sesuai izin user (tanpa query DB).
--}}
@php($hasResults = count($groups) > 0)

@foreach ($groups as $group)
    <div class="py-1.5" data-global-search-group="{{ $group['key'] }}">
        <div class="flex items-center justify-between gap-3 px-3 pb-1">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500">{{ $group['label'] }}</p>
            @if ($group['more_url'])
                <a href="{{ $group['more_url'] }}" class="shrink-0 whitespace-nowrap text-[11px] font-medium text-sky-600 dark:text-sky-400 hover:underline">Lihat semua</a>
            @endif
        </div>

        @if ($group['timed_out'])
            <p class="px-3 py-1.5 text-xs text-amber-700 dark:text-amber-400">Pencarian terlalu lama — persempit kata kunci.</p>
        @endif

        @foreach ($group['items'] as $item)
            <a href="{{ $item['url'] }}" data-global-search-item
               class="block px-3 py-1.5 rounded-lg mx-1 hover:bg-sky-50 dark:hover:bg-slate-700/60 data-[active]:bg-sky-50 dark:data-[active]:bg-slate-700/60 focus:outline-none">
                <span class="block text-xs font-medium text-slate-800 dark:text-slate-100 truncate">{{ $item['label'] }}</span>
                @if ($item['sublabel'] !== '')
                    <span class="block text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $item['sublabel'] }}</span>
                @endif
            </a>
        @endforeach
    </div>
@endforeach

@unless ($hasResults)
    <p class="px-3 py-3 text-xs text-slate-500 dark:text-slate-400" data-global-search-empty>Tidak ada data yang cocok dengan “{{ $term }}”.</p>
@endunless
