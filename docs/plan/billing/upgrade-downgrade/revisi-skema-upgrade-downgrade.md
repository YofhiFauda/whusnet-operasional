# Skema Upgrade dan Downgrade (Revisi — Rumus Final)

**Status:** Sudah diimplementasikan 2026-11-28 (ADHOC-333, `docs/TASKS.md`). Dokumen ini **menggantikan** contoh angka di `Skema-downgrade-dan-upgrade.md` dan aturan hari efektif di `analisa-upgrade-downgrade-paket.md` §2.5/§2.6.

**Kode:** `app/Services/CustomerPackageService.php`
- `resolveEffectiveDate()` — paket baru mulai **besok** dari tanggal ganti paket.
- `resolvePeriodWindow()` — pembagi harga harian = **jumlah hari kalender bulan itu** (juga untuk tagihan aktivasi).
- `calculateChange()` — **satu-satunya** tempat rumus dihitung; dipakai `change()` (simpan) dan `previewChange()` ("Lihat rincian tagihan periode ini"), jadi pratinjau tidak bisa menyimpang dari yang disimpan.
- `issueSurchargeInvoice()` — terbitkan Tagihan "Upgrade Paket" (TAG) (lewat `ManualCategoryInvoiceService` + nomor `InvoiceNumberGenerator::nextForPackageChange()` ber-prefix TAG).
- `assertNoOpenPackageChangeSurcharge()` — blok ganti paket selama tagihan Upgrade Paket belum lunas.
- Penaut: kolom `customer_package_changes.surcharge_invoice_id` (migration `2026_11_28_160000_add_surcharge_invoice_id_to_customer_package_changes_table`).

**Test:** `tests/Feature/CustomerPackageChangeTest.php` → `test_rumus_revisi_skema_ganti_paket_tanggal_27_bulan_30_hari` (4 skenario di bawah, angka persis dokumen ini), `test_upgrade_invoice_lunas_tagihan_tidak_disentuh_selisih_terbit_oth`, `test_ganti_paket_diblok_selama_oth_ganti_paket_belum_lunas`, `test_oth_lain_buatan_admin_tidak_memblok_ganti_paket`, `test_pascabayar_baris_langganan_berisi_keterangan_paket_lama_ke_baru`; `GantiPaketBulanAktivasiTidakMenghapusBarisJualModemTest` (biaya aktivasi & modem tidak ditagih ulang).

## Aturan Umum

1. Harga per hari = harga paket / jumlah hari dalam bulan tersebut (November = 30).
2. **Hari ganti paket masih dihitung paket lama.** Paket baru dihitung mulai besoknya sampai akhir bulan.
   Contoh ganti paket 27/11 → paket lama 1–27 (27 hari), paket baru 28–30 (3 hari).
3. Total bulan ini = prorate paket lama + prorate paket baru. **Tiap prorate dibulatkan ke rupiah** (pembulatan biasa, keputusan user 2026-12-01 — kasus I1X13ARQ000001 upgrade ke Dedicated1G 23.000.000 tgl 01/12: dulu 4.838,71 + 22.258.064,52 = 22.262.903,23, kini 4.839 + 22.258.065 = **22.262.904**). Sama dengan prorata Tagihan Awal. Dibulatkan per segmen, bukan totalnya, supaya rincian tetap menjumlah persis ke total. Catatan: PPN layanan (kalau ada) tetap bisa menghasilkan sen — sama seperti tagihan bulanan biasa.
4. Kalau tagihan bulan ini (ACT/TAG) **sudah lunas** (prabayar) — tagihan itu **tidak diubah sama sekali**:
   - total > sudah dibayar → selisihnya terbit sebagai **Tagihan "Upgrade Paket" (TAG)** tersendiri (nomor `TAG-YYYYMMDD-NNNNNN` — deret yang sama dengan Tagihan Bulanan, keputusan user 2026-11-28, awalnya `OTH`; pembayarannya `PAY-TAG-…`. Jenis tagihannya tetap Tagihan Manual / sub "Upgrade Paket" supaya tidak bentrok dengan aturan satu Tagihan Bulanan per periode).
   - total < sudah dibayar → kelebihan jadi **deposit** pengurang tagihan bulan depan (tanpa tagihan baru).
5. Kalau tagihan bulan ini **belum lunas** (belum dibayar / baru sebagian, pascabayar) → dihitung ulang di tagihan itu sendiri; sisa = total baru − yang sudah dibayar.
6. **Selama masih ada tagihan Upgrade Paket yang belum lunas, upgrade & downgrade diblok** (termasuk pratinjaunya). Tagihan Manual "Lainnya" buatan admin tidak ikut memblok. Tagihan ACT/TAG bulan ini yang belum dibayar **tidak** memblok (itu jalur pascabayar no. 5). Aturan lama tetap: upgrade diblok kalau ada tunggakan bulan sebelumnya.
7. Tagihan bulan berikutnya = harga penuh paket baru — **termasuk tagihan bulan depan yang sudah terbit/dibayar di muka**, lihat bagian "Tagihan Bulan Depan yang Sudah Terbit" (ADHOC-346).

## Keterangan Paket Lama → Baru (permintaan user 2026-11-28)

Selalu ditulis, apa pun jalurnya:

| Jalur | Di mana | Contoh |
|---|---|---|
| Tagihan Upgrade Paket (lunas + upgrade) | Keterangan tagihan (header Detail Tagihan & kwitansi) | `Upgrade paket Net138 (Rp 138.000/bln) → Net150 (Rp 150.000/bln), efektif 29/11/2026. Prorata periode 2026-11: Net150 2 hr × Rp 5.000 = Rp 10.000; sudah dibayar untuk paket periode ini Rp 9.200 → selisih Rp 800.` |
| Tagihan Upgrade Paket (lunas + upgrade) | Baris rincian (Jasa Layanan Internet / Prorata) | `Selisih upgrade Net138 (Rp 138.000/bln) → Net150 (Rp 150.000/bln), efektif 29/11/2026 — periode 2026-11` |
| Pascabayar | Baris langganan/prorata tagihan ACT/TAG | `Net138 27 hr × Rp 4.600 + Net150 3 hr × Rp 5.000 (ganti paket Net138 (Rp 138.000/bln) → Net150 (Rp 150.000/bln), efektif 28/11/2026)` |
| Deposit (downgrade) | Keterangan mutasi saldo | `Deposit downgrade Net150 (Rp 150.000/bln) → Net138 (Rp 138.000/bln), efektif 28/11/2026 — periode 2026-11, tagihan … sudah lunas` |

Contoh nyata I00RQ000402 (aktif 28/11, ACT 9.200 lunas, upgrade Net138 → Net150 tgl 28/11): ACT tetap 9.200 lunas; terbit tagihan Upgrade Paket **800** (`TAG-20261128-…`).

## UPGRADE

Tanggal Upgrade = 27/11/2026
Paket Lama = Net138 = 138.000
Paket Baru = Net150 = 150.000

Paket lama 138.000 / 30 = 4.600 per hari
Paket baru 150.000 / 30 = 5.000 per hari

Paket lama = 4.600 × 27 (pemakaian paket lama 1–27) = 124.200
Paket baru = 5.000 × 3 (sisa hari 28–30) = 15.000
Total bulan ini = 124.200 + 15.000 = **139.200**

### Pra Bayar (sudah bayar tagihan bulan ini) / Prepaid

Pelanggan sudah membayar tagihan bulanan paket lama 138.000.
Yang harus dibayar = total bulan ini − yang sudah dibayar = 139.200 − 138.000 = **1.200** → terbit sebagai **Tagihan "Upgrade Paket" (TAG)** 1.200. Tagihan bulanan 138.000 tetap lunas, tidak diubah.

Tagihan bulan depan = 150.000

### Pasca Bayar (tagihan paket lama belum dibayar) / Postpaid

Tagihan bulan ini = **139.200**
Tagihan bulan depan = 150.000

## DOWNGRADE

Tanggal Downgrade = 27/11/2026
Paket Lama = Net150 = 150.000
Paket Baru = Net138 = 138.000

Paket lama 150.000 / 30 = 5.000 per hari
Paket baru 138.000 / 30 = 4.600 per hari

Paket lama = 5.000 × 27 (pemakaian paket lama 1–27) = 135.000
Paket baru = 4.600 × 3 (sisa hari 28–30) = 13.800
Total bulan ini = 135.000 + 13.800 = **148.800**

### Pra Bayar (sudah bayar tagihan paket lama) / Prepaid

Pelanggan sudah membayar tagihan bulanan paket lama 150.000.
Kelebihan = yang sudah dibayar − total bulan ini = 150.000 − 148.800 = **1.200** → jadi **deposit**.
Saat downgrade pelanggan tidak perlu bayar apa pun (Rp 0). Tagihan bulanan 150.000 tetap lunas, tidak diubah; tidak terbit tagihan Upgrade Paket.

Tagihan bulan depan = 138.000, dipotong deposit 1.200 → dibayar 136.800.

### Pasca Bayar (tagihan paket lama belum dibayar) / Postpaid

Tagihan bulan ini = **148.800**
Tagihan bulan depan = 138.000

## Ringkasan

| Kasus | Total bulan ini | Dibayar saat ganti paket | Tagihan bulan depan |
|---|---|---|---|
| Upgrade pascabayar | 139.200 | 139.200 | 150.000 |
| Upgrade prabayar (sudah bayar 138.000) | 139.200 | 1.200 | 150.000 |
| Downgrade pascabayar | 148.800 | 148.800 | 138.000 |
| Downgrade prabayar (sudah bayar 150.000) | 148.800 | 0 (deposit 1.200) | 138.000 − deposit |

## Kasus Khusus (keputusan user 2026-11-28)

1. **Ganti paket di hari terakhir bulan** (mis. 30/11) — tidak ada sisa hari untuk paket baru: bulan itu utuh harga paket lama, harga baru berlaku mulai bulan depan.
2. **Ganti paket di bulan aktivasi** (tagihan bulan ini masih tagihan aktivasi). Pembagi tetap jumlah hari sebulan, tapi hari **sebelum pelanggan aktif tidak ditagih** (hari aktivasi sendiri gratis, sama seperti tagihan aktivasi).
   Contoh I00RQ000401: aktif 27/11 Net138, tagihan aktivasi prorata 4.600 × 3 = 13.800 + biaya pasang. Upgrade ke Net150 tgl 27/11 → paket baru 5.000 × 3 = 15.000 → selisih 15.000 − 13.800 = **1.200** terbit sebagai tagihan Upgrade Paket (TAG); tagihan aktivasi tetap lunas, biaya aktivasi tidak ditagih ulang.
3. **Biaya aktivasi** (instalasi, kabel, tiang, materai, jual modem) dibayar **sekali** di awal dan **tidak ikut dihitung ulang** saat ganti paket. Di layar Ganti Paket ditampilkan terpisah ("Biaya aktivasi (sekali bayar, tidak berubah)"); yang ditonjolkan "Total biaya paket periode ini".
4. Diskon & PPN layanan tidak diprorate — dikenakan sekali atas total periode (perilaku lama, tidak berubah). Pada tagihan Upgrade Paket, selisih sudah termasuk PPN (kalau layanan ber-PPN) dan dicatat sebagai satu nominal (`ppn` = 0), sama seperti Tagihan Manual lainnya.
5. **Nomor pembayaran** tetap aturan `docs/ID_NUMBERING_RULES.md` §16.2 (dikonfirmasi user 2026-11-28): suffix `-NN` hanya di nomor **pembayaran**, nomor tagihan tidak pernah bersuffix. Karena selisih upgrade kini tagihan sendiri, tagihan ACT/TAG yang sudah lunas tidak lagi mendapat cicilan `-02` akibat upgrade.
6. **Batasan yang disadari:** kalau pembayaran tagihan ACT/TAG yang sudah lunas kemudian **ditolak** setelah tagihan Upgrade Paket terbit, tagihan itu jadi belum lunas tapi tagihan Upgrade Paket-nya tetap ada — ganti paket berikutnya akan memakai jalur pascabayar dan bisa menghitung selisih dua kali. Kasus langka; tangani manual (batalkan tagihan Upgrade Paket) bila terjadi.

## Tagihan Bulan Depan yang Sudah Terbit (ADHOC-346, keputusan user 2026-12-01)

### Kondisi sebelum perbaikan

Kasus TESTING 5 (01/12/2026, upgrade Net150 150.000 → 700.000): tagihan Desember belum terbit, tagihan **April & Mei 2027 sudah terbit dan lunas 150.000** (bayar di muka). Hasil ganti paket: paket berganti, **tidak ada tagihan apa pun**, tidak ada jejak `customer_package_changes`.

### Akar masalah

`CustomerPackageService::change()` hanya mencari tagihan AWAL/BULANAN dengan `billing_period` = **bulan berjalan**. Aturan 4/5 di atas cuma berlaku untuk tagihan itu; tagihan periode **sesudah** bulan berjalan tidak pernah dilihat:

- upgrade → tagihan bulan depan yang sudah lunas tetap harga lama, selisih **tidak pernah tertagih** (generator juga melewati periode yang tagihannya sudah ada) — kebocoran pendapatan;
- downgrade → pelanggan sudah bayar harga lama untuk bulan itu, tanpa deposit;
- tagihan bulan depan yang belum dibayar juga tetap harga lama.

### Aturan baru

Aturan 7 ("tagihan bulan berikutnya = harga penuh paket baru") diberlakukan juga ke tagihan bulan depan yang **sudah terbit**. Bulan depan dipakai **sebulan penuh** paket baru — tidak ada prorata (hari efektif selalu sebelum periode itu mulai). Prinsipnya sama dengan aturan 4/5:

| Status tagihan bulan depan | Upgrade | Downgrade |
|---|---|---|
| **Lunas** (termasuk lunas dari saldo/deposit) | tagihan tidak diubah; selisih (total paket baru − total paket lama) masuk **Tagihan "Upgrade Paket" (TAG)** | tagihan tidak diubah; kelebihan jadi **deposit** |
| **Belum dibayar / sebagian** | dihitung ulang ke harga paket baru | dihitung ulang; kalau yang sudah dibayar > total baru, kelebihannya jadi deposit |

- **Satu Tagihan Upgrade Paket per aksi ganti paket** — selisih bulan berjalan (aturan 4) + selisih tiap bulan depan digabung, satu baris rincian per periode. Aturan 6 (blokir selama Upgrade Paket belum lunas) tetap berlaku.
- Deposit dicatat **per periode** (satu mutasi saldo per tagihan, keterangannya menyebut periode & nomor tagihan).
- "Sudah dibayar" untuk tagihan bulan depan yang lunas = uang yang benar-benar masuk untuk periode itu: total hasil ganti paket **terakhir** untuk tagihan itu (tagihan + Upgrade Paket sebelumnya yang sudah lunas, atau dikurangi deposit), kalau belum pernah ada → nominal tagihan itu. **Bukan** harga paket yang sedang berjalan: data sebelum perbaikan ini punya pelanggan yang sudah upgrade tapi tagihan bulan depannya masih harga lama tanpa jejak — memakai harga paket berjalan akan memberi deposit downgrade dari uang yang tidak pernah dibayar (temuan review 2026-12-01). Konsekuensinya, upgrade berikutnya pada data lama seperti itu ikut menagih selisih yang dulu terlewat.
- Jejak: satu baris `customer_package_changes` per periode bulan depan yang kena, bertanda `is_advance_period = true` (tidak dihitung di dashboard Upgrade/Downgrade maupun Laporan CS — satu aksi ganti paket tetap dihitung sekali).
- Pratinjau (modal Ganti Paket, Detail Pelanggan, Detail Request NOC) menampilkan daftar bulan depan yang kena.

Contoh upgrade 150.000 → 700.000, tagihan April & Mei lunas 150.000 → Tagihan Upgrade Paket **1.100.000** (2 × 550.000).
Contoh downgrade 700.000 → 150.000, April lunas 700.000, Mei belum dibayar 700.000 → deposit **550.000**, tagihan Mei dihitung ulang jadi **150.000**.

### Yang TIDAK diubah — tagihan bulan berjalan belum terbit (celah 1, ditolak user 2026-12-01)

Kalau tagihan bulan berjalan belum terbit (mis. ganti paket tanggal 1 sebelum generate tagihan bulanan selesai), perilaku lama **tetap**: bulan berjalan tidak diprorata, tagihan bulan itu nanti terbit flat harga paket baru. Usulan "terbitkan tagihan bulan berjalan otomatis lalu prorata" ditolak — terlalu berisiko bagi CS. Tagihan bulan depan yang sudah terbit tetap diproses aturan di atas walau tagihan bulan berjalan belum ada.

**Data uji lama** (dummy, keputusan user 2026-11-28 dibiarkan): ACT-20261127-000001, ACT-20261128-000001/2/3 diproses sebelum aturan tagihan Upgrade Paket — selisihnya masih menempel di tagihan aktivasi (status sebagian, sisa 800). Tidak dikonversi.

## Catatan Koreksi dari Draft Awal

Draft dokumen ini (ditulis user 2026-11-28) memuat beberapa salah ketik yang sudah dibetulkan di atas:
- Upgrade prabayar tertulis hasil "1.600" → benar **1.200** (139.200 − 138.000).
- Downgrade prabayar tertulis "harus dibayar 1.600" → benar: tidak bayar, kelebihan **1.200 jadi deposit**.
- Harga Net138 tertulis "130k" → benar 138.000.
- Downgrade prabayar: harga harian paket baru tertulis "150.000/30" → benar 138.000/30 = 4.600.
- Downgrade pascabayar tertulis "148.000" → benar 148.800.

## Riwayat Bug yang Diperbaiki (kasus I00RQ000401, 27/11/2026)

- Pembagi harga harian di bulan aktivasi dulu = panjang sisa bulan (3 hari), bukan 30 → 3 hari ditagih harga sebulan penuh: 150.000 / 3 × 3 = 150.000, dikurangi 13.800 → muncul tagihan upgrade **136.200** (PAY-ACT-20261127-000001-02). Benar: 1.200.
- Hari ganti paket dulu langsung dihitung paket baru (lama 26 hari, baru 4 hari). Sekarang sesuai aturan no. 2 di atas.
- Data I00RQ000401 yang sudah tersimpan (pembayaran 136.200, deposit 12.000, tagihan 1.949.000) **sengaja dibiarkan** — keputusan user 2026-11-28: data dummy, bukan pelanggan nyata.
