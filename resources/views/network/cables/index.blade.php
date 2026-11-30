@extends('layouts.app')

@section('title', 'Master Kabel - Whusnet Operasional')
@section('page_title', 'Master Kabel')

@section('content')
<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-5 mb-6 shadow-sm">
    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Master Kabel</h3>
    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
        Satu baris = satu kabel fisik <b>dari ujung A ke ujung B</b> (mis. ODP I1-1 → ODP I1-2). FOP menjadwalkan pasang/perbaikan/bongkar
        ke kabel ini; meter roll yang dipasang teknisi tercatat sebagai milik kabel.
    </p>
</div>

<form action="{{ route('network.cables.index') }}" method="GET" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-5 mb-6 shadow-sm flex flex-col lg:flex-row gap-3 lg:items-end">
    <div class="flex-1">
        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5">Cari</label>
        <input type="text" name="search" value="{{ $search }}" placeholder="Kode kabel atau kode/nama node ujung…"
               class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-md text-sm text-slate-800 dark:text-slate-200 bg-white dark:bg-slate-800">
    </div>
    <div>
        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5">Cabang</label>
        <select name="pop_id" class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-md text-sm bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200">
            <option value="">Semua Cabang</option>
            @foreach($cabangs as $cabang)
                <option value="{{ $cabang->id }}" @selected($popId === $cabang->id)>{{ $cabang->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5">Status</label>
        <select name="status" class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-md text-sm bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200">
            <option value="">Semua Status</option>
            @foreach(\App\Enums\CableStatus::cases() as $case)
                <option value="{{ $case->value }}" @selected($status === $case)>{{ $case->label() }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex gap-2">
        <button type="submit" class="px-4 py-2 border border-slate-300 dark:border-slate-600 rounded-md text-sm font-semibold text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800">Filter</button>
        @can('network_cables.create')
            <a href="{{ route('network.cables.create') }}" class="px-4 py-2 rounded-md text-sm font-semibold text-white bg-sky-600 hover:bg-sky-700">+ Tambah Kabel</a>
        @endcan
    </div>
</form>

<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden shadow-sm">
    @if($cables->isEmpty())
        <div class="p-12 text-center">
            <h4 class="text-sm font-bold text-slate-800 dark:text-slate-200">Belum ada kabel</h4>
            <p class="text-xs text-slate-400 mt-1">{{ $search || $status || $popId ? 'Tidak ada kabel yang cocok dengan filter.' : 'Tambahkan kabel pertama lewat tombol Tambah Kabel.' }}</p>
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-sm">
                <thead class="bg-slate-50 dark:bg-slate-800/50">
                    <tr class="text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                        <th class="px-4 py-3">Kode</th>
                        <th class="px-4 py-3">Ujung A → B</th>
                        <th class="px-4 py-3">Jenis</th>
                        <th class="px-4 py-3 text-right">Terpasang</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Cabang</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                    @foreach($cables as $cable)
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-700/20">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <a href="{{ route('network.cables.show', $cable) }}" class="font-mono font-semibold text-sky-700 dark:text-sky-400 hover:underline">{{ $cable->code }}</a>
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300">{{ $cable->routeLabel() }}</td>
                            <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ $cable->cableItem?->code ?? '—' }}{{ $cable->core_count ? ' · '.$cable->core_count.' core' : '' }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap text-slate-700 dark:text-slate-300">{{ \App\Models\InfrastructureCable::meters((float) $cable->installed_meters) }}</td>
                            <td class="px-4 py-3"><span class="inline-flex px-2 py-0.5 text-xs font-semibold rounded-full {{ $cable->status->badgeClass() }}">{{ $cable->status->label() }}</span></td>
                            <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ $cable->pop?->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($cables->hasPages())
            <div class="px-4 py-3 border-t border-slate-100 dark:border-slate-700/50">{{ $cables->links() }}</div>
        @endif
    @endif
</div>
@endsection
