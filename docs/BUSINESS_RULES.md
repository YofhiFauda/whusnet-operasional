# BUSINESS_RULES.md

# Website Billing ISP Berbasis Master Data Pelanggan

## Tujuan Dokumen

Dokumen ini berisi aturan bisnis utama yang wajib diikuti dalam pengembangan Website Billing ISP.
Semua fitur yang dibuat oleh AI/developer wajib mematuhi aturan ini.

Jika ada instruksi coding yang bertentangan dengan dokumen ini, AI wajib berhenti dan meminta konfirmasi.

---

# 1. Prinsip Utama Sistem

Sistem ini bukan sekadar aplikasi pembayaran. Sistem ini adalah aplikasi billing ISP yang menjadikan master data pelanggan sebagai pusat sistem.

Urutan logika utama:
```txt
Region
→ RBAC (Role, Permission, Scope)
→ Paket Internet
→ Input/Import Data Pelanggan
→ Validasi Kelengkapan Data
→ Aktivasi Layanan
→ Tagihan
→ Pembayaran
→ Laporan
```

Aturan Utama:
1. Billing/tagihan tidak boleh dibuat tanpa data pelanggan aktif.
2. Pembayaran tidak boleh dibuat tanpa invoice yang valid.
3. Invoice tidak boleh dibuat jika pelanggan belum berstatus aktif atau siap billing.
4. Pelanggan boleh disimpan walaupun datanya belum lengkap (status draft/perlu dilengkapi).
5. Pelanggan yang belum lengkap tidak boleh masuk ke billing aktif.
6. Data pelanggan manual dan import harus masuk ke struktur database yang sama.
7. Setiap data penting dan perubahan status wajib dicatat di audit log.
8. User hanya boleh mengakses fitur dan data sesuai kombinasi Role, Permission, dan Region Scope yang ditugaskan.
9. **Pencegahan Kehilangan History:** Penghapusan akun user (Sales, Teknisi, Kasir, dsb) dilarang menggunakan cascade delete yang dapat menghapus transaksi atau log aktivitas mereka. Akun user wajib menggunakan soft delete, dan relasi transaksi luar wajib menggunakan constraint `onDelete('restrict')` atau `onDelete('set null')` agar data historis laporan keuangan dan audit log tetap utuh.

---

# 2. Aturan Region

## 2.1 Fungsi Region
Region digunakan untuk:
1. Mengelompokkan pelanggan berdasarkan wilayah operasional.
2. Membatasi akses Admin Region atau role lokal lainnya.
3. Menjadi dasar filter laporan keuangan dan operasional.
4. Mengelompokkan penugasan tim teknisi dan sales lapangan.

## 2.2 Struktur Region
Struktur Region yang digunakan bersifat hierarkis:
```txt
Perusahaan / Pusat
└── Pusat
    └── Region
        └── POP
            └── Pelanggan
```

## 2.3 Aturan Operasional Region
1. Setiap pelanggan wajib terhubung ke salah satu Region.
2. Region dapat memiliki parent Region dan child Region (POP).
3. Region memiliki tipe: `pusat`, `cabang`, dan `mini_pop`.
4. Region dapat aktif atau nonaktif. Region nonaktif tidak boleh dipilih untuk pelanggan baru atau perpindahan paket.
5. Filter laporan dan dashboard wajib mendukung penyaringan berbasis Region.
6. Data transaksi pelanggan, invoice, dan pembayaran wajib menyimpan field `pop_id`.

---

# 3. Aturan Advanced RBAC (Role & User Scope)

Sistem memisahkan secara mutlak antara **Role** (hak fungsi aksi/permission) dan **User Scope** (hak wilayah cakupan data Region).

## 3.1 Sembilan Role Utama & Batasan Hak Bisnis

### 1. Owner
*   **Fungsi:** Pemilik bisnis tingkat tertinggi.
*   **Hak Akses:** Otoritas penuh (all permissions) untuk melihat dan mengubah seluruh konfigurasi sistem, keuangan, data pengguna, audit log, serta pengaturan keamanan global.

### 2. Atasan
*   **Fungsi:** Manager / Manajemen Pusat.
*   **Hak Akses:** Memantau dashboard global, melihat semua laporan keuangan, dan memantau audit log.
*   **Larangan Keras:** Tidak boleh melakukan penambahan, perubahan (update), atau penghapusan (delete) pada data konfigurasi sistem inti, user, role, dan transaksi pembayaran.

### 3. Admin
*   **Fungsi:** Operator Pusat.
*   **Hak Akses:** Mengelola master data Region, paket internet, user management global, registrasi pelanggan, verifikasi, manajemen tagihan, dan validasi pembayaran.
*   **Larangan Keras:** Tidak boleh mengubah kontrol akses Owner tanpa izin tertulis atau mengubah konfigurasi sistem sensitif yang khusus untuk Owner.

### 4. NOC (Network Operations)
*   **Fungsi:** Tim teknis jaringan pusat/region.
*   **Hak Akses:** Mengelola data teknis pelanggan (IP Address, VLAN ID, PPPoE, perangkat modem, survey, pemasangan) dan melihat log jaringan.
*   **Larangan Keras:** Tidak boleh mengakses menu pembayaran, membuat invoice baru, memvalidasi pembayaran masuk, atau melihat laporan keuangan.

### 5. Helpdesk
*   **Fungsi:** Helpdesk Tingkat Pusat/Region.
*   **Hak Akses:** Melihat data pelanggan umum, mendaftarkan keluhan, membuat registrasi pelanggan baru, melihat status tagihan, mencetak kwitansi pembayaran.
*   **Larangan Keras:** Tidak boleh mengubah nominal tagihan yang sudah terbit, mengubah data teknis sensitif (seperti password PPPoE/WiFi), atau menghapus data pelanggan dari database.

### 6. FOP (Field Operations)
*   **Fungsi:** Koordinator Lapangan Region.
*   **Hak Akses:** Mengatur penjadwalan survey, menugaskan tim teknisi ke pelanggan, memvalidasi laporan survey fisik, dan menyetujui kesiapan instalasi.
*   **Larangan Keras:** Tidak boleh mengubah nominal tagihan, mencatat pembayaran keuangan, atau melihat laporan keuangan global.

### 7. Teknisi
*   **Fungsi:** Eksekutor Lapangan.
*   **Hak Akses:** Mengisi laporan survey fisik, melakukan instalasi perangkat modem, mengubah status pemasangan, mengunggah foto teknis, serta melihat/mengubah detail teknis perangkat pelanggan.
*   **Larangan Keras:** Tidak boleh mencatat pembayaran, mengunggah bukti transfer bank, mengubah nominal tagihan, membuat invoice, atau mengakses laporan keuangan.

### 8. Sales
*   **Fungsi:** Agen Penjualan Calon Pelanggan.
*   **Hak Akses:** Menginput form registrasi calon pelanggan baru dan memantau status registrasinya sendiri. **Skip Survey** (permission `customers.registration.skip_survey`, 2026-08-21): boleh melewati tahap survey lapangan asal input data survey lengkap (ODP terdekat, estimasi kabel, tingkat kesulitan, foto rumah, foto ODP) + titik koordinat langsung di form registrasi — pelanggan lompat langsung ke antrean ACC Admin.
*   **Larangan Keras:** Tidak boleh melihat detail teknis jaringan pelanggan lain, tidak boleh mengakses menu penagihan/pembayaran, dan dilarang melihat laporan keuangan.

### 9. Admin Region
*   **Fungsi:** Administrator Wilayah/Region.
*   **Hak Akses:** Mengelola operasional harian region terkait, mendaftarkan pelanggan di wilayahnya, menerbitkan invoice manual di wilayahnya, dan mencatat/memvalidasi pembayaran lokal.
*   **Larangan Keras:** Tidak boleh melihat data pelanggan di luar Region wilayah kerjanya (terisolasi scope), tidak boleh mengubah role global, dan dilarang memodifikasi permission matrix.

---

## 3.2 Aturan User Scope (Pembatasan Wilayah Data)

Setiap user dihubungkan ke role beserta **Scope Type** yang menentukan cakupan data yang berhak diakses:

1.  **Scope `all_pop`:**
    *   Akses tanpa filter wilayah Region (melihat seluruh Indonesia).
    *   *Role default:* Owner, Atasan, Admin, NOC Pusat.
2.  **Scope `selected_pop`:**
    *   Hanya dapat melihat data yang terhubung ke Region tertentu yang ditunjuk secara eksplisit di tabel target.
    *   *Role default:* Admin Region, Helpdesk Region, FOP Region.
    *   *Pengecualian:* Admin Region tidak boleh melihat data dari Region lain.
3.  **Scope `pop_tree`:**
    *   Dapat mengakses data di Region utama yang ditunjuk beserta sub-Region (POP) di bawahnya secara hierarkis.

`ScopeType` cuma 3 nilai di atas (`app/Enums/ScopeType.php`) — **bukan** ScopeType terpisah: `assigned_only`/`own_created` tidak ada sebagai Scope Type. Pembatasan "cuma tugas/pelanggan milik user ini sendiri" ditangani di QUERY, di atas scope Region yang mana pun di atas, mis. permission `task.view.own` + `TaskPolicy::viewOwn` (Teknisi Lapangan — tugas yang di-assign ke dirinya) atau filter `created_by` di controller terkait (Sales Lapangan). Jangan tafsirkan ini sebagai ScopeType kelima/keenam saat menulis kode baru.

---

# 4. Aturan Data Pelanggan

## 4.1 Pelanggan Adalah Pusat Sistem
Semua modul berikut wajib terhubung ke pelanggan:
*   Alamat Lengkap & Koordinat GPS
*   Region Penugasan
*   Paket/Layanan Aktif
*   Riwayat Survey & Pemasangan
*   Data Perangkat & Konfigurasi Teknis
*   Dokumen Pendukung (KTP/Foto)
*   Invoice Tagihan
*   Pembayaran & Kuitansi
*   Audit Log Pelanggan

## 4.2 Status Kelengkapan Data
Status kelengkapan data pelanggan diatur sebagai berikut:
1.  `draft`
2.  `perlu_dilengkapi`
3.  `lengkap`
4.  `siap_billing`

Aturan Status:
- Pelanggan baru dari registrasi sales/form manual disimpan dengan status `draft`.
- Jika data wajib siap billing belum terisi, status otomatis diubah ke `perlu_dilengkapi`.
- Jika seluruh field wajib siap billing terisi penuh, status menjadi `lengkap`.
- Ketika layanan fisik telah dipasang dan diaktifkan (melalui verifikasi akhir), status diubah menjadi `siap_billing` (aktif masuk siklus bulanan).
- Pelanggan yang statusnya belum `siap_billing` tidak boleh diterbitkan invoice aktif bulanan.

## 4.3 Field Wajib Siap Billing
Pelanggan hanya boleh masuk ke status `siap_billing` jika field berikut telah diisi:
1.  Nama lengkap.
2.  Nomor HP (WhatsApp).
3.  Alamat lengkap.
4.  Desa/Kelurahan.
5.  Kecamatan.
6.  Kota/Kabupaten.
7.  Region.
8.  Paket internet aktif.
9.  Harga bulanan (snapshot saat aktivasi).
10. Tanggal aktivasi layanan.
11. Tanggal jatuh tempo billing bulanan.
12. Status layanan (`aktif`).

## 4.4 Field Teknis (Tidak Wajib MVP)
Field berikut boleh kosong pada awal registrasi, namun wajib dilengkapi oleh Teknisi setelah pemasangan selesai:
1.  Username PPPoE.
2.  Password PPPoE.
3.  Serial Number Modem/ONT.
4.  SSID & Password WiFi.
5.  VLAN ID & Port ODP.
6.  Redaman (dBm).

---

# 5. Aturan Import Data Pelanggan

1.  **Validasi Ketat:** Data hasil import tidak boleh langsung dimasukkan ke master pelanggan aktif tanpa validasi keunikan ID pelanggan lama, kecocokan nama Region, dan nama paket internet yang terdaftar di sistem.
2.  **Preview & Koreksi:** Sistem wajib menampilkan preview data import yang gagal (invalid) dengan menyajikan nomor baris, nama field, dan alasan error agar Admin dapat mengoreksi file sebelum melakukan submit akhir.

---

# 6. Aturan Aktivasi Layanan

1.  Aktivasi layanan mengubah pelanggan berstatus `lengkap` menjadi `siap_billing`.
2.  **Pembuatan CID:** Customer ID (CID) resmi sistem baru hanya boleh di-generate otomatis saat proses verifikasi final / aktivasi pertama kali dilakukan.

---

# 7. Aturan Billing & Invoice

1.  **Bukan Manual dari Nol:** Invoice bulanan harus diturunkan otomatis dari kombinasi: Pelanggan Aktif + Paket Aktif + Harga Layanan Snapshot + Periode Tagihan.
2.  **Pencegahan Invoice Ganda:** Sistem harus memblokir pembuatan invoice dengan periode tagihan yang sama untuk satu pelanggan yang sama guna mencegah double billing.
3.  **Status Invoice:** Terdiri dari `belum_dibayar`, `sebagian`, `lunas`, `batal`, dan `tak_tertagih` (piutang yang dihapus buku, ADHOC-90 — tagihannya sah, hanya diakui tak akan tertagih; sengaja di luar hitungan piutang/tunggakan, lihat `InvoiceStatus::TAK_TERTAGIH`). Invoice yang sudah berstatus `lunas` tidak boleh dihapus atau dibatalkan tanpa hak akses Owner dan audit log yang ketat.
4.  **Jatuh Tempo vs Piutang (2026-09-21):** `due_date` (default tanggal 10) hanya formalitas sistem / label UI — tidak ada denda, blokir, atau status "terlambat" karena lewat tanggal itu. Batas riil pembayaran adalah akhir bulan `billing_period`. Begitu bulan berganti, tagihan `belum_dibayar`/`sebagian` dari periode lalu menjadi **piutang**, karena kas admin/pembukuan bulan sebelumnya ditutup **selalu tanggal 1** setiap bulan — jadi batas piutang = pergantian bulan kalender persis, tidak perlu dikonfigurasi. Alur: tagihan terbit tanggal 1 (`billing:generate-monthly-invoices`, 01:00) → `due_date` tanggal 10 (label) → bebas bayar sampai akhir bulan → tanggal 1 bulan berikutnya jadi piutang. Tagihan `sebagian` ikut jadi piutang sebesar `remaining_amount`; `lunas`/`batal` tidak pernah piutang. Pelunasan piutang tercatat di laporan uang masuk pada bulan uang diterima. **Istilah baku:** *tunggakan* = *piutang* (periode sebelum bulan berjalan, belum lunas); *belum dibayar* = semua tagihan belum lunas termasuk bulan berjalan. Angka berlabel "Tunggakan"/"Piutang" (dashboard, halaman Tagihan, Laporan Tagihan, hub pelanggan) wajib memakai `scopePiutang()`; angka kolektor (Worksheet/Worklist) memakai "Belum Dibayar" karena kolektor menagih bulan berjalan juga. Satu-satunya definisi di kode: `Invoice::scopePiutang()` / `Invoice::isPiutang()`; jangan bandingkan `due_date` dengan hari ini untuk menentukan terlambat. **Worklist Kolektor ikut berbasis periode (2026-09-23):** tagihan boleh ditagih kolektor begitu periodenya berjalan (`billing_period <= bulan ini`, `CollectorWorklistService::dueInvoices()`) — jendela lama `collector_due_window_days` (`due_date <= hari ini + N`) dihapus. Ganti paket (upgrade/downgrade) juga tidak mengubah `due_date`.

---

# 8. Aturan Pembayaran

1.  Pembayaran wajib mencatat relasi ke Invoice, Pelanggan, Region, dan User Penerima (Kasir/Admin Region yang memproses).
2.  Status pembayaran terdiri dari `valid` dan `ditolak` (`PaymentStatus`; status `pending` dihapus dari enum 2026-08-03 — tidak ada payment yang "menunggu validasi"). Status `ditolak` tidak boleh mengurangi nilai sisa tagihan pada invoice.
3.  Setiap pencatatan pembayaran wajib menulis log ke audit log sistem secara instan.
4.  **Batch kolektor, teknisi, dan portal staf tidak menerima lebih bayar (2026-10-05).** Tunai + saldo per tagihan tidak boleh melebihi sisa tagihan. Kelebihan uang hanya bisa dicatat lewat form Tagihan admin, yang masuk saldo pelanggan dengan konfirmasi.
5.  **Saldo pelanggan boleh dipakai kolektor, teknisi, dan portal staf** per tagihan (checkbox "Pakai saldo", default tidak dicentang), dengan batas `min(saldo, sisa tagihan)`. Saldo bukan uang fisik dan tidak masuk setoran tunai.
6.  **Transfer** wajib memilih rekening aktif dari master. Snapshot rekening disimpan di payment.
7.  **Pengecualian poin 3 — import pembayaran legacy massal (ADHOC, 2026-10-26):** rekalkulasi `paid_amount`/`remaining_amount`/`invoice_status` per baris pembayaran legacy di `CustomerController::confirmImport()` memakai `Invoice::updateQuietly()`, BUKAN `update()` biasa — sengaja tidak menulis audit log per baris (`Invoice` pakai trait `RecordsAuditLogs`, default mencatat `updated`). Pencatatan pembayaran NYATA (form admin, kolektor, teknisi, portal staf) tetap wajib instan sesuai poin 3; pengecualian ini HANYA untuk jalur import data historis, yang sudah punya satu baris audit ringkasan per batch (`action: 'confirm'`, `AuditLog::create` di akhir transaksi import). Pola yang sama dipakai `Customer::updateQuietly()` di jalur import yang sama — lihat komentar di kode.

---

# 9. Aturan Dashboard & Laporan

1.  Dashboard dan laporan wajib mengimplementasikan filter Region otomatis di tingkat query backend (mematuhi User Scope).
2.  Admin Region hanya boleh mengekspor laporan untuk wilayah Region yang ditugaskan padanya.

---

# 10. Aturan Audit Log

1.  Audit log wajib mencatat detail: `user_id`, `action` (create, update, delete, dll), `model_type`, `model_id`, `before_values` (JSON), `after_values` (JSON), `ip_address`, dan `user_agent`.
2.  Audit log dilindungi secara ketat: tidak boleh diedit atau dihapus oleh role manapun kecuali Owner (atau otomatis terarsipkan secara aman di server).

---

# 11. Studi Kasus Operasional: Putus Langganan, Cuti, & Status Tagihan (2026-10-02)

### 11.1 Prinsip Dasar Hubungan Tagihan & Pelanggan Putus/Cuti
1. **Putus Langganan (*Termination*):** Menghentikan langganan secara permanen. Status pelanggan berubah menjadi `terminated`. Penarikan perangkat dijadwalkan ke teknisi. Cron bulanan **otomatis berhenti selamanya** untuk pelanggan ini.
2. **Cuti Berlangganan (*Billing Waiver*):** Libur sementara (1–2 bulan). Status pelanggan tetap aktif/berjalan. Tagihan pada periode cuti diubah menjadi status **Batal (*Waiver*)** dan cron tidak men-generate tagihan baru di bulan cuti.
3. **Pemisahan Aksi:** Aksi Putus Langganan fokus pada status putus + denda + penarikan alat. Aksi Bebas Tagihan (Cuti) dilakukan mandiri via tombol *Bebaskan Tagihan Periode* di Detail Pelanggan.

### 11.2 4 Studi Kasus Nyata

#### Kasus 1: Pindah Domisili (Normal — Tanpa Masalah / Skema 1)
- **Kondisi:** Pelanggan berhenti baik-baik karena pindah rumah. Tagihan bulan berjalan sudah lunas.
- **Tindakan Admin:** Form Putus Langganan $\rightarrow$ Alasan: *Pindah Domisili* $\rightarrow$ Denda: *Rp 0* (karena masa kontrak sudah > 1 tahun).
- **Efek Sistem:** Pelanggan menjadi `terminated`, tiket penarikan modem terbit ke teknisi, tidak ada tagihan baru di bulan-bulan berikutnya (*Case Closed*).

#### Kasus 2: Berhenti Sebelum Kontrak Berakhir (Kena Denda Penalti)
- **Kondisi:** Pelanggan berhenti di bulan ke-3 (kontrak minimal 12 bulan).
- **Tindakan Admin:** Form Putus Langganan $\rightarrow$ Alasan: *Permintaan Sendiri* $\rightarrow$ Input Denda: *Rp 250.000*.
- **Efek Sistem:** Status `terminated`, 1 invoice Tagihan Manual (Denda) terbit di menu Tagihan. Pelanggan melunasi denda $\rightarrow$ alat ditarik $\rightarrow$ selesai.

#### Kasus 3: Menolak Bayar karena Layanan Mati di Bulan Terakhir (Bebas Tagihan / Cuti)
- **Kondisi:** Pelanggan tidak bayar September karena internet mati sepanjang bulan. Awal Oktober pelanggan konfirmasi berhenti.
- **Tindakan Admin:**
  1. Di Detail Pelanggan, klik *Bebaskan Tagihan / Cuti* $\rightarrow$ Pilih periode *September* (status tagihan September menjadi `batal`).
  2. Klik *Request Putus Langganan* $\rightarrow$ Alasan: *Tutup Layanan*.
- **Efek Sistem:** Tagihan September dibatalkan (hilang dari piutang), pelanggan putus bersih tanpa sisa utang gantung.

#### Kasus 4: Pelanggan Macet / Kabur (Hapus Buku $\rightarrow$ Skema 2)
- **Kondisi:** Pelanggan menunggak 2 bulan lalu kabur. Kolektor gagal menagih.
- **Tindakan Admin:**
  1. Admin memutus sepihak (*Request Putus Langganan* $\rightarrow$ Alasan: *Macet / Menunggak*).
  2. Sisa tagihan macet dibiarkan hingga masa tenggang lewat $\rightarrow$ otomatis/manual di-**Hapus Buku (*Write-Off / Tak Tertagih*)**.
- **Efek Sistem:** Tagihan **HILANG dari menu Tagihan aktif** (agar tidak mengotori target kerja bulanan kasir) dan **PINDAH ke tabel Pelanggan Putus** pada kolom *Tagihan Tak Tertagih*.
- **Pemulihan (*Reactivate*):** Jika pelanggan suatu saat ingin pasang internet baru, admin membuka list Pelanggan Putus $\rightarrow$ klik badge Tak Tertagih $\rightarrow$ klik **"Kembalikan ke Tagihan"** $\rightarrow$ tagihan muncul kembali di menu Tagihan untuk dilunasi sebelum aktivasi baru.

