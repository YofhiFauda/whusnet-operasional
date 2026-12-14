> **Arsip.** Dokumen lama/spesifikasi awal — sebagian tidak sesuai skema kode aktual (field fabrikasi seperti `capacity`/`used_ports`/`is_active` gak pernah ada). Lihat `../README.md`, `../business-logic.md`, `../database-schema.md` untuk kondisi kode terkini.

# Flowchart: Generate Sequence per Region

Berikut adalah alur bagaimana Master Region digunakan di backend untuk memberikan `customer_code` (ID Pelanggan) baru yang berurutan per region.

```mermaid
flowchart TD
    Start([Simpan Customer Baru]) --> AssignPOP["Pelanggan di-assign ke Region ID: 1 (MLG)"]
    AssignPOP --> LockSequence[DB Transaction: Lock row pop_sequences untuk MLG bulan ini]
    LockSequence --> CekSeq{Ada Record Sequence?}
    
    CekSeq -->|Belum Ada| BuatSeq[Buat record baru, last_sequence = 1]
    CekSeq -->|Sudah Ada| TambahSeq[last_sequence = last_sequence + 1]
    
    BuatSeq --> FormatCode[Generate ID misal: MLG-202606-0001]
    TambahSeq --> FormatCode
    
    FormatCode --> SaveCustomer[Save record Customer dengan code tersebut]
    SaveCustomer --> Commit[Commit Transaction]
```
