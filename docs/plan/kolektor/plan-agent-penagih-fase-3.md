# Agent Penagih — Fase 3 (Undo) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps pakai checkbox (`- [ ]`).

**Goal:** Salah input di rantai agent → kolektor → admin bisa dibetulkan: kolektor menolak pembayaran agent, dan verifikasi setoran (dua tingkat) bisa dibatalkan dengan kunci yang ketat.

**Architecture:** Logika tolak pembayaran dipindah dari `PaymentController::reject()` ke `PaymentRejectionService` (satu sumber aturan untuk admin & kolektor). `CollectorDepositService::unverify()` baru; syarat status/uang tinggal di `CollectorDeposit::unverifyBlocker()` supaya service dan tampilan memakai aturan yang sama.

**Tech Stack:** Laravel 13, PHPUnit 12, Blade.

**Spec:** `docs/plan/kolektor/rancangan-agent-penagih.md` §7 (Opsi C) + keputusan user 2026-12-07:
- tolak oleh kolektor & unverify dua tingkat disetujui;
- kwitansi **tidak** mengunci unverify — kwitansi menyatakan pelanggan sudah bayar, unverify hanya membuka ulang hitungan uang antar-penagih, pembayarannya tetap sah.

## Global Constraints

- Komentar bahasa Indonesia menjelaskan *kenapa*. Pint. Jangan jalankan full suite.
- `routes/web.php` berisi perubahan user belum commit → stage hunk sendiri saja.
- Alasan wajib pakai `ReasonValidationRule`.

## Review Focus

1. Kolektor menolak pembayaran agent **lain** (bukan anaknya) lewat id di URL → 404.
2. Unverify setoran kolektor oleh kolektor itu sendiri (penyetor) → ditolak.
3. Unverify setoran yang pernah melunasi kurang setor lama → kurang setor lama muncul lagi, status kembali `selisih`.
4. Unverify setoran agent yang sudah diteruskan → ditolak; batalkan dari atas dulu.
5. Admin region lain unverify setoran → ditolak guard Region.

---

### Task 1: `PaymentRejectionService` + kolektor menolak pembayaran agent

**Files:**
- Create: `app/Services/PaymentRejectionService.php`
- Modify: `app/Http/Controllers/PaymentController.php::reject()` (delegasi), `app/Http/Controllers/AgentWorksheetController.php` (tab `sudah_bayar` + `rejectPayment()`), `resources/views/agent-worksheet/show.blade.php`, `routes/web.php`
- Test: `tests/Feature/KolektorTolakPembayaranAgentTest.php`

**Interfaces:**
- `PaymentRejectionService::reject(Payment $payment, User $actor, string $reason): Payment` — lempar `RuntimeException` bila sudah ditolak / setorannya sudah diverifikasi (aturan lama, pesan lama). Transaksi + recalculate invoice + balik saldo + notifikasi pencatat + `CollectorActivityUpdated` dipindah utuh.
- Route `POST /agent-worksheet/{agent}/payments/{payment}/reject` → `agent-worksheet.payments.reject`, `permission:agent_worksheet.validate`. Kolektor wajib induk agent (404), `payment.collected_by = agent` (404).

- [ ] Test: `kolektor_tolak_pembayaran_agent_belum_diverifikasi` (status DITOLAK, invoice kembali belum dibayar, saldo agent 0, agent dapat notifikasi), `kolektor_tidak_bisa_tolak_setelah_setoran_agent_diverifikasi`, `kolektor_tidak_bisa_tolak_pembayaran_agent_kolektor_lain` (404), `alasan_wajib`, `tab_sudah_bayar_menampilkan_tombol_tolak`. Regresi: `PaymentReject*Test`, `PaymentRejectNotificationTest`, `CollectorDepositTest`.
- [ ] Commit `feat: kolektor menolak pembayaran agent`.

### Task 2: Batalkan verifikasi setoran (dua tingkat)

**Files:**
- Modify: `app/Models/CollectorDeposit.php` (`unverifyBlocker(): ?string`), `app/Services/CollectorDepositService.php` (`unverify()`), `app/Http/Controllers/CollectorDepositController.php` (`unverify()`), `routes/web.php`, `resources/views/collector-worksheet/show.blade.php`, `resources/views/agent-worksheet/partials/setoran.blade.php`
- Test: `tests/Feature/BatalkanVerifikasiSetoranTest.php`

**Interfaces:**
- `unverifyBlocker()`: status ∉ {terverifikasi, selisih, lebih_setor}; `settled_amount > 0`; setoran agent dengan `forwarded_deposit_id`; setoran ke admin dengan `cash_deposit_id`; melunasi setoran yang kini `dihapus_buku`.
- `unverify(CollectorDeposit, User $actor, string $reason): CollectorDeposit` — pelaku = `verified_by` atau pemegang `collector_worksheet.validate` (Owner lewat `*`); ≠ penyetor; guard Region; cek ulang di bawah `lockForUpdate`. Kosongkan `declared_amount`, `difference`, `note`, `verified_by`, `verified_at`, `settles_deposit_id`, `settlement_amount`; balik pelunasan (setoran lama `settled_amount −=`, `selisih_lunas → selisih`). Audit `verifikasi_dibatalkan` (nilai lama), notifikasi penyetor, `CollectorDepositUpdated` aksi `verifikasi_dibatalkan`.
- Route `POST /collector-deposits/{deposit}/unverify` → `collector-deposits.unverify`, `permission:collector_worksheet.validate|agent_worksheet.validate`.

- [ ] Test: `verifikator_membatalkan_lalu_hitung_ulang`, `admin_lain_boleh_membatalkan`, `admin_cabang_lain_ditolak`, `penyetor_tidak_bisa_membatalkan_setorannya`, `kolektor_lain_tidak_bisa_membatalkan_setoran_agent`, `setoran_agent_sudah_diteruskan_tidak_bisa_dibatalkan`, `setoran_sudah_masuk_setoran_kas_tidak_bisa_dibatalkan`, `pembatalan_membuka_lagi_kurang_setor_yang_dilunasi`, `setoran_yang_sudah_dicicil_tidak_bisa_dibatalkan`, `alasan_wajib_dan_tercatat_di_audit`, `tombol_batal_hanya_tampil_bila_boleh`.
- [ ] Commit `feat: batalkan verifikasi setoran dua tingkat`.

### Task 3: Dokumentasi

- Modify: `docs/kolektor/business-logic.md` §5 (setoran final begitu diteruskan ke tingkat atas), `docs/kolektor/README.md` (Fase 3 selesai), `docs/TASKS.md` (ADHOC-355), status rancangan.
- [ ] Commit `docs: agent penagih fase 3`.
