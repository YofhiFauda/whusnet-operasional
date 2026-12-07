<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Models\CollectorDeposit;
use App\Models\Pop;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\CollectorBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Setoran agent → kolektor induk (rancangan-agent-penagih.md §6.4, U2).
 * Uang fisik dihitung PENERIMA (kolektor), hapus buku selisih agent hanya
 * admin/Owner (keputusan user no. 5).
 */
class SetoranAgentDiverifikasiKolektorTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $kolektor;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->travelTo('2026-06-20 10:00:00');
        $this->pop = $this->makePop('SAV1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
    }

    private function agentDeposit(float $amount = 100000): CollectorDeposit
    {
        $customer = $this->makeCustomer($this->pop, 'SAV1-'.uniqid(), $this->kolektor, $this->agent);
        $this->makeCollectedPayment($this->agent, $this->makeInvoice($customer, $amount), $amount);

        $this->actingAs($this->agent)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();

        return CollectorDeposit::where('collector_id', $this->agent->id)->latest('id')->firstOrFail();
    }

    #[Test]
    public function worklist_agent_menampilkan_tombol_setor_ke_kolektor(): void
    {
        $customer = $this->makeCustomer($this->pop, 'SAV1-W', $this->kolektor, $this->agent);
        $this->makeCollectedPayment($this->agent, $this->makeInvoice($customer, 50000), 50000);

        $this->actingAs($this->agent)->get(route('collector-worklist.index'))
            ->assertOk()
            ->assertSee('action="'.route('collector-worklist.deposit').'"', false)
            ->assertSee('Setor ke Kolektor');
    }

    #[Test]
    public function agent_setor_ke_kolektor_induk(): void
    {
        $deposit = $this->agentDeposit();

        $this->assertSame($this->kolektor->id, $deposit->recipient_id);
        $this->assertSame(DepositStatus::MENUNGGU_VERIFIKASI, $deposit->status);
        $this->assertEquals(0, app(CollectorBalanceService::class)->balance($this->agent));
    }

    #[Test]
    public function kolektor_verifikasi_setoran_agent_kurang_setor_wajib_catatan(): void
    {
        $deposit = $this->agentDeposit(100000);

        $this->actingAs($this->kolektor)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '90.000'])
            ->assertRedirect(route('agent-worksheet.show', ['agent' => $this->agent->id, 'tab' => 'setoran']))
            ->assertSessionHasErrors('deposit');
        $this->assertSame(DepositStatus::MENUNGGU_VERIFIKASI, $deposit->fresh()->status);

        $this->actingAs($this->kolektor)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '90.000', 'note' => 'Uang kurang 10rb'])
            ->assertSessionHasNoErrors();

        $deposit->refresh();
        $this->assertSame(DepositStatus::SELISIH, $deposit->status);
        $this->assertSame($this->kolektor->id, (int) $deposit->verified_by);
    }

    #[Test]
    public function form_hitung_hanya_tampil_untuk_kolektor_penerima(): void
    {
        $deposit = $this->agentDeposit();
        $verifyAction = 'action="'.route('collector-deposits.verify', $deposit->id).'"';

        $this->actingAs($this->kolektor)
            ->get(route('agent-worksheet.show', ['agent' => $this->agent, 'tab' => 'setoran']))
            ->assertOk()
            ->assertSee($deposit->deposit_number)
            ->assertSee($verifyAction, false);

        $this->actingAs($this->makeUser('admin', $this->pop))
            ->get(route('agent-worksheet.show', ['agent' => $this->agent, 'tab' => 'setoran']))
            ->assertOk()
            ->assertSee($deposit->deposit_number)
            ->assertDontSee($verifyAction, false);
    }

    #[Test]
    public function admin_tidak_bisa_verifikasi_setoran_agent(): void
    {
        $deposit = $this->agentDeposit();
        $admin = $this->makeUser('admin', $this->pop);

        $this->actingAs($admin)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '100.000'])
            ->assertSessionHasErrors('deposit');

        $this->assertSame(DepositStatus::MENUNGGU_VERIFIKASI, $deposit->fresh()->status);
    }

    #[Test]
    public function kolektor_lain_tidak_bisa_verifikasi(): void
    {
        $deposit = $this->agentDeposit();
        $kolektorLain = $this->makeUser('kolektor', $this->pop);

        $this->actingAs($kolektorLain)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '100.000'])
            ->assertSessionHasErrors('deposit');

        $this->assertSame(DepositStatus::MENUNGGU_VERIFIKASI, $deposit->fresh()->status);
    }

    #[Test]
    public function kolektor_tidak_bisa_verifikasi_setoran_kolektor_lain_ke_admin(): void
    {
        // Route verify kini terbuka untuk pemegang agent_worksheet.validate —
        // setoran ke ADMIN tetap wajib diverifikasi pemegang
        // collector_worksheet.validate.
        $kolektorLain = $this->makeUser('kolektor', $this->pop);
        $customer = $this->makeCustomer($this->pop, 'SAV1-K', $kolektorLain);
        $this->makeCollectedPayment($kolektorLain, $this->makeInvoice($customer, 50000), 50000);
        $this->actingAs($kolektorLain)->post(route('collector-worklist.deposit'));
        $deposit = CollectorDeposit::where('collector_id', $kolektorLain->id)->firstOrFail();

        $this->actingAs($this->kolektor)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '50.000'])
            ->assertSessionHasErrors('deposit');

        $this->assertSame(DepositStatus::MENUNGGU_VERIFIKASI, $deposit->fresh()->status);
    }

    #[Test]
    public function kolektor_tidak_bisa_hapus_buku_selisih_agent(): void
    {
        $deposit = $this->agentDeposit(100000);
        $this->actingAs($this->kolektor)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '90.000', 'note' => 'kurang']);

        $this->actingAs($this->kolektor)
            ->post(route('collector-deposits.write-off', $deposit), ['write_off_reason' => 'Agent tak sanggup mengganti'])
            ->assertForbidden();

        $this->assertSame(DepositStatus::SELISIH, $deposit->fresh()->status);
    }

    #[Test]
    public function admin_bisa_hapus_buku_selisih_agent(): void
    {
        $deposit = $this->agentDeposit(100000);
        $this->actingAs($this->kolektor)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '90.000', 'note' => 'kurang']);
        $admin = $this->makeUser('admin', $this->pop);

        $this->actingAs($admin)
            ->post(route('collector-deposits.write-off', $deposit), ['write_off_reason' => 'Agent tak sanggup mengganti'])
            ->assertSessionHasNoErrors();

        $this->assertSame(DepositStatus::DIHAPUS_BUKU, $deposit->fresh()->status);
    }

    #[Test]
    public function kolektor_induk_dapat_notifikasi_setoran_agent_admin_tidak(): void
    {
        $admin = $this->makeUser('admin', $this->pop);
        Notification::fake();

        $this->agentDeposit();

        Notification::assertSentTo($this->kolektor, AppNotification::class);
        Notification::assertNotSentTo($admin, AppNotification::class);
    }

    #[Test]
    public function setoran_kolektor_ke_admin_tetap_seperti_dulu(): void
    {
        $customer = $this->makeCustomer($this->pop, 'SAV1-R', $this->kolektor);
        $this->makeCollectedPayment($this->kolektor, $this->makeInvoice($customer, 75000), 75000);
        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
        $deposit = CollectorDeposit::where('collector_id', $this->kolektor->id)->firstOrFail();
        $this->assertNull($deposit->recipient_id);

        $admin = $this->makeUser('admin', $this->pop);
        $this->actingAs($admin)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '75.000'])
            ->assertRedirect(route('collector-worksheet.show', ['collector' => $this->kolektor->id, 'tab' => 'setoran']))
            ->assertSessionHasNoErrors();

        $this->assertSame(DepositStatus::TERVERIFIKASI, $deposit->fresh()->status);
    }
}
