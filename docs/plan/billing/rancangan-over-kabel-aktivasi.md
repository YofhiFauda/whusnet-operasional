# Rancangan Over Kabel Saat Aktivasi (ADHOC-334)

Status: **DIKERJAKAN LOKAL, BELUM COMMIT** (2026-11-28) — lihat §4a

## 1. Diagnosa awal — kondisi sekarang

### 1.1 Alur yang sudah ada
1. **Survey** mencatat `customer_surveys.cable_estimation_meter` dan baris material estimasi
   (`task_materials`, `kind = estimasi`, kategori `kabel_dropcore`).
2. **Laporan Pemasangan** (`CustomerInstallationController::storePemasangan()`) — teknisi memilih
   satu roll kabel (`customer_installations.selected_inventory_roll_id`) dan mengisi meter terpakai
   (`customer_installations.roll_meters_used`). Ini masih draft pointer.
3. **Speedtest / selesai pasang** (`storeSpeedtest()`) — meter roll dipotong beneran lewat
   `InventoryService::consumeFromRoll()`, yang juga menulis `task_materials` `kind = terpakai`.
4. **Verifikasi Admin** (`resources/views/verifications/admin.blade.php`) menampilkan:
   - tabel "Material — Estimasi vs Terpakai" (`TaskMaterialService::varianceForCustomer()`),
     selisih = terpakai − estimasi survey;
   - field **KABEL TAMBAHAN (Rp)** `extra_cable_fee`, default 0, diketik manual.
5. `CustomerVerificationController` memvalidasi `extra_cable_fee` (`numeric|min:0`), lalu
   `InitialInvoiceService::calculate()` + `lineSpecs()` menulisnya sebagai baris tagihan aktivasi
   `jasa_perbaikan / tambah_kabel` ("Tambahan kabel saat pemasangan").

### 1.2 Akar masalah
- **Tidak ada patokan over kabel.** Satu-satunya pembanding yang tampil adalah estimasi survey,
  padahal estimasi itu cuma perkiraan surveyor dan tidak bisa jadi acuan tagihan (penegasan user
  2026-11-28).
- **Tidak ada jatah kabel gratis dan tarif per meter** di sistem. Paket internet tidak punya kolom
  jatah; sub kategori `tambah_kabel` cuma punya `default_amount` (nominal rata, isinya `null`), dan
  sub kategori pendapatan juga belum punya halaman kelola.
- Akibatnya admin harus menghitung sendiri (meter terpakai − jatah × tarif) di luar sistem, dan
  tagihan tidak menyimpan dasar hitungannya, jadi tidak bisa diaudit kenapa nominalnya segitu.

## 2. Keputusan user (2026-11-28)
| # | Keputusan |
|---|---|
| K1 | Jatah kabel gratis **sama untuk semua pelanggan** (satu angka global, bukan per paket/cabang). |
| K2 | Tarif kelebihan **per meter**. |
| K3 | Meter terpakai diambil dari **potong roll saja** (`roll_meters_used`). Kabel melintang jalan (`customer_cable_crossings.meter_terpakai`) tidak ikut. |
| K4 | Jatah & tarif **diatur lewat UI**, bisa diubah tanpa ganti kode. |
| K5 | Di Verifikasi Pemasangan tampil **meter over + nominal otomatis**; admin **tetap bisa mengubah nominal** (nego/koreksi), sama seperti field prorata. |

## 3. Rancangan

### 3.1 Rumus
```
over_meter = max(0, roll_meters_used − jatah_gratis_meter)
nominal    = round(over_meter × tarif_per_meter)      // dibulatkan ke rupiah
```
- `roll_meters_used` kosong (teknisi tidak pakai roll ter-track) → tampil "Meter kabel tidak
  tercatat", nominal otomatis 0, admin isi manual seperti sekarang.
- Satu sumber rumus di service (mis. `CableOverageService`), dipakai oleh halaman verifikasi
  **dan** server saat menyimpan. JS di form cuma menampilkan angka dari server, tidak menghitung
  ulang tarif sendiri.

### 3.2 Pengaturan (K1, K2, K4)
- Tabel baru `cable_overage_rates`: `free_meters` (decimal), `price_per_meter` (decimal),
  `created_by`, `created_at`. **Satu baris per perubahan; yang berlaku = baris terbaru.**
  Dengan begitu riwayat perubahan tarif (siapa, kapan, dari berapa ke berapa) tersedia tanpa
  mekanisme audit tambahan, dan baris lama tidak pernah diubah.
- Halaman Master **"Pengaturan Over Kabel"**: dua field + tabel riwayat perubahan. Pola halaman
  create tersendiri (mutasi data), redirect PRG ke halaman itu sendiri.
- Permission baru lewat `features` × `actions` (mis. `cable_overage_settings.view` /
  `.update`), di-assign ke role lewat Role Matrix — bukan hardcode.
- Belum ada baris sama sekali → fitur dianggap belum di-setup: verifikasi tampil peringatan
  "Tarif over kabel belum diatur", nominal otomatis 0, admin tetap bisa isi manual.

### 3.3 Verifikasi Pemasangan (K3, K5)
Di atas field KABEL TAMBAHAN tampil ringkasan:
```
Meter terpakai (potong roll) : 185 m
Jatah gratis                 : 150 m
Over kabel                   :  35 m × Rp 2.000
KABEL TAMBAHAN               : Rp 70.000   ← terisi otomatis, bisa diedit
```
- Field `extra_cable_fee` diprefill nominal otomatis. Sekali diedit admin, nilainya tidak
  ditimpa ulang (perilaku sama dengan prorata). Ada tanda "disesuaikan admin" bila nominal
  ≠ hasil hitung.
- Validasi server tetap `nullable|numeric|min:0` — nominal akhir = isian admin.

### 3.4 Snapshot di tagihan
Dasar hitungan disimpan di `description` baris tagihan `tambah_kabel` (tanpa kolom baru),
dirakit server saat verifikasi:
- otomatis: `Over kabel 35 m × Rp 2.000/m (terpakai 185 m, jatah 150 m)`
- diubah admin: `Over kabel 35 m (terpakai 185 m, jatah 150 m) — nominal disesuaikan admin`
- tanpa over & nominal manual > 0: tetap `Tambahan kabel saat pemasangan`

Tarif berubah kemudian **tidak** mengubah tagihan yang sudah terbit.

## 4. Jawaban pertanyaan terbuka (user 2026-11-28)
1. **Meter over dibulatkan ke atas ke meter utuh** (35,5 m → 36 m), baru dikali tarif. Selisih
   dihitung dalam centimeter bulat supaya galat float tidak menambah 1 meter palsu.
2. Teks deskripsi §3.4 **disetujui**.
3. Pelanggan Bisnis: over kabel tetap **diputuskan di Verifikasi Admin (CS)**; halaman BD
   **menampilkan** meter over + nominalnya (read-only) dari snapshot `pending_initial_invoice`
   (`billing.cable_overage`, `billing.extra_cable_fee`). Setelah invoice terbit, tab yang sama
   menampilkan nominal + deskripsi baris `tambah_kabel`.

## 4a. Implementasi (2026-11-28)
- `cable_overage_rates` + `App\Models\CableOverageRate` (insert-only, `current()` = baris terbaru).
- `App\Services\CableOverageService` — `forInstallation()` (rumus) + `description()` (teks baris).
- Master `/master/over-kabel` (`Master\CableOverageSettingController`), permission
  `cable_overage_settings.view|update` (`config/rbac.php`, `CableOverageFeatureSeeder`; admin
  diberi keduanya di `RolePermissionSeeder`). Link di sidebar grup Master.
- `CustomerVerificationDetailService` → `$cableOverage` (prefill form);
  `CustomerVerificationController::finalVerify()` menitipkan `cable_overage` +
  `extra_cable_description` ke `$billing`; `InitialInvoiceService::lineSpecs()` memakai deskripsi itu.
- Deploy: `php artisan migrate` + `php artisan db:seed --class=CableOverageFeatureSeeder`, lalu
  centang permission di Role Matrix untuk role selain Owner (RolePermissionSeeder tidak perlu
  di-run ulang di produksi kalau matrix sudah diatur lewat UI). Isi tarif pertama lewat halaman.

## 5. Test yang direncanakan
- Rumus: over 0 saat di bawah/sama jatah; over desimal; roll tidak tercatat; tarif belum diatur.
- Pengaturan: perubahan menambah baris baru, yang berlaku = terbaru; tanpa permission → 403.
- Verifikasi: prefill nominal otomatis tampil; nominal diubah admin tersimpan apa adanya;
  deskripsi snapshot sesuai §3.4; tarif berubah setelah terbit tidak mengubah invoice lama.
