@extends('layouts.app')

@section('title', 'Pengaturan Kwitansi - Whusnet Operasional')
@section('page_title', 'Pengaturan Kwitansi')

@php
    $canUpdate = auth()->user()->hasPermission('receipt_settings.update');
    $blockLabels = \App\Services\Receipts\ReceiptLayoutService::BLOCK_LABELS;
    $requiredColumns = \App\Services\Receipts\ReceiptLayoutService::REQUIRED_COLUMNS;
    $columnNames = ['no' => 'No', 'keterangan' => 'Keterangan', 'paket' => 'Paket', 'harga' => 'Harga', 'total' => 'Total'];
    $summaryNames = ['sub_total' => 'Sub Total', 'dp' => 'DP', 'lebih_bayar' => 'Lebih Bayar', 'titip_saldo' => 'Titip Saldo', 'diskon' => 'Diskon', 'total' => 'Total'];

    // old() dulu (gagal validasi tetap menampilkan isian terakhir), lalu
    // nilai tersimpan. Checkbox: old() berisi "0"/"1".
    $val = fn (string $key) => old('layout.'.$key, data_get($layout, $key));
    $on = fn (string $key) => (bool) old('layout.'.$key, data_get($layout, $key));
    $name = fn (string $key) => 'layout['.str_replace('.', '][', $key).']';
    $err = fn (string $key) => $errors->first('layout.'.$key);

    $inputCls = 'w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-md text-sm text-slate-800 dark:text-slate-200 bg-white dark:bg-slate-800 focus:outline-none focus:ring-1 focus:ring-sky-500 focus:border-sky-500 disabled:opacity-60';
    $labelCls = 'block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5';
    $cardCls = 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-5 shadow-sm space-y-4';
    $titleCls = 'text-sm font-bold text-slate-800 dark:text-slate-200';
    $checkCls = 'rounded border-slate-300 dark:border-slate-600 text-sky-600 focus:ring-sky-500';

    $initialPreview = view('master.kwitansi.preview', ['kwitansiLayout' => $layout, 'kwitansi' => $kwitansi])->render();
    $initialOrder = old('layout.block_order', $layout['block_order']);
    $perhatianText = old('layout.perhatian.items_text', implode("\n", $layout['perhatian']['items']));
@endphp

@section('content')
<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-6 mb-6 shadow-sm">
    <h3 class="{{ $titleCls }}">Pengaturan Kwitansi</h3>
    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
        Atur kop, alamat, teks, urutan blok, ukuran huruf dan ukuran kertas kwitansi. Berlaku untuk <b>semua cabang</b> dan semua titik cetak:
        cetak kwitansi staf, Detail Pembayaran, cetak borongan kolektor, dan kwitansi PDF di Portal pelanggan. Cetak ulang kwitansi lama ikut memakai pengaturan terbaru — nominal & data pembayarannya tidak berubah.
        Data pelanggan, tanggal dan nominal selalu diambil dari sistem dan tidak bisa diedit di sini.
    </p>
</div>

@if ($errors->any())
    <div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 p-4 text-xs text-rose-700 dark:border-rose-900 dark:bg-slate-800 dark:text-rose-300">
        Pengaturan belum disimpan — periksa isian yang ditandai merah.
    </div>
@endif

<div class="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-6"
     x-data="receiptSettingsEditor({
         previewUrl: @js(route('master.kwitansi.preview')),
         order: @js(array_values($initialOrder)),
         labels: @js($blockLabels),
     })">

    {{-- ============================== FORM ============================== --}}
    <form x-ref="form" action="{{ route('master.kwitansi.update') }}" method="POST" class="space-y-6"
          @input.debounce.500ms="refresh()" @change="refresh()">
        @csrf
        @method('PUT')

        <fieldset @disabled(! $canUpdate) class="space-y-6">

        {{-- ---------- Kertas & huruf ---------- --}}
        <div class="{{ $cardCls }}">
            <h4 class="{{ $titleCls }}">Kertas & Huruf</h4>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div>
                    <label class="{{ $labelCls }}" for="paper_width">Lebar</label>
                    <input id="paper_width" type="number" step="0.01" min="0" name="{{ $name('paper.width') }}" value="{{ $val('paper.width') }}" class="{{ $inputCls }} font-mono" required>
                </div>
                <div>
                    <label class="{{ $labelCls }}" for="paper_height">Tinggi</label>
                    <input id="paper_height" type="number" step="0.01" min="0" name="{{ $name('paper.height') }}" value="{{ $val('paper.height') }}" class="{{ $inputCls }} font-mono" required>
                </div>
                <div>
                    <label class="{{ $labelCls }}" for="paper_unit">Satuan</label>
                    <select id="paper_unit" name="{{ $name('paper.unit') }}" class="{{ $inputCls }}">
                        <option value="in" @selected($val('paper.unit') === 'in')>inci</option>
                        <option value="mm" @selected($val('paper.unit') === 'mm')>mm</option>
                    </select>
                </div>
                <div>
                    <label class="{{ $labelCls }}" for="paper_padding">Margin (mm)</label>
                    <input id="paper_padding" type="number" min="0" max="30" name="{{ $name('paper.padding_mm') }}" value="{{ $val('paper.padding_mm') }}" class="{{ $inputCls }} font-mono" required>
                </div>
            </div>
            @foreach (['paper.width', 'paper.height', 'paper.padding_mm'] as $key)
                @if ($err($key)) <p class="text-[10px] text-rose-500 font-semibold">{{ $err($key) }}</p> @endif
            @endforeach
            <p class="text-[11px] text-slate-400 dark:text-slate-500">Bawaan: kertas NCR 2-ply continuous form ½ part, 9,5 × 5,5 inci. Ukuran ini dipakai saat cetak dan untuk PDF Portal. Cetak borongan kolektor tetap memakai kertas biasa.</p>
            <div class="max-w-xs">
                <label class="{{ $labelCls }}" for="font_family">Jenis Huruf</label>
                <select id="font_family" name="{{ $name('font_family') }}" class="{{ $inputCls }}">
                    @foreach (\App\Services\Receipts\ReceiptLayoutService::FONT_LABELS as $code => $fontLabel)
                        <option value="{{ $code }}" @selected($val('font_family') === $code)>{{ $fontLabel }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- ---------- Urutan blok ---------- --}}
        <div class="{{ $cardCls }}">
            <h4 class="{{ $titleCls }}">Urutan Blok</h4>
            <ol class="space-y-1.5">
                <template x-for="(block, index) in order" :key="block">
                    <li class="flex items-center justify-between gap-3 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 text-sm text-slate-700 dark:text-slate-300">
                        <input type="hidden" name="layout[block_order][]" :value="block">
                        <span><span class="font-mono text-slate-400 mr-2" x-text="index + 1"></span><span x-text="labels[block]"></span></span>
                        <span class="flex gap-1">
                            <button type="button" class="px-2 py-0.5 rounded border border-slate-300 dark:border-slate-600 disabled:opacity-30" :disabled="index === 0" @click="move(index, -1)" title="Naik">↑</button>
                            <button type="button" class="px-2 py-0.5 rounded border border-slate-300 dark:border-slate-600 disabled:opacity-30" :disabled="index === order.length - 1" @click="move(index, 1)" title="Turun">↓</button>
                        </span>
                    </li>
                </template>
            </ol>
            @if ($errors->has('layout.block_order') || $errors->has('layout.block_order.*'))
                <p class="text-[10px] text-rose-500 font-semibold">Urutan blok tidak valid.</p>
            @endif
        </div>

        {{-- Satu checkbox "Tampilkan" — hidden "0" dulu supaya checkbox yang
             tidak dicentang tetap terkirim. --}}
        @php
            $toggle = function (string $key, string $text = 'Tampilkan') use ($name, $on, $checkCls) {
                return '<label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300">'
                    .'<input type="hidden" name="'.e($name($key)).'" value="0">'
                    .'<input type="checkbox" name="'.e($name($key)).'" value="1" class="'.$checkCls.'"'.($on($key) ? ' checked' : '').'>'
                    .e($text).'</label>';
            };
            $fontInput = function (string $key, string $text = 'Ukuran huruf (px)') use ($name, $val, $inputCls, $labelCls) {
                return '<div><label class="'.$labelCls.'">'.e($text).'</label>'
                    .'<input type="number" min="6" max="40" name="'.e($name($key)).'" value="'.e($val($key)).'" class="'.$inputCls.' font-mono" required></div>';
            };
        @endphp

        {{-- ---------- Kop & alamat ---------- --}}
        <div class="{{ $cardCls }}">
            <div class="flex items-center justify-between"><h4 class="{{ $titleCls }}">Kop (Nama Perusahaan)</h4>{!! $toggle('kop.visible') !!}</div>
            <div class="grid grid-cols-1 sm:grid-cols-[1fr_8rem] gap-3">
                <div>
                    <label class="{{ $labelCls }}">Teks Kop</label>
                    <input type="text" maxlength="150" name="{{ $name('kop.text') }}" value="{{ $val('kop.text') }}" class="{{ $inputCls }}">
                    @if ($err('kop.text')) <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $err('kop.text') }}</p> @endif
                </div>
                {!! $fontInput('kop.font_size') !!}
            </div>
        </div>

        <div class="{{ $cardCls }}">
            <div class="flex items-center justify-between"><h4 class="{{ $titleCls }}">Alamat & Kontak</h4>{!! $toggle('alamat.visible') !!}</div>
            <div class="grid grid-cols-1 sm:grid-cols-[1fr_8rem] gap-3">
                <div>
                    <label class="{{ $labelCls }}">Teks (Enter = baris baru)</label>
                    <textarea rows="3" maxlength="500" name="{{ $name('alamat.text') }}" class="{{ $inputCls }}">{{ $val('alamat.text') }}</textarea>
                    @if ($err('alamat.text')) <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $err('alamat.text') }}</p> @endif
                </div>
                {!! $fontInput('alamat.font_size') !!}
            </div>
        </div>

        {{-- ---------- Pelanggan & tanggal ---------- --}}
        <div class="{{ $cardCls }}">
            <div class="flex items-center justify-between"><h4 class="{{ $titleCls }}">Data Pelanggan & Tanggal</h4>{!! $toggle('pelanggan.visible', 'Tampilkan blok') !!}</div>
            <div class="flex flex-wrap gap-x-5 gap-y-2">
                {!! $toggle('pelanggan.show_cid', 'CID') !!}
                {!! $toggle('pelanggan.show_nama', 'Nama pelanggan') !!}
                {!! $toggle('pelanggan.show_alamat', 'Alamat pelanggan') !!}
            </div>
            <div class="grid grid-cols-2 gap-3">
                {!! $fontInput('pelanggan.nama_font_size', 'Huruf nama (px)') !!}
                {!! $fontInput('pelanggan.font_size', 'Huruf CID/alamat (px)') !!}
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1.5">
                    {!! $toggle('pelanggan.show_tanggal', 'Baris tanggal bayar') !!}
                    <input type="text" maxlength="60" name="{{ $name('pelanggan.label_tanggal') }}" value="{{ $val('pelanggan.label_tanggal') }}" class="{{ $inputCls }}" placeholder="Label">
                </div>
                <div class="space-y-1.5">
                    {!! $toggle('pelanggan.show_jatuh_tempo', 'Baris jatuh tempo') !!}
                    <input type="text" maxlength="60" name="{{ $name('pelanggan.label_jatuh_tempo') }}" value="{{ $val('pelanggan.label_jatuh_tempo') }}" class="{{ $inputCls }}" placeholder="Label">
                </div>
            </div>
            <div class="max-w-[10rem]">{!! $fontInput('pelanggan.tanggal_font_size', 'Huruf tanggal (px)') !!}</div>
        </div>

        {{-- ---------- Tabel ---------- --}}
        <div class="{{ $cardCls }}">
            <h4 class="{{ $titleCls }}">Tabel Rincian Pembayaran</h4>
            <p class="text-[11px] text-slate-400 dark:text-slate-500">Kolom Keterangan & Total selalu tampil. Baris Lebih Bayar & Titip Saldo muncul otomatis kalau ada — labelnya saja yang bisa diubah.</p>
            <div class="space-y-2">
                @foreach ($columnNames as $column => $columnName)
                    <div class="grid grid-cols-[7rem_1fr] items-center gap-3">
                        @if (in_array($column, $requiredColumns, true))
                            <span class="text-xs font-semibold text-slate-600 dark:text-slate-300">{{ $columnName }} <span class="text-slate-400">(wajib)</span></span>
                        @else
                            {!! $toggle("tabel.columns.{$column}.visible", $columnName) !!}
                        @endif
                        <input type="text" maxlength="40" name="{{ $name("tabel.columns.{$column}.label") }}" value="{{ $val("tabel.columns.{$column}.label") }}" class="{{ $inputCls }}" required>
                    </div>
                @endforeach
            </div>
            <div class="border-t border-slate-100 dark:border-slate-700/50 pt-3 space-y-2">
                @foreach ($summaryNames as $row => $rowName)
                    <div class="grid grid-cols-[7rem_1fr] items-center gap-3">
                        @if (in_array($row, ['sub_total', 'dp'], true))
                            {!! $toggle("tabel.summary.{$row}.visible", $rowName) !!}
                        @else
                            <span class="text-xs font-semibold text-slate-600 dark:text-slate-300">{{ $rowName }}</span>
                        @endif
                        <input type="text" maxlength="60" name="{{ $name("tabel.summary.{$row}.label") }}" value="{{ $val("tabel.summary.{$row}.label") }}" class="{{ $inputCls }}">
                    </div>
                @endforeach
            </div>
            <div class="grid grid-cols-2 gap-3">
                {!! $fontInput('tabel.font_size', 'Huruf tabel (px)') !!}
                {!! $fontInput('tabel.total_font_size', 'Huruf baris Total (px)') !!}
            </div>
        </div>

        {{-- ---------- Terima kasih ---------- --}}
        <div class="{{ $cardCls }}">
            <div class="flex items-center justify-between"><h4 class="{{ $titleCls }}">Ucapan Terima Kasih</h4>{!! $toggle('terima_kasih.visible') !!}</div>
            <div class="grid grid-cols-1 sm:grid-cols-[1fr_8rem_8rem] gap-3">
                <div>
                    <label class="{{ $labelCls }}">Teks</label>
                    <input type="text" maxlength="150" name="{{ $name('terima_kasih.text') }}" value="{{ $val('terima_kasih.text') }}" class="{{ $inputCls }}">
                    @if ($err('terima_kasih.text')) <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $err('terima_kasih.text') }}</p> @endif
                </div>
                <div>
                    <label class="{{ $labelCls }}">Rata</label>
                    <select name="{{ $name('terima_kasih.align') }}" class="{{ $inputCls }}">
                        @foreach (['left' => 'Kiri', 'center' => 'Tengah', 'right' => 'Kanan'] as $align => $alignName)
                            <option value="{{ $align }}" @selected($val('terima_kasih.align') === $align)>{{ $alignName }}</option>
                        @endforeach
                    </select>
                </div>
                {!! $fontInput('terima_kasih.font_size') !!}
            </div>
        </div>

        {{-- ---------- Perhatian ---------- --}}
        <div class="{{ $cardCls }}">
            <div class="flex items-center justify-between"><h4 class="{{ $titleCls }}">Catatan Perhatian</h4>{!! $toggle('perhatian.visible') !!}</div>
            <div class="grid grid-cols-1 sm:grid-cols-[1fr_8rem] gap-3">
                <div>
                    <label class="{{ $labelCls }}">Judul</label>
                    <input type="text" maxlength="60" name="{{ $name('perhatian.title') }}" value="{{ $val('perhatian.title') }}" class="{{ $inputCls }}">
                </div>
                {!! $fontInput('perhatian.font_size') !!}
            </div>
            <div>
                <label class="{{ $labelCls }}">Poin (satu baris = satu poin, maks. 10)</label>
                <textarea rows="5" maxlength="2000" name="{{ $name('perhatian.items_text') }}" class="{{ $inputCls }}">{{ $perhatianText }}</textarea>
                @if ($err('perhatian.items_text')) <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $err('perhatian.items_text') }}</p> @endif
            </div>
        </div>

        </fieldset>

        @if ($canUpdate)
            <div class="flex justify-end">
                <button type="submit" class="inline-flex items-center justify-center px-6 py-2.5 rounded-md shadow-sm text-sm font-semibold text-white bg-sky-600 dark:bg-sky-500 hover:bg-sky-700 transition-colors cursor-pointer">
                    Simpan Pengaturan
                </button>
            </div>
        @endif
    </form>

    {{-- ============================== PRATINJAU ============================== --}}
    <div class="xl:sticky xl:top-4 self-start space-y-3">
        <div class="{{ $cardCls }}">
            <div class="flex items-center justify-between gap-3">
                <h4 class="{{ $titleCls }}">Pratinjau</h4>
                <span class="text-[11px] text-slate-400" x-show="loading" x-cloak>Memperbarui…</span>
            </div>
            <p class="text-[11px] text-rose-500 font-semibold" x-show="previewError" x-cloak x-text="previewError"></p>
            <div class="overflow-x-auto rounded border border-slate-200 dark:border-slate-700">
                <iframe x-ref="preview" title="Pratinjau kwitansi" class="w-full bg-slate-200 block" style="min-width: 760px; height: 560px;"
                        srcdoc="{{ $initialPreview }}" @load="fitPreview()"></iframe>
            </div>
            <p class="text-[11px] text-slate-400 dark:text-slate-500">Pratinjau belum tersimpan sampai tombol Simpan ditekan. Ukuran di layar bisa sedikit berbeda dari hasil printer — uji cetak satu lembar setelah mengubah ukuran kertas.</p>
        </div>

        @if ($canUpdate)
            <form action="{{ route('master.kwitansi.reset') }}" method="POST"
                  onsubmit="return confirm('Kembalikan semua pengaturan kwitansi ke bawaan? Riwayat tetap tersimpan.')">
                @csrf
                <button type="submit" class="text-xs font-semibold text-rose-600 dark:text-rose-400 hover:underline cursor-pointer">Kembalikan ke bawaan</button>
            </form>
        @endif
    </div>
</div>

{{-- ============================== RIWAYAT ============================== --}}
<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-700/50">
        <h3 class="{{ $titleCls }}">Riwayat Perubahan</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[420px]">
            <thead>
                <tr class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 border-b border-slate-100 dark:border-slate-700/50">
                    <th class="text-left px-6 py-3">Waktu</th>
                    <th class="text-left px-6 py-3">Kertas</th>
                    <th class="text-left px-6 py-3">Diubah Oleh</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                @forelse ($history as $index => $setting)
                    <tr>
                        <td class="px-6 py-3 text-slate-700 dark:text-slate-300">
                            {{ $setting->created_at?->translatedFormat('d M Y H:i') }}
                            @if ($history->onFirstPage() && $index === 0)
                                <span class="ml-2 px-1.5 py-0.5 rounded text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-400 dark:border-emerald-800">Berlaku</span>
                            @endif
                        </td>
                        <td class="px-6 py-3 font-mono text-slate-700 dark:text-slate-300">
                            {{ data_get($setting->layout, 'paper.width') }} × {{ data_get($setting->layout, 'paper.height') }} {{ data_get($setting->layout, 'paper.unit') }}
                        </td>
                        <td class="px-6 py-3 text-slate-600 dark:text-slate-400">{{ $setting->creator?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-6 py-6 text-center text-xs text-slate-400 dark:text-slate-500">Belum pernah diubah — kwitansi memakai tampilan bawaan.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($history->hasPages())
        <div class="px-6 py-4 border-t border-slate-100 dark:border-slate-700/50">{{ $history->links() }}</div>
    @endif
</div>

<script>
    // Editor Pengaturan Kwitansi (ADHOC-335). URL pratinjau datang dari
    // route() di server (aturan PostTargetRenderedServerSideTest) — klien
    // tidak merakit path sendiri.
    function receiptSettingsEditor({ previewUrl, order, labels }) {
        return {
            order,
            labels,
            loading: false,
            previewError: '',
            requestId: 0,

            move(index, step) {
                const target = index + step;
                if (target < 0 || target >= this.order.length) {
                    return;
                }
                const next = [...this.order];
                [next[index], next[target]] = [next[target], next[index]];
                this.order = next;
                this.$nextTick(() => this.refresh());
            },

            async refresh() {
                const form = this.$refs.form;
                const body = new FormData(form);
                // Form utama memakai @method('PUT'); pratinjau adalah route POST
                // terpisah — _method harus dibuang supaya tidak di-spoof jadi PUT.
                body.delete('_method');

                const id = ++this.requestId;
                this.loading = true;
                try {
                    const response = await fetch(previewUrl, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body,
                    });
                    if (id !== this.requestId) {
                        return;
                    }
                    if (response.status === 422) {
                        const data = await response.json();
                        this.previewError = Object.values(data.errors ?? {}).flat()[0] ?? 'Isian belum valid.';
                        return;
                    }
                    if (! response.ok) {
                        this.previewError = 'Pratinjau gagal dimuat (' + response.status + ').';
                        return;
                    }
                    this.previewError = '';
                    this.$refs.preview.srcdoc = await response.text();
                } catch (error) {
                    if (id === this.requestId) {
                        this.previewError = 'Pratinjau gagal dimuat — periksa koneksi.';
                    }
                } finally {
                    if (id === this.requestId) {
                        this.loading = false;
                    }
                }
            },

            fitPreview() {
                const frame = this.$refs.preview;
                const height = frame.contentDocument?.documentElement?.scrollHeight;
                if (height) {
                    frame.style.height = (height + 8) + 'px';
                }
            },
        };
    }
</script>
@endsection
