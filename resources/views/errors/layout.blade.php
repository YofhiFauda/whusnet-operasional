{{--
    Layout halaman error (403/404/419/500/503). Rancangan: kanvas "Rancangan
    halaman error Whusnet" (2026-12-17).

    SENGAJA berdiri sendiri — tidak extend layouts.app, tidak @vite, tidak
    menyentuh DB. Alasannya:
    - 500 bisa terjadi karena DB/Redis mati. layouts.app memuat sidebar,
      permission, notifikasi → halaman error ikut melempar exception dan
      user justru melihat layar putih / halaman bawaan PHP.
    - Vite manifest bisa hilang saat deploy setengah jalan; CSS inline di
      sini tidak bergantung pada public/build.
    Jadi semua gaya ditulis di <style> di bawah, dan view anak hanya boleh
    memakai data yang sudah ada di memori (auth()->user() yang sudah
    termuat, request, exception). Jangan tambahkan query di layout ini.
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · Ruang Kerja Whusnet</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    @yield('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&display=swap">
    <style>
        *,*::before,*::after{box-sizing:border-box}
        body{margin:0}
        a{color:#0284C7}a:hover{color:#0369A1}
        @keyframes err-pulse{0%,100%{opacity:1}50%{opacity:.35}}
        @keyframes err-spin{to{transform:rotate(360deg)}}
        @keyframes err-slide{0%{transform:translateX(-100%)}100%{transform:translateX(260%)}}
        @media (prefers-reduced-motion: reduce){*{animation:none!important}}
        .err-page{min-height:100vh;display:flex;flex-direction:column;background-color:#F8FAFC;background-image:radial-gradient(#E2E8F0 1.2px,transparent 1.2px);background-size:22px 22px;font-family:Inter,system-ui,-apple-system,'Segoe UI',sans-serif;color:#0F172A}
        .err-header{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:20px 40px}
        .err-brand{display:flex;align-items:center;gap:12px;color:inherit;text-decoration:none}
        .err-brand:hover{color:inherit}
        .err-brand img{width:36px;height:36px}
        .err-brand-text{display:flex;flex-direction:column;line-height:1.2}
        .err-brand-name{font-size:15px;font-weight:700}
        .err-brand-sub{font-size:12px;color:#64748B}
        .err-mono{font-family:'JetBrains Mono',ui-monospace,Menlo,Consolas,monospace}
        .err-http{font-size:12px;color:#64748B;padding:6px 10px;border:1px solid #E2E8F0;border-radius:8px;background:#FFFFFF}
        .err-main{flex:1;display:flex;align-items:center;justify-content:center;padding:24px 40px 40px}
        .err-wrap{width:100%;max-width:1120px;display:flex;flex-wrap:wrap;align-items:center;gap:56px}
        .err-copy{flex:1 1 460px;min-width:0;display:flex;flex-direction:column;gap:20px}
        .err-chip{align-self:flex-start;display:inline-flex;align-items:center;gap:8px;padding:6px 12px;border-radius:999px;font-size:13px;font-weight:600;border:1px solid}
        .err-chip-dot{width:8px;height:8px;border-radius:50%}
        .err-title{margin:0;font-size:40px;line-height:1.15;font-weight:700;letter-spacing:-0.02em}
        .err-lead{margin:0;font-size:17px;line-height:1.65;color:#475569;max-width:540px}
        .err-steps{display:flex;flex-direction:column;gap:12px;padding-top:4px}
        .err-eyebrow{font-size:13px;font-weight:600;color:#334155;text-transform:uppercase;letter-spacing:0.06em}
        .err-step{display:flex;gap:12px;align-items:flex-start}
        .err-step-num{flex:none;width:26px;height:26px;border-radius:50%;background:#FFFFFF;border:1px solid #E2E8F0;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:600;color:#334155}
        .err-step-text{font-size:15px;line-height:1.55;color:#334155}
        .err-actions{display:flex;flex-wrap:wrap;gap:12px}
        .err-btn{display:inline-flex;align-items:center;gap:8px;height:46px;padding:0 20px;border-radius:12px;font-size:15px;font-weight:600;text-decoration:none;font-family:inherit;cursor:pointer}
        .err-btn svg{width:18px;height:18px}
        .err-btn-primary{background:#0284C7;color:#FFFFFF;border:0;box-shadow:0 1px 2px rgba(2,132,199,.25)}
        .err-btn-primary:hover{background:#0369A1;color:#FFFFFF}
        .err-btn-secondary{background:#FFFFFF;border:1px solid #CBD5E1;color:#0F172A}
        .err-btn-secondary:hover{background:#F8FAFC;color:#0F172A}
        .err-btn:focus-visible,.err-pill:focus-visible,.err-copybtn:focus-visible,.err-search-btn:focus-visible{outline:3px solid #7DD3FC;outline-offset:2px}
        .err-box{padding:14px 16px;border-radius:14px;background:#FFFFFF;border:1px solid #E2E8F0;max-width:540px}
        .err-meta{display:grid;grid-template-columns:auto minmax(0,1fr);column-gap:16px;row-gap:6px;font-size:13px}
        .err-meta dt{color:#64748B}
        .err-meta dd{margin:0;color:#0F172A;font-weight:500;min-width:0}
        .err-meta dd.err-mono{color:#334155;font-weight:400;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .err-warn{display:flex;gap:12px;align-items:flex-start;padding:14px 16px;border-radius:14px;background:#FFFBEB;border:1px solid #FDE68A;max-width:540px}
        .err-warn svg{flex:none;margin-top:1px}
        .err-warn span{font-size:14px;line-height:1.55;color:#78350F}
        .err-warn strong{font-weight:600}
        .err-note{font-size:14px;line-height:1.55;color:#475569;max-width:540px}
        .err-small{font-size:13px;line-height:1.5;color:#64748B;max-width:540px}
        .err-search{display:flex;gap:8px;max-width:540px;margin:0}
        .err-search-field{flex:1;min-width:0;display:flex;align-items:center;gap:10px;height:48px;padding:0 14px;border-radius:12px;background:#FFFFFF;border:1px solid #CBD5E1}
        .err-search-field:focus-within{border-color:#0284C7;box-shadow:0 0 0 3px #BAE6FD}
        .err-search-field input{flex:1;min-width:0;border:0;outline:none;font:inherit;font-size:15px;color:#0F172A;background:transparent}
        .err-search-btn{height:48px;padding:0 18px;border-radius:12px;border:0;background:#0F172A;color:#FFFFFF;font:inherit;font-size:15px;font-weight:600;cursor:pointer}
        .err-search-btn:hover{background:#1E293B}
        .err-pills{display:flex;flex-wrap:wrap;gap:8px}
        .err-pill{padding:8px 14px;border-radius:999px;background:#FFFFFF;border:1px solid #E2E8F0;color:#334155;font-size:14px;text-decoration:none}
        .err-pill:hover{border-color:#BAE6FD;color:#0369A1}
        .err-ref{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px}
        .err-ref-text{display:flex;flex-direction:column;gap:4px;min-width:0}
        .err-ref-label{font-size:12px;color:#64748B}
        .err-ref-code{font-size:16px;font-weight:700;color:#0F172A;letter-spacing:0.02em}
        .err-copybtn{display:inline-flex;align-items:center;gap:6px;height:38px;padding:0 14px;border-radius:10px;background:#F1F5F9;border:1px solid #E2E8F0;color:#0F172A;font:inherit;font-size:14px;font-weight:600;cursor:pointer}
        .err-copybtn:hover{background:#E2E8F0}
        .err-eta{display:flex;flex-direction:column;gap:12px;padding:16px 18px}
        .err-eta-row{display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;font-size:14px}
        .err-eta-row span:first-child{color:#64748B}
        .err-eta-row span:last-child{font-weight:600;color:#0F172A}
        .err-bar{height:6px;border-radius:999px;background:#F1F5F9;overflow:hidden}
        .err-bar div{width:38%;height:100%;border-radius:999px;background:#14B8A6;animation:err-slide 1.8s ease-in-out infinite}
        .err-art{flex:1 1 400px;min-width:0;padding:32px;border-radius:28px;background:#FFFFFF;border:1px solid #E2E8F0;box-shadow:0 20px 40px -24px rgba(15,23,42,.18);display:flex;flex-direction:column;gap:8px}
        .err-art-head{display:flex;align-items:baseline;justify-content:space-between}
        .err-code{font-size:88px;line-height:1;font-weight:700;letter-spacing:-0.04em}
        .err-code-label{font-size:13px;color:#64748B}
        .err-art svg.err-illustration{width:100%;height:auto}
        .err-footer{display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px 24px;padding:18px 40px;border-top:1px solid #E2E8F0;background:rgba(255,255,255,.85);font-size:13px;color:#64748B}
        .err-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}

        /* HP (teknisi di lapangan) — sesuai artboard "419 · Tampilan HP
           teknisi": ilustrasi pindah ke atas & mengecil, tombol selebar layar. */
        @media (max-width: 640px){
            .err-header{padding:18px 20px}
            .err-brand img{width:30px;height:30px}
            .err-brand-name{font-size:14px}
            .err-brand-sub{display:none}
            .err-http{font-size:11px;padding:4px 8px;border-radius:6px}
            .err-main{align-items:stretch;padding:8px 20px 20px}
            .err-wrap{flex-direction:column-reverse;flex-wrap:nowrap;align-items:stretch;gap:18px}
            .err-copy{flex:1 1 auto;gap:18px}
            .err-art{flex:none;padding:10px 16px;border-radius:24px;align-items:center;justify-content:center;box-shadow:none}
            .err-art-head{display:none}
            .err-art svg.err-illustration{width:auto;height:160px;max-width:100%}
            .err-chip{padding:5px 11px;font-size:12px}
            .err-title{font-size:28px;line-height:1.2}
            .err-lead{font-size:15px;line-height:1.6}
            .err-warn{padding:12px 14px}
            .err-warn span{font-size:13px;line-height:1.5}
            .err-actions{flex-direction:column;gap:10px}
            .err-btn{justify-content:center;height:50px;border-radius:14px;font-size:16px;width:100%}
            .err-footer{padding:14px 20px 20px;justify-content:center;text-align:center;font-size:12px}
            .err-footer-copy,.err-hide-sm{display:none}
        }
    </style>
</head>
<body>
<div class="err-page">
    <header class="err-header">
        <a href="/" class="err-brand" aria-label="Ruang Kerja Whusnet, ke beranda">
            <img src="/logo.svg" alt="" width="36" height="36">
            <span class="err-brand-text">
                <span class="err-brand-name">Ruang Kerja Whusnet</span>
                <span class="err-brand-sub">Sistem Billing &amp; Operasional</span>
            </span>
        </a>
        <span class="err-http err-mono">@yield('http')</span>
    </header>

    <main class="err-main">
        <div class="err-wrap">
            <section class="err-copy">
                @yield('content')
            </section>

            <aside class="err-art">
                <div class="err-art-head">
                    <span class="err-code err-mono" style="color: @yield('code_color')">@yield('code')</span>
                    <span class="err-code-label err-mono">@yield('code_label')</span>
                </div>
                @yield('illustration')
            </aside>
        </div>
    </main>

    <footer class="err-footer">
        <span class="err-footer-copy">© @yield('year', date('Y')) Whusnet by Connexa Digital Network</span>
        <span>@hasSection('footer_note')@yield('footer_note')@else Butuh bantuan? Hubungi admin Region Anda.@endif</span>
    </footer>
</div>
@yield('scripts')
</body>
</html>
