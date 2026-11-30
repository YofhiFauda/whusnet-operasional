@extends('layouts.app')

{{-- Dipakai dua master (Kategori Cancel Registrasi & Kategori Upgrade/Downgrade);
     $cfg dari CsCategoryController::TYPES. --}}
@section('title', $cfg['title'].' - Whusnet Operasional')
@section('page_title', $cfg['title'])

@section('content')
@include('master.partials._alasan-kategori-tabs')

@php
    $user = auth()->user();
    $canCreate = $user->hasPermission($cfg['permission'].'.create');
    $canUpdate = $user->hasPermission($cfg['permission'].'.update');
    $canDelete = $user->hasPermission($cfg['permission'].'.delete');
    $th = 'px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider';
@endphp

<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-6 mb-6 shadow-sm">
    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">{{ $cfg['title'] }}</h3>
    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">{{ $cfg['description'] }} Kategori yang sudah dipakai tidak bisa dihapus — nonaktifkan supaya hilang dari pilihan, riwayat laporan tetap utuh.</p>
</div>

<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-5 mb-6 shadow-sm">
    <form action="{{ route($cfg['route'].'.index') }}" method="GET" class="flex flex-col lg:flex-row items-end lg:items-center justify-between gap-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 w-full lg:max-w-2xl">
            <div>
                <label for="search" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5">Pencarian</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Nama kategori..."
                       class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-md text-sm text-slate-800 dark:text-slate-200 bg-white dark:bg-slate-800 placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-sky-500 focus:border-sky-500">
            </div>
            <div>
                <label for="status" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5">Status</label>
                <select id="status" name="status" class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-md text-sm text-slate-800 dark:text-slate-200 bg-white dark:bg-slate-800 focus:outline-none focus:ring-1 focus:ring-sky-500 focus:border-sky-500">
                    <option value="">Semua Status</option>
                    <option value="active" @selected($status === 'active')>Aktif</option>
                    <option value="inactive" @selected($status === 'inactive')>Nonaktif</option>
                </select>
            </div>
        </div>

        <div class="flex items-center gap-2 w-full lg:w-auto shrink-0 justify-end">
            <button type="submit" class="flex-1 lg:flex-none inline-flex items-center justify-center px-4 py-2 border border-slate-300 dark:border-slate-600 rounded-md shadow-sm text-sm font-semibold text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors cursor-pointer">Filter</button>
            @if($search || $status)
                <a href="{{ route($cfg['route'].'.index') }}" class="inline-flex items-center justify-center px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-md text-sm text-slate-500 dark:text-slate-400 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">Reset</a>
            @endif
            @if($canCreate)
                <a href="{{ route($cfg['route'].'.create') }}" class="flex-1 lg:flex-none inline-flex items-center justify-center gap-2 px-4 py-2 rounded-md shadow-sm text-sm font-semibold text-white bg-sky-600 dark:bg-sky-500 hover:bg-sky-700 transition-colors">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" /></svg>
                    Tambah Kategori
                </a>
            @endif
        </div>
    </form>
</div>

<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden shadow-sm">
    @if($categories->isEmpty())
        <div class="p-16 text-center">
            <h4 class="text-sm font-bold text-slate-800 dark:text-slate-200">Tidak ada kategori ditemukan</h4>
            <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">
                {{ ($search || $status) ? 'Silakan reset filter pencarian.' : 'Tambahkan kategori — dropdown di form butuh minimal satu kategori aktif.' }}
            </p>
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-800/50">
                    <tr>
                        <th scope="col" class="{{ $th }} w-20">Urutan</th>
                        <th scope="col" class="{{ $th }}">Nama Kategori</th>
                        <th scope="col" class="{{ $th }} text-right">Dipakai</th>
                        <th scope="col" class="{{ $th }}">Status</th>
                        <th scope="col" class="{{ $th }} text-center w-32">Aksi</th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-slate-800 divide-y divide-slate-100 dark:divide-slate-700/50">
                    @foreach($categories as $category)
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-700/20 transition-colors">
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-mono text-slate-500 dark:text-slate-400">{{ $category->sort_order }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-slate-800 dark:text-slate-200">{{ $category->name }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-xs font-mono text-slate-500 dark:text-slate-400">{{ number_format($category->usages_count) }} {{ $cfg['usage'] }}</td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($category->is_active)
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/50">Aktif</span>
                                @else
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-slate-100 dark:bg-slate-700/50 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center text-sm">
                                <div class="flex items-center justify-center gap-2">
                                    @if($canUpdate)
                                        <a href="{{ route($cfg['route'].'.edit', $category->id) }}" class="p-1 text-slate-400 dark:text-slate-500 hover:text-sky-600 hover:bg-sky-50 dark:hover:bg-sky-900/20 rounded-md transition-colors" title="Ubah Kategori">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                                        </a>
                                        <form action="{{ route($cfg['route'].'.toggle', $category->id) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit"
                                                    class="p-1 text-slate-400 dark:text-slate-500 hover:text-amber-600 hover:bg-amber-50 dark:hover:bg-amber-900/20 rounded-md transition-colors cursor-pointer"
                                                    title="{{ $category->is_active ? 'Nonaktifkan' : 'Aktifkan' }} Kategori"
                                                    onclick="event.preventDefault(); window.confirmDelete(@js('Yakin '.($category->is_active ? 'menonaktifkan' : 'mengaktifkan').' kategori '.$category->name.'?'), this.closest('form'))">
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                                            </button>
                                        </form>
                                    @endif
                                    @if($canDelete)
                                        <form action="{{ route($cfg['route'].'.destroy', $category->id) }}" method="POST" class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" @disabled($category->usages_count > 0)
                                                    class="p-1 rounded-md transition-colors {{ $category->usages_count > 0 ? 'text-slate-300 dark:text-slate-700 cursor-not-allowed' : 'text-slate-400 dark:text-slate-500 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-900/20 cursor-pointer' }}"
                                                    title="{{ $category->usages_count > 0 ? 'Masih dipakai, tidak bisa dihapus' : 'Hapus Kategori' }}"
                                                    @if($category->usages_count === 0)
                                                    onclick="event.preventDefault(); window.confirmDelete(@js('Hapus permanen kategori '.$category->name.'?'), this.closest('form'))"
                                                    @endif>
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($categories->hasPages())
            <div class="px-6 py-4 border-t border-slate-100 dark:border-slate-700/50">{{ $categories->links() }}</div>
        @endif
    @endif
</div>
@endsection
