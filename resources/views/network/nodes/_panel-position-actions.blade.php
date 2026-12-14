{{--
    Header Slot / PON di inspector Master Node — susunannya SAMA dengan
    inspector OLT (`_inspector-node`): bar breadcrumb + aksi, lalu baris
    identitas (badge tipe, nama, kode, status, Region), lalu judul "Manajemen
    Node". Dirender server di dalam panel: partial ini disisipkan lewat
    innerHTML tanpa Alpine, jadi aksi Edit memakai `data-edit-node` yang
    ditangkap `handlePanelClick` (modal edit yang sama dengan OLT).

    Isian modal memakai kolom MILIK node ini, bukan lokasi warisan — kalau
    lokasi warisan dikirim balik, ia tersalin permanen ke Slot/PON.

    Variabel: $position (Slot/PON NetworkNode), $path.
--}}
@php
    $pathParts = explode(' / ', $path);
    $isActive = $position->status === 'active';
    $detailUrl = $position->isSlot()
        ? route('network.infrastructure-slots.show', $position)
        : route('network.infrastructure-ports.show', $position);
@endphp
<div data-position-actions="{{ $position->id }}">
    <div class="px-4 sm:px-6 py-3.5 border-b border-border flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-surface-muted/40">
        <div class="flex items-center flex-wrap gap-1 text-xs text-text-muted min-w-0" data-position-path>
            @foreach($pathParts as $part)
                @if(! $loop->last)
                    <span class="font-mono">{{ $part }}</span>
                    <span class="text-text-disabled">&rsaquo;</span>
                @else
                    <span class="font-bold text-text-main bg-surface px-2 py-0.5 rounded-md border border-border shadow-2xs font-mono">{{ $part }}</span>
                @endif
            @endforeach
        </div>

        <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap">
            @can('network_nodes.update')
            <button type="button" data-edit-node="{{ json_encode([
                        $position->id, $position->code, $position->name, $position->node_type_id, $position->status,
                        $position->address, $position->village, $position->district, $position->city, $position->latitude, $position->longitude,
                    ]) }}"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-sky-600 text-white hover:bg-sky-700 transition shadow-xs cursor-pointer">Edit Detail</button>
            @endcan
            @can('network_nodes.delete')
            <form method="POST" action="{{ route('network.nodes.destroy', $position) }}" hx-boost="false"
                  onsubmit="event.preventDefault(); window.confirmDelete(@js('Hapus '.$position->displayName().'? Yang masih punya isi tidak akan dihapus.'), this);">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-700 border border-red-200 hover:bg-red-100 dark:bg-red-950/40 dark:text-red-300 dark:border-red-800 transition shadow-2xs cursor-pointer">Hapus Node</button>
            </form>
            @endcan
            <a href="{{ $detailUrl }}" title="Buka Halaman Detail Penuh"
               class="inline-flex items-center justify-center p-1.5 rounded-lg border border-border bg-surface hover:bg-surface-muted text-text-muted transition shadow-2xs">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" /></svg>
            </a>
        </div>
    </div>

    <div class="p-4 sm:p-6 border-b border-border space-y-2">
        <div class="flex flex-wrap items-center gap-2">
            <span class="px-2.5 py-0.5 rounded-md text-[10px] font-mono font-bold uppercase tracking-wider border bg-amber-50 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300 border-amber-200 dark:border-amber-800">{{ $position->nodeType?->name }}</span>
            <h2 class="text-xl sm:text-2xl font-bold font-mono text-text-main tracking-tight">{{ $position->displayName() }}</h2>
            <span class="text-text-disabled">&bull;</span>
            <span class="text-base font-medium font-mono text-text-secondary break-all">{{ $position->code }}</span>
            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {{ $isActive ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800' : 'bg-surface-muted text-text-muted border-border' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ $isActive ? 'bg-emerald-500' : 'bg-text-disabled' }}"></span>
                {{ ucfirst($position->status) }}
            </span>
        </div>
        <div class="text-xs text-text-muted">
            <span class="text-text-disabled">Region:</span>
            <strong class="text-text-main font-semibold">{{ $position->resolvePop()?->name ?? '—' }}</strong>
        </div>
    </div>

    <div class="px-4 sm:px-6 pt-4">
        <h3 class="text-xs font-bold uppercase tracking-wider text-text-main flex items-center gap-2">
            <span class="w-2 h-2 rounded-full bg-sky-600"></span>
            <span>Manajemen Node — {{ $position->isSlot() ? 'Slot' : 'PON' }}</span>
        </h3>
    </div>
</div>
