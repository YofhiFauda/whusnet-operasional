{{--
    Panel kanan Master Node saat Pusat/Cabang/Mini POP diklik: informasi yang
    sama dengan Detail Master POP + barang terpasang. Disisipkan lewat innerHTML,
    jadi tanpa atribut Alpine.

    Variabel: $pop (parent & children ter-load), $installedItems.
--}}
@php
    $typeLabel = ['pusat' => 'POP Pusat', 'cabang' => 'POP Cabang'][$pop->type] ?? 'Mini POP';
    $region = collect([$pop->village, $pop->district, $pop->city])->filter()->implode(', ');
    $rows = [
        'Penanggung Jawab (PIC)' => collect([$pop->pic_name, $pop->pic_phone])->filter()->implode(' · ') ?: 'Belum ada data PIC',
        'Koordinat' => $pop->latitude !== null && $pop->longitude !== null ? "{$pop->latitude}, {$pop->longitude}" : 'Belum diset',
        'Kode Identifier POP' => $pop->pop_code ?: '-',
        'Format ID Request' => $pop->registration_prefix && $pop->pop_code ? "{$pop->registration_prefix}-{$pop->pop_code}-000001" : '-',
        'Format CID' => $pop->cid_prefix && $pop->pop_code ? "{$pop->cid_prefix}-{$pop->pop_code}-000001" : '-',
        'POP Induk' => $pop->parent?->name ?? '-',
        'Alamat' => $pop->address ?: 'Belum diisi',
        'Wilayah' => $region ?: 'Belum diisi',
    ];
@endphp
<div data-node-panel="pop">
    <div class="p-4 sm:p-6 border-b border-border flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <span class="px-2.5 py-0.5 rounded-md text-[10px] font-mono font-bold uppercase tracking-wider border bg-sky-50 text-sky-700 dark:bg-sky-950/70 dark:text-sky-300 border-sky-200 dark:border-sky-800">{{ $typeLabel }}</span>
            <h2 class="text-xl font-bold text-text-main">{{ $pop->name }}</h2>
            <span class="font-mono text-sm text-text-secondary">{{ $pop->code }}</span>
            <span class="text-[10px] font-semibold text-text-muted">{{ $pop->status === 'active' ? 'Aktif' : 'Nonaktif' }}</span>
        </div>
        @if(auth()->user()->hasPermission('pops.view'))
        <a href="{{ route('master.pop.show', $pop) }}" class="rounded-lg border border-border bg-surface px-3 py-1.5 text-xs font-semibold text-sky-600 dark:text-sky-400 hover:bg-surface-muted shadow-2xs">Buka Master POP &rarr;</a>
        @endif
    </div>

    <div class="p-4 sm:p-6 space-y-6">
        <dl class="grid gap-3 sm:grid-cols-2">
            @foreach($rows as $label => $value)
            <div class="rounded-lg border border-border bg-surface-muted/30 p-3 text-xs">
                <dt class="text-[10px] font-bold uppercase tracking-wider text-text-muted">{{ $label }}</dt>
                <dd class="mt-1 font-semibold text-text-main break-words">{{ $value }}</dd>
            </div>
            @endforeach
        </dl>

        @if($pop->children->isNotEmpty())
        <div class="space-y-2">
            <h3 class="text-xs font-bold uppercase tracking-wider text-text-main">POP di bawahnya</h3>
            <ul class="flex flex-wrap gap-2">
                @foreach($pop->children as $child)
                <li class="rounded-lg border border-border px-2.5 py-1 text-xs text-text-secondary">{{ $child->name }} <span class="font-mono text-text-muted">{{ $child->code }}</span></li>
                @endforeach
            </ul>
        </div>
        @endif

        <div class="space-y-2">
            <h3 class="text-xs font-bold uppercase tracking-wider text-text-main">Barang terpasang</h3>
            @forelse($installedItems as $item)
            <div class="flex items-center justify-between gap-3 rounded-lg border border-border p-3 text-xs">
                <span class="font-semibold text-text-main">{{ $item['name'] }}</span>
                <span class="font-mono text-text-muted">{{ rtrim(rtrim(number_format($item['qty'], 2, ',', '.'), '0'), ',') }} {{ $item['unit'] }}</span>
            </div>
            @empty
            <p class="rounded-lg border border-dashed border-border p-4 text-xs text-text-muted">Belum ada barang tercatat di POP ini.</p>
            @endforelse
        </div>
    </div>
</div>
