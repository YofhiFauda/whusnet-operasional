@extends('errors.layout')

@php
    // Perkiraan selesai diambil dari `php artisan down --retry=<detik>`:
    // waktu mulai = mtime file storage/framework/down (ditulis sekali saat
    // `down`), + retry. Sengaja TIDAK memakai header Retry-After per request —
    // nilainya relatif terhadap request, sehingga "perkiraan selesai" akan
    // terus mundur setiap halaman dimuat ulang. Tanpa --retry (atau driver
    // maintenance bukan file) → "Secepatnya", bukan jam karangan.
    $perkiraanSelesai = null;

    try {
        $fileDown = storage_path('framework/down');
        $dataDown = app()->maintenanceMode()->active() ? app()->maintenanceMode()->data() : [];
        $retry = (int) ($dataDown['retry'] ?? 0);

        if ($retry > 0 && is_file($fileDown)) {
            $perkiraanSelesai = \Illuminate\Support\Carbon::createFromTimestamp(filemtime($fileDown) + $retry)
                ->setTimezone(config('app.timezone'))
                ->format('H:i');
        }
    } catch (\Throwable) {
        $perkiraanSelesai = null;
    }
@endphp

@section('title', 'Pemeliharaan sistem')
@section('http', 'HTTP 503')
@section('code', '503')
@section('code_color', '#0F766E')
@section('code_label', 'Maintenance')
@section('footer_note', 'Terima kasih atas pengertian Anda.')

@section('head')
    {{-- Periksa ulang otomatis tiap 30 detik; begitu `artisan up`, reload
         berikutnya langsung membuka halaman yang dituju. --}}
    <meta http-equiv="refresh" content="30">
@endsection

@section('content')
    <span class="err-chip" style="background:#F0FDFA;border-color:#99F6E4;color:#115E59">
        <span class="err-chip-dot" style="background:#14B8A6"></span>Pemeliharaan sistem
    </span>
    <h1 class="err-title">Sistem sedang dalam pemeliharaan</h1>
    <p class="err-lead">Kami sedang melakukan pemeliharaan untuk meningkatkan stabilitas dan kinerja layanan. Selama proses berlangsung, sistem tidak dapat diakses untuk sementara. Seluruh data Anda tetap aman.</p>

    <div class="err-box err-eta">
        <div class="err-eta-row">
            <span>Perkiraan selesai</span>
            <span>{{ $perkiraanSelesai ? "Pukul {$perkiraanSelesai} WIB" : 'Secepatnya' }}</span>
        </div>
        {{-- Bilah bergerak (indeterminate), bukan persen: sistem tidak tahu
             progres pemeliharaan, jadi angka persen akan menjadi klaim palsu. --}}
        <div class="err-bar" role="presentation"><div></div></div>
        <span class="err-small">Halaman ini memeriksa status secara otomatis setiap 30 detik dan akan terbuka kembali setelah pemeliharaan selesai.</span>
    </div>

    <div class="err-actions">
        <a href="{{ url()->current() }}" class="err-btn err-btn-primary">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>Periksa sekarang
        </a>
    </div>

    <span class="err-note">Untuk pekerjaan lapangan yang mendesak, catat terlebih dahulu secara manual dan masukkan ke sistem setelah pemeliharaan selesai.</span>
@endsection

@section('illustration')
    <svg class="err-illustration" role="img" aria-label="Ilustrasi roda gigi pada server yang sedang diperbarui" viewBox="0 0 400 260">
        <line x1="50" y1="200" x2="130" y2="200" stroke="#CBD5E1" stroke-width="2"/>
        <line x1="270" y1="200" x2="350" y2="200" stroke="#CBD5E1" stroke-width="2"/>
        <circle cx="50" cy="200" r="14" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <circle cx="350" cy="200" r="14" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <rect x="130" y="170" width="140" height="60" rx="16" fill="#F0FDFA" stroke="#14B8A6" stroke-width="2.5"/>
        <circle cx="152" cy="200" r="5" fill="#14B8A6"/>
        <line x1="170" y1="200" x2="248" y2="200" stroke="#99F6E4" stroke-width="3" stroke-linecap="round"/>
        <g style="transform-origin:200px 92px;animation:err-spin 8s linear infinite">
            <circle cx="200" cy="92" r="46" fill="none" stroke="#0F766E" stroke-width="16" stroke-dasharray="14 10.08"/>
            <circle cx="200" cy="92" r="36" fill="#FFFFFF" stroke="#0F766E" stroke-width="5"/>
            <circle cx="200" cy="92" r="12" fill="#14B8A6"/>
        </g>
        <g style="transform-origin:280px 52px;animation:err-spin 6s linear infinite reverse">
            <circle cx="280" cy="52" r="22" fill="none" stroke="#5EEAD4" stroke-width="10" stroke-dasharray="8 5.82"/>
            <circle cx="280" cy="52" r="16" fill="#FFFFFF" stroke="#5EEAD4" stroke-width="4"/>
        </g>
        <line x1="200" y1="140" x2="200" y2="170" stroke="#CBD5E1" stroke-width="2" stroke-dasharray="4 4"/>
    </svg>
@endsection
