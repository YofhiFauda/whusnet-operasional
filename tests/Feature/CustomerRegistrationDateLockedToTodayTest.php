<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\Pop;
use App\Models\Village;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tanggal Registrasi di form Registrasi biasa dikunci ke hari ini — dulu
 * input date bebas, jadi tanggal daftar bisa dimundurkan/dimajukan. Bypass
 * tetap bebas (field-nya = Tanggal Aktivasi), dijaga CustomerBypassTest.
 */
class CustomerRegistrationDateLockedToTodayTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function form_registrasi_merender_tanggal_registrasi_readonly(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $html = $this->get(route('customers.create'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<input type="date" name="registration_date"[^>]*value="'.today()->format('Y-m-d').'"[^>]*readonly/',
            $html,
        );
    }

    #[Test]
    public function form_bypass_tetap_bisa_mengisi_tanggal_aktivasi(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $html = $this->get(route('customers.bypass.create'))->assertOk()->getContent();

        preg_match('/<input type="date" name="registration_date"[^>]*>/', $html, $match);
        $this->assertNotEmpty($match);
        $this->assertStringNotContainsString('readonly', $match[0]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function tanggalKiriman(): array
    {
        return [
            'dimundurkan' => ['-10 days'],
            'dimajukan' => ['+5 days'],
        ];
    }

    #[Test]
    #[DataProvider('tanggalKiriman')]
    public function tanggal_kiriman_klien_ditimpa_hari_ini(string $offset): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $pop = Pop::create([
            'code' => 'SMN',
            'pop_code' => 'SMN',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Sooko',
            'type' => 'cabang',
            'status' => 'active',
        ]);
        $city = City::firstOrFail();
        $district = District::where('city_id', $city->id)->firstOrFail();
        $village = Village::where('district_id', $district->id)->firstOrFail();

        $this->post(route('customers.store'), [
            'full_name' => 'Tanggal Dikunci',
            'identity_number' => '3502181010900077',
            'gender' => 'Laki-laki',
            'primary_phone' => '08123456789',
            'registration_date' => today()->modify($offset)->format('Y-m-d'),
            'pop_id' => $pop->id,
            'address' => 'Jl. Diponegoro No. 45',
            'city_id' => $city->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'internet_package_id' => InternetPackage::firstOrFail()->id,
            'contract_period_months' => 12,
        ])->assertSessionHasNoErrors();

        $customer = Customer::where('full_name', 'Tanggal Dikunci')->firstOrFail();
        $this->assertSame(today()->format('Y-m-d'), $customer->registration_date->format('Y-m-d'));
    }
}
