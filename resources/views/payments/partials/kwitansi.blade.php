{{--
    Isi lembar kwitansi — SATU markup dipakai oleh `payments/receipt.blade.php`
    (halaman cetak berdiri sendiri, + PDF Portal), `payments/show.blade.php`
    (blok print-only di Detail Pembayaran), `collector-worksheet/receipt-print`
    dan pratinjau Pengaturan Kwitansi. ADHOC-94: sebelumnya halaman-halaman
    itu menyalin markup nyaris identik secara manual — begitu satu diubah,
    yang lain diam-diam menyimpang. Sekarang cuma satu sumber; ubah di sini,
    semuanya ikut.

    Butuh `$kwitansi` (ReceiptPresenter::for()) di scope pemanggil = ISI.
    BENTUK (teks tetap, label, tampil/sembunyi, urutan blok, ukuran huruf)
    datang dari `$kwitansiLayout` (ADHOC-335). Pemanggil biasa tidak perlu
    mengirimnya — diambil dari `ReceiptLayoutService::current()`. Pratinjau
    di halaman pengaturan mengirim layout yang BELUM disimpan.

    Semua teks dari pengaturan dicetak lewat `{{ }}` (ter-escape) — jangan
    diganti `{!! !!}`: kwitansi tampil di Portal pelanggan, teks pengaturan
    adalah input pengguna. Angka (ukuran huruf) sudah dipaksa integer oleh
    service, jadi aman ditaruh di CSS.

    CSS-nya sengaja SELF-CONTAINED (class di-prefix `kw-`) supaya aman ditempel
    di halaman apa pun tanpa bentrok/tertimpa gaya tuan rumah.
--}}
@php
    $kwLayout = $kwitansiLayout ?? app(\App\Services\Receipts\ReceiptLayoutService::class)->current();
    $kwColumns = \App\Services\Receipts\ReceiptLayoutService::visibleColumns($kwLayout);
    // Baris ringkasan cuma 2 sel (label + nilai) sejajar 2 kolom terakhir;
    // sisanya jadi sel kosong tanpa border. Kolom bisa disembunyikan, jadi
    // lebarnya dihitung dari kolom yang tampil.
    $kwSummaryBlank = max(count($kwColumns) - 2, 0);
    $kwColumnWidths = ['no' => 5, 'keterangan' => 35, 'paket' => 20, 'harga' => 20, 'total' => 20];
    $kwSummary = $kwLayout['tabel']['summary'];
@endphp
<style>
    .kw-sheet {
        font-family: {!! \App\Services\Receipts\ReceiptLayoutService::fontStack($kwLayout) !!};
        font-size: 13px;
        line-height: 1.25;
        color: #000000;
    }

    .kw-sheet .kw-header-row {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 8px;
    }

    .kw-sheet .kw-header-row > tbody > tr > td {
        vertical-align: top;
        padding: 0;
    }

    .kw-sheet .kw-header-row .kw-header-data {
        width: 55%;
    }

    .kw-sheet .kw-header-row .kw-header-date {
        width: 45%;
        text-align: right;
    }

    .kw-sheet .kw-date-table {
        margin-left: auto;
        border-collapse: collapse;
        /* Kertas fisik cuma 5,5in lebar (NCR staf & PDF Portal disamakan
           2026-09-26) — 13px bikin "Tgl. Jatuh tempo :" patah di tengah
           label. Diperkecil + nowrap biar selalu satu baris. */
        font-size: {{ $kwLayout['pelanggan']['tanggal_font_size'] }}px;
    }

    .kw-sheet .kw-date-table td {
        padding: 2px 0 2px 8px;
        text-align: left;
        white-space: nowrap;
    }

    .kw-sheet .kw-company-name {
        font-weight: bold;
        font-size: {{ $kwLayout['kop']['font_size'] }}px;
        margin-bottom: 2px;
    }

    .kw-sheet .kw-company-info {
        font-size: {{ $kwLayout['alamat']['font_size'] }}px;
        margin-bottom: 8px;
    }

    .kw-sheet .kw-doc-number {
        font-size: {{ $kwLayout['pelanggan']['font_size'] }}px;
        margin-bottom: 6px;
    }

    .kw-sheet .kw-customer-name {
        font-size: {{ $kwLayout['pelanggan']['nama_font_size'] }}px;
        font-weight: bold;
        margin-bottom: 2px;
    }

    .kw-sheet .kw-customer-address {
        font-size: {{ $kwLayout['pelanggan']['font_size'] }}px;
        margin-bottom: 8px;
    }

    .kw-sheet .kw-invoice-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 0;
        font-size: {{ $kwLayout['tabel']['font_size'] }}px;
    }

    .kw-sheet .kw-invoice-table th,
    .kw-sheet .kw-invoice-table td {
        border: 1px solid #000000;
        padding: 3px 5px;
        text-align: left;
    }

    .kw-sheet .kw-invoice-table th {
        font-weight: bold;
        text-align: center;
    }

    .kw-sheet .kw-align-center {
        text-align: center;
    }

    .kw-sheet .kw-align-right {
        text-align: right;
    }

    /* Label & nominal di kolom sempit (Harga/Total/label ringkasan) —
       tanpa ini, "Rp 4.900.000"/"Lebih Bayar"/"Titip Saldo" patah jadi 2
       baris di kertas 5,5in (feedback 2026-09-26). */
    .kw-sheet .kw-nowrap {
        white-space: nowrap;
    }

    /* Baris Sub Total/DP/Total — cuma 2 kolom (sejajar 2 kolom terakhir),
       kolom di kirinya kosong TANPA border sama sekali (bukan cuma tanpa
       isi). */
    .kw-sheet .kw-summary-blank {
        border: none !important;
    }

    .kw-sheet .kw-total-row {
        font-weight: bold;
        font-size: {{ $kwLayout['tabel']['total_font_size'] }}px;
    }

    .kw-sheet .kw-thank-you {
        margin-top: 6px;
        text-align: {{ $kwLayout['terima_kasih']['align'] }};
        font-size: {{ $kwLayout['terima_kasih']['font_size'] }}px;
        padding-right: 8px;
    }

    .kw-sheet .kw-notes-section {
        margin-top: 4px;
        font-size: {{ $kwLayout['perhatian']['font_size'] }}px;
        line-height: 1.25;
    }

    .kw-sheet .kw-notes-title {
        margin-bottom: 5px;
    }

    .kw-sheet .kw-notes-list {
        margin: 0;
        padding-left: 18px;
    }
</style>

<div class="kw-sheet">
    @foreach ($kwLayout['block_order'] as $kwBlock)
        @if ($kwBlock === 'kop' && $kwLayout['kop']['visible'])
            {{-- ===================================== KOP ===================================== --}}
            <div class="kw-company-name">{{ $kwLayout['kop']['text'] }}</div>

        @elseif ($kwBlock === 'alamat' && $kwLayout['alamat']['visible'])
            {{-- Baris baru di pengaturan = <br>. e() dulu, baru nl2br — teks
                 pengaturan tetap ter-escape. --}}
            <div class="kw-company-info">{!! nl2br(e($kwLayout['alamat']['text'])) !!}</div>

        @elseif ($kwBlock === 'pelanggan' && $kwLayout['pelanggan']['visible'])
            {{-- Data diri (kiri) sejajar dengan Tanggal/Jatuh Tempo (kanan) — pakai
                 baris tabel, bukan float, biar dua kolom mulai di baris yang sama. --}}
            <table class="kw-header-row">
                <tr>
                    <td class="kw-header-data">
                        @if ($kwLayout['pelanggan']['show_cid'])
                            <div class="kw-doc-number">{{ $kwitansi['pelanggan']['cid'] }}</div>
                        @endif
                        @if ($kwLayout['pelanggan']['show_nama'])
                            <div class="kw-customer-name">{{ $kwitansi['pelanggan']['nama'] }}</div>
                        @endif
                        @if ($kwLayout['pelanggan']['show_alamat'])
                            <div class="kw-customer-address">{{ $kwitansi['pelanggan']['alamat'] }}</div>
                        @endif
                    </td>
                    <td class="kw-header-date">
                        <table class="kw-date-table">
                            @if ($kwLayout['pelanggan']['show_tanggal'])
                                <tr>
                                    <td>{{ $kwLayout['pelanggan']['label_tanggal'] }}</td>
                                    <td>{{ $kwitansi['tanggal_bayar'] }}</td>
                                </tr>
                            @endif
                            @if ($kwLayout['pelanggan']['show_jatuh_tempo'])
                                <tr>
                                    <td>{{ $kwLayout['pelanggan']['label_jatuh_tempo'] }}</td>
                                    <td>{{ $kwitansi['jatuh_tempo'] }}</td>
                                </tr>
                            @endif
                        </table>
                    </td>
                </tr>
            </table>

        @elseif ($kwBlock === 'tabel')
            {{-- ================= RINCIAN PEMBAYARAN =================
                 Tabel tidak bisa disembunyikan utuh — tanpa nominal, kertas
                 ini bukan kwitansi. Kolom Keterangan & Total juga wajib
                 (ReceiptLayoutService::REQUIRED_COLUMNS). --}}
            <table class="kw-invoice-table">
                <thead>
                    <tr>
                        @foreach ($kwColumns as $kwColumn)
                            <th style="width: {{ $kwColumnWidths[$kwColumn] }}%;">{{ $kwLayout['tabel']['columns'][$kwColumn]['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        @foreach ($kwColumns as $kwColumn)
                            @switch($kwColumn)
                                @case('no')
                                    <td class="kw-align-center">1</td>
                                    @break
                                @case('keterangan')
                                    <td>{{ $kwitansi['keterangan_item'] }}</td>
                                    @break
                                @case('paket')
                                    <td class="kw-align-center">{{ $kwitansi['invoice']['paket'] }}</td>
                                    @break
                                @default
                                    <td class="kw-align-right kw-nowrap">{{ $kwitansi['dibayar'] }}</td>
                            @endswitch
                        @endforeach
                    </tr>

                    {{-- Rincian total menyatu di tabel yang sama (bukan tabel
                         terpisah) supaya border-nya konsisten 1px, bukan dua
                         border numpuk jadi kelihatan tebal (feedback 2026-09-23). --}}
                    @php
                        $kwSummaryRows = [];
                        // Diskon (ADHOC-351) — kalau tampil, Sub Total jadi
                        // BRUTO (harga_tagihan) supaya Sub Total − Diskon =
                        // Total persis; diskon 0/cicilan belum lunas →
                        // $kwitansi['diskon'] null, Sub Total tetap seperti
                        // sebelumnya (nominal dibayar) — kwitansi identik,
                        // test regresi.
                        if ($kwSummary['sub_total']['visible']) {
                            $kwSummaryRows[] = [$kwSummary['sub_total']['label'], $kwitansi['diskon'] ? $kwitansi['harga_tagihan'] : $kwitansi['dibayar'], false];
                        }
                        if ($kwitansi['diskon']) {
                            $kwSummaryRows[] = [$kwSummary['diskon']['label'], $kwitansi['diskon'], false];
                        }
                        if ($kwSummary['dp']['visible']) {
                            $kwSummaryRows[] = [$kwSummary['dp']['label'], $kwitansi['invoice']['ada'] ? $kwitansi['invoice']['sisa'] : '-', false];
                        }
                        if ($kwitansi['lebih_bayar']) {
                            $kwSummaryRows[] = [$kwSummary['lebih_bayar']['label'], $kwitansi['lebih_bayar'], false];
                        }
                        // Titip Saldo (ADHOC-92) — cuma muncul untuk kredit sumber
                        // bayar_di_muka (overpay invoice AWAL), beda dari "Lebih Bayar".
                        if ($kwitansi['titip_saldo']) {
                            $kwSummaryRows[] = [$kwSummary['titip_saldo']['label'], $kwitansi['titip_saldo'], false];
                        }
                        $kwSummaryRows[] = [$kwSummary['total']['label'], $kwitansi['dibayar'], true];
                    @endphp
                    @foreach ($kwSummaryRows as [$kwLabel, $kwValue, $kwIsTotal])
                        <tr @class(['kw-total-row' => $kwIsTotal])>
                            @if ($kwSummaryBlank > 0)
                                <td class="kw-summary-blank" colspan="{{ $kwSummaryBlank }}"></td>
                            @endif
                            <td class="kw-nowrap">{{ $kwLabel }}</td>
                            <td class="kw-align-right kw-nowrap">{{ $kwValue }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

        @elseif ($kwBlock === 'terima_kasih' && $kwLayout['terima_kasih']['visible'])
            <div class="kw-thank-you">{{ $kwLayout['terima_kasih']['text'] }}</div>

        @elseif ($kwBlock === 'perhatian' && $kwLayout['perhatian']['visible'] && $kwLayout['perhatian']['items'] !== [])
            {{-- ===================================== FOOTER ===================================== --}}
            <div class="kw-notes-section">
                @if ($kwLayout['perhatian']['title'] !== '')
                    <div class="kw-notes-title">{{ $kwLayout['perhatian']['title'] }}</div>
                @endif
                <ol class="kw-notes-list">
                    @foreach ($kwLayout['perhatian']['items'] as $kwItem)
                        <li>{{ $kwItem }}</li>
                    @endforeach
                </ol>
            </div>
        @endif
    @endforeach
</div>
