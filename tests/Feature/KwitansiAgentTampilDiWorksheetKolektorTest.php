<?php

namespace Tests\Feature;

use App\Enums\ReceiptStatus;
use App\Models\CollectorDeposit;
use App\Models\Payment;
use App\Models\PaymentReceipt;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Kwitansi pembayaran agent DICETAK dari Worksheet kolektor induknya
 * (Payment::scopeReceiptPrintableFor), tapi daftar & progres unggahannya
 * (PaymentReceipt::scopeForWorksheet) hanya membaca `collected_by = kolektor`
 * — kwitansi agent yang sudah diunggah & tercocokkan hilang dari panel.
 */
class KwitansiAgentTampilDiWorksheetKolektorTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $kolektor;

    private User $agent;

    private User $admin;

    private Payment $agentPayment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->travelTo('2026-06-20 10:00:00');
        $this->pop = $this->makePop('KAW1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
        $this->admin = $this->makeUser('admin', $this->pop);

        $customer = $this->makeCustomer($this->pop, 'KAW1-A', $this->kolektor, $this->agent);
        $this->agentPayment = $this->makeCollectedPayment($this->agent, $this->makeInvoice($customer, 80000), 80000);
        $this->actingAs($this->agent)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
        $deposit = CollectorDeposit::where('collector_id', $this->agent->id)->firstOrFail();
        $this->actingAs($this->kolektor)->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '80000', 'note' => 'ok'])
            ->assertSessionHasNoErrors();

        PaymentReceipt::create([
            'payment_id' => $this->agentPayment->id,
            'pop_id' => $this->pop->id,
            'uploaded_by' => $this->admin->id,
            'original_filename' => 'kwitansi-agent.pdf',
            'path' => 'receipts/kwitansi-agent.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 10,
            'checksum' => str_repeat('a', 64),
            'status' => ReceiptStatus::MATCHED->value,
        ]);
    }

    #[Test]
    public function kwitansi_agent_terhitung_di_worksheet_kolektor_induk(): void
    {
        $this->actingAs($this->admin)
            ->getJson(route('payment-receipts.progress', $this->kolektor))
            ->assertOk()
            ->assertJsonPath('status.matched', 1)
            ->assertJsonPath('total', 1);
    }

    #[Test]
    public function kwitansi_tetap_milik_induk_saat_setor_walau_agent_pindah(): void
    {
        $kolektorBaru = $this->makeUser('kolektor', $this->pop);
        $this->agent->forceFill(['parent_collector_id' => $kolektorBaru->id])->save();

        $this->actingAs($this->admin)
            ->getJson(route('payment-receipts.progress', $this->kolektor))
            ->assertJsonPath('total', 1);
        $this->actingAs($this->admin)
            ->getJson(route('payment-receipts.progress', $kolektorBaru))
            ->assertJsonPath('total', 0);
    }

    #[Test]
    public function kwitansi_agent_tidak_bocor_ke_kolektor_lain(): void
    {
        $kolektorLain = $this->makeUser('kolektor', $this->pop);

        $this->actingAs($this->admin)
            ->getJson(route('payment-receipts.progress', $kolektorLain))
            ->assertJsonPath('total', 0);
    }
}
