# Database Schema — Task Teknisi

## Entity Relationship

```
tasks ──belongsTo──▶ customers (nullable)
      ──belongsTo──▶ pops
      ──belongsTo──▶ users (fop_id, created_by, updated_by, completed_by)
      ──hasMany───▶ task_teams ──belongsTo──▶ users
      ──hasOne────▶ task_maintenances
      ──hasOne────▶ task_creq_details
```

> **`task_evidences` dihapus (2026-08-06)** — fitur Foto Bukti generik dibuang total (model, controller, route, tabel). Migration `2026_08_06_140732_drop_task_evidences_table.php` (`down()` reversible kalau perlu rollback). Alasan & pengganti: lihat [business-logic.md § 5](business-logic.md#5-syarat-complete--laporan-pekerjaan-teknisi).

## Tabel `tasks`

Migrasi: `2026_06_24_000001_create`.

| Kolom | Tipe | Nullable | Keterangan |
|-------|------|----------|------------|
| `id` | bigint PK | | |
| `task_number` | string, unique | | Format `TASK-{tahun}-{urutan 4 digit}` |
| `customer_id` | FK → `customers.id`, restrict delete | ✔ | Kosong untuk task non-customer (maintenance infrastruktur, dll) |
| `pop_id` | FK → `pops.id`, restrict delete | | |
| `task_type` | string(30) | | Enum `App\Enums\TaskType` (sama dengan yang dipakai `FopTask`, lihat [docs/fop-task/database-schema.md](../fop-task/database-schema.md)) |
| `title` | string | | |
| `description` | text | ✔ | **Konten CUMA dari sumber issue tunggal** — `fop_task->issue` (jalur `FopTaskController::store()`/`update()`) atau `ticket->detail_keluhan` (jalur `TicketService::assignTechnicians()`, ticket-origin MTN/C-REQ). **JANGAN digabung** sama `fop_task->notes` atau `ticket->catatan_teknis` (fix 2026-08-07, lihat [business-logic.md § 9](business-logic.md#9-pemisahan-catatan--issue-teknis-catatan-fop-catatan-teknis-noc)) — dua sumber itu tetap harus kebaca teknisi, tapi lewat box terpisah di `tasks/show.blade.php`, bukan digabung string di sini. |
| `status` | string(30), default `draft` | | Enum `App\Enums\TaskStatus` |
| `scheduled_at`, `started_at`, `completed_at`, `cancelled_at` | timestamp | ✔ | |
| `cancel_reason`, `pending_reason`, `reject_reason` | string | ✔ | |
| `fop_review_status` | string | ✔ | `pending`/`approved`/`rejected` — diisi saat task `selesai` |
| `fop_id` | FK → `users.id`, null on delete | ✔ | FOP yang bikin/kelola task |
| `sla_minutes` | unsignedSmallInteger | ✔ | Dari `TaskType::slaMinutes()` saat create |
| `conflict_override` | boolean, default false | | Apakah konflik jadwal di-override saat create/edit |
| `created_by`, `updated_by` | FK → `users.id`, null on delete | ✔ | `updated_by` generic — ke-overwrite tiap update apapun (start/pending/cancel/reassign), **bukan** sumber kebenaran siapa yang nyelesaikan task |
| `completed_by` | FK → `users.id`, null on delete | ✔ | Migrasi `2026_08_07_144209_add_completed_by_to_tasks_table`. Teknisi yang menekan "Selesai" & kirim laporan — diisi **sekali** di `TaskService::complete()`, immutable setelahnya (beda dari `updated_by`). Lihat [business-logic.md § 10](business-logic.md#10-completed_by--siapa-yang-menyelesaikan-task) |
| `created_at`/`updated_at` | timestamp | | |

Index: `pop_id`, `customer_id`, `status`, `task_type`, `scheduled_at`, `fop_id`.

## Tabel `task_teams`

Migrasi: `2026_06_24_000002_create`. Pivot anggota tim per Task (beda dari `fop_task_team_user` di modul FOP — ini scoped ke 1 Task, bukan roster harian).

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| `id` | bigint PK | |
| `task_id` | FK → `tasks.id`, cascade delete | |
| `user_id` | FK → `users.id`, **restrict** delete (beda dari kebanyakan FK user lain yang nullOnDelete — user gak bisa dihapus kalau masih jadi anggota tim task) | |
| `role_in_task` | string(30), default `teknisi` | `lead` (anggota pertama) atau `teknisi` |

Unique: (`task_id`, `user_id`). Index: `user_id`.

## Tabel `task_maintenances`

Migrasi: `2026_07_01_152851_create`. 1:1 dengan `tasks` (khusus task tipe non-Survey/Pemasangan).

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| `id` | bigint PK | |
| `task_id` | FK → `tasks.id`, cascade delete | |
| `kendala_teknis` | text | Wajib |
| `kabel`, `modem`, `patchcord`, `sleeve`, `lainnya` | string | Opsional, catatan part yang dipakai |
| `opm_photo`, `speedtest_photo` | string | Wajib diisi saat submit laporan |

## Tabel `task_creq_details` (2026-09-26)

Migrasi: `2026_09_26_100000_create`. 1:1 dengan `tasks` (**hanya** task tipe `CREQ`) — kategori pekerjaan + tikor + status verifikasi biaya. Lihat [business-logic.md § 7b](business-logic.md#7b-kategori-c-req--verifikasi-biaya-2026-09-26) dan [rancangan](../plan/task-teknisi/rancangan-biaya-creq-verifikasi-cs.md).

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| `id` | bigint PK | |
| `task_id` | FK → `tasks.id`, cascade delete | |
| `category` | string | Enum `App\Enums\CReqCategory`: `pindah_lokasi`/`pindah_kabel`/`tambah_modem`/`migrasi`/`lainnya` |
| `category_custom_name` | string nullable | Wajib kalau `category=lainnya` |
| `target_pop_id` | FK → `pops.id`, null on delete, nullable | Migrasi `2026_10_08_100000_add_target_pop_id` (ADHOC-108). Wajib kalau `category=migrasi` — Region tujuan pindah, dieksekusi via `$customer->update(['pop_id' => ...])` biasa di `TaskMaintenanceController::store()` |
| `tikor_lama_lat`, `tikor_lama_lng`, `tikor_baru_lat`, `tikor_baru_lng` | decimal(10,7) nullable | Wajib kalau `category` = `pindah_lokasi`/`pindah_kabel`/`migrasi` |
| `is_billable` | boolean, default false | Checkbox "Task ini berbayar" di form |
| `billing_note` | text nullable | Wajib kalau `is_billable=true` |
| `verification_status` | string, default `pending` | Enum `App\Enums\CReqVerificationStatus`: `pending`/`verified`/`rejected` — hanya bermakna kalau `is_billable=true` |
| `verified_by` | FK → `users.id`, null on delete | CS (role helpdesk) yang approve/reject |
| `verified_at` | timestamp nullable | |
| `rejection_reason` | text nullable | Wajib diisi saat reject |
| `invoice_id` | FK → `invoices.id`, null on delete, nullable | Migrasi `2026_09_28_120000_add_invoice_id`. Tagihan Manual yang terbit saat "Setujui & Terbitkan Tagihan" (satu transaksi dengan verifikasi) |

`task_id` **unique** sejak migrasi `2026_09_28_100000_add_unique_task_id` — satu detail C-REQ per task.

Relasi: `Task::creqDetail()` (HasOne), `TaskCreqDetail::task()`, `TaskCreqDetail::verifier()` (BelongsTo `User`, `verified_by`), `TaskCreqDetail::invoice()` (BelongsTo `Invoice`).

## Tabel `task_maintenance_billing_details` (2026-10-10)

Migrasi: `2026_10_10_090000_create`. 1:1 dengan `tasks` (**hanya** task tipe `MAINTENANCE` polos yang ditandai berbayar) — mirror subset generik `task_creq_details` tanpa field khusus C-REQ. Lihat [business-logic.md § 7b](business-logic.md#7b-kategori-c-req--verifikasi-biaya-2026-09-26).

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| `task_id` | FK → `tasks.id`, **unique**, cascade delete | Satu detail per task |
| `is_billable` | boolean, default false | Checkbox "Task ini berbayar" (`mtn_is_billable`) |
| `billing_note` | text nullable | Wajib kalau `is_billable=true` |
| `verification_status` | string, default `pending` | Reuse enum `App\Enums\CReqVerificationStatus` (pending/verified/rejected) |
| `verified_by` | FK → `users.id`, null on delete | CS yang approve/reject |
| `verified_at` | timestamp nullable | |
| `rejection_reason` | text nullable | Wajib saat reject |
| `invoice_id` | FK → `invoices.id`, null on delete | Tagihan Manual yang terbit saat approve |

Baris **tidak** dibuat kalau laporan MTN tidak dicentang berbayar (beda dari C-REQ yang selalu punya baris).

## Tabel `task_billing_items` (2026-10-10)

Migrasi: `2026_10_10_090100_create`. Baris breakdown per-item untuk Verifikasi Biaya — dipakai bersama oleh C-REQ dan MTN. Satu-satunya rincian biaya per baris; `invoices` tetap flat (`amount` + `description` gabungan).

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| `id` | bigint PK | |
| `task_id` | FK → `tasks.id`, **restrictOnDelete** | Tabel finansial — tidak boleh cascade |
| `invoice_id` | FK → `invoices.id`, **NOT NULL**, restrictOnDelete | Ditulis dalam transaksi yang sama, setelah invoice terbit |
| `name` | string(150) | Nama baris ("Jual Modem", "Pasang Kabel", dst) |
| `amount` | decimal(12,2) | `min:0.01` per baris |
| `inventory_serial_sale_id` | FK → `inventory_serial_sales.id`, nullable, restrictOnDelete | Terisi hanya untuk baris "Jual Modem" yang auto-seed |
| `created_by` | FK → `users.id`, restrictOnDelete | |
| `timestamps` | | |

Relasi: `Task::billingItems()` (HasMany), `TaskBillingItem::task()`, `::invoice()`, `::inventorySerialSale()`, `::createdBy()`.

## Penjualan modem — `inventory_serials.ownership`, `customer_devices.acquisition_source`, `inventory_serial_sales` (2026-10-09)

- `inventory_serials.ownership` — string(20), default `company` (enum `App\Enums\DeviceOwnership`: `company`/`customer`). Penanda SATU-SATUNYA "modem ini wajib balik pas putus atau tidak". Data lama dibiarkan default `company` (tanpa backfill).
- `customer_devices.acquisition_source` — string(20), default `sewa` (enum `App\Enums\DeviceAcquisitionSource`: `sewa`/`beli_sendiri`/`beli_gudang`). Dipakai untuk badge Sewa/Beli Sendiri/Beli dari Gudang.
- `inventory_serial_sales` — ledger penjualan modem ke pelanggan. Kolom: `inventory_serial_id`, `customer_id`, `fop_task_id` (nullable), `price` decimal(12,2), `created_by`, timestamps. Semua FK `restrictOnDelete()`. Ditulis lewat `InventoryService::recordSerialSale()` (harga harus > 0). Sumber Laporan Barang Terjual ke Pelanggan.
## Tabel `customer_additional_devices` — status & penggantian (2026-10-31)

Perangkat tambahan (AP/STB) pelanggan. Kolom relevan: `customer_id`, `inventory_serial_id` (nullable — kosong = baris teks bebas/legacy, badge `Tanpa Stok`), `device_type`, `brand`, `model`, `serial_number`, `status` (string; `terpasang` default / `ditarik`), `retrieved_at`, `technical_note`.

- `ditarik` = riwayat (DEAC "Ambil Alat" atau diganti lewat Laporan Maintenance/C-REQ). Semua hitungan **jatah paket** memakai scope `active()` (`status != ditarik`), bukan `count()` polos.
- Scope lain: `installedFromWarehouse()` (`inventory_serial_id` terisi + `terpasang`), `terpasang()` (semua yang terpasang, termasuk teks bebas — kandidat "yang diganti").
- Penggantian menulis dua baris sekaligus (lama → `ditarik`, baru → `terpasang`) di `AdditionalDeviceReplacementService`; lihat `business-logic.md` §7c.
- `customer_installations.extra_device_shortage` (bool) + `extra_device_shortage_reason` (string 500) — kekurangan perangkat yang dilaporkan teknisi di Laporan Pemasangan; kini ditampilkan di Detail Pelanggan & langkah Perangkat Tambahan.
- SN tidak punya unique index (data legacy sudah berisi duplikat); keunikan ditegakkan di aplikasi oleh `CustomerDeviceSerialGuard` hanya saat SN berubah.

## Tabel `task_device_retrievals` (ADHOC-86)

Migrasi: `2026_09_19_100000_create`. 1:1 dengan `tasks` (**hanya** task tipe Ambil Modem / `DEAC`) — laporan lapangan pengambilan alat. Tabel sendiri, bukan numpang `task_maintenances`, karena form DEAC tidak punya kendala teknis / foto OPM / speedtest — memaksa kolom itu terisi berarti data palsu.

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| `id` | bigint PK | |
| `task_id` | FK → `tasks.id`, **unique**, cascade delete | Satu laporan per task; kirim ulang setelah FOP me-reject memakai `updateOrCreate` |
| `outcome` | string(20) | `App\Enums\DeviceRetrievalOutcome`: `diambil` / `tidak_ditemukan` / `ditolak` |
| `condition_photo` | string nullable | Foto kondisi alat (disk `public`, folder `device-retrieval/`); wajib kalau `outcome=diambil` |
| `accessories` | json nullable | Kunci dari `TaskDeviceRetrieval::ACCESSORY_OPTIONS` (form: cuma `adaptor`). Kunci lama `patchcord`/`kabel_lan`/`remote` masih bisa ada di data lama — labelnya di `ACCESSORY_LABELS` |
| `notes` | text nullable | Catatan teknisi; **wajib** kalau `outcome` ≠ `diambil` (alasan alat tidak diambil) |

**SN yang dibawa TIDAK disimpan di sini** — sumber kebenarannya `inventory_serials` + ledger `inventory_transactions` + `device_retrieval_logs` ([warehouse/database-schema.md](../warehouse/database-schema.md#device_retrieval_logs-2026_09_21_100000-adhoc-88)), supaya tidak ada dua salinan yang bisa menyimpang. Relasi: `Task::deviceRetrieval()` (HasOne), `TaskDeviceRetrieval::task()`.

## Perbandingan dengan `FopTask` / `fop_tasks`

| | `tasks` (modul ini) | `fop_tasks` (lihat [docs/fop-task](../fop-task/README.md)) |
|---|---|---|
| Representasi | Eksekusi teknisi (checklist, timer, evidence) | Tiket administratif FOP (SLA, prioritas, kategori) |
| Tim | `task_teams` (per-task, 1-3 anggota) | `technicians` (pivot `fop_task_user`) + `FopTaskTeam` (roster harian lintas-tiket) |
| Siapa bikin | `TaskService::create()` (FOP manual) ATAU auto dari `CustomerWorkflowService::transition()` | `FopTaskController` (manual ATAU auto-sync dari status Customer) |
| Link | `fop_tasks.task_id` → `tasks.id` (1 FopTask generate 1 Task saat teknisi di-assign) | — |

## Model Relations (ringkas)

```php
// Task
customer(): BelongsTo(Customer::class)
pop(): BelongsTo(Pop::class)
fop(): BelongsTo(User::class, 'fop_id')
teamMembers(): HasMany(TaskTeam::class)
maintenanceReport(): HasOne(TaskMaintenance::class)
creqDetail(): HasOne(TaskCreqDetail::class)             // khusus task C-REQ, 2026-09-26
deviceRetrieval(): HasOne(TaskDeviceRetrieval::class)   // khusus task Ambil Modem (DEAC), ADHOC-86
maintenanceBillingDetail(): HasOne(TaskMaintenanceBillingDetail::class) // MTN polos berbayar, 2026-10-10
billingItems(): HasMany(TaskBillingItem::class)         // breakdown per-item Verifikasi Biaya (C-REQ & MTN), 2026-10-10
auditLogs(): MorphMany(AuditLog::class, 'auditable')

// TaskTeam
task(): BelongsTo(Task::class)
user(): BelongsTo(User::class)
```

## Audit

`Task` — trait `RecordsAuditLogs`, module `Task Management`, event `created`/`updated`/`deleted` otomatis. Ditambah manual `AuditLog::log()` di `TaskService` untuk aksi domain-specific: `started`, `pending`, `report_deferred`, `completed`, `cancelled`, `reassigned`, dan di `TaskController` untuk `pending`/`reschedule`/`approved`/`rejected`. Sejak 2026-08-13 service **tidak lagi** menulis `created`/`updated` manual — itu duplikat persis tulisan trait. Timeline di Detail Task disaring `App\Support\TaskAuditTimeline` (penyajian saja; tabel `audit_logs` tetap utuh). `task_teams`, `task_maintenances` **tidak** py audit trait sendiri — perubahan di tabel ini cuma keliatan lewat perubahan `tasks` punya (kalau di-log manual) atau tidak sama sekali.

## `task_member_releases` (ADHOC-298, 2026-11-14)

Jejak anggota tim yang dilepas saat task di-Pending — sumber entri Pending di Riwayat Task Saya.

| Kolom | Tipe | Catatan |
|---|---|---|
| `task_id` | FK `tasks` | cascade on delete |
| `user_id` | FK `users` | restrict; teknisi yang dilepas |
| `role_in_task` | varchar(30) null | salinan dari `task_teams` |
| `reason` | varchar(255) | alasan pending |
| `source` | varchar(30) | `reschedule` (teknisi) / `pending` (FOP) — sama dengan aksi audit |
| `released_by` | FK `users` null | pelaku; null on delete |
| `released_at` | timestamp | |

Index `(user_id, released_at)`. Tanpa unique — satu task bisa di-pending berkali-kali. Tabel terpisah karena `task_teams` unique `(task_id, user_id)` dan barisnya wajib dihapus saat Pending.
