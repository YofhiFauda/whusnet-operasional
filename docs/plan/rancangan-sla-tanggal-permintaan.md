# Rancangan — SLA Mengikuti Tanggal Permintaan Pelanggan

Status: **Diimplementasi 2026-12-08** (ADHOC-363), belum di-commit.
Bagian 1 adalah kondisi SEBELUM implementasi. Penyimpangan dari rancangan ada di §8.

Dokumen terkait: `docs/master/sla-timeline/`, `docs/plan/analisa-target-sla-ticketing.md`.

## 1. Diagnosa Awal

### Jenis SLA yang ada

| SLA | Disimpan di | Dihitung dari |
|---|---|---|
| Respons tiket | `tickets.sla_hours`, `sla_deadline_at` | Tiket dibuat. Berhenti saat ditutup, dibatalkan, atau diserahkan ke FOP |
| Penanganan FOP Task | `fop_tasks.handling_sla_hours` | SURVEY: pelanggan daftar. PSB: survey selesai. Lainnya: `task_date` |
| Pengerjaan teknisi | `tasks.sla_minutes` | Tombol Mulai. SURVEY: akhir hari jadwal |

`FopTask::slaDeadline()` punya satu cabang tambahan: PSB yang punya `client_request_date` dan belum dijadwalkan memakai akhir hari tanggal itu.

### Akar masalah

Tanggal permintaan pelanggan adalah janji, tetapi sistem hanya menghormatinya di satu cabang (PSB, belum dijadwalkan, papan FOP).

### Temuan

| # | Temuan | Lokasi |
|---|---|---|
| 1 | Alarm Telegram memakai 60 menit rata untuk survey dan pemasangan | `routes/console.php`, `CheckCountdownStatus` |
| 2 | Overdue survey/pemasangan hardcode 1 dan 3 hari, mengabaikan setting paket dan tanggal permintaan | `FopDashboardController.php` ±438-450 |
| 3 | SURVEY terjadwal: `Task` memakai akhir hari, `FopTask` memakai jadwal + 120 menit | `Task::slaDeadline()`, `FopTask::slaDeadline()` |
| 4 | Dokumen basi: masih menyebut `RELOKASI` dan "belum ada notifikasi otomatis" | `docs/master/sla-timeline/business-logic.md` |
| 5 | Begitu dijadwalkan, batas FOP Task diganti jadwal + durasi kerja. Notifikasinya tetap berjudul "SLA Handling Terlewat" | `FopTask::slaDeadline()` |
| 6 | Antrean Verifikasi: hitung mundur survey selesai + 3 hari, mengabaikan tanggal permintaan | `verifications/partials/queue-timer.blade.php` |
| 7 | Janji tanggal 16 yang dijadwalkan tanggal 18 tidak tercatat terlambat | `FopTask::usesClientRequestDeadline()` |
| 8 | Ticketing tidak punya isian tanggal permintaan | tabel `tickets`, form tiket |
| 9 | Untuk tipe selain PSB, `client_request_date` tidak memengaruhi SLA | `FopTask::slaDeadline()` |
| 10 | `client_request_date` dikosongkan saat status berubah, sehingga janji bisa hilang | `FopTaskController.php` ±707, 710, 861, 1292 |

## 2. Tujuan

- Satu tanggal janji berlaku sama di Ticketing, FOP Task, verifikasi, dan dashboard.
- Pelanggan boleh minta ganti tanggal, dan perubahannya terlacak.
- Batas SLA pengerjaan teknisi lebih longgar 2 jam.

**Bukan tujuan:** memblokir aksi karena terlambat. SLA hanya penanda; sanksi atau aturan lanjutan dikembangkan kemudian.

## 3. Pendekatan

| | Isi | Hasil |
|---|---|---|
| **A (dipilih user)** | Tanggal permintaan untuk semua tipe, termasuk Ticketing | Konsisten; menyentuh Ticketing, FOP, verifikasi, dashboard |
| B | Perbaiki pemasangan saja | Lebih kecil; tipe lain tetap tidak mengenal tanggal permintaan |

## 4. Keputusan User

1. Tanggal permintaan boleh digeser, dengan alasan wajib dan riwayat (tanggal lama, tanggal baru, siapa, kapan).
2. Jam respons tiket dan jam janji **terpisah**. Helpdesk/NOC tetap dikejar SLA respons walaupun janjinya masih jauh.
3. Tanggal permintaan terbawa dari tiket ke FOP Task.
4. Tanpa tanggal permintaan, aturan tetap seperti sekarang.
5. Terlambat tidak memblokir apa pun.
6. Batas SLA pengerjaan ditambah 2 jam. Cek jadwal bentrok **tetap** memakai durasi lama.

## 5. Rancangan

### 5.1 Tanggal permintaan di tiket

- Kolom baru `tickets.client_request_date` (date, nullable) dan isian opsional di form tiket.
- `TicketService::syncToFopTask()` menyalinnya ke `fop_tasks.client_request_date`.
- `tickets.sla_deadline_at` tidak berubah.

### 5.2 Satu aturan batas FOP Task

`FopTask::slaDeadline()` menjadi satu-satunya sumber:

1. Ada `client_request_date`: akhir hari tanggal itu, **semua tipe**, sudah dijadwalkan atau belum.
2. Tidak ada: aturan sekarang.

Ikutannya:

- `usesClientRequestDeadline()` tidak lagi mensyaratkan PSB atau belum dijadwalkan.
- Badge "Dijadwalkan" dan prioritas Low sebelum harinya berlaku untuk semua tipe. `autoSyncAndCalculatePriority()` sekarang hanya memproses tipe otomatis (SURVEY/PSB/DEAC), jadi cakupannya perlu disesuaikan.
- Antrean Verifikasi dan overdue dashboard FOP memakai aturan yang sama, bukan angka hardcode (temuan 2 dan 6).
- Saat FOP memilih jadwal melewati tanggal janji, muncul peringatan. Tetap bisa disimpan.
- `client_request_date` tidak lagi dikosongkan saat status berubah (temuan 10).

### 5.3 Ganti tanggal permintaan

- Aksi tersendiri di halaman Detail (inline toggle, sesuai konvensi), alasan wajib.
- PSB: ditulis ke `customer_surveys.requested_installation_date`, karena nilai di FOP Task adalah turunan dan akan tertimpa saat sinkron.
- Mengubah tanggal mereset `sla_breach_notified_at`.

### 5.4 Durasi SLA pengerjaan +2 jam

| Tipe | Cek bentrok (tetap) | Batas SLA (baru) |
|---|---|---|
| SURVEY | 120 | 240 |
| PSB | 240 | 360 |
| MTN | 180 | 300 |
| DEAC | 60 | 180 |
| C-REQ | 120 | 240 |
| O-REQ | 240 | 360 |
| INFR REQ | 480 | 600 |

(menit)

- `TaskType::slaMinutes()` mengembalikan angka baru; angka lama pindah ke method baru untuk penjadwalan.
- Semua cek bentrok memakai method baru: `TaskService::detectConflicts()` (query-nya sekarang membaca kolom `sla_minutes`), `TaskController` ±404, 410, 567, dan `TaskService` ±713.
- Task yang sudah ada tetap memakai `sla_minutes` lama. Karena itu `FopTask::slaDeadline()` harus membaca `task.sla_minutes`, bukan `category->slaMinutes()`; eager load yang hanya memuat `task:id,scheduled_at` ikut disesuaikan.
- Batas SURVEY di halaman teknisi tetap akhir hari jadwal.

## 6. Usulan Claude (belum dibahas, mohon diperiksa)

| Hal | Usulan |
|---|---|
| Temuan 3 | SURVEY terjadwal tanpa tanggal permintaan: FOP Task ikut aturan teknisi (akhir hari jadwal) |
| Temuan 1 | `check:countdown` membaca batas task yang sedang berjalan (`Task::isOverSla()`), bukan 60 menit |
| Temuan 4 | Dokumen master SLA diperbarui bersamaan |
| Riwayat ganti tanggal | Pakai audit log yang sudah ada dan ditampilkan di Detail; penulis `ticket_histories` dan `fop_task_status_history` tidak diubah |
| Hak ganti tanggal | Pemegang tiket (sebelum FOP) dan pemegang `fop_tasks.update` (sesudah FOP) |
| Data lama | Tanpa backfill; `client_request_date` yang sudah terisi langsung ikut aturan baru |

## 7. Diserahkan ke Perencanaan

- Letak persis isian di form tiket dan halaman Detail.
- Tiket batch (tanpa pelanggan): isian tetap boleh diisi atau disembunyikan.
- Daftar test: tiap temuan harus punya test yang merah di kode lama.

## 8. Penyimpangan Saat Implementasi

| Rancangan | Yang dikerjakan | Alasan |
|---|---|---|
| Ganti tanggal FOP lewat inline toggle di halaman Detail | Lewat modal Edit di papan FOP (alasan wajib muncul saat tanggal diubah) | Task FOP aktif tidak punya halaman Detail |
| Prioritas Low sebelum harinya untuk semua tipe | Tetap hanya SURVEY/PSB/DEAC | Tipe manual: prioritas diisi FOP/tiket, penimpaan otomatis tidak bisa dipulihkan |
| Riwayat ganti tanggal di Detail | Tampil di Detail Tiket dan Detail Riwayat FOP | Task FOP aktif tanpa tiket belum punya tempat menampilkannya |
| Peringatan jadwal lewat janji | Teks di modal Edit + badge "Jadwal lewat batas SLA" di papan | Badge juga menangkap jalur assign tim |

Belum tercakup: portal staf (scan QR) belum punya isian tanggal.

### Susulan: hitungan overdue dashboard FOP (disetujui user 2026-12-08)

Hitungan awal berangkat dari Task FOP, sehingga pelanggan tanpa task hilang, dua task terhitung dua, dan task basi ikut terhitung. Sekarang berangkat dari status pelanggan (`FopDashboardController::countOverdueCustomers()`): ber-task ikut `FopTask::slaDeadline()`; tanpa task ikut aturan lama (survey 1x24 jam, pemasangan survey selesai + 3 hari), dan kalau ada tanggal permintaan maka tanggal itu batasnya. Test: `DashboardFopOverdueTanpaFopTaskTest`.

### Koreksi aturan batas (user, 2026-12-08) - MENGGANTIKAN §5.2 poin 1

Tanggal permintaan adalah **titik mulai** SLA, bukan batas akhir. Batas = tanggal permintaan + lama SLA tipe/paket (hari penuh, dibulatkan ke atas, minimal 1), akhir hari. Contoh pemasangan 3 hari, minta tanggal 07: hari terakhir 09, terlambat mulai 10. Maintenance 1 hari: sama dengan tanggal permintaan. SLA tetap dihitung dari tanggal permintaan walau survey/ACC selesai belakangan (usulan Claude, tidak dibantah user). Rumus: `FopTask::requestDateDeadline()`.

### Susulan: ganti tanggal lewat data survey (disetujui user 2026-12-08)

Form data survey di Verifikasi dan Laporan Pemasangan dulu bisa menggeser tanggal tanpa alasan, dan perubahannya tidak ikut ke Task FOP. Sekarang (`CustomerVerificationEditService::updateSurveyData()`): mengganti atau mengosongkan tanggal yang sudah ada wajib beralasan; mengisi pertama kali tidak; Task FOP pemasangan yang masih terbuka ikut berubah; riwayat tampil di halaman Verifikasi. Sekalian: format tanggal riwayat, popup "Konfirmasi Ubah" (route jadi PUT), label papan FOP "Permintaan — tanggal".

Dicek di browser (database uji terpisah): alur tiket sampai papan FOP, antrean verifikasi, dan kedua form data survey. Dashboard FOP hanya lewat test otomatis.

### Susulan: countdown saat menunggu ACC (user, 2026-12-09)

- SLA tidak dijeda selama menunggu admin; berhenti hanya saat pekerjaannya selesai.
- Waktu survey selesai dibaca dari `Customer::surveyCompletedAt()` (Task survey `selesai`, kalau tidak ada dari data survey). Survey yang dilaporkan tanpa dijadwalkan dulu tampil "Belum Mulai".
- `verification_admin` keluar dari overdue pemasangan dashboard FOP.
- Verifikasi Registrasi menampilkan sisa SLA survey.

Test: `CountdownSlaMenungguAccTest`.
