# Rancangan: Menerbitkan Tagihan Saat Region Masih Direkonsiliasi (Caruban, Siman, Slahung)

**Status (2026-12-03):** Rancangan — belum dikoding, belum dinomori ADHOC. Keputusan yang sudah ada dari user ditandai **[user]**; sisanya usulan, **belum dikonfirmasi** (§7).

**Pemicu (user, 2026-12-03):** "ketika migrasi terkendala rekonsiliasi data yang dimana data migrasi tidak sama dengan data excel sedangkan ketika di lakukan rekonsiliasi malah menjadi acak acakan dan masih kurang akurat. sedangkan jika di biarkan sampai tanggal tagihan terbit perubahan tidak merubah tagihan juga dan ada kemungkinan terkena prorate." → "Production sudah Live namun tagihan desember saya tahan, dan ini menjadi beban tersendiri karena admin ingin menjalankan tagihan namun ketika tagihan saja jalankan dengan paket pelanggan yang belum sesuai bukankah akan merusak data??"

**Keputusan user 2026-12-03:**
- **[user]** Production sudah live; tagihan Desember (periode `2026-12`) **sengaja ditahan** untuk semua region.
- **[user]** Belum ada region migrasi yang rekonsiliasinya selesai. Urutan: Caruban → Siman → Slahung.
- **[user]** Rancangan dulu, koding belakangan.

**Terkait:**
- Memori/sesi ADHOC-348 (koreksi migrasi Caruban/Siman — identitas ikut legacy, paket+harga ikut Excel, harga = patokan paket).
- ADHOC-349 (rekonsiliasi lewat lembar kerja: export → admin isi KEPUTUSAN → apply).
- [`rancangan-diskon-tagihan.md`](rancangan-diskon-tagihan.md) — aturan K1 "hanya tagihan yang belum dibayar sama sekali" dipakai ulang di sini.
- [`upgrade-downgrade/`](upgrade-downgrade/) — alur Ubah Paket yang memang prorata.

---

## 1. Kondisi sekarang (fakta kode, dicek 2026-12-03)

| # | Fakta | Lokasi |
|---|---|---|
| F1 | Tagihan bulanan terbit lewat jadwal `billing:generate-monthly-invoices` tanggal 1 jam 01:00, untuk **semua** region. | `routes/console.php:18` |
| F2 | Nominal tagihan = **salinan** `customer_services.monthly_price` (− `discount` + `ppn`) **saat command jalan**. Setelah terbit, mengubah `customer_services` tidak mengubah tagihan. | `GenerateMonthlyInvoicesCommand.php` ±190 |
| F3 | `issue_date` dipatok tanggal 1 dan `due_date` tanggal 10 periode itu — **bukan** tanggal command dijalankan. Menerbitkan telat aman selama sebelum tanggal 10. | idem, komentar `day(10)` |
| F4 | Isolir otomatis (`isolir:sync-cases`, harian 00:25) memakai `due_date < hari ini`. Tagihan Desember yang terbit **setelah 10 Des** langsung memenuhi syarat isolir besoknya. | `SyncIsolationCasesCommand.php:23` |
| F5 | **Jeda per region sudah ada**: `billing:pause-pop` / `billing:resume-pop` / list. Region yang di-pause dilewati run penuh, dan `--pop-id` eksplisit ke region itu **gagal keras**. | `PauseBillingPopCommand.php`, generator ±85 |
| F6 | Daftar jeda disimpan di **Cache** (`Cache::forever`), dan `CACHE_STORE=redis`. `cache:clear` / flush Redis / ganti Redis **menghapus jeda tanpa jejak** — run berikutnya akan menerbitkan tagihan region yang mestinya ditahan. | `PauseBillingPopCommand.php:37`, `.env` |
| F7 | Generator idempoten: pelanggan yang sudah punya tagihan langganan aktif periode itu dilewati; tagihan **BATAL tidak dihitung** sehingga bisa diterbitkan pengganti. | `Invoice::hasActiveSubscriptionInvoiceForPeriod()` |
| F8 | Setelah tagihan terbit, satu-satunya jalur ubah harga adalah **Ubah Paket** (`CustomerPackageService::change()`), yang memperlakukan perubahan sebagai pindah paket sungguhan → **prorata** bulan berjalan + surcharge. | `CustomerPackageService.php:556` dst |
| F9 | Tidak ada aksi admin untuk "betulkan nominal tagihan terbit" atau "batalkan tagihan". Status BATAL hanya ditulis oleh Cuti Berlangganan. | `BillingPeriodWaiverService.php:179` |

## 2. Akar masalah

**A1 — Sistem tidak membedakan "koreksi data" dari "ubah paket".**
- *Koreksi data*: paket/harga di sistem **salah sejak migrasi**; pelanggan tidak pernah pindah paket. Yang benar = nilai Excel kolektor, berlaku penuh, **tanpa prorata**.
- *Ubah paket*: pelanggan **benar-benar** pindah paket di tengah bulan → prorata memang benar.

Karena F8+F9, setelah tagihan terbit koreksi data terpaksa lewat Ubah Paket → kena prorata → tagihan & laporan jadi "acak-acakan". Ini bukan bug Ubah Paket; Ubah Paket dipakai untuk hal yang bukan tugasnya.

**A2 — Jawaban atas pertanyaan user "bukankah akan merusak data?": ya, untuk region yang belum direkonsiliasi.**
Karena F2, harga salah ikut tersalin ke tagihan. Begitu tagihan itu **dibayar** (sebagian atau penuh), nominalnya terkunci di pembayaran, kwitansi, setoran kolektor, dan laporan kas — membetulkannya sesudah itu jauh lebih mahal daripada menahannya. **Tapi** ini hanya berlaku untuk region migrasi. Region lain yang datanya sudah benar tidak punya alasan untuk ditahan.

**A3 — Penahanan sekarang terlalu lebar.** Seluruh periode `2026-12` ditahan untuk semua region, padahal F5 sudah memungkinkan menahan **hanya** Caruban, Siman, Slahung. Beban admin datang dari sini.

**A4 — Rekonsiliasi berantakan karena mesin menebak.** Pencocokan memakai nama/harga dan baris yang meragukan tetap diterapkan. Kunci yang benar = nomor RQ (`customers.old_request_id` = ekor CID Excel). Baris tanpa keputusan manusia tidak boleh diterapkan.

## 3. Prinsip

1. **Tagihan salah tidak boleh terbit** — lebih murah menunda satu region daripada membetulkan tagihan yang sudah dibayar.
2. **Region yang benar tidak ikut ditahan.**
3. **Koreksi data ≠ ubah paket.** Dua jalur, dua aturan; koreksi data tidak pernah prorata.
4. **Tidak ada tebakan otomatis** di rekonsiliasi — baris tanpa KEPUTUSAN = tidak diterapkan.
5. Jalur yang ada dipakai ulang dulu (pause-pop, lembar kerja ADHOC-349, generator `--pop-id`); kode baru hanya untuk celah yang benar-benar tidak tertutup.

## 4. Solusi

### Lapis 0 — Hari ini, tanpa koding: lepaskan region yang sudah benar

1. `php artisan billing:pause-pop --pop-id=<Caruban>` (+ Siman, Slahung).
2. `php artisan billing:list-paused-pops` — pastikan tiga-tiganya tercatat.
3. `php artisan billing:generate-monthly-invoices --period=2026-12 --dry-run` — cek: tidak ada satu pun pelanggan Caruban/Siman/Slahung di daftar.
4. Jalankan tanpa `--dry-run`. Region lain terbit dengan `issue_date` 1 Des, `due_date` 10 Des (F3) — sama seperti kalau terbit tepat waktu.

**Syarat:** selesai **sebelum 10 Des** (F4). **Larangan selama periode jeda:** tidak boleh `cache:clear`, `optimize:clear`, atau flush/restart Redis tanpa persistensi (F6). Kalau terlanjur, ulangi langkah 1–2 **sebelum** tanggal 1 berikutnya / sebelum run manual mana pun.

### Lapis 1 — Jeda region jadi data permanen (koding kecil)

Masalah F6 terlalu berbahaya untuk dibiarkan selama berminggu-minggu rekonsiliasi.

- Pindahkan status jeda dari Cache ke kolom di tabel `pops` (mis. `billing_paused_at` + `billing_paused_reason` + `billing_paused_by`). Kolom cukup, tidak perlu tabel baru.
- `pause-pop`/`resume-pop`/`list` dan generator membaca kolom itu; perilaku lain tidak berubah.
- Bonus yang murah: tampilkan badge "Tagihan ditahan" di Master Region / dashboard billing supaya admin tahu kenapa region itu tidak punya tagihan.

### Lapis 2 — Rekonsiliasi per region, gerbang "boleh terbit"

Dipakai ulang dari ADHOC-349, dengan aturan tegas:

1. Export lembar kerja per region. Kunci baris = **RQ**, bukan nama.
2. Admin mengisi kolom KEPUTUSAN untuk setiap baris yang berbeda (AI dilarang mengisi — keputusan memori ADHOC-349).
3. Apply hanya baris yang KEPUTUSAN-nya terisi. Baris kosong → laporan "belum diputuskan", **tidak disentuh**.
4. Perubahan paket/harga di tahap ini ditulis langsung ke `customer_services` sebagai **koreksi data** (bukan lewat `CustomerPackageService::change()`), dengan jejak audit.
5. **Gerbang**: region boleh `resume-pop` hanya kalau jumlah "belum diputuskan" = 0 **dan** dry-run generator untuk region itu sudah dicocokkan admin dengan total Excel kolektor (jumlah pelanggan + total nominal).
6. Setelah lolos gerbang: `resume-pop` → `generate --period=2026-12 --pop-id=<cabang>`.

Urutan sesuai keputusan user: Caruban → Siman → Slahung. Tiap region lepas sendiri-sendiri, tidak saling menunggu.

### Lapis 3 — Koreksi Tagihan (data migrasi), jaring pengaman setelah terbit

Untuk kasus yang lolos gerbang tapi ternyata salah, atau pelanggan yang baru ketahuan salah setelah region dilepas.

- **Aksi baru di Detail Tagihan** (pola 3 "inline toggle", CLAUDE.md): "Koreksi Harga (Data Migrasi)".
- **Syarat**: tagihan BULANAN, **belum dibayar sama sekali** (`paid_amount = 0`, sama dengan K1 rancangan diskon), bukan BATAL.
- **Efek**: nominal dihitung ulang **penuh satu bulan** dari `customer_services` saat ini (paket + harga + diskon + ppn, rumus sama dengan generator). `internet_package_id` di tagihan ikut diperbarui; baris `invoice_items` ikut disesuaikan. **Tidak ada** `prorate_*`, tidak ada surcharge, nomor tagihan tetap.
- **Wajib**: alasan (pakai `ReasonValidationRule`) + audit log nilai lama → baru.
- **Permission** baru dari matrix (mis. `invoices.correct_price`) — bukan hardcode; default hanya owner/admin. Helpdesk tetap tidak boleh (aturan "Helpdesk tak boleh ubah nominal tagihan terbit").
- **Bukan pengganti Ubah Paket.** Label & teks bantuan tegas: "hanya kalau data paket salah sejak awal; kalau pelanggan pindah paket, pakai Ubah Paket".
- Tagihan yang sudah dibayar sebagian/penuh **tidak** dicakup — kasus itu ditangani manual per kasus (saldo/tagihan manual), di luar rancangan ini.

## 5. Urutan kerja yang diusulkan

| Langkah | Isi | Koding? | Kapan |
|---|---|---|---|
| 1 | Lapis 0 — pause 3 region, terbitkan region lain | Tidak | Hari ini, < 10 Des |
| 2 | Lapis 1 — jeda pindah ke kolom `pops` | Kecil | Segera setelah 1 |
| 3 | Lapis 2 — Caruban: lembar kerja → KEPUTUSAN → apply → gerbang → terbit | Sebagian sudah ada (ADHOC-349) | Berjalan |
| 4 | Lapis 3 — Koreksi Tagihan | Sedang | Sebelum region migrasi pertama dilepas |
| 5 | Siman, lalu Slahung — ulangi langkah 3 | — | Berurutan |

## 6. Risiko

| Risiko | Mitigasi |
|---|---|
| Jeda hilang karena Cache/Redis dibersihkan (F6) → tagihan salah terbit. | Lapis 1; sampai itu jadi, larangan `cache:clear` + cek `list-paused-pops` sebelum tiap run. |
| Region migrasi dilepas setelah 10 Des → besoknya langsung kena isolir (F4). | Usulan: tagihan region migrasi periode `2026-12` diberi `due_date` = tanggal terbit + 10 hari (opsi `--due-date` khusus run manual), **atau** isolir region itu ditahan sampai due date baru. Perlu keputusan (§7 P3). |
| Admin memakai Koreksi Tagihan untuk pindah paket sungguhan → kehilangan prorata yang sah. | Syarat ketat (belum dibayar, alasan wajib, permission terpisah) + teks bantuan + audit. |
| Rekonsiliasi ulang setelah DB dev di-reimport tidak sama dengan production. | Apply hanya dari lembar kerja yang sudah berisi KEPUTUSAN; lembar kerja = sumber kebenaran, bukan hasil dry-run sesaat. |
| Pelanggan region migrasi tidak punya tagihan Desember berminggu-minggu → kolektor menagih manual dari Excel → dobel saat tagihan sistem terbit. | Perlu aturan operasional (§7 P2). |

## 7. Pertanyaan terbuka (belum diputuskan)

- **P1** — Apakah data Caruban/Siman/Slahung **sudah ada di DB production** (dengan paket belum sesuai), atau baru di DB dev? Lapis 0 hanya relevan kalau sudah di production.
- **P2** — Selama region migrasi ditahan, Desember ditagih kolektor dari Excel (cara lama)? Kalau ya, pembayaran itu dicatat ke sistem setelah tagihan terbit, atau tagihan Desember region itu tidak diterbitkan sama sekali?
- **P3** — Kalau region migrasi baru dilepas setelah 10 Des: due date digeser (usulan) atau isolir ditahan?
- **P4** — Lapis 3: koreksi di tempat (nomor tetap, usulan) atau batalkan + terbitkan ulang (nomor baru, memanfaatkan F7)? Usulan "di tempat" karena tidak menambah nomor yang hangus dan tidak perlu aksi pembatalan baru.
- **P5** — Permission Lapis 3 dipegang siapa selain owner/admin?

## 8. Test (saat koding)

- Lapis 1: generator melewati Region yang `billing_paused_at` terisi, gagal keras untuk `--pop-id` eksplisit ke Region itu, dan jeda **bertahan setelah `Cache::flush()`** (test yang gagal di kode lama).
- Lapis 3: koreksi mengubah total tagihan belum dibayar ke harga penuh tanpa baris prorata; ditolak untuk tagihan yang `paid_amount > 0` / BATAL / bukan BULANAN; ditolak tanpa permission; audit log tercatat.
- Regresi: Ubah Paket tetap prorata seperti sebelumnya.
