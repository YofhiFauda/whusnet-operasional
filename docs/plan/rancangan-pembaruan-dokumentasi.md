# Rancangan Pembaruan Dokumentasi Modul (ADHOC-401)

**Tanggal analisa:** 2026-12-17
**Status:** Rancangan — belum ada dokumen modul yang ditulis/diubah. Tunggu keputusan user soal urutan & cakupan (§5).
**Untuk:** session lain yang akan mengerjakan. Baca §1–§2 dulu supaya paham *kenapa* dokumen tertinggal, lalu **§6 (protokol verifikasi — wajib)**, baru kerjakan §3–§4.

---

## 1. Kondisi sekarang (diagnosa)

### 1.1 Angka: kode jalan, dokumen modul berhenti sejak Oktober

Hitungan commit per bulan (`git log`, commit unik):

| Bulan | Commit kode (`app`, `resources`, `routes`, `migrations`) | Commit dokumen modul (`docs/` di luar `plan/`, `superpowers/`, `TASKS.md`, `audits/`) | Commit `docs/plan` + `docs/superpowers` |
|---|---|---|---|
| 2026-07 | 43 | 36 | 8 |
| 2026-08 | 27 | 23 | 18 |
| 2026-09 | 14 | 11 | 13 |
| **2026-10** | **141** | **13** | 55 |
| 2026-11 | 68 | 33 | 23 |
| 2026-12 | 52 | 19 | 22 |

Sampai September rasio kode:dokumen modul ≈ 1:1. Oktober (awal pekerjaan infrastruktur — `NetworkNodeService` pertama 2026-10-12, ADHOC-197/202) rasionya jatuh ke ≈ 11:1. Setelah itu sebagian besar tulisan masuk ke `docs/plan/` (rancangan) dan `docs/TASKS.md` (log), **bukan** ke dokumen modul.

Catatan: hampir semua file `docs/` bertanggal 2026-12-14 di `git log`, tapi itu commit `ff22d1a3` (ganti istilah Cabang→Region, ADHOC-377) — **rename massal, bukan pembaruan isi**. Jangan tertipu tanggal itu.

### 1.2 Akar masalah

1. **Rancangan dianggap dokumentasi.** Alur kerja sekarang: rancangan di `docs/plan/` → dikoding → entri panjang di `TASKS.md`. Tidak ada langkah "pindahkan keputusan final ke `docs/<modul>/business-logic.md`". Akibatnya kebenaran tersebar di 200+ file rancangan yang sebagian **sudah dibatalkan/direvisi** (mis. Paket Aksi ADHOC-329 dihapus, ODP chassis/kartu ADHOC-207, 4 tipe node lama ADHOC-211/212) — session baru tidak tahu mana yang berlaku.
2. **Modul baru lahir tanpa folder dokumen.** Infrastruktur, Monitoring Isolir, Gudang lanjutan, Portal Staf, Agent Penagih, Global Search, Algoritma Bantu — semua punya rancangan, tidak ada `README/business-logic/database-schema/flowchart/user-flow`.
3. **`TASKS.md` jadi satu-satunya catatan perubahan** — 7.428 baris, satu sel tabel bisa ribuan karakter. Tidak bisa dipakai sebagai referensi modul. Header "Status Project Saat Ini" masih menyebut ADHOC-202 (Oktober) sebagai sprint aktif.
4. **`DEFINITION_OF_DONE.md` tidak memaksa.** Terakhir diubah 2026-09-21; tidak ada butir "dokumen modul diperbarui".

### 1.3 Cara ukur gap

Grep nama kelas/istilah di dokumen modul (di luar `plan/`, `superpowers/`, `audits/`, `TASKS.md`). Hasil penting:

- **Service tanpa sebutan sama sekali:** `NocAnalyticsService`, `FopTaskRecommendationService`, `IsolationPaymentClaimService`, `CustomerBypassService`, `QrAttendanceService`, `StagedUploadService`, `WarehouseStockBoardService`, `WarehouseTransferActionQueue`, `PopInstalledAssetService`, `NetworkNodeAttentionService`, `MarketingMerchandiseService`, `BranchInventorySaleReportService`, `ClientRequestDateService`, `FieldworkAccessService`, `AssistAlgorithmEvaluationService`, `BusinessDevelopmentVerificationQueue`, `CustomerReconcile/*`.
- **Controller tanpa sebutan:** `AgentWorksheet`, `AuditLog`, `CollectorPaymentReport`, `CsReport`, `CustomerBillingWaiver`, `CustomerInstallationCorrection`, `CustomerListColumn`, `CustomerTimelineDate`, `DeviceRetrievalReview`, `FopTaskRecommendation`, `ImportReport`, `IsolationPaymentClaim`, `ManualBook`, `ModemSaleReconciliation`, `Notification`, `PhraseSuggestion`, `QrAttendance`, `QrInAppScan`, `QrTicket`, `StagedUpload`.
- **Tabel baru sejak 2026-10 yang tidak ada di dokumen mana pun:** `infrastructure_cables`, `infrastructure_reconciliation_runs`, `network_node_action_views`, `isolation_actions`, `isolation_case_invoices`, `isolation_payment_claims`, `package_change_requests`, `package_groups`, `pengajuan_barang`, `pengajuan_barang_items`, `branch_inventory_sales`, `branch_inventory_sale_lines`, `cable_overage_rates`, `collector_deposit_views`, `device_retrieval_comments`, `manual_articles`, `manual_article_revisions`, `push_deliveries`, `receipt_settings`, `user_table_preferences`.
- **Istilah fitur tanpa dokumen modul:** Ruas Kabel, `PonCapacity`, Global Search, `hx-boost`/htmx, Penjaga Submit, Web Push, Tren Pelanggan/Penagihan, Rekomendasi Teknisi, Tiket Serupa, Ringkasan Harian, Halaman Error, Kas Diterima, Pengajuan Barang, Kabel Over (`CableOverage`).

---

## 2. Prinsip pengerjaan

1. **Dokumen modul = keadaan kode sekarang**, bukan riwayat. Riwayat tetap di `TASKS.md`/`plan/`. Tiap klaim diverifikasi ke kode (service, enum, migration), **bukan** disalin dari rancangan — rancangan bisa sudah direvisi.
2. **Struktur seragam** sesuai CLAUDE.md: `README.md`, `business-logic.md`, `database-schema.md`, `flowchart.md`, `user-flow.md` (+ `bug.md`, `archive/` bila perlu). Modul kecil boleh cukup `README.md` + `business-logic.md`.
3. **Rancangan lama ditandai, tidak dihapus.** Setelah isi final dipindah, tambah satu baris di atas file rancangan: `> Status: diimplementasikan — acuan berlaku: docs/<modul>/business-logic.md` atau `> Status: DIBATALKAN (ADHOC-xxx)`.
4. **Satu modul satu commit** (`docs(<modul>): …`). Jangan campur dengan perubahan kode.
5. Istilah tampilan Pusat > Region > POP; nama kode/kolom tetap `cabang`/`mini_pop` (lihat CLAUDE.md).

---

## 3. Daftar pekerjaan (prioritas)

### P1 — Modul besar tanpa dokumen (paling berisiko untuk session baru)

| # | Modul baru | Folder target | Bahan baku (verifikasi ke kode!) | Cakupan minimal |
|---|---|---|---|---|
| 1 | **Infrastruktur jaringan** (Master Node, Port/Slot/PON, ODP bertingkat, Ruas Kabel, Peta, Barang Terpasang, Laporan Infra, Rencana Kerja FOP, Jejak Audit Riwayat Task, Over kabel) | `docs/infrastruktur/` (baru) | `docs/plan/infrastruktur/*` (24 file + `plan/`), `docs/task-teknisi/alur-laporan-kabel-infr-req.md`, `docs/master/odp/`, ADHOC-197…336 di TASKS | Hierarki node final (4 tipe yang boleh dibuat — ADHOC-208/212), aturan port/kapasitas (`PonCapacityService`), ruas kabel + roll, alur INFR REQ/O-REQ → laporan → ledger (`InfrastructureBalanceLedgerService`), skema 15+ tabel `network_*`/`infrastructure_*`, permission & scope. `manual-book-penataan-infrastruktur.md` (versi 2026-10-24) **harus dicek ulang** — sudah lewat ADHOC-316/318/324/325/326/332. |
| 2 | **Monitoring Isolir** (kasus, aksi, klaim bayar NOC, webhook Web A) | `docs/isolir/` (baru) | `docs/plan/Rancangan_Monitoring_Isolir_Pelanggan.md`, `docs/plan/rancangan-list-isolir.md`, `docs/api/api-webhook-isolir-web-a/`, ADHOC-306/307/337 | Lifecycle `IsolationCaseStatus`, eksekusi (`IsolationExecutionService`), klaim bayar, tabel `isolation_*`. |
| 3 | **Gudang lanjutan** — perbarui `docs/warehouse/` | `docs/warehouse/` (ada) | `docs/plan/warehouse/*`, ADHOC-243…305, 380, 386 | Pengajuan Barang + approver FOP, Jual Beli antar Region, merchandise, Pack↔PCS, auto-expire custody 24 jam, Review Penarikan DEAC, tanggal transaksi opsional, PIC Gudang + Kolektor, barang terpasang di infrastruktur. |

### P2 — Modul ada, isi tertinggal

| # | Modul | Folder | Yang perlu masuk |
|---|---|---|---|
| 4 | Ticketing + NOC | `docs/ticketing/` | O-REQ/INFR REQ di ticketing (ADHOC-359), Worksheet Helpdesk tab Selesai/filter/per-tab (360–365), Rekomendasi teknisi NOC (370), Tiket Serupa & Saran Kata (397), SLA ikut tanggal permintaan (363, 368), Dashboard Laporan CS (339). |
| 5 | Billing & pembayaran | `docs/billing-pembayaran/` | Ganti paket/prorata (333, 346, 350), Request Upgrade/Downgrade (338), diskon saat bayar (351), kwitansi editable (335), Bypass pelanggan (299), Laporan Bisnis terpisah (354), Bayar dimuka (240), generate per-Pop (262), Paket Custom by Nego. |
| 6 | Kolektor + Agent Penagih | `docs/kolektor/`, `docs/business-development/` | Satu Master Agent (378), Agent Worksheet (355), badge setoran, Riwayat & Kas Diterima per bulan (391–394), pembayaran teknisi (183/184). |
| 7 | Data pelanggan / lifecycle | `docs/data-pelanggan/`, `docs/customer-lifecycle/` | Kolom List bisa diatur (226), Koreksi Tanggal Tahapan (342), Koreksi Jenis Kontrak (308), Kategori Cancel saat tolak (353), Ingat Nama Pengirim (385), perangkat tambahan (190–201, 247–249, 260), kabel melintang (205). |
| 8 | Dashboard | `docs/dashboard/` (terakhir 2026-07-08) | Dashboard Owner fase 2 (313), Rapor & Insight Region (343), Tren Pelanggan/Penagihan (396), Ringkasan Harian & Prakiraan Beban (397), dashboard NOC/FOP optimasi. |
| 9 | Master data | `docs/master/`, `docs/internet-package/` (2026-08-04) | Group Paket ikut Kategori (340), fitur paket (195/196), dropdown kecepatan (379), Master Kategori Keluhan warna badge (314), Region Master, Bank Account, Receipt Setting, Cable Overage Setting, Termination Reason, Work Tool, Network Node Type. Sekalian putuskan: gabung `docs/internet-package/` ke `docs/master/internet-package/` (sekarang dobel). |
| 10 | RBAC | `docs/rbac/` | Daftar role aktual (lihat §3 P3 #12), insiden Role Matrix (344/345) sebagai catatan invariant. |

### P3 — Lintas modul / infrastruktur aplikasi

| # | Topik | Target | Isi |
|---|---|---|---|
| 11 | **Pola UI global** (belum ada rumahnya) | `docs/frontend/` (baru) atau satu file `docs/FRONTEND_CONVENTION.md` | htmx `hx-boost` + live-refresh (263, 297), Penjaga Submit (399), halaman error kustom (400), sesi habis hx-boost (398), Global Search (395), kompresi foto + upload latar + thumbnail (366/367/373), Web Push (288), format tanggal d/m/Y (381), tabel responsif + `design-system/` (387–390). Banyak gotcha tersembunyi di sini (mis. `aria-disabled` bukan `disabled`). |
| 12 | **CLAUDE.md drift** | `CLAUDE.md` | (a) Daftar role: CLAUDE.md 9 role, `RoleSeeder` juga punya `kolektor`, `agent`, `admin_gudang`, `business_development`, `customer_service`, `pic_gudang`, `pic_gudang_kolektor` (nama `pic_gudang_jetis` dll. di `RoleSeeder.php:115,129` hanya komentar larangan, bukan role). (b) Tabel Service cuma 11 — tambah service inti infra/isolir/kolektor. (c) Tabel Dokumentasi: tambah `docs/warehouse/`, `docs/infrastruktur/`, `docs/isolir/`, `docs/api/`, `docs/frontend/`. (d) Daftar Enum "Lain" kurang ±50 enum baru (cukup sebut prefix grup: `Infrastructure*`, `Isolation*`, `Collector*`…). |
| 13 | Skema DB | `docs/database-schema.md` | 20 tabel di §1.3 belum ada. Lebih baik: skema detail di `docs/<modul>/database-schema.md`, file induk cukup indeks tabel → modul. |
| 14 | Index docs | `docs/README.md` | Perbarui peta modul. |
| 15 | Aturan bisnis umum | `docs/BUSINESS_RULES.md` (2026-10-27), `docs/PROJECT_CONTEXT.md` (2026-09-21), `docs/ID_NUMBERING_RULES.md` (2026-10-09) | Tambah aturan baru yang lintas modul (isolir, pindah Region sudah ada di CLAUDE.md tapi cek di sini, Paket Custom). |
| 16 | `TASKS.md` | `docs/TASKS.md` | Perbaiki header "Status Project Saat Ini" (masih ADHOC-202). Pertimbangkan arsip entri lama ke `docs/archive/TASKS-2026-H2.md` — **tanya user dulu**, ini bukan sekadar dokumentasi. |
| 17 | `DEFINITION_OF_DONE.md` | — | Tambah butir: "Fitur baru/ubah perilaku ⇒ `docs/<modul>/business-logic.md` diperbarui; rancangan di `docs/plan/` diberi baris status." Ini perbaikan akar masalah §1.2 — tanpa ini gap akan kembali. |

### P4 — Bersih-bersih (opsional, tanya user)

File lama yang menyesatkan session baru: `docs/NEXT-TASK.md` (2026-06-27), `docs/TOMORROW_START.md` (2026-06-11), `docs/flowchart-system.md` (2026-06-11), `docs/PAGE_STRUCTURE.md` (2026-08-22), `docs/POST_MVP_INFRASTRUCTURE.md` (2026-06-27 — istilah "infrastruktur" di sini = server/deploy, bukan jaringan; mudah tertukar dengan modul infra). Usul: pindah ke `docs/archive/` atau beri header "USANG".

---

## 4. Langkah kerja per modul (untuk session pengerja)

1. Baca rancangan terkait + entri ADHOC di TASKS untuk tahu keputusan **final** (cari kata "DIBATALKAN", "Revisi", "koreksi user").
2. Verifikasi ke kode: route (`php artisan route:list --name=…`), service, enum, migration, policy/permission.
3. Tulis 5 file modul. `business-logic.md` = aturan + invariant + "kenapa" + penjaga (nama test). `user-flow.md` per role. **Setiap aturan diberi label bukti (§6.1)**; selisih dicatat, bukan diputuskan (§6.2).
4. Uji penjaga yang diklaim `[test terbukti]` lewat mutasi sementara (§6.1.2).
5. Pasang cap commit di kepala tiap file (§6.3).
6. Tandai rancangan sumber (prinsip §2.3).
7. Update `CLAUDE.md` tabel dokumentasi bila folder baru.
8. Serahkan daftar sampel cek ke user (§6.5) + daftar selisih & celah test.
9. Commit `docs(<modul>): …`.

Estimasi kasar: P1 masing-masing 1 sesi (infrastruktur mungkin 2); P2 ±½ sesi per modul; P3 #11–#17 total 1–2 sesi.

---

## 5. Keputusan yang perlu dari user

1. **Urutan**: setuju P1 → P2 → P3? Atau CLAUDE.md drift (#12) + DoD (#17) dulu karena murah dan mencegah gap baru?
2. **Arsip `TASKS.md`** dan file usang P4: boleh dipindah ke `archive/`?
3. **`docs/internet-package/` vs `docs/master/internet-package/`**: digabung?
4. **Lokasi pola UI global**: folder `docs/frontend/` atau satu file konvensi?

---

## 6. Protokol verifikasi — supaya dokumen akurat & tetap akurat

**Kenapa bagian ini ada (pertanyaan user 2026-12-17):** "Kalau test-nya ternyata kosmetik gimana? Kalau dokumen tetap tidak sesuai implementasi gimana? Apa yang bikin AI agent konsisten?" Jawaban jujurnya: **AI agent tidak konsisten dengan sendirinya.** Konteks terpotong, ringkasan membuang detail, klaim bisa terdengar yakin padahal salah. Konsistensi harus datang dari mekanisme di luar agent. Protokol ini tidak menghilangkan kesalahan, tapi membuatnya **terlihat** (berlabel, bercap commit, masuk daftar selisih), bukan tersembunyi di balik dokumen yang tampak rapi.

### 6.1 Label bukti — setiap aturan wajib berlabel

#### 6.1.1 Label

| Label | Arti | Syarat |
|---|---|---|
| `[test terbukti]` | Ada test yang **merah** kalau aturan dirusak | Lolos uji mutasi §6.1.2. Sebut `file test::method`. |
| `[test lemah]` | Test ada, tapi tetap hijau walau aturan dirusak (kosmetik) | Hasil uji mutasi. Masuk daftar celah §6.4. |
| `[kode]` | Aturan ditegakkan kode, tanpa test penjaga | Sebut `file:line` (service/observer/policy/validasi). |
| `[belum terverifikasi]` | Hanya dari rancangan/TASKS, belum ketemu di kode | Boleh ditulis hanya kalau penting untuk konteks; jangan jadi dasar kerja. |

Contoh penulisan di `business-logic.md` (**ilustrasi format saja — nama test & nomor baris fiktif**):

```markdown
- Pindah Region wajib lunas piutang dulu.
  [test terbukti] `tests/Feature/PindahRegionWajibLunasTest::menolak_bila_ada_piutang`
  Penegak: `app/Services/CustomerRelocationService.php:42`, `app/Observers/CustomerObserver.php:88`
```

Aturan tanpa label = **tidak boleh di-merge**. Klaim tanpa `file:line` atau nama test tidak ditulis sebagai fakta.

#### 6.1.2 Uji mutasi (membedakan test asli vs kosmetik)

1. Kerjakan di **worktree terpisah**, jangan di working tree `dev` (ada sesi paralel — lihat memori; jangan `stash`).
2. Patahkan guard-nya secara minimal: hapus `throw`/kondisi, balik perbandingan, `return` lebih awal.
3. Jalankan **hanya** test terkait (`php artisan test --compact --filter=…`). Dilarang full suite.
4. Merah → `[test terbukti]`. Hijau → `[test lemah]`.
5. Buang mutasi (hapus worktree). **Tidak ada perubahan kode yang di-commit dari sesi dokumentasi.**

Tidak semua aturan perlu dimutasi — wajib untuk invariant berisiko (uang, scope Region, riwayat, status), cukup sampel untuk sisanya. Catat di dokumen mana yang dimutasi.

### 6.2 Penanganan selisih — dokumen vs kode vs test

Tiga sumber bisa berbeda: **keputusan user** (TASKS/rancangan), **kode**, **test**.

| Situasi | Tindakan |
|---|---|
| Kode ≠ rancangan, dan TASKS mencatat revisi/pembatalan | Kode berlaku. Rancangan diberi header status (§2.3). |
| Kode ≠ keputusan user, **tanpa** catatan revisi | **Jangan putuskan sendiri.** Tulis blok `⚠ SELISIH`, tanya user: bug atau disengaja. |
| Kode ≠ test (test basi / test lulus karena hal lain) | Blok `⚠ SELISIH` + masuk daftar celah §6.4. |
| Dua rancangan saling bertentangan, kode belum ada | `[belum terverifikasi]` + tanya user. |

Format blok selisih (di dokumen modul, tepat di aturan terkait):

```markdown
> ⚠ SELISIH (ditemukan 2026-12-xx, commit abc1234) — menunggu keputusan user
> - Keputusan: ADHOC-xxx — "…kutipan…"
> - Kode: `app/Services/X.php:120` — perilaku sebenarnya …
> - Test: `tests/Feature/YTest.php` — menguji …
> Dokumen ini menulis perilaku KODE SEKARANG sampai diputuskan.
```

Dilarang:
- "Merapikan" dokumen mengikuti niat padahal kode berbeda (dokumen jadi bohong).
- Mengubah kode diam-diam supaya cocok dengan dokumen (perbaikan bug = task terpisah dengan test merah dulu).

### 6.3 Cap commit — supaya basi bisa diukur

Kepala setiap file dokumen modul:

```markdown
> Diverifikasi terhadap commit `abc1234` (2026-12-xx) oleh <sesi/orang>.
> Cakupan: app/Services/Isolation*, app/Http/Controllers/CustomerIsolirQueueController.php, database/migrations/*isolation*
```

Cek basi kapan saja:

```bash
git diff --stat abc1234 -- app/Services/Isolation* app/Http/Controllers/CustomerIsolirQueueController.php
```

Ada perubahan → bagian terkait wajib dicek ulang, lalu cap diperbarui. Baris **Cakupan** wajib ada — tanpa itu cap tidak bisa dipakai.

### 6.4 Daftar celah — hasil sampingan, bukan dikerjakan di sesi docs

Satu file per modul: `docs/<modul>/bug.md` (sudah jadi konvensi struktur modul). Isi:
- Test `[test lemah]` + bukti mutasi (apa yang dipatahkan, test tetap hijau).
- Aturan penting `[kode]` tanpa test.
- Semua `⚠ SELISIH` yang belum diputuskan.

User yang memutuskan mana jadi task ADHOC perbaikan.

### 6.5 Penjaga otomatis — untuk fakta yang bisa dicek mesin

Aturan naratif tidak bisa dicek mesin, tapi **daftar** bisa. Usul test kecil (pola sama dengan test pemetaan `TicketBucket` yang sudah ada), satu file mis. `tests/Feature/DokumentasiSinkronDenganKodeTest.php`:

| Penjaga | Gagal bila |
|---|---|
| Tabel | Ada `Schema::create('x')` di migration tapi `x` tidak disebut di `docs/**/database-schema.md` |
| Enum | Case enum status/tipe (`TaskStatus`, `TaskType`, `IsolationCaseStatus`, …) tidak disebut di dokumen modulnya |
| Role | Role di `RoleSeeder` tidak ada di daftar role CLAUDE.md / `docs/rbac/` |
| Cap commit | File dokumen modul tanpa baris `Diverifikasi terhadap commit` + `Cakupan` |

Batas: penjaga ini hanya memastikan **disebut**, bukan **benar**. Kebenaran tetap dari §6.1–§6.2 dan §6.6. Penjaga ini **kode baru** — butuh persetujuan user terpisah dan ikut aturan "test merah dulu".

### 6.6 Batch kecil, verifikasi silang, sampel user

1. **Satu modul satu sesi.** Sesi panjang memicu ringkasan konteks — detail hilang di situ.
2. **Verifikasi silang:** setelah modul selesai, sesi/agent kedua diberi dokumen + kode saja (tanpa alasan penulis), tugasnya mencari klaim yang salah. Temuan → diperbaiki atau jadi `⚠ SELISIH`.
3. **Sampel user:** penulis menyerahkan 3–5 klaim acak per modul (dengan `file:line`) untuk dicocokkan user. Ini tidak tergantikan — user yang tahu bisnisnya. Modul dianggap selesai setelah sampel lolos.

### 6.7 Definisi selesai satu modul

- [ ] Semua aturan berlabel (§6.1); invariant berisiko sudah uji mutasi.
- [ ] Semua selisih tertulis sebagai `⚠ SELISIH` + ditanyakan (§6.2).
- [ ] Cap commit + Cakupan di setiap file (§6.3).
- [ ] `bug.md` berisi celah test & selisih terbuka (§6.4).
- [ ] Verifikasi silang dilakukan (§6.6.2).
- [ ] Sampel user lolos (§6.6.3).
- [ ] Rancangan sumber diberi header status (§2.3).
