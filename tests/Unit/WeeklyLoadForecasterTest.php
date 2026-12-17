<?php

namespace Tests\Unit;

use App\Support\WeeklyLoadForecaster;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class WeeklyLoadForecasterTest extends TestCase
{
    /** Kamis 2026-12-17 → perkiraan Jumat 18 s/d Kamis 24. */
    private function today(): Carbon
    {
        return Carbon::create(2026, 12, 17);
    }

    /**
     * @param  callable(Carbon): int  $perDay
     * @return array<string, int>
     */
    private function history(callable $perDay): array
    {
        $counts = [];
        for ($i = 1; $i <= 56; $i++) {
            $day = $this->today()->subDays($i);
            $counts[$day->toDateString()] = $perDay($day);
        }

        return $counts;
    }

    #[Test]
    public function satu_hari_gangguan_massal_tidak_menggeser_perkiraan_karena_median(): void
    {
        $normal = $this->history(fn () => 5);
        $denganLonjakan = $normal;
        $denganLonjakan['2026-12-14'] = 60; // satu Senin ekstrem

        $forecaster = new WeeklyLoadForecaster;

        $this->assertSame(35, $forecaster->forecast($normal, $this->today())['median']);
        // Rata-rata Senin akan naik (5→11,9); median tetap 5 → total tetap 35.
        $this->assertSame(35, $forecaster->forecast($denganLonjakan, $this->today())['median']);
        $this->assertSame(['low' => 35, 'high' => 35], array_intersect_key(
            $forecaster->forecast($denganLonjakan, $this->today()),
            ['low' => 0, 'high' => 0]
        ));
    }

    #[Test]
    public function hari_tanpa_tiket_dihitung_nol_bukan_dilewati(): void
    {
        // Hanya Senin yang ada tiket (4); hari lain absen dari array.
        $counts = array_filter($this->history(fn (Carbon $d) => $d->isMonday() ? 4 : 0));

        $result = (new WeeklyLoadForecaster)->forecast($counts, $this->today());

        $this->assertSame(4, $result['median']);
        $this->assertSame('Senin', $result['busiest_day']);
    }

    #[Test]
    public function hari_paling_ramai_kosong_bila_seri_atau_semua_nol(): void
    {
        $forecaster = new WeeklyLoadForecaster;

        $this->assertNull($forecaster->forecast($this->history(fn () => 3), $this->today())['busiest_day']);
        $this->assertNull($forecaster->forecast([], $this->today())['busiest_day']);
        $this->assertSame(0, $forecaster->forecast([], $this->today())['high']);
    }

    #[Test]
    public function rentang_dari_persentil_25_dan_75(): void
    {
        // Tiap Senin bergantian 2 dan 10 (8 nilai: 2,2,2,2,10,10,10,10).
        $senin = 0;
        $counts = $this->history(function (Carbon $d) use (&$senin) {
            return $d->isMonday() ? ((++$senin % 2) ? 2 : 10) : 0;
        });

        $result = (new WeeklyLoadForecaster)->forecast($counts, $this->today());

        $this->assertSame(2, $result['low']);
        $this->assertSame(10, $result['high']);
        $this->assertSame(6, $result['median']);
    }

    #[Test]
    public function persentil_interpolasi_linear_seperti_excel(): void
    {
        $forecaster = new WeeklyLoadForecaster;

        $this->assertSame(2.5, $forecaster->percentile([1, 2, 3, 4], 50));
        $this->assertSame(1.75, $forecaster->percentile([1, 2, 3, 4], 25));
        $this->assertSame(0.0, $forecaster->percentile([], 50));
    }
}
