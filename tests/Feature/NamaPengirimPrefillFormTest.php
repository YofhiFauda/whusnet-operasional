<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsCollectorMonthlyScenario;
use Tests\TestCase;

/**
 * Form Catat Pembayaran & Modal Bayar Cepat terisi Nama Pengirim terakhir
 * pelanggan, dan input-nya TETAP bisa diedit (keputusan user 2026-12-15:
 * "tidak perlu disable form, selalu tampilkan agar editable").
 */
class NamaPengirimPrefillFormTest extends TestCase
{
    use BuildsCollectorMonthlyScenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-20 10:00:00'));
        $this->seedBase();
    }

    #[Test]
    public function form_catat_pembayaran_terisi_nama_pengirim_terakhir_dan_editable(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->makePop('Region Prefill');
        $customer = $this->makeCustomer($pop);
        $customer->forceFill(['last_sender_name' => 'Ayu Lestari'])->saveQuietly();
        $invoice = $this->makeInvoice($pop, '2026-06', 150000, customer: $customer);

        $html = $this->actingAs($admin)
            ->get(route('invoices.payments.create', $invoice->id))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*id="sender_name"[^>]*value="Ayu Lestari"/s', $html);
        preg_match('/<input[^>]*id="sender_name"[^>]*>/s', $html, $match);
        $this->assertStringNotContainsString('readonly', $match[0]);
    }

    #[Test]
    public function input_lama_old_menang_atas_prefill(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->makePop('Region Prefill Old');
        $customer = $this->makeCustomer($pop);
        $customer->forceFill(['last_sender_name' => 'Ayu Lestari'])->saveQuietly();
        $invoice = $this->makeInvoice($pop, '2026-06', 150000, customer: $customer);

        $this->actingAs($admin)
            ->withSession(['_old_input' => ['sender_name' => 'Ketikan Admin']])
            ->get(route('invoices.payments.create', $invoice->id))
            ->assertOk()
            ->assertSee('value="Ketikan Admin"', false)
            ->assertDontSee('value="Ayu Lestari"', false);
    }

    #[Test]
    public function json_invoice_untuk_bayar_cepat_memuat_nama_pengirim_terakhir(): void
    {
        $admin = $this->loginAsAdmin();
        $pop = $this->makePop('Region Prefill JSON');
        $customer = $this->makeCustomer($pop);
        $customer->forceFill(['last_sender_name' => 'Ayu Lestari'])->saveQuietly();
        $invoice = $this->makeInvoice($pop, '2026-06', 150000, customer: $customer);

        $this->actingAs($admin)
            ->getJson(route('invoices.show', $invoice->id))
            ->assertOk()
            ->assertJsonPath('customer.last_sender_name', 'Ayu Lestari');
    }

    #[Test]
    public function modal_bayar_cepat_mengisi_input_dari_json(): void
    {
        $admin = $this->loginAsAdmin();
        // Penjaga regresi JS tanpa browser: callback fetch modal harus
        // menyalin last_sender_name ke input, bukan membiarkannya kosong.
        $this->actingAs($admin)
            ->get(route('invoices.index'))
            ->assertOk()
            ->assertSee("getElementById('qp-sender-name').value = (data.customer && data.customer.last_sender_name) || ''", false);
    }
}
