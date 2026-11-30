# Rancangan Rencana Kerja FOP → Laporan Teknisi — ADHOC-330

> Status: **Fase 1 & Fase 2 SELESAI KODE, BELUM COMMIT (2026-11-25)** — keduanya disetujui user ("Kerjakan"). Hasil ukur Fase 2 di §3.6, perampingan lanjutan di §3.7. **2026-11-26: mode "Pakai paket" dibuang** (§3.8).
> Implementasi menyimpang sedikit dari draf awal, sudah disesuaikan di §3.1–§3.3: 2 kolom (bukan 3+judul), pilihan paket ditanam di halaman (bukan endpoint).
> Lanjutan dari `analisa-penyederhanaan-infrastruktur-skala-10k.md` §5 L1–L4, tapi masalah di sini bukan soal skala — soal putusnya informasi antara FOP dan teknisi.

## 1. Diagnosa awal — kondisi sekarang

Diukur langsung di browser (Chromium headless, bukan dugaan) atas skenario nyata: FOP menjadwalkan task INFR REQ ke ODP-A, teknisi memakai paket "Pasang ODP baru" (3 baris) lalu menambah "Sambung port".

| | Form Task FOP (INFR REQ) | Laporan teknisi (HP 390px) |
|---|---|---|
| Jumlah isian | 18, 8 wajib | 11 saat dibuka → **29** di skenario di atas |
| Panjang halaman | ±1.000px, 3× scroll | **3,9 layar** saat dibuka → **8,1 layar** di skenario di atas |
| Per baris tindakan | — | ±850px ≈ **1 layar HP per baris** |

### 1.1 Form Task FOP (INFR REQ) pakai form umum yang ditambal

`resources/views/fop_tasks/index.blade.php` satu modal dipakai semua tipe task. Untuk INFR REQ:
- "Area (Desa)" dan "Penugasan / Pelanggan" tetap tampil dan **wajib**, walau tidak relevan untuk pekerjaan jaringan — FOP mengetik manual, mis. "Ganti SFP OLT4".
- FOP cuma bisa menyatakan **di mana** (titik/kabel, lewat kotak cari ADHOC-323/ADHOC-326). Tidak ada tempat menyatakan **apa** yang dikerjakan — jenis tindakan atau paket (`InfrastructureActionPackage`, ADHOC-329) sama sekali tidak muncul di form ini.
- Default kalau titik dikosongkan: teknisi boleh mencatat di **seluruh Cabang** — cuma diberi satu baris keterangan kecil, bukan pencegahan.

### 1.2 Laporan teknisi dirancang sebagai alat serbaguna, bukan konfirmasi rencana

`resources/views/tasks/infrastructure-report.blade.php` + `resources/js/task-infrastructure-report.js`:
- Semua kemungkinan dibuka sejak laporan pertama kali tampil: ringkasan wajib, 3 pilihan jalur (Tindakan / Koreksi / Tanpa tindakan), 2 mode lokasi (Hierarki / Titik jaringan lama), lalu **9 jenis tindakan** ditampilkan sekaligus dengan keterangan masing-masing.
- Paket Aksi (L4, ADHOC-329) mempercepat pengisian, tapi teknisi tetap harus **memilihnya sendiri** — rencana FOP soal "apa yang dikerjakan" (kalau ada) tidak otomatis masuk.
- Satu baris tindakan ±850px: judul, keterangan, tombol hapus, ringkasan lokasi, isian barang, GPS, dan textarea "Hasil tindakan" (opsional, terpisah dari ringkasan wajib di atas — isian ganda).
- Jalur jarang dipakai (Koreksi, Titik jaringan lama, "Lokasi lain untuk tindakan ini") ditampilkan setara dengan jalur utama, bukan disembunyikan di balik "Lanjutan".

### 1.3 Akar masalah

1. **Tidak ada struktur data "rencana kerja" dari FOP ke teknisi.** Yang terkirim cuma teks bebas (`issue`) dan titik/kabel (scope). Jenis pekerjaan putus di sini.
2. **Laporan tidak tahu rencana itu ada**, jadi dia harus menawarkan semua kemungkinan sejak awal — itu yang bikin 9 tombol tindakan dan seluruh mode tampil sekaligus.
3. **Form FOP generik untuk semua tipe task** — field wajib milik task pelanggan (Desa, Penugasan/Pelanggan) ikut terbawa ke INFR REQ yang sebetulnya tidak butuh itu.

Butir 1 yang paling mendasar: kalau itu diperbaiki, sebagian besar masalah di butir 2 selesai dengan sendirinya (laporan tinggal menampilkan rencana, bukan menebak).

## 2. Keputusan yang saya ambil (tandai bila mau diubah)

Auto mode aktif, jadi saya jalan dengan pilihan berikut. Ini bukan irreversible — tinggal bilang kalau mau beda sebelum saya coding:

1. **Rencana kerja FOP tidak diwajibkan**, supaya alur lama tidak diblokir kalau FOP memang belum tahu persis. Pilihannya: **Pakai paket** / **Tindakan tunggal** / **Belum pasti (biar teknisi tentukan di laporan)** — opsi ketiga = perilaku sekarang, jadi FOP yang tergesa tidak terjebak.
2. **"Area (Desa)" disembunyikan untuk kategori O-REQ/INFR REQ**, bukan diisi otomatis dari node — desa tidak selalu match 1:1 dengan lokasi node (ADHOC-325 ODP bisa lintas desa), dan kolom ini sejauh ini tidak dipakai laporan/filter mana pun untuk INFR. Kalau ternyata dipakai di suatu rekap, saya akan temukan saat audit implementasi dan laporkan sebelum menghapusnya dari tampilan.
3. **"Penugasan / Pelanggan" (`tugas`) dibuat otomatis** dari titik/kabel/paket terpilih untuk INFR (mis. "Pasang ODP baru · ODP-A" atau kode kabel), field tetap ada tapi **read-only + bisa diedit manual** lewat toggle — FOP yang mau judul berbeda tetap bisa.
4. **Teknisi tetap bebas menambah tindakan di luar rencana** lewat "Tindakan lain" — rencana FOP mengisi, tidak mengunci.
5. Pengerjaan dipecah 2 fase (lihat §4); fase 1 (A+B, akar masalah) dulu, fase 2 (ringkas tampilan baris) menyusul.

## 3. Rancangan

### 3.1 Data baru: rencana kerja menempel di `fop_tasks`

Bukan tabel baru — rencana kerja selalu milik satu Task FOP, siklus hidupnya sama (dibuat FOP, dipakai sekali oleh laporan, lalu task selesai).

```
fop_tasks
  infra_plan_package_id    FK infrastructure_action_packages nullable restrictOnDelete
  infra_plan_action_type   string(20) nullable   -- kunci TaskInfrastructureActionService::ACTION_LABELS, termasuk cable_*
```

Migrasi `2026_11_25_150000_add_infra_plan_to_fop_tasks_table`. **Mode tidak disimpan** — diturunkan dari kolom yang terisi (paket → `package`, tindakan → `single_action`, keduanya kosong → `undecided`), supaya tidak ada kombinasi bertentangan. Judul tetap di kolom `tugas` yang sudah ada (tidak ada kolom judul baru). Logika di `app/Services/FopTaskInfrastructurePlanService.php`.

- `restrictOnDelete` pada paket: paket yang sedang direncanakan task aktif tidak boleh dinonaktifkan tanpa sadar — ikut pola CLAUDE.md "FK induk → riwayat = restrict".
- Validasi (input form `infra_plan_mode` + dua kolom): paket wajib kalau mode `package` dan harus **aktif** saat dipilih baru — paket rencana lama yang belakangan dinonaktifkan tidak memblokir Edit field lain; tindakan wajib kalau mode `single_action`.
- Hanya **INFR REQ**. O-REQ tidak punya baris tindakan di laporan → rencana dibuang (dikosongkan) untuk kategori lain, termasuk saat tipe task diubah.

### 3.2 Form Task FOP — mode INFR REQ

Di blok `x-show="isInfraCategory && !isTicketMode"` (sudah ada, tempat kotak cari titik/kabel ADHOC-323/326):

- **Desa**: `x-show="!isTicketMode && !isInfraCategory"` — disembunyikan untuk INFR, dikirim kosong (kolom sudah nullable di task pelanggan lain, cek migrasi sebelum eksekusi).
- **Penugasan/Pelanggan**: untuk INFR berganti label "Judul tugas (opsional — kosong = dibuat otomatis)", tanpa cari pelanggan. Kosong → server menyusun `"{rencana} · {kabel atau titik}"` setelah scope diterapkan (mis. `Pasang ODP baru · ODP-A`, tanpa rencana `Pekerjaan jaringan · …`). Di Edit, mengosongkan judul = minta dihitung ulang. O-REQ tetap wajib judul.
- **Blok baru "Rencana pekerjaan"**, di bawah kotak titik/kabel yang sudah ada:
  ```
  ( ) Pakai paket        [dropdown paket aktif, dari InfrastructureActionPackageService::forReport()]
  ( ) Tindakan tunggal   [dropdown jenis tindakan — sama daftar dengan actionNames() di laporan]
  ( ) Belum pasti        [default; teknisi tentukan sendiri saat laporan]
  ```
  Pilihan paket aktif (id + nama) dan jenis tindakan **ditanam di halaman** lewat `FopTaskInfrastructurePlanService::formOptions()` — paket biasanya puluhan, jadi endpoint cari tidak perlu, dan FOP tidak butuh akses menu Paket Aksi.
- Hidden input baru: `infra_plan_mode`, `infra_plan_package_id`, `infra_plan_action_type` — dikirim server-rendered seperti pola `scope_*_id` yang sudah ada, bukan dirakit client-side.

### 3.3 Controller FOP

- `FopTaskController@store/update`: `tugas` wajib kecuali INFR; `village_id` wajib kecuali O-REQ/INFR; aturan rencana dari `FopTaskInfrastructurePlanService::rules()`. Tidak mengubah alur titik/kabel (§3 rancangan ruas kabel).
- Judul otomatis dihitung **sebelum** Task teknisi dibuat (judul Task = `"FOP: {tugas}"`).

### 3.4 Laporan teknisi — baca rencana, bukan menebak

`TaskMaintenanceController::report()` sudah mengoper `$infraScope`/`$infraCables`/`$infraPackages` — tambah satu key `infraPlan`:

```php
'infraPlan' => $fopTask ? [
    'mode' => $fopTask->infra_plan_mode,
    'package_id' => $fopTask->infra_plan_package_id,
    'action_type' => $fopTask->infra_plan_action_type,
] : null,
```

Di `infrastructureReport()` JS, saat form pertama kali dibuka (`rows.length === 0`, bukan hasil `old()` dari validasi gagal):
- `mode === 'package'` → jalankan `applyPackage(plan.package_id)` otomatis, tampilkan banner "Rencana FOP: paket «X» sudah ditambahkan di bawah — periksa dan koreksi sesuai lapangan."
- `mode === 'single_action'` → `addAction(plan.action_type)` otomatis, banner serupa.
- `mode === 'undecided'` atau tidak ada FopTask → perilaku sekarang, tidak berubah.

Baris yang dibuat otomatis **tidak dikunci** — tetap bisa diubah/dihapus, dan teknisi tetap bisa menambah tindakan lain lewat "Tindakan lain" (lihat §3.5). Ini menjaga keputusan §2.4.

### 3.5 Laporan teknisi — ringkas tampilan (fase 2)

Perubahan tampilan murni, tanpa data baru:
- Daftar 9 tombol tindakan dipecah **Tindakan utama** (3–4 yang relevan, atau yang ada di rencana FOP) + "Tindakan lain" collapsed.
- Koreksi/cabut material dan "Titik jaringan lama" dipindah ke satu toggle "Lanjutan", bukan tombol setara di baris yang sama.
- Baris tindakan tampil ringkas dulu (judul + ringkasan satu baris, mis. "Box ODP · SN-10 · ODP-A"), buka penuh saat diklik.
- "Hasil tindakan" per baris dihapus — ringkasan wajib di atas sudah cukup (ini pola yang sama dipakai modul lain, bukan hal baru); kalau teknisi mau detail per baris, pakai "Catatan baris" singkat opsional, bukan textarea penuh.

Scope fase 2 lebih besar (rewrite sebagian render baris) — dikerjakan setelah fase 1 terbukti jalan di lapangan, supaya kalau ada yang salah, gampang dipisahkan penyebabnya.

### 3.6 Fase 2 — yang dikerjakan & hasil ukur (2026-11-25)

Disetujui user sekaligus dengan dua usulan tambahan dari analisa (ringkasan otomatis, foto pengukuran disembunyikan):

1. **Tindakan utama** `PRIMARY_ACTIONS` = Periksa, Pasang barang, Pasang kabel, **Perbaikan kabel** (keputusan user 2026-11-25: menggantikan Sambung port — gangguan FO putus datang mendadak tanpa rencana, Sambung port hampir selalu bagian pembangunan yang direncanakan). Tindakan rencana FOP & yang sudah ada di baris ikut naik. Sisanya di "Tindakan lain (N)". Belum berbasis data — hitung ulang per `action_type` setelah ±1 bulan produksi.
2. **Opsi lanjutan**: tombol "Koreksi / cabut material" dan tautan "Titik jaringan lama" tersembunyi sampai "Opsi lanjutan" dibuka (atau form kembali dalam mode itu).
3. **Akordeon baris**: satu baris terbuka (`openKey`); baris tertutup = nama + ringkasan (barang · lokasi) + ✓ Lengkap / ⚠ Belum lengkap. Pesan per baris dari `rowError()` (diekstrak dari `validate()`, pesan tidak berubah). Validasi gagal membuka baris yang salah. Isi baris tertutup memakai `x-show`, jadi **tetap terkirim**.
4. **"Hasil tindakan"** → "+ Catatan untuk tindakan ini" (field & nama input sama, `result_note`).
5. ~~**Ringkasan otomatis**~~ — **dicabut 2026-11-28** (keputusan user): "01 · Ringkasan pekerjaan" selalu tampil & wajib diketik teknisi; Tinjau tidak lagi mengisinya dari baris tindakan (`autoSummary()`/`summaryVisible()` dihapus).
6. **Foto pengukuran** dipindah ke "Foto tambahan" (`<details>`), tidak dihapus. Bagian material pelanggan tidak diubah: sudah tertutup dan hanya tampil bila task punya pelanggan.

Tambahan dari pengukuran (bukan di daftar awal, ditemukan saat mengukur):
- **Lokasi kerja dari FOP** cukup satu baris + "Ubah" bila scope lebih dalam dari Cabang (dulu cascade ±715px walau terkunci).
- **Kotak paket** tertutup bila baris sudah ada; pemberitahuan & peringatan stok tetap di luar kotak.
- **Panel "Aset terpasang"** per baris hanya untuk Periksa/Cabut/Ganti.

Hasil ukur (Chromium headless, 390px, skenario sama dengan diagnosa: rencana paket 3 baris + Sambung port):

| | Sebelum | Sesudah |
|---|---|---|
| Isian tampil | 29 | **7** (4 bila semua baris tertutup) |
| Tinggi form | — (diagnosa mengukur tinggi halaman: ±8,1 layar) | ±3,5 layar (±2,9 bila semua baris tertutup) |
| Baris tindakan terbuka / tertutup | ±850px / — | ±650–680px / ±100–120px |

**Uji alur FO putus ujung-ke-ujung** (rencana FOP "Perbaikan kabel" pada kabel Gangguan): laporan terbuka dengan baris sudah ✓ Lengkap → **2 ketukan** (Tinjau → Kirim), ringkasan otomatis `Perbaikan kabel: Kabel DC-… · ODP-A → ODP-B.`. Isian yang ditangkap dari Chromium dipakai apa adanya di test PHP `laporan_fo_putus_dari_rencana_fop_diterima_persis_seperti_isian_browser` → diterima, kabel kembali Aktif, task selesai, stok tidak berubah.

Celah yang ditemukan dari uji itu & ditutup: Perbaikan kabel pada kabel yang **belum terpasang** (status Rencana) dulu tampil ✓ lalu ditolak server setelah Kirim. Sekarang ditolak di dua tempat lebih awal: FOP saat menyimpan rencana (`FopTaskInfrastructurePlanService::assertCableCanBeRepaired()`) dan laporan menandai ⚠ sebelum Tinjau (`rowError()`, status kabel ikut di payload). Ringkasan kabel juga tidak lagi menulis nama kabel dua kali.

Sesudah Fase 2 target ±2 layar belum tercapai (form 2893px ≈ 3,4 layar); sisa terbesar: satu baris terbuka (±650px), Tugas dari FOP + Ringkasan (±500px), Bukti (±260px). Catatan cara ukur: angka diagnosa awal memakai tinggi halaman, angka di sini tinggi `<form>` — tidak persis sebanding.

### 3.7 Perampingan lanjutan (2026-11-25, perintah user "kerjakan")

Diukur ulang di 390×844 dengan fixture rencana paket «Pasang ODP baru» (3 baris, satu terbuka). Tiap bagian yang dipangkas = informasi yang sudah tampil di tempat lain atau belum dibutuhkan saat itu — tidak ada isian yang dihapus:

| Bagian | Sebelum | Sesudah | Cara |
|---|---|---|---|
| Tugas dari FOP | 249px | 113px | 4 blok bertumpuk → 2–3 baris padat |
| 01 · Ringkasan | 258px | 141px | textarea dilipat jadi "Disusun otomatis… · Tulis sendiri" selama ada tindakan & ringkasan kosong (`summaryVisible()`); tetap di DOM |
| Pemilih jalur | ±230px | 40px | dilipat jadi "Jalur: Tindakan di jaringan · Ganti jalur" begitu ada baris (`modeChooserVisible()`) |
| Tombol tindakan | 300px | 101px | sudah ada baris → 2 kolom tanpa deskripsi, judul "Tambah tindakan" |
| Notice paket | ±60px | 0 | dihapus saat paket berasal dari rencana (notice rencana sudah bicara) |
| Lokasi baris warisan | 162px | 40px | satu baris "Lokasi: ODP-A · sama dengan lokasi kerja · Lokasi lain"; input `loc_*` tetap di DOM |
| Barang satuan + Jumlah | 135px | 68px | sebaris |
| Ringkasan baris tertutup | 3 baris | 2 baris | lokasi warisan = titik terakhir saja |

Hasil: **form 2893 → 1835px (≈ 2,2 layar)** untuk paket 3 baris; skenario FO putus (1 baris rencana) **1206px (≈ 1,4 layar)**, tetap 2 ketukan sampai kirim. Target ±2 layar tercapai untuk alur umum; paket besar (≥5 baris) masih lebih panjang karena tiap baris tertutup ±100px.

### 3.8 Paket dibuang (2026-11-26, keputusan user)

**Kondisi:** rencana punya 3 mode — Pakai paket / Satu tindakan / Belum pasti. Mode paket bergantung pada Master Paket (ADHOC-329) yang harus disusun dulu (barang, jumlah, kabel per paket).

**Akar masalah:** dari sisi FOP, menjadwalkan satu task INFR jadi terasa butuh 3 langkah persiapan (Master Node → Master Paket → jadwal), padahal yang dibutuhkan teknisi cuma "kerjakan apa". Paket hanya mempercepat isian teknisi untuk pekerjaan berulang, tapi biayanya ditanggung FOP/admin di depan.

**Keputusan user:** Paket Aksi dihapus total. Rencana Pekerjaan = **Satu tindakan** atau **Belum pasti** (default). Yang tetap: area kerja opsional, judul otomatis, teknisi bebas menambah/menghapus tindakan, Perbaikan kabel pada kabel belum terpasang tetap ditolak di FOP. Kolom tinggal `infra_plan_action_type`; mode diturunkan dari terisi/tidaknya.

Bagian lain dokumen ini yang menyebut paket (§2, §3.1–3.4, §3.6–3.7) adalah catatan sejarah; angka ukur §3.7 memakai fixture paket 3 baris — alur FO putus (1206px, 2 ketukan) tetap berlaku dan diuji ulang 2026-11-26.

## 4. Urutan kerja

| Fase | Isi | Kenapa duluan |
|---|---|---|
| 1 | §3.1–§3.4: kolom `infra_plan_*`, form FOP (sembunyikan Desa, judul otomatis, blok Rencana pekerjaan), laporan baca rencana & auto-isi | Akar masalah — tanpa ini, fase 2 cuma mempercantik laporan yang isinya tetap harus disusun ulang dari nol |
| 2 | §3.5: ringkas tampilan baris tindakan & daftar tindakan | Perbaikan UX murni, aman dikerjakan terpisah dan dites sendiri |

## 5. Di luar cakupan

- Tidak mengubah aturan scope/ownership titik & kabel (ADHOC-323, 325, 326) — rencana kerja cuma menambah "apa", bukan "di mana".
- Tidak menyentuh task pelanggan (MTN/C-REQ/SURVEY/PSB/DEAC) — field baru hanya aktif untuk O-REQ/INFR.
- QR label node, paket yang bikin node baru — tetap di luar cakupan (lihat §5/§8 `analisa-penyederhanaan-infrastruktur-skala-10k.md`).

## 6. Risiko

- **Desa disembunyikan untuk INFR**: perlu dicek dulu apakah ada rekap/filter yang mengandalkan `village_id` terisi untuk task INFR sebelum field benar-benar dihapus dari tampilan (§2.2). Kalau ada, saya laporkan sebelum eksekusi, bukan setelah.
- **Judul otomatis vs manual**: kalau FOP sering override manual, berarti rumus judulnya kurang cocok — perlu dipantau sesudah rilis, bukan dites otomatis (tidak ada cara mengetes "enak dibaca").
- **Rencana vs kenyataan lapangan beda total** (mis. FOP rencanakan Pasang, ternyata di lapangan harus Bongkar dulu): karena baris tetap bisa dihapus/diubah dan "Tindakan lain" tetap ada, ini bukan jalan buntu — hanya rencana yang terbuang, bukan laporan yang terkunci.

## 7. Rujukan kode

- Form FOP: `resources/views/fop_tasks/index.blade.php` (blok `isInfraCategory`, `infraScopeLevels`, `infraCable`).
- Controller FOP: `app/Http/Controllers/FopTaskController.php`, `app/Services/FopTaskInfrastructureScopeService.php`.
- Laporan: `app/Http/Controllers/TaskMaintenanceController.php::report()`, `resources/js/task-infrastructure-report.js`, `resources/views/tasks/infrastructure-report.blade.php`.
- Paket Aksi: `app/Services/InfrastructureActionPackageService.php` (ADHOC-329).
- Pengukuran UX di dokumen ini: diambil langsung dari render halaman asli lewat test feature + Playwright Chromium headless (lihat percakapan 2026-11-25), bukan perkiraan.
