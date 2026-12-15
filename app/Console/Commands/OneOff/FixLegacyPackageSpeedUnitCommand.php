<?php

namespace App\Console\Commands\OneOff;

use App\Models\AuditLog;
use App\Models\InternetPackage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('packages:fix-legacy-speed-unit
    {--force : Benar-benar menulis. Tanpa ini command hanya mencetak usulan}')]
#[Description('Betulkan kecepatan paket legacy yang tersimpan 1000x terlalu kecil (mis. "Corporate 100 Mbps" = 0,10 Mbps). Default hanya mencetak usulan.')]
class FixLegacyPackageSpeedUnitCommand extends Command
{
    /**
     * Kenapa ada: importer legacy dulu selalu membagi `paket.SPEEDDOWN` 1000
     * (anggap kbps), padahal sebagian baris dump sudah ditulis dalam Mbps —
     * lihat MigrateLegacyDataCommand::legacySpeedToMbps(). Hasilnya paket
     * di bawah 1 Mbps, yang tidak pernah dijual. Importer sudah dibetulkan;
     * command ini membereskan paket yang terlanjur masuk.
     *
     * Hanya menyentuh paket dengan kecepatan unduh > 0 dan < 1 Mbps. Paket
     * berkecepatan aneh tapi ≥ 1 Mbps (mis. "Barbar 15M" = 3,75) SENGAJA
     * tidak disentuh: itu bukan pola salah satuan dan belum dikonfirmasi.
     * Idempoten — setelah dikali, paket tidak lagi < 1 Mbps.
     */
    public function handle(): int
    {
        $write = (bool) $this->option('force');

        $packages = InternetPackage::query()
            ->where('download_speed_mbps', '>', 0)
            ->where('download_speed_mbps', '<', 1)
            ->orderBy('package_code')
            ->get();

        $this->info($write
            ? 'Koreksi kecepatan paket legacy salah satuan — MODE TULIS'
            : 'Koreksi kecepatan paket legacy salah satuan — mode daftar saja (tambahkan --force untuk menulis)');
        $this->newLine();

        if ($packages->isEmpty()) {
            $this->line('Tidak ada paket dengan kecepatan di bawah 1 Mbps.');

            return self::SUCCESS;
        }

        $rows = $packages->map(fn (InternetPackage $package): array => [$package, $this->corrected($package)]);

        $this->table(
            ['Kode Paket', 'Nama', 'Label Lama', 'Unduh Lama', 'Label Baru', 'Unduh/Unggah Baru', 'Status'],
            $rows->map(fn (array $row): array => [
                $row[0]->package_code,
                $row[0]->name,
                $row[0]->bandwidth_label,
                $row[0]->download_speed_mbps,
                $row[1]['bandwidth_label'],
                $row[1]['download_speed_mbps'].' / '.($row[1]['upload_speed_mbps'] ?? '-'),
                $write ? 'DITULIS' : 'usulan',
            ])->all()
        );

        if ($write) {
            foreach ($rows as [$package, $baru]) {
                DB::transaction(function () use ($package, $baru) {
                    $lama = $package->only(['bandwidth_label', 'download_speed_mbps', 'upload_speed_mbps']);
                    $package->update($baru);

                    AuditLog::create([
                        'user_id' => null,
                        'module' => 'Master Paket',
                        'action' => 'fix_legacy_speed_unit',
                        'auditable_type' => InternetPackage::class,
                        'auditable_id' => $package->id,
                        'old_values' => $lama,
                        'new_values' => $baru,
                        'created_at' => now(),
                    ]);
                });
            }
        }

        $this->newLine();
        $this->line(($write ? 'Diubah      : ' : 'Akan diubah : ').$packages->count());

        if (! $write) {
            $this->newLine();
            $this->warn('Belum ada yang ditulis. Jalankan ulang dengan --force untuk benar-benar mengoreksi paket di atas.');
        }

        return self::SUCCESS;
    }

    /**
     * Nilai benar = nilai lama × 1000. Sumber presisinya `bandwidth_label`
     * ("0.013 Mbps"), bukan kolom angka: cast decimal:2 sudah membulatkan
     * 0,013 jadi 0,01 (→ salah jadi 10 Mbps, bukan 13).
     *
     * @return array{bandwidth_label: string, download_speed_mbps: float, upload_speed_mbps: float|null}
     */
    private function corrected(InternetPackage $package): array
    {
        $oldDown = (float) $package->download_speed_mbps;
        $source = preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*mbps\s*$/i', (string) $package->bandwidth_label, $match)
            ? (float) str_replace(',', '.', $match[1])
            : $oldDown;

        $down = round($source * 1000, 2);

        $oldUp = $package->upload_speed_mbps === null ? null : (float) $package->upload_speed_mbps;
        $up = match (true) {
            $oldUp === null => null,
            // Unggah = unduh di legacy → ikut nilai unduh yang presisi.
            $oldUp === $oldDown => $down,
            $oldUp > 0 && $oldUp < 1 => round($oldUp * 1000, 2),
            default => $oldUp,
        };

        return [
            'bandwidth_label' => rtrim(rtrim(number_format($down, 2, '.', ''), '0'), '.').' Mbps',
            'download_speed_mbps' => $down,
            'upload_speed_mbps' => $up,
        ];
    }
}
