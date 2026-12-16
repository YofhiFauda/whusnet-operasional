# Rancangan: Tabel Responsif di Semua Halaman

**Status:** 📝 RANCANGAN (2026-12-16) — belum diimplementasi. Implementasi **hanya setelah diinstruksikan user**, per kelompok halaman; daftarkan sebagai ADHOC baru di `docs/TASKS.md` saat mulai.

**Riwayat dokumen:**

| Tanggal | Perubahan |
|---|---|
| 2026-12-16 | Dibuat. Inventaris tabel lewat grep, setelah 4 halaman (Tagihan, Pembayaran, Manajemen User, Manajemen Role) selesai dibuat responsif. |

**Terkait:**
- ADHOC-387 (Tagihan), ADHOC-388 (Pembayaran), ADHOC-389 (Manajemen User & Region), ADHOC-390 (Manajemen Role) di `docs/TASKS.md` — implementasi acuan
- `design-system/whusnet-operasional/Design.md` — design system
- Test acuan: `tests/Feature/TagihanResponsifSatuMarkupTest.php`, `PembayaranResponsifTanpaGeserTest.php`, `ManajemenUserResponsifTanpaGeserTest.php`, `ManajemenRoleResponsifTanpaGeserTest.php`

---

## 1. Permintaan User

> "sebenarnya banyak halaman sudah responsive, namun ada beberapa komponen yang dimana dia tidak ikut responsive yaitu table. dan untuk sementara catat pada Dokumentasi Rancangan"

Artinya: layout halaman (header, filter, kartu ringkasan, sidebar) umumnya sudah ikut ukuran layar. Yang tertinggal adalah **tabel**: di HP/tablet tabel tetap selebar desktop, jadi pengguna harus menggeser ke samping. Dokumen ini mencatat kondisinya dulu; perbaikan menyusul.

## 2. Diagnosa Awal — Kondisi Sekarang

### 2.1 Tidak ada komponen tabel bersama

- Tiap halaman menulis `<table>` sendiri dengan kelas Tailwind sendiri. Tidak ada partial/komponen yang dipakai bersama.
- `resources/views/components/ui/table.blade.php` (`<x-ui.table>`, kelas CSS `.table-wrapper`/`.table` di `resources/css/app.css` ±baris 625) **ada tapi tidak dipakai di mana pun** (grep `x-ui.table` = 0 hasil). Isinya juga cuma tabel biasa + `overflow-x: auto`, tidak responsif.
- Akibatnya responsif harus dikerjakan **per halaman**. Membuat halaman lain responsif tidak ikut memperbaiki tabel.

### 2.2 Akar masalah: "responsif" selama ini = dibungkus `overflow-x-auto`

Pola paling umum (±105 file):

```html
<div class="overflow-x-auto">
  <table class="min-w-full ...">   <!-- sering + kolom min-w-[120px]…[220px] -->
```

- Ini mencegah halaman pecah, tapi **memindahkan masalah ke geser horizontal di dalam tabel**. Di HP 375px, tabel 7–13 kolom hanya menampilkan 2–3 kolom pertama. Kolom Aksi (biasanya paling kanan) tidak terlihat tanpa menggeser.
- Lebar minimum kolom yang di-hardcode (`min-w-[120px]` 14×, `min-w-[200px]` 12×, `min-w-[150px]` 10×, dst.) membuat tabel tetap lebar walau layar sempit.
- Breakpoint viewport (`md:`, `lg:`) tidak cocok untuk tabel di aplikasi ini: lebar area konten berubah juga karena **sidebar** (diciutkan otomatis di tablet/laptop, ADHOC-387). Tabel perlu menanggapi lebar **panelnya sendiri**, bukan lebar layar.

### 2.3 Pola yang sudah ada (campur aduk)

Dari inventaris (§4), ada 4 cara berbeda di codebase:

| Pola | Cara kerja | Kelemahan |
|---|---|---|
| **A. Satu markup + container query** (acuan baru) | `<tr>` berubah jadi kartu grid di bawah lebar panel tertentu; kolom sekunder dilipat ke bawah kolom utama | Belum ada kelemahan berarti; butuh test per halaman |
| **B. Markup ganda** | Tabel `hidden md:block` + daftar kartu terpisah `block md:hidden` | Dua salinan data dan tombol aksi → mudah menyimpang (kolom/aksi baru lupa ditambah di salah satu); ukuran HTML dobel |
| **C. Sel menumpuk** | `<td>` jadi block di HP, label `sm:hidden` ditempel per sel | Sebagian saja; tetap tinggi dan tidak konsisten antar halaman |
| **D. Hanya `overflow-x-auto`** | Tabel digeser ke samping | Masalah utama dokumen ini (§2.2) |

## 3. Pola Acuan (Sudah Terbukti di 4 Halaman)

Diterapkan di `invoices/index`, `payments/index`, `users/index`, `roles/index`. Ringkasan teknis:

1. Panel: `@container overflow-hidden rounded-xl ...`.
2. Wrapper wajib: `overflow-x-auto overscroll-x-contain [contain:paint]` — jaring pengaman. Kalau isi sel tak terduga terlalu panjang, yang digeser hanya tabel, bukan seluruh halaman.
3. `<thead class="@max-[52rem]:hidden">`.
4. Padding sel lewat variabel `$cellPad` yang memuat `@max-[52rem]:p-0!`.
5. Di bawah 52rem, `<tr>` jadi grid kartu dengan `[grid-template-areas:...]`. Biasanya 2 susunan: `<40rem` (HP) dan `40–52rem` (tablet).
6. Kolom sekunder **dilipat** jadi sub-teks di bawah kolom utama (diberi `@min-[Xrem]:hidden`), dan kolom aslinya `hidden @min-[Xrem]:table-cell`. Tidak ada data yang dihapus, hanya dipindah.
7. Aksi berupa tombol berlabel (Edit netral, aksi utama sky-soft, hapus rose), tinggi 40px di mode kartu.
8. Verifikasi: test Feature (cek kelas/struktur di HTML) + Playwright di 375 / 425-dark / 768 / 1024 / 1280 / 1440 / 1920. Ukur `scrollWidth` dokumen sama dengan viewport dan tabel tidak meluber.

## 4. Inventaris Tabel (2026-12-16)

**Cara hitung** (supaya bisa diulang): `grep -rl "<table" resources/views` → 129 file. Per file dicek ada/tidaknya penanda `@max-[..rem]` (pola A), daftar kartu `block md:hidden`/`lg:hidden` (pola B), label `sm:hidden` per sel (pola C), dan `overflow-x-auto` (pola D).

> **Batas inventaris:** klasifikasi dari grep penanda kelas, **bukan** dicek visual satu per satu. Beberapa file pola D punya sebagian kolom yang disembunyikan di layar kecil (`hidden md:table-cell`) — tetap digolongkan D karena tabelnya masih tabel lebar. Cek ulang saat mengerjakan tiap halaman.

### 4.1 Sudah responsif — pola A (4)
`invoices/index`, `payments/index`, `users/index`, `roles/index`

### 4.2 Responsif tapi markup ganda — pola B (6)
`customers/partials/_list_table` (List/Survey/Verifikasi Pelanggan), `fop_tasks/index`, `warehouse/custody/index` (3 tabel), `business-development/sales-omset/index`, `warehouse/reports/index`, `fop/dashboard`

Tidak mendesak — sudah tidak perlu geser. Kandidat dirapikan ke pola A kalau halamannya disentuh lagi.

### 4.3 Sebagian — pola C (4)
`collector-worklist/index`, `collector-worksheet/show`, `warehouse/marketing/index`, `warehouse/stock/board/_drawer`

### 4.4 Belum responsif — hanya geser horizontal, pola D (105)

| Modul | File (`resources/views/…`) |
|---|---|
| Billing & keuangan (11) | `invoices/show`, `payments/show`, `payments/overpay`, `isolir-payment-claims/index`, `technician-payments/_deposits`, `technician-payments/_unsettled`, `partials/collector-pay-table`, `collector-worksheet/technician`, `agent-worksheet/show`, `master/kwitansi/index`, `master/rekening/index` |
| Pelanggan, survey, verifikasi (21) | `customers/show` (6 tabel), `customers/tabs/_device`, `customers/tabs/_installation`, `customers/tabs/_survey`, `customers/failed`, `customers/terminated`, `customers/import`, `customers/import_batch_detail`, `customers/import_history`, `customers/isolir-queue/index`, `customers/partials/_quick_hub_modal`, `customer-acquisitions/index`, `customer-cable-crossings/index`, `customer-registration-verifications/index`, `package-change-requests/index`, `package-change-requests/pick-customer`, `surveys/queue`, `verifications/admin`, `verifications/queue`, `verifications/partials/installed-devices`, `verifications/partials/materials` |
| Ticketing, NOC, FOP, task (15) | `tickets/create`, `tickets/history`, `tickets/show`, `noc/worksheet`, `noc/partials/_leaderboard`, `noc/partials/command-center-live`, `noc/partials/deep-analytics`, `fop/analytics`, `fop/analytics-drilldown`, `fop/partials/_material_usage_detail`, `fop/partials/_technician_radar`, `fop/partials/analytics-leaderboard-table`, `fop/partials/analytics-region-table`, `fop_tasks/history`, `tasks/creq-billing/index` |
| Dashboard (2) | `dashboard`, `dashboard/partials/branch-insight` |
| Laporan (9) | `reports/collector-monthly/index`, `reports/collector-payments/index`, `reports/cs/index` (19 tabel), `reports/customers/index`, `reports/imports/index`, `reports/imports/show`, `reports/invoices/index`, `reports/modem-sale-reconciliation/index`, `reports/payments/index` |
| Business development (3) | `business-development-verifications/index`, `business-development/agents/index`, `business-development/business-customers/index` |
| Gudang (26) | `warehouse/branch-sales/{create,index,report,show}`, `warehouse/custody/per-teknisi`, `warehouse/damaged/index`, `warehouse/history/index`, `warehouse/infra-stock/index`, `warehouse/infrastructure-recoveries/index`, `warehouse/issues/show`, `warehouse/pengajuan-barang/{index,show}`, `warehouse/receive/show`, `warehouse/reports/partials/_sold_to_customer_table`, `warehouse/retrievals/index`, `warehouse/returns/{dispatch,index,pusat-index}`, `warehouse/stock-requests/{index,show}`, `warehouse/stock/board/_table`, `warehouse/stock/ringkasan`, `warehouse/transfers/{index,pending,show}`, `warehouse/usage/index` |
| Master data (13) | `master/cs-categories`, `master/customer-termination-reasons`, `master/distribusi`, `master/item_categories`, `master/items`, `master/network-node-types`, `master/over-kabel`, `master/package_categories`, `master/pop`, `master/sla-timeline`, `master/status-langganan`, `master/ticket-issue-categories`, `master/work_tools` (semua `index`, kecuali `status-langganan`) |
| Jaringan (3) | `network/cables/index`, `network/map/index`, `network/map/terpasang` |
| Sistem (2) | `audit-logs/index`, `manuals/manage` |

### 4.5 Tanpa wrapper geser sama sekali (4) — risiko halaman ikut melebar
`customers/tabs/_riwayat_perubahan` (`overflow-hidden` → kolom kanan terpotong, bukan tergeser), `master/wilayah-kelola`, `warehouse/pic-gudang/index` (keduanya `overflow-hidden`), `warehouse/stock/board/_matrix` (`overflow-auto max-h-[70vh]`, matriks — wajar digeser).

`overflow-hidden` di sini lebih buruk dari pola D: kolom yang tidak muat **hilang tanpa bisa digeser**. Perlu dicek visual lebih dulu.

### 4.6 Di luar cakupan — dokumen cetak/PDF (5)
`payments/partials/kwitansi`, `tasks/work-trail-pdf`, `warehouse/pengajuan-barang/pdf`, `warehouse/transfers/invoice`, `warehouse/transfers/surat-jalan`. Ukurannya kertas, bukan layar.

## 5. Rancangan Solusi

### 5.1 Dua jenis tabel, dua perlakuan

Tidak semua tabel cocok jadi kartu.

| Jenis | Ciri | Perlakuan |
|---|---|---|
| **Daftar record** | Satu baris = satu objek (pelanggan, tiket, tagihan, barang) dengan aksi per baris | **Pola A** — kartu di bawah 52rem, kolom sekunder dilipat |
| **Tabel data/angka** | Laporan, rekap, leaderboard, matriks; banyak kolom angka yang dibandingkan antar baris | Tetap tabel + geser, tapi: kolom pertama `sticky left-0`, petunjuk "geser →" di layar sempit, tanpa `min-w` per kolom yang berlebihan. Mengubahnya jadi kartu justru menghilangkan kemampuan membandingkan angka antar baris |

Perkiraan awal: Laporan (`reports/*`), `fop/analytics*`, `noc/partials/*`, `dashboard*`, `warehouse/stock/board/_matrix`, `warehouse/branch-sales/report` = jenis **tabel data**. Sisanya kebanyakan **daftar record**.

### 5.2 Urutan prioritas (usulan)

Berdasarkan siapa yang membuka halaman di HP:

1. **P1 — Dipakai lapangan di HP** (teknisi, kolektor, PIC gudang): `technician-payments/*`, `partials/collector-pay-table`, `collector-worksheet/technician`, `agent-worksheet/show`, `collector-worklist` + `collector-worksheet/show` (rapikan pola C), `warehouse/custody/per-teknisi`, `warehouse/retrievals`, `warehouse/returns/*`, `warehouse/usage`, `warehouse/stock-requests/*`, `tickets/show`.
2. **P2 — Admin harian** (sering dibuka di tablet/HP): `invoices/show`, `payments/show`, `payments/overpay`, `isolir-payment-claims`, `customers/show` + tabs, `customers/failed`, `customers/terminated`, `customers/isolir-queue`, `package-change-requests/*`, `surveys/queue`, `verifications/*`, `noc/worksheet`, `tickets/history`, `tickets/create`, gudang lain.
3. **P3 — Tabel data** (perlakuan §5.1 baris kedua): laporan, analitik, dashboard.
4. **P4 — Master data & sistem**: hampir selalu dibuka di desktop; dikerjakan terakhir atau cukup diberi wrapper aman.
5. **Segera dicek**: 3 tabel `overflow-hidden` di §4.5 (kolom bisa hilang tanpa bisa digeser).

### 5.3 Komponen bersama atau tetap per halaman? (keputusan terbuka)

| Opsi | Untung | Rugi |
|---|---|---|
| **K1. Tetap per halaman**, salin pola §3 | Sesuai cara 4 halaman acuan; tiap tabel bebas mengatur area grid kartunya | Kelas panjang diulang; konsistensi bergantung disiplin |
| **K2. Partial/komponen kecil** untuk bagian yang selalu sama (panel `@container` + wrapper aman + `thead` tersembunyi), isi baris tetap ditulis per halaman | Bagian rawan (wrapper `[contain:paint]`, breakpoint 52rem) cuma ditulis sekali | Perlu dirancang tanpa membatasi grid kartu per halaman |

Rekomendasi awal: **K2 yang tipis**. Ganti/hapus `x-ui.table` yang tidak terpakai dengan komponen itu. Grid kartu per baris tetap ditulis per halaman karena isinya berbeda-beda. Putuskan bersama user sebelum mulai.

### 5.4 Aturan pengerjaan per halaman

- Satu kelompok modul per ADHOC. Jangan ubah semua 105 file sekaligus.
- Tiap halaman: test Feature baru bernama sesuai gejala (mis. `XxxResponsifTanpaGeserTest`), red dulu di markup lama, lalu verifikasi Playwright di ukuran §3 butir 8.
- Jangan ubah query/controller. Ini murni tampilan. Kalau ketemu target aksi yang dirakit di klien (seperti `openEditModal` di Manajemen Role, ADHOC-390), perbaiki sekalian karena melanggar `PostTargetRenderedServerSideTest`.
- Build aset lewat `docker compose run --rm assets`.

## 6. Pertanyaan Terbuka

1. K1 atau K2 (§5.3)?
2. Urutan prioritas §5.2 sudah sesuai, atau ada halaman yang paling sering dikeluhkan pengguna?
3. Tabel data (§5.1) cukup geser + kolom pertama sticky, atau ada laporan yang tetap ingin dibuat versi kartu di HP?
