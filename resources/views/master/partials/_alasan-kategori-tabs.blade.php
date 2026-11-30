{{-- Header tab "Master Alasan & Kategori" — tiga master sejenis (Alasan Putus
     Langganan, Kategori Cancel Registrasi, Kategori Upgrade/Downgrade) tampil
     sebagai satu halaman. Tiap tab = route index MILIKNYA SENDIRI (bukan
     ?tab=), jadi deep link, redirect PRG setelah simpan, dan filter/paginasi
     per tab tetap jalan tanpa saling ganggu. Tab hanya muncul kalau user
     punya permission `.view` jenis itu. Urutan & label di sini = satu-satunya
     sumber; sidebar memakai daftar yang sama lewat $alasanKategoriTabs. --}}
@php
    $alasanKategoriTabs = collect([
        ['permission' => 'termination_reasons.view', 'route' => 'master.termination-reasons', 'label' => 'Alasan Putus Langganan'],
        ['permission' => 'cancel_categories.view', 'route' => 'master.cancel-categories', 'label' => 'Kategori Cancel Registrasi'],
        ['permission' => 'package_change_categories.view', 'route' => 'master.package-change-categories', 'label' => 'Kategori Upgrade/Downgrade'],
    ])->filter(fn ($tab) => auth()->user()->hasPermission($tab['permission']));
@endphp

<div class="mb-6">
    <h2 class="text-base font-bold text-slate-800 dark:text-slate-100 mb-3">Master Alasan &amp; Kategori</h2>
    <nav class="flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-slate-700" aria-label="Master Alasan & Kategori">
        @foreach($alasanKategoriTabs as $tab)
            @php $isActive = request()->routeIs($tab['route'].'.*'); @endphp
            <a href="{{ route($tab['route'].'.index') }}"
               @if($isActive) aria-current="page" @endif
               class="whitespace-nowrap px-4 py-2.5 text-sm font-semibold border-b-2 -mb-px transition-colors {{ $isActive ? 'border-sky-600 text-sky-700 dark:border-sky-400 dark:text-sky-300' : 'border-transparent text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 hover:border-slate-300 dark:hover:border-slate-600' }}">
                {{ $tab['label'] }}
            </a>
        @endforeach
    </nav>
</div>
