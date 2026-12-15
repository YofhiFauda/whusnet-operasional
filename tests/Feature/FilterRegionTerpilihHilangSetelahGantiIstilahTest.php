<?php

namespace Tests\Feature;

use App\Models\Pop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regresi ADHOC-377 (ganti istilah Cabang → Region, 2026-12-12).
 *
 * Penggantian istilah massal ikut mengubah atribut pemanggil komponen
 * `<x-ui.pop-filter :selected-cabang=…>` jadi `:selected-region=…`, padahal
 * `@props` komponennya tetap `selectedCabang` (identifier kode sengaja tidak
 * di-rename). Akibatnya prop jatuh ke attribute bag, `selectedCabang` selalu
 * koleksi kosong: chip Region terpilih hilang setelah filter diterapkan, dan
 * hidden input `pop_id[]` (dirender dari chip itu) ikut hilang — submit
 * filter berikutnya diam-diam membuang filter Region.
 */
class FilterRegionTerpilihHilangSetelahGantiIstilahTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function halamanDenganFilterRegion(): array
    {
        return [
            'Data Pelanggan' => ['customers.index'],
            'Worksheet Kolektor' => ['collector-worksheet.index'],
        ];
    }

    #[Test]
    #[DataProvider('halamanDenganFilterRegion')]
    public function region_terpilih_tetap_terbawa_ke_komponen_filter(string $routeName): void
    {
        $this->loginAsAdmin();

        $region = Pop::factory()->create(['name' => 'RegionUjiFilterTerpilih', 'type' => 'cabang']);

        $html = $this->get(route($routeName, ['pop_id' => [$region->id]]))
            ->assertOk()
            ->getContent();

        $start = strpos($html, 'x-data="popFilter({');
        $this->assertNotFalse($start, 'Komponen filter Region tidak dirender.');

        $configKomponen = substr($html, $start, strpos($html, 'formId', $start) - $start);

        $this->assertStringContainsString(
            'RegionUjiFilterTerpilih',
            $configKomponen,
            'Region terpilih tidak sampai ke komponen pop-filter — chip & hidden pop_id[] hilang.'
        );
    }
}
