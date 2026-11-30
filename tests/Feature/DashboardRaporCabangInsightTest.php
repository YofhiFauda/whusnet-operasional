<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Services\DashboardBranchInsightService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsCashLedgerScenario;
use Tests\TestCase;

/**
 * Rapor & Insight Cabang di Dashboard Utama
 * (docs/plan/analisa-dashboard-insight-cabang.md): owner harus bisa melihat
 * cabang mana yang lemah, di metrik apa, dan apa yang berubah tajam dibanding
 * periode lalu — tanpa membuka cabang di luar scope user.
 */
class DashboardRaporCabangInsightTest extends TestCase
{
    use BuildsCashLedgerScenario;
    use RefreshDatabase;

    private Pop $popKuat;

    private Pop $popLemah;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->bootCashLedgerScenario('RPA');
        $this->popKuat = $this->pop;
        $this->popLemah = $this->createPop('RPB');
    }

    #[Test]
    public function cabang_dengan_penagihan_buruk_tampil_paling_atas_beserta_kelemahannya(): void
    {
        $this->tagihanDibayar($this->popKuat, 'RPA-1', '2026-06', 100000, 100000);
        $this->tagihanDibayar($this->popLemah, 'RPB-1', '2026-06', 100000, 50000);

        $insight = $this->insightUntuk($this->owner());

        $kuat = $this->baris($insight, 'POP RPA');
        $lemah = $this->baris($insight, 'POP RPB');

        $this->assertSame(100.0, $kuat['cells']['collection_rate']['value']);
        $this->assertSame('good', $kuat['cells']['collection_rate']['status']);
        $this->assertSame(50.0, $lemah['cells']['collection_rate']['value']);
        $this->assertSame('danger', $lemah['cells']['collection_rate']['status']);
        $this->assertStringContainsString('Tertagih', implode(' ', $lemah['weaknesses']));
        $this->assertLessThan($kuat['score'], $lemah['score']);

        // Urut dari skor terendah — cabang lemah wajib kelihatan duluan.
        $urutan = array_column($insight['branches'], 'name');
        $this->assertLessThan(array_search('POP RPA', $urutan), array_search('POP RPB', $urutan));

        // Total jaringan = jumlah mentah, bukan rata-rata rasio cabang.
        $this->assertSame(75.0, $insight['network']['cells']['collection_rate']['value']);
    }

    #[Test]
    public function penagihan_yang_anjlok_dibanding_bulan_lalu_jadi_anomali(): void
    {
        $this->tagihanDibayar($this->popLemah, 'RPB-MEI', '2026-05', 100000, 100000);
        $this->tagihanDibayar($this->popLemah, 'RPB-JUN', '2026-06', 100000, 40000);

        $insight = $this->insightUntuk($this->owner());

        $anomali = collect($insight['anomalies'])
            ->first(fn ($a) => $a['branch'] === 'POP RPB' && $a['title'] === 'Penagihan anjlok');

        $this->assertNotNull($anomali);
        $this->assertSame('danger', $anomali['severity']);
        $this->assertSame(100.0, $this->baris($insight, 'POP RPB')['cells']['collection_rate']['previous']);
        $this->assertSame('2026-05', $insight['previous_label']);
    }

    #[Test]
    public function user_ber_scope_satu_cabang_tidak_melihat_rapor_cabang_lain(): void
    {
        $this->tagihanDibayar($this->popKuat, 'RPA-1', '2026-06', 100000, 100000);
        $this->tagihanDibayar($this->popLemah, 'RPB-1', '2026-06', 100000, 50000);

        // $this->admin = pop_admin ber-scope SELECTED_POP ke POP RPA saja.
        $insight = $this->insightUntuk($this->admin);

        $this->assertSame(['POP RPA'], array_column($insight['branches'], 'name'));
        $this->assertSame(100.0, $insight['network']['cells']['collection_rate']['value']);
    }

    #[Test]
    public function metrik_gangguan_dan_lapangan_hilang_untuk_user_tanpa_izin_datanya(): void
    {
        $this->tagihanDibayar($this->popKuat, 'RPA-1', '2026-06', 100000, 100000);

        // Controller meneruskan tickets.history.view & task.view.all sebagai
        // flag; di sini flag-nya dimatikan langsung (gak ada role seeder yang
        // punya dashboard.view tanpa dua izin itu).
        $this->actingAs($this->owner());
        $metrics = app(DashboardBranchInsightService::class)
            ->build(Pop::forUser()->get(), '2026-06', '2026-06', false, false)['metrics'];
        $this->assertArrayNotHasKey('tickets_per_100', $metrics);
        $this->assertArrayNotHasKey('sla_rate', $metrics);
        $this->assertArrayNotHasKey('psb_lead_days', $metrics);
        $this->assertArrayHasKey('collection_rate', $metrics);

        $ownerMetrics = $this->insightUntuk($this->owner())['metrics'];
        $this->assertArrayHasKey('tickets_per_100', $ownerMetrics);
        $this->assertArrayHasKey('psb_lead_days', $ownerMetrics);
    }

    #[Test]
    public function mini_pop_digabung_ke_cabang_induknya(): void
    {
        $miniPop = Pop::create([
            'code' => 'POP-RPA-M1',
            'pop_code' => 'RPAM1',
            'name' => 'Mini RPA',
            'type' => 'mini_pop',
            'parent_id' => $this->popKuat->id,
            'status' => 'active',
        ]);

        $this->tagihanDibayar($this->popKuat, 'RPA-1', '2026-06', 100000, 100000);
        $this->tagihanDibayar($miniPop, 'RPA-M1', '2026-06', 100000, 0);

        $insight = $this->insightUntuk($this->owner());

        $this->assertNotContains('Mini RPA', array_column($insight['branches'], 'name'));
        $this->assertSame(50.0, $this->baris($insight, 'POP RPA')['cells']['collection_rate']['value']);
    }

    #[Test]
    public function halaman_dashboard_merender_rapor_dan_ambang_penilaian(): void
    {
        $this->tagihanDibayar($this->popLemah, 'RPB-1', '2026-06', 100000, 50000);

        $this->actingAs($this->owner())
            ->get(route('dashboard', ['period_from' => '2026-06', 'period_to' => '2026-06']))
            ->assertOk()
            ->assertSee('Rapor Cabang')
            ->assertSee('Ringkasan Temuan')
            ->assertSee('Anomali Terdeteksi')
            ->assertSee('Cara membaca')
            ->assertSee('POP RPB');
    }

    /**
     * @return array<string, mixed>
     */
    private function insightUntuk($user): array
    {
        return $this->actingAs($user)
            ->get(route('dashboard', ['period_from' => '2026-06', 'period_to' => '2026-06']))
            ->assertOk()
            ->viewData('stats')['branch_insight'];
    }

    /**
     * @param  array<string, mixed>  $insight
     * @return array<string, mixed>
     */
    private function baris(array $insight, string $nama): array
    {
        $row = collect($insight['branches'])->firstWhere('name', $nama);
        $this->assertNotNull($row, "Baris {$nama} tidak ada di rapor.");

        return $row;
    }

    private function tagihanDibayar(Pop $pop, string $code, string $period, float $total, float $paid): Invoice
    {
        $invoice = $this->createInvoice($pop, $code, $total);
        $invoice->update(['billing_period' => $period]);

        if ($paid > 0) {
            Payment::create([
                'payment_number' => 'PAY-'.$code,
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'pop_id' => $pop->id,
                'payment_date' => $period.'-10',
                'payment_method' => 'cash',
                'amount' => $paid,
                'received_by' => $this->admin->id,
                'payment_status' => PaymentStatus::VALID->value,
            ]);
        }

        return $invoice;
    }
}
