<?php

namespace App\Enums;

/**
 * Status klaim bayar NOC untuk pelanggan isolir
 * (docs/superpowers/specs/2026-11-30-klaim-bayar-noc-isolir-design.md).
 * Klaim BUKAN pembayaran — baris `payments` baru terbentuk saat DISETUJUI.
 */
enum IsolationPaymentClaimStatus: string
{
    case MENUNGGU_VERIFIKASI = 'menunggu_verifikasi';
    case DISETUJUI = 'disetujui';
    case DITOLAK = 'ditolak';
    // Invoice klaim keburu lunas lewat jalur lain (mis. admin input di form
    // Tagihan) selama klaim menunggu — klaim ditutup otomatis supaya tidak
    // ada approve dobel maupun isolir ulang pelanggan yang sudah bayar.
    case DIBATALKAN = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::MENUNGGU_VERIFIKASI => 'Menunggu Verifikasi',
            self::DISETUJUI => 'Disetujui',
            self::DITOLAK => 'Ditolak',
            self::DIBATALKAN => 'Dibatalkan',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::MENUNGGU_VERIFIKASI => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/30 dark:text-amber-300 dark:border-amber-800',
            self::DISETUJUI => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/30 dark:text-emerald-300 dark:border-emerald-800',
            self::DITOLAK => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/30 dark:text-rose-300 dark:border-rose-800',
            self::DIBATALKAN => 'bg-slate-50 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        };
    }
}
