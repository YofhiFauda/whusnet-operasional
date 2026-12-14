# Business Logic — Task Teknisi

## 1. Status Task (`TaskStatus` enum)

| Status | Arti | `isEditable()` | `isActive()` |
|--------|------|-----------------|--------------|
| `draft` | Task dibuat tapi belum ada jadwal/tim | ✔ | |
| `terjadwal` | Ada jadwal + tim (auto saat create kalau keduanya terisi) | ✔ | ✔ |
| `in_progress` | Teknisi sudah tekan "Mulai" | | ✔ |
| `selesai` | Teknisi submit laporan lengkap | | |
| `pending` | Ditangguhkan (teknisi atau FOP) | ✔ | |
| `dibatalkan` | Dibatalkan FOP | | |
| `waiting_survey`/`waiting_installation(s)` | Legacy/label alternatif, jarang dipakai langsung di Task teknisi (lebih relevan di `Customer.status`) | ✔ | |

**Aturan penentuan status saat create** (`TaskService::create()`): kalau ada anggota tim **dan** `scheduled_at` terisi → langsung `terjadwal`. Kalau salah satu kosong → `pending`. Tidak pernah start dari `draft` di jalur normal (create dari FOP selalu isi keduanya).

## 2. Guard Konflik Jadwal — Aturan Paling Kritis

**1 teknisi cuma boleh punya 1 Task `in_progress` di waktu bersamaan.** Ini dicek independen di 3 tempat kode berbeda (bukan 1 fungsi terpusat, karena Task teknisi & proses Survey/Instalasi Customer punya entry point terpisah):

1. `TaskService::start()` — dicek saat generic task mau dimulai.
2. `CustomerSurveyController::start()` — dicek saat mulai survey (Task tipe Survey).
3. `CustomerInstallationController::start()` — dicek saat mulai pemasangan (Task tipe Pemasangan).

Ketiganya pakai logic sama: kumpulkan `user_id` anggota tim (+ diri sendiri), cari Task lain (`id != current`) berstatus `in_progress` yang salah satu anggotanya overlap → kalau ketemu, **tolak** dengan pesan yang nyebut nomor task yang lagi ngeblok.

**Konflik jadwal terjadwal** (beda dari konflik "sedang in_progress" di atas) dicek terpisah oleh `TaskService::detectConflicts()` — dipakai saat **create/edit/reassign** Task buat cegah 1 teknisi dijadwalkan di 2 Task yang jam kerjanya overlap (`scheduled_at` s/d `scheduled_at + sla_minutes`). Beda dari guard start-in_progress: ini soal jadwal masa depan, bukan status sekarang. FOP bisa **override** lewat checkbox `conflict_override` — butuh permission `task.conflict.override` (guard tambahan, override gak otomatis diizinkan ke semua yang bisa edit).

## 3. Transisi Status — 2 Model Guard Berbeda

`TaskPolicy` pakai **dua mekanisme guard sekaligus**, tergantung ability:

### A. Permission string statis
`statusPending`, `editType`, `assignTeam` — cek `$user->hasPermission('task.xxx')` biasa + kadang syarat status tertentu.

### B. `WorkflowTransitionPermission` dinamis (`canTransitionTo()`)
`schedule`, `cancel`, `fopPending`(sebagiannya), `review`, `statusStart`, `statusComplete` — cek 3 lapis:
1. Ada row `workflow_transition_permissions` yang cocok `from_status`→`to_status`?
2. Role user terhubung ke rule itu (`role_workflow_transition`)?
3. User juga punya permission string yang disebut di `rule.permission_name`?

**Kalau salah satu gagal → ability ditolak**, walau user py permission string yang "kelihatannya" cocok. Ini beda banget dari fitur lain di sistem (kebanyakan cukup 1 permission check) — didesain supaya transisi status kritikal (start/complete/cancel/review) bisa diatur granular per Role tanpa ubah kode, lihat [docs/rbac/business-logic.md §7](../rbac/business-logic.md#7-workflow-transition-permission).

**Fallback tambahan** di `statusStart`/`statusComplete`: kalau `canTransitionTo()` gagal, masih ada jalur alternatif — misal task tipe `MAINTENANCE` atau task tipe Survey/Pemasangan yang lagi `pending` tetap bisa distart/dicomplete asal user permission generik (`task.status.start`) dan `isMember()` true. Jadi **jangan asumsikan satu jalur guard tunggal** — cek kedua kondisi kalau debug masalah akses.

**Cancel punya jalur guard KE-3 yang beda lagi (Task 12, 2026-07-22):** di atas cuma buat cancel dari halaman Task (`TaskPolicy::cancel()`, mekanisme B). Cancel dari tabel FOP Task (`FopTaskController::update()`, task_type NON-SRV/PSB) pakai permission STATIS terpisah `fop_tasks.cancel` (`config/rbac.php`, bukan `WorkflowTransitionPermission`) — 2 sistem permission BEDA buat aksi cancel yang secara efek sama-sama manggil `TaskService::cancel()`, tergantung dari halaman mana usernya masuk. Jangan kaget kalau user bisa cancel dari satu halaman tapi ditolak di halaman lain — itu 2 gate independen, cek keduanya kalau debug.

## 4. Batasan Tim (1–3 Teknisi)

- Validasi form edit: `team_member_ids` max 3 (`TaskController::update()`).
- Anggota pertama otomatis `role_in_task=lead`, sisanya `teknisi` (`TaskTeam` pivot) — ditentukan urutan array, bukan pilihan eksplisit user.
- **Ganti anggota tim biasa** (`TaskController::update()` dengan `team_member_ids` baru) — hapus semua `TaskTeam` lama, insert ulang total. **Reassign 1 orang** (`TaskTeamController::update()` via `TaskService::reassignTeam()`) — beda mekanisme, update `user_id` di 1 row pivot tanpa hapus-insert semua, plus cek konflik dan kirim notifikasi personal ke yang lama & baru.

## 5. Syarat Complete & Laporan Pekerjaan Teknisi

- `Task::canComplete()` **selalu return `true`** — tidak ada hard-requirement generik di level model. Komentar/dokumentasi lama pernah menyebut "checklist wajib + min 1 bukti foto" (jalur `TaskEvidence`), tapi fitur itu **dihapus total (2026-08-06)** — model, controller, route, tabel `task_evidences` sudah dibuang (lihat [database-schema.md](database-schema.md)). Alasannya: fitur itu gak pernah benar-benar men-gate completion, dan tumpang tindih sama foto wajib yang sudah ada di tiap Laporan per tipe task.
- **Syarat foto yang beneran mengikat ada di form Laporan masing-masing tipe task**, bukan di `canComplete()`:
  - Survey (`CustomerSurveyController::store()`) — `survey_photo` + `house_photo` wajib saat `survey_status=completed`.
  - Pemasangan (`CustomerInstallationController::store()`) — `installation_photo`, `contract_photo`, `signature_photo`, `speedtest_photo` wajib saat `installation_status=completed`.
  - Maintenance/lainnya (`TaskMaintenanceController::store()`) — `opm_photo` + `speedtest_photo` wajib, langsung memicu `TaskService::complete()`.
- **Task Ambil Modem (DEAC) punya form laporan sendiri (ADHOC-86, 2026-09-19):** `/tasks/{task}/device-retrieval-report` (`TaskDeviceRetrievalController`), bukan form Maintenance (URL lamanya dialihkan). Isinya hasil lapangan (diambil / tidak ditemukan / pelanggan menolak), SN fisik, foto kondisi, kelengkapan, alasan. Disimpan di tabel `task_device_retrievals` (relasi `Task::deviceRetrieval()`), bukan `task_maintenances`. Task DEAC **tidak bisa selesai tanpa laporan ini**, dan `device_retrieved_at` hanya terisi kalau hasilnya "diambil". Alur inventori & konfirmasi gudang: `docs/warehouse/business-logic.md` §12a.
- **Laporan DEAC gagal direview di halaman sendiri (ADHOC-305, 2026-11-18):** hasil "tidak ditemukan"/"pelanggan menolak" wajib alasan **dan foto bukti lokasi**, lalu menunggu keputusan FOP di **Review Penarikan Alat** (`/fop/device-retrieval-reviews`, `DeviceRetrievalReviewService`). Approve = pelanggan dibebaskan; Tolak = task DEAC BARU (bukan task yang sama dikembalikan ke teknisi). Karena itu `TaskController::review()` menolak approve/reject/pending generik untuk laporan ber-`review_status` — panel di Detail Task berganti tautan ke halaman review. Keputusan review dicerminkan ke `fop_review_status` (disetujui/ditutup → `approved`, ditolak → `rejected`; task lama tetap `selesai`), jadi `TaskObserver` mencatat satu baris riwayat FOP. Laporan yang masih menunggu saat modem diantar ke gudang atau pelanggan Langganan Lagi ditutup otomatis (status `ditutup`). Detail: `docs/plan/warehouse/analisa-review-penarikan-deac.md`.
- **Blok "Laporan Pekerjaan Teknisi" di Detail Task (2026-08-06):** apa yang teknisi kerjakan (kendala teknis, material terpakai dari `FopTask::materials()->terpakai()`, foto OPM/Speedtest) sebelumnya cuma tersimpan di DB tanpa pernah tampil lagi di `/tasks/{id}`. Sekarang `TaskController::show()` eager-load `maintenanceReport`, dan view nampilinnya di section baru — berlaku untuk task non-Survey/Pemasangan (MTN, C-REQ, O-REQ, INFR, Ambil Modem), karena Survey/Pemasangan sudah punya halaman laporan lengkap sendiri (link "Lihat/Lanjutkan Laporan").
- **Tile ringkasan "Foto Bukti" diganti "Durasi Aktual"** (`actualDurationMinutes()`, format jam/menit, merah kalau `isOverSla()`) di ringkasan atas Detail Task — bekas tempat count foto yang sekarang gak ada lagi.

## 5b. Riwayat Task Saya (`/tasks-saya/riwayat`, 2026-08-06)

Arsip task **status `selesai`** milik teknisi login, `TaskController::historyOwn()`. **Sejak ADHOC-298 (2026-11-14) juga memuat entri Pending:** tiap kali teknisi dilepas dari task karena Pending (oleh dirinya, FOP, atau review FOP) tercatat di `task_member_releases` (ditulis hanya oleh `TaskService::releaseTeamAndSetPending()`, sebelum `task_teams` dihapus). Riwayat = union Selesai + Pending urut waktu terbaru; satu task bisa muncul dua kali (Pending lalu Selesai) — Riwayat adalah jejak kunjungan, bukan status terkini. Entri Pending tidak menautkan `/tasks/{id}` kecuali teknisi masih berhak (`TaskPolicy::view`). Beda dari `/tasks-saya` (`indexOwn()`): itu papan kerja aktif (task hari ini + `in_progress`/`pending` + `terjadwal` overdue, **buang** task selesai lama dari daftar), ini arsip lintas waktu — tiap kartu klik langsung ke `/tasks/{id}` yang sekarang sudah lengkap sama blok Laporan Pekerjaan (lihat §5). Guard sama dengan dashboard: `task.view.own` + `whereHas('teamMembers', user)`.

## 6. Efek Complete → Review FOP → Transisi Customer

```
Task complete (fop_review_status=pending)
        │
        ▼
FOP notify (semua user role fop yang scope Region-nya cocok)
        │
        ▼
FOP review (approve/reject/pending) via TaskController::review()
        │
        ├─ approve:
        │    fop_review_status=approved
        │    task_type=SURVEY      → Customer transition ke WAITING_INSTALLATION
        │    task_type=PEMASANGAN  → Customer transition ke ACTIVE      ⚠️ (lihat catatan)
        │
        ├─ reject:
        │    status kembali IN_PROGRESS, fop_review_status=rejected
        │    task_type=SURVEY      → Customer transition ke SURVEY_IN_PROGRESS
        │    task_type=PEMASANGAN  → Customer transition ke INSTALLATION_IN_PROGRESS
        │
        └─ pending:
             status=PENDING, fop_review_status=pending (reset)
```

**✅ Fixed (2026-07-07):** `TaskController::review()` approve untuk `task_type === PEMASANGAN` sekarang **ditolak** — satu-satunya jalur aktivasi resmi adalah `CustomerVerificationController::finalVerify()` (`/verifications/{customer}/admin`, lihat [docs/customer-lifecycle](../customer-lifecycle/README.md)), yang generate Invoice AWAL + CID sekaligus. Detail bug lama & perbaikannya ada di [bug.md](bug.md).

**Klarifikasi (2026-07-14, fix reject-sync gap):** blok `reject:` di diagram atas ITU BUKAN jalur yang sama dengan `CustomerVerificationController::reject()` di Customer module. Diagram di atas = FOP nolak KUALITAS LAPORAN (foto kurang jelas dst) → `Task.status` balik `in_progress`, teknisi disuruh kerjain ulang, customer balik ke tahap in-progress, `FopTask` ikut mirror balik ke `in_progress` (unifikasi enum 2026-07-20 — dulu istilahnya `Proses`/"Perlu Review", enum `FopTaskStatus` itu sekarang udah dihapus). Reject di Customer module = admin nolak CUSTOMER-nya (gak eligible/belum bayar) → `Task.status` TETAP `selesai`, `fop_review_status=rejected`, terminal (`FopTask` TETAP `selesai` — kerjaan lapangan sukses, cuma dapet badge kedua "Verifikasi: Ditolak", gak ada jalur balik). Dua-duanya sama-sama nulis `fop_review_status=rejected` tapi efek ke `Task.status` & ke `FopTask` beda total — jangan disamain pas baca kode/log. Detail: `docs/project_verifikasi_reject_gap.md` (§ DESAIN FINAL).

## 7. Maintenance Report — Jalur Khusus

- Task tipe `MAINTENANCE` (dan tipe non-Survey/Pemasangan lain) pakai form laporan sendiri (`TaskMaintenanceController`), bukan form Survey/Instalasi.
- Guard eksplisit menolak akses form ini kalau `task_type` Survey/Pemasangan — 2 form gak boleh dipakai silang.
- Submit laporan maintenance **langsung** panggil `TaskService::complete()` di akhir — 1 submit = simpan laporan + selesaikan task sekaligus (beda dari Survey/Instalasi yang punya form "lapor" terpisah dari transisi status, laporan maintenance gak py status draft/progress).

## 7b. Kategori C-REQ & Verifikasi Biaya (2026-09-26)

Task tipe `C-REQ` pakai form yang **sama persis** dengan §7 di atas (`TaskMaintenanceController`), ditambah field khusus yang cuma tampil/divalidasi kalau `task_type = CREQ`:

- Dropdown **Kategori C-REQ** (`App\Enums\CReqCategory`): `Pindah Lokasi`/`Pindah Kabel` (tikor lama+baru wajib), `Tambah Modem` (wajib pilih SN dari custody tim — memperketat `selected_inventory_serial_id` yang di form ini defaultnya opsional), `Migrasi` (pindah lokasi LINTAS Region — tikor lama+baru wajib SAMA seperti Pindah Lokasi, ditambah dropdown **Region Tujuan** wajib; lihat sub-bagian di bawah), `Lainnya` (nama kategori bebas wajib).

  **"Tambah Modem" = NAMBAH, bukan GANTI (koreksi 2026-10-08).** Pelanggan dapat modem KEDUA yang aktif bersamaan (mis. repeater/ONT tambahan) — modem lama yang masih `INSTALLED` **TIDAK** ikut diretur. Ini SATU-SATUNYA kategori/task_type yang beda: MTN (maintenance biasa, field modem opsional) dan kategori C-REQ lain yang kebetulan pilih SN di field ini defaultnya tetap **GANTI** — modem lama otomatis diretur begitu SN baru diinstall (`InventoryService::installSerial($returnExistingSerial)`, `App\Enums\CReqCategory::addsModemWithoutReturningExisting()`). `customer_devices` cuma 1 baris per pelanggan (`hasOne`) — saat nambah, baris itu TETAP nunjuk modem pertama/utama; modem tambahan cuma tertrack di `inventory_serials` (customer_id terisi, status INSTALLED), gak tampil sebagai "device utama" di Detail Pelanggan. Test: `TaskCreqBillingReportTest::tambah_modem_tidak_meretur_modem_lama_pelanggan`, `TaskMaintenanceModemInstallTest::pilih_sn_baru_otomatis_meretur_modem_lama_pelanggan` (kontrol, buktikan MTN tetap ganti).
- Checkbox **"Task ini berbayar"** + catatan biaya — kalau dicentang, tersimpan sebagai `TaskCreqDetail.is_billable=true`, `verification_status=pending`, masuk antrean **Verifikasi Biaya C-REQ**.

Disimpan di tabel terpisah `task_creq_details` (lihat [database-schema.md](database-schema.md#tabel-task_creq_details-2026-09-26)) — bukan kolom tambahan di `task_maintenances`, karena field ini murni khusus C-REQ dan tak relevan buat MTN/O-REQ/INFR REQ yang berbagi controller/view yang sama.

**Billing MTN polos (2026-10-10).** Task `MAINTENANCE` polos (sebelumnya TIDAK PUNYA jalur ke billing sama sekali) sekarang juga bisa ditandai berbayar lewat checkbox `mtn_is_billable` + `mtn_billing_note` di laporan. Tersimpan di tabel terpisah `task_maintenance_billing_details` (mirror subset generik `task_creq_details`, tanpa field khusus C-REQ) dan masuk antrean Verifikasi Biaya yang SAMA dengan C-REQ. Nama controller/route/permission (`TaskCreqBillingController`, `tasks.creq-billing.*`, `creq_billing_verification.*`) TIDAK diubah. Kategori invoice MTN berbayar di-hardcode `ManualInvoiceCategory::PERBAIKAN` ("Tagihan Perbaikan") — CS tidak memilih kategori. **O-REQ dan INFR REQ sengaja TIDAK ikut** (checkbox disembunyikan, dan execution-gate di `TaskMaintenanceController::store()` hanya untuk `task_type = MAINTENANCE`) — kalau dibuka, butuh keputusan produk dulu soal kategori invoice-nya.

**Alur verifikasi** (sejak 2026-09-28 — ""Setujui & Terbitkan Tagihan""; diperbarui 2026-10-10 — breakdown per-item):

```
Teknisi submit (is_billable=true) → verification_status=pending (task tetap selesai seperti biasa)
CS (role helpdesk, permission creq_billing_verification.*) buka /tasks-creq-billing/{task}
  → Setujui → CS isi N baris breakdown (nama + nominal per baris) DI HALAMAN INI,
              SATU transaksi: Tagihan Manual terbit (ManualCategoryInvoiceService::issue())
              dengan amount = SUM baris dan description = "Nama1: RpX + Nama2: RpY",
              baris tersimpan di task_billing_items (invoice_id, restrictOnDelete),
              verification_status=verified, detail.invoice_id = tagihan itu
  → Tolak   → verification_status=rejected + rejection_reason (wajib), tanpa tagihan
```

Awalnya (2026-09-26) Setujui cuma menandai verified lalu redirect ke `/invoices/create` dengan prefill. Diganti karena tagihannya tidak tertaut ke task, dan kalau CS tidak menuntaskan form itu, biaya tercatat "disetujui" tapi tidak pernah ditagih. Sekarang gagal di titik mana pun (mis. pelanggan belum punya layanan) = tidak ada yang berubah.

**Breakdown per-item (2026-10-10).** Verifikasi Biaya tidak lagi memakai satu field nominal atau dua field khusus "Harga Modem + Jasa" (mekanisme Task 6 plan ownership-modem, sudah digantikan total). Aturannya:

- CS mengisi **N baris** (nama + nominal). Tiap baris wajib nominal `min:0.01` — tidak ada baris Rp0; kalau layanan gratis, baris itu tidak ditambahkan.
- Minimal **1 baris** kalau task ditandai berbayar.
- Kalau task punya penjualan modem (`InventorySerialSale` untuk `fop_task`-nya), **baris "Jual Modem" otomatis muncul** dengan nominal dari laporan teknisi. Baris ini dikunci namanya (tidak bisa diubah/dihapus); nominalnya boleh dikoreksi CS, dan nilai final ditulis balik ke `inventory_serial_sales.price`. Submit yang tidak menyertakan tepat **satu** baris bertaut ke sale itu ditolak sebelum transaksi dimulai.
- Total invoice = SUM semua baris. Skema `Invoice` TIDAK diubah (tetap flat `amount` + `description`); rincian per-baris hanya tersimpan di `task_billing_items`.
- Input rupiah diparse server-side (`RupiahInput`). Preview total di layar CS dibaca dari nilai yang sudah diformat mask, bukan dari angka mentah.
Kontrol race-condition: `approve()`/`reject()` (`TaskCreqBillingController`) mengunci baris (`lockForUpdate()`) **di dalam** `DB::transaction()` dan mengecek ulang `verification_status=pending` di situ — mencegah dua request bersamaan saling menimpa hasil verifikasi atau menerbitkan tagihan dua kali.

**Jenis Tagihan diturunkan dari Jenis Permintaan, bukan input CS.** `ManualInvoiceCategory` (enum FINAL 3 nilai, ADHOC-70) **tidak ditambah**; `CReqCategory::toManualInvoiceCategory()`: `pindah_lokasi`/`migrasi`→`pindah_lokasi`, `pindah_kabel`/`tambah_modem`→`perbaikan`, `lainnya`→`lainnya` (nama sub diisi awal dari `category_custom_name`). Konsekuensi: kategori salah pilih oleh teknisi = jenis tagihan ikut salah; koreksinya lewat **Tolak**, bukan ganti jenis tagihan.

### Kategori `MIGRASI` — pindah lokasi lintas Region (ADHOC-108, 2026-10-08)

Beda dari `PINDAH_LOKASI`: `PINDAH_LOKASI` = alamat baru, Region pelanggan tetap sama; `MIGRASI` = alamat baru SEKALIGUS beda Region. Tagihannya tetap SAMA (`ManualInvoiceCategory::PINDAH_LOKASI`, "Tagihan Pindah Lokasi") — yang beda cuma penanganan lapangan & efek ke master data.

- Form teknisi tambah dropdown **Region Tujuan** (`creq_target_pop_id`, kolom `task_creq_details.target_pop_id` FK `pops`) — cuma tampil/wajib untuk kategori ini (`CReqCategory::requiresTargetPop()`). Opsinya SEMUA Region (`type=cabang`) berstatus aktif, **tanpa** batas Region scope teknisi — keputusan pindah Region datang dari CS/NOC, teknisi cuma eksekusi fisiknya. Validasi menolak kalau Region tujuan = Region pelanggan sekarang.
- `TaskMaintenanceController::store()` mengeksekusi pindah `pop_id` pelanggan dengan `$customer->update(['pop_id' => $target])` **biasa** — bukan logic baru. Semua invariant Pindah Region (guard piutang wajib lunas dulu, kolektor dilepas, POP/Distribusi dilepas kalau tidak cocok, CID dihitung ulang, tagihan bulan berjalan ikut pindah) satu sumber tetap di `CustomerObserver::updating()`/`CustomerRelocationService` (lihat CLAUDE.md § Pindah Region) — **TIDAK diduplikasi** di controller ini.
- Kalau masih ada piutang, `CustomerObserver` melempar `CustomerRelocationBlockedException` — ditangkap catch umum `store()`, task **TIDAK** selesai, pop_id **TIDAK** berubah (seluruh `DB::transaction()` laporan rollback). Teknisi harus minta CS lunaskan piutang dulu, baru kirim ulang laporan.
- Checkbox "Task ini berbayar" tetap pilihan manual, sama seperti kategori lain — tidak otomatis tercentang untuk `MIGRASI`.
- Test: `TaskCreqMigrasiTest`.

**Laporan tampil lengkap di 3 halaman (2026-09-29).** Isi laporan C-REQ yang dikirim teknisi wajib terlihat utuh di Detail Task (`/tasks/{task}`), Riwayat Task FOP (`/fop-tasks/history/{fop_task}`), dan Verifikasi Biaya (`/tasks-creq-billing/{task}`): kendala teknis, Jenis Permintaan + nama kategori, tikor lama/baru (+ link Maps), modem/SN terpasang, material terpakai (termasuk potongan roll kabel, kode roll dari `task_materials.lot_no`), alat kerja, foto OPM/speedtest, serta status berbayar/verifikasi/tagihan. Bagian khusus `task_creq_details` dirender satu partial bersama `tasks/partials/creq-detail.blade.php` (Detail Task & Riwayat FOP); halaman Verifikasi punya tata letak sendiri. Penjaga: `CreqReportIncompleteOnDetailPagesTest`.

Rancangan lengkap: [`docs/plan/task-teknisi/rancangan-biaya-creq-verifikasi-cs.md`](../plan/task-teknisi/rancangan-biaya-creq-verifikasi-cs.md).

## 7c. Ganti Perangkat Tambahan (AP/STB) pasca-pemasangan (2026-10-31)

Bagian opsional **"Ganti Perangkat Tambahan (AP/STB)"** di form §7/§7b (task `MAINTENANCE` & `C-REQ` yang punya pelanggan). Dipakai saat AP/STB pelanggan rusak/bermasalah dan teknisi memasang pengganti dari custody. Tidak tampil untuk `O-REQ`/`INFR REQ` (pekerjaan jaringan) maupun Pemasangan (punya langkah Perangkat Tambahan sendiri).

- **Satu sumber logic:** `AdditionalDeviceReplacementService::replace()`, dipanggil `TaskMaintenanceController::store()` di dalam transaksi laporan yang sama — gagal di mana pun me-rollback seluruh laporan (task tidak selesai).
- **Input** (`extra_replacements[i]`, maks 5 baris): `old_device_id` (baris `customer_additional_devices` berstatus `terpasang` milik pelanggan task ini), `new_serial_id` (SN AP/STB di custody tim — query `AdditionalDeviceCustodyService::eligibleSerialsForTask()`, sama dengan langkah Perangkat Tambahan Pemasangan), `old_condition` (`rusak`|`baik`), `note` opsional.
- **Perangkat lama dari Gudang** (`inventory_serial_id` terisi): SN pengganti harus **sejenis** (kategori item sama; AP diganti AP). SN lama → `RETURNED` di tangan teknisi (`condition` rusak/baik, `condition_checked_at` kosong = Gudang periksa saat Terima Retur), ledger `RETURN`, dan `DeviceRetrievalLog` (`source=creq_swap`). Pola persis retur modem lama di `InventoryService::installSerial()`.
- **Perangkat lama data legacy** (baris teks bebas / badge `Tanpa Stok`, tanpa `inventory_serial_id`): **boleh diganti**, karena data legacy sering tidak cocok dengan perangkat nyata di lapangan. Tidak ada kategori yang dicek dan **tidak ada** `RETURN`/`DeviceRetrievalLog` — unit lama memang tidak pernah tercatat di Gudang; barisnya cukup ditandai `ditarik` dengan catatan "Unit lama tidak tercatat di Gudang (data legacy), tidak masuk alur Terima Retur".
- **Pengganti dipasang** lewat `installSerial(returnExistingSerial: false, COMPANY)` — `true` akan meretur ONT utama. Guard custody/cabang/status tetap di service itu dan dijalankan SEBELUM SN lama dicabut.
- **Detail Pelanggan:** baris lama `status=ditarik` (+`retrieved_at`, `technical_note` berisi SN pengganti & catatan), baris baru `terpasang`. `customer_devices`/`ont_sn` **tidak disentuh** (AP bukan perangkat utama).
- **Jatah paket:** semua hitungan jatah memakai scope `CustomerAdditionalDevice::active()` (`status != ditarik`). Tanpa itu tiap penggantian menggerus jatah (baris lama + baru) dan memblok Tambah Perangkat/ganti paket padahal jumlah fisik tetap.
- **Hapus manual dikunci:** perangkat Gudang berstatus `terpasang` tidak bisa dihapus dari Detail (`CustomerAdditionalDeviceController::destroy()`) — menghapus baris tidak mengubah `inventory_serials`. Jalur resmi: penggantian di atas, atau Ambil Alat (DEAC). Baris teks bebas dan baris `ditarik` tetap bisa dihapus.
- **Belum tercakup:** koreksi SN baris legacy tanpa penggantian fisik (hapus lalu tambah ulang lewat modal); test end-to-end khusus C-REQ (memakai `store()` yang sama dengan Maintenance).
- Test: `MaintenanceGantiPerangkatTambahanTest`, `CustomerAdditionalDeviceTest`.

## 8. Audit

- `Task` — trait `RecordsAuditLogs`, module `Task Management`, event `created`/`updated`/`deleted` (otomatis dari Eloquent events) **plus** manual `AuditLog::log()` untuk peristiwa bisnis bernama yang tidak bisa disimpulkan dari perubahan kolom: `completed`, `cancelled`, `reassigned` (TaskService), `pending`/`reschedule`/`approved`/`rejected` (TaskController).

  **Duplikat murni sudah dicabut (2026-08-13).** `TaskService::create()`/`update()` dulu ikut menulis `created`/`updated` yang isinya sama persis dengan tulisan trait — tiap task lahir dan tiap update menghasilkan dua baris audit, dan itu tampil dobel di "Riwayat Perubahan Status" halaman Detail Task. Sekarang trait yang memegang keduanya (lebih presisi: mencatat kolom yang benar-benar berubah, dan menangkap jalur artisan/tinker juga).

  Sisa pasangan trait+bisnis (mis. `update` berisi `status: selesai` bersama `completed`) **tetap ditulis dua-duanya** — keduanya bernilai untuk audit. Yang menyaringnya adalah lapisan penyajian: `App\Support\TaskAuditTimeline` dipakai `TaskController::show()` untuk memilih baris bernama dan menyembunyikan derau mesin (mis. prefix `[Team 1]` di `title`). **Tidak ada baris audit yang dihapus dari database** — halaman Audit Log tetap menampilkan semuanya. Penjaga: `TaskStatusTimelineNoDuplicateTest`.

## 9. Pemisahan Catatan — Issue/Teknis, Catatan FOP, Catatan Teknis (NOC)

**Bug lama (ditutup 2026-08-07):** `Task.description` dibangun dengan `trim($fopTask->issue."\n".$fopTask->notes)` (`FopTaskController::store()`/`update()`) atau `trim($ticket->detail_keluhan."\n".$ticket->catatan_teknis)` (`TicketService::assignTechnicians()`) — dua sumber beda digabung jadi satu string, lalu ditampilkan di `tasks/show.blade.php` di bawah label **"Issue / Keluhan"**. Efeknya: pointer sistem (`fop_task->notes`, mis. `"Ticket TKT-2026-0123 — dikirim oleh Budi."`) atau asesmen teknis NOC (`ticket->catatan_teknis`, mis. `"Redaman -27 dBm."`) numpang keliatan seolah bagian dari keluhan pelanggan.

**Sekarang — 3 field, 3 tempat, gak ada yang digabung atau dihapus:**

| Field | Sumber | Ditampilkan di `tasks/show.blade.php` |
|---|---|---|
| `task->description` | `fop_task->issue` **saja**, atau `ticket->detail_keluhan` **saja** buat ticket-origin (MTN/C-REQ) | Box **"Issue / Keluhan"** (amber) |
| `task->fopTask->ticket->catatan_teknis` | `ticket->catatan_teknis` — asesmen teknis NOC, opsional | Box **"Catatan Teknis (NOC)"** (biru), tampil kalau ada `fopTask->ticket` & kolomnya keisi |
| `task->fopTask->notes` | `fop_task->notes` — pointer sistem pendek (`composeFopNotes()`) atau catatan bebas FOP kalau `FopTask` dibuat manual | Box **"Catatan FOP"**, tampil kalau kolomnya keisi |

`TaskController::show()` eager-load `fopTask.ticket` buat nyuplai dua box tambahan itu — sebelumnya relasi ini gak pernah di-load sama sekali di halaman Task teknisi, jadi `fop_task->notes` & `ticket->catatan_teknis` invisible total dari sana walau isinya ada di DB.

**Kenapa gak boleh digabung balik ke `description`:** dua sumber beda gampang menyimpang begitu salah satunya diedit belakangan (prinsip sama kayak `composeFopNotes()` di [ticketing/business-logic.md § 14](../ticketing/business-logic.md#14-format-tugas-cidnama)) — dan secara UX, teknisi gak bisa bedain mana keluhan asli pelanggan vs metadata sistem/asesmen NOC kalau nyampur di 1 box.

Test regresi: `FopTaskCreateFollowsTicketingTest::test_task_show_separates_catatan_teknis_from_description_for_teknisi`.

## 10. `completed_by` — Siapa yang Menyelesaikan Task

**Gap lama (ditutup 2026-08-07):** `TaskService::complete()` cuma nulis `updated_by` — kolom generic yang ke-overwrite tiap update apapun setelahnya (start/pending/cancel/reassign), jadi begitu ada aksi lain pasca-selesai, jejak "siapa teknisi yang lapor" hilang. Data sebenernya ada di `audit_logs` (`action='completed'`), tapi blok "Riwayat Status (Audit Log)" di `tasks/show.blade.php` cuma keliatan buat role `owner`/`admin`/`fop` — anggota tim sendiri gak bisa liat siapa yang nyelesaiin task-nya sendiri.

**Sekarang:**

- Kolom `tasks.completed_by` (FK `users`, migrasi `2026_08_07_144209_add_completed_by_to_tasks_table`) diisi **sekali** di `TaskService::complete()`, barengan `completed_at` — gak pernah ditimpa lagi walau ada update lain setelahnya.
- Relasi `Task::completedBy()`, di-eager-load di `TaskController::show()`.
- `tasks/show.blade.php` blok "Waktu Pengerjaan" nampilin baris **"Diselesaikan & dilaporkan oleh: {nama}"** — keliatan buat semua yang bisa akses detail task, gak digated role.
- Gate "Riwayat Status (Audit Log)" dibuka: sebelumnya `hasRole(['owner','admin','fop'])` doang, sekarang `|| $task->isMember(auth()->id())` — anggota tim task itu sendiri juga bisa liat riwayat lengkapnya.

**Kasus 1 tim isi 2+ teknisi, dua-duanya klik "Selesai" barengan:** aman dari sononya — `TaskService::complete()` cuma nerima transisi dari status `IN_PROGRESS`/`PENDING`. Siapa pun yang requestnya nyampe DB duluan set status jadi `SELESAI`; request kedua otomatis abort 422 ("Task hanya bisa diselesaikan dari status In Progress atau Pending") karena status udah bukan itu lagi. Gak ada kondisi `completed_by` ketiban 2 kali.

Test regresi: `TaskCompletedByTest`.
