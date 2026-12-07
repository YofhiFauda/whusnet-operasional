<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Models\AuditLog;
use App\Models\CollectorDeposit;
use App\Models\Pop;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\CashDepositService;
use App\Services\CollectorBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Undo §7.2 (rancangan-agent-penagih.md): verifikasi setoran yang salah hitung
 * bisa dibatalkan — dua tingkat, satu mekanisme, dengan kunci ketat.
 */
class BatalkanVerifikasiSetoranTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $kolektor;

    private User $agent;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->travelTo('2026-06-20 10:00:00');
        $this->pop = $this->makePop('BVS1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
        $this->admin = $this->makeUser('admin', $this->pop);
    }

    private function agentDeposit(float $recorded, float $counted): CollectorDeposit
    {
        $customer = $this->makeCustomer($this->pop, 'BVS1-'.uniqid(), $this->kolektor, $this->agent);
        $this->makeCollectedPayment($this->agent, $this->makeInvoice($customer, $recorded), $recorded);
        $this->actingAs($this->agent)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
        $deposit = CollectorDeposit::where('collector_id', $this->agent->id)->latest('id')->firstOrFail();
        $this->verify($this->kolektor, $deposit, $counted);

        return $deposit->fresh();
    }

    private function kolektorDeposit(float $recorded, float $counted, array $extra = []): CollectorDeposit
    {
        $customer = $this->makeCustomer($this->pop, 'BVS1-'.uniqid(), $this->kolektor);
        $this->makeCollectedPayment($this->kolektor, $this->makeInvoice($customer, $recorded), $recorded);
        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
        $deposit = CollectorDeposit::where('collector_id', $this->kolektor->id)->latest('id')->firstOrFail();
        $this->verify($this->admin, $deposit, $counted, $extra);

        return $deposit->fresh();
    }

    private function verify(User $actor, CollectorDeposit $deposit, float $amount, array $extra = []): void
    {
        $this->actingAs($actor)->post(route('collector-deposits.verify', $deposit), array_merge([
            'declared_amount' => (string) $amount,
            'note' => 'hitung',
        ], $extra))->assertSessionHasNoErrors();
    }

    private function unverify(User $actor, CollectorDeposit $deposit, string $reason = 'Salah ketik nominal uang fisik')
    {
        return $this->actingAs($actor)->post(route('collector-deposits.unverify', $deposit), ['unverify_reason' => $reason]);
    }

    #[Test]
    public function verifikator_membatalkan_lalu_hitung_ulang(): void
    {
        Notification::fake();
        // Kolektor salah ketik 30.000 padahal uangnya 300.000.
        $deposit = $this->agentDeposit(300000, 30000);
        $this->assertSame(DepositStatus::SELISIH, $deposit->status);

        $this->unverify($this->kolektor, $deposit)
            ->assertRedirect(route('agent-worksheet.show', ['agent' => $this->agent->id, 'tab' => 'setoran']))
            ->assertSessionHasNoErrors();

        $deposit->refresh();
        $this->assertSame(DepositStatus::MENUNGGU_VERIFIKASI, $deposit->status);
        $this->assertNull($deposit->declared_amount);
        $this->assertNull($deposit->difference);
        $this->assertNull($deposit->verified_by);
        $this->assertEquals(0, app(CollectorBalanceService::class)->balance($this->kolektor));
        $this->assertEquals(0, app(CollectorBalanceService::class)->outstandingShortfall($this->agent));
        Notification::assertSentTo($this->agent, AppNotification::class, fn ($n) => str_contains($n->toArray($this->agent)['title'] ?? '', 'dibatalkan'));

        $this->verify($this->kolektor, $deposit, 300000);
        $this->assertSame(DepositStatus::TERVERIFIKASI, $deposit->fresh()->status);
        $this->assertEquals(300000, app(CollectorBalanceService::class)->balance($this->kolektor));
    }

    #[Test]
    public function admin_lain_boleh_membatalkan(): void
    {
        $deposit = $this->kolektorDeposit(100000, 90000);
        $adminLain = $this->makeUser('admin', $this->pop);

        $this->unverify($adminLain, $deposit)->assertSessionHasNoErrors();

        $this->assertSame(DepositStatus::MENUNGGU_VERIFIKASI, $deposit->fresh()->status);
    }

    #[Test]
    public function admin_cabang_lain_ditolak(): void
    {
        $deposit = $this->kolektorDeposit(100000, 90000);
        $adminLuar = $this->makeUser('admin', $this->makePop('BVS2'));

        $this->unverify($adminLuar, $deposit)->assertSessionHasErrors('deposit');

        $this->assertSame(DepositStatus::SELISIH, $deposit->fresh()->status);
    }

    #[Test]
    public function penyetor_tidak_bisa_membatalkan_setorannya(): void
    {
        $deposit = $this->agentDeposit(100000, 100000);
        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
        $kolektorDeposit = CollectorDeposit::where('collector_id', $this->kolektor->id)->firstOrFail();
        $this->verify($this->admin, $kolektorDeposit, 90000);

        // Kolektor ber-agent_worksheet.validate lolos middleware route, tapi
        // tak boleh membatalkan catatan kurang setor miliknya sendiri.
        $this->unverify($this->kolektor, $kolektorDeposit)->assertSessionHasErrors('deposit');

        $this->assertSame(DepositStatus::SELISIH, $kolektorDeposit->fresh()->status);
    }

    #[Test]
    public function kolektor_lain_tidak_bisa_membatalkan_setoran_agent(): void
    {
        $deposit = $this->agentDeposit(100000, 90000);
        $kolektorLain = $this->makeUser('kolektor', $this->pop);

        $this->unverify($kolektorLain, $deposit)->assertSessionHasErrors('deposit');

        $this->assertSame(DepositStatus::SELISIH, $deposit->fresh()->status);
    }

    #[Test]
    public function setoran_agent_sudah_diteruskan_tidak_bisa_dibatalkan(): void
    {
        $deposit = $this->agentDeposit(100000, 100000);
        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();

        $this->unverify($this->kolektor, $deposit)->assertSessionHasErrors('deposit');

        $this->assertSame(DepositStatus::TERVERIFIKASI, $deposit->fresh()->status);
    }

    #[Test]
    public function setoran_sudah_masuk_setoran_kas_tidak_bisa_dibatalkan(): void
    {
        $deposit = $this->kolektorDeposit(100000, 100000);
        app(CashDepositService::class)->submit($this->admin->fresh(), ['channel' => 'tunai_brankas']);
        $this->assertNotNull($deposit->fresh()->cash_deposit_id);

        $this->unverify($this->admin, $deposit)->assertSessionHasErrors('deposit');

        $this->assertSame(DepositStatus::TERVERIFIKASI, $deposit->fresh()->status);
    }

    #[Test]
    public function pembatalan_membuka_lagi_kurang_setor_yang_dilunasi(): void
    {
        $lama = $this->kolektorDeposit(100000, 80000);
        $this->assertSame(DepositStatus::SELISIH, $lama->status);

        // Setoran baru 50rb + pelunasan 20rb → setoran lama lunas.
        $baru = $this->kolektorDeposit(50000, 70000, ['settles_deposit_id' => $lama->id, 'settlement_amount' => '20.000']);
        $this->assertSame(DepositStatus::SELISIH_LUNAS, $lama->fresh()->status);

        $this->unverify($this->admin, $baru)->assertSessionHasNoErrors();

        $this->assertSame(DepositStatus::SELISIH, $lama->fresh()->status);
        $this->assertEquals(20000, $lama->fresh()->outstandingShortfall());
        $this->assertEquals(0, (float) $baru->fresh()->settlement_amount);
        $this->assertNull($baru->fresh()->settles_deposit_id);
    }

    #[Test]
    public function setoran_yang_sudah_dicicil_tidak_bisa_dibatalkan(): void
    {
        $lama = $this->kolektorDeposit(100000, 80000);
        $this->kolektorDeposit(50000, 60000, ['settles_deposit_id' => $lama->id, 'settlement_amount' => '10.000']);
        $this->assertEquals(10000, (float) $lama->fresh()->settled_amount);

        $this->unverify($this->admin, $lama)->assertSessionHasErrors('deposit');

        $this->assertSame(DepositStatus::SELISIH, $lama->fresh()->status);
    }

    #[Test]
    public function setoran_dihapus_buku_tidak_bisa_dibatalkan(): void
    {
        $deposit = $this->agentDeposit(100000, 90000);
        $this->actingAs($this->admin)
            ->post(route('collector-deposits.write-off', $deposit), ['write_off_reason' => 'Agent tak sanggup mengganti'])
            ->assertSessionHasNoErrors();

        $this->unverify($this->kolektor, $deposit)->assertSessionHasErrors('deposit');

        $this->assertSame(DepositStatus::DIHAPUS_BUKU, $deposit->fresh()->status);
    }

    #[Test]
    public function alasan_wajib_dan_tercatat_di_audit(): void
    {
        $deposit = $this->kolektorDeposit(100000, 90000);

        $this->unverify($this->admin, $deposit, '')->assertSessionHasErrors('unverify_reason');
        $this->assertSame(DepositStatus::SELISIH, $deposit->fresh()->status);

        $this->unverify($this->admin, $deposit, 'Salah ketik, uang fisik 100.000')->assertSessionHasNoErrors();

        $audit = AuditLog::where('auditable_type', CollectorDeposit::class)
            ->where('auditable_id', $deposit->id)
            ->where('action', 'verifikasi_dibatalkan')
            ->firstOrFail();
        $this->assertSame('Salah ketik, uang fisik 100.000', $audit->new_values['alasan']);
        $this->assertEquals(90000, $audit->new_values['uang_fisik_lama']);
        $this->assertSame($this->admin->id, (int) $audit->user_id);
    }

    #[Test]
    public function tombol_batal_hanya_tampil_bila_boleh(): void
    {
        $deposit = $this->agentDeposit(100000, 90000);
        $action = 'action="'.route('collector-deposits.unverify', $deposit->id).'"';
        $page = route('agent-worksheet.show', ['agent' => $this->agent, 'tab' => 'setoran']);

        $this->actingAs($this->kolektor)->get($page)->assertSee($action, false);

        // Sudah diteruskan → tombol hilang.
        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'));
        $this->actingAs($this->kolektor)->get($page)->assertDontSee($action, false);

        $kolektorDeposit = CollectorDeposit::where('collector_id', $this->kolektor->id)->firstOrFail();
        $this->verify($this->admin, $kolektorDeposit, 90000);
        $kolektorAction = 'action="'.route('collector-deposits.unverify', $kolektorDeposit->id).'"';
        $this->actingAs($this->admin)
            ->get(route('collector-worksheet.show', ['collector' => $this->kolektor, 'tab' => 'setoran']))
            ->assertSee($kolektorAction, false);
    }
}
