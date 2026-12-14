# Rancangan Thumbnail untuk Tampilan Foto (Halaman Berat di Sinyal Lemah)

**Status:** Dikoding 2026-12-10 sebagai **ADHOC-373** (lokal, belum commit) atas permintaan
user. Dibuat 2026-12-09 setelah uji Lapis 1 kompresi (ADHOC-366). Ringkasan implementasi: §9.
**Dokumen terkait:** `rancangan-kompresi-foto-sisi-perangkat.md` (sisi **upload**). Dokumen
ini mengurus sisi **tampil**: foto yang sudah tersimpan dibuka lagi oleh verifikator,
admin, FOP, atau teknisi lain.

---

## 1. Diagnosa awal — kondisi sekarang

### 1.1 Gejala (dilaporkan user 2026-12-09)

Upload foto di form survey sudah lancar setelah kompresi di HP. Tapi membuka pelanggan
uji **RQ001611 "TESTING 120 ABC 11!1"** di halaman **Verifikasi** dan **Pemasangan**
dengan jaringan *Slow 4G*: foto muncul lambat, halaman terasa "render berat".

### 1.2 Alur tampil foto hari ini

1. Foto disimpan di disk `public` oleh `FileUploadService::upload*()` (ukuran file apa
   adanya — sejak ADHOC-366 hasil kompres HP ≤ ±1 MB; foto lama bisa 3–5 MB).
2. Blade membangun URL lewat helper `foto_publik($path)` (`app/Helpers/helpers.php`), yang
   mengembalikan `asset('storage/'.$path)` — **URL file asli**.
3. Tag `<img src="{{ $surveyPhotoUrl }}" class="max-h-48 …">` lalu mengecilkan foto
   **hanya lewat CSS**. Browser tetap mengunduh file lengkap, baru memperkecilnya di layar.
4. Klik foto → `openPhotoLightbox(url)` menampilkan file yang sama dalam ukuran besar.
5. nginx melayani `/storage/` langsung dengan `Cache-Control: public, max-age=31536000,
   immutable` — kunjungan **kedua** ke foto yang sama cepat (cache browser), kunjungan
   **pertama** tetap menanggung unduhan penuh.

### 1.3 Pengukuran (2026-12-09, Chromium, throttling DevTools "Slow 4G": 1,6 Mbps / 150 ms)

| Pelanggan RQ001611 | Nilai |
|---|---|
| Foto | `survey_photo` + `house_photo`, masing-masing **892 KB**, 1536×2048 |
| Ukuran tampil di halaman Verifikasi | **144×192 px** (≈ 1% piksel yang diunduh) |
| Total diunduh | **1,8 MB** |
| Waktu sampai kedua foto tampil | **9,3 detik** |
| Thumbnail 480 px (JPEG q 80, diukur dari foto yang sama) | **±50 KB** per foto (384 px: ±33 KB) |

Catatan pengukuran: login ke aplikasi dev gagal (akun e2e), jadi diukur dengan halaman
uji yang memuat **URL foto yang sama persis** dengan ukuran kotak tampil yang sama
(`max-height:192px`). Ini mengukur unduhan foto, bukan sisa halaman (CSS/JS/HTML).

### 1.4 Akar masalah

**Foto ukuran penuh dipakai untuk tampilan kecil.** Tidak ada versi kecil (thumbnail) di
mana pun. Kompresi di HP (ADHOC-366) menurunkan foto 5–12 MB → ≤ 1 MB, tapi 1 MB tetap
±18× lebih besar daripada yang dibutuhkan kotak 192 px.

Dampaknya berlipat karena satu halaman memuat banyak foto:

| Halaman | Foto per pelanggan | Perkiraan unduhan pertama (foto ±900 KB) | Slow 4G |
|---|---|---|---|
| Verifikasi Survey | 2 (ODP, rumah) | ±1,8 MB | ±9 detik (terukur) |
| Verifikasi Pemasangan | sampai 6 (survey 2, pemasangan, kontrak, tanda tangan, speedtest) | ±5,4 MB | ±28 detik |
| Foto **lama** (sebelum ADHOC-366, 3–5 MB) | sama | 10–30 MB | 1–2,5 menit |

### 1.4b Temuan tambahan 2026-12-10: Detail Pelanggan

User melaporkan halaman **Detail Pelanggan** juga lemot. Tab di sana sudah dimuat malas
(`<template x-if>` per tab), tapi saat tab dibuka:

1. Tab **Dokumen & Berkas** merender grid 6 foto lapangan (`_field-photo-grid`: ODP, rumah,
   pemasangan, kontrak, TTD, speedtest) — semuanya file asli, kotak cuma 128 px.
   Grid yang sama juga dipakai tab Survey & Pemasangan.
2. Kartu dokumen pelanggan (`customer_documents`) memuat `<img src="customers.documents.show">`
   — file asli **lewat PHP** (`Storage::response`) **tanpa header cache**, jadi diunduh ulang
   setiap kali halaman dibuka, tidak seperti `/storage/` yang di-cache nginx.
3. Mode pencarian (`searchActive`) memasang SEMUA tab sekaligus → semua foto di atas
   terunduh bersamaan.

Foto penarikan alat (disk privat `local`, lewat `DeviceRetrievalPhotoController`) punya
masalah yang sama dengan butir 2 di 6 halaman (Review Penarikan, Detail Task, Riwayat FOP,
Gudang retur/pengambilan).

### 1.5 Halaman yang menampilkan foto (inventaris awal, cocokkan ulang saat implementasi)

Memakai `foto_publik()`:
`verifications/admin`, `installations/report`, `tasks/show`, `tasks/creq-billing/show`,
`customers/edit`, `customers/partials/_field-photo-grid`,
`customers/partials/_document-preview-modal`.

Memakai URL lain: `tasks/partials/device-retrieval-report` (`$retrieval->photoUrl()`),
`fop_tasks/history_detail`, `warehouse/history/index`, `warehouse/retrievals/index`.
Lampiran tiket (disk `local`, lewat `TicketController::download()`) dan bukti setor
kas (disk `local`) **tidak** dilayani nginx — di luar lingkup tahap awal.

---

## 2. Target

- Tampilan kecil memuat **thumbnail ±30–80 KB**, bukan file asli.
- Foto asli **tetap utuh** dan baru diunduh saat diklik (lightbox) — verifikator masih bisa
  zoom untuk membaca SN, angka OPM, tanda tangan.
- Foto yang belum terlihat di layar tidak ikut diunduh di awal (`loading="lazy"`).
- Foto lama ikut cepat (dibuatkan thumbnail sekali jalan).
- Tidak ada halaman yang rusak bila thumbnail belum ada — jatuh ke foto asli.

Perkiraan: Verifikasi Survey ±1,8 MB / 9,3 detik → ±100 KB / ±1 detik; Verifikasi
Pemasangan ±5,4 MB → ±300 KB.

---

## 3. Solusi

### 3.1 Thumbnail dibuat saat foto disimpan (bukan saat dibuka)

- Setelah `FileUploadService` menyimpan foto ke disk `public`, buat thumbnail di path
  turunan yang pasti: `thumbs/{path asli tanpa ekstensi}.jpg`
  (mis. `surveys/odp/odp_RQ001611_….jpg` → `thumbs/surveys/odp/odp_RQ001611_….jpg`).
- Isi: sisi terpanjang **480 px** (usulan, lihat §5), JPEG q 80, latar putih untuk PNG.
- Pakai **GD** (sudah terpasang di image dev & prod, lengkap JPEG/PNG/WebP; `exif` juga
  ada). Tidak menambah dependency.
- **Orientasi EXIF wajib diterapkan** (`exif_read_data` → rotasi). Foto hasil kompres HP
  sudah tegak (canvas), tapi **foto lama** masih menyimpan Orientation di EXIF — GD
  mengabaikannya, sehingga tanpa koreksi thumbnail tampil miring sementara foto aslinya
  (di browser) tegak.
- Gagal membuat thumbnail (file rusak, memori) **tidak boleh** menggagalkan simpan
  laporan: catat di log, halaman jatuh ke foto asli.
- Sinkron di request simpan: foto ≤ 2048 px (hasil ADHOC-366) diproses GD dalam puluhan
  milidetik. Tidak perlu queue di tahap awal.

### 3.2 Helper tampil: `foto_thumb($path)`

- Helper baru di samping `foto_publik()`: kembalikan URL thumbnail bila ada, **kalau tidak
  ada jatuh ke `foto_publik($path)`**. Satu titik keputusan, tidak ada `if` di Blade.
- **Cache-busting:** nginx memberi `immutable` setahun pada `/storage/`. Bila foto diganti
  dengan nama file yang sama, browser bisa terus menampilkan thumbnail lama. URL thumbnail
  diberi versi dari waktu modifikasi file: `…/thumbs/…jpg?v={mtime}`.
  (Masalah yang sama sebenarnya sudah ada pada foto asli hari ini — lihat §6.)

### 3.3 Perubahan Blade

```blade
{{-- sebelum --}}
<img src="{{ $surveyPhotoUrl }}" class="max-h-48 …" onclick="openPhotoLightbox('{{ $surveyPhotoUrl }}', …)">

{{-- sesudah --}}
<img src="{{ foto_thumb($survey->survey_photo) }}" loading="lazy" decoding="async"
     class="max-h-48 …" onclick="openPhotoLightbox('{{ $surveyPhotoUrl }}', …)">
```

`src` = thumbnail; lightbox tetap URL asli. `loading="lazy"` + `decoding="async"` untuk
semua foto di bawah lipatan layar.

### 3.4 Thumbnail untuk foto lama

Perintah artisan sekali jalan (mis. `photos:thumbnails`): pindai disk `public` untuk
folder foto yang diketahui, buat thumbnail yang belum ada, idempoten (aman diulang),
`--dry-run` untuk menghitung dulu. Dijalankan di prod setelah deploy; berjalan bertahap
(chunk) supaya tidak membebani server.

### 3.5 Penghapusan & penggantian foto

Saat foto diganti/dihapus lewat jalur yang ada, thumbnail ikut dihapus/dibuat ulang.
Inventaris semua jalur hapus/ganti foto wajib dibuat sebelum coding (grep `Storage::…
->delete(` pada path foto). Thumbnail yatim tidak berbahaya (tidak ditampilkan), tapi
memakan disk.

### 3.6 Alternatif yang dipertimbangkan dan ditolak

| Alternatif | Kenapa tidak |
|---|---|
| Thumbnail dibuat saat dibuka (route PHP + cache) | Kunjungan pertama justru lebih lambat (PHP resize di request), butuh route baru + pengamanan path + perlindungan beban; thumbnail saat simpan lebih sederhana dan dilayani nginx statis. |
| HP membuat & meng-upload thumbnail sendiri | Menambah upload di jalur teknisi (sinyal lemah) dan mengubah semua form/controller; foto lama tetap tidak tertolong. |
| `srcset` beberapa ukuran | Berlebihan untuk kotak tampil yang ukurannya tetap; satu thumbnail cukup. |
| Hanya `loading="lazy"` | Membantu foto di bawah layar, tapi foto yang terlihat tetap diunduh penuh — akar masalah tidak tersentuh. |

---

## 4. Tahapan yang diusulkan

1. **Tahap 1 (keluhan user):** `FileUploadService` jalur survey & pemasangan + helper
   `foto_thumb()` + Blade `verifications/admin` dan `installations/report` + perintah
   thumbnail foto lama.
2. **Tahap 2:** halaman lain di inventaris §1.5 (`tasks/show`, `creq-billing`, data
   pelanggan, penarikan alat, gudang, riwayat FOP) dengan pola yang sama.
3. Lampiran disk `local` (tiket, bukti setor) — rancangan terpisah bila memang terasa
   lambat; aksesnya lewat controller, bukan nginx.

---

## 5. Keputusan yang perlu dari user

1. ✅ **Ukuran thumbnail (user 2026-12-10): 480 px.** Usulan awal: 480 px (±50 KB) atau 640 px (±80 KB, lebih tajam di layar HP
   resolusi tinggi). Usulan: 480 px — kotak tampil terbesar saat ini 192 px tinggi, 480 px
   masih ±2,5× lebih tajam dari yang dibutuhkan.
2. ✅ **Lingkup (user 2026-12-10): langsung SEMUA halaman foto** — tahapan §4 dilebur jadi
   satu ADHOC-373.
3. ⏳ **(masih terbuka) Waktu menjalankan pembuatan thumbnail foto lama di prod** (beban CPU/disk sesaat).

---

## 6. Risiko & hal yang wajib diverifikasi sebelum coding

| Risiko | Mitigasi / cek |
|---|---|
| Thumbnail foto lama miring (EXIF diabaikan GD) | Terapkan Orientation EXIF saat membuat thumbnail; uji dengan foto ber-Orientation 6 |
| Foto diganti dengan nama sama → browser memakai cache `immutable` lama | `?v={mtime}` di URL thumbnail. **Temuan sampingan:** foto asli hari ini kena risiko yang sama — cek apakah `getUniqueFileName()` selalu memberi nama baru saat foto diganti |
| Disk bertambah | ±50 KB × jumlah foto (2.419 foto di dev ≈ 120 MB); kecil dibanding foto asli |
| Pembuatan thumbnail gagal | Tidak menggagalkan simpan; helper jatuh ke foto asli; log untuk ditelusuri |
| Storage dev berbeda dari host | File foto di dev ada di volume container, bukan di `storage/app/public` host — perintah & test harus jalan di container |
| Perubahan Blade merusak lightbox | Lightbox tetap memakai URL asli; uji klik di halaman |

## 7. Kriteria penerimaan

- Verifikasi Survey pelanggan RQ001611 di Slow 4G: total foto yang diunduh saat halaman
  dibuka ≤ ±150 KB; foto tampil ≤ ±2 detik.
- Klik foto → lightbox memuat foto asli (tajam, bisa dibaca).
- Foto tanpa thumbnail tetap tampil (fallback ke asli).
- Foto lama ber-EXIF Orientation tampil tegak di thumbnail.
- Foto diganti → thumbnail ikut baru (tidak tertahan cache).
- Test: feature test simpan foto survey/pemasangan → thumbnail ada & dimensinya benar;
  unit/feature test helper `foto_thumb()` (ada/tidak ada thumbnail); test perintah
  backfill (idempoten, `--dry-run`); uji browser terukur dengan throttling Slow 4G.

## 8. Ruang lingkup file (perkiraan)

- Baru: service pembuat thumbnail (mis. `app/Services/PhotoThumbnailService.php`),
  perintah artisan backfill, test.
- Ubah: `app/Services/FileUploadService.php`, `app/Helpers/helpers.php`
  (`foto_thumb()`), `resources/views/verifications/admin.blade.php`,
  `resources/views/installations/report.blade.php` (tahap 1).
- Tidak diubah: `foto_publik()` (tetap URL asli untuk lightbox & unduh), kolom database
  (path thumbnail diturunkan dari path asli, tanpa kolom baru), aturan bisnis verifikasi.


---

## 9. Implementasi (ADHOC-373, 2026-12-10)

Perbedaan dari rancangan di atas ditandai **(beda)**.

| Bagian | Isi |
|---|---|
| Pembuat thumbnail | `app/Services/PhotoThumbnailService.php` — GD, sisi terpanjang 480 px, JPEG q80, latar putih, EXIF Orientation 3/6/8 diterapkan SETELAH diperkecil (memutar 48 MP butuh salinan ±240 MB), foto dilewati hanya kalau tidak muat di `memory_limit` aktual (±5 byte/piksel + cadangan 48 MB; dulu batas tetap 40 MP → foto HP 6000×8000 gagal di staging 2026-12-10), tidak pernah melempar. |
| Path | **(beda)** `thumbs/{path asli lengkap}.jpg` — ekstensi asli ikut (`a.png.jpg`) supaya `a.png` & `a.jpg` tidak berbagi thumbnail. Disimpan di **disk yang sama** dengan aslinya: foto privat → thumbnail privat. |
| Titik pembuatan | `FileUploadService::store()` — satu titik untuk semua method upload (survey, pemasangan, maintenance, registrasi/dokumen, kabel melintang, bukti bayar, bukti gudang, penarikan alat). Upload latar ADHOC-367 ikut, karena middleware mengubah token jadi `UploadedFile` lalu controller tetap memanggil `FileUploadService`. |
| Tampil (disk public) | Helper `foto_thumb($path)`: null kalau asli tidak ada (thumbnail yatim tidak ditampilkan), URL thumbnail `?v={mtime}` kalau ada, selain itu URL asli. |
| Tampil (privat) | **(tambahan)** `DeviceRetrievalPhotoController` & `CustomerDocumentController::show` menerima `?ukuran=thumb` (thumbnail kalau ada, kalau tidak asli) — izin & Region scope tidak berubah. URL dari model: `TaskDeviceRetrieval/DeviceRetrievalLog::photoThumbUrl()`, `CustomerDocument::thumbUrl()`. URL berversi (`v` = sidik path) mendapat `Cache-Control: private, max-age=604800`; URL asli tanpa `v` tetap seperti dulu. |
| View | `src` kotak kecil → thumbnail + `loading="lazy" decoding="async"`; lightbox/pratinjau/tautan tetap asli. Diubah: `verifications/admin`, `installations/report`, `tasks/show`, `tasks/creq-billing/show`, `tasks/partials/device-retrieval-report`, `customers/edit`, `customers/show` (kartu dokumen), `customers/partials/_field-photo-grid`, `fop_tasks/history_detail`, `device_retrieval_reviews/_attempt`, `warehouse/retrievals/index`, `warehouse/returns/index`, `warehouse/returns/receive`, `warehouse/history/index` (drawer bukti: thumbnail, klik buka asli). Halaman yang hanya memberi **tautan** ("Foto ODP →", bukti bayar, kabel melintang) tidak diubah — tautan tidak mengunduh apa pun sampai diklik. |
| Foto lama | `php artisan photos:thumbnails [--dry-run] [--force]` — public: semua gambar kecuali `thumbs/` dan `device-retrieval/` (sisa foto privat yang belum dipindah; jangan bikin salinan publik); local: hanya `device-retrieval/`. Idempoten (lewati kalau thumbnail ≥ umur asli). Dry-run dev 2026-12-10: 1.044 foto. |
| Hapus | `DeviceRetrievalPhoto::delete()` (retensi 30 hari K5 + pembersihan foto saat simpan retur modem gagal) ikut menghapus thumbnail — foto lokasi pelanggan. Jalur hapus/ganti foto **public** lain tidak diubah: thumbnail yatim tidak pernah tampil (`foto_thumb()` cek asli dulu), cuma memakan disk ±50 KB. |
| Test | `FotoTampilanKecilMemakaiThumbnailTest` (8), `FotoPenarikanAlatThumbnailPrivatTest` (2); assertion `<img src>` di `DeviceRetrievalHistoryAndWalkInTest` disesuaikan ke URL thumbnail. |

**Belum dikerjakan / belum terverifikasi**

- Uji browser terukur Slow 4G (kriteria §7) — login dev gagal di sesi sebelumnya; ulangi setelah backfill.
- Backfill belum dijalankan di dev maupun prod (keputusan §5 butir 3).
- PDF di kartu dokumen masih `<object>` yang memuat seluruh PDF — di luar lingkup thumbnail gambar.
- Lampiran tiket & bukti setor (disk `local`) tetap tanpa thumbnail — hanya tautan.
