<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerStatusLog;
use App\Models\Pop;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsCashLedgerScenario;
use Tests\TestCase;

/**
 * Pertumbuhan Pelanggan per Bulan di Dashboard Utama: owner harus bisa
 * melihat tren aktif baru vs putus 6 bulan terakhir, dan region mana
 * penyumbang terbanyak pada periode filter — tanpa membuka cabang di luar
 * scope user.
 */
class DashboardCustomerGrowthTrendTest extends TestCase
{
    use BuildsCashLedgerScenario;
    use RefreshDatabase;

    private Pop $popA;

    private Pop $popB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->bootCashLedgerScenario('CGA');
        $this->popA = $this->pop;
        $this->popB = $this->createPop('CGB');
    }

    #[Test]
    public function tren_enam_bulan_menghitung_aktif_baru_dan_putus_di_bulan_yang_tepat(): void
    {
        $this->travelTo('2026-06-15 10:00:00');

        $this->aktifkanDenganLog($this->buatPelanggan($this->popA, 'CGA-1'), '2026-04-10 08:00:00');
        $this->aktifkanDenganLog($this->buatPelanggan($this->popA, 'CGA-2'), '2026-06-05 08:00:00');

        $putus = $this->buatPelanggan($this->popA, 'CGA-3');
        $putus->forceFill(['status' => 'terminated', 'terminated_at' => '2026-05-20 08:00:00'])->saveQuietly();

        $trend = $this->trenUntuk($this->owner());

        $this->assertSame(
            ['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'],
            array_map(fn ($l) => Carbon::parse($l)->format('Y-m'), $this->toYm($trend['labels']))
        );
        $this->assertSame(1, $trend['new_active'][3], 'April (indeks 3) harus 1 aktif baru.');
        $this->assertSame(1, $trend['new_active'][5], 'Juni (indeks 5) harus 1 aktif baru.');
        $this->assertSame(1, $trend['terminated'][4], 'Mei (indeks 4) harus 1 putus.');
        $this->assertSame(0, $trend['terminated'][3]);
    }

    #[Test]
    public function cabang_penyumbang_terbanyak_diurutkan_dari_terbesar_pada_periode_filter(): void
    {
        $this->travelTo('2026-06-15 10:00:00');

        $this->aktifkanDenganLog($this->buatPelanggan($this->popA, 'CGA-1'), '2026-06-02 08:00:00');
        $this->aktifkanDenganLog($this->buatPelanggan($this->popA, 'CGA-2'), '2026-06-03 08:00:00');
        $this->aktifkanDenganLog($this->buatPelanggan($this->popB, 'CGB-1'), '2026-06-04 08:00:00');

        $putusA = $this->buatPelanggan($this->popA, 'CGA-3');
        $putusA->forceFill(['status' => 'terminated', 'terminated_at' => '2026-06-06 08:00:00'])->saveQuietly();
        $putusB1 = $this->buatPelanggan($this->popB, 'CGB-2');
        $putusB1->forceFill(['status' => 'terminated', 'terminated_at' => '2026-06-07 08:00:00'])->saveQuietly();
        $putusB2 = $this->buatPelanggan($this->popB, 'CGB-3');
        $putusB2->forceFill(['status' => 'terminated', 'terminated_at' => '2026-06-08 08:00:00'])->saveQuietly();

        $top = $this->actingAs($this->owner())
            ->get(route('dashboard', ['period_from' => '2026-06', 'period_to' => '2026-06']))
            ->assertOk()
            ->viewData('stats')['top_growth_branches'];

        $this->assertSame('Region CGA', $top['new_active'][0]['name']);
        $this->assertSame(2, $top['new_active'][0]['total']);
        $this->assertSame('Region CGB', $top['new_active'][1]['name']);
        $this->assertSame(1, $top['new_active'][1]['total']);

        $this->assertSame('Region CGB', $top['terminated'][0]['name']);
        $this->assertSame(2, $top['terminated'][0]['total']);
        $this->assertSame('Region CGA', $top['terminated'][1]['name']);
        $this->assertSame(1, $top['terminated'][1]['total']);
    }

    #[Test]
    public function user_ber_scope_satu_cabang_tidak_melihat_cabang_lain_di_penyumbang_terbanyak(): void
    {
        $this->aktifkanDenganLog($this->buatPelanggan($this->popA, 'CGA-1'), '2026-06-02 08:00:00');
        $this->aktifkanDenganLog($this->buatPelanggan($this->popB, 'CGB-1'), '2026-06-03 08:00:00');

        // $this->admin = pop_admin ber-scope SELECTED_POP ke popA saja.
        $top = $this->actingAs($this->admin)
            ->get(route('dashboard', ['period_from' => '2026-06', 'period_to' => '2026-06']))
            ->assertOk()
            ->viewData('stats')['top_growth_branches'];

        $this->assertSame(['Region CGA'], array_column($top['new_active'], 'name'));
    }

    #[Test]
    public function halaman_dashboard_merender_panel_pertumbuhan_pelanggan(): void
    {
        $this->aktifkanDenganLog($this->buatPelanggan($this->popA, 'CGA-1'), '2026-06-02 08:00:00');

        $this->actingAs($this->owner())
            ->get(route('dashboard', ['period_from' => '2026-06', 'period_to' => '2026-06']))
            ->assertOk()
            ->assertSee('Pertumbuhan Pelanggan per Bulan')
            ->assertSee('Region Penyumbang Terbanyak')
            ->assertSee('id="chart-customer-growth-trend"', false);
    }

    private function buatPelanggan(Pop $pop, string $code): Customer
    {
        return Customer::create([
            'full_name' => 'Pelanggan '.$code,
            'customer_code' => 'C-'.$code,
            'primary_phone' => '0812'.substr(md5($code), 0, 8),
            'gender' => 'Laki-laki',
            'pop_id' => $pop->id,
            'status' => 'verification_admin',
            'data_completeness_status' => 'siap_billing',
            'registration_date' => '2020-01-01',
        ]);
    }

    private function aktifkanDenganLog(Customer $customer, string $createdAt): void
    {
        $customer->forceFill(['status' => 'active'])->saveQuietly();

        $log = CustomerStatusLog::create([
            'customer_id' => $customer->id,
            'from_status' => 'verification_admin',
            'to_status' => 'active',
            'changed_by' => $this->admin->id,
        ]);
        $log->forceFill(['created_at' => $createdAt])->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function trenUntuk($user): array
    {
        return $this->actingAs($user)
            ->get(route('dashboard', ['period_from' => '2026-06', 'period_to' => '2026-06']))
            ->assertOk()
            ->viewData('stats')['customer_growth_trend'];
    }

    /**
     * Label tren berformat "M Y" lokal (mis. "Jun 2026") — dibalik ke
     * "Y-m" biar bisa dibandingkan tanpa tergantung locale bulan.
     *
     * @param  array<int, string>  $labels
     * @return array<int, string>
     */
    private function toYm(array $labels): array
    {
        $map = [
            'Jan' => '01', 'Feb' => '02', 'Mar' => '03', 'Apr' => '04', 'Mei' => '05', 'Jun' => '06',
            'Jul' => '07', 'Agu' => '08', 'Sep' => '09', 'Okt' => '10', 'Nov' => '11', 'Des' => '12',
        ];

        return array_map(function ($label) use ($map) {
            [$bulan, $tahun] = explode(' ', $label);

            return $tahun.'-'.($map[$bulan] ?? '01').'-01';
        }, $labels);
    }
}
