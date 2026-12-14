# Agent Penagih (Fase 1–2) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tambah tingkat Agent di bawah Kolektor: agent punya akun, menagih pelanggan yang di-assign kolektornya, lalu setor ke kolektor. Kolektor memverifikasi setoran agent dan meneruskan uangnya ke admin.

**Architecture:** Setoran agent memakai ulang `collector_deposits` (kolom `recipient_id` terisi = setoran agent ke kolektor; NULL = setoran ke admin). Setoran agent yang sudah diverifikasi ditautkan ke setoran kolektor lewat `forwarded_deposit_id`. Semua guard uang `CollectorDepositService` dipakai apa adanya. Satu method assign (`AgentAssignmentService`) dipanggil jalur kolektor dan admin.

**Tech Stack:** Laravel 13, PHP 8.3, PHPUnit 12, Blade + Alpine (Vite), sqlite `:memory:` untuk test.

**Spec:** `docs/plan/kolektor/rancangan-agent-penagih.md` (disetujui 2026-12-07). Fase 3 (undo) dan Fase 4 (Setoran Kas, laporan) **bukan** bagian plan ini.

## Global Constraints

- Bahasa kode/komentar/commit: Indonesia. Komentar menjelaskan *kenapa*.
- Role global `agent`, dibatasi Region scope. Dilarang role per region.
- Kolom agent penagih di pelanggan = `customers.collecting_agent_id`. **Jangan** sentuh `customers.agent_id` (referral BD).
- Saldo = angka turunan. Dilarang kolom saldo.
- Setor = seluruh saldo. `declared_amount` diisi penerima. `note` wajib bila `difference ≠ 0`. Verifikator ≠ penyetor.
- Semua migration baru: kolom nullable, tanpa backfill.
- Permission lewat `config/rbac.php` + seeder (`syncWithoutDetaching`), bukan hardcode. Setelah ubah, `EffectiveAccessService::clearCache()`.
- Target POST dirender server-side (`route()`), tidak dirakit di JS.
- Rute aksi agent/kolektor di Worklist **tanpa** parameter user; pelaku = `auth()->user()`.
- Test pakai `#[Test]`, nama sesuai gejala, wajib merah di kode lama. Jalankan per file:
  `docker compose exec -u www-data app php artisan test --compact tests/Feature/<File>.php`
- `vendor/bin/pint --dirty --format agent` sebelum commit. `docker compose run --rm assets` setelah ubah Blade/JS.
- Commit hanya file task itu (`git add <path>`); working tree berisi perubahan user lain yang belum commit.

## Review Focus

1. **Kolektor merangkap admin region (user ber-role `pop_admin` yang juga memverifikasi setoran agent).** Setoran agent tidak boleh masuk kas admin. → test di Task 9 (`setoran_agent_tidak_masuk_kas_admin`).
2. **Agent dipindah induk saat masih memegang uang.** Perpindahan harus ditolak, karena uangnya bisa mendarat di kolektor yang salah. → test di Task 5.
3. **Kolektor membuka Worksheet Agent milik kolektor lain dengan mengganti id di URL.** → 403/404. Test di Task 7.
4. **Pelanggan pindah kolektor lewat jalur assign admin** (bukan hanya lewat pindah Region). Agent harus ikut lepas. → test di Task 3.
5. **Setoran kolektor dengan saldo tagihan sendiri = 0, tapi masih membawa setoran agent terverifikasi.** Harus tetap bisa disetor dan tidak ditolak "saldo kosong". → test di Task 9.

---

### Task 1: Skema & relasi model

**Files:**
- Create: `database/migrations/2026_12_08_100000_add_agent_hierarchy_columns.php`
- Modify: `app/Models/User.php`, `app/Models/Customer.php`, `app/Models/Agent.php`, `app/Models/CollectorDeposit.php`
- Test: `tests/Feature/AgentHirarkiSkemaTest.php`

**Interfaces:**
- Produces:
  - `users.parent_collector_id` (FK users, nullable, restrictOnDelete, index)
  - `agents.user_id` (FK users, nullable, unique, nullOnDelete)
  - `customers.collecting_agent_id` (FK users, nullable, nullOnDelete, index)
  - `collector_deposits.recipient_id` (FK users, nullable, nullOnDelete, index), `collector_deposits.forwarded_deposit_id` (FK self, nullable, restrictOnDelete, index)
  - `User::parentCollector(): BelongsTo`, `User::agents(): HasMany` (anak), `User::isAgent(): bool` (= `hasRole('agent')`), `User::isFieldCollector(): bool` (= `hasRole('kolektor') || hasRole('agent')`), `User::agentProfile(): HasOne` (ke `agents.user_id`)
  - `Customer::collectingAgent(): BelongsTo`
  - `Agent::user(): BelongsTo`
  - `CollectorDeposit::recipient(): BelongsTo`, `forwardedDeposit(): BelongsTo`, `forwardedAgentDeposits(): HasMany`, `isAgentDeposit(): bool` (= `recipient_id !== null`), scope `toAdmin()` (`whereNull('recipient_id')`), scope `fromAgents()` (`whereNotNull('recipient_id')`)
  - `fillable` diperbarui sesuai kolom baru.

- [ ] **Step 1:** Tulis `AgentHirarkiSkemaTest`: `kolom_hirarki_agent_tersedia` (assert `Schema::hasColumns` untuk 5 kolom di atas), `relasi_agent_ke_kolektor_induk` (agent `parent_collector_id = kolektor` → `$agent->parentCollector->is($kolektor)`, `$kolektor->agents` berisi agent), `customer_agent_referral_dan_penagih_terpisah` (set `agent_id` referral dan `collecting_agent_id` berbeda; keduanya tersimpan dan tidak saling timpa).
- [ ] **Step 2:** Jalankan → FAIL (kolom belum ada).
- [ ] **Step 3:** Buat migration dan relasi model. Komentar migration menjelaskan kenapa bukan `agent_id` dan kenapa `recipient_id` NULL berarti setoran ke admin.
- [ ] **Step 4:** Jalankan → PASS.
- [ ] **Step 5:** Commit `feat: skema hirarki agent penagih di bawah kolektor`.

### Task 2: Role `agent` & permission

**Files:**
- Modify: `database/seeders/RoleSeeder.php`, `config/rbac.php`, `database/seeders/RolePermissionSeeder.php`, `database/seeders/FeatureSeeder.php` (atau seeder feature tempat `collector_worksheet` didaftarkan; cari dengan grep)
- Test: `tests/Feature/AgentRolePermissionTest.php`

**Interfaces:**
- Produces: role `agent` (`is_system`); feature `agent_worksheet` dengan action `view`, `assign`, `validate`, `approve`; label di `config/rbac.php` (pola baris 1064–1070).
  - Matrix default: `agent` → `kolektor.view/.pay/.deposit/.visit`; `kolektor` → `agent_worksheet.view/.assign/.validate`; `admin` & `pop_admin` → `agent_worksheet.view/.assign`; `agent_worksheet.approve` → **`admin` saja** (keputusan user: "hanya admin dan Owner"); `owner` lewat `*`.
  - Kolektor **tidak** mendapat `agent_worksheet.approve`.

- [ ] **Step 1:** Tulis test: `agent_punya_hak_worklist`, `kolektor_bisa_verifikasi_setoran_agent_tapi_tidak_hapus_buku` (`hasPermission('agent_worksheet.validate')` true, `.approve` false), `admin_bisa_hapus_buku_selisih_agent`. Seed `DatabaseSeeder`.
- [ ] **Step 2:** Jalankan → FAIL.
- [ ] **Step 3:** Implementasi. Di komentar `config/rbac.php`, catat alasan kolektor tanpa `approve` (spec §8) dan admin dengan `approve` (keputusan user 2026-12-07).
- [ ] **Step 4:** Jalankan → PASS. Jalankan juga `tests/Feature/KolektorViewTidakIkutAutoGrantTest.php` → PASS.
- [ ] **Step 5:** Commit `feat: role agent dan permission agent_worksheet`.

### Task 3: Pelanggan lepas dari agent saat kolektor/Region berubah

**Files:**
- Modify: `app/Observers/CustomerObserver.php` (blok langkah 3, sekitar baris 75–83)
- Test: `tests/Feature/PelangganPindahKolektorMelepasAgentTest.php`

**Interfaces:**
- Produces: invariant `collecting_agent_id` NULL bila `collector_id` atau `pop_id` berubah, atau bila `collector_id` menjadi NULL.

- [ ] **Step 1:** Tulis test: `ganti_kolektor_melepas_agent` (update `collector_id` ke kolektor lain → `collecting_agent_id` null), `lepas_kolektor_melepas_agent`, `pindah_pop_melepas_agent` (ikuti setup `KolektorSelaluDilepasSaatPindahPopTest`), `update_field_lain_tidak_melepas_agent` (ubah `full_name` → agent tetap).
- [ ] **Step 2:** Jalankan → FAIL (3 pertama).
- [ ] **Step 3:** Di `updating()`: `if ($customer->isDirty('collector_id') || $popChanging) { $customer->collecting_agent_id = null; }`. Tempatkan **sesudah** blok yang meng-NULL-kan `collector_id` saat pindah Region. Komentar: agent hanya sah selama dia anak kolektor pemegang pelanggan.
- [ ] **Step 4:** Jalankan test ini + `KolektorSelaluDilepasSaatPindahPopTest` → PASS.
- [ ] **Step 5:** Commit `feat: pelanggan lepas dari agent saat kolektor atau cabang berubah`.

### Task 4: `AgentAssignmentService` — satu guard assign/lepas

**Files:**
- Create: `app/Services/AgentAssignmentService.php`
- Test: `tests/Feature/AssignAgentWajibAnakKolektorPelangganTest.php`

**Interfaces:**
- Produces:
  - `assign(User $agent, array $customerIds, User $actor): Collection<Customer>` — throw `Illuminate\Validation\ValidationException` (key `customer_ids`) bila salah satu gagal; all-or-nothing dalam `DB::transaction`.
  - `release(User $agent, Customer $customer, User $actor): void`
  - Guard (semua di `assign`):
    1. `$agent->isAgent()` dan `parent_collector_id` terisi.
    2. Tiap pelanggan: `collector_id === $agent->parent_collector_id`.
    3. Tiap pelanggan: Region masuk scope agent (`EffectiveAccessService::hasAllPopAccess` / `getAllowedPopIds`, pola `CollectorWorksheetController::assign()` baris 660–672).
    4. Tiap pelanggan: dalam scope `$actor` (`Customer::applyUserScope($actor)`).
    5. Kalau `$actor` berperan kolektor (bukan admin): `$actor->id === $agent->parent_collector_id`.
  - Notifikasi ke agent sesudah commit, kegagalannya ditelan dan dicatat lewat `report()`: "N pelanggan di-assign / dilepas".

- [ ] **Step 1:** Tulis test: `assign_ke_agent_milik_kolektor_lain_ditolak`, `pelanggan_bukan_milik_kolektor_induk_ditolak_seluruh_batch` (2 pelanggan, 1 salah → keduanya tetap null), `pelanggan_di_luar_pop_agent_ditolak`, `kolektor_tidak_bisa_assign_ke_agent_kolektor_lain`, `admin_bisa_assign_ke_agent_kolektor_mana_pun_dalam_scope`, `release_mengosongkan_agent`, `agent_menerima_notifikasi_assign`.
- [ ] **Step 2:** Jalankan → FAIL (kelas belum ada).
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** Jalankan → PASS.
- [ ] **Step 5:** Commit `feat: service assign pelanggan ke agent dengan satu guard`.

### Task 5: Form user — induk agent, tautan master referral, guard nonaktif/pindah induk

**Files:**
- Modify: `app/Http/Controllers/UserController.php` (store/update, guard sekitar baris 296–330), view form user (`resources/views/users/*` yang memuat field role; cari dengan grep `role_id`)
- Test: `tests/Feature/AgentAkunDanIndukKolektorTest.php`

**Interfaces:**
- Consumes: `CollectorBalanceService::balance()`, `outstandingShortfall()`.
- Produces:
  - Field `parent_collector_id` (wajib bila role `agent`, harus user aktif ber-role `kolektor`; dikosongkan bila role bukan `agent`).
  - Field opsional `referral_agent_id` → set `agents.user_id` (unique; menolak master referral yang sudah tertaut ke user lain).
  - Guard:
    - Agent tidak bisa dinonaktifkan selama masih pegang saldo atau punya kurang setor. Perluas guard kolektor ke `isFieldCollector()`.
    - Kolektor tidak bisa dinonaktifkan selama punya agent aktif.
    - `parent_collector_id` agent tidak bisa diubah selama saldo > 0, ada setoran agent `menunggu_verifikasi`, atau ada setoran agent terverifikasi yang `forwarded_deposit_id` NULL.
    - Ganti induk yang lolos → `collecting_agent_id` semua pelanggan agent di-NULL-kan.

- [ ] **Step 1:** Tulis test: `agent_wajib_punya_induk_kolektor`, `induk_harus_kolektor_aktif`, `tautkan_master_referral_ke_akun_agent`, `master_referral_tidak_bisa_ditautkan_dua_akun`, `agent_bersaldo_tidak_bisa_dinonaktifkan`, `kolektor_dengan_agent_aktif_tidak_bisa_dinonaktifkan`, `pindah_induk_ditolak_saat_agent_pegang_uang`, `pindah_induk_melepas_pelanggan_agent`.
- [ ] **Step 2:** Jalankan → FAIL.
- [ ] **Step 3:** Implementasi. Dropdown induk di form tampil hanya saat role `agent` dipilih (Alpine `x-show`). Opsi diisi server.
- [ ] **Step 4:** Jalankan → PASS. Jalankan juga test user-controller lama yang menyentuh guard kolektor (grep `menonaktifkan` di `tests/Feature`) → PASS.
- [ ] **Step 5:** Build aset, Pint, commit `feat: akun agent dengan kolektor induk dan guard nonaktif`.

### Task 6: Worklist agent — tagih, bayar, kunjungan

**Files:**
- Modify: `app/Enums/CollectorRole.php` (+ `AGENT = 'agent'`, label `Agent`), `app/Services/CollectorWorklistService.php::dueInvoices()`, `app/Services/CollectorPaymentService.php::validateRows()` (baris ~108), `app/Http/Controllers/CollectorWorklistController.php` (baris 83–102), `CollectorPaymentController.php:46`, `CollectorVisitController.php:33`, `CustomerPortal/PortalStaffKolektorController.php:133`, `QrScanController.php:238,311`, `app/Services/CollectorVisitService.php` (validasi "pelanggan worklist hari itu" kalau membaca `collector_id` langsung)
- Test: `tests/Feature/AgentHanyaMenagihPelangganMiliknyaTest.php`

**Interfaces:**
- Consumes: `User::isAgent()`, `isFieldCollector()`, `customers.collecting_agent_id`.
- Produces:
  - `dueInvoices(User $collector, ?User $viewer)`:
    - Agent → filter `collecting_agent_id = agent`.
    - Kolektor → `collector_id = kolektor` **dan** `collecting_agent_id IS NULL`.
  - `validateRows(..., CollectorRole $source)`: untuk `AGENT`, kepemilikan = `customer.collecting_agent_id === $collector->id`. Untuk `KOLEKTOR`, tambahkan penolakan bila `collecting_agent_id` terisi (pesan: "pelanggan ini dipegang agent {nama}").
  - Pembayaran agent tersimpan `collected_by = agent`, `collected_by_role = 'agent'`.
  - Jalur Worklist / QR / portal memakai `isFieldCollector()` menggantikan `hasRole('kolektor')`. **Jangan** ubah `authorizeCollector()`, `PaymentBatchController`, `PaymentReceiptController`, `CollectorDepositController::storeForCollector`: halaman admin tetap kolektor-only.
  - `outstandingInvoices()` (admin) tidak diubah.

- [ ] **Step 1:** Tulis test:
  - `agent_melihat_hanya_pelanggan_miliknya`
  - `agent_tidak_bisa_bayar_pelanggan_agent_lain` (422, alasan per baris)
  - `kolektor_tidak_melihat_pelanggan_yang_dipegang_agent`
  - `kolektor_tidak_bisa_bayar_pelanggan_yang_dipegang_agent`
  - `pembayaran_agent_tercatat_atas_nama_agent` (`collected_by`, `collected_by_role`)
  - `agent_bisa_catat_kunjungan_pelanggannya` (baris `collector_visits.collector_id = agent`)
  - `agent_bisa_bayar_lewat_portal_qr_staf` (ikuti pola test `PortalStaffKolektor*` yang ada).
- [ ] **Step 2:** Jalankan → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** Jalankan test ini + `CollectorSelfPaymentTest`, `CollectorWorklistScopeTest`, `CollectorVisitLogTest`, `CollectorBatchPaymentParityTest`, `CollectorRoleCannotCreatePaymentsTest` → PASS.
- [ ] **Step 5:** Pint, commit `feat: agent menagih pelanggan miliknya lewat worklist`.

### Task 7: Halaman Worksheet Agent + assign oleh admin

**Files:**
- Create: `app/Http/Controllers/AgentWorksheetController.php`, `resources/views/agent-worksheet/index.blade.php`, `resources/views/agent-worksheet/show.blade.php` (tab: `pembayaran`, `setoran`, `kunjungan`, `assign`; tab `setoran` diisi di Task 8)
- Modify: `routes/web.php` (blok kolektor ~baris 587–681; static dulu), `resources/views/collector-worksheet/show.blade.php` (tab Atur Pelanggan: kolom + dropdown "Agent" dan daftar agent milik kolektor + saldo), `CollectorWorksheetController::show()` (kirim `$agents` + saldo per agent), sidebar menu di `resources/views/layouts/app.blade.php` (item "Worksheet Agent", gated `agent_worksheet.view`)
- Test: `tests/Feature/AgentWorksheetAksesTest.php`

**Interfaces:**
- Consumes: `AgentAssignmentService`, `CollectorBalanceService::balance()` / `outstandingShortfall()`, `CollectorVisitService` (laporan aging), `CollectorWorklistService::outstandingInvoices()`.
- Produces routes:
  - `GET /agent-worksheet` → `agent-worksheet.index` (`permission:agent_worksheet.view`)
  - `GET /agent-worksheet/{agent}` → `agent-worksheet.show`
  - `POST /agent-worksheet/{agent}/assign` → `agent-worksheet.assign` (`permission:agent_worksheet.assign|collector_worksheet.assign`)
  - `POST /agent-worksheet/{agent}/customers/{customer}/release` → `agent-worksheet.release` (permission sama)
- Gerbang `show`: viewer = `agent->parent_collector_id`, **atau** pemegang `collector_worksheet.view` yang lolos `CollectorBalanceService::isVisibleTo($agent, $viewer)`. Selain itu 404. Index kolektor = agent miliknya. Index admin = redirect ke Worksheet Admin.
- Redirect PRG ke `agent-worksheet.show` tab `assign` (jalur kolektor) atau `collector-worksheet.show` tab `assign` (input `redirect_to=collector`).

- [ ] **Step 1:** Tulis test:
  - `kolektor_melihat_daftar_agent_miliknya`
  - `kolektor_tidak_bisa_buka_agent_kolektor_lain` (404)
  - `kolektor_assign_pelanggan_ke_agent_lewat_halaman`
  - `admin_assign_ke_agent_dari_detail_kolektor`
  - `agent_tidak_bisa_buka_worksheet_agent` (403)
  - `target_form_assign_dirender_server` (assert HTML memuat `route('agent-worksheet.assign', ...)`).
- [ ] **Step 2:** Jalankan → FAIL.
- [ ] **Step 3:** Implementasi. Layout meniru `collector-worksheet/show`. Assign = pola 2/3 CLAUDE.md (form di halaman Detail, inline).
- [ ] **Step 4:** Jalankan test ini + `CollectorWorksheetTest`, `PostTargetRenderedServerSideTest` → PASS.
- [ ] **Step 5:** Build aset, Pint, commit `feat: worksheet agent untuk kolektor dan assign agent oleh admin`.

### Task 8: Setoran agent → kolektor (setor, verifikasi, hapus buku)

**Files:**
- Modify: `app/Services/CollectorDepositService.php` (`submit`, `verify`, `writeOff`, `notifyVerifiers`, `notifyCollectorOnVerification`), `app/Http/Controllers/CollectorDepositController.php` (`store` baris 46, `verify`, `writeOff`, `backToWorksheet`), `routes/web.php` (izinkan verify oleh `agent_worksheet.validate`, write-off oleh `agent_worksheet.approve`), `resources/views/agent-worksheet/show.blade.php` (tab `setoran`: pakai ulang partial form verifikasi dari `collector-worksheet/show`), `app/Services/CollectorBalanceService.php::popFootprint()`
- Test: `tests/Feature/SetoranAgentDiverifikasiKolektorTest.php`

**Interfaces:**
- Produces:
  - `submit()`: bila `$collector->isAgent()`, set `recipient_id = $collector->parent_collector_id`. Tolak ("Akun agent belum punya kolektor induk") bila induk kosong.
  - `verify()` / `writeOff()` untuk deposit `isAgentDeposit()`:
    - `verify`: verifier wajib `recipient_id` (kolektor induk). Selain dia → `RuntimeException`.
    - `writeOff`: approver wajib pemegang `agent_worksheet.approve` (admin/owner) dan lolos `assertVerifierCanSeeAllPayments()`.
    - Deposit ke admin (`recipient_id` NULL) tetap memakai aturan lama, tanpa perubahan.
  - Route `collector-deposits.verify` diganti middleware `permission:collector_worksheet.validate|agent_worksheet.validate`; route `collector-deposits.write-off` diganti middleware `permission:collector_worksheet.approve|agent_worksheet.approve`. Service menegakkan siapa boleh untuk tingkat mana. Komentar: middleware hanya gerbang kasar.
  - `notifyVerifiers`: setoran agent → kabari **hanya** kolektor induk, tautan `agent-worksheet.show` tab `setoran`.
  - `CollectorDepositUpdated`: setoran agent juga disiarkan ke `App.Models.User.{recipient_id}`. Payload tetap tanpa saldo.
  - `backToWorksheet`: setoran agent → `agent-worksheet.show`.

- [ ] **Step 1:** Tulis test:
  - `agent_setor_ke_kolektor_induk` (`recipient_id`, saldo agent 0)
  - `kolektor_verifikasi_setoran_agent_kurang_setor_wajib_catatan`
  - `admin_tidak_bisa_verifikasi_setoran_agent`
  - `kolektor_lain_tidak_bisa_verifikasi`
  - `kolektor_tidak_bisa_hapus_buku_selisih_agent` (403)
  - `admin_bisa_hapus_buku_selisih_agent`
  - `kolektor_induk_dapat_notifikasi_setoran_agent_admin_tidak`
  - `setoran_kolektor_ke_admin_tetap_seperti_dulu` (regresi: verifikasi admin tetap jalan).
- [ ] **Step 2:** Jalankan → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** Jalankan test ini + `CollectorDepositTest`, `SetoranKolektorRealtimeTest`, `AktivitasKasKolektorRealtimeTest` → PASS.
- [ ] **Step 5:** Build aset, Pint, commit `feat: setoran agent diverifikasi kolektor induk`.

### Task 9: Saldo kolektor gabungan & setoran kolektor membawa setoran agent

**Files:**
- Modify: `app/Services/CollectorBalanceService.php` (`balance`, `openShortfallDeposits`), `app/Models/CollectorDeposit.php::computedAmount()`, `app/Services/CollectorDepositService.php::submit()`, `app/Services/AdminCashBalanceService.php` (query baris ~56 & ~216), `app/Services/ActionQueueBadgeService.php::collectorDeposits()` (antrian verifikasi admin harus `toAdmin()`)
- Test: `tests/Feature/SetoranAgentMasukSaldoKolektorTest.php`

**Interfaces:**
- Produces:
  - `CollectorBalanceService::unforwardedAgentDepositsQuery(User $collector): Builder` — `fromAgents()`, `recipient_id = kolektor`, status ≠ `menunggu_verifikasi`, `forwarded_deposit_id` NULL.
  - `CollectorDeposit::physicalReceivedAmount(): float` = `declared_amount − max(difference, 0)` (uang fisik yang diterima kolektor).
  - `balance(User)` = Σ `physicalAmount()` payment sendiri + Σ `physicalReceivedAmount()` setoran agent yang belum diteruskan.
  - `openShortfallDeposits(User)` tetap per **penyetor** (`collector_id`). Kurang setor agent milik agent, bukan kolektor.
  - `submit()` kolektor: kunci (`lockForUpdate`) dan tautkan **keduanya** (payment → `collector_deposit_id`, setoran agent → `forwarded_deposit_id`). Tolak "saldo kosong" hanya bila **keduanya** kosong. `pop_id` representatif diambil dari payment pertama, atau dari setoran agent pertama bila tidak ada payment.
  - `computedAmount()`: Σ payment VALID + Σ `physicalReceivedAmount()` dari `forwardedAgentDeposits`.
  - `AdminCashBalanceService` dan antrian verifikasi admin: tambah `toAdmin()` secara eksplisit.

- [ ] **Step 1:** Tulis test:
  - `setoran_agent_masuk_saldo_kolektor_sebesar_uang_fisik` (agent tercatat 300rb, kolektor hitung 270rb → saldo kolektor +270rb, kurang setor 30rb milik agent, `outstandingShortfall(kolektor)` = 0)
  - `setoran_agent_menunggu_tidak_masuk_saldo_kolektor`
  - `setoran_kolektor_memuat_tagihan_sendiri_dan_setoran_agent` (computedAmount = 100rb + 270rb, `forwarded_deposit_id` terisi)
  - `kolektor_tanpa_tagihan_sendiri_tetap_bisa_setor_setoran_agent` (Review Focus 5)
  - `setoran_agent_tidak_masuk_kas_admin` (Review Focus 1: verifier setoran agent ber-role yang juga dihitung `AdminCashBalanceService` → tunai belum disetor admin tidak bertambah)
  - `antrian_verifikasi_admin_tidak_memuat_setoran_agent`.
- [ ] **Step 2:** Jalankan → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** Jalankan test ini + `CollectorDepositTest`, `DashboardCollectorShortfallTest`, dan test kas admin (grep `AdminCashBalance` di `tests/Feature`) → PASS.
- [ ] **Step 5:** Pint, commit `feat: saldo kolektor menggabungkan setoran agent terverifikasi`.

### Task 10: Cross check admin — rincian per sumber

**Files:**
- Modify: `CollectorWorksheetController::show()` (data tab `setoran`), `resources/views/collector-worksheet/show.blade.php` (panel rincian setoran)
- Test: `tests/Feature/CrossCheckAdminRincianSetoranAgentTest.php`

**Interfaces:**
- Consumes: `CollectorDeposit::forwardedAgentDeposits()`, `physicalReceivedAmount()`.
- Produces: tiap setoran kolektor di tab Setoran menampilkan:
  - Baris "Tagihan sendiri — N pelanggan, Rp…".
  - Baris per setoran agent: "{nama agent} ({deposit_number}) — N pelanggan, Rp…", plus badge kurang/lebih setor bila ada.
  - Masing-masing bisa dibuka (Alpine collapse) untuk melihat nama pelanggan + nominal.
  - Eager load: `payments.customer`, `forwardedAgentDeposits.payments.customer`, `forwardedAgentDeposits.collector`.

- [ ] **Step 1:** Tulis test: `rincian_setoran_memisahkan_tagihan_sendiri_dan_agent` (assertSeeInOrder nama agent, nomor setoran agent, nama pelanggan agent), `rincian_menampilkan_kurang_setor_agent`.
- [ ] **Step 2:** Jalankan → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** Jalankan test ini + `CollectorWorksheetTest` → PASS.
- [ ] **Step 5:** Build aset, Pint, commit `feat: cross check admin merinci setoran agent per pelanggan`.

### Task 11: Kwitansi pembayaran agent menunggu verifikasi admin

**Files:**
- Modify: `app/Http/Controllers/PaymentReceiptController.php` (filter baris ~84 dan endpoint cetak)
- Test: `tests/Feature/KwitansiPembayaranAgentMenungguVerifikasiAdminTest.php`

**Interfaces:**
- Produces: pembayaran yang setorannya `isAgentDeposit()` baru menjadi kandidat cetak bila setoran agent itu punya `forwarded_deposit_id` **dan** status setoran penerusnya ≠ `menunggu_verifikasi`. Pembayaran kolektor tetap memakai aturan lama.
  - Kandidat cetak di halaman kolektor X juga memuat pembayaran agent-agent X (`collected_by` ∈ agent X), karena halaman kwitansi digerbang per kolektor.

- [ ] **Step 1:** Tulis test: `kwitansi_agent_belum_tampil_saat_baru_diverifikasi_kolektor`, `kwitansi_agent_tampil_setelah_setoran_kolektor_diverifikasi_admin`, `kwitansi_kolektor_tetap_seperti_dulu`.
- [ ] **Step 2:** Jalankan → FAIL (kasus 1 lolos di kode lama → itulah bug-nya).
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** Jalankan test ini + test kwitansi lama (grep `PaymentReceipt` di `tests/Feature`) → PASS.
- [ ] **Step 5:** Pint, commit `feat: kwitansi pembayaran agent menunggu verifikasi admin`.

### Task 12: Dokumentasi & TASKS

**Files:**
- Modify: `docs/kolektor/README.md` (tabel halaman & RBAC, Riwayat Perubahan "Fase 10 — Agent Penagih"), `docs/kolektor/business-logic.md` (§3 saldo kolektor gabungan, §4 setoran dua tingkat, §8 assign agent), `docs/kolektor/database-schema.md` (kolom baru), `docs/TASKS.md` (entri ADHOC-355 di bagian atas, status "Dikoding lokal, belum commit/push" sesuai keadaan), `docs/plan/kolektor/rancangan-agent-penagih.md` (status: Fase 1–2 dikoding)

- [ ] **Step 1:** Perbarui dokumen. Fase 3 (undo) dicatat sebagai "belum" di README.
- [ ] **Step 2:** Commit `docs: agent penagih fase 1-2`.

---

## Catatan Prod

Urutan deploy:
1. `migrate`
2. `db:seed --class=RoleSeeder`
3. Tambah permission role `agent`/`kolektor`/`admin`/`pop_admin` dengan `syncWithoutDetaching` (**bukan** `RolePermissionSeeder` penuh, karena `sync()` menimpa matrix prod)
4. `EffectiveAccessService::clearCache()` semua user
5. Build aset

Fase 1 dan 2 dirilis bersamaan.
