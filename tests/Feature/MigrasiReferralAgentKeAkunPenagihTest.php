<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Satu Master Agent (rancangan-satu-master-agent.md §5.2): referral pelanggan
 * pindah dari master `agents` ke akun agent penagih lewat tautan
 * `agents.user_id`. Master tanpa akun yang masih punya pelanggan referral
 * WAJIB menggagalkan migrasi — kalau dilewati, referral pelanggan itu hilang
 * diam-diam dan komisi/laporan agent jadi salah tanpa ada yang sadar.
 */
class MigrasiReferralAgentKeAkunPenagihTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_12_120000_add_referral_agent_user_id_to_customers_table.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    /**
     * Pasang referral lama (kolom `agent_id`) lalu ulangi migrasi dari nol:
     * RefreshDatabase sudah menjalankannya di DB kosong, jadi di-down dulu.
     */
    private function rerunMigration(): void
    {
        $migration = $this->migration();
        $migration->down();
        $migration->up();
    }

    #[Test]
    public function referral_tertaut_dipindah_ke_akun_agent(): void
    {
        $pop = $this->makePop('MRA1');
        $akun = $this->makeAgent($this->makeUser('kolektor', $pop), $pop);
        $master = Agent::create(['code' => 'AGT-TAUT', 'name' => 'Mitra Tertaut', 'is_active' => true, 'user_id' => $akun->id]);
        $customer = $this->makeCustomer($pop, 'MRA1-01');
        DB::table('customers')->where('id', $customer->id)->update(['agent_id' => $master->id]);

        $this->rerunMigration();

        $this->assertSame($akun->id, (int) DB::table('customers')->where('id', $customer->id)->value('referral_agent_user_id'));
        $this->assertSame($akun->id, Customer::find($customer->id)->referralAgent->id);
    }

    #[Test]
    public function migrasi_gagal_kalau_ada_referral_ke_master_tanpa_akun(): void
    {
        $pop = $this->makePop('MRA2');
        $master = Agent::create(['code' => 'AGT-LEPAS', 'name' => 'Mitra Tanpa Akun', 'is_active' => true]);
        foreach (['MRA2-01', 'MRA2-02'] as $code) {
            $id = $this->makeCustomer($pop, $code)->id;
            DB::table('customers')->where('id', $id)->update(['agent_id' => $master->id]);
        }

        $migration = $this->migration();
        $migration->down();

        try {
            $migration->up();
            $this->fail('Migrasi seharusnya gagal.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('AGT-LEPAS', $e->getMessage());
            $this->assertStringContainsString('2 pelanggan', $e->getMessage());
        }
    }

    #[Test]
    public function master_tanpa_akun_yang_tak_punya_pelanggan_tidak_menggagalkan(): void
    {
        Agent::create(['code' => 'AGT-KOSONG', 'name' => 'Mitra Tanpa Pelanggan', 'is_active' => true]);

        $this->rerunMigration();

        $this->assertTrue(Schema::hasColumn('customers', 'referral_agent_user_id'));
    }

    #[Test]
    public function perintah_cek_melaporkan_referral_tanpa_akun(): void
    {
        $this->artisan('app:cek-referral-agent-tanpa-akun')->assertExitCode(0);

        $pop = $this->makePop('MRA3');
        $master = Agent::create(['code' => 'AGT-CEK', 'name' => 'Mitra Cek', 'is_active' => true]);
        $id = $this->makeCustomer($pop, 'MRA3-01')->id;
        DB::table('customers')->where('id', $id)->update(['agent_id' => $master->id]);

        $this->artisan('app:cek-referral-agent-tanpa-akun')
            ->expectsOutputToContain('AGT-CEK')
            ->assertExitCode(1);
    }
}
