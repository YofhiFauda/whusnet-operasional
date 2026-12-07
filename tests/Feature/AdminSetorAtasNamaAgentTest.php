<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Models\AuditLog;
use App\Models\CollectorDeposit;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\User;
use App\Services\CollectorBalanceService;
use App\Services\EffectiveAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Agent yang tak bisa membuka aplikasinya (HP rusak, dst) — admin menyetor
 * saldo agent atas namanya, pola sama dengan setor atas nama kolektor.
 * Setorannya tetap ke KOLEKTOR INDUK (recipient), yang menghitung uangnya.
 */
class AdminSetorAtasNamaAgentTest extends TestCase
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
        $this->pop = $this->makePop('SAN1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
        $this->admin = $this->makeUser('admin', $this->pop);

        $customer = $this->makeCustomer($this->pop, 'SAN1-A', $this->kolektor, $this->agent);
        $this->makeCollectedPayment($this->agent, $this->makeInvoice($customer, 120000), 120000);
    }

    private function storeFor(User $actor, User $agent)
    {
        return $this->actingAs($actor)->post(route('agent-worksheet.deposit', $agent), ['idempotency_key' => 'san-'.$actor->id]);
    }

    #[Test]
    public function admin_menyetor_atas_nama_agent_ke_kolektor_induk(): void
    {
        $this->storeFor($this->admin, $this->agent)
            ->assertRedirect(route('agent-worksheet.show', ['agent' => $this->agent->id, 'tab' => 'setoran']))
            ->assertSessionHasNoErrors();

        $deposit = CollectorDeposit::where('collector_id', $this->agent->id)->firstOrFail();
        $this->assertSame(DepositStatus::MENUNGGU_VERIFIKASI, $deposit->status);
        $this->assertSame($this->kolektor->id, (int) $deposit->recipient_id);
        $this->assertEquals(0, app(CollectorBalanceService::class)->balance($this->agent));
        $this->assertTrue(AuditLog::where('auditable_type', CollectorDeposit::class)
            ->where('auditable_id', $deposit->id)
            ->where('user_id', $this->admin->id)
            ->exists());

        // Kolektor induk tetap yang menghitung.
        $this->actingAs($this->kolektor)->post(route('collector-deposits.verify', $deposit), [
            'declared_amount' => '120000', 'note' => 'pas',
        ])->assertSessionHasNoErrors();
        $this->assertSame(DepositStatus::TERVERIFIKASI, $deposit->fresh()->status);
    }

    #[Test]
    public function kolektor_induk_tidak_boleh_menyetor_atas_nama_agentnya(): void
    {
        // Lolos middleware pun (diberi permission), dia penerima setoran itu sendiri —
        // menyetor lalu menghitung sendiri menghapus satu-satunya pemeriksa.
        $this->kolektor->role->permissions()->syncWithoutDetaching(
            Permission::where('code', 'collector_worksheet.deposit')->pluck('id')
        );
        app(EffectiveAccessService::class)->clearCache($this->kolektor);

        $this->storeFor($this->kolektor, $this->agent)->assertForbidden();

        $this->assertFalse(CollectorDeposit::where('collector_id', $this->agent->id)->exists());
    }

    #[Test]
    public function admin_cabang_lain_ditolak(): void
    {
        $adminLuar = $this->makeUser('admin', $this->makePop('SAN2'));

        $this->storeFor($adminLuar, $this->agent)->assertForbidden();

        $this->assertFalse(CollectorDeposit::where('collector_id', $this->agent->id)->exists());
    }

    #[Test]
    public function bukan_agent_404(): void
    {
        $this->storeFor($this->admin, $this->kolektor)->assertNotFound();
    }

    #[Test]
    public function tombol_tampil_untuk_admin_bukan_untuk_kolektor(): void
    {
        $action = 'action="'.route('agent-worksheet.deposit', $this->agent->id).'"';
        $page = route('agent-worksheet.show', ['agent' => $this->agent->id]);

        $this->actingAs($this->admin)->get($page)->assertOk()->assertSee($action, false);
        $this->actingAs($this->kolektor)->get($page)->assertOk()->assertDontSee($action, false);
    }
}
