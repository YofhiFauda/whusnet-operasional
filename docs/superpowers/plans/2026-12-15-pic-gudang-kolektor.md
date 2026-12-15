# Role Gabungan "PIC Gudang + Kolektor" (ADHOC-386) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Satu orang bisa jadi teknisi + PIC gudang + kolektor penuh lewat role global `pic_gudang_kolektor`, tanpa PIC lain ikut, dan ganti role penagih tak lagi meninggalkan pelanggan/agent/uang terlantar.

**Architecture:** Identitas fungsi dipusatkan di konstanta `Role` (`TECHNICIAN_CODES`, `COLLECTOR_CODES`, `PIC_GUDANG_CODES`) + helper `User`; ±54 literal `'kolektor'` dan ±12 literal `'pic_gudang'` diganti helper, dijaga test pemindai. Konteks bayar memakai `isTechnicianPayer()` (kolektor menang). Guard ganti role di service baru dipanggil `UserController::update`.

**Tech Stack:** Laravel 13, PHP 8.5, PHPUnit 12, Blade/Alpine.

**Spec:** `docs/superpowers/specs/2026-12-15-pic-gudang-kolektor-design.md`

## Global Constraints

- Kode role baru: `pic_gudang_kolektor`; nama tampil: `PIC Gudang + Kolektor`; deskripsi: `Teknisi lapangan, PIC gudang region, sekaligus kolektor`; `is_system = true`, `is_package_restricted = true` (sama dengan `pic_gudang`).
- Literal yang merupakan **kode feature/permission/purpose/enum** (`kolektor.pay`, `StaffPortalTokenService::PURPOSE_KOLEKTOR`, `CollectorRole::KOLEKTOR`, `routes/api.php` prefix, `roles/matrix.blade.php`, `CustomerListColumns`, `DashboardController:1057`, `PaymentMethod`) **tidak diubah**.
- Snapshot `payments.collected_by_role` lama tidak pernah diubah.
- Jalankan test lewat container: `docker compose exec -u www-data app php artisan test --compact <file>` — **jangan full suite**.
- Pint: `docker compose exec -u www-data app vendor/bin/pint --dirty --format agent` sebelum selesai tiap task.
- Komentar bahasa Indonesia, jelaskan *kenapa*. Nama test = gejala.
- Test baru ditulis **merah dulu** di kode lama.
- Commit hanya kalau user minta (kerja di `dev`).

## Review Focus

1. User `pic_gudang_kolektor` scan QR pelanggan Region-nya yang **bukan tugasan** → harus ditolak bayar, bukan jatuh ke jalur teknisi (Task 4, `qr_pelanggan_bukan_tugasan_tidak_eligible_bayar`).
2. Total kas Worksheet Admin menghitung saldo orang ini **sekali** (tidak muncul di daftar Teknisi dan Kolektor sekaligus) (Task 4, `tidak_muncul_di_daftar_teknisi_worksheet_admin`).
3. Ganti role `kolektor` → `sales` dengan saldo 0 tapi setoran `selisih` terbuka → ditolak (Task 5, `ditolak_kalau_setoran_selisih_masih_terbuka`).
4. Ganti role `pic_gudang_kolektor` → `pic_gudang` dengan saldo > 0 dan tanpa pelanggan tugasan → **diizinkan**, saldo tampil di Worksheet Teknisi (Task 5, `ke_teknisi_saldo_ikut_ke_worksheet_teknisi`).
5. Role gabungan dengan scope `all_pop` tetap hanya PIC di Region penunjukan (Task 3, `scope_all_pop_tetap_pic_hanya_region_penunjukan`).

---

### Task 1: Role baru + identitas terpusat

**Files:**
- Modify: `app/Models/Role.php`, `app/Models/User.php`
- Modify: `database/seeders/RoleSeeder.php`, `database/seeders/RolePermissionSeeder.php`
- Create: `database/migrations/2026_12_15_140000_add_pic_gudang_kolektor_role.php`
- Modify: `resources/views/users/_form.blade.php` (peta scope ±baris 390)
- Modify: `tests/Feature/TeknisiPicGudangCabangTest.php` (sinkron izin)
- Test: `tests/Feature/PicGudangKolektorRoleTest.php`

**Interfaces — Produces:**
- `Role::TECHNICIAN_CODES = ['teknisi', 'pic_gudang', 'pic_gudang_kolektor']`
- `Role::COLLECTOR_CODES = ['kolektor', 'pic_gudang_kolektor']`
- `Role::PIC_GUDANG_CODES = ['pic_gudang', 'pic_gudang_kolektor']`
- `Role::isCollectorRole(): bool`, `Role::isPicGudangRole(): bool`
- `User::isCollector(): bool` — `hasRole(Role::COLLECTOR_CODES)`
- `User::isPicGudangRole(): bool` — `hasRole(Role::PIC_GUDANG_CODES)`
- `User::isTechnicianPayer(): bool` — `isTechnician() && ! isCollector()`
- `User::isFieldCollector(): bool` — `isCollector() || hasRole('agent')` (ubah isi)
- `User::scopeCollectors(Builder $query): Builder` — `whereHas('role', whereIn code COLLECTOR_CODES)`
- `User::scopeTechnicianPayers(Builder $query): Builder` — `technicians()` + `whereHas('role', whereNotIn code COLLECTOR_CODES)`

- [ ] **Step 1: Tulis test merah `PicGudangKolektorRoleTest`** (`seed(DatabaseSeeder::class)`, helper buat user ber-role):
  - `role_diseed_dengan_kode_terkunci` — role `pic_gudang_kolektor` ada, `is_system` true, nama `PIC Gudang + Kolektor`.
  - `izin_role_gabungan_mencakup_semua_izin_pic_gudang_dan_kolektor` — tiap kode izin role `pic_gudang` dan `kolektor` ada di role gabungan.
  - `user_role_gabungan_dikenali_teknisi_pic_dan_kolektor` — `isTechnician()`, `isPicGudangRole()`, `isCollector()`, `isFieldCollector()` true; `isTechnicianPayer()` false.
  - `pic_gudang_biasa_bukan_kolektor` — `isCollector()` false, `isTechnicianPayer()` true.
  - `scope_collectors_dan_technician_payers` — `User::collectors()` memuat kolektor + gabungan, bukan pic_gudang; `User::technicianPayers()` memuat teknisi + pic_gudang, bukan gabungan.
  - `migration_membuat_role_di_db_berjalan_dan_idempoten` — hapus role gabungan dari DB hasil seed, jalankan `(require migration)->up()` dua kali → role ada sekali, izinnya = gabungan izin `pic_gudang` ∪ `kolektor` **yang ada di DB saat itu**.
- [ ] **Step 2: Jalankan, pastikan gagal** — `docker compose exec -u www-data app php artisan test --compact tests/Feature/PicGudangKolektorRoleTest.php` → FAIL (role/metode belum ada).
- [ ] **Step 3: Implementasi.**
  - Konstanta + metode di `Role`/`User` (komentar: satu-satunya sumber jawaban "role ini kolektor/PIC?", rujuk spec).
  - `RoleSeeder`: entri baru setelah `pic_gudang`, komentar melarang varian per Region.
  - `RolePermissionSeeder`: `pic_gudang_kolektor` = `array_values(array_unique(array_merge(<daftar pic_gudang>, <daftar kolektor>)))`, disusun setelah literal peta (bukan disalin manual) supaya ikut berubah.
  - Migration: pola `2026_12_09_100000_add_agent_worksheet_permissions_and_role.php` — kembali kalau `roles` kosong; kembali kalau role `pic_gudang_kolektor` sudah ada (izin prod tak disentuh); buat role; `insertOrIgnore` izin = union `role_permissions` role `pic_gudang` + `kolektor` di DB; `Cache::forget("user.{id}.permissions")` semua user. `down()` tidak menghapus role (data user bisa sudah menunjuknya) — kosongkan dengan komentar.
  - `_form.blade.php`: `'pic_gudang_kolektor': ['all_pop', 'selected_pop'],` + komentar keputusan user 2026-12-15.
  - `TeknisiPicGudangCabangTest`: tambah `pic_gudang_kolektor_technician_permissions_match_teknisi_role` (pola sama dengan test sinkron pic_gudang).
- [ ] **Step 4: Jalankan** `PicGudangKolektorRoleTest.php` dan `TeknisiPicGudangCabangTest.php` → PASS.
- [ ] **Step 5: Pint.**

### Task 2: Literal `'kolektor'` → helper + test penjaga

**Files:**
- Modify (identitas role saja): `UserController.php` (315, 427, 443), `CustomerController.php:2011`, `PaymentController.php` (555, 627), `CollectorWorksheetController.php` (113, 789), `Concerns/RendersCustomerList.php:410`, `InvoiceController.php:389`, `PaymentReportController.php` (66 + baris lain), `CollectorPaymentReportController.php:122`, `CollectorDepositController.php:124`, `PaymentReceiptController.php` (59, 168), `PaymentBatchController.php:48`, `AgentWorksheetController.php` (48, 182, 208, 279), `QrScanController.php` (yang memeriksa role), `AgentAssignmentService.php:151`, `CollectorDepositService.php`/`PaymentReceiptService.php`/`RecordsCollectorBatch.php`/`PortalStaffToken.php` (cek: ganti hanya kalau itu identitas role), `AppServiceProvider.php:524`, Blade: `layouts/app.blade.php:725`, `partials/collector-realtime.blade.php`, `payments/{create,edit,index}.blade.php`, `payments/partials/quick-payment-modal.blade.php`, `agent-worksheet/{show,partials/sudah-bayar}.blade.php`, `collector-worklist/index.blade.php`, `reports/payments/index.blade.php`.
- Create: `tests/Feature/RoleIdentitasTidakHardcodeTest.php`
- Test: `tests/Feature/PicGudangKolektorMunculDiDropdownKolektorTest.php`, `tests/Feature/PicGudangBiasaTanpaAksesKolektorTest.php`

**Interfaces — Consumes:** `User::isCollector()`, `User::collectors()`, `User::isFieldCollector()` (Task 1).

**Catatan:** file di atas (`payments/*`, `collector-pay-*`) sudah punya perubahan belum di-commit milik user — edit di atasnya, jangan timpa.

- [ ] **Step 1: Tulis test merah.**
  - `RoleIdentitasTidakHardcodeTest::tidak_ada_literal_identitas_role_kolektor` — pindai `app/**/*.php` + `resources/views/**/*.blade.php`, gagal bila cocok salah satu regex: `hasRole\(\s*'kolektor'`, `hasRole\(\s*\[[^\]]*'kolektor'`, `'(code|name)'\s*,\s*'kolektor'`, `code\s*[!=]==?\s*'kolektor'`, `whereIn\(\s*'code'\s*,\s*\[[^\]]*'kolektor'`, kecuali `app/Models/Role.php`. Pesan gagal: daftar `file:baris`.
  - `PicGudangKolektorMunculDiDropdownKolektorTest`: user gabungan muncul di (a) pilihan kolektor form Edit pelanggan, (b) daftar Worksheet Kolektor admin, (c) filter kolektor Laporan Pembayaran, (d) bisa dipilih jadi induk agent (`UserController::parentCollector…`); POST penugasan `collector_id` ke dia diterima.
  - `PicGudangBiasaTanpaAksesKolektorTest`: user `pic_gudang` tidak muncul di dropdown (a)–(c); GET kwitansi/setoran/batch kolektor atas dia → 404.
- [ ] **Step 2: Jalankan → FAIL** (pemindai menemukan ±40 lokasi; user gabungan tidak muncul).
- [ ] **Step 3: Ganti** `hasRole('kolektor')` → `isCollector()`, `hasRole(['kolektor', …])` → gabungan helper, `whereHas('role', … 'kolektor')` → `->collectors()` (pertahankan filter tambahan seperti status/scope yang sudah ada). `orWhere('name','kolektor')` dibuang (nama role ≠ kode).
- [ ] **Step 4: Jalankan** ketiga test + test kolektor yang menyentuh file diubah: `CollectorBatchPaymentParityTest.php`, dan file `tests/Feature/*Collector*Test.php`, `*Kolektor*Test.php`, `*Agent*Test.php` yang meng-hit controller di atas (pilih per file, bukan glob raksasa) → PASS.
- [ ] **Step 5: Pint.**

### Task 3: Literal `'pic_gudang'` → helper

**Files:**
- Modify: `Warehouse/WarehousePicGudangController.php` (41, 73), `Warehouse/Concerns/AuthorizesWarehousePop.php:86`, `Warehouse/BranchInventorySaleController.php:275`, `InventoryAdjustmentService.php` (94, 601), `InventoryIssueService.php` (329, 335), `InventoryReassignService.php:851`, `StockRequestService.php:45`, `WarehouseTransferActionQueue.php:34`, `resources/views/warehouse/issues/create.blade.php:148`
- Modify: `tests/Feature/RoleIdentitasTidakHardcodeTest.php`
- Test: `tests/Feature/PicGudangKolektorAturanPicGudangTest.php`

**Interfaces — Consumes:** `User::isPicGudangRole()`, `Role::PIC_GUDANG_CODES`.

- [ ] **Step 1: Tulis test merah.**
  - Tambah `tidak_ada_literal_identitas_role_pic_gudang` di pemindai (regex sama, kata `pic_gudang`; jangan cocokkan `pic_gudang_kolektor` — pakai `'pic_gudang'` dengan kutip penutup).
  - `PicGudangKolektorAturanPicGudangTest` (helper meniru `makePicGudang` di `TeknisiPicGudangCabangTest`, role gabungan):
    - `bisa_ditunjuk_pic_lewat_kelola_pic_gudang`
    - `issue_barang_hanya_dari_region_penunjukan` (region lain ditolak)
    - `boleh_issue_ke_diri_sendiri_dari_region_penunjukan` (sama dengan pic_gudang, revisi 2026-11-14)
    - `stock_request_dan_adjustment_region_lain_ditolak`
    - `scope_all_pop_tetap_pic_hanya_region_penunjukan`
    - `muncul_di_dropdown_assign_task_fop_dan_issue_gudang`
- [ ] **Step 2: Jalankan → FAIL.**
- [ ] **Step 3: Ganti** `role?->code === 'pic_gudang'` → `isPicGudangRole()`, `!== 'pic_gudang'` → `! isPicGudangRole()`, `$actorRoleCode === 'pic_gudang'` → `$actor->isPicGudangRole()`, `where('code','pic_gudang')` → `whereIn('code', Role::PIC_GUDANG_CODES)`. Komentar yang menyebut `'pic_gudang'` boleh tetap.
- [ ] **Step 4: Jalankan** test baru + `TeknisiPicGudangCabangTest`, `PicGudangTunjukLintasCabangTest`, `PicGudangCabutLintasCabangTest`, `PicGudangKeluarkanBarangUntukDiriSendiriTest`, `PembagianTugasPicGudangPopAdminTest`, `BranchInventorySaleTest`, `KelolaPicGudangPunyaPermissionSendiriTest` → PASS.
- [ ] **Step 5: Pint.**

### Task 4: Jalur bayar — kolektor menang

**Files:**
- Modify: `TechnicianPaymentController.php` (48, 133, 191), `PaymentBatchController.php:36`, `CustomerPortal/PortalStaffTeknisiController.php` (68, 122), `QrScanController.php:248`, `CollectorWorklistController.php:50`, `CollectorWorksheetController.php` (265 daftar teknisi, 337), `CollectorDepositController.php` (54, 74, 278 + `backToWorksheet()`), `Services/CollectorPaymentService.php:539`, `Services/CollectorBalanceService.php:136`
- Test: `tests/Feature/PicGudangKolektorJalurBayarKolektorTest.php`

**Interfaces — Consumes:** `User::isTechnicianPayer()`, `User::technicianPayers()`, `User::isCollector()`.

- [ ] **Step 1: Tulis test merah** `PicGudangKolektorJalurBayarKolektorTest` (user gabungan scope Region A, pelanggan X ditugaskan ke dia, pelanggan Y di Region A tidak):
  - `worklist_tidak_redirect_ke_halaman_teknisi_dan_hanya_berisi_tugasan` — GET worklist 200, memuat X, tidak memuat Y.
  - `jalur_teknisi_menolak_dia` — GET `technician-payments.index` 403; POST batch teknisi (`PaymentBatchController`) 404; portal staf teknisi 403.
  - `qr_pelanggan_bukan_tugasan_tidak_eligible_bayar` — scan QR Y → tidak ada pilihan bayar / 403 di `chooseConfirm` action `kolektor`.
  - `bayar_pelanggan_tugasan_tersnapshot_kolektor` — `collected_by_role = 'kolektor'`.
  - `tidak_muncul_di_daftar_teknisi_worksheet_admin` — index Worksheet: ada di daftar Kolektor, tidak di daftar Kas/Teknisi; `showTechnician` atas dia 404.
  - `tidak_ikut_peringatan_belum_setor_teknisi` — `technicianSettlementStatus()` tidak memuat dia.
  - `saldo_jalur_teknisi_sebelum_ganti_role_ikut_worksheet_kolektor` — buat payment `collected_by` = dia, `collected_by_role = 'teknisi'`, belum disetor; setelah role jadi gabungan: tampil di Worksheet Kolektor dia, submit setoran memuatnya, snapshot tetap `teknisi`.
  - `setoran_menunggu_verifikasi_kembali_ke_worksheet_kolektor` — verifikasi setoran lama redirect ke `collector-worksheet.show`.
- [ ] **Step 2: Jalankan → FAIL.**
- [ ] **Step 3: Ganti** gerbang jalur teknisi `isTechnician()` → `isTechnicianPayer()`; `technicians()` di daftar Worksheet & settlement → `technicianPayers()`; `CollectorPaymentService:539` label pakai `isTechnicianPayer()`; `backToWorksheet()`/`:54`/`:278` cek `isFieldCollector()` lebih dulu. `CollectorDepositController:47` dibiarkan (sudah OR). `AppServiceProvider:445,472` (konteks task/notifikasi teknisi) **tidak** diubah.
- [ ] **Step 4: Jalankan** test baru + `TechnicianPayment*Test`, `PortalStaffTeknisi*Test`, `QrScan*Test`, `CollectorWorksheet*Test`, `CollectorDeposit*Test` yang ada (per file) → PASS.
- [ ] **Step 5: Pint.**

### Task 5: Guard ganti role penagih

**Files:**
- Create: `app/Services/CollectorRoleChangeGuard.php`
- Modify: `app/Http/Controllers/UserController.php` (validator `update`, ±baris 252)
- Test: `tests/Feature/GantiRoleKolektorPelangganYatimTest.php`, `tests/Feature/GantiRoleKolektorAgentTanpaIndukTest.php`, `tests/Feature/GantiRolePenagihSaldoTerlantarTest.php`

**Interfaces — Produces:** `CollectorRoleChangeGuard::violations(User $user, Role $newRole): array` → `list<string>` pesan error (kosong = boleh). Consumes: `CollectorBalanceService::balance()`, `::openShortfallDeposits()`, `Role::COLLECTOR_CODES`, `Role::TECHNICIAN_CODES`.

Aturan (spec §5.5): "keluar" = role lama ∈ `COLLECTOR_CODES` dan baru ∉ `COLLECTOR_CODES`, **atau** lama `agent` dan baru ≠ `agent`. Bila keluar:
1. pelanggan tugasan > 0 (`collector_id` / `collecting_agent_id`) → `"User ini masih memegang {n} pelanggan tugasan. Pindahkan dulu lewat Atur Kolektor sebelum mengganti role."`
2. kolektor dengan agent aktif > 0 → `"User ini masih membawahi {n} agent aktif. Pindahkan induk agent-agent itu dulu sebelum mengganti role."`
3. role baru ∉ `TECHNICIAN_CODES` **dan** (saldo > 0 **atau** setoran `menunggu_verifikasi` **atau** setoran `selisih` terbuka) → `"User ini masih punya uang tagihan yang belum beres (saldo belum disetor / setoran menunggu verifikasi / selisih). Selesaikan dulu sebelum mengganti role."`

- [ ] **Step 1: Tulis test merah** (PUT `users.update`, login Owner, assert error `role_id` di HTML GET berikutnya — lihat memory: jangan `assertSessionHasErrors()` antara POST & GET; role user di DB tidak berubah):
  - `GantiRoleKolektorPelangganYatimTest`: `kolektor_ke_teknisi_ditolak_kalau_masih_pegang_pelanggan`; `agent_ke_sales_ditolak_kalau_masih_pegang_pelanggan`; `gabungan_ke_kolektor_tidak_dianggap_keluar`.
  - `GantiRoleKolektorAgentTanpaIndukTest`: `kolektor_ke_sales_ditolak_kalau_masih_membawahi_agent_aktif`.
  - `GantiRolePenagihSaldoTerlantarTest`: `kolektor_ke_sales_ditolak_kalau_saldo_belum_disetor`; `ditolak_kalau_setoran_menunggu_verifikasi`; `ditolak_kalau_setoran_selisih_masih_terbuka`; `ke_teknisi_saldo_ikut_ke_worksheet_teknisi` (gabungan → pic_gudang, saldo > 0, tanpa pelanggan → sukses, saldo tampil di Worksheet Teknisi); `pic_gudang_ke_gabungan_dengan_saldo_diizinkan`; `bersih_boleh_ganti`.
- [ ] **Step 2: Jalankan → FAIL** (ganti role lolos).
- [ ] **Step 3: Implementasi** service (komentar: celah lama — `collector_id` `nullOnDelete`, tidak ada cascade saat role berubah) + panggil di `$validator->after()` `update` saat `role_id` berubah, error ke field `role_id`. Guard status nonaktif lama (`:315`, `:328`) sudah memakai helper dari Task 2.
- [ ] **Step 4: Jalankan** ketiga test + `UserController`/User management test yang ada (per file) → PASS.
- [ ] **Step 5: Pint.**

### Task 6: Dokumentasi & TASKS

**Files:**
- Modify: `docs/rbac/README.md`, `docs/rbac/business-logic.md` (role gabungan, `COLLECTOR_CODES`/`PIC_GUDANG_CODES`, aturan prioritas)
- Modify: `docs/kolektor/business-logic.md` (role gabungan = kolektor penuh, hanya tugasan; saldo ikut user; guard ganti role)
- Modify: `docs/plan/warehouse/rancangan-teknisi-pic-gudang-cabang.md` (catatan ADHOC-386)
- Modify: `docs/TASKS.md` — ADHOC-386 ke Done; Notes: celah serupa teknisi → role non-penagih dengan saldo **belum** dijaga (di luar scope); prod: jalankan migration, lalu ganti role orang tersebut lewat Edit User.

- [ ] **Step 1: Tulis update dokumen** sesuai poin di atas.
- [ ] **Step 2: Final run** semua file test baru Task 1–5 sekali lagi → PASS; `docker compose exec -u www-data app vendor/bin/pint --test` tak dipakai (aturan auto mode) — cukup `pint --dirty --format agent`.
- [ ] **Step 3: Lapor ke user** (ringkasan + batas test). Commit hanya kalau diminta.
