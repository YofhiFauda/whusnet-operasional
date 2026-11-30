# Rancangan Identitas Ruas Kabel (Master Kabel Infrastruktur) — ADHOC-326

> Status: **DIIMPLEMENTASI 2026-11-25** (konfirmasi dijawab, lihat §2.1). Kode belum di-commit; ringkasan & sisa di baris ADHOC-326 `docs/TASKS.md`.
> Dibuat 2026-11-25. Lanjutan diskusi 2026-11-17 (kabel `DC-8C-POPA-OLTA`) dan
> kasus TASK-20261124-000327 (sambung kabel ODP A → ODP B).
> Prasyarat yang sudah ada: ADHOC-325 (ODP bertingkat — ODP boleh berinduk ODP).

---

## 1. Diagnosa awal — kondisi sekarang

### 1.1 Kabel tidak punya identitas

Di sistem, "kabel" hanya muncul sebagai **barang gudang ber-roll** (`items.tracking_type = roll`,
mis. `DC-12C`, `KBL-…`) dan **roll fisiknya** (`inventory_rolls.roll_code`). Tidak ada tabel
atau master untuk **ruas kabel terpasang** di lapangan (kabel 8 core dari ODP A ke ODP B).

Satu pekerjaan kabel A → B saat ini tercatat sebagai potongan-potongan yang tidak saling terhubung:

| Yang tercatat | Di mana | Isi | Kekurangan |
|---|---|---|---|
| Meter terpakai | `inventory_transactions` DEPLOY (`roll_id`, `qty`) + — sejak B1 ADHOC-324, belum commit — `infrastructure_balances` di **satu node** lokasi baris laporan | "50 m dari roll R-001 di ODP A" | Tidak tahu kabel yang mana, ujung lainnya ke mana. Node pencatat tergantung pilihan teknisi (A, B, atau PON) |
| Ujung sambungan | `task_infrastructure_actions.end_from_*` / `end_to_*` (opsional, hanya baris pasang roll) | "dari PON 1 ke ODP A" | Per laporan, bukan identitas. Pilihan ujung (`endOptions()` di `task-infrastructure-report.js`) **hanya titik di jalur lokasi sendiri** — ODP B yang bersaudara tidak bisa dipilih |
| Sambungan port | `network_port_assignments` (port ODP A → node/port ODP B) | "port A-3 → ODP B port 1" | Tanpa meter, tanpa identitas kabel; aksi `port_connect` tidak menyentuh gudang |
| Hubungan pasok | `network_nodes.parent_id` (B anak A, ADHOC-325) | "B disuplai A" | Logis, bukan fisik — tidak tahu lewat kabel apa |

### 1.2 Akibat di lapangan

1. **FOP tidak bisa menjadwalkan pekerjaan ke kabel.** Yang bisa dipilih hanya area node
   (Mini POP/OLT/Slot/PON/ODP). "Perbaiki kabel A–B yang putus" harus diterjemahkan FOP ke area
   node — sumber salah pilih area (temuan 2026-11-24/25).
2. **Teknisi tidak bisa melapor per kabel.** Meter roll menempel di satu node; laporan berikutnya
   (perbaikan, bongkar) tidak bisa merujuk kabel yang sama.
3. **Tidak ada riwayat per kabel** — kapan dipasang, berapa meter total, berapa kali gangguan.
4. **Kode kabel lapangan** (label fisik `DC-8C-POPA-OLTA`) tidak punya tempat di sistem; kode gudang
   (`roll_code`) mengidentifikasi **barang di gudang**, bukan kabel terpasang.

### 1.3 Akar masalah

Model infrastruktur hanya punya **titik** (`network_nodes`, pohon `parent_id`) dan **barang**
(serial/qty/roll). **Garis** (kabel antar dua titik) tidak dimodelkan — dulu sengaja: tipe node
`backbone/feeder/drop_cable` dihapus 2026-10-21 karena kabel bukan level pohon. Keputusan itu benar
(kabel bukan titik), tapi penggantinya — kabel sebagai **edge** — belum dibuat.

---

## 2. Keputusan user (2026-11-25)

| # | Pertanyaan | Keputusan |
|---|---|---|
| 1 | Kode kabel | **Diketik manual di Master Kabel** (identitas infrastruktur). Kode gudang (`roll_code`/kode barang) tetap terpisah, hanya untuk identifikasi barang gudang |
| 2 | Ujung kabel | **Sampai node**: "kabel ini dari ODP A ke ODP B". Port & core **ditunda** ("disimpan dulu, siapa tahu butuh") → fase 2 |
| 3 | Data kabel lapangan untuk import | **Belum ada** → tanpa import; kabel dicatat lewat Master Kabel |
| 4 | Task | **Task baru: ADHOC-326** |

### 2.1 Konfirmasi lanjutan (2026-11-25)

| # | Usulan | Jawaban user | Akibat di rancangan |
|---|---|---|---|
| 1 | A = pemasok, B = penerima; hanya ODP→ODP yang mengubah pohon | **"tidak hanya untuk ODP saja"** | Arah A→B berlaku untuk **semua** jenis node (§3.5) |
| 2 | Meter dicatat sebagai saldo di node ujung A | **"tercatat dari A ke B menggunakan kabel abc sepanjang 250 m"** | Meter milik **kabel itu sendiri**, bukan node mana pun (§3.3) |
| 3 | Ujung terkunci setelah aktif | **Ya** | Tetap (§3.4) |
| 4 | Kode unik per Cabang | **Setuju** | Tetap (§3.2) |
| 5 | Kolom `end_from_*`/`end_to_*` lama dipertahankan | **"ganti juga, ga ada data lama"** | Kolom + isian "Ujung sambungan" **dihapus**, diganti kabel (§3.7). Dicek 2026-11-25: 0 baris berisi di DB dev |

---

## 3. Rancangan

### 3.1 Konsep

```
Titik  (network_nodes, pohon parent_id)      ← sudah ada
Barang (serial/qty/roll, ledger gudang)      ← sudah ada
Garis  (infrastructure_cables, ujung A ↔ B)  ← BARU: Ruas Kabel
```

Ruas kabel = **edge**, bukan level pohon. Pohon tetap menjawab "siapa menyuplai siapa"
(kapasitas PON, area kerja, jalur pelanggan); ruas kabel menjawab "lewat kabel fisik apa,
sepanjang berapa, kondisinya bagaimana".

### 3.2 Tabel `infrastructure_cables` (baru)

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | PK | |
| `pop_id` | FK `pops` (Cabang), wajib | Scope POP. Kedua ujung wajib di Cabang ini |
| `code` | string(60), wajib | **Diketik manual** (label fisik). Unik per Cabang: `unique(pop_id, code)` |
| `cable_item_id` | FK `items`, nullable | Jenis kabel dari master barang (mis. `DC-12C`) — **bukan** roll tertentu |
| `core_count` | smallint, nullable | Informasi; terisi otomatis dari jenis bila ada, boleh diubah |
| `end_a_node_id` | FK `network_nodes`, wajib | Ujung **pemasok** (sisi sumber sinyal) |
| `end_b_node_id` | FK `network_nodes`, wajib | Ujung **penerima**. `end_a ≠ end_b` |
| `design_length_m` | decimal, nullable | Panjang rencana (catatan FOP); panjang terpasang dihitung dari ledger |
| `status` | string(20), enum `CableStatus` | `rencana`, `aktif`, `gangguan`, `dibongkar` |
| `notes` | text, nullable | |
| `created_by`, `updated_by` | FK users | |
| timestamps | | |

Index: `(pop_id, status)`, `(end_a_node_id)`, `(end_b_node_id)`.

Enum baru `App\Enums\CableStatus` (jangan string literal).

**Tidak dibuat sekarang** (keputusan #2): `end_a_port_id`, `end_b_port_id`, tabel core. Bisa
ditambah kolom nullable di fase 2 tanpa migrasi data berat.

### 3.3 Kolom tambahan di tabel yang ada

| Tabel | Kolom | Guna |
|---|---|---|
| `fop_tasks` | `scope_infrastructure_cable_id` (nullable) | FOP menjadwalkan ke kabel |
| `task_infrastructure_actions` | `infrastructure_cable_id` (nullable) | Laporan per kabel |
| `inventory_transactions` | `infrastructure_cable_id` (nullable) | Meter roll per kabel (ledger) |

| `infrastructure_balances` | `infrastructure_cable_id` (nullable) | Kabel = **lokasi saldo** sendiri (konfirmasi #2) |

**Meter milik kabel, bukan node** (konfirmasi #2). Catatan yang dihasilkan:

```
ODP I1-1 → ODP-I1-2 · kabel DC-8C-I1-1-I1-2 · jenis DC-8C (barang gudang) · terpasang 250 m
```

- Ledger DEPLOY meter roll membawa `infrastructure_cable_id`; lokasi transaksi = kabel.
- Saldo `infrastructure_balances` memakai kabel sebagai lokasi: `location_key = cable:{id}`
  (pola `location_key` B1 ADHOC-324). Saldo **tidak** ditulis ke node ujung A/B — kalau
  ditulis juga, meter terhitung dua kali.
- "Terpasang 250 m" = saldo kabel (DEPLOY − RETRIEVE); riwayat = ledger ber-kabel.
- **Wajib diselaraskan dengan ADHOC-324 (B1, belum commit)**: saat ini roll menulis saldo di node
  lokasi baris. Pemakaian roll **yang memilih kabel** pindah ke lokasi kabel; pemakaian roll tanpa
  kabel (jika masih diizinkan) tetap aturan B1.

### 3.4 Master Kabel (menu Jaringan, di samping Master Node)

Pola halaman mengikuti CLAUDE.md (mutasi = halaman create tersendiri, PRG ke `show`):

- **Daftar** `/network/cables`: filter Cabang (POP scope), status, cari kode/ujung. Paginasi DB.
- **Tambah** `/network/cables/create`: Cabang, **kode (manual)**, jenis kabel (opsional, dari
  barang kategori kabel), core, **ujung A & ujung B** (komponen "Cari titik" yang sudah ada,
  dibatasi Cabang), panjang rencana, catatan. Status awal `rencana`.
- **Detail** `/network/cables/{cable}`: ujung A → B, status, meter terpasang (ledger), riwayat
  task/laporan, tombol ubah status (inline toggle, pola #3).
- **Ubah**: kode, jenis, core, catatan, ujung (hanya selama `rencana`; setelah `aktif` ujung
  terkunci — ganti ujung = bongkar + kabel baru, supaya riwayat tidak menyesatkan).

Validasi (satu tempat: `InfrastructureCableService`):
- kedua ujung node nyata di Cabang `pop_id` (`Pop::resolveCabangId`), bukan posisi Slot;
- kode unik per Cabang;
- tidak boleh dua kabel **aktif** dengan pasangan ujung yang sama (cegah dobel input).

### 3.5 Hubungan dengan pohon (ADHOC-325)

Arah kabel **A = pemasok → B = penerima**, berlaku untuk **semua jenis node** (konfirmasi #1),
bukan hanya ODP→ODP.

Saat kabel diaktifkan (status `rencana → aktif` lewat laporan Pasang Kabel), bila B belum anak A:

1. Sistem mencoba **memindah B ke bawah A** lewat `NetworkNodeService::move()` — satu jalur dengan
   Master Node, jadi semua penjaga ikut: aturan tipe (`network_node_type_rules`, termasuk ODP→ODP
   ADHOC-325), anti siklus, Slot/PON/Port tidak bisa dipindah, scope Cabang aktor, audit `move`.
2. Syarat tambahan sebelum mencoba: B **belum disuplai kabel aktif lain** (satu penerima = satu
   pemasok), dan kedua ujung satu Cabang.
3. Kalau aturan tipe **tidak mengizinkan** B di bawah A (mis. B perangkat yang wajib ditambat ke
   Mini POP), kabel **tetap tercatat aktif** — pohon tidak diubah, laporan menampilkan
   keterangan "posisi B di Master Node tidak berubah karena jenis node". Alasannya: kabel fisik
   sudah terpasang; menolak laporan mengulang kebuntuan TASK-20261124-000327.

`canAdoptOdp()` (ADHOC-325) diganti/diperluas menjadi pemeriksaan umum di
`InfrastructureCableService`, dipakai juga oleh Sambung Port — satu aturan, satu tempat.

### 3.6 FOP — menjadwalkan ke kabel

Form Task FOP O-REQ/INFR-REQ, di atas "Titik yang dikerjakan":

```
Yang dikerjakan:  ( ) Titik jaringan   (•) Kabel
Kabel *  [ 🔍 DC-8C-I1-1-I1-2 ]
✅ Teknisi bekerja di kabel DC-8C-I1-1-I1-2
   ODP I1-1 → ODP-I1-2 (Caruban › I1 › OLT4 › PON 1)
```

- Memilih kabel **mengisi area kerja otomatis** = leluhur bersama terdekat kedua ujung
  (contoh: PON 1), supaya teknisi bisa mencatat di kedua ujung. FOP tidak memilih area manual.
- Disimpan: `scope_infrastructure_cable_id` + akar scope hasil hitung (kolom scope yang ada).

### 3.7 Laporan teknisi — aksi per kabel

Tiga aksi baru di laporan infrastruktur (mengikuti pola baris aksi yang ada):

| Aksi | Isian | Efek |
|---|---|---|
| **Pasang kabel** | kabel (default: kabel task), roll + meter | Ledger DEPLOY ber-`infrastructure_cable_id`; status `rencana → aktif`; adopsi ODP (§3.5) |
| **Perbaikan kabel** | kabel, meter tambahan (opsional, roll), catatan | Ledger bila ada meter; status `gangguan → aktif` |
| **Bongkar kabel** | kabel, catatan | Status `→ dibongkar` (meter kembali/afkir: fase 2) |

- Ujung A/B diambil **dari master kabel** — teknisi tidak memilih ujung lagi.
- **Dihapus** (konfirmasi #5, tanpa data lama): isian "Ujung sambungan dari/ke" di form laporan
  (`endOptions()`), validasi `end_from`/`end_to`, `InfrastructureReportLocationParser::parseEnd()`,
  dan kolom `task_infrastructure_actions.end_from_*`/`end_to_*` (migrasi drop). Pemakaian roll di
  laporan infrastruktur **wajib memilih kabel** — itulah pengganti ujung sambungan.
- Satu aturan satu tempat: `InfrastructureCableService` (transisi status) dipanggil
  `TaskInfrastructureActionService` — controller tetap tipis.

### 3.8 RBAC & scope

- Feature baru `network_cables` × action `view`, `create`, `update` (dari tabel features/actions,
  `PermissionGeneratorService`, bukan hardcode).
- Role Matrix awal: `owner`/`atasan`/`fop` = view+create+update (sama dengan `network_nodes`);
  `teknisi` = view. Ditetapkan lewat `RolePermissionSeeder`, bukan permission langsung ke user.
- Semua query kabel lewat `EffectiveAccessService` (`hasAllPopAccess()` / `getAllowedPopIds()`),
  filter `pop_id`.

---

## 4. Di luar cakupan ADHOC-326

- **Port & core** per ujung (keputusan #2 — fase 2).
- **Import** Excel/KML (keputusan #3 — belum ada data).
- **Garis di Peta Infrastruktur** (gambar A–B dari koordinat node) — fase 2, setelah data kabel terisi.
- Meter kembali / afkir saat bongkar.

---

## 5. Urutan kerja (setelah disetujui)

1. Migrasi `infrastructure_cables` + kolom FK (fop_tasks, task_infrastructure_actions,
   inventory_transactions, infrastructure_balances); drop `end_from_*`/`end_to_*` (fail-safe bila
   berisi); enum `CableStatus`; model + factory.
2. `InfrastructureCableService` (buat/ubah/transisi status + validasi §3.4) + test.
3. Master Kabel: route (static dulu), controller tipis, 4 view, feature `network_cables` + Role Matrix + test RBAC/POP scope.
4. FOP: pilihan "Kabel", hitung area otomatis, simpan `scope_infrastructure_cable_id` + test.
5. Laporan: 3 aksi kabel, ledger ber-kabel, adopsi ODP §3.5 + test (termasuk JS).
6. Detail kabel: meter dari ledger, riwayat task.
7. `npm run build`, Pint, test file terdampak, update `docs/TASKS.md`.

Test regresi dinamai sesuai gejala, mis. `KabelOdpKeOdpBisaDijadwalkanDanDilaporkanTest`.

---

## 6. Risiko

1. **Benturan dengan ADHOC-324 (B1, belum commit)** — sesi itu mengubah saldo roll
   (`infrastructure_balances.location_key`, `InventoryService::adjustInfrastructureBalance`).
   Lokasi saldo "kabel" (§3.3) menambah satu jenis lokasi di mekanisme yang sama → kerjakan
   **setelah** B1 di-commit, atau koordinasi file `InventoryService`/`InfrastructureBalance`.
2. **Pemindahan pohon otomatis untuk semua jenis node** (§3.5) bisa menggeser subtree besar
   (mis. ODC beserta puluhan ODP). Penjaga `move()` + audit tetap jalan; laporan menampilkan
   ringkasan "B dipindah ke bawah A" sebelum simpan.
3. **Roll wajib memilih kabel** di laporan infrastruktur — pemakaian kabel tanpa identitas tidak
   bisa dicatat lagi. Konsekuensi yang disengaja (konfirmasi #2 & #5); FOP/teknisi membuat kabel
   `rencana` di Master Kabel dulu, atau dari laporan (fase berikut bila dibutuhkan).
4. Drop kolom `end_from_*`/`end_to_*` = migrasi destruktif; aman karena 0 baris (dicek 2026-11-25),
   migrasi menolak jalan bila ternyata ada isi (fail-safe).
