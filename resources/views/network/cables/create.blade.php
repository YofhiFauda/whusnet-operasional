@extends('layouts.app')

@section('title', 'Tambah Kabel - Whusnet Operasional')
@section('page_title', 'Tambah Kabel')

@section('content')
<div class="mb-6">
    <a href="{{ route('network.cables.index') }}" class="inline-flex items-center gap-2 text-xs font-bold text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200">
        ← Kembali ke Master Kabel
    </a>
</div>

<form action="{{ route('network.cables.store') }}" method="POST" class="max-w-6xl mx-auto bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-6 shadow-sm space-y-5">
    @csrf
    <div class="border-b border-slate-100 dark:border-slate-700/50 pb-3">
        <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Kabel baru</h3>
        <p class="text-xs text-slate-400 mt-0.5">Kabel dicatat sebagai <b>rencana</b>. Teknisi mengaktifkannya lewat laporan "Pasang kabel" (meter roll ikut tercatat ke kabel ini).</p>
    </div>

    @include('network.cables._form', ['cable' => null])

    <div class="flex items-center gap-3 justify-end pt-4 border-t border-slate-100 dark:border-slate-700/50">
        <a href="{{ route('network.cables.index') }}" class="px-4 py-2.5 border border-slate-300 dark:border-slate-600 rounded-md text-sm font-semibold text-slate-700 dark:text-slate-300">Batal</a>
        <button type="submit" class="px-6 py-2.5 rounded-md text-sm font-semibold text-white bg-sky-600 hover:bg-sky-700">Simpan Kabel</button>
    </div>
</form>
@endsection
