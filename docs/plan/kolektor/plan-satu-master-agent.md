# Satu Master Agent — Rencana Pengerjaan

> **Untuk agent pelaksana:** WAJIB pakai superpowers:subagent-driven-development atau superpowers:executing-plans, task demi task. Langkah memakai checkbox (`- [ ]`).

**Tujuan:** akun Agent Penagih (user role `agent`) jadi satu-satunya identitas agent. Referral pelanggan menunjuk akun itu, dan menu Master Agent Busdev jadi daftar baca-saja.

**Arsitektur:** kolom baru `customers.referral_agent_user_id` → `users`. Migrasi memindah `customers.agent_id` lewat `agents.user_id` dan gagal kalau ada referral ke master tanpa akun. Semua pembaca pindah ke relasi `Customer::referralAgent()`. Rute tulis Master Agent + permission `agents.create/update` dibuang. Tabel `agents` & kolom `agent_id` **tidak** di-drop di rencana ini (rilis berikutnya).

**Tech stack:** Laravel 13, PHPUnit 12, Blade + Alpine, sqlite test.

**Rancangan:** `docs/plan/kolektor/rancangan-satu-master-agent.md`

## Batasan global

- Semua test dijalankan per file: `docker compose exec -u www-data app php artisan test --compact tests/Feature/<File>.php`. **Jangan full suite.**
- Test baru dinamai sesuai gejala, pakai `#[Test]`, `RefreshDatabase`.
- Komentar bahasa Indonesia, jelaskan *kenapa*.
- Target POST/PUT dari `route()`. Jangan rakit URL di klien.
- Tidak ada commit di rencana ini. Commit menunggu perintah user.
- Setelah ubah Blade: `docker compose run --rm assets`. Setelah ubah PHP: `vendor/bin/pint --dirty --format agent`.
- Jangan hapus file test tanpa izin. Test lama yang memakai `agents` diubah, bukan dihapus.

## Fokus review (input yang tidak dijaga test task mana pun → test-nya ditambah di task pemilik)

1. Agent yang berstatus nonaktif tapi masih jadi referral pelanggan lama. Form Edit harus tetap menampilkan dan mempertahankan nilainya, bukan mengosongkan diam-diam → Task 2, test `edit_mempertahankan_referral_agent_nonaktif`.
2. User yang **dulu** role agent lalu rolenya diganti. Detail pelanggan tetap menampilkan nama, dan simpan Edit tanpa mengubah field tidak gagal validasi → Task 2, test yang sama memakai kasus role diganti.
3. Satu master agent menunjuk ke akun yang sudah dihapus (`user_id` null karena `nullOnDelete`). Dianggap "tanpa akun", sehingga migrasi gagal dan dilaporkan → Task 1.
4. Pengguna ber-`agents.view` dengan scope `selected_pop` membuka daftar agent. Agent region lain tidak terlihat dan hitungannya tidak bocor → Task 5.
5. Pelanggan tanpa referral apa pun. Dashboard menampilkan "Tanpa Agen", laporan CS menampilkan sumber CS → Task 3.

---

### Task 1: Kolom referral baru + perintah cek + migrasi pindah data

**File:**
- Buat: `database/migrations/2026_12_12_120000_add_referral_agent_user_id_to_customers_table.php`
- Buat: `app/Console/Commands/Operational/CekReferralAgentTanpaAkunCommand.php`
- Ubah: `app/Models/Customer.php` (fillable + relasi)
- Test: `tests/Feature/MigrasiReferralAgentKeAkunPenagihTest.php`

**Antarmuka:**
- Menghasilkan: kolom `customers.referral_agent_user_id` (FK `users`, nullable, `nullOnDelete`, index); `Customer::referralAgent(): BelongsTo` → `User`; command `app:cek-referral-agent-tanpa-akun` (exit 0 = aman, exit 1 = ada masalah + tabel kode/nama/jumlah pelanggan).

- [ ] **Langkah 1: Tulis test gagal.**
  - `referral_tertaut_dipindah_ke_akun_agent`: `Agent` dengan `user_id` = akun agent, pelanggan `agent_id` = agent itu. Jalankan `up()` migrasi (`(require database_path('migrations/2026_12_12_120000_...php'))->up()` setelah kolom di-drop dulu lewat `down()`) → `customers.referral_agent_user_id` = id akun.
  - `migrasi_gagal_kalau_ada_referral_ke_master_tanpa_akun`: `Agent` tanpa `user_id` + 2 pelanggan → `expectException(RuntimeException::class)`, pesan memuat kode agent dan `2 pelanggan`. Kolom pelanggan tertaut lain tidak berubah (transaksi di-rollback).
  - `master_tanpa_akun_yang_tak_punya_pelanggan_tidak_menggagalkan`: `Agent` tanpa `user_id` dan tanpa pelanggan → lolos.
  - `perintah_cek_melaporkan_referral_tanpa_akun`: `artisan('app:cek-referral-agent-tanpa-akun')` → `assertExitCode(1)` + `expectsOutputToContain(<kode>)`. Tanpa masalah → exit 0.
- [ ] **Langkah 2: Jalankan → gagal** (kolom/command belum ada).
- [ ] **Langkah 3: Migrasi.** `up()`: tambah kolom. Lalu, dalam `DB::transaction`, query `customers` join `agents` dengan `customers.agent_id` terisi dan `agents.user_id` null, dikelompokkan per agent. Kalau ada → `throw new RuntimeException` berisi daftar `KODE — Nama (N pelanggan)` + petunjuk "tautkan/buat akun agent di menu Users lalu ulangi migrate". Kalau tidak ada → `UPDATE customers SET referral_agent_user_id = (SELECT user_id FROM agents WHERE agents.id = customers.agent_id) WHERE agent_id IS NOT NULL`. `down()`: drop FK + kolom. Query di migrasi ditulis **inline** dengan `DB`, tanpa class aplikasi, supaya migrasi tetap jalan setelah model `Agent` dihapus di rilis berikutnya. Komentar jelaskan kenapa migrasi sengaja gagal.
- [ ] **Langkah 4: Command cek.** Jalankan query yang sama (baca-saja) dan cetak `table()`. Command ini hanya untuk pra-deploy, jadi duplikasi query dengan migrasi disengaja (beri komentar).
- [ ] **Langkah 5: Model.** `referral_agent_user_id` ke `$fillable`. Tambah `referralAgent()`. `agent()` lama **dibiarkan** dulu (dihapus di Task 3).
- [ ] **Langkah 6: Jalankan test → lulus.**

### Task 2: Form daftar & Edit pelanggan memilih akun agent penagih

**File:**
- Ubah: `app/Services/CustomerRegistrationService.php:81,105-112`
- Ubah: `app/Http/Requests/CustomerRegistrationRequest.php:134`
- Ubah: `app/Http/Controllers/CustomerController.php:785,985,1048-1055`
- Ubah: `resources/views/customers/create.blade.php:565-574`, `resources/views/customers/edit.blade.php:621-630`
- Test: buat `tests/Feature/ReferralAgentMemilihAkunAgentPenagihTest.php`. Ubah `tests/Feature/CustomerReferralFkTest.php` (bagian `agent_id` → `referral_agent_user_id`).

**Antarmuka:**
- Memakai: `Customer::referralAgent()` (Task 1).
- Menghasilkan: field form `referral_agent_user_id`. View menerima `$referralAgents` (Collection `User` dengan `parentCollector` ter-load).

- [ ] **Langkah 1: Tulis test gagal** (pakai trait `BuildsAgentScenario`):
  - `dropdown_daftar_berisi_akun_agent_aktif`: GET create sebagai `business_development` → `assertSee(nama agent aktif)`, `assertSee(nama kolektor induk)`, `assertDontSee(nama agent nonaktif)`.
  - `simpan_referral_ke_akun_agent`: POST daftar dengan `referral_agent_user_id` → DB pelanggan berisi id itu.
  - `referral_ke_user_bukan_agent_ditolak`: id user role `kolektor` → error validasi pada `referral_agent_user_id` (cek pesannya di HTML GET berikutnya, lihat memori soal error bag).
  - `aktor_tanpa_agents_view_referral_dipaksa_kosong`: Sales submit `referral_agent_user_id` → tersimpan `null`.
  - `edit_mempertahankan_referral_agent_nonaktif` (Fokus 1+2): pelanggan dengan referral ke agent yang sudah nonaktif / role diganti. GET edit → nama tampil sebagai opsi terpilih. PUT tanpa mengubah field → sukses, nilai tetap.
- [ ] **Langkah 2: Jalankan → gagal.**
- [ ] **Langkah 3: Implementasi.**
  - Daftar opsi: user role `agent` + `status=active`, `with('parentCollector:id,name')`, urut nama. Di Edit, tambahkan referral pelanggan saat ini walau tidak aktif.
  - Validasi: `nullable|integer` + closure. Lolos bila user ber-role `agent`, **atau** id sama dengan nilai tersimpan pelanggan (Edit).
  - Gerbang `agents.view` tetap. Tanpa permission → `unset`/`null`, sama dengan pola sekarang.
  - Label opsi: `{nama} — Kolektor: {induk}`. Label field tetap "Agent".
  - Field `agent_id` lama tidak lagi diterima dari form.
- [ ] **Langkah 4: Jalankan test baru + `CustomerReferralFkTest` → lulus.**

### Task 3: Pembaca referral pindah ke akun agent

**File:**
- Ubah: `resources/views/customers/show.blade.php:660` → `$customer->referralAgent?->name ?? $customer->agent_code ?? '-'`
- Ubah: `app/Services/DashboardModuleStatsService.php:347-348` → `leftJoin('users as referral_agents', 'referral_agents.id', '=', 'customers.referral_agent_user_id')`, `COALESCE(referral_agents.name, 'Tanpa Agen')`
- Ubah: `app/Services/CsReportService.php:403,411` → select `referral_agent_user_id`, eager `customer.referralAgent:id,name`, sumber `salesUser?->name ?? referralAgent?->name ?? SOURCE_CS`
- Ubah: `app/Models/Customer.php` → hapus `agent()`. Grep `->agent\b`/`'customer.agent'` harus kosong.
- Test: ubah `tests/Feature/DashboardModuleCoverageTest.php` (bagian top agen). Tambah ke `ReferralAgentMemilihAkunAgentPenagihTest`: `detail_menampilkan_nama_akun_agent`, `laporan_cs_sumber_dari_akun_agent`, `dashboard_top_agen_dari_akun_agent_dan_tanpa_agen` (Fokus 5).

- [ ] **Langkah 1: Tulis/ubah test → jalankan → gagal.**
- [ ] **Langkah 2: Implementasi 3 pembaca + hapus `Customer::agent()`.**
- [ ] **Langkah 3: `grep -rnE "->agent\b|customer\.agent'|agents\.id', '=', 'customers" app resources` → kosong.**
- [ ] **Langkah 4: Jalankan test file terdampak → lulus.**

### Task 4: Form Users tanpa tautan master referral

**File:**
- Ubah: `app/Http/Controllers/UserController.php` → hapus blok `referral_agent_id` di `validateAgentFields()`, bagian `$referralAgents` di `agentFormOptions()` (return jadi `Collection` kolektor saja, sesuaikan pemanggil), `linkReferralAgent()` + pemanggilnya, aturan validasi `referral_agent_id`.
- Ubah: `resources/views/users/_form.blade.php` → hapus dropdown master referral.
- Ubah: `app/Models/User.php:172-178` → hapus relasi ke `Agent` (`hasOne(Agent::class, 'user_id')`) kalau tidak ada pemanggil lain setelah Task 5. Grep dulu.
- Test: ubah `tests/Feature/AgentAkunDanIndukKolektorTest.php` (hapus bagian tautan referral, tambah `form_user_agent_tidak_lagi_menampilkan_master_referral` → `assertDontSee('referral_agent_id')`).

- [ ] **Langkah 1: Ubah test → jalankan → gagal.**
- [ ] **Langkah 2: Implementasi.**
- [ ] **Langkah 3: Jalankan `AgentAkunDanIndukKolektorTest` + `AgentHirarkiSkemaTest` → lulus.**

### Task 5: Menu Master Agent → "Daftar Agent" baca-saja + buang permission tulis

**File:**
- Ubah: `app/Http/Controllers/BusinessDevelopment/AgentController.php` → sisakan `index()`, hapus create/store/edit/update/toggleStatus/validateAgent.
- Ubah: `routes/web.php:1884-1896` → sisakan GET index (`permission:agents.view`).
- Hapus: `resources/views/business-development/agents/create.blade.php`, `edit.blade.php`, `_form.blade.php`. Tulis ulang `index.blade.php` (modal tambah/ubah + tombol toggle hilang).
- Buat: `database/migrations/2026_12_12_120100_remove_agents_write_permissions.php`
- Ubah: `config/rbac.php:846-852` (sisakan `VIEW`, komentar diperbarui), `config/rbac.php:1121-1123` (label `agents.view` → "Lihat Daftar Agent"; hapus create/update), `database/seeders/RolePermissionSeeder.php:741-742`, `database/seeders/BusinessDevelopmentFeatureSeeder.php:31` (nama → "Daftar Agent"), `resources/views/roles/matrix.blade.php:172,419`, `resources/views/layouts/app.blade.php:597` (label → "Daftar Agent").
- Test: buat `tests/Feature/DaftarAgentBusdevBacaSajaTest.php`. Ubah `MasterAgentMenampilkanAkunPenagihTest.php` (data sekarang user agent, bukan `Agent::create`), `RoleMatrixBusinessDevelopmentCategoryTest.php`, `SidebarBusinessDevelopmentGroupTest.php` (label baru).

**Antarmuka:**
- `index()` mengirim `$agents` (paginator `User`, 15/hal, `withCount(['referredCustomers', 'collectedCustomers'])` dibatasi Region), `$search`, `$totalActive`, `$totalInactive`.
- Tambah di `User`: `referredCustomers(): HasMany` (`Customer`, `referral_agent_user_id`), `collectedCustomers(): HasMany` (`Customer`, `collecting_agent_id`). Cek dulu apakah relasi kedua sudah ada dengan nama lain. Kalau ada, pakai yang itu.

- [ ] **Langkah 1: Tulis test gagal.**
  - `daftar_menampilkan_akun_agent_kolektor_dan_hitungan`: 2 pelanggan referral + 1 pelanggan ditagih → `assertSee` nama agent, kolektor induk, `2`, `1`.
  - `cari_nama_atau_hp`: `?search=` menyaring.
  - `rute_tulis_master_agent_sudah_tidak_ada`: `Route::has('business-development.agents.store')` false, begitu juga `.update` dan `.toggle`. POST `/business-development/agents` → 405/404.
  - `halaman_tidak_punya_tombol_tambah_atau_ubah`: `assertDontSee('Tambah Agent')`.
  - `pengguna_selected_pop_hanya_melihat_agent_region_sendiri` (Fokus 4): role atasan tidak cocok karena `hasAllPopAccess` true untuk atasan. Pakai role `business_development` dengan scope `selected_pop` region A. Agent region B tidak tampil. Hitungan pelanggan region B tidak masuk.
  - `migrasi_membuang_permission_tulis_agents`: seed permission `agents.create`/`agents.update` + pivot ke role BD → jalankan `up()` → baris `permissions` & `role_permissions` hilang, `agents.view` tetap.
- [ ] **Langkah 2: Jalankan → gagal.**
- [ ] **Langkah 3: Controller `index()`.** Query user role `agent`. Kalau tidak `hasAllPopAccess($viewer)`: `whereHas('roleScopes.targets', fn ($q) => $q->whereIn('pop_id', $service->getAllowedPopIds($viewer)))`, dan `withCount` dibatasi `customers.pop_id` ∈ allowed. Kalau allowed kosong tanpa all-pop → hasil kosong (deny-by-default). Cari `name`/`phone` lewat `LikeSearch::sanitize`. Total aktif/nonaktif memakai scope yang sama.
- [ ] **Langkah 4: View index.** Kolom: Nama, HP, Kolektor Induk, Region, Status, Pelanggan Referral, Pelanggan Ditagih. Kotak info: "Agent dibuat admin di menu Users (role Agent). Halaman ini hanya untuk melihat." Desktop + mobile sama-sama ikut pola lama.
- [ ] **Langkah 5: Migrasi buang permission.** Pola sama dengan `2026_12_10_100100_add_tickets_act_any_permission.php`: lewati kalau `permissions` kosong. Hapus `role_permissions` lalu `permissions` untuk `agents.create`/`agents.update`, lalu `Cache::forget("user.{id}.permissions")` semua user. `down()` kosong + komentar (seeder lama yang menghidupkan kembali).
- [ ] **Langkah 6: config/seeder/matrix/sidebar.**
- [ ] **Langkah 7: Jalankan 4 file test → lulus. `docker compose run --rm assets`.**

### Task 6: Seeder demo

**File:**
- Ubah: `database/seeders/BusinessDevelopmentSeeder.php:75` → ganti 2 `Agent` contoh dengan 2 akun role `agent` (kolektor induk: kolektor pertama dari seeder lain, atau buat 1 kolektor demo kalau tidak ada). Pelanggan demo memakai `referral_agent_user_id`. Tetap idempoten (`updateOrCreate` per email).
- Ubah: `database/seeders/DummyScaleSeeder.php:245` → penanda purge pindah ke akun agent (email `dmy-agt-n@...`). Purge menghapus user tersebut.
- Test: ubah `BusinessDevelopmentSeederTest.php`, `Seeders/DummyScaleSeederTest.php`.

- [ ] **Langkah 1: Ubah test → gagal.**
- [ ] **Langkah 2: Implementasi.**
- [ ] **Langkah 3: Jalankan 2 file test → lulus. Jalankan dua kali untuk cek idempoten (test sudah ada).**

### Task 7: Dokumen + penutup

**File:**
- Ubah: `docs/business-development/README.md:14`, `business-logic.md`, `user-flow.md:38-44` → "Daftar Agent (baca-saja)", agent dibuat di Users.
- Ubah: `docs/plan/kolektor/rancangan-agent-penagih.md` baris U1 (`:71`) → tambah "Digantikan `rancangan-satu-master-agent.md` (2026-12-12)".
- Ubah: `docs/TASKS.md` → entri ADHOC baru (nomor berikutnya) + langkah prod: `php artisan app:cek-referral-agent-tanpa-akun` → bereskan → `migrate` → build aset; catatan "drop `agents` + `customers.agent_id` di rilis berikutnya".
- Ubah: `CLAUDE.md` (bila menyebut Master Agent): tidak ada, lewati.

- [ ] **Langkah 1: Update dokumen.**
- [ ] **Langkah 2: `vendor/bin/pint --dirty --format agent`.**
- [ ] **Langkah 3: Jalankan ulang semua file test yang disentuh Task 1–6 (per file) → lulus.**
- [ ] **Langkah 4: `grep -rn "Agent::\|App\\\\Models\\\\Agent" app resources routes` → hanya sisa yang disengaja (model `Agent` + migrasi). Laporkan sisa ke user.**
