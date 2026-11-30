{{--
    Pratinjau Pengaturan Kwitansi (ADHOC-335) — dirender ke `<iframe srcdoc>`
    di halaman pengaturan. Memakai partial `payments.partials.kwitansi` YANG
    SAMA dengan semua cetakan asli; bedanya cuma `$kwitansiLayout` berisi
    layout yang belum disimpan dan `$kwitansi` berisi data contoh.

    Lembar digambar seukuran kertas sebenarnya (inci/mm CSS) dengan bingkai
    putus-putus, supaya isi yang kepanjangan langsung kelihatan melewati
    batas kertas — itu tujuan utama pratinjau di kertas NCR yang sempit.
--}}
@php
    $kwPaper = $kwitansiLayout['paper'];
    $kwNumber = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Pratinjau Kwitansi</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 16px; background: #e2e8f0; font-family: Arial, Helvetica, sans-serif; }
        .kw-preview-paper {
            width: {{ $kwNumber($kwPaper['width']) }}{{ $kwPaper['unit'] }};
            height: {{ $kwNumber($kwPaper['height']) }}{{ $kwPaper['unit'] }};
            padding: {{ (int) $kwPaper['padding_mm'] }}mm;
            margin: 0 auto;
            background: #ffffff;
            outline: 1px dashed #64748b;
            box-shadow: 0 1px 4px rgba(15, 23, 42, .15);
            overflow: visible;
            position: relative;
        }
        .kw-preview-caption { text-align: center; font-size: 11px; color: #475569; margin-top: 8px; }
    </style>
</head>
<body>
    <div class="kw-preview-paper">
        @include('payments.partials.kwitansi')
    </div>
    <div class="kw-preview-caption">
        Kertas {{ $kwNumber($kwPaper['width']) }} × {{ $kwNumber($kwPaper['height']) }} {{ $kwPaper['unit'] }} — garis putus-putus = batas kertas. Data di atas hanya contoh.
    </div>
</body>
</html>
