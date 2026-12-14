<?php

namespace Tests\Feature;

use App\Models\Pop;
use App\Models\User;
use App\Models\UserRoleScopeTarget;
use App\Notifications\AppNotification;
use App\Services\AgentAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Satu guard assign pelanggan ke agent, dipakai jalur kolektor DAN admin
 * (rancangan-agent-penagih.md §5.2, keputusan user U4/U5).
 */
class AssignAgentWajibAnakKolektorPelangganTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $kolektor;

    private User $agent;

    private AgentAssignmentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->pop = $this->makePop('ASG1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
        $this->service = app(AgentAssignmentService::class);
    }

    #[Test]
    public function assign_ke_agent_milik_kolektor_lain_ditolak(): void
    {
        $kolektorLain = $this->makeUser('kolektor', $this->pop);
        $agentLain = $this->makeAgent($kolektorLain, $this->pop);
        $customer = $this->makeCustomer($this->pop, 'ASG1-A', $this->kolektor);

        $this->expectException(ValidationException::class);

        try {
            $this->service->assign($agentLain, [$customer->id], $this->makeUser('admin', $this->pop));
        } finally {
            $this->assertNull($customer->fresh()->collecting_agent_id);
        }
    }

    #[Test]
    public function pelanggan_bukan_milik_kolektor_induk_ditolak_seluruh_batch(): void
    {
        $milik = $this->makeCustomer($this->pop, 'ASG1-B', $this->kolektor);
        $bukan = $this->makeCustomer($this->pop, 'ASG1-C', $this->makeUser('kolektor', $this->pop));

        try {
            $this->service->assign($this->agent, [$milik->id, $bukan->id], $this->kolektor);
            $this->fail('Batch campuran seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Pelanggan ASG1-C', $e->errors()['customer_ids'][0]);
        }

        $this->assertNull($milik->fresh()->collecting_agent_id);
        $this->assertNull($bukan->fresh()->collecting_agent_id);
    }

    #[Test]
    public function pelanggan_di_luar_pop_agent_ditolak(): void
    {
        $popLain = $this->makePop('ASG2');
        // Kolektor menjangkau dua region, agentnya cuma satu.
        $kolektorDuaCabang = $this->makeUser('kolektor', $this->pop);
        UserRoleScopeTarget::create([
            'user_role_scope_id' => $kolektorDuaCabang->roleScopes()->first()->id,
            'pop_id' => $popLain->id,
        ]);
        $agent = $this->makeAgent($kolektorDuaCabang, $this->pop);
        $customer = $this->makeCustomer($popLain, 'ASG2-A', $kolektorDuaCabang);

        try {
            // Owner = akses penuh, jadi yang menolak pasti guard Region agent.
            $this->service->assign($agent, [$customer->id], $this->makeUser('owner', null));
            $this->fail('Pelanggan di luar region agent seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('di luar akses agent', $e->errors()['customer_ids'][0]);
        }
    }

    #[Test]
    public function kolektor_tidak_bisa_assign_ke_agent_kolektor_lain(): void
    {
        $kolektorLain = $this->makeUser('kolektor', $this->pop);
        $agentLain = $this->makeAgent($kolektorLain, $this->pop);
        $customer = $this->makeCustomer($this->pop, 'ASG1-D', $kolektorLain);

        $this->expectException(ValidationException::class);
        $this->service->assign($agentLain, [$customer->id], $this->kolektor);
    }

    #[Test]
    public function admin_bisa_assign_ke_agent_kolektor_mana_pun_dalam_scope(): void
    {
        $customer = $this->makeCustomer($this->pop, 'ASG1-E', $this->kolektor);

        $hasil = $this->service->assign($this->agent, [$customer->id], $this->makeUser('pop_admin', $this->pop));

        $this->assertCount(1, $hasil);
        $this->assertSame($this->agent->id, $customer->fresh()->collecting_agent_id);
    }

    #[Test]
    public function admin_di_luar_scope_pelanggan_ditolak(): void
    {
        $customer = $this->makeCustomer($this->pop, 'ASG1-F', $this->kolektor);

        $this->expectException(ValidationException::class);
        $this->service->assign($this->agent, [$customer->id], $this->makeUser('pop_admin', $this->makePop('ASG3')));
    }

    #[Test]
    public function release_mengosongkan_agent(): void
    {
        $customer = $this->makeCustomer($this->pop, 'ASG1-G', $this->kolektor, $this->agent);

        $this->service->release($this->agent, $customer, $this->kolektor);

        $this->assertNull($customer->fresh()->collecting_agent_id);
    }

    #[Test]
    public function agent_menerima_notifikasi_assign(): void
    {
        Notification::fake();
        $customer = $this->makeCustomer($this->pop, 'ASG1-H', $this->kolektor);

        $this->service->assign($this->agent, [$customer->id], $this->kolektor);

        Notification::assertSentTo($this->agent, AppNotification::class);
    }
}
