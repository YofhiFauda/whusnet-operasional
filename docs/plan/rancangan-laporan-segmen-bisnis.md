# Rancangan Laporan Segmen Bisnis vs Home

Status: **rancangan, belum dikoding.** Dibaca oleh session lain — tidak ada konteks percakapan di sini.

## 1. Kondisi sekarang

- Laporan keuangan & operasional memakai satu set halaman terpusat:
  - `/reports/invoices`, `/reports/payments` (permission `reports.view`)
  - Laporan Bulanan Admin (tutup buku otomatis di `routes/console.php`)
  - `/reports/collector-monthly` (`collector_report.view`), `/reports/collector-payments`
- Semua pelanggan (Home + Bisnis) masuk satu angka. Tidak ada cara memisahkan performa paket Bisnis.
- Halaman Business Development `/business-development/customers` (`BusinessCustomerController`) sudah menampilkan pelanggan Bisnis, tetapi hanya daftar turunan read-only, bukan laporan.

## 2. Akar masalah

Belum ada dimensi "segmen" (Home / Bisnis) di query laporan. Filter tidak bisa diturunkan dari data yang ada tanpa aturan yang jelas.

## 3. Definisi segmen (sudah dikonfirmasi user)

- **Bisnis** = kategori paket dengan `installation_fee_approval_role_id` terisi.
  Dicek lewat `PackageCategory::needsInstallationFeeValidation()` (sudah ada).
- **Home** = kategori paket dengan `installation_fee_approval_role_id` NULL.
- Bukan `customers.customer_type`: field itu bisa tidak sinkron dengan paket. Sumber kebenaran biaya = paket.
- Definisi ini sudah dipakai `BusinessCustomerController`, antrean Verifikasi BD, dan `/customer-acquisitions`. Harus tetap satu sumber.

## 4. Solusi yang diusulkan

1. **Satu definisi segmen.** Tambah scope (mis. `Customer::scopeSegmen(string $segmen)`) yang memfilter lewat relasi paket → kategori. Dipakai juga oleh `BusinessCustomerController`. Tidak ada filter segmen yang ditulis ulang per laporan.
2. **Service laporan menerima `segment`** (`home` | `bisnis`) dan menerapkannya di query. Logika tagihan, pembayaran, dan bulanan admin tetap satu kode.
3. **Dua pintu route:**
   - Home: `/reports/*` yang ada, difilter `segment=home`.
   - Bisnis: grup baru di bawah `/business-development/reports/*`, memakai view Blade yang sama (partial) dan export yang sama, dengan `segment=bisnis` terkunci di controller.
4. **Permission sendiri** untuk Bisnis, mis. `business_report.view` / `business_report.export`, didaftarkan di Role Matrix. Jangan numpang `reports.view`.
5. **Region scope tetap berlaku.** Semua query lewat `EffectiveAccessService::getAllowedPopIds()` / `hasAllPopAccess()`.
6. **Jangan copy-paste template.** Satu view partial, satu service.

## 5. Keputusan (sudah dikonfirmasi user)

- **A. Segmen dicatat saat tagihan terbit (snapshot).** Tagihan yang sudah terbit tidak berubah. Kalau pelanggan pindah paket, segmen berlaku untuk tagihan periode baru. Perlu kolom segmen di `invoices`.
- **B. Pemisahan berlaku juga untuk data lama.** Data beku tidak perlu dihitung ulang. Catatan: pembayaran belum berjalan penuh, baru sebagian tagihan yang terbit. Pembayaran ikut segmen tagihannya (lewat `invoice_id`), tidak perlu kolom sendiri.
- **C. Home = semua non-Bisnis.** Home + Bisnis = total lama.

## 6. Risiko

- Mengubah query laporan keuangan → wajib test regresi total (Home + Bisnis = total lama).
- Snapshot tutup buku yang sudah beku tidak boleh diubah retroaktif tanpa keputusan user.
- Jangan tambah role per region atau permission langsung ke user.

## 7. Cara test (usulan)

- Feature test: filter `segment` pada invoice/payment report; total Home + Bisnis = total tanpa filter.
- Feature test: `/business-development/reports/*` menolak user tanpa `business_report.view`.
- Feature test: user Region terbatas tidak melihat pelanggan di luar scope.
- Test regresi `BusinessCustomerController` tetap memakai definisi segmen yang sama.

## 8. Implementasi (ADHOC-354, 2026-12-07)

- `App\Enums\BillingSegment` — satu tempat: segmen dari paket, segmen halaman dari route, permission & nama route per segmen.
- `invoices.segment` NOT NULL **tanpa default** — insert yang melewati observer gagal keras (dibuktikan test), bukan diam-diam jadi Home. Semua jalur produksi (`Invoice::create` di generator, AWAL, manual, kategori manual, putus langganan, biaya instalasi, CustomerController) lewat observer; cuma `SeedVolumeForBenchmark` (DevOnly) insert mentah dan sudah diisi `segment`.
- Segmen dari `invoices.internet_package_id` (NOT NULL sejak tabel dibuat) — tidak ada jalur cadangan ke paket layanan/pelanggan.
- **Keputusan yang perlu dikonfirmasi user:** Ganti Paket (prorata) TIDAK mengubah segmen tagihan bulan berjalan; koreksi data Edit Pelanggan (`CustomerPackageCorrectionService::syncIssuedInvoices()`) MENGHITUNG ULANG segmen tagihan yang belum dibayar sama sekali — koreksi berarti "paketnya memang salah input", jadi tagihan diperlakukan seolah terbit dengan paket benar. Tagihan yang sudah dicicil tidak disentuh jalur itu.
- Pembayaran tanpa tagihan (tidak ada di data sekarang, tapi skemanya memungkinkan) masuk Home, supaya Home + Bisnis = total.
- Snapshot tutup buku per segmen; baris gabungan lama (`segment` NULL) dibiarkan sebagai arsip, tidak dibaca. Periode yang sudah ditutup sebelum deploy perlu `billing:close-period --period=YYYY-MM` sekali — snapshotnya dibuat dari angka live SAAT itu, bukan angka saat tutup buku aslinya.
- Batas test: tidak menguji UI di browser (sidebar/judul hanya lewat HTML respons), tidak menguji data produksi nyata, dan backfill migration hanya diuji di sqlite.
