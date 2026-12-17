# Rancangan Algoritma Bantu Risiko Rendah

> Status: Fitur A **dikoding 2026-12-16** (tahap 1 List Pelanggan + tahap 2 sebelas halaman lain), belum commit. Fitur B **DITUNDA** (keputusan user 2026-12-16: terlalu berisiko untuk sekarang). Fitur C belum dikoding.
> Cakupan: 6 usulan — (A) Pencarian toleran, (B) Peringatan lunak saat input, (C) Ringkasan fakta pelanggan,
> (D) Isian otomatis, (E) Daftar "Perlu Dikerjakan Hari Ini", (F) Template teks siap salin.
> D–F ditambahkan 2026-12-16 (§8–§10), belum diputuskan user, belum dikoding.
> Dokumen ini ditulis untuk pembaca yang **tidak ikut percakapan** asalnya.

---

## 0. Latar belakang

User minta ide "algoritma cerdas" — bukan AI/model, tapi aturan & hitungan
sederhana yang mempercepat kerja staf. Gelombang ide pertama (deteksi gangguan
massal, skor prioritas tagih, deteksi pelanggan ganda fuzzy, deteksi foto
daur ulang, prediksi churn) **ditolak user karena terlalu berisiko**. Polanya:
ide-ide itu (1) bertindak sendiri, (2) menyentuh uang/data, atau (3) memberi
label penilaian ke orang. Kalau algoritmanya salah, dampaknya nyata.

Karena itu rancangan ini memakai **prinsip pengaman** yang wajib dipegang
seluruh fitur di bawah. Kalau implementasi melanggar salah satunya, berhenti
dan tanya user:

1. **Read-only** — algoritma tidak pernah menulis/mengubah data sendiri.
2. **Saran, bukan keputusan** — hasil selalu berupa tampilan/peringatan yang
   bisa diabaikan. Tidak ada blokir baru.
3. **Fakta, bukan label** — tampilkan angka/tanggal apa adanya. Tidak ada
   "pelanggan berisiko", "teknisi lambat", skor, atau warna merah yang menilai orang.
4. **Hormati Region scope** — saran/peringatan tidak boleh membocorkan data
   pelanggan di luar scope user (lihat CLAUDE.md "Larangan keras" #3).
5. **Gagal = diam** — kalau hitungan error/data kurang, fitur tidak tampil;
   alur kerja utama tetap jalan seperti sekarang.

---

## 1. Diagnosa awal (kondisi sekarang)

### 1.1 Pencarian pelanggan

- Pencarian List Pelanggan ada di
  `app/Http/Controllers/Concerns/RendersCustomerList.php` (±baris 171–185).
  Aturannya:
  - ada `@` → cari `email` prefix;
  - ada digit & tanpa spasi → cari `customer_code`, `cid`, `old_customer_id`,
    `old_request_id`, `primary_phone` (`LIKE %term%`), `identity_number`;
  - selain itu → `full_name LIKE %term%`.
- Input dibersihkan oleh `App\Support\LikeSearch::sanitize()` (buang `%`, `_`, `\`),
  dipakai di 49 tempat.
- Pencarian `primary_phone LIKE` tersebar di **12 file**: `RendersCustomerList`,
  `InvoiceController`, `PaymentController`, `TicketController`, `TaskController`,
  `TaskCreqBillingController`, `CustomerSurveyController`,
  `CustomerVerificationController`, `CustomerRegistrationVerificationController`,
  `PackageChangeRequestController`, `DeviceRetrievalReviewController`,
  `Warehouse/WarehouseCustomerReturnController`. Masing-masing menulis klausanya sendiri.
- **Format HP tidak dinormalisasi saat disimpan.** `CustomerRegistrationRequest`
  menerima `^(\+62|62|0)8…` dan menyimpannya apa adanya. Edit
  (`CustomerController` ±baris 869) cuma `required|string|max:20`.
- **Isi DB dev (dicek 2026-12-16, read-only):**

  | Awalan `primary_phone` | Jumlah |
  |---|---|
  | `62…` | **2.542** |
  | `0…` | 95 |
  | `+62…` | 19 |
  | lain (mis. `8…` tanpa awalan) | 54 |
  | kosong | 42 |

  Selain itu ada 20 baris berisi spasi/tanda `-`, dan 136 nomor HP dipakai
  oleh lebih dari satu pelanggan.

**Akar masalah:** staf mengetik HP seperti di WhatsApp/kertas (`0812…`), padahal
mayoritas data (hasil migrasi legacy) tersimpan `62812…`. `LIKE '%0812345%'` tidak
cocok dengan `62812345…` → **pelanggan dianggap "tidak ada"**. Staf lalu mencari
lewat nama (lebih lambat) atau, lebih buruk, mendaftarkan/membuat tiket ganda.

Masalah kedua, lebih ringan: pencarian nama memakai `LIKE %frasa utuh%`, jadi
urutan kata harus sama persis. "fitri yuni" tidak menemukan "Masudah Yuni Fitri".

### 1.2 Peringatan saat input

- **Sudah ada:** peringatan tiket ganda di `/tickets/create`. Alpine
  `checkDuplicates()` memanggil `tickets.duplicates` (`routes/web.php` ±1819),
  lalu helpdesk tetap boleh lanjut. Ini contoh pola yang benar dan **tidak perlu dibuat ulang**.
  `TicketService::create()` juga punya `$enforceDuplicateGuard` (blokir) yang
  sengaja hanya aktif di jalur QR → Portal.
- **Belum ada:** peringatan HP sudah dipakai di form Tambah/Edit Pelanggan.
  Cek `primary_phone` hanya ada di jalur import (`CustomerController` ±baris 2400).
  136 nomor yang dipakai bersama menunjukkan nomor ganda **sering sah**
  (satu keluarga/pemilik usaha punya beberapa sambungan). Karena itu jalurnya
  harus peringatan, bukan validasi unik.

### 1.3 Halaman detail pelanggan

- `resources/views/customers/show.blade.php` (controller `CustomerController::show`
  ±baris 1423) sudah punya kartu header: Langganan & biaya, PPPoE, Modem ONT &
  signal, Billing & tagihan, Kelengkapan profil. Tab Ringkasan juga punya
  "Ringkasan Waktu & Penanggung Jawab Per Tahap Workflow" dan "Ringkasan teknis jaringan".
- Fakta **operasional terkini** tersebar di tab lain: tiket ada di
  `tabs/_riwayat_ticketing`, kunjungan teknisi di task, pola bayar di
  invoice/payment. Helpdesk/NOC yang menerima telepon harus membuka 3–4 tab
  untuk menjawab "pelanggan ini sering gangguan? ada tunggakan? kapan terakhir
  teknisi datang?".

**Akar masalah:** datanya ada, tapi tidak diringkas di satu tempat untuk momen
"menerima telepon pelanggan".

---

## 2. Fitur A — Pencarian toleran

### 2.1 Perilaku

| Staf mengetik | Sekarang | Sesudah |
|---|---|---|
| `0812345678` | tidak menemukan `62812345678` | ketemu |
| `+62 812-345` | tidak ketemu (ada spasi → masuk cabang nama) | ketemu |
| `812345` | ketemu (substring) | tetap ketemu |
| `fitri yuni` | tidak menemukan "Masudah Yuni Fitri" | ketemu (tiap kata dicocokkan, urutan bebas) |
| `C1X4ARQ` / CID / kode | ketemu | **tidak berubah** |

### 2.2 Algoritma

Helper baru `App\Support\PhoneSearch` (sejajar dengan `LikeSearch`):

```text
core(term):
  digits = term tanpa spasi, '-', '.', '(', ')'
  jika digits tidak cocok ^\+?\d+$ → null (bukan nomor HP)
  buang awalan: '+62' → '', '62' → '', '0' → ''   (hanya satu kali, di depan)
  jika panjang < 6 → null   (terlalu pendek, hasil kebanyakan)
  return digits   // contoh: "0812-3456 78" → "812345678"
```

Pemakaian: `primary_phone LIKE %{core}%`. `core` adalah bagian yang **sama di
semua format tersimpan** (`62812…`, `0812…`, `+62812…`, `812…`), jadi tidak perlu
migrasi data. Kolom lain (`cid`, `customer_code`, dll.) tetap memakai term asli,
supaya kontrak lama tidak berubah.

Gerbang "ada digit & tanpa spasi" di `RendersCustomerList` diubah: term yang
`PhoneSearch::core()`-nya tidak null juga masuk cabang kode/HP walau berisi
spasi atau `-`. Komentar bug 2026-11-20 di sana ("Testing110 Bisnis") tetap
terlindungi karena nama usaha mengandung huruf, sehingga `core()` = null.

Pencarian nama berbasis token: pecah per spasi, maksimal 4 token, tiap token
minimal 2 huruf, lalu `where full_name LIKE %t1% AND full_name LIKE %t2% …`.

**Sengaja tidak dibuat:** fuzzy/Levenshtein untuk salah ketik. Biayanya
(full scan, hasil "mirip" yang membingungkan) tidak sebanding untuk tahap ini.

### 2.3 Lingkup bertahap

1. `RendersCustomerList` (List Pelanggan + turunannya) — dampak terbesar.
2. 11 file lain di §1.1 — ganti klausa `primary_phone LIKE` dengan helper yang
   sama. Ini perubahan mekanis, satu commit per beberapa file supaya mudah di-review.
3. Region scope **tidak disentuh**: helper hanya mengganti isi `where` di dalam
   query yang sudah ter-scope.

### 2.4 Risiko

- Term angka pendek seperti `0812` → `core` = `812`, panjangnya < 6 → `null` → kembali
  ke perilaku lama (term asli). Hasilnya tidak meledak.
- Performa: `LIKE %…%` sudah full scan sekarang, jadi tidak ada regresi.
  Perbaikan indeks tidak masuk cakupan ini.
- 20 baris yang tersimpan berisi spasi/`-` (`0812 345…`) tetap tidak cocok dengan
  `core` tanpa spasi. Datanya sedikit, jadi dicatat saja. Normalisasi data
  tersimpan adalah keputusan terpisah (lihat §5).

---

## 3. Fitur B — Peringatan lunak: "HP sudah dipakai" (DITUNDA)

> **Ditunda user 2026-12-16: "terlalu berisiko untuk sekarang".** Jangan dikoding
> tanpa persetujuan ulang. Bagian di bawah disimpan sebagai catatan rancangan saja.

### 3.1 Perilaku

Di form Tambah Pelanggan & Edit Pelanggan, saat kolom HP kehilangan fokus
(blur), dengan debounce:

> ⚠ Nomor ini juga dipakai oleh 2 pelanggan: **Budi S.** (C1X4…), **Toko Maju** (C1X4…).
> Tetap boleh disimpan bila memang satu pemilik.

- Tidak memblokir submit dan tidak menambah langkah konfirmasi.
- Saat Edit, pelanggan itu sendiri dikecualikan.
- **Region scope:** yang ditampilkan dengan nama/CID hanya pelanggan **di dalam scope user**
  (lewat `EffectiveAccessService`, bukan `$user->pops()`). Pelanggan di luar scope
  hanya dihitung: "…dan 1 pelanggan di Region lain". Tanpa nama, tanpa CID.

### 3.2 Teknis

- Endpoint GET read-only, misalnya `customers.phone-check` (route statis,
  diletakkan **sebelum** route `{customer}`). Permission sama dengan form asalnya
  (`customers.create` / `customers.update`; nama ability final dicek di `features × actions`).
- Pencocokan memakai `PhoneSearch::core()` dari Fitur A. Karena itu **Fitur A
  wajib selesai lebih dulu.** Pencocokannya `LIKE %core%` dengan core lengkap (≥ 9 digit),
  supaya cocok lintas format.
- URL endpoint dirender server-side (`route()` di atribut `data-*`), sesuai
  konvensi `PostTargetRenderedServerSideTest`.
- Gagal fetch → peringatan tidak tampil (prinsip 5).

### 3.3 Sengaja tidak dibuat (tahap ini)

- Peringatan nominal pembayaran tidak wajar. Ini menyentuh uang, dan aturan
  lebih bayar sudah dijaga `CollectorPaymentService::validateRows()`.
- Peringatan nama/alamat mirip. Ini pencocokan fuzzy, dan sudah ditolak di gelombang pertama.
- Peringatan tiket ganda. **Sudah ada** (§1.2).

---

## 4. Fitur C — Ringkasan fakta pelanggan

### 4.1 Perilaku

Satu strip ringkas di bagian atas tab **Ringkasan** halaman Detail Pelanggan:

```
📞 3 tiket dalam 30 hari terakhir · terakhir 10/12/2026
🧾 2 tagihan belum lunas (11/2026, 12/2026)
💳 Biasanya bayar tgl 20–25 (dari 6 pembayaran terakhir)
🔧 Teknisi terakhir datang 12/11/2026 (MTN)
📅 Berlangganan sejak 03/2024
```

Aturan tampilan:
- Baris yang datanya kosong/tidak cukup **disembunyikan**, tidak diisi "0" atau "-".
- "Biasanya bayar tgl X–Y" hanya tampil bila ada ≥ 3 pembayaran dalam 6 bulan.
  Rentang diambil dari persentil 20–80 tanggal (day-of-month) `payment_date`,
  bukan min–max, supaya satu pembayaran telat tidak merusak rentang.
- Tanpa warna merah/hijau dan tanpa kata menilai ("bermasalah", "rawan"). Netral (abu/slate).
- Format tanggal mengikuti ADHOC-381 (`23/12/2026`, periode `12/2026`).
- Tiap baris memakai permission halaman sumbernya. Contoh: baris tagihan dan pola
  bayar hanya tampil bila user boleh melihat billing pelanggan. Ability final dicek
  di Role Matrix (Sales tidak boleh melihat laporan keuangan, CLAUDE.md RBAC #4).

### 4.2 Teknis

- Service baru `CustomerFactSummaryService::for(Customer $customer, User $user): array`.
  Service murni membaca, return array fakta siap tampil. Tidak ada tabel, kolom,
  maupun cache baru.
- Sumber data:
  - tiket: `tickets` per `customer_id`, `created_at` ≥ 30 hari;
  - tagihan belum lunas: scope yang sudah ada (`Invoice::scopePiutang()` + tagihan
    berjalan `belum_dibayar`/`sebagian`). **Jangan buat definisi tunggakan sendiri.**
  - pola bayar: `payments.payment_date`, status bukan ditolak, 6 bulan terakhir;
  - kunjungan teknisi: task `selesai` terbaru (`completed_at`) + `TaskType`;
  - sejak kapan berlangganan: tanggal aktivasi layanan.
- Total query ±5, semuanya kecil per pelanggan. Dipanggil dari `CustomerController::show`
  dan dirender lewat partial `customers/partials/_fact_summary.blade.php`.
- Error di service → strip tidak dirender, halaman detail tetap normal.

---

## 5. Keputusan user (2026-12-16)

1. **Normalisasi HP tersimpan: TIDAK.** Data HP dibiarkan dalam format apa adanya.
   Fitur A hanya mengubah cara mencari. Alasan: menyeragamkan 2.700+ baris
   mengubah data dan berisiko ke Telegram/WA, portal pelanggan
   (`verifyLegacyPhoneSuffix`), serta import.
2. **Urutan pengerjaan: disetujui** — A (List Pelanggan) → A (11 file lain) → B → C.
   **Revisi 2026-12-16:** B ditunda (terlalu berisiko untuk sekarang); C tidak bergantung pada B.
3. **Posisi strip Fitur C: tab Ringkasan** (untuk sementara). Pindah ke header
   bisa dipertimbangkan nanti bila staf butuh terlihat dari semua tab.

---

## 6. Rencana test

Ikuti aturan repo: nama test sesuai gejala, PHPUnit `#[Test]`, jalankan hanya file
terdampak, **red dulu di kode lama** sebelum diperbaiki.

| Test | Membuktikan |
|---|---|
| `CariPelangganDenganHpAwalanNolMenemukanDataBerawalan62Test` | Gejala utama §1.1. Red di kode lama. |
| …sama, untuk HP berspasi/strip `+62 812-…` | cabang gerbang spasi |
| `CariNamaUrutanKataBebasTest` | "fitri yuni" → "Masudah Yuni Fitri" |
| `CariKodeCidTidakBerubahSetelahPencarianHpToleranTest` | Kontrak lama (termasuk kasus "Testing110 Bisnis" & "007") |
| Unit `PhoneSearchTest` | `core()`: awalan +62/62/0, terlalu pendek → null, huruf → null |
| `PeringatanHpDipakaiTidakMembocorkanPelangganLuarScopeTest` | Prinsip 4: luar scope hanya dihitung |
| `PeringatanHpDipakaiTidakMemblokirSimpanTest` | Prinsip 2 |
| `RingkasanFaktaPelangganMenyembunyikanBarisTanpaDataTest` | Prinsip 5, aturan sembunyikan |
| `RingkasanPolaBayarButuhMinimalTigaPembayaranTest` | Ambang ≥ 3 |
| `RingkasanTagihanTidakTampilTanpaPermissionBillingTest` | RBAC |

Batas test (dicatat apa adanya): debounce/blur Alpine di Fitur B perlu dicek manual
di browser (Playwright), karena test feature hanya membuktikan endpoint-nya.

---

## 7. File yang akan disentuh

- Baru: `app/Support/PhoneSearch.php`, `app/Services/CustomerFactSummaryService.php`,
  `resources/views/customers/partials/_fact_summary.blade.php`, file-file test di atas.
- Ubah: `app/Http/Controllers/Concerns/RendersCustomerList.php`, 11 controller di §1.1
  (hanya klausa pencarian HP), `CustomerController` (endpoint phone-check + `show`),
  `routes/web.php` (1 route statis), `customers/create.blade.php` & `edit.blade.php`
  (peringatan HP), `customers/show.blade.php` (include strip).
- **Tidak disentuh:** skema DB, data tersimpan, Region scope, alur Ticket ↔ FopTask,
  billing/pembayaran.

---

> **§8–§10 ditambahkan 2026-12-16.** Usulan awal ada 6, tapi rancangan pertama
> hanya memuat 3 (A–C). Ketiga sisanya ditulis di sini dengan pola yang sama:
> diagnosa dulu, baru usulan. Prinsip pengaman §0 tetap berlaku. Diagnosa
> menunjukkan sebagian besar fondasinya **sudah ada**, jadi cakupan tiap usulan
> dipersempit ke celah yang benar-benar belum tertutup.

## 8. Usulan D — Isian otomatis di form

### 8.1 Diagnosa

- Form Tambah Pelanggan (`customers/create.blade.php`) sudah punya isian
  berantai **ke bawah**: Kota → Kecamatan (`loadDistricts`) → Desa
  (`loadVillages`). Tidak ada isian **ke atas** (pilih desa → kecamatan & kota
  terisi), tapi karena alurnya memang dari atas, celah ini kecil.
- Paket Internet (`internet_package_id`) tidak punya nilai awal; staf memilih dari
  dropdown (sudah bisa dicari sejak ADHOC-379).
- Tim teknisi harian sudah dibentuk otomatis (`FopTaskTeamService`), dan rekomendasi
  teknisi saat Assign FOP sudah ada (`FopTaskRecommendationService`, ADHOC-370).
- Pola "ingat nilai terakhir" sudah dipakai di Nama Pengirim pembayaran (ADHOC-385).

### 8.2 Penilaian risiko

Memilih paket secara otomatis (mis. "paket terbanyak di Region ini") **berisiko**:
paket menentukan harga bulanan, dan nilai awal yang salah gampang lolos tanpa
dibaca. Ini menyentuh uang, jadi bertentangan dengan alasan penolakan gelombang pertama.

### 8.3 Usulan (dipersempit)

- **Tidak** memilih paket otomatis. Kalau tetap ingin dibantu, cukup penanda di
  dropdown, misalnya "⭐ sering dipakai di Region ini" pada 3 paket teratas. Dropdown
  tetap kosong sampai staf memilih sendiri.
- Isian ke atas untuk wilayah hanya kalau staf memang sering mulai dari desa. Ini perlu
  dikonfirmasi user dulu: kalau tidak ada keluhan, **tidak perlu dikerjakan**.

**Kesimpulan:** manfaatnya kecil karena fondasinya sudah ada. Prioritas rendah.

## 9. Usulan E — Daftar "Perlu Dikerjakan Hari Ini"

### 9.1 Diagnosa

- Antrean kerja **sudah dihitung** per user dan sesuai Region scope, ditampilkan sebagai badge
  sidebar:
  - `AppServiceProvider` (View composer `layouts.app` dll., ±baris 401–516):
    survey, verifikasi pemasangan, verifikasi pendaftaran, verifikasi biaya C-REQ,
    node baru, verifikasi BD;
  - `ActionQueueBadgeService`: permintaan stok, setoran kolektor/agent/kas,
    pengajuan barang, review penarikan alat, retur, antrean isolir.
- Dashboard Owner sudah punya ringkasan per modul (`DashboardModuleStatsService`)
  dengan aturan: **pakai query modulnya sendiri, jangan tulis ulang**.
- Celahnya: angka-angka itu tersebar di sidebar sebagai badge kecil. Tidak ada
  satu tempat yang menyatakan "hari ini Anda punya: 3 survey, 2 setoran, 1 retur",
  lengkap dengan link ke tiap antrean.

### 9.2 Usulan

- Satu kartu **"Perlu Dikerjakan"** di Dashboard, isinya daftar antrean yang
  **angkanya > 0 dan halamannya boleh dibuka user** (permission yang sama dengan
  menu sidebar). Tiap baris berisi label, angka, dan link ke halaman antreannya.
- Sumber angka **wajib** memakai hitungan badge yang sudah ada (composer/
  `ActionQueueBadgeService`), bukan query baru. Dengan begitu angka kartu dan badge
  sidebar tidak mungkin berbeda.
- Read-only, tanpa aksi di kartu, dan tanpa urutan "prioritas" buatan. Urutannya
  mengikuti urutan menu sidebar.
- Antrean kosong tidak ditampilkan. Kalau semua kosong, tampilkan "Tidak ada antrean."

### 9.3 Risiko

- Rendah. Hal yang perlu dijaga: logika hitungan badge sebaiknya dipindah dulu dari
  closure composer ke method service yang bisa dipanggil dua tempat. Pemindahan ini
  **refactor**, jadi perlu test yang mengunci angka badge sebelum dan sesudahnya.

## 10. Usulan F — Template teks siap salin

### 10.1 Diagnosa

- **Sudah ada** tombol WhatsApp pengingat tagihan di `invoices/show.blade.php`
  (±baris 39–48). Teksnya dirakit di Blade: nama, periode, nomor invoice, sisa bayar.
  Tombol ini membuka `wa.me` dan **tidak mengirim otomatis**.
- Nomor WA di sana dinormalisasi secara ad hoc (`0…` → `62…`). Format `+62…`
  dan nomor berspasi tidak ditangani. Halaman lain
  (`customer-registration-verifications/show`) punya normalisasi sendiri yang berbeda.
- Form Tiket tidak punya template keluhan. Helpdesk mengetik catatan dari nol.
- Tombol salin (`copyToClipboard`) sudah dipakai di banyak halaman.

### 10.2 Usulan

1. **Template keluhan tiket:** daftar pendek (mis. "Internet mati total",
   "Lambat", "LOS merah", "Ganti password WiFi"). Klik → teks dasar **disisipkan
   ke kolom catatan** dan tetap bisa diedit. Daftarnya cukup array konfigurasi
   (tanpa tabel baru, sesuai prinsip "tabel baru kalau kolom cukup"). Kategori,
   handler, dan prioritas tiket **tidak diubah** oleh template.
2. **Merapikan nomor WA:** satu helper (sejajar `PhoneSearch`) untuk mengubah nomor
   tersimpan ke format `wa.me` (`62…`), dipakai halaman yang sudah punya tombol WA.
   Ini memperbaiki tombol WA yang sekarang gagal untuk nomor `+62…` atau berspasi.
   Data tersimpan tetap tidak diubah (keputusan §5 #1).

### 10.3 Risiko

- Template keluhan: rendah. Hanya mengisi teks yang terlihat dan bisa diedit sebelum disimpan.
- Helper WA: rendah, tapi mengubah link di beberapa halaman. Test per halaman wajib
  (pola sama seperti Fitur A).

## 11. Ringkasan status 6 usulan

| # | Usulan | Status | Catatan |
|---|---|---|---|
| A | Pencarian toleran | **Dikoding** 2026-12-16, belum commit | List Pelanggan + 11 halaman |
| B | Peringatan HP dipakai | **Ditunda** user | terlalu berisiko untuk sekarang |
| C | Ringkasan fakta pelanggan | Dirancang (§4), belum dikoding | posisi: tab Ringkasan |
| D | Isian otomatis | Dirancang (§8), belum diputuskan | prioritas rendah, fondasi sudah ada; paket TIDAK dipilih otomatis |
| E | Daftar Perlu Dikerjakan | Dirancang (§9), belum diputuskan | memakai ulang hitungan badge sidebar |
| F | Template teks | Dirancang (§10), belum diputuskan | template keluhan tiket + rapikan nomor WA |
