<?php

namespace Tests\Feature;

use App\Enums\InvoiceType;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Pop;
use Database\Seeders\InternetPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Fasilitas (masjid, dll.) dari legacy: layanan AKTIF, paket `default`, harga 0.
 * Mereka harus tetap aktif tapi tidak pernah kena tagihan BULANAN otomatis.
 * Kontrol (pelanggan berharga > 0) dipasang di kasus yang sama supaya tes ini
 * membuktikan generator benar-benar jalan — bukan kebetulan tidak ada yang tertagih.
 */
class FasilitasTagihanNolTidakTerbitBulananTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(InternetPackageSeeder::class);
    }

    private function makeService(Pop $pop, string $customerCode, float $monthlyPrice): Customer
    {
        $customer = Customer::create([
            'customer_code' => $customerCode,
            'full_name' => 'Pelanggan '.$customerCode,
            'primary_phone' => '0811'.substr($customerCode, -7),
            'registration_date' => now()->subYears(2),
            'pop_id' => $pop->id,
            'status' => 'active',
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => InternetPackage::first()->id,
            'service_status' => 'aktif',
            'billing_cycle' => 'monthly',
            'package_name_snapshot' => 'Paket Test',
            'monthly_price' => $monthlyPrice,
            'total_monthly_bill' => $monthlyPrice,
            'activation_date' => now()->subYears(2),
        ]);

        return $customer;
    }

    #[Test]
    public function layanan_harga_nol_tidak_menerbitkan_tagihan_bulanan_sementara_pelanggan_berbayar_tetap_ditagih(): void
    {
        $pop = Pop::create([
            'code' => 'SLH-FAS',
            'pop_code' => 'SLHFAS',
            'registration_prefix' => 'E',
            'cid_prefix' => 'E',
            'name' => 'Region Slahung Fasilitas',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $fasilitas = $this->makeService($pop, 'E00RQ000509', 0);
        $pelangganBayar = $this->makeService($pop, 'E00RQ000510', 150000);

        $targetPeriod = now()->addMonth()->format('Y-m');

        // Layanan Rp0 harus DILEWATI (guard), bukan dicoba lalu gagal di builder baris
        // (rollback + "Gagal generate" di log). Tanpa assert ini tes tidak membedakan keduanya.
        $this->artisan('billing:generate-monthly-invoices', ['--period' => $targetPeriod])
            ->assertExitCode(0)
            ->doesntExpectOutputToContain('Gagal generate invoice');

        // Fasilitas: layanan tetap aktif, tapi TIDAK ada invoice sama sekali.
        $this->assertSame('active', $fasilitas->fresh()->status);
        $this->assertSame(0, Invoice::where('customer_id', $fasilitas->id)->count());

        // Kontrol: pelanggan berharga 150.000 wajib dapat tagihan BULANAN periode itu.
        $tagihanBayar = Invoice::where('customer_id', $pelangganBayar->id)->first();
        $this->assertNotNull($tagihanBayar);
        $this->assertSame(InvoiceType::BULANAN->value, $tagihanBayar->invoice_type->value ?? $tagihanBayar->invoice_type);
    }
}
