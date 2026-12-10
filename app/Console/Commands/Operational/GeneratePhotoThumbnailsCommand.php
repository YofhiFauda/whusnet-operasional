<?php

namespace App\Console\Commands\Operational;

use App\Services\PhotoThumbnailService;
use App\Support\DeviceRetrievalPhoto;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Buatkan thumbnail untuk foto yang sudah tersimpan SEBELUM thumbnail dibuat
 * saat upload (FileUploadService::store). Tanpa ini foto lama — termasuk
 * ±1.000 foto legacy hash di akar disk `public` dan foto 3–5 MB pra-kompres
 * HP — tetap diunduh penuh di halaman Verifikasi / Detail Pelanggan.
 *
 * Idempoten: foto yang thumbnail-nya sudah ada dan tidak lebih tua dari
 * aslinya dilewati, jadi aman diulang (mis. setelah sebagian gagal).
 *
 * Cakupan disk:
 *  - `public` : semua gambar, kecuali `thumbs/` (hasil sendiri) dan
 *    `device-retrieval/` (sisa foto privat yang belum dipindah — membuat
 *    thumbnail di public = salinan publik baru dari foto lokasi pelanggan).
 *  - `local`  : HANYA `device-retrieval/` (foto penarikan alat). Lampiran
 *    tiket, bukti setor, kwitansi tidak ditampilkan sebagai thumbnail.
 *
 * docs/plan/kompress/rancangan-thumbnail-tampilan-foto.md §3.4
 */
#[Signature('photos:thumbnails {--dry-run : Hitung saja, tanpa membuat thumbnail} {--force : Buat ulang walau thumbnail sudah ada}')]
#[Description('Buat thumbnail tampilan untuk foto lama yang belum punya')]
class GeneratePhotoThumbnailsCommand extends Command
{
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $targets = [
            'public' => collect(Storage::disk('public')->allFiles())
                ->reject(fn (string $path) => PhotoThumbnailService::isThumbPath($path)
                    || str_starts_with($path, DeviceRetrievalPhoto::FOLDER.'/')),
            DeviceRetrievalPhoto::DISK => collect(Storage::disk(DeviceRetrievalPhoto::DISK)->allFiles(DeviceRetrievalPhoto::FOLDER)),
        ];

        // Daftar kerja disusun dulu supaya total diketahui di awal — progress bar
        // butuh angka akhir. Ribuan foto legacy bisa makan puluhan menit; tanpa
        // indikator, terminal yang diam terlihat seperti macet (permintaan user
        // 2026-12-10).
        $work = collect($targets)
            ->flatMap(fn ($paths, string $disk) => $paths
                ->filter(fn (string $path) => PhotoThumbnailService::isImagePath($path))
                ->map(fn (string $path) => [$disk, $path]))
            ->values();

        $created = 0;
        $skipped = 0;
        $failed = [];

        $bar = $this->output->createProgressBar($work->count());
        $bar->setFormat(" %current%/%max% [%bar%] %percent:3s%% · %elapsed:6s% berjalan · sisa ±%remaining:-6s%\n %message%");
        $bar->setMessage('Dibuat 0 · sudah ada 0 · gagal 0');
        $bar->start();

        foreach ($work as [$disk, $path]) {
            if (! $force && $this->isUpToDate($disk, $path)) {
                $skipped++;
            } elseif ($dryRun || PhotoThumbnailService::generate($disk, $path)) {
                $created++;
            } else {
                $failed[] = "[{$disk}] {$path}";
            }

            $bar->setMessage("Dibuat {$created} · sudah ada {$skipped} · gagal ".count($failed));
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        // Dicetak SESUDAH bar selesai: baris peringatan di tengah jalan merusak
        // tampilan bar yang terus menimpa baris yang sama.
        foreach ($failed as $item) {
            $this->warn("Gagal: {$item}");
        }

        $failed = count($failed);
        $prefix = $dryRun ? '[dry-run] akan dibuat' : 'Dibuat';
        $this->info("{$prefix}: {$created} · sudah ada: {$skipped} · gagal: {$failed}");

        return self::SUCCESS;
    }

    private function isUpToDate(string $disk, string $path): bool
    {
        $storage = Storage::disk($disk);
        $thumbPath = PhotoThumbnailService::thumbPath($path);

        return $storage->exists($thumbPath) && $storage->lastModified($thumbPath) >= $storage->lastModified($path);
    }
}
