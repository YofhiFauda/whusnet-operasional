<?php

namespace Tests\Feature;

use App\Models\District;
use Database\Seeders\MadiunRegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kec. Pilangkenceng dulu cuma 14 desa di seeder — Krebet, Bulu, Duren,
 * Muneng tidak ada, sehingga 53 pelanggan Caruban desa Krebet gak bisa
 * dikoreksi ke desa legacy-nya (2026-12-03). Acuan: tb_alamat caru_db.
 */
class MadiunRegionSeederPilangkencengLengkapTest extends TestCase
{
    use RefreshDatabase;

    public function test_pilangkenceng_punya_18_desa_sesuai_legacy(): void
    {
        $this->seed(MadiunRegionSeeder::class);
        $this->seed(MadiunRegionSeeder::class);

        $villages = District::query()
            ->where('name', 'Pilangkenceng')
            ->whereHas('city', fn ($q) => $q->where('name', 'Kabupaten Madiun'))
            ->firstOrFail()
            ->villages()
            ->pluck('name');

        $this->assertCount(18, $villages);
        foreach (['Krebet', 'Bulu', 'Duren', 'Muneng', 'Luworo', 'Gandul'] as $desa) {
            $this->assertContains($desa, $villages);
        }
    }
}
