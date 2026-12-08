{{--
    PDF Jejak Pekerjaan satu task (ADHOC-336 K7, diubah user 2026-11-30 dari
    Excel ke PDF). Isinya SAMA dengan partial tasks/partials/work-trail —
    datanya dari TaskWorkTrailService yang sama, jadi halaman & PDF tidak
    bisa menyimpang.

    DomPDF tidak paham flex/grid/Tailwind → layout murni tabel + CSS inline.
    KOP CONNEXA mengikuti dokumen gudang (Surat Jalan / Pengajuan Barang).
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Jejak Pekerjaan — {{ $number }}</title>
    <style>
        @page { margin: 28px 32px 36px; }
        * { box-sizing: border-box; }
        /* DejaVu Sans (bawaan DomPDF), bukan Helvetica: font inti PDF tidak
           punya glyph "→" sehingga breadcrumb lokasi tercetak "?". */
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #18181b; line-height: 1.4; }
        .kop { width: 100%; border-collapse: collapse; }
        .kop td { vertical-align: middle; padding: 0; }
        .kop-logo { height: 48px; width: auto; }
        .kop-name { font-size: 14px; font-weight: 700; letter-spacing: 0.02em; }
        .kop-sub { font-size: 9px; color: #52525b; }
        .divider { border-top: 2px solid #18181b; margin: 6px 0 10px; }
        h1 { font-size: 13px; text-align: center; margin: 0 0 10px; letter-spacing: 0.04em; }
        h2 { font-size: 11px; margin: 14px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #a1a1aa; }
        table.grid { width: 100%; border-collapse: collapse; }
        table.grid th, table.grid td { border: 1px solid #a1a1aa; padding: 4px 5px; vertical-align: top; text-align: left; }
        table.grid th { background: #f4f4f5; font-weight: 700; font-size: 9px; }
        table.meta { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
        table.meta td { padding: 1px 0; vertical-align: top; }
        .label { width: 120px; color: #52525b; }
        .colon { width: 10px; }
        .muted { color: #71717a; }
        .warn { border: 1px solid #d97706; background: #fffbeb; padding: 4px 6px; margin: 4px 0; }
        .mono { font-family: DejaVu Sans Mono, monospace; font-size: 9px; }
        .nowrap { white-space: nowrap; }
        .footer { margin-top: 16px; font-size: 8.5px; color: #71717a; border-top: 1px solid #d4d4d8; padding-top: 4px; }
        .keep { page-break-inside: avoid; }
    </style>
</head>
<body>
    @php
        $logoPath = public_path('images/kop-surat-logo.png');
        $logoData = file_exists($logoPath) ? base64_encode(file_get_contents($logoPath)) : null;
        $fmt = fn ($at) => $at ? \Illuminate\Support\Carbon::parse($at)->format('d/m/Y H:i') : '—';
    @endphp

    <table class="kop">
        <tr>
            <td style="width: 140px;">
                @if($logoData)
                    <img src="data:image/png;base64,{{ $logoData }}" class="kop-logo" alt="PT CONNEXA DIGITAL NETWORK">
                @endif
            </td>
            <td style="text-align: center;">
                <div class="kop-name">PT CONNEXA DIGITAL NETWORK</div>
                <div class="kop-sub">Pucangombo, Tegalombo, Pacitan, Jawa Timur · info@connexa.net.id · 082240003434</div>
            </td>
            <td style="width: 140px;"></td>
        </tr>
    </table>
    <div class="divider"></div>

    <h1>JEJAK PEKERJAAN TASK</h1>

    <table class="meta">
        @foreach($summary as $field => $value)
            @continue($value === null || $value === '')
            <tr>
                <td class="label">{{ $field }}</td>
                <td class="colon">:</td>
                <td>{!! nl2br(e($value)) !!}</td>
            </tr>
        @endforeach
    </table>

    @if($trail['plan'] !== null)
        <h2>Rencana FOP vs Realisasi Laporan</h2>
        <table class="grid keep">
            <tr><th style="width: 18%;"></th><th style="width: 41%;">Rencana FOP</th><th>Realisasi laporan</th></tr>
            <tr>
                <td class="muted">Lokasi</td>
                <td>{{ $trail['plan']['cable'] ?? $trail['plan']['area'] ?? 'Seluruh Cabang' }}</td>
                <td>{{ $trail['realization'] !== null ? (implode('; ', $trail['realization']['locations']) ?: '—') : 'Belum ada laporan' }}</td>
            </tr>
            <tr>
                <td class="muted">Tindakan</td>
                <td>{{ $trail['plan']['action'] ?? 'Belum ditetapkan' }}</td>
                <td>{{ $trail['realization'] !== null ? (implode(', ', $trail['realization']['actions']) ?: 'Tanpa tindakan jaringan') : '—' }}</td>
            </tr>
        </table>
        @foreach($trail['deviations'] as $deviation)
            <div class="warn">Berbeda dari rencana FOP: {{ $deviation }}</div>
        @endforeach
    @endif

    @if(!empty($trail['actions']))
        <h2>Rincian Tindakan ({{ count($trail['actions']) }})</h2>
        <table class="grid">
            <tr>
                <th style="width: 4%;">No</th>
                <th style="width: 16%;">Tindakan &amp; teknisi</th>
                <th style="width: 30%;">Lokasi / kabel</th>
                <th>Barang</th>
                <th style="width: 18%;">Catatan</th>
            </tr>
            @foreach($trail['actions'] as $action)
                <tr class="keep">
                    <td>{{ $action['number'] }}</td>
                    <td>
                        <strong>{{ $action['label'] }}</strong><br>
                        {{ $action['technician'] }}<br>
                        <span class="muted nowrap">{{ $fmt($action['performed_at']) }}</span>
                    </td>
                    <td>
                        {{ $action['location'] ?? 'Tanpa lokasi jaringan' }}@if($action['location_legacy']) <span class="muted">(lokasi versi lama)</span>@endif
                        @if($action['cable'])<br>{{ $action['cable'] }}@endif
                        @if($action['cable_status'])<br><span class="muted">Status kabel: {{ $action['cable_status'] }}</span>@endif
                        @if($action['port'])<br>{{ $action['port'] }}@endif
                        @if($action['maps_url'])<br><span class="mono">GPS {{ $action['latitude'] }}, {{ $action['longitude'] }}</span>@endif
                    </td>
                    <td>
                        @forelse($action['items'] as $item)
                            {{ $item['type'] }}: {{ $item['text'] }} <span class="muted">({{ $item['reference'] }})</span>@if(!$loop->last)<br>@endif
                        @empty
                            <span class="muted">—</span>
                        @endforelse
                    </td>
                    <td>{!! $action['note'] ? nl2br(e($action['note'])) : '<span class="muted">—</span>' !!}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if(!empty($trail['transactions']))
        <h2>Barang Lain di Task Ini (material, koreksi, pencabutan)</h2>
        <table class="grid">
            <tr><th style="width: 14%;">Waktu</th><th style="width: 18%;">Jenis</th><th>Barang</th><th style="width: 16%;">Oleh</th><th style="width: 22%;">Alasan / catatan</th></tr>
            @foreach($trail['transactions'] as $item)
                <tr class="keep">
                    <td class="nowrap">{{ $fmt($item['at']) }}</td>
                    <td>{{ $item['type'] }}</td>
                    <td>{{ $item['text'] }} <span class="muted">({{ $item['reference'] }})</span></td>
                    <td>{{ $item['actor'] ?? 'Sistem' }}</td>
                    <td>{{ $item['reason'] ?? '—' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <h2>Timeline Audit</h2>
    @if(empty($trail['timeline']))
        <p class="muted">Belum ada riwayat.</p>
    @else
        <table class="grid">
            <tr><th style="width: 14%;">Waktu</th><th style="width: 16%;">Oleh</th><th style="width: 28%;">Peristiwa</th><th>Keterangan</th></tr>
            @foreach($trail['timeline'] as $event)
                <tr class="keep">
                    <td class="nowrap">{{ $fmt($event['at']) }}</td>
                    <td>{{ $event['actor'] }}</td>
                    <td>{{ $event['event'] }}</td>
                    <td>{{ $event['detail'] ?? '' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <div class="footer">Dicetak {{ $printedAt }} oleh {{ $printedBy }} · Dokumen ini disusun otomatis dari riwayat sistem.</div>
</body>
</html>
