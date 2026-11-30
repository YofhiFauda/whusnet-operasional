<?php

namespace App\Enums;

/**
 * Jenis kejadian di timeline kasus isolir (`isolation_events`, append-only —
 * docs/plan/Rancangan_Monitoring_Isolir_Pelanggan.md §12.3).
 */
enum IsolationEventType: string
{
    case CASE_CREATED = 'case_created';
    case INVOICE_LINKED = 'invoice_linked';
    case ISOLATION_STARTED = 'isolation_started';
    case ISOLATION_SUCCEEDED = 'isolation_succeeded';
    case ISOLATION_FAILED = 'isolation_failed';
    case PAYMENT_VERIFIED = 'payment_verified';
    case RESTORATION_QUEUED = 'restoration_queued';
    case RESTORATION_STARTED = 'restoration_started';
    case RESTORATION_SUCCEEDED = 'restoration_succeeded';
    case RESTORATION_FAILED = 'restoration_failed';
    case CASE_CANCELLED = 'case_cancelled';
    case RETRY_REQUESTED = 'retry_requested';
    // Fix bug 2026-11-20: `restoration_pending` artinya "sudah lunas,
    // nunggu NOC" — kalau ada tagihan baru numpuk & lewat jatuh tempo LAGI
    // SEBELUM NOC konfirmasi, kasusnya dibalik ke `suspended` (bukan diam
    // di `restoration_pending` dengan piutang yang sudah > 0 lagi). Lihat
    // `IsolationCaseService::handlePaymentVerified()`.
    case RESTORATION_REVERTED = 'restoration_reverted';
    case ADMIN_MARKED_EXECUTE = 'admin_marked_execute';
    case ADMIN_MARKED_TOLERATE = 'admin_marked_tolerate';
    // Klaim bayar NOC (2026-11-30) — lihat IsolationPaymentClaimService.
    case PAYMENT_CLAIMED = 'payment_claimed';
    case PAYMENT_CLAIM_APPROVED = 'payment_claim_approved';
    case PAYMENT_CLAIM_REJECTED = 'payment_claim_rejected';
    case PAYMENT_CLAIM_CANCELLED = 'payment_claim_cancelled';

    public function label(): string
    {
        return match ($this) {
            // Label timeline ditulis sebagai KALIMAT KEJADIAN yang bisa dibaca
            // CS/Admin tanpa paham istilah sistem (permintaan user 2026-11-30).
            // "Pembayaran terverifikasi" dulu disalahpahami sebagai "sudah
            // diverifikasi admin" (bentrok dengan menu Verifikasi Bayar NOC),
            // padahal event ini muncul tiap ada pembayaran — lunas maupun
            // sebagian. Nilai enum (DB) TIDAK diubah, cuma teks tampilan.
            self::CASE_CREATED => 'Masuk daftar pantau isolir (ada tunggakan)',
            self::INVOICE_LINKED => 'Tagihan ditambahkan ke kasus',
            self::ISOLATION_STARTED => 'NOC memulai isolir',
            self::ISOLATION_SUCCEEDED => 'Layanan berhasil diisolir',
            self::ISOLATION_FAILED => 'Isolir gagal — perlu dicek NOC',
            self::PAYMENT_VERIFIED => 'Ada pembayaran masuk, sisa tagihan dihitung ulang',
            self::RESTORATION_QUEUED => 'Tagihan lunas — menunggu NOC mengaktifkan layanan',
            self::RESTORATION_STARTED => 'NOC mulai mengaktifkan layanan',
            self::RESTORATION_SUCCEEDED => 'Layanan aktif kembali — kasus selesai',
            self::RESTORATION_FAILED => 'Aktivasi gagal — perlu dicek NOC',
            self::CASE_CANCELLED => 'Kasus dibatalkan',
            self::RETRY_REQUESTED => 'Dicoba ulang',
            self::RESTORATION_REVERTED => 'Muncul tunggakan baru — batal diaktifkan, kembali ke Sudah Diisolir',
            self::ADMIN_MARKED_EXECUTE => 'Admin menyetujui isolir — diteruskan ke NOC',
            self::ADMIN_MARKED_TOLERATE => 'Admin memberi toleransi — belum diisolir',
            self::PAYMENT_CLAIMED => 'NOC menerima bayaran & mengaktifkan layanan (menunggu cek admin)',
            self::PAYMENT_CLAIM_APPROVED => 'Admin menyetujui bayaran yang diterima NOC',
            self::PAYMENT_CLAIM_REJECTED => 'Admin menolak bayaran yang diterima NOC',
            self::PAYMENT_CLAIM_CANCELLED => 'Klaim NOC batal otomatis — tagihan sudah dibayar lewat admin',
        };
    }
}
