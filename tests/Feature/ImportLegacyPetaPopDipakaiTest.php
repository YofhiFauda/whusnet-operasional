<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Distribution;
use App\Models\Pop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Gejala yang dijaga (ADHOC-382):
 *
 * 1. Ganti istilah massal ADHOC-377 mengubah opsi `--mini-pop-map` jadi
 *    `--POP-map` padahal kode membaca `option('mini-pop-map')` —
 *    `app:import-legacy-sql` gagal di setiap run. Sebelum ini tidak ada satu
 *    test pun yang memakai opsi peta POP.
 * 2. Importer menempelkan Distribusi ke POP, padahal sejak ADHOC-312
 *    Distribusi milik REGION (`NetworkAssignmentService::distributionBelongsToPop()`
 *    menolak yang menempel ke POP → "Distribusi tidak sesuai Region" sampai
 *    `distributions:backfill-pop-to-cabang` dijalankan). Demi distribusi
 *    tanpa pelanggan, importer juga SELALU membuat POP `{Region}1` tanpa
 *    melihat peta — impor ber-peta (mis. Siman 1:6) memunculkan POP D1
 *    rekaan atau menempel ke D1 milik OLT lain.
 *
 * Fixture `legacy-mini.sql`: semua pelanggan kategori_perangkat_jaringan = 1,
 * distribusi X4A & X4C. Salinan fixture ditambah tabel `kode_kontrol_distribusi`
 * berisi Z9Z yang tidak dipakai pelanggan mana pun.
 */
class ImportLegacyPetaPopDipakaiTest extends TestCase
{
    use RefreshDatabase;

    private string $fixturePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        Pop::create([
            'code' => 'PST',
            'pop_code' => 'PST',
            'name' => 'Pusat',
            'type' => 'pusat',
            'status' => 'active',
            'registration_prefix' => 'RQ',
            'cid_prefix' => 'P',
        ]);

        $dir = storage_path('framework/testing');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        // Importer membaca `file` relatif ke base_path().
        $this->fixturePath = 'storage/framework/testing/legacy-mini-dengan-distribusi-'.getmypid().'.sql';
        file_put_contents(
            base_path($this->fixturePath),
            file_get_contents(base_path('tests/fixtures/legacy-mini.sql'))
                ."\nINSERT INTO `kode_kontrol_distribusi` (`kode`, `nama`, `deskripsi`) VALUES\n"
                ."('X4A', 'ODP X4A', 'Tiang depan balai desa'),\n"
                ."('Z9Z', 'ODP Sisa', 'Belum ada pelanggan');\n"
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->fixturePath) && is_file(base_path($this->fixturePath))) {
            unlink(base_path($this->fixturePath));
        }

        parent::tearDown();
    }

    private function impor(array $opsiTambahan = []): void
    {
        $this->artisan('app:import-legacy-sql', [
            'file' => $this->fixturePath,
            '--branch-code' => 'C',
            '--branch-name' => 'Jetis',
            '--pusat-code' => 'PST',
            ...$opsiTambahan,
        ])->assertExitCode(0);
    }

    #[Test]
    public function kategori_legacy_dipetakan_ke_pop_asli_tanpa_pop_rekaan(): void
    {
        $this->impor(['--mini-pop-map' => '1:6']);

        $region = Pop::where('type', 'cabang')->where('pop_code', 'C')->firstOrFail();
        $popAsli = Pop::where('pop_code', 'C6')->firstOrFail();

        $this->assertSame('mini_pop', $popAsli->type);
        $this->assertSame($region->id, $popAsli->parent_id);
        $this->assertNull(
            Pop::where('pop_code', 'C1')->first(),
            'Nomor legacy "1" dipetakan ke 6 — POP C1 tidak boleh ikut dibuat.'
        );

        $pelanggan = Customer::where('pop_id', $region->id)->get();
        $this->assertNotEmpty($pelanggan);
        $this->assertSame([$popAsli->id], $pelanggan->pluck('mini_pop_id')->unique()->values()->all());
    }

    #[Test]
    public function tanpa_peta_nomor_kategori_legacy_dipakai_apa_adanya(): void
    {
        $this->impor();

        $pop = Pop::where('pop_code', 'C1')->firstOrFail();
        $this->assertSame([$pop->id], Customer::where('pop_id', $pop->parent_id)->pluck('mini_pop_id')->unique()->values()->all());
    }

    #[Test]
    public function semua_distribusi_hasil_impor_milik_region_termasuk_yang_tanpa_pelanggan(): void
    {
        $this->impor(['--mini-pop-map' => '1:6']);

        $region = Pop::where('type', 'cabang')->where('pop_code', 'C')->firstOrFail();

        $distribusi = Distribution::whereIn('code', ['X4A', 'X4C', 'Z9Z'])->get()->keyBy('code');
        $this->assertSame(['X4A', 'X4C', 'Z9Z'], $distribusi->keys()->sort()->values()->all());

        foreach ($distribusi as $kode => $d) {
            $this->assertSame($region->id, $d->pop_id, "Distribusi {$kode} harus milik Region, bukan POP (ADHOC-312).");
        }

        $this->assertSame('ODP Sisa', $distribusi['Z9Z']->name);
    }

    #[Test]
    public function pelanggan_hasil_impor_tersambung_ke_distribusinya(): void
    {
        $this->impor(['--mini-pop-map' => '1:6']);

        $region = Pop::where('type', 'cabang')->where('pop_code', 'C')->firstOrFail();
        $pelanggan = Customer::where('pop_id', $region->id)->whereNotNull('distribution_id')->with('distribution')->get();

        $this->assertNotEmpty($pelanggan, 'Pelanggan legacy harus tetap tersambung ke Distribusinya.');
        foreach ($pelanggan as $c) {
            $this->assertSame($region->id, $c->distribution->pop_id);
        }
    }
}
