<?php

namespace App\Console\Commands\Operational;

use App\Services\AssistAlgorithmEvaluationService;
use Illuminate\Console\Command;

/**
 * Ukur kualitas algoritma bantu gelombang 4 di data nyata
 * (docs/plan/rancangan-algoritma-bantu-gelombang-4.md §11).
 *
 * READ-ONLY dan keluarannya HANYA angka agregat (tanpa teks keluhan, nama,
 * HP, atau nomor tiket) — aman dijalankan di production dan hasilnya aman
 * ditempel ke laporan. Hasilnya dipakai menyetel `config/algoritma_bantu.php`.
 */
class EvaluateAssistAlgorithmsCommand extends Command
{
    protected $signature = 'algoritma-bantu:evaluasi
        {--bagian=data,prakiraan,serupa,saran : Bagian yang diukur, pisahkan koma}
        {--sampel-serupa=300 : Jumlah tiket terbaru untuk uji Tiket Serupa}
        {--sampel-saran=500 : Jumlah dokumen terbaru untuk uji Saran Kata}
        {--titik=8 : Jumlah minggu lampau untuk backtest Prakiraan}';

    protected $description = 'Ukur kualitas Tiket Serupa, Prakiraan Beban, dan Saran Kata di data nyata (read-only, angka agregat saja)';

    public function handle(AssistAlgorithmEvaluationService $evaluation): int
    {
        $parts = array_map('trim', explode(',', (string) $this->option('bagian')));
        $this->line('Evaluasi algoritma bantu — '.now()->format('d/m/Y H:i').' (read-only)');

        if (in_array('data', $parts, true)) {
            $this->dataReadiness($evaluation);
        }
        if (in_array('prakiraan', $parts, true)) {
            $this->forecast($evaluation);
        }
        if (in_array('serupa', $parts, true)) {
            $this->similar($evaluation);
        }
        if (in_array('saran', $parts, true)) {
            $this->suggestions($evaluation);
        }

        return self::SUCCESS;
    }

    private function dataReadiness(AssistAlgorithmEvaluationService $evaluation): void
    {
        $this->newLine();
        $this->info('1. Kesiapan data per Region (§1.2)');
        $this->table(
            ['Region', 'Tiket', 'Minggu riwayat', 'Keluhan ≥15 huruf', 'Berkategori', 'Alasan selesai ≥10', 'Laporan MTN ≥10', 'Layak #3/#1/#5'],
            array_map(fn (array $r) => [
                $r['region'],
                $r['tickets'],
                $r['weeks'],
                $this->pct($r['long_complaint_rate']),
                $this->pct($r['category_rate']),
                $this->fraction($r['resolution_reason']),
                $this->fraction($r['maintenance_report']),
                implode('/', array_map(fn ($ok) => $ok ? 'ya' : '-', [$r['ready_forecast'], $r['ready_similar'], $r['ready_suggest']])),
            ], $evaluation->dataReadiness())
        );
    }

    private function forecast(AssistAlgorithmEvaluationService $evaluation): void
    {
        $this->newLine();
        $this->info('2. Prakiraan Beban — backtest '.(int) $this->option('titik').' minggu lampau');
        $this->line('   Kena = aktual di dalam rentang. Selisih = |aktual − median|. Naif = "minggu depan = minggu ini".');
        $rows = $evaluation->backtestForecast((int) $this->option('titik'));
        $this->table(
            ['Region', 'Varian', 'Titik', 'Kena', 'Selisih rata2', 'Selisih naif', 'Aktual rata2', 'Lebar rentang'],
            array_map(fn (array $r) => [
                $r['region'], $r['variant'], $r['points'], $this->pct($r['coverage']),
                $r['mae'] ?? '-', $r['mae_naive'] ?? '-', $r['avg_actual'] ?? '-', $r['avg_width'] ?? '-',
            ], $rows)
        );
        $this->line('   Setel: ALGO_FORECAST_WEEKS, ALGO_FORECAST_LOW_PCT, ALGO_FORECAST_HIGH_PCT. Pilih varian dengan selisih < naif dan kena ±50–80%.');
    }

    private function similar(AssistAlgorithmEvaluationService $evaluation): void
    {
        $this->newLine();
        $this->info('3. Tiket Serupa — per ambang skor');
        $this->line('   Cakupan = % tiket yang dapat saran. Kategori cocok = saran teratas berkategori sama.');
        $rows = $evaluation->evaluateSimilar((int) $this->option('sampel-serupa'));
        if ($rows === []) {
            $this->warn('   Tidak ada tiket 180 hari terakhir — belum bisa diukur.');

            return;
        }
        $current = (float) config('algoritma_bantu.similar_tickets.min_score');
        $this->table(
            ['Ambang', 'Sampel', 'Cakupan', 'Hasil/tiket', 'Kategori cocok (n)', 'Ada cara selesai'],
            array_map(fn (array $r) => [
                $r['threshold'].(abs($r['threshold'] - $current) < 0.001 ? ' (aktif)' : ''),
                $r['sample'],
                $this->pct($r['coverage']),
                $r['avg_results'] ?? '-',
                $this->pct($r['category_match']).' ('.$r['category_n'].')',
                $this->pct($r['with_resolution']),
            ], $rows)
        );
        $this->line('   Setel: ALGO_SIMILAR_MIN_SCORE. Pilih ambang terendah yang kategori cocoknya masih ≥ 70% (n ≥ 20).');
    }

    private function suggestions(AssistAlgorithmEvaluationService $evaluation): void
    {
        $this->newLine();
        $this->info('4. Saran Kata — simulasi ketik ulang (kamus dari 80% dokumen lama, uji di dokumen terbaru)');
        $rows = $evaluation->evaluateSuggestions((int) $this->option('sampel-saran'));
        $this->table(
            ['Kamus', 'Dokumen', 'Frasa', 'Aktif', 'Dok. uji', 'Saran muncul', 'Tepat', 'Ketikan dihemat'],
            array_map(fn (array $r) => [
                $r['field'], $r['documents'], $r['dictionary'], $r['active'] ? 'ya' : 'belum (<50)',
                $r['test_documents'], $r['shown'], $this->pct($r['precision']), $this->pct($r['saving_rate']),
            ], $rows)
        );
        $this->line('   "Tepat" rendah (< 30%) = saran lebih sering mengganggu daripada membantu.');
    }

    private function pct(?float $value): string
    {
        return $value === null ? '-' : number_format($value, 1, ',', '.').'%';
    }

    /**
     * @param  array{0: int, 1: int, 2: float|null}  $value
     */
    private function fraction(array $value): string
    {
        return $value[1] === 0 ? '-' : "{$value[0]}/{$value[1]} (".$this->pct($value[2]).')';
    }
}
