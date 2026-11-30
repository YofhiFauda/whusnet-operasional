<?php

namespace Tests\Feature;

use App\Models\Customer;
use Database\Seeders\ActionSeeder;
use Database\Seeders\CsReportExcelSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Review Laporan CS terhadap `Report-CS 2026.xlsx`: CsReportExcelSeeder
 * menanam data sesuai Excel, lalu tiap angka yang tampil di laporan
 * dicocokkan dengan sel/grafik Excel-nya (referensi sel di komentar).
 */
class CsReportSamaDenganExcelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(CsReportExcelSeeder::class);
        $this->loginAsAdmin();
    }

    /** @return array<string, mixed> */
    private function report(array $query): array
    {
        $response = $this->get(route('reports.cs.index', $query));
        $response->assertOk();

        return $response->viewData('report');
    }

    #[Test]
    public function sheet_report_october_2026_sama_persis(): void
    {
        $r = $this->report(['period' => '2026-10']);

        // DATA PSB — B4 omset, B10 total, B13:D14 sumber, B16:C26 OLT, B29:D37 paket.
        $this->assertSame(15685000.0, $r['psb']['omset']);
        $this->assertSame(121, $r['psb']['total']);
        $this->assertSame(['CS' => 69, 'Sales Aan' => 27, 'Sales Dedy' => 25], $r['psb']['by_source']->all());
        $this->assertEqualsCanonicalizing(
            ['Pacitan' => 7, 'Jetis' => 15, 'Whusnet' => 19, 'Sumberejo' => 3, 'Ngreco' => 2, 'Caruban' => 5, 'Siman' => 21, 'Slahung' => 6, 'Pacitan Kota' => 43],
            $r['psb']['by_olt']->all(),
        );
        $this->assertSame(
            ['Gratis' => 2, 'Rp110.000' => 51, 'Rp115.000' => 1, 'Rp120.000' => 1, 'Rp138.000' => 34, 'Rp150.000' => 22, 'Rp165.000' => 4, 'Rp198.000' => 6],
            $r['psb']['by_package']->pluck('total', 'label')->all(),
        );

        // LEADS CLIENT (B44:E63) sengaja tidak ada di laporan — keputusan user 2026-11-30.
        $this->assertArrayNotHasKey('leads', $r);

        // REGISTRATION — B71:E72 + grafik "Count of KATEGORI CANCEL".
        $this->assertSame([140, 132, 8], [$r['registration']['total'], $r['registration']['completed'], $r['registration']['cancelled']]);
        $this->assertSame(
            ['Pemasangan Lama' => 1, 'Kompetitor/Pasang Provider Lain' => 2, 'Tidak Tercover' => 1, 'Biaya Tambahan' => 3, 'Faktor Eksternal' => 1],
            $r['failed']['by_cancel_category']->filter()->all(),
        );

        // B91/B92 Revenue Loss & Recovered, B96:E97, B102:C111, grafik KATEGORI DEACTIVATION & DISMANTLING.
        $this->assertSame(10305900.0, $r['deactivation']['revenue_loss']);
        $this->assertSame(535000.0, $r['reactivation']['recovered_revenue']);
        $this->assertSame([73, 35, 2], [$r['deactivation']['total'], $r['dismantling']['retrieved'], $r['reactivation']['total']]);
        $this->assertSame(38, $r['dismantling']['not_retrieved']);
        $this->assertEqualsCanonicalizing(
            ['Siman' => 11, 'Jetis' => 15, 'Pacitan' => 5, 'Sumberejo' => 5, 'Slahung' => 2, 'Whusnet' => 27, 'Caruban' => 3, 'Temon' => 5],
            $r['deactivation']['by_olt']->all(),
        );
        $this->assertEqualsCanonicalizing(
            ['Kompetitor / Harga' => 11, 'Finansial / Pembayaran' => 42, 'Tidak Aktif / Relokasi' => 13, 'Kualitas Jaringan / Teknis' => 5, 'Tidak memberikan alasan' => 1, 'Lain-lain' => 1],
            $r['deactivation']['by_reason']->all(),
        );
        $this->assertEqualsCanonicalizing(['Siman' => 1, 'Jetis' => 1], $r['reactivation']['by_olt']->all());

        // UPGRADE AND DOWNGRADE — B148:B149, pie per OLT, B164:E170, PACKAGE ADOPTION.
        $pc = $r['package_change'];
        $this->assertSame([3, 41], [$pc['upgrade'], $pc['downgrade']]);
        $this->assertEqualsCanonicalizing(['Siman' => 1, 'Slahung' => 2], $pc['upgrade_by_olt']->all());
        $this->assertEqualsCanonicalizing(['Whusnet' => 22, 'Jetis' => 11, 'Caruban' => 3, 'Pacitan' => 3, 'Siman' => 1, 'Ngreco' => 1], $pc['downgrade_by_olt']->all());
        $this->assertSame(
            ['Klaim Promo' => 17, 'Finansial' => 15, 'Pemakaian Sedikit' => 7, 'Pemakaian Banyak' => 3, 'Mau Putus' => 2],
            $pc['by_category']->filter()->all(),
        );
        $this->assertSame(44, $pc['by_category']->sum());
        $this->assertEqualsCanonicalizing(
            ['111K/25Mbps' => 3, '115K/25Mbps' => 3, '198K/100Mbps' => 2, '110K/25Mbps' => 13, '138K/35Mbps' => 3, '115K/100Mbps' => 17, '150K/45Mbps' => 3],
            $pc['adoption']->all(),
        );
    }

    #[Test]
    public function sheet_report_semester_1_sama_persis(): void
    {
        $r = $this->report(['mode' => 'semester', 'year' => 2026, 'semester' => 1]);
        $ins = $r['install'];
        $dea = $r['deactivation'];

        // KPI B15:L23.
        $this->assertSame(812, $ins['total']);
        $this->assertSame(118547000.0, $ins['revenue']);
        $this->assertSame('Mei', $ins['best_month']);
        $this->assertSame(135, $ins['average']);
        $this->assertSame('Whusnet', $ins['top_branch']);
        $this->assertEqualsWithDelta(0.15315, $ins['growth'], 0.00001);

        // B57:D62 Monthly Growth Analysis.
        $this->assertSame([1 => 111, 137, 96, 160, 180, 128], $ins['per_month']);
        // D59 Excel diketik manual -0.3; hitungan sebenarnya (96−137)/137 = −0,2993.
        $expectedGrowth = [0.2342, -0.2993, 0.6667, 0.125, -0.2889];
        foreach (array_values($ins['growth_per_month']) as $i => $growth) {
            $this->assertEqualsWithDelta($expectedGrowth[$i], $growth, 0.0001);
        }

        // B84:F95 Branch Contribution + B126:N137 cabang × bulan.
        $this->assertSame(163, collect($ins['by_branch'])->firstWhere('label', 'Whusnet')['total']);
        $this->assertEqualsWithDelta(0.2007, collect($ins['by_branch'])->firstWhere('label', 'Whusnet')['share'], 0.0001);
        $this->assertSame([1 => 24, 24, 11, 34, 39, 31], $ins['branch_month']['Whusnet']);
        $this->assertSame([1 => 0, 1, 0, 2, 7, 6], $ins['branch_month']['Sambit']);

        // B101:D121 Preferred Package.
        $packages = collect($ins['by_package'])->pluck('total', 'label');
        $this->assertSame([253, 181, 142, 10, 1], [$packages['Rp138.000'], $packages['Rp150.000'], $packages['Rp110.000'], $packages['Gratis'], $packages['Rp5.500.000']]);

        // B169:D176 OMZET + growth.
        $this->assertSame([1 => 15956000.0, 19594000.0, 12683000.0, 22181000.0, 30683000.0, 17450000.0], $ins['omset_per_month']);
        $this->assertEqualsWithDelta(0.74887644878971849, $ins['omset_growth_per_month']['April - Maret'], 0.0000001);

        // B224:L232 KPI deactivation.
        $this->assertSame([444, 26928400.0, 58, 74, 'Whusnet', 258], [
            $dea['total'], $dea['revenue_loss'], $dea['reactivation'], $dea['average'], $dea['top_branch'], $dea['dismantle'],
        ]);

        // B264:D271 per bulan, B333:F344 kontribusi cabang, B375:N386 cabang × bulan.
        $this->assertSame([1 => 131, 58, 41, 89, 65, 60], $dea['per_month']);
        $this->assertEqualsWithDelta(1.1707317073170731, $dea['growth_per_month']['April - Maret'], 0.0000001);
        $this->assertEqualsWithDelta(0.20945945945945946, collect($dea['by_branch'])->firstWhere('label', 'Whusnet')['share'], 0.0000001);
        $this->assertSame([1 => 46, 8, 2, 14, 7, 6], $dea['branch_month']['Slahung']);

        // Grafik Deactivation by Reason (443 di Excel; 1 sisanya "Tanpa Alasan").
        $this->assertSame(263, $dea['by_reason']['Finansial / Pembayaran']);
        $this->assertSame(91, $dea['by_reason']['Tidak Aktif / Relokasi']);
        $this->assertSame(1, $dea['by_reason']['Tanpa Alasan']);

        // Equipment Status Monitoring 258 / 132 + Reactivation I352:K361.
        $this->assertSame(['retrieved' => 258, 'not_retrieved' => 132, 'waived' => 54], $dea['equipment']);
        $this->assertEqualsCanonicalizing(
            ['Whusnet' => 14, 'Sumberejo' => 8, 'Jetis' => 9, 'Siman' => 9, 'Slahung' => 7, 'Temon' => 1, 'Pacitan' => 10],
            $dea['reactivation_by_branch']->all(),
        );

        // B447:H457 Installation vs Deactivation.
        $whusnet = collect($dea['branch_net'])->firstWhere('label', 'Whusnet');
        $this->assertSame([163, 93], [$whusnet['install'], $whusnet['deactivation']]);
        $this->assertEqualsWithDelta((163 - 93) / 93, $whusnet['growth'], 0.0000001);
    }

    /**
     * Sheet bulanan Juli–September. Angka ditulis ulang dari Excel (bukan
     * dibaca dari seeder) supaya test benar-benar membandingkan.
     *
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function sheetBulanan(): array
    {
        return [
            'Report Monthly July 2026' => ['2026-07', [
                // B4 = 22.618.000, tapi tabel paket B31:D38 menjumlah 22.617.000 (selisih di Excel).
                'omset' => 22617000.0,
                'psb' => 165,
                'source' => ['CS' => 87, 'Sales Aan' => 38, 'Sales Dedy' => 40],
                'olt' => ['Pacitan' => 13, 'Jetis' => 23, 'Whusnet' => 28, 'Sumberejo' => 5, 'Ngreco' => 5, 'Caruban' => 20, 'Siman' => 40, 'Slahung' => 7, 'Temon' => 5, 'Pacitan Kota' => 19],
                'package' => ['Gratis' => 2, 'Rp110.000' => 38, 'Rp115.000' => 11, 'Rp120.000' => 3, 'Rp138.000' => 47, 'Rp150.000' => 42, 'Rp165.000' => 10, 'Rp198.000' => 12],
                'registration' => [183, 169, 14],
                'cancel' => ['Kompetitor/Pasang Provider Lain' => 2, 'Tidak Tercover' => 5, 'Biaya Tambahan' => 4, 'Faktor Eksternal' => 1, 'Instalasi Belum Siap' => 1, 'Paket UMKM' => 1],
                'deact' => [84, 11062200.0, 24, 60],
                'deact_olt' => ['Siman' => 14, 'Jetis' => 23, 'Pacitan' => 15, 'Sumberejo' => 2, 'Slahung' => 10, 'Caruban' => 3, 'Whusnet' => 14, 'Temon' => 3],
                'reason' => ['Kompetitor / Harga' => 8, 'Tidak Aktif / Relokasi' => 8, 'Finansial / Pembayaran' => 63, 'Faktor Eksternal' => 1, 'Kualitas Jaringan / Teknis' => 4],
                'reactivation' => [7, 820000.0],
                'reactivation_olt' => ['Sumberejo' => 3, 'Jetis' => 1, 'Pacitan' => 1, 'Siman' => 1, 'Whusnet' => 1],
                // B146/B147 berlabel terbalik (Upgrade 17, Downgrade 5); pie: Upgrade 5, Downgrade 17.
                'change' => [5, 17],
                'upgrade_olt' => ['Siman' => 3, 'Jetis' => 2],
                'downgrade_olt' => ['Pacitan' => 1, 'Siman' => 6, 'Jetis' => 7, 'Whusnet' => 3],
                'category' => ['Finansial' => 9, 'Mau Putus' => 2, 'Pemakaian Sedikit' => 6, 'Pemakaian Banyak' => 5],
                'adoption' => ['110K/12Mbps' => 1, '138K/35Mbps' => 3, '111K/25Mbps' => 10, '150K/45Mbps' => 5, '225K/300Mbps' => 1, '198K/100Mbps' => 1, '110K/25Mbps' => 1],
            ]],
            'Report August 2026' => ['2026-08', [
                'omset' => 21600500.0,
                'psb' => 166,
                'source' => ['CS' => 78, 'Sales Aan' => 43, 'Sales Dedy' => 45],
                'olt' => ['Pacitan' => 9, 'Jetis' => 12, 'Whusnet' => 23, 'Sumberejo' => 2, 'Ngreco' => 4, 'Caruban' => 12, 'Siman' => 34, 'Slahung' => 7, 'Sambit' => 2, 'Temon' => 4, 'Pacitan Kota' => 57],
                'package' => ['Gratis' => 1, 'Rp75.000' => 1, 'Rp110.000' => 71, 'Rp115.000' => 7, 'Rp120.000' => 3, 'Rp123.000' => 1, 'Rp138.000' => 42, 'Rp150.000' => 23, 'Rp165.000' => 8, 'Rp198.000' => 8, 'Rp277.500' => 1],
                'registration' => [184, 175, 9],
                'cancel' => ['Kompetitor/Pasang Provider Lain' => 2, 'Tidak Tercover' => 1, 'Biaya Tambahan' => 2, 'Faktor Eksternal' => 2, 'Instalasi Belum Siap' => 1, 'Tidak Merespon' => 1],
                'deact' => [77, 10305900.0, 38, 39],
                'deact_olt' => ['Siman' => 15, 'Jetis' => 13, 'Pacitan' => 6, 'Sumberejo' => 8, 'Slahung' => 9, 'Sambit' => 1, 'Whusnet' => 22, 'Temon' => 3],
                'reason' => ['Kompetitor / Harga' => 16, 'Tidak Aktif / Relokasi' => 15, 'Finansial / Pembayaran' => 44, 'Lain-lain' => 1, 'Faktor Eksternal' => 1],
                'reactivation' => [4, 535000.0],
                'reactivation_olt' => ['Whusnet' => 1, 'Jetis' => 1, 'Pacitan' => 2],
                'change' => [4, 24],
                'upgrade_olt' => ['Whusnet' => 1, 'Jetis' => 1, 'Siman' => 2],
                'downgrade_olt' => ['Sumberejo' => 2, 'Siman' => 3, 'Whusnet' => 7, 'Jetis' => 8, 'Caruban' => 2, 'Slahung' => 1, 'Ngreco' => 1],
                'category' => ['Finansial' => 14, 'Pemakaian Sedikit' => 7, 'Pemakaian Banyak' => 4, 'Mau Putus' => 2, 'Kompetitor' => 1],
                'adoption' => ['110K/25Mbps' => 9, '198K/100Mbps' => 1, '138K/35Mbps' => 6, '111K/25Mbps' => 6, '115K/10Mbps' => 1, '150K/45Mbps' => 3, '165K/70Mbps' => 2],
            ]],
            'Report September 2026' => ['2026-09', [
                // B4 = 17.388.000, tapi tabel paket B31:D39 menjumlah 17.498.000 (selisih di Excel).
                'omset' => 17498000.0,
                'psb' => 135,
                'source' => ['CS' => 76, 'Sales Aan' => 30, 'Sales Dedy' => 29],
                'olt' => ['Pacitan' => 11, 'Jetis' => 18, 'Whusnet' => 30, 'Sumberejo' => 5, 'Ngreco' => 6, 'Caruban' => 9, 'Siman' => 21, 'Slahung' => 4, 'Sambit' => 1, 'Pacitan Kota' => 30],
                'package' => ['Gratis' => 4, 'Rp63.000' => 1, 'Rp110.000' => 47, 'Rp115.000' => 4, 'Rp123.000' => 1, 'Rp138.000' => 38, 'Rp150.000' => 24, 'Rp165.000' => 10, 'Rp198.000' => 6],
                'registration' => [150, 135, 15],
                'cancel' => ['Pemasangan Lama' => 1, 'Kompetitor/Pasang Provider Lain' => 4, 'Tidak Tercover' => 2, 'Biaya Tambahan' => 1, 'Faktor Eksternal' => 7],
                'deact' => [94, 12623600.0, 53, 41],
                'deact_olt' => ['Siman' => 24, 'Jetis' => 12, 'Pacitan' => 7, 'Sumberejo' => 3, 'Slahung' => 5, 'Whusnet' => 42, 'Temon' => 1],
                'reason' => ['Kompetitor / Harga' => 39, 'Tidak Aktif / Relokasi' => 30, 'Faktor Eksternal' => 1, 'Finansial / Pembayaran' => 24],
                'reactivation' => [8, 1116000.0],
                'reactivation_olt' => ['Slahung' => 2, 'Whusnet' => 1, 'Pacitan' => 2, 'Jetis' => 2, 'Siman' => 1],
                'change' => [8, 22],
                'upgrade_olt' => ['Whusnet' => 2, 'Pacitan' => 2, 'Sumberejo' => 1, 'Jetis' => 1, 'Siman' => 2],
                'downgrade_olt' => ['Ngreco' => 1, 'Sawoo' => 1, 'Pacitan' => 2, 'Sumberejo' => 4, 'Slahung' => 1, 'Siman' => 4, 'Whusnet' => 4, 'Jetis' => 5],
                'category' => ['Finansial' => 8, 'Pemakaian Sedikit' => 12, 'Pemakaian Banyak' => 9, 'Kualitas Jaringan' => 1],
                'adoption' => ['110K/25Mbps' => 12, '138K/35Mbps' => 5, '120K/25Mbps' => 1, '111K/25Mbps' => 5, '150K/45Mbps' => 5, '138K/45Mbps' => 1, '198K/100Mbps' => 1],
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $e
     */
    #[Test]
    #[DataProvider('sheetBulanan')]
    public function sheet_bulanan_juli_sampai_september_sama_persis(string $period, array $e): void
    {
        $r = $this->report(['period' => $period]);

        $this->assertSame($e['omset'], $r['psb']['omset']);
        $this->assertSame($e['psb'], $r['psb']['total']);
        $this->assertEqualsCanonicalizing($e['source'], $r['psb']['by_source']->all());
        $this->assertEqualsCanonicalizing($e['olt'], $r['psb']['by_olt']->all());
        $this->assertSame($e['package'], $r['psb']['by_package']->pluck('total', 'label')->all());

        $this->assertSame($e['registration'], [$r['registration']['total'], $r['registration']['completed'], $r['registration']['cancelled']]);
        $this->assertEqualsCanonicalizing($e['cancel'], $r['failed']['by_cancel_category']->filter()->all());

        $this->assertSame($e['deact'], [$r['deactivation']['total'], $r['deactivation']['revenue_loss'], $r['dismantling']['retrieved'], $r['dismantling']['not_retrieved']]);
        $this->assertEqualsCanonicalizing($e['deact_olt'], $r['deactivation']['by_olt']->all());
        $this->assertEqualsCanonicalizing($e['reason'], $r['deactivation']['by_reason']->all());
        $this->assertSame($e['reactivation'], [$r['reactivation']['total'], $r['reactivation']['recovered_revenue']]);
        $this->assertEqualsCanonicalizing($e['reactivation_olt'], $r['reactivation']['by_olt']->all());

        $pc = $r['package_change'];
        $this->assertSame($e['change'], [$pc['upgrade'], $pc['downgrade']]);
        $this->assertEqualsCanonicalizing($e['upgrade_olt'], $pc['upgrade_by_olt']->all());
        $this->assertEqualsCanonicalizing($e['downgrade_olt'], $pc['downgrade_by_olt']->all());
        $this->assertEqualsCanonicalizing($e['category'], $pc['by_category']->filter()->all());
        $this->assertEqualsCanonicalizing($e['adoption'], $pc['adoption']->all());
    }

    #[Test]
    public function seeder_idempoten(): void
    {
        $count = Customer::query()->where('customer_code', 'like', 'CSX-%')->count();

        $this->seed(CsReportExcelSeeder::class);

        $this->assertSame($count, Customer::query()->where('customer_code', 'like', 'CSX-%')->count());
        $this->assertSame(121, $this->report(['period' => '2026-10'])['psb']['total']);
    }
}
