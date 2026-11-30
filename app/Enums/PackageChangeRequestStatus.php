<?php

namespace App\Enums;

/**
 * Status Request Upgrade/Downgrade paket (CS ajukan → NOC eksekusi).
 * Paket pelanggan BARU berubah saat DIEKSEKUSI — status lain tidak pernah
 * menyentuh `customer_services`.
 */
enum PackageChangeRequestStatus: string
{
    case MENUNGGU = 'menunggu';
    case DIEKSEKUSI = 'dieksekusi';
    case DITOLAK = 'ditolak';
    case DIBATALKAN = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::MENUNGGU => 'Menunggu Eksekusi',
            self::DIEKSEKUSI => 'Dieksekusi',
            self::DITOLAK => 'Ditolak',
            self::DIBATALKAN => 'Dibatalkan',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::MENUNGGU => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/30 dark:text-amber-300 dark:border-amber-800',
            self::DIEKSEKUSI => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/30 dark:text-emerald-300 dark:border-emerald-800',
            self::DITOLAK => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/30 dark:text-rose-300 dark:border-rose-800',
            self::DIBATALKAN => 'bg-slate-50 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        };
    }
}
