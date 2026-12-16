<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Bug ditemukan lewat uji browser 2026-12-16: halaman Catat Pembayaran
 * teknisi memasang `x-data="technicianPayment({...})"`, padahal fungsi
 * `technicianPayment()` sudah dihapus sejak 5bca726b (form diganti partial
 * collector-pay-*), lalu atribut x-data-nya ikut kembali lewat 345a0c16.
 * Akibatnya tiap tab melempar `ReferenceError: technicianPayment is not
 * defined` di browser. Halaman tetap "jalan" karena tombol bayar tak
 * bergantung pada komponen itu, jadi error-nya diam-diam.
 *
 * Test ini memeriksa kelas bug-nya, bukan nama fungsinya: setiap
 * `x-data="namaFungsi(` di HTML yang dirender wajib punya definisi —
 * entah `function namaFungsi(` / `namaFungsi =` di halaman itu sendiri,
 * atau `Alpine.data('namaFungsi'` / `function namaFungsi(` di resources/js.
 */
class HalamanBayarTeknisiKomponenAlpineYatimTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    public static function tabs(): array
    {
        return [
            'catat tanpa cari' => [['tab' => 'catat']],
            'catat dengan cari' => [['tab' => 'catat', 'search' => 'Pelanggan']],
            'sudah bayar' => [['tab' => 'bayar']],
            'riwayat setoran' => [['tab' => 'setoran']],
        ];
    }

    #[Test]
    #[DataProvider('tabs')]
    public function setiap_komponen_x_data_di_halaman_bayar_teknisi_terdefinisi(array $query): void
    {
        $this->bootAgentScenario();
        $pop = $this->makePop('TPX1');
        $teknisi = $this->makeUser('teknisi', $pop);
        $customer = $this->makeCustomer($pop, 'C-TPX-001');
        $this->makeInvoice($customer, 100000);

        $html = $this->actingAs($teknisi)
            ->get(route('technician-payments.index', $query))
            ->assertOk()
            ->getContent();

        preg_match_all('/x-data="\s*([A-Za-z_$][\w$]*)\s*\(/', $html, $matches);
        $komponen = array_unique($matches[1]);

        $js = collect(Finder::create()->files()->in(resource_path('js'))->name('*.js'))
            ->map(fn ($file) => $file->getContents())
            ->implode("\n");

        foreach ($komponen as $nama) {
            $q = preg_quote($nama, '/');
            $terdefinisi = preg_match("/function\s+{$q}\s*\(|\b{$q}\s*=\s*(function|\()/", $html)
                || preg_match("/Alpine\.data\(\s*['\"]{$q}['\"]|function\s+{$q}\s*\(/", $js);

            $this->assertTrue(
                (bool) $terdefinisi,
                "x-data memanggil {$nama}() tapi fungsinya tidak didefinisikan di halaman maupun resources/js — Alpine akan melempar ReferenceError."
            );
        }
    }
}
