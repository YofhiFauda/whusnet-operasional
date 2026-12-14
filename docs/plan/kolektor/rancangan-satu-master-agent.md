# Rancangan — Satu Master Agent (Agent Penagih jadi satu-satunya identitas agent)

Tanggal: 2026-12-12 · Status: **menunggu persetujuan user** · Lanjutan dari `rancangan-agent-penagih.md` (ADHOC-355)

## 1. Kondisi sekarang

Satu orang agent punya **dua data**:

| Data | Tempat | Dibuat oleh | Dipakai untuk |
|---|---|---|---|
| Master Agent | tabel `agents` (`code`, `name`, `phone`, `is_active`), menu Busdev `/business-development/agents` | Business Development (`agents.create/update`) | referral: `customers.agent_id` → `agents.id` |
| Agent Penagih | `users` role `agent`, wajib `parent_collector_id` | Admin lewat form Users | penagihan: `customers.collecting_agent_id` → `users.id` |

Keduanya disambung manual 1:1 lewat `agents.user_id`, yang diisi lewat dropdown "master referral" di form Users (`UserController::validateAgentFields/agentFormOptions/linkReferralAgent`).

Kolom referral `customers.agent_id` dibaca di:
- form daftar pelanggan (`CustomerRegistrationService:81,105-112`, `CustomerRegistrationRequest:134`, `customers/create.blade.php:565`)
- form Edit (`CustomerController:785,985,1048-1055`, `customers/edit.blade.php:621`)
- Detail pelanggan (`customers/show.blade.php:660`, fallback `agent_code` legacy)
- dashboard "pelanggan per agen" (`DashboardModuleStatsService:347`)
- laporan CS kolom sumber (`CsReportService:403`)

## 2. Akar masalah

Master Agent lahir 2026-09-12, saat agent **tidak punya akun login**. Pada 2026-12-07 agent penagih ditambahkan dengan akun sendiri. Keputusan U1 waktu itu mempertahankan dua data dan menautkannya. Akibatnya satu orang diinput dua kali (Busdev + admin), lalu harus ditautkan manual. Tautan bisa lupa diisi, dan nama/HP bisa beda di kedua tempat.

## 3. Maksud user (2026-12-12)

> Sebelum ada agent penagih, agent hanya diregistrasi Busdev lewat Master Agent. Lalu dibuat Agent Penagih untuk membantu kolektor dan admin. Maka Busdev tetap bisa menginput (pelanggan) untuk agent tersebut, dengan user Agent Penagih, bukan lagi dari Busdev.

Keputusan ini **menggantikan U1** di `rancangan-agent-penagih.md`.

- **Tujuan:** akun Agent Penagih jadi satu-satunya identitas agent. Busdev tetap mendaftarkan pelanggan atas nama agent, dengan memilih akun agent penagih. Busdev bisa melihat daftar agent (baca-saja).
- **Bukan tujuan:** mengubah alur penagihan, setoran, atau hirarki kolektor (ADHOC-355 tetap). Mengubah referral Sales (`sales_user_id`).
- **Anti-tujuan:** referral pelanggan lama hilang diam-diam. Busdev bisa membuat atau mengubah agent lagi lewat jalan lain.

## 4. Pendekatan

| | Pendekatan | Trade-off | Keputusan |
|---|---|---|---|
| A | Referral menunjuk akun user agent (`customers.referral_agent_user_id` → `users`), data lama dipindah lewat `agents.user_id`, Master Agent dipensiunkan | satu sumber data. Perubahan paling banyak + migrasi data | **dipilih user** |
| B | `agents` tetap, baris dibuat otomatis saat akun agent dibuat | perubahan kecil, tapi dua data per orang tetap ada | ditolak: akar masalah tidak hilang |
| C | Menu Master Agent jadi daftar baca-saja agent penagih | tambahan untuk A | **dipilih user**, digabung dengan A |

## 5. Rancangan

### 5.1 Skema
- Kolom baru `customers.referral_agent_user_id` FK `users`, nullable, `nullOnDelete`, index. *(Keputusan Claude:* tidak memakai ulang `agent_id` karena kolom itu FK ke `agents`. Mengganti arti kolom yang sama rawan salah baca. Nama `collecting_agent_id` vs `referral_agent_user_id` memisahkan dua fakta: siapa yang mereferensikan, siapa yang menagih.)
- Relasi `Customer::referralAgent()` → `User`. `Customer::agent()` (ke tabel `agents`) dihapus setelah semua pembaca pindah.
- Kolom legacy `agent_code` (varchar) **tetap** sebagai fallback tampilan, sama seperti sekarang.

### 5.2 Migrasi data (dua langkah, terpisah)
1. **Migrasi pindah** (rilis ini):
   - Untuk tiap pelanggan dengan `agent_id` terisi: `referral_agent_user_id = agents.user_id`.
   - Kalau ada pelanggan yang `agent_id`-nya menunjuk master **tanpa** `user_id`, migrasi **gagal** dengan daftar kode agent + jumlah pelanggannya. Admin membuat atau menautkan akun dulu (form Users lama masih ada sebelum rilis ini), lalu migrasi diulang. Tidak ada referral yang dibuang.
   - Sebelum deploy ke prod, perintah cek baca-saja (artisan) menampilkan daftar yang sama, supaya kegagalan tidak baru ketahuan saat `migrate`.
2. **Migrasi buang** (rilis berikutnya, sesudah prod diverifikasi): drop `customers.agent_id` + tabel `agents`. *(Keputusan Claude:* dipisah karena ini destruktif. Selama satu rilis data lama masih bisa dicek ulang.)

### 5.3 Pendaftaran & Edit pelanggan
- Dropdown "Agent" berisi user role `agent` berstatus aktif, label `Nama — Kolektor: {induk}`. Gerbangnya tetap `agents.view` (pemegang permission sama dengan sekarang).
- Validasi: `referral_agent_user_id` harus user role `agent` (aturan `exists` + cek role), bukan sekadar `exists:users`.
- Aktor tanpa `agents.view` → nilai dipaksa `null` (anti-spoofing komisi, sama dengan sekarang).
- *(Keputusan Claude:* dropdown tidak difilter Region pelanggan. Master Agent lama juga tanpa Region, dan referral tidak memberi akses data ke agent. Kalau ternyata harus per Region, tinggal tambah filter.)*

### 5.4 Form Users
Dropdown "tautkan master referral" + `validateAgentFields` bagian referral + `linkReferralAgent()` + `agentFormOptions()` bagian referral dihapus. Kolektor induk tetap.

### 5.5 Menu Master Agent → daftar baca-saja (C)
- Rute `/business-development/agents` (index) tetap, permission `agents.view`. Rute create/store/edit/update/toggle + view `create/edit/_form` dihapus.
- Isi: user role `agent` — nama, HP, kolektor induk, Region, status, **jumlah pelanggan referral**, **jumlah pelanggan yang ditagih**. Cari nama/HP. Paginasi 15.
- Region scope *(keputusan Claude, aturan RBAC "query pelanggan wajib scope")*: pakai `EffectiveAccessService`. `hasAllPopAccess()` → semua agent. Selain itu → hanya agent yang Region scope-nya beririsan dengan Region pengguna. Hitungan pelanggan juga dibatasi Region pengguna. Busdev bawaan `all_pop`, jadi tidak terdampak.
- Teks bantuan: "Agent dibuat admin di menu Users (role Agent)". Tidak ada tombol tambah/ubah.
- Permission `agents.create` & `agents.update` dihapus dari `config/rbac.php`, `RolePermissionSeeder`, label Role Matrix. Baris permission + pivot di DB dibersihkan lewat migrasi. Label fitur jadi "Daftar Agent", deskripsi Role Matrix diperbarui.

### 5.6 Pembaca lain
- Dashboard per agen: join `users` lewat `referral_agent_user_id`, label "Tanpa Agen" tetap.
- Laporan CS sumber: `salesUser?->name ?? referralAgent?->name ?? CS`.
- Detail pelanggan: `referralAgent?->name ?? agent_code ?? '-'`.
- Seeder `BusinessDevelopmentSeeder` & `DummyScaleSeeder`: buat akun agent (dengan kolektor induk) sebagai pengganti master agent contoh.

### 5.7 Test (nama sesuai gejala)
- `ReferralAgentMemilihAkunAgentPenagihTest` — dropdown daftar berisi user agent aktif; simpan → `referral_agent_user_id`; user non-agent ditolak; aktor tanpa `agents.view` → null.
- `MigrasiReferralAgentKeAkunPenagihTest` — tertaut → pindah; ada master tanpa akun → migrasi gagal dengan daftar.
- `DaftarAgentBusdevBacaSajaTest` — index tampil user agent + hitungan; rute create/update sudah tidak ada (404); Busdev tidak bisa menulis.
- Test lama yang disesuaikan: `CustomerReferralFkTest`, `MasterAgentMenampilkanAkunPenagihTest`, `AgentAkunDanIndukKolektorTest` (bagian tautan referral), `BusinessDevelopmentSeederTest`, `DashboardModuleCoverageTest`, `DummyScaleSeederTest`, `RoleMatrixBusinessDevelopmentCategoryTest`, `SidebarBusinessDevelopmentGroupTest`.

### 5.8 Dokumen
Update `docs/business-development/` (README, business-logic, user-flow), catatan U1 di `rancangan-agent-penagih.md` → "digantikan rancangan-satu-master-agent.md", `docs/TASKS.md`.

## 6. Diserahkan ke pembangun
Urutan file, nama migrasi, bentuk persis perintah cek pra-deploy, query hitungan di daftar baca-saja (hindari N+1: `withCount`).

## 7. Langkah prod (draf)
1. Jalankan perintah cek → tautkan atau buat akun untuk master tanpa akun.
2. `migrate` (pindah data + bersihkan permission `agents.create/update`).
3. `EffectiveAccessService::clearCache()` + build aset.
4. Rilis berikutnya: migrasi buang `agents`.
