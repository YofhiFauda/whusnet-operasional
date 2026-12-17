@extends('errors.layout')

@php
    // Pesan bawaan Laravel/middleware berbahasa Inggris & tidak menambah
    // informasi — disembunyikan. Pesan abort(403, '…') yang ditulis khusus
    // (mis. "Anda tidak memiliki akses ke Gudang X.") tetap ditampilkan
    // karena menjelaskan alasan yang tidak bisa ditebak dari judul umum.
    $pesanBawaan = ['', 'Forbidden', 'Unauthorized action.', 'Unauthorized.', 'This action is unauthorized.'];
    $keterangan = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $keterangan = in_array($keterangan, $pesanBawaan, true) ? '' : $keterangan;

    // auth()->user() sudah termuat oleh middleware auth sebelum 403 terjadi;
    // relasi role cukup satu query ringan. Tamu (403 tanpa login) → kotak
    // identitas tidak tampil.
    $pengguna = auth()->user();
@endphp

@section('title', 'Akses terbatas')
@section('http', 'HTTP 403')
@section('code', '403')
@section('code_color', '#B45309')
@section('code_label', 'Forbidden')

@section('content')
    <span class="err-chip" style="background:#FFFBEB;border-color:#FDE68A;color:#92400E">
        <span class="err-chip-dot" style="background:#F59E0B"></span>Akses terbatas
    </span>
    <h1 class="err-title">Halaman ini belum bisa Anda buka</h1>
    <p class="err-lead">Akun Anda belum memiliki izin untuk membuka halaman ini. Hak akses di Whusnet diatur menurut peran dan wilayah kerja, jadi ini bukan kerusakan sistem, hanya izin yang belum diberikan.</p>

    <div class="err-steps">
        <span class="err-eyebrow">Yang bisa Anda lakukan</span>
        <div class="err-step">
            <span class="err-step-num">1</span>
            <span class="err-step-text">Pastikan Anda masuk dengan akun yang tepat, terutama bila perangkat ini dipakai bergantian.</span>
        </div>
        <div class="err-step">
            <span class="err-step-num">2</span>
            <span class="err-step-text">Bila halaman ini memang bagian dari tugas Anda, minta admin menambahkan izinnya pada pengaturan peran.</span>
        </div>
    </div>

    <div class="err-actions" style="padding-top:8px">
        <a href="{{ url('/') }}" class="err-btn err-btn-primary">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/></svg>Kembali ke Dashboard
        </a>
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="err-btn err-btn-secondary">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>Halaman sebelumnya
        </a>
    </div>

    @if ($pengguna || $keterangan !== '')
        <dl class="err-box err-meta" style="margin:0">
            @if ($pengguna)
                <dt>Masuk sebagai</dt>
                <dd>{{ $pengguna->name }}@if ($pengguna->role) · {{ $pengguna->role->name }}@endif</dd>
            @endif
            <dt>Halaman</dt>
            <dd class="err-mono">{{ '/'.ltrim(request()->path(), '/') }}</dd>
            @if ($keterangan !== '')
                <dt>Keterangan</dt>
                <dd>{{ $keterangan }}</dd>
            @endif
        </dl>
    @endif
@endsection

@section('illustration')
    <svg class="err-illustration" role="img" aria-label="Ilustrasi jaringan dengan satu jalur terkunci" viewBox="0 0 400 260">
        <g stroke="#CBD5E1" stroke-width="2">
            <line x1="70" y1="54" x2="200" y2="130"/>
            <line x1="330" y1="54" x2="200" y2="130"/>
            <line x1="330" y1="206" x2="200" y2="130"/>
        </g>
        <line x1="70" y1="206" x2="150" y2="160" stroke="#F59E0B" stroke-width="2.5" stroke-dasharray="6 6"/>
        <circle cx="70" cy="54" r="16" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <circle cx="330" cy="54" r="16" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <circle cx="330" cy="206" r="16" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <rect x="146" y="78" width="108" height="104" rx="26" fill="#FFFBEB" stroke="#F59E0B" stroke-width="2.5"/>
        <path d="M184 124v-12a16 16 0 0 1 32 0v12" fill="none" stroke="#B45309" stroke-width="5" stroke-linecap="round"/>
        <rect x="176" y="122" width="48" height="38" rx="9" fill="#B45309"/>
        <circle cx="200" cy="138" r="5" fill="#FFFBEB"/>
        <rect x="198" y="140" width="4" height="10" rx="2" fill="#FFFBEB"/>
        <circle cx="70" cy="206" r="24" fill="#FFFFFF" stroke="#F59E0B" stroke-width="2.5"/>
        <circle cx="70" cy="199" r="6" fill="none" stroke="#B45309" stroke-width="2.5"/>
        <path d="M58 218a12 12 0 0 1 24 0" fill="none" stroke="#B45309" stroke-width="2.5" stroke-linecap="round"/>
        <circle cx="150" cy="160" r="5" fill="#F59E0B" style="animation:err-pulse 1.6s ease-in-out infinite"/>
        <text x="70" y="250" text-anchor="middle" font-family="Inter, sans-serif" font-size="12" fill="#64748B">Anda</text>
    </svg>
@endsection
