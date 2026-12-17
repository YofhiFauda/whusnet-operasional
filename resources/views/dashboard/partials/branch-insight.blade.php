{{--
    Rapor & Insight Region (docs/plan/analisa-dashboard-insight-cabang.md).
    Data: $insight = $stats['branch_insight'] dari DashboardBranchInsightService.
    Selalu SEMUA region dalam scope user (filter Region cuma meng-highlight baris).
    Warna status cuma di teks/badge/titik, tidak pernah background sel (Design.md).
--}}
@php
    $insightService = app(\App\Services\DashboardBranchInsightService::class);
    $toneText = fn (?string $status) => match ($status) {
        'good' => 'text-emerald-700 dark:text-emerald-300',
        'warning' => 'text-amber-700 dark:text-amber-300',
        'danger' => 'text-rose-700 dark:text-rose-300 font-semibold',
        default => 'text-text-muted',
    };
    $scoreVariant = fn (?int $score) => $score === null ? 'neutral' : ($score >= 75 ? 'success' : ($score >= 50 ? 'warning' : 'error'));
    // Arah panah = arah angka; warnanya = baik/buruk menurut `direction` metrik.
    $delta = function (array $cell, array $def) {
        if ($cell['value'] === null || $cell['previous'] === null) {
            return null;
        }
        $diff = $cell['value'] - $cell['previous'];
        if (abs($diff) < 0.05) {
            return ['text' => '= periode lalu', 'class' => 'text-text-muted'];
        }
        $better = $def['direction'] === 'higher' ? $diff > 0 : $diff < 0;

        return [
            'text' => ($diff > 0 ? '▲ ' : '▼ ').number_format(abs($diff), $def['format'] === 'signed' || $def['format'] === 'count' ? 0 : 1, ',', '.'),
            'class' => $better ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300',
        ];
    };
    $metricDefs = $insight['metrics'];
    $selectedPop = (string) ($filters['pop_id'] ?? '');
@endphp

<div x-show="activeTab === 'all' || activeTab === 'insight'" x-transition class="space-y-6">
    <x-dashboard.panel title="Rapor Region"
        subtitle="Semua region dalam akses Anda, diurutkan dari skor terendah. Warna = status menurut ambang di bawah; panah = perubahan vs periode lalu.">
        <div class="-mx-5 overflow-x-auto">
            <table class="w-full min-w-[960px] text-[13px]">
                <thead class="bg-slate-100/70 dark:bg-slate-900/50">
                    <tr>
                        <th class="px-5 py-2 text-left text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted">Region</th>
                        <th class="px-3 py-2 text-center text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted">Skor</th>
                        <th class="px-3 py-2 text-right text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted">Aktif</th>
                        @foreach($metricDefs as $def)
                            <th class="px-3 py-2 text-right text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted" title="{{ $def['hint'] }}">{{ $def['label'] }}</th>
                        @endforeach
                        <th class="px-5 py-2 text-left text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted">Kelemahan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse(array_merge($insight['branches'], [$insight['network']]) as $row)
                        @php $isNetwork = $row['id'] === null; @endphp
                        <tr class="{{ $isNetwork ? 'border-t-2 border-border font-semibold' : '' }} {{ ! $isNetwork && $selectedPop !== '' && $selectedPop === (string) $row['id'] ? 'bg-primary/5' : '' }}">
                            <td class="px-5 py-2.5 text-text-main whitespace-nowrap">{{ $row['name'] }}</td>
                            <td class="px-3 py-2.5 text-center">
                                <x-ui.badge :variant="$scoreVariant($row['score'])">{{ $row['score'] ?? '-' }}</x-ui.badge>
                            </td>
                            <td class="px-3 py-2.5 text-right font-mono text-text-secondary">{{ number_format($row['active'], 0, ',', '.') }}</td>
                            @foreach($metricDefs as $key => $def)
                                @php $cell = $row['cells'][$key]; $d = $delta($cell, $def); @endphp
                                <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                    <div class="font-mono {{ $toneText($cell['status']) }}">{{ $insightService->format($cell['value'], $def['format']) }}</div>
                                    @if($d)
                                        <div class="text-[10px] font-mono {{ $d['class'] }}">{{ $d['text'] }}</div>
                                    @endif
                                </td>
                            @endforeach
                            <td class="px-5 py-2.5 text-xs text-rose-700 dark:text-rose-300 min-w-48">
                                {{ $row['weaknesses'] === [] ? '—' : implode(' · ', $row['weaknesses']) }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($metricDefs) + 4 }}" class="px-5 py-6 text-center text-text-muted">Belum ada region beroperasi dalam akses Anda.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <details class="mt-4 pt-3 border-t border-border">
            <summary class="cursor-pointer text-[11px] font-semibold uppercase tracking-[0.04em] text-primary">Cara membaca &amp; ambang penilaian</summary>
            <p class="mt-2 text-xs text-text-secondary">
                Skor = rata-rata status metrik yang punya data (hijau 100, kuning 50, merah 0). Metrik tanpa data (mis. belum ada tagihan) tidak ikut dihitung.
                Rasio "per bulan" dirata-rata atas jumlah bulan periode filter. POP digabung ke region induknya.
            </p>
            <dl class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-x-6 divide-y divide-border text-xs">
                @foreach($metricDefs as $def)
                    <div class="flex items-start justify-between gap-3 py-1.5">
                        <dt>
                            <span class="font-semibold text-text-main">{{ $def['label'] }}</span>
                            <span class="block text-text-muted">{{ $def['hint'] }}</span>
                        </dt>
                        <dd class="shrink-0 font-mono text-right">
                            <span class="text-emerald-700 dark:text-emerald-300">{{ $def['direction'] === 'higher' ? '≥' : '≤' }} {{ $insightService->format((float) $def['good'], $def['format']) }}</span><br>
                            <span class="text-amber-700 dark:text-amber-300">{{ $def['direction'] === 'higher' ? '≥' : '≤' }} {{ $insightService->format((float) $def['warn'], $def['format']) }}</span>
                        </dd>
                    </div>
                @endforeach
            </dl>
        </details>
    </x-dashboard.panel>

    @php
        $trend = $insight['trend'] ?? null;
        $trendLabels = collect($trend['months'] ?? [])
            ->map(fn ($m) => \Illuminate\Support\Carbon::createFromFormat('Y-m', $m)->locale('id')->translatedFormat('m/Y'))
            ->all();
        $trendRows = $trend === null ? [] : $trend['branches'];
        $lastIndex = count($trendLabels) - 1;
        $fmtPct = fn (?float $v, int $dec, bool $signed = false) => $v === null ? '-'
            : ($signed && $v > 0 ? '+' : ($signed && $v < 0 ? '−' : '')).number_format($signed ? abs($v) : $v, $dec, ',', '.').'%';
        $fmtNum = fn (int|float $v) => number_format($v, 0, ',', '.');
        $fmtSigned = fn (int $v) => ($v > 0 ? '+' : ($v < 0 ? '−' : '')).number_format(abs($v), 0, ',', '.');
        // Ringkas untuk kartu (ruang sempit); tabel "Lihat angka" pakai rupiah penuh.
        $rpShort = fn (float $v) => match (true) {
            $v >= 1_000_000_000 => 'Rp '.number_format($v / 1_000_000_000, 1, ',', '.').' M',
            $v >= 1_000_000 => 'Rp '.number_format($v / 1_000_000, 1, ',', '.').' jt',
            default => \App\Helpers\FormatHelper::rupiah($v),
        };
        // Jumlah kolom ikut jumlah region supaya baris terakhir tidak
        // menyisakan 1 kartu + 2 slot kosong (4 region di grid 3 kolom).
        $trendCount = count($trendRows);
        $trendCols = match (true) {
            $trendCount <= 1 => 'xl:grid-cols-1',
            $trendCount === 2 => 'xl:grid-cols-2',
            $trendCount === 3, $trendCount % 3 === 0 => 'xl:grid-cols-3',
            default => 'xl:grid-cols-4',
        };
        $trendPeriod = $trendLabels === [] ? '' : $trendLabels[0].' – '.$trendLabels[$lastIndex];
        $legendLine = 'inline-block w-5 border-t-2 border-[#929292] dark:border-[#8A8A8A]';
    @endphp
    @if($trend !== null && $trendRows !== [])
        {{-- Dua panel terpisah (2026-12-17): dulu satu panel "Tren 6 Bulan
             per Region" berisi Tertagih + Churn — judulnya tidak menyebut
             isinya, user membacanya sebagai tren pelanggan padahal separuhnya
             tagihan. Tiap persen kini disertai angka mentahnya.

             Small multiples: satu kartu per region, skala Y SAMA di semua
             kartu supaya tinggi garis bisa dibandingkan antar region. --}}
        <x-dashboard.panel title="Tren Pelanggan 6 Bulan per Region"
            subtitle="Bulan yang sudah tutup ({{ $trendPeriod }}); bulan berjalan tidak ikut karena angkanya belum final. Pelanggan = yang berlangganan (aktif + terisolir).">
            <div class="flex flex-wrap items-center gap-x-5 gap-y-1 mb-4 text-xs text-text-secondary" aria-hidden="true">
                <span class="inline-flex items-center gap-1.5"><span class="inline-block w-5 h-0.5 bg-primary rounded"></span>Region ini</span>
                <span class="inline-flex items-center gap-1.5"><span class="{{ $legendLine }} border-dashed"></span>Seluruh Region</span>
                <span class="inline-flex items-center gap-1.5"><span class="{{ $legendLine }} border-dotted"></span>Target (Tumbuh ≥ {{ $insightService->format((float) $metricDefs['net_growth']['good'], 'pct') }}, Churn ≤ {{ $insightService->format((float) $metricDefs['churn_rate']['good'], 'pct') }})</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 {{ $trendCols }} gap-4">
                @foreach($trendRows as $i => $row)
                    <div class="rounded-lg border border-border p-3 {{ $selectedPop !== '' && $selectedPop === (string) $row['id'] ? 'ring-2 ring-primary/40' : '' }}">
                        <div class="text-[13px] font-semibold text-text-main truncate">{{ $row['name'] }}</div>
                        <div class="mt-0.5 text-[11px] text-text-muted">
                            Akhir {{ $trendLabels[$lastIndex] }}:
                            <span class="font-mono text-text-secondary">{{ $fmtNum($row['customers_end'][$lastIndex]) }} pelanggan</span>
                            (<span class="font-mono">+{{ $fmtNum($row['new'][$lastIndex]) }}</span> baru,
                            <span class="font-mono">−{{ $fmtNum($row['terminated'][$lastIndex]) }}</span> putus)
                        </div>

                        <div class="mt-2 flex items-baseline justify-between gap-2 text-[11px] text-text-muted">
                            <span>Tumbuh bersih/bln</span>
                            <span class="font-mono text-text-secondary text-right">{{ $fmtPct($row['growth_rate'][$lastIndex], 2, true) }}
                                <span class="text-text-muted">({{ $fmtSigned($row['new'][$lastIndex] - $row['terminated'][$lastIndex]) }} dari {{ $fmtNum($row['customers_start'][$lastIndex]) }})</span></span>
                        </div>
                        @if(array_filter($row['growth_rate'], fn ($v) => $v !== null) === [])
                            <div class="h-24 flex items-center justify-center text-[11px] text-text-muted text-center px-2">Belum ada pelanggan di awal bulan</div>
                        @else
                            <div class="h-24"><canvas data-branch-trend="{{ $i }}" data-metric="growth_rate" role="img" aria-label="Tren tumbuh bersih {{ $row['name'] }}"></canvas></div>
                        @endif

                        <div class="mt-2 flex items-baseline justify-between gap-2 text-[11px] text-text-muted">
                            <span>Churn/bln</span>
                            <span class="font-mono text-text-secondary text-right">{{ $fmtPct($row['churn_rate'][$lastIndex], 2) }}
                                <span class="text-text-muted">({{ $fmtNum($row['terminated'][$lastIndex]) }} dari {{ $fmtNum($row['customers_start'][$lastIndex]) }})</span></span>
                        </div>
                        @if(array_filter($row['churn_rate'], fn ($v) => $v !== null) === [])
                            <div class="h-24 flex items-center justify-center text-[11px] text-text-muted text-center px-2">Belum ada pelanggan di awal bulan</div>
                        @else
                            <div class="h-24"><canvas data-branch-trend="{{ $i }}" data-metric="churn_rate" role="img" aria-label="Tren churn {{ $row['name'] }}"></canvas></div>
                        @endif
                    </div>
                @endforeach
            </div>

            <details class="mt-4 pt-3 border-t border-border">
                <summary class="cursor-pointer text-[11px] font-semibold uppercase tracking-[0.04em] text-primary">Lihat angka &amp; cara hitung</summary>
                <ul class="mt-2 space-y-1 text-xs text-text-secondary list-disc pl-4">
                    <li><b>Awal bulan</b> = pelanggan yang sudah aktivasi sebelum tanggal 1 dan belum putus. Dihitung dari tanggal aktivasi layanan &amp; tanggal putus tiap pelanggan.</li>
                    <li><b>Baru</b> = tanggal aktivasi di bulan itu. <b>Putus</b> = tanggal putus langganan di bulan itu.</li>
                    <li><b>Akhir bulan</b> = Awal + Baru − Putus (= Awal bulan berikutnya).</li>
                    <li><b>Tumbuh bersih</b> = (Baru − Putus) ÷ Awal bulan. <b>Churn</b> = Putus ÷ Awal bulan.</li>
                    <li>"-" = belum ada pelanggan di awal bulan (mis. region baru buka), jadi persen tidak bisa dihitung.</li>
                    @if(($trend['undated_activation'] ?? 0) > 0)
                        <li>{{ $fmtNum($trend['undated_activation']) }} pelanggan tanpa tanggal aktivasi dianggap pelanggan lama (ikut Awal, tidak pernah tercatat Baru).</li>
                    @endif
                </ul>
                <div class="-mx-5 mt-3 overflow-x-auto">
                    <table class="w-full min-w-[720px] text-xs">
                        <thead class="bg-slate-100/70 dark:bg-slate-900/50">
                            <tr>
                                <th class="px-5 py-2 text-left font-semibold text-text-muted">Region</th>
                                <th class="px-3 py-2 text-left font-semibold text-text-muted">Angka</th>
                                @foreach($trendLabels as $label)
                                    <th class="px-3 py-2 text-right font-semibold text-text-muted">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach(array_merge($trendRows, [$trend['network']]) as $row)
                                @php
                                    $customerLines = [
                                        'Awal bulan' => array_map($fmtNum, $row['customers_start']),
                                        'Baru' => array_map(fn ($v) => $v > 0 ? '+'.$fmtNum($v) : '0', $row['new']),
                                        'Putus' => array_map(fn ($v) => $v > 0 ? '−'.$fmtNum($v) : '0', $row['terminated']),
                                        'Akhir bulan' => array_map($fmtNum, $row['customers_end']),
                                        'Tumbuh bersih' => array_map(fn ($v) => $fmtPct($v, 2, true), $row['growth_rate']),
                                        'Churn' => array_map(fn ($v) => $fmtPct($v, 2), $row['churn_rate']),
                                    ];
                                @endphp
                                @foreach($customerLines as $label => $values)
                                    <tr class="{{ $row['id'] === null ? 'font-semibold' : '' }} {{ $loop->first ? 'border-t-2 border-border' : '' }}">
                                        <td class="px-5 py-1.5 text-text-main whitespace-nowrap">{{ $loop->first ? $row['name'] : '' }}</td>
                                        <td class="px-3 py-1.5 text-text-secondary whitespace-nowrap">{{ $label }}</td>
                                        @foreach($values as $value)
                                            <td class="px-3 py-1.5 text-right font-mono text-text-secondary">{{ $value }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </x-dashboard.panel>

        <x-dashboard.panel title="Tren Penagihan 6 Bulan per Region"
            subtitle="Bagian tagihan tiap bulan yang dibayar sampai akhir bulan itu ({{ $trendPeriod }}). Bayar tunggakan bulan lain tidak ikut.">
            <div class="flex flex-wrap items-center gap-x-5 gap-y-1 mb-4 text-xs text-text-secondary" aria-hidden="true">
                <span class="inline-flex items-center gap-1.5"><span class="inline-block w-5 h-0.5 bg-primary rounded"></span>Region ini</span>
                <span class="inline-flex items-center gap-1.5"><span class="{{ $legendLine }} border-dashed"></span>Seluruh Region</span>
                <span class="inline-flex items-center gap-1.5"><span class="{{ $legendLine }} border-dotted"></span>Target (Tertagih ≥ {{ $insightService->format((float) $metricDefs['collection_rate']['good'], 'pct') }})</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 {{ $trendCols }} gap-4">
                @foreach($trendRows as $i => $row)
                    <div class="rounded-lg border border-border p-3 {{ $selectedPop !== '' && $selectedPop === (string) $row['id'] ? 'ring-2 ring-primary/40' : '' }}">
                        <div class="text-[13px] font-semibold text-text-main truncate">{{ $row['name'] }}</div>
                        <div class="mt-2 flex items-baseline justify-between gap-2 text-[11px] text-text-muted">
                            <span>Tertagih</span>
                            <span class="font-mono text-text-secondary">{{ $trendLabels[$lastIndex] }}: {{ $fmtPct($row['collection_rate'][$lastIndex], 1) }}</span>
                        </div>
                        @if($row['invoiced'][$lastIndex] > 0)
                            <div class="text-[11px] text-text-muted text-right font-mono">
                                {{ $rpShort($row['collected'][$lastIndex]) }} dari {{ $rpShort($row['invoiced'][$lastIndex]) }}
                            </div>
                        @endif
                        {{-- Garis kosong di sumbu 0–100% terbaca "0%" — kalau
                             6 bulan tanpa tagihan, tulis terang-terangan. --}}
                        @if(array_filter($row['collection_rate'], fn ($v) => $v !== null) === [])
                            <div class="h-24 flex items-center justify-center text-[11px] text-text-muted text-center px-2">Belum ada tagihan 6 bulan ini</div>
                        @else
                            <div class="h-24"><canvas data-branch-trend="{{ $i }}" data-metric="collection_rate" role="img" aria-label="Tren tertagih {{ $row['name'] }}"></canvas></div>
                        @endif
                    </div>
                @endforeach
            </div>

            <details class="mt-4 pt-3 border-t border-border">
                <summary class="cursor-pointer text-[11px] font-semibold uppercase tracking-[0.04em] text-primary">Lihat angka &amp; cara hitung</summary>
                <ul class="mt-2 space-y-1 text-xs text-text-secondary list-disc pl-4">
                    <li><b>Tagihan</b> = total tagihan berperiode bulan itu. <b>Dibayar</b> = pembayaran sah atas tagihan itu yang masuk sampai akhir bulan itu.</li>
                    <li><b>Tertagih</b> = Dibayar ÷ Tagihan. Pembayaran telat (sesudah bulan itu tutup) tidak menaikkan angka bulan itu.</li>
                    <li>"-" = belum ada tagihan di bulan itu.</li>
                </ul>
                <div class="-mx-5 mt-3 overflow-x-auto">
                    <table class="w-full min-w-[720px] text-xs">
                        <thead class="bg-slate-100/70 dark:bg-slate-900/50">
                            <tr>
                                <th class="px-5 py-2 text-left font-semibold text-text-muted">Region</th>
                                <th class="px-3 py-2 text-left font-semibold text-text-muted">Angka</th>
                                @foreach($trendLabels as $label)
                                    <th class="px-3 py-2 text-right font-semibold text-text-muted">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach(array_merge($trendRows, [$trend['network']]) as $row)
                                @php
                                    $billingLines = [
                                        'Tagihan' => array_map(fn ($v) => \App\Helpers\FormatHelper::rupiah($v), $row['invoiced']),
                                        'Dibayar' => array_map(fn ($v) => \App\Helpers\FormatHelper::rupiah($v), $row['collected']),
                                        'Tertagih' => array_map(fn ($v) => $fmtPct($v, 1), $row['collection_rate']),
                                    ];
                                @endphp
                                @foreach($billingLines as $label => $values)
                                    <tr class="{{ $row['id'] === null ? 'font-semibold' : '' }} {{ $loop->first ? 'border-t-2 border-border' : '' }}">
                                        <td class="px-5 py-1.5 text-text-main whitespace-nowrap">{{ $loop->first ? $row['name'] : '' }}</td>
                                        <td class="px-3 py-1.5 text-text-secondary whitespace-nowrap">{{ $label }}</td>
                                        @foreach($values as $value)
                                            <td class="px-3 py-1.5 text-right font-mono text-text-secondary whitespace-nowrap">{{ $value }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </x-dashboard.panel>

        @php
            $trendSeries = fn (array $r) => array_intersect_key($r, array_flip([
                'name', 'collection_rate', 'invoiced', 'collected',
                'growth_rate', 'churn_rate', 'customers_start', 'new', 'terminated',
            ]));
        @endphp
        <script type="application/json" id="data-branch-trend">{!! json_encode([
            'labels' => $trendLabels,
            'branches' => array_map($trendSeries, $trendRows),
            'network' => $trendSeries($trend['network']),
            'target' => [
                'collection_rate' => (float) $metricDefs['collection_rate']['good'],
                'growth_rate' => (float) $metricDefs['net_growth']['good'],
                'churn_rate' => (float) $metricDefs['churn_rate']['good'],
            ],
        ]) !!}</script>
    @endif
</div>
