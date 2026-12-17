<?php

namespace App\Console\Commands\Operational;

use App\Services\PhraseSuggestionService;
use Illuminate\Console\Command;

/**
 * Bangun ulang kamus Saran Kata (rancangan-algoritma-bantu-gelombang-4.md §5).
 * Read-only terhadap data bisnis: hanya membaca teks tiket & laporan MTN
 * 6 bulan terakhir, lalu menulis file JSON turunan di disk `local`.
 * Aman dijalankan berulang kapan saja.
 */
class BuildPhraseSuggestionsCommand extends Command
{
    protected $signature = 'phrase-suggestions:build';

    protected $description = 'Bangun ulang kamus Saran Kata (frasa umum dari keluhan tiket & kendala teknis, tanpa angka, ≥10 dokumen & ≥3 penulis)';

    public function handle(PhraseSuggestionService $service): int
    {
        foreach ($service->rebuild() as $field => $count) {
            $status = $count >= PhraseSuggestionService::MIN_PHRASES
                ? 'aktif'
                : 'belum aktif (< '.PhraseSuggestionService::MIN_PHRASES.' frasa)';
            $this->line("Kamus {$field}: {$count} frasa — {$status}");
        }

        return self::SUCCESS;
    }
}
