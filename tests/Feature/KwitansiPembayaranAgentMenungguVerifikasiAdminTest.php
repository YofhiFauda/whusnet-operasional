<?php

namespace Tests\Feature;

use App\Models\CollectorDeposit;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Kwitansi = dokumen KANTOR (keputusan user 2026-08-08): terbit sesudah uang
 * diperiksa kantor. Untuk pembayaran agent, "diperiksa kolektor" belum cukup —
 * uangnya baru sampai kantor lewat setoran kolektor yang diverifikasi admin
 * (rancangan-agent-penagih.md §6.6).
 */
class KwitansiPembayaranAgentMenungguVerifikasiAdminTest extends TestCase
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
        $this->pop = $this->makePop('KWA1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
        $this->admin = $this->makeUser('admin', $this->pop);
    }

    /** Agent menagih + setor, kolektor menghitung. */
    private function agentPaymentCountedByKolektor(): Payment
    {
        $customer = $this->makeCustomer($this->pop, 'KWA1-AG', $this->kolektor, $this->agent);
        $payment = $this->makeCollectedPayment($this->agent, $this->makeInvoice($customer, 100000), 100000);
        $this->actingAs($this->agent)->post(route('collector-worklist.deposit'));
        $deposit = CollectorDeposit::where('collector_id', $this->agent->id)->firstOrFail();
        $this->actingAs($this->kolektor)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '100.000'])
            ->assertSessionHasNoErrors();

        return $payment;
    }

    private function candidateIds(): array
    {
        return $this->actingAs($this->admin)
            ->get(route('collector-worksheet.show', ['collector' => $this->kolektor, 'tab' => 'kwitansi']))
            ->assertOk()
            ->viewData('receiptCandidates')
            ->pluck('id')
            ->all();
    }

    private function printAsAdmin(Payment $payment)
    {
        return $this->actingAs($this->admin)
            ->post(route('payment-receipts.print', $this->kolektor), ['payment_ids' => [$payment->id]]);
    }

    #[Test]
    public function kwitansi_agent_belum_tampil_saat_baru_diverifikasi_kolektor(): void
    {
        $payment = $this->agentPaymentCountedByKolektor();

        $this->assertNotContains($payment->id, $this->candidateIds());
        $this->printAsAdmin($payment)->assertNotFound();

        // Sudah diteruskan ke admin tapi admin belum menghitung — tetap belum.
        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();
        $this->assertNotContains($payment->id, $this->candidateIds());
        $this->printAsAdmin($payment)->assertNotFound();
    }

    #[Test]
    public function kwitansi_agent_tampil_setelah_setoran_kolektor_diverifikasi_admin(): void
    {
        $payment = $this->agentPaymentCountedByKolektor();
        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'));
        $kolektorDeposit = CollectorDeposit::where('collector_id', $this->kolektor->id)->firstOrFail();
        $this->actingAs($this->admin)
            ->post(route('collector-deposits.verify', $kolektorDeposit), ['declared_amount' => '100.000'])
            ->assertSessionHasNoErrors();

        $this->assertContains($payment->id, $this->candidateIds());
        $this->printAsAdmin($payment)->assertOk()->assertSee($payment->payment_number);
    }

    #[Test]
    public function kwitansi_kolektor_tetap_seperti_dulu(): void
    {
        $customer = $this->makeCustomer($this->pop, 'KWA1-OWN', $this->kolektor);
        $payment = $this->makeCollectedPayment($this->kolektor, $this->makeInvoice($customer, 80000), 80000);
        $this->actingAs($this->kolektor)->post(route('collector-worklist.deposit'));
        $deposit = CollectorDeposit::where('collector_id', $this->kolektor->id)->firstOrFail();

        $this->assertNotContains($payment->id, $this->candidateIds());
        $this->printAsAdmin($payment)->assertNotFound();

        $this->actingAs($this->admin)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '80.000'])
            ->assertSessionHasNoErrors();

        $this->assertContains($payment->id, $this->candidateIds());
        $this->printAsAdmin($payment)->assertOk();
    }
}
