<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsCollectorMonthlyScenario;
use Tests\TestCase;

/**
 * ADHOC-351 (K9) — Modal Bayar Cepat ikut mendapat diskon. Modal membaca
 * JSON `invoices.show()` untuk tahu eligible/tidak (satu sumber dengan
 * Form Bayar penuh), lalu POST ke `invoices.payments.store` yang sama —
 * tidak ada route baru.
 */
class ModalBayarCepatDiskonTest extends TestCase
{
    use BuildsCollectorMonthlyScenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-20 10:00:00'));
        $this->seedBase();
    }

    public function test_json_invoice_show_membawa_field_eligibility_diskon(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->makePop('POP-Modal-Eligible');
        $invoice = $this->makeInvoice($pop, '2026-06', 150000);

        $response = $this->actingAs($admin)
            ->getJson(route('invoices.show', $invoice->id));

        $response->assertOk();
        $response->assertJson([
            'discount_eligible' => true,
            'discount_period_locked' => false,
        ]);
    }

    public function test_json_invoice_show_tidak_eligible_untuk_tagihan_sudah_dibayar(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->makePop('POP-Modal-NotEligible');
        $invoice = $this->makeInvoice($pop, '2026-06', 150000);
        $this->makePayment($invoice, 50000, '2026-06-13');

        $response = $this->actingAs($admin)
            ->getJson(route('invoices.show', $invoice->id));

        $response->assertOk();
        $response->assertJson(['discount_eligible' => false]);
        $this->assertNotNull($response->json('discount_ineligible_reason'));
    }

    public function test_modal_bayar_cepat_submit_diskon_via_json_memotong_tagihan(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->makePop('POP-Modal-Submit');
        $invoice = $this->makeInvoice($pop, '2026-06', 150000);

        $response = $this->actingAs($admin)
            ->postJson(route('invoices.payments.store', $invoice->id), [
                'payment_date' => '2026-06-13',
                'payment_method' => 'cash',
                'amount' => 130000,
                'discount' => 20000,
                'discount_reason' => 'Promo via modal cepat',
            ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'discount' => 20000,
            'total_amount' => 130000,
            'invoice_status' => 'lunas',
        ]);
    }

    public function test_helpdesk_tanpa_invoices_update_tidak_lihat_eligible_di_json(): void
    {
        $role = Role::where('name', 'Helpdesk')->firstOrFail();
        $helpdesk = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $this->giveAllPopScope($helpdesk);
        $pop = $this->makePop('POP-Modal-Helpdesk');
        $invoice = $this->makeInvoice($pop, '2026-06', 150000);

        $response = $this->actingAs($helpdesk)->getJson(route('invoices.show', $invoice->id));

        $response->assertOk();
        $response->assertJson(['discount_eligible' => false]);
    }
}
