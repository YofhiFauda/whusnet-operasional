<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\InternetPackage;
use App\Models\Pop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Dump legacy menulis `paket.SPEEDDOWN`/`SPEEDUP` dengan satuan campur: mayoritas
 * kbps (5000 = 5 Mbps), tapi sebagian paket sudah dalam Mbps (13 = 13 Mbps).
 * Importer dulu selalu membagi 1000, sehingga "Corporate 100 Mbps" tersimpan
 * 0,10 Mbps dan "Whus 1" 0,013 Mbps (dev Jetis, 10 paket, ditemukan
 * 2026-12-15 saat dropdown paket mulai menampilkan kecepatan).
 */
class KecepatanPaketLegacySalahSatuanTest extends TestCase
{
    use RefreshDatabase;

    private function makePackage(string $code, string $label, ?float $down, ?float $up): InternetPackage
    {
        return InternetPackage::create([
            'package_code' => $code,
            'name' => $code,
            'category' => '01.2',
            'package_group' => 'Praba',
            'bandwidth_label' => $label,
            'download_speed_mbps' => $down,
            'upload_speed_mbps' => $up,
            'monthly_price' => 138000,
            'is_active' => true,
        ]);
    }

    #[Test]
    public function tanpa_force_hanya_mencetak_usulan_dan_tidak_menulis(): void
    {
        $whus = $this->makePackage('PK000002', '0.013 Mbps', 0.013, 0.013);

        $this->artisan('packages:fix-legacy-speed-unit')
            ->expectsOutputToContain('PK000002')
            ->assertExitCode(0);

        $whus->refresh();
        $this->assertSame('0.01', $whus->download_speed_mbps);
        $this->assertSame('0.013 Mbps', $whus->bandwidth_label);
        $this->assertSame(0, AuditLog::where('action', 'fix_legacy_speed_unit')->count());
    }

    #[Test]
    public function force_mengalikan_seribu_dari_label_presisi_dan_mencatat_audit(): void
    {
        // decimal:2 sudah membulatkan 0.013 → 0.01; sumber presisinya label.
        $whus = $this->makePackage('PK000002', '0.013 Mbps', 0.013, 0.013);
        $corporate = $this->makePackage('PK000027', '0.1 Mbps', 0.1, 0.1);
        // Bukan salah satuan — tidak boleh disentuh.
        $barbar = $this->makePackage('PK000009', '3.75 Mbps', 3.75, 3.75);
        $normal = $this->makePackage('PK000030', '35 Mbps', 35, 35);
        $kosong = $this->makePackage('PK000099', '-', null, null);

        $this->artisan('packages:fix-legacy-speed-unit', ['--force' => true])->assertExitCode(0);

        $whus->refresh();
        $this->assertSame('13.00', $whus->download_speed_mbps);
        $this->assertSame('13.00', $whus->upload_speed_mbps);
        $this->assertSame('13 Mbps', $whus->bandwidth_label);
        $this->assertSame('13 Mbps', $whus->speed_label);

        $corporate->refresh();
        $this->assertSame('100.00', $corporate->download_speed_mbps);
        $this->assertSame('100 Mbps', $corporate->bandwidth_label);

        $this->assertSame('3.75', $barbar->refresh()->download_speed_mbps);
        $this->assertSame('35.00', $normal->refresh()->download_speed_mbps);
        $this->assertNull($kosong->refresh()->download_speed_mbps);

        $audit = AuditLog::where('action', 'fix_legacy_speed_unit')->where('auditable_id', $whus->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame('0.013 Mbps', $audit->old_values['bandwidth_label']);
        $this->assertSame('13 Mbps', $audit->new_values['bandwidth_label']);
        $this->assertSame(2, AuditLog::where('action', 'fix_legacy_speed_unit')->count());

        // Idempoten: jalan ulang tidak mengalikan lagi.
        $this->artisan('packages:fix-legacy-speed-unit', ['--force' => true])->assertExitCode(0);
        $this->assertSame('13.00', $whus->refresh()->download_speed_mbps);
        $this->assertSame(2, AuditLog::where('action', 'fix_legacy_speed_unit')->count());
    }

    #[Test]
    public function importer_legacy_tidak_membagi_seribu_kecepatan_yang_sudah_mbps(): void
    {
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

        // Fixture mini + satu baris paket yang SPEEDDOWN-nya sudah Mbps
        // (pola "Whus 1" di dump Jetis: 13 = 13 Mbps, bukan 13 kbps).
        $sql = file_get_contents(base_path('tests/fixtures/legacy-mini.sql'));
        $sql = str_replace(
            "('PK000002', 'Up to 2 Mbps 110k', 'Praba', '01.2', '110000', '2000', '2000',",
            "('PK000002', 'Whus 1', 'Praba', '01.2', '110000', '13', '13',",
            $sql,
            $replaced
        );
        $this->assertSame(1, $replaced, 'Baris paket fixture berubah — sesuaikan test ini.');

        // Command membaca `file` relatif terhadap base_path().
        $relativePath = 'storage/framework/testing/legacy-speed-unit.sql';
        $path = base_path($relativePath);
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $sql);

        try {
            $this->artisan('app:import-legacy-sql', [
                'file' => $relativePath,
                '--branch-code' => 'C',
                '--branch-name' => 'Jetis',
                '--pusat-code' => 'PST',
                '--without-billing' => true,
            ])->assertExitCode(0);
        } finally {
            @unlink($path);
        }

        $whus = InternetPackage::where('package_code', 'PK000002')->firstOrFail();
        $this->assertSame('13.00', $whus->download_speed_mbps);
        $this->assertSame('13.00', $whus->upload_speed_mbps);
        $this->assertSame('13 Mbps', $whus->bandwidth_label);

        // Baris kbps biasa tetap dibagi 1000.
        $kbps = InternetPackage::where('package_code', 'PK000003')->firstOrFail();
        $this->assertSame('5.00', $kbps->download_speed_mbps);
    }
}
