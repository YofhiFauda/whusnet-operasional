# Rancangan Kompresi Foto di Perangkat + Upload Latar untuk Teknisi Sinyal Lemah

**Status (2026-12-09):**

| Lapis | Isi | Status |
|---|---|---|
| 1 | Kompres foto di HP sebelum upload | **Dikoding — ADHOC-366** (lokal, belum commit). Survey dicoba user: lancar. |
| 2 | Upload latar per foto + tahan refresh (pilot Pemasangan & Maintenance) | **Dikoding — ADHOC-367** (lokal, belum commit) |
| 3 | Draft isian teks + kirim foto saat halaman tertutup (Background Sync) | **Dikoding — ADHOC-368** (lokal, belum commit). "Simpan & kirim nanti" ditolak user |

**Dokumen terkait:**
- `rancangan-thumbnail-tampilan-foto.md` — sisi **tampil** (halaman Verifikasi/Pemasangan
  berat karena foto ukuran penuh dipakai untuk kotak kecil). Ditunda atas keputusan user
  2026-12-09: fokus kompresi dulu.
- `rancangan-standarisasi-upload-foto-webp.md` (2026-10-29) — kompres **di server**. Tidak
  dikerjakan: kompres di server tidak mengurangi waktu upload teknisi. Keputusan "simpan
  sebagai WebP" di dokumen itu **tidak berlaku** (lihat §3.1).

---

## 1. Diagnosa awal — kondisi sebelum ADHOC-366

### 1.1 Alur upload foto

1. Teknisi buka form laporan (mis. `tasks/maintenance-report`, `installations/report`,
   `surveys/report`). Form adalah `<form method="POST" enctype="multipart/form-data">`
   biasa — **satu request** berisi semua field teks + semua foto.
2. Saat tap input foto di HP, `resources/js/image-source-picker.js` menampilkan pilihan
   Kamera/Galeri. Picker hanya mengatur `accept`/`capture`; **file tidak disentuh**.
3. Foto kamera HP (12–50 MP, 3–12 MB, makin besar di HP baru) dikirim apa adanya saat
   tombol Simpan ditekan.
4. Server memvalidasi `image|max:5120` (`app/Support/UploadLimit.php`, satu sumber batas
   5 MB sejak 2026-11-14), lalu `FileUploadService::upload*()` menyimpan dengan `storeAs()`
   **tanpa resize/konversi/kompresi**.

### 1.2 Kenapa terasa lemot di daerah susah sinyal

| Akar masalah | Akibat di lapangan |
|---|---|
| **Byte foto penuh lewat jaringan teknisi.** Uplink 3G/4G pinggiran sering 0,2–1 Mbps. | 1 foto 5 MB ≈ 40–200 detik. Form pemasangan dengan 4–5 foto ≈ 20–25 MB ≈ 3–15 menit. |
| **Semua foto + teks dalam satu request.** Upload baru mulai saat Simpan ditekan. | Teknisi menatap layar loading. Sinyal putus di menit ke-4 → **seluruh request gagal**, semua foto diulang dari nol. |
| **`back()->withInput()` tidak mengembalikan file.** | Gagal validasi / timeout = pilih ulang semua foto. |
| **Batas 5 MB vs foto HP baru 6–12 MB.** | Foto ditolak server *setelah* upload selesai — waktu & kuota terbuang. |
| **Tidak ada kompresi.** | Disk tumbuh ±3–5 MB per foto. |

### 1.3 Pelajaran dari kompresi yang pernah dicoba user (bukan di repo ini)

Urutan **upload dulu (5 MB penuh) → baru dikompres** menghasilkan: **layar blank** (dikira
website macet), **refresh/HP mati = foto hilang**, dan 5 MB tetap lewat jaringan.
Rancangan ini wajib menghindari ketiganya.

**Kesimpulan diagnosa:** bottleneck ada di **ruas jaringan HP → server**. Solusinya
(a) mengecilkan foto **di HP sebelum dikirim** (Lapis 1), dan (b) **memisahkan**
pengiriman foto dari tombol Simpan supaya upload jalan di belakang dan tahan putus
sinyal (Lapis 2).

---

## 2. Target

- File yang meninggalkan HP **≤ 1 MB** dari foto asal 3–12 MB, **dan tetap terbaca**
  (angka OPM meter, layar speedtest, tanda tangan, SN perangkat). Bila bertabrakan,
  keterbacaan menang.
- Layar **tidak pernah blank**; status tiap foto selalu terlihat.
- Teknisi **tidak menunggu** di tombol Simpan; foto sudah (atau hampir) terkirim.
- Sinyal putus / refresh / halaman tertutup **tidak membuang** foto yang sudah dikompres
  atau sudah terkirim.
- Tidak ada perubahan aturan bisnis modul.

---

## 3. Lapis 1 — Kompresi di perangkat (ADHOC-366, sudah dikoding)

File: `resources/js/image-compress.js` (di-import `resources/js/app.js`).

### 3.1 Cara kerja

1. Listener global `change` (fase capture) untuk **semua** `<input type="file">` — 24
   halaman foto ikut tanpa ubah Blade satu per satu. Opt-out: `data-no-compress`.
2. File yang diproses hanya foto raster **> 1 MB** (JPEG/PNG/WebP/HEIC). Foto ≤ 1 MB,
   PDF, GIF, SVG dibiarkan.
3. **Event `change` asli ditahan** (`stopImmediatePropagation`), foto dikompres, isi input
   diganti lewat `DataTransfer`, lalu `change` **dikirim ulang**. Alasannya: ada konsumen
   yang menyalin `File` saat change (Buat Tiket: `attachments = Array.from(files)` lalu
   `fetch` sendiri) — kalau change asli dibiarkan lewat, mereka memegang foto 8 MB.
   Konsekuensi: pratinjau halaman muncul setelah kompres selesai (±1–2 detik), tapi status
   "Memperkecil foto…" tampil seketika di bawah input.
4. Kompresi: buka foto dengan `<img>.decode()` (orientasi EXIF HP diikuti browser), gambar
   ke `<canvas>` dengan latar putih, simpan `canvas.toBlob('image/jpeg', q)`.
   **Tanpa Web Worker**: decode dan encode sudah asinkron di luar main thread; main thread
   hanya `drawImage` ≤ 2048 px.
5. **Format hasil JPEG** (keputusan user 2026-12-09), nama file berakhiran `.jpg`. Uji 18
   foto profil `teks`: WebP rata-rata ±516 KB vs JPEG ±607 KB (±18%); keduanya semua ≤ 1 MB.
   Selisih kecil, sedangkan JPEG pasti terbuka di mana saja (bukti diteruskan admin,
   penampil lama, iPhone lama). Latar putih karena JPEG tak punya alpha (PNG screenshot
   transparan tidak jadi hitam).
6. Profil (atribut per input `data-compress-profile`):

   | Profil | Awal | Lantai keterbacaan | Kapan |
   |---|---|---|---|
   | `teks` (**default**) | 2048 px, q 0,85 | 1600 px, q 0,75 | semua input, kecuali ditandai lain |
   | `umum` | 1600 px, q 0,80 | 1280 px, q 0,65 | opsional, mis. foto rumah |

   Default `teks` karena keterbacaan menang dan daftar field "bukti teks" di 24 halaman
   gampang basi. Urutan percobaan: turunkan kualitas 0,05 per langkah sampai lantai, lalu
   turunkan sisi. Di lantai masih > 1 MB → pakai hasil terkecil, **tidak dirusak lagi**
   (batas server 5 MB yang menjaga).
7. **Metadata EXIF (waktu/GPS) dibuang** (keputusan user 2026-12-09, opsi b). Waktu bukti =
   waktu upload di server.
8. Gagal kompres (HEIC di browser non-Safari, memori habis): asli **≤ 5 MB** dikirim apa
   adanya ("tidak bisa diperkecil, dikirim apa adanya"); asli **> 5 MB ditolak di HP**
   ("Ambil ulang dengan kamera bawaan") — teknisi tidak menunggu upload lalu ditolak server.
   Batas dibaca dari `<meta name="photo-upload-max-kb">` (`layouts/app.blade.php`, dari
   `UploadLimit::PHOTO_MAX_KB`), default 5120.
9. Penjaga submit: `submit` (fase capture) ditahan selama foto di form itu masih
   dikompres, lalu `requestSubmit()` setelah selesai. **Batas:** hanya submit yang memicu
   event `submit`. Halaman yang mengirim lewat `fetch` (Buat Tiket) atau `form.submit()`
   (Pemasangan, Speedtest) tidak tertahan — untuk dua yang terakhir ditutup di Lapis 2
   (§4.6).

### 3.2 Ikut diperbaiki di ADHOC-366

- `mimes` bukti pembayaran (`PaymentController`) dan bukti setor kas
  (`CashDepositController`) tidak menerima `webp` → ditambah. Foto WebP ≤ 1 MB dari galeri
  (mis. simpanan WhatsApp) tidak diubah Lapis 1, sampai server tetap WebP, dan sebelumnya
  ditolak di dua form ini.
- Upload kwitansi massal (`collector-worksheet/show`) diberi `data-no-compress` — QR
  kwitansi dibaca server (`QrReceiptNumberReader`).

### 3.3 Hasil uji keterbacaan (2026-12-09)

Pipeline browser asli (Chromium via Playwright). Sampel di `storage/app/public/test/`
(lokal, tidak di-commit).
- 18 foto Pexels 1–6,4 MB (sampai 8192 px): semua ≤ 1 MB pada kedua profil.
- Detail halus di-zoom 2,5–4×: terjaga; `umum` sedikit lebih lembut, `teks` hampir sama.
- Tulisan sintetis (SN/MAC, blur + noise): profil `teks` — tinggi huruf **≥ 16 px di foto
  asli terbaca jelas**, 12 px meragukan (8/B, 0/O). `umum` butuh ≥ 20 px. Label SN difoto
  dari 20–30 cm jauh melampaui itu; label kecil di foto lebar bisa tidak terbaca.
- **Batas uji:** belum ada foto lapangan asli (OPM, speedtest, label SN). Angka profil
  belum dikunci sampai diuji dengan foto lapangan.

### 3.4 Test Lapis 1

- `tests/image-compress.test.mjs` (`node --test`): logika murni (siapa yang dikompres,
  dimensi, urutan percobaan, nama file, format ukuran).
- `tests/Browser/scenarios/image-compress.spec.js` (Playwright, Chromium): foto besar →
  JPEG ≤ 1 MB & konsumen `change` melihat file kecil tepat sekali; Simpan ditahan lalu
  terkirim membawa foto kecil; PDF & `data-no-compress` tidak disentuh; foto rusak ≤/>
  batas; EXIF Orientation=6 keluar tegak; PNG transparan → latar putih.
- `PaymentInputTest`, `AdminCashBalanceTest`: bukti WebP diterima (merah di rule lama).

---

## 4. Lapis 2 — Upload latar per foto (ADHOC-367, pilot)

Lapis 1 mengecilkan byte; Lapis 2 menghapus **waktu tunggu di tombol Simpan** dan risiko
"putus/refresh = pilih ulang semua foto".

### 4.1 Ringkasan alur

```
 HP TEKNISI                                              SERVER
 ──────────────────────────────────────────────          ─────────────────────────
 [1] Pilih foto → Lapis 1 memperkecil (±1 dtk)
 [2] Hasil disimpan di HP (IndexedDB)
 [3] Dikirim sendiri di belakang ───────────────────►   [4] POST /uploads/staging
     chip: "Mengunggah 45%"        ◄──── token ──────        → disk local (privat)
 [5] Input dikosongkan, token disimpan di form
 ... foto lain sama, teknisi tetap mengisi form ...
 [6] SIMPAN → kirim teks + token (beberapa KB) ─────►   [7] Middleware memasang lagi
                                                            file staging ke request →
                                                            controller LAMA jalan apa adanya
 [8] Simpanan di HP dihapus setelah berhasil
```

### 4.2 Server: staging tanpa tabel baru

- **Endpoint** `POST /uploads/staging` (`StagedUploadController@store`, grup `auth`,
  `throttle:staged-upload` 60/menit/user). Validasi sama dengan form foto:
  `required|file|image|UploadLimit::rule()`.
- Simpan di disk **`local` (privat)** `staging/{user_id}/{uuid}.{ext}`. Tidak ada URL publik.
- **Token = payload terenkripsi** (`Crypt::encryptString`) berisi `user_id`, path, nama
  asli, MIME, kedaluwarsa (+24 jam). Tidak perlu tabel/migrasi: token tak bisa dipalsukan
  (APP_KEY) dan membawa semua yang dibutuhkan. Respons `{ token }`.
- **Kuota**: maks 50 file staging aktif per user → 429 dengan pesan.
- **Middleware `ResolveStagedUploads`** (dipasang **per route pilot**, bukan global, bukan
  alias): untuk tiap `_staged[field]=token` — dekripsi, cek `user_id` = user login, belum
  kedaluwarsa, path di `staging/{user_id}/`, file ada — lalu pasang sebagai
  `UploadedFile` ke `$request->files` di nama field aslinya (mendukung nama bersarang
  `cable_crossings[0][foto]`). Bila request sudah membawa file asli untuk field itu, file
  asli yang menang. Token tidak sah **diabaikan** (field dianggap kosong → validasi
  controller yang menolak bila wajib), bukan 500.
- **Kenapa middleware:** semua controller pilot membaca foto lewat `$request->hasFile()` /
  `$request->file()` / rule `image|max`. Dengan file dipasang sebelum controller jalan,
  **controller, `FileUploadService`, validasi, dan aturan "wajib saat status selesai"
  tidak diubah sama sekali**. `UploadedFile` dibuat dengan flag `test=true` supaya
  `isValid()` tidak menuntut `is_uploaded_file()` (file memang bukan hasil upload request
  ini — sudah divalidasi saat staging dan divalidasi ulang oleh controller).
- **Pembersihan:** `uploads:prune-staging` harian menghapus file staging > 24 jam.
  File staging tidak dipindah saat submit (`storeAs` menyalin), jadi submit ulang setelah
  gagal validasi tetap bisa memakai token yang sama dalam 24 jam.
- **Keamanan:** token terikat user (user lain → diabaikan). Memasang file ke field mana
  pun tidak menambah hak: setara user itu mengunggah file sendiri di field itu, dan
  validasi + Region scope controller tetap berlaku.

### 4.3 Klien: `resources/js/staged-upload.js` (opt-in per form `data-staged-upload`)

1. Mendengar `change` input file di form ber-`data-staged-upload` — event ini adalah
   `change` **ulang** dari Lapis 1 (sudah berisi foto kecil) atau `change` asli untuk foto
   ≤ 1 MB. Hanya input satu file; input `multiple` tetap jalur biasa.
2. Simpan blob ke **IndexedDB** (`whusnet-staged-uploads`) dengan kunci
   `{user}|{path halaman}|{id form}|{nama field}`.
3. Upload lewat `XMLHttpRequest` (perlu progres) ke URL dari `data-staged-upload-url`
   (dirender `route()` — sesuai aturan "URL aksi dari server"). Status di bawah input:
   `8,1 MB → 620 KB · Mengunggah 45%` → `… · Terkirim ✓`.
4. Token diterima → `<input type="hidden" name="_staged[field]">` di form, input file
   **dikosongkan** (supaya foto tidak terkirim dua kali), `required` dilepas, dan
   `data-has-existing="true"` di-set supaya validasi JS halaman (Pemasangan memeriksa
   `files.length || dataset.hasExisting`) menganggap foto sudah ada.
5. **Retry selama halaman terbuka**: jeda 2, 5, 15, 30 detik lalu menunggu event
   `online`. Upload yang sedang jalan **diputus** saat event `offline` atau bila 20 detik
   tanpa byte maju (60 detik menunggu respons setelah body terkirim) — sinyal hilang di
   blank spot sering tidak memutus koneksi, dan tanpa ini status menggantung di
   "Mengunggah 72%" selamanya (ditemukan saat uji di app asli 2026-12-09). 4xx selain 419/429 = gagal permanen → file dikembalikan ke input (jatuh ke
   jalur lama; pesan error server ditampilkan).
6. **Simpan ditekan saat masih ada foto mengunggah** → submit ditahan, tombol tetap,
   status "Menunggu 1 foto terkirim…", lalu `requestSubmit()` otomatis begitu selesai.
7. **Batas Lapis 2 — pengiriman hanya jalan selama halaman form terbuka.** Halaman ditutup
   / browser di-kill / HP mati → foto **aman** di IndexedDB, tapi **tidak terkirim
   sendiri**; dilanjutkan saat form itu dibuka lagi. Konsekuensi UI:
   - Selama ada foto belum terkirim, status menulis jelas "belum terkirim — biarkan halaman
     ini terbuka". **Tidak menjanjikan "akan terkirim otomatis".**
   - `beforeunload` memperingatkan bila meninggalkan halaman dengan foto belum terkirim
     (kecuali sedang submit).
8. **Pemulihan saat form dibuka lagi** (refresh, kembali setelah tertutup, atau setelah
   gagal validasi): entri IndexedDB halaman itu dipasang ulang ke input lewat
   `DataTransfer` + `change` (pratinjau halaman ikut tampil). Yang sudah bertoken tidak
   diupload ulang; yang belum dilanjutkan.
9. **Bersih-bersih:** saat submit, entri ditandai `submittedAt`. Halaman berikutnya:
   - form yang sama dibuka dengan error validasi (`<meta name="form-has-errors">`) →
     entri dipulihkan (foto tidak perlu dipilih ulang);
   - selain itu entri ber-`submittedAt` dihapus (simpan berhasil);
   - semua entri > 3 hari dihapus. Kunci memuat user → HP bersama tidak memulihkan foto
     akun lain.
10. Kunci input dinamis (baris kabel Alpine yang belum dirender saat pemulihan) yang tidak
    ditemukan dibiarkan sampai kedaluwarsa — tidak memasang ke input yang salah.

### 4.4 Pilot

| Form | Route | Field foto |
|---|---|---|
| Laporan Maintenance `#maintenance-form` | `tasks.maintenance.store` | `opm_photo`, `speedtest_photo` |
| Pemasangan `#form-pemasangan` | `customers.installation.pemasangan` | `installation_photo`, `contract_photo`, `signature_photo`, `speedtest_photo` (+ foto kabel bila ada) |
| Speedtest `#form-speedtest` | `customers.installation.speedtest` | `speedtest_photo` |

Form lain tetap Lapis 1 saja sampai pilot terbukti di lapangan.

### 4.5 Yang tidak berubah

Controller pilot, `FileUploadService`, aturan validasi & "wajib saat selesai", nama &
folder file final, `TaskStatus`, penulis riwayat, Region scope.

### 4.6 Celah Lapis 1 yang ditutup di pilot

Pemasangan & Speedtest mengirim lewat `form.submit()` (`handlePemasanganSubmit()`,
`handleSpeedtestSubmit()`) — tidak memicu event `submit`, sehingga penjaga Lapis 1 tidak
jalan: Simpan saat foto masih diperkecil mengirim **foto asli** (bisa > 5 MB → ditolak).
Dua fungsi itu dibuat menunggu `window.photoUploads.ready(form)` (kompres + upload latar
selesai) sebelum `form.submit()`.

---

## 5. Lapis 3 — Draft teks + kirim foto saat halaman tertutup (ADHOC-368)

Lingkup keputusan user 2026-12-09: **A + B**. Opsi C ("Simpan & kirim nanti" — laporan
dikirim sendiri tanpa teknisi di depan layar) **ditolak**: server bisa menolak (validasi,
sesi habis, task dibatalkan FOP) tanpa ada yang melihat pesannya, dan berisiko kiriman
ganda. Simpan tetap ditekan teknisi → alur task, `lapor_nanti`, dan aturan bisnis tidak
berubah.

### 5.1 Diagnosa (kondisi setelah Lapis 2, uji app asli 2026-12-09)

- Refresh / halaman tertutup memulihkan **foto**, tapi **isian teks hilang** (kendala
  teknis, perangkat, ODP). Teknisi mengetik ulang di lokasi bersinyal lemah.
- Foto yang belum terkirim hanya dilanjutkan **selama halaman terbuka**. Teknisi yang
  menutup browser/berpindah aplikasi di blank spot harus membuka form lagi supaya foto
  terkirim; sampai itu, foto hanya ada di HP.

### 5.2 A — Draft isian teks (semua browser)

- Disimpan di IndexedDB yang sama (`whusnet-staged-uploads` v2, store `drafts`), kunci
  `{user}|{halaman}|{id form}|#draft`, tiap ketikan (jeda 400 ms).
- **Hanya kolom yang berubah** dari nilai awal halaman. Nilai awal diambil setelah Alpine
  mengisi form (`alpine:initialized`) — tanpa itu nilai bawaan Alpine terbaca sebagai
  ketikan. Nilai dari server (data tersimpan / `old()`) tidak pernah ditimpa salinan lama.
- Tidak disimpan: `_token`/`_staged`/`_method`, input `hidden`/`file`, dan **kolom yang
  namanya mengandung `password`** (PPPoE/WiFi) — HP bisa dipinjam/hilang. Opt-out per
  kolom: `data-no-draft`.
- Dipulihkan saat form dibuka lagi tanpa error validasi, dengan banner "Isian yang belum
  disimpan dipulihkan dari HP (N kolom)" + tombol **Buang isian ini** (kembali ke nilai
  awal halaman).
- Halaman dengan error validasi: draft **tidak** dipasang (server sudah mengisi `old()`),
  tapi disimpan sampai simpan berhasil. Simpan berhasil → draft dihapus (aturan sama
  dengan foto: `submittedAt`, kedaluwarsa 3 hari, kunci per user).
- **Batas:** kolom yang dibuat dinamis oleh Alpine setelah halaman dimuat (baris material,
  baris kabel melintang, pilihan SN di komponen barang — `hidden`) tidak dipulihkan.

### 5.3 B — Background Sync foto (Chrome/Edge; bukan Safari/iPhone)

- Upload gagal atau halaman ditutup (`pagehide`) selagi foto belum terkirim → halaman
  mendaftarkan sync `whusnet-staged-upload` ke `public/sw.js` (SW yang sama dengan Web
  Push). Begitu sinyal kembali, browser membangunkan SW **walau tab sudah ditutup**; SW
  mengirim foto dari IndexedDB ke `/uploads/staging` dan menulis token ke record.
- Record foto membawa `uploadUrl` (dari atribut server) dan `csrf` karena SW tidak bisa
  membaca DOM. SW hanya mengirim ke origin sendiri; 419/401/422 dibiarkan untuk halaman
  (pesan terlihat saat form dibuka); gagal jaringan/5xx → promise ditolak → browser
  menjadwalkan ulang.
- SW **tidak pernah mengirim laporan** — hanya foto ke staging. Form dibuka lagi → foto
  tampil "Terkirim di latar ✓", tidak diupload ulang.
- **Teks status jujur per HP:** "akan dikirim otomatis saat sinyal kembali, walau halaman
  ditutup" hanya bila `sync.register()` **berhasil**; peringatan `beforeunload` tidak
  muncul dalam kondisi itu. Selain itu (Safari/iPhone, izin mati, private mode) teks dan
  perilaku Lapis 2: "Biarkan halaman ini terbuka".
- Skema IndexedDB dipakai dua file (`staged-upload.js`, `sw.js`) — ubah bersamaan.

### 5.4 Test

- `tests/staged-upload.test.mjs`: kolom berubah saja, kata sandi/hidden/file tidak
  disimpan, keputusan draft saat error validasi.
- `tests/Browser/scenarios/staged-upload.spec.js`: draft pulih setelah refresh (kata sandi
  tidak), "Buang isian ini", draft tidak menimpa `old()` & dibuang setelah simpan; SW asli
  mengirim foto setelah halaman ditutup (sync terdaftar dicek via `getTags()`, dipicu
  lewat CDP) → "Terkirim di latar ✓" tanpa upload ulang; tanpa Background Sync → teks
  Lapis 2. Test SW memakai **Chromium penuh** (`channel: 'chromium'`):
  `chromium-headless-shell` bawaan Playwright tidak punya Background Sync.

## 6. Server-side tetap jaring pengaman

- Validasi server tidak dilonggarkan karena klien sudah kompres.
- **Batas `UploadLimit::PHOTO_MAX_KB` tetap 5 MB** (keputusan user 2026-12-09), berlaku
  pada file **yang dikirim** (hasil kompres) — foto kamera 8–12 MB tetap bisa dipakai.
- File 1–5 MB yang lolos (gagal kompres) disimpan apa adanya; kompres ulang di server
  hanya dipertimbangkan bila data menunjukkan jumlahnya signifikan.

---

## 7. Keputusan

1. ✅ **Keterbacaan wajib** walau ≤ 1 MB (user 2026-12-09). ⏳ Angka profil dikunci setelah
   uji foto lapangan asli.
2. ✅ **EXIF dibuang** (opsi b, user 2026-12-09).
3. ✅ **Batas server tetap 5 MB** (user 2026-12-09).
4. ✅ **Format JPEG, bukan WebP** (user 2026-12-09).
5. ✅ **Batas Lapis 2 diakui** (user 2026-12-09): kirim latar hanya selama halaman terbuka.
   Lapis 3 (A + B) mengangkat batas ini untuk Chrome/Edge; Safari tetap.
6. ✅ **Urutan**: rapikan dokumen → Lapis 2 pilot → Lapis 3 A + B (user 2026-12-09).
   Opsi C ("Simpan & kirim nanti") ditolak.
7. ⏳ **Rancangan 2026-10-29** (kompres di server): ditahan.

## 8. Risiko & verifikasi

| Risiko | Mitigasi / status |
|---|---|
| Safari/iOS belum teruji | WebKit tidak bisa jalan di WSL dev (lib sistem kurang) → uji di iPhone nyata |
| HEIC di browser non-Safari | Safari iOS umumnya mengonversi ke JPEG saat dipilih. Gagal decode → aturan §3.1 poin 8 (rule `image` Laravel tidak menerima HEIC) |
| HP RAM kecil, foto 50 MP | try/catch → aturan gagal kompres |
| `DataTransfer` ke `input.files` | Chrome Android & iOS 14.1+; uji di HP nyata |
| Tulisan bukti tidak terbaca | Profil `teks` default; uji foto lapangan asli |
| Buat Tiket mengirim lewat `fetch` saat foto masih dikompres | Risiko hanya selama "Memperkecil foto…" tampil (±1–2 dtk); belum ditangani |
| Teknisi mengira foto terkirim padahal halaman ditutup | Teks status eksplisit + `beforeunload` |
| IndexedDB penuh / private browsing | Gagal simpan tidak memblokir upload; status memperingatkan "jangan tutup halaman" |
| Token dipakai user lain | Terikat `user_id`, kedaluwarsa 24 jam, terenkripsi |
| Staging menumpuk | Kuota 50/user + prune harian |
| `UploadedFile` flag `test=true` di produksi | Disengaja & terdokumentasi di middleware; file berasal dari disk privat milik user itu, divalidasi saat staging dan ulang di controller |

## 9. Kriteria penerimaan

- **Lapis 1:** foto 3–12 MB terkirim ≤ 1 MB di Chrome Android & Safari iOS, terbaca,
  orientasi benar, halaman tidak beku/blank; gagal kompres tidak memblokir file ≤ 5 MB;
  > 5 MB ditolak di HP; form tanpa JS tetap jalan.
- **Lapis 2:**
  - Foto terkirim di belakang saat teknisi mengisi form; Simpan hanya membawa teks + token.
  - Putus sinyal saat foto ke-3 dari 4 (halaman terbuka) → foto 1–2 tidak diulang, foto 3
    retry otomatis.
  - Halaman ditutup lalu form dibuka lagi → foto dipulihkan, yang bertoken tidak diupload
    ulang.
  - Gagal validasi form → foto tidak perlu dipilih ulang.
  - Simpan saat foto masih mengunggah → menunggu lalu terkirim sendiri.
  - Token user lain / kedaluwarsa / rusak → diabaikan; field wajib → ditolak validasi.
  - Controller pilot menerima foto lewat token persis seperti file biasa (path final sama).
- **Test:** feature test endpoint staging (simpan, kuota, validasi), middleware (token sah
  / user lain / kedaluwarsa / file asli menang / field bersarang), alur pilot
  (Maintenance & Pemasangan) lewat token; uji browser alur kompres → upload latar →
  refresh → pulih → submit.

## 10. Ruang lingkup file

- **Lapis 1 (ADHOC-366):** `resources/js/image-compress.js`, `resources/js/app.js`,
  `resources/views/layouts/app.blade.php` (meta), `collector-worksheet/show`
  (`data-no-compress`), `PaymentController` & `CashDepositController` (`webp`), test.
- **Lapis 2 (ADHOC-367):** baru `StagedUploadController`, middleware
  `ResolveStagedUploads`, service token staging, perintah `uploads:prune-staging`,
  `resources/js/staged-upload.js`; ubah `routes/web.php` (endpoint + middleware di 3 route
  pilot), `routes/console.php` (jadwal prune), `AppServiceProvider` (rate limiter),
  layout (meta `form-has-errors`), 2 Blade pilot (`data-staged-upload`, tunggu
  `photoUploads.ready()`), test.
