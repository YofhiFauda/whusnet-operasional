<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Penyusun kalimat Ringkasan Harian (rancangan-algoritma-bantu-gelombang-4.md §3).
 *
 * SENGAJA kelas murni: hanya menerima angka yang SUDAH dihitung
 * (`DailySummaryService`) dan mengembalikan teks. Tidak boleh ada query atau
 * rumus hitungan di sini — kalau generator kalimat ikut menghitung, angka di
 * kalimat bisa menyimpang dari angka halaman asalnya (aturan "satu sumber").
 *
 * Aturan kalimat (keputusan rancangan, jangan dilonggarkan diam-diam):
 *  - nilai `null` = user tidak punya izin melihat modul itu → bagiannya HILANG;
 *  - nilai 0 → bagiannya juga hilang (bukan ditulis "0 tiket");
 *  - pembanding hanya rata-rata area itu sendiri, kata netral, tanpa nama orang;
 *  - tidak ada bagian sama sekali → null (kartu diam, prinsip "gagal = diam").
 */
class DailySummaryNarrator
{
    /** Hari ini ≥ 1,5× rata-rata → "lebih banyak dari biasanya". */
    private const BUSIER_RATIO = 1.5;

    /** Hari ini ≤ 0,5× rata-rata → "lebih sedikit dari biasanya". */
    private const QUIETER_RATIO = 0.5;

    /**
     * @param  array{
     *     tickets_created?: int|null,
     *     tickets_avg_30d?: float|null,
     *     tickets_resolved?: int|null,
     *     psb_completed?: int|null,
     *     psb_in_progress?: int|null,
     *     payments_count?: int|null
     * }  $numbers
     */
    public function narrate(CarbonInterface $date, string $areaLabel, array $numbers): ?string
    {
        $sentences = array_values(array_filter([
            $this->ticketSentence($numbers),
            $this->psbSentence($numbers),
            $this->paymentSentence($numbers),
        ]));

        if ($sentences === []) {
            return null;
        }

        return sprintf('Hari ini (%s), %s: %s', $date->format('d/m/Y'), $areaLabel, implode(' ', $sentences));
    }

    private function ticketSentence(array $numbers): ?string
    {
        $created = (int) ($numbers['tickets_created'] ?? 0);
        $resolved = (int) ($numbers['tickets_resolved'] ?? 0);
        $parts = [];

        if ($created > 0) {
            $parts[] = $created.' tiket masuk'.$this->comparison($created, $numbers['tickets_avg_30d'] ?? null);
        }
        if ($resolved > 0) {
            $parts[] = $resolved.' tiket diselesaikan';
        }

        return $parts === [] ? null : implode(', ', $parts).'.';
    }

    private function psbSentence(array $numbers): ?string
    {
        $completed = (int) ($numbers['psb_completed'] ?? 0);
        $inProgress = (int) ($numbers['psb_in_progress'] ?? 0);
        $parts = [];

        if ($completed > 0) {
            $parts[] = $completed.' pemasangan (PSB) selesai';
        }
        if ($inProgress > 0) {
            $parts[] = $inProgress.' PSB sedang dikerjakan';
        }

        return $parts === [] ? null : implode(', ', $parts).'.';
    }

    private function paymentSentence(array $numbers): ?string
    {
        $count = (int) ($numbers['payments_count'] ?? 0);

        return $count > 0 ? $count.' pembayaran tercatat.' : null;
    }

    /**
     * Pembanding hanya muncul kalau rata-ratanya ada (riwayat ≥ 30 hari,
     * diputuskan service) dan ≥ 1 — rata-rata 0,2 tiket/hari bikin "5× lebih
     * banyak" dari 1 tiket, angka yang menakutkan tanpa makna.
     */
    private function comparison(int $today, ?float $average): string
    {
        if ($average === null || $average < 1) {
            return '';
        }

        $shown = rtrim(rtrim(number_format($average, 1, ',', '.'), '0'), ',');
        $note = match (true) {
            $today >= $average * self::BUSIER_RATIO => ', lebih banyak dari biasanya',
            $today <= $average * self::QUIETER_RATIO => ', lebih sedikit dari biasanya',
            default => '',
        };

        return ' (rata-rata harian 30 hari: '.$shown.$note.')';
    }
}
