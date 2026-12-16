# Business Logic — RBAC

## 1. Tiga Dimensi Independen

| Dimensi | Pertanyaan | Sumber Data |
|---------|-----------|-------------|
| **Role** | Siapa Anda (profil kerja)? | `users.role_id` → `roles` |
| **Permission** | Apa yang boleh Anda lakukan? | `roles` ↔ `permissions` (via `role_permissions`) |
| **Scope** | Data Region mana yang boleh Anda lihat? | `user_role_scopes` + `user_role_scope_targets` |

**Aturan tegas:** dilarang bikin Role per-region (e.g. "NOC Ponorogo"). Kombinasikan Role generik (`NOC`) + Scope (`selected_pop` → Region Ponorogo) — bukan proliferasi Role.

### 1.1 Satu orang dua fungsi → role gabungan global (ADHOC-386, 2026-12-15)

User cuma punya **satu** role (`users.role_id`). Kalau satu orang merangkap fungsi (mis. teknisi + PIC gudang + kolektor) dan orang lain dengan role asalnya **tidak** boleh ikut, buat role gabungan **global berdasarkan fungsi** — contoh `pic_gudang_kolektor` ("PIC Gudang + Kolektor") — bukan role per orang/Region, bukan izin langsung ke user.

Identitas fungsi dibaca dari daftar kode terpusat di `app/Models/Role.php`, **bukan** literal kode role:

| Fungsi | Konstanta | Helper User |
|---|---|---|
| Teknisi lapangan (task, custody) | `Role::TECHNICIAN_CODES` | `isTechnician()`, `technicians()` |
| Kolektor penuh (pelanggan tugasan, Worklist, setoran, induk agent) | `Role::COLLECTOR_CODES` | `isCollector()`, `collectors()`, `isFieldCollector()` (+ agent) |
| PIC gudang Region (`warehouse_pop_pics`) | `Role::PIC_GUDANG_CODES` | `isPicGudangRole()` |
| Teknisi yang membayar lewat jalur teknisi | — | `isTechnicianPayer()`, `technicianPayers()` |

Literal `hasRole('kolektor')` / `code === 'pic_gudang'` baru ditolak `RoleIdentitasTidakHardcodeTest`.

**Prioritas jalur bayar:** user yang teknisi **dan** kolektor (role gabungan) = **kolektor** dalam urusan bayar — hanya pelanggan tugasan, snapshot `collected_by_role = kolektor`, tampil di daftar Kolektor Worksheet Admin saja. Semua gerbang jalur teknisi memakai `isTechnicianPayer()`; konteks task & gudang tetap `isTechnician()`.

**Kombinasi baru** (mis. Sales + Kolektor) dibuat dengan pola yang sama: tambah kode ke konstanta yang relevan + seeder/migration. Kalau kombinasi mulai banyak, itu tanda butuh multi-role per user — bicarakan dulu, jangan terus menambah role gabungan.

## 2. Hierarki & Kewenangan Kelola Role

Aturan hidup di `Role::canBeManagedBy()` + `config('rbac.role_management_scope')`:

1. **Owner** selalu bisa kelola semua role (hardcoded, gak butuh entry config).
2. **Role Owner** cuma bisa dikelola oleh user ber-role Owner — role lain gak bisa sentuh permission/data Owner sama sekali.
3. Role lain: cek `config/rbac.php` → `role_management_scope`. Saat ini cuma ada 1 aturan: `admin` boleh kelola `teknisi` dan `helpdesk`. Role yang gak terdaftar di map ini **gak punya wewenang kelola role lain** (default deny).
4. **Bikin role baru**: cuma Owner (`Role::canBeCreatedBy()`) — role lain gak bisa nambah role baru sama sekali, walau dia admin sekalipun.
5. **Role sistem** (`is_system=true`, 9 role bawaan: Owner, Atasan, Admin, NOC, Helpdesk, FOP, Teknisi, Sales, Region Admin) — kode (`code`) gak bisa diubah siapapun, walau nama/deskripsi boleh.
6. **Role terproteksi** (`config('rbac.protected_roles')` — cuma `owner`) — gak bisa dihapus siapapun, termasuk Owner sendiri.
7. Role gak bisa dihapus kalau masih dipakai user (guard count di `RolePermissionController::destroy`).

## 3. Permission — Generated, Bukan Manual

Permission **gak diketik satu-satu** di seeder. Sumber kebenaran: `config/rbac.php` → `allowed_actions`, map `{feature_code} => [action_code, ...]`. `PermissionGeneratorService::generate()` loop map ini, cocokkan ke `features`+`actions` yang udah ada di DB, bikin row `permissions` dengan `code = "{feature}.{action}"`.

**Implikasi:** nambah permission baru = edit `config/rbac.php` + pastikan Feature/Action-nya ada di DB, lalu jalankan generator — bukan insert manual ke tabel `permissions`.

Contoh kombinasi granular yang udah ada: `customers.detail.devices` punya action `view_sensitive`/`update_sensitive` — pola ini dipakai juga di `fop_tasks.update_sensitive` (kontrol siapa boleh ubah kategori & prioritas tiket FOP, lihat [docs/fop-task](../fop-task/README.md)).

### 3.1 Langkah Nambah Permission Baru (Fitur Existing) — contoh nyata: `customers.detail.devices.retrieve`

Studi kasus: fitur "Ambil Alat" di List Putus Langganan (`CustomerController::retrieveDevice()`) awalnya numpang di permission generik `customers.update` — gak granular, siapapun yang bisa edit data pelanggan otomatis bisa Ambil Alat juga, padahal itu 2 kewenangan beda (edit data vs aksi fisik di lapangan). Dipisah jadi permission sendiri (2026-07-20):

1. **Action baru (kalau action code-nya belum ada)** — tambah case di `App\Enums\ActionCode` (mis. `RETRIEVE = 'retrieve'`), lalu daftarkan di `database/seeders/ActionSeeder.php` (`Action::updateOrCreate(['code' => ...], ['name' => ..., 'description' => ...])` — idempotent, aman dijalanin ulang kapan aja, TIDAK menghapus action lain).
2. **Daftarkan action ke feature target** di `config/rbac.php` → `allowed_actions['customers.detail.devices']`, tambah `ActionCode::RETRIEVE->value` ke array-nya. Feature `customers.detail.devices` sendiri udah ada (gak perlu bikin Feature baru — cek dulu `database/seeders/FeatureSeeder.php`, cuma bikin Feature baru kalau fiturnya beneran belum terdaftar).
3. **Label tampilan (opsional tapi disarankan)** — tambah entry di `config/rbac.php` → `permission_name_overrides['customers.detail.devices.retrieve'] = 'Ambil Alat Pelanggan Putus Langganan'`, biar gak nongol sebagai label generik "Retrieve" di halaman matrix role.
4. **Generate permission row** — jalankan `php artisan db:seed --class=ActionSeeder` (kalau ada action baru) lalu `php artisan rbac:generate-permissions`. Dua-duanya **cuma nambah row baru** (`updateOrCreate`/skip-if-exists) — aman, gak nyentuh permission/action lain yang udah ada.
5. **Assign ke role** — ini satu-satunya langkah yang butuh hati-hati. `database/seeders/RolePermissionSeeder.php` daftarin permission per role dalam array PHP hardcoded, tapi eksekusinya `$role->permissions()->sync($permissionIds)` — **FULL SYNC, ngoverwrite semua permission role itu** ke persis isi array di kode, termasuk kalau ada perubahan manual lewat UI matrix role yang belum sempet disinkron balik ke seeder. **Jangan langsung `php artisan db:seed --class=RolePermissionSeeder`** di environment yang permission role-nya udah dikustom lewat UI — assign permission baru ke role tertentu secara **additive** aja:
   ```php
   $perm = Permission::where('code', 'customers.detail.devices.retrieve')->first();
   foreach (['admin', 'noc', 'fop', 'pop_admin'] as $code) {
       Role::where('code', $code)->first()?->permissions()->syncWithoutDetaching([$perm->id]);
   }
   ```
   Tetap update array di `RolePermissionSeeder.php` juga (biar seeder tetep jadi source-of-truth yang akurat buat environment baru/fresh install), tapi eksekusi assignment ke environment yang udah jalan pakai `syncWithoutDetaching` manual di atas, bukan re-run seeder penuh.
6. **Clear cache permission** — `app(EffectiveAccessService::class)->clearCache($user)` per user yang role-nya diubah (§4), atau tunggu TTL 1 jam abis sendiri.
7. **Pasang guard-nya** — route (`Route::middleware('permission:customers.detail.devices.retrieve')`), controller (`abort_unless(auth()->user()->hasPermission('customers.detail.devices.retrieve'), 403)`), dan view (`@if(auth()->user()->hasPermission('customers.detail.devices.retrieve'))`) — TIGA-tiganya, satu aja kelewat = ada celah (guard client-side doang, atau guard server doang tapi UI tetep nampilin tombol ke yang gak berhak).

Role yang di-assign buat `customers.detail.devices.retrieve`: `admin`, `noc`, `fop` (eksplisit) + `pop_admin` (otomatis lewat wildcard `customers.detail.*`, gak perlu eksplisit) + `owner` (bypass `*`, gak lewat DB). `teknisi`/`sales`/`atasan`/`helpdesk` sengaja TIDAK dapet — Ambil Alat itu keputusan admin/FOP/NOC, bukan kerjaan teknisi lapangan atau sales.

**Permission alur pengambilan modem (ADHOC-86/88, 2026-09-21) — SENGAJA tidak menambah feature/permission baru**, semuanya reuse yang sudah ada supaya tidak menambah baris di Role Matrix:

| Aksi | Route | Permission | Catatan |
|---|---|---|---|
| Tombol Ambil Alat (membuat task DEAC) | `customers.retrieve-device` | `customers.detail.devices.retrieve` | tidak berubah |
| Teknisi mengisi Laporan Ambil Alat | `tasks.device-retrieval.{report,store}` | policy `TaskPolicy::statusComplete` (anggota tim task) | sama seperti laporan Maintenance |
| Teknisi catat pembayaran pelanggan di lapangan (ADHOC-122) | `technician-payments.search`, `technician-payments.store` | `kolektor.pay` (matrix role `teknisi`) + gerbang `isTechnician()` di controller | dalam Region scope, tanpa assign; tidak masuk worklist kolektor; setor saldo lewat `kolektor.deposit`. Rancangan: `docs/plan/kolektor/rancangan-pembayaran-teknisi.md` |
| Terima Retur (konfirmasi gudang) | `warehouse.returns.*` | `warehouse_reassign.create` | satu payung dengan "Sudah Dicek" & Reassign (keputusan user 2026-09-19); scope Region lewat gudang tujuan |
| Terima modem dari pelanggan (tanpa task) | `warehouse.returns.from-customer.*` | `warehouse_reassign.create` | hanya pelanggan `terminated` dalam scope Region |
| Riwayat Pengambilan Alat | `warehouse.retrievals.index` | `warehouse.view` | view-only, scope Region gudang tujuan |
| Tab "Return dari Pelanggan" | `warehouse.custody.index` | `warehouse_custody.view` | tombol Terima hanya tampil untuk `warehouse_reassign.create` |
| Kartu riwayat di Detail Pelanggan | tab Perangkat | `customers.detail.devices.view` | |

Konsekuensinya: siapa pun yang boleh **Reassign** custody otomatis boleh **Terima Retur** dan **Terima modem dari pelanggan**. Kalau kelak perlu dipisah (mis. hanya staf yang menerima fisik), tambahkan feature baru lewat `features` × `actions` (langkah §3.1) — bukan hardcode role.

## 4. Precedence Cek Permission (`EffectiveAccessService::userCan()`)

Urutan match, berhenti di match pertama:

1. **Exact match** — `code` persis ada di daftar permission user.
2. **Global wildcard `*`** — khusus Owner (`getPermissions()` return `['*']` kalau `role->code === 'owner'`, gak query DB sama sekali).
3. **Feature wildcard** — user punya `customers.*` → lolos semua `customers.<apapun>`. Termasuk nested: `customers.import.*` meng-cover `customers.import.view`.
4. **Prefix match** — user punya permission apapun yang diawali `{code}.` — dipakai buat cek "apakah user punya akses ke fitur ini secara umum" tanpa action spesifik.

**Cache:** hasil `getPermissions()` disimpan 1 jam (`Cache::remember`, key `user.{id}.permissions`). Ubah permission role → wajib `EffectiveAccessService::clearCache($user)` per user (`RoleManagementService::syncPermissions()` udah handle ini otomatis tiap kali matrix disimpan).

## 5. Full-Access Bypass

- `User::hasFullAccess()` ≡ `hasPermission('*')` — cuma true untuk Owner.
- `CheckPermission` middleware cek bypass ini duluan sebelum evaluasi permission string apapun.
- `HasPopScope::scopeApplyUserScope()` juga bypass filter Region untuk role `owner` DAN `atasan` (Atasan dapat previlege lihat-semua-data walau bukan permission `*` penuh — dia masih bisa dibatasi permission fitur, cuma gak dibatasi Region).

## 6. Scope Region — 3 Tipe

| Tipe | Perilaku |
|------|----------|
| `all_pop` | Query gak difilter — user lihat semua Region. |
| `selected_pop` | Filter ke Region yang jadi target (`user_role_scope_targets`) **+ semua sub-Region di bawahnya** (resolve tree turun rekursif lewat `parent_id`). |
| `pop_tree` | Legacy — perilaku identik `selected_pop`, dipertahankan buat data lama yang belum di-migrasi, gak lagi jadi pilihan di form. |

**Kunci penting:** `getAllowedPopIds()` return array kosong `[]` untuk 2 kasus yang beda maknanya — (a) `ALL_POP` (memang gak perlu filter) dan (b) user yang belum punya scope sama sekali. `hasAllPopAccess()` dipakai buat membedakan keduanya secara eksplisit — jangan pernah infer "akses semua Region" dari `empty(getAllowedPopIds())` doang, karena kasus (b) harus deny-by-default bukan allow-all.

**Cache:** `scope_type` dan `allowed_pop_ids` di-cache 1 jam per user, key `user.{id}.scope_type` / `user.{id}.allowed_pop_ids`. Ubah scope user → wajib clear cache (ditangani `UserScopeManagementService`).

**1 role aktif per user:** `user_role_scopes` unique di (`user_id`, `role_id`) — desain saat ini user cuma punya 1 baris scope aktif (role utama dia), bukan multi-role bertumpuk.

## 7. Workflow Transition Permission

Selain permission fitur biasa, ada lapis khusus buat transisi status workflow pelanggan/task (`workflow_transition_permissions`: `from_status` → `to_status` → `permission_name`, di-assign ke Role lewat `role_workflow_transition`). Dipakai buat kontrol siapa yang boleh trigger transisi status tertentu (e.g. FOP approve survey → verifikasi lapangan) — independen dari CRUD permission biasa, karena satu Role bisa punya akses CRUD fitur tapi belum tentu berhak approve transisi status kritikal.

## 8. Hierarki Permission Pelanggan — Independent Feature Gating

### Konteks Permasalahan (2026-07-28)

Sebelumnya, semua akses customer-related di-gate oleh **satu** permission `customers.view` yang bundel:
- List Data Pelanggan biasa (`/customers`)
- List Pelanggan Putus (`/customers?status_group=terminated`)
- List Pelanggan Gagal (`/customers?status_group=failed`)
- Detail Pelanggan (`/customers/{id}`)
- Queue tab Perangkat & Pemasangan (teknisi fieldwork, `/customers/{id}/perangkat-pemasangan` — halaman BARU)

**Masalah:** hardcoded seeder + query-param filtering (`status_group`) → permission gak bisa di-toggle independen lewat Role Matrix UI. Misal: "Cabut akses `customers.view` dari teknisi (gak boleh liat List/Detail)" → secara tidak sengaja cabut Queue Perangkat & Pemasangan juga (teknisi genuinely butuh buat fieldwork).

### Solusi: 4 Permission Independen (2026-07-28)

| Permission | Halaman | Route | Pemegang utama |
|------------|---------|-------|-----------------|
| `customers.view` | List Data Pelanggan (Aktif/Isolir/Semua) | `/customers` | Admin, NOC, Helpdesk, FOP, Sales, Region Admin — **BUKAN Teknisi** |
| `customers.detail.view` | Detail Pelanggan (tab Identitas/Alamat/Paket/Billing/Dokumen/Riwayat) | `/customers/{id}` | Admin, NOC, FOP, Region Admin, Atasan — **BUKAN Teknisi** |
| `customers.terminated.view` | List Pelanggan Putus | `/customers/terminated` | Admin, NOC, FOP, Region Admin, Atasan (same scope as `customers.view`) |
| `customers.failed.view` | List Pelanggan Gagal | `/customers/failed` | Admin, NOC, FOP, Region Admin, Atasan (same scope as `customers.view`) |

**Teknisi akses fieldwork via permission berbeda** — lihat tabel berikutnya.

### Permission Fieldwork — Tab Perangkat & Pemasangan

Halaman **baru** `/customers/{id}/perangkat-pemasangan` (controller `CustomerFieldworkController`, view `customers.fieldwork`) — reuse tab `_device` & `_installation` dari halaman Detail, tapi tanpa perlu `customers.detail.view`. Permission:

- Route: `permission:customers.detail.devices.view|customers.detail.installation.view` (middleware `OR` logic)
- Teknisi sudah punya `customers.detail.devices.*` + `customers.detail.installation.*` → otomatis bisa akses halaman fieldwork tanpa perlu `customers.detail.view`
- Detail Pelanggan (`customers.detail.view`) **sengaja diblok** buat Teknisi — mereka gak boleh liat data identitas/billing/dokumen pelanggan, cuma data perangkat & pemasangan

**Kenapa split:** teknisi lapangan genuine butuh isi data teknis Perangkat & Pemasangan di halaman, tapi permission-nya bukan "Detail Pelanggan" umum — itu kewenangan admin/noc/fop saja. Fieldwork page `customers.fieldwork` load **3 relasi doang** (`customerDevice`, `customerTechnicalDetail`, `installations.technician`) vs customers.show yang load 17 relasi (`city`, `district`, `village`, `packages`, `services`, `pop`, `creator`, dll) — lebih ringan, scope terbatas, sesuai kebutuhan teknisi.

### Alur Nambah Permission Customer Baru

Misal nambah permission `customers.detail.sensitive_info.view` (buat admin lihat data sensitif pelanggan):

1. **Pastikan Feature/Action ada di DB** — cek `database/seeders/FeatureSeeder.php` (Feature parent `customers` sudah ada, no-op), `ActionSeeder.php` (Action `VIEW` sudah ada, no-op).
2. Atau **create Sub-Feature baru** kalau fitur itu belum ada — contoh: sub-feature `customers.detail.sensitive_info` under parent `customers`, daftarkan di `FeatureSeeder::run()`.
3. **Daftarkan action ke config** — `config/rbac.php`:
   ```php
   'allowed_actions' => [
       // ... existing ...
       'customers.detail.sensitive_info' => [ActionCode::VIEW->value],
   ],
   'permission_name_overrides' => [
       'customers.detail.sensitive_info.view' => 'Lihat Data Sensitif Pelanggan',
   ],
   ```
4. **Generate permission** — `php artisan rbac:generate-permissions`.
5. **Assign ke role** — (optional di seeder, atau assign manual di UI Matrix), contoh add ke `admin`/`noc`/`pop_admin` di `RolePermissionSeeder::permissionsByRole['admin']`.
6. **Guard di controller/route/view** — `Route::middleware('permission:customers.detail.sensitive_info.view')`, `abort_unless(...hasPermission(...))`, `@if(auth()->user()->hasPermission(...))`.

Setiap feature customer kini permission-nya **independent** — gak perlu hardcode redirect/filter di seeder level, bukan bundel satu string generik.

## 9. Skip Survey saat Registrasi — Permission Sempit di Dalam Satu Form (2026-08-21)

Beda dari 4 permission di §8 (masing-masing = satu halaman), `customers.registration.skip_survey` menggerbangi satu **kemampuan** di dalam form Registrasi Pelanggan (`customers.create`/`customers.store`) — bukan halaman terpisah.

| Permission | Kemampuan | Pemegang default |
|------------|-----------|-------------------|
| `customers.registration.skip_survey` | Lewati tahap survey lapangan saat registrasi — input data survey (ODP terdekat, estimasi kabel, tingkat kesulitan, foto rumah, foto ODP) + titik koordinat langsung di form, pelanggan lompat ke `waiting_acc` | Sales (lewat `RolePermissionSeeder`) |

**Kenapa permission sendiri, bukan numpang `customers.create`:** siapa pun yang boleh registrasi pelanggan otomatis boleh lewat tahap survey kalau ini numpang `customers.create` — padahal "boleh daftar pelanggan" dan "boleh nge-skip verifikasi lapangan (titik koordinat + kondisi lokasi)" itu dua wewenang beda tingkat risiko. Pola sama dengan `customers.detail.devices.retrieve` (§ Larangan Keras 1 di `config/rbac.php`).

**Gerbang dua lapis** (bukan cuma UI hide):
1. `@can('customers.registration.skip_survey')` di `customers/create.blade.php` — sembunyikan checkbox & field data survey buat yang gak punya izin.
2. `CustomerRegistrationRequest::authorize()` — nolak (403) kalau `skip_survey=1` dikirim tapi actor gak punya permission. Sengaja bukan `required_if` yang dilepas diam-diam: client yang maksa kirim `skip_survey=1` tanpa hak dapat error otorisasi yang jelas, bukan tetap lolos dengan validasi field survey yang membingungkan.

**Feature/Action baru yang ditambahkan** (ikuti alur §8 "Nambah Permission Customer Baru"):
- Sub-feature `customers.registration` (parent `customers`) — `FeatureSeeder`.
- Action baru `ActionCode::SKIP_SURVEY` (`skip_survey`) — action generik (`VIEW`/`CREATE`/`UPDATE`) gak cukup mendeskripsikan "melewati satu tahap workflow", jadi action sendiri kayak `PAY`/`DEPOSIT`/`VISIT` milik modul Kolektor.
- `config/rbac.php` → `allowed_actions['customers.registration'] = [ActionCode::SKIP_SURVEY->value]` + `permission_name_overrides`.
- `RolePermissionSeeder::permissionsByRole['sales']` → tambah `customers.registration.skip_survey`.

Detail alur bisnisnya (kenapa `waiting_acc` langsung, kenapa gak ada Task/FopTask SURVEY): `docs/customer-lifecycle/business-logic.md` § Skip Survey.

## 10. Audit

Semua perubahan RBAC diaudit:
- `Role`, `Permission`, `Feature`, `Action` — trait `RecordsAuditLogs`, event `created`/`updated`/`deleted`.
- `UserRoleScope` — sama, full CRUD audit (perubahan scope Region user tercatat).
- Sync permission matrix role — audit custom di `RoleManagementService::syncPermissions()`, module `Role Management`, action `sync_permissions`, simpan old vs new permission ID array.
