<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Models\Customer;
use App\Models\CustomerPackageChange;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Pop;
use App\Models\RevenueCategory;
use App\Models\RevenueSubcategory;
use App\Services\InvoiceItemBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Keputusan user 2026-12-04: Edit Pelanggan = jalur KOREKSI DATA paket
 * (rekonsiliasi cabang migrasi tak kunjung rampung). Ganti paket dari Edit
 * tidak pernah prorata, dan tagihan BULANAN yang sudah terbit tapi BELUM
 * DIBAYAR SAMA SEKALI (semua periode) ikut disesuaikan ke harga penuh paket
 * baru. Tagihan yang sudah dibayar sebagian/lunas dan tagihan AWAL tidak
 * disentuh. Ganti Paket di tab Paket & Layanan tetap prorata (tidak diuji
 * ulang di sini — lihat CustomerPackageChangeTest).
 *
 * Gejala sebelum perbaikan: paket di Edit berubah, tapi tagihan terbit tetap
 * harga paket lama — admin terpaksa lewat Ganti Paket yang malah prorata.
 */
class EditPelangganGantiPaketSinkronTagihanTanpaProrataTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private InternetPackage $oldPackage;

    private InternetPackage $newPackage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loginAsAdmin();

        $this->pop = Pop::factory()->create(['pop_code' => 'C', 'cid_prefix' => 'C', 'name' => 'CARUBAN']);
        $this->oldPackage = $this->makePackage('PKT-LAMA', 'Net110', 110000);
        $this->newPackage = $this->makePackage('PKT-BARU', 'Net150', 150000);
    }

    private function makePackage(string $code, string $name, int $price): InternetPackage
    {
        return InternetPackage::create([
            'package_code' => $code,
            'name' => $name,
            'category' => 'Home Broadband',
            'package_group' => 'Net',
            'bandwidth_label' => '20 Mbps',
            'monthly_price' => $price,
            'is_active' => true,
        ]);
    }

    /**
     * @return array{0: Customer, 1: CustomerService}
     */
    private function makeCustomerWithService(): array
    {
        $customer = Customer::create([
            'customer_code' => 'RQ'.fake()->unique()->numerify('######'),
            'full_name' => 'Pelanggan Koreksi',
            'primary_phone' => '081234567891',
            'registration_date' => '2026-08-01',
            'status' => 'active',
            'pop_id' => $this->pop->id,
            'internet_package_id' => $this->oldPackage->id,
            'address' => 'Jl. Koreksi No. 1',
        ]);

        $service = CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $this->oldPackage->id,
            'package_name_snapshot' => $this->oldPackage->name,
            'monthly_price' => 110000,
            'discount' => 0,
            'ppn' => 0,
            'total_monthly_bill' => 110000,
            'activation_date' => '2026-08-01',
            'due_date' => '2026-08-10',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        return [$customer, $service];
    }

    private function makeInvoice(Customer $customer, CustomerService $service, string $period, string $type = 'bulanan'): Invoice
    {
        $invoice = Invoice::create([
            'invoice_number' => 'TAG-KOR-'.fake()->unique()->numerify('####'),
            'invoice_type' => $type,
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $this->oldPackage->id,
            'billing_period' => $period,
            'issue_date' => $period.'-01',
            'due_date' => $period.'-10',
            'subtotal' => 110000,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => 110000,
            'paid_amount' => 0,
            'remaining_amount' => 110000,
            'invoice_status' => InvoiceStatus::BELUM_DIBAYAR->value,
        ]);

        app(InvoiceItemBuilder::class)->rebuildFor($invoice, [[
            'category_code' => RevenueCategory::CODE_JASA_LAYANAN_INTERNET,
            'subcategory_code' => RevenueSubcategory::CODE_LANGGANAN_BULANAN,
            'description' => "Langganan {$period}",
            'amount' => 110000,
        ]]);

        return $invoice;
    }

    /**
     * Tagihan yang sudah menerima uang — status & paid_amount di-set langsung
     * (bukan lewat Payment) karena yang diuji cuma "tagihan berbayar tidak
     * disentuh", bukan alur pembayaran.
     */
    private function markPaid(Invoice $invoice, float $paid): Invoice
    {
        $invoice->forceFill([
            'paid_amount' => $paid,
            'remaining_amount' => max(0, (float) $invoice->total_amount - $paid),
            'invoice_status' => $paid >= (float) $invoice->total_amount
                ? InvoiceStatus::LUNAS->value
                : InvoiceStatus::SEBAGIAN->value,
        ])->saveQuietly();

        return $invoice;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Customer $customer, array $overrides = []): array
    {
        return array_merge([
            'full_name' => $customer->full_name,
            'primary_phone' => $customer->primary_phone,
            'registration_date' => $customer->registration_date->toDateString(),
            'pop_id' => $customer->pop_id,
            'status' => $customer->status,
            'internet_package_id' => $this->newPackage->id,
        ], $overrides);
    }

    #[Test]
    public function tagihan_bulanan_belum_dibayar_semua_periode_ikut_harga_penuh_paket_baru(): void
    {
        [$customer, $service] = $this->makeCustomerWithService();
        $lalu = $this->makeInvoice($customer, $service, now()->subMonth()->format('Y-m'));
        $berjalan = $this->makeInvoice($customer, $service, now()->format('Y-m'));

        $this->put(route('customers.update', $customer->id), $this->payload($customer))
            ->assertSessionHasNoErrors();

        foreach ([$lalu, $berjalan] as $invoice) {
            $invoice->refresh();
            $this->assertSame($this->newPackage->id, $invoice->internet_package_id);
            $this->assertEquals(150000, (float) $invoice->subtotal);
            $this->assertEquals(150000, (float) $invoice->total_amount);
            $this->assertEquals(150000, (float) $invoice->remaining_amount);
            $this->assertSame(InvoiceStatus::BELUM_DIBAYAR, $invoice->invoice_status);

            // Rincian ikut — satu baris langganan sebulan penuh, bukan prorata.
            $items = $invoice->items()->get();
            $this->assertCount(1, $items);
            $this->assertEquals(150000, (float) $items->first()->amount);
            $this->assertSame(RevenueSubcategory::CODE_LANGGANAN_BULANAN, $items->first()->subcategory?->code);
        }

        // Koreksi data, bukan pindah paket: tidak ada jejak prorata & tidak
        // ada Tagihan Upgrade Paket.
        $this->assertSame(0, CustomerPackageChange::count());
        $this->assertSame(2, Invoice::where('customer_id', $customer->id)->count());
    }

    #[Test]
    public function diskon_dan_ppn_layanan_ikut_rumus_generator(): void
    {
        [$customer, $service] = $this->makeCustomerWithService();
        $invoice = $this->makeInvoice($customer, $service, now()->format('Y-m'));

        $this->put(route('customers.update', $customer->id), $this->payload($customer, [
            'discount_amount' => 10000,
            'tax_percent' => 11,
        ]))->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertEquals(150000, (float) $invoice->subtotal);
        $this->assertEquals(10000, (float) $invoice->discount);
        $this->assertEquals(11, (float) $invoice->ppn);
        // (150.000 − 10.000) × 1,11
        $this->assertEquals(155400, (float) $invoice->total_amount);
    }

    #[Test]
    public function tagihan_yang_sudah_dibayar_sebagian_atau_lunas_tidak_disentuh_dan_admin_diberi_peringatan(): void
    {
        [$customer, $service] = $this->makeCustomerWithService();
        $sebagian = $this->markPaid($this->makeInvoice($customer, $service, now()->subMonths(2)->format('Y-m')), 50000);
        $lunas = $this->markPaid($this->makeInvoice($customer, $service, now()->subMonth()->format('Y-m')), 110000);
        $belum = $this->makeInvoice($customer, $service, now()->format('Y-m'));

        $this->put(route('customers.update', $customer->id), $this->payload($customer))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning', fn (string $warning) => str_contains($warning, $sebagian->invoice_number)
                && str_contains($warning, $lunas->invoice_number));

        foreach ([$sebagian, $lunas] as $invoice) {
            $invoice->refresh();
            $this->assertSame($this->oldPackage->id, $invoice->internet_package_id);
            $this->assertEquals(110000, (float) $invoice->total_amount);
        }

        $this->assertEquals(150000, (float) $belum->fresh()->total_amount);
    }

    #[Test]
    public function tagihan_awal_dan_batal_tidak_disentuh(): void
    {
        [$customer, $service] = $this->makeCustomerWithService();
        $awal = $this->makeInvoice($customer, $service, now()->subMonth()->format('Y-m'), 'awal');
        $batal = $this->makeInvoice($customer, $service, now()->format('Y-m'));
        $batal->forceFill(['invoice_status' => InvoiceStatus::BATAL->value])->saveQuietly();

        $this->put(route('customers.update', $customer->id), $this->payload($customer))
            ->assertSessionHasNoErrors();

        $this->assertEquals(110000, (float) $awal->fresh()->total_amount);
        $this->assertSame($this->oldPackage->id, $awal->fresh()->internet_package_id);
        $this->assertEquals(110000, (float) $batal->fresh()->total_amount);
    }

    #[Test]
    public function simpan_ulang_tanpa_ganti_paket_tidak_menyentuh_tagihan(): void
    {
        [$customer, $service] = $this->makeCustomerWithService();
        $invoice = $this->makeInvoice($customer, $service, now()->format('Y-m'));

        // Diskon berubah tapi paket sama → bukan ganti paket, tagihan diam.
        $this->put(route('customers.update', $customer->id), $this->payload($customer, [
            'internet_package_id' => $this->oldPackage->id,
            'discount_amount' => 10000,
        ]))->assertSessionHasNoErrors();

        $this->assertEquals(110000, (float) $invoice->fresh()->total_amount);
    }

    #[Test]
    public function tagihan_pelanggan_lain_tidak_ikut_berubah(): void
    {
        [$customer, $service] = $this->makeCustomerWithService();
        [$other, $otherService] = $this->makeCustomerWithService();
        $otherInvoice = $this->makeInvoice($other, $otherService, now()->format('Y-m'));

        $this->put(route('customers.update', $customer->id), $this->payload($customer))
            ->assertSessionHasNoErrors();

        $this->assertEquals(110000, (float) $otherInvoice->fresh()->total_amount);
    }
}
