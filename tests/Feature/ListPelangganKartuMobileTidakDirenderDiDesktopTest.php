<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Pop;
use App\Services\CustomerValidationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresi audit Lighthouse List Pelanggan (2026-11-24): tabel desktop DAN
 * kartu mobile dulu sama-sama masuk DOM (±2.300 node untuk 10 baris), dan
 * kelengkapan data dihitung 2× per baris (sekali tiap tampilan).
 *
 * Sekarang kartu dibungkus <template> yang baru dipasang di layar <1024px,
 * dan kelengkapan dihitung sekali per pelanggan.
 */
class ListPelangganKartuMobileTidakDirenderDiDesktopTest extends TestCase
{
    use RefreshDatabase;

    private function pop(): Pop
    {
        return Pop::firstOrCreate(['pop_code' => 'C'], [
            'code' => 'C', 'name' => 'Jetis', 'type' => 'cabang', 'status' => 'active',
            'registration_prefix' => 'RQ', 'cid_prefix' => 'C',
        ]);
    }

    public function test_kartu_mobile_dibungkus_template_dan_dipasang_hanya_di_layar_kecil(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();
        Customer::factory()->create(['pop_id' => $this->pop()->id, 'status' => 'active', 'full_name' => 'Pelanggan Kartu']);

        $html = $this->get(route('customers.index'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('#<template id="customer-cards-template">(.*?)</template>#s', $html, $match));
        // Isi kartu (tombol Detail Pelanggan per pelanggan) ada di dalam template.
        $this->assertStringContainsString('Pelanggan Kartu', $match[1]);
        $this->assertStringContainsString('onclick="openActionsModal(this)"', $match[1]);
        // Pemasangan sinkron, ambangnya sama dengan breakpoint lg: (1024px).
        $this->assertStringContainsString("window.matchMedia('(max-width: 1023.98px)')", $html);
        $this->assertStringContainsString('template.content.cloneNode(true)', $html);
    }

    public function test_modal_halaman_list_ditunda_di_template_sampai_dibuka(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $html = $this->get(route('customers.index'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('#<template id="customer-list-modals-template">(.*)</template>#s', $html, $match));
        foreach (['id="actions-modal"', 'id="package-change-modal-wrapper"', 'id="termination-modal-wrapper"', 'id="network-modal-wrapper"'] as $modal) {
            $this->assertStringContainsString($modal, $match[1], "{$modal} harus di dalam template modal.");
        }

        // Semua pembuka modal memasang template dulu.
        $module = file_get_contents(resource_path('js/customer-list.js'));
        foreach (['openActionsModal(button)', 'openPackageChangeModal(', 'openTerminationModal()', 'showModalToast(msg)'] as $opener) {
            $this->assertMatchesRegularExpression(
                '/function '.preg_quote($opener, '/').'[^{]*\{\s*ensureModalsMounted\(\);/',
                $module,
                "{$opener} tidak memanggil ensureModalsMounted() — modal masih di <template>."
            );
        }
        $this->assertStringContainsString('window.ensureCustomerListModals();', $html);
    }

    public function test_modal_pintasan_layout_ditunda_di_template_sampai_dibuka(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $html = $this->get(route('customers.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<template id="shortcuts-modal-template">\s*<div id="shortcutsModal"#', $html);
        $this->assertStringContainsString("document.getElementById('shortcuts-modal-template')", $html);
    }

    public function test_kelengkapan_data_dihitung_sekali_per_pelanggan(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();
        $pop = $this->pop();
        Customer::factory()->count(3)->create(['pop_id' => $pop->id, 'status' => 'active']);

        $counter = new class extends CustomerValidationService
        {
            public int $calls = 0;

            public function validate(Customer $customer): array
            {
                $this->calls++;

                return parent::validate($customer);
            }
        };
        $this->app->instance(CustomerValidationService::class, $counter);

        $this->get(route('customers.index'))->assertOk();

        $this->assertSame(3, $counter->calls);
    }
}
