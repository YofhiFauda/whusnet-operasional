<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Chart\Axis;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Layout;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Properties;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Export Laporan CS ke .xlsx — 3 sheet: Bulanan (periode terpilih),
 * Semester 1 & Semester 2 (tahun periode itu). Tata letak meniru dashboard
 * `reports/cs/index.blade.php` blok demi blok: header bagian → kartu angka →
 * tabel data + CHART EXCEL ASLI di sebelahnya → tabel detail.
 *
 * Kenapa PhpSpreadsheet, bukan OpenSpout/SimpleExcel seperti export lain:
 * OpenSpout tidak bisa menulis chart, padahal user minta chart dashboard
 * ikut (2026-11-30). Chart di sini MEREFERENSIKAN sel tabel di sebelahnya —
 * angka diubah di Excel, chart ikut berubah.
 *
 * Angka diambil dari CsReportService::monthly()/semester() yang SAMA dengan
 * dashboard — service ini cuma menata, tidak menghitung ulang. Jangan tambah
 * rumus di sini (dua sumber angka = laporan yang tidak cocok satu sama lain).
 */
class CsReportExcelExportService
{
    /** Kolom terakhir area kerja (A..L) — lebar kartu/header bagian. */
    private const LAST_COL = 12;

    /** Kolom pertama chart bila tabelnya sempit (≤ 3 kolom). */
    private const CHART_COL = 5;

    private const CHART_ROWS = 16;

    private const BLUE = '1D4ED8';

    private const ORANGE = 'FF9900';

    private const PALETTE = ['2563EB', 'F59E0B', '16A34A', 'DC2626', '7C3AED', '0891B2', 'DB2777', '65A30D', 'EA580C', '475569'];

    private const RETRIEVAL = ['retrieved' => 'Sudah Diambil', 'not_retrieved' => 'Belum Diambil', 'waived' => 'Dibebaskan'];

    private const FORMATS = [
        'n' => '#,##0',
        'r' => '"Rp"#,##0',
        'p' => '0.00%',
        'd' => 'dd/mm/yyyy',
        't' => '@',
    ];

    private Worksheet $sheet;

    /** Baris kosong berikutnya di sheet aktif. */
    private int $row = 1;

    private int $chartSeq = 0;

    public function __construct(private CsReportService $report) {}

    /**
     * Tulis workbook ke file sementara, kembalikan path-nya.
     */
    public function export(User $user, string $period, ?int $popId, string $popLabel): string
    {
        [$year, $month] = array_map('intval', explode('-', $period));
        $periodLabel = CsReportService::monthName($month).' '.$year;

        $book = new Spreadsheet;
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        $this->startSheet($book->getActiveSheet(), 'Bulanan '.$periodLabel);
        $this->monthlySheet($this->report->monthly($user, $period, $popId), $periodLabel, $popLabel);

        foreach ([1, 2] as $semester) {
            $this->startSheet($book->createSheet(), 'Semester '.$semester.' '.$year);
            $this->semesterSheet($this->report->semester($user, $year, $semester, $popId), $year, $semester, $popLabel);
        }

        $book->setActiveSheetIndex(0);

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laporan-cs-'.uniqid().'.xlsx';
        $writer = new Xlsx($book);
        $writer->setIncludeCharts(true);
        $writer->save($path);
        $book->disconnectWorksheets();

        return $path;
    }

    // ── Sheet Bulanan — urutan = dashboard mode Bulanan ──────────────────

    /**
     * @param  array<string, mixed>  $r
     */
    private function monthlySheet(array $r, string $periodLabel, string $popLabel): void
    {
        $this->title('LAPORAN Customer Service — '.mb_strtoupper($periodLabel),
            'INSTALLATIONS, REGISTRATION, PELANGGAN GAGAL, DEACTIVATION, DISMANTLING, REACTIVATION, UPGRADE, DOWNGRADE', $popLabel);

        // 1. DATA PSB
        $psb = $r['psb'];
        $preferred = collect($psb['by_package'])->sortByDesc('total')->first();
        $this->section('Data PSB');
        $this->cards([
            ['Omset', $psb['omset'], 'r'],
            ['Total PSB', $psb['total'], 'n'],
            ['Preferred Package', $preferred ? $preferred['label'].' ('.$preferred['total'].')' : '–', 't', 4],
        ]);
        $this->caption('Sumber Pelanggan');
        $this->cards(collect($psb['by_source'])->map(fn ($total, $source) => [(string) $source, $total, 'n'])->values()->all());
        $this->block('OLT', ['OLT', 'Jumlah'], $this->pairs($psb['by_olt']), 'tn', ['bar', 'SEBARAN OLT'], true);
        $this->block('Paket', ['Paket', 'Jumlah'], collect($psb['by_package'])->map(fn ($p) => [$p['label'], $p['total']]), 'tn', ['bar', 'PREFERRED PACKAGE']);
        $this->detail('Detail Data PSB', ['Tanggal Aktif', 'CID', 'Nama', 'OLT', 'Sumber', 'Paket', 'Harga'],
            $psb['rows']->map(fn ($x) => [$x['date'], $x['cid'], $x['name'], $x['pop'], $x['source'], $x['package'], $x['monthly_price']]), 'dtttttr');

        // 2. REGISTRATION
        $reg = $r['registration'];
        $this->section('Registration');
        $this->cards([
            ['Total Registrasi', $reg['total'], 'n'],
            ['Completed', $reg['completed'], 'n'],
            ['Cancelled', $reg['cancelled'], 'n'],
        ]);
        $this->block('Count of STATUS', ['Status', 'Jumlah'], [['Completed', $reg['completed']], ['Cancelled', $reg['cancelled']]], 'tn', ['bar', 'Count of STATUS']);
        $this->note('Dihitung dari tanggal registrasi bulan ini. Cancelled = registrasi bulan ini yang sekarang berstatus gagal.');

        // 3. PELANGGAN GAGAL
        $failed = $r['failed'];
        $this->section('Pelanggan Gagal');
        $this->cards([['Gagal Bulan Ini', $failed['total'], 'n']]);
        $this->note('Berdasarkan tanggal gagal, termasuk yang registrasinya bulan sebelumnya.');
        $this->block('Gagal per Tahap', ['Tahap', 'Jumlah'], $this->pairs($failed['by_stage']), 'tn', ['bar', 'Gagal per Tahap'], true);
        $this->block('Kategori Cancel', ['Kategori', 'Jumlah'], $this->pairs($failed['by_cancel_category']), 'tn', ['line', 'Count of KATEGORI CANCEL'], true);
        $this->detail('Daftar Pelanggan Gagal', ['Tgl Gagal', 'Tgl Registrasi', 'CID', 'OLT', 'Nama', 'Tahap Gagal', 'Alasan', 'Ditolak Oleh', 'Kategori Cancel'],
            $failed['rows']->map(fn ($x) => [$x['failed_at'], $x['registered_at'], $x['cid'], $x['pop'], $x['name'], $x['failed_stage'], $x['failed_reason'], $x['failed_by'], $x['category'] ?? 'Belum Dikategorikan']), 'ddttttttt');

        // 4. DEACTIVATION, DISMANTLING, REACTIVATION
        $deact = $r['deactivation'];
        $dism = $r['dismantling'];
        $react = $r['reactivation'];
        $this->section('Deactivation, Dismantling, Reactivation');
        $this->cards([
            ['Revenue Loss', $deact['revenue_loss'], 'r'],
            ['Recovered Revenue', $react['recovered_revenue'], 'r'],
            ['Deactivation', $deact['total'], 'n'],
            ['Dismantling', $dism['retrieved'], 'n'],
            ['Reactivation', $react['total'], 'n'],
        ]);
        $this->block('DEACTIVATION', ['OLT', 'Jumlah'], $this->pairs($deact['by_olt']), 'tn', ['line', 'SEBARAN OLT'], true);
        $this->block('Kategori Deactivation', ['Alasan', 'Jumlah'], $this->pairs($deact['by_reason']), 'tn', ['line', 'KATEGORI DEACTIVATION'], true);
        $dismRows = [['Belum Diambil', $dism['not_retrieved']], ['Sudah Diambil', $dism['retrieved']]];
        if ($dism['waived'] > 0) {
            $dismRows[] = ['Dibebaskan', $dism['waived']];
        }
        $this->block('DISMANTLING', ['Status Alat', 'Jumlah'], $dismRows, 'tn', ['bar', 'DISMANTLING'], true);
        $this->block('REACTIVATION', ['OLT', 'Jumlah'], $this->pairs($react['by_olt']), 'tn', null, true);
        $this->detail('Detail Deactivation', ['Tanggal Putus', 'CID', 'Nama', 'OLT', 'Alasan', 'Catatan', 'Tagihan/Bln', 'Alat'],
            $deact['rows']->map(fn ($x) => [$x['date'], $x['cid'], $x['name'], $x['pop'], $x['reason'], $x['note'], $x['monthly_bill'], self::RETRIEVAL[$x['retrieval']] ?? $x['retrieval']]), 'dtttttrt');
        $this->detail('Detail Reactivation', ['Tanggal', 'CID', 'Nama', 'OLT', 'Tagihan/Bln'],
            $react['rows']->map(fn ($x) => [$x['date'], $x['cid'], $x['name'], $x['pop'], $x['monthly_bill']]), 'dtttr');

        // 5. UPGRADE AND DOWNGRADE
        $pc = $r['package_change'];
        $this->section('Upgrade and Downgrade');
        $this->cards([['Total Upgrade', $pc['upgrade'], 'n'], ['Total Downgrade', $pc['downgrade'], 'n']]);
        $this->block('COMPARATIVE ANALYSIS', ['Jenis', 'Jumlah'], [['Upgrade', $pc['upgrade']], ['Downgrade', $pc['downgrade']]], 'tn', ['pie', 'COMPARATIVE ANALYSIS', ['16A34A', 'DC2626']]);
        $this->block('DOWNGRADE by OLT', ['OLT', 'Jumlah'], $this->pairs($pc['downgrade_by_olt']), 'tn', ['pie', 'DOWNGRADE by OLT'], true);
        $this->block('UPGRADE by OLT', ['OLT', 'Jumlah'], $this->pairs($pc['upgrade_by_olt']), 'tn', ['pie', 'UPGRADE by OLT'], true);
        $this->block('Kategori', ['Kategori', 'Jumlah'], $this->pairs($pc['by_category']), 'tn', ['bar', 'PRESENTASE KATEGORI'], true);
        $this->block('Package Adoption', ['Paket Baru', 'Jumlah'], $this->pairs($pc['adoption']), 'tn', ['barh', 'PACKAGE ADOPTION', self::BLUE]);
        $this->detail('Detail Upgrade/Downgrade', ['Tanggal', 'CID', 'Nama', 'OLT', 'Paket Lama', 'Paket Baru', 'Harga Lama', 'Harga Baru', 'Jenis', 'Kategori'],
            $pc['rows']->map(fn ($x) => [$x['date'], $x['cid'], $x['name'], $x['pop'], $x['old_package'], $x['new_package'], $x['old_price'], $x['new_price'], ucfirst($x['direction']), $x['category']]), 'dtttttrrtt');
    }

    // ── Sheet Semester — urutan = dashboard mode Semester ────────────────

    /**
     * @param  array<string, mixed>  $r
     */
    private function semesterSheet(array $r, int $year, int $semester, string $popLabel): void
    {
        $months = $r['months'];
        $analysis = $r['analysis'] ?? [];

        $this->title('BUSINESS PERFORMANCE DASHBOARD — SEMESTER '.($semester === 1 ? 'I' : 'II').' '.$year,
            mb_strtoupper(reset($months)).' – '.mb_strtoupper(end($months)).' '.$year.' | INSTALLATION • REVENUE • BRANCH PERFORMANCE', $popLabel);

        // Dashboard — Installation
        $ins = $r['install'];
        $this->section('Dashboard — Installation');
        $this->cards([
            ['Total Installation', $ins['total'], 'n'],
            ['Total Revenue', $ins['revenue'], 'r'],
            ['Best Performance Month', $ins['best_month'] ? mb_strtoupper($ins['best_month']) : '–', 't'],
            ['Average Installation', $ins['average'], 'n'],
            ['Top Branch by OLT', $ins['top_branch'] ? mb_strtoupper($ins['top_branch']) : '–', 't'],
            ['Growth Installation', $ins['growth'], 'p'],
        ]);
        $this->block('Installation per Bulan', ['Bulan', 'Installation'],
            collect($months)->map(fn ($name, $m) => [$name, $ins['per_month'][$m]])->values(), 'tn', ['line', 'INSTALLATIONS'], true);
        $this->paragraphs([$analysis['installations'] ?? null]);
        $this->block('Monthly Growth Analysis', ['Perbandingan', 'Pertumbuhan'], $this->pairs($ins['growth_per_month']), 'tp', ['line', 'Grafik Growth Analysis']);
        $this->paragraphs([$analysis['installation_growth'] ?? null]);
        $this->block('Branch Contribution', ['Cabang', 'Jumlah Client', 'Kontribusi'],
            collect($ins['by_branch'])->map(fn ($b) => [$b['label'], $b['total'], $b['share']]), 'tnp', ['barh', 'Branch Installation Ranking'], true);
        $this->paragraphs([$analysis['branch'] ?? null]);
        $this->block('Preferred Package', ['Paket', 'Jumlah'], collect($ins['by_package'])->map(fn ($p) => [$p['label'], $p['total']]), 'tn', ['bar', 'Grafik Preferred Package'], true);
        $this->paragraphs([$analysis['package'] ?? null]);
        $this->matrix('Monthly Installation Comparison by Branch', $months, $ins['branch_month'], $ins['per_month']);
        $this->block('OMZET', ['Bulan', 'Jumlah', 'Pertumbuhan'],
            $this->withGrowth($months, $ins['omset_per_month'], $ins['omset_growth_per_month']), 'trp', ['bar', 'Grafik Omzet'], true);
        $this->paragraphs([$analysis['omset'] ?? null, $analysis['omset_growth'] ?? null]);

        // Dashboard — Deactivation, Dismantle, Reactivation
        $dea = $r['deactivation'];
        $this->section('Dashboard — Deactivation, Dismantle, Reactivation');
        $this->cards([
            ['Total Deactivation', $dea['total'], 'n'],
            ['Total Revenue Loss', $dea['revenue_loss'], 'r'],
            ['Reactivation', $dea['reactivation'], 'n'],
            ['Average Deactivation', $dea['average'], 'n'],
            ['Top Deactivation by OLT', $dea['top_branch'] ? mb_strtoupper($dea['top_branch']) : '–', 't'],
            ['Dismantle', $dea['dismantle'], 'n'],
        ]);
        $this->block('Deactivation per Bulan', ['Bulan', 'Jumlah', 'Pertumbuhan'],
            $this->withGrowth($months, $dea['per_month'], $dea['growth_per_month']), 'tnp', ['line', 'Grafik Growth Analysis'], true);
        $this->paragraphs([$analysis['deactivation'] ?? null, $analysis['deactivation_growth'] ?? null]);
        $this->block('Deactivation by Reason', ['Alasan', 'Jumlah'], $this->pairs($dea['by_reason']), 'tn', ['barh', 'Deactivation by Reason'], true);
        $this->block('Branch Contribution', ['Cabang', 'Jumlah Client', 'Kontribusi'],
            collect($dea['by_branch'])->map(fn ($b) => [$b['label'], $b['total'], $b['share']]), 'tnp', ['bar', 'Deactivation by OLT'], true);
        $this->paragraphs([$analysis['reason'] ?? null, $analysis['deactivation_branch'] ?? null]);
        $eq = $dea['equipment'];
        $eqRows = [['Sudah Diambil', $eq['retrieved']], ['Belum Diambil', $eq['not_retrieved']]];
        if ($eq['waived'] > 0) {
            $eqRows[] = ['Dibebaskan', $eq['waived']];
        }
        $this->block('Equipment Status Monitoring', ['Status', 'Jumlah'], $eqRows, 'tn', ['pie', 'Equipment Status Monitoring'], true);
        $this->block('Reactivation', ['Cabang', 'Jumlah Client'], $this->pairs($dea['reactivation_by_branch']), 'tn', null, true);
        $this->matrix('Monthly Customer Churn Comparison by Branch', $months, $dea['branch_month'], $dea['per_month']);
        $this->block('Installation vs Deactivation per Cabang', ['Cabang', 'Installation', 'Deactivation', 'Growth'],
            collect($dea['branch_net'])->map(fn ($b) => [$b['label'], $b['install'], $b['deactivation'], $b['growth']]), 'tnnp');
    }

    // ── Penata ───────────────────────────────────────────────────────────

    private function startSheet(Worksheet $sheet, string $title): void
    {
        $this->sheet = $sheet;
        $this->row = 1;
        $sheet->setTitle(mb_substr($title, 0, 31));
        $sheet->setShowGridlines(false);

        // Lebar kolom tetap — tanpa ini angka Rupiah/tanggal tampil "#####".
        $sheet->getColumnDimension('A')->setWidth(30);
        for ($c = 2; $c <= self::LAST_COL; $c++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(18);
        }
    }

    private function title(string $title, string $subtitle, string $popLabel): void
    {
        $this->sheet->setCellValue([1, $this->row], $title);
        $this->sheet->getStyle([1, $this->row])->getFont()->setBold(true)->setSize(16)->getColor()->setRGB(self::BLUE);
        $this->row++;
        $this->sheet->setCellValue([1, $this->row], $subtitle);
        $this->sheet->getStyle([1, $this->row])->getFont()->setBold(true)->getColor()->setRGB('D97706');
        $this->row++;
        $this->sheet->setCellValue([1, $this->row], $popLabel.' · Data per '.now()->translatedFormat('d F Y H:i'));
        $this->sheet->getStyle([1, $this->row])->getFont()->setItalic(true)->getColor()->setRGB('64748B');
        $this->row += 2;
    }

    private function section(string $title): void
    {
        $this->row++;
        $range = [1, $this->row, self::LAST_COL, $this->row];
        $this->sheet->mergeCells($range);
        $this->sheet->setCellValue([1, $this->row], mb_strtoupper($title));
        $style = $this->sheet->getStyle($range);
        $style->getFont()->setBold(true)->setSize(12)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::BLUE);
        $this->sheet->getRowDimension($this->row)->setRowHeight(22);
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $this->row += 2;
    }

    private function caption(string $text): void
    {
        $this->sheet->setCellValue([1, $this->row], $text);
        $this->sheet->getStyle([1, $this->row])->getFont()->setBold(true)->getColor()->setRGB(self::BLUE);
        $this->row++;
    }

    private function note(string $text): void
    {
        $this->sheet->setCellValue([1, $this->row], $text);
        $this->sheet->getStyle([1, $this->row])->getFont()->setItalic(true)->getColor()->setRGB('64748B');
        $this->row += 2;
    }

    /**
     * Kartu angka dashboard: kotak label (atas) + nilai besar (bawah), lebar
     * 2 kolom (atau sesuai elemen ke-4), maksimal 6 kartu per baris.
     *
     * @param  list<array{0: string, 1: mixed, 2: string, 3?: int}>  $cards  [label, nilai, jenis, lebar]
     */
    private function cards(array $cards): void
    {
        if ($cards === []) {
            $this->note('Tidak ada data.');

            return;
        }

        $col = 1;
        foreach ($cards as $card) {
            [$label, $value, $type] = $card;
            $span = $card[3] ?? 2;
            if ($col + $span - 1 > self::LAST_COL) {
                $col = 1;
                $this->row += 3;
            }
            $end = $col + $span - 1;

            $this->sheet->mergeCells([$col, $this->row, $end, $this->row]);
            $this->sheet->mergeCells([$col, $this->row + 1, $end, $this->row + 1]);
            $this->sheet->setCellValue([$col, $this->row], $label);
            $this->setValue($col, $this->row + 1, $value, $type, true);

            $labelStyle = $this->sheet->getStyle([$col, $this->row, $end, $this->row]);
            $labelStyle->getFont()->setBold(true)->setSize(9)->getColor()->setRGB('475569');
            $labelStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EFF6FF');

            $valueStyle = $this->sheet->getStyle([$col, $this->row + 1, $end, $this->row + 1]);
            $valueStyle->getFont()->setBold(true)->setSize(16)->getColor()->setRGB(self::BLUE);
            $valueStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $this->sheet->getRowDimension($this->row + 1)->setRowHeight(26);

            $box = $this->sheet->getStyle([$col, $this->row, $end, $this->row + 1]);
            $box->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');

            $col = $end + 1;
        }

        $this->row += 3;
    }

    /**
     * Tabel data + chart di sebelah kanannya (chart membaca sel tabel ini).
     *
     * @param  list<string>  $headers
     * @param  iterable<int, list<mixed>>  $rows
     * @param  string  $types  satu huruf per kolom: t teks, n angka, r rupiah, p persen, d tanggal
     * @param  array{0: string, 1: string, 2?: string|list<string>|null, 3?: list<int>}|null  $chart
     *                                                                                                [jenis bar|barh|line|pie, judul, warna, kolom seri (1-based, default [2])]
     */
    private function block(string $caption, array $headers, iterable $rows, string $types, ?array $chart = null, bool $withTotal = false): void
    {
        $top = $this->row;
        [$firstData, $lastData] = $this->table($caption, $headers, $rows, $types, $withTotal);
        $tableEnd = $this->row;

        if ($chart !== null && $lastData >= $firstData) {
            $chartCol = max(self::CHART_COL, count($headers) + 2);
            $this->chart($chart, $firstData - 1, $firstData, $lastData, $chartCol, $top, $chart[3] ?? [2]);
            $this->row = max($tableEnd, $top + self::CHART_ROWS + 1);
        }

        $this->row++;
    }

    /**
     * Tabel cabang × bulan + baris Total, chart batang bergerombol per bulan
     * (sama dengan grafik matriks dashboard).
     *
     * @param  array<int, string>  $months
     * @param  array<string, array<int, int>>  $branchMonth
     * @param  array<int, int>  $totals
     */
    private function matrix(string $caption, array $months, array $branchMonth, array $totals): void
    {
        $rows = collect($branchMonth)->map(fn ($perMonth, $branch) => array_merge(
            [$branch],
            array_map(fn ($m) => $perMonth[$m] ?? 0, array_keys($months)),
        ))->values();

        $headers = array_merge(['Cabang'], array_map('mb_strtoupper', array_values($months)));
        [$firstData, $lastData] = $this->table($caption, $headers, $rows, 't'.str_repeat('n', count($months)), true);

        if ($lastData >= $firstData) {
            $top = $this->row + 1;
            $this->chart(['bar', $caption, self::PALETTE], $firstData - 1, $firstData, $lastData, 1, $top, range(2, count($months) + 1), self::LAST_COL);
            $this->row = $top + self::CHART_ROWS + 1;
        }

        $this->row++;
    }

    /**
     * Tabel detail lebar penuh (tanpa chart), dengan AutoFilter.
     *
     * @param  list<string>  $headers
     * @param  iterable<int, list<mixed>>  $rows
     */
    private function detail(string $caption, array $headers, iterable $rows, string $types): void
    {
        [$firstData, $lastData] = $this->table($caption, $headers, $rows, $types, false);
        if ($lastData >= $firstData) {
            $this->sheet->setAutoFilter([1, $firstData - 1, count($headers), $lastData]);
            // Nama/alasan panjang dibungkus, bukan terpotong kolom sebelah.
            $this->sheet->getStyle([1, $firstData, count($headers), $lastData])->getAlignment()->setWrapText(true);
        }
        $this->row++;
    }

    /**
     * Tulis tabel di kolom A.. mulai baris aktif. Kembalikan [baris data
     * pertama, baris data terakhir] (header = pertama − 1); terakhir <
     * pertama artinya kosong.
     *
     * @param  list<string>  $headers
     * @param  iterable<int, list<mixed>>  $rows
     * @return array{0: int, 1: int}
     */
    private function table(string $caption, array $headers, iterable $rows, string $types, bool $withTotal): array
    {
        $this->caption($caption);

        $headerRow = $this->row;
        foreach ($headers as $i => $header) {
            $this->sheet->setCellValue([$i + 1, $headerRow], $header);
        }
        $headStyle = $this->sheet->getStyle([1, $headerRow, count($headers), $headerRow]);
        $headStyle->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $headStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::BLUE);
        $headStyle->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $this->row++;

        $rows = collect($rows)->values();
        $first = $this->row;

        if ($rows->isEmpty()) {
            $this->sheet->setCellValue([1, $this->row], 'Tidak ada data.');
            $this->sheet->getStyle([1, $this->row])->getFont()->setItalic(true)->getColor()->setRGB('64748B');
            $this->row++;

            return [$first, $first - 1];
        }

        foreach ($rows as $values) {
            foreach (array_values($values) as $i => $value) {
                $this->setValue($i + 1, $this->row, $value, $types[$i] ?? 't');
            }
            $this->row++;
        }
        $last = $this->row - 1;

        $body = $this->sheet->getStyle([1, $first, count($headers), $last]);
        $body->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('E2E8F0');
        $body->getAlignment()->setVertical(Alignment::VERTICAL_TOP);

        if ($withTotal) {
            $this->sheet->setCellValue([1, $this->row], 'TOTAL');
            for ($c = 2; $c <= count($headers); $c++) {
                $type = $types[$c - 1] ?? 't';
                if (in_array($type, ['n', 'r'], true)) {
                    $letter = Coordinate::stringFromColumnIndex($c);
                    // Rumus, bukan angka mati — ikut berubah kalau sel diedit.
                    $this->sheet->setCellValue([$c, $this->row], "=SUM({$letter}{$first}:{$letter}{$last})");
                    $this->sheet->getStyle([$c, $this->row])->getNumberFormat()->setFormatCode(self::FORMATS[$type]);
                }
            }
            $totalStyle = $this->sheet->getStyle([1, $this->row, count($headers), $this->row]);
            $totalStyle->getFont()->setBold(true);
            $totalStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2EFDA');
            $this->row++;
        }

        return [$first, $last];
    }

    /**
     * @param  array{0: string, 1: string, 2?: string|list<string>|null}  $spec
     * @param  list<int>  $seriesCols
     */
    private function chart(array $spec, int $headerRow, int $first, int $last, int $col, int $top, array $seriesCols, int $endCol = self::LAST_COL): void
    {
        [$kind, $title] = $spec;
        $color = $spec[2] ?? null;
        $count = $last - $first + 1;
        $ref = fn (int $c, int $r1, ?int $r2 = null) => "'".str_replace("'", "''", $this->sheet->getTitle())."'!$"
            .Coordinate::stringFromColumnIndex($c).'$'.$r1.($r2 !== null ? ':$'.Coordinate::stringFromColumnIndex($c).'$'.$r2 : '');

        $labels = [];
        $values = [];
        foreach ($seriesCols as $i => $c) {
            $labels[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $ref($c, $headerRow), null, 1);
            $format = $this->sheet->getStyle([$c, $first])->getNumberFormat()->getFormatCode();
            $series = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $ref($c, $first, $last), $format, $count);

            if ($kind === 'pie') {
                $series->setFillColor(is_array($color) ? $color : self::PALETTE);
            } elseif (is_array($color)) {
                $series->setFillColor($color[$i % count($color)]);
            } elseif (count($seriesCols) > 1) {
                $series->setFillColor(self::PALETTE[$i % count(self::PALETTE)]);
            } else {
                $series->setFillColor($color ?? ($kind === 'line' ? self::BLUE : self::ORANGE));
            }
            $values[] = $series;
        }
        $categories = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $ref(1, $first, $last), null, $count)];

        $type = match ($kind) {
            'line' => DataSeries::TYPE_LINECHART,
            'pie' => DataSeries::TYPE_PIECHART,
            default => DataSeries::TYPE_BARCHART,
        };
        $grouping = match ($kind) {
            'line' => DataSeries::GROUPING_STANDARD,
            'pie' => null,
            default => DataSeries::GROUPING_CLUSTERED,
        };
        $dataSeries = new DataSeries($type, $grouping, range(0, count($values) - 1), $labels, $categories, $values);
        if ($kind === 'bar' || $kind === 'barh') {
            $dataSeries->setPlotDirection($kind === 'barh' ? DataSeries::DIRECTION_BAR : DataSeries::DIRECTION_COL);
        }

        $layout = new Layout;
        if ($kind === 'pie') {
            $layout->setShowPercent(true);
        } else {
            $layout->setShowVal(true);
        }

        $legend = ($kind === 'pie' || count($values) > 1) ? new Legend(Legend::POSITION_RIGHT, null, false) : null;

        // Batang horizontal: Excel menggambar kategori pertama di BAWAH,
        // dashboard di ATAS — balik sumbu kategori supaya urutan sama.
        $xAxis = new Axis;
        if ($kind === 'barh') {
            $xAxis->setAxisOrientation(Properties::ORIENTATION_REVERSED);
        }

        // Sumbu nilai: mulai 0 kalau datanya tidak negatif (Excel default
        // memotong sumbu — 38 vs 35 tampak seperti 10× lipat), dan langkah 1
        // untuk hitungan kecil supaya label sumbu tidak dobel (1, 1, 2, 2…).
        $numbers = [];
        foreach ($seriesCols as $c) {
            for ($r = $first; $r <= $last; $r++) {
                $v = $this->sheet->getCell([$c, $r])->getValue();
                if (is_int($v) || is_float($v)) {
                    $numbers[] = $v;
                }
            }
        }
        $yAxis = new Axis;
        if ($kind !== 'pie' && $numbers !== [] && min($numbers) >= 0) {
            $yAxis->setAxisOption('minimum', 0);
            if (max($numbers) <= 8 && is_int(max($numbers))) {
                $yAxis->setAxisOption('major_unit', 1);
            }
        }

        $chart = new Chart('chart'.(++$this->chartSeq), new Title($title), $legend, new PlotArea($layout, [$dataSeries]), xAxis: $xAxis, yAxis: $yAxis);
        $chart->setTopLeftPosition(Coordinate::stringFromColumnIndex($col).$top);
        $chart->setBottomRightPosition(Coordinate::stringFromColumnIndex($endCol + 1).($top + self::CHART_ROWS));
        $this->sheet->addChart($chart);
    }

    /**
     * Paragraf ANALISIS (dirangkai CsReportService) — baris gabungan A:L, wrap.
     *
     * @param  list<string|null>  $texts
     */
    private function paragraphs(array $texts): void
    {
        foreach (array_filter($texts) as $text) {
            $range = [1, $this->row, self::LAST_COL, $this->row];
            $this->sheet->mergeCells($range);
            $this->sheet->setCellValue([1, $this->row], $text);
            $style = $this->sheet->getStyle($range);
            $style->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
            $style->getBorders()->getLeft()->setBorderStyle(Border::BORDER_THICK)->getColor()->setRGB(self::BLUE);
            $this->sheet->getRowDimension($this->row)->setRowHeight(max(30, 15 * (int) ceil(mb_strlen($text) / 180)));
            $this->row += 2;
        }
    }

    private function setValue(int $col, int $row, mixed $value, string $type, bool $placeholder = false): void
    {
        // Sel ANGKA kosong di tabel dibiarkan kosong, bukan "–": chart membaca
        // kolom ini, dan satu teks di cache angka chart membuat Excel menolak
        // membuka file ("Unable to get the Open property", dibuktikan
        // 2026-11-30). "–" hanya untuk kartu & kolom teks.
        if (($value === null || $value === '') && ! $placeholder && in_array($type, ['n', 'r', 'p'], true)) {
            return;
        }

        if ($value === null || $value === '') {
            $this->sheet->setCellValue([$col, $row], '–');
            $this->sheet->getStyle([$col, $row])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            return;
        }

        if ($type === 'd' && $value instanceof CarbonInterface) {
            $value = ExcelDate::PHPToExcel($value->copy()->startOfDay());
        } elseif ($type === 't') {
            // Teks eksplisit — CID/angka berawalan 0 tidak berubah jadi angka.
            $this->sheet->setCellValueExplicit([$col, $row], (string) $value, DataType::TYPE_STRING);

            return;
        }

        $this->sheet->setCellValue([$col, $row], is_numeric($value) ? $value + 0 : $value);
        $this->sheet->getStyle([$col, $row])->getNumberFormat()->setFormatCode(self::FORMATS[$type] ?? '@');
    }

    /**
     * Collection label => nilai → baris [label, nilai].
     *
     * @param  Collection<string, mixed>|array<string, mixed>  $counts
     * @return Collection<int, list<mixed>>
     */
    private function pairs(Collection|array $counts): Collection
    {
        return collect($counts)->map(fn ($value, $label) => [(string) $label, $value])->values();
    }

    /**
     * Baris [bulan, nilai, pertumbuhan vs bulan sebelumnya] — pertumbuhan
     * bulan pertama 0% (sama dengan tabel OMZET/Deactivation dashboard).
     *
     * @param  array<int, string>  $months
     * @param  array<int, float|int>  $perMonth
     * @param  array<string, float|null>  $growth  "Februari - Januari" => …
     * @return Collection<int, list<mixed>>
     */
    private function withGrowth(array $months, array $perMonth, array $growth): Collection
    {
        $growthValues = array_values($growth);

        return collect(array_keys($months))->values()->map(fn ($m, $i) => [
            $months[$m],
            $perMonth[$m] ?? 0,
            $i === 0 ? 0.0 : ($growthValues[$i - 1] ?? null), // dashboard: bulan pertama 0,00%
        ]);
    }
}
