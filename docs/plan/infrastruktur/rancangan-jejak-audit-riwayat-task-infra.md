# Rancangan Jejak Audit Riwayat Task Infrastruktur (ADHOC-336)

> Status: **DIKODING LOKAL 2026-11-30, belum commit.** Keputusan user 2026-11-30: K6 = **semua tipe task**, K7 = **export per task — awalnya Excel, diubah user ke PDF (2026-11-30)**; T6 (saran titik terdalam di form FOP) tetap saran, tidak wajib. Hasil implementasi: §7.
> Dipicu permintaan user: "Riwayat Task pada FOP masih belum sesuai dengan Laporan yang dikerjakan teknisi, sesuaikan juga Riwayat laporan Teknisi, agar di kemudian hari ketika ada audit di salah satu task bisa di-breakdown di mana masalahnya."
> Ditulis supaya bisa dilanjutkan session lain tanpa membaca percakapan.

## 1. Diagnosa awal — kondisi sekarang

### 1.1 Dua halaman riwayat untuk satu pekerjaan

| Halaman | Route / view | Pembaca |
|---|---|---|
| Riwayat Task FOP (detail) | `fop-tasks.history.show` → `FopTaskController::showHistory()` → `fop_tasks/history_detail.blade.php` | FOP, atasan, auditor |
| Detail Task (laporan teknisi) | `tasks.show` → `TaskController::show()` → `tasks/show.blade.php` + `tasks/partials/infra-action-review.blade.php` | Teknisi, FOP |

Untuk O-REQ/INFR REQ, keduanya seharusnya menceritakan pekerjaan yang sama. Kenyataannya berbeda isi.

### 1.2 Data yang SUDAH tersimpan (tidak hilang)

| Data | Sumber |
|---|---|
| Rencana FOP: area kerja, rencana tindakan, kabel | `fop_tasks.scope_snapshot` (+ kolom `scope_*_id`), `fop_tasks.infra_plan_action_type`, `fop_tasks.scope_infrastructure_cable_id` |
| Tiap tindakan laporan | `task_infrastructure_actions`: `action_type`, `work_location_snapshot` (node/Slot/PON/Region persis), `infrastructure_cable_id`, `work_latitude/longitude`, `mutation` (SN, port asal/tujuan, roll + meter), `scope_snapshot`, `result_note`, `performed_by`, `performed_at` |
| Barang per tindakan | `inventory_transactions` (relasi `TaskInfrastructureAction::transactions`): jenis, barang, SN / qty, `lot_no` (kode roll), nomor referensi |
| Koreksi material & pencabutan | `inventory_transactions` ber-`fop_task_id` dari `InfrastructureMaterialService` (alasan di `notes`) |
| Status kabel | `audit_logs` modul "Master Kabel" (`InfrastructureCableService::audit()`), `auditable_id` = kabel |
| Status FOP | `fop_task_status_history` (relasi `FopTask::statusHistories`) |
| Status Task, termasuk **setiap penolakan FOP** | `audit_logs` Task lewat trait `RecordsAuditLogs` (old/new `fop_review_status`, `reject_reason`), disaring `App\Support\TaskAuditTimeline` |
| Mulai kerja lewat QR | `tasks.started_via`, `started_distance_meters`, koordinat mulai |

### 1.3 Masalah dan akar masalahnya

| # | Masalah | Akar masalah |
|---|---|---|
| R1 | **Riwayat Task FOP tidak menampilkan tindakan infra sama sekali.** Yang tampil cuma ringkasan pekerjaan, SN terpasang (dicari per `fop_task_id`), material, alat kerja, foto | `showHistory()` tidak memuat `task_infrastructure_actions`; `history_detail.blade.php` tidak punya bagiannya |
| R2 | **Rincian tindakan di Detail Task tidak lengkap.** Tindakan kabel tampil sebagai kode mentah (`cable_install`); lokasi hanya node, jadi pekerjaan di Slot/PON/Region/kabel tertulis "Pekerjaan kantor / tanpa node"; kode roll, meter per roll, kabel A → B, status kabel dan GPS tidak tampil | `infra-action-review.blade.php` hanya mengenal 6 jenis tindakan dan membaca `$action->node`, bukan `work_location_snapshot` / `infrastructure_cable_id` / `work_latitude` |
| R3 | **Rencana FOP tidak bisa dibandingkan dengan realisasi.** Auditor tidak bisa melihat "FOP minta Pasang kabel DC-… di ODP-A, teknisi melaporkan Periksa lokasi di ODP-B" | Tidak ada bagian Rencana vs Realisasi; datanya ada (§1.2) tapi tidak disandingkan |
| R4 | **Penolakan laporan tidak terlihat di Riwayat FOP**, dan kolom `reject_reason` hanya menyimpan alasan terakhir | Riwayat FOP hanya merender `fop_task_status_history`; jejak penolakan ada di `audit_logs` Task tapi tidak dibaca halaman ini |
| R5 | **Jejak tersebar di banyak halaman** (status FOP, timeline Task, laporan, gudang, Master Kabel). Tidak ada satu urutan waktu untuk menelusuri "di mana masalahnya" | Tiap sumber dirender sendiri-sendiri, tidak ada timeline gabungan |
| R6 | Dua halaman menulis tampilan laporan sendiri-sendiri → mudah menyimpang lagi | Tidak ada partial bersama |

## 2. Keputusan (usulan + keputusan user 2026-11-30)

| # | Usulan |
|---|---|
| K1 | **Satu partial bersama** `tasks/partials/infra-work-trail.blade.php` + satu service penyusun data `InfrastructureWorkTrailService`, dipakai di Riwayat Task FOP **dan** Detail Task. Dua halaman selalu sama isinya (R6) |
| K2 | Isi partial berurutan: **(A) Rencana vs Realisasi → (B) Rincian tindakan → (C) Koreksi & pencabutan → (D) Timeline audit gabungan** |
| K3 | **Penanda "berbeda dari rencana"** hanya informasi, tidak memblokir apa pun (laporan memang boleh berbeda dari rencana, ADHOC-330). Aturannya di §3.1 |
| K4 | **Penolakan FOP dibaca dari `audit_logs` Task yang sudah ada.** Tidak ada penulis riwayat baru, tidak ada tabel baru → aturan "penulis riwayat Ticket/FopTask" (CLAUDE.md) tidak tersentuh |
| K5 | **Data lama tetap tampil**: tindakan tanpa `work_location_snapshot` memakai breadcrumb node; ditandai "lokasi versi lama" |
| K6 | ~~Hanya O-REQ & INFR REQ~~ → **DIPUTUSKAN USER: semua tipe task.** Timeline audit gabungan + "Barang lain di task ini" tampil untuk semua tipe; bagian Rencana vs Realisasi hanya O-REQ/INFR (tipe lain tidak punya rencana kerja) |
| K7 | ~~Tidak ada export~~ → **DIPUTUSKAN USER: export per task.** Sempat Excel, lalu user minta **PDF saja** (2026-11-30). Isi file = isi halaman, jadi memakai izin lihat halaman yang sudah ada (tanpa permission baru) |

## 3. Rancangan

### 3.1 (A) Rencana vs Realisasi

Dua kolom berdampingan (di HP: bertumpuk).

| Baris | Rencana FOP | Realisasi laporan |
|---|---|---|
| Lokasi | Area kerja dari `scope_snapshot` (breadcrumb), atau kabel `KODE (A → B)` | Daftar lokasi unik dari tindakan (`work_location_snapshot` / kabel) |
| Tindakan | `infra_plan_action_type` (label) atau "Belum pasti" | Daftar jenis tindakan + jumlah, mis. "Pasang barang ×2, Pasang kabel ×1" |
| Dibuat / dikirim | Pembuat & waktu FopTask | Pengirim & waktu laporan |

Penanda ⚠ "berbeda dari rencana" (K3), dihitung di service, bukan di Blade:
- Rencana satu tindakan, tapi jenis itu **tidak ada** di realisasi.
- Rencana kabel X, tapi tindakan kabel memakai kabel lain / tidak ada tindakan kabel.
- Tidak ada tindakan sama sekali (laporan "tanpa tindakan jaringan") padahal rencana satu tindakan.

Lokasi di luar area tidak perlu diberi penanda: server sudah menolaknya (guard scope `TaskInfrastructureActionService`).

### 3.2 (B) Rincian tindakan

Pengganti isi `infra-action-review.blade.php` (yang lama dihapus setelah partial baru dipakai).

Per tindakan:
- Nomor urut, **label untuk 9 jenis** (dari `TaskInfrastructureActionService::ACTION_LABELS`, bukan daftar sendiri), teknisi, waktu.
- **Lokasi persis**: breadcrumb dari `work_location_snapshot` (Region → POP → OLT → Slot → PON → ODP); tindakan kabel = "Kabel KODE (ODP-A → ODP-B)".
- **GPS** bila ada + tautan Google Maps.
- **Barang**: per transaksi — jenis, nama barang, SN / qty + satuan / **kode roll + meter** ("DC-12C-20261107 · 150 m"), nomor referensi. Banyak roll = banyak baris.
- **Port**: port asal → node/port tujuan (sudah ada, dipertahankan).
- **Kabel**: status kabel sebelum → sesudah (dari `audit_logs` Master Kabel pada waktu yang sama), dan catatan bila ujung B diadopsi jadi anak A.
- **Catatan hasil** (`result_note`).

### 3.3 (C) Koreksi & pencabutan

Transaksi `inventory_transactions` ber-`fop_task_id` yang **bukan** milik tindakan mana pun (koreksi material, pencabutan lewat jalur koreksi), dengan alasan (`notes`), pelaku, waktu. Saat ini bagian ini tidak tampil di mana pun.

### 3.4 (D) Timeline audit gabungan

Satu daftar urut waktu (terbaru di atas), tiap baris: waktu · pelaku · peristiwa · keterangan singkat. Sumber:

| Peristiwa | Sumber |
|---|---|
| Task FOP dibuat, status FOP berubah | `fop_task_status_history` |
| Task dibuat, dijadwalkan ulang, teknisi diganti, pending, Lapor Nanti, selesai, **disetujui / ditolak FOP + alasan** | `TaskAuditTimeline::for($task)` (audit_logs Task) |
| Mulai kerja (QR, jarak) | kolom `tasks.started_*` |
| Laporan dikirim | `maintenance_reports.created_at` + pengirim |
| Tiap tindakan | `task_infrastructure_actions.performed_at` |
| Koreksi material | §3.3 |
| Status kabel berubah karena task ini | `audit_logs` Master Kabel untuk kabel yang dipakai tindakan, dalam rentang waktu task |

Penolakan (R4) tampil sebagai baris "Ditolak FOP — {alasan}" untuk **setiap** penolakan, karena tiap update `reject_reason` punya baris audit sendiri.

### 3.5 Tempat pemasangan

- `FopTaskController::showHistory()`: untuk O-REQ/INFR panggil service, kirim ke view; `history_detail.blade.php` memasang partial di bagian Laporan (setelah ringkasan pekerjaan). Bagian "Histori Status" lama digantikan timeline gabungan untuk O-REQ/INFR (tipe lain tetap).
- `TaskController::show()`: query `$infraActions` dan dua query port/node dipindah ke service yang sama; `tasks/show.blade.php` memasang partial yang sama.

### 3.6 Performa & scope

- Satu task berisi belasan tindakan → query terbatas per task: eager load `transactions.serial.item`, `transactions.item`, `technician`, kabel + ujungnya; node lokasi dimuat sekali lewat `whereIn` id dari snapshot. Target ≤ ~15 query per halaman, tidak tergantung jumlah node jaringan.
- Tidak ada query baru tanpa scope: kedua halaman sudah lewat `authorizeFopTaskScope()` / `TaskPolicy`, dan semua data yang dibaca menempel ke task itu.

## 4. Test yang ditambahkan

| Test | Isi |
|---|---|
| `RiwayatTaskInfraJejakAuditTest` (baru, Feature) | Task INFR dengan rencana Pasang kabel + laporan Pasang kabel 2 roll + Pasang barang di PON → Riwayat FOP **dan** Detail Task sama-sama menampilkan: label "Pasang kabel", "Kabel KODE (A → B)", dua kode roll + meter, lokasi "… → PON 1", GPS, nomor referensi |
| idem | Rencana Pasang kabel, realisasi hanya Periksa lokasi → ⚠ "berbeda dari rencana" tampil; rencana sama dengan realisasi → tidak tampil |
| idem | Dua kali ditolak FOP dengan alasan berbeda → **dua** baris "Ditolak FOP" dengan alasan masing-masing di timeline |
| idem | Koreksi material ber-`fop_task_id` tampil di bagian Koreksi dengan alasannya |
| idem | Tindakan lama tanpa `work_location_snapshot` → breadcrumb node + "lokasi versi lama" |
| idem | Jumlah query halaman terbatas (pola test query-count yang sudah ada) |
| Regresi | `TaskInfrastructureDeployReportTest` (assert "Penyambungan port", "Port asal"), test Riwayat FOP yang ada, `InfrastructureLocationOptionsTest` |

## 5. Risiko

- **Dua halaman berubah sekaligus.** Mitigasi: satu partial + satu service, test memeriksa kedua halaman dengan data yang sama.
- **Timeline gabungan bisa ramai** bila audit_logs Task berisi banyak perubahan. Mitigasi: memakai `TaskAuditTimeline` yang sudah menyaring derau mesin; status kabel hanya untuk kabel yang dipakai task ini.
- **Penanda "berbeda dari rencana" bisa disalahartikan sebagai kesalahan teknisi.** Teksnya netral ("berbeda dari rencana FOP"), tidak berwarna merah.
- **`infra-action-review.blade.php` dipakai test lama** (assert teks). Teks yang di-assert dipertahankan atau test disesuaikan bersama.

## 6. Rujukan kode

`app/Http/Controllers/FopTaskController.php` (`showHistory`) · `app/Http/Controllers/TaskController.php` (`show`, `reject`) · `resources/views/fop_tasks/history_detail.blade.php` · `resources/views/tasks/show.blade.php` · `resources/views/tasks/partials/infra-action-review.blade.php` · `app/Models/TaskInfrastructureAction.php` · `app/Support/TaskAuditTimeline.php` · `app/Services/InfrastructureMaterialService.php` · `app/Services/InfrastructureCableService.php` (`audit`) · `app/Services/FopTaskInfrastructurePlanService.php` · `app/Services/TaskInfrastructureActionService.php` (`ACTION_LABELS`).

## 7. Implementasi (2026-11-30, belum commit)

Nama akhir sedikit berbeda dari usulan K1 karena cakupan jadi semua tipe task:

| Bagian | File |
|---|---|
| Penyusun data (murni membaca) | `app/Services/TaskWorkTrailService.php` — `build(?FopTask, ?Task)` → `plan`, `realization`, `deviations`, `actions`, `transactions`, `timeline` |
| Export PDF | `app/Services/TaskWorkTrailExporter.php` (DomPDF, A4) + view `resources/views/tasks/work-trail-pdf.blade.php` — KOP CONNEXA, Ringkasan, Rencana vs Realisasi, Rincian Tindakan, Barang Lain, Timeline Audit, footer "Dicetak … oleh …". Font DejaVu Sans (Helvetica tidak punya glyph "→") dengan font subsetting lokal (~50 KB, bukan ~1 MB) |
| Partial bersama | `resources/views/tasks/partials/work-trail.blade.php` (menggantikan `infra-action-review.blade.php`, yang dihapus) |
| Riwayat Task FOP | `FopTaskController::showHistory()` + `historyPdf()`; route `fop-tasks.history.pdf` (`GET /fop-tasks/history/{fop_task}/pdf`, grup `fop_tasks.view`, `authorizeFopTaskScope`). Bagian "Histori Status" lama diganti "Histori Status & Jejak Pekerjaan" |
| Detail Task | `TaskController::show()` + `workTrailPdf()`; route `tasks.work-trail.pdf` (`GET /tasks/{task}/jejak/pdf`, `TaskPolicy::view` + penjaga timeline lama: owner/admin/fop/anggota tim). Blok "Riwayat Perubahan Status" lama diganti partial yang sama |

Sumber timeline: `fop_task_status_history` (label status), `TaskAuditTimeline::for()` (penolakan FOP dari `audit_logs` — termasuk penolakan ulang yang hanya mengubah `reject_reason`), mulai kerja via QR (+ jarak), laporan dikirim (`task_maintenances.created_at`), tiap tindakan infra, transaksi gudang task yang tidak menempel ke tindakan (dengan `notes` sebagai alasan koreksi), perubahan status kabel dari audit Master Kabel (dicocokkan ke tindakan lewat id kabel + selisih waktu ≤ 10 detik).

Label tindakan sekarang satu sumber: `TaskInfrastructureActionService::ACTION_LABELS` (9 jenis). Akibatnya teks lama "Penyambungan port"/"Pemasangan barang jaringan" di Detail Task menjadi "Sambung port antar node"/"Pasang barang jaringan" (test lama disesuaikan).

Batasan yang diketahui:
- Perubahan area/rencana FopTask oleh FOP **tidak** diaudit (FopTask tidak memakai `RecordsAuditLogs`); yang tampil hanya nilai rencana terakhir. Kalau perlu jejak perubahan rencana, itu task terpisah (menambah penulis riwayat → wajib tanya user dulu).
- Pencocokan status kabel memakai jendela waktu; ubah status manual dari Master Kabel di detik yang sama dengan laporan bisa ikut tercocokkan (sangat jarang).

Test: `tests/Feature/Network/RiwayatTaskJejakAuditTest.php` (6 test: dua halaman isi sama, penanda beda rencana + lokasi versi lama, dua penolakan + koreksi barang, export PDF (header `application/pdf` + isi view PDF), query tidak bertambah per tindakan, tipe MTN tetap punya timeline + export ditolak di luar scope Region).

### 7.1 Tambahan 2026-11-30 — Pending (disetujui user)

- **Tim dilepas tampil di Jejak Pekerjaan & PDF**: baris timeline "Tim dilepas — Nama (peran), … — alasan" dari `task_member_releases` (satu baris per kejadian pelepasan, pelaku = `released_by`, kosong = Sistem untuk auto-pending).
- **Peringatan di modal Pending** (teknisi «Reschedule» dan FOP «Pending») bila task **Sedang Dikerjakan**: Pending tidak mencatat pekerjaan yang sudah dilakukan (barang terpasang, meter roll, tindakan jaringan) karena laporan hanya diterima saat Sedang Dikerjakan/Lapor Nanti — arahkan ke kirim laporan atau Lapor Nanti. Task Terjadwal (belum mulai) tanpa peringatan.
- Teks modal Pending FOP diperbaiki: dulu tertulis "Tim teknisi yang sudah di-assign tidak akan terhapus", padahal sejak 2026-07-15 semua jalur Pending melepas tim.
- Test: `pending_mencatat_siapa_yang_dilepas_dari_tim_di_jejak_dan_pdf`, `modal_pending_memperingatkan_pekerjaan_setengah_jalan_tidak_tercatat`.

