@props(['for'])
{{-- Kartu ringkasan paket terpilih di bawah dropdown paket: kecepatan besar
     (info yang paling dicari), harga di kanan, kode + group kecil. Murni
     tampilan — membaca `data-*` dari <option> terpilih yang dirender
     x-package-options, tanpa request ke server.

     Ikut `change` dari select. JS yang mengganti `select.value` secara
     program (tanpa event change, mis. buka modal Ganti Paket) wajib
     dispatch `package:sync` supaya kartu tidak menampilkan paket basi. --}}
<div data-package-summary="{{ $for }}"
     x-data="{
        speed: '', label: '', group: '', price: '',
        read() {
            const select = document.getElementById(@js($for));
            const option = select && select.value ? select.options[select.selectedIndex] : null;
            this.speed = option?.dataset.speed || '';
            this.label = option?.dataset.label || '';
            this.group = option?.dataset.group || '';
            this.price = option?.dataset.priceLabel || '';
        },
        init() {
            this.read();
            const select = document.getElementById(@js($for));
            select?.addEventListener('change', () => this.read());
            select?.addEventListener('package:sync', () => this.read());
        },
     }"
     x-show="label" x-cloak
     {{ $attributes->merge(['class' => 'mt-2 flex items-center justify-between gap-3 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 px-3.5 py-2.5']) }}>
    <div class="min-w-0">
        <p class="leading-tight" x-text="speed || 'Kecepatan belum diatur'"
           :class="speed ? 'text-base font-bold text-slate-900 dark:text-slate-100' : 'text-xs font-medium text-slate-400 dark:text-slate-500'"></p>
        <p class="mt-0.5 truncate text-[11px] text-slate-500 dark:text-slate-400">
            <span x-text="label"></span><span x-show="group" x-text="' · ' + group"></span>
        </p>
    </div>
    <div class="shrink-0 text-right">
        <p class="font-mono text-sm font-bold text-sky-600 dark:text-sky-400" x-text="price"></p>
        <p class="text-[10px] text-slate-400 dark:text-slate-500">per bulan</p>
    </div>
</div>
