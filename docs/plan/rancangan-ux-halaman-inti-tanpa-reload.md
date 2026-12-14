# Rancangan UX Halaman Inti — Filter Tanpa Reload, Loading Jelas, Server Cepat, UI Seragam

> **Status 2026-12-05: RANCANGAN, belum dikoding.** Hasil brainstorming dengan user. Belum ada nomor ADHOC. Dua keputusan masih terbuka (lihat §6) — jangan mulai koding sebelum keduanya dijawab.

## 1. Latar Belakang

Keluhan user (2026-12-05): UX terasa kaku, UI kurang proper untuk kelas sistem internal, klik filter/submit form memicu reload penuh (URL berganti, loading bar browser muncul), dan navigasi antar halaman lama — end user sampai mengira web macet padahal progress bar jalan.

Usulan awal user adalah merombak halaman inti ke **Inertia + React**. Setelah diagnosa (§3), usulan itu **ditolak** dan diganti pendekatan progressive enhancement di atas Blade + Alpine + htmx yang sudah ada (keputusan user: "Opsi B"). Alasan:

- Penyebab terbesar "lambat" adalah waktu respons server (§3.3). React tidak mengubahnya — data tetap diambil dari controller yang sama.
- Stack resmi repo ini Blade + Alpine + Vite + Reverb (CLAUDE.md). Inertia + React membuat aplikasi hybrid permanen: dua pola view, dua pola realtime, dua pola test.
- Pondasi "rasa SPA" sudah ada dan sudah dibayar mahal: htmx `hx-boost` global + perbaikan dampaknya (ADHOC-297: `window.pageEcho()`, `window.pageListen()`, `window.onPageReady`, `window.pageInterval()`).

Halaman yang dirasakan user paling bermasalah (urutan dari user):

| # | Halaman | Route | View |
|---|---|---|---|
| 1 | List Pelanggan | `customers.index` | `customers/index.blade.php` + `customers/partials/_list_*` |
| 2 | Pelanggan Putus | `customers.terminated` | `customers/terminated.blade.php` |
| 3 | Pelanggan Gagal | `customers.failed` | `customers/failed.blade.php` (memakai ulang `_list_filters`, `_list_pagination`, dst.) |
| 4 | Tagihan | `invoices.index` | `invoices/index.blade.php` |
| 5 | Pembayaran | `payments.index` | `payments/index.blade.php` |
| 6 | Task FOP | `fop-tasks.index` | `fop_tasks/index.blade.php` (2.868 baris, realtime Echo) |
| 7 | Kolektor | **belum pasti** — lihat §6 | `collector-worksheet/index.blade.php` atau `collector-worklist/index.blade.php` |

## 2. Kondisi Sekarang

### 2.1 Navigasi
- `<body hx-boost="true" hx-history="false">` di `resources/views/layouts/app.blade.php:236`. Semua link jadi request htmx; yang ditukar adalah **seluruh `<body>`** (tanpa `hx-target`/`hx-select`).
- Progress: NProgress, baru muncul kalau request > 150 ms (`resources/js/app.js:90-106`). Tidak ada skeleton/peredupan konten.
- `hx-history="false"` → tombol Back browser selalu mengambil ulang halaman dari server.

### 2.2 Form
- **Semua `<form>` dikeluarkan dari boost** (`resources/js/app.js:40-45`, ADHOC-297, keputusan user 2026-11-13). Alasan: boost pada form POST merusak dialog konfirmasi, `onsubmit="return confirm()"`, handler `confirmAction` (terkirim dobel), `form.action` yang diubah JS, dan `target="_blank"`.
- Efek samping: **form filter GET** (hanya membaca data) ikut dikeluarkan, padahal tidak punya masalah di atas.
- Atribut `hx-get`/`hx-post` eksplisit di form **tetap jalan** — itu bukan boost (dicatat di komentar `app.js:38-39`).

Form filter di 7 halaman:

| Halaman | Lokasi form GET | Pemicu |
|---|---|---|
| List Pelanggan & Gagal | `customers/partials/_list_filters.blade.php:134` (cari), `:243` (filter) | `onchange="this.form.submit()"` di `:263, :276, :291, :307` |
| Pelanggan Putus | `customers/terminated.blade.php:32` | `onchange="this.form.submit()"` di `:35` |
| Tagihan | `invoices/index.blade.php:94` | tombol submit |
| Pembayaran | `payments/index.blade.php:144` | tombol submit |
| Task FOP | `fop_tasks/index.blade.php:134, :176, :276` | tombol submit |
| Kolektor (worksheet) | `collector-worksheet/index.blade.php:310` | tombol submit |
| Kolektor (worklist) | `collector-worklist/index.blade.php:258` | tombol submit |

Paginasi (`<x-list-pagination>`) dan header sort (`<x-sortable-th>`) berupa link biasa → ikut boost global → menukar seluruh `<body>`.

### 2.3 Server
Angka yang sudah ada (`docs/plan/rancangan-optimasi-performa-skala-15k.md`, dummy 50k, development):

| Halaman | Angka terakhir | Catatan |
|---|---|---|
| Task FOP | ±3.064 ms, 51 query, 21.782 model | GET juga menjalankan auto-sync priority (UPDATE) |
| Kolektor (worksheet) | ±1.140–2.060 ms | query invoice/payment masih berat |
| Tagihan | `count(*)` 909 ms (baseline lama) | indeks ADHOC-266 sudah ada, **belum diukur ulang** |
| List Pelanggan, Putus, Gagal, Pembayaran, Kolektor (worklist) | **belum pernah diukur** | — |

Target repo: setiap halaman < 1.500 ms dan < 128 MB.

### 2.4 UI
- Pustaka komponen sudah ada: `resources/views/components/ui/` (25 komponen: `table`, `card`, `skeleton`, `tabs`, `input`, `select`, `button`, `badge`, `modal`, `drawer`, …) dan `components/layout/` (`app-shell`, `page-header`, `sidebar`, `topbar`).
- Pemakaian di seluruh app sangat rendah: `x-ui.table` **0**, `x-ui.skeleton` **0**, `x-ui.card` 2, `x-ui.input` 5, `x-ui.select` 3, `x-ui.button` 19.
- Ketujuh halaman disusun dengan class Tailwind mentah per halaman (mis. `fop_tasks/index` 126 pemakaian `rounded-*` inline). Tidak ada satu pola tabel/filter/kartu yang dipakai bersama.
- Menurut user, yang sudah terasa bagus: **Ticketing** (`tickets/*`) dan **Laporan CS** (`reports/cs/index.blade.php`). Apa persisnya yang membuat keduanya terasa bagus **belum diaudit**.

## 3. Akar Masalah

1. **Filter/cari/sort/paginasi = reload penuh.** Form filter GET ikut dikeluarkan dari boost (efek samping keputusan yang sebenarnya ditujukan untuk form POST). Link paginasi/sort ikut boost, tapi yang ditukar seluruh `<body>`, bukan area tabel.
2. **Boost tidak mempercepat, hanya menghilangkan kedip putih.** Tiap navigasi: server merender halaman penuh (layout ±2.600 baris + sidebar + seluruh query halaman), lalu browser mengeksekusi ulang semua script di `<body>`. Lama navigasi = lama server menjawab.
3. **Server masih lambat di sebagian halaman inti** (§2.3) dan sebagian lagi belum pernah diukur. Ini penyebab utama "dikira macet".
4. **Saat menunggu, tanda bahwa sistem bekerja hanya progress bar tipis.** Konten lama diam utuh dan masih bisa diklik → user mengira klik tidak tercatat lalu klik ulang.
5. **UI tidak seragam** karena pustaka `x-ui.*` tidak dipakai; tiap halaman menyusun tampilannya sendiri.

## 4. Rancangan

Empat rancangan, satu per sebab. R1 dan R2 dikerjakan berpasangan per halaman.

### R1 — Filter, cari, sort, paginasi tanpa reload (sebab 1 & 2)

Hanya **area daftar** yang ditukar, bukan seluruh `<body>`.

- Tiap halaman punya satu wilayah ber-id, mis. `<div id="list-region">`, berisi kartu statistik yang tergantung filter + tabel + paginasi.
- Form filter GET diberi atribut htmx eksplisit (bukan boost, jadi tidak bertabrakan dengan `app.js:40-45`):
  ```blade
  <form action="{{ route('invoices.index') }}" method="GET"
        hx-get="{{ route('invoices.index') }}"
        hx-target="#list-region" hx-select="#list-region" hx-swap="outerHTML"
        hx-push-url="true" hx-indicator="#list-region"
        hx-trigger="submit, change from:select, keyup changed delay:400ms from:input[name=search]">
  ```
  URL dirender server lewat `route()` — sesuai konvensi "target aksi dirender server-side" (`PostTargetRenderedServerSideTest`). Atribut `action` + `method` tetap ada sebagai fallback kalau JS mati.
- `onchange="this.form.submit()"` dihapus; perannya diambil `hx-trigger="change from:select"`.
- Link paginasi & sort di dalam wilayah: `hx-target="#list-region" hx-select="#list-region" hx-push-url="true"` (dipasang di wrapper wilayah, diwarisi link di dalamnya).
- **Tahap 1:** controller tidak diubah — server tetap merender halaman penuh, `hx-select` mengambil wilayahnya saja. Keuntungannya: tidak ada tukar `<body>`, tidak ada eksekusi ulang script layout, fokus/scroll/state filter terjaga.
- **Tahap 2** (setelah ukur, R3): untuk request ber-header `HX-Request` + `HX-Target: list-region`, controller hanya merender partial wilayah (tanpa layout & data sidebar) → render server lebih ringan.
- Form **POST** (simpan, bayar, aksi) **tidak disentuh** R1 — lihat keputusan terbuka §6.1.

Hal yang harus dijaga:
- Alpine di dalam wilayah yang ditukar: Alpine 3 meng-init node baru lewat MutationObserver; verifikasi tiap halaman. Kalau ada komponen yang tidak ter-bind, pakai `Alpine.initTree()` (pola yang sudah ada).
- Listener Echo/`document` milik halaman tetap lewat `window.pageEcho()`/`window.pageListen()` (ADHOC-297) — jangan pasang listener baru di dalam wilayah yang ikut ditukar, nanti menumpuk tiap filter.
- Task FOP sudah memperbarui baris lewat Echo (`refreshFopTaskRow()`); wilayah tukar tidak boleh menghapus state yang dipegang listener itu. Kerjakan halaman ini **terakhir**.
- Export (Excel/PDF) yang memakai query string filter harus tetap membaca URL terbaru (`hx-push-url` memperbarui address bar).

### R2 — Tanda menunggu yang jelas (sebab 4)

- **Filter/paginasi (R1):** selama request, wilayah daftar diredupkan dan tidak bisa diklik (`.htmx-request` → `opacity-50 pointer-events-none`), plus overlay `<x-ui.skeleton>` baris tabel. Ambang 150 ms sama dengan NProgress sekarang, supaya request cepat tidak berkedip.
- **Navigasi antar halaman (boost global):** selain NProgress, `<main>` diredupkan setelah 150 ms dan link sidebar yang diklik langsung menyala (yang terakhir sudah ada di `app.js:95-98`).
- **Tombol submit form POST:** dinonaktifkan + label "Menyimpan…" setelah diklik, mencegah klik ulang. Cek dulu pola spinner submit yang sudah ada (ADHOC-297 P3 menyebut spinner master Region/Distribusi) dan pakai ulang.

### R3 — Ukur lalu percepat server (sebab 3)

- Ukur ketujuh halaman dengan alat yang sudah ada, di schema dummy 15k & 50k (bukan data dev — GET `/fop-tasks` menjalankan UPDATE auto-sync):
  ```bash
  docker compose exec -u www-data app php artisan perf:pages --only=/customers --with-samples
  # ulangi untuk /customers/terminated, /customers/failed, /invoices, /payments, /fop-tasks, /collector-worksheet (atau /collector-worklist)
  ```
- Halaman ≥ 1.500 ms, ≥ 100 query, atau ≥ 5.000 model → masuk daftar optimasi, mengikuti prinsip di `rancangan-optimasi-performa-skala-15k.md` §Prinsip perbaikan (agregasi di SQL, eager load, muat lazy, indeks berdasar EXPLAIN, cache pendek ber-scope Region).
- Tidak menduplikasi daftar di dokumen itu — hasil ukur & perbaikan dicatat di sana, dokumen ini hanya merujuk.
- Tahap 2 R1 (partial render) dihitung sebagai salah satu perbaikan, diukur sebelum/sesudah.

### R4 — UI seragam pakai `x-ui.*` (sebab 5)

1. **Audit acuan dulu:** catat apa yang membuat Ticketing & Laporan CS terasa bagus (struktur header halaman, kartu ringkasan, bentuk tabel, filter, badge status, kerapatan, keadaan kosong). Hasil audit → keputusan bentuk standar, ditunjukkan ke user sebagai mockup sebelum dipakai.
2. **Lengkapi komponen** `x-ui.table`, `x-ui.skeleton`, `x-ui.card`, `x-ui.select`, `x-ui.input` (+ `x-layout.page-header`) sampai bisa menampung kebutuhan ketujuh halaman. Komponen baru hanya kalau benar-benar dibutuhkan (mis. bar filter standar).
3. **Pindahkan ketujuh halaman** ke komponen itu, per halaman, sekalian dengan R1+R2 halaman tersebut. Logika data, kolom, permission, dan Region scope tidak berubah — ini perubahan tampilan.
4. `docs/audits/reports/LATEST_UI_UX_AUDIT.md` dibaca sebagai masukan langkah 1.

## 5. Non-tujuan

- Tidak memakai Inertia, React, Livewire, atau SPA router lain.
- Tidak mengubah logika bisnis, kolom, permission, atau Region scope di ketujuh halaman.
- Tidak membuka lagi boost untuk form POST tanpa keputusan §6.1.
- Tidak menyentuh halaman di luar ketujuh halaman ini (halaman lain tetap mendapat manfaat tidak langsung dari komponen `x-ui.*` yang dilengkapi, tapi tidak dimigrasi di sini).
- Tidak menambah channel/event Echo baru.

## 6. Keputusan Terbuka (wajib dijawab user sebelum koding)

### 6.1 Form simpan (POST) — tetap reload penuh atau ikut tanpa reload?
- **A. Tetap reload penuh** (perilaku sekarang, ADHOC-297). Aman untuk dialog konfirmasi, PRG, dan `withErrors()->withInput()`. Yang "kaku" hanya momen setelah simpan, dan R2 (tombol "Menyimpan…") membuatnya terasa disengaja. **Usulan Claude.**
- **B. Opt-in per form** dengan `hx-post` eksplisit, hanya untuk form yang tidak memakai `confirm()`/`confirmAction`/`target="_blank"`/`form.action` yang diubah JS. Tiap form butuh test + uji manual. Risiko: bug ADHOC-297 kembali di form yang salah dinilai.

### 6.2 "Kolektor" = halaman mana?
- `/collector-worksheet` (`collector-worksheet.index`) — halaman admin memantau & mengatur kolektor.
- `/collector-worklist` (`collector-worklist.index`) — halaman kerja kolektor sendiri.
- Atau keduanya.

## 7. Urutan Kerja Usulan

1. **R3 ukur** ketujuh halaman (tanpa ubah kode) → angka dasar.
2. **R4 langkah 1–2**: audit acuan + mockup → persetujuan user → lengkapi komponen.
3. Per halaman, **R1 + R2 + R4 langkah 3** sekaligus, urutan:
   1. List Pelanggan + Pelanggan Gagal (satu set partial `_list_*` → satu pekerjaan menyentuh dua halaman)
   2. Pelanggan Putus
   3. Tagihan
   4. Pembayaran
   5. Kolektor (sesuai §6.2)
   6. Task FOP (terakhir — paling besar & paling banyak realtime)
4. **R3 perbaikan** untuk halaman yang masih di atas target, termasuk R1 tahap 2.

## 8. Cara Uji

- **Test otomatis per halaman** (nama sesuai gejala, pola repo):
  - Request dengan header `HX-Request` mengembalikan wilayah `#list-region` yang berisi hasil terfilter.
  - Region scope tetap ditegakkan pada request htmx (user di luar scope tidak melihat data Region lain) — request htmx tidak boleh jadi jalur bypass.
  - Form filter memiliki `hx-get` = `route()` yang benar; `PostTargetRenderedServerSideTest` tetap lulus.
  - Tahap 2 R1: partial tidak merender layout, dan jumlah query ≤ halaman penuh.
- **Uji manual browser (wajib, tidak bisa diotomasi penuh):** ganti filter/cari/sort/halaman → tidak ada reload (Network tab: request `HX-Request`), URL berubah, Back/Forward benar, export ikut filter terbaru, listener Echo tidak dobel setelah 5× ganti filter, skeleton muncul saat request > 150 ms.
- **Ukur ulang** `perf:pages` sebelum/sesudah tiap halaman.
- Jalankan hanya test file yang terdampak (aturan CLAUDE.md), bukan full suite.

## 9. Referensi

- `docs/superpowers/specs/2026-11-03-spa-feel-htmx-design.md`, `docs/superpowers/plans/2026-11-03-spa-feel-htmx.md` — rancangan htmx awal (boost global + live panel).
- `docs/plan/rancangan-perbaikan-htmx-boost.md`, `docs/TASKS.md` ADHOC-297 — dampak boost & perbaikannya (status IN PROGRESS: sisa uji manual browser).
- `docs/plan/rancangan-optimasi-performa-skala-15k.md` — alat ukur, prinsip optimasi, angka halaman.
- `docs/plan/analisa-realtime-spa-operasional.md` — pola Alpine state + Echo.
- `docs/PRG_REDIRECT_CONVENTION.md` — aturan redirect setelah simpan.
