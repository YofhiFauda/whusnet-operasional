# Rekomendasi Teknisi NOC — Rencana Implementasi

> Dikerjakan native (Claude di sesi ini). Langkah pakai checkbox.

**Goal:** NOC menyertakan rekomendasi teknisi + tanggal saat Assign FOP; FOP menyetujui (jadwal otomatis lewat jalur assign yang sama) atau menolak (alasan wajib).

**Architecture:** Kolom rekomendasi di `fop_tasks` (Opsi A). `FopTaskRecommendationService` = semua logic rekomendasi. Blok penjadwalan teknisi di `FopTaskController::update()` diekstrak ke `FopTaskAssignmentService::syncTechnicians()` lalu dipakai bersama. `FopTaskObserver::updating()` menutup rekomendasi yang masih menunggu bila FopTask keluar dari Draft lewat jalur lain.

**Spec:** `docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md`

## Global Constraints
- Permission: `tickets.recommend` (ActionCode baru `RECOMMEND='recommend'`), `fop_tasks.review` (reuse `REVIEW`).
- Enum baru `TechnicianRecommendationStatus`: `menunggu`, `disetujui`, `ditolak`.
- Teknisi valid = `User::technicians()->where('status','active')` (kriteria sama dengan `techniciansAvailability()`).
- Alasan sistem untuk penutupan otomatis: `Dijadwalkan manual oleh FOP` / `Task FOP dibatalkan`.
- URL aksi dari `route()` server-side; PRG redirect.

## Review Focus
1. Dua FOP menyetujui bersamaan → hanya satu berhasil (lockForUpdate + cek status menunggu).
2. Teknisi direkomendasikan lalu dinonaktifkan sebelum ditinjau → approve ditolak dengan pesan, bukan error 500.
3. FOP assign manual / bulk / batal saat rekomendasi menunggu → badge tidak menggantung (observer).
4. Helpdesk (tanpa `tickets.recommend`) mengirim field rekomendasi lewat request rakitan → ditolak, bukan diam-diam tersimpan.
5. Assign manual lama di `/fop-tasks` tetap berperilaku sama setelah ekstraksi (riwayat tidak dobel).

## Tasks
- [ ] **T1 Skema + enum + RBAC**: migration kolom; migration RBAC prod (action `recommend`, permission `tickets.recommend`/`fop_tasks.review`, grant noc/fop hanya untuk baris baru); `ActionCode::RECOMMEND`, `ActionSeeder`, `config/rbac.php` (+ name override), `RolePermissionSeeder` (noc, fop); seeder `TechnicianRecommendationFeatureSeeder`; model casts/fillable/relasi.
- [ ] **T2 Rekomendasi saat eskalasi**: `TicketService::escalateToFop(..., ?array $recommendation = null)` → `FopTaskRecommendationService::attach()`; `TicketController::escalate()` validasi; endpoint `tickets.recommendation-technicians` (GET, `tickets.recommend`). Test `NocTechnicianRecommendationEscalateTest`.
- [ ] **T3 Ekstraksi assign**: `FopTaskAssignmentService::syncTechnicians(FopTask, array $technicianIds, string $originalStatus, User $actor): void`; `update()` memakainya. Jalankan test FopTask yang ada.
- [ ] **T4 Approve/Reject + observer**: service `approve(FopTask, User, string $taskDate): array` (conflicts) & `reject(FopTask, User, string $reason)`; controller `FopTaskRecommendationController` (show/approve/reject); route di grup `permission:fop_tasks.review`; observer auto-tutup. Test `FopRecommendationApproveSchedulesTaskTest`, `FopRecommendationRejectTest`, `FopManualAssignClosesPendingRecommendationTest`.
- [ ] **T5 UI**: dialog rekomendasi di Worksheet NOC + Detail Tiket; badge + link di `/fop-tasks`; halaman tinjau; blok rekomendasi di Riwayat FOP. `npm run build`.
- [ ] **T6** Pint, test terdampak, `docs/TASKS.md`.
