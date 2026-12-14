# Rancangan Barang Terpasang Infra Lengkap: Qty/Roll + Banyak Roll per Kabel (ADHOC-332)

> Status: **DIKERJAKAN LOKAL, BELUM COMMIT** (rancangan 2026-11-26, keputusan & implementasi 2026-11-28).
> Lanjutan ADHOC-331 §1.5 (dropdown tunggal "Dipasang di" untuk barang SN).
> Ditulis supaya bisa dilanjutkan session lain tanpa membaca percakapan.

## 1. Diagnosa awal — kondisi sebelum perbaikan

### 1.1 Latar

| Kepemilikan (`ownership_mode`) | Barang Roll/Qty dicatat sebagai | Jalur kode |
|---|---|---|
| Dipasang ke Pelanggan (`installable`) | terpakai di pelanggan, tanpa lokasi jaringan | `consumeFromCustody()` / `consumeFromRoll()` |
| Aset Infrastruktur (`infrastructure_asset`) | **terpasang di lokasi jaringan** — saldo per lokasi di `infrastructure_balances` | `deployQuantityAt()` / `consumeInfrastructureRoll()` |
| Pelanggan & Infrastruktur (`dual_use`) | dua-duanya, tergantung transaksi | `OwnershipMode::deploysToInfrastructure()` |

### 1.2 Yang sudah berjalan

- Tiap pemakaian roll di laporan menulis ledger dengan `roll_id`, `lot_no` (= kode roll, mis. `DC-12C-20261107`), meter, kabel (`infrastructure_cable_id`), task.
- Roll hanya bisa dipasang ke infrastruktur lewat tindakan kabel (Master Kabel) — "Pasang barang" menolak roll (ADHOC-326).
- Saldo roll kabel disimpan per roll di lokasi **`cable:{id}`** (kolom node sengaja kosong supaya meter tidak terhitung dua kali di node ujung). Detail Kabel menampilkan "Meter per roll" dan "Mutasi meter".
- Ujung kabel terkunci setelah terpasang (`InfrastructureCableService::update()`).

### 1.3 Masalah dan akar masalahnya

| # | Masalah | Akar masalah |
|---|---|---|
| R1 | Barang Qty bisa tercatat langsung di Region/POP | `deployQuantityAt()` menerima lokasi jenis apa pun |
| R2 | Satu baris "Pasang kabel" hanya satu roll; tarikan yang menghabiskan 2 roll harus 2 baris | Form punya satu `roll_id` + satu `meters` |
| R3 | **Roll kabel hilang dari halaman barang terpasang.** Peta tab Terpasang tidak pernah menampilkannya; `/warehouse/infra-stock` menyembunyikannya untuk user ber-scope dan menulis lokasinya "-" | Saldo kabel berlokasi `cable:{id}` tanpa kolom node/Region; query kedua halaman hanya menyaring kolom node/slot/port/Region |
| R4 | Peta tab Terpasang tidak menampilkan SN/Qty di **Slot/PON** dan SN langsung di **POP/Region** | Union query hanya `current_network_node_id` / `network_node_id` |

## 2. Keputusan user (2026-11-28)

| # | Keputusan |
|---|---|
| K1 | Topologi & Inventaris cukup barang SN. Tapi **semua** barang terpasang di infra (SN, kabel, Qty) wajib tampil di Peta tab Terpasang dan `/warehouse/infra-stock` |
| K2 | Dropdown "Dipasang di" Master Barang **tetap khusus SN**. ODP/Splitter memakai SN (bisa SN generate sistem), jadi sudah ikut dropdown. Qty/Roll tanpa dropdown — aturan tetap |
| K3 | Qty/Roll tidak kena "satu barang per soket" Slot/PON |
| K4 | Skala Region hanya untuk barang SN (manual atau generate sistem) dan kabel. **Qty tidak boleh langsung di Region/POP** |
| K5 | Satu tarikan kabel boleh lebih dari satu roll; tiap roll tercatat sendiri, jejak per roll tidak hilang. Kabel wajib lewat Master Kabel, dan maintenance kabel tidak boleh menghilangkan catatan roll lama |
| K6 | Roll kabel tampil di lokasi kerja = ujung A kabel: "ODP A: DC-12C-20261107 150 m · Kabel …" |

## 3. Yang dikerjakan

### 3.1 Qty bukan di Region (R1, K4)
- `InventoryService::deployQuantityAt()` menolak lokasi Region/POP sebelum memotong custody.
- Laporan (`rowError()`): "barang qty tidak dipasang langsung di Region — pilih node/perangkat…".
- Koreksi material (`InfrastructureMaterialService`) tidak ikut dibatasi — supaya catatan lama yang salah tetap bisa dibetulkan.
- Catatan di Master Barang menjelaskan aturan tetap Qty/Roll.

### 3.2 Banyak roll per baris kabel (R2, K5)
- Form "Pasang kabel"/"Perbaikan kabel": daftar roll + meter, "+ Tambah roll", ✕ hapus, "Total N m". Kirim `infra_actions[i][rolls][j][roll_id|meters]`.
- JS: `row.rolls`; input lama `roll_id`/`meters` dan input PHP berkunci indeks dinormalkan (`normalizeRolls`). Validasi: roll wajib berpasangan meter, roll sama dua kali ditolak, meter melebihi sisa roll (gabungan semua baris) ditolak. Ringkasan: "230 m (DC-12C-20261107 150 m, DC-12C-20261110 80 m)" — kode roll, tanpa "sisa … m".
- Server (`TaskInfrastructureActionService::rollEntriesOf()`): satu entri dinormalkan ke `roll_id`/`meters` (hash mutasi laporan lama tetap sama → kirim ulang tetap idempoten); dua entri atau lebih → `rolls`. `applyCable()` memanggil `consumeInfrastructureRoll()` sekali per roll; saldo kabel per roll hanya ditambah, jadi perbaikan tidak menghapus jejak roll sebelumnya.
- `TaskMaintenanceController`: aturan validasi `rolls.*` dan cek "roll sama di material umum & infra" ikut membaca `rolls`.

### 3.3 Roll kabel tampil di ujung A (R3, K1, K6)
- `/warehouse/infra-stock` tab Roll: scope & filter lokasi ikut menangkap saldo kabel lewat `infrastructure_cables.end_a_node_id`; lokasi = breadcrumb ujung A + baris "Kabel {kode} (A → B)".
- Peta tab Terpasang (`InfrastructureMapService::installedAssetsPage()`): saldo kabel di-node-kan ke ujung A (`COALESCE(..., c.end_a_node_id)`); kolom referensi menampilkan "Kabel {kode} (A → B)".

### 3.4 Peta Terpasang lengkap (R4, K1)
- Union memakai `COALESCE(node, slot, port)` untuk SN dan saldo → barang di Slot/PON tampil di node Slot/PON-nya.
- SN langsung di POP/Region dan saldo Region lama ikut tampil selama filter belum turun ke perangkat (OLT/Slot/PON/ODP). `popRow()` menyusun barisnya.
- `installedRowsForPage()` memuat SN/saldo per id lalu `setRelation` ke node, karena barang di Slot/PON/kabel tidak lewat relasi `deployedSerials`/`infrastructureBalances`.

## 4. Test

| Test | Isi |
|---|---|
| `TaskInfrastructureHierarchicalLocationTest` | +3: satu baris dua roll → 2 transaksi, kirim ulang tidak dobel, perbaikan menambah roll ketiga tanpa menghapus dua roll lama; roll sama dua kali ditolak; roll tanpa meter ditolak |
| `ExactInfrastructureAssetLocationTest` | +1: Qty ditolak di Region & POP |
| `InfrastructureCableConsumptionTest` | test lama "qty di Region memakai saldo Region" diganti "qty ditolak di Region tanpa memotong custody" (perilaku sengaja berubah, K4) |
| `Network/BarangTerpasangInfraTampilLengkapTest` (baru) | Peta Terpasang menampilkan roll kabel di ujung A + label kabel, SN & Qty di PON, SN di POP; filter sampai PON; infra-stock menampilkan roll kabel untuk user ber-scope, tidak bocor ke Region lain, filter lokasi ujung A/B |
| JS `task-infrastructure-report.test.mjs` | +3: banyak roll (total, ringkasan, roll ganda, melebihi sisa gabungan), bentuk lama terbaca, Qty di Region ditandai; 3 test lama disesuaikan ke `row.rolls` |

Dicek di Chromium 390px: dua roll, "Total 85 m", field terkirim `rolls[0]`/`rolls[1]`, halaman tidak melebar.

## 5. Risiko & catatan

- Data lama Qty yang sudah tercatat di Region tetap ada dan tetap tampil; hanya pemasangan baru yang ditolak.
- Kabel yang dibongkar (`dibongkar`) saldonya tetap tercatat milik kabel — pencabutan meter kabel belum ada jalurnya (di luar cakupan).
- Event "Dipasang"/teknisi untuk Qty di Slot/PON dan saldo Region bisa tampil "belum tercatat" di Peta (ledger mencocokkan kolom node) — kosmetik.

## 6. Rujukan kode

`app/Services/InventoryService.php` (`deployQuantityAt`) · `app/Services/TaskInfrastructureActionService.php` (`rollEntriesOf`, `validateActionFields`, `applyCable`) · `app/Http/Controllers/TaskMaintenanceController.php` (rules `infra_actions.*.rolls`) · `app/Http/Controllers/Warehouse/WarehouseInfraStockController.php` (`paginateBalances`, `mapBalanceRows`, `resolveBalanceLocation`) · `app/Services/InfrastructureMapService.php` (`installedAssetsPage`, `installedRowsForPage`, `popRow`, `rowsForDeployedNode`) · `resources/views/tasks/infrastructure-report.blade.php` · `resources/js/task-infrastructure-report.js` (`normalizeRolls`, `rollsSummary`, `cableRollError`) · `resources/views/warehouse/infra-stock/index.blade.php` · `resources/views/network/map/terpasang.blade.php` · `resources/views/master/items/partials/infrastructure-placement.blade.php`.
