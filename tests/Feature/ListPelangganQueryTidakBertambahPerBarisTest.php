<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerTechnicalDetail;
use App\Models\Person;
use App\Models\Pop;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regresi audit Lighthouse List Pelanggan (2026-11-24).
 *
 * Tiap baris List Pelanggan memanggil `Customer::dataCompleteness()` (kolom
 * Berkas + atribut `data-completeness-pct` tombol Aksi), dan
 * `CustomerValidationService::validate()` melakukan `loadMissing()` ke
 * `customerTechnicalDetail` + `person`. Dua relasi itu dulu TIDAK ikut
 * di-eager-load di RendersCustomerList, jadi tiap baris menembak 2 query
 * sendiri (10 baris = 20 query tambahan, 100 baris = 200).
 *
 * Sekalian: `select()` list dulu tidak memuat kolom yang dipakai hitung
 * kelengkapan (latitude/longitude/ont_sn/odp_code/olt_code/vlan_id), sehingga
 * persen "Berkas" di list lebih rendah dari persen di halaman Detail untuk
 * pelanggan yang sama.
 */
class ListPelangganQueryTidakBertambahPerBarisTest extends TestCase
{
    use RefreshDatabase;

    private function pop(): Pop
    {
        return Pop::firstOrCreate(['pop_code' => 'C'], [
            'code' => 'C', 'name' => 'Jetis', 'type' => 'cabang', 'status' => 'active',
            'registration_prefix' => 'RQ', 'cid_prefix' => 'C',
        ]);
    }

    private function buatPelangganLengkapRelasi(Pop $pop, int $jumlah): void
    {
        for ($i = 0; $i < $jumlah; $i++) {
            $person = Person::create(['uuid' => (string) Str::uuid()]);
            $customer = Customer::factory()->create([
                'pop_id' => $pop->id,
                'status' => 'active',
                'person_id' => $person->id,
            ]);
            CustomerTechnicalDetail::create(['customer_id' => $customer->id]);
        }
    }

    private function hitungQueryListPelanggan(): int
    {
        // Query log di-reset per request (bukan DB::listen, yang menumpuk
        // listener dan ikut menghitung insert data uji di antara dua request).
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('customers.index', ['per_page' => 25]))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_jumlah_query_list_pelanggan_tidak_bertambah_mengikuti_jumlah_baris(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();
        $pop = $this->pop();

        // Request pemanasan: request pertama ikut mengisi cache permission/
        // role user, jadi jumlah query-nya lebih banyak dari request berikutnya
        // walau barisnya sama — bukan N+1, jangan ikut dibandingkan.
        $this->get(route('customers.index'))->assertOk();

        $this->buatPelangganLengkapRelasi($pop, 2);
        $queryDuaBaris = $this->hitungQueryListPelanggan();

        $this->buatPelangganLengkapRelasi($pop, 6);
        $queryDelapanBaris = $this->hitungQueryListPelanggan();

        $this->assertSame(
            $queryDuaBaris,
            $queryDelapanBaris,
            'Query List Pelanggan bertambah per baris — ada relasi yang di-lazy-load per pelanggan (N+1).'
        );
    }

    public function test_persen_kelengkapan_di_list_sama_dengan_halaman_detail(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();
        $pop = $this->pop();

        // Kolom kelengkapan opsional yang tersimpan langsung di `customers`
        // (bukan di relasi) — persis yang dulu tidak ikut di-select list.
        $customer = Customer::factory()->create([
            'pop_id' => $pop->id,
            'status' => 'active',
            'latitude' => -7.8,
            'longitude' => 111.5,
            'ont_sn' => 'ZTEGTEST0001',
            'odp_code' => 'ODP-01',
            'olt_code' => 'OLT-01',
            'vlan_id' => '100',
        ]);

        $persenDetail = $customer->fresh()->dataCompleteness()['percentage'];

        $this->get(route('customers.index'))
            ->assertOk()
            ->assertSee('data-completeness-pct="'.$persenDetail.'"', false);
    }
}
