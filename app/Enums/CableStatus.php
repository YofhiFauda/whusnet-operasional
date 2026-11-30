<?php

namespace App\Enums;

/**
 * Status ruas kabel infrastruktur (ADHOC-326). Bukan TaskStatus — kabel bukan
 * task, jadi tidak dipetakan ke TicketBucket.
 *
 * Alur: `rencana` (dibuat di Master Kabel) → `aktif` (laporan Pasang kabel)
 * ⇄ `gangguan` → `dibongkar` (terminal). Ujung A/B hanya boleh diubah selama
 * `rencana`: setelah kabel terpasang, ganti ujung = bongkar + kabel baru,
 * supaya riwayat laporan kabel lama tidak menunjuk ujung yang salah.
 */
enum CableStatus: string
{
    case RENCANA = 'rencana';
    case AKTIF = 'aktif';
    case GANGGUAN = 'gangguan';
    case DIBONGKAR = 'dibongkar';

    public function label(): string
    {
        return match ($this) {
            self::RENCANA => 'Rencana',
            self::AKTIF => 'Aktif',
            self::GANGGUAN => 'Gangguan',
            self::DIBONGKAR => 'Dibongkar',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::RENCANA => 'bg-slate-100 text-slate-700',
            self::AKTIF => 'bg-emerald-100 text-emerald-700',
            self::GANGGUAN => 'bg-amber-100 text-amber-800',
            self::DIBONGKAR => 'bg-rose-100 text-rose-700',
        };
    }

    public function endsEditable(): bool
    {
        return $this === self::RENCANA;
    }

    /**
     * Kabel yang secara fisik masih terpasang — dasar aturan "satu penerima
     * satu pemasok" dan larangan dua kabel terpasang dengan pasangan ujung sama.
     */
    public function isInstalled(): bool
    {
        return in_array($this, [self::AKTIF, self::GANGGUAN], true);
    }

    /**
     * Status tujuan yang boleh dipilih manual dari halaman Detail. `rencana →
     * aktif` SENGAJA tidak ada: aktif wajib lewat laporan Pasang kabel supaya
     * meter roll tercatat; manual cuma menandai gangguan/pulih/bongkar.
     *
     * @return list<self>
     */
    public function manualTargets(): array
    {
        return match ($this) {
            self::RENCANA => [self::DIBONGKAR],
            self::AKTIF => [self::GANGGUAN, self::DIBONGKAR],
            self::GANGGUAN => [self::AKTIF, self::DIBONGKAR],
            self::DIBONGKAR => [],
        };
    }
}
