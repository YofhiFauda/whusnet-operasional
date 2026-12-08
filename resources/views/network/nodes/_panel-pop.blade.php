{{--
    Panel Pusat/Cabang/Mini POP di Master Node: info yang sama dengan Master POP
    + barang terpasang di lokasi itu. Disisipkan via innerHTML — tanpa atribut
    Alpine. Variabel: $pop (parent ter-load), $childPops, $assetGroups.
--}}
@php($typeLabel = match ($pop->type) { 'pusat' => 'Pusat', 'cabang' => 'Cabang', default => 'Mini POP' })
<div class="space-y-5 p-4 sm:p-6" data-node-panel="pop">
    <span hidden data-create-context="{{ json_encode(\App\Support\MasterNodeInspector::popCreateContext($pop)) }}"></span>

    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-border pb-4">
        <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-md border border-sky-600 bg-sky-600 px-2 py-0.5 text-[10px] font-bold uppercase text-white">{{ $typeLabel }}</span>
                <h2 class="text-xl font-bold text-text-main">{{ $pop->name }}</h2>
                <span class="text-[11px] font-semibold text-text-muted">{{ $pop->status === 'active' ? 'Aktif' : 'Nonaktif' }}</span>
            </div>
            <p class="font-mono text-xs text-text-muted">Kode: {{ $pop->code }}</p>
        </div>
        @can('pops.view')
        <a href="{{ route('master.pop.show', $pop) }}" class="inline-flex items-center rounded-lg border border-border bg-surface px-3 py-1.5 text-xs font-semibold text-sky-600 dark:text-sky-400 hover:bg-surface-muted shadow-2xs">Buka di Master POP &rarr;</a>
        @endcan
    </div>

    @can('pops.view')
    <dl class="grid gap-3 text-xs sm:grid-cols-2">
        @foreach([
            'Penanggung Jawab (PIC)' => trim($pop->pic_name.($pop->pic_phone ? ' · '.$pop->pic_phone : '')) ?: 'Belum ada data PIC',
            'Koordinat' => $pop->latitude !== null && $pop->longitude !== null ? "{$pop->latitude}, {$pop->longitude}" : 'Belum diset',
            'Alamat' => $pop->address ?: 'Belum diisi',
            'Wilayah' => collect([$pop->village, $pop->district, $pop->city])->filter()->implode(', ') ?: 'Belum diisi',
            'Kode Identifier POP' => $pop->pop_code ?: '-',
            'Format ID Request' => $pop->registration_prefix && $pop->pop_code ? "{$pop->registration_prefix}-{$pop->pop_code}-000001" : '-',
            'Format CID' => $pop->cid_prefix && $pop->pop_code ? "{$pop->cid_prefix}-{$pop->pop_code}-000001" : '-',
            'Induk' => $pop->parent?->name ?: 'Tingkat teratas',
            'Di bawahnya' => $childPops->pluck('name')->implode(', ') ?: 'Tidak ada',
        ] as $label => $value)
        <div class="rounded-lg border border-border bg-surface-muted/40 p-3">
            <dt class="text-[10px] font-bold uppercase tracking-wider text-text-muted">{{ $label }}</dt>
            <dd class="mt-1 font-semibold text-text-main">{{ $value }}</dd>
        </div>
        @endforeach
    </dl>
    @endcan

    <div class="space-y-3">
        <h3 class="text-xs font-bold uppercase tracking-wider text-text-main">Barang terpasang di lokasi ini</h3>
        @forelse($assetGroups as $group)
        <div class="rounded-lg border border-border p-3 text-xs">
            @if($group['node'])
            <a href="{{ route('network.nodes.show', $group['node']) }}" class="font-mono font-bold text-sky-600 dark:text-sky-400 hover:underline">{{ $group['label'] }}</a>
            @else
            <p class="font-bold text-text-main">{{ $group['label'] }}</p>
            @endif
            <ul class="mt-2 space-y-1.5">
                @foreach($group['items'] as $item)
                <li class="text-text-main">
                    <span class="font-semibold">{{ $item['name'] }}</span>
                    <span class="font-mono text-text-muted">· {{ rtrim(rtrim(number_format($item['qty'], 2, ',', '.'), '0'), ',') }} {{ $item['unit'] }}</span>
                    @if($item['serials'] !== [])
                    <span class="block font-mono text-[11px] text-text-muted">SN {{ implode(', ', $item['serials']) }}</span>
                    @endif
                </li>
                @endforeach
            </ul>
        </div>
        @empty
        <p class="rounded-lg border border-dashed border-border p-4 text-xs text-text-muted">Belum ada barang tercatat terpasang di lokasi ini.</p>
        @endforelse
    </div>
</div>
