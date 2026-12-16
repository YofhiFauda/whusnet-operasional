# Ingat Nama Pengirim per Pelanggan — Rancangan Singkat

Tanggal: 2026-12-15

## Tujuan & alasan
Admin/kolektor tidak perlu mengetik ulang Nama Pengirim yang sama tiap bulan,
dan Laporan Bulanan Admin bisa dicocokkan dengan mutasi rekening / setoran
kolektor karena rinciannya memuat nama pengirim.

## Keputusan user
- Nama Pengirim berlaku untuk metode **Transfer & Kolektor** (aturan lama
  `PaymentMethod::requiresSenderName()` tetap).
- Saat bayar, kolom Nama Pengirim **selalu tampil terisi nama terakhir
  pelanggan dan tetap bisa diedit** — tidak di-disable/readonly.
- Nama terbaru yang dipakai otomatis jadi ingatan baru pelanggan.
- Nama Pengirim muncul di rincian Laporan Bulanan Admin.

## Pendekatan
- **Dipilih: kolom `customers.last_sender_name`**, diperbarui di
  `PaymentObserver` (semua jalur masuk: form admin, bayar cepat, batch
  kolektor/teknisi, klaim isolir).
- Ditolak: menurunkan dari pembayaran terakhir tiap kali form dibuka — query
  per baris di tabel batch, dan aturan "kosong tidak menghapus" jadi rumit.

## Aturan
- Diperbarui hanya bila pembayaran bermetode Transfer/Kolektor, status valid,
  dan `sender_name` terisi. Kosong **tidak** menghapus ingatan (usulan Claude).
- Edit pembayaran lama memperbarui ingatan hanya bila pembayaran itu yang
  terbaru milik pelanggan (payment_date, lalu id) — revisi bulan lalu tak
  menimpa nama lebih baru (usulan Claude).
- Prefill di 3 form: `payments.create`, modal Bayar Cepat, tabel batch
  (`collector-pay-table`). `old()` tetap menang atas prefill.
- Perbaikan sekalian: batch hanya mengirim `sender_name` saat Transfer,
  padahal Kolektor juga berhak (`collector-pay-script.blade.php`).
- Laporan Bulanan Admin: field `pengirim` ditambah di `row()`; diisi pada
  rincian berbasis transaksi pembayaran (tagihan bulanan/dimuka, uang
  diterima, lebih bayar, dikembalikan); baris agregat tagihan/piutang "-".
  Modal rincian dapat kolom "Nama Pengirim".
- Backfill sekali di migration: `last_sender_name` = `sender_name` pembayaran
  valid terbaru (Transfer/Kolektor, terisi) tiap pelanggan.

## Non-goal
- Tidak menampilkan Nama Pengirim untuk Cash/Lainnya.
- Tidak menyimpan daftar banyak pengirim per pelanggan (cuma yang terakhir).

## Diserahkan ke builder
Penempatan kolom di modal rincian & export (kalau ada), nama test.
