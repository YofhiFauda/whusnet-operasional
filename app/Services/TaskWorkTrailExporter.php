<?php

namespace App\Services;

use App\Models\FopTask;
use App\Models\Task;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Export PDF Jejak Pekerjaan satu task (ADHOC-336 K7). Awalnya Excel, diubah
 * ke PDF atas permintaan user 2026-11-30 — dokumen audit lebih enak dibaca &
 * diarsip sebagai PDF. Isinya SAMA dengan yang tampil di halaman
 * (TaskWorkTrailService) — tidak ada data tambahan, jadi cukup memakai izin
 * lihat halamannya, bukan permission baru.
 */
class TaskWorkTrailExporter
{
    public function __construct(private readonly TaskWorkTrailService $trails) {}

    public function download(?FopTask $fopTask, ?Task $task): Response
    {
        $task ??= $fopTask?->task;
        $fopTask ??= $task?->fopTask;
        $number = $task?->task_number ?? $fopTask?->task_number ?? 'task';

        // Font DejaVu (supaya "→" tercetak) ditanam utuh = ~1 MB per file;
        // subsetting cuma menanam glyph yang dipakai. Lokal di dokumen ini saja,
        // tidak mengubah config global PDF gudang/kwitansi.
        $pdf = Pdf::loadView('tasks.work-trail-pdf', $this->viewData($fopTask, $task))
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true);

        return $pdf->download('Riwayat-'.$number.'-'.now()->format('Ymd-His').'.pdf');
    }

    /**
     * Dipisah supaya test bisa memeriksa isi dokumen tanpa membongkar PDF.
     *
     * @return array<string, mixed>
     */
    public function viewData(?FopTask $fopTask, ?Task $task): array
    {
        $trail = $this->trails->build($fopTask, $task);
c:\Users\yopip\Downloads\Report-CS 2026.xlsx
        return [
            'trail' => $trail,
            'number' => $task?->task_number ?? $fopTask?->task_number ?? 'task',
            'summary' => [
                'Nomor Task FOP' => $fopTask?->task_number,
                'Nomor Task' => $task?->task_number,
                'Tipe' => ($fopTask?->category ?? $task?->task_type)?->label(),
                'Cabang' => $fopTask?->pop?->name ?? $task?->pop?->name,
                'Tugas' => $fopTask?->tugas ?? $task?->title,
                'Issue' => $fopTask?->issue,
                'Status Task' => $task?->status?->label(),
                'Ringkasan pekerjaan' => $task?->maintenanceReport?->kendala_teknis,
            ],
            'printedAt' => now()->format('d/m/Y H:i'),
            'printedBy' => auth()->user()?->name ?? 'Sistem',
        ];
    }
}
