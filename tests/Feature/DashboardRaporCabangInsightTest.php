<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\CustomerService;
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
 * Rapor & Insight Region di Dashboard Utama
 * (docs/plan/analisa-dashboard-insight-cabang.md): owner harus bisa melihat
 * region mana yang lemah, di metrik apa, dan apa yang berubah tajam dibanding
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

        $kuat = $this->baris($insight, 'Region RPA');
        $lemah = $this->baris($insight, 'Region RPB');

        $this->assertSame(100.0, $kuat['cells']['collection_rate']['value']);
        $this->assertSame('good', $kuat['cells']['collection_rate']['status']);
        $this->assertSame(50.0, $lemah['cells']['collection_rate']['value']);
        $this->assertSame('danger', $lemah['cells']['collection_rate']['status']);
        $this->assertStringContainsString('Tertagih', implode(' ', $lemah['weaknesses']));
        $this->assertLessThan($kuat['score'], $lemah['score']);

        // Urut dari skor terendah — region lemah wajib kelihatan duluan.
        $urutan = array_column($insight['branches'], 'name');
        $this->assertLessThan(array_search('Region RPA', $urutan), array_search('Region RPB', $urutan));

        // Total jaringan = jumlah mentah, bukan rata-rata rasio region.
        $this->assertSame(75.0, $insight['network']['cells']['collection_rate']['value']);
    }

    #[Test]
    public function previous_label_menampilkan_periode_pembanding(): void
    {
        $this->tagihanDibayar($this->popLemah, 'RPB-MEI', '2026-05', 100000, 100000);
        $this->tagihanDibayar($this->popLemah, 'RPB-JUN', '2026-06', 100000, 40000);

        $insight = $this->insightUntuk($this->owner());

        $this->assertSame(100.0, $this->baris($insight, 'Region RPB')['cells']['collection_rate']['previous']);
        $this->assertSame('2026-05', $insight['previous_label']);
    }

    #[Test]
    public function user_ber_scope_satu_cabang_tidak_melihat_rapor_cabang_lain(): void
    {
        $this->tagihanDibayar($this->popKuat, 'RPA-1', '2026-06', 100000, 100000);
        $this->tagihanDibayar($this->popLemah, 'RPB-1', '2026-06', 100000, 50000);

        // $this->admin = pop_admin ber-scope SELECTED_POP ke Region RPA saja.
        $insight = $this->insightUntuk($this->admin);

        $this->assertSame(['Region RPA'], array_column($insight['branches'], 'name'));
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
        $this->assertSame(50.0, $this->baris($insight, 'Region RPA')['cells']['collection_rate']['value']);
    }

    #[Test]
    public function halaman_dashboard_merender_rapor_dan_ambang_penilaian(): void
    {
        $this->tagihanDibayar($this->popLemah, 'RPB-1', '2026-06', 100000, 50000);

        $this->actingAs($this->owner())
            ->get(route('dashboard', ['period_from' => '2026-06', 'period_to' => '2026-06']))
            ->assertOk()
            ->assertSee('Rapor Region')
            ->assertSee('Cara membaca')
            ->assertSee('Region RPB');
    }

    /**
     * Gejala: tanggal 2 Juni, tagihan Juni baru terbit & belum dibayar,
     * dibandingkan Mei yang sudah penuh sebulan → tiap awal bulan semua region
     * ditandai "Penagihan anjlok". Pembanding wajib dipotong ke hari yang sama.
     */
    #[Test]
    public function bulan_berjalan_dibanding_hari_yang_sama_bulan_lalu_bukan_bulan_penuh(): void
    {
        $this->travelTo('2026-06-02 10:00:00');

        $this->tagihanDibayar($this->popLemah, 'RPB-MEI', '2026-05', 100000, 100000, '2026-05-25');
        $this->tagihanDibayar($this->popLemah, 'RPB-JUN', '2026-06', 100000, 0);

        $insight = $this->insightUntuk($this->owner());
        $tertagih = $this->baris($insight, 'Region RPB')['cells']['collection_rate'];

        $this->assertSame(0.0, $tertagih['value']);
        $this->assertSame(0.0, $tertagih['previous'], 'Mei harus dihitung s/d 2 Mei, bukan s/d akhir Mei.');
    }

    /**
     * Gejala (dev DB 2026-12-01): tanggal 1, tagihan baru terbit → Tertagih
     * 0% "merah" di SEMUA region. Ambang 90% cuma bermakna untuk periode
     * yang sudah tutup; periode berjalan dinilai lewat delta & anomali saja.
     */
    #[Test]
    public function tertagih_periode_berjalan_tidak_dinilai_dengan_ambang_bulan_penuh(): void
    {
        $this->travelTo('2026-06-02 10:00:00');
        $this->tagihanDibayar($this->popLemah, 'RPB-JUN', '2026-06', 100000, 0);

        $cell = $this->baris($this->insightUntuk($this->owner()), 'Region RPB')['cells']['collection_rate'];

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

        $churn = $this->baris($this->insightUntuk($this->owner()), 'Region RPA')['cells']['churn_rate'];

        // 1 putus ÷ 19 aktif = 5,26% — bukan dikali ~15 karena baru 2 hari.
        $this->assertSame(5.26, $churn['value']);
    }

    /**
     * Gejala: region yang belum pakai Ticketing/Task dapat skor tinggi karena
     * "0 tiket" & "0 antrean" dinilai hijau. Tidak ada data ≠ prestasi.
     */
    #[Test]
    public function cabang_tanpa_data_tiket_task_dan_riwayat_status_tidak_dinilai_di_metrik_itu(): void
    {
        $this->tagihanDibayar($this->popKuat, 'RPA-1', '2026-06', 100000, 100000);

        $cells = $this->baris($this->insightUntuk($this->owner()), 'Region RPA')['cells'];

        foreach (['tickets_per_100', 'sla_rate', 'psb_lead_days', 'overdue_queue', 'net_growth'] as $key) {
            $this->assertNull($cells[$key]['value'], "{$key} harus kosong, bukan nol.");
            $this->assertNull($cells[$key]['status'], "{$key} tidak boleh ikut dinilai.");
        }
    }

    /**
     * Gejala: pembayaran tunggakan Mei yang masuk bulan Juni ikut dihitung
     * sebagai "tertagih Juni" → region tampak 100% padahal tagihan Juni belum
     * dibayar sepeser pun.
     */
    #[Test]
    public function pembayaran_tunggakan_tidak_menggelembungkan_tertagih_periode(): void
    {
        $this->tagihanDibayar($this->popLemah, 'RPB-MEI', '2026-05', 100000, 100000, '2026-06-10');
        $this->tagihanDibayar($this->popLemah, 'RPB-JUN', '2026-06', 100000, 0);

        $tertagih = $this->baris($this->insightUntuk($this->owner()), 'Region RPB')['cells']['collection_rate'];

        $this->assertSame(0.0, $tertagih['value']);
    }

    /**
     * Gejala: +1 pelanggan dinilai sama di region 20 pelanggan dan region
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

        $growth = $this->baris($this->insightUntuk($this->owner()), 'Region RPA')['cells']['net_growth'];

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

        $row = $this->baris($this->insightUntuk($this->owner()), 'Region RPA');

        $this->assertSame(1, $row['tickets']);
        $this->assertSame(5.0, $row['cells']['tickets_per_100']['value']);
    }

    /**
     * Satu panah "vs bulan lalu" tidak membedakan region yang turun pelan 3
     * bulan berturut-turut dari yang sekali jelek lalu pulih. Tren wajib
     * memuat 6 bulan TUTUP per region; bulan berjalan dikeluarkan (tanggal 15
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

        $rpb = collect($trend['branches'])->firstWhere('name', 'Region RPB');
        $this->assertNotNull($rpb);
        $this->assertSame([null, null, null, 100.0, 80.0, 30.0], $rpb['collection_rate']);
    }

    /**
     * Penyebut churn bulan lalu ≠ pelanggan aktif HARI INI: yang putus
     * sesudahnya dulu masih aktif. Tanpa koreksi ini churn bulan lama
     * terlihat lebih tinggi dari kenyataan pada region yang sedang menyusut.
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

        $rpa = collect($trend['branches'])->firstWhere('name', 'Region RPA');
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

        $this->assertSame(['Region RPA'], array_column($trend['branches'], 'name'));
    }

    /**
     * Gejala (keluhan user 2026-12-17): panel "Tren 6 Bulan per Region"
     * terbaca tren pertumbuhan pelanggan, padahal separuh isinya Tertagih
     * (tagihan). Pelanggan & penagihan wajib panel terpisah yang judulnya
     * menyebut isinya.
     */
    #[Test]
    public function tren_pelanggan_dan_tren_penagihan_tampil_di_panel_terpisah(): void
    {
        $this->travelTo('2026-07-15 10:00:00');
        $this->pelangganAktif($this->popLemah, 5, '2025-01-10');
        $this->tagihanDibayar($this->popLemah, 'RPB-1', '2026-06', 100000, 50000);

        $this->actingAs($this->owner())
            ->get(route('dashboard', ['period_from' => '2026-07', 'period_to' => '2026-07']))
            ->assertOk()
            ->assertDontSee('Tren 6 Bulan per Region')
            ->assertSee('Tren Pelanggan 6 Bulan per Region')
            ->assertSee('Tren Penagihan 6 Bulan per Region')
            ->assertSee('data-metric="growth_rate"', false)
            ->assertSee('data-metric="churn_rate"', false)
            ->assertSee('data-metric="collection_rate"', false)
            ->assertSee('id="data-branch-trend"', false);
    }

    /**
     * Gejala: "tumbuh" tidak bisa ditampilkan untuk 6 bulan ke belakang
     * karena customer_status_logs baru tercatat sejak sistem live — data
     * impor legacy tidak punya log. Tren pelanggan wajib direkonstruksi dari
     * tanggal aktivasi layanan & tanggal putus, TANPA butuh log status.
     */
    #[Test]
    public function tren_pelanggan_direkonstruksi_dari_tanggal_aktivasi_tanpa_log_status(): void
    {
        $this->travelTo('2026-07-15 10:00:00');
        // 20 pelanggan lama (aktivasi 2025), 2 baru Mei, 1 baru Juni.
        $pelanggan = $this->pelangganAktif($this->popKuat, 20, '2025-01-10');
        $this->pelangganAktif($this->popKuat, 2, '2026-05-20', 'B');
        $this->pelangganAktif($this->popKuat, 1, '2026-06-03', 'C');
        $pelanggan[0]->forceFill(['status' => 'terminated', 'terminated_at' => '2026-05-10 00:00:00'])->saveQuietly();
        $pelanggan[1]->forceFill(['status' => 'terminated', 'terminated_at' => '2026-06-25 00:00:00'])->saveQuietly();

        $this->assertSame(0, CustomerStatusLog::count(), 'Skenario ini justru tanpa riwayat status.');

        $rpa = collect($this->trenJuli()['branches'])->firstWhere('name', 'Region RPA');

        // Indeks 4 = Mei, 5 = Juni.
        $this->assertSame(20, $rpa['customers_start'][4]);
        $this->assertSame(2, $rpa['new'][4]);
        $this->assertSame(1, $rpa['terminated'][4]);
        $this->assertSame(21, $rpa['customers_end'][4]);
        $this->assertSame(5.0, $rpa['growth_rate'][4], '(2 baru − 1 putus) ÷ 20 awal');
        $this->assertSame(5.0, $rpa['churn_rate'][4], '1 putus ÷ 20 awal');

        // Akhir Mei = Awal Juni — angka mentah bisa dicek ulang manual.
        $this->assertSame($rpa['customers_end'][4], $rpa['customers_start'][5]);
        $this->assertSame(1, $rpa['new'][5]);
        $this->assertSame(1, $rpa['terminated'][5]);
        $this->assertSame(0.0, $rpa['growth_rate'][5]);
        $this->assertSame(4.76, $rpa['churn_rate'][5], '1 putus ÷ 21 awal');
    }

    /**
     * Calon pelanggan di pipeline sudah punya activation_date sementara
     * (= tanggal daftar). Mereka belum pelanggan → tidak boleh tercatat
     * "Baru". Pelanggan yang sudah kembali aktif tidak boleh hilang dari
     * hitungan gara-gara terminated_at lamanya masih terisi.
     */
    #[Test]
    public function calon_pelanggan_tidak_dihitung_baru_dan_pelanggan_kembali_aktif_tetap_dihitung(): void
    {
        $this->travelTo('2026-07-15 10:00:00');
        $calon = $this->pelangganAktif($this->popKuat, 1, '2026-06-05', 'P');
        $calon[0]->forceFill(['status' => 'waiting_installation'])->saveQuietly();
        $kembali = $this->pelangganAktif($this->popKuat, 1, '2025-01-10', 'K');
        $kembali[0]->forceFill(['terminated_at' => '2026-03-01 00:00:00'])->saveQuietly();

        $rpa = collect($this->trenJuli()['branches'])->firstWhere('name', 'Region RPA');

        $this->assertSame(0, $rpa['new'][5], 'Calon pelanggan bukan pelanggan baru.');
        $this->assertSame([0, 0, 0, 0, 0, 0], $rpa['terminated']);
        $this->assertSame(1, $rpa['customers_start'][2], 'Pelanggan kembali aktif tetap berlangganan di Maret.');
    }

    #[Test]
    public function tren_penagihan_menyertakan_nominal_tagihan_dan_dibayar(): void
    {
        $this->travelTo('2026-07-15 10:00:00');
        $this->tagihanDibayar($this->popLemah, 'RPB-JUN', '2026-06', 100000, 60000);

        $rpb = collect($this->trenJuli()['branches'])->firstWhere('name', 'Region RPB');

        $this->assertSame(100000.0, $rpb['invoiced'][5]);
        $this->assertSame(60000.0, $rpb['collected'][5]);
        $this->assertSame(60.0, $rpb['collection_rate'][5]);
    }

    /**
     * Persen tanpa angka mentah = user tidak bisa mengecek hitungannya.
     * Kartu & tabel wajib menampilkan "X dari Y" di samping persen.
     */
    #[Test]
    public function halaman_menampilkan_angka_mentah_di_samping_persen(): void
    {
        $this->travelTo('2026-07-15 10:00:00');
        $pelanggan = $this->pelangganAktif($this->popKuat, 20, '2025-01-10');
        $pelanggan[0]->forceFill(['status' => 'terminated', 'terminated_at' => '2026-06-10 00:00:00'])->saveQuietly();
        $this->tagihanDibayar($this->popLemah, 'RPB-JUN', '2026-06', 100000, 60000);

        $this->actingAs($this->owner())
            ->get(route('dashboard', ['period_from' => '2026-07', 'period_to' => '2026-07']))
            ->assertOk()
            // Churn Juni RPA: 1 putus dari 20 awal.
            ->assertSee('5,00%')
            ->assertSee('(1 dari 20)')
            ->assertSee('Rp 60.000 dari Rp 100.000')
            ->assertSee('Awal bulan')
            ->assertSee('Akhir bulan');
    }

    /**
     * @return list<Customer>
     */
    private function pelangganAktif(Pop $pop, int $jumlah, ?string $aktivasi = null, string $seri = 'A'): array
    {
        $hasil = [];
        for ($i = 1; $i <= $jumlah; $i++) {
            $customer = Customer::create([
                'full_name' => "Pelanggan {$pop->pop_code} {$seri}{$i}",
                'customer_code' => sprintf('C-%s-%s%05d', $pop->pop_code, $seri, $i),
                'primary_phone' => '0812'.ord($seri).str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                'gender' => 'Laki-laki',
                'pop_id' => $pop->id,
                'status' => 'active',
                'data_completeness_status' => 'siap_billing',
                'registration_date' => '2020-01-01',
            ]);
            if ($aktivasi !== null) {
                CustomerService::create([
                    'customer_id' => $customer->id,
                    'package_name_snapshot' => 'Paket Uji',
                    'monthly_price' => 100000,
                    'total_monthly_bill' => 100000,
                    'activation_date' => $aktivasi,
                    'service_status' => 'aktif',
                    'billing_status' => 'active',
                ]);
            }
            $hasil[] = $customer;
        }

        return $hasil;
    }

    /**
     * @return array<string, mixed>
     */
    private function trenJuli(): array
    {
        return $this->actingAs($this->owner())
            ->get(route('dashboard', ['period_from' => '2026-07', 'period_to' => '2026-07']))
            ->assertOk()
            ->viewData('stats')['branch_insight']['trend'];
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
