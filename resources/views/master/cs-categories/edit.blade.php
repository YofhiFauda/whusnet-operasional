@extends('layouts.app')

@section('title', 'Ubah '.$cfg['singular'].' - Whusnet Operasional')
@section('page_title', 'Ubah '.$cfg['singular'])

@section('content')
<div class="mb-6">
    <a href="{{ route($cfg['route'].'.index') }}" class="inline-flex items-center gap-2 text-xs font-bold text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 transition-colors">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
        Kembali ke {{ $cfg['title'] }}
    </a>
</div>

<form action="{{ route($cfg['route'].'.update', $category->id) }}" method="POST" class="max-w-3xl mx-auto">
    @csrf
    @method('PUT')
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-6 shadow-sm space-y-5">
        <div class="border-b border-slate-100 dark:border-slate-700/50 pb-3">
            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Informasi Kategori</h3>
            <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5">Mengganti nama ikut mengubah label di laporan bulan-bulan lalu yang memakai kategori ini.</p>
        </div>

        @include('master.cs-categories._form')

        <div class="flex items-center gap-3 justify-end pt-5 border-t border-slate-100 dark:border-slate-700/50">
            <a href="{{ route($cfg['route'].'.index') }}" class="px-4 py-2.5 border border-slate-300 dark:border-slate-600 rounded-md text-sm font-semibold text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">Batal</a>
            <button type="submit" class="px-6 py-2.5 rounded-md shadow-sm text-sm font-semibold text-white bg-sky-600 dark:bg-sky-500 hover:bg-sky-700 transition-colors cursor-pointer">Simpan Perubahan</button>
        </div>
    </div>
</form>
@endsection
