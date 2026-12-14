# Klaim Bayar NOC Isolir — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps pakai checkbox.

**Goal:** NOC mencatat klaim bayar (tunai/transfer) + mengaktifkan pelanggan isolir; admin approve ⇒ payment valid + lunas; tolak ⇒ kasus balik Siap Isolir.

**Architecture:** Tabel `isolation_payment_claims` + `IsolationPaymentClaimService` (claim/approve/reject). Status kasus baru `RESTORED_UNVERIFIED`. Approve memakai `PaymentService::record()` (param baru `receivedBy`). Klaim ter-auto-batal dari `IsolationCaseService::handlePaymentVerified()`.

**Tech Stack:** Laravel 13, PHPUnit 12, Blade + Alpine, Tailwind 4.

**Spec:** `docs/superpowers/specs/2026-11-30-klaim-bayar-noc-isolir-design.md`

## Global Constraints
- Permission `customers.isolir_payment_claims.{view,create,approve}`; NOC: view+create; admin: view+approve.
- Bukti di disk `local`, diunduh lewat controller ber-permission + Region scope.
- Semua query klaim `applyUserScope()` (HasPopScope).
- Enum, bukan string literal. Komentar Indonesia menjelaskan kenapa.
- Jangan jalankan full suite; jalankan file test terdampak saja.

## Review Focus
1. Approve dua kali (dobel klik) → payment tidak dobel (lock klaim + idempotency_key `noc-claim-{id}-{invoice}`).
2. Tagihan lunas lewat form Tagihan selama klaim menunggu → klaim `dibatalkan`, kasus COMPLETED.
3. Approve listener jalan di dalam transaksi → klaim harus sudah `disetujui` SEBELUM payment dibuat (kalau tidak, listener membatalkan klaim sendiri).
4. Tanggal terima di periode tutup buku → approve gagal utuh, klaim tetap menunggu.
5. Admin Region lain tidak bisa lihat/approve klaim Region lain.

---

### Task 1: Data + enum + model
**Files:** migration `create_isolation_payment_claims_table`, `app/Enums/IsolationPaymentClaimStatus.php`, `app/Models/IsolationPaymentClaim.php`, `IsolationCaseStatus` (+`RESTORED_UNVERIFIED` di `restorationGroup()`), `IsolationEventType` (+`PAYMENT_CLAIMED`, `PAYMENT_CLAIM_APPROVED`, `PAYMENT_CLAIM_REJECTED`, `PAYMENT_CLAIM_CANCELLED`).
- Guard satu klaim menunggu per kasus: kolom `pending_slot` (1/NULL) + unique `(isolation_case_id, pending_slot)` — pola `active_slot`.

### Task 2: Service + test inti
**Files:** `app/Services/IsolationPaymentClaimService.php`, `IsolationCaseService` (metode publik baru + cabang `handlePaymentVerified`), `PaymentService::record(..., ?int $receivedBy = null)`; test `tests/Feature/NocPaymentClaimTest.php`.
- `claim(IsolationCase, array $data, ?UploadedFile $proof, User $actor): IsolationPaymentClaim`
- `approve(IsolationPaymentClaim, User $actor): IsolationPaymentClaim`
- `reject(IsolationPaymentClaim, User $actor, string $reason): IsolationPaymentClaim`
- Test: klaim tidak mengubah invoice; approve lunas+COMPLETED+received_by NOC; tolak → READY_FOR_ISOLATION + event dispatch; dobel approve; lunas jalur lain → klaim dibatalkan; tutup buku; Region scope; NOC tak bisa approve.

### Task 3: RBAC
**Files:** `config/rbac.php`, `FeatureSeeder`, `RolePermissionSeeder`, migration data untuk feature di DB produksi (ikuti pola seeder feature tersendiri `IsolirPaymentClaimFeatureSeeder` + panggil dari `DatabaseSeeder`).

### Task 4: Controller, route, view
**Files:** `app/Http/Controllers/IsolationPaymentClaimController.php`, `routes/web.php`, `resources/views/isolir-payment-claims/{create,index,show}.blade.php`, tombol "Terima Bayar & Aktifkan" di `customers/isolir-queue/index.blade.php`, menu sidebar.
- PRG: store → `isolir-payment-claims.show`; approve/reject → show.

### Task 5: Docs + TASKS.md + pint + test terdampak (`NocPaymentClaimTest`, `IsolirQueueTest`, `PostTargetRenderedServerSideTest`).
