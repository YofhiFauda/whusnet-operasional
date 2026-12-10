# Panduan Uji Manual — Kompresi Foto di HP (Lapis 1–3)

Rancangan: `rancangan-kompresi-foto-sisi-perangkat.md` · Task: ADHOC-366 (Lapis 1), ADHOC-367 (Lapis 2), ADHOC-368 (Lapis 3)
Ditulis 2026-12-10 untuk uji manual di **HP asli**.

Uji otomatis (Chromium desktop meniru Pixel 7) sudah lolos untuk Maintenance & Pemasangan. Yang belum pernah dibuktikan:
kamera sungguhan, memori HP terbatas, sinyal lemah betulan, iPhone/Safari, dan ±22 halaman foto lain. Panduan ini menutup itu.

---

## 0. Ringkasan cara kerja (biar tahu apa yang dicari)

| Lapis | Apa yang terjadi | Tanda yang terlihat di layar |
|---|---|---|
| **1 – Kompres** | Saat foto dipilih, HP memperkecil foto > 1 MB jadi JPEG ≤ ±1 MB **sebelum** dikirim. Foto ≤ 1 MB, PDF, GIF dibiarkan. | Teks kecil di bawah input: `Memperkecil foto…` lalu `4,4 MB → 640 KB ✓` |
| **2 – Upload latar** | (Hanya Maintenance & Pemasangan + Speedtest) foto langsung dikirim ke server begitu dipilih, salinan disimpan di HP. Tombol Simpan tinggal kirim "tiket"-nya. | `4,4 MB → 640 KB · Mengunggah 37%` → `· Terkirim ✓` |
| **3 – Draf + kirim di latar** | (Halaman yang sama) isian teks disimpan di HP; foto yang gagal terkirim dikirim otomatis oleh browser saat sinyal kembali, walau tab ditutup. | Banner `Isian yang belum disimpan dipulihkan dari HP (N kolom)…` + tombol `Buang isian ini`; status `Terkirim di latar ✓` |

Angka penting:
- Target ukuran: **1 MB**. Batas server: **5 MB** (foto > 5 MB yang tak bisa diperkecil ditolak **di HP**, bukan setelah menunggu upload).
- Profil kompres default `teks` (sisi panjang 2048 px, turun paling jauh ke 1600 px) — tulisan di foto harus tetap terbaca.
- File staging di server dihapus setelah **24 jam**; draf di HP kedaluwarsa setelah **3 hari**.
- Kata sandi (PPPoE/WiFi) **sengaja tidak** disimpan sebagai draf.

---

## 1. Persiapan

### 1.1 Perangkat
Minimal 2 HP, idealnya:
1. **Android + Chrome** (HP teknisi yang paling umum, kalau bisa HP RAM kecil/lama).
2. **iPhone + Safari** (kalau ada). Catatan: Safari **tidak punya Background Sync** — di iPhone foto tertunda hanya dikirim selama halaman terbuka. Itu perilaku yang diharapkan, bukan bug.

### 1.2 Bahan foto (siapkan di galeri HP)
| Kode | Isi | Cara dapat |
|---|---|---|
| **F1** | Foto kamera biasa, 3–8 MB | Foto langsung pakai kamera HP (resolusi maksimal) |
| **F2** | Foto berisi **tulisan kecil**: label ONT/SN, layar OPM, hasil speedtest, kwitansi | Foto langsung, jarak normal |
| **F3** | Foto kecil < 1 MB | Screenshot / foto dari WhatsApp (sudah terkompres) |
| **F4** | PNG screenshot (latar transparan kalau ada) | Screenshot HP |
| **F5** | File PDF | Dokumen apa saja |
| **F6** | Foto **miring** (HP dipegang tegak/rebah) | Foto kamera posisi portrait & landscape |
| **F7** | (iPhone) foto HEIC | Kamera iPhone setelan "High Efficiency" |
| **F8** | Beberapa foto sekaligus (3–5 foto F1) | Untuk input yang bisa pilih banyak |

### 1.3 Cara memeriksa hasil
- **Di HP**: baca teks status di bawah input (`X MB → Y KB ✓`).
- **Di server**: buka halaman detail/riwayat yang menampilkan foto itu dari laptop → buka foto di tab baru → simpan/unduh → cek ukuran (harus ±1 MB atau kurang) dan **tulisan masih terbaca saat di-zoom**.
- **Error JS** (opsional, Android): sambungkan HP ke laptop, buka `chrome://inspect` di Chrome laptop → Inspect → tab Console. Tidak boleh ada error merah saat memilih foto.

### 1.4 Cara simulasi sinyal jelek di HP asli
- **Putus total**: mode pesawat ON (lalu OFF untuk "sinyal kembali").
- **Lemah**: masuk area sinyal jelek / pakai hotspot dari HP lain yang ditaruh jauh / matikan WiFi & pakai data 2G/3G (Setelan → Jaringan → Jenis jaringan pilihan).
- **Putus di tengah upload**: pilih foto, tunggu status `Mengunggah 20–60%`, langsung mode pesawat ON.

---

## 2. Lapis 1 — Kompresi (berlaku di semua halaman foto)

### 2.1 Daftar halaman

Halaman dikelompokkan per **pola**. Pola berbeda = risiko berbeda. Minimal uji **1 halaman per pola secara penuh** (pilih foto → Simpan → cek di server); halaman lain di pola yang sama cukup uji cepat (pilih foto → status ukuran muncul → tidak ada error).

**Pola A — input foto tersembunyi + tombol/label + pratinjau (`onFileChange`)**
| Halaman | File view | Input |
|---|---|---|
| Laporan Maintenance | `tasks/maintenance-report.blade.php` | Foto OPM, Foto Speedtest (+ Lapis 2/3) |
| Laporan Pemasangan | `installations/report.blade.php` | Foto-foto pemasangan, Foto Speedtest (+ Lapis 2/3) |
| Laporan Survey | `surveys/report.blade.php` | Foto Rumah, Foto Survey |
| Tambah Pelanggan | `customers/create.blade.php` | Foto Rumah, Foto Survey, Dokumen FAB (gambar/PDF) |
| Edit Pelanggan | `customers/edit.blade.php` | Foto Rumah, Foto Kontrak (gambar/PDF) |

**Pola B — input file biasa yang terlihat, form submit biasa**
| Halaman | File view | Input |
|---|---|---|
| Laporan Pengambilan Alat (DEAC) | `tasks/device-retrieval-report.blade.php` | Foto kondisi alat, foto penyeberangan kabel |
| Laporan Infrastruktur | `tasks/infrastructure-report.blade.php` | Foto OPM, Foto Speedtest |
| Laporan Pemasangan (bagian survey) | `installations/report.blade.php` | Foto Rumah, Foto Survey |
| Detail Pelanggan → tab Instalasi | `customers/tabs/_installation.blade.php` | Foto Instalasi, Foto Speedtest |
| Detail Pelanggan → unggah dokumen | `customers/show.blade.php` | Dokumen (gambar/PDF) |
| Quick Hub pelanggan → unggah dokumen (modal) | `customers/partials/_quick_hub_modal.blade.php` | Dokumen (gambar/PDF) |
| Catat Pembayaran | `payments/create.blade.php` | Bukti bayar (gambar/PDF) |
| Edit Pembayaran | `payments/edit.blade.php` | Bukti bayar (gambar/PDF) |
| Klaim Bayar Isolir | `isolir-payment-claims/create.blade.php` | Bukti (gambar/PDF) |
| Setor Kas (form setoran) | `partials/cash-deposit-form.blade.php` | Bukti setor (gambar/PDF) |
| Gudang → Penyesuaian stok | `warehouse/adjustments/partials/_reason-evidence.blade.php` | Bukti |
| Task FOP → lampiran | `fop_tasks/index.blade.php` | Lampiran (banyak file, gambar/PDF) |

**Pola C — input dengan handler Alpine `@change` (menyalin file ke state)**
| Halaman | File view | Input |
|---|---|---|
| Buat Tiket | `tickets/create.blade.php` | Lampiran (banyak file, gambar/PDF) — **dikirim lewat JS, bukan submit form** |
| Gudang → Retur dari pelanggan | `warehouse/returns/from-customer.blade.php` | Foto kondisi (wajib) |

**Pola D — baris dinamis Alpine (input dibuat saat tambah baris)**
| Halaman | File view | Input |
|---|---|---|
| Laporan Pemasangan → penyeberangan kabel | `installations/report.blade.php` | `cable_crossings[...][foto]` |

**Pola E — SENGAJA tidak dikompres**
| Halaman | File view | Alasan |
|---|---|---|
| Worksheet Kolektor → unggah kwitansi | `collector-worksheet/show.blade.php` | QR kwitansi dibaca server dari file asli |
| Import Pelanggan | `customers/import.blade.php` | File Excel, bukan foto |

### 2.2 Kasus POSITIF (harus berhasil)

| # | Langkah | Hasil yang diharapkan |
|---|---|---|
| P1-1 | Pilih **F1** (foto 3–8 MB) di input foto | Muncul `Memperkecil foto…` lalu `X MB → Y KB ✓` dengan Y ≤ ±1 MB. Halaman tetap bisa digulir/diisi selama proses |
| P1-2 | Pilih **F2** (tulisan kecil), Simpan, buka foto di server lalu zoom | Ukuran ≤ ±1 MB, **SN/angka OPM/angka speedtest tetap terbaca jelas** (ini syarat utama keputusan "≤1 MB tapi terbaca") |
| P1-3 | Ambil foto **langsung dari kamera** (bukan galeri) lewat tombol input | Sama dengan P1-1. Tidak ada keluar-masuk aplikasi yang membuat halaman reload/isian hilang |
| P1-4 | Pilih **F3** (< 1 MB) | Tidak ada teks status (foto tidak diproses), Simpan berhasil, file di server sama dengan asli |
| P1-5 | Pilih **F5** (PDF) di input yang menerima PDF | Tidak ada teks status, PDF tersimpan utuh dan bisa dibuka |
| P1-6 | Pilih **F6** portrait & landscape | Foto di server **tegak sesuai aslinya** (tidak terputar 90°) |
| P1-7 | Pilih **F4** PNG transparan > 1 MB | Hasil JPEG, bagian transparan jadi **putih** (bukan hitam) |
| P1-8 | Pilih **F8** (banyak foto) di input `multiple` (Tiket, Lampiran FOP) | `Memperkecil N foto…` lalu satu baris `A → B, C → D, … ✓`; semua foto sampai di server, semuanya kecil |
| P1-9 | Pilih foto, **langsung tekan Simpan** saat masih `Memperkecil foto…` | Simpan ditahan sebentar (±1–2 detik) lalu jalan sendiri; yang tersimpan foto **kecil**, bukan asli. *Pengecualian: Buat Tiket (kirim lewat JS) — lihat N1-7* |
| P1-10 | Pilih foto A, lalu sebelum selesai ganti ke foto B | Yang tersimpan foto **B**. Status akhir milik B |
| P1-11 | Pola A: setelah pilih foto, lihat pratinjau | Pratinjau tampil (memakai foto hasil kompres), tombol/label "sudah ada foto" berubah seperti biasa |
| P1-12 | Pola C (Buat Tiket): pilih lampiran F1, kirim tiket | Daftar lampiran di form menampilkan nama `.jpg`; lampiran di detail tiket ukurannya kecil |
| P1-13 | Pola D: tambah baris penyeberangan kabel, pilih foto di baris baru | Status kompres muncul di bawah input baris itu, foto tersimpan per baris |
| P1-14 | Pola E: unggah kwitansi F1 di Worksheet Kolektor | **Tidak** ada teks kompres; file asli terkirim; QR kwitansi terbaca server seperti sebelum fitur ini |
| P1-15 | (iPhone) Pilih **F7** HEIC | Di Safari: dikompres jadi `.jpg` ≤ ±1 MB, tampil normal di server dari laptop Windows |

### 2.3 Kasus NEGATIF (harus ditangani dengan benar, bukan crash/diam)

| # | Langkah | Hasil yang diharapkan |
|---|---|---|
| N1-1 | Input yang wajib foto: kosongkan, tekan Simpan | Pesan validasi biasa ("foto wajib…") — perilaku lama, tidak berubah |
| N1-2 | Pilih file yang **bukan gambar** di input `accept="image/*"` (kalau HP mengizinkan, mis. via "File") | Ditolak validasi server seperti sebelumnya; tidak ada error JS |
| N1-3 | (Android Chrome) Pilih **F7 HEIC** (kirim dari iPhone ke Android via kabel/drive) | Chrome tak bisa membuka HEIC → kalau ≤ 5 MB: status `X MB (tidak bisa diperkecil, dikirim apa adanya) ✓`; kalau > 5 MB: pesan merah `Foto X MB tidak bisa diperkecil di HP ini dan melebihi batas 5 MB. Ambil ulang dengan kamera bawaan.` dan input dikosongkan |
| N1-4 | Gagal validasi lain di form (mis. kolom wajib kosong) setelah pilih foto | Halaman kembali dengan pesan error; foto harus dipilih ulang (perilaku browser biasa, **kecuali** halaman Lapis 2 — lihat P2-5) |
| N1-5 | HP RAM kecil, pilih 5 foto besar sekaligus | Boleh lambat, tapi **tidak** boleh tab crash/reload. Kalau crash → catat merek/RAM HP |
| N1-6 | Pilih foto lalu tekan **Batal** di pemilih file (tanpa memilih) | Tidak ada status aneh; foto sebelumnya (kalau ada) tetap sesuai perilaku browser |
| N1-7 | Buat Tiket: pilih F1 lalu **langsung** tekan kirim saat masih `Memperkecil foto…` | **Batas yang diketahui**: tiket dikirim lewat JS sehingga tidak ditahan. Catat apa yang terjadi (lampiran besar/hilang?). Jendela risiko hanya selama teks "Memperkecil" tampil |
| N1-8 | Pindah halaman lewat menu (hx-boost) lalu kembali, pilih foto lagi | Kompres tetap jalan (tidak ganda, tidak mati) — teks status muncul sekali |

---

## 3. Lapis 2 — Upload di latar (hanya Maintenance, Pemasangan, Speedtest)

Halaman:
- Laporan **Maintenance** — `tasks/maintenance-report.blade.php`
- Laporan **Pemasangan** (form utama) — `installations/report.blade.php`
- **Speedtest** (form kedua di halaman Pemasangan) — `installations/report.blade.php`

### 3.1 Kasus POSITIF

| # | Langkah | Hasil yang diharapkan |
|---|---|---|
| P2-1 | Sinyal bagus. Pilih foto F1 | Status berurutan: `… → Y KB · Mengunggah 0%` … `Mengunggah 100%` → `· Terkirim ✓` **sebelum** Simpan ditekan |
| P2-2 | Setelah semua foto `Terkirim ✓`, isi form & Simpan | Simpan cepat (foto tidak dikirim lagi). Detail task menampilkan semua foto benar, tidak dobel |
| P2-3 | Pilih foto, tekan Simpan saat masih `Mengunggah xx%` | Status `Menunggu foto terkirim sebelum menyimpan…`; setelah foto terkirim, Simpan jalan sendiri. Klik Simpan berulang tidak membuat laporan dobel |
| P2-4 | Ganti foto yang sudah `Terkirim ✓` dengan foto lain | Foto baru diunggah, yang tersimpan saat Simpan adalah foto **baru** |
| P2-5 | Foto `Terkirim ✓`, lalu Simpan dengan kolom wajib lain kosong (gagal validasi) | Halaman kembali dengan error; foto **tetap ada** (status `Terkirim ✓ (dipulihkan)`), tidak perlu pilih ulang. Lengkapi kolom → Simpan berhasil |
| P2-6 | Pemasangan: semua foto wajib `Terkirim ✓` → Simpan | **Tidak** muncul "Foto belum lengkap" (validasi JS halaman menghitung foto yang sudah di server) |
| P2-7 | Pilih foto di Maintenance, sinyal jelek (2G/3G) | Persentase naik pelan tapi jalan; halaman tetap bisa diisi selama upload |

### 3.2 Kasus NEGATIF

| # | Langkah | Hasil yang diharapkan |
|---|---|---|
| N2-1 | Pilih foto, saat `Mengunggah 30%` **mode pesawat ON** | Status merah `Belum terkirim — sinyal lemah. Akan dikirim otomatis saat sinyal kembali…` (Android) atau `…mencoba lagi. Biarkan halaman ini terbuka.` (iPhone). Tidak ada layar blank / halaman error |
| N2-2 | Lanjutan N2-1: **mode pesawat OFF** (halaman tetap terbuka) | Upload diulang otomatis (jeda 2–30 detik) → `Terkirim ✓`. Simpan berhasil |
| N2-3 | Mode pesawat ON, lalu tekan Simpan | Simpan **ditahan** dengan `Menunggu foto terkirim sebelum menyimpan…` — laporan tidak terkirim tanpa foto, dan tidak keluar halaman error browser |
| N2-4 | Sinyal macet (bukan putus — status berhenti di angka % yang sama > 20 detik) | Upload dibatalkan otomatis lalu dicoba ulang; tidak menggantung selamanya |
| N2-5 | Unggah foto > 5 MB yang tak bisa diperkecil (lihat N1-3) | Ditolak di HP dengan pesan merah, **tidak** sempat diunggah |
| N2-6 | Logout di tengah, login user lain di HP yang sama, buka task yang sama | Draf/foto milik user pertama **tidak** muncul untuk user kedua |
| N2-7 | Pilih foto, tunggu `Terkirim ✓`, lalu **jangan Simpan** selama > 24 jam, baru Simpan | Foto staging sudah dihapus server → harus muncul pesan yang jelas/foto diminta ulang, **bukan** laporan tersimpan tanpa foto diam-diam. (Opsional; uji kalau sempat) |

---

## 4. Lapis 3 — Draf & kirim di latar (halaman yang sama dengan Lapis 2)

### 4.1 Kasus POSITIF

| # | Langkah | Hasil yang diharapkan |
|---|---|---|
| P3-1 | Isi beberapa kolom teks (catatan, redaman, dll.), **jangan Simpan**, tutup tab/refresh, buka lagi task yang sama | Banner kuning `Isian yang belum disimpan dipulihkan dari HP (N kolom). Periksa lagi sebelum menyimpan.` dan isian kembali |
| P3-2 | Lanjutan P3-1: tekan `Buang isian ini` | Form kembali ke isian awal (data dari server); refresh lagi → banner **tidak** muncul |
| P3-3 | Lanjutan P3-1: lengkapi lalu Simpan berhasil, buka task lagi | **Tidak** ada banner draf (draf dihapus setelah sukses) |
| P3-4 | Foto `Terkirim ✓` + isi teks, tutup tab, buka lagi | Foto dipulihkan (`Terkirim ✓ (dipulihkan)`) + teks dipulihkan |
| P3-5 | **(Android)** Pilih foto → mode pesawat ON → status merah "…dikirim otomatis…" → **tutup tab/Chrome** → mode pesawat OFF → tunggu 1–5 menit → buka lagi task | Status `Terkirim di latar ✓` (browser mengirim foto sendiri saat sinyal kembali) |
| P3-6 | Isi form, pindah ke menu lain lewat sidebar, kembali ke laporan | Isian dipulihkan dengan banner (navigasi hx-boost tidak menghapus draf) |
| P3-7 | Gagal validasi server (mis. redaman tidak valid) | Isian tampil dari server (`old()`), **tanpa** banner draf ganda; draf tetap tersimpan sampai Simpan sukses |

### 4.2 Kasus NEGATIF

| # | Langkah | Hasil yang diharapkan |
|---|---|---|
| N3-1 | Isi kolom **password PPPoE/WiFi**, tutup tab, buka lagi | Password **tidak** dipulihkan (sengaja), kolom lain pulih |
| N3-2 | Pemasangan: tambah baris barang/SN, tutup tab, buka lagi | **Batas yang diketahui**: baris barang/SN **tidak** dipulihkan, harus dipilih ulang. Catat bila mengganggu di lapangan |
| N3-3 | Isi draf di task A, buka task B | Draf A **tidak** muncul di task B |
| N3-4 | Draf dibiarkan > 3 hari | Draf tidak dipulihkan lagi (kedaluwarsa) |
| N3-5 | Simpan sukses di HP-1, buka task yang sama di HP-2 | HP-2 tidak punya draf (draf hanya di HP yang mengisi) — perilaku yang diharapkan |
| N3-6 | (iPhone) Ulangi P3-5 | **Tidak** terkirim selama Safari ditutup (Safari tak punya Background Sync). Begitu halaman dibuka lagi dengan sinyal, foto terkirim. Ini perilaku yang diharapkan |
| N3-7 | Task sudah selesai (disimpan dari HP lain), lalu buka di HP yang punya draf lama | Tidak boleh menimpa data yang sudah tersimpan tanpa teknisi sadar; banner draf harus terlihat jelas supaya bisa `Buang isian ini` |
| N3-8 | Data yang dirender server (mis. dari laporan yang sudah tersimpan sebagian) lalu isi draf | Hanya kolom yang **diubah** yang tersimpan sebagai draf (bukan menimpa semua kolom dengan nilai lama) |

---

## 5. Prioritas kalau waktu sempit

Urutan paling penting (± 45 menit, 1 HP Android):
1. **P1-1, P1-2, P1-6** di Laporan Maintenance — ukuran kecil, tulisan terbaca, tidak miring.
2. **P2-1, P2-2, N2-1, N2-2, N2-3** di Laporan Maintenance — sinyal putus di tengah upload.
3. **P3-1, P3-5, N3-1** — draf & kirim di latar.
4. **P2-6** di Laporan Pemasangan + Speedtest.
5. Satu halaman per pola: **Buat Tiket (P1-8, P1-12, N1-7)**, **Catat Pembayaran (P1-5)**, **Retur Gudang (P1-1)**, **Worksheet Kolektor (P1-14)**.
6. Sisa halaman: uji cepat (pilih F1 → status ukuran muncul).

---

## 6. Format laporan hasil

Kalau ada yang gagal, catat per kasus:

```
Kode kasus : N2-1
HP / OS    : Samsung A12, Android 12, Chrome 131 (RAM 3 GB)
Halaman    : Laporan Maintenance, TASK-2026xxxx-xxxxxx
Langkah    : pilih foto 6,2 MB → Mengunggah 40% → mode pesawat ON
Diharapkan : status merah "Belum terkirim — sinyal lemah…"
Terjadi    : status berhenti di "Mengunggah 40%" > 2 menit, tidak berubah
Bukti      : screenshot / rekaman layar
```

Kirim daftar itu, nanti diperbaiki per kode kasus.
