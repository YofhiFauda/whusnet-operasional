# Rancangan — Kwitansi Editable (ADHOC-335)

Permintaan user 2026-11-28: "Semua elemen di kwitansi + ukuran kertasnya bisa editable melalui UI." Di luar sprint aktif.

## 1. Kondisi sebelum perubahan (diagnosa)

- Isi lembar kwitansi ada di satu partial, `resources/views/payments/partials/kwitansi.blade.php` (ADHOC-94). Partial ini dipakai cetak staf (`payments/receipt`), Detail Pembayaran (print-only), cetak borongan kolektor, dan PDF/iframe Portal.
- Semua teks tetap ditulis langsung di template: kop `WHUSNET by CONNEXA DIGITAL NETWORK`, alamat + telepon, label tanggal, judul kolom, label ringkasan, "Terima kasih", dan 4 poin "Perhatian" yang berisi nomor konfirmasi bayar dan nomor teknisi.
- Ukuran kertas berupa konstanta `ReceiptPaperSize::WIDTH_IN/HEIGHT_IN` (9,5 × 5,5 inci, NCR). Konstanta ini dipakai `@page` cetak staf dan `setPaper()` dompdf Portal.
- **Akar masalah:** setiap perubahan nomor kontak, alamat, atau ukuran kertas wajib lewat developer dan deploy.

## 2. Keputusan user

| # | Keputusan |
|---|---|
| K1 | Semua elemen bisa diedit, begitu juga ukuran kertas. |
| K2 | **Global**, satu pengaturan untuk semua cabang (opsi A). Override per cabang bisa ditambah belakangan. |
| K3 | Pendekatan 1: tabel `receipt_settings` dengan kolom JSON `layout`. Pendekatan key-value umum dan template HTML/Blade bebas ditolak (abstraksi prematur dan risiko eksekusi kode/XSS di Portal). |

## 3. Rancangan

- **Data:** tabel `receipt_settings` (`layout` json, `created_by`), **insert-only** dengan pola yang sama seperti `cable_overage_rates`. Pengaturan yang berlaku adalah baris terbaru. "Kembalikan ke bawaan" juga disimpan sebagai baris baru, jadi riwayat tidak pernah dihapus.
- **`ReceiptLayoutService`** adalah satu-satunya pintu baca dan tulis:
  - `defaults()` sama persis dengan template lama.
  - `current()` menumpuk data tersimpan ke atas default, membuang kunci yang tidak dikenal, memaksa tipe data, dan memaksa kolom wajib tetap tampil.
  - Service didaftarkan sebagai `scoped` dan cache memorinya dibuang oleh `ReceiptSetting::saved/deleted`.
- **Yang bisa diedit:**
  - Kertas: lebar, tinggi, satuan in/mm, margin mm. Batasnya 2–17 inci setelah konversi.
  - Jenis huruf: sans, serif, atau mono (hanya font inti yang aman untuk dompdf).
  - Urutan 6 blok: kop, alamat, pelanggan+tanggal, tabel, terima kasih, perhatian.
  - Per blok: tampil/sembunyi, teks atau label, dan ukuran huruf.
  - Tabel: label 5 kolom; No/Paket/Harga bisa disembunyikan; Sub Total dan DP bisa disembunyikan; label Lebih Bayar, Titip Saldo, dan Total bisa diubah.
  - Perhatian: judul dan poin (maksimal 10 baris).
- **Yang tidak bisa diedit, dan alasannya:**
  - Data pelanggan, tanggal, dan nominal: ini isi, sumbernya `ReceiptPresenter`.
  - Kolom Keterangan dan Total, serta tabel secara utuh: tanpa nominal, kertas ini bukan kwitansi.
  - Baris Lebih Bayar dan Titip Saldo: ini fakta keuangan, tampil mengikuti data.
  - QR di cetak borongan kolektor: dipakai untuk pencocokan otomatis.
  - Ukuran kertas cetak borongan kolektor: tetap `size: auto` (kertas biasa, keputusan lama).
- **Keamanan teks:** semua teks pengaturan dirender dengan `{{ }}`. Alamat memakai `nl2br(e())`. Angka sudah dipaksa integer atau float sebelum masuk CSS.
- **UI:** Master > Pengaturan Kwitansi (`/master/kwitansi`). Satu halaman berisi form, pratinjau langsung, dan riwayat (pola Over Kabel, bukan modal).
  - Pratinjau memakai `POST /master/kwitansi/preview`: tidak menulis DB, merender partial asli dengan data contoh (`ReceiptPresenter::sample()`, bukan pembayaran nyata, supaya halaman global tidak membocorkan data lintas cabang), lalu hasilnya ditampilkan lewat `iframe srcdoc`.
- **RBAC:** feature `receipt_settings` (`view` untuk halaman dan pratinjau, `update` untuk simpan dan reset) lewat `ReceiptSettingFeatureSeeder`. Admin mendapatkannya lewat `RolePermissionSeeder`; role lain diatur di Role Matrix.
- **Cetak ulang** kwitansi lama memakai pengaturan terbaru. Tidak ada versi per pembayaran, karena isi dan angkanya tetap.

## 4. Deploy

1. `php artisan migrate`
2. `php artisan db:seed --class=ReceiptSettingFeatureSeeder`
3. Beri `receipt_settings.*` ke role terkait lewat Role Matrix (admin sudah dapat kalau `RolePermissionSeeder` dijalankan).
4. `npm run build`, karena ada kelas Tailwind baru.

Tabel kosong berarti tampilan bawaan, jadi deploy tanpa mengisi pengaturan tidak mengubah kwitansi apa pun.

## 5. Test

`tests/Feature/KwitansiEditableTest.php` (9 skenario): tampilan bawaan, pengaturan sampai ke cetakan dan ukuran PDF, escape HTML, kolom wajib, urutan blok, validasi, pratinjau tanpa simpan, riwayat simpan/reset, dan permission. Test kwitansi lama (`PaymentReceiptPrintTest`, `PaymentReceiptTest`, `KwitansiIsiSeragamAntarHalamanTest`, `KwitansiLembarBoronganTest`, `KwitansiPdfDicocokkanOtomatisTest`) tetap hijau.
