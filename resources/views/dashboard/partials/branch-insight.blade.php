{{--
    Rapor & Insight Cabang (docs/plan/analisa-dashboard-insight-cabang.md).
    Data: $insight = $stats['branch_insight'] dari DashboardBranchInsightService.
    Selalu SEMUA cabang dalam scope user (filter POP cuma meng-highlight baris).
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
    $toneDot = fn (?string $status) => match ($status) {
        'good' => 'bg-emerald-500',
        'warning' => 'bg-amber-500',
        'danger' => 'bg-rose-500',
        default => 'bg-slate-400',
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
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <x-dashboard.panel title="Ringkasan Temuan"
            subtitle="Kesimpulan otomatis dari rapor cabang di bawah, periode {{ $filters['period_label'] }} dibanding {{ $insight['previous_label'] }}.">
            @if($insight['insights'] === [])
                <p class="text-[13px] text-text-muted">Belum ada data cukup untuk disimpulkan.</p>
            @else
                <ul class="divide-y divide-border">
                    @foreach($insight['insights'] as $line)
                        <li class="flex items-start gap-2.5 py-2.5 first:pt-0 last:pb-0 text-[13px] text-text-main">
                            <span class="mt-1.5 w-2 h-2 shrink-0 rounded-full {{ $toneDot($line['tone']) }}" aria-hidden="true"></span>
                            <span>{{ $line['text'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-dashboard.panel>

        <x-dashboard.panel title="Anomali Terdeteksi"
            subtitle="Perubahan tajam dibanding periode lalu, atau cabang yang jauh dari rata-rata cabang lain."
            :accent="collect($insight['anomalies'])->contains('severity', 'danger') ? 'error' : (count($insight['anomalies']) > 0 ? 'warning' : null)">
            <x-slot:actions>
                <x-ui.badge :variant="count($insight['anomalies']) > 0 ? 'warning' : 'success'">{{ count($insight['anomalies']) }} temuan</x-ui.badge>
            </x-slot:actions>
            @if($insight['anomalies'] === [])
                <p class="text-[13px] text-text-muted">Tidak ada perubahan tajam. Semua cabang bergerak wajar dibanding periode lalu.</p>
            @else
                <ul class="divide-y divide-border max-h-80 overflow-y-auto">
                    @foreach($insight['anomalies'] as $anomaly)
                        <li class="py-2.5 first:pt-0 last:pb-0">
                            <div class="flex items-center gap-2">
                                <x-ui.badge :variant="$anomaly['severity'] === 'danger' ? 'error' : 'warning'">{{ $anomaly['severity'] === 'danger' ? 'Kritis' : 'Waspada' }}</x-ui.badge>
                                <span class="text-[13px] font-semibold text-text-main">{{ $anomaly['branch'] }}</span>
                                <span class="text-[13px] text-text-secondary">&middot; {{ $anomaly['title'] }}</span>
                            </div>
                            <p class="mt-1 text-xs text-text-secondary">{{ $anomaly['detail'] }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-dashboard.panel>
    </div>

    <x-dashboard.panel title="Rapor Cabang"
        subtitle="Semua cabang dalam akses Anda, diurutkan dari skor terendah. Warna = status menurut ambang di bawah; panah = perubahan vs periode lalu.">
        <div class="-mx-5 overflow-x-auto">
            <table class="w-full min-w-[960px] text-[13px]">
                <thead class="bg-slate-100/70 dark:bg-slate-900/50">
                    <tr>
                        <th class="px-5 py-2 text-left text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted">Cabang</th>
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
                        <tr><td colspan="{{ count($metricDefs) + 4 }}" class="px-5 py-6 text-center text-text-muted">Belum ada cabang beroperasi dalam akses Anda.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <details class="mt-4 pt-3 border-t border-border">
            <summary class="cursor-pointer text-[11px] font-semibold uppercase tracking-[0.04em] text-primary">Cara membaca &amp; ambang penilaian</summary>
            <p class="mt-2 text-xs text-text-secondary">
                Skor = rata-rata status metrik yang punya data (hijau 100, kuning 50, merah 0). Metrik tanpa data (mis. belum ada tagihan) tidak ikut dihitung.
                Rasio "per bulan" dirata-rata atas jumlah bulan periode filter. Mini POP digabung ke cabang induknya.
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
            ->map(fn ($m) => \Illuminate\Support\Carbon::createFromFormat('Y-m', $m)->locale('id')->translatedFormat('M y'))
            ->all();
        $trendRows = $trend === null ? [] : $trend['branches'];
        $lastIndex = count($trendLabels) - 1;
        $fmtPct = fn (?float $v, int $dec) => $v === null ? '-' : number_format($v, $dec, ',', '.').'%';
    @endphp
    @if($trend !== null && $trendRows !== [])
        {{-- Small multiples: satu kartu per cabang, skala Y SAMA di semua
             kartu supaya tinggi garis bisa dibandingkan antar cabang. Dua
             chart per kartu (bukan dua sumbu Y di satu chart) karena skala
             Tertagih (~90%) dan Churn (~2%) beda jauh. --}}
        <x-dashboard.panel title="Tren 6 Bulan per Cabang"
            subtitle="Bulan yang sudah tutup ({{ $trendLabels[0] }} – {{ $trendLabels[$lastIndex] }}); bulan berjalan tidak ikut karena angkanya belum final. Garis putus-putus abu = seluruh cabang, garis titik = target.">
            <div class="flex flex-wrap items-center gap-x-5 gap-y-1 mb-4 text-xs text-text-secondary" aria-hidden="true">
                <span class="inline-flex items-center gap-1.5"><span class="inline-block w-5 h-0.5 bg-primary rounded"></span>Cabang ini</span>
                <span class="inline-flex items-center gap-1.5"><span class="inline-block w-5 border-t-2 border-dashed border-[#929292] dark:border-[#8A8A8A]"></span>Seluruh Cabang</span>
                <span class="inline-flex items-center gap-1.5"><span class="inline-block w-5 border-t-2 border-dotted border-[#929292] dark:border-[#8A8A8A]"></span>Target (Tertagih {{ $insightService->format((float) $metricDefs['collection_rate']['good'], 'pct') }}, Churn {{ $insightService->format((float) $metricDefs['churn_rate']['good'], 'pct') }})</span>
            </div>

            @php
                // Jumlah kolom ikut jumlah cabang supaya baris terakhir tidak
                // menyisakan 1 kartu + 2 slot kosong (4 cabang di grid 3 kolom).
                $trendCount = count($trendRows);
                $trendCols = match (true) {
                    $trendCount <= 1 => 'xl:grid-cols-1',
                    $trendCount === 2 => 'xl:grid-cols-2',
                    $trendCount === 3, $trendCount % 3 === 0 => 'xl:grid-cols-3',
                    default => 'xl:grid-cols-4',
                };
            @endphp
            <div class="grid grid-cols-1 sm:grid-cols-2 {{ $trendCols }} gap-4">
                @foreach($trendRows as $i => $row)
                    <div class="rounded-lg border border-border p-3 {{ $selectedPop !== '' && $selectedPop === (string) $row['id'] ? 'ring-2 ring-primary/40' : '' }}">
                        <div class="text-[13px] font-semibold text-text-main truncate">{{ $row['name'] }}</div>
                        <div class="mt-2 flex items-baseline justify-between text-[11px] text-text-muted">
                            <span>Tertagih</span>
                            <span class="font-mono text-text-secondary">{{ $trendLabels[$lastIndex] }}: {{ $fmtPct($row['collection_rate'][$lastIndex], 1) }}</span>
                        </div>
                        {{-- Garis kosong di sumbu 0–100% terbaca "0%" — kalau
                             6 bulan tanpa tagihan, tulis terang-terangan. --}}
                        @if(array_filter($row['collection_rate'], fn ($v) => $v !== null) === [])
                            <div class="h-24 flex items-center justify-center text-[11px] text-text-muted text-center px-2">Belum ada tagihan 6 bulan ini</div>
                        @else
                            <div class="h-24"><canvas data-branch-trend="{{ $i }}" data-metric="collection_rate" role="img" aria-label="Tren Tertagih {{ $row['name'] }}"></canvas></div>
                        @endif
                        <div class="mt-2 flex items-baseline justify-between text-[11px] text-text-muted">
                            <span>Churn/bln</span>
                            <span class="font-mono text-text-secondary">{{ $trendLabels[$lastIndex] }}: {{ $fmtPct($row['churn_rate'][$lastIndex], 2) }}</span>
                        </div>
                        @if(array_filter($row['churn_rate'], fn ($v) => $v !== null) === [])
                            <div class="h-24 flex items-center justify-center text-[11px] text-text-muted text-center px-2">Belum ada pelanggan aktif</div>
                        @else
                            <div class="h-24"><canvas data-branch-trend="{{ $i }}" data-metric="churn_rate" role="img" aria-label="Tren Churn {{ $row['name'] }}"></canvas></div>
                        @endif
                    </div>
                @endforeach
            </div>

            <details class="mt-4 pt-3 border-t border-border">
                <summary class="cursor-pointer text-[11px] font-semibold uppercase tracking-[0.04em] text-primary">Lihat angka tren</summary>
                <p class="mt-2 text-xs text-text-secondary">
                    Tertagih = tagihan bulan itu yang dibayar sampai akhir bulan itu. Churn = putus di bulan itu ÷ pelanggan yang masih aktif di bulan itu
                    (aktif sekarang + yang putus sesudahnya; aktivasi baru sesudahnya tidak dikurangkan, jadi sedikit lebih kecil di cabang yang tumbuh).
                    "-" = belum ada tagihan / pelanggan di bulan itu.
                </p>
                <div class="-mx-5 mt-3 overflow-x-auto">
                    <table class="w-full min-w-[720px] text-xs">
                        <thead class="bg-slate-100/70 dark:bg-slate-900/50">
                            <tr>
                                <th class="px-5 py-2 text-left font-semibold text-text-muted">Cabang</th>
                                <th class="px-3 py-2 text-left font-semibold text-text-muted">Metrik</th>
                                @foreach($trendLabels as $label)
                                    <th class="px-3 py-2 text-right font-semibold text-text-muted">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach(array_merge($trendRows, [$trend['network']]) as $row)
                                @foreach(['collection_rate' => ['Tertagih', 1], 'churn_rate' => ['Churn/bln', 2]] as $key => [$label, $dec])
                                    <tr class="{{ $row['id'] === null ? 'font-semibold' : '' }}">
                                        <td class="px-5 py-1.5 text-text-main whitespace-nowrap">{{ $loop->first ? $row['name'] : '' }}</td>
                                        <td class="px-3 py-1.5 text-text-secondary">{{ $label }}</td>
                                        @foreach($row[$key] as $value)
                                            <td class="px-3 py-1.5 text-right font-mono text-text-secondary">{{ $fmtPct($value, $dec) }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </x-dashboard.panel>

        <script type="application/json" id="data-branch-trend">{!! json_encode([
            'labels' => $trendLabels,
            'branches' => array_map(fn ($r) => ['name' => $r['name'], 'collection_rate' => $r['collection_rate'], 'churn_rate' => $r['churn_rate']], $trendRows),
            'network' => ['collection_rate' => $trend['network']['collection_rate'], 'churn_rate' => $trend['network']['churn_rate']],
            'target' => ['collection_rate' => (float) $metricDefs['collection_rate']['good'], 'churn_rate' => (float) $metricDefs['churn_rate']['good']],
        ]) !!}</script>
    @endif
</div>
