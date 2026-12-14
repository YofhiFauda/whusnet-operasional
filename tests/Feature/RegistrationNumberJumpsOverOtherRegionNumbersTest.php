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
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regresi bug prod 2026-12-14: tiga pendaftar baru Caruban dapat REQ ID
 * RQ000412, RQ000580, RQ000581 padahal REQ ID tertinggi Caruban hasil migrasi
 * cuma RQ000385.
 *
 * Akar: `Pop::generateRegistrationNumber()` menentukan cakupan cek "nomor
 * sudah dipakai?" dengan `parent_id ?? id`. Di hierarki prod
 * (Pusat > Region > POP) `parent_id` sebuah Region = Pusat, jadi cek bentrok
 * mencakup pelanggan SEMUA Region — nomor yang dipakai Siman (386–411,
 * 413–579) dilompati Caruban. Counter per Region, unique per Region, tapi cek
 * bentroknya global: setengah-setengah.
 *
 * Data di sini meniru kondisi prod itu persis (nomor Siman bolong di 412),
 * dan pendaftaran lewat jalur nyata `POST /customers`, bukan memanggil
 * generator langsung.
 */
class RegistrationNumberJumpsOverOtherRegionNumbersTest extends TestCase
{
    use RefreshDatabase;

    private Pop $caruban;

    private Pop $siman;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $pusat = Pop::create([
            'code' => 'CNX', 'pop_code' => 'CNX', 'name' => 'CONNEXA',
            'type' => 'pusat', 'status' => 'active',
        ]);

        $this->caruban = Pop::create([
            'code' => 'CRB', 'pop_code' => 'I', 'name' => 'Caruban',
            'registration_prefix' => 'RQ', 'cid_prefix' => 'I',
            'type' => 'cabang', 'status' => 'active', 'parent_id' => $pusat->id,
        ]);

        $this->siman = Pop::create([
            'code' => 'SMN', 'pop_code' => 'D', 'name' => 'Siman',
            'registration_prefix' => 'RQ', 'cid_prefix' => 'D',
            'type' => 'cabang', 'status' => 'active', 'parent_id' => $pusat->id,
        ]);

        // Hasil migrasi legacy Caruban: REQ ID tertinggi RQ000385.
        foreach (range(370, 385) as $n) {
            $this->legacyCustomer($this->caruban, $n);
        }

        // Hasil migrasi legacy Siman: 370–579 terpakai, 412 bolong — sama
        // dengan hasil query prod yang membuat Caruban mendarat di 412 lalu 580.
        foreach (range(370, 579) as $n) {
            if ($n !== 412) {
                $this->legacyCustomer($this->siman, $n);
            }
        }
    }

    #[Test]
    public function pendaftar_baru_caruban_lanjut_dari_nomor_caruban_sendiri_bukan_melompati_nomor_siman(): void
    {
        $codes = [];
        foreach (['Heni Fitriana', 'Sutrisno Tahu', 'Siti Maria Ulfa'] as $i => $name) {
            $codes[] = $this->register($this->caruban, $name, $i)->customer_code;
        }

        // Kode lama menghasilkan RQ000412, RQ000580, RQ000581 (persis prod).
        $this->assertSame(['RQ000386', 'RQ000387', 'RQ000388'], $codes);

        $first = Customer::where('full_name', 'Heni Fitriana')->firstOrFail();
        $this->assertSame($this->caruban->id, $first->pop_id);
        $this->assertSame('I00RQ000386', $first->display_id);
    }

    #[Test]
    public function region_lain_tetap_lanjut_dari_nomor_tertingginya_sendiri(): void
    {
        $this->register($this->caruban, 'Heni Fitriana', 0);
        $siman = $this->register($this->siman, 'Pendaftar Siman', 1);

        // Siman tertinggi 579 → 580; bolong 412 milik Siman sendiri tidak
        // diisi mundur.
        $this->assertSame('RQ000580', $siman->customer_code);

        // RQ000386 kini dipakai dua Region (legacy Siman + pendaftar baru
        // Caruban) — sah, karena unik per Region dan CID-nya beda prefix.
        $this->assertEqualsCanonicalizing(
            [$this->caruban->id, $this->siman->id],
            Customer::where('customer_code', 'RQ000386')->pluck('pop_id')->all(),
        );
    }

    private function legacyCustomer(Pop $region, int $number): void
    {
        Customer::factory()->create([
            'pop_id' => $region->id,
            'customer_code' => sprintf('RQ%06d', $number),
            'old_request_id' => sprintf('RQ%06d', $number),
            'status' => 'active',
        ]);
    }

    private function register(Pop $region, string $name, int $i): Customer
    {
        $city = City::firstOrFail();
        $district = District::where('city_id', $city->id)->firstOrFail();
        $village = Village::where('district_id', $district->id)->firstOrFail();

        $this->post('/customers', [
            'full_name' => $name,
            'identity_number' => '35021810109000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'gender' => 'Perempuan',
            'primary_phone' => '0812345678'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'registration_date' => '2026-12-14',
            'pop_id' => $region->id,
            'address' => 'Jl. Raya Caruban No. '.($i + 1),
            'latitude' => '-7.5500000',
            'longitude' => '111.6500000',
            'city_id' => $city->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'internet_package_id' => InternetPackage::firstOrFail()->id,
            'contract_period_months' => 12,
            'tax_percent' => 11,
            'status' => 'registered',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Customer::where('full_name', $name)->firstOrFail();
    }
}
