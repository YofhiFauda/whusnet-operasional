<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('check:countdown')->everyFiveMinutes();
// `fop:reset-cancelled-tasks` DIHAPUS 2026-08-13 (ADHOC-34). Ia menghidupkan
// kembali Task FOP yang dibatalkan jadi `in_progress` tiap 00:01 — menghapus
// keputusan manusia tanpa jejak di riwayat tiket, dengan status yang palsu
// (tak ada teknisi yang mengerjakan) dan tanggal lama. Pembatalan Task FOP
// bersifat FINAL; penundaan sehari lewat Pending atau ubah tanggal.
// Penjaga: FopTasksTest::test_cancelled_task_stays_cancelled_and_is_never_auto_revived().
Schedule::command('billing:generate-monthly-invoices')->monthlyOn(1, '01:00');
// Tutup buku otomatis — bekukan angka Laporan Bulanan Admin bulan lalu.
// Kuncinya sendiri sudah berlaku sejak 00:00 (BookPeriod::isLocked()),
// jadi jam berapa pun command ini jalan tidak membuka celah.
Schedule::command('billing:close-period')->monthlyOn(1, '00:10');
// Hapus buku otomatis utang pelanggan putus yang masa tenggangnya habis
// (ADHOC-105). Jalan SETELAH close-period: write-off distempel bulan berjalan
// (bukan bulan yang sedang dibekukan), jadi urutannya tidak menggeser laporan
// bulan lalu — tapi tetap dijadwalkan sesudahnya supaya snapshot bulan lalu
// dipastikan sudah selesai dibuat sebelum data invoice berubah.
Schedule::command('billing:write-off-terminated')->monthlyOn(1, '00:20');
Schedule::command('notifications:prune-read')->dailyAt('00:30');
// Monitoring Isolir (docs/plan/Rancangan_Monitoring_Isolir_Pelanggan.md §21.1
// #1) — deteksi harian layanan menunggak baru, buat kasus "Menunggu Isolir".
// '00:25' — sesudah prune notifikasi, sebelum cutoff lain di bawah.
Schedule::command('isolir:sync-cases')->dailyAt('00:25');
// Retensi 30 hari foto percobaan penarikan alat yang DITOLAK (Review
// Penarikan Alat, keputusan user K5). '00:40' — sesudah prune notifikasi.
Schedule::command('device-retrieval:prune-photos')->dailyAt('00:40');
// Salinan foto upload latar (Lapis 2 kompresi) yang tokennya sudah lewat 24 jam.
// '00:45' — sesudah prune foto penarikan alat.
Schedule::command('uploads:prune-staging')->dailyAt('00:45');
Schedule::command('fop-tasks:check-sla-breach')->everyThirtyMinutes();
// '01:15' — hindari bentrok dgn billing:generate-monthly-invoices (01:00,
// cuma tanggal 1) dan notifications:prune-read (00:30).
Schedule::command('webhook-outbox:prune')->dailyAt('01:15');
// '00:05' — begitu hari berganti, task yang tanggal jadwalnya kemarin (atau
// lebih lama) tapi belum selesai di-pending & balik ke antrian FOP. Jangan
// hidupkan lagi pola "reset ke in_progress" (lihat komentar
// fop:reset-cancelled-tasks di atas, dihapus 2026-08-13) — arah command ini
// SEBALIKNYA: melepas task yang belum final, bukan menghidupkan yang sudah.
Schedule::command('tasks:auto-pending-overdue')->dailyAt('00:05');

// '00:07' — auto-expire barang di tangan teknisi (laporan user 2026-11-05).
// Setelah `tasks:auto-pending-overdue` (gak saling tergantung, cuma hindari
// bentrok jam yang sama) — begitu hari berganti, custody qty/SN/Roll kemarin
// langsung AUTO-DIKREDIT ke stok Gudang Region (keputusan user 2026-11-06,
// presumptif, tanpa konfirmasi fisik), lihat docblock TechnicianCustodyExpiryService.
Schedule::command('inventory:expire-overdue-custody')->dailyAt('00:07');

// Peringatan belum setor teknisi (ADHOC-122). Jam sama dengan config
// `billing.technician_close_time` (default 23:59). Hanya notifikasi.
Schedule::command('technicians:notify-unsettled')->dailyAt((string) config('billing.technician_close_time', '23:59'));

// Kamus Saran Kata (algoritma bantu gel. 4 §5) — data turunan read-only,
// dibangun malam saat sepi. Gagal = kamus lama tetap dipakai / fitur diam.
Schedule::command('phrase-suggestions:build')->dailyAt('02:30');
