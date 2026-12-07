<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\CollectorDeposit;
use App\Models\Invoice;
use App\Models\Payment;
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
 * Undo §7.1 (rancangan-agent-penagih.md): kolektor menolak pembayaran agent
 * yang salah input — selama setoran agent itu belum ia verifikasi. Aturannya
 * satu sumber dengan penolakan admin (PaymentRejectionService).
 */
class KolektorTolakPembayaranAgentTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $kolektor;

    private User $agent;

    private Invoice $invoice;

    private Payment $payment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->travelTo('2026-06-20 10:00:00');
        $this->pop = $this->makePop('KTP1');
        $this->kolektor = $this->makeUser('kolektor', $this->pop);
        $this->agent = $this->makeAgent($this->kolektor, $this->pop);
        $customer = $this->makeCustomer($this->pop, 'KTP1-A', $this->kolektor, $this->agent);
        $this->invoice = $this->makeInvoice($customer, 150000);
        $this->payViaWorklist($this->agent, $this->invoice, 150000)->assertSessionHasNoErrors();
        $this->payment = Payment::where('collected_by', $this->agent->id)->firstOrFail();
    }

    private function reject(User $actor, ?Payment $payment = null, ?User $agent = null, array $data = ['reject_reason' => 'Salah pelanggan, seharusnya Bu Sari'])
    {
        return $this->actingAs($actor)->post(route('agent-worksheet.payments.reject', [
            'agent' => ($agent ?? $this->agent)->id,
            'payment' => ($payment ?? $this->payment)->id,
        ]), $data);
    }

    #[Test]
    public function kolektor_tolak_pembayaran_agent_belum_diverifikasi(): void
    {
        Notification::fake();

        $this->reject($this->kolektor)
            ->assertRedirect(route('agent-worksheet.show', ['agent' => $this->agent->id, 'tab' => 'sudah_bayar']))
            ->assertSessionHasNoErrors();

        $this->assertSame(PaymentStatus::DITOLAK, $this->payment->fresh()->payment_status);
        $this->assertSame($this->kolektor->id, (int) $this->payment->fresh()->rejected_by);
        $this->assertSame(InvoiceStatus::BELUM_DIBAYAR, $this->invoice->fresh()->invoice_status);
        $this->assertEquals(0, app(CollectorBalanceService::class)->balance($this->agent));
        Notification::assertSentTo($this->agent, AppNotification::class);
    }

    #[Test]
    public function kolektor_boleh_tolak_saat_setoran_agent_masih_menunggu(): void
    {
        $this->actingAs($this->agent)->post(route('collector-worklist.deposit'))->assertSessionHasNoErrors();

        $this->reject($this->kolektor)->assertSessionHasNoErrors();

        $this->assertSame(PaymentStatus::DITOLAK, $this->payment->fresh()->payment_status);
    }

    #[Test]
    public function kolektor_tidak_bisa_tolak_setelah_setoran_agent_diverifikasi(): void
    {
        $this->actingAs($this->agent)->post(route('collector-worklist.deposit'));
        $deposit = CollectorDeposit::where('collector_id', $this->agent->id)->firstOrFail();
        $this->actingAs($this->kolektor)
            ->post(route('collector-deposits.verify', $deposit), ['declared_amount' => '150.000'])
            ->assertSessionHasNoErrors();

        $this->reject($this->kolektor)->assertSessionHasErrors('reject_reason');

        $this->assertSame(PaymentStatus::VALID, $this->payment->fresh()->payment_status);
    }

    #[Test]
    public function kolektor_tidak_bisa_tolak_pembayaran_agent_kolektor_lain(): void
    {
        $kolektorLain = $this->makeUser('kolektor', $this->pop);

        $this->reject($kolektorLain)->assertNotFound();

        // Agent miliknya sendiri di URL, tapi pembayaran milik agent lain.
        $agentLain = $this->makeAgent($kolektorLain, $this->pop);
        $this->reject($kolektorLain, $this->payment, $agentLain)->assertNotFound();

        $this->assertSame(PaymentStatus::VALID, $this->payment->fresh()->payment_status);
    }

    #[Test]
    public function alasan_wajib(): void
    {
        $this->reject($this->kolektor, data: ['reject_reason' => ''])->assertSessionHasErrors('reject_reason');

        $this->assertSame(PaymentStatus::VALID, $this->payment->fresh()->payment_status);
    }

    #[Test]
    public function tab_sudah_bayar_menampilkan_tombol_tolak(): void
    {
        $this->actingAs($this->kolektor)
            ->get(route('agent-worksheet.show', ['agent' => $this->agent, 'tab' => 'sudah_bayar']))
            ->assertOk()
            ->assertSee('Pelanggan KTP1-A')
            ->assertSee('action="'.route('agent-worksheet.payments.reject', ['agent' => $this->agent->id, 'payment' => $this->payment->id]).'"', false);
    }

    #[Test]
    public function admin_tetap_menolak_lewat_halaman_pembayaran(): void
    {
        $admin = $this->makeUser('admin', $this->pop);

        $this->actingAs($admin)
            ->post(route('payments.reject', $this->payment), ['reject_reason' => 'Salah input oleh agent'])
            ->assertRedirect(route('payments.show', $this->payment->id))
            ->assertSessionHasNoErrors();

        $this->assertSame(PaymentStatus::DITOLAK, $this->payment->fresh()->payment_status);
    }
}
