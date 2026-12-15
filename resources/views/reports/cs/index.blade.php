@extends('layouts.app')

@section('title', 'Laporan CS - Whusnet Operasional')
@section('page_title', 'Laporan CS')

@section('content')
@php
    $rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.');
    $num = fn ($v) => number_format((float) $v, 0, ',', '.');
    $pct = fn ($v) => $v === null ? '–' : number_format($v * 100, 2, ',', '.').'%';

    // Payload chart dirender server-side ke atribut data-chart; renderer
    // generik di bawah yang menggambar. Warna mengikuti template Excel
    // (batang oranye, label biru).
    $chart = fn (string $type, $labels, $data, array $extra = []) => json_encode(array_merge([
        'type' => $type,
        'labels' => array_values(collect($labels)->map(fn ($l) => (string) $l)->all()),
        'data' => array_values(collect($data)->map(fn ($d) => (float) $d)->all()),
    ], $extra));

    $card = 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm';
    $sectionTitle = 'text-base font-extrabold uppercase tracking-wide text-blue-700 dark:text-blue-400';
    $chartTitle = 'text-sm font-bold text-blue-700 dark:text-blue-400 mb-2';
    $th = 'px-3 py-2 text-xs font-bold uppercase text-left text-white bg-blue-700 dark:bg-blue-800';
    $thNum = 'px-3 py-2 text-xs font-bold uppercase text-right text-white bg-blue-700 dark:bg-blue-800';
    $td = 'px-3 py-1.5 text-sm text-slate-700 dark:text-slate-200 border-t border-slate-100 dark:border-slate-700';
    $tdNum = 'px-3 py-1.5 text-sm text-right font-mono text-slate-800 dark:text-slate-100 border-t border-slate-100 dark:border-slate-700';
    $tfoot = 'px-3 py-2 text-sm font-bold bg-amber-100 dark:bg-amber-900/30 text-slate-900 dark:text-amber-100';
    $stat = 'rounded-xl border border-amber-200 dark:border-amber-800/50 bg-amber-50 dark:bg-amber-900/20 p-4';
    $statLabel = 'text-[11px] font-bold uppercase tracking-wide text-amber-700 dark:text-amber-400';
    $statValue = 'text-2xl font-extrabold text-blue-700 dark:text-blue-300 mt-1';
    $emptyNote = 'text-xs text-slate-400 dark:text-slate-500 italic';
    $analysisBox = 'rounded-lg border-l-4 border-amber-400 bg-amber-50/60 dark:bg-amber-900/10 px-4 py-3';
@endphp

<div class="space-y-6">
    {{-- Kop laporan --}}
    <div class="{{ $card }} p-5 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-extrabold text-blue-700 dark:text-blue-400 leading-tight">
                @if($mode === 'semester')
                    BUSINESS PERFORMANCE DASHBOARD — SEMESTER {{ $semester === 1 ? 'I' : 'II' }} {{ $year }}
                @else
                    LAPORAN Customer Service — {{ strtoupper($periodLabel) }}
                @endif
            </h1>
            <p class="text-xs font-semibold text-amber-600 dark:text-amber-400 mt-1">
                @if($mode === 'semester')
                    {{ strtoupper(collect($report['months'])->first()) }} – {{ strtoupper(collect($report['months'])->last()) }} {{ $year }} | INSTALLATION • REVENUE • BRANCH PERFORMANCE
                @else
                    INSTALLATIONS, REGISTRATION, PELANGGAN GAGAL, DEACTIVATION, DISMANTLING, REACTIVATION, UPGRADE, DOWNGRADE
                @endif
            </p>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">{{ $popLabel }} · Data per {{ now()->translatedFormat('d/m/Y H:i') }}</p>
        </div>
        <div class="inline-flex rounded-lg border border-slate-200 dark:border-slate-700 p-1 bg-slate-50 dark:bg-slate-900/40">
            @foreach(['monthly' => 'Bulanan', 'semester' => 'Semester'] as $key => $label)
                <a href="{{ route('reports.cs.index', array_filter(['mode' => $key, 'pop_id' => $popId])) }}"
                   class="px-4 py-1.5 text-sm font-semibold rounded-md {{ $mode === $key ? 'bg-blue-700 text-white' : 'text-slate-600 dark:text-slate-300 hover:bg-white dark:hover:bg-slate-800' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>

    {{-- Filter --}}
    <div class="{{ $card }} p-5">
        <form method="GET" action="{{ route('reports.cs.index') }}" class="flex flex-col md:flex-row md:items-end gap-4">
            <input type="hidden" name="mode" value="{{ $mode }}">
            @if($mode === 'semester')
                <div>
                    <label for="year" class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Tahun</label>
                    <input type="number" id="year" name="year" value="{{ $year }}" min="2000" max="2100" class="w-28 rounded-md border-slate-300 dark:border-slate-600 dark:bg-slate-900 text-sm">
                </div>
                <div>
                    <label for="semester" class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Semester</label>
                    <select id="semester" name="semester" class="rounded-md border-slate-300 dark:border-slate-600 dark:bg-slate-900 text-sm">
                        <option value="1" @selected($semester === 1)>Semester I (Jan–Jun)</option>
                        <option value="2" @selected($semester === 2)>Semester II (Jul–Des)</option>
                    </select>
                </div>
            @else
                <div>
                    <label for="period" class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Periode</label>
                    <input type="month" id="period" name="period" value="{{ $period }}" class="rounded-md border-slate-300 dark:border-slate-600 dark:bg-slate-900 text-sm">
                </div>
            @endif
            <div>
                <label for="pop_id" class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Region / OLT</label>
                <select id="pop_id" name="pop_id" class="rounded-md border-slate-300 dark:border-slate-600 dark:bg-slate-900 text-sm">
                    <option value="">Semua Region Akses</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((int) $popId === (int) $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="px-4 py-2 text-sm font-semibold rounded-md bg-sky-600 hover:bg-sky-700 text-white transition-colors">Tampilkan</button>
            @if($canExport)
                <a href="{{ route('reports.cs.export', array_filter(['period' => $exportPeriod, 'pop_id' => $popId])) }}"
                   title="Sheet 1 Bulanan {{ $exportPeriod }}, Sheet 2 Semester 1, Sheet 3 Semester 2"
                   class="px-4 py-2 text-sm font-semibold rounded-md bg-emerald-600 hover:bg-emerald-700 text-white transition-colors text-center">Export Excel</a>
            @endif
        </form>
    </div>

@if($mode === 'monthly')
    @php
        $psb = $report['psb'];
        $reg = $report['registration'];
        $failed = $report['failed'];
        $deact = $report['deactivation'];
        $dism = $report['dismantling'];
        $react = $report['reactivation'];
        $pc = $report['package_change'];
        $preferred = collect($psb['by_package'])->sortByDesc('total')->first();
    @endphp

    {{-- ═══ 1. DATA PSB ═══ --}}
    <section class="{{ $card }} p-5 space-y-5">
        <h2 class="{{ $sectionTitle }}">Data PSB</h2>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Omset</p><p class="{{ $statValue }}">{{ $rp($psb['omset']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Total PSB</p><p class="{{ $statValue }}">{{ $num($psb['total']) }}</p></div>
            <div class="{{ $stat }} col-span-2"><p class="{{ $statLabel }}">Preferred Package</p><p class="{{ $statValue }}">{{ $preferred ? $preferred['label'].' ('.$preferred['total'].')' : '–' }}</p></div>
        </div>

        <div>
            <p class="{{ $chartTitle }}">Sumber Pelanggan</p>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                @foreach($psb['by_source'] as $source => $total)
                    <div class="rounded-lg border border-slate-200 dark:border-slate-700 p-3 text-center">
                        <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 truncate" title="{{ $source }}">{{ $source }}</p>
                        <p class="text-xl font-extrabold text-blue-700 dark:text-blue-300">{{ $num($total) }}</p>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div>
                <table class="w-full">
                    <thead><tr><th class="{{ $th }}">OLT</th><th class="{{ $thNum }}">Jumlah</th></tr></thead>
                    <tbody>
                        @forelse($psb['by_olt'] as $olt => $total)
                            <tr><td class="{{ $td }}">{{ $olt }}</td><td class="{{ $tdNum }}">{{ $num($total) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="{{ $td }} {{ $emptyNote }}">Belum ada PSB.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot><tr><td class="{{ $tfoot }}">TOTAL</td><td class="{{ $tfoot }} text-right font-mono">{{ $num($psb['total']) }}</td></tr></tfoot>
                </table>
            </div>
            <div class="lg:col-span-2">
                <p class="{{ $chartTitle }}">SEBARAN OLT</p>
                <div class="h-64"><canvas data-chart="{{ $chart('bar', $psb['by_olt']->keys(), $psb['by_olt']->values()) }}"></canvas></div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div>
                <table class="w-full">
                    <thead><tr><th class="{{ $th }}">Paket</th><th class="{{ $thNum }}">Jumlah</th></tr></thead>
                    <tbody>
                        @forelse($psb['by_package'] as $row)
                            <tr><td class="{{ $td }}">{{ $row['label'] }}</td><td class="{{ $tdNum }}">{{ $num($row['total']) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="{{ $td }} {{ $emptyNote }}">Belum ada PSB.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="lg:col-span-2">
                <p class="{{ $chartTitle }}">PREFERRED PACKAGE</p>
                <div class="h-64"><canvas data-chart="{{ $chart('bar', collect($psb['by_package'])->pluck('label'), collect($psb['by_package'])->pluck('total')) }}"></canvas></div>
            </div>
        </div>

        <details class="group">
            <summary class="cursor-pointer text-sm font-semibold text-sky-600 dark:text-sky-400">Detail Data PSB ({{ $psb['total'] }})</summary>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full">
                    <thead><tr>@foreach(['Tanggal Aktif', 'CID', 'Nama', 'OLT', 'Sumber', 'Paket', 'Harga'] as $h)<th class="{{ $th }}">{{ $h }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse($psb['rows'] as $row)
                            <tr>
                                <td class="{{ $td }}">{{ $row['date']?->format('d/m/Y') }}</td>
                                <td class="{{ $td }}"><a href="{{ route('customers.show', $row['customer_id']) }}" class="text-sky-600 hover:underline">{{ $row['cid'] ?? '-' }}</a></td>
                                <td class="{{ $td }}">{{ $row['name'] }}</td>
                                <td class="{{ $td }}">{{ $row['pop'] }}</td>
                                <td class="{{ $td }}">{{ $row['source'] }}</td>
                                <td class="{{ $td }}">{{ $row['package'] ?? '-' }}</td>
                                <td class="{{ $tdNum }}">{{ $rp($row['monthly_price']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="{{ $td }} {{ $emptyNote }}">Tidak ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </details>
    </section>

    {{-- ═══ 2. REGISTRATION ═══
         Leads Client sengaja TIDAK ada (keputusan user 2026-11-30): leads =
         data mentah calon yang tidak dicatat sistem. --}}
    <section class="{{ $card }} p-5 space-y-5">
        <h2 class="{{ $sectionTitle }}">Registration</h2>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-center">
            <div class="grid grid-cols-3 lg:grid-cols-1 gap-3">
                <div class="{{ $stat }}"><p class="{{ $statLabel }}">Total Registrasi</p><p class="{{ $statValue }}">{{ $num($reg['total']) }}</p></div>
                <div class="{{ $stat }}"><p class="{{ $statLabel }}">Completed</p><p class="{{ $statValue }}">{{ $num($reg['completed']) }}</p></div>
                <div class="{{ $stat }}"><p class="{{ $statLabel }}">Cancelled</p><p class="{{ $statValue }}">{{ $num($reg['cancelled']) }}</p></div>
            </div>
            <div class="lg:col-span-2">
                <p class="{{ $chartTitle }}">Count of STATUS</p>
                <div class="h-64"><canvas data-chart="{{ $chart('bar', ['Completed', 'Cancelled'], [$reg['completed'], $reg['cancelled']]) }}"></canvas></div>
            </div>
        </div>
        <p class="text-xs text-slate-500 dark:text-slate-400">Dihitung dari tanggal registrasi bulan ini. Cancelled = registrasi bulan ini yang sekarang berstatus gagal.</p>
    </section>

    {{-- ═══ 3. PELANGGAN GAGAL (per tanggal gagal) ═══ --}}
    <section class="{{ $card }} p-5 space-y-5">
        <h2 class="{{ $sectionTitle }}">Pelanggan Gagal</h2>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">
            <div class="{{ $stat }}">
                <p class="{{ $statLabel }}">Gagal Bulan Ini</p>
                <p class="{{ $statValue }}">{{ $num($failed['total']) }}</p>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Berdasarkan tanggal gagal, termasuk yang registrasinya bulan sebelumnya.</p>
            </div>
            <div class="lg:col-span-2">
                <p class="{{ $chartTitle }}">Gagal per Tahap</p>
                <div class="h-64"><canvas data-chart="{{ $chart('bar', $failed['by_stage']->keys(), $failed['by_stage']->values()) }}"></canvas></div>
            </div>
        </div>

        <div>
            <p class="{{ $chartTitle }}">Count of KATEGORI CANCEL</p>
            <div class="h-64"><canvas data-chart="{{ $chart('line', $failed['by_cancel_category']->keys(), $failed['by_cancel_category']->values()) }}"></canvas></div>
        </div>

        <div class="overflow-x-auto">
            <p class="{{ $chartTitle }}">Daftar Pelanggan Gagal</p>
            {{-- Kategori Cancel dipilih penolak di form tolak (Verifikasi Registrasi,
                 Survey, Pemasangan, Verifikasi Admin). Dropdown di sini cuma untuk
                 baris lama yang ditolak sebelum aturan itu dan belum dikategorikan. --}}
            @if($canUpdate && $failed['rows']->contains(fn ($row) => $row['category_value'] === null))
                <p class="text-xs text-slate-500 dark:text-slate-400 mb-2">Kategori Cancel dipilih saat pelanggan ditolak. Baris "Belum Dikategorikan" (data lama) bisa dilengkapi di sini lalu Simpan.</p>
            @endif
            <table class="w-full">
                <thead><tr>@foreach(['Tgl Gagal', 'Tgl Registrasi', 'OLT', 'Nama', 'Tahap Gagal', 'Alasan', 'Ditolak Oleh', 'Kategori Cancel'] as $h)<th class="{{ $th }}">{{ $h }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse($failed['rows'] as $row)
                        <tr>
                            <td class="{{ $td }} whitespace-nowrap">{{ $row['failed_at']?->format('d/m/Y') ?? '-' }}</td>
                            <td class="{{ $td }} whitespace-nowrap">{{ $row['registered_at']?->format('d/m/Y') ?? '-' }}</td>
                            <td class="{{ $td }}">{{ $row['pop'] }}</td>
                            <td class="{{ $td }}"><a href="{{ route('customers.show', $row['customer_id']) }}" class="text-sky-600 hover:underline">{{ $row['name'] }}</a></td>
                            <td class="{{ $td }} whitespace-nowrap">{{ $row['failed_stage'] ?? '-' }}</td>
                            <td class="{{ $td }}">{{ $row['failed_reason'] ?? '-' }}</td>
                            <td class="{{ $td }}">{{ $row['failed_by'] ?? '-' }}</td>
                            <td class="{{ $td }}">
                                @if($canUpdate && $row['category_value'] === null)
                                    <form method="POST" action="{{ route('reports.cs.cancel-category', $row['customer_id']) }}" class="flex gap-2 items-center">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="period" value="{{ $period }}">
                                        @if($popId)<input type="hidden" name="pop_id" value="{{ $popId }}">@endif
                                        <select name="cancel_category_id" aria-label="Kategori Cancel {{ $row['name'] }}" class="text-xs rounded-md border-slate-300 dark:border-slate-600 dark:bg-slate-900 py-1">
                                            <option value="">Belum Dikategorikan</option>
                                            @foreach($cancelCategories as $category)
                                                <option value="{{ $category->id }}" @selected($row['category_value'] === $category->id)>{{ $category->name }}{{ $category->is_active ? '' : ' (nonaktif)' }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="px-2.5 py-1 text-xs font-semibold rounded-md bg-sky-600 hover:bg-sky-700 text-white">Simpan</button>
                                    </form>
                                @else
                                    {{ $row['category'] ?? 'Belum Dikategorikan' }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="{{ $td }} {{ $emptyNote }}">Tidak ada pelanggan gagal bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- ═══ 4. DEACTIVATION, DISMANTLING, REACTIVATION ═══ --}}
    <section class="{{ $card }} p-5 space-y-5">
        <h2 class="{{ $sectionTitle }}">Deactivation, Dismantling, Reactivation</h2>

        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Revenue Loss</p><p class="{{ $statValue }}">{{ $rp($deact['revenue_loss']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Recovered Revenue</p><p class="{{ $statValue }}">{{ $rp($react['recovered_revenue']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Deactivation</p><p class="{{ $statValue }}">{{ $num($deact['total']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Dismantling</p><p class="{{ $statValue }}">{{ $num($dism['retrieved']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Reactivation</p><p class="{{ $statValue }}">{{ $num($react['total']) }}</p></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div>
                <p class="{{ $chartTitle }}">DEACTIVATION</p>
                <table class="w-full">
                    <thead><tr><th class="{{ $th }}">OLT</th><th class="{{ $thNum }}">Jumlah</th></tr></thead>
                    <tbody>
                        @forelse($deact['by_olt'] as $olt => $total)
                            <tr><td class="{{ $td }}">{{ $olt }}</td><td class="{{ $tdNum }}">{{ $num($total) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="{{ $td }} {{ $emptyNote }}">Tidak ada putus langganan.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot><tr><td class="{{ $tfoot }}">Jumlah</td><td class="{{ $tfoot }} text-right font-mono">{{ $num($deact['total']) }}</td></tr></tfoot>
                </table>
            </div>
            <div class="lg:col-span-2">
                <p class="{{ $chartTitle }}">SEBARAN OLT</p>
                <div class="h-64"><canvas data-chart="{{ $chart('line', $deact['by_olt']->keys(), $deact['by_olt']->values()) }}"></canvas></div>
            </div>
        </div>

        <div>
            <p class="{{ $chartTitle }}">KATEGORI DEACTIVATION</p>
            <div class="h-64"><canvas data-chart="{{ $chart('line', $deact['by_reason']->keys(), $deact['by_reason']->values(), ['dashed' => true]) }}"></canvas></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div>
                <p class="{{ $chartTitle }}">DISMANTLING</p>
                @php
                    $dismLabels = ['Belum Diambil', 'Sudah Diambil'];
                    $dismData = [$dism['not_retrieved'], $dism['retrieved']];
                    if ($dism['waived'] > 0) { $dismLabels[] = 'Dibebaskan'; $dismData[] = $dism['waived']; }
                @endphp
                <div class="h-64"><canvas data-chart="{{ $chart('bar', $dismLabels, $dismData) }}"></canvas></div>
            </div>
            <div>
                <p class="{{ $chartTitle }}">REACTIVATION</p>
                <table class="w-full">
                    <thead><tr><th class="{{ $th }}">OLT</th><th class="{{ $thNum }}">Jumlah</th></tr></thead>
                    <tbody>
                        @forelse($react['by_olt'] as $olt => $total)
                            <tr><td class="{{ $td }}">{{ $olt }}</td><td class="{{ $tdNum }}">{{ $num($total) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="{{ $td }} {{ $emptyNote }}">Tidak ada reactivation.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <details>
            <summary class="cursor-pointer text-sm font-semibold text-sky-600 dark:text-sky-400">Detail Data Deactivation ({{ $deact['total'] }})</summary>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full">
                    <thead><tr>@foreach(['Tanggal Putus', 'CID', 'Nama', 'OLT', 'Alasan', 'Catatan', 'Tagihan/Bln', 'Alat'] as $h)<th class="{{ $th }}">{{ $h }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse($deact['rows'] as $row)
                            <tr>
                                <td class="{{ $td }}">{{ $row['date']->format('d/m/Y') }}</td>
                                <td class="{{ $td }}"><a href="{{ route('customers.show', $row['customer_id']) }}" class="text-sky-600 hover:underline">{{ $row['cid'] ?? '-' }}</a></td>
                                <td class="{{ $td }}">{{ $row['name'] }}</td>
                                <td class="{{ $td }}">{{ $row['pop'] }}</td>
                                <td class="{{ $td }}">{{ $row['reason'] }}</td>
                                <td class="{{ $td }}">{{ $row['note'] ?? '-' }}</td>
                                <td class="{{ $tdNum }}">{{ $rp($row['monthly_bill']) }}</td>
                                <td class="{{ $td }}">{{ ['retrieved' => 'Sudah Diambil', 'not_retrieved' => 'Belum Diambil', 'waived' => 'Dibebaskan'][$row['retrieval']] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="{{ $td }} {{ $emptyNote }}">Tidak ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </details>
    </section>

    {{-- ═══ 5. UPGRADE AND DOWNGRADE ═══ --}}
    <section class="{{ $card }} p-5 space-y-5">
        <h2 class="{{ $sectionTitle }}">Upgrade and Downgrade</h2>

        <div class="grid grid-cols-2 gap-4 max-w-md">
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Total Upgrade</p><p class="{{ $statValue }}">{{ $num($pc['upgrade']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Total Downgrade</p><p class="{{ $statValue }}">{{ $num($pc['downgrade']) }}</p></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div>
                <p class="{{ $chartTitle }}">COMPARATIVE ANALYSIS</p>
                <div class="h-56"><canvas data-chart="{{ $chart('pie', ['Upgrade', 'Downgrade'], [$pc['upgrade'], $pc['downgrade']], ['colors' => ['#16a34a', '#dc2626']]) }}"></canvas></div>
            </div>
            <div>
                <p class="{{ $chartTitle }}">DOWNGRADE by OLT</p>
                <div class="h-56"><canvas data-chart="{{ $chart('pie', $pc['downgrade_by_olt']->keys(), $pc['downgrade_by_olt']->values()) }}"></canvas></div>
            </div>
            <div>
                <p class="{{ $chartTitle }}">UPGRADE by OLT</p>
                <div class="h-56"><canvas data-chart="{{ $chart('pie', $pc['upgrade_by_olt']->keys(), $pc['upgrade_by_olt']->values()) }}"></canvas></div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="space-y-3">
                <p class="{{ $chartTitle }}">PRESENTASE KATEGORI</p>
                <div class="h-56"><canvas data-chart="{{ $chart('bar', $pc['by_category']->keys(), $pc['by_category']->values()) }}"></canvas></div>
                <table class="w-full">
                    <thead><tr><th class="{{ $th }}">Kategori</th><th class="{{ $thNum }}">Jumlah</th></tr></thead>
                    <tbody>
                        @foreach($pc['by_category'] as $label => $total)
                            <tr><td class="{{ $td }}">{{ $label }}</td><td class="{{ $tdNum }}">{{ $num($total) }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td class="{{ $tfoot }}">Total</td><td class="{{ $tfoot }} text-right font-mono">{{ $num($pc['by_category']->sum()) }}</td></tr></tfoot>
                </table>
            </div>
            <div>
                <p class="{{ $chartTitle }}">PACKAGE ADOPTION</p>
                <div class="h-64"><canvas data-chart="{{ $chart('bar', $pc['adoption']->keys(), $pc['adoption']->values(), ['horizontal' => true, 'color' => '#1d4ed8']) }}"></canvas></div>
            </div>
        </div>

        <details>
            <summary class="cursor-pointer text-sm font-semibold text-sky-600 dark:text-sky-400">Detail Data Ganti Paket ({{ count($pc['rows']) }})</summary>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full">
                    <thead><tr>@foreach(['Tanggal', 'CID', 'Nama', 'OLT', 'Paket Lama', 'Paket Baru', 'Harga Lama', 'Harga Baru', 'Jenis', 'Kategori'] as $h)<th class="{{ $th }}">{{ $h }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse($pc['rows'] as $row)
                            <tr>
                                <td class="{{ $td }}">{{ $row['date']->format('d/m/Y') }}</td>
                                <td class="{{ $td }}"><a href="{{ route('customers.show', $row['customer_id']) }}" class="text-sky-600 hover:underline">{{ $row['cid'] ?? '-' }}</a></td>
                                <td class="{{ $td }}">{{ $row['name'] }}</td>
                                <td class="{{ $td }}">{{ $row['pop'] }}</td>
                                <td class="{{ $td }}">{{ $row['old_package'] ?? '-' }}</td>
                                <td class="{{ $td }}">{{ $row['new_package'] }}</td>
                                <td class="{{ $tdNum }}">{{ $rp($row['old_price']) }}</td>
                                <td class="{{ $tdNum }}">{{ $rp($row['new_price']) }}</td>
                                <td class="{{ $td }}">{{ ['upgrade' => 'Upgrade', 'downgrade' => 'Downgrade', 'lateral' => 'Setara'][$row['direction']] }}</td>
                                <td class="{{ $td }}">{{ $row['category'] ?? 'Tanpa Kategori' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="{{ $td }} {{ $emptyNote }}">Tidak ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </details>
    </section>

@else
    @php
        $ins = $report['install'];
        $dea = $report['deactivation'];
        $months = $report['months'];
        $palette = ['#2563eb', '#f59e0b', '#16a34a', '#dc2626', '#7c3aed', '#0891b2'];
        $analysis = $report['analysis'];
        // Paragraf ANALISIS — teks dirangkai otomatis di CsReportService::semesterAnalysis().
        $analysisBlock = function (?string ...$texts) use ($analysisBox) {
            $texts = array_filter($texts);
            if ($texts === []) {
                return '';
            }

            return '<div class="'.$analysisBox.'"><p class="text-[11px] font-extrabold uppercase tracking-wide text-amber-700 dark:text-amber-400 mb-1">Analisis</p>'
                .collect($texts)->map(fn ($t) => '<p class="text-sm text-slate-700 dark:text-slate-200">'.e($t).'</p>')->join('')
                .'</div>';
        };
    @endphp

    {{-- ═══ INSTALLATION & REVENUE ═══ --}}
    <section class="{{ $card }} p-5 space-y-5">
        <h2 class="{{ $sectionTitle }}">Dashboard — Installation</h2>
        <div class="grid grid-cols-2 lg:grid-cols-3 gap-4">
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Total Installation</p><p class="{{ $statValue }}">{{ $num($ins['total']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Total Revenue</p><p class="{{ $statValue }}">{{ $rp($ins['revenue']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Best Performance Month</p><p class="{{ $statValue }}">{{ $ins['best_month'] ? strtoupper($ins['best_month']) : '–' }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Average Installation</p><p class="{{ $statValue }}">{{ $num($ins['average']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Top Branch by OLT</p><p class="{{ $statValue }}">{{ $ins['top_branch'] ? strtoupper($ins['top_branch']) : '–' }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Growth Installation</p><p class="{{ $statValue }}">{{ $pct($ins['growth']) }}</p></div>
        </div>

        <div>
            <p class="{{ $chartTitle }}">INSTALLATIONS</p>
            <div class="h-64"><canvas data-chart="{{ $chart('line', $months, $ins['per_month']) }}"></canvas></div>
        </div>
        {!! $analysisBlock($analysis['installations']) !!}

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div>
                <p class="{{ $chartTitle }}">Monthly Growth Analysis</p>
                <table class="w-full">
                    <thead><tr><th class="{{ $th }}">Perbandingan</th><th class="{{ $thNum }}">Pertumbuhan</th></tr></thead>
                    <tbody>
                        @foreach($ins['growth_per_month'] as $label => $growth)
                            <tr><td class="{{ $td }}">{{ $label }}</td><td class="{{ $tdNum }}">{{ $pct($growth) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="lg:col-span-2">
                <p class="{{ $chartTitle }}">Grafik Growth Analysis</p>
                <div class="h-64"><canvas data-chart="{{ $chart('line', array_keys($ins['growth_per_month']), collect($ins['growth_per_month'])->map(fn ($g) => round(($g ?? 0) * 100, 2))) }}"></canvas></div>
            </div>
        </div>
        {!! $analysisBlock($analysis['installation_growth']) !!}

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div>
                <p class="{{ $chartTitle }}">Branch Contribution</p>
                <table class="w-full">
                    <thead><tr><th class="{{ $th }}">Region</th><th class="{{ $thNum }}">Jumlah Client</th><th class="{{ $thNum }}">Kontribusi</th></tr></thead>
                    <tbody>
                        @forelse($ins['by_branch'] as $row)
                            <tr><td class="{{ $td }}">{{ $row['label'] }}</td><td class="{{ $tdNum }}">{{ $num($row['total']) }}</td><td class="{{ $tdNum }}">{{ $pct($row['share']) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="{{ $td }} {{ $emptyNote }}">Belum ada data.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot><tr><td class="{{ $tfoot }}">Total</td><td class="{{ $tfoot }} text-right font-mono">{{ $num($ins['total']) }}</td><td class="{{ $tfoot }} text-right font-mono">{{ $ins['total'] ? '100%' : '–' }}</td></tr></tfoot>
                </table>
            </div>
            <div class="lg:col-span-2">
                <p class="{{ $chartTitle }}">Branch Installation Ranking</p>
                <div class="h-72"><canvas data-chart="{{ $chart('bar', collect($ins['by_branch'])->pluck('label'), collect($ins['by_branch'])->pluck('total'), ['horizontal' => true]) }}"></canvas></div>
            </div>
        </div>
        {!! $analysisBlock($analysis['branch']) !!}

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div>
                <p class="{{ $chartTitle }}">Preferred Package</p>
                <table class="w-full">
                    <thead><tr><th class="{{ $th }}">Paket</th><th class="{{ $thNum }}">Jumlah</th></tr></thead>
                    <tbody>
                        @forelse($ins['by_package'] as $row)
                            <tr><td class="{{ $td }}">{{ $row['label'] }}</td><td class="{{ $tdNum }}">{{ $num($row['total']) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="{{ $td }} {{ $emptyNote }}">Belum ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="lg:col-span-2">
                <p class="{{ $chartTitle }}">Grafik Preferred Package</p>
                <div class="h-72"><canvas data-chart="{{ $chart('bar', collect($ins['by_package'])->pluck('label'), collect($ins['by_package'])->pluck('total')) }}"></canvas></div>
            </div>
        </div>
        {!! $analysisBlock($analysis['package']) !!}

        <div class="overflow-x-auto">
            <p class="{{ $chartTitle }}">Monthly Installation Comparison by Branch</p>
            <table class="w-full">
                <thead><tr><th class="{{ $th }}">Region</th>@foreach($months as $m)<th class="{{ $thNum }}">{{ strtoupper($m) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach($ins['branch_month'] as $branch => $perMonth)
                        <tr><td class="{{ $td }}">{{ $branch }}</td>@foreach($perMonth as $v)<td class="{{ $tdNum }}">{{ $num($v) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
                <tfoot><tr><td class="{{ $tfoot }}">Total</td>@foreach($ins['per_month'] as $v)<td class="{{ $tfoot }} text-right font-mono">{{ $num($v) }}</td>@endforeach</tr></tfoot>
            </table>
            <div class="h-72 mt-4">
                <canvas data-chart="{{ json_encode([
                    'type' => 'bar',
                    'labels' => array_keys($ins['branch_month']),
                    'series' => collect($months)->values()->map(fn ($label, $i) => [
                        'label' => $label,
                        'data' => collect($ins['branch_month'])->map(fn ($pm) => array_values($pm)[$i])->values(),
                        'color' => $palette[$i % count($palette)],
                    ]),
                ]) }}"></canvas>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div>
                <p class="{{ $chartTitle }}">OMZET</p>
                <table class="w-full">
                    <thead><tr><th class="{{ $th }}">Bulan</th><th class="{{ $thNum }}">Jumlah</th><th class="{{ $thNum }}">Pertumbuhan</th></tr></thead>
                    <tbody>
                        @php $omsetGrowth = array_values($ins['omset_growth_per_month']); @endphp
                        @foreach($ins['omset_per_month'] as $m => $v)
                            <tr>
                                <td class="{{ $td }}">{{ $months[$m] }}</td>
                                <td class="{{ $tdNum }}">{{ $rp($v) }}</td>
                                <td class="{{ $tdNum }}">{{ $loop->first ? '0,00%' : $pct($omsetGrowth[$loop->index - 1]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td class="{{ $tfoot }}">Total</td><td class="{{ $tfoot }} text-right font-mono">{{ $rp($ins['revenue']) }}</td><td class="{{ $tfoot }}"></td></tr></tfoot>
                </table>
            </div>
            <div class="lg:col-span-2">
                <p class="{{ $chartTitle }}">Grafik Omzet</p>
                <div class="h-64"><canvas data-chart="{{ $chart('bar', $months, $ins['omset_per_month']) }}"></canvas></div>
            </div>
        </div>
        {!! $analysisBlock($analysis['omset'], $analysis['omset_growth']) !!}
    </section>

    {{-- ═══ DEACTIVATION, DISMANTLE, REACTIVATION ═══ --}}
    <section class="{{ $card }} p-5 space-y-5">
        <h2 class="{{ $sectionTitle }}">Dashboard — Deactivation, Dismantle, Reactivation</h2>
        <div class="grid grid-cols-2 lg:grid-cols-3 gap-4">
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Total Deactivation</p><p class="{{ $statValue }}">{{ $num($dea['total']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Total Revenue Loss</p><p class="{{ $statValue }}">{{ $rp($dea['revenue_loss']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Reactivation</p><p class="{{ $statValue }}">{{ $num($dea['reactivation']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Average Deactivation</p><p class="{{ $statValue }}">{{ $num($dea['average']) }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Top Deactivation by OLT</p><p class="{{ $statValue }}">{{ $dea['top_branch'] ? strtoupper($dea['top_branch']) : '–' }}</p></div>
            <div class="{{ $stat }}"><p class="{{ $statLabel }}">Dismantle</p><p class="{{ $statValue }}">{{ $num($dea['dismantle']) }}</p></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div>
                <table class="w-full">
                    <thead><tr><th class="{{ $th }}">Bulan</th><th class="{{ $thNum }}">Jumlah</th><th class="{{ $thNum }}">Pertumbuhan</th></tr></thead>
                    <tbody>
                        @php $deactGrowth = array_values($dea['growth_per_month']); @endphp
                        @foreach($dea['per_month'] as $m => $v)
                            <tr>
                                <td class="{{ $td }}">{{ $months[$m] }}</td>
                                <td class="{{ $tdNum }}">{{ $num($v) }}</td>
                                <td class="{{ $tdNum }}">{{ $loop->first ? '0,00%' : $pct($deactGrowth[$loop->index - 1]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td class="{{ $tfoot }}">Total</td><td class="{{ $tfoot }} text-right font-mono">{{ $num($dea['total']) }}</td><td class="{{ $tfoot }}"></td></tr></tfoot>
                </table>
            </div>
            <div class="lg:col-span-2">
                <p class="{{ $chartTitle }}">Grafik Growth Analysis</p>
                <div class="h-64"><canvas data-chart="{{ $chart('line', $months, $dea['per_month']) }}"></canvas></div>
            </div>
        </div>
        {!! $analysisBlock($analysis['deactivation'], $analysis['deactivation_growth']) !!}

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div>
                <p class="{{ $chartTitle }}">Deactivation by Reason</p>
                <div class="h-72"><canvas data-chart="{{ $chart('bar', $dea['by_reason']->keys(), $dea['by_reason']->values(), ['horizontal' => true]) }}"></canvas></div>
            </div>
            <div>
                <p class="{{ $chartTitle }}">Deactivation by OLT</p>
                <div class="h-72"><canvas data-chart="{{ $chart('bar', collect($dea['by_branch'])->pluck('label'), collect($dea['by_branch'])->pluck('total')) }}"></canvas></div>
            </div>
        </div>
        {!! $analysisBlock($analysis['reason'], $analysis['deactivation_branch']) !!}

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div>
                <p class="{{ $chartTitle }}">Branch Contribution</p>
                <table class="w-full">
                    <thead><tr><th class="{{ $th }}">Region</th><th class="{{ $thNum }}">Jumlah Client</th><th class="{{ $thNum }}">Kontribusi</th></tr></thead>
                    <tbody>
                        @forelse($dea['by_branch'] as $row)
                            <tr><td class="{{ $td }}">{{ $row['label'] }}</td><td class="{{ $tdNum }}">{{ $num($row['total']) }}</td><td class="{{ $tdNum }}">{{ $pct($row['share']) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="{{ $td }} {{ $emptyNote }}">Belum ada data.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot><tr><td class="{{ $tfoot }}">Total</td><td class="{{ $tfoot }} text-right font-mono">{{ $num($dea['total']) }}</td><td class="{{ $tfoot }} text-right font-mono">{{ $dea['total'] ? '100%' : '–' }}</td></tr></tfoot>
                </table>
            </div>
            <div>
                <p class="{{ $chartTitle }}">Equipment Status Monitoring</p>
                @php
                    $eqLabels = ['Sudah Diambil', 'Belum Diambil'];
                    $eqData = [$dea['equipment']['retrieved'], $dea['equipment']['not_retrieved']];
                    if ($dea['equipment']['waived'] > 0) { $eqLabels[] = 'Dibebaskan'; $eqData[] = $dea['equipment']['waived']; }
                @endphp
                <div class="h-60"><canvas data-chart="{{ $chart('pie', $eqLabels, $eqData) }}"></canvas></div>
            </div>
            <div>
                <p class="{{ $chartTitle }}">Reactivation</p>
                <table class="w-full">
                    <thead><tr><th class="{{ $th }}">Region</th><th class="{{ $thNum }}">Jumlah Client</th></tr></thead>
                    <tbody>
                        @forelse($dea['reactivation_by_branch'] as $branch => $total)
                            <tr><td class="{{ $td }}">{{ $branch }}</td><td class="{{ $tdNum }}">{{ $num($total) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="{{ $td }} {{ $emptyNote }}">Tidak ada reactivation.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="overflow-x-auto">
            <p class="{{ $chartTitle }}">Monthly Customer Churn Comparison by Branch</p>
            <table class="w-full">
                <thead><tr><th class="{{ $th }}">Region</th>@foreach($months as $m)<th class="{{ $thNum }}">{{ strtoupper($m) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach($dea['branch_month'] as $branch => $perMonth)
                        <tr><td class="{{ $td }}">{{ $branch }}</td>@foreach($perMonth as $v)<td class="{{ $tdNum }}">{{ $num($v) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
                <tfoot><tr><td class="{{ $tfoot }}">Total</td>@foreach($dea['per_month'] as $v)<td class="{{ $tfoot }} text-right font-mono">{{ $num($v) }}</td>@endforeach</tr></tfoot>
            </table>
            <div class="h-72 mt-4">
                <canvas data-chart="{{ json_encode([
                    'type' => 'bar',
                    'labels' => array_keys($dea['branch_month']),
                    'series' => collect($months)->values()->map(fn ($label, $i) => [
                        'label' => $label,
                        'data' => collect($dea['branch_month'])->map(fn ($pm) => array_values($pm)[$i])->values(),
                        'color' => $palette[$i % count($palette)],
                    ]),
                ]) }}"></canvas>
            </div>
        </div>

        <div class="overflow-x-auto">
            <p class="{{ $chartTitle }}">Installation vs Deactivation per Region</p>
            <table class="w-full">
                <thead><tr><th class="{{ $th }}">Region</th><th class="{{ $thNum }}">Installation</th><th class="{{ $thNum }}">Deactivation</th><th class="{{ $thNum }}">Growth</th></tr></thead>
                <tbody>
                    @foreach($dea['branch_net'] as $row)
                        <tr>
                            <td class="{{ $td }}">{{ $row['label'] }}</td>
                            <td class="{{ $tdNum }}">{{ $num($row['install']) }}</td>
                            <td class="{{ $tdNum }}">{{ $num($row['deactivation']) }}</td>
                            <td class="{{ $tdNum }} {{ ($row['growth'] ?? 0) < 0 ? 'text-red-600 dark:text-red-400' : '' }}">{{ $pct($row['growth']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
</div>
@endsection

@section('scripts')
@vite(['resources/js/charts.js'])
<script>
(function () {
    // Renderer generik: tiap <canvas data-chart> membawa payload dari server
    // ({type, labels, data | series, horizontal, dashed, colors, color}).
    const ORANGE = '#ff9900';
    const BLUE = '#1d4ed8';
    const PIE = ['#2563eb', '#f59e0b', '#16a34a', '#dc2626', '#7c3aed', '#0891b2', '#db2777', '#65a30d', '#ea580c', '#475569'];

    function render() {
        if (typeof window.Chart === 'undefined') {
            return;
        }
        const dark = document.documentElement.classList.contains('dark');
        const tick = dark ? '#94a3b8' : '#64748b';
        const grid = dark ? 'rgba(148,163,184,0.15)' : 'rgba(100,116,139,0.12)';

        document.querySelectorAll('canvas[data-chart]').forEach(function (canvas) {
            if (canvas._chartInstance) {
                return;
            }
            const cfg = JSON.parse(canvas.dataset.chart);
            const isPie = cfg.type === 'pie';
            const color = cfg.color || (cfg.type === 'line' ? BLUE : ORANGE);
            const datasets = cfg.series
                ? cfg.series.map(s => ({ label: s.label, data: s.data, backgroundColor: s.color, borderColor: s.color }))
                : [{
                    data: cfg.data,
                    backgroundColor: isPie ? (cfg.colors || PIE) : (cfg.type === 'line' ? ORANGE : color),
                    borderColor: isPie ? (dark ? '#1e293b' : '#fff') : (cfg.type === 'line' ? (cfg.dashed ? ORANGE : BLUE) : color),
                    borderDash: cfg.dashed ? [8, 6] : [],
                    borderWidth: cfg.type === 'line' ? 2 : 1,
                    pointRadius: 4,
                    tension: 0,
                }];

            canvas._chartInstance = new window.Chart(canvas, {
                type: cfg.type,
                data: { labels: cfg.labels, datasets: datasets },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    indexAxis: cfg.horizontal ? 'y' : 'x',
                    plugins: {
                        legend: { display: isPie || !!cfg.series, position: isPie ? 'right' : 'top', labels: { color: tick } },
                        tooltip: {
                            callbacks: isPie ? {
                                label: function (ctx) {
                                    const total = ctx.dataset.data.reduce((a, b) => a + b, 0) || 1;
                                    return ctx.label + ': ' + ctx.parsed + ' (' + (ctx.parsed * 100 / total).toFixed(1) + '%)';
                                },
                            } : {},
                        },
                    },
                    scales: isPie ? {} : {
                        x: { ticks: { color: tick }, grid: { color: grid } },
                        y: { ticks: { color: tick }, grid: { color: grid }, beginAtZero: true },
                    },
                },
            });
        });
    }

    if (window.Chart) {
        render();
    } else {
        window.addEventListener('chart:ready', render, { once: true });
    }
    document.addEventListener('DOMContentLoaded', render);
})();
</script>
@endsection
