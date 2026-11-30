@extends('layouts.app')

@section('title', 'Pengaturan Over Kabel - Whusnet Operasional')
@section('page_title', 'Pengaturan Over Kabel')

@section('content')
{{-- Notification Alerts handled by global Component Toast (<x-toast/>) --}}

<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-6 mb-6 shadow-sm">
    <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
        <div>
            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Pengaturan Over Kabel</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                Dipakai saat <b>Verifikasi Pemasangan</b>: meter kabel terpakai (potong roll) dikurangi jatah gratis, kelebihannya dibulatkan ke atas ke meter utuh lalu dikali tarif per meter.
                Hasilnya mengisi otomatis field <b>Kabel Tambahan</b> dan tetap bisa diubah admin. Berlaku untuk semua pelanggan; tagihan yang sudah terbit tidak ikut berubah.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-4 md:gap-6 shrink-0">
            <div class="text-center">
                <span class="block text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">JATAH GRATIS</span>
                <span class="text-lg font-bold text-slate-800 dark:text-slate-200 data-text">{{ $current ? rtrim(rtrim(number_format((float) $current->free_meters, 2, ',', '.'), '0'), ',').' m' : '—' }}</span>
            </div>
            <div class="text-center">
                <span class="block text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">TARIF / METER</span>
                <span class="text-lg font-bold text-slate-800 dark:text-slate-200 data-text">{{ $current ? 'Rp '.number_format((float) $current->price_per_meter, 0, ',', '.') : '—' }}</span>
            </div>
        </div>
    </div>
</div>

@if(! $current)
<div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-xs text-amber-800 dark:border-amber-900 dark:bg-slate-800 dark:text-amber-300">
    Pengaturan belum pernah diisi — Verifikasi Pemasangan belum bisa menghitung over kabel otomatis, field Kabel Tambahan tetap diisi manual.
</div>
@endif

@if(auth()->user()->hasPermission('cable_overage_settings.update'))
<form action="{{ route('master.over-kabel.store') }}" method="POST" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-6 mb-6 shadow-sm space-y-5">
    @csrf
    <div class="border-b border-slate-100 dark:border-slate-700/50 pb-3">
        <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Ubah Pengaturan</h3>
        <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5">Tiap simpan tercatat di riwayat di bawah.</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label for="free_meters" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Jatah Kabel Gratis (meter) <span class="text-rose-500">*</span></label>
            <input type="number" step="0.01" min="0" name="free_meters" id="free_meters" required
                   value="{{ old('free_meters', $current ? rtrim(rtrim((string) $current->free_meters, '0'), '.') : '') }}" placeholder="Contoh: 150"
                   class="w-full px-3 py-2 border @error('free_meters') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm font-mono text-slate-800 dark:text-slate-200 bg-white dark:bg-slate-800 focus:outline-none focus:ring-1">
            @error('free_meters')
                <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label for="price_per_meter" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Tarif per Meter (Rp) <span class="text-rose-500">*</span></label>
            <input type="text" inputmode="decimal" data-rupiah name="price_per_meter" id="price_per_meter" required
                   value="{{ old('price_per_meter', $current ? \App\Helpers\FormatHelper::rupiahInput($current->price_per_meter) : '') }}" placeholder="Contoh: 2.000"
                   class="w-full px-3 py-2 border @error('price_per_meter') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm font-mono text-slate-800 dark:text-slate-200 bg-white dark:bg-slate-800 focus:outline-none focus:ring-1">
            @error('price_per_meter')
                <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <div class="flex justify-end pt-4 border-t border-slate-100 dark:border-slate-700/50">
        <button type="submit" class="inline-flex items-center justify-center px-6 py-2.5 border border-transparent rounded-md shadow-sm text-sm font-semibold text-white bg-sky-600 dark:bg-sky-500 hover:bg-sky-700 transition-colors focus:outline-none cursor-pointer">
            Simpan Pengaturan
        </button>
    </div>
</form>
@endif

<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-700/50">
        <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Riwayat Perubahan</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[520px]">
            <thead>
                <tr class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 border-b border-slate-100 dark:border-slate-700/50">
                    <th class="text-left px-6 py-3">Waktu</th>
                    <th class="text-right px-6 py-3">Jatah Gratis</th>
                    <th class="text-right px-6 py-3">Tarif / Meter</th>
                    <th class="text-left px-6 py-3">Diubah Oleh</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                @forelse($history as $rate)
                <tr>
                    <td class="px-6 py-3 text-slate-700 dark:text-slate-300">
                        {{ $rate->created_at?->translatedFormat('d M Y H:i') }}
                        @if($current && $rate->is($current))
                            <span class="ml-2 px-1.5 py-0.5 rounded text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-400 dark:border-emerald-800">Berlaku</span>
                        @endif
                    </td>
                    <td class="px-6 py-3 text-right font-mono text-slate-800 dark:text-slate-200">{{ rtrim(rtrim(number_format((float) $rate->free_meters, 2, ',', '.'), '0'), ',') }} m</td>
                    <td class="px-6 py-3 text-right font-mono text-slate-800 dark:text-slate-200">Rp {{ number_format((float) $rate->price_per_meter, 0, ',', '.') }}</td>
                    <td class="px-6 py-3 text-slate-600 dark:text-slate-400">{{ $rate->creator?->name ?? '—' }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" class="px-6 py-6 text-center text-xs text-slate-400 dark:text-slate-500">Belum ada riwayat.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($history->hasPages())
    <div class="px-6 py-4 border-t border-slate-100 dark:border-slate-700/50">{{ $history->links() }}</div>
    @endif
</div>
@endsection
