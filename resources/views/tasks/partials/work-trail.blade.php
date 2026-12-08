{{--
    Jejak Pekerjaan (ADHOC-336) — dipakai BERSAMA oleh Riwayat Task FOP
    (fop_tasks/history_detail) dan Detail Task (tasks/show), supaya dua
    halaman itu tidak menyimpang lagi. Data dari App\Services\TaskWorkTrailService.

    Variabel: $trail (hasil build()), $exportUrl (?string), $showTimeline (bool,
    default true — Detail Task membatasi timeline ke owner/admin/fop/anggota tim).
--}}
@php
    $showTimeline = $showTimeline ?? true;
    $exportUrl = $exportUrl ?? null;
    $fmt = fn ($at) => $at ? \Illuminate\Support\Carbon::parse($at)->format('d/m/Y H:i') : '—';
@endphp
<section class="space-y-5 font-ui" data-work-trail>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-xs font-semibold uppercase tracking-wider text-text-main">Jejak Pekerjaan</h3>
        @if($exportUrl)
            {{-- hx-boost="false" WAJIB: body ber-hx-boost mengambil link lewat
                 fetch lalu menempel responsnya ke <body> — PDF tampil sebagai
                 teks biner, baru terunduh setelah fallback navigasi (laporan
                 user 2026-11-30). Pola sama dengan link unduhan lampiran tiket. --}}
            <a href="{{ $exportUrl }}" hx-boost="false" download class="inline-flex min-h-10 items-center gap-1.5 rounded-lg border border-border px-3 text-xs font-semibold text-primary hover:bg-surface-muted">Export PDF</a>
        @endif
    </div>

    {{-- (A) Rencana vs Realisasi — hanya O-REQ/INFR (punya rencana kerja). --}}
    @if($trail['plan'] !== null)
        <div class="grid gap-3 sm:grid-cols-2">
            <div class="rounded-lg border border-border p-3 text-xs">
                <p class="mb-1.5 font-semibold text-text-main">Rencana FOP</p>
                <dl class="space-y-1">
                    <div><dt class="inline text-text-muted">Lokasi:</dt> <dd class="inline text-text-main">{{ $trail['plan']['cable'] ?? $trail['plan']['area'] ?? 'Seluruh Cabang' }}</dd></div>
                    <div><dt class="inline text-text-muted">Tindakan:</dt> <dd class="inline text-text-main">{{ $trail['plan']['action'] ?? 'Belum ditetapkan' }}</dd></div>
                </dl>
            </div>
            <div class="rounded-lg border border-border p-3 text-xs">
                <p class="mb-1.5 font-semibold text-text-main">Realisasi laporan</p>
                @if($trail['realization'] === null)
                    <p class="text-text-muted">Belum ada laporan.</p>
                @else
                    <dl class="space-y-1">
                        <div><dt class="inline text-text-muted">Lokasi:</dt> <dd class="inline text-text-main">{{ implode('; ', $trail['realization']['locations']) ?: '—' }}</dd></div>
                        <div><dt class="inline text-text-muted">Tindakan:</dt> <dd class="inline text-text-main">{{ implode(', ', $trail['realization']['actions']) ?: 'Tanpa tindakan jaringan' }}</dd></div>
                    </dl>
                @endif
            </div>
        </div>
        {{-- Netral, bukan merah: berbeda dari rencana belum tentu salah teknisi. --}}
        @foreach($trail['deviations'] as $deviation)
            <p class="rounded-lg border border-warning-border bg-warning-bg px-3 py-2 text-xs text-text-main">⚠ Berbeda dari rencana FOP: {{ $deviation }}</p>
        @endforeach
    @endif

    {{-- (B) Rincian tindakan jaringan --}}
    @if(!empty($trail['actions']))
        <div>
            <p class="mb-2 text-xs font-semibold text-text-main">Rincian tindakan <span class="font-normal text-text-muted">· {{ count($trail['actions']) }} tindakan tercatat</span></p>
            <ol class="divide-y divide-border border-y border-border">
                @foreach($trail['actions'] as $action)
                    <li class="py-3 text-xs">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <p class="text-sm font-semibold text-text-main"><span class="mr-1 font-mono text-xs text-primary">{{ str_pad((string) $action['number'], 2, '0', STR_PAD_LEFT) }}</span>{{ $action['label'] }}</p>
                            <span class="text-text-muted">{{ $action['technician'] }} · {{ $fmt($action['performed_at']) }}</span>
                        </div>
                        <dl class="mt-1.5 grid gap-1.5 sm:grid-cols-2">
                            <div class="min-w-0"><dt class="text-text-muted">Lokasi</dt>
                                <dd class="break-words font-medium text-text-main">{{ $action['location'] ?? 'Tanpa lokasi jaringan' }}@if($action['location_legacy']) <span class="font-normal text-text-muted">(lokasi versi lama)</span>@endif</dd></div>
                            @if($action['cable'])
                                <div class="min-w-0"><dt class="text-text-muted">Kabel</dt>
                                    <dd class="break-words font-medium text-text-main">{{ $action['cable'] }}@if($action['cable_status']) <span class="font-normal text-text-muted">· status {{ $action['cable_status'] }}</span>@endif</dd></div>
                            @endif
                            @if($action['maps_url'])
                                <div><dt class="text-text-muted">GPS</dt>
                                    <dd><a href="{{ $action['maps_url'] }}" target="_blank" rel="noopener" class="font-mono text-primary hover:underline">{{ $action['latitude'] }}, {{ $action['longitude'] }}</a></dd></div>
                            @endif
                        </dl>
                        @if($action['port'])
                            <p class="mt-1.5 text-text-secondary">{{ $action['port'] }}</p>
                        @endif
                        @if(!empty($action['items']))
                            <ul class="mt-2 space-y-0.5 text-text-secondary">
                                @foreach($action['items'] as $item)
                                    <li>{{ $item['type'] }}: <span class="font-medium text-text-main">{{ $item['text'] }}</span> <span class="text-text-muted">({{ $item['reference'] }})</span></li>
                                @endforeach
                            </ul>
                        @endif
                        @if($action['note'])
                            <p class="mt-2 whitespace-pre-line text-text-secondary">{{ $action['note'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
    @endif

    {{-- (C) Barang lain di task ini: material, koreksi, pencabutan lewat koreksi. --}}
    @if(!empty($trail['transactions']))
        <div>
            <p class="mb-2 text-xs font-semibold text-text-main">Barang lain di task ini <span class="font-normal text-text-muted">· material, koreksi, pencabutan</span></p>
            <ul class="divide-y divide-border border-y border-border text-xs">
                @foreach($trail['transactions'] as $item)
                    <li class="py-2">
                        <p><span class="text-text-muted">{{ $item['type'] }}:</span> <span class="font-medium text-text-main">{{ $item['text'] }}</span> <span class="text-text-muted">({{ $item['reference'] }})</span></p>
                        <p class="text-text-muted">{{ $item['actor'] ?? 'Sistem' }} · {{ $fmt($item['at']) }}@if($item['reason']) · {{ $item['reason'] }}@endif</p>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- (D) Timeline audit gabungan — terbaru di atas. --}}
    @if($showTimeline)
        <div>
            <p class="mb-2 text-xs font-semibold text-text-main">Timeline audit</p>
            @if(empty($trail['timeline']))
                <p class="text-xs text-text-muted">Belum ada riwayat.</p>
            @else
                <ol class="relative ml-2 space-y-2.5 border-l border-border">
                    @foreach($trail['timeline'] as $event)
                        <li class="relative pl-4 text-xs">
                            <span class="absolute -left-1 top-1.5 h-2 w-2 rounded-full bg-border"></span>
                            <div class="flex flex-wrap items-baseline justify-between gap-x-2">
                                <p class="font-semibold text-text-main">{{ $event['event'] }}</p>
                                <span class="font-mono text-[10px] text-text-muted">{{ $fmt($event['at']) }}</span>
                            </div>
                            <p class="text-text-muted">Oleh: {{ $event['actor'] }}</p>
                            @if($event['detail'])
                                <p class="break-words text-text-secondary">{{ $event['detail'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    @endif
</section>
