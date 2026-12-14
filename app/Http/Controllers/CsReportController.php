<?php

namespace App\Http\Controllers;

use App\Enums\WorkflowTransition;
use App\Models\Customer;
use App\Models\RegistrationCancelCategory;
use App\Services\CsReportExcelExportService;
use App\Services\CsReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Dashboard Laporan CS — tampilan sistem untuk template `Report-CS 2026.xlsx`.
 * Tipis: validasi filter, cek Region filter masih dalam scope, delegasi ke
 * CsReportService (semua rumus di sana).
 */
class CsReportController extends Controller
{
    public function index(Request $request, CsReportService $service): View
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'in:monthly,semester'],
            'period' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'semester' => ['nullable', 'in:1,2'],
            'pop_id' => ['nullable', 'integer'],
        ]);

        $user = $request->user();
        $mode = $validated['mode'] ?? 'monthly';
        $period = $validated['period'] ?? now()->format('Y-m');
        $year = (int) ($validated['year'] ?? now()->year);
        $semester = (int) ($validated['semester'] ?? (now()->month <= 6 ? 1 : 2));
        $popId = isset($validated['pop_id']) ? (int) $validated['pop_id'] : null;

        $branches = $service->branchesFor($user);

        // pop_id di luar scope → 403, bukan diam-diam dikosongkan.
        abort_if($popId && ! $branches->contains('id', $popId), 403, 'Anda tidak memiliki akses ke Region ini.');

        [$periodYear, $periodMonth] = array_map('intval', explode('-', $period));

        return view('reports.cs.index', [
            'mode' => $mode,
            'period' => $period,
            'periodLabel' => CsReportService::monthName($periodMonth).' '.$periodYear,
            'year' => $year,
            'semester' => $semester,
            'popId' => $popId,
            'branches' => $branches,
            'popLabel' => $popId ? $branches->firstWhere('id', $popId)?->name : 'Semua Region Akses',
            'report' => $mode === 'semester'
                ? $service->semester($user, $year, $semester, $popId)
                : $service->monthly($user, $period, $popId),
            'canUpdate' => $user->hasPermission('cs_report.update'),
            'canExport' => $user->hasPermission('cs_report.export'),
            // Export: sheet Bulanan = periode terpilih; dari mode semester
            // dipakai bulan terakhir semester itu (tahunnya sama → sheet
            // Semester 1 & 2 tetap tahun yang sedang dilihat).
            'exportPeriod' => $mode === 'semester' ? sprintf('%04d-%02d', $year, $semester === 1 ? 6 : 12) : $period,
            // Dropdown Kategori Cancel: kategori aktif + yang nonaktif tetap
            // ditampilkan supaya pilihan lama di baris tidak hilang diam-diam.
            'cancelCategories' => RegistrationCancelCategory::query()->ordered()->get(['id', 'name', 'is_active']),
        ]);
    }

    /**
     * Export .xlsx 3 sheet: Bulanan (periode terpilih), Semester 1 & 2 (tahun
     * periode itu). Filter Region sama dengan dashboard, scope dicek sama persis.
     */
    public function export(Request $request, CsReportService $service, CsReportExcelExportService $exporter): BinaryFileResponse
    {
        $validated = $request->validate([
            'period' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'pop_id' => ['nullable', 'integer'],
        ]);

        $user = $request->user();
        $period = $validated['period'] ?? now()->format('Y-m');
        $popId = isset($validated['pop_id']) ? (int) $validated['pop_id'] : null;

        $branches = $service->branchesFor($user);
        abort_if($popId && ! $branches->contains('id', $popId), 403, 'Anda tidak memiliki akses ke Region ini.');
        $popLabel = $popId ? (string) $branches->firstWhere('id', $popId)?->name : 'Semua Region Akses';

        $path = $exporter->export($user, $period, $popId, $popLabel);
        $filename = 'laporan-cs-'.$period.($popId ? '-'.str($popLabel)->slug() : '').'.xlsx';

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * CS mengisi Kategori Cancel satu registrasi Cancelled langsung dari
     * tabel "Registrasi Cancelled" di laporan. Sengaja inline per baris (bukan
     * halaman create): isinya satu dropdown master tertutup — tidak ada
     * validasi bebas yang bisa hilang saat redirect balik ke laporan.
     * Redirect balik ke laporan dengan filter yang sama (PRG).
     */
    public function updateCancelCategory(Request $request, int $customer): RedirectResponse
    {
        $validated = $request->validate([
            'cancel_category_id' => ['nullable', 'integer', Rule::exists('registration_cancel_categories', 'id')],
            'period' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'pop_id' => ['nullable', 'integer'],
        ]);

        // Pelanggan di luar Region scope → 404 (tidak membocorkan keberadaannya).
        $record = Customer::query()->applyUserScope($request->user())->findOrFail($customer);

        abort_unless($record->status === WorkflowTransition::REJECTED->value, 422, 'Kategori Cancel hanya untuk registrasi yang Cancelled.');

        // Kategori NONAKTIF tidak boleh dipilih baru, tapi baris yang memang
        // sudah memakainya boleh disimpan ulang tanpa diubah (dropdown
        // menampilkannya sebagai "(nonaktif)") — jangan paksa CS menggantinya.
        $categoryId = isset($validated['cancel_category_id']) ? (int) $validated['cancel_category_id'] : null;
        if ($categoryId !== null && $categoryId !== $record->cancel_category_id
            && ! RegistrationCancelCategory::query()->active()->whereKey($categoryId)->exists()) {
            throw ValidationException::withMessages(['cancel_category_id' => 'Kategori Cancel sudah nonaktif, pilih kategori lain.']);
        }

        $record->update(['cancel_category_id' => $categoryId]);

        return redirect()
            ->route('reports.cs.index', array_filter([
                'mode' => 'monthly',
                'period' => $validated['period'] ?? null,
                'pop_id' => $validated['pop_id'] ?? null,
            ]))
            ->with('success', "Kategori Cancel {$record->full_name} disimpan.");
    }
}
