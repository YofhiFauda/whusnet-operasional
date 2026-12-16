{{--
    Filter tab Riwayat Setoran Kas — Worksheet Admin (penyetor) & Setoran Kas
    (pemeriksa). Arti tiap filter: App\Support\CashDepositHistoryFilter.

    Parameter:
      $filter        CashDepositHistoryFilter
      $rekap         array{jumlah,menunggu,diterima,bermasalah}
      $action        URL GET (dari route(), bukan dirakit klien)
      $tabValue      nilai `tab` yang ikut dikirim
      $resetUrl      URL tanpa filter
      $depositors    (opsional) Collection<User> — pilihan penyetor, khusus pemeriksa
--}}
@php
    $inputClass = 'w-full text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500';
    $labelClass = 'block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1';
    $depositors = $depositors ?? null;
@endphp

<form method="GET" action="{{ $action }}"
      class="bg-white dark:bg-slate-800/90 border border-slate-200/80 dark:border-slate-700/80 rounded-2xl p-4 space-y-3">
    <input type="hidden" name="tab" value="{{ $tabValue }}">

    <div class="grid grid-cols-2 gap-3 {{ $depositors ? 'lg:grid-cols-6' : 'lg:grid-cols-5' }}">
        <div class="col-span-2 sm:col-span-1">
            <label for="filter-bulan" class="{{ $labelClass }}">Bulan setor</label>
            <input id="filter-bulan" type="month" name="bulan" value="{{ $filter->usesDateRange() ? '' : $filter->bulan }}" class="{{ $inputClass }}">
        </div>
        <div>
            <label for="filter-dari" class="{{ $labelClass }}">Dari tanggal</label>
            <input id="filter-dari" type="date" name="dari" value="{{ $filter->dari?->format('Y-m-d') }}" class="{{ $inputClass }}">
        </div>
        <div>
            <label for="filter-sampai" class="{{ $labelClass }}">Sampai tanggal</label>
            <input id="filter-sampai" type="date" name="sampai" value="{{ $filter->sampai?->format('Y-m-d') }}" class="{{ $inputClass }}">
        </div>
        <div>
            <label for="filter-hasil" class="{{ $labelClass }}">Hasil periksa</label>
            <select id="filter-hasil" name="hasil" class="{{ $inputClass }}">
                <option value="">Semua</option>
                @foreach (\App\Support\CashDepositHistoryFilter::hasilOptions() as $value => $label)
                    <option value="{{ $value }}" @selected($filter->hasil?->value === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        @if ($depositors)
            <div>
                <label for="filter-penyetor" class="{{ $labelClass }}">Penyetor</label>
                <select id="filter-penyetor" name="penyetor" class="{{ $inputClass }}">
                    <option value="">Semua admin</option>
                    @foreach ($depositors as $depositor)
                        <option value="{{ $depositor->id }}" @selected($filter->penyetorId === $depositor->id)>{{ $depositor->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="col-span-2 sm:col-span-1">
            <label for="filter-nomor" class="{{ $labelClass }}">Nomor setoran</label>
            <input id="filter-nomor" type="search" name="nomor" value="{{ $filter->nomor }}" placeholder="SETKAS-…" class="{{ $inputClass }}">
        </div>
    </div>

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <p class="text-[11px] text-slate-500 dark:text-slate-400">
            Periode berdasarkan <strong>tanggal setor</strong>. Isi "Dari/Sampai tanggal" untuk rentang lintas bulan (mengabaikan pilihan bulan).
        </p>
        <div class="flex items-center gap-2 shrink-0">
            <a href="{{ $resetUrl }}" class="px-3 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-700/70 hover:bg-slate-200 dark:hover:bg-slate-700">Reset</a>
            <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-sky-600 hover:bg-sky-700 cursor-pointer">Terapkan</button>
        </div>
    </div>
</form>

{{-- Rekap periode — seluruh baris terfilter, bukan cuma halaman ini. --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
    <div class="rounded-2xl border border-slate-200/80 dark:border-slate-700/80 bg-white dark:bg-slate-800/90 p-3">
        <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Periode</div>
        <div data-history-period class="text-sm font-bold text-slate-900 dark:text-slate-100 mt-0.5">{{ $filter->periodLabel() }}</div>
    </div>
    <div class="rounded-2xl border border-slate-200/80 dark:border-slate-700/80 bg-white dark:bg-slate-800/90 p-3">
        <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Jumlah setoran</div>
        <div class="text-sm font-bold text-slate-900 dark:text-slate-100 mt-0.5 font-mono">{{ $rekap['jumlah'] }}
            @if ($rekap['menunggu'] > 0)
                <span class="text-[11px] font-semibold text-amber-700 dark:text-amber-400 font-sans">({{ $rekap['menunggu'] }} menunggu)</span>
            @endif
        </div>
    </div>
    <div class="rounded-2xl border border-slate-200/80 dark:border-slate-700/80 bg-white dark:bg-slate-800/90 p-3">
        <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Uang diterima pemeriksa</div>
        <div class="text-sm font-bold text-slate-900 dark:text-slate-100 mt-0.5 font-mono">Rp {{ number_format($rekap['diterima'], 0, ',', '.') }}</div>
    </div>
    <div class="rounded-2xl border p-3 {{ $rekap['bermasalah'] > 0 ? 'border-rose-200 bg-rose-50 dark:border-rose-500/30 dark:bg-rose-500/10' : 'border-slate-200/80 dark:border-slate-700/80 bg-white dark:bg-slate-800/90' }}">
        <div class="text-[11px] font-semibold {{ $rekap['bermasalah'] > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500 dark:text-slate-400' }}">Selisih / dihapus buku</div>
        <div class="text-sm font-bold mt-0.5 font-mono {{ $rekap['bermasalah'] > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-900 dark:text-slate-100' }}">{{ $rekap['bermasalah'] }}</div>
    </div>
</div>
