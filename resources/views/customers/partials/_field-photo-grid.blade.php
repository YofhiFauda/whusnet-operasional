{{--
    Grid foto lapangan (survey, pemasangan, speed test) — dipakai tab Survey,
    tab Pemasangan, dan tab Dokumen & Berkas. Dulu tiga salinan loop identik
    yang membuka foto di tab baru; sekarang klik foto = modal pratinjau
    (aksi view-only = modal, lihat CLAUDE.md "Aksi baru").

    Halaman yang meng-include partial ini WAJIB juga meng-include
    customers.partials._document-preview-modal — tanpa itu
    openDocumentPreview() tidak terdefinisi dan klik foto diam saja.

    @param array<int, array{path: ?string, title: string, icon: string}> $photos
    @param string $gridClass
--}}
<div class="grid {{ $gridClass }} gap-4">
    @foreach ($photos as $photo)
        <div class="border border-slate-200 dark:border-slate-700 rounded-xl p-3 bg-slate-50 dark:bg-slate-900/40 text-center">
            @php $url = foto_publik($photo['path']); @endphp
            @if($url)
                <button type="button"
                        onclick="openDocumentPreview(this)"
                        data-url="{{ $url }}"
                        data-image="1"
                        data-title="{{ $photo['title'] }}"
                        class="block w-full h-32 rounded mb-2 overflow-hidden bg-slate-200 dark:bg-slate-700 cursor-zoom-in"
                        title="Pratinjau {{ $photo['title'] }}">
                    <img src="{{ foto_thumb($photo['path']) }}" loading="lazy" decoding="async" alt="{{ $photo['title'] }}" class="w-full h-32 object-cover">
                </button>
                <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">{{ $photo['title'] }}</span>
                <button type="button"
                        onclick="openDocumentPreview(this)"
                        data-url="{{ $url }}"
                        data-image="1"
                        data-title="{{ $photo['title'] }}"
                        class="text-[11px] text-sky-600 font-bold hover:underline cursor-pointer">Lihat Foto</button>
            @elseif($photo['path'])
                <div class="h-32 bg-slate-200 dark:bg-slate-700 rounded mb-2 flex flex-col items-center justify-center text-slate-500">
                    <i class="fa-solid fa-triangle-exclamation text-3xl mb-1 text-yellow-500"></i>
                    <span class="text-[11px] font-mono">FILE TIDAK ADA</span>
                </div>
                <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">{{ $photo['title'] }}</span>
                <span class="text-[11px] text-yellow-600 dark:text-yellow-400 font-semibold">Berkas hilang di penyimpanan</span>
            @else
                <div class="h-32 bg-slate-200 dark:bg-slate-700 rounded mb-2 flex flex-col items-center justify-center text-slate-500">
                    <i class="fa-solid {{ $photo['icon'] }} text-3xl mb-1 text-slate-400"></i>
                    <span class="text-[11px] font-mono">Tidak ada file</span>
                </div>
                <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">{{ $photo['title'] }}</span>
                <span class="text-[11px] text-slate-400 font-semibold">Belum diunggah</span>
            @endif
        </div>
    @endforeach
</div>
