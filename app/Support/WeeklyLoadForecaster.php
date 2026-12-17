<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Prakiraan tiket masuk 7 hari ke depan dari pola per hari-dalam-minggu
 * (rancangan-algoritma-bantu-gelombang-4.md §4.3). Kelas murni: tanpa query.
 *
 * Kenapa MEDIAN, bukan rata-rata: satu hari gangguan massal (mis. 40 tiket
 * karena kabel induk putus) menarik rata-rata hari itu naik tinggi selama
 * 8 minggu berikutnya. Median 8 nilai tidak bergeser oleh satu nilai ekstrem.
 *
 * Rentang mingguan = jumlah P25 s/d jumlah P75 tiap hari. Itu bukan persentil
 * statistik dari total mingguan — sengaja: tujuannya angka "kira-kira" yang
 * jujur lebar, bukan interval kepercayaan. Ditampilkan sebagai rentang supaya
 * tidak dibaca sebagai target.
 */
class WeeklyLoadForecaster
{
    public const WEEKS = 8;

    private const DAY_NAMES = [
        1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis',
        5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu',
    ];

    /**
     * Riwayat = $weeks minggu penuh (bawaan 8) SEBELUM hari ini (hari ini belum selesai, jadi
     * tidak dipakai); perkiraan = 7 hari mulai BESOK.
     *
     * @param  array<string, int>  $dailyCounts  'Y-m-d' => jumlah, untuk 8 minggu
     *                                           sebelum hari ini (hari tanpa tiket boleh absen = 0)
     * @return array{low: int, high: int, median: int, busiest_day: string|null}
     */
    public function forecast(
        array $dailyCounts,
        CarbonInterface $today,
        int $weeks = self::WEEKS,
        int $lowPercent = 25,
        int $highPercent = 75,
    ): array {
        $today = CarbonImmutable::instance($today)->startOfDay();
        $valuesByWeekday = [];

        for ($offset = 1; $offset <= $weeks * 7; $offset++) {
            $day = $today->subDays($offset);
            $valuesByWeekday[$day->dayOfWeekIso][] = (int) ($dailyCounts[$day->toDateString()] ?? 0);
        }

        $low = $high = $median = 0.0;
        $medianByWeekday = [];

        for ($offset = 1; $offset <= 7; $offset++) {
            $weekday = $today->addDays($offset)->dayOfWeekIso;
            $values = $valuesByWeekday[$weekday];
            $low += $this->percentile($values, $lowPercent);
            $high += $this->percentile($values, $highPercent);
            $medianByWeekday[$weekday] = $this->percentile($values, 50);
            $median += $medianByWeekday[$weekday];
        }

        return [
            'low' => (int) floor($low),
            'high' => (int) ceil($high),
            'median' => (int) round($median),
            'busiest_day' => $this->busiestDay($medianByWeekday),
        ];
    }

    /**
     * Persentil dengan interpolasi linear (metode yang sama dengan
     * PERCENTILE.INC di Excel), supaya angkanya bisa dicek manual user.
     *
     * @param  array<int, int|float>  $values
     */
    public function percentile(array $values, int $percent): float
    {
        if ($values === []) {
            return 0.0;
        }

        sort($values);
        $position = ($percent / 100) * (count($values) - 1);
        $lower = (int) floor($position);
        $upper = (int) ceil($position);

        return $values[$lower] + ($values[$upper] - $values[$lower]) * ($position - $lower);
    }

    /**
     * "Paling ramai" hanya disebut kalau ada SATU hari yang mediannya jelas
     * tertinggi. Seri atau semua 0 → null; menyebut "Senin" padahal Selasa
     * sama ramainya cuma kebetulan urutan.
     *
     * @param  array<int, float>  $medianByWeekday
     */
    private function busiestDay(array $medianByWeekday): ?string
    {
        $max = max($medianByWeekday);
        $top = array_keys($medianByWeekday, $max, true);

        if ($max <= 0 || count($top) !== 1) {
            return null;
        }

        return self::DAY_NAMES[$top[0]];
    }
}
