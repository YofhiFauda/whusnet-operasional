@extends('errors.layout')

{{-- Kolom cari & tautan cepat dihapus atas revisi rancangan user 2026-12-17. --}}

@section('title', 'Halaman tidak ditemukan')
@section('http', 'HTTP 404')
@section('code', '404')
@section('code_color', '#0369A1')
@section('code_label', 'Not Found')

@section('content')
    <span class="err-chip" style="background:#F0F9FF;border-color:#BAE6FD;color:#075985">
        <span class="err-chip-dot" style="background:#0EA5E9"></span>Tidak ditemukan
    </span>
    <h1 class="err-title">Halaman yang Anda tuju tidak tersedia</h1>
    <p class="err-lead">Tautannya mungkin sudah berubah, datanya sudah tidak ada, atau alamatnya kurang tepat. Bila Anda membuka pelanggan, tiket, atau task dari tautan lama, coba temukan kembali lewat pencarian.</p>

    <div class="err-actions">
        <a href="{{ url('/') }}" class="err-btn err-btn-primary">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/></svg>Kembali ke Dashboard
        </a>
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="err-btn err-btn-secondary">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>Halaman sebelumnya
        </a>
    </div>
@endsection

@section('illustration')
    <svg class="err-illustration" role="img" aria-label="Ilustrasi rute jaringan yang berakhir di titik kosong" viewBox="0 0 400 260">
        <g stroke="#CBD5E1" stroke-width="2">
            <line x1="60" y1="70" x2="150" y2="130"/>
            <line x1="60" y1="200" x2="150" y2="130"/>
            <line x1="150" y1="130" x2="240" y2="60"/>
        </g>
        <path d="M150 130 C 210 150, 250 210, 320 190" fill="none" stroke="#0EA5E9" stroke-width="2.5" stroke-dasharray="6 6"/>
        <circle cx="60" cy="70" r="14" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <circle cx="60" cy="200" r="14" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <circle cx="240" cy="60" r="14" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <circle cx="150" cy="130" r="22" fill="#F0F9FF" stroke="#0EA5E9" stroke-width="2.5"/>
        <circle cx="150" cy="130" r="7" fill="#0369A1"/>
        <circle cx="320" cy="190" r="34" fill="#FFFFFF" stroke="#7DD3FC" stroke-width="2.5" stroke-dasharray="5 6"/>
        <path d="M309 180a11 11 0 1 1 15 10c-3 1.5-4 3-4 6" fill="none" stroke="#0369A1" stroke-width="4" stroke-linecap="round"/>
        <circle cx="320" cy="205" r="3" fill="#0369A1"/>
        <circle cx="250" cy="182" r="5" fill="#0EA5E9" style="animation:err-pulse 1.6s ease-in-out infinite"/>
        <text x="320" y="246" text-anchor="middle" font-family="Inter, sans-serif" font-size="12" fill="#64748B">Tujuan tidak ada</text>
    </svg>
@endsection
