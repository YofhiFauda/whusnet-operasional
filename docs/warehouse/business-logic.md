# Business Logic — Modul Gudang

## 1. Tiga Axis Klasifikasi Item (Independen)

Setiap `Item` diklasifikasi lewat 3 axis yang **tidak boleh digabung** — tiap axis menjawab pertanyaan berbeda:

| Axis | Enum | Nilai | Menjawab |
|---|---|---|---|
| Cara hitung stok | `TrackingType` | `serialized`, `quantity`, `roll` | Dilacak per-unit (SN) atau per-jumlah? |
| Tujuan akhir | `OwnershipMode` | `installable`, `company_asset` | Boleh transisi ke `SerialStatus::INSTALLED`? |
| Klasifikasi bisnis | `EquipmentClass` | `aktif`, `pasif` | Perangkat aktif atau material pasif/support (buat grouping form laporan)? |

Korelasinya tinggi (Aktif≈SERIALIZED, Pasif≈QUANTITY/ROLL) tapi sengaja dipisah — bisa saja tidak sinkron. Contoh yang butuh 3 axis independen: OTDR/laptop kerja adalah SERIALIZED + AKTIF (sama seperti ONT/router) tapi **tidak pernah** boleh terpasang ke pelanggan → `OwnershipMode::COMPANY_ASSET`.

### Resolusi EquipmentClass (2 level)

Default disetel di `ItemCategory.equipment_class`; bisa di-override per baris lewat `Item.equipment_class_override` (nullable). `Item::getEffectiveEquipmentClassAttribute()` menentukan nilai final. Kategori `lainnya` (catch-all) default `pasif`; item spesifik yang ternyata aktif pakai override, bukan bikin kategori baru.

### TrackingType — detail per nilai

- **SERIALIZED** — setiap unit punya SN unik. Dilacak di `inventory_serials`, satu baris per unit fisik. Dua sub-mode lewat `Item.auto_generate_serial`:
  - `false` (default) — barang punya SN vendor asli (modem, ONT, router, OLT module), staf ketik manual saat Receive.
  - `true` — barang **tidak** punya SN vendor (ODP, Splitter, dll). SN digenerate sistem (`InventoryReceiveService::generateSerialCode()`, pola `{item.code}-{YYYYMMDD}-{6digit}`, sama seperti `generateRollCode()`) lewat `receiveSerializedAuto()` — staf cukup isi jumlah unit. Barcode 1D-nya bisa dicetak (`warehouse.serials.print`/`warehouse.receive.serials.print`, reuse `RollLabelBarcodeRenderer`) buat ditempel ke unit fisik. Sub-mode ini **dikunci bareng** `tracking_type` — begitu barang punya pergerakan ledger, gak bisa diganti diam-diam. Lihat `docs/plan/warehouse/analisa-generate-id-barang-non-serial.md`.
- **QUANTITY** — dikelola berdasar jumlah polos (RJ45, cable tie, baut). Tidak ada identitas per-unit. Kalau harga beli berubah, otomatis pecah maksimal 2 lot (`lot_no` digenerate sistem, staf gak pernah isi manual) — lihat `docs/plan/warehouse/analisa-2-slot-harga-quantity.md`.
- **ROLL** — SERIALIZED + qty per-unit, khusus kabel (drum/roll fiber atau UTP). Identitas unik PER-ROLL digenerate sistem (`generateRollCode()`, bukan SN vendor) + `length_remaining` yang berkurang sebagian-sebagian (bukan atomik seperti SERIALIZED). Tabel `inventory_rolls`, status `RollStatus`. `batch` (lot bebas ala genealogy) **sudah dihapus** (ADHOC-75, 2026-09-16) — 0 item pernah pakai, kebutuhan realnya cuma 2-slot-harga QUANTITY (di atas) dan per-roll kabel (ROLL) ini.

## 2. Tipe Transaksi Ledger (`InventoryTransactionType`)

8 nilai, masing-masing menulis kombinasi kolom `from_*`/`to_*` yang berbeda di `inventory_transactions` (validasi kombinasi ini tugas Service, bukan DB constraint):

| Type | Kombinasi kolom | Makna |
|---|---|---|
| `receive` | `to_pop_id` | Barang masuk dari distributor ke Pusat (distributor entitas eksternal, tidak dicatat) |
| `transfer` (dispatch) | `from_pop_id`, `inventory_transfer_id` | Baris pertama transfer — Pusat berkurang |
| `transfer` (confirm) | `to_pop_id`, `inventory_transfer_id` | Baris kedua, independen — Region bertambah |
| `issue` | `from_pop_id`, `to_technician_id` | Gudang Region → custody teknisi |
| `return` | `from_technician_id`, `to_pop_id` | Teknisi → gudang, fisik balik, dikonfirmasi admin |
| `adjustment` | `to_pop_id` **atau** `to_technician_id`, `reason` wajib | Koreksi non-alur-normal: opname biasa, lost/damaged/scrapped, shrinkage |
| `transfer_custody` | `from_technician_id`, `to_technician_id` | Teknisi → teknisi lain, langsung, tidak sentuh `inventory_balances` gudang |
| `stock_opname` | `to_pop_id`, `reason='stock_opname_diff'` | Hasil hitung fisik gudang, **termasuk selisih nol** |
| `install` | `from_technician_id`, `fop_task_id` | SN terpasang ke pelanggan — titik terminal traceability |

Sengaja **tidak ada** tipe `SHRINKAGE` terpisah — selisih return dicatat sebagai `ADJUSTMENT` dengan `reason='shrinkage_on_return'`, supaya vocabulary tipe ledger tidak menumpuk tiap ada skenario baru.

## 3. Alur Receive (Barang Masuk)

- **Hanya di Gudang Pusat** (`Pop.type=pusat`) — Region tidak pernah RECEIVE langsung dari distributor, cuma lewat Transfer.
- `unit_price` **wajib** diisi dan > 0 — ini titik "last-cost" yang dibaca ulang saat ISSUE untuk menyalin harga ke custody teknisi.
- `lot_no` untuk `QUANTITY` ditentukan otomatis (`resolveQuantityLot()`, maksimal 2 lot aktif per harga) — staf gak pernah isi manual (ADHOC-75).
- Satu event bisa berisi banyak item sekaligus (`InventoryReceiveService::receiveBatch()`), dibungkus satu `reference_number` (`RCV-YYYYMMDD-NNNNNN`, reset counter per bulan).
- SN dobel (dalam satu submit atau sudah pernah terdaftar) ditolak dengan pesan spesifik per kasus — bukan error 500 mentah dari unique constraint DB.
- Barang SERIALIZED manual (`auto_generate_serial=false`): satu baris `inventory_serials` + satu baris ledger **per SN** (bukan digabung agregat), supaya Traceability bisa menunjukkan RECEIVE sebagai titik pertama riwayat SN.
- Barang SERIALIZED auto (`auto_generate_serial=true`, mis. ODP/Splitter): staf isi jumlah unit lewat `receiveSerializedAuto()`, bukan daftar SN — sistem generate SN + baris ledger per unit sendiri.
- Barang ROLL: staf isi jumlah roll (+ vendor), ID roll digenerate sistem (`receiveRoll()`/`generateRollCode()`) — bukan SN vendor.

## 4. Alur Transfer Pusat→Region (2 Fase)

Dua fase independen, `InventoryTransfer` (header mutable, `TransferStatus`: `in_transit`→`received`/`received_partial`) menaungi dua ledger yang berbeda:

1. **Dispatch** (`createTransfer()`, di Pusat) — stok Pusat berkurang **seketika** (barang sudah fisik keluar gudang). SN → `TRANSFERRED`, `current_pop_id` di-null-kan.
2. **Confirm** (`receiveTransfer()`, di Region) — stok Region bertambah **baru saat dikonfirmasi**, bukan saat dispatch. Alasan: mencegah stok Region naik palsu kalau ada barang hilang/mismatch di jalan.

**Partial receive diperbolehkan** — `$confirmedSerialNumbers` (subset dari yang dikirim) dan `$confirmedQuantities` (qty aktual per item/lot) dikirim terpisah dari yang didispatch. SN yang tidak dikonfirmasi tetap berstatus `TRANSFERRED` (limbo, butuh investigasi manual) — tidak otomatis dianggap hilang. Status header jadi `RECEIVED_PARTIAL` kalau ada baris yang tidak 100% cocok, `RECEIVED` kalau semua cocok.

Guard konkurensi: `receiveTransfer()` re-fetch + `lockForUpdate()` transfer **di dalam** transaction (bukan pakai parameter yang bisa stale) — mencegah double-klik/2 request bersamaan dua-duanya lolos cek `isInTransit()` lalu dua-duanya mengkredit stok Region.

## 5. Alur Issue (Region → Teknisi)

Satu aksi langsung tuntas (beda dari Transfer yang 2 fase): stok Region berkurang **dan** custody teknisi terbentuk sekaligus.

- QUANTITY: **setiap** issue membuat baris `technician_custody` **baru** — tidak digabung ke baris existing teknisi yang sama untuk item yang sama, supaya FIFO consumption bisa jalan per-lot per-waktu-ambil.
- SERIALIZED: SN langsung `status=ISSUED`, `current_technician_id` + `issued_from_pop_id` diisi.
- Harga custody (`unit_price_snapshot`) diambil dari `resolveLastCost()` — baca ulang RECEIVE terakhir untuk item/lot itu (filter `type=RECEIVE` secara eksplisit, supaya tidak salah baca dari baris RETURN/TRANSFER_CUSTODY yang bisa membawa harga lama).

## 6. Integrasi ke Task Teknisi

Saat teknisi submit laporan (Pemasangan/Maintenance/INFR/O-REQ), `InventoryService` menjembatani custody teknisi ke pemakaian aktual:

- **`consumeFromCustody()`** — khusus QUANTITY. FIFO diurutkan `issued_at` ASC (bukan `lot_no`) **lintas semua anggota tim**, bukan per-orang — barang bisa diambil siapa saja di tim. Kalau custody tidak cukup, melempar `InsufficientCustodyException` (structural constraint — teknisi cuma bisa klaim sejumlah yang benar-benar ada di custody-nya). Potongan bisa jatuh di beberapa baris custody sekaligus → `task_materials` jadi beberapa baris, masing-masing membawa `unit_price_snapshot` sendiri.
- **`installSerial()`** — transisi SN ke `INSTALLED`. Guard `OwnershipMode::INSTALLABLE` ditegakkan **di sini** (satu-satunya pintu transisi), bukan hanya predikat yang bisa diabaikan pemanggilnya. Re-fetch + `lockForUpdate()` mencegah race dua submit bersamaan untuk SN yang sama.
- **`reconcileMaterialsAgainstCustody()`** — rekonsiliasi baris `task_materials` generik (dari form, tanpa lot/harga) ke custody sungguhan; dipanggil sekali di titik penyelesaian laporan (bukan tiap resubmit draft).

**Guard lintas-region (2026-10-12)** — laporan user: modem yang diissue dari Region Jetis kepakai buat pemasangan di Region Sandya. Barang yang `issued_from_pop_id`-nya Region A **tidak boleh** dipasang/dipakai di Task Region B, walau teknisinya scope `all_pop` dan secara fisik pegang custody dari banyak region sekaligus:
- Pembanding selalu `issued_from_pop_id` barang vs **region induk** `$fopTask->pop_id`/`$task->pop_id` (`Pop::resolveCabangId()` — naik ke akar pohon Region, jadi Task di POP tetap dianggap satu Region dengan gudang induknya).
- Ditegakkan di `installSerial()` (lempar `InvalidArgumentException`), `consumeFromCustody()` (lot region lain di-**skip** dari FIFO, bukan dilempar langsung — kalau total custody region yang cocok tidak cukup, `InsufficientCustodyException` biasa yang jalan), dan `consumeFromRoll()` (lempar `InvalidArgumentException`) — satu-satunya titik pakai, sama prinsipnya dengan guard `OwnershipMode` di atas.
- `issued_from_pop_id`/`pop_id` yang masih `null` (data legacy sebelum kolom ini ada) **fail-open** — tidak retroaktif menolak data lama yang tidak kebaca regionnya.
- Lapis UX: `eligibleSerialsForTeam()`/`eligiblePassiveCustodyForTeam()`/`eligibleRollsForTeam()` di `CustomerInstallationController` & `TaskMaintenanceController` ikut difilter region yang sama — dropdown tidak menampilkan barang region lain sama sekali, supaya teknisi tidak ketolak belakangan pas sudah isi laporan. Ini cuma UX; penegakan sebenarnya tetap di Service.
- **Issue (Region → Teknisi) sengaja tidak digerbangi** — issue itu generik, tidak terikat task spesifik (teknisi ambil barang duluan, baru dipakai untuk task manapun belakangan), jadi tidak ada "region task" yang bisa dibandingkan di titik itu.
- Test: `tests/Feature/InventoryServiceCrossBranchGuardTest.php`, skenario tambahan di `InstallationSerialDropdownAuthorityTest::sn_dropdown_dari_cabang_lain_ditolak()`.

## 7. Adjustment & Stock Opname

4 varian, semua lewat `InventoryAdjustmentService`, **tanpa gerbang approval berjenjang** (keputusan produk sadar — threshold nominal belum bisa ditentukan tanpa data operasional riil; monitoring saat ini berbasis status barang yang tercatat di ledger, visible di dashboard):

| Method | Target | Delta | Catatan |
|---|---|---|---|
| `adjustPopBalance()` | `InventoryBalance` | Signed, **menolak delta=0** | Koreksi manual — tolak juga kalau bikin stok negatif |
| `recordStockOpname()` | `InventoryBalance` | Qty absolut hasil hitung fisik (delta 0 **diperbolehkan**) | Satu-satunya jalur yang boleh menulis ledger qty=0 — supaya "belum pernah opname" vs "opname hasilnya pas" tetap beda status di ledger |
| `adjustCustody()` | `TechnicianCustody` | Signed | Kategori reason terarah (dropdown, bukan enum baru) |
| `adjustSerialStatus()` | `InventorySerial` | — | Hanya ke `LOST`/`DAMAGED`/`SCRAPPED`/`QUARANTINE`, snapshot ke `resulting_status` (ADHOC-80) |
| `adjustRollStatus()` | `InventoryRoll` | — | Sama 4 tujuan, snapshot `resulting_status` juga |

**Reason categories** (`InventoryAdjustmentService::REASON_CATEGORIES`): `lost`, `damaged`, `quarantine`, `shrinkage_on_return`, `stock_opname_diff`. Evidence foto **wajib** hanya untuk `lost`/`damaged` (dan status target `LOST`/`DAMAGED`/`SCRAPPED` di `adjustSerialStatus()`) — `quarantine` cukup tanpa bukti (status tahan sementara, bukan klaim rugi). Guard evidence ditegakkan di Service, bukan cuma validasi UI.

`SCRAPPED` bersifat **final** — tidak ada transisi keluar dari status itu; SN yang sudah SCRAPPED tidak bisa diadjust lagi.

Saat SN sedang `INSTALLED` diadjust ke LOST/DAMAGED/SCRAPPED/QUARANTINE, `customer_id`/`fop_task_id`/`installed_at` dikosongkan (karena sudah tidak beneran terpasang) — tapi `current_pop_id`/`current_technician_id` **sengaja dibiarkan** sebagai jejak forensik "terakhir ada di mana".

## 8. Reassign Custody

Untuk skenario teknisi resign/cuti/rotasi — `InventoryReassignService`, tanpa approval gate, tapi tercatat penuh di ledger:

- **Return** — seluruh sisa custody kembali ke gudang region (`RETURN`, custody → `RETURNED`).
- **Transfer langsung** — custody pindah ke teknisi lain (`TRANSFER_CUSTODY`), tidak menyentuh `inventory_balances` gudang sama sekali.
- Sengaja hanya bisa reassign **seluruh** sisa custody, bukan qty parsial pilihan.
- `created_by`/`from_*` di ledger selalu `$actor` (admin eksekutor), **bukan** teknisi lama — teknisi lama mungkin sudah resign dan tidak bisa dimintai konfirmasi.
- **ADHOC-86:** task DEAC tidak lagi memakai method di bawah — sekarang lewat transit `RETURNED` + konfirmasi gudang, lihat §12a. Deskripsi berikut menggambarkan method-nya sendiri:
- `returnInstalledSerialFromCustomer()` — jalur retrieve SN dari status `INSTALLED` (mis. tombol "Ambil Alat" saat deaktivasi) balik ke `issued_from_pop_id` SN itu sendiri (gudang region asal ISSUE terakhir), bukan dari Region task retrieval yang bisa jadi mini_pop. Sekalian set `condition=used_good` + `condition_checked_at=null` (belum dicek fisik) — lihat §12.

## 9. Stock Request (Region → Pusat)

Tiket komunikasi murni — **bukan** ledger, **tidak pernah** menyentuh `InventoryBalance`/`inventory_transactions` sendiri. Pergerakan fisik sungguhan tetap wajib lewat Transfer terpisah.

Lifecycle (`StockRequestStatus`): `pending` → `partial` (via `recordDelivery()`, satu-satunya jalur transisi ini) → `fulfilled`/`rejected`/`cancelled`.

- `isOpen()` = `pending` atau `partial` (masih bisa diproses lanjut).
- `canRejectOrCancel()` = **hanya** `pending` murni — begitu masuk `partial` (barang mulai bergerak), reject/cancel sudah tidak masuk akal lagi.
- `fulfill()` — langsung tutup `FULFILLED` apa pun sisanya (dipakai kalau admin anggap cukup meski belum 100%).
- `recordDelivery()` — append `qty_fulfilled` per baris (clamp ke sisa yang diminta), status otomatis `PARTIAL`/`FULFILLED` tergantung kelengkapan semua baris.
- `cancel()` dicek kepemilikan eksplisit di Controller (bukan cuma permission) — hanya pengaju sendiri yang boleh membatalkan.

## 10. Traceability

Setiap SN dilacak lewat **seluruh** baris `inventory_transactions` miliknya (RECEIVE→TRANSFER→ISSUE→INSTALL→...), terurut kronologis — konsekuensi langsung dari prinsip ledger append-only sebagai satu-satunya sumber kebenaran. SN dianggap "tidak ditemukan" (bukan 403) kalau di luar jangkauan Region aktor — supaya keberadaan SN di region lain tidak bocor lewat pesan error.

## 11. RBAC & Region Scope

Permission (format `{feature}.{action}`, di-generate dari `features`×`actions`, bukan hardcode):

`warehouse.view`, `warehouse_transfer.{create,view,receive}`, `warehouse_issue.{create,view}`, `warehouse_custody.view`, `warehouse_traceability.view`, `warehouse_adjustment.create`, `warehouse_reassign.create`, `warehouse_report.view`, `warehouse_stock_request.{view,create,approve,reject,cancel}`.

Catatan penting: **RECEIVE reuse `warehouse_transfer.create`** (tidak ada permission baru sendiri) — barang masuk dianggap bagian dari alur "memasukkan stok" yang sama kelasnya dengan dispatch transfer. Ambang stok rendah (threshold) reuse `warehouse_adjustment.create`.

### Region Scope

Trait `Concerns\AuthorizesWarehousePop` (`assertPopInScope()`/`assertPopIdInScope()`) adalah **satu-satunya** titik penegakan scope untuk controller detail/mutasi (Transfer, Issue, Adjustment, Reassign, Stock Request, threshold). Controller list murni (Dashboard, Custody, Traceability, History) discope langsung via `EffectiveAccessService` tanpa trait ini.

Ditemukan lewat audit 2026-09-02: dropdown Region di halaman create cuma penyaring **tampilan** — `store()`/route-model-binding tidak otomatis menolak Region di luar scope kalau id dikirim langsung. Karena itu semua controller detail/mutasi wajib panggil trait ini secara eksplisit, bukan cuma andalkan filter dropdown.

## 12. Kondisi Fisik Barang SERIALIZED (ADHOC-80)

Axis **terpisah** dari `SerialStatus` (lifecycle/posisi) — `SerialStatus` menjawab "SN ini lagi di mana/tahap apa" (di gudang, custody, terpasang, dst), `ItemCondition` menjawab "SN ini fisiknya baru atau bekas pakai". Enum `App\Enums\ItemCondition`: `new` / `used_good` / `used_damaged`.

**Kenapa dibutuhkan** — `returnInstalledSerialFromCustomer()` (retrieval DEAC/Ambil Alat) sebelumnya nyetel SN balik ke `status=AVAILABLE`, SAMA PERSIS status SN baru dari `receiveSerialized()`. Modem bekas-copotan (mungkin sudah soak, belum tentu "rusak" secara formal) jadi tidak bisa dibedakan dari stok baru begitu masuk pool `available` — bisa langsung di-Issue lagi tanpa jejak/gate inspeksi.

Alur:

1. `receiveSerialized()`/`receiveSerializedAuto()` set `condition=new` — barang baru dari distributor, tidak butuh cek ulang.
2. `returnInstalledSerialFromCustomer()` set `condition=used_good` + `condition_checked_at=null` — **asumsi awal**, belum dicek fisik.
3. **Gate Issue** — `InventorySerial::isClearedForIssue()`: SN `new` selalu lolos; SN bekas cuma lolos kalau `condition_checked_at` sudah terisi. Ditegakkan di `InventoryIssueService::issueSerialized()` (Service, bukan cuma UI) — SN yang belum lolos juga di-exclude dari dropdown "Stok Tersedia" (`WarehouseIssueController::availableStock()`).
4. **Aksi "Sudah Dicek"** (`InventoryReassignService::markSerialConditionChecked()`) — satu-satunya jalur yang boleh mengisi `condition_checked_at`/`condition_checked_by`, jadi satu-satunya jalur yang melepas gate di atas. Tidak menulis ledger (murni metadata inspeksi). Menolak kalau hasil akhirnya `new` (tidak masuk akal) atau SN-nya masih `condition=new` (belum pernah dipakai, tidak ada yang perlu dicek). Endpoint: `POST warehouse.traceability.serial.condition-check`, permission reuse `warehouse_reassign.create`, inline toggle di halaman Lacak Barang (bukan halaman/modal baru — sudah di halaman Detail SN spesifik, pola-3 CLAUDE.md).
5. **Gate Jual Beli antar Region beda dari Gate Issue** (2026-11-07) — `InventorySerial::isClearedForBranchSale()`: SN `used_damaged` yang **sudah** diperiksa (`condition_checked_at` terisi) BOLEH dijual, bukan cuma `used_good` seperti gate Issue poin 3. Keputusan bisnis: Region pembeli lihat kondisinya lewat badge (🔴 Bekas — Rusak) sebelum pilih, jadi disclosure-nya di picker, bukan ditolak di gate. `used_damaged` yang **belum** diperiksa tetap ditolak, sama seperti `used_good` belum diperiksa. Dipakai di `BranchInventorySaleService::create()` + query picker `BranchInventorySaleController::create()` — TIDAK mengubah `isClearedForIssue()` yang tetap menolak `used_damaged` total (Issue-ke-teknisi, `InventoryService`, `InventoryReassignService` tidak terdampak).

**Badge kondisi** muncul di 4 halaman: Lacak Barang (detail penuh + tombol "Sudah Dicek"), Kelola Stok (modal quick-look SN), Custody (list SN dipegang teknisi), Scan Barang (hasil lookup). 4 state visual: 🟢 Baru, 🟡 Bekas — Belum Dicek, 🔵 Bekas — Sudah Dicek, 🔴 Bekas — Rusak.

**Riwayat Mutasi** dapat 2 filter baru (`WarehouseHistoryController`): **Kondisi** (baca `serial.condition`/`condition_checked_at` langsung, 4 opsi niru badge di atas) dan **Alasan** (baca `resulting_status`, aktif cuma pas filter Tipe=`adjustment` dipilih — nilai `lost`/`damaged`/`scrapped`/`quarantine` dari `adjustSerialStatus()`/`adjustRollStatus()`, plus `shrinkage_on_return` dari `reason` `adjustCustody()`). "Opname" sengaja tidak masuk filter Alasan — itu type ledger terpisah (`STOCK_OPNAME`) yang sudah punya filter Tipe sendiri.

**Scope sengaja cuma SERIALIZED** — Roll kabel (`InventoryRoll`/`RollStatus`) dan `customer_devices.device_retrieved_at` (jalur legacy paralel) eksplisit di-skip, keputusan user 2026-09-16. Rancangan lengkap: `docs/plan/warehouse/analisa-gap-kondisi-barang.md`.

## 12a. Ambil Modem (DEAC) → Terima Retur (ADHOC-86)

> **Sejak ADHOC-108 (2026-10-08): "Terima Retur" di bawah ini CUMA TAHAP 1 dari 3.** SN hasil Tahap 1 TIDAK LAGI `AVAILABLE` — tetap `RETURNED`, gate kondisi tetap tertutup, `to_pop_id` ledger tetap kosong. Kelanjutannya (Tahap 2: Region kirim ke Pusat; Tahap 3: Pusat konfirmasi final) ada di §12b. Deskripsi di bawah ini dipertahankan APA ADANYA (riwayat keputusan ADHOC-86) kecuali poin 4 yang sudah tidak akurat — baca §12b untuk perilaku SEKARANG.

Menggantikan perilaku lama "task DEAC selesai → semua SN `INSTALLED` milik pelanggan otomatis `AVAILABLE` di region". Rancangan lengkap + daftar gap: `docs/plan/warehouse/analisa-ambil-modem-deac-ke-gudang.md`.

Alur:

1. **Form laporan khusus** (`TaskDeviceRetrievalController`, `/tasks/{task}/device-retrieval-report`) — form Maintenance generik tidak lagi dipakai DEAC (URL lamanya dialihkan). Teknisi memilih hasil: **diambil** / **tidak ditemukan** / **pelanggan menolak**.
   - *Diambil*: SN fisik (boleh lebih dari satu) + foto kondisi + kelengkapan. Pilihan model barang hanya dipakai untuk SN yang belum pernah tercatat.
   - *Tidak diambil*: alasan wajib. Task tetap selesai, **`device_retrieved_at` tetap kosong** → badge "Belum Diambil" dan tombol "Ambil Alat" muncul lagi di List Putus Langganan untuk dicoba ulang.
2. **`InventoryReassignService::pickupSerialFromCustomer()`** — per SN yang dilaporkan:
   - `INSTALLED` milik pelanggan ini → `RETURNED`.
   - Belum ada di `inventory_serials` (**modem legacy** — data lama hanya punya SN, tanpa nama barang) → didaftarkan otomatis dengan model pilihan teknisi (atau item placeholder `MODEM-PELANGGAN-LAMA`), kondisi `used_good` belum dicek.
   - Ada tapi bukan milik pelanggan ini / bukan `INSTALLED` → **ditolak**, tidak ditimpa (konflik data, admin yang menyelesaikan). Satu SN gagal membatalkan seluruh laporan (satu transaksi).
   - Idempoten untuk SN yang sudah `RETURNED` dari pelanggan yang sama (kirim ulang laporan setelah FOP me-reject).
3. **Status `RETURNED` = transit**: `current_technician_id` = teknisi, belum `current_pop_id`, `customer_id`/`fop_task_id` sengaja dipertahankan sampai diterima. Ledger `RETURN` pertama (pelanggan → teknisi) **tanpa `to_pop_id`**, jadi belum dihitung stok oleh `WarehouseStockAsOfService`. SN `RETURNED` tidak bisa di-Issue (status ≠ `AVAILABLE`).
4. **Terima Retur** (`WarehouseReturnReceiveController`, `/warehouse/returns`) — halaman create tersendiri, permission **reuse `warehouse_reassign.create`**, scope Region lewat `issued_from_pop_id`. Staf memeriksa fisik, memilih kondisi (`used_good`/`used_damaged`, bukan `new`), boleh mengoreksi model barang. `confirmReturnedSerial()`: `RETURNED → AVAILABLE` di gudang region + ledger `RETURN` kedua (teknisi → gudang, `to_pop_id`). Sekaligus mengisi `condition_checked_*`, jadi **tidak perlu "Sudah Dicek" terpisah** untuk SN jalur ini.
5. **Gudang tujuan** = `issued_from_pop_id` SN (gudang asal ISSUE terakhir); untuk SN legacy ditelusuri naik dari Region task lewat `parent_id` sampai ketemu `pusat`/`cabang`. Kalau tidak ketemu, laporan ditolak dengan pesan jelas — tidak ada modem tanpa tujuan.

Guard di `TaskService::complete()`: task DEAC **tidak bisa selesai tanpa laporan** (menutup celah `POST /tasks/{task}/complete`). Reject FOP pada DEAC mengosongkan `device_retrieved_at`, tapi **tidak membalik SN yang sudah `RETURNED`** (modem memang ada di tangan teknisi; ledger append-only) — kirim ulang laporan aman karena idempoten.

**Laporan DEAC gagal → Review Penarikan Alat (ADHOC-305, 2026-11-18).** Laporan "tidak ditemukan"/"pelanggan menolak" wajib alasan + foto bukti, lalu masuk antrian `/fop/device-retrieval-reviews` (`task_device_retrievals.review_status = menunggu`). FOP memutuskan: **Approve** → pelanggan dibebaskan (`customer_devices.retrieval_waived_at`, tombol Ambil Alat hilang permanen sampai Langganan Lagi), atau **Tolak** → FopTask DEAC baru (Draft) = percobaan berikutnya. Mulai percobaan ke-5 alasan boleh ditoleransi; approve sebelum itu wajib catatan. Reject/pending generik di Detail Task ditutup untuk laporan ini. Walk-in "modem diantar pelanggan" menutup otomatis laporan gagal yang masih menunggu review (status `ditutup`) — FOP tidak bisa lagi menolaknya dan memicu task DEAC untuk modem yang sudah di gudang. Foto penarikan alat (termasuk walk-in) kini **privat di disk `local`**, dilayani `DeviceRetrievalPhotoController`; foto percobaan ditolak dihapus 30 hari kemudian (`device-retrieval:prune-photos`, harian 00:40). Rancangan + penyimpangan: `docs/plan/warehouse/analisa-review-penarikan-deac.md` §9.

Penanda asal DEAC di ledger: baris `RETURN` dengan `fop_task_id` terisi.

`returnInstalledSerialFromCustomer()` tetap ada (INSTALLED → AVAILABLE langsung) tetapi tidak lagi dipanggil `TaskService`.

**Lanjutan ADHOC-88 (2026-09-21):**
- **Jejak per SN** di tabel `device_retrieval_logs` (siapa teknisi/petugas pengambil, dari pelanggan mana, diterima siapa dan kapan, kondisi, nilai, foto). Dibaca oleh halaman **Riwayat Pengambilan Alat** (`/warehouse/retrievals`, `warehouse.view`, scope Region gudang tujuan) dan kartu di tab Perangkat Detail Pelanggan. Log **tidak ikut hilang** walau `customer_id` SN dikosongkan saat diterima atau `device_retrieved_at` direset.
- **Terima modem dari pelanggan** (`/warehouse/returns/from-customer`, `warehouse_reassign.create`): pelanggan putus mengantar modem sendiri tanpa task DEAC. Satu langkah tanpa transit → `AVAILABLE` langsung, kondisi dinilai saat itu. Bukan lewat Barang Masuk (pengadaan: kondisi dipaksa baru, harga wajib, hanya Pusat, tidak tertaut pelanggan). Ditolak kalau ada task Ambil Alat berjalan.
- **Nilai taksiran opsional** (Terima Retur & walk-in): disimpan di `unit_price_snapshot` baris ledger penerimaan; kosong = Rp 0 di Laporan Bulanan.
- **Petunjuk merek data lama** (`LegacyDeviceHintService`): hanya tebakan awal, dipetakan ke master barang kalau label ≥5 karakter dan tepat satu barang cocok.
- **Langganan Lagi** mengosongkan `device_retrieved_at`; riwayat tetap utuh di log.
- **Tab "Return dari Pelanggan"** di Barang di Tangan Teknisi (`/warehouse/custody`): modem `RETURNED` (transit) yang masih dipegang teknisi, per teknisi, dengan tombol Terima → Terima Retur. Hilang dari tab begitu diterima gudang. Berlawanan arah dengan tab Perangkat Serial Number (`ISSUED`, barang yang dibawa ke lapangan).

## 12b. SEMUA retur wajib verifikasi Pusat — 3 tahap (ADHOC-108, 2026-10-08)

Keputusan user: modem hasil retur APA PUN asalnya (DEAC, Ganti Modem/Migrasi C-REQ, walk-in) jadi **stok Gudang Pusat**, bukan stok Region — Region cuma titik transit fisik. Mengubah total makna "Terima Retur" (§12a) jadi TAHAP 1 dari 3. Rancangan: `docs/plan/warehouse/rancangan-retur-ke-pusat-dan-modem-rusak.md`.

```
TAHAP 0 — Teknisi lapor (TIDAK BERUBAH)
  DEAC: pickupSerialFromCustomer() — SN RETURNED, current_technician_id=teknisi.
  Ganti Modem/Migrasi (C1 fix): InventoryService::installSerial() — modem lama
    yang digantikan JUGA RETURNED + current_technician_id=teknisi (dulu BUG:
    langsung ke_pop_id, keitung stok seketika padahal fisik masih di teknisi).
    DeviceRetrievalLog ditulis juga (source=CREQ_SWAP) — jejak sama DEAC.

TAHAP 1 — Region terima dari teknisi (confirmReturnedSerial()/
  receiveSerialFromCustomerAtWarehouse() — DIUBAH MAKNANYA, bukan method baru)
  SN TETAP RETURNED (BUKAN AVAILABLE lagi). current_technician_id→null,
  current_pop_id=Region (penanda lokasi fisik, BUKAN klaim stok — ledger
  TANPA to_pop_id). condition_checked_at TETAP NULL — observasi Region
  (condition yang diisi di sini) non-final, bisa ditimpa Pusat.
  Walk-in (diantar pelanggan) MENDARAT DI STATE YANG SAMA — tidak lagi
  AVAILABLE langsung.

TAHAP 2 — Region kirim ke Pusat (BARU — InventoryReturnTransferService::
  dispatchToPusat(), halaman /warehouse/returns/dispatch)
  SN status=RETURNED + current_technician_id=null + current_pop_id=Region
  → pilih SN + Pusat tujuan → TRANSFERRED, current_pop_id=null. Ledger
  TRANSFER (from_pop_id=Region, TANPA to_pop_id), inventory_transfer_id
  nunjuk InventoryTransfer header BARU (reuse tabel yang sama dengan
  Transfer Pusat→Region — arahnya TIDAK AMBIGU karena Region CUMA PERNAH
  kirim transfer ke Pusat lewat jalur ini, gak pernah sebaliknya).

TAHAP 3 — Pusat konfirmasi (BARU — InventoryReturnTransferService::
  confirmAtPusat(), halaman /warehouse/returns/pusat)
  Per-SN (bukan batch) — staf Pusat nilai kondisi FINAL (boleh menimpa
  observasi Region), boleh koreksi model. SN → AVAILABLE, current_pop_id=
  Pusat, condition_checked_at/by TERISI DI SINI (gate isClearedForIssue()
  lepas di sini, bukan Tahap 1). Ledger TRANSFER kedua (to_pop_id=Pusat) —
  INI baris yang bikin stok Pusat bertambah. Header InventoryTransfer
  ditutup RECEIVED begitu semua baris dispatch-nya sudah dikonfirmasi.
```

**Harga modem retur hanya boleh diinput di Tahap 3 (Pusat)** (2026-10-12, ditegaskan ulang user: "PIC Gudang tidak bisa input Harga modem, yang bisa hanyalah Gudang Pusat") — `estimated_value` jadi `prohibited` di Tahap 1 (`WarehouseReturnReceiveController::store()`) & walk-in (`WarehouseCustomerReturnController::store()`); field inputnya DIHAPUS dari view kedua halaman itu, diganti teks "Harga modem retur ditentukan oleh Gudang Pusat". Satu-satunya input harga ada di Tahap 3 (`WarehouseReturnPusatController::store()`, `pusat-receive.blade.php`), digerbangi `Gate::authorize('warehouse_transfer.create')` **dan** diulang lagi di `InventoryReturnTransferService::confirmAtPusat()` sendiri (`abort_unless($actor->hasPermission(...), 403)` + `$pusat->isPusat()` + scope Region actor ke Pop Pusat tujuan) — role `pic_gudang` SENGAJA tidak pegang permission ini (lihat komentar di `RolePermissionSeeder`), jadi 403 di `index()`/`create()`/`store()` ketiganya walau scope-nya `all_pop`. Harga tersimpan di `inventory_transactions.unit_price_snapshot` baris konfirmasi Pusat, disinkronkan ke `DeviceRetrievalLog.estimated_value` (dipakai Laporan Nilai Inventori). Test: `WarehouseReturnToPusatTest` (+5 skenario, termasuk guard permission & scope Region operator Pusat).

**Label asal modem retur** (Migrasi/Ganti Modem/Deaktivasi/Diantar Pelanggan) — `DeviceRetrievalLog::originLabel()`, derivasi dari `source` (`DeviceRetrievalSource::DEAC`/`WALK_IN`/`CREQ_SWAP`) + `task->creqDetail->category` kalau `CREQ_SWAP` (bedain Ganti Modem vs Migrasi). Ditampilkan lewat `<x-warehouse.origin-badge>` di Terima Retur, Kirim ke Pusat, Terima di Pusat, dan Modem Rusak.

**Halaman Modem Rusak** (`/warehouse/damaged`, `WarehouseDamagedStockController`, permission `warehouse.view`, read-only) — listing SN `DAMAGED`/`QUARANTINE`/`SCRAPPED` atau `condition=used_damaged`, gabungan hasil retur rusak (Tahap 3) dan Lapor Rusak barang biasa (`InventoryAdjustmentService::adjustSerialStatus()`).

**Data retur LAMA** (sudah `AVAILABLE` di Region sebelum ADHOC-108) **dibiarkan** — tidak ada migrasi data massal, aturan baru cuma untuk retur baru. Test: `WarehouseReturnToPusatTest`, `WarehouseDamagedStockPageTest`; Tahap 1 diupdate di `DeviceRetrievalDeacToWarehouseTest`/`DeviceRetrievalHistoryAndWalkInTest`.

**Belum dikerjakan** (dicatat, bukan lupa): badge asal belum ditempel di Kelola Stok (modal quick-look) dan Scan Barang — cuma di 4 halaman yang disebut di atas. `<x-warehouse.header>` (nav global) belum punya tab eksplisit untuk Kirim ke Pusat/Terima di Pusat/Modem Rusak — baru ada di `<x-warehouse.returns-nav>` (sub-nav halaman Retur).
- **Riwayat Task FOP** (`/fop-tasks/history/{id}`) untuk kategori Ambil Modem menampilkan laporan yang sama, termasuk foto kondisi alat yang terlampir (sebelumnya jatuh ke "tidak punya laporan lapangan terstruktur").
- **Detail Laporan task DEAC** di halaman Task memakai format laporan pengambilan alat (hasil, modem per SN dengan status transit/diterima, kelengkapan, foto kondisi, catatan/alasan), bukan format Maintenance.

Rancangan & data lama: `docs/plan/warehouse/analisa-riwayat-dan-terima-modem-dari-pelanggan.md`.

**Belum dikerjakan:** BAP, jalur balik barang non-SN (roll/material), backfill massal SN legacy (sengaja tidak — 273 SN kosong, 93 SN dobel), export Excel riwayat, laporan agregat per teknisi.

## 12c. Ownership Modem & Penjualan ke Pelanggan (2026-10-09 / 2026-10-10)

Sumbu baru di SN: `inventory_serials.ownership` (`DeviceOwnership`: `company` / `customer`) — **satu-satunya** penanda apakah modem wajib balik ke gudang saat pelanggan putus. Beda dari `OwnershipMode` (`installable`/`company_asset`), itu sumbu lain, tidak disentuh.

- **Sewa (default)** — `ownership=company`. Modem dipasang lewat Issue → Install seperti biasa, diretur saat DEAC/swap (§12a/§12b).
- **Beli dari Gudang** — SN tetap dari custody teknisi/gudang kita (mekanisme sama dengan Sewa), tapi `installSerial(..., ownership=CUSTOMER)` menandai SN `customer`, lalu `recordSerialSale()` menulis baris `inventory_serial_sales` dengan harga jual. Modem ini TIDAK diretur saat DEAC atau saat swap modem lain (auto-return di `installSerial()` melewati SN `customer`; `InventoryReassignService::pickupSerialFromCustomer()` menolak SN `customer`).
- **Beli Sendiri** — modem dari luar, tidak pernah masuk `inventory_serials`. Hanya tercatat di `customer_devices` (`acquisition_source=beli_sendiri`) via `InventoryService::recordCustomerOwnedDevice()`. Tidak ada tagihan dari kita.

`customer_devices.acquisition_source` (`DeviceAcquisitionSource`: `sewa`/`beli_sendiri`/`beli_gudang`) adalah turunan untuk label/badge di Detail & List Pelanggan. Kombinasi yang valid: `customer` ↔ `beli_gudang`, `company` ↔ `sewa`. Penulisan keduanya di satu transaksi (`installSerial()`).

**DEAC (Ambil Modem) dan SN `customer`.** Daftar wajib tarik hanya SN `company`. Kalau pelanggan semua SN-nya `customer` (atau tidak pernah punya SN sama sekali tapi `acquisition_source=beli_sendiri`), banner "tidak perlu ditarik" muncul dan laporan DEAC bisa disubmit tanpa SN. Kalau campuran (sebagian company), SN company tetap wajib ditarik.

**Laporan Barang Terjual ke Pelanggan** (`warehouse.reports.sold-to-customer`, permission `warehouse_report.sold_to_customer.view`): daftar `inventory_serial_sales`, Region-scoped lewat `customer.pop_id` (`hasAllPopAccess()` / `getAllowedPopIds()`, deny-by-default). Kolom: tanggal, SN, nama barang, pelanggan, region, harga final, sumber (PSB / C-REQ-MTN), diinput oleh. Harga dibaca dari `inventory_serial_sales.price` yang sudah di-write-back dari koreksi CS, jadi selalu sama dengan nominal yang ditagih.

Modem sewa/beli lama (sebelum 2026-10-09) tetap `company`/Sewa — tidak ada backfill, sesuai keputusan.
## 13. Kontrol Anti-Manipulasi

- **Ledger append-only** — `InventoryTransactionObserver` melempar `LogicException` di `updating()`/`deleting()`, tanpa kecuali (termasuk owner). Batasan yang diakui: tidak menangkap bulk query builder update/raw SQL.
- **`unit_price_snapshot`** disalin di titik transaksi terjadi, tidak diquery ulang — histori harga tidak berubah kalau harga master berubah belakangan.
- **Evidence foto wajib** untuk klaim kerugian (lost/damaged/scrapped), ditegakkan di Service.
- **Row locking (`lockForUpdate()`)** di semua titik rawan race: dispatch/receive transfer, issue serial, receive transfer, reassign serial — plus urutan lock item_id yang konsisten (`usort` sebelum lock) untuk mencegah deadlock antar transaction yang menyebut item sama dengan urutan input berbeda.
- **Tanpa approval gate berjenjang** — trade-off eksplisit, lihat §7.

## 14. Laporan Gudang — Rumus Stok Awal/Akhir (`WarehouseStockAsOfService`)

Stok Awal/Akhir **tidak disimpan** di kolom manapun — dihitung ulang tiap request lewat replay ledger `inventory_transactions` (append-only, lihat §13). Stok Awal bulan ini = Stok Akhir bulan lalu secara otomatis, karena sama-sama hasil replay dengan cutoff yang cuma geser maju tiap bulan.

**Rumus dasar**: Stok Awal Region X per tanggal cutoff = SUM semua transaksi Region X yang `created_at < cutoff`, dengan:
- `to_pop_id = X` → **tambah** qty (barang masuk/arrival ke Region X)
- `from_pop_id = X` → **kurang** qty (barang keluar dari Region X)

Beda cara hitung per `tracking_type`:

1. **QUANTITY** (meter kabel, dll) — `quantityAsOf()`:
   ```
   ambil semua baris: WHERE (to_pop_id=X OR from_pop_id=X) AND created_at < cutoff
   kelompokkan per lot_no
   tiap baris to_pop_id=X  → balance[lot] += qty
   tiap baris from_pop_id=X → balance[lot] -= qty
   sisa balance > 0 = Stok Awal lot itu
   ```
   Lot diurut berdasar ID transaksi pertama kali muncul → 2 slot: **Lama** (lot pertama) & **Baru** (lot kedua, kalau ganti harga).

2. **SERIALIZED/ROLL** (modem, dll, per-unit) — `unitsAsOf()`:
   ```
   tiap unit (serial_id/roll_id) dicari transaksi TERAKHIRNYA sebelum cutoff
   kalau baris terakhir itu to_pop_id = X → unit itu dihitung "ada" di Region X
   ```
   Bukan SUM qty, tapi "posisi terakhir tiap unit sebelum cutoff ada di mana".

**Contoh** — item Modem (serialized) transfer ke Region Jetis (id=2) jam `2026-10-01 10:16`, cutoff Stok Awal periode Oktober = `2026-10-01 00:00:00`:
```
query: item=Modem, to_pop_id=2 OR from_pop_id=2, created_at < 2026-10-01 00:00:00
→ 0 baris (transfer confirm jam 10:16 tgl 1, >= cutoff, gak keikut)
→ Stok Awal Oktober = 0 (BENAR — transfer ini masuk kolom "Barang Masuk" Oktober, bukan Stok Awal)
```
Kalau besok (2 Oktober) transfer lagi 10 unit ke Jetis, lalu lihat laporan November (cutoff `2026-11-01 00:00:00`):
```
→ ketemu baris transfer confirm 35 unit (1 Okt) + 10 unit (2 Okt) = 45 baris to_pop_id=2
→ Stok Awal November = 45
```

**Kesalahan paham yang sering muncul**: Stok Awal kosong bulan ini untuk barang yang BARU ditransfer bulan ini **bukan bug** — itu barang baru lahir ledgernya di periode ini, nongol di "Barang Masuk", belum di "Stok Awal". Baru jadi Stok Awal bulan berikutnya.

Item yang punya saldo dari bulan lalu tapi **gak ada pergerakan sama sekali** bulan ini tetap wajib ditampilkan (idle stock) — kalau hilang dari tampilan, itu baru bug (lihat riwayat fix di `WarehouseReportController::buildMovementSummary()`, union `$itemIdsEverTouchedByPop`).
