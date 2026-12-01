<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\CustomerStatusLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Ticket;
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
     * Gejala: tanggal 2 Juni, tagihan Juni baru terbit & belum dibayar,
     * dibandingkan Mei yang sudah penuh sebulan → tiap awal bulan semua cabang
     * ditandai "Penagihan anjlok". Pembanding wajib dipotong ke hari yang sama.
     */
    #[Test]
    public function bulan_berjalan_dibanding_hari_yang_sama_bulan_lalu_bukan_bulan_penuh(): void
    {
        $this->travelTo('2026-06-02 10:00:00');

        $this->tagihanDibayar($this->popLemah, 'RPB-MEI', '2026-05', 100000, 100000, '2026-05-25');
        $this->tagihanDibayar($this->popLemah, 'RPB-JUN', '2026-06', 100000, 0);

        $insight = $this->insightUntuk($this->owner());
        $tertagih = $this->baris($insight, 'POP RPB')['cells']['collection_rate'];

        $this->assertSame(0.0, $tertagih['value']);
        $this->assertSame(0.0, $tertagih['previous'], 'Mei harus dihitung s/d 2 Mei, bukan s/d akhir Mei.');
        $this->assertFalse(
            collect($insight['anomalies'])->contains('title', 'Penagihan anjlok'),
            'Bulan yang baru berjalan 2 hari tidak boleh dicap anjlok.'
        );
    }

    /**
     * Gejala (dev DB 2026-12-01): tanggal 1, tagihan baru terbit → Tertagih
     * 0% "merah" di SEMUA cabang. Ambang 90% cuma bermakna untuk periode
     * yang sudah tutup; periode berjalan dinilai lewat delta & anomali saja.
     */
    #[Test]
    public function tertagih_periode_berjalan_tidak_dinilai_dengan_ambang_bulan_penuh(): void
    {
        $this->travelTo('2026-06-02 10:00:00');
        $this->tagihanDibayar($this->popLemah, 'RPB-JUN', '2026-06', 100000, 0);

        $cell = $this->baris($this->insightUntuk($this->owner()), 'POP RPB')['cells']['collection_rate'];

        $this->assertSame(0.0, $cell['value']);
        $this->assertNull($cell['status']);
    }

    /**
     * Gejala (dev DB 2026-12-01): churn 1.145%/bln — 1 hari data dibagi
     * "0,03 bulan" lalu diproyeksikan sebulan. Rasio per bulan tidak boleh
     * mengekstrapolasi periode yang baru berjalan.
     */
    #[Test]
    public function churn_bulan_berjalan_tidak_diekstrapolasi(): void
    {
        $this->travelTo('2026-06-02 10:00:00');
        $pelanggan = $this->pelangganAktif($this->popKuat, 20);
        $pelanggan[0]->forceFill(['status' => 'terminated', 'terminated_at' => '2026-06-02 08:00:00'])->saveQuietly();

        $churn = $this->baris($this->insightUntuk($this->owner()), 'POP RPA')['cells']['churn_rate'];

        // 1 putus ÷ 19 aktif = 5,26% — bukan dikali ~15 karena baru 2 hari.
        $this->assertSame(5.26, $churn['value']);
    }

    /**
     * Gejala: cabang yang belum pakai Ticketing/Task dapat skor tinggi karena
     * "0 tiket" & "0 antrean" dinilai hijau. Tidak ada data ≠ prestasi.
     */
    #[Test]
    public function cabang_tanpa_data_tiket_task_dan_riwayat_status_tidak_dinilai_di_metrik_itu(): void
    {
        $this->tagihanDibayar($this->popKuat, 'RPA-1', '2026-06', 100000, 100000);

        $cells = $this->baris($this->insightUntuk($this->owner()), 'POP RPA')['cells'];

        foreach (['tickets_per_100', 'sla_rate', 'psb_lead_days', 'overdue_queue', 'net_growth'] as $key) {
            $this->assertNull($cells[$key]['value'], "{$key} harus kosong, bukan nol.");
            $this->assertNull($cells[$key]['status'], "{$key} tidak boleh ikut dinilai.");
        }
    }

    /**
     * Gejala: pembayaran tunggakan Mei yang masuk bulan Juni ikut dihitung
     * sebagai "tertagih Juni" → cabang tampak 100% padahal tagihan Juni belum
     * dibayar sepeser pun.
     */
    #[Test]
    public function pembayaran_tunggakan_tidak_menggelembungkan_tertagih_periode(): void
    {
        $this->tagihanDibayar($this->popLemah, 'RPB-MEI', '2026-05', 100000, 100000, '2026-06-10');
        $this->tagihanDibayar($this->popLemah, 'RPB-JUN', '2026-06', 100000, 0);

        $tertagih = $this->baris($this->insightUntuk($this->owner()), 'POP RPB')['cells']['collection_rate'];

        $this->assertSame(0.0, $tertagih['value']);
    }

    /**
     * Gejala: +1 pelanggan dinilai sama di cabang 20 pelanggan dan cabang
     * 1.500 pelanggan. Tumbuh bersih wajib relatif ke pelanggan aktif.
     */
    #[Test]
    public function tumbuh_bersih_dihitung_persen_dari_pelanggan_aktif(): void
    {
        $pelanggan = $this->pelangganAktif($this->popKuat, 20);
        $log = CustomerStatusLog::create([
            'customer_id' => $pelanggan[0]->id,
            'from_status' => 'verification_admin',
            'to_status' => 'active',
            'changed_by' => $this->admin->id,
        ]);
        $log->forceFill(['created_at' => '2026-06-15 09:00:00'])->save();

        $growth = $this->baris($this->insightUntuk($this->owner()), 'POP RPA')['cells']['net_growth'];

        $this->assertSame(5.0, $growth['value']);
    }

    #[Test]
    public function tiket_batal_tidak_dihitung_sebagai_gangguan(): void
    {
        $pelanggan = $this->pelangganAktif($this->popKuat, 20);
        foreach (['open' => 'RPA-T1', 'cancelled' => 'RPA-T2'] as $status => $nomor) {
            $tiket = Ticket::create([
                'ticket_number' => $nomor,
                'type' => TaskType::MAINTENANCE->value,
                'customer_id' => $pelanggan[0]->id,
                'pop_id' => $this->popKuat->id,
                'detail_keluhan' => 'Keluhan '.$nomor,
                'priority' => 'High',
                'handler' => 'helpdesk',
                'status' => $status,
                'created_by' => $this->admin->id,
            ]);
            $tiket->forceFill(['created_at' => '2026-06-05 08:00:00'])->save();
        }

        $row = $this->baris($this->insightUntuk($this->owner()), 'POP RPA');

        $this->assertSame(1, $row['tickets']);
        $this->assertSame(5.0, $row['cells']['tickets_per_100']['value']);
    }

    /**
     * Satu panah "vs bulan lalu" tidak membedakan cabang yang turun pelan 3
     * bulan berturut-turut dari yang sekali jelek lalu pulih. Tren wajib
     * memuat 6 bulan TUTUP per cabang; bulan berjalan dikeluarkan (tanggal 15
     * Tertagih masih setengah jalan → garis tampak anjlok palsu).
     */
    #[Test]
    public function tren_tertagih_enam_bulan_tutup_per_cabang_tanpa_bulan_berjalan(): void
    {
        $this->travelTo('2026-07-15 10:00:00');
        $this->tagihanDibayar($this->popLemah, 'RPB-APR', '2026-04', 100000, 100000);
        $this->tagihanDibayar($this->popLemah, 'RPB-MEI', '2026-05', 100000, 80000);
        $this->tagihanDibayar($this->popLemah, 'RPB-JUN', '2026-06', 100000, 60000);
        // Dibayar Juli = telat → tidak menaikkan Tertagih Juni.
        $this->tagihanDibayar($this->popLemah, 'RPB-JUN-TELAT', '2026-06', 100000, 100000, '2026-07-03');
        $this->tagihanDibayar($this->popLemah, 'RPB-JUL', '2026-07', 100000, 0);

        $trend = $this->actingAs($this->owner())
            ->get(route('dashboard', ['period_from' => '2026-07', 'period_to' => '2026-07']))
            ->assertOk()
            ->viewData('stats')['branch_insight']['trend'];

        $this->assertSame(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'], $trend['months']);

        $rpb = collect($trend['branches'])->firstWhere('name', 'POP RPB');
        $this->assertNotNull($rpb);
        $this->assertSame([null, null, null, 100.0, 80.0, 30.0], $rpb['collection_rate']);
    }

    /**
     * Penyebut churn bulan lalu ≠ pelanggan aktif HARI INI: yang putus
     * sesudahnya dulu masih aktif. Tanpa koreksi ini churn bulan lama
     * terlihat lebih tinggi dari kenyataan pada cabang yang sedang menyusut.
     */
    #[Test]
    public function tren_churn_memakai_pelanggan_yang_masih_aktif_di_bulan_itu(): void
    {
        $this->travelTo('2026-07-15 10:00:00');
        $pelanggan = $this->pelangganAktif($this->popKuat, 20);
        $pelanggan[0]->forceFill(['status' => 'terminated', 'terminated_at' => '2026-05-10 00:00:00'])->saveQuietly();
        $pelanggan[1]->forceFill(['status' => 'terminated', 'terminated_at' => '2026-07-02 00:00:00'])->saveQuietly();

        $trend = $this->actingAs($this->owner())
            ->get(route('dashboard', ['period_from' => '2026-07', 'period_to' => '2026-07']))
            ->viewData('stats')['branch_insight']['trend'];

        $rpa = collect($trend['branches'])->firstWhere('name', 'POP RPA');
        // Mei: 1 putus ÷ (18 aktif sekarang + 1 putus Mei + 1 putus Juli) = 5%.
        $this->assertSame(5.0, $rpa['churn_rate'][4]);
        $this->assertSame(0.0, $rpa['churn_rate'][5]);
    }

    #[Test]
    public function tren_cabang_lain_tidak_bocor_ke_user_ber_scope_satu_cabang(): void
    {
        $this->tagihanDibayar($this->popKuat, 'RPA-1', '2026-06', 100000, 100000);
        $this->tagihanDibayar($this->popLemah, 'RPB-1', '2026-06', 100000, 50000);

        $trend = $this->insightUntuk($this->admin)['trend'];

        $this->assertSame(['POP RPA'], array_column($trend['branches'], 'name'));
    }

    #[Test]
    public function halaman_dashboard_merender_chart_tren_cabang(): void
    {
        $this->tagihanDibayar($this->popLemah, 'RPB-1', '2026-06', 100000, 50000);

        $this->actingAs($this->owner())
            ->get(route('dashboard', ['period_from' => '2026-06', 'period_to' => '2026-06']))
            ->assertOk()
            ->assertSee('Tren 6 Bulan per Cabang')
            ->assertSee('data-branch-trend', false)
            ->assertSee('id="data-branch-trend"', false);
    }

    /**
     * @return list<Customer>
     */
    private function pelangganAktif(Pop $pop, int $jumlah): array
    {
        $hasil = [];
        for ($i = 1; $i <= $jumlah; $i++) {
            $hasil[] = Customer::create([
                'full_name' => "Pelanggan {$pop->pop_code} {$i}",
                'customer_code' => sprintf('C-%s-%06d', $pop->pop_code, $i),
                'primary_phone' => '0812000'.str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                'gender' => 'Laki-laki',
                'pop_id' => $pop->id,
                'status' => 'active',
                'data_completeness_status' => 'siap_billing',
                'registration_date' => '2020-01-01',
            ]);
        }

        return $hasil;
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

    private function tagihanDibayar(Pop $pop, string $code, string $period, float $total, float $paid, ?string $paidOn = null): Invoice
    {
        $invoice = $this->createInvoice($pop, $code, $total);
        $invoice->update(['billing_period' => $period]);

        if ($paid > 0) {
            Payment::create([
                'payment_number' => 'PAY-'.$code,
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'pop_id' => $pop->id,
                'payment_date' => $paidOn ?? $period.'-10',
                'payment_method' => 'cash',
                'amount' => $paid,
                'received_by' => $this->admin->id,
                'payment_status' => PaymentStatus::VALID->value,
            ]);
        }

        return $invoice;
    }
}
