# Ingat Nama Pengirim per Pelanggan — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Nama Pengirim (Transfer/Kolektor) diingat per pelanggan, prefill di semua form bayar (tetap editable), dan tampil di rincian + export rincian Laporan Bulanan Admin.

**Architecture:** Kolom `customers.last_sender_name` diisi `PaymentObserver::saved()` (semua jalur masuk). Form membaca kolom itu sebagai nilai awal input. Laporan: `CollectorMonthlyReportService::row()` dapat field `pengirim` dari `payments.sender_name`.

**Tech Stack:** Laravel 13, PHPUnit 12, Blade + JS vanilla/Alpine, spatie/simple-excel.

**Spec:** `docs/superpowers/specs/2026-12-15-ingat-nama-pengirim-design.md`

## Global Constraints

- Hanya metode `PaymentMethod::requiresSenderName()` (transfer, kolektor). Cash/Lainnya tak tampil & tak mengubah ingatan.
- Input Nama Pengirim **tidak pernah** disabled/readonly karena prefill — selalu editable. `old('sender_name')` menang atas prefill.
- Kosong tidak menghapus ingatan.
- Max 150 karakter (validasi lama tetap).
- Komentar Indonesia, jelaskan *kenapa*. Test pakai `#[Test]`. Jalankan cuma file test terdampak (jangan full suite). `vendor/bin/pint --dirty` sebelum selesai.
- Artisan/test di container: `docker compose exec -u www-data app php artisan ...`. Build aset: `docker compose run --rm assets`.
- Jangan commit kecuali user minta.

## Review Focus

- Pembayaran ditolak (`payment_status != valid`) tidak boleh mengubah ingatan → test di Task 1.
- Edit pembayaran lama (ada pembayaran lebih baru ber-sender) tidak menimpa ingatan → test di Task 1.
- Pembayaran revisi (`old_payment_id` terisi, alur edit penuh) tetap memperbarui ingatan — `created()` early-return untuk revisi, jadi logic **harus** di `saved()`, bukan di `created()` → test di Task 1.
- Nama pengirim di batch saat metode Kolektor ikut terkirim (sebelumnya terbuang) → test di Task 3.
- Baris laporan tanpa transaksi pembayaran (tagihan_terbit, piutang) punya `pengirim` = null, bukan error → test di Task 4.

---

### Task 1: Kolom + penyimpanan ingatan di Observer

**Files:**
- Create: `database/migrations/2026_12_15_130000_add_last_sender_name_to_customers_table.php`
- Modify: `app/Observers/PaymentObserver.php`, `app/Models/Customer.php` (fillable bila pakai `$fillable`)
- Test: `tests/Feature/NamaPengirimTersimpanPerPelangganTest.php`

**Interfaces:**
- Produces: kolom `customers.last_sender_name` (string 150, nullable, after `phone` atau tempat wajar).

- [ ] **Step 1: Tulis test gagal** (pakai `BuildsCollectorMonthlyScenario`, buat Payment lalu set `sender_name`):
  - `transfer_bersender_mengisi_ingatan_pelanggan` → `last_sender_name === 'Ayu'`
  - `kolektor_bersender_mengisi_ingatan_pelanggan`
  - `cash_tidak_mengubah_ingatan` (ingatan awal 'Lama' tetap 'Lama')
  - `sender_kosong_tidak_menghapus_ingatan`
  - `pembayaran_ditolak_tidak_mengubah_ingatan`
  - `edit_pembayaran_lama_tidak_menimpa_nama_lebih_baru` (bayar 08-10 'Baru', lalu update sender pembayaran 07-10 → 'Revisi'; ingatan tetap 'Baru')
  - `edit_pembayaran_terbaru_memperbarui_ingatan`
  - `pembayaran_revisi_old_payment_id_memperbarui_ingatan`
  - `migration_backfill_mengambil_sender_terbaru` — boleh diuji dengan memanggil method backfill yang sama (lihat Step 3) setelah set kolom null.
- [ ] **Step 2:** `docker compose exec -u www-data app php artisan test --compact tests/Feature/NamaPengirimTersimpanPerPelangganTest.php` → FAIL (kolom tak ada).
- [ ] **Step 3: Implement**
  - Migration: tambah kolom; `up()` lalu backfill — per pelanggan ambil `sender_name` dari payment valid, method in (transfer, kolektor), sender tidak kosong, urut `payment_date desc, id desc`, pertama. Pakai query chunk, `DB::table` (tanpa event). `down()` drop kolom.
  - `PaymentObserver::saved(Payment $payment): void` → panggil `private function rememberSenderName(Payment $payment): void`:
    - return bila method tak `requiresSenderName()`, status ≠ valid, `sender_name` blank, atau tak ada `customer_id`.
    - pada update: return bila `sender_name`/`payment_method`/`payment_status` tidak `wasChanged`.
    - return bila ada payment lain milik pelanggan yang valid, method transfer/kolektor, sender terisi, dan lebih baru (`payment_date >`, atau sama & `id >`).
    - `Customer::whereKey(...)->update(['last_sender_name' => trim(...)])` — query builder supaya `CustomerObserver::updating()` (penjaga pindah Region) tidak terpicu.
- [ ] **Step 4:** jalankan test → PASS.

### Task 2: Prefill form admin (Catat Pembayaran + Bayar Cepat)

**Files:**
- Modify: `resources/views/payments/create.blade.php`, `resources/views/payments/partials/quick-payment-modal.blade.php`
- Test: `tests/Feature/NamaPengirimPrefillFormTest.php`

**Interfaces:** Consumes `customers.last_sender_name` (Task 1).

- [ ] **Step 1: Test gagal:**
  - `form_catat_pembayaran_terisi_nama_pengirim_terakhir` — GET `invoices.payments.create` → `assertSee('value="Ayu"', false)` pada input `sender_name`, dan tidak ada `readonly`/`disabled` pada input itu.
  - `json_invoice_untuk_bayar_cepat_memuat_last_sender_name` — GET `/invoices/{id}` (Accept JSON) → `customer.last_sender_name === 'Ayu'`.
- [ ] **Step 2:** jalankan → FAIL.
- [ ] **Step 3:** create.blade: `value="{{ old('sender_name', $invoice->customer?->last_sender_name) }}"`. Cek JS `pcToggleMethodFields()` — jangan kosongkan nilai saat method Transfer/Kolektor; kalau JS mengosongkan saat ganti ke Cash lalu balik, isi lagi dari `data-default` (render `data-default="{{ $invoice->customer?->last_sender_name }}"`). Quick modal: di callback fetch (`~line 685`), set `qp-sender-name.value = data.customer?.last_sender_name ?? ''` (ganti reset kosong line 653 tetap ada sebelum fetch). Pastikan `InvoiceController::show` JSON tak membatasi kolom customer (kalau pakai select, tambah kolomnya).
- [ ] **Step 4:** test → PASS.

### Task 3: Prefill + perbaikan batch kolektor/teknisi

**Files:**
- Modify: `resources/views/partials/collector-pay-table.blade.php` (input `.cb-sender` line ~202), `resources/views/partials/collector-pay-script.blade.php` (line 152 & `cbToggleNote` ~306)
- Test: `tests/Feature/NamaPengirimBatchKolektorTest.php`

- [ ] **Step 1: Test gagal:**
  - `worklist_kolektor_input_pengirim_terisi_nama_terakhir` — render halaman yang memakai tabel (mis. `collector-worklist.index` seperti `CollectorWorklistScopeTest`) → input `.cb-sender` punya `value="Ayu"`.
  - `batch_metode_kolektor_menyimpan_sender_name` — POST batch (ikuti pola `TechnicianPaymentTest`/`CollectorBatchPaymentParityTest`) dengan `payment_method=kolektor`, `sender_name='Ayu'` → payment.sender_name 'Ayu' & ingatan pelanggan 'Ayu'. (Server sudah menerima; test ini mengunci kontrak.)
  - `script_batch_kirim_sender_untuk_transfer_dan_kolektor` — assertSee pada HTML script: kondisi pengiriman memuat `'kolektor'` (cek string JS; jelaskan di docblock bahwa ini penjaga regresi JS tanpa browser).
- [ ] **Step 2:** jalankan → FAIL.
- [ ] **Step 3:** input `.cb-sender`: `value="{{ $invoice->customer->last_sender_name ?? '' }}" data-default="{{ ... }}"`. Script: kirim `sender_name` bila method `transfer` atau `kolektor`; `cbToggleNote` tampilkan `.cb-sender` untuk keduanya, saat sembunyi kosongkan, saat tampil lagi isi `dataset.default` bila kosong. Pastikan eager load `customer` sudah ada di controller tiap halaman pemakai (tak menambah N+1).
- [ ] **Step 4:** test → PASS. Build aset `docker compose run --rm assets` bila JS dibundel (partial Blade inline → tidak perlu).

### Task 4: Nama Pengirim di rincian Laporan Bulanan Admin

**Files:**
- Modify: `app/Services/CollectorMonthlyReportService.php` (`row()`, `detailTagihan()` bulanan/dimuka, `detailUangDiterima()` reversals/lebih_bayar/rows, `detailBayarDimuka()` bila berbasis payment), `app/Http/Controllers/CollectorMonthlyReportController.php` (`detailExport()` header + baris, docblock shape), `resources/views/reports/collector-monthly/index.blade.php` (th/td modal + filter cari)
- Test: `tests/Feature/LaporanBulananRincianNamaPengirimTest.php`

**Interfaces:** `row(..., array $jenis = [], ?string $pengirim = null): array` → shape tambah `pengirim: ?string`.

- [ ] **Step 1: Test gagal** (pola `CollectorMonthlyReportDetailTest`, `makePayment(..., method: 'transfer')` lalu set `sender_name`):
  - `rincian_bulanan_memuat_nama_pengirim` → `$rows[0]['pengirim'] === 'Ayu'`
  - `rincian_uang_diterima_total_memuat_nama_pengirim`
  - `rincian_lebih_bayar_memuat_nama_pengirim`
  - `rincian_tagihan_terbit_pengirim_null`
  - `export_rincian_punya_kolom_nama_pengirim` — GET `reports.collector-monthly.detail-export`, baca xlsx (SimpleExcelReader) → header memuat 'Nama Pengirim', baris 'Ayu'.
  - `modal_rincian_punya_kolom_nama_pengirim` — GET index → `assertSee('Nama Pengirim')`.
- [ ] **Step 2:** jalankan → FAIL.
- [ ] **Step 3:** select `pay.sender_name` di query terkait, oper ke `row()`. Export: kolom 'Nama Pengirim' setelah 'Tanggal'? — taruh **sebelum 'Keterangan'**, isi `$row['pengirim'] ?? '-'`. Modal: kolom sebelum Keterangan, `x-text="row.pengirim || '-'"`, sertakan di filter pencarian.
- [ ] **Step 4:** test baru + `CollectorMonthlyReportDetailTest`, `ExportTanggalFormatIndonesiaTest` → PASS.

### Task 5: Penutup

- [ ] `vendor/bin/pint --dirty --format agent`.
- [ ] Jalankan ulang 4 file test baru + `PaymentEditFullRevisionTest`, `CollectorBatchPaymentParityTest`, `PaymentMethodTransferBankFieldsTest`, `TechnicianPaymentTest`.
- [ ] Migrate dev: `docker compose exec -u www-data app php artisan migrate`.
- [ ] Update `docs/TASKS.md` (entri ADHOC baru, belum commit) + `docs/billing-pembayaran/database-schema.md` (kolom baru).
