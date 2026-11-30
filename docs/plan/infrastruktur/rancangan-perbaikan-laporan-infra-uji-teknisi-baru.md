# Rancangan Perbaikan Laporan Infrastruktur — Hasil Uji Teknisi Baru (ADHOC-331)

> Status: **RANCANGAN; §1.5 (Master Barang/T9) dan T5 + T6 SUDAH DIKERJAKAN LOKAL, BELUM COMMIT (2026-11-28)**. Sisa: T1–T4, T7, T8.
> Dipicu permintaan user: "jadi teknisi baru, isi TASK-20261124-000327 · Caruban, pastikan langkah & jumlah ketukan di Chromium". Lanjutan dari ADHOC-330 (`rancangan-rencana-kerja-fop-ke-laporan-teknisi.md`).

## 1. Diagnosa awal — kondisi sekarang

### 1.1 Cara uji

- Chromium headless (Playwright), layar HP 390×844, login sebagai user **Testing** (`testing@gmail.com`, role teknisi) di `http://localhost:8000`.
- Semua POST dicegat (data dev tidak berubah). Karena itu yang diuji adalah **browser sampai Kirim**, bukan penerimaan server.
- Skrip uji ada di scratchpad sesi (`t327_1.mjs`–`t327_3.mjs`). Skrip itu bukan bagian repo.

### 1.2 Data task

| Hal | Isi |
|---|---|
| Task | TASK-20261124-000327 (id 8176), INFR REQ, Cabang Caruban, status **Lapor Nanti**, tim: Testing (lead) |
| FOP | TFOP-20261124-002291, tugas "PEMASANGAN ODP BARU", issue "PASANG ODP BARU", rencana **Belum pasti** |
| Area kerja FOP | Port `PON 1` (Caruban → I1 → DMY-I1-OLT4 → Slot 1 → PON 1) |
| Master Node di bawah PON 1 | `ODP I1-1` (anak PON 1) dan `ODP-I1-2` (anak ODP I1-1, sudah punya koordinat) |
| Master Kabel | `DC-12C-ODP-I1-2-I1-2`, ODP I1-1 → ODP-I1-2, **Aktif**, 48 core, barang Dropcore 12 Core |
| Stok tim | SN: 12 SFP+, 51 router Mikrotik. Qty: patch cord, pigtail, fast connector, sleeve, S-clamp, tray, tiang, isolasi, cable tie, RJ45. Roll: 37 × Dropcore 12 Core. **Tidak ada ODP 8/16 Port maupun Splitter** (barangnya ada di Master Barang, tapi tidak dibawa tim). |

### 1.3 Jalur yang ditempuh teknisi (12 ketukan + 3 ketikan)

| # | Aksi | Yang tampil |
|---|---|---|
| 1 | Login → Task Saya → **Lanjutkan Laporan** | Kartu 000327 paling atas. Ada "KOORDINAT LOKASI 0.0000000, 0.0000000" + tautan Maps |
| — | Halaman laporan | "PASANG ODP BARU", lokasi kerja PON 1, 4 tombol tindakan utama. Tidak ada error JS |
| 2–5 | **Pasang kabel** → buka kotak kabel → pilih satu-satunya kabel → pilih roll (37 opsi) → ketik meter | ✓ Lengkap. Tidak ada peringatan bahwa kabel sudah Aktif |
| 6 | **Pasang barang jaringan** | Langsung ⚠ "ODP belum dipilih. Pilih lokasi atau «Dikosongkan»". Kategori SN di PON 1 cuma "SFP/SFP+ Transceiver" |
| 7–8 | **Lokasi lain** → cari "ODP-I1-2" → pilih hasil | Muncul 6 dropdown bertingkat (POP sampai ODP). Kategori SN di ODP cuma **"Router/Gateway"**. Tidak ada ODP atau Splitter, dan tidak ada penjelasan |
| 9–10 | Barang satuan → Pigtail → jumlah 2 | ✓ Lengkap |
| 11–12 | **Tinjau** → **Kirim laporan & selesaikan task** | Ringkasan otomatis memuat "sisa 1.000 m" dan "sisa 3016 pcs"; nama kabel ditulis dua kali |

Isian yang dikirim browser (dicegat): `cable_install` (kabel 1, roll 242, 120 m) + `install` qty (Pigtail ×2 di `loc_odp=5273`), dengan `kendala_teknis` berisi teks ringkasan di atas.

### 1.4 Temuan dan akar masalahnya

| # | Temuan | Akar masalah (kode) | Dampak |
|---|---|---|---|
| T1 | **Box ODP dan splitter tidak bisa dicatat, tanpa penjelasan.** Daftar SN di ODP malah menawarkan router. Masalah yang sama berlaku di **semua tipe node** (OLT, ODC, Switch, Radio, dan lainnya), bukan cuma ODP | (a) Stok tim memang tidak punya barangnya, dan laporan tidak pernah memberi tahu bahwa barang yang cocok untuk lokasi ini tidak dibawa. (b) `serialsFor()` (`resources/js/task-infrastructure-report.js:683`) meloloskan semua SN ber-`location_kind` `node` yang **tidak punya** `infrastructure_node_type` di Master Barang. Barang seperti itu dianggap cocok di node apa pun. (c) **Data dev 2026-11-26: dari 14 SKU ber-SN berlokasi node, 13 belum punya tipe node**, yaitu Splitter 1:2 sampai 1:32, ODP 8/16 Port, ODC 24 Port, OLT Module GPON, Switch TP-Link/Cisco, Router Mikrotik, dan Radio Ubiquiti. Sudah ada **9.255 SN** dari SKU-SKU itu yang terpasang di node. Saringan tipe node praktis belum pernah bekerja | Pekerjaan inti tidak tercatat, atau teknisi salah memilih barang (router sebagai "box", switch di ODP, dan sebagainya). Laporan tetap lolos tanpa barang yang benar |
| T2 | **Ringkasan dan `kendala_teknis` memuat sisa stok** ("…dari Kabel Dropcore 12 Core · DC-12C-… · sisa 1.000 m", "Pigtail SC/UPC · sisa 3016 pcs") | `rowSummary()`/`assetSummary()` memakai `optionName(this.rolls/items, id)`, yaitu **label dropdown**. Label itu sengaja memuat "sisa …" untuk membantu memilih (payload `rolls`/`items` di `infrastructure-report.blade.php`) | Angka basi tersimpan permanen di laporan dan membingungkan FOP saat verifikasi |
| T3 | **Nama kabel ganda di layar Tinjau**: "Kabel DC-… · Aktif · DC-… · Aktif · …" | Tinjau mencetak `locationLabel()` (yang untuk kabel = `Kabel ${cableLabel}`) **lalu** `assetSummary()` (yang juga diawali `cableLabel`) | Tampilan berantakan dan memanjang di HP |
| T4 | **Pasang kabel pada kabel yang sudah Aktif diterima diam-diam** | `InfrastructureCableService::install()` sengaja menerima kabel Aktif (cuma melewati transisi) supaya laporan tidak buntu, dan JS tidak memberi tanda apa pun | Meter roll bisa tercatat dua kali untuk kabel yang sama (laporan lama + laporan baru) |
| T5 | **Lokasi kerja PON langsung dianggap belum lengkap** untuk Pasang barang. Setelah "Lokasi lain" dan cari, 6 dropdown tetap terbuka | `locationError()` mewajibkan tingkat berikutnya selama `levelEnabled()` (PON punya anak ODP, jadi ODP wajib dipilih atau «Dikosongkan»). Pemilih lokasi menampilkan cascade penuh setiap kali baris tidak mewarisi lokasi (`infra-location-picker.blade.php`) | Teknisi bingung kenapa lokasi dari FOP "salah". Setelah memilih lewat cari, form memanjang ±500px tanpa perlu |
| T6 | **Tugas tidak menyebut ODP mana** | FOP memilih area di PON 1, padahal ODP target sudah ada di Master Node. Form FOP tidak menyarankan memilih titik terdalam | Teknisi menebak (dua ODP di bawah PON 1) |
| T7 | **Kartu Task Saya menampilkan koordinat 0,0** + tautan Google Maps | `own-card.blade.php:22-23`: `$lat = customer?->latitude ?? $task->pop?->latitude`. Koordinat POP Caruban tersimpan `0.0000000` (string tidak kosong, jadi lolos `@if($lat && $lng)`) | Tautan Maps menuju titik nol di laut |
| T8 | **Data kabel janggal**: kode "DC-12C-ODP-I1-2-I1-2", 48 core untuk Dropcore 12 Core | Master Kabel tidak mengecek `core_count` terhadap barang kabel, dan kode lama tidak diperbarui saat ujung berubah | Teknisi ragu apakah itu kabel yang benar |

| T9 | **Laporan menawarkan barang yang pasti ditolak server di node OLT.** Router/ODC/Switch (tanpa tipe node) muncul di dropdown saat lokasi = OLT, lalu ditolak saat Kirim | `InventoryService::assertNodeAcceptsSerialItem()` (:1225) membolehkan node OLT hanya untuk kategori «OLT / OLT Module» dengan tipe node OLT. `serialsFor()` di JS tidak punya aturan ini: barang tanpa tipe dianggap cocok di semua node | Teknisi baru tahu ditolak setelah menekan Kirim |

### 1.5 Sudah dikerjakan: tampilan "Tempat Pemasangan" di Master Barang (2026-11-26, permintaan user)

**Kondisi sebelumnya:** dua dropdown terpisah dengan urutan terbalik ("Tipe Node Tujuan" di atas, "Posisi Pemasangan" di bawah), padahal tipe node hanya bermakna bila posisinya Node. Opsi Node muncul dua kali ("Node/perangkat (bawaan)" dan "Node/perangkat (OLT, Switch, ODP, …)"). Label "Fleksibel (selain komponen OLT)" tidak menjelaskan aturannya. Tipe Slot/PON/Port ikut ditawarkan sebagai tipe node padahal tidak pernah cocok. Blok tampil untuk semua barang operasional (termasuk Kuantitas/Roll). Kunci "ada SN terpasang" baru ketahuan saat simpan ditolak.

**Sekarang** (`resources/views/master/items/partials/infrastructure-placement.blade.php`, menggantikan `infrastructure-location-kind.blade.php` dan blok tipe node di `create`/`edit`): **satu dropdown "Dipasang di"** — dua dropdown lama ternyata satu fungsi (membatasi lokasi), keputusan user 2026-11-26:

| Pilihan | Disimpan sebagai (kolom lama, tanpa migrasi) | Artinya |
|---|---|---|
| Semua node (OLT, ODP, Switch, Slot, PON, …) | kind kosong/`node`, tipe kosong | Node mana pun, **termasuk OLT, Slot, PON** |
| OLT / ODP / Switch Mini POP / Server Utama | kind kosong/`node`, tipe = itu | Hanya node tipe itu. Label tipe `olt_chassis` ditulis "OLT" |
| Slot (kartu/modul) / PON / Port (SFP/transceiver) | kind `slot` / `port` | Masuk soket; satu aset per soket; Slot OLT tetap khusus modul OLT |
| Mini POP / POP Cabang | kind `mini_pop` / `pop` | Langsung di POP |

Blok aktif hanya untuk Aset Infrastruktur ber-SN; form Ubah menampilkan "Terkunci: N SN …" dan dropdown dikunci bila ada SN terpasang.

**Aturan server ikut diubah (keputusan user 2026-11-26)** supaya pilihan di atas tidak ambigu:
- Node OLT (`olt_chassis`) **tidak lagi** khusus kategori «OLT / OLT Module» satu SN — menerima barang "OLT" atau "Semua node", boleh banyak SN. Aturan khusus tinggal untuk `olt_card` lama. (`InventoryService::assertNodeAcceptsSerialItem()`)
- "Semua node" (`Item::installsOnAnyNode()`) lolos di lokasi Node, Slot, dan PON; barang ini tidak menempati soket, jadi kartu/SFP tetap bisa masuk (`positionOccupied()` hanya menghitung barang ber-posisi Slot/Port).
- `serialsFor()` laporan memakai aturan yang sama → **T9 selesai**: tidak ada barang yang tampil lalu ditolak saat Kirim.

Test: `MasterItemInfrastructureLocationKindTest` (9), `MasterItemInfrastructureOwnershipTest` (12), `ExactInfrastructureAssetLocationTest` (17, +2: Semua node di OLT/Slot/PON tanpa memblokir soket; barang OLT non-modul banyak SN), `TaskInfrastructureHierarchicalLocationTest` (44), `InfrastructureLocationOptionsTest` (22), `TaskInfrastructureDeployReportTest` (38), JS laporan (25, +1). Dicek di Chromium 390px, tanpa error JS.

## 2. Keputusan yang diusulkan (tandai bila mau diubah)

1. **T1 (semua tipe node, koreksi user 2026-11-26):** untuk lokasi node tipe apa pun, bila stok tim tidak punya SN yang cocok untuk tipe node itu, laporan memberi tahu dengan menyebut tipenya, misalnya "Tidak ada barang untuk ODP / OLT / ODC di stok tim". Laporan **tidak memblokir**, karena bisa saja pekerjaan hari itu memang hanya kabel dan aksesoris.
2. **T1b (semua tipe node):** di lokasi node, SN **hanya ditawarkan bila tipe node barangnya sama dengan tipe node lokasi**. Ini berlaku untuk ODP, OLT, ODC, Switch, dan semua tipe lain. Barang tanpa tipe node tidak lagi dianggap cocok di mana saja.
3. **T1c (syarat T1b): Master Barang diisi tipe node dulu.** 13 SKU di atas diisi tipe node-nya sebelum T1b aktif. Ini perubahan data master, jadi user yang menentukan pemetaannya (usulan di §3.2) dan memberi konfirmasi. SN yang sudah terpasang **tidak diubah**: saringan hanya memengaruhi pilihan pemasangan baru.
4. **T1e (keputusan user 2026-11-26): satu barang boleh punya beberapa posisi pemasangan.** Hierarki di sini tidak memakai ODC, JC, dan sejenisnya. Komponen yang tidak punya tipe node sendiri (ODC 24 Port, Router, Radio, dan komponen sejenis) dipasang di **OLT**, atau boleh juga di **Slot** atau **PON**. Satu SKU dengan satu posisi (model sekarang) tidak cukup lagi. Rancangannya ada di §3.2a.
5. **T1d (masa transisi):** selama masih ada SKU tanpa tipe node, SN-nya tetap tampil, tapi di kategori terpisah **"Tipe belum diatur di Master Barang"** dengan peringatan. Teknisi tidak macet, dan FOP/Gudang tahu barang mana yang perlu dilengkapi. Kategori ini hilang dengan sendirinya begitu semua SKU terisi.
6. **T4:** cukup **peringatan**, bukan penolakan, supaya tidak mengulang kebuntuan 000327 (lihat komentar `InfrastructureCableService::install()`).
7. **T6 dan T8** adalah sisi FOP dan data master, sehingga masuk **fase 2** setelah fase 1 dirasakan teknisi.

## 3. Rancangan

### Fase 1 — laporan teknisi (urutan kerja)

**3.1 T1 — barang yang cocok tidak dibawa tim (semua tipe node)**
- JS: fungsi baru `noMatchingSerialNotice(row)`. Untuk lokasi akhir bertipe node apa pun, bila `serialsFor(row)` kosong, baris menampilkan kotak info di bawah "Kategori barang" dengan nama tipe node dari Master Tipe Node, misalnya: *"Tidak ada barang untuk **ODP** di stok tim. Minta Gudang Issue barangnya dulu, lalu buka laporan ini lagi. Kabel dan aksesoris tetap bisa dicatat sekarang."*
- Teks yang sama berlaku untuk lokasi Slot (kartu/modul) dan Port (SFP), yang sekarang hanya bertuliskan "Tidak ada SN yang dibawa tim yang cocok dengan lokasi ini". Pesannya disatukan menjadi satu fungsi, satu kalimat.
- Laporan **Lapor Nanti** bisa dibuka lagi, jadi teknisi tidak kehilangan pekerjaan bila kembali setelah Issue. Draft form tidak ada; teks cukup menyebut "buka laporan ini lagi".
- Teks tugas (mis. "PASANG ODP") **tidak** dibaca dengan regex. Pemicunya cukup lokasi yang dipilih dan isi stok tim, supaya tidak rapuh.

**3.2 T1b/T1c/T1d — SN harus sesuai tipe node lokasi**
- **Data dulu (T1c).** Usulan pemetaan tipe node untuk 13 SKU, menunggu konfirmasi user:

  Tipe node yang ada sekarang (`NetworkNodeTypeSeeder`): `server`, `switch_mini_pop`, `olt_chassis`, `odp`, `olt_slot`, `olt_pon`, `switch_slot`, `switch_port` (+ `olt_card` lama). **Tidak ada tipe ODC, Router, atau Radio.**

  | SKU | Posisi pemasangan |
  |---|---|
  | ODP 8 Port, ODP 16 Port | ODP |
  | Splitter 1:2 sampai 1:32 | ODP |
  | Switch TP-Link 24 Port, Switch Cisco 8 Port | Switch Mini POP |
  | OLT Module GPON 8 Port | Slot (jalur kartu/modul) |
  | ODC 24 Port, Router Mikrotik RB750Gr3, Radio Ubiquiti PowerBeam M5 (dan komponen sejenis: JC dan lainnya) | **OLT, Slot, PON** (keputusan user, T1e) |

  Pemetaan baris pertama sampai keempat masih usulan model dan perlu dicentang user saat review.
- Pengisian lewat Master Barang (UI baru di §3.2a) atau satu command sekali jalan, setelah user setuju. SN yang sudah terpasang tidak disentuh.

**3.2a T1e — banyak posisi pemasangan per barang**

*Kondisi sekarang:* satu SKU = satu `infrastructure_location_kind` (pop / mini_pop / node / slot / port) + satu `infrastructure_node_type_id` (hanya bermakna bila kind = node). Penjaga ada di tiga tempat: `InventoryService::assertSerialItemFitsLocation()` (server, `InfrastructureLocationKind::matchesLocation()` + `assertNodeAcceptsSerialItem()`), `serialsFor()` (JS), dan `ItemController` (Master Barang). Master Barang **menolak mengganti** tipe node maupun posisi selama ada SN `deployed` (`ItemController.php:267`, `:286`). Dengan 9.255 SN terpasang, T1c tidak bisa dikerjakan lewat UI tanpa perubahan aturan ini.

*Rancangan:*
- **Data:** satu kolom baru `items.infrastructure_positions` (JSON, daftar string). Isinya kode posisi, yaitu jenis lokasi `pop`, `mini_pop`, `slot`, `port`, **atau** kode tipe node (`olt_chassis`, `odp`, `switch_mini_pop`, …) untuk lokasi node. Contoh: router = `["olt_chassis", "slot", "port"]`, ODP = `["odp"]`. Dipilih kolom JSON, bukan tabel pivot: daftarnya pendek, selalu dibaca bersama barangnya, dan tidak pernah di-query lintas barang.
- **Migrasi isi:** `location_kind` + `node_type_id` lama diubah menjadi satu entri. `node` tanpa tipe menjadi `[]` (= "belum diatur", jalur transisi T1d). Dua kolom lama dibiarkan dulu (dibaca sebagai fallback), lalu dihapus di task terpisah setelah semua jalur memakai kolom baru. Supaya tidak ada dua sumber kebenaran, **hanya kolom baru yang ditulis** sejak migrasi.
- **Satu fungsi pencocok:** `Item::fitsLocation(InfrastructureLocation)` di PHP dan `serialFits(serial, location)` di JS, dengan aturan yang sama. Lokasi node cocok bila tipe node lokasi ada di daftar; slot/port/pop/mini_pop cocok bila kode jenisnya ada di daftar. `assertSerialItemFitsLocation()` dan `serialsFor()` memanggil fungsi ini, tidak menulis aturan sendiri.
- **Master Barang:** field "Posisi pemasangan" + "Tipe node" diganti satu grup centang **"Boleh dipasang di"** (POP, Mini POP, setiap tipe node, Slot, PON/Port).
- **Aturan ubah saat SN terpasang (pengganti penolakan lama):**
  - **Menambah** posisi atau mengisi dari kosong: selalu boleh, karena tidak membuat SN terpasang jadi salah tempat.
  - **Menghapus** posisi: ditolak hanya bila masih ada SN `deployed` di posisi itu. Pesannya menyebut jumlah SN dan posisinya.
- **Payload laporan:** `serials[].positions` menggantikan `location_kind` + `item_node_type_code`.
- **Saringan (T1b).** `serialsFor()`: untuk `location.kind === 'node'`, syaratnya `serial.item_node_type_code === tipe node lokasi`. Aturan yang sama dipakai di jalur "Titik jaringan lama" (`legacy_type_id`).
- **Transisi (T1d).** SN dari SKU tanpa tipe tetap tampil di lokasi node, tapi dikelompokkan ke kategori **"Tipe belum diatur di Master Barang"** (urutan paling bawah, dengan peringatan kecil). Begitu semua SKU terisi, kategori ini tidak muncul lagi tanpa perlu mengubah kode.
- **Server.** Penjaga yang sama di jalur simpan (`InventoryService::deploySerialAt()` atau validasi laporan): tipe node barang harus sama dengan tipe node lokasi bila barang punya tipe. Barang tanpa tipe tetap diterima selama transisi. Perlu dicek dulu penjaga yang sudah ada supaya aturan browser dan server tidak berbeda.

**3.3 T2 — ringkasan tanpa sisa stok**
- Payload `rolls`/`items` mendapat field `name` (tanpa "sisa"): roll = `{barang} · {kode roll}`, item = `{barang}`. Field `label` tetap dipakai dropdown.
- `rowSummary()`/`assetSummary()` memakai `name`. Pola ini sama dengan `cables[].name` (ADHOC-330 §3.6).

**3.4 T3 — nama kabel tidak ganda**
- Layar Tinjau: untuk baris kabel, cetak satu baris saja, yaitu `Kabel {name} · {status}` lalu `{roll name} · {meter} m`. `locationLabel()` tidak lagi dicetak terpisah untuk tindakan kabel.

**3.5 T4 — peringatan kabel sudah Aktif**
- JS `rowWarning(row)` (bukan `rowError`, karena tidak memblokir): `cable_install` pada kabel ber-status `aktif` menampilkan ⚠ *"Kabel ini sudah tercatat Aktif. Isi meter hanya untuk kabel yang benar-benar ditarik di pekerjaan ini; untuk menyambung ulang pakai «Perbaikan kabel»."*
- Peringatan ikut tampil di layar Tinjau.

**3.6 T5 — lokasi tidak terasa "salah", form tidak memanjang** — **SELESAI 2026-11-28.** Implementasi: `pendingLevel()`, `locationComplete()`, `locationCompact()`, `stopHere()` (= `none` pada tingkat berikut), `canStopHere()` (tidak di tingkat Cabang), `searchDeeper()`, `editLocation()` di `task-infrastructure-report.js`; flag baris `location_editing`/`manual_open`. Partial `infra-location-picker.blade.php`: kotak saran kuning, baris ringkas "Lokasi: … ✓ · Ganti", dropdown di balik «Pilih bertingkat». Pesan `locationError()` jadi "ODP belum dipilih — cari ODP-nya, atau pilih «Di PON 1 saja»."
- Baris yang mewarisi lokasi kerja di tingkat PON, lalu butuh ODP: pesan diganti menjadi *"Pilih ODP tempat barang dipasang"*, dan kotak **Cari lokasi** langsung tampil di baris itu (bukan disembunyikan di balik "Lokasi lain").
- Setelah lokasi dipilih lewat **Cari**, baris menampilkan satu baris "Lokasi: ODP-I1-2 · Ubah". Cascade 6 dropdown hanya muncul bila menekan **Ubah**. Input `loc_*` tetap di DOM (pola sama dengan §3.7 ADHOC-330).
- Target tinggi: baris Pasang barang di ODP turun ±500px.

**3.7 T7 — koordinat 0,0 disembunyikan**
- `own-card.blade.php`: anggap koordinat kosong bila `(float) $lat === 0.0 && (float) $lng === 0.0`. Kartu INFR tanpa koordinat sah tidak menampilkan blok koordinat maupun tautan Maps.
- Perlu dicek juga apakah tempat lain membaca `pop.latitude` dengan pola yang sama (detail task, peta).

### Fase 2 — sisi FOP dan data (setelah fase 1 dirasakan)

- **T6 (SELESAI 2026-11-28, ditarik ke depan atas permintaan user):** `infraScopeDeeper()`/`pickInfraScopeDeeper()`/`infraPlanNeedsCable()` di `fop_tasks/index.blade.php` — opsi tingkat berikut sudah dimuat dropdown "Pilih manual", jadi tanpa fetch tambahan; hanya INFR, mode Titik. Rancangan awal: form FOP INFR menyarankan *"PON 1 punya 2 ODP — pilih ODP target supaya teknisi tidak menebak"* bila area dipilih di PON/port yang memiliki ODP. Ini saran, bukan wajib (area tetap opsional, sesuai keputusan ADHOC-330).
- **T8:** Master Kabel memberi peringatan saat `core_count` ≠ jumlah core di nama atau atribut barang kabel. Kode kabel dibiarkan; menggantinya otomatis berisiko memutus jejak.

## 4. Test yang ditambahkan

| Temuan | Test |
|---|---|
| T1, T1b, T1d | JS (data provider beberapa tipe node, mis. ODP/OLT/ODC/Switch): stok tim tanpa barang bertipe itu → info menyebut nama tipe. SN bertipe lain tidak ditawarkan. SN tanpa tipe tampil di kategori "Tipe belum diatur di Master Barang". PHP: pasang SN bertipe Switch di lokasi ODP ditolak server; SN tanpa tipe masih diterima (transisi) |
| T1e | Unit/Feature: router dengan `["olt_chassis","slot","port"]` ditawarkan dan diterima server di OLT, Slot, dan PON, tapi ditolak di ODP. Migrasi isi: kind+tipe lama menjadi satu entri, node tanpa tipe menjadi `[]`. Master Barang: menambah posisi saat ada SN terpasang diterima; menghapus posisi yang masih dipakai SN ditolak dengan jumlah SN; menghapus posisi yang tidak dipakai diterima |
| T1c | Bila diisi lewat command: idempotent, hanya menyentuh `items.infrastructure_node_type_id` yang masih kosong, tidak mengubah `inventory_serials` |
| T2 | JS: ringkasan dan `kendala_teknis` tidak mengandung "sisa" untuk baris roll dan qty |
| T3 | JS: teks Tinjau baris kabel memuat nama kabel tepat sekali |
| T4 | JS: `rowWarning` muncul untuk `cable_install` pada kabel `aktif`, tidak untuk `rencana`/`gangguan`, dan tidak memblokir `rowError` |
| T5 | JS: baris warisan PON yang butuh ODP menampilkan Cari; setelah memilih hasil cari, cascade tertutup dan `locationInputs()` tetap lengkap |
| T7 | Feature: kartu Task Saya dengan POP berkoordinat 0,0 tidak memuat "Koordinat Lokasi" maupun tautan Maps |
| Regresi | `TaskInfrastructureHierarchicalLocationTest`, `TaskInfrastructureDeployReportTest`, `RencanaKerjaFopLaporanInfraTest`, JS `task-infrastructure-report.test.mjs` |

Setelah fase 1, uji ulang di Chromium dengan skenario yang sama (§1.3). Targetnya: ketukan tidak bertambah (≤12), info T1 terlihat, ringkasan bersih, tanpa error JS.

## 5. Risiko

- **T1b mengubah daftar SN di semua tipe node.** 13 dari 14 SKU belum bertipe, jadi tanpa T1c dan T1d hampir semua SN hilang dari dropdown. Mitigasi: T1d (kategori transisi) ikut dirilis bersama T1b, dan T1c dikerjakan sebelum atau bersamaan. Urutan rilis: T1d + T1b → isi T1c → kategori transisi hilang sendiri.
- **Pemetaan posisi yang salah** membuat teknisi tidak bisa memilih barang yang benar. Mitigasi: pemetaan dikonfirmasi user. Menambah posisi selalu boleh (§3.2a), jadi koreksinya mudah.
- **T1e menyentuh penjaga pemasangan pusat** (`assertSerialItemFitsLocation()`), yang dipakai semua jalur deploy, registrasi barang lama, dan koreksi. Wajib menjalankan test terdampak: `TaskInfrastructureDeployReportTest`, `TaskInfrastructureHierarchicalLocationTest`, test registrasi aset infrastruktur, dan test Master Barang.
- **Dua kolom lama masih ada selama transisi.** Bila ada jalur yang lupa dipindah, aturan browser dan server bisa berbeda. Mitigasi: cari semua pemakai `infrastructure_location_kind`/`infrastructure_node_type_id` (sekarang: `ItemController`, `InfraAssetRegistrationController`, `InventoryService`, `Item`, enum, `infrastructure-report.blade.php`, view Master Barang) dan pindahkan semuanya dalam task ini.
- **Data produksi bisa berbeda dari dev** (angka 13 SKU / 9.255 SN dari DB dev). Hitungan diulang di produksi sebelum T1c.
- **T5 mengubah pemilih lokasi** yang dipakai semua baris. Wajib menjaga input `loc_*` tetap terkirim (pola `x-show`, bukan `x-if`).
- **T7:** POP yang memang belum punya koordinat akan kehilangan blok koordinat. Itu yang diinginkan, tapi FOP perlu tahu untuk mengisi koordinat POP.

## 6. Di luar cakupan

- Membuat node ODP baru dari laporan teknisi (tetap lewat Master Node oleh FOP).
- Paket atau template tindakan (dibuang di ADHOC-329, jangan dihidupkan sebagian).
- Draft laporan tersimpan otomatis.

## 7. Rujukan kode

- `resources/js/task-infrastructure-report.js`: `serialsFor()` :683, `rowSummary()` :136, `locationLabel()` :485, `locationError()` :509, `assetSummary()` :812, `cableLabel()` :532
- `resources/views/tasks/infrastructure-report.blade.php`: payload `rolls`/`items`/`cables`, blok Tinjau
- `resources/views/tasks/partials/infra-location-picker.blade.php`
- `resources/views/tasks/partials/own-card.blade.php:22-23, 102`
- `app/Services/InfrastructureCableService.php::install()`
- `app/Services/InventoryService.php::deploySerialAt()`, `assertSerialItemFitsLocation()` :653
- `app/Enums/InfrastructureLocationKind.php::matchesLocation()`
- `app/Http/Controllers/Master/ItemController.php` :152-153, :262-289 (penolakan ganti posisi/tipe selama SN terpasang)
- `app/Http/Controllers/Network/InfraAssetRegistrationController.php` :43
- `resources/views/master/items/partials/infrastructure-location-kind.blade.php`, `create`/`edit`
- `database/seeders/NetworkNodeTypeSeeder.php` (daftar tipe node: tidak ada ODC/JC/Router/Radio)
