> **Arsip.** Dokumen lama/spesifikasi awal — sebagian tidak sesuai skema kode aktual (field fabrikasi seperti `capacity`/`used_ports`/`is_active` gak pernah ada). Lihat `../README.md`, `../business-logic.md`, `../database-schema.md` untuk kondisi kode terkini.

# User Flow: Master Region

Dokumen ini mendeskripsikan skenario penggunaan fitur Master Region.

## Skenario Utama: Admin Menambah Region Baru

**Aktor**: Admin Pusat / Owner

**Langkah-langkah**:
1. User mengklik menu **Master Data** di Sidebar.
2. User memilih sub-menu **Region**.
3. User melihat daftar region yang sudah ada.
4. User mengklik tombol "Tambah Region Baru".
5. User mengisi form: Nama Region, Kode Prefix (Misal: `SBY` untuk Surabaya), Alamat, dan Telepon.
6. User menyimpan data. Sistem mencatat Region baru ke tabel `pops`.

## Dampak Lanjutan (Sistem Otomatis):
- Saat CS region mendaftarkan pelanggan dan memilih Region "Surabaya", sistem akan secara otomatis di belakang layar membuat record di `pop_sequences` untuk mencatat penomoran pelanggan perdana (Misal: SBY-202606-0001).
- Admin bisa mengatur RBAC agar pegawai B hanya bisa mengakses data di region Surabaya.
