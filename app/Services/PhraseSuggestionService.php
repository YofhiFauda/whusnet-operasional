<?php

namespace App\Services;

use App\Models\TaskMaintenance;
use App\Models\Ticket;
use App\Support\PhraseDictionaryBuilder;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Saran Kata saat mengisi catatan (rancangan-algoritma-bantu-gelombang-4.md §5).
 *
 * Dua kamus terpisah karena gaya tulisnya beda: keluhan pelanggan (helpdesk)
 * vs kendala teknis (teknisi). Kamus GLOBAL lintas Region — aman karena yang
 * tersisa hanya frasa yang lolos aturan privasi `PhraseDictionaryBuilder`
 * (tanpa angka, ≥ 10 dokumen, ≥ 3 penulis).
 *
 * Disimpan sebagai file JSON di disk `local` (privat), BUKAN tabel bisnis:
 * data turunan, boleh dihapus kapan saja dan dibangun ulang oleh command
 * `phrase-suggestions:build` (terjadwal malam).
 */
class PhraseSuggestionService
{
    public const FIELDS = ['keluhan', 'kendala'];

    /** Kamus di bawah ini dianggap belum layak → fitur tidak tampil. */
    public const MIN_PHRASES = 50;

    public const WINDOW_MONTHS = 6;

    public function __construct(private PhraseDictionaryBuilder $builder) {}

    /**
     * @return array<string, int> jumlah frasa per kamus
     */
    public function rebuild(): array
    {
        $result = [];

        foreach (self::FIELDS as $field) {
            $phrases = $this->builder->build($this->documents($field));
            Storage::disk('local')->put($this->path($field), json_encode([
                'built_at' => now()->toIso8601String(),
                'phrases' => $phrases,
            ], JSON_UNESCAPED_UNICODE));
            $result[$field] = count($phrases);
        }

        return $result;
    }

    /**
     * Kamus untuk browser. Kosong kalau belum dibangun, rusak, atau terlalu
     * kecil (prinsip "data cukup atau tidak tampil").
     *
     * @return array<int, array{0: string, 1: int}>
     */
    public function phrases(string $field): array
    {
        try {
            if (! in_array($field, self::FIELDS, true) || ! Storage::disk('local')->exists($this->path($field))) {
                return [];
            }

            $data = json_decode((string) Storage::disk('local')->get($this->path($field)), true);
            $phrases = is_array($data['phrases'] ?? null) ? $data['phrases'] : [];

            return count($phrases) >= self::MIN_PHRASES ? $phrases : [];
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    public function path(string $field): string
    {
        return "phrase-suggestions/{$field}.json";
    }

    /**
     * @return iterable<array{text: string|null, author: int|null}>
     */
    public function documents(string $field): iterable
    {
        $since = now()->subMonths(self::WINDOW_MONTHS);

        if ($field === 'keluhan') {
            foreach (Ticket::query()->where('created_at', '>=', $since)->orderBy('created_at')->orderBy('id')->select(['detail_keluhan', 'created_by'])->cursor() as $ticket) {
                yield ['text' => $ticket->detail_keluhan, 'author' => $ticket->created_by];
            }

            return;
        }

        // Penulis laporan = yang menyelesaikan task (fallback updated_by untuk data lama).
        $reports = TaskMaintenance::query()
            ->join('tasks', 'tasks.id', '=', 'task_maintenances.task_id')
            ->where('task_maintenances.created_at', '>=', $since)
            ->orderBy('task_maintenances.created_at')
            ->orderBy('task_maintenances.id')
            ->selectRaw('task_maintenances.kendala_teknis, COALESCE(tasks.completed_by, tasks.updated_by) as author')
            ->cursor();

        foreach ($reports as $report) {
            yield ['text' => $report->kendala_teknis, 'author' => $report->author];
        }
    }
}
