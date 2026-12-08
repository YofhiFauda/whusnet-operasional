<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Events\FopTaskUpdated;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerSurvey;
use App\Models\FopTask;
use App\Models\Ticket;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jalur ganti tanggal permintaan pelanggan.
 *
 * Tanggalnya hidup di tiga tempat (tiket, FopTask, dan survey untuk
 * pemasangan). Menulis salah satunya saja membuat halaman-halaman menampilkan
 * janji yang berbeda, dan khusus PSB nilai di FopTask akan ditimpa lagi dari
 * survey saat papan FOP disinkron.
 *
 * Jejaknya di audit log, BUKAN di ticket_histories / fop_task_status_history —
 * dua tabel itu punya penulis tunggal masing-masing.
 */
class ClientRequestDateService
{
    private const ACTION = 'ubah_tanggal_permintaan';

    public function change(Ticket|FopTask $subject, ?string $date, ?string $reason): void
    {
        $ticket = $subject instanceof Ticket ? $subject : $subject->ticket()->first();
        $fopTask = $subject instanceof FopTask ? $subject : $subject->fopTask()->first();

        $old = $subject->client_request_date?->toDateString();
        $new = $date ? Carbon::parse($date)->toDateString() : null;

        if ($old === $new) {
            return;
        }

        DB::transaction(function () use ($subject, $ticket, $fopTask, $old, $new, $reason) {
            $ticket?->forceFill(['client_request_date' => $new])->save();
            $fopTask?->forceFill(['client_request_date' => $new])->save();

            if ($fopTask?->category === TaskType::PEMASANGAN) {
                $fopTask->customer?->latestSurvey()->first()?->update(['requested_installation_date' => $new]);
            }

            AuditLog::log(
                $subject,
                self::ACTION,
                ['client_request_date' => $old],
                ['client_request_date' => $new, 'reason' => $reason],
            );
        });

        if ($fopTask) {
            FopTaskUpdated::dispatch($fopTask->fresh());
        }
    }

    /**
     * Tanggal yang diganti lewat data survey (Verifikasi / Laporan Pemasangan).
     *
     * Dicatat atas nama pelanggan karena di tahap ini Task FOP bisa belum ada.
     * Kalau task pemasangannya sudah ada dan masih terbuka, tanggalnya ikut
     * dipindah — kalau tidak, batas SLA di papan FOP tetap memakai janji lama.
     */
    public function recordSurveyChange(CustomerSurvey $survey, ?string $old, ?string $reason): void
    {
        $new = $survey->requested_installation_date?->toDateString();

        if ($old === $new) {
            return;
        }

        $fopTask = FopTask::query()
            ->where('customer_id', $survey->customer_id)
            ->where('category', TaskType::PEMASANGAN->value)
            ->whereNotIn('status', [TaskStatus::SELESAI->value, TaskStatus::DIBATALKAN->value])
            ->latest('id')
            ->first();

        $fopTask?->forceFill(['client_request_date' => $new])->save();

        AuditLog::log(
            $survey->customer,
            self::ACTION,
            ['client_request_date' => $old],
            ['client_request_date' => $new, 'reason' => $reason],
        );

        if ($fopTask) {
            FopTaskUpdated::dispatch($fopTask->fresh());
        }
    }

    /**
     * Riwayat gabungan sisi tiket, FopTask, dan data survey pelanggan, terbaru di atas.
     *
     * @return Collection<int, AuditLog>
     */
    public function history(?Ticket $ticket, ?FopTask $fopTask, ?Customer $customer = null): Collection
    {
        // Perubahan lewat data survey tercatat di pelanggan; task pemasangan ikut membacanya.
        if ($fopTask?->category === TaskType::PEMASANGAN) {
            $customer ??= $fopTask->customer;
        }

        $subjects = array_values(array_filter([$ticket, $fopTask, $customer]));

        if ($subjects === []) {
            return collect();
        }

        return AuditLog::query()
            ->with('user:id,name')
            ->where('action', self::ACTION)
            ->where(function ($query) use ($subjects) {
                foreach ($subjects as $subject) {
                    $query->orWhere(fn ($q) => $q
                        ->where('auditable_type', $subject->getMorphClass())
                        ->where('auditable_id', $subject->getKey()));
                }
            })
            ->latest('id')
            ->get();
    }
}
