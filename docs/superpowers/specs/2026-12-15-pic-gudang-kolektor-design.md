# Rancangan: Role Gabungan "PIC Gudang + Kolektor" (ADHOC-386)

Tanggal: 2026-12-15 · Status: rancangan, belum dikoding

## 1. Kondisi sekarang

Kebutuhan nyata: di satu Region ada **satu orang** yang (a) teknisi lapangan dan PIC gudang Region-nya, dan (b) **kolektor penuh**: punya pelanggan tugasan tetap (`customers.collector_id`), Worklist, kwitansi, setoran, bisa punya agent anak. PIC gudang lain **tidak** boleh ikut dapat fungsi kolektor.

Sistem belum bisa menampung orang ini:

1. **Satu user = satu role** (`users.role_id`). Orang ini ber-role `pic_gudang`; dia tidak bisa sekaligus ber-role `kolektor`.
2. **Identitas kolektor = literal kode role `'kolektor'`** yang ditulis di ±54 tempat (controller, service, view, middleware), contoh:
   - dropdown penugasan kolektor: `UserController:443`, `CustomerController:2011`, `PaymentController:555`, `CollectorWorksheetController:113`, `RendersCustomerList:410`, `InvoiceController:389`, `PaymentReportController:66`, `CollectorPaymentReportController:122`;
   - gerbang `hasRole('kolektor')`: `CollectorDepositController:124`, `PaymentReceiptController:59,168`, `PaymentBatchController:48`, `CollectorWorksheetController:789`, `AgentWorksheetController:48,182,208,279`, `AgentAssignmentService:151`, `UserController:315,427`, `PaymentController:627`, `AppServiceProvider:524`, `layouts/app.blade.php:725`;
   - `User::isFieldCollector()` = `hasRole(['kolektor','agent'])`.
   Catatan: sebagian literal `'kolektor'` adalah **kode feature/permission** (`kolektor.pay`, `roles/matrix.blade.php`, `CustomerListColumns`, `DashboardController:1057`, `routes/api.php` prefix, `StaffPortalTokenService::PURPOSE_KOLEKTOR`, enum `CollectorRole`/`PaymentMethod`) — itu **bukan** identitas role dan tidak diubah.
3. **Identitas PIC gudang = literal `'pic_gudang'`** di ±12 tempat (`WarehousePicGudangController:41,73`, `AuthorizesWarehousePop:86`, `BranchInventorySaleController:275`, `InventoryAdjustmentService:94,601`, `InventoryIssueService:329,335`, `InventoryReassignService:851`, `StockRequestService:45`, `WarehouseTransferActionQueue:34`, `warehouse/issues/create.blade.php:148`, `users/_form.blade.php:390`). Role baru tidak otomatis dianggap PIC.
4. **Dua jalur bayar yang saling meniadakan** (rancangan-pembayaran-teknisi.md, ADHOC-122):
   - jalur **kolektor**: hanya pelanggan tugasan, lewat Worklist, snapshot `payments.collected_by_role = kolektor`;
   - jalur **teknisi**: semua pelanggan dalam Region scope, tanpa penugasan, snapshot `teknisi`.
   Jalur dipilih dari role: `QrScanController::finalizeKolektor` (kolektor menang), `CollectorWorklistController:50` (teknisi dilempar ke `technician-payments.index`), `PortalStaffTeknisiController:122` (tolak yang ber-role kolektor), `CollectorPaymentService:539` (label notifikasi), `CollectorDepositController:47,54,74,278`, `CollectorWorksheetController:337`, `PaymentBatchController:36`, `TechnicianPaymentController`. Semua memakai `isTechnician()` — role gabungan yang masuk `TECHNICIAN_CODES` akan **salah diarahkan ke jalur teknisi**.

## 2. Akar masalah

Identitas fungsi (kolektor, PIC gudang) diturunkan dari **kode role tunggal yang di-hardcode**, bukan dari daftar kode yang terpusat. Preseden penyelesaian sudah ada: `Role::TECHNICIAN_CODES` (ADHOC-120) untuk teknisi. Kolektor dan PIC gudang belum punya padanannya, dan tidak ada aturan prioritas jalur bayar untuk user yang teknisi sekaligus kolektor.

## 3. Tujuan / bukan tujuan / anti-tujuan

**Tujuan**
- Role global baru `pic_gudang_kolektor` ("PIC Gudang + Kolektor") yang sekaligus: teknisi lapangan (task, custody barang), PIC gudang (tunduk `warehouse_pop_pics`), dan kolektor penuh.
- Orang ber-role ini **murni kolektor dalam urusan bayar**: hanya pelanggan tugasan. Pelanggan Region-nya yang tidak ditugaskan ke dia → ditolak (keputusan user, opsi 1).
- Izin tetap diatur di Role Matrix.
- Ganti role dari/ke kolektor tidak meninggalkan uang atau pelanggan terlantar (§5.5), termasuk menutup celah lama untuk `kolektor`/`agent` biasa.

**Bukan tujuan**
- Multi-role per user (tabel `user_roles`).
- Flag per-user "boleh menagih".
- Mengubah snapshot `collected_by_role` pembayaran lama (tetap `teknisi` walau orangnya kini kolektor).
- Mengganti kode feature `kolektor.*`.

**Anti-tujuan (gagal walau "jalan")**
- PIC gudang lain ikut mendapat akses kolektor.
- Orang ini punya dua jenis catatan bayar (sebagian `teknisi`, sebagian `kolektor`) atau dua saldo setoran.
- Role per Region (`pic_gudang_kolektor_jetis`).
- Dia hilang dari dropdown task teknisi / issue / custody gudang.

## 4. Pendekatan yang ditimbang

| | Cara | Trade-off | Keputusan |
|---|---|---|---|
| **A** | Role gabungan global + daftar kode terpusat (`COLLECTOR_CODES`, `PIC_GUDANG_CODES`) | Aman terhadap aturan RBAC, ikut preseden `TECHNICIAN_CODES`. Risiko jumlah role bertambah kalau kombinasi lain muncul | **Dipilih user** |
| B | Multi-role per user | Paling benar konsep, tapi bongkar pondasi RBAC di prod (cache, `role_id`, semua `hasRole`, form User) | Ditolak — terlalu besar untuk satu kasus |
| C | Ganti role ke `kolektor`, izinkan kolektor jadi PIC | Dia keluar dari daftar teknisi (task, custody) padahal masih lapangan | Dibuang |

Aturan jalur bayar: opsi **(1) hanya pelanggan tugasan** dipilih user; opsi (2) "pelanggan tugasan lewat kolektor + lainnya lewat teknisi" ditolak (dua catatan, setoran rumit).

## 5. Rancangan

### 5.1 Sumber identitas terpusat (`app/Models/Role.php`, `app/Models/User.php`)

```php
// Role
public const TECHNICIAN_CODES = ['teknisi', 'pic_gudang', 'pic_gudang_kolektor'];
public const COLLECTOR_CODES  = ['kolektor', 'pic_gudang_kolektor'];
public const PIC_GUDANG_CODES = ['pic_gudang', 'pic_gudang_kolektor'];
public function isCollectorRole(): bool;
public function isPicGudangRole(): bool;

// User
public function isCollector(): bool;            // hasRole(Role::COLLECTOR_CODES)
public function isPicGudangRole(): bool;        // hasRole(Role::PIC_GUDANG_CODES)
public function isTechnicianPayer(): bool;      // isTechnician() && ! isCollector()
public function scopeCollectors(Builder $q);    // whereHas role code in COLLECTOR_CODES
// isFieldCollector() = isCollector() || hasRole('agent')
```

Komentar di konstanta wajib menyatakan: satu-satunya sumber "role ini kolektor/PIC?", jangan tulis literal baru.

### 5.2 Aturan prioritas

- **Konteks lapangan/gudang** (dropdown task, workload, issue, reassign, scan, custody): pakai `isTechnician()` / `technicians()` — role gabungan **ikut**.
- **Konteks bayar/setoran**: **kolektor menang.** Semua gerbang jalur teknisi memakai `isTechnicianPayer()`, bukan `isTechnician()`:
  `TechnicianPaymentController`, `PaymentBatchController:36`, `PortalStaffTeknisiController:68,122`, `QrScanController:248` (`canTeknisiRole`), `CollectorWorklistController:50` (role gabungan **tidak** dilempar ke halaman teknisi), `CollectorPaymentService:539`, `CollectorDepositController:47,54,74,278`, `CollectorWorksheetController:337`.
  Akibatnya role gabungan: Worklist = pelanggan tugasan saja; QR pelanggan non-tugasan → tidak eligible bayar; snapshot `collected_by_role = kolektor`; setoran & worksheet admin lewat halaman kolektor.
- **Worksheet Admin** *(keputusan Claude)*: role gabungan hanya tampil di daftar **Kolektor**; dikeluarkan dari daftar Kas/Teknisi (`CollectorWorksheetController` index, `showTechnician`, `storeForTechnician`, `CollectorDepositController::backToWorksheet()`) dengan `isTechnicianPayer()` — supaya orang yang sama tidak muncul dua kali dan saldonya tidak terhitung ganda di total kas.
- **Konteks gudang PIC**: semua `role?->code === 'pic_gudang'` → `isPicGudangRole()`; penunjukan tetap lewat `warehouse_pop_pics` (validasi scope dua arah tidak berubah).

### 5.3 Penggantian literal

- `hasRole('kolektor')` → `isCollector()`; `where('code','kolektor')` / `orWhere('name','kolektor')` → `User::collectors()`.
- `role?->code === 'pic_gudang'` / `where('code','pic_gudang')` → `isPicGudangRole()` / `whereIn('code', Role::PIC_GUDANG_CODES)`.
- Literal yang merupakan kode feature/permission/purpose/enum **dibiarkan** (lihat §1 butir 2).
- Blade (`layouts/app.blade.php`, `partials/collector-realtime.blade.php`, `payments/*`, `agent-worksheet/*`, `collector-worklist/index`, `reports/payments/index`): ganti hanya yang memeriksa role user.

### 5.4 Role & izin

- `RoleSeeder`: role `pic_gudang_kolektor`, nama tampil "PIC Gudang + Kolektor", `is_system=true`.
- `RolePermissionSeeder` *(keputusan Claude)*: izin awal = gabungan izin `pic_gudang` ∪ `kolektor`, tanpa pengurangan — jalur teknisi & kolektor memakai izin yang sama (`kolektor.pay`, `kolektor.deposit`, `kolektor.qr.pay`), jadi pemisahan jalur ditegakkan di kode (§5.2), bukan di izin. Bagian "tugas teknisi" role gabungan **ikut** test sinkron yang sudah menjaga `pic_gudang` = `teknisi`. Setelah itu diatur Owner di Role Matrix.
- Migration idempoten untuk prod (pola `2026_12_09_100000_add_agent_worksheet_permissions_and_role.php`): buat role kalau belum ada + salin izin gabungan saat migrasi; bersihkan cache izin.
- `users/_form.blade.php` peta scope: `'pic_gudang_kolektor': ['all_pop', 'selected_pop']` — sama dengan `pic_gudang` (keputusan user 2026-12-15: kasus pertama scope-nya terbatas 1 Region, tapi di Region lain bisa ada orang serupa dengan scope lebih luas). Region tempat dia PIC tetap ditentukan `warehouse_pop_pics`; pelanggan yang dia tagih ditentukan penugasan (`collector_id`), bukan scope.

### 5.5 Pergantian role & saldo berjalan

**Fakta kode:** saldo Belum Disetor dihitung dari `payments.collected_by` (`CollectorBalanceService::unsettledPaymentsQuery`) — **tidak** bergantung role atau `collected_by_role`. Setoran (`collector_deposits.collector_id`) juga terikat user, bukan role.

**Masuk ke kolektor** (mis. `pic_gudang` → `pic_gudang_kolektor`) — keputusan user opsi (b): **diizinkan walau masih ada saldo/setoran tertunda.**
- Tidak ada migrasi data. Pembayaran lama tetap ber-snapshot `teknisi`; otomatis terhitung di saldo Worksheet Kolektor dia dan ikut setoran kolektor berikutnya.
- Setoran lama yang masih `menunggu_verifikasi` tetap bisa diverifikasi; `CollectorDepositController::backToWorksheet()` mengarahkan ke Worksheet Kolektor (pakai `isCollector()` lebih dulu, bukan `isTechnician()`).
- `CollectorBalanceService::technicianSettlementStatus()` (peringatan "belum setor" 23:59 khusus teknisi) memakai daftar teknisi-pembayar (`isTechnicianPayer`), jadi dia keluar dari peringatan teknisi dan saldonya tidak terhitung dua kali.
- `warehouse_pop_pics` tidak disentuh (tetap sah lewat `PIC_GUDANG_CODES`).
- Test: saldo dari pembayaran jalur teknisi sebelum ganti role tampil di Worksheet Kolektor, bisa disetor lewat jalur kolektor, snapshot lama tetap `teknisi`.

**Keluar dari penagih** (role lama ∈ `COLLECTOR_CODES` atau `agent`, role baru bukan role penagih yang sama jenisnya) — menutup celah lama (keputusan user: diperbaiki di task ini, berlaku juga untuk `kolektor` & `agent` biasa). Validasi di `UserController::update` (dan service bila ada jalur ganti role lain), ditolak bila:
1. masih ada pelanggan tugasan (`customers.collector_id` untuk kolektor, `collecting_agent_id` untuk agent) → "reassign dulu lewat Atur Kolektor";
2. kolektor masih membawahi agent aktif → "pindahkan induk agent dulu";
3. **role baru bukan penagih dan bukan teknisi** (tidak ada halaman yang menampilkan saldonya) **dan** masih ada saldo Belum Disetor, setoran `menunggu_verifikasi`, atau setoran `selisih` terbuka → "setor & selesaikan dulu".
   Kalau role baru teknisi (mis. `pic_gudang_kolektor` → `pic_gudang`), saldo boleh ikut pindah ke Worksheet Teknisi — simetris dengan arah masuk.
- Guard status nonaktif yang sudah ada (`UserController:315,328`) diganti memakai `isCollector()` / `isFieldCollector()`.
- Test regresi diberi nama gejala, mis. `GantiRoleKolektorPelangganYatimTest`, `GantiRoleKolektorAgentTanpaIndukTest`, `GantiRolePenagihSaldoTerlantarTest`, ditulis merah dulu di kode lama.

### 5.6 Penjaga regresi

Test penjaga (mis. `RoleIdentitasTidakHardcodeTest`): memindai `app/` dan `resources/views/` dan gagal bila menemukan perbandingan **identitas role** literal `'kolektor'` atau `'pic_gudang'` (`hasRole('kolektor')`, `where('code', 'kolektor')`, `code === 'pic_gudang'`, dst.) di luar `Role.php` — pola sama dengan `PostTargetRenderedServerSideTest`.

## 6. Test (dibuat merah dulu di kode lama)

- `PicGudangKolektorMunculDiDropdownKolektorTest` — user role gabungan muncul di dropdown penugasan kolektor (Edit pelanggan, Worksheet Kolektor, filter laporan).
- `PicGudangKolektorTetapTeknisiTest` — muncul di dropdown assign task FOP & issue/reassign gudang.
- `PicGudangKolektorWorklistBukanHalamanTeknisiTest` — `/collector-worklist` tidak redirect ke halaman teknisi; isinya hanya pelanggan tugasan.
- `PicGudangKolektorTolakPelangganBukanTugasanTest` — QR & portal staf teknisi menolak pelanggan Region-nya yang bukan tugasan; jalur teknisi (`PaymentBatchController`, `TechnicianPaymentController`) menolak dia.
- `PicGudangKolektorSnapshotKolektorTest` — pembayaran tercatat `collected_by_role = kolektor`; setoran lewat jalur kolektor.
- `PicGudangKolektorAturanPicGudangTest` — batas PIC (issue hanya dari Region penunjukan, adjustment, stock request) berlaku sama seperti `pic_gudang`.
- `PicGudangBiasaTanpaAksesKolektorTest` — `pic_gudang` biasa tetap tidak bisa Worklist/kwitansi/setoran kolektor.
- Test penjaga §5.6.
- Jalankan juga file test kolektor/teknisi/gudang yang menyentuh berkas yang diubah (bukan full suite).

## 7. Diserahkan ke pelaksana

- Daftar final berkas per literal (cek ulang dengan grep; angka ±54/±12 perkiraan).
- Nama persis permission jalur teknisi yang perlu dikurangi di §5.4.
- Apakah `CollectorPaymentReportController:122` (kolektor + agent + teknisi) perlu penyesuaian label untuk role gabungan (seharusnya ikut label snapshot).
- Update dokumen: `docs/rbac/`, `docs/kolektor/`, `docs/plan/warehouse/rancangan-teknisi-pic-gudang-cabang.md` (catatan role gabungan), `docs/TASKS.md` (ADHOC-386).
