@extends('errors.layout')

@php
    // 419 hampir selalu datang dari POST (token CSRF basi). Memuat ulang URL
    // saat ini = GET ke endpoint POST → 405. Jadi "Muat ulang" diarahkan ke
    // halaman asal formulir (Referer), bukan ke URL request ini.
    $halamanAsal = url()->previous();
    if ($halamanAsal === url()->current()) {
        $halamanAsal = url('/');
    }
@endphp

@section('title', 'Sesi berakhir')
@section('http', 'HTTP 419')
@section('code', '419')
@section('code_color', '#6D28D9')
@section('code_label', 'Page Expired')

@section('content')
    <span class="err-chip" style="background:#F5F3FF;border-color:#DDD6FE;color:#5B21B6">
        <span class="err-chip-dot" style="background:#8B5CF6"></span>Sesi berakhir
    </span>
    <h1 class="err-title">Sesi Anda sudah berakhir</h1>
    <p class="err-lead">Halaman ini terlalu lama terbuka, sehingga demi keamanan data yang Anda kirim belum bisa kami terima. Muat ulang halaman terlebih dahulu, lalu kirim kembali.</p>

    <div class="err-warn">
        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#B45309" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>
        <span><strong>Isian terakhir belum tersimpan.</strong> Bila Anda baru saja mengisi formulir panjang, salin dulu catatan penting sebelum memuat ulang. Foto yang sudah dipilih perlu dipilih ulang.</span>
    </div>

    <div class="err-actions" style="padding-top:4px">
        <a href="{{ $halamanAsal }}" class="err-btn err-btn-primary">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>Muat ulang halaman
        </a>
        <a href="{{ route('login') }}" class="err-btn err-btn-secondary">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5"/><path d="M15 12H3"/></svg>Masuk kembali
        </a>
    </div>

    <div class="err-steps err-hide-sm" style="gap:6px">
        <span class="err-eyebrow">Agar tidak terulang</span>
        <span class="err-note" style="font-size:15px">Kirim formulir tidak lama setelah dibuka. Bila halaman sudah ditinggal beberapa jam, muat ulang dulu sebelum mulai mengisi.</span>
    </div>
@endsection

@section('illustration')
    <svg class="err-illustration" role="img" aria-label="Ilustrasi jam dengan sambungan sesi yang terputus" viewBox="0 0 400 260">
        <line x1="60" y1="130" x2="134" y2="130" stroke="#CBD5E1" stroke-width="2"/>
        <line x1="266" y1="130" x2="340" y2="130" stroke="#C4B5FD" stroke-width="2.5" stroke-dasharray="6 6"/>
        <circle cx="60" cy="130" r="16" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <rect x="326" y="112" width="36" height="36" rx="10" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <circle cx="200" cy="130" r="66" fill="#F5F3FF" stroke="#8B5CF6" stroke-width="2.5"/>
        <circle cx="200" cy="130" r="50" fill="#FFFFFF" stroke="#DDD6FE" stroke-width="2"/>
        <g stroke="#A78BFA" stroke-width="3" stroke-linecap="round">
            <line x1="200" y1="86" x2="200" y2="93"/>
            <line x1="244" y1="130" x2="237" y2="130"/>
            <line x1="200" y1="174" x2="200" y2="167"/>
            <line x1="156" y1="130" x2="163" y2="130"/>
        </g>
        <path d="M200 130V104" stroke="#6D28D9" stroke-width="5" stroke-linecap="round"/>
        <path d="M200 130l20 12" stroke="#6D28D9" stroke-width="5" stroke-linecap="round"/>
        <circle cx="200" cy="130" r="6" fill="#6D28D9"/>
        <circle cx="300" cy="130" r="5" fill="#8B5CF6" style="animation:err-pulse 1.6s ease-in-out infinite"/>
        <text x="60" y="176" text-anchor="middle" font-family="Inter, sans-serif" font-size="12" fill="#64748B">Anda</text>
        <text x="344" y="176" text-anchor="middle" font-family="Inter, sans-serif" font-size="12" fill="#64748B">Server</text>
    </svg>
@endsection
