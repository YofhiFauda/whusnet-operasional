# Rancangan Algoritma Bantu — Gelombang 3 (7 usulan)

> Status: **rancangan, belum dikoding, belum masuk `docs/TASKS.md`** (ditulis 2026-12-16).
> Ditulis untuk pembaca yang **tidak ikut percakapan**. Baca §0 dulu.
> Dokumen saudara: `rancangan-algoritma-bantu-risiko-rendah.md` (gelombang 2, Fitur A–F)
> dan `rancangan-global-search.md` (ADHOC-395).

---

## 0. Latar belakang & prinsip

User meminta "algoritma cerdas": bukan AI/model, tapi aturan dan hitungan sederhana
yang mempercepat kerja staf. Riwayat sejauh ini:

1. **Gelombang 1 ditolak** karena terlalu berisiko. Isinya deteksi gangguan massal,
   skor prioritas tagih, pelanggan ganda fuzzy, foto daur ulang, dan prediksi churn.
   Pola masalahnya: bertindak sendiri, menyentuh uang/data, atau melabeli orang.
2. **Gelombang 2** (`rancangan-algoritma-bantu-risiko-rendah.md`):
   - Fitur A (pencarian HP toleran, `App\Support\PhoneSearch`) **sudah dikoding**;
   - Fitur B **ditunda user**;
   - C–F dirancang tapi di-skip user untuk sekarang.
3. **Gelombang 3 (dokumen ini):** 8 usulan baru. Usulan no. 1 (Pencarian Nomor
   Dokumen / Ctrl+K) **dicoret** karena sudah tercakup penuh di
   `rancangan-global-search.md` §5. Sisanya 7 usulan (no. 2–8). Nomor dipertahankan
   supaya sama dengan percakapan.

**Prinsip pengaman (wajib, sama dengan gelombang 2).** Kalau implementasi melanggar,
berhenti dan tanya user:

1. **Read-only.** Algoritma tidak menulis/mengubah data sendiri.
2. **Saran, bukan keputusan.** Hasilnya berupa tampilan/isian yang terlihat dan bisa
   diabaikan atau dikoreksi. Tidak ada blokir baru.
3. **Fakta, bukan label.** Tanpa skor, tanpa warna merah/hijau yang menilai orang.
4. **Hormati Region scope.** Pakai `EffectiveAccessService`, bukan `$user->pops()`.
5. **Gagal = diam.** Kalau error atau data kurang, fitur tidak tampil dan alur lama tetap jalan.
6. **Tidak menyentuh uang.** Angka hasil algoritma tidak boleh masuk tagihan,
   pembayaran, atau setoran. Prinsip ini ditambahkan di gelombang ini (lihat §7).

---

## 2. Usulan 2 — Bantuan isi tanggal

### 2.1 Diagnosa

- Ada **39 view** dengan `<input type="date">` dan **5** dengan `datetime-local`.
  Semuanya input native browser. Tidak ada library date picker (`package.json` hanya
  memuat Alpine + plugin `collapse`/`focus`).
- Input native sudah memberi kalender di HP dan laptop. Yang lambat adalah tanggal
  relatif yang sering dipakai: "hari ini", "besok", "minggu depan". Staf harus
  membuka kalender lalu mengklik.
- Format tampilan sudah seragam `23/12/2026` (ADHOC-381). Nilai yang dikirim tetap `Y-m-d`.

### 2.2 Penilaian ulang usulan awal

Usulan awal adalah mengetik teks bebas (`besok`, `senin`, `+3`, `25`) yang lalu
diterjemahkan. Ini **dipersempit**. Alasannya: mengganti input native dengan kolom
teks bebas menghilangkan kalender bawaan HP, menambah salah tafsir ("senin" = senin
ini atau depan?), dan harus diuji di 44 view.

### 2.3 Usulan (dipersempit)

- Tombol pintas kecil di bawah input tanggal **terpilih** (bukan semua 44):
  `Hari ini` · `Besok` · `+7 hari`. Klik → nilai input native diisi lalu terlihat langsung.
- Hanya dipasang di form yang memang sering diisi tanggal dekat. Kandidatnya
  ditentukan user: jadwal task, tanggal permintaan klien, janji bayar, tanggal transaksi gudang.
- Satu komponen Blade (`<x-date-shortcuts for="...">`) + sedikit Alpine. Tanpa library baru.

### 2.4 Risiko

Rendah. Nilai tetap lewat input native dan validasi server yang sudah ada. Satu hal
perlu dijaga: "hari ini" memakai tanggal `Asia/Jakarta` dari server (dirender di
Blade), bukan jam perangkat, supaya HP dengan jam salah tidak mengisi tanggal keliru.

---

## 3. Usulan 3 — Worklist kolektor dikelompokkan per desa

### 3.1 Diagnosa

- `CollectorWorklistService::dueInvoices()` mengurutkan `customer_id → due_date → id`
  supaya tagihan satu pelanggan berdempet (komentar §10 no. 2 di
  `CollectorWorklistController`). Halaman memuat `paginate(150)`.
- View `collector-worklist/index.blade.php` hanya menampilkan `full_name`, `cid`, dan
  `customer_code`. **Desa/alamat tidak tampil sama sekali.** Kolektor harus
  menghafal atau membuka detail untuk tahu ke mana harus pergi.
- Tidak ada kolom dusun/RT/RW di skema. Yang tersedia `village_id` (desa) dan teks `address`.

### 3.2 Usulan

- Urutan diganti menjadi `desa → pelanggan → due_date`. Daftar diberi **judul
  kelompok per desa**: "Desa Siman — 8 pelanggan, 11 tagihan, Rp 1.650.000".
- Baris pelanggan menampilkan potongan alamat (1 baris) supaya kolektor bisa
  langsung mengenali rumahnya.
- Pelanggan tanpa `village_id` dikumpulkan di kelompok "Desa belum diisi" di paling bawah.
- Tetap tanpa skor dan tanpa prioritas buatan. Hanya pengelompokan.

### 3.3 Risiko & yang harus dicek saat koding

- Pagination 150 bisa memotong satu desa di dua halaman. Judul kelompok di halaman 2
  diberi keterangan "(lanjutan)", dan totalnya dihitung per halaman, **bukan** diklaim
  total desa. Alternatifnya, hitung total per desa dengan query agregat terpisah.
  Pilihan ini diputuskan saat koding, dengan test.
- Total Rp di judul hanya **tampilan penjumlahan sisa tagihan yang tampil**. Angka itu
  tidak dipakai untuk setoran atau bayar (prinsip 6).
- Aturan "tagihan mana yang boleh ditagih" tetap satu sumber di
  `CollectorWorklistService`. Yang diubah hanya urutan dan tampilan.

---

## 4. Usulan 4 — Pembanding bulan lalu di laporan

### 4.1 Diagnosa

- Halaman laporan: `reports.customers`, `reports.invoices`, `reports.payments`,
  `reports.collector-monthly`, `reports.cs`, `warehouse.reports`, `warehouse.branch-sales.report`.
- Pembanding periode sebelumnya **sudah ada** di `CollectorMonthlyReportController`,
  `CsReportService`, dan `DashboardBranchInsightService` (Rapor Region, ADHOC-343).
- Laporan Pelanggan, Tagihan, dan Pembayaran **belum** punya pembanding.

### 4.2 Usulan

- Di kartu ringkasan Laporan Pelanggan/Tagihan/Pembayaran, tambahkan satu baris kecil
  di bawah angka utama: "11/2026: 1.240 (+35)".
- Periode pembanding = periode yang sama panjangnya tepat sebelum filter aktif
  (filter 1 bulan → bulan sebelumnya). Filter rentang bebas → **tanpa** pembanding,
  untuk menghindari pembanding yang menyesatkan.
- Warna netral (slate). Tanda `+`/`−` hanya angka, tanpa panah merah/hijau.
- Hitungan periode lalu **memakai query/service laporan yang sama** dengan parameter
  periode digeser. Jangan menulis rumus kedua (pola `DashboardModuleStatsService`:
  satu sumber rumus).

### 4.3 Risiko

- Biaya query bertambah 2 kali lipat untuk kartu ringkasan. Kalau laporan sudah lambat
  di data 50k (`rancangan-optimasi-performa-skala-15k.md`), ukur dulu.
- Definisi angka harus identik. Kalau laporan memakai filter status/Region, periode
  lalu ikut filter yang sama.

---

## 5. Usulan 5 — Saran di pratinjau import

### 5.1 Diagnosa

- Import pelanggan **sudah dua langkah**: `customers.import.validate` (pratinjau +
  `errors`/`warnings` per baris) → `customers.import.confirm`. Prinsip "tidak ada
  yang tersimpan sebelum dikonfirmasi" sudah berlaku.
- Pencocokan desa di `CustomerController::validateImport()` (±baris 2418) memakai
  **nama persis**: `Village::where('name', $villageNameInput)` + nama kecamatan persis.
  Kalau tidak cocok, hasilnya peringatan "Desa/Kelurahan 'X' tidak ditemukan di master
  wilayah; teks legacy tetap disimpan." **Tanpa saran.**
- Alias header kolom hanya sedikit (mis. `primary_phone` ?? `phone`).
- Ada fallback `resolveRegionFromAddress()` kalau kolom desa kosong.

### 5.2 Usulan

- Saat desa tidak ditemukan persis, peringatan diberi **saran**: "Mungkin maksudnya:
  **Sidorejo** (Kec. Siman)". Saran diambil dari desa di kecamatan yang sama, atau di
  seluruh master bila kecamatan kosong.
- Algoritma: normalisasi (huruf kecil, buang "desa"/"kel."/titik/spasi ganda) lalu
  `similar_text`/Levenshtein. Ambil maksimal 1–2 saran dengan kemiripan di atas ambang.
- **Saran tidak dipakai otomatis.** Perilaku simpan tetap seperti sekarang: teks legacy
  disimpan, `village_id` kosong. Staf yang yakin memperbaiki file Excel lalu
  mengunggah ulang.
- (Opsional, fase berikut) Alias header tambahan (`No HP`, `Telp`, `HP` →
  `primary_phone`). Ini mengubah cara file dibaca, jadi butuh persetujuan terpisah.

### 5.3 Risiko

- Master wilayah bisa ribuan desa, dan Levenshtein per baris × seluruh desa itu berat.
  Batasi ke desa di kecamatan yang sama. Kalau kecamatan kosong, muat daftar nama desa
  **sekali** per proses validasi (bukan per baris) lalu hitung di PHP.
- Dengan "tidak dipakai otomatis", salah saran tidak merusak data (prinsip 2).
- Relevan dengan memori proyek: data legacy multi-region sedang dibersihkan
  (ADHOC-348, Siman/Slahung belum). Saran ini membantu, tapi **bukan** pengganti
  keputusan user soal koreksi data.

---

## 6. Usulan 6 — Beban jadwal saat menjadwalkan task

### 6.1 Diagnosa

- `TeknisiWorkloadService::summarize()` sudah merangkum beban teknisi (status, jumlah
  task, lokasi terakhir) **untuk hari ini**, untuk sidebar Dashboard FOP dan antrean
  verifikasi. Jumlah query tetap, tidak tumbuh per teknisi.
- `TaskService::detectConflicts()` sudah mendeteksi jadwal bentrok per teknisi
  (dipakai `TaskController` ±baris 402 dan 574).
- Celahnya: saat FOP **memilih tanggal** di masa depan, tidak terlihat sudah berapa
  task di tanggal itu per tim/teknisi. Bentrok baru ketahuan sesudah memilih jam.

### 6.2 Usulan

- Di modal/form jadwal task, setelah tanggal dipilih tampil baris info:
  "Tanggal 23/12/2026: Tim A 3 task · Tim B 1 task · Teknisi X 2 task".
- Endpoint GET read-only kecil (per tanggal, ter-scope Region user), memakai query
  agregat `count` per teknisi untuk satu tanggal. Pola jumlah query tetap mengikuti
  `TeknisiWorkloadService`.
- Hanya info. Tidak ada pilihan otomatis dan tidak ada blokir. Bentrok tetap
  ditangani `detectConflicts()` seperti sekarang.

### 6.3 Risiko

- Rendah. Yang perlu dijaga: definisi "task di tanggal itu" harus sama dengan yang
  dipakai `detectConflicts()`/tim harian (`FopTaskTeamService`). Status mana yang
  dihitung (terjadwal, in_progress, lapor_nanti?) wajib memakai helper `TaskStatus`,
  bukan daftar status baru (aturan Enum di CLAUDE.md).

---

## 7. Usulan 7 — Estimasi panjang kabel saat survey

### 7.1 Diagnosa

- Koordinat sudah ada: `customers.latitude/longitude` dan `network_nodes`
  (latitude/longitude).
- Rumus jarak haversine **sudah ada** di `QrAttendanceService::haversineMeters()`.
- Surveyor sudah mengisi `cable_estimation_meter` (estimasi manual).
- **Kabel terkait uang:** `CableOverageService` (ADHOC-334) menghitung over kabel saat
  aktivasi. Penegasan user 2026-11-28 tercatat di sana: *"Patokan over = jatah gratis,
  bukan estimasi survey. Estimasi survey cuma perkiraan surveyor dan bukan acuan tagihan."*

### 7.2 Usulan

- Di form survey, di samping kolom `cable_estimation_meter`, tampilkan teks acuan:
  "Jarak garis lurus ke ODP terpilih ± 140 m" (haversine, dibulatkan ke 10 m).
- **Tanpa faktor cadangan buatan** (×1,3 dsb.): angka itu tebakan yang bisa dikira
  standar. Cukup jarak garis lurus, dengan label jelas "garis lurus, kabel
  sebenarnya lebih panjang".
- Hanya tampil kalau koordinat pelanggan **dan** ODP sama-sama ada. Kalau tidak, diam.
- Kolom estimasi tetap diisi surveyor dan **tidak** diisi otomatis.

### 7.3 Risiko

- **Prinsip 6 (tidak menyentuh uang) berlaku keras di sini.** Angka haversine tidak
  boleh disimpan, tidak boleh masuk `cable_estimation_meter`, dan tidak boleh dibaca
  `CableOverageService`. Test penjaga: menyimpan survey tidak menulis angka haversine
  ke kolom mana pun.
- Koordinat ODP/pelanggan legacy bisa salah atau kosong, sehingga angkanya menyesatkan.
  Label "garis lurus" + "acuan" mengurangi risiko, tapi user perlu memutuskan apakah
  angka ini memang membantu atau malah membingungkan surveyor.

---

## 8. Usulan 8 — Urutan bawaan daftar antrean

### 8.1 Diagnosa

Urutan default antrean saat ini **campur**:

| Halaman | Urutan sekarang |
|---|---|
| Antrean Survey (`CustomerSurveyController`) | terbaru dulu (`latest`/`created_at desc`) |
| Antrean Verifikasi Pemasangan (`CustomerVerificationController`) | terbaru dulu (`latest()`) |
| Worksheet NOC (`NocWorksheetController`) | terbaru dulu (`latest('created_at')`) |
| Verifikasi Pendaftaran (`CustomerRegistrationVerificationController`) | **terlama dulu** (`orderBy('created_at')`) |
| Antrean Isolir (`CustomerIsolirQueueController`) | `detected_at desc` + bisa diurutkan user |

Akibatnya, di antrean "terbaru dulu", pekerjaan yang sudah lama menunggu **tenggelam**
ke bawah atau ke halaman 2. Padahal pekerjaan itulah yang paling dekat melewati SLA.

### 8.2 Usulan

- Antrean kerja (Survey, Verifikasi Pemasangan, Worksheet NOC) default **terlama
  menunggu di atas**, mengikuti Verifikasi Pendaftaran yang sudah begitu.
- Ditambah satu tombol urut "Terbaru / Terlama". Pilihan disimpan di query string,
  bukan di DB.
- **Bukan** untuk halaman riwayat/List (Pelanggan, Tagihan, Pembayaran): di sana
  "terbaru dulu" memang wajar.

### 8.3 Risiko

- Bukan risiko data, tapi **risiko kebiasaan**: staf yang terbiasa melihat entri baru
  di atas akan bingung. Karena itu usulan ini perlu keputusan user per halaman.
- Kolom urut wajib ber-index (`created_at`/`id`). Jangan urut kolom tanpa index
  (selaras `rancangan-global-search.md` §4 no. 9 dan analisa index).

---

## 9. Ringkasan & keputusan yang dibutuhkan dari user

| # | Usulan | Fondasi yang sudah ada | Risiko | Keputusan dibutuhkan |
|---|---|---|---|---|
| 2 | Bantuan isi tanggal | input native, format ADHOC-381 | rendah | form mana yang diberi tombol pintas |
| 3 | Worklist kolektor per desa | urutan per pelanggan | rendah | total per halaman atau per desa |
| 4 | Pembanding bulan lalu | sudah ada di 3 laporan lain | rendah–sedang (beban query) | laporan mana dulu |
| 5 | Saran desa di pratinjau import | pratinjau 2 langkah sudah ada | rendah | alias header ikut atau tidak |
| 6 | Beban jadwal per tanggal | workload hari ini + deteksi bentrok | rendah | status task mana yang dihitung |
| 7 | Jarak garis lurus ke ODP | koordinat + haversine + estimasi surveyor | **sedang** (dekat urusan tagihan kabel) | dipakai atau tidak sama sekali |
| 8 | Antrean terlama di atas | Verifikasi Pendaftaran sudah begitu | rendah (kebiasaan staf) | halaman mana yang diubah |

Usulan urutan, kalau user setuju: **8 → 3 → 6 → 5 → 2 → 4 → 7**. Yang paling murah
dan langsung terasa didahulukan. No. 7 terakhir karena paling dekat dengan urusan uang.

## 10. Test (pola wajib)

Nama test sesuai gejala, PHPUnit `#[Test]`, **red dulu di kode lama**, jalankan hanya
file terdampak. Contoh nama:

- `AntreanSurveyTerlamaMenungguTampilDiAtasTest` (8)
- `WorklistKolektorDikelompokkanPerDesaTest`, `WorklistKolektorTanpaDesaDiKelompokTerakhirTest` (3)
- `BebanJadwalPerTanggalHanyaRegionSendiriTest` (6)
- `PratinjauImportMenyarankanDesaMiripTanpaMengubahDataTest` (5)
- `TombolHariIniMemakaiTanggalServerJakartaTest` (2)
- `PembandingBulanLaluMemakaiFilterYangSamaTest` (4)
- `JarakGarisLurusTidakPernahTersimpanKeEstimasiKabelTest` (7)

Batas test (dicatat apa adanya): interaksi Alpine (klik tombol pintas, info beban
setelah pilih tanggal) perlu dicek di browser (Playwright). Test feature hanya
membuktikan endpoint dan HTML awal.
