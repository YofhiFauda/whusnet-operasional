# Klaim Bayar NOC untuk Pelanggan Isolir — Desain

Tanggal: 2026-11-30 · Status: disetujui user 2026-11-30, diimplementasi (ADHOC-337)

## 1. Kondisi sekarang & akar masalah

- Pelanggan terisolir yang bayar **di luar jam kerja admin** (malam/libur) hanya bisa
  dilayani NOC. NOC sekarang bisa "Aktifkan Kembali" (`CustomerController::toggleSuspend()`)
  walau piutang belum lunas — tercatat sebagai pengecualian di event kasus
  (`IsolationCaseService::markRestorationSucceeded()`, deskripsi "Diaktifkan kembali manual
  meski piutang ... belum lunas"). Uangnya sendiri **tidak tercatat terstruktur** di mana pun:
  admin besok harus input manual lewat form Tagihan, tanpa jejak "ini uang yang diterima NOC
  semalam", tanpa mekanisme tolak kalau ternyata transfernya tidak masuk.
- `PaymentStatus` cuma `valid` / `ditolak`. `pending` **sengaja dihapus** dulu
  (`CustomerController.php` ±3974: "sistem ini tak punya alur verifikasi bertahap").
  Hampir semua laporan/kwitansi/saldo membaca `payments` dengan asumsi "baris = uang sah".
- Pelunasan sudah otomatis tersambung ke kasus isolir: `Invoice::recalculateFromPayments()`
  → event `InvoiceStatusUpdated` → `SyncIsolationCaseOnPaymentVerified` →
  `IsolationCaseService::handlePaymentVerified()`.

## 2. Intent

Pembayaran yang diterima NOC di luar jam kerja **belum sah** sampai admin approve.
Approve ⇒ pembayaran sah + tagihan otomatis lunas. Tolak ⇒ tagihan tetap ada + pelanggan
diisolir lagi. Pembayaran yang dicatat admin sendiri tetap langsung sah (jalur lama, tidak berubah).

## 3. Goals / Non-goals / Anti-goals

**Goals**
- NOC bisa mencatat "klaim bayar" + mengaktifkan layanan dalam satu aksi, dari kasus isolir.
- Admin punya antrean verifikasi: approve / tolak (alasan wajib).
- Approve membuat pembayaran `valid` lewat `PaymentService::record()` (jalur yang sudah ada) —
  nomor PAY, kwitansi, saldo, status invoice, penutupan kasus jalan sendiri.
- Tolak ⇒ kasus kembali ke antrean eksekusi NOC ("Siap Isolir") tanpa review admin ulang.
- Semua langkah masuk timeline kasus isolir (`isolation_events`).

**Non-goals**
- Tidak menghidupkan `PaymentStatus::PENDING`. Tabel `payments` tidak disentuh skemanya.
- Tidak mendeteksi "jam kerja" — syarat verifikasi ditentukan **permission pencatat**, bukan jam.
- Tidak ada klaim bayar untuk pelanggan yang tidak sedang punya kasus isolir aktif.
- Tidak ada cicilan/sebagian lewat klaim NOC.

**Anti-goals** (gagal walau "jalan")
- Klaim yang belum di-approve muncul sebagai uang masuk di laporan/dashboard/setoran.
- Kwitansi tercetak sebelum approve.
- Pelanggan yang klaimnya ditolak tetap aktif tanpa ada yang tahu.
- Klaim di-approve dua kali ⇒ pembayaran dobel.

## 4. Approaches (dipilih user: B)

| | Cara | Trade-off |
|---|---|---|
| A | Status baru `menunggu_verifikasi` di `payments` | Satu tabel, nomor PAY langsung ada; tapi semua pembaca `payments` (kwitansi, list, laporan kolektor, setoran, nomor cicilan `-NN`, ekspor, portal) wajib diaudit — satu terlewat = uang belum sah terhitung. `pending` dulu sengaja dihapus. |
| **B** | **Tabel klaim terpisah; baris `payments` baru dibuat saat approve** | **Data keuangan tetap bersih, tak ada laporan diaudit. Butuh 1 tabel baru; kwitansi baru tersedia setelah approve.** |
| C | NOC aktifkan + catatan saja, admin input manual besok | Termurah, tapi tak ada approve/tolak & tak ada pelunasan otomatis — tidak memenuhi permintaan. |

User memilih **B** (2026-11-30).

## 5. Desain

### 5.1 Data — tabel `isolation_payment_claims`

| Kolom | Catatan |
|---|---|
| `id` | |
| `isolation_case_id` | FK `isolation_cases`, `restrictOnDelete` |
| `customer_id`, `service_id`, `pop_id` | snapshot untuk scope Region & query antrean |
| `amount` | decimal(15,2), > 0 |
| `payment_method` | `PaymentMethod` (tunai / transfer — subset yang diizinkan, lihat §5.4) |
| `bank_account_id` | wajib kalau transfer (aturan sama `PaymentService`) |
| `received_at` | waktu uang diterima NOC (jadi `payment_date` saat approve) |
| `proof_path` | bukti, disk **`local` privat**, diakses lewat controller ber-scope (pola `TicketController::download()`) |
| `notes` | catatan NOC |
| `invoice_ids` | JSON — snapshot invoice piutang kasus saat klaim dibuat (urut periode tertua) |
| `status` | enum baru `IsolationPaymentClaimStatus`: `menunggu_verifikasi`, `disetujui`, `ditolak`, `dibatalkan` (terbayar lewat jalur lain, §5.4) |
| `claimed_by`, `claimed_at` | NOC pencatat |
| `verified_by`, `verified_at`, `rejection_reason` | admin |
| `payment_ids` | JSON — payment yang terbentuk saat approve (jejak audit) |

Satu klaim `menunggu_verifikasi` per kasus (guard di service + index unik parsial / kolom slot
seperti `active_slot` di `isolation_cases`).

### 5.2 Status kasus isolir — satu status baru

`IsolationCaseStatus::RESTORED_UNVERIFIED` (`restored_unverified`, label
"Aktif — Bayar Belum Diverifikasi"). Masuk `restorationGroup()` (tab Pemulihan) dan tetap
`isActive()` ⇒ kasus **tidak** ditutup selama uangnya belum sah, sehingga Admin/CS tidak
mengira semuanya beres. *Keputusan builder/desainer, bukan dari user — lihat §7.*

### 5.3 Alur

```
Kasus SUSPENDED (pelanggan diisolir)
  │  NOC: "Terima Bayar & Aktifkan" (form: nominal, metode, rekening, waktu terima, bukti, catatan)
  ▼
IsolationPaymentClaimService::claim()  [1 transaksi]
  ├─ buat klaim status=menunggu_verifikasi
  ├─ layanan diaktifkan (logika sama dgn toggleSuspend arah aktifkan, tanpa duplikasi:
  │    ekstrak ke service bersama bila perlu)
  ├─ kasus → RESTORED_UNVERIFIED  (+ event PAYMENT_CLAIMED, RESTORATION_SUCCEEDED)
  ▼
Antrean admin "Verifikasi Bayar NOC"
  ├─ APPROVE → approve()  [1 transaksi, lock klaim]
  │     ├─ alokasi amount ke invoice_ids (tertua dulu) → PaymentService::record() per invoice
  │     │     payment_date = received_at, received_by = NOC pencatat (§5.4)
  │     ├─ klaim → disetujui, simpan payment_ids
  │     └─ listener lama jalan: handlePaymentVerified() → kasus RESTORED_UNVERIFIED & sisa 0
  │          ⇒ COMPLETED (region baru di handlePaymentVerified)
  │
  └─ TOLAK (alasan wajib) → reject()  [1 transaksi]
        ├─ klaim → ditolak; TIDAK ada baris payments
        ├─ sync ulang piutang kasus: sisa 0 (lunas lewat jalur lain) ⇒ cancelCase(), STOP
        ├─ sisa > 0 ⇒ kasus → READY_FOR_ISOLATION, admin_decision=EXECUTE (keputusan admin = penolakan)
        │     + event PAYMENT_CLAIM_REJECTED
        └─ dispatch IsolationCaseReadyForExecution (webhook Web A ikut jalan seperti biasa)
           NOC isolir lagi lewat jalur normal "Siap Isolir"
```

### 5.4 Aturan

- Klaim hanya dari kasus `SUSPENDED` (dan `RESTORATION_PENDING` tidak perlu — itu sudah lunas).
- **Nominal & cakupan klaim = sisa piutang kasus** (`current_outstanding_amount`) saat klaim,
  bukan sebagian; invoice dibekukan di `invoice_ids`. Klaim sebagian = pengecualian yang tetap
  lewat "Aktifkan Kembali" lama. Approve hanya melunasi invoice itu, lalu kasus `COMPLETED`.
  Tagihan yang baru jatuh tempo selama klaim menunggu TIDAK ikut — masuk kasus baru lewat
  sinkronisasi biasa.
- Metode: **tunai & transfer** (keputusan user). Saldo/kolektor tidak lewat klaim.
- **Penerima uang tercatat = NOC pencatat** (`payments.received_by` = `claimed_by`); admin yang
  approve tercatat di klaim (`verified_by`). Tanpa ini tunai NOC jadi "utang setor" admin yang
  approve (`AdminCashBalanceService` menghitung per `received_by`). `PaymentService::record()`
  dapat parameter opsional penerima (default `auth()->id()` — jalur lama tak berubah).
  **Tidak ada alur setoran baru untuk NOC** — uang fisik direkonsiliasi di luar sistem
  (keputusan user); sistem cukup mencatat pembayarannya.
- **Terbayar lewat jalur lain selama klaim menunggu** (admin input di form Tagihan, dsb.):
  begitu semua `invoice_ids` lunas, `handlePaymentVerified()` menandai klaim `dibatalkan`
  (+ event) dan menutup kasus. Klaim tak pernah macet, approve tak bisa dobel, pelanggan yang
  sudah bayar tak terisolir ulang.
- Approve gagal (mis. tutup buku periode `received_at`, invoice sudah lunas lewat jalur lain,
  invoice di-write-off) ⇒ seluruh approve di-rollback, pesan jelas ke admin; klaim tetap menunggu.
- Siapa yang wajib lewat klaim vs boleh bayar langsung = **Role Matrix**, bukan kode:
  NOC dapat `isolation_payment_claims.create`, tidak dapat `payments.create`.
  Admin dapat `isolation_payment_claims.approve`.
- Semua query klaim lewat Region scope (`EffectiveAccessService`).

### 5.5 Permission (FeatureSeeder + RolePermissionSeeder)

Feature `isolation_payment_claims`: `view`, `create` (NOC), `approve` (admin; satu ability untuk
approve & tolak). Halaman antrean punya permission sendiri (`isolation_payment_claims.view`).

### 5.6 UI

- **Monitoring Isolir, tab Sudah Diisolir**: tombol "Terima Bayar & Aktifkan" per kasus →
  **halaman create tersendiri** (pola mutasi + upload bukti, CLAUDE.md) → PRG redirect ke
  Monitoring Isolir.
- **Halaman "Verifikasi Bayar NOC"** (list klaim menunggu, filter Region) → Detail klaim
  (bukti, invoice tertaut, timeline) dengan **inline toggle** Approve / Tolak (pola 3).
- Badge jumlah klaim menunggu (pakai `ActionQueueBadgeService` yang sudah ada).
- Kasus `RESTORED_UNVERIFIED` tampil di tab Pemulihan dengan label jelas.

### 5.7 Test (nama sesuai gejala)

- `NocPaymentClaimDoesNotCountAsPaymentTest` — klaim tidak mengubah invoice/laporan/kwitansi.
- `NocPaymentClaimApproveSettlesInvoiceTest` — approve ⇒ payment valid, invoice lunas, kasus COMPLETED.
- `NocPaymentClaimRejectReisolatesTest` — tolak ⇒ tagihan utuh, kasus READY_FOR_ISOLATION, event dispatch.
- `NocPaymentClaimDoubleApproveTest` — approve ganda/paralel tidak bikin payment dobel.
- Scope Region & permission (NOC tak bisa approve, admin region lain tak lihat klaim).

## 6. Yang diputuskan user

- Pembayaran NOC butuh verifikasi admin; admin approve ⇒ sah + lunas otomatis.
- Admin yang mencatat ⇒ langsung sah (jalur lama).
- Ditolak ⇒ tagihan tetap ada, pelanggan diisolir lagi.
- Pendekatan B (tabel klaim terpisah).
- Klaim NOC bisa tunai maupun transfer; uang fisik direkonsiliasi di luar sistem, sistem cukup mencatat.

## 7. Keputusan desainer (boleh dikoreksi user)

- Syarat verifikasi dari permission, bukan jam kerja.
- Tolak ⇒ langsung "Siap Isolir" tanpa review admin ulang.
- Status kasus baru `RESTORED_UNVERIFIED` (kasus tidak ditutup sebelum approve).
- Nominal klaim wajib = sisa piutang kasus penuh (tanpa cicilan, tanpa tagihan bulan berjalan yang belum jatuh tempo).
- `received_by` pembayaran = NOC pencatat; tanpa alur setoran NOC.
- Klaim otomatis `dibatalkan` bila invoicenya lunas lewat jalur lain.
- Tolak cek ulang piutang: sudah lunas ⇒ kasus batal, bukan isolir ulang.
- (Ditemukan saat implementasi) Bulan terima sudah tutup buku saat approve (diterima tgl 30
  malam, approve tgl 1) ⇒ `payment_date` digeser ke `BookPeriod::firstOpenDate()`, sama aturan
  form Tagihan; `received_at` asli tetap di klaim. Tanpa ini approve selalu gagal.
- Transfer wajib bukti + rekening tujuan; tunai bukti opsional.
- `payment_date` = waktu uang diterima NOC.

## 8. Diserahkan ke builder

- Ekstraksi logika aktifkan-kembali dari `toggleSuspend()` agar dipakai klaim tanpa duplikasi.
- Bentuk guard satu klaim menunggu per kasus.
- Detail tampilan & copy teks.
