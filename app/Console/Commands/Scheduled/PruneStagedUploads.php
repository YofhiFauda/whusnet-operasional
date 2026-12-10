<?php

namespace App\Console\Commands\Scheduled;

use App\Services\StagedUploadService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Hapus foto upload latar (staging) yang sudah lewat masa token 24 jam.
 *
 * File staging tidak dipindah saat form disimpan (`storeAs` menyalin), supaya
 * submit ulang setelah gagal validasi masih bisa memakai token yang sama.
 * Akibatnya pembersihan bergantung pada perintah ini — tanpa jadwal, disk
 * `local` terus menumpuk salinan foto.
 *
 * docs/plan/kompress/rancangan-kompresi-foto-sisi-perangkat.md §4.2
 */
#[Signature('uploads:prune-staging {--hours=24 : Hapus file staging yang lebih tua dari N jam} {--dry-run : Tampilkan jumlah tanpa menghapus}')]
#[Description('Hapus file foto upload latar (staging) yang sudah kedaluwarsa')]
class PruneStagedUploads extends Command
{
    public function handle(StagedUploadService $staging): int
    {
        // Tidak boleh di bawah umur token: file yang tokennya masih sah tidak
        // boleh hilang di tengah teknisi mengisi form.
        $hours = max(StagedUploadService::TTL_HOURS, (int) $this->option('hours'));
        $dryRun = (bool) $this->option('dry-run');

        $count = $staging->prune(Carbon::now()->subHours($hours), $dryRun);

        $this->info(($dryRun ? '[dry-run] ' : '')."{$count} file staging lebih tua dari {$hours} jam ".($dryRun ? 'akan dihapus.' : 'dihapus.'));

        return self::SUCCESS;
    }
}
