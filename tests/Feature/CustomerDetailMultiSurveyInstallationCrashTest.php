<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Pop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bug (ditemukan 2026-12-05 pas investigasi review akhir ADHOC Tab Berkas):
 * `Illuminate\Database\LazyLoadingViolationException: Attempted to lazy
 * load [technician] on model [App\Models\CustomerSurvey]` (atau
 * `CustomerInstallation`) saat Detail Pelanggan dibuka untuk pelanggan
 * dengan >= 2 baris survey/installation (lazim buat pelanggan yang pernah
 * di-survey/dipasang ulang).
 *
 * Root cause: `CustomerController::show()` eager-load
 * 'surveys.technician.role' dkk ke PROPERTY `$customer->surveys` (koleksi
 * yang sudah di-load). Tapi `_survey.blade.php`/`_installation.blade.php`
 * loop pakai relasi sebagai METHOD (`$customer->surveys()->latest()->get()`)
 * — ini query BARU yang hasilnya TIDAK ikut bawa technician/surveyor2/
 * surveyor3 (atau technician2/technician3) yang sudah di-eager-load.
 * Begitu partial akses `$survey->technician` di baris hasil query baru itu,
 * guard `Model::preventLazyLoading()` (aktif di non-production) nge-throw.
 *
 * Fix: pakai koleksi yang SUDAH di-load (`$customer->surveys`/
 * `$customer->installations`, properti bukan method) — konsisten juga
 * sama cara Ringkasan pilih "terbaru" (`sortByDesc('id')`).
 */
class CustomerDetailMultiSurveyInstallationCrashTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer(): Customer
    {
        $pop = Pop::create([
            'code' => 'MULTI-SRV', 'pop_code' => 'MULTISRV', 'registration_prefix' => 'MS', 'cid_prefix' => 'MS',
            'name' => 'Region Multi Survey', 'type' => 'cabang', 'status' => 'active',
        ]);

        $customer = Customer::create([
            'customer_code' => 'C-MULTI-SRV-0001',
            'full_name' => 'Pelanggan Multi Survey',
            'primary_phone' => '081234500001',
            'registration_date' => '2026-05-01',
            'status' => 'waiting_survey',
            'data_completeness_status' => 'perlu_dilengkapi',
            'pop_id' => $pop->id,
            'address' => 'Jl. Multi Survey Test',
        ]);
        CustomerAddress::create([
            'customer_id' => $customer->id,
            'full_address' => 'Jl. Multi Survey Test',
            'village' => 'Desa Test', 'district' => 'Kecamatan Test', 'city' => 'Kota Test', 'province' => 'Jawa Timur',
        ]);

        return $customer;
    }

    public function test_detail_pelanggan_tidak_crash_dengan_dua_baris_survey(): void
    {
        $this->loginAsAdmin();

        $customer = $this->makeCustomer();
        $customer->surveys()->create(['survey_status' => 'completed']);
        $customer->surveys()->create(['survey_status' => 'completed']);

        $this->withoutExceptionHandling();

        $response = $this->get(route('customers.show', $customer->id));

        $response->assertOk();
    }

    public function test_detail_pelanggan_tidak_crash_dengan_dua_baris_installation(): void
    {
        $this->loginAsAdmin();

        $customer = $this->makeCustomer();
        $customer->installations()->create(['installation_status' => 'scheduled']);
        $customer->installations()->create(['installation_status' => 'scheduled']);

        $this->withoutExceptionHandling();

        $response = $this->get(route('customers.show', $customer->id));

        $response->assertOk();
    }
}
