<?php

namespace App\Enums;

use App\Models\User;

/**
 * Sumber pencatat pembayaran dari jalur lapangan (batch kolektor/teknisi).
 *
 * Disimpan sebagai SNAPSHOT di `payments.collected_by_role` saat pembayaran
 * dicatat, BUKAN diturunkan dari role user saat ini: user yang merangkap dua
 * role atau role-nya berubah kemudian tidak boleh membuat badge sejarah
 * pembayaran ikut berubah.
 *
 * docs/plan/kolektor/rancangan-pembayaran-teknisi.md §6.
 */
enum CollectorRole: string
{
    case KOLEKTOR = 'kolektor';
    case TEKNISI = 'teknisi';
    // Penagih di bawah kolektor (rancangan-agent-penagih.md). Kepemilikan
    // pelanggannya lewat `customers.collecting_agent_id`, bukan `collector_id`.
    case AGENT = 'agent';

    public function label(): string
    {
        return match ($this) {
            self::KOLEKTOR => 'Kolektor',
            self::TEKNISI => 'Teknisi',
            self::AGENT => 'Agent',
        };
    }

    /**
     * Jalur Worklist dipakai kolektor DAN agent — sumbernya ditentukan role
     * penagih, supaya snapshot `collected_by_role` jujur.
     */
    public static function forFieldCollector(User $collector): self
    {
        return $collector->isAgent() ? self::AGENT : self::KOLEKTOR;
    }

    /** Sumber yang tunduk pada kepemilikan pelanggan (penugasan), bukan sekadar Region scope. */
    public function ownsCustomers(): bool
    {
        return $this !== self::TEKNISI;
    }
}
