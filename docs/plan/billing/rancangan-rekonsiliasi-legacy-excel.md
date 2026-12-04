# Rancangan: Rekonsiliasi Data Migrasi — Legacy DB × Excel Kolektor (Caruban, Siman, Slahung)

**Status (2026-12-03):** Rancangan — belum dikoding, belum dinomori ADHOC. Menggantikan arah dua jalur paralel ADHOC-348 (command lama diperluas) dan ADHOC-349 (lembar kerja) — lihat §1.

**Pemicu (user, 2026-12-03):** "ketika migrasi terkendala rekonsiliasi data yang dimana data migrasi tidak sama dengan data excel sedangkan ketika di lakukan rekonsiliasi malah menjadi acak acakan dan masih kurang akurat." → "permassalahan disini adalah bagaimana data legacy dari database itu bisa sama dengan data excel, dengan ketentuan perbandingannya adalah untuk Nama, CID, Alamat itu menggunakan Database Legacy sedangkan untuk Harga, Paket itu menggunakan Excel. Jika di rasa paket tidak ada bisa membuat paket baru."

**Aturan user (tetap, jangan ditanya ulang):**
- **Nama, CID, Alamat (desa/kecamatan/kota)** → ikut **Legacy DB** (dump SQL cabang).
- **Paket, Harga** → ikut **Excel kolektor** (rekap NOV 2026).
- **Harga = patokan paket.** Harga yang tidak punya paket di katalog → **paket baru** di `InternetPackageSeeder`, nama `Net{harga dibulatkan ke bawah per 10rb}` (+ varian B/C bila bentrok), bandwidth dari kolom Speed Excel (ADHOC-348).
- Kunci pencocokan Legacy ↔ Excel = **nomor RQ** (legacy `IDPERMINTAAN` = ekor CID Excel = `customers.old_request_id`), **bukan nama**.
- Data tiga cabang saat ini hanya ada di **DB dev**. Urutan: Caruban → Siman → Slahung.
- KEPUTUSAN untuk baris yang tidak cocok diisi manusia; AI dilarang mengisinya.

---

## 1. Kondisi sekarang (dicek 2026-12-03)

| # | Fakta | Bukti |
|---|---|---|
| K1 | Alur saat ini: `app:import-legacy-sql` memasukkan legacy apa adanya → hasilnya **salah** di paket (kode `PK0000xx` tidak di-namespace per cabang → nempel ke paket cabang lain), harga (nominal `BIAYABULANAN` terakhir = prorata/promo), desa (DESA kosong → terisi kecamatan) → lalu `app:customer-package-reconcile-excel` **menambal** DB itu. | TASKS ADHOC-348: Caruban 343/345 harga prorata, 324 paket tabrakan, 212 desa salah; Siman 180 paket `default`, 111 desa |
| K2 | Command tambal (`CustomerPackageReconcileFromExcelCommand`, **1.498 baris**) berjalan **dari baris Excel mencari pelanggan di DB** — lewat CID, lalu nama persis, nama longgar (`namaCocokLonggar`), alias, `cid_fixes`, `manual_overrides`, `skip_names`, `typo_fixes`, `empty_code_price_map`, `package_by_excel_price`, `package_by_price_fallback`, `manual_terminate_cids`, `--terminate-missing`… | `grep function` command; config Siman 197 baris, Slahung 185 baris |
| K3 | Hasil dry-run berupa **kalimat bebas** ("nama ini tidak ditemukan di sistem", "CID … milik pelanggan lain") yang lalu ditafsir ulang manusia/AI menjadi entri JSON config. | `hasil-dry-run.md` |
| K4 | Aturan antar cabang **tidak seragam**: Caruban harga 100k/115k masih NetP110 (keputusan awal), Siman/Slahung sudah "harga = patokan paket". | TASKS ADHOC-348 "belum diselaraskan" |
| K5 | DB dev **di-reimport berulang** → semua tambalan hilang → apply ulang dengan config yang terus berubah. Override yang menunjuk kode PK berubah arti setelah cabang lain diimpor (`PK000042` Caruban jadi paket Siman). | TASKS ADHOC-348; memori rekonsiliasi Slahung |
| K6 | ADHOC-349 (lembar kerja export→KEPUTUSAN→apply) tercatat "dikoding lokal", tetapi **kodenya tidak ada lagi** di working tree (`app/Services/CustomerReconcile/` kosong, command `reconcile-export`/`reconcile-apply` tidak ada). Yang tersisa hanya `SIMAN-nov2026-lembar-kerja.xlsx`. Acuan identitas di rancangan itu = **DB sistem**, bukan legacy. | `ls`, TASKS ADHOC-349 |
| K7 | Status data dev sekarang = hasil campuran beberapa run (ADHOC-348 dan sesi Slahung) dengan aturan berbeda; tidak ada satu file yang bisa menjawab "pelanggan X: datanya dari mana dan kenapa". | K4 + K5 |

## 2. Akar masalah

**A1 — Acuan salah: yang dibandingkan dengan Excel adalah DB sistem, padahal DB sistem itu sendiri produk impor yang rusak.** User menetapkan identitas = legacy. Selama yang dijadikan acuan adalah DB sistem (K2, K6), setiap kerusakan impor (desa, PE yatim, WiFi RT, paket tabrakan) ikut terbawa dan harus ditambal satu per satu lewat config.

**A2 — Pencocokan dilakukan berkali-kali, oleh mesin, dengan tebakan bertingkat.** Lima jalur cocok (CID → nama → nama longgar → alias → override) berarti satu pelanggan bisa cocok lewat jalur berbeda di run berbeda. Itulah sumber "acak-acakan": hasilnya bergantung pada urutan dan isi config saat itu, bukan pada data.

**A3 — Keputusan manusia tidak punya tempat yang tetap.** Keputusan disimpan sebagai entri JSON di 7+ mekanisme berbeda, ditafsir dari kalimat bebas (K3). Saat DB di-reimport (K5), tidak jelas keputusan mana yang masih berlaku.

**A4 — Paket diturunkan dari kode, padahal kode tidak bisa dipercaya.** Kode `PK0000xx` bertabrakan lintas cabang dan kode Excel ditulis bebas kolektor ('4', '110 M', kosong). Aturan user sudah "harga = patokan paket", tetapi command masih mencoba kode dulu lalu jatuh ke harga (K4).

**A5 — Koreksi dilakukan setelah impor (tambal), bukan sebelum (siapkan).** Karena itu setiap reimport mengulang semua masalah.

## 3. Prinsip solusi

1. **Bandingkan dua sumber mentah, bukan DB sistem**: Legacy dump × Excel. DB sistem hanya **tujuan tulis**.
2. **Cocokkan sekali, hanya dengan RQ, di satu file.** Tidak ada pencocokan nama/longgar/alias oleh mesin. Baris yang tidak cocok lewat RQ = keputusan manusia.
3. **Satu file per cabang = satu-satunya sumber kebenaran** (lembar kerja). Semua keputusan ada di kolom file itu, bukan di JSON.
4. **Paket ditentukan dari harga saja** (deterministik). Kode paket legacy & kode Excel diabaikan untuk penentuan paket.
5. **Apply nol-pencocokan**: penulis ke DB hanya membaca ID pelanggan + nilai final dari file. Bisa diulang setelah reimport dengan hasil identik.
6. Satu alat. Command lama dipensiunkan untuk tiga cabang ini setelah alat baru lolos (tidak dihapus dulu — dipakai cabang lain/test).

## 4. Rancangan

### 4.1 Langkah 1 — Bangun Lembar Kerja per cabang (read-only)

Command baru `app:reconcile-build --pop-id= --legacy-sql= --excel= [--sheet=]` → `docs/database/excel/rekonsiliasi/{cabang}-{periode}-lembar-kerja.xlsx`. **Tidak menulis DB.**

Isi = **FULL OUTER JOIN Legacy × Excel pada RQ**, satu baris per RQ:

| Kelompok | Kolom |
|---|---|
| Kunci | `RQ` |
| Legacy (identitas — dipakai) | `CID Legacy`, `Nama Legacy`, `Alamat Legacy`, `Desa`, `Kecamatan`, `Kota`, `Status Legacy` (aktif/putus) |
| Excel (paket — dipakai) | `Baris Excel`, `CID Excel`, `Nama Excel`, `Kode Paket Excel` (info saja), `Speed Excel`, `Harga Excel` |
| Turunan | `Paket Final` (dari §4.2), `Paket Baru?` (Y/N) |
| DB sistem (info, pembanding) | `ID Sistem`, `Paket Sistem`, `Harga Sistem`, `Desa Sistem` |
| Klasifikasi | `STATUS` (kode tetap, §4.3) |
| Manusia | `KEPUTUSAN`, `CATATAN` |

Pencocokan RQ: legacy `IDPERMINTAAN` dinormalisasi ke angka (`RQ000561` → `561`); Excel: ekor CID (`E00RQ000561` → `561`). Tidak ada fallback nama.

### 4.2 Paket Final = fungsi harga Excel (deterministik)

1. Harga Excel diparse (`Rp 115,000`, `115.000`, `115000` → 115000). Gagal parse → STATUS `HARGA_INVALID`.
2. Cari paket katalog **Home** dengan `monthly_price` = harga **persis**. Kalau >1 → pilih yang bandwidth-nya = Speed Excel; masih >1 → STATUS `PAKET_AMBIGU`.
3. Tidak ada → `Paket Final` = usulan paket baru `Net{floor(harga/10000)*10}` (+ B/C bila nama sudah dipakai harga lain), bandwidth dari Speed Excel, `Paket Baru? = Y`.
4. Harga 0 → STATUS `GRATIS` (butuh keputusan: fasilitas/gratis/putus).

Aturan ini dipakai **sama** untuk ketiga cabang (menutup K4: Caruban 100k/115k ikut aturan yang sama).

### 4.3 STATUS (kode tetap) dan siapa yang memutuskan

| STATUS | Arti | KEPUTUSAN default |
|---|---|---|
| `COCOK` | RQ ada di Legacy (aktif) & Excel, harga valid, paket final jelas | `TERAPKAN` (otomatis) |
| `HANYA_LEGACY` | aktif di legacy, tidak ada di Excel | kosong — manusia: `PUTUS:YYYY-MM-DD` / `TETAP` |
| `HANYA_EXCEL` | baris Excel tanpa RQ legacy (CID salah tulis / pasang baru / tanpa CID) | kosong — manusia: `RQ:nnnnnn` (tunjuk RQ yang benar) / `ABAIKAN` |
| `PUTUS_DI_LEGACY` | putus di legacy tapi masih ditagih di Excel | kosong — manusia: `AKTIFKAN` / `TETAP_PUTUS` |
| `RQ_GANDA` | satu RQ muncul >1 baris Excel | kosong — manusia pilih baris |
| `HARGA_INVALID`, `PAKET_AMBIGU`, `GRATIS` | §4.2 | kosong — manusia isi kode paket / `GRATIS` |
| `PUTUS_KEDUANYA` | putus di legacy & tidak di Excel | `LEWATI` (otomatis) |

Kasus di `hasil-dry-run.md` sekarang jatuh rapi ke kelas ini: "CID milik pelanggan lain" = RQ Excel menunjuk orang lain → tetap `COCOK` per RQ **tetapi** ditandai `NAMA_BEDA` (kolom bantu, tidak memblokir — identitas ikut legacy); "nama tidak ditemukan" = `HANYA_EXCEL`.

### 4.4 Langkah 2 — Manusia mengisi KEPUTUSAN

Admin membuka file, filter STATUS ≠ `COCOK`, isi KEPUTUSAN. Keputusan lama dari config JSON (`manual_terminate_cids`, `cid_fixes`, `manual_overrides`) dibawa **sekali** ke kolom KEPUTUSAN saat build pertama (`--bawa-config=`), diberi CATATAN "dari config lama" supaya bisa ditinjau — sesudah itu JSON tidak dipakai lagi.

Build ulang (mis. Excel diperbarui) **mempertahankan** KEPUTUSAN yang sudah diisi per RQ (`--dari-lembar-lama=`).

### 4.5 Langkah 3 — Apply (nol pencocokan)

`app:reconcile-apply --file= [--apply]` (default dry-run):
- Validasi seluruh file dulu: tiap baris yang akan ditulis harus punya KEPUTUSAN valid; satu error → **tidak ada yang ditulis**, error dilaporkan per baris.
- Paket baru (`Paket Baru? = Y`) dibuat dulu — idempoten berdasar nama.
- Per baris `TERAPKAN`: identitas (nama, CID, alamat, desa) dari kolom Legacy; paket + `monthly_price` dari Paket Final / Harga Excel. Lewat `updateQuietly()` + audit log (pola `applyCorrection()` yang sudah ada — **bukan** `CustomerPackageService::change()`, tanpa prorata).
- `PUTUS:tanggal` → `CustomerTerminationService::terminate()` dengan `$effectiveAt` (ADHOC-347).
- Laporan akhir: jumlah per STATUS × KEPUTUSAN + **total harga aktif = total Excel** (cek silang wajib).

### 4.6 Langkah 4 — Verifikasi

Setelah apply, command build dijalankan lagi: semua baris yang diterapkan harus `Paket Sistem = Paket Final`, `Harga Sistem = Harga Excel`, `Desa Sistem = Desa Legacy`. Sisa selisih = 0 → cabang selesai.

### 4.7 Reimport DB dev

Karena keputusan ada di file, reimport → apply file yang sama → hasil identik. (Tahap lanjut, opsional: `import-legacy-sql` membaca lembar kerja langsung saat impor, sehingga tidak ada lagi fase "data salah lalu ditambal". Tidak dikerjakan sekarang.)

## 5. Yang dipakai ulang / disentuh

| Bagian | Sikap |
|---|---|
| `ParsesLegacySqlDump` (trait) | dipakai untuk membaca legacy |
| `loadLegacyIdentities()`, `findVillage()` (command lama) | logika dipindah ke service bersama |
| `applyCorrection()` (command lama) | dipindah ke service bersama, dipakai apply |
| `CustomerTerminationService::terminate($effectiveAt)` | dipakai apa adanya |
| `InternetPackageSeeder` | paket baru dari §4.2 dicatat juga di sini supaya reproduksibel |
| `CustomerPackageReconcileFromExcelCommand` | **tidak disentuh**; tidak dipakai lagi untuk 3 cabang ini |
| Config JSON 3 cabang | dibaca sekali (`--bawa-config`), lalu dibekukan |

## 6. Risiko

| Risiko | Mitigasi |
|---|---|
| Excel tidak punya CID/RQ untuk sebagian baris → banyak `HANYA_EXCEL`. | Itu memang keputusan manusia; file menampilkan Nama/Alamat Legacy terdekat sebagai **petunjuk** (kolom info, bukan pencocokan otomatis). |
| Harga sama dimiliki >1 paket katalog (mis. paket cabang lain). | Tie-break Speed; sisanya `PAKET_AMBIGU`, bukan tebakan. |
| Banyak paket baru bermunculan karena harga promo/aneh. | Daftar paket baru tampil di sheet terpisah "PAKET BARU" untuk disetujui sebelum apply. |
| Keputusan Slahung yang sudah diambil (87 putus, 32 WiFi RT dihapus, 9 fasilitas tetap) hilang. | Dibawa lewat `--bawa-config` + CATATAN; WiFi RT → KEPUTUSAN `HAPUS`. |

## 7. Pertanyaan terbuka

- **P1** — Baris `HANYA_EXCEL` yang ternyata pelanggan baru (belum ada di legacy): dibuat sebagai pelanggan baru dari Excel, atau di luar cakupan (didaftarkan manual lewat Pendaftaran)?
- **P2** — `PUTUS_DI_LEGACY` tapi masih ditagih Excel (Siman: 14 orang): default usulan = `AKTIFKAN` (Excel = kondisi terbaru). Setuju?

## 8. Test (saat koding)

- Join RQ: normalisasi `RQ000561`/`E00RQ000561`/`E1X7ARQ000561` → 561; tanpa fallback nama (baris nama sama, RQ beda → dua baris terpisah).
- §4.2: harga persis → paket katalog; harga baru → usulan `Net{…}`; bentrok nama → varian B; harga teks `Rp 115,000` terbaca.
- Apply: satu KEPUTUSAN invalid → nol tulis; identitas dari kolom legacy, harga dari Excel; tidak ada baris prorata; apply dua kali = hasil sama.
- Data nyata (read-only): build Caruban → jumlah per STATUS dicatat di TASKS sebagai baseline.
