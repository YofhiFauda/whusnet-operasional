<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Models\CollectorDeposit;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Permintaan user 2026-12-16: kalau Kolektor / Agent / Teknisi setor, tab
 * Setoran (detail petugas) dan baris petugas di daftar menampilkan badge
 * angka setoran baru, yang hilang begitu tab Setoran dibuka — per orang.
 *
 * Sebelumnya cuma ada badge antrean verifikasi di sidebar (hilang setelah
 * DIVERIFIKASI), jadi penonton tak tahu setoran mana yang belum pernah
 * dilihatnya.
 */
class BadgeSetoranBaruHilangSaatTabSetoranDibukaTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $admin;

    private User $kolektor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->travelTo('2026-06-20 10:00:00');
        $this->pop = $this->makePop('BSB1');
        $this->admin = $this->makeUser('admin', $this->pop);
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
    }

    /** Penagih memegang uang lalu setor lewat jalur aslinya (Worklist). */
    private function setor(User $penagih, ?User $kolektorInduk = null, ?User $agent = null): void
    {
        $customer = $this->makeCustomer($this->pop, 'BSB1-'.uniqid(), $kolektorInduk ?? $penagih, $agent);
        $this->makeCollectedPayment($penagih, $this->makeInvoice($customer, 50000), 50000);

        $this->actingAs($penagih)
            ->post(route('collector-worklist.deposit'), ['idempotency_key' => 'bsb-'.uniqid()])
            ->assertSessionHasNoErrors();
    }

    private function badgeCount(TestResponse $response): int
    {
        return substr_count($response->assertOk()->getContent(), 'data-new-deposit-badge');
    }

    #[Test]
    public function setoran_kolektor_berbadge_di_daftar_dan_tab_lalu_hilang_saat_tab_setoran_dibuka(): void
    {
        $this->setor($this->kolektor);

        $daftar = $this->actingAs($this->admin)->get(route('collector-worksheet.index'));
        $this->assertSame(1, $this->badgeCount($daftar));
        // Baris kolektor langsung menuju tab Setoran supaya sekali klik beres.
        $daftar->assertSee(route('collector-worksheet.show', ['collector' => $this->kolektor->id, 'tab' => 'setoran']), false);

        $this->assertSame(1, $this->badgeCount($this->get(route('collector-worksheet.show', $this->kolektor))));

        // Tab Setoran dibuka → badge di halaman itu sendiri sudah nol.
        $this->assertSame(0, $this->badgeCount($this->get(route('collector-worksheet.show', ['collector' => $this->kolektor->id, 'tab' => 'setoran']))));

        $this->assertSame(0, $this->badgeCount($this->get(route('collector-worksheet.show', $this->kolektor))));
        $this->assertSame(0, $this->badgeCount($this->get(route('collector-worksheet.index'))));
    }

    #[Test]
    public function badge_per_orang_admin_lain_masih_melihat_badge(): void
    {
        $adminLain = $this->makeUser('admin', $this->pop);
        $this->setor($this->kolektor);

        $this->actingAs($this->admin)->get(route('collector-worksheet.show', ['collector' => $this->kolektor->id, 'tab' => 'setoran']))->assertOk();

        $this->assertSame(1, $this->badgeCount($this->actingAs($adminLain)->get(route('collector-worksheet.show', $this->kolektor))));
    }

    #[Test]
    public function setoran_sesudah_tab_dibuka_memunculkan_badge_lagi(): void
    {
        $this->setor($this->kolektor);
        $this->actingAs($this->admin)->get(route('collector-worksheet.show', ['collector' => $this->kolektor->id, 'tab' => 'setoran']))->assertOk();

        // Setoran pertama diverifikasi dulu supaya kolektor bisa setor lagi
        // tanpa urusan antrean — yang diuji hanya patokan waktu "terakhir lihat".
        $first = CollectorDeposit::where('collector_id', $this->kolektor->id)->firstOrFail();
        $this->actingAs($this->admin)->post(route('collector-deposits.verify', $first), ['declared_amount' => '50000', 'note' => 'ok']);

        $this->travel(5)->minutes();
        $this->setor($this->kolektor);

        $response = $this->actingAs($this->admin)->get(route('collector-worksheet.show', $this->kolektor));
        $this->assertSame(1, $this->badgeCount($response));
        $response->assertSee('1 setoran baru sejak terakhir Anda membuka tab Setoran');
    }

    #[Test]
    public function belum_pernah_buka_tab_setoran_lama_yang_sudah_diverifikasi_tidak_dihitung(): void
    {
        $this->setor($this->kolektor);
        $deposit = CollectorDeposit::where('collector_id', $this->kolektor->id)->firstOrFail();
        $this->actingAs($this->admin)->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '50000', 'note' => 'ok']);
        $this->assertNotSame(DepositStatus::MENUNGGU_VERIFIKASI, $deposit->fresh()->status);

        // Admin lain belum pernah membuka tab ini: riwayat yang sudah beres
        // tidak boleh muncul sebagai "baru".
        $adminLain = $this->makeUser('admin', $this->pop);
        $this->assertSame(0, $this->badgeCount($this->actingAs($adminLain)->get(route('collector-worksheet.show', $this->kolektor))));
    }

    #[Test]
    public function badge_daftar_kolektor_tidak_membocorkan_setoran_region_lain(): void
    {
        $this->setor($this->kolektor);

        $popLain = $this->makePop('BSB2');
        $adminLain = $this->makeUser('admin', $popLain);

        $this->assertSame(0, $this->badgeCount($this->actingAs($adminLain)->get(route('collector-worksheet.index'))));
    }

    #[Test]
    public function setoran_agent_berbadge_untuk_kolektor_induk_lalu_hilang_saat_tab_setoran_dibuka(): void
    {
        $agent = $this->makeAgent($this->kolektor, $this->pop);
        $this->setor($agent, $this->kolektor, $agent);

        $daftar = $this->actingAs($this->kolektor)->get(route('agent-worksheet.index'));
        $this->assertSame(1, $this->badgeCount($daftar));
        $daftar->assertSee(route('agent-worksheet.show', ['agent' => $agent->id, 'tab' => 'setoran']), false);

        $this->assertSame(1, $this->badgeCount($this->get(route('agent-worksheet.show', $agent))));
        $this->assertSame(0, $this->badgeCount($this->get(route('agent-worksheet.show', ['agent' => $agent->id, 'tab' => 'setoran']))));
        $this->assertSame(0, $this->badgeCount($this->get(route('agent-worksheet.index'))));
    }

    /**
     * Keluhan user 2026-12-16 sesudah badge pertama rilis: di Worksheet Admin
     * admin bingung kolektor/teknisi MANA yang ada setoran baru — baris
     * berbadge tenggelam di daftar urut nama, angka polos tanpa keterangan,
     * dan tab Teknisi tersembunyi tanpa penanda.
     */
    #[Test]
    public function daftar_worksheet_admin_menaikkan_kolektor_bersetoran_baru_ke_atas_dengan_label(): void
    {
        $this->kolektor->forceFill(['name' => 'Zainal Kolektor'])->save();
        $this->makeUser('kolektor', $this->pop, ['name' => 'Ahmad Kolektor']);
        $this->setor($this->kolektor);

        $response = $this->actingAs($this->admin)->get(route('collector-worksheet.index'))->assertOk();

        $this->assertSame('Zainal Kolektor', $response->viewData('collectors')->first()->name);
        $response->assertSeeInOrder(['Zainal Kolektor', 'Ahmad Kolektor']);
        $response->assertSee('1 setoran baru');
        $response->assertSee('data-new-deposit-tab-total="collectors"', false);
        $response->assertDontSee('data-new-deposit-tab-total="technicians"', false);
        $response->assertSee("activeStaffTab: 'collectors'", false);
    }

    #[Test]
    public function hanya_teknisi_bersetoran_baru_tab_teknisi_dibuka_duluan_dan_bertanda(): void
    {
        $teknisi = $this->makeUser('teknisi', $this->pop);
        $customer = $this->makeCustomer($this->pop, 'BSB1-TEK2');
        $this->makeCollectedPayment($teknisi, $this->makeInvoice($customer, 50000), 50000);
        $this->actingAs($teknisi)
            ->post(route('collector-worklist.deposit'), ['idempotency_key' => 'bsb-tek2'])
            ->assertSessionHasNoErrors();

        $response = $this->actingAs($this->admin)->get(route('collector-worksheet.index'))->assertOk();

        $response->assertSee('data-new-deposit-tab-total="technicians"', false);
        $response->assertDontSee('data-new-deposit-tab-total="collectors"', false);
        $response->assertSee("activeStaffTab: 'technicians'", false);
        $this->assertSame($teknisi->id, $response->viewData('technicianRows')->first()['user']->id);
    }

    #[Test]
    public function setoran_teknisi_berbadge_di_worksheet_admin_lalu_hilang_saat_tab_setor_dibuka(): void
    {
        $teknisi = $this->makeUser('teknisi', $this->pop);
        $this->assertTrue($teknisi->isTechnicianPayer());
        $customer = $this->makeCustomer($this->pop, 'BSB1-TEK');
        $this->makeCollectedPayment($teknisi, $this->makeInvoice($customer, 50000), 50000);
        $this->actingAs($teknisi)
            ->post(route('collector-worklist.deposit'), ['idempotency_key' => 'bsb-tek'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('collector_deposits', ['collector_id' => $teknisi->id]);

        $daftar = $this->actingAs($this->admin)->get(route('collector-worksheet.index'));
        $this->assertSame(1, $this->badgeCount($daftar));
        $daftar->assertSee(route('collector-worksheet.technicians.show', ['technician' => $teknisi->id, 'tab' => 'setor']), false);

        $this->assertSame(1, $this->badgeCount($this->get(route('collector-worksheet.technicians.show', $teknisi))));
        $this->assertSame(0, $this->badgeCount($this->get(route('collector-worksheet.technicians.show', ['technician' => $teknisi->id, 'tab' => 'setor']))));
        $this->assertSame(0, $this->badgeCount($this->get(route('collector-worksheet.index'))));
    }
}
