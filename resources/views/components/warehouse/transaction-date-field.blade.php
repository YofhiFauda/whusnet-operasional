@props([
    'action' => 'Transaksi', // kata benda aksi untuk ringkasan, mis. "Barang masuk"
    'note' => null,          // catatan tambahan khusus halaman (opsional)
])

{{--
    Tanggal Transaksi opsional (2026-12-15) — dipakai Barang Masuk, Transfer &
    Serah Teknisi. Kosong = hari ini (waktu input); tanggal lampau = ledger
    dicatat pada tanggal itu (InventoryLedgerClock). Ringkasan di bawah input
    berubah mengikuti pilihan supaya staf gudang tahu persis tanggal mana yang
    akan tercatat SEBELUM menyimpan — tanpa harus paham istilah "backdate".
    `max` = hari ini dirender server; validasi server tetap penjaga aslinya.
--}}
@php
    $today = now()->toDateString();
@endphp
<div class="mt-3.5"
     x-data="{
        date: @js(old('transaction_date', '')),
        today: @js($today),
        label(value) {
            const [y, m, d] = value.split('-').map(Number);
            return new Date(y, m - 1, d).toLocaleDateString('id-ID', { weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric' });
        },
        get isPast() { return this.date !== '' && this.date < this.today; },
     }">
    <label for="transaction_date" class="block mb-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200">
        Tanggal Transaksi <span class="text-slate-400 font-normal">(Opsional)</span>
    </label>
    <div class="flex items-center gap-2">
        <div class="relative flex-1 sm:flex-none sm:w-56">
            <input type="date" name="transaction_date" id="transaction_date" x-model="date" max="{{ $today }}"
                   value="{{ old('transaction_date') }}"
                   class="w-full min-h-[42px] text-xs font-mono pl-9 pr-3 py-2.5 border rounded-lg bg-slate-50/60 dark:bg-slate-900/60 text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 transition-colors {{ $errors->has('transaction_date') ? 'border-rose-400 dark:border-rose-600' : 'border-slate-200 dark:border-slate-700' }}">
            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-3 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/>
            </svg>
        </div>
        <button type="button" x-show="date !== ''" x-cloak @click="date = ''"
                class="min-h-[42px] px-3 text-[11px] font-semibold rounded-lg border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors">
            Pakai hari ini
        </button>
    </div>

    @error('transaction_date')
        <p class="mt-1.5 text-[11px] text-rose-600 dark:text-rose-400">{{ $message }}</p>
    @enderror

    {{-- Ringkasan untuk end user: tanggal apa yang akan tercatat. --}}
    <div class="mt-2 p-2.5 rounded-lg border text-[11px] leading-relaxed flex items-start gap-2"
         :class="isPast
            ? 'bg-amber-50 dark:bg-amber-950/40 border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200'
            : 'bg-sky-50/70 dark:bg-sky-950/30 border-sky-100 dark:border-sky-900 text-slate-600 dark:text-slate-300'">
        <svg class="w-4 h-4 shrink-0 mt-px" :class="isPast ? 'text-amber-500' : 'text-sky-500'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z"/>
        </svg>
        <div>
            <p class="font-semibold">
                <span>{{ $action }} dicatat tanggal </span>
                <span x-text="label(date !== '' ? date : today)">{{ now()->translatedFormat('l, d/m/Y') }}</span>
                <span x-show="! isPast">(hari ini)</span>
            </p>
            <p x-show="! isPast">Kosongkan bila transaksi terjadi hari ini. Isi hanya untuk input susulan — barang yang sebenarnya sudah berpindah di hari sebelumnya.</p>
            <p x-show="isPast" x-cloak>Riwayat &amp; Laporan Stok per Tanggal akan memakai tanggal ini. Waktu input sebenarnya tetap tersimpan untuk audit.</p>
            @if($note)
                <p class="mt-0.5 opacity-80">{{ $note }}</p>
            @endif
        </div>
    </div>
</div>
