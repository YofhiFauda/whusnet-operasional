<?php

namespace App\Console\Commands\OneOff;

use App\Models\AuditLog;
use App\Models\InternetPackage;
use App\Models\PackageCategory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Signature('packages:normalize-legacy-01-2-category
    {--force : Benar-benar menulis (buat kategori master + pindahkan paket). Tanpa ini command hanya mencetak usulan}')]
#[Description('Betulkan internet_packages.category peninggalan migrasi legacy ("01.2" dan fallback "Home") jadi satu kategori master "Legacy 01.2". Default hanya mencetak usulan.')]
class NormalizeLegacyPk01DashKategoriCommand extends Command
{
    /**
     * Nama kategori target di master — SENGAJA literal nama legacy-nya, bukan
     * tebakan nama bisnis, karena kode "01.2" di dump jetis_db tidak pernah
     * dikonfirmasi pemetaannya ke salah satu dari empat kategori resmi
     * (Home Broadband / Bisnis Broadband / Bisnis UKM / Bisnis Dedicated).
     * "Home" (fallback MigrateLegacyDataCommand::$row['KATEGORI_PAKET'] ?: 'Home'
     * saat nilai legacy kosong) digabung ke kategori yang sama — sama-sama
     * asalnya dari paket ber-prefix PK yang tidak punya kategori resmi.
     * "Paket Rumahan" (CSX-prefix, sumber migrasi lain) SENGAJA tidak ikut —
     * itu paket dummy, dikonfirmasi user, dibiarkan apa adanya.
     */
    private const TARGET_CATEGORY = 'Legacy 01.2';

    /**
     * @var list<string>
     */
    private const LEGACY_CATEGORIES = ['01.2', 'Home'];

    public function handle(): int
    {
        $write = (bool) $this->option('force');

        $packages = InternetPackage::query()
            ->whereIn('category', self::LEGACY_CATEGORIES)
            ->orderBy('category')
            ->orderBy('package_code')
            ->get();

        $this->info($write
            ? 'Normalisasi kategori legacy "01.2"/"Home" -> "'.self::TARGET_CATEGORY.'" — MODE TULIS'
            : 'Normalisasi kategori legacy "01.2"/"Home" -> "'.self::TARGET_CATEGORY.'" — mode daftar saja (tambahkan --force untuk menulis)');
        $this->newLine();

        if ($packages->isEmpty()) {
            $this->line('Tidak ada paket dengan kategori "01.2" atau "Home".');

            return self::SUCCESS;
        }

        $this->table(
            ['Kode Paket', 'Kategori Lama', 'Kategori Baru', 'Status'],
            $packages->map(fn (InternetPackage $package) => [
                $package->package_code,
                $package->category,
                self::TARGET_CATEGORY,
                $write ? 'DITULIS' : 'usulan',
            ])->all()
        );

        if ($write) {
            $this->tulis($packages);
        }

        $this->newLine();
        $this->line(($write ? 'Diubah      : ' : 'Akan diubah : ').$packages->count());

        if (! $write) {
            $this->newLine();
            $this->warn('Belum ada yang ditulis. Jalankan ulang dengan --force untuk benar-benar membuat kategori master dan memindahkan paket di atas.');
        }

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, InternetPackage>  $packages
     */
    private function tulis($packages): void
    {
        $category = PackageCategory::firstOrCreate(
            ['name' => self::TARGET_CATEGORY],
            [
                'is_active' => true,
                'sort_order' => ((int) PackageCategory::max('sort_order')) + 10,
            ]
        );

        foreach ($packages as $package) {
            DB::transaction(function () use ($package, $category) {
                $kategoriLama = $package->category;
                $package->update(['category' => $category->name]);

                AuditLog::create([
                    'user_id' => null,
                    'module' => 'Master Paket',
                    'action' => 'normalize_legacy_01_2_category',
                    'auditable_type' => InternetPackage::class,
                    'auditable_id' => $package->id,
                    'old_values' => ['category' => $kategoriLama],
                    'new_values' => ['category' => $category->name],
                    'created_at' => now(),
                ]);
            });
        }
    }
}
