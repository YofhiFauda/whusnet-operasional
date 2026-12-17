<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Pop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Gejala (diagnosa 2026-12-16, docs/plan/rancangan-algoritma-bantu-risiko-rendah.md §1.1):
 * mayoritas HP pelanggan hasil migrasi legacy tersimpan `62812…`, sedangkan
 * staf mengetik `0812…` seperti di WhatsApp. `LIKE '%0812…%'` tidak cocok,
 * sehingga pelanggan dianggap "tidak ada".
 *
 * Assert memakai customer_code, bukan nama/HP yang dicari: kata kunci ikut
 * ditampilkan lagi di kotak pencarian, jadi assertSee(kata kunci) bisa lolos palsu.
 */
class CariPelangganDenganHpAwalanNolMenemukanDataBerawalan62Test extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pop = Pop::firstOrCreate(['pop_code' => 'C'], [
            'code' => 'C', 'name' => 'Jetis', 'type' => 'cabang', 'status' => 'active',
            'registration_prefix' => 'RQ', 'cid_prefix' => 'C',
        ]);
        $this->loginAsAdmin();
    }

    private function customer(array $attr): Customer
    {
        return Customer::factory()->create(array_merge([
            'pop_id' => $this->pop->id,
            'status' => 'active',
        ], $attr));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function formatHp(): array
    {
        return [
            'tersimpan 62, diketik 08' => ['6281234567890', '081234567890'],
            'tersimpan 08, diketik 62' => ['081234567890', '6281234567890'],
            'tersimpan +62, diketik 08 bertanda strip' => ['+6281234567890', '0812-3456-7890'],
            'tersimpan 62, diketik +62 berspasi' => ['6281234567890', '+62 812 3456 7890'],
            'tersimpan tanpa awalan, diketik 08' => ['81234567890', '081234567890'],
        ];
    }

    #[Test]
    #[DataProvider('formatHp')]
    public function hp_ditemukan_lintas_format_awalan(string $tersimpan, string $diketik): void
    {
        $this->customer(['customer_code' => 'RQ000101', 'primary_phone' => $tersimpan]);

        $this->get('/customers?search='.urlencode($diketik))->assertSee('RQ000101');
    }

    #[Test]
    public function hp_lain_tidak_ikut_cocok(): void
    {
        $this->customer(['customer_code' => 'RQ000102', 'primary_phone' => '6281299999999']);

        $this->get('/customers?search=081234567890')->assertDontSee('RQ000102');
    }

    #[Test]
    public function nama_ditemukan_walau_urutan_kata_berbeda(): void
    {
        $this->customer(['customer_code' => 'RQ000103', 'full_name' => 'Masudah Yuni Fitri']);
        $this->customer(['customer_code' => 'RQ000104', 'full_name' => 'Yuni Lestari']);

        $response = $this->get('/customers?search='.urlencode('fitri yuni'));

        $response->assertSee('RQ000103');
        // Tiap kata wajib ada (AND), bukan salah satu (OR).
        $response->assertDontSee('RQ000104');
    }
}
