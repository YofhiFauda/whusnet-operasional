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
</div>
