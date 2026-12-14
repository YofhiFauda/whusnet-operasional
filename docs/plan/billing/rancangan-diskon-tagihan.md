# Rancangan: Diskon Tagihan Bulanan Diberikan Saat Pembayaran (tampil di Pembayaran & Kwitansi)

**Status (2026-12-05):** **Dikoding lokal, belum commit — ADHOC-351.** K1–K10 lunas. Diskon pemasangan/instalasi (AWAL invoice) **sengaja tetap di luar lingkup** — fase terpisah, dokumen terpisah nanti. Detail implementasi & test: `docs/TASKS.md` baris ADHOC-351. Belum: Detail Tagihan/Riwayat Pembayaran tampilkan alasan+pemberi diskon (§4.8, kosmetik, belum blocking).

**Pemicu (user, 2026-12-03):** "Kalau semisal admin ingin membayar bulanan pada salah satu pelanggan dengan diskon gimana? Bayar tagihan bulanan, bukan aktivasi." → "kira-kira perlu perubahan besar atau tidak jika ada diskon pada tagihan yang nantinya bisa ada di kwitansi dan pembayaran" → "buatkan rancangannya".

**Keputusan user 2026-12-03:**
- **K1** — diskon hanya untuk tagihan yang **belum dibayar sama sekali**.
- **K2** — boleh untuk tagihan periode lalu (piutang), **dengan peringatan** bahwa laporan bulan itu ikut berubah.
- **K3** — **tagihan bulanan** dulu.
- **K4** — diskon diisi di **Form Pembayaran**, bukan aksi terpisah di Detail Tagihan. Alasan user: *"setiap bulan diskon tersebut bergantian, jadi diskon tidak pasti, makanya untuk diskon bulanan sebaiknya diletakkan pada Pembayaran."* (Menggantikan rekomendasi awal "aksi terpisah di Detail Tagihan".)

**Terkait:**
- [`analisa-rancangan-tagihan-manual.md`](analisa-rancangan-tagihan-manual.md) (ADHOC-70) — aturan diskon Tagihan Manual (sengaja 0).
- [`analisa-rancangan-perubahan-kwitansi.md`](analisa-rancangan-perubahan-kwitansi.md) (ADHOC-94) + [`rancangan-kwitansi-editable.md`](rancangan-kwitansi-editable.md) (ADHOC-335) — satu template kwitansi + Pengaturan Kwitansi.
- [`analisa-rancangan-request-deaktivasi-bebas-tagihan-periode.md`](analisa-rancangan-request-deaktivasi-bebas-tagihan-periode.md) (ADHOC-87) — "Bebaskan Tagihan Periode" = pembebasan 100% (invoice jadi `batal`).
- [`analisa-skema-piutang-dan-laporan-kas.md`](analisa-skema-piutang-dan-laporan-kas.md) — definisi piutang & tutup buku.
- [`rancangan-edit-pembayaran-penuh.md`](rancangan-edit-pembayaran-penuh.md) (ADHOC-108) — Edit Pembayaran.
- `LAPORAN ADMIN COLLECTOR 2026_DIAH.xlsx` (folder ini) — format laporan admin asli.

---

## 1. Diagnosa Awal — Kondisi Sekarang

### 1.1 Diskon sudah ada, tapi cuma di satu titik: saat tagihan DITERBITKAN

Kolom `invoices.discount` (decimal) **sudah ada** dan sudah dipakai. Sumbernya **hanya** `customer_services.discount` (diskon default paket pelanggan, diisi di Edit Pelanggan), disalin ke invoice saat invoice dibuat:

| Jalur penerbitan | File | Diskon yang dipakai |
|---|---|---|
| Tagihan Bulanan otomatis | `app/Console/Commands/Scheduled/GenerateMonthlyInvoicesCommand.php` (~baris 190–196) | `customer_service.discount` |
| Tagihan Aktivasi (AWAL) | `app/Services/InitialInvoiceService.php` (~baris 120) | `customer_service.discount` |
| Tagihan Manual | `app/Services/ManualInvoiceService.php` (~baris 73–81) | AWAL/BULANAN → `customer_service.discount`; MANUAL → **selalu 0** (sengaja, ADHOC-70) |

Rumus seragam di semua jalur:

```
setelah_diskon = max(0, subtotal - discount)
ppn_amount     = setelah_diskon × ppn%
total_amount   = setelah_diskon + ppn_amount
remaining      = total_amount - paid_amount
```

`invoice_items` (rincian per kategori pendapatan, `InvoiceItemBuilder`) jumlahnya = `subtotal`, **bukan** `total_amount` — diskon & PPN berlaku di level tagihan (docblock `Invoice::items()`). Artinya **mengubah diskon tidak perlu membangun ulang `invoice_items`**.

### 1.2 Setelah terbit, nominal tagihan tidak bisa diubah sama sekali

- `InvoiceController` cuma punya `index/lunas/belumLunas/create/store/show/writeOff/reverseWriteOff`. **Tidak ada `edit`/`update`.**
- Permission `invoices.update` **sudah ada** (digenerate dari `config/rbac.php`, dipegang role admin di `RolePermissionSeeder` ~baris 189), tapi **tidak dipakai route mana pun**. Role Matrix menandainya: *"[Belum aktif] Belum ada route ubah invoice — nominal tagihan terbit sengaja tidak diedit dari UI."* (`resources/views/roles/matrix.blade.php:355`).
- Form Pembayaran (`PaymentController::store` → `PaymentService::record`) **tidak punya** field diskon. `amount` = uang yang benar-benar diserahkan; kelebihan dari sisa tagihan otomatis jadi `overpay_amount`.
- `PaymentService::record()` membuka `DB::transaction` sendiri dan `lockForUpdate()` invoice, lalu membaca `remaining_amount` (~baris 47–57).

### 1.3 Diskon sudah DITAMPILKAN di beberapa layar — kecuali kwitansi

| Layar | Tampil diskon? |
|---|---|
| Detail Tagihan `invoices/show.blade.php` (~181, ~472) | Ya, kalau > 0 |
| Form Bayar `payments/create.blade.php` (~256) | Ya, kalau > 0 (read-only) |
| Modal Bayar Cepat `payments/partials/quick-payment-modal.blade.php` (~73, ~592) | Ya, kalau > 0 (read-only, dari JSON `invoices.show`) |
| **Kwitansi** `payments/partials/kwitansi.blade.php` + `ReceiptPresenter` | **Tidak.** Ringkasan cuma Sub Total / DP / Lebih Bayar / Titip Saldo / Total |
| Laporan Bulanan Admin Collector (`CollectorMonthlyReportService`) | Ya — kolom **Diskon** per periode (~baris 273, 757) |
| API Portal pelanggan | Tidak mengekspos `discount` |

### 1.4 Akar masalah

Kebutuhan user: admin menerima pembayaran bulanan satu pelanggan **dengan potongan yang berubah-ubah tiap bulan** (bukan diskon permanen paket). Hari ini satu-satunya cara:

1. Ubah `customer_service.discount` → berlaku **tagihan bulan depan**, permanen sampai dikembalikan manual. Tidak cocok untuk diskon yang "bergantian tiap bulan".
2. Bayar kurang dari total → invoice jadi `sebagian`, sisanya **tetap piutang** — bukan diskon.
3. Bebaskan Tagihan Periode (ADHOC-87) → cuma 100% (invoice `batal`).

Tidak ada jalur untuk "terima pembayaran tagihan **ini** dengan potongan X, beralasan, tercatat siapa yang memberi". Itu yang dirancang di sini.

---

## 2. Temuan yang Harus Diperhatikan

**T1 — Rumus Laporan Bulanan tidak seimbang begitu ada diskon (menjawab K6).**

Format Excel admin (`LAPORAN ADMIN COLLECTOR 2026_DIAH.xlsx`, sheet `juli2026`):

| Kolom | Rumus |
|---|---|
| C Tagihan Terkirim | input |
| D Bayar dimuka, E **Diskon**, F Bulanan | input |
| G Total Pembayaran | `=D+E+F` |
| H Piutang | `=C−G` |

Karena **Diskon dijumlah ke Total Pembayaran** lalu Piutang = Tagihan − Total Pembayaran, maka di Excel **Tagihan Terkirim = BRUTO** (sebelum diskon). Kalau bukan bruto, diskon terhitung dua kali.

Kode sekarang (`CollectorMonthlyReportService::fillTagihanDanPelanggan()`):
- `tagihan_terbit` += `total_amount` → **NET** (sudah dipotong diskon) ✗
- `total_pembayaran` = `bulanan + dimuka + diskon` (~baris 216) ✓ sama Excel
- `piutang` = `total_amount − dibayar` → net remaining ✓ (= bruto − bayar − diskon)

Contoh: tagihan Rp 150.000, diskon Rp 20.000, dibayar Rp 130.000 → kode: Tagihan Terbit 130.000, Total Pembayaran 150.000, Piutang 0. Total Pembayaran > Tagihan Terbit; "Pendapatan %" > 100%. **Perbaikan: `tagihan_terbit` = bruto** (lihat §4.7). Selama diskon nyaris selalu 0, bug ini tidak kelihatan — fitur ini akan memunculkannya.

**T2 — Laporan per periode bergeser kalau diskon diberi untuk periode lalu.** Laporan memfilter `billing_period`; memberi diskon invoice Oktober di bulan Desember mengubah angka Laporan Oktober (`BookPeriod::isLocked()` = periode < bulan berjalan). Diizinkan (K2) **dengan peringatan** di form.

**T3 — Balapan dengan kolektor.** Invoice yang sama bisa dibayar kolektor/teknisi/portal di sela admin membuka form. Validasi K1 ("belum ada pembayaran valid") wajib diulang **di dalam transaksi setelah `lockForUpdate()`**, bukan cuma saat form dirender.

**T4 — Kwitansi per PEMBAYARAN, diskon per TAGIHAN.** Satu invoice bisa punya beberapa kwitansi (cicilan). Karena K1, diskon hanya bisa ikut **pembayaran pertama**; kalau pembayaran pertama itu tidak melunasi, pembayaran berikutnya adalah cicilan tanpa diskon baru. `Payment::installmentContext()` (dipakai `ReceiptPresenter::keteranganCicilan()`) sudah membedakan bayar-sekali vs cicilan.

**T5 — Diskon default paket sudah ada di invoice.** Invoice bulanan pelanggan berpaket diskon sudah membawa `discount` > 0. Field diskon di Form Pembayaran **diisi awal dengan `invoice.discount` saat ini** dan nilai yang disimpan **menggantikan** (bukan menambah) diskon tagihan. Label harus jelas: "Diskon tagihan (total)".

**T6 — Aturan RBAC CLAUDE.md:** "Helpdesk tak boleh ubah nominal tagihan terbit". Field diskon hanya muncul & hanya diterima server untuk pemegang permission khusus (K5), bukan siapa pun yang bisa `payments.create`.

**T7 — Form pembayaran punya banyak pintu.** `PaymentController::store` dipakai Form Bayar penuh dan Modal Bayar Cepat (JSON). Jalur batch kolektor/teknisi/portal (`CollectorPaymentService`) terpisah. Diskon hanya di dua pintu admin; batch **tidak** menerima diskon.

---

## 3. Lingkup

**Masuk:**
- Field **Diskon** + **Alasan Diskon** di Form Bayar (`payments/create.blade.php`) dan Modal Bayar Cepat — muncul hanya jika tagihan eligible & user berhak.
- Diskon diterapkan ke invoice **dalam transaksi yang sama** dengan pencatatan pembayaran: gagal satu, batal keduanya.
- Total & sisa tagihan dihitung ulang dengan rumus yang sama persis (§1.1).
- Diskon tampil di Detail Tagihan (sudah), Form Bayar (jadi bisa diisi), **Kwitansi** (baru).
- Laporan Bulanan: `Tagihan Terbit` jadi bruto (T1).
- Jejak audit: siapa, kapan, dari berapa ke berapa, alasan, lewat pembayaran mana.

**Tidak masuk (sengaja):**
- Diskon persen / kode promo / diskon massal per Region.
- Diskon pada Tagihan Aktivasi (AWAL) & Tagihan Manual (K3).
- Diskon di jalur batch kolektor, teknisi, portal staf, portal pelanggan.
- Mengubah diskon di Edit Pembayaran (ADHOC-108) — lihat K10.
- Mengubah `customer_service.discount` (diskon default tetap lewat Edit Pelanggan).

---

## 4. Rancangan

### 4.1 Data

Pakai kolom yang sudah ada: `invoices.discount`, `subtotal`, `ppn`, `total_amount`, `remaining_amount`.

Migration kecil, non-destruktif, semua nullable:

| Tabel.Kolom | Tipe | Guna |
|---|---|---|
| `invoices.discount_reason` | `string(255)` nullable | Alasan diskon khusus terakhir — tampil di Detail Tagihan |
| `invoices.discount_updated_by` | `foreignId → users` nullable, `nullOnDelete` | Siapa yang memberi diskon khusus |
| `payments.discount_given` | `decimal(15,2)` nullable | Diskon yang **diberikan bersama pembayaran ini** (nilai baru `invoice.discount`); null = pembayaran ini tidak mengubah diskon. Dipakai kwitansi & riwayat pembayaran untuk menjawab "pembayaran mana yang memberi potongan" tanpa membaca audit log |

Riwayat nilai lama → baru: gratis dari `RecordsAuditLogs` di model `Invoice` (old/new values). Alasan ditambahkan sebagai baris audit manual (pola `BillingPeriodWaiverService::revoke()`).

### 4.2 Service — `InvoiceDiscountService` (baru, `app/Services/`)

Dua method publik, semua aturan di sini:

```php
/** Sumber tunggal: dipakai view (tampil/sembunyi field + pesan) DAN apply(). */
public function eligibility(Invoice $invoice): array // array{0: bool, 1: ?string}

/** Dipanggil DI DALAM transaksi PaymentService::record(), setelah lockForUpdate(). */
public function apply(Invoice $lockedInvoice, float $discount, string $reason, User $actor): void
```

Aturan `eligibility()`:
1. `invoice_type` = `bulanan` (K3) — selain itu: "Diskon cuma untuk tagihan bulanan".
2. Status bukan `batal` / `tak_tertagih` / `lunas`.
3. **Tidak ada payment berstatus `valid`** (K1) — "Tagihan ini sudah pernah dibayar; diskon hanya bisa diberikan sebelum pembayaran pertama".
4. Periode lalu **boleh** (K2) — `eligibility()` mengembalikan flag tambahan `periode_terkunci` (bool) untuk peringatan UI, bukan penolakan.

Aturan `apply()` (tambahan atas eligibility, dievaluasi ulang pada invoice yang sudah dikunci — T3):
- `0 ≤ discount ≤ subtotal`.
- `reason` wajib kalau `discount` ≠ `invoice.discount` lama (mengubah diskon tanpa alasan ditolak; mengirim nilai yang sama = tidak ada perubahan, tidak butuh alasan).
- Hitung pakai `Money`:
  ```
  setelah_diskon = Money::atLeastZero(subtotal - discount)
  total          = Money::add(setelah_diskon, Money::of(setelah_diskon × ppn / 100))
  ```
- `update(['discount', 'total_amount', 'remaining_amount' => total − paid (=total, karena K1), 'discount_reason', 'discount_updated_by'])`. `recalculateFromPayments()` tetap dipanggil `PaymentService` sesudah payment tersimpan — jangan dipanggil dua kali.
- Audit log manual: `module='Diskon Tagihan'`, `old_values` diskon & total lama, `new_values` diskon & total baru + alasan.

Rumus total sebaiknya diekstrak ke satu helper (mis. `Invoice::totalFor(subtotal, discount, ppn)`) dan dipakai juga oleh `GenerateMonthlyInvoicesCommand` & `ManualInvoiceService` — rumus ini tersalin di 3+ tempat (generator bulanan masih float, bukan `Money`). **Opsional**; kalau ditunda, rumus di service baru wajib identik.

### 4.3 Alur pembayaran — `PaymentController::store` + `PaymentService::record`

Tidak ada route baru. Request ke `invoices.payments.store` mendapat dua field opsional:

| Field | Aturan |
|---|---|
| `discount` | `nullable`, lewat `RupiahInput::parse()` dulu ("20.000" = dua puluh ribu), `numeric|min:0` |
| `discount_reason` | `nullable|string|max:255`, wajib bila diskon berubah (dicek di service) |

Urutan di `store()`:
1. Guard yang sudah ada (lunas/batal/tak_tertagih, idempotensi `existingPaymentFor`) — **tidak berubah**.
2. Kalau request membawa `discount`/`discount_reason` dan user **tidak** punya permission K5 → 403 (jangan diam-diam diabaikan — T6).
3. `$validated` diteruskan ke `PaymentService::record()` apa adanya (`discount`, `discount_reason` ikut).

Di `PaymentService::record()`, **di dalam transaksi yang sudah ada, tepat setelah `lockForUpdate()` dan sebelum `remaining` dibaca**:

```php
if (array_key_exists('discount', $validated) && $validated['discount'] !== null) {
    app(InvoiceDiscountService::class)->apply($lockedInvoice, ...);
    $lockedInvoice->refresh();
}
$remaining = Money::of($lockedInvoice->remaining_amount); // sudah net diskon
```

Akibatnya:
- Perhitungan lebih bayar (`overpay_amount`) otomatis memakai sisa **setelah** diskon.
- Payment gagal (duplikat burst, nominal ≤ 0, constraint) → diskon ikut di-rollback.
- `payments.discount_given` diisi nilai diskon baru kalau diskon berubah.
- Nominal 0 + diskon = total tagihan (diskon 100%) → **ditolak** `PaymentObserver::creating()` (nominal ≤ 0). Itu benar: pembebasan penuh tetap lewat "Bebaskan Tagihan Periode" (ADHOC-87). Pesan validasi yang jelas: "Diskon 100% gunakan Bebaskan Tagihan Periode."

Batch kolektor/teknisi/portal (`CollectorPaymentService`) tidak memanggil `apply()` dan tidak menerima field ini (T7).

### 4.4 UI — Form Bayar (`payments/create.blade.php`)

Blok baru **di atas** input Nominal, hanya dirender bila `@can`-setara permission K5 **dan** `eligibility()` = true:

- **Diskon tagihan (Rp)** — `data-rupiah`, diisi awal `invoice.discount` (T5). Teks bantu: "Mengganti diskon tagihan ini. Diskon paket saat ini: Rp X."
- **Alasan diskon** — textarea, wajib bila nilai diubah (validasi klien + server).
- **Ringkasan live**: Subtotal − Diskon (+PPN) = **Total tagihan baru**, dan nominal yang disarankan diisi ke field Nominal. Angka dasar (`subtotal`, `ppn`, diskon lama) dari atribut `data-*` yang dirender server (pola `#billing_params` di verifikasi admin), bukan `<input hidden>`.
- **Peringatan K2**: bila periode terkunci → kotak kuning: *"Tagihan periode {Oktober 2026} sudah lewat. Memberi diskon akan mengubah angka Laporan Bulanan Admin periode itu (kolom Diskon & Total Pembayaran)."*
- Bila tidak eligible (mis. sudah dicicil): field tidak muncul; baris Diskon read-only yang sudah ada tetap tampil, plus catatan kecil alasan dari `eligibility()` — hanya untuk pemegang permission K5.
- Konfirmasi lebih bayar yang sudah ada (ADHOC-84 §2.3) harus menghitung terhadap total **baru**, bukan `remaining_amount` lama.
- Jebakan Alpine/JS: `:disabled="undefined"` = disabled di Alpine 3.16.

### 4.5 UI — Modal Bayar Cepat

Modal membaca invoice dari JSON `invoices.show` dan POST ke URL dari `data-payment-store-url`. Tambahan:
- JSON `invoices.show` menyertakan `discount_eligible`, `discount_ineligible_reason`, `discount_period_locked`, `subtotal`, `ppn`, `discount` — dihitung server dari `eligibility()` + permission user (K5), **bukan** dirakit di JS.
- `qp-discount-section` (eligibility-gated, sama seperti sebelumnya) membungkus checkbox `qp-discount-toggle` ("Beri/Ubah Diskon Tagihan"), baris ringkas `qp-discount-summary`, dan card `qp-discount-card` (field Diskon + Alasan + peringatan periode §4.4) — biar Modal Bayar Cepat tidak penuh field diskon tiap buka tagihan.
  - Tiap invoice baru dibuka: `qpApplyDiscountEligibility()` selalu reset checkbox ke unchecked + card ditutup (`hidden`), lalu isi `qp-discount-summary` dari `discount` invoice — `"Diskon aktif: - Rp X — <alasan>"` kalau > 0, atau `"Tidak ada diskon pada tagihan ini."` kalau 0. Field Diskon/Alasan tetap diprefill dari nilai invoice (siap dipakai begitu dicentang).
  - Centang → listener `change` buka `qp-discount-card`; tidak dicentang → field diskon **tidak** ikut di FormData submit (payload digerbang oleh `toggle.checked`, bukan class `hidden` card) — jadi diskon lama tidak kena timpa tanpa sengaja.
  - **Rincian Biaya (panel kiri) ikut hitung ulang LIVE** saat admin mengetik nominal diskon — `qpRecalcDiscountPreview()`, formula identik `InvoiceDiscountService::apply()` (setelah_diskon = max(0, subtotal − discount); total = setelah_diskon + ppn%), dipicu listener `input` di `qp-discount-input` + `change` di `qp-discount-toggle`. Baris Diskon, PPN, Total, Sisa Tagihan, dan field Nominal Diterima semua ikut update tanpa admin perlu hitung manual (permintaan user 2026-12-05). Server (`PaymentService::record()` → `InvoiceDiscountService::apply()`) tetap satu-satunya sumber kebenaran saat submit — ini murni pratinjau klien.
- Perubahan ini murni markup/JS Blade — logic server (`eligibility()`, `apply()`) tidak tersentuh, diverifikasi tetap hijau oleh `ModalBayarCepatDiskonTest`.

(Kalau K9 memutuskan modal tidak ikut, cukup §4.4.)

### 4.6 Kwitansi

File: `ReceiptPresenter::for()`, `ReceiptLayoutService` (default `tabel.summary`), `payments/partials/kwitansi.blade.php`, pratinjau Pengaturan Kwitansi (`ReceiptPresenter::sample()`).

1. `ReceiptPresenter` tambah:
   ```php
   'diskon'        => ?string, // "− Rp 20.000"; null = baris tidak dicetak
   'harga_tagihan' => ?string, // bruto sebelum diskon (subtotal + PPN-nya), untuk Sub Total
   ```
2. **Aturan cetak (T4):**
   - `invoice.discount` > 0 **dan** `installmentContext()` = null (bayar sekali, lunas) → `Sub Total = harga_tagihan` · `Diskon = − X` · `Total = dibayar`.
   - Cicilan → baris Diskon dicetak hanya di kwitansi yang **melunasi** (`settles`). Kwitansi cicilan ke-1..n−1 tetap seperti sekarang (Sub Total = dibayar) supaya tidak menyiratkan potongan per cicilan.
   - Diskon = 0 → kwitansi **identik** dengan sekarang (test regresi).
3. `ReceiptLayoutService` default: `'diskon' => ['label' => 'Diskon']` — **label saja, tidak bisa disembunyikan** (alasan sama dengan Lebih Bayar/Titip Saldo: fakta keuangan di kertas pelanggan). Layout tersimpan lama tanpa key ini jatuh ke default (cek cara `current()` me-merge default). Form Pengaturan Kwitansi dapat field label.
4. `kwitansi.blade.php`: baris Diskon di `$kwSummaryRows` setelah Sub Total, sebelum DP.
5. `sample()` diberi contoh diskon.

Efek samping yang disengaja: pelanggan dengan **diskon default paket** juga mulai melihat baris Diskon di kwitansi. Benar secara fakta, tapi bentuk kwitansinya berubah → sebut di catatan rilis.

### 4.7 Laporan Bulanan Admin Collector (T1)

`CollectorMonthlyReportService`:
- `fillTagihanDanPelanggan()` ~baris 270: `tagihan_terbit` += **bruto**, bukan `total_amount`.
- `detailTagihan()` kolom `tagihan_terbit` ~baris 752: nominal per baris = bruto juga, supaya modal rincian = angka sel.
- `diskon`, `total_pembayaran`, `piutang` tidak berubah.

Definisi bruto: `total_amount + discount` **selama PPN = 0** (semua paket saat ini PPN sudah termasuk harga — catatan `docs/TASKS.md` ~baris 7356). Kalau PPN > 0, `total + discount` ≠ harga sebelum diskon (PPN ikut turun). Pilihan aman: bruto = `subtotal + PPN atas subtotal`, dan kolom Diskon = `discount × (1 + ppn%)` supaya `Tagihan − Diskon = total_amount` tetap persis. Putuskan saat implementasi dengan test yang memakai PPN > 0.

Ini mengubah angka **Tagihan Terbit** laporan lama yang punya invoice berdiskon (diskon default paket). Benar menurut Excel, tapi perlu disebut ke admin. Cek data dulu: `SELECT billing_period, COUNT(*), SUM(discount) FROM invoices WHERE discount > 0 AND invoice_type='bulanan' GROUP BY 1`.

### 4.8 Detail Tagihan & Riwayat Pembayaran

- `invoices/show.blade.php`: di bawah baris Diskon tampilkan alasan + pemberi + nomor pembayaran yang memberi (`payments.discount_given` not null).
- `payments/show.blade.php`: baris "Diskon diberikan: Rp X" bila `discount_given` terisi.

### 4.9 Tolak Pembayaran & Edit Pembayaran

- **Tolak Pembayaran** (`PaymentController::reject`) pada pembayaran yang membawa diskon → default K9: **diskon tetap melekat di invoice** (punya jejak audit sendiri). Invoice kembali `belum_dibayar` → eligible lagi → Form Bayar berikutnya terisi diskon itu dan admin bisa mengubahnya. Tidak ada rollback diskon otomatis.
- **Edit Pembayaran** (ADHOC-108): tidak ada field diskon (K10). Untuk mengoreksi diskon: tolak pembayaran → bayar ulang dengan diskon yang benar.

### 4.10 Portal pelanggan

API tidak mengekspos `discount`; `total_amount`/`remaining_amount` yang dibaca Portal otomatis net. Kwitansi PDF Portal memakai partial yang sama → ikut otomatis. Tidak ada perubahan di repo Portal.

---

## 5. Test (wajib, nama sesuai gejala, merah dulu di kode lama, lewat alur nyata form → controller → DB)

| Test | Membuktikan |
|---|---|
| `BayarDenganDiskonMemotongTagihanTest` | invoice 150.000 → POST bayar 130.000 + diskon 20.000 + alasan → invoice `lunas`, `discount`=20.000, `total_amount`=130.000, payment `discount_given`=20.000; dengan PPN 11% rumus = `GenerateMonthlyInvoicesCommand` |
| `BayarDenganDiskonLebihBayarDariTotalBaruTest` | bayar 150.000 + diskon 20.000 → lunas + overpay 20.000 (lebih bayar dihitung dari total baru) |
| `DiskonDitolakSetelahAdaPembayaranTest` | K1: sudah ada payment valid → field tak dirender; POST dengan diskon ditolak 422, tidak ada payment & diskon tersimpan |
| `DiskonDitolakSelainTagihanBulananTest` | K3: AWAL & MANUAL ditolak |
| `DiskonTagihanPeriodeLaluMunculPeringatanTest` | K2: periode lalu diterima + peringatan dirender |
| `DiskonTanpaPermissionDitolakTest` | user `payments.create` tanpa permission K5 (mis. helpdesk) → 403 bila kirim `discount`; field tak dirender |
| `DiskonDiRollbackSaatPembayaranGagalTest` | payment ditolak observer (burst duplikat) → `invoices.discount` tetap nilai lama |
| `DiskonBalapanDenganKolektorTest` | kolektor bayar di sela form dibuka → submit admin dengan diskon ditolak (validasi ulang setelah lock) |
| `DiskonSeratusPersenDitolakTest` | diskon = subtotal & nominal 0 → pesan arahkan ke Bebaskan Tagihan Periode |
| `DiskonTercatatDiAuditLogTest` | audit memuat nilai lama, baru, alasan, pelaku |
| `TolakPembayaranBerdiskonDiskonTetapMelekatTest` | K9 default |
| `KwitansiMenampilkanBarisDiskonTest` | bayar sekali → Sub Total/Diskon/Total benar; cicilan ke-1 tanpa Diskon; pelunasan dengan Diskon; diskon 0 → HTML identik |
| `LaporanBulananTagihanTerbitBrutoTest` | T1: 150.000 diskon 20.000 dibayar 130.000 → Tagihan Terbit 150.000, Total Pembayaran 150.000, Piutang 0, Pendapatan 100% |
| `PostTargetRenderedServerSideTest` (tambah kasus bila perlu) | modal tidak merakit URL |

---

## 6. Keputusan

| # | Pertanyaan | Status | Isi |
|---|---|---|---|
| **K1** | Diskon saat tagihan sudah dicicil? | ✅ User | Tidak — hanya tagihan belum dibayar sama sekali |
| **K2** | Periode lalu? | ✅ User | Boleh, dengan peringatan laporan bulan itu berubah |
| **K3** | Jenis tagihan? | ✅ User | Bulanan dulu |
| **K4** | Diisi di mana? | ✅ User | Form Pembayaran (diskon berubah tiap bulan) |
| **K5** | Permission? | ✅ User | `invoices.update` yang sudah ada (cuma admin, belum terpakai); label Role Matrix → "Beri Diskon Tagihan saat Pembayaran" |
| **K6** | Rumus Laporan Bulanan? | ✅ Excel | Tagihan Terbit = bruto (§2 T1, §4.7) |
| **K7** | Nominal / persen? | ✅ User | Nominal saja |
| **K8** | Batas maksimal / approval? | ✅ User | Tidak ada batas, cukup alasan + audit; diskon 100% ditolak (pakai ADHOC-87) |
| **K9** | Modal Bayar Cepat ikut? Diskon saat pembayaran ditolak? | ✅ User | Modal ikut (§4.5); diskon tetap melekat saat pembayaran ditolak (§4.9) |
| **K10** | Edit Pembayaran bisa ubah diskon? | ✅ User | Tidak — tolak lalu bayar ulang |

**Di luar lingkup (keputusan 2026-12-05):** diskon pemasangan/instalasi (Tagihan AWAL) — tetap fase terpisah, bukan bagian task ini. Lihat §3 "Tidak masuk".

---

## 7. File yang Disentuh (perkiraan)

| File | Perubahan |
|---|---|
| `database/migrations/xxxx_add_discount_tracking_to_invoices_and_payments.php` | **Baru** — 3 kolom nullable |
| `app/Models/Invoice.php`, `app/Models/Payment.php` | `fillable`/`casts`, relasi `discountUpdatedBy()` |
| `app/Services/InvoiceDiscountService.php` | **Baru** — `eligibility()` + `apply()` |
| `app/Services/PaymentService.php` | Panggil `apply()` di dalam transaksi `record()`, isi `discount_given` |
| `app/Http/Controllers/PaymentController.php` | Rules `discount`/`discount_reason`, cek permission, kirim `eligibility` ke view `create()` |
| `app/Http/Controllers/InvoiceController.php` | JSON `show()` tambah field eligibility (modal) |
| `resources/views/payments/create.blade.php` | Field diskon + alasan + ringkasan live + peringatan |
| `resources/views/payments/partials/quick-payment-modal.blade.php` | Idem (K9) |
| `resources/views/invoices/show.blade.php`, `payments/show.blade.php` | Info alasan/pemberi/pembayaran |
| `app/Services/Receipts/ReceiptPresenter.php`, `ReceiptLayoutService.php` | Baris Diskon + `sample()` |
| `resources/views/payments/partials/kwitansi.blade.php` + view Pengaturan Kwitansi | Baris & label Diskon |
| `app/Services/CollectorMonthlyReportService.php` | Tagihan Terbit bruto (T1) |
| `resources/views/roles/matrix.blade.php` | Label `invoices.update` |
| `tests/Feature/…` | §5 |
| `docs/billing-pembayaran/business-logic.md`, `docs/TASKS.md` | Aturan & task |

**Tidak disentuh:** `CollectorPaymentService` (batch), `Invoice::recalculateFromPayments()`, `PaymentObserver` guard nominal ≤ 0, generator nomor, alur Ticket/FOP.

## 8. Ukuran & Urutan Kerja

Ukuran: **sedang** — 1 migration kecil, 1 service baru, ±10 file diubah, ±14 test. Bagian paling rawan: penyisipan `apply()` ke dalam transaksi `PaymentService::record()` (urutan lock → diskon → baca sisa → simpan payment).

Urutan:
1. User konfirmasi default K5, K7–K10 (atau langsung jalan dengan default).
2. Cek data: berapa invoice bulanan yang sudah punya `discount` > 0 (dampak T1 ke laporan lama).
3. Test merah backend (§5) → migration + service + `PaymentService` + controller → hijau.
4. Laporan Bulanan bruto (T1) + test.
5. Form Bayar → Modal Bayar Cepat → `npm run build` → cek di browser (golden path, tidak eligible, gagal validasi, peringatan periode lalu, lebih bayar).
6. Kwitansi + Pengaturan Kwitansi → test regresi diskon 0.
7. `vendor/bin/pint --dirty`, jalankan **hanya** file test terdampak + test kwitansi/laporan/pembayaran yang sudah ada.
8. Update `docs/TASKS.md` & `docs/billing-pembayaran/business-logic.md`.
