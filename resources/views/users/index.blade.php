@extends('layouts.app')

@section('title', 'Manajemen User & Region - Whusnet Operasional')
@section('page_title', 'Manajemen User & Region')

@section('content')
{{-- Flash messages ditangani otomatis oleh global Component Toast (<x-toast />) --}}

{{-- Halaman Type A (Design.md §1.3): header & filter NAKED, ringkasan = flat
     strip, satu-satunya card = panel tabel. Dulu tiga card bertumpuk dan tabel
     harus digeser di HP. Responsif lewat container query panel — pola sama
     dengan Tagihan/Pembayaran (ADHOC-387/388). --}}
<div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h1 class="text-xl sm:text-[22px] font-bold tracking-tight text-slate-900 dark:text-slate-100">Manajemen User &amp; Region</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Kelola user internal, role, dan penugasan Region dari satu halaman.</p>
        </div>
        @if(auth()->user()->hasPermission('users.create'))
        <a href="{{ route('users.create') }}" class="max-md:hidden inline-flex shrink-0 items-center justify-center gap-1.5 h-9 rounded-lg bg-sky-600 px-4 text-sm font-semibold text-white hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
            Tambah User
        </a>
        @endif
    </div>

    {{-- HP: tombol utama jadi FAB kanan bawah (pola sama dengan "Buat Tagihan"),
         supaya header tidak dihabiskan tombol selebar layar. --}}
    @if(auth()->user()->hasPermission('users.create'))
    <a href="{{ route('users.create') }}"
       aria-label="Tambah user"
       class="md:hidden fixed right-4 bottom-[calc(env(safe-area-inset-bottom)+1rem)] z-30 inline-flex items-center justify-center w-14 h-14 rounded-full bg-sky-600 hover:bg-sky-700 active:scale-95 text-white shadow-lg shadow-slate-900/20 transition-transform focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900">
        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
    </a>
    @endif

    {{-- Flat summary strip: satu bingkai, pemisah 1px (gap-px di atas latar garis). --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-px overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-200 dark:bg-slate-700">
        @foreach([
            ['Total user', $totalUsers],
            ['Owner/Admin', $fullAccessUsers],
            ['Dengan Region', $withPopUsers],
            ['Tanpa Region', $withoutPopUsers],
        ] as [$label, $value])
            <div class="bg-white dark:bg-slate-800 px-4 py-3">
                <div class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ $label }}</div>
                <div class="mt-0.5 text-lg font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ number_format($value) }}</div>
            </div>
        @endforeach
    </div>

    @php
        $fieldClass = 'h-10 md:h-9 w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20';
        $btnSecondary = 'inline-flex h-10 md:h-9 items-center justify-center gap-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3.5 text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40';
        $btnPrimary = 'inline-flex h-10 md:h-9 items-center justify-center rounded-lg bg-sky-600 px-4 text-sm font-semibold text-white hover:bg-sky-700 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40';
        $activeFilterCount = collect([$roleId, $status, $popId])->filter(fn ($v) => $v !== '' && $v !== null)->count();
    @endphp
    {{-- Filter bar naked. Pola sama dengan Tagihan/Pembayaran: di HP (< md) cuma
         kotak cari + tombol [Filter] yang membuka bottom sheet; mulai md semua
         field sebaris. SATU <form>, field tidak diduplikasi (sheet = `md:contents`). --}}
    <form action="{{ route('users.index') }}" method="GET"
          x-data="{ sheetOpen: false }"
          @keydown.escape.window="sheetOpen = false"
          class="flex flex-col gap-3 md:grid md:grid-cols-3 lg:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))_auto] md:items-end">
        <div class="flex items-end gap-2 md:col-span-3 lg:col-span-1">
            <div class="flex-1 min-w-0">
                <label for="search" class="max-md:sr-only mb-1.5 block text-xs font-medium text-slate-500 dark:text-slate-400">Cari user</label>
                <input id="search" name="search" type="search" value="{{ $search }}" placeholder="Nama, email, atau nomor HP" class="{{ $fieldClass }}">
            </div>
            <button type="button"
                    @click="sheetOpen = true"
                    aria-controls="user-filter-sheet"
                    :aria-expanded="sheetOpen.toString()"
                    class="{{ $btnSecondary }} md:hidden shrink-0">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4h18l-7 8.5V19l-4 2v-8.5L3 4z"/></svg>
                Filter
                @if($activeFilterCount > 0)
                    <span class="inline-flex items-center justify-center min-w-5 h-5 px-1.5 rounded-full bg-sky-600 text-white text-[11px] font-semibold tabular-nums">{{ $activeFilterCount }}</span>
                @endif
            </button>
        </div>

        {{-- Latar gelap bottom sheet — HP saja. --}}
        <div x-show="sheetOpen" x-cloak x-transition.opacity
             @click="sheetOpen = false"
             class="md:hidden fixed inset-0 z-[55] bg-slate-900/50 dark:bg-slate-950/75"
             style="display: none;"></div>

        <div id="user-filter-sheet"
             role="group" aria-label="Filter user"
             :class="{ 'max-md:flex!': sheetOpen }"
             class="max-md:hidden max-md:fixed max-md:inset-x-0 max-md:bottom-0 max-md:z-[60] max-md:flex-col max-md:max-h-[85dvh] max-md:bg-white max-md:dark:bg-slate-800 max-md:border-t max-md:border-slate-200 max-md:dark:border-slate-700 max-md:rounded-t-xl max-md:shadow-2xl md:contents">
            <div class="md:hidden flex items-center justify-between gap-3 px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">Filter user</span>
                <button type="button" @click="sheetOpen = false" aria-label="Tutup filter"
                        class="inline-flex items-center justify-center w-10 h-10 -mr-2 rounded-lg text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-700 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="max-md:grid max-md:grid-cols-1 sm:max-md:grid-cols-2 max-md:gap-3 max-md:px-4 max-md:py-4 max-md:overflow-y-auto md:contents">
                <div>
                    <label for="role_id" class="mb-1.5 block text-xs font-medium text-slate-500 dark:text-slate-400">Role</label>
                    <select id="role_id" name="role_id" class="{{ $fieldClass }}">
                        <option value="">Semua Role</option>
                        @foreach($roles as $role)
                            <option value="{{ $role->id }}" @selected((string) $roleId === (string) $role->id)>{{ $role->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="status" class="mb-1.5 block text-xs font-medium text-slate-500 dark:text-slate-400">Status</label>
                    <select id="status" name="status" class="{{ $fieldClass }}">
                        <option value="">Semua Status</option>
                        <option value="active" @selected($status === 'active')>Aktif</option>
                        <option value="inactive" @selected($status === 'inactive')>Nonaktif</option>
                    </select>
                </div>

                <div>
                    <label for="pop_id" class="mb-1.5 block text-xs font-medium text-slate-500 dark:text-slate-400">Region</label>
                    <select id="pop_id" name="pop_id" class="{{ $fieldClass }}">
                        <option value="">Semua Region</option>
                        @foreach($pops as $pop)
                            <option value="{{ $pop->id }}" @selected((string) $popId === (string) $pop->id)>{{ $pop->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Di HP jadi footer sheet (tetap terlihat walau isi sheet di-scroll). --}}
            <div class="flex gap-2 max-md:px-4 max-md:pt-3 max-md:pb-[max(0.75rem,env(safe-area-inset-bottom))] max-md:border-t max-md:border-slate-200 max-md:dark:border-slate-700 md:col-span-3 md:justify-end lg:col-span-1">
                <a href="{{ route('users.index') }}" class="{{ $btnSecondary }} max-md:flex-1">Reset</a>
                <button type="submit" class="{{ $btnPrimary }} max-md:flex-1">Terapkan</button>
            </div>
        </div>
    </form>

    @php
        // Kolom dilipat lewat container query atas LEBAR PANEL (sidebar 72/256px
        // membuat lebar konten beda di ukuran layar yang sama):
        //   panel ≥ 60rem : tabel, semua kolom
        //   panel 52–60rem: kolom Email dilipat ke bawah Nama
        //   panel < 52rem : <table>/<tbody> block, tiap <tr> jadi GRID (kartu),
        //                   header kolom disembunyikan.
        //     < 40rem (HP)  : [nama | Edit] / [role | status] / [region]
        //     40–52 (tablet): [nama | region ... | Edit] / [nama | role | status | Edit]
        $cellPad = 'px-4 @min-[72rem]:px-6 py-3 @max-[52rem]:p-0!';
    @endphp
    <div class="@container overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-xs @if(auth()->user()->hasPermission('users.create')) max-md:mb-20 @endif">
        {{-- [contain:paint] WAJIB: tanpa ini lebar tabel bisa bocor ke viewport
             browser HP lalu seluruh halaman di-zoom-out (bug ADHOC-387). --}}
        <div class="overflow-x-auto overscroll-x-contain [contain:paint]">
            <table class="w-full border-collapse text-left text-sm text-slate-700 dark:text-slate-200 @max-[52rem]:block">
                <thead class="@max-[52rem]:hidden">
                    <tr class="border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs font-semibold text-slate-500 dark:text-slate-400">
                        <th scope="col" class="{{ $cellPad }}">Nama</th>
                        <th scope="col" class="{{ $cellPad }} hidden @min-[60rem]:table-cell">Email</th>
                        <th scope="col" class="{{ $cellPad }}">Role</th>
                        <th scope="col" class="{{ $cellPad }}">Region</th>
                        <th scope="col" class="{{ $cellPad }} text-center">Status</th>
                        <th scope="col" class="{{ $cellPad }} text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50 @max-[52rem]:block">
                    @forelse($users as $user)
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/40 transition-colors @max-[52rem]:grid @max-[52rem]:gap-x-3 @max-[52rem]:gap-y-2 @max-[52rem]:px-4 @max-[52rem]:py-3.5 @max-[40rem]:grid-cols-[minmax(0,1fr)_auto] @max-[40rem]:[grid-template-areas:'nama_aksi'_'peran_status'_'region_region'] @min-[40rem]:grid-cols-[minmax(0,1.3fr)_auto_minmax(0,1fr)_auto] @min-[40rem]:[grid-template-areas:'nama_region_region_aksi'_'nama_peran_status_aksi']">
                        <td class="{{ $cellPad }} @max-[52rem]:block @max-[52rem]:[grid-area:nama] @max-[52rem]:min-w-0">
                            <div class="font-semibold text-slate-900 dark:text-slate-100 truncate">{{ $user->name }}</div>
                            <div class="text-xs text-slate-500 dark:text-slate-400 font-mono">{{ $user->phone ?? '-' }}</div>
                            {{-- Kolom Email dilipat ke sini kalau panel < 60rem. --}}
                            <div class="@min-[60rem]:hidden text-xs text-slate-500 dark:text-slate-400 break-all">{{ $user->email }}</div>
                        </td>
                        <td class="{{ $cellPad }} hidden @min-[60rem]:table-cell text-slate-600 dark:text-slate-400 break-all">{{ $user->email }}</td>
                        <td class="{{ $cellPad }} @max-[52rem]:block @max-[52rem]:[grid-area:peran] @max-[52rem]:self-center">
                            <span class="inline-flex whitespace-nowrap rounded-full border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-700/40 px-2 py-0.5 text-xs font-semibold text-slate-700 dark:text-slate-300">
                                {{ optional($user->role)->name ?? '-' }}
                            </span>
                        </td>
                        <td class="{{ $cellPad }} text-slate-600 dark:text-slate-400 @max-[52rem]:block @max-[52rem]:[grid-area:region] @max-[52rem]:min-w-0">
                            @if($user->pops->isEmpty())
                                <span class="text-xs text-slate-400 dark:text-slate-500">Belum ditugaskan</span>
                            @else
                                {{-- Kartu HP: Region berjajar (wrap) supaya tak memanjang ke bawah. --}}
                                <div class="space-y-1 @max-[52rem]:space-y-0 @max-[52rem]:flex @max-[52rem]:flex-wrap @max-[52rem]:gap-x-3 @max-[52rem]:gap-y-0.5">
                                    @foreach($user->pops->take(3) as $pop)
                                        <div class="text-xs text-slate-700 dark:text-slate-300">
                                            <span class="font-semibold">{{ $pop->name }}</span>
                                            <span class="text-slate-400 dark:text-slate-500">({{ $pop->code }})</span>
                                        </div>
                                    @endforeach
                                    @if($user->pops->count() > 3)
                                        <div class="text-xs text-slate-400 dark:text-slate-500">+{{ $user->pops->count() - 3 }} Region lainnya</div>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td class="{{ $cellPad }} text-center @max-[52rem]:block @max-[52rem]:[grid-area:status] @max-[52rem]:self-center @max-[40rem]:text-right @min-[40rem]:@max-[52rem]:text-left">
                            <span class="inline-flex whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-semibold {{ $user->status?->value === 'active' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800/50' : 'bg-rose-50 dark:bg-rose-500/10 text-rose-700 dark:text-rose-400 border-rose-200 dark:border-rose-500/30' }}">
                                {{ $user->status?->label() ?? 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="{{ $cellPad }} text-right whitespace-nowrap @max-[52rem]:block @max-[52rem]:[grid-area:aksi] @max-[52rem]:self-start">
                            @if(auth()->user()->hasPermission('users.update'))
                            {{-- Satu-satunya aksi baris → tombol langsung, bukan menu.
                                 Warna sky lembut sama dengan tombol Aksi Tagihan/Pembayaran. --}}
                            <a href="{{ route('users.edit', $user) }}"
                               aria-label="Edit user {{ $user->name }}"
                               class="inline-flex items-center gap-1.5 h-8 @max-[52rem]:h-10 px-3 rounded-lg border border-sky-300 dark:border-sky-500/50 bg-sky-50 dark:bg-sky-500/10 hover:bg-sky-100 dark:hover:bg-sky-500/20 hover:border-sky-400 text-sky-700 dark:text-sky-300 shadow-xs text-xs @max-[52rem]:text-sm font-semibold transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
                                Edit
                            </a>
                            @else
                            <span class="text-xs text-slate-400 dark:text-slate-500">-</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr class="@max-[52rem]:block">
                        <td colspan="6" class="px-6 py-10 text-center text-sm text-slate-500 dark:text-slate-400 @max-[52rem]:block">
                            Tidak ada user yang cocok dengan filter.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
        <div class="border-t border-slate-200 dark:border-slate-700 px-4 @min-[72rem]:px-6 py-4">
            {{ $users->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
