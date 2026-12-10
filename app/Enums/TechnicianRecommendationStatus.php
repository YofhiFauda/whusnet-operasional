<?php

namespace App\Enums;

/**
 * Status rekomendasi teknisi dari NOC pada sebuah FopTask
 * (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md).
 *
 * SENGAJA terpisah dari TaskStatus: rekomendasi cuma saran — FopTask tetap
 * Draft tanpa teknisi selama MENUNGGU, jadi status FopTask gak boleh dipakai
 * buat menandai "ada rekomendasi" (bakal bocor ke bucket tiket & tim harian).
 */
enum TechnicianRecommendationStatus: string
{
    case MENUNGGU = 'menunggu';
    case DISETUJUI = 'disetujui';
    case DITOLAK = 'ditolak';

    public function label(): string
    {
        return match ($this) {
            self::MENUNGGU => 'Menunggu Tinjauan FOP',
            self::DISETUJUI => 'Disetujui FOP',
            self::DITOLAK => 'Ditolak FOP',
        };
    }
}
