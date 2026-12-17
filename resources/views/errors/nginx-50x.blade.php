{{--
    SUMBER untuk public/errors/50x.html — halaman 502/504 yang dilayani
    nginx (error_page di docker/nginx/*.conf) saat PHP-FPM mati/timeout.
    Saat itu Laravel tidak berjalan, jadi nginx hanya bisa mengirim file
    statis; view ini dirender SEKALI menjadi HTML polos.

    Setelah mengubah view ini atau errors/layout, buat ulang file statisnya:
        php artisan tinker --execute 'file_put_contents(public_path("errors/50x.html"), view("errors.nginx-50x")->render());'
    HalamanErrorKustomTest gagal kalau file statis tertinggal dari view ini.

    Larangan: jangan pakai route()/url()/asset()/auth()/now() di sini —
    hasilnya membeku ke host & waktu saat dirender, bukan saat dilihat.
--}}
@extends('errors.layout')

@section('title', 'Server tidak merespons')
@section('http', 'HTTP 502 / 504')
@section('code', '502')
@section('code_color', '#C2410C')
@section('code_label', 'Bad Gateway')
@section('year', '2026')

@section('content')
    <span class="err-chip" style="background:#FFF7ED;border-color:#FED7AA;color:#9A3412">
        <span class="err-chip-dot" style="background:#F97316"></span>Server tidak merespons
    </span>
    <h1 class="err-title">Sistem belum dapat dijangkau</h1>
    <p class="err-lead">Server aplikasi tidak memberikan jawaban tepat waktu. Biasanya ini hanya berlangsung sebentar, misalnya saat sistem sedang dimulai ulang atau beban sedang tinggi.</p>

    <div class="err-steps">
        <span class="err-eyebrow">Yang bisa Anda lakukan</span>
        <div class="err-step">
            <span class="err-step-num">1</span>
            <span class="err-step-text">Tunggu kurang lebih satu menit, lalu muat ulang halaman.</span>
        </div>
        <div class="err-step">
            <span class="err-step-num">2</span>
            <span class="err-step-text">Bila setelah lima menit masih muncul, kabari admin. Sertakan jam kejadian dan halaman yang sedang dibuka.</span>
        </div>
    </div>

    <div class="err-actions">
        <a href="" class="err-btn err-btn-primary" onclick="window.location.reload(); return false;">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>Muat ulang halaman
        </a>
    </div>

    <span class="err-small">Halaman ini berdiri sendiri di server web, sehingga tetap tampil meskipun aplikasi sedang tidak berjalan.</span>
@endsection

@section('illustration')
    <svg class="err-illustration" role="img" aria-label="Ilustrasi kabel jaringan yang terlepas antara gerbang dan server" viewBox="0 0 400 260">
        <rect x="30" y="96" width="92" height="68" rx="16" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <circle cx="56" cy="130" r="5" fill="#10B981"/>
        <line x1="72" y1="130" x2="104" y2="130" stroke="#CBD5E1" stroke-width="3" stroke-linecap="round"/>
        <rect x="278" y="96" width="92" height="68" rx="16" fill="#FFF7ED" stroke="#F97316" stroke-width="2.5"/>
        <circle cx="304" cy="130" r="5" fill="#F97316" style="animation:err-pulse 1.4s ease-in-out infinite"/>
        <line x1="320" y1="130" x2="352" y2="130" stroke="#FED7AA" stroke-width="3" stroke-linecap="round"/>
        <path d="M122 130 H 168" stroke="#94A3B8" stroke-width="4" stroke-linecap="round"/>
        <rect x="166" y="118" width="22" height="24" rx="5" fill="#64748B"/>
        <line x1="188" y1="124" x2="196" y2="124" stroke="#64748B" stroke-width="3" stroke-linecap="round"/>
        <line x1="188" y1="136" x2="196" y2="136" stroke="#64748B" stroke-width="3" stroke-linecap="round"/>
        <path d="M278 130 H 236" stroke="#F97316" stroke-width="4" stroke-linecap="round"/>
        <rect x="216" y="118" width="22" height="24" rx="5" fill="#C2410C"/>
        <g stroke="#F97316" stroke-width="2.5" stroke-linecap="round">
            <line x1="206" y1="100" x2="206" y2="88"/>
            <line x1="194" y1="104" x2="188" y2="94"/>
            <line x1="218" y1="104" x2="224" y2="94"/>
        </g>
        <text x="76" y="190" text-anchor="middle" font-family="Inter, sans-serif" font-size="12" fill="#64748B">Gerbang web</text>
        <text x="324" y="190" text-anchor="middle" font-family="Inter, sans-serif" font-size="12" fill="#64748B">Aplikasi</text>
    </svg>
@endsection
