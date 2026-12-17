# Rancangan Global Search (ADHOC-395)

> Status 2026-12-17: **dikoding (lokal, belum commit)** — lihat §11 untuk hasil
> implementasi, penyimpangan dari rancangan, dan yang belum diverifikasi.
> Batasan performa §4 sudah disetujui user 2026-12-16. Ditulis untuk session/agent
> yang tidak ikut diskusi — baca §1–§2 dulu sebelum menyentuh kode.

---

## 1. Diagnosa awal — kondisi sekarang

### 1.1 Kotak pencarian di topbar hanya tampilan

`resources/views/layouts/app.blade.php:1581-1599` merender `<input id="globalSearch">`
dengan placeholder **"Cari pelanggan, CID, invoice, tiket, IP…"** dan pintasan `/`
(tercantum juga di modal bantuan pintasan, baris ~2192). Handler-nya
`handleGlobalSearch()` (baris ~1945) cuma `blur()` saat `Escape`. **Tidak ada route,
controller, maupun query** di belakangnya. User mengetik → tidak terjadi apa-apa.

Placeholder juga sudah basi: **IP Address dihapus dari sistem** lewat
`2026_08_22_120000_drop_ip_address_columns.php` (keputusan produk 2026-08-22,
kolom di `customers`, `customer_devices`, `customer_technical_details` di-drop).

### 1.2 Pencarian yang sudah ada tersebar per modul

Tiap halaman List punya kotak cari sendiri, logikanya berbeda-beda:

| Lokasi | Perilaku sekarang |
|---|---|
| List Pelanggan — `app/Http/Controllers/Concerns/RendersCustomerList.php:182-213` | Routing per bentuk input: `@` → email prefix; berdigit/tanpa spasi → kode/HP; selainnya → nama per kata (AND, maks 4 kata, tiap kata `%kata%`) |
| HP toleran — `app/Support/PhoneSearch::core()` | `0812…`/`+62812…`/`62812…` → inti `812…`, dicari `primary_phone LIKE '%inti%'`. Inti < 6 digit → null. HP tersimpan **sengaja tidak dinormalisasi** (keputusan user 2026-12-16, `rancangan-algoritma-bantu-risiko-rendah.md` §2) |
| Typeahead lain | `tasks.search-customers`, `customers.search-referral`, `network.nodes.search`, `warehouse.search`, dst. — masing-masing `limit 10–20` |

### 1.3 Keputusan lama yang mengikat

`docs/plan/ANALISA_INDEX_DATABASE.md` §5.3 (2026-07-24): **prefix untuk kode/nomor,
substring untuk nama, BUKAN FULLTEXT** — FULLTEXT cuma MySQL (test pakai sqlite) dan
berbasis kata sehingga mengubah perilaku. Global Search wajib ikut keputusan ini.

### 1.4 Temuan: pencarian List Pelanggan sudah melenceng dari §5.3

Branch kode di `RendersCustomerList.php:189-197` kini memakai **wildcard di depan**
untuk `cid`, `primary_phone`, dan `identity_number` (`'%x%'`), digabung `OR` dengan
kolom lain. Wildcard depan tidak bisa memakai index B-tree → full scan `customers`
setiap pencarian berdigit. Di halaman List ini masih bisa diterima (dipicu sekali per
submit filter). **Di Global Search tidak**: Global Search dipicu saat mengetik, oleh
semua role, dari semua halaman — beban yang sama dikali puluhan kali.

Temuan ini **tidak** diperbaiki di ADHOC ini (beda modul, beda keputusan produk).
Catat sebagai risiko; Global Search tidak boleh mewarisi pola itu.

### 1.5 Akar masalah yang harus dijaga

1. **Frekuensi**: kotak global = request per ketikan, bukan per submit.
2. **Lebar**: satu ketikan bisa menyentuh 7 tabel kalau tidak dikenali bentuknya.
3. **Substring**: `LIKE '%x%'` di tabel besar = full scan; dikalikan (1) dan (2) jadi
   sumber lambat seluruh aplikasi, bukan cuma halaman search.
4. **Kebocoran scope**: endpoint baru lintas modul = jalan pintas melihat data Region
   lain kalau satu grup saja lupa di-scope.

Data target performa: 15k–50k pelanggan (`rancangan-optimasi-performa-skala-15k.md`),
±124k invoice dan ±104k payment di dummy 50k.

---

## 2. Kondisi schema yang relevan

| Grup | Tabel.kolom | Index sekarang | Kolom scope |
|---|---|---|---|
| Pelanggan | `customers.full_name` | tidak (ada `(collector_id, full_name)`, tak berguna untuk ini) | `pop_id` |
| | `customers.cid`, `customer_code`, `primary_phone` | ada (migration `2026_07_24_145737`) | |
| Perangkat | `customer_devices.pppoe_username`, `serial_number`, `mac_address` | **tidak ada** | lewat `customer_id` → `customers.pop_id` |
| Tagihan | `invoices.invoice_number` | `unique` | `pop_id` |
| Pembayaran | `payments.payment_number` | `unique` | `pop_id` |
| Tiket | `tickets.ticket_number` | `unique` | `pop_id` |
| Task FOP | `fop_tasks.task_number` | `unique` | `pop_id` |
| Task | `tasks.task_number` | `unique` | `pop_id` |

Prefix nomor dokumen (dari `NumberSequenceService`): `TKT-`, `TFOP-`, `TASK-`,
`PAY-`, invoice `ACT-`/`TAG-`/`MTN-`/`OTH-`/`REL-`.

---

## 3. Isi Global Search

Hanya **identitas dan nomor**. Tujuannya "aku pegang satu kode/nama, bawa aku ke
Detail-nya" — bukan mesin pencari isi.

| Grup | Dicari di | Cara cocok | Hasil → | Permission |
|---|---|---|---|---|
| Pelanggan | `full_name` | per kata `%kata%` (awal/tengah — keputusan user 2026-12-16) | `customers.show` | `customers.view` |
| | `cid`, `customer_code` | prefix `x%` | | |
| | `primary_phone` | `PhoneSearch::core()` → lihat §4 no. 7 | | |
| Perangkat | `customer_devices.pppoe_username`, `serial_number`, `mac_address` | prefix `x%` | `customers.show` pemilik | `customers.view` **dan** `customers.detail.devices.view` — lihat §3.1 |
| Tagihan | `invoice_number` | prefix | `invoices.show` | izin view tagihan |
| Pembayaran | `payment_number` | prefix | `payments.show` (Detail Pembayaran — keputusan user 2026-12-16) | `payments.view` |
| Tiket | `ticket_number` | prefix | `tickets.show` | izin view tiket |
| Task FOP | `fop_tasks.task_number` | prefix | `fop-tasks.index?search={nomor}` (Task FOP tidak punya halaman Detail) | `fop_tasks.view` |
| Task | `tasks.task_number` | prefix | `tasks.show` | `task.view` / `task.view.own` |
| Menu | daftar menu sidebar yang lolos permission user | teks, di PHP | URL menu | — (tanpa query DB) |

Nama permission persis dicek di `routes/web.php` saat koding — **pakai permission
halaman tujuan**, jangan bikin permission `global_search.*` yang bisa memberi akses
lebih luas dari halaman Detail-nya.

### 3.1 Aturan izin grup Perangkat (keputusan user 2026-12-16: "bergantung role/permission")

Prinsip: **kolom hanya bisa dicari oleh user yang boleh melihat kolom itu di halaman
tujuan.** Pencarian tidak boleh jadi cara membuka data yang di Detail disembunyikan
— ketik SN lalu dapat nama pelanggan = membuka hubungan SN↔pelanggan.

| Kolom | Tampil di tab Perangkat (`customers/tabs/_device.blade.php`) dengan | Bisa dicari kalau user punya |
|---|---|---|
| `pppoe_username`, `serial_number`, `mac_address` | `customers.detail.devices.view` | `customers.view` + `customers.detail.devices.view` |
| `pppoe_password`, `wifi_password`, port OLT | `customers.detail.devices.view_sensitive` | **tidak pernah dicari**, siapa pun — kredensial bukan identitas |

Tanpa `customers.detail.devices.view` grup Perangkat **tidak di-query**; input berpola
MAC (§5) membalas kosong untuk user itu. Izin diatur di Role Matrix, bukan hardcode
nama role.

Catatan inkonsistensi (tidak diubah di ADHOC ini): di modul Jaringan SN ONT dimasker
dengan `view_sensitive` (`InfrastructureHierarchyService.php:47`,
`NetworkNodeController.php:586`), sedangkan tab Perangkat pelanggan menampilkan SN
dengan `devices.view`. Global Search ikut halaman tujuannya (`customers.show`) →
`devices.view`. Kalau SN mau diperlakukan sensitif di semua tempat, itu keputusan
terpisah, dan baris pertama tabel di atas ikut berubah.

**Tidak pernah dicari:** alamat, catatan teknis, deskripsi/kronologi tiket, riwayat,
audit log, komentar, NIK (`identity_number` — data sensitif, cukup di List
Pelanggan), email.

**Grup Perangkat** = data per pelanggan di `customer_devices`: username PPPoE, SN
ONT, MAC. Dipakai NOC/teknisi yang hanya pegang kode dari log router atau stiker
ONT. `customer_additional_devices` tidak ikut fase 1.

---

## 4. Batasan performa (disetujui user 2026-12-16)

Ini **kontrak**. Fitur tambahan yang melanggar salah satu baris ditolak, bukan
"dioptimasi nanti".

| # | Batasan | Nilai |
|---|---|---|
| 1 | Minimal panjang ketikan | 3 karakter (setelah trim) — di bawahnya klien tidak kirim, server balas kosong |
| 2 | Debounce + batalkan request lama | 300 ms; request yang masih jalan dibatalkan kalau user masih mengetik |
| 3 | Rate limit | 30 request/menit per user (`throttle`), lewat → respons kosong + pesan, bukan halaman 429 |
| 4 | Hasil per grup | maks 5 |
| 5 | Query per pencarian | maks 7 (satu per grup, Menu tanpa query) |
| 6 | Routing bentuk input | pola nomor dokumen → **1 tabel saja**, prefix |
| 7 | Substring (`%x%`) | **hanya** `customers.full_name` dan inti HP `primary_phone` (wajib ≥ 6 digit, dari `PhoneSearch::core`). Semua kolom lain prefix |
| 8 | Batas waktu per query | 300 ms (hint MySQL `MAX_EXECUTION_TIME`). Lewat → grup itu tampil "persempit kata kunci", grup lain tetap tampil |
| 9 | Dilarang di query search | `whereHas`, JOIN berantai, eager load relasi, `count(*)` total, `orderBy` kolom tanpa index |
| 10 | Kolom yang tak pernah dicari | lihat §3 "Tidak pernah dicari" |
| 11 | Region scope + permission | wajib per grup; grup tanpa izin **tidak di-query** |
| 12 | Target | p95 < 300 ms, maks < 1.000 ms pada dummy 50k pelanggan, diukur `perf:pages` / request HTTP |
| 13 | Test penjaga | jumlah query ≤ 7; input berpola nomor dokumen hanya menyentuh 1 tabel |

Catatan no. 7: substring HP masuk karena Fitur A (`PhoneSearch`) sudah jadi perilaku
yang dikenal staf — `0812…` harus menemukan `62812…`. Ditebus dengan syarat inti ≥ 6
digit dan hanya satu kolom. Kalau ukuran §8 menunjukkan HP substring melewati
anggaran, turunkan ke prefix atas inti (`primary_phone LIKE '62{inti}%' OR LIKE
'0{inti}%' OR LIKE '{inti}%'`) — tiga prefix tetap pakai index. Jangan hapus
toleransi formatnya.

---

## 5. Routing per bentuk input

Diputuskan **sekali di awal**, dalam satu kelas murni (mudah dites unit):

| Input (setelah trim, uppercase untuk kode) | Grup yang di-query |
|---|---|
| `TKT-…` | Tiket saja |
| `TFOP-…` | Task FOP saja |
| `TASK-…` | Task saja |
| `PAY-…` | Pembayaran saja |
| `ACT-`/`TAG-`/`MTN-`/`OTH-`/`REL-…` | Tagihan saja |
| `PhoneSearch::core()` ≠ null | Pelanggan (inti HP + CID/kode prefix) + Perangkat (PPPoE/SN prefix — PPPoE ISP sering berupa nomor) |
| Pola MAC (`aa:bb:…` / `aa-bb-…` / 12 hex) | Perangkat (MAC) |
| Satu token alfanumerik berdigit, tanpa spasi | Pelanggan (CID/kode prefix) + Perangkat (SN/PPPoE prefix) |
| Selain itu (ada spasi / huruf saja) | Pelanggan (nama per kata) + Perangkat (PPPoE prefix) + Menu |

Urutan cek = urutan tabel (yang paling spesifik dulu). `TFOP-` dicek sebelum pola
lain supaya tidak tertelan aturan generik.

---

## 6. Arsitektur

Mengikuti pembagian layer di `CLAUDE.md`:

- **`App\Services\GlobalSearchService`** — routing §5 + satu method per grup. Tiap
  method: cek permission → ambil scope (`EffectiveAccessService::hasAllPopAccess()` /
  `getAllowedPopIds()`, **bukan** `$user->pops()`) → query `select` kolom minimum →
  `limit(5)`. Kembalikan array polos `{label, sublabel, url}`; URL dari `route()`
  (aturan "target aksi dirender server-side").
  - Grup Perangkat: scope lewat `whereIn('customer_id', <subquery customers ber-scope>)`
    — subquery `IN`, bukan `whereHas` (batasan no. 9).
- **`GlobalSearchController@index`** — tipis: validasi `q` (string, min 3, max 64),
  panggil service, render partial Blade. Route `GET /search/global` di grup
  `auth`, `throttle:30,1`, **static route** (tidak ada `{param}`).
- **View** — partial `components/global-search/results.blade.php`: grup berjudul,
  maks 5 baris, tautan "Lihat semua" ke List modul dengan `?search=` (hanya modul
  yang List-nya sudah punya parameter cari; cek nama parameternya per modul).
  Tidak ada halaman hasil pencarian tersendiri.
- **Klien** — Alpine (dibundel Vite) di `layouts/app.blade.php`: debounce 300 ms,
  `AbortController` untuk membatalkan request lama, navigasi ↑/↓/Enter/Esc,
  pintasan `/` tetap. Respons HTML partial disisipkan ke dropdown.
  Placeholder diganti → **"Cari pelanggan, CID, HP, invoice, tiket, SN…"**.
- **Migration** — index `customer_devices (pppoe_username)`, `(serial_number)`,
  `(mac_address)`. Migration terpisah, aman (hanya tambah index).
- **Tanpa cache hasil** (beda per user/scope, data berubah terus) dan **tanpa
  Scout/Meilisearch** (dependency baru + sinkronisasi index). Dipertimbangkan ulang
  hanya kalau §8 membuktikan MySQL tidak cukup.

Mobile: kotak di topbar sekarang `hidden md:block`. Fase 1 desktop saja; ikon cari di
mobile menyusul kalau diminta.

---

## 7. Test (wajib, dinamai sesuai gejala)

- `GlobalSearchInputRoutingTest` (unit) — tiap baris tabel §5 → grup yang benar;
  `TFOP-` tidak jatuh ke grup Task.
- `GlobalSearchRegionScopeTest` — user `selected_pop` tidak melihat pelanggan, tiket,
  tagihan, perangkat Region lain; user tanpa scope (array kosong bukan ALL_POP) dapat
  hasil kosong.
- `GlobalSearchPermissionGroupTest` — role tanpa izin tagihan tidak mendapat grup
  Tagihan **dan** query ke `invoices` tidak dijalankan (hitung query).
- `GlobalSearchQueryBudgetTest` — `DB::enableQueryLog`: input umum ≤ 7 query;
  `TKT-…` tepat 1 query ke `tickets`; input < 3 karakter 0 query.
- `GlobalSearchDevicePermissionTest` — role dengan `customers.view` tanpa
  `customers.detail.devices.view` mengetik SN/MAC/PPPoE yang ada → tanpa hasil dan
  query ke `customer_devices` tidak dijalankan; password tidak pernah cocok.
- `GlobalSearchPhoneToleranceTest` — ketik `0812…` menemukan `62812…`; inti < 6
  digit tidak memicu substring HP.
- `GlobalSearchThrottleTest` — request ke-31 dalam semenit dibalas pesan, bukan 500.
- Uji di browser (Playwright) alur ketik → dropdown → Enter → halaman Detail.

---

## 8. Pengukuran sebelum dianggap selesai

1. Seed dummy 50k (`SeedVolumeForBenchmark`) di schema terpisah.
2. Ukur 100 request per jenis input (nama 1 kata, nama 2 kata, HP, CID, `TKT-`,
   SN) — catat p95 & maks terhadap batasan no. 12.
3. `EXPLAIN` tiap query grup: prefix wajib `type=range`/`ref`; full scan hanya boleh
   di `full_name` dan HP (batasan no. 7).
4. Tulis angka mentah ke dokumen ini (bagian baru "Hasil ukur"), termasuk batasnya —
   ukuran lokal ≠ p95 produksi.

---

## 9. Di luar scope ADHOC-395

- Memperbaiki wildcard depan di `RendersCustomerList` (§1.4) — usul ADHOC terpisah.
- Pencarian isi teks (catatan, kronologi tiket), alamat, NIK, email.
- `customer_additional_devices`, inventaris gudang (`inventory_serials`), Peta.
- Riwayat pencarian terakhir / pencarian tersimpan.
- Search di mobile.

## 10. Keputusan (dijawab user 2026-12-16)

1. Izin grup Perangkat → **bergantung role/permission**: per kolom, mengikuti izin
   yang membuka kolom itu di Detail pelanggan (§3.1).
2. Hasil Pembayaran → **Detail Pembayaran** (`payments.show`, izin `payments.view`).

Tidak ada keputusan terbuka. Siap dikoding setelah masuk `docs/TASKS.md`.

## 11. Hasil implementasi (2026-12-17, lokal, belum commit)

**File:**
- `app/Support/GlobalSearchInput.php` — routing bentuk ketikan (§5), min 3 / maks 64
  karakter, buang `%` & `\` (`_` dipertahankan untuk PPPoE).
- `app/Services/GlobalSearchService.php` — 7 grup, izin halaman tujuan, `applyUserScope`,
  limit 5, `SET SESSION max_execution_time = 300` (MySQL saja, nilai lama dikembalikan);
  error MySQL 3024 → grup tampil "persempit kata kunci", error lain tetap dilempar.
- `app/Http/Controllers/GlobalSearchController.php`, route `GET /search/global`
  (`global-search.index`, `throttle:30,1`).
- `resources/views/components/global-search/results.blade.php` — partial dropdown.
- `resources/js/global-search.js` (+ `Alpine.data('globalSearch')` di `app.js`) — debounce
  300 ms, `AbortController`, ↑/↓/Enter/Esc, grup Menu dari tautan `#sidebar`.
- `layouts/app.blade.php` — kotak search dihidupkan, placeholder tanpa "IP",
  `handleGlobalSearch()` lama dihapus. Pintasan `/` tetap.
- Migration `2026_12_17_082347_add_global_search_indexes_to_customer_devices_table`
  (index `pppoe_username`, `serial_number`, `mac_address`) — sudah di-apply di dev.

**Penyimpangan dari rancangan (disengaja):**
1. Grup Perangkat & dokumen (Tagihan, Pembayaran) memakai **+1 query lookup primary key**
   `customers` (≤ 5 id) untuk nama pelanggan di sublabel. Tiket/Task FOP/Task tidak
   (pakai snapshot `customer_name` / `tugas` / `title`). Total tetap ≤ 7 query; nomor
   tiket tetap tepat 1 query.
2. Ketikan HP juga mencari Perangkat (lihat tabel §5).
3. Task FOP membuka daftar Task FOP tersaring nomornya, bukan Detail (tidak ada halamannya).
4. Hasil per grup tanpa `orderBy` (batasan no. 9) — urutan mengikuti index/PK.
5. Throttle lewat → HTTP 429; klien menampilkan pesan, bukan halaman error.

**Test (semua hijau):** `tests/Unit/GlobalSearchInputRoutingTest.php`,
`tests/Feature/GlobalSearchRegionScopeTest.php`, `GlobalSearchPermissionGroupTest.php`,
`GlobalSearchQueryBudgetTest.php` (40 test, 120 assertion) + `tests/global-search.test.mjs`
(7, `node --test`). Fixture bersama `tests/Concerns/BuildsGlobalSearchFixtures.php`.

**Uji browser 2026-12-17 (Playwright, Chromium, data dev asli, 28/28 lolos):** dua akun
sementara berpassword acak (owner `all_pop`; role uji 1 Region tanpa
`customers.detail.devices.view` & tanpa `fop_tasks.view`), dihapus sesudahnya.
- Alur nyata ketik → dropdown → ↓/Enter → halaman tujuan benar-benar terbuka & memuat
  record-nya: nama kata tengah urutan dibalik ("kusuma adi"), CID lengkap, HP `0818-…`
  (tersimpan `62818…`), SN potongan depan (grup Perangkat), nomor tagihan → `invoices.show`,
  nomor pembayaran → `payments.show`. Nomor tagihan hanya memunculkan grup Tagihan.
- "Lihat semua" → List Pelanggan tersaring prefix yang sama (95 hasil).
- `/` fokus; < 3 huruf 0 request; ketik cepat 9 huruf → 1 request; Esc tutup, Esc kedua
  blur, klik luar tutup; throttle → 429 + pesan di dropdown; 0 error console.
- Scope & izin: CID Region lain tidak muncul; SN tanpa izin perangkat tidak memunculkan
  pelanggan (respons tanpa grup Perangkat); tanpa izin FOP tak ada grup Task FOP; grup Menu
  hanya berisi tautan sidebar user itu.
- Waktu server dev (bukan p95 prod): 26–51 ms per pencarian.
- Kosmetik 1440 terang/gelap, 1024, 768: panel di bawah kotak, tidak tertutup elemen lain,
  sorotan ↓ terlihat, tidak ada teks terpotong. **Bug yang ditemukan & dibetulkan:** di 768px
  teks ketikan tak terlihat (kotak ±105px, padding hint `/` tetap 64px) dan dropdown sempit
  ("Lihat semua" patah); di 1024px ruang teks cuma 77px. Perbaikan: `min-w-[11rem]`, hint
  `/` baru dari `xl`, dropdown `w-[max(100%,21rem)]`, "Lihat semua" `whitespace-nowrap`.
  Konsekuensi: di 768px breadcrumb terpotong lebih pendek.
- Catatan perilaku (bukan bug, sesuai batas 5/grup): prefix CID pendek yang cocok > 5
  (mis. `K1X19ARQ0000` → 95, `…00002` → 10) hanya menampilkan 5 pertama urut CID; yang
  dicari muncul setelah nomor diketik lengkap atau lewat "Lihat semua".
- Tidak teruji: grup Tiket berisi data (dev tidak punya tiket — hanya diuji kosong), grup
  Task/Task FOP berisi data di browser (tertutup test PHP), mobile (kotak memang tersembunyi).

**Belum diverifikasi:**
- Pengukuran §8 (p95 dummy 50k, `EXPLAIN`) belum dilakukan.
- Prod: jalankan migration index + `npm run build`.

