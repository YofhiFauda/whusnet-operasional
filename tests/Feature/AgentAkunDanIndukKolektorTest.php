<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Akun agent di form User: kolektor induk (tautan master referral dihapus,
 * rancangan-satu-master-agent.md), dan
 * guard uang saat nonaktif / pindah induk (rancangan-agent-penagih.md §5.1, §8, §10.3).
 */
class AgentAkunDanIndukKolektorTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $kolektor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->pop = $this->makePop('AKN1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->loginAsAdmin();
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Agent Baru',
            'email' => 'agent'.uniqid().'@example.com',
            'phone' => '08123',
            'status' => 'active',
            'role_id' => Role::where('code', 'agent')->value('id'),
            'scope_type' => 'selected_pop',
            'pop_ids' => [$this->pop->id],
            'parent_collector_id' => $this->kolektor->id,
            'password' => 'Rahasia#123',
            'password_confirmation' => 'Rahasia#123',
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function updatePayload(User $user, array $overrides = []): array
    {
        return array_merge([
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => 'active',
            'role_id' => $user->role_id,
            'scope_type' => 'selected_pop',
            'pop_ids' => [$this->pop->id],
            'parent_collector_id' => $user->parent_collector_id,
        ], $overrides);
    }

    #[Test]
    public function agent_wajib_punya_induk_kolektor(): void
    {
        $this->post(route('users.store'), $this->payload(['parent_collector_id' => null]))
            ->assertSessionHasErrors('parent_collector_id');

        $this->post(route('users.store'), $this->payload(['email' => 'ok@example.com']))->assertSessionHasNoErrors();
        $this->assertSame($this->kolektor->id, (int) User::where('email', 'ok@example.com')->value('parent_collector_id'));
    }

    /**
     * Sejak Satu Master Agent (rancangan-satu-master-agent.md) akun agent
     * SENDIRI adalah identitas referral — tak ada lagi master Busdev yang
     * perlu ditautkan, jadi pilihan "Data Agent Referral" hilang dari form.
     */
    #[Test]
    public function form_user_agent_tidak_lagi_menampilkan_master_referral(): void
    {
        $this->get(route('users.create'))
            ->assertOk()
            ->assertSee('name="parent_collector_id"', false)
            ->assertSee($this->kolektor->name)
            ->assertDontSee('name="referral_agent_id"', false);

        $agent = $this->makeAgent($this->kolektor, $this->pop);
        $this->get(route('users.edit', $agent))->assertOk()->assertDontSee('name="referral_agent_id"', false);
    }

    #[Test]
    public function induk_harus_kolektor_aktif(): void
    {
        $admin = $this->makeUser('admin', $this->pop);
        $nonaktif = $this->makeUser('kolektor', $this->pop, ['status' => 'inactive']);

        $this->post(route('users.store'), $this->payload(['parent_collector_id' => $admin->id]))
            ->assertSessionHasErrors('parent_collector_id');
        $this->post(route('users.store'), $this->payload(['parent_collector_id' => $nonaktif->id]))
            ->assertSessionHasErrors('parent_collector_id');
    }

    #[Test]
    public function induk_dikosongkan_untuk_role_selain_agent(): void
    {
        $this->post(route('users.store'), $this->payload([
            'email' => 'kol@example.com',
            'role_id' => Role::where('code', 'kolektor')->value('id'),
        ]))->assertSessionHasNoErrors();

        $this->assertNull(User::where('email', 'kol@example.com')->value('parent_collector_id'));
    }

    #[Test]
    public function simpan_akun_agent_tidak_lagi_menautkan_master_referral(): void
    {
        $referral = Agent::create(['code' => 'AG-1', 'name' => 'Budi Referral', 'is_active' => true]);

        $this->post(route('users.store'), $this->payload(['email' => 'budi@example.com', 'referral_agent_id' => $referral->id]))
            ->assertSessionHasNoErrors();

        $this->assertNotNull(User::where('email', 'budi@example.com')->value('id'));
        $this->assertNull($referral->fresh()->user_id);
    }

    #[Test]
    public function agent_bersaldo_tidak_bisa_dinonaktifkan(): void
    {
        $agent = $this->makeAgent($this->kolektor, $this->pop);
        $customer = $this->makeCustomer($this->pop, 'AKN1-A', $this->kolektor, $agent);
        $this->makeCollectedPayment($agent, $this->makeInvoice($customer, 100000), 100000);

        $this->put(route('users.update', $agent), $this->updatePayload($agent, ['status' => 'inactive']))
            ->assertSessionHasErrors('status');
    }

    #[Test]
    public function kolektor_dengan_agent_aktif_tidak_bisa_dinonaktifkan(): void
    {
        $this->makeAgent($this->kolektor, $this->pop);

        $this->put(route('users.update', $this->kolektor), $this->updatePayload($this->kolektor, ['status' => 'inactive']))
            ->assertSessionHasErrors('status');
    }

    #[Test]
    public function pindah_induk_ditolak_saat_agent_pegang_uang(): void
    {
        $agent = $this->makeAgent($this->kolektor, $this->pop);
        $customer = $this->makeCustomer($this->pop, 'AKN1-B', $this->kolektor, $agent);
        $this->makeCollectedPayment($agent, $this->makeInvoice($customer, 100000), 100000);
        $indukBaru = $this->makeUser('kolektor', $this->pop);

        $this->put(route('users.update', $agent), $this->updatePayload($agent, ['parent_collector_id' => $indukBaru->id]))
            ->assertSessionHasErrors('parent_collector_id');

        $this->assertSame($this->kolektor->id, (int) $agent->fresh()->parent_collector_id);
    }

    #[Test]
    public function pindah_induk_melepas_pelanggan_agent(): void
    {
        $agent = $this->makeAgent($this->kolektor, $this->pop);
        $customer = $this->makeCustomer($this->pop, 'AKN1-C', $this->kolektor, $agent);
        $indukBaru = $this->makeUser('kolektor', $this->pop);

        $this->put(route('users.update', $agent), $this->updatePayload($agent, ['parent_collector_id' => $indukBaru->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($indukBaru->id, (int) $agent->fresh()->parent_collector_id);
        $this->assertNull($customer->fresh()->collecting_agent_id);
    }
}
