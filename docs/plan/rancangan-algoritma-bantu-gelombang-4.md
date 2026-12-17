# Rancangan Algoritma Bantu — Gelombang 4 ("terasa seperti AI", tetap aman)

> Status: **dikoding 2026-12-17 (ADHOC-397), belum commit.** Catatan implementasi & penyimpangan: §10.
> Cakupan: 4 usulan yang disetujui user — (1) Tiket Serupa & Cara Penyelesaiannya,
> (2) Ringkasan Harian Otomatis, (3) Prakiraan Beban Kerja Minggu Depan,
> (5) Saran Kata saat Mengisi Catatan. **Usulan (4) "Pengingat hal yang sering
> terlewat" DITOLAK user 2026-12-17**, jadi tidak dirancang dan jangan dikoding.
> Nomor dipertahankan supaya sama dengan percakapan.
> Ditulis untuk pembaca yang **tidak ikut percakapan**. Baca §0 dan §1 dulu.

Dokumen saudara: `rancangan-algoritma-bantu-risiko-rendah.md` (gelombang 2),
`rancangan-algoritma-bantu-gelombang-3.md`, `rancangan-global-search.md` (ADHOC-395).

---

## 0. Latar belakang & prinsip

User minta fitur yang "lebih canggih, terasa seperti AI, tapi tidak berisiko".
Pegangan rancangan ini: **yang canggih adalah perhitungannya, keluarannya tetap saran
yang hanya dibaca.** Gelombang 1 ditolak bukan karena algoritmanya rumit, tapi karena
hasilnya bertindak sendiri, menyentuh uang, atau melabeli orang.

Semua teknik di sini dihitung **di PHP/SQL sendiri**: tanpa model AI, tanpa layanan
luar, tanpa dependency baru. Data pelanggan tidak keluar dari server.

**Prinsip pengaman (wajib, akumulasi gelombang 2 & 3).** Kalau implementasi melanggar,
berhenti dan tanya user:

1. **Read-only.** Algoritma tidak menulis/mengubah data bisnis.
2. **Saran, bukan keputusan.** Hasilnya terlihat dan bisa diabaikan. Tidak ada blokir baru.
3. **Fakta, bukan label.** Tanpa skor/peringkat orang, tanpa merah/hijau yang menilai.
4. **Hormati Region scope + permission halaman tujuan** (`EffectiveAccessService`,
   bukan `$user->pops()`).
5. **Gagal = diam.** Error atau data kurang → fitur tidak tampil.
6. **Tidak menyentuh uang.** Angka hasil algoritma tidak masuk tagihan/pembayaran/setoran.
7. **(Baru) Data cukup atau tidak tampil.** Setiap fitur punya ambang data minimum.
   Di bawah ambang, fitur diam, tidak menampilkan hasil "setengah jadi" yang menyesatkan.

---

## 1. Diagnosa awal — prasyarat data (PENTING, baca dulu)

### 1.1 DB dev tidak bisa dipakai untuk menilai

Dicek 2026-12-17 (read-only) di DB dev:

| Data | Isi di dev |
|---|---|
| `tickets` | **0 baris** |
| `ticket_histories` aksi `diselesaikan` | 0 |
| `task_maintenances.kendala_teknis` | 0 |
| `tasks` | 3 baris (semua 2026-12) |

Tiga dari empat usulan (1, 3, 5) **bergantung pada kualitas dan jumlah riwayat**.
Riwayat itu hanya ada di **production** (live). Rancangan ini tidak mengakses prod.

### 1.2 Langkah 0 sebelum koding: ukur data prod (oleh user / dengan izin user)

Satu set query **read-only** untuk dijalankan di prod. Hasilnya menentukan usulan
mana yang layak:

| Pertanyaan | Untuk usulan | Ambang layak (usulan) |
|---|---|---|
| Berapa tiket per Region sejak sistem jalan, per bulan? | 1, 3 | ≥ 8 minggu riwayat per Region |
| Berapa % `tickets.detail_keluhan` berisi ≥ 15 karakter? | 1, 5 | ≥ 60% |
| Berapa % `ticket_histories.reason` (aksi `diselesaikan`) berisi ≥ 10 karakter? | 1 | ≥ 40% |
| Berapa % `task_maintenances.kendala_teknis` berisi ≥ 10 karakter? | 1, 5 | ≥ 40% |
| Berapa % tiket punya `issue_category_id`? | 1 | info, bukan syarat |
| Contoh 20 teks acak (disamarkan) | 1, 5 | dinilai user: bermakna atau asal isi? |

Kalau ambang tidak tercapai, usulan itu **ditunda**. Tidak dipaksakan dengan data
tipis. Angka ambang di atas adalah tebakan awal Claude dan perlu dikonfirmasi user.

### 1.3 Peta sumber data (dari skema)

- **Tiket** (`tickets`): `detail_keluhan` (keluhan, ditulis helpdesk), `catatan_teknis`,
  `issue_category_id` → `ticket_issue_categories.name`, `customer_odp` (snapshot),
  `pop_id`, `handler`/`status`, `resolved_at`, `created_at`.
- **Penyelesaian tiket pra-FOP**: `TicketService::close()` menulis
  `ticket_histories` (`action` = `diselesaikan`, `reason` opsional).
- **Penyelesaian tiket pasca-FOP**: `tickets.fop_task_id` → `fop_tasks.task_id` →
  `tasks` → `task_maintenances` (`kendala_teknis` + material: `kabel`, `modem`,
  `patchcord`, `sleeve`, `lainnya`).
- **Angka dashboard** yang sudah ada: `DashboardBranchInsightService` (Rapor Region,
  ADHOC-343: per Region + dibanding periode lalu), `DashboardModuleStatsService`
  (ringkasan modul), `NocAnalyticsService`, `TeknisiWorkloadService` (beban hari ini).

---

## 2. Usulan 1 — Tiket Serupa & Cara Penyelesaiannya

### 2.1 Masalah yang dijawab

Staf NOC/helpdesk (terutama yang baru) menerima keluhan yang sebenarnya pernah
terjadi dan pernah diselesaikan. Pengalaman itu tersimpan di tiket lama, tapi tidak
ada cara menemukannya selain ingatan orang.

### 2.2 Perilaku

Di halaman Detail Tiket (dan Worksheet NOC saat tiket dibuka) muncul panel lipat:

> **Tiket serupa (60 hari, Region yang sama)**
> - TKT-20261203-000041 · "internet mati lampu LOS merah" · selesai: *ganti patchcord*
> - TKT-20261128-000017 · "los merah sejak pagi" · selesai: *sambung ulang kabel drop*
> - Ringkas: 2 dari 3 diselesaikan dengan perbaikan kabel/patchcord.

- Maksimal 3–5 tiket. Tiap nomor tiket adalah link ke Detail tiket itu.
- Panel **tidak tampil** kalau tidak ada yang cukup mirip (prinsip 5 & 7).
- Tanpa tombol aksi. Tidak mengubah kategori, handler, prioritas, atau eskalasi.

### 2.3 Algoritma

1. **Kandidat lewat SQL (murah):** tiket yang sudah selesai (pra-FOP `closed` atau
   FOP dengan task `selesai`), di Region yang boleh dilihat user, 60 hari terakhir.
   Kalau tiket punya kategori atau ODP, utamakan yang sama. `limit 300`, kolom minimum.
2. **Normalisasi teks:** huruf kecil, buang angka/tanda baca, buang stopword bahasa
   Indonesia (daftar pendek di kode: "yang", "dan", "di", "sudah", "pak", "bu", …),
   lalu samakan beberapa sinonim lapangan (`los`/`lost` → `los`, `wifi`/`wi-fi`).
3. **TF-IDF + cosine similarity** antara keluhan tiket yang dibuka dan tiap kandidat,
   dihitung di PHP atas ≤ 300 dokumen pendek.
4. Ambil skor ≥ ambang (mis. 0,35) dan maksimal 5. Di bawah ambang → panel diam.
5. Teks "selesai: …" diambil dari `ticket_histories.reason` (pra-FOP) atau
   `kendala_teknis` + material terpakai (pasca-FOP). Kalau kosong, cukup tampil "selesai" tanpa teks.

### 2.4 Keamanan & permission

- Panel hanya tampil untuk user yang boleh membuka Detail tiket itu sendiri. Tiket
  serupa diambil hanya dari Region dalam scope user. Link tujuan tetap dicek
  permission & scope di halamannya (tidak ada jalan pintas).
- Yang ditampilkan: nomor tiket, potongan keluhan (maks ±80 karakter), ringkas
  penyelesaian. **Tidak** menampilkan nama/HP/alamat pelanggan lain di panel.
- Skor kemiripan **tidak** ditampilkan sebagai angka. Itu detail teknis, bukan informasi
  untuk staf.

### 2.5 Performa

- Dihitung saat panel dibuka (lazy, endpoint GET terpisah), bukan saat render halaman.
- Hasil boleh di-cache per tiket ±10 menit. Kunci cache wajib memuat scope user,
  karena scope berbeda menghasilkan kandidat berbeda.
- Test penjaga: jumlah query endpoint tetap (≤ 3), tidak tumbuh dengan jumlah kandidat.

---

## 3. Usulan 2 — Ringkasan Harian Otomatis (kalimat dari data)

### 3.1 Masalah yang dijawab

Dashboard berisi banyak kartu angka. Atasan/FOP harus membaca dan menyimpulkan sendiri
"hari ini bagaimana". Rapor Region (ADHOC-343) menjawab **"Region mana yang lemah
dalam satu periode"**. Belum ada yang menjawab **"apa yang terjadi hari ini"** dalam
satu kalimat.

### 3.2 Perilaku

Satu kartu di Dashboard, satu paragraf per Region dalam scope (atau satu paragraf
gabungan untuk user satu Region):

> **Hari ini (17/12/2026), Region Siman:** 12 tiket masuk (rata-rata harian 30 hari:
> 8), 9 diselesaikan. 5 PSB selesai, 2 masih berjalan. Kolektor mencatat 14
> pembayaran.

- Kalimat disusun dari **template** + angka. Bagian yang angkanya 0 atau datanya
  tidak ada **dihilangkan**, bukan ditulis "0".
- Pembanding hanya "rata-rata harian 30 hari" milik **area itu sendiri**. Tidak ada
  perbandingan antar-Region (itu tugas Rapor Region) dan tidak ada nama orang.
- Kata netral: "lebih banyak dari biasanya", bukan "buruk"/"bermasalah". Tanpa warna.

### 3.3 Sumber angka (wajib satu sumber)

- **Dilarang** menulis rumus hitungan baru. Angka diambil dari service yang sudah
  menghitungnya untuk dashboard/badge (`DashboardModuleStatsService`,
  `DashboardBranchInsightService`, `NocAnalyticsService`, dsb.), dengan parameter
  periode = hari ini. Kalau angka yang dibutuhkan belum punya method, tambahkan method
  di service pemiliknya, bukan di generator kalimat.
- Generator kalimat = kelas kecil (`DailySummaryNarrator`) yang **hanya** menerima
  array angka dan mengembalikan string. Mudah diuji unit tanpa DB.
- Tiap angka hanya disebut kalau user punya permission melihat modul asalnya
  (mis. kalimat pembayaran hanya untuk yang boleh melihat laporan pembayaran; Sales
  tidak, sesuai RBAC larangan #4).

### 3.4 Risiko

- Rendah. Risikonya adalah angka kalimat berbeda dengan kartu di sebelahnya. Itu dicegah
  dengan aturan satu sumber + test yang membandingkan angka kalimat dengan angka kartu.

---

## 4. Usulan 3 — Prakiraan Beban Kerja Minggu Depan

### 4.1 Masalah yang dijawab

FOP menyiapkan tim tanpa gambaran berapa tiket/task yang biasanya masuk minggu depan.
Yang ada sekarang: beban **hari ini** (`TeknisiWorkloadService`) dan task yang sudah terjadwal.

### 4.2 Perilaku

Kartu di Dashboard FOP:

> **Perkiraan 7 hari ke depan — Region Siman**
> Tiket masuk: ±35–45 (paling ramai: Senin) · PSB sudah terjadwal: 6
> *Perkiraan dari pola 8 minggu terakhir.*

- **Rentang**, bukan satu angka pasti, supaya tidak dibaca sebagai target.
- "PSB sudah terjadwal" adalah **fakta** (hitungan task terjadwal), bukan perkiraan.
  Keduanya dipisah jelas.
- Kalau riwayat < 8 minggu (prinsip 7) → kartu menampilkan "Belum cukup data untuk
  perkiraan" atau tidak tampil.

### 4.3 Algoritma

1. Hitung tiket masuk per hari per Region selama 8 minggu terakhir (`created_at`,
   satu query agregat `GROUP BY tanggal`).
2. Untuk tiap hari dalam seminggu (Senin…Minggu), ambil 8 nilai hari yang sama.
   Perkiraan = **median**, rentang = persentil 25–75. Median dipakai karena tahan
   terhadap satu hari gangguan massal yang ekstrem.
3. Jumlahkan 7 hari ke depan → rentang mingguan. Hari dengan median tertinggi → "paling ramai".
4. Tanpa tren naik/turun, musim, atau libur nasional di fase 1 (sederhana dulu).
   Kalau user mau, libur nasional bisa ditambah sebagai daftar tanggal manual.

### 4.4 Risiko

- Rendah. Hanya angka berlabel "perkiraan". Tidak mengatur jadwal dan tidak menilai teknisi.
- Data sistem baru jalan sejak ±2026-07. Untuk Region dengan migrasi belakangan,
  riwayat bisa < 8 minggu, dan ambang prinsip 7 menangani itu.
- Tiket hasil migrasi/impor (kalau ada `created_at` palsu massal di satu hari) bisa
  merusak median. Kecualikan tiket yang `created_by`-nya proses impor, kalau ada.
  **Dicek saat koding.**

---

## 5. Usulan 5 — Saran Kata saat Mengisi Catatan

### 5.1 Masalah yang dijawab

Helpdesk mengetik `detail_keluhan` dan teknisi mengetik `kendala_teknis` berulang-ulang
dengan frasa yang hampir sama ("internet mati, lampu LOS merah", "ganti patchcord
SC-UPC"). Mengetik di HP lambat.

### 5.2 Perilaku

- Saat mengetik, muncul satu saran lanjutan berwarna abu di bawah kolom:
  `ganti ad` → *"…aptor ONT 12V"*. Tekan **Tab** atau ketuk saran untuk memakainya.
  Abaikan dengan terus mengetik.
- Hanya di kolom teks tertentu: `detail_keluhan` (form tiket) dan `kendala_teknis`
  (laporan MTN). Kolom lain tidak.
- Saran hanya **menyisipkan teks yang terlihat dan bisa diedit**. Tidak mengubah
  kategori, status, prioritas, atau field lain.

### 5.3 Algoritma

1. **Bangun kamus frasa (offline):** Artisan command terjadwal (malam hari) membaca
   teks 6 bulan terakhir, menormalisasi, lalu menghitung n-gram (2–4 kata) beserta
   frekuensinya. Hasilnya disimpan sebagai **file JSON kecil di storage/cache**.
   Ini data turunan, bukan tabel bisnis, bisa dihapus dan dibangun ulang kapan saja.
2. **Saran (online):** dari 1–3 kata terakhir yang diketik, cari lanjutan dengan
   frekuensi tertinggi di kamus. Dilakukan **di browser** atas kamus yang diunduh
   sekali per sesi (kecil, ±puluhan KB), jadi tanpa request per ketikan.

### 5.4 Privasi — aturan keras

Catatan lama bisa memuat **nama pelanggan, nomor HP, alamat, nomor seri**. Saran tidak
boleh membocorkannya ke pelanggan atau Region lain. Karena itu frasa hanya masuk kamus kalau:

- **tidak mengandung angka** (membuang HP, SN, nomor rumah, nominal);
- muncul di **≥ 10 tiket/laporan berbeda** dan ditulis **≥ 3 user berbeda** (gaya
  k-anonymity: frasa pribadi satu kasus tidak pernah lolos);
- tidak mengandung kata dari daftar tolak (nama pelanggan tidak bisa didaftar satu per
  satu, tapi dua syarat di atas sudah menyaring nama yang jarang muncul).

Kamus bersifat **global** (lintas Region). Ini aman karena yang tersisa hanya frasa
teknis umum yang lolos syarat di atas. Test penjaga: frasa yang hanya muncul di satu
tiket, atau mengandung angka, tidak pernah ada di kamus.

### 5.5 Risiko

- Rendah–sedang. Satu-satunya risiko nyata adalah privasi (§5.4), dan itu dikunci aturan + test.
- Kalau teks lama berkualitas rendah (§1.2), sarannya ikut buruk. Ambang prinsip 7:
  kamus < 50 frasa → fitur tidak tampil.

---

## 6. Yang sengaja tidak dibuat

- **Usulan 4 (pengingat hal yang sering terlewat di form laporan): ditolak user 2026-12-17.**
- Klasifikasi otomatis kategori/handler/prioritas tiket (gelombang 1, ditolak).
- Skor, prediksi, atau peringkat per pelanggan maupun per teknisi.
- Model AI/LLM, embedding, atau layanan luar. Semua di PHP/SQL/JS sendiri.

## 7. Ringkasan & keputusan yang dibutuhkan

| # | Usulan | Teknik | Bergantung data prod? | Risiko | Keputusan dibutuhkan |
|---|---|---|---|---|---|
| 1 | Tiket Serupa | TF-IDF + cosine | **Ya** (teks keluhan & penyelesaian) | rendah | ambang §1.2; jendela 60 hari ok? |
| 2 | Ringkasan Harian | template kalimat | Tidak (pakai angka dashboard) | rendah | kalimat untuk role mana saja |
| 3 | Prakiraan Beban | median per hari-dalam-minggu | **Ya** (≥ 8 minggu) | rendah | cukup tiket, atau task juga? |
| 5 | Saran Kata | n-gram | **Ya** (teks) | rendah–sedang (privasi) | kolom mana saja; ambang k-anonymity |

Urutan usulan: **2 → (ukur prod §1.2) → 3 → 1 → 5**. No. 2 tidak bergantung data prod,
jadi bisa jalan duluan. Sisanya menunggu hasil ukur.

## 8. Test (pola wajib)

Nama sesuai gejala, PHPUnit `#[Test]`, **red dulu di kode lama**, jalankan file terdampak saja.

- `TiketSerupaHanyaDariRegionDalamScopeTest`, `TiketSerupaDiamBilaTidakAdaYangMiripTest`,
  `TiketSerupaTidakMenampilkanIdentitasPelangganLainTest` (1)
- `RingkasanHarianAngkanyaSamaDenganKartuDashboardTest`,
  `RingkasanHarianMenyembunyikanBagianTanpaPermissionTest` (2)
- `PrakiraanBebanDiamBilaRiwayatKurangDelapanMingguTest`,
  `PrakiraanBebanMemakaiMedianBukanRataRataTest` (3)
- `KamusSaranKataTidakMemuatFrasaBerangkaAtauKasusTunggalTest` (5)
- Unit murni: normalisasi teks & TF-IDF (1), `DailySummaryNarrator` (2), median/persentil (3), n-gram (5).

Batas test (dicatat apa adanya): kualitas saran (#1, #5) hanya bisa dinilai dengan
data prod nyata. Test membuktikan **aturan keamanan dan ambang**, bukan "sarannya bagus".
Interaksi Tab/klik saran (#5) dicek di browser (Playwright).

---

## 9. Penempatan di layar (ditambahkan 2026-12-17)

Ditentukan dari view yang ada sekarang. Prinsipnya: **ditaruh di tempat datanya sedang
dipakai**, bukan halaman baru. Tidak ada menu baru.

| # | Halaman | File | Posisi |
|---|---|---|---|
| 1 | Detail Tiket | `resources/views/tickets/show.blade.php` | Tepat **di bawah** blok "Detail Keluhan & Catatan Teknis" (±baris 780), **di atas** "Dual-Column History Timelines" (±baris 809). Panel lipat, tertutup default, dimuat lazy saat dibuka. |
| 1 | Worksheet NOC | `resources/views/noc/worksheet.blade.php` | Opsional fase 2: ikon kecil "ada tiket serupa" di baris tiket yang membuka panel yang sama. Fase 1 cukup di Detail Tiket. |
| 2 | Dashboard Operasional | `resources/views/dashboard.blade.php` | Kartu paling atas, **di bawah header** "Dashboard Operasional" (±baris 67–94) dan **di atas** filter bar. Isinya selalu **hari ini**: ikut filter Region, **tidak** ikut filter bulan (diberi label tanggal jelas supaya tidak tertukar dengan angka periode di bawahnya). |
| 3 | FOP Dashboard, mode "Operasional Harian" | `resources/views/fop/dashboard.blade.php` | Kartu di kelompok samping, **di atas** "Radar Teknisi & Workload Status" (±baris 339). Beban hari ini (radar) dan perkiraan 7 hari berdampingan. Tidak di mode "Rekapitulasi Analitik". |
| 5 | Form Buat Tiket | `resources/views/tickets/create.blade.php` | Di kolom **Detail Keluhan** (textarea `detailKeluhan`, ±baris 631): saran abu satu baris di bawah textarea. |
| 5 | Laporan Maintenance | `resources/views/tasks/maintenance-report.blade.php` | Di kolom **Kendala Teknis** (textarea `kendala_teknis`, ±baris 78), dengan perilaku yang sama. |

### 9.1 Catatan penempatan

- **#1 tidak ditaruh di form Buat Tiket.** Form itu sudah punya peringatan tiket ganda
  (`checkDuplicates()`). Menambah panel kedua saat mengetik membuat layar ramai, dan
  keluhan belum lengkap saat diketik sehingga kemiripannya belum akurat. Bisa
  dipertimbangkan ulang kalau user minta.
- **#2 tidak bentrok dengan "Kondisi Usaha Saat Ini"** (badge denyut di header
  dashboard). Badge menilai status per bidang dalam periode filter. Ringkasan Harian
  hanya bercerita angka hari ini, tanpa warna status.
- **#3 hanya untuk user yang bisa membuka FOP Dashboard.** Tidak ditaruh di Dashboard
  Operasional supaya tidak bercampur dengan angka periode bulanan.
- **#5 tidak diterapkan ke kolom lain** (catatan verifikasi, alasan tolak, dsb.) di fase 1.

---

## 10. Catatan implementasi (2026-12-17, ADHOC-397)

User minta langsung implementasi. Urutan §7 (ukur prod dulu) dilewati karena tiap
fitur sudah punya ambang "data cukup atau diam": tanpa data cukup, fitur tidak tampil.
Ukur prod (§1.2) tetap dibutuhkan untuk **menilai kualitas**, bukan untuk keamanan.

| # | Berkas utama | Catatan |
|---|---|---|
| 2 | `app/Services/DailySummaryService.php`, `app/Support/DailySummaryNarrator.php`, `dashboard.blade.php` | Satu kalimat untuk pilihan filter Region (bukan satu paragraf per Region). Angka "hari ini" tidak ada di kartu dashboard (kartu = per bulan), jadi test "angka sama dengan kartu" diganti: definisi tiket selesai memakai `Ticket::selesaiBetween()` (sumber yang sama dengan tab Selesai Worksheet Helpdesk). Gerbang: tiket `tickets.history.view`, PSB `task.view.all`, pembayaran `payments.view`. Pembanding: ≥ 1,5× / ≤ 0,5× rata-rata. |
| 3 | `app/Services/TicketLoadForecastService.php`, `app/Support/WeeklyLoadForecaster.php`, `fop/partials/_load_forecast.blade.php` | Riwayat = 8 minggu sebelum hari ini; perkiraan = besok s/d +7. Rentang = Σ P25 … Σ P75 (bukan persentil total mingguan, sengaja kasar). "Paling ramai" hanya bila satu hari jelas tertinggi. Tiket tidak punya jalur impor, jadi tidak ada pengecualian. Tiket saja (task tidak ikut diperkirakan). |
| 1 | `app/Services/SimilarTicketService.php`, `app/Support/TextSimilarity.php`, route `tickets.similar`, `tickets/partials/_similar-tickets.blade.php` | **Penyimpangan:** judul panel selalu tampil (tertutup); kalau dibuka dan kosong muncul kalimat netral. Alasannya: isi dimuat lazy, jadi saat render belum diketahui ada/tidak. Cache 10 menit per tiket + user. Query tetap 3–4, tidak tumbuh (dijaga test). Jalur pasca-FOP: `kendala_teknis` + nama material yang terisi. |
| 5 | `app/Support/PhraseDictionaryBuilder.php`, `app/Services/PhraseSuggestionService.php`, command `phrase-suggestions:build` (jadwal 02:30), route `phrase-suggestions.show`, `components/phrase-suggest.blade.php` | Dua kamus (`keluhan`, `kendala`), file `storage/app/private/phrase-suggestions/*.json` (disk `local`). Penulis laporan MTN = `tasks.completed_by` (fallback `updated_by`). Saran hanya muncul saat kursor di ujung teks dan butuh ≥ 1 kata utuh sebagai konteks. Tab hanya dicegat bila ada saran. |

**Belum:** ukur data prod (§1.2) dengan izin user; uji browser (dev 0 tiket, kamus
kosong, jadi #1/#5 diam di dev); kamus pertama di prod perlu `php artisan
phrase-suggestions:build` sekali (atau tunggu jadwal malam).

---

## 11. Alat ukur kualitas (2026-12-17, lanjutan ADHOC-397)

User minta kualitas #1, #3, #5 ditingkatkan. Kualitas hanya bisa dinilai di data prod,
dan prod tidak diakses tanpa izin. Jadi yang dibuat: **alat ukur read-only** yang menilai
ketiga fitur dengan kode yang sama dengan yang tampil ke staf, plus kenop ambang yang
bisa disetel dari hasilnya.

```bash
php artisan algoritma-bantu:evaluasi                      # semua bagian
php artisan algoritma-bantu:evaluasi --bagian=serupa      # data | prakiraan | serupa | saran
```

Keluaran **hanya angka agregat per Region/ambang**, tanpa teks keluhan, nama, HP, atau
nomor tiket (dijaga test), jadi aman ditempel ke percakapan. Tidak menulis apa pun.

| Bagian | Cara ukur | Yang dibaca |
|---|---|---|
| 1. Kesiapan data | §1.2 per Region | tiket, minggu riwayat, % keluhan ≥ 15 huruf, % alasan selesai / laporan MTN ≥ 10 huruf, layak #3/#1/#5 |
| 2. Prakiraan (#3) | backtest 8 minggu lampau, tiap titik hanya memakai data sebelumnya; 4 varian (4/8/12 minggu, pita P25–75 / P10–90) | % "kena" (aktual dalam rentang), selisih median vs aktual, dibanding cara naif "minggu depan = minggu ini" |
| 3. Tiket Serupa (#1) | 300 tiket terbaru, dicari seolah saat tiket dibuat (kandidat dibuat sebelumnya saja); ambang 0,25–0,50 | cakupan, kecocokan kategori saran teratas (proksi "benar-benar mirip"), % saran yang punya cara penyelesaian |
| 4. Saran Kata (#5) | kamus dari 80% dokumen lama (aturan privasi penuh), "diketik ulang" pada ≤ 500 dokumen terbaru memakai `PhraseSuggester` (kembaran PHP logika browser) | saran muncul, % tepat, % ketikan dihemat |

Kenop di `config/algoritma_bantu.php` (env): `ALGO_SIMILAR_MIN_SCORE`, `ALGO_SIMILAR_WINDOW_DAYS`,
`ALGO_FORECAST_WEEKS`, `ALGO_FORECAST_LOW_PCT`, `ALGO_FORECAST_HIGH_PCT`. Ambang privasi
Saran Kata sengaja **bukan** kenop.

Perbaikan yang ketemu saat membuat alat ini: saran kata berhenti total kalau konteks
terpanjang memuat kata berangka (mis. "ganti 12v adaptor "). Sekarang mencoba konteks
lebih pendek (JS & PHP, kasus uji sama).

**Batas ukuran:** status "selesai" kandidat #1 dibaca keadaan sekarang; kecocokan
kategori hanya proksi (tiket tanpa kategori tak terukur); "% tepat" #5 mengandaikan
penulis menerima saran yang persis sama dengan yang akhirnya ia ketik.

**Langkah berikutnya:** jalankan di prod (oleh user, atau Claude dengan izin), tempel
hasilnya, lalu setel kenop dari angka.
