<?php

namespace Tests\Feature;

use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use Database\Seeders\ActionSeeder;
use Database\Seeders\CsReportExcelSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Export Laporan CS: satu file .xlsx, Sheet 1 Bulanan, Sheet 2 Semester 1,
 * Sheet 3 Semester 2 — kartu + chart Excel asli + tabel, angkanya harus sama
 * dengan dashboard (sumber sama).
 */
class CsReportExportExcelTigaSheetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
    }

    #[Test]
    public function export_berisi_sheet_bulanan_semester_1_dan_semester_2_dengan_kartu_chart_dan_angka_sama_dashboard(): void
    {
        $this->seed(CsReportExcelSeeder::class);
        $this->loginAsAdmin();

        $response = $this->get(route('reports.cs.export', ['period' => '2026-10']));
        $response->assertOk();
        $this->assertStringContainsString('laporan-cs-2026-10.xlsx', $response->headers->get('content-disposition'));

        $path = $response->getFile()->getPathname();
        $reader = IOFactory::createReader('Xlsx');
        $reader->setIncludeCharts(true);
        $book = $reader->load($path);

        $this->assertSame(['Bulanan Oktober 2026', 'Semester 1 2026', 'Semester 2 2026'], $book->getSheetNames());

        // Sheet 1 — kartu (label di atas, nilai di bawah) = angka Oktober CsReportSamaDenganExcelTest.
        $monthly = $book->getSheet(0);
        $this->assertSame(15685000, (int) $this->card($monthly, 'Omset'));
        $this->assertSame(121, (int) $this->card($monthly, 'Total PSB'));
        $this->assertSame(140, (int) $this->card($monthly, 'Total Registrasi'));
        $this->assertSame(8, (int) $this->card($monthly, 'Cancelled'));
        $this->assertSame(10305900, (int) $this->card($monthly, 'Revenue Loss'));
        $this->assertSame(73, (int) $this->card($monthly, 'Deactivation'));
        $this->assertNotNull($this->find($monthly, 'PELANGGAN GAGAL'));
        $this->assertNotNull($this->find($monthly, 'Daftar Pelanggan Gagal'));
        $this->assertNull($this->find($monthly, 'Leads Client'));

        // Chart Excel asli ikut — tiap grafik dashboard bulanan (13 grafik).
        $this->assertCount(13, $monthly->getChartCollection());

        // Lebar kolom diset → Rupiah/tanggal tidak tampil "#####".
        $this->assertGreaterThanOrEqual(18, $monthly->getColumnDimension('B')->getWidth());

        // Sheet 2 & 3 — kartu sama dengan dashboard mode semester + chart.
        foreach ([1 => 1, 2 => 2] as $semester => $index) {
            $dashboard = $this->get(route('reports.cs.index', ['mode' => 'semester', 'year' => 2026, 'semester' => $semester]))->assertOk()->viewData('report');
            $sheet = $book->getSheet($index);

            $this->assertStringContainsString('SEMESTER '.($semester === 1 ? 'I ' : 'II '), (string) $sheet->getCell('A1')->getValue());
            $this->assertSame($dashboard['install']['total'], (int) $this->card($sheet, 'Total Installation'));
            $this->assertSame((int) $dashboard['install']['revenue'], (int) $this->card($sheet, 'Total Revenue'));
            $this->assertSame($dashboard['deactivation']['total'], (int) $this->card($sheet, 'Total Deactivation'));
            $this->assertNotEmpty($sheet->getChartCollection());
        }
        $this->assertGreaterThan(0, (int) $this->card($book->getSheet(1), 'Total Installation'));

        $book->disconnectWorksheets();
        @unlink($path);
    }

    #[Test]
    public function export_butuh_permission_dan_pop_dalam_scope(): void
    {
        // Sales tidak punya cs_report.export.
        $sales = User::factory()->create(['role_id' => Role::where('code', 'sales')->value('id'), 'status' => 'active']);
        $this->actingAs($sales)->get(route('reports.cs.export', ['period' => '2026-10']))->assertForbidden();

        // CS punya export, tapi Region di luar scope → 403.
        $own = Pop::factory()->create();
        $other = Pop::factory()->create();
        $cs = User::factory()->create(['role_id' => Role::where('code', 'customer_service')->value('id'), 'status' => 'active']);
        $scope = UserRoleScope::create(['user_id' => $cs->id, 'role_id' => $cs->role_id, 'scope_type' => 'selected_pop']);
        $scope->targets()->create(['pop_id' => $own->id]);

        $this->actingAs($cs)->get(route('reports.cs.export', ['period' => '2026-10', 'pop_id' => $other->id]))->assertForbidden();

        $response = $this->actingAs($cs)->get(route('reports.cs.export', ['period' => '2026-10', 'pop_id' => $own->id]));
        $response->assertOk();
        @unlink($response->getFile()->getPathname());

        // Tombol hanya tampil bagi yang berhak.
        $this->actingAs($cs)->get(route('reports.cs.index'))->assertSee('Export Excel');
        $this->actingAs($sales)->get(route('reports.cs.index'))->assertDontSee('Export Excel');
    }

    /**
     * Koordinat [kolom, baris] sel pertama berisi teks persis $text.
     *
     * @return array{0: int, 1: int}|null
     */
    private function find(Worksheet $sheet, string $text): ?array
    {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                if ($cell->getValue() === $text) {
                    return [Coordinate::columnIndexFromString($cell->getColumn()), $cell->getRow()];
                }
            }
        }

        return null;
    }

    /** Nilai kartu = sel tepat di bawah labelnya. */
    private function card(Worksheet $sheet, string $label): mixed
    {
        $at = $this->find($sheet, $label);
        $this->assertNotNull($at, "Kartu '{$label}' tidak ada di sheet {$sheet->getTitle()}.");

        return $sheet->getCell([$at[0], $at[1] + 1])->getValue();
    }
}
