# Rancangan — Rekomendasi Teknisi dari NOC saat Assign FOP

Tanggal: 2026-12-09 · Status: **rancangan, menunggu persetujuan user** · Opsi dipilih user: **A (kolom di `fop_tasks`)**

## 1. Kondisi sekarang

- `TicketService::escalateToFop()` (`app/Services/TicketService.php`) — satu-satunya titik
  FopTask kebentuk dari Ticketing — selalu bikin FopTask **Draft tanpa teknisi**
  (`syncToFopTask()`). FOP yang memilih teknisi + tanggal belakangan di `/fop-tasks`.
- Penjadwalan teknisi hari ini hidup di `FopTaskController::update()` (blok `technicians`):
  `technicians()->sync()` → status `DRAFT → TERJADWAL` + baris `fop_task_status_history`
  → `TaskService::createForFopTask()`/`update()` → `FopTaskTeamService::rebuildTeamsForDate()`
  untuk tanggal lama & baru. Logic ini ada di controller, bukan service.
- Endpoint kirim tiket: `TicketController::escalate()` (`target=fop`, `reason`). Tombolnya
  muncul di Worksheet NOC, Detail Tiket, arsip, drawer, dan halaman create tiket.
- Ketersediaan teknisi sudah ada: `FopTaskController::techniciansAvailability()`.
- Belum ada konsep "rekomendasi" di kode.

## 2. Kenapa

Permintaan atasan. Tujuan praktis yang disepakati: **mempercepat kerja FOP** — NOC yang
sudah menganalisa gangguan menyodorkan teknisi + tanggal, FOP tinggal setuju atau koreksi.
Rekomendasi = **saran**, keputusan akhir tetap di FOP.

## 3. Tujuan, non-tujuan, anti-tujuan

**Tujuan**
1. Saat Assign FOP, NOC (pemegang `tickets.recommend`) boleh menyertakan ≥1 teknisi + usulan tanggal.
2. FOP (pemegang `fop_tasks.review`) meninjau: **Setujui** → task Terjadwal untuk teknisi itu,
   tanggal boleh dikoreksi FOP; **Tolak** → alasan wajib, FopTask tetap Draft, FOP assign manual.
3. FOP melihat ketersediaan/bentrok teknisi yang direkomendasikan sebelum memutuskan.
4. Jejak: siapa merekomendasikan, siapa meninjau, kapan, alasan tolak.

**Non-tujuan (sementara)**
- Helpdesk merekomendasikan (cukup centang permission di Role Matrix nanti — tanpa ubah kode).
- Lebih dari satu rekomendasi per FopTask / rekomendasi ulang setelah ditolak.
- Rekomendasi ditambahkan setelah tiket sudah di FOP.
- Auto-approve.

**Anti-tujuan** (gagal walau "jalan")
- FopTask berteknisi sebelum FOP setuju (bocor ke tim harian / ketersediaan / layar teknisi).
- Jalur penjadwalan kedua yang menyimpang dari assign manual (riwayat dobel, tim harian tak di-rebuild).
- Role `noc` di-hardcode di kode.

## 4. Pendekatan

| Opsi | Inti | Trade-off |
|---|---|---|
| **A — kolom di `fop_tasks`** ✅ dipilih | Rekomendasi disimpan terpisah dari pivot teknisi asli; Setujui memakai jalur assign yang sudah ada | JSON id teknisi tanpa FK → divalidasi ulang saat Setujui |
| B — tabel `fop_task_recommendations` + pivot | Integritas FK, bisa banyak rekomendasi | 2 tabel baru untuk kebutuhan yang cukup dengan kolom |
| C — tempel langsung ke pivot `technicians` + flag | Paling sedikit penyimpanan | Draft berteknisi bocor ke tim harian/ketersediaan; banyak pengecualian |

## 5. Desain

### 5.1 Skema (migration baru, kolom nullable di `fop_tasks`)

| Kolom | Tipe | Arti |
|---|---|---|
| `recommendation_status` | string null | enum baru `TechnicianRecommendationStatus`: `menunggu`, `disetujui`, `ditolak`. Null = tanpa rekomendasi |
| `recommended_technician_ids` | json null | array id user teknisi |
| `recommended_task_date` | date null | usulan NOC |
| `recommended_by` | FK users null, `nullOnDelete` | NOC perekomendasi |
| `recommended_at` | timestamp null | |
| `recommendation_reviewed_by` | FK users null, `nullOnDelete` | FOP peninjau |
| `recommendation_reviewed_at` | timestamp null | |
| `recommendation_reject_reason` | string(500) null | wajib bila ditolak |

### 5.2 Membuat rekomendasi (NOC)

- `TicketController::escalate()` menerima opsional `recommended_technicians[]` + `recommended_task_date`
  hanya bila `target=fop`.
- Diteruskan ke `TicketService::escalateToFop($ticket, $actor, $reason, $recommendation)` → disimpan
  di `syncToFopTask()` dalam transaksi yang sama. FopTask tetap `DRAFT`, pivot `technicians` tetap kosong.
- Validasi (di service, supaya semua jalur kena):
  - aktor wajib `tickets.recommend`, kalau tidak → 403/ValidationException (bukan diam-diam dibuang);
  - teknisi = user aktif ber-role teknisi dan masuk Region scope FopTask (pakai kriteria yang sama dengan
    `techniciansAvailability()`, lewat `EffectiveAccessService`, bukan `$user->pops()`);
  - tanggal ≥ hari ini; teknisi & tanggal wajib diisi berpasangan.
- UI: field tambahan di dialog "Assign FOP" yang sudah ada — **hanya dirender** kalau user punya
  `tickets.recommend` (Worksheet NOC + Detail Tiket; tempat lain cukup tanpa field). Pilih teknisi
  menampilkan ketersediaan per tanggal yang dipilih (reuse endpoint `techniciansAvailability`).
- Notif lonceng ke FOP yang sudah ada diberi keterangan "+ rekomendasi teknisi dari NOC".

### 5.3 Meninjau rekomendasi (FOP)

- Di `/fop-tasks`: badge **"Rekomendasi NOC"** pada FopTask `recommendation_status=menunggu`
  + filter cepat. Klik → halaman tinjau.
- **Halaman tinjau tersendiri** `fop-tasks/{fopTask}/recommendation` (GET) — sesuai konvensi
  "mutasi data → halaman sendiri" (CLAUDE.md), supaya gagal validasi tidak menutup modal.
  Isi: ringkasan tiket/pelanggan, teknisi + tanggal usulan + perekomendasi, ketersediaan & bentrok
  teknisi pada tanggal (berubah saat tanggal dikoreksi). Dua aksi inline toggle Alpine:
  - **Setujui** — `POST …/recommendation/approve` dengan `task_date` (default = usulan, boleh dikoreksi).
  - **Tolak** — `POST …/recommendation/reject` dengan `reason` wajib (`ReasonValidationRule`).
  - URL dari `route()` server-side (aturan `PostTargetRenderedServerSideTest`). PRG → redirect ke
    halaman Detail/riwayat FopTask (lihat `docs/PRG_REDIRECT_CONVENTION.md`).
- Syarat keduanya: `fop_tasks.review`, Region scope FopTask, `recommendation_status=menunggu`,
  FopTask masih `DRAFT` tanpa teknisi. Selain itu → 422 dengan pesan jelas. Kunci baris (`lockForUpdate`)
  untuk cegah dua FOP menyetujui bersamaan.

### 5.4 Setujui = jalur assign yang SAMA

Blok penjadwalan di `FopTaskController::update()` diekstrak ke satu method service
(mis. `FopTaskAssignmentService::assignTechnicians()`), dipanggil oleh `update()` **dan** approve.
Hasilnya identik dengan assign manual: pivot teknisi, `TERJADWAL`, satu baris `fop_task_status_history`
(catatan "Rekomendasi NOC disetujui"), Task dibuat, tim harian di-rebuild, notif teknisi seperti biasa.
Teknisi divalidasi ulang (aktif, masih di scope); yang sudah tidak valid → tolak approve dengan pesan,
FOP pilih Tolak lalu assign manual. Bentrok jadwal cuma **peringatan** (sama dengan assign manual hari ini).

### 5.5 Tolak

Status → `ditolak` + alasan + peninjau. FopTask tidak berubah (Draft, tanpa teknisi). FOP assign
lewat alur biasa.

### 5.6 FOP assign manual saat rekomendasi masih menunggu

Tidak diblok (FOP pemegang keputusan). Rekomendasi otomatis jadi `ditolak` dengan alasan sistem
"Dijadwalkan manual oleh FOP" — supaya badge tidak menggantung. Kalau FopTask dibatalkan saat
menunggu, rekomendasi dibiarkan (tak relevan lagi, badge hanya untuk Draft).

### 5.7 Riwayat & audit

- `fop_task_status_history`: hanya transisi status (Setujui → `DRAFT→TERJADWAL`), ditulis oleh jalur assign
  yang sama — **penulis riwayat tidak berpindah**.
- `ticket_histories`: tidak disentuh (handler=FOP terminal; penulis tunggal `FopTaskObserver` untuk pembatalan).
- `AuditLog::log()` untuk buat/setujui/tolak rekomendasi.
- Riwayat FOP / Detail Task (ADHOC-336) menampilkan blok rekomendasi: perekomendasi, usulan, keputusan, alasan.
- Notif lonceng ke perekomendasi NOC saat disetujui/ditolak.

### 5.8 RBAC + seeder

- `ActionCode::RECOMMEND = 'recommend'` (baru) → `config/rbac.php` `tickets` += `recommend` → **`tickets.recommend`**.
- `fop_tasks` += `review` (action `REVIEW` sudah ada, makna sama: satu keputusan setuju/tolak) → **`fop_tasks.review`**.
- Seeder idempoten baru `TechnicianRecommendationFeatureSeeder`: panggil `ActionSeeder`,
  `PermissionGeneratorService::generate()`, berikan `tickets.recommend` ke role `noc` dan
  `fop_tasks.review` ke role `fop` (tanpa mencabut permission lain). Plus daftar di `RolePermissionSeeder`
  untuk instalasi baru. `EffectiveAccessService::clearCache()` setelah seeding.
- `owner` (`*`) otomatis lolos.

## 6. Test (PHPUnit, nama sesuai gejala)

- `NocTechnicianRecommendationEscalateTest`: NOC dengan permission → rekomendasi tersimpan, FopTask Draft
  tanpa pivot teknisi, tidak masuk tim harian; Helpdesk tanpa permission → ditolak; teknisi luar scope /
  non-teknisi / tanggal lampau → error; tanpa rekomendasi → perilaku lama utuh.
- `FopRecommendationApproveSchedulesTaskTest`: setujui → TERJADWAL, Task terbentuk, tim harian rebuild,
  satu baris status history (tidak dobel); koreksi tanggal dipakai; teknisi nonaktif → gagal; status bukan
  menunggu / bukan Draft → 422; tanpa `fop_tasks.review` → 403; luar Region scope → 403.
- `FopRecommendationRejectTest`: alasan wajib, FopTask tetap Draft, notif ke NOC.
- `FopManualAssignClosesPendingRecommendationTest`.
- Regresi assign manual `/fop-tasks` tetap lulus setelah ekstraksi service (file test FopTask yang sudah ada).
- `PostTargetRenderedServerSideTest` tetap lulus.

## 7. Keputusan yang diambil Claude (cek saat baca)

1. Permission `tickets.recommend` (action baru) & `fop_tasks.review` (reuse action REVIEW).
2. Halaman tinjau tersendiri, bukan modal di papan FOP.
3. Assign manual saat menunggu → rekomendasi otomatis `ditolak` (alasan sistem), bukan diblok.
4. Bentrok jadwal = peringatan, bukan penghalang.
5. Field rekomendasi hanya di Worksheet NOC & Detail Tiket.
6. "Seeder untuk NOC" ditafsirkan = seeder RBAC yang memberi permission ke role `noc` (+ `fop` untuk review),
   bukan data dummy.

## 8. Diserahkan ke pembuat rencana

Nama method/service ekstraksi, bentuk komponen pilih-teknisi (reuse yang ada di modal FOP bila memungkinkan),
penempatan badge/filter di papan FOP.
