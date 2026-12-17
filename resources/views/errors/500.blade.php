@extends('errors.layout')

@php
    // Kode referensi dibuat saat exception DILAPORKAN (bootstrap/app.php →
    // konteks log 'error_ref'), jadi tercatat di baris log yang sama —
    // admin cukup grep kode ini di storage/logs. Kalau tidak ada (mis.
    // abort(500) yang memang tidak dilaporkan Laravel), kotak tidak tampil:
    // kode yang tidak ada di log justru menyesatkan.
    //
    // JANGAN pakai auth()/DB di view ini — 500 bisa terjadi karena DB mati.
    $kodeReferensi = \App\Support\ErrorReference::current();
@endphp

@section('title', 'Gangguan sistem')
@section('http', 'HTTP 500')
@section('code', '500')
@section('code_color', '#BE123C')
@section('code_label', 'Server Error')

@section('content')
    <span class="err-chip" style="background:#FFF1F2;border-color:#FECDD3;color:#9F1239">
        <span class="err-chip-dot" style="background:#F43F5E"></span>Gangguan sistem
    </span>
    <h1 class="err-title">Maaf, terjadi kendala di sistem kami</h1>
    <p class="err-lead">Permintaan Anda belum dapat diselesaikan karena ada masalah di sisi server. Ini bukan kesalahan Anda. Kejadian ini sudah tercatat otomatis sehingga tim teknis dapat menelusurinya.</p>

    <div class="err-steps">
        <span class="err-eyebrow">Yang bisa Anda lakukan</span>
        <div class="err-step">
            <span class="err-step-num">1</span>
            <span class="err-step-text">Coba lagi dalam beberapa menit. Sebelum mengulang pembayaran atau penyimpanan data, periksa dulu apakah datanya sudah masuk agar tidak tercatat dua kali.</span>
        </div>
        <div class="err-step">
            <span class="err-step-num">2</span>
            <span class="err-step-text">Bila kendala berulang, kirimkan kode referensi di bawah kepada admin.</span>
        </div>
    </div>

    @if ($kodeReferensi)
        <div class="err-box err-ref">
            <div class="err-ref-text">
                <span class="err-ref-label">Kode referensi · {{ now()->format('d/m/Y H:i') }}</span>
                <span class="err-ref-code err-mono" id="err-ref-code">{{ $kodeReferensi }}</span>
            </div>
            <button type="button" class="err-copybtn" id="err-copy-btn" data-copy="{{ $kodeReferensi }}">
                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg><span>Salin kode</span>
            </button>
        </div>
    @endif

    <div class="err-actions">
        <a href="{{ url()->current() }}" class="err-btn err-btn-primary" id="err-retry">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>Coba lagi
        </a>
        <a href="{{ url('/') }}" class="err-btn err-btn-secondary">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/></svg>Kembali ke Dashboard
        </a>
    </div>
@endsection

@section('illustration')
    <svg class="err-illustration" role="img" aria-label="Ilustrasi server dengan satu modul bermasalah" viewBox="0 0 400 260">
        <line x1="50" y1="130" x2="130" y2="130" stroke="#CBD5E1" stroke-width="2"/>
        <line x1="270" y1="130" x2="350" y2="130" stroke="#CBD5E1" stroke-width="2"/>
        <circle cx="50" cy="130" r="14" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <circle cx="350" cy="130" r="14" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="2"/>
        <rect x="130" y="40" width="140" height="180" rx="20" fill="#F8FAFC" stroke="#CBD5E1" stroke-width="2"/>
        <rect x="148" y="60" width="104" height="38" rx="10" fill="#FFFFFF" stroke="#E2E8F0" stroke-width="2"/>
        <rect x="148" y="111" width="104" height="38" rx="10" fill="#FFF1F2" stroke="#F43F5E" stroke-width="2.5"/>
        <rect x="148" y="162" width="104" height="38" rx="10" fill="#FFFFFF" stroke="#E2E8F0" stroke-width="2"/>
        <circle cx="166" cy="79" r="5" fill="#10B981"/>
        <circle cx="166" cy="181" r="5" fill="#10B981"/>
        <circle cx="166" cy="130" r="5" fill="#F43F5E" style="animation:err-pulse 1.2s ease-in-out infinite"/>
        <g stroke="#CBD5E1" stroke-width="3" stroke-linecap="round">
            <line x1="184" y1="79" x2="234" y2="79"/>
            <line x1="184" y1="181" x2="234" y2="181"/>
        </g>
        <path d="M186 122l10 10-6 2 10 10" fill="none" stroke="#BE123C" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
        <line x1="212" y1="130" x2="234" y2="130" stroke="#FDA4AF" stroke-width="3" stroke-linecap="round"/>
    </svg>
@endsection

@section('scripts')
    <script>
        (function () {
            // "Coba lagi" = muat ulang request yang sama. Lewat href biasa
            // POST yang gagal akan diulang sebagai GET → 405; reload()
            // membiarkan browser yang menawarkan kirim ulang (dengan konfirmasi).
            var retry = document.getElementById('err-retry');
            if (retry) {
                retry.addEventListener('click', function (e) { e.preventDefault(); window.location.reload(); });
            }

            var btn = document.getElementById('err-copy-btn');
            if (!btn) { return; }
            btn.addEventListener('click', function () {
                var kode = btn.getAttribute('data-copy');
                var label = btn.querySelector('span');
                var selesai = function () {
                    label.textContent = 'Tersalin';
                    setTimeout(function () { label.textContent = 'Salin kode'; }, 2000);
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(kode).then(selesai, function () {});
                    return;
                }
                // Fallback http polos (dev via IP) — clipboard API butuh HTTPS.
                var range = document.createRange();
                range.selectNodeContents(document.getElementById('err-ref-code'));
                var sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);
                try { document.execCommand('copy'); selesai(); } catch (err) {}
            });
        })();
    </script>
@endsection
