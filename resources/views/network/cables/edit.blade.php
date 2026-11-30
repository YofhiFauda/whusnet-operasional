@extends('layouts.app')

@section('title', 'Ubah Kabel '.$cable->code.' - Whusnet Operasional')
@section('page_title', 'Ubah Kabel')

@section('content')
<div class="mb-6">
    <a href="{{ route('network.cables.show', $cable) }}" class="inline-flex items-center gap-2 text-xs font-bold text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200">
        ← Kembali ke detail kabel
    </a>
</div>

<form action="{{ route('network.cables.update', $cable) }}" method="POST" class="max-w-6xl mx-auto bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-6 shadow-sm space-y-5">
    @csrf
    @method('PUT')
    <div class="border-b border-slate-100 dark:border-slate-700/50 pb-3">
        <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Kabel {{ $cable->code }}</h3>
        <p class="text-xs text-slate-400 mt-0.5">Status: {{ $cable->status->label() }}</p>
    </div>

    @include('network.cables._form', ['cable' => $cable, 'cabangs' => collect()])

    <div class="flex items-center gap-3 justify-end pt-4 border-t border-slate-100 dark:border-slate-700/50">
        <a href="{{ route('network.cables.show', $cable) }}" class="px-4 py-2.5 border border-slate-300 dark:border-slate-600 rounded-md text-sm font-semibold text-slate-700 dark:text-slate-300">Batal</a>
        <button type="submit" class="px-6 py-2.5 rounded-md text-sm font-semibold text-white bg-sky-600 hover:bg-sky-700">Simpan Perubahan</button>
    </div>
</form>
@endsection
