<?php

namespace Tests\Feature;

use App\Enums\CollectorRole;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\SimpleExcel\SimpleExcelReader;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Fase 4 (rancangan-agent-penagih.md): Laporan Bayar Kolektor mengelompokkan
 * pembayaran agent ke kolektor induknya. Sebelumnya agent tak ada di dropdown,
 * filter kolektor hanya membaca `collected_by` miliknya sendiri, dan export
 * memberi label "Kolektor" untuk pembayaran agent.
 */
class LaporanBayarKolektorMenampilkanAgentTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $kolektor;

    private User $agent;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->travelTo('2026-06-20 10:00:00');
        $this->pop = $this->makePop('LBK1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop, ['name' => 'Kolektor Budi']);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
        $this->agent->forceFill(['name' => 'Agent Sari'])->save();
        $this->owner = $this->makeUser('owner', $this->pop);

        $agentCustomer = $this->makeCustomer($this->pop, 'LBK1-A', $this->kolektor, $this->agent);
        $agentCustomer->forceFill(['full_name' => 'Bu Wati Pelanggan Agent'])->save();
        $this->makeCollectedPayment($this->agent, $this->makeInvoice($agentCustomer, 150000), 150000)
            ->forceFill(['collected_by_role' => CollectorRole::AGENT->value])->save();

        $ownCustomer = $this->makeCustomer($this->pop, 'LBK1-K', $this->kolektor);
        $ownCustomer->forceFill(['full_name' => 'Pak Joko Pelanggan Kolektor'])->save();
        $this->makeCollectedPayment($this->kolektor, $this->makeInvoice($ownCustomer, 100000), 100000)
            ->forceFill(['collected_by_role' => CollectorRole::KOLEKTOR->value])->save();

        $otherKolektor = $this->makeUser('kolektor', $this->pop);
        $otherCustomer = $this->makeCustomer($this->pop, 'LBK1-L', $otherKolektor);
        $otherCustomer->forceFill(['full_name' => 'Pelanggan Kolektor Lain'])->save();
        $this->makeCollectedPayment($otherKolektor, $this->makeInvoice($otherCustomer, 90000), 90000);
    }

    private function filters(array $extra = []): array
    {
        return array_merge(['start_date' => '2026-06-01', 'end_date' => '2026-06-30'], $extra);
    }

    #[Test]
    public function filter_kolektor_ikut_menampilkan_pembayaran_agentnya(): void
    {
        $this->actingAs($this->owner)
            ->get(route('reports.collector-payments.index', $this->filters(['collector_id' => $this->kolektor->id])))
            ->assertOk()
            ->assertSee('Pak Joko Pelanggan Kolektor')
            ->assertSee('Bu Wati Pelanggan Agent')
            ->assertSee('Agent Sari')
            ->assertDontSee('Pelanggan Kolektor Lain')
            ->assertViewHas('total', 250000.0);
    }

    #[Test]
    public function induk_dibaca_saat_setor_bukan_induk_sekarang(): void
    {
        // Agent menyetor ke Kolektor Budi, LALU dipindah ke kolektor lain.
        $this->actingAs($this->agent)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
        $kolektorBaru = $this->makeUser('kolektor', $this->pop, ['name' => 'Kolektor Baru']);
        $this->agent->forceFill(['parent_collector_id' => $kolektorBaru->id])->save();

        $this->actingAs($this->owner)
            ->get(route('reports.collector-payments.index', $this->filters(['collector_id' => $this->kolektor->id])))
            ->assertOk()
            ->assertSee('Bu Wati Pelanggan Agent')
            ->assertSee('induk: Kolektor Budi')
            ->assertDontSee('induk: Kolektor Baru');

        $this->actingAs($this->owner)
            ->get(route('reports.collector-payments.index', $this->filters(['collector_id' => $kolektorBaru->id])))
            ->assertOk()
            ->assertDontSee('Bu Wati Pelanggan Agent');
    }

    #[Test]
    public function filter_agent_hanya_pembayaran_agent_itu(): void
    {
        $this->actingAs($this->owner)
            ->get(route('reports.collector-payments.index', $this->filters(['collector_id' => $this->agent->id])))
            ->assertOk()
            ->assertSee('Bu Wati Pelanggan Agent')
            ->assertDontSee('Pak Joko Pelanggan Kolektor')
            ->assertViewHas('total', 150000.0);
    }

    #[Test]
    public function agent_muncul_di_dropdown_dengan_nama_induknya(): void
    {
        $this->actingAs($this->owner)
            ->get(route('reports.collector-payments.index', $this->filters()))
            ->assertOk()
            ->assertSee('Agent Sari (agent Kolektor Budi)');
    }

    #[Test]
    public function baris_agent_menyebut_kolektor_induk(): void
    {
        $this->actingAs($this->owner)
            ->get(route('reports.collector-payments.index', $this->filters()))
            ->assertOk()
            ->assertSee('induk: Kolektor Budi');
    }

    #[Test]
    public function export_memberi_label_agent_dan_kolektor_induk(): void
    {
        $response = $this->actingAs($this->owner)
            ->get(route('reports.collector-payments.export', $this->filters(['collector_id' => $this->kolektor->id])))
            ->assertOk();

        $path = $response->baseResponse->getFile()->getPathname();
        $rows = SimpleExcelReader::create($path, 'xlsx')->getRows()->all();
        $agentRow = collect($rows)->firstWhere('Nama Pelanggan', 'Bu Wati Pelanggan Agent');
        $ownRow = collect($rows)->firstWhere('Nama Pelanggan', 'Pak Joko Pelanggan Kolektor');

        $this->assertSame('Agent', $agentRow['Sumber']);
        $this->assertSame('Agent Sari', $agentRow['Kolektor']);
        $this->assertSame('Kolektor Budi', $agentRow['Kolektor Induk']);
        $this->assertSame('Kolektor', $ownRow['Sumber']);
        $this->assertSame('Kolektor Budi', $ownRow['Kolektor Induk']);
    }
}
