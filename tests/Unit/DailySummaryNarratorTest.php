<?php

namespace Tests\Unit;

use App\Support\DailySummaryNarrator;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class DailySummaryNarratorTest extends TestCase
{
    private function narrate(array $numbers): ?string
    {
        return (new DailySummaryNarrator)->narrate(Carbon::create(2026, 12, 17), 'Region Siman', $numbers);
    }

    #[Test]
    public function kalimat_memuat_tanggal_area_dan_semua_bagian_yang_ada_angkanya(): void
    {
        $text = $this->narrate([
            'tickets_created' => 12,
            'tickets_avg_30d' => 8.0,
            'tickets_resolved' => 9,
            'psb_completed' => 5,
            'psb_in_progress' => 2,
            'payments_count' => 14,
        ]);

        $this->assertSame(
            'Hari ini (17/12/2026), Region Siman: 12 tiket masuk (rata-rata harian 30 hari: 8, lebih banyak dari biasanya), '
            .'9 tiket diselesaikan. 5 pemasangan (PSB) selesai, 2 PSB sedang dikerjakan. 14 pembayaran tercatat.',
            $text
        );
    }

    #[Test]
    public function bagian_bernilai_nol_atau_tanpa_izin_dihilangkan_bukan_ditulis_nol(): void
    {
        $text = $this->narrate([
            'tickets_created' => 0,
            'tickets_resolved' => 3,
            'psb_completed' => null,
            'payments_count' => 0,
        ]);

        $this->assertSame('Hari ini (17/12/2026), Region Siman: 3 tiket diselesaikan.', $text);
        $this->assertStringNotContainsString('0 ', $text);
    }

    #[Test]
    public function tanpa_angka_sama_sekali_kartu_diam(): void
    {
        $this->assertNull($this->narrate([]));
        $this->assertNull($this->narrate(['tickets_created' => 0, 'payments_count' => null]));
    }

    #[Test]
    public function pembanding_netral_dan_hilang_bila_rata_rata_belum_ada_atau_kecil(): void
    {
        $this->assertStringContainsString('lebih sedikit dari biasanya', $this->narrate(['tickets_created' => 2, 'tickets_avg_30d' => 8.0]));
        $this->assertStringContainsString('(rata-rata harian 30 hari: 8)', $this->narrate(['tickets_created' => 8, 'tickets_avg_30d' => 8.0]));
        $this->assertStringContainsString('rata-rata harian 30 hari: 2,5', $this->narrate(['tickets_created' => 3, 'tickets_avg_30d' => 2.5]));

        // Riwayat < 30 hari (null) atau rata-rata < 1: tanpa pembanding.
        $this->assertStringNotContainsString('rata-rata', $this->narrate(['tickets_created' => 4, 'tickets_avg_30d' => null]));
        $this->assertStringNotContainsString('rata-rata', $this->narrate(['tickets_created' => 4, 'tickets_avg_30d' => 0.3]));
    }
}
