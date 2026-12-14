> **Arsip.** Dokumen lama/spesifikasi awal — sebagian tidak sesuai skema kode aktual (field fabrikasi seperti `capacity`/`used_ports`/`is_active` gak pernah ada). Lihat `../README.md`, `../business-logic.md`, `../database-schema.md` untuk kondisi kode terkini.

# Master Region (Point of Presence)

Master Region menyimpan data lokasi stasiun pemancar atau region operasional ISP. Region adalah komponen vital karena beroperasi sebagai referensi area layanan dan berperan aktif dalam mekanisme RBAC (Role-Based Access Control) di mana admin/staf region hanya boleh melihat data dari Region mereka sendiri.

## Fungsi Utama
1. Referensi titik distribusi jaringan pusat ISP.
2. Filter akses data pelanggan. Pegawai yang di-assign pada `Region A` tidak akan bisa melihat pelanggan di `Region B`.
3. Pencatatan alamat dan kontak perwakilan kantor region.
4. Auto-generate sequence ID/Kode Pelanggan (tiap Region biasanya memiliki kode prefix tersendiri).

## File Terkait
- **Model**: `app/Models/Pop.php`
- **Model Sequence**: `app/Models/PopSequence.php`
