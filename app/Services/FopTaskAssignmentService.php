<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\FopTask;
use App\Models\FopTaskStatusHistory;
use App\Models\User;

/**
 * Pasang teknisi ke FopTask + efek ikutannya (status Draft/Pending →
 * Terjadwal, Task eksekusi dibuat/diperbarui).
 *
 * Diekstrak dari FopTaskController::update() supaya Setujui Rekomendasi NOC
 * (FopTaskRecommendationService::approve()) menjadwalkan lewat jalur yang
 * PERSIS sama dengan assign manual — jalur kedua yang menyimpang berarti
 * riwayat status dobel atau Task eksekusi yang tidak terbentuk
 * (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md §5.4).
 *
 * Rebuild tim harian SENGAJA tetap di pemanggil: pemanggil yang tahu tanggal
 * lama/baru mana yang harus di-rebuild dan konflik mana yang perlu dilaporkan.
 * Dipanggil di dalam transaksi pemanggil.
 */
class FopTaskAssignmentService
{
    /**
     * @param  list<int|string>  $technicians
     * @param  list<int>  $oldTechnicianIds  id teknisi SEBELUM perubahan, terurut
     * @param  string  $originalStatus  status FopTask SEBELUM field apa pun diubah
     */
    public function syncTechnicians(FopTask $fopTask, array $technicians, array $oldTechnicianIds, string $originalStatus, User $actor): void
    {
        $newTechnicianIds = collect($technicians)->sort()->values()->all();

        if ($newTechnicianIds !== $oldTechnicianIds) {
            $fopTask->team_id = null;
            if ($fopTask->manual_override_at !== null) {
                $fopTask->manual_override_at = null;
            }
            $fopTask->save();
        }

        $fopTask->technicians()->sync($technicians);

        // BUG FIX: tiket yang asalnya Draft (biasanya dari Ticketing —
        // belum ada teknisi/Task eksekusi) dan baru di-assign teknisi di
        // SINI (lewat modal Edit di tabel, bukan form Create) sebelumnya
        // status-nya gak pernah ikut naik ke Terjadwal — modal Edit
        // ngirim 'status' hidden = nilai lama ('draft'), dan blok status
        // di FopTaskController::update() cuma nulis ulang nilai yang sama.
        // Akibatnya Task eksekusi kebuat + teknisi ke-assign beneran, tapi
        // fop_tasks.status nyangkut 'draft' selamanya, dan Ticket yang
        // nyambung ke tiket ini macet di bucket "Ticket Masuk"
        // (Ticket::scopeInBucket() baca kolom ini apa adanya).
        $isDraftBump = $originalStatus === TaskStatus::DRAFT->value
            && $fopTask->status === TaskStatus::DRAFT
            && ! empty($technicians);

        if ($isDraftBump) {
            $fopTask->status = TaskStatus::TERJADWAL;
            $fopTask->save();

            FopTaskStatusHistory::create([
                'fop_task_id' => $fopTask->id,
                'from_status' => TaskStatus::DRAFT->value,
                'to_status' => TaskStatus::TERJADWAL->value,
                'changed_by' => $actor->id,
                'changed_at' => now(),
            ]);
        }

        // PENDING ikut dibangunkan di sini — task yang dipending
        // (TaskService::releaseTeamAndSetPending()) lalu di-assign
        // ulang tim lewat modal Edit kena bug yang sama kayak
        // Draft di atas: modal gak punya field status buat FOP ubah
        // manual (lihat komentar modal.isEdit di blade), jadi tanpa
        // ini status nyangkut 'pending' SELAMANYA walau tim udah
        // lengkap, dan TaskService::start() nolak mulai task selain
        // status Terjadwal — teknisi gak akan pernah bisa mulai kerja
        // lagi.
        //
        // BEDA dari fix Draft: di sini Task eksekusi SUDAH ada
        // ($fopTask->task_id terisi), jadi status-nya TIDAK di-set
        // manual di sini — cukup titipkan 'status' ke TaskService::
        // update() di bawah dan biarkan TaskObserver::updated() (satu-
        // satunya penulis sync Task->FopTask) yang mengangkat
        // fop_tasks.status + nulis fop_task_status_history dengan
        // from_status yang akurat ('pending', bukan 'terjadwal' kalau
        // kita keburu ubah sendiri duluan). Nulis manual DI SINI JUGA
        // bikin riwayat dobel — satu dari sini, satu lagi otomatis
        // dari observer.
        $resumesFromPending = $originalStatus === TaskStatus::PENDING->value
            && $fopTask->status === TaskStatus::PENDING
            && ! empty($technicians)
            && $fopTask->task_id;

        if ($resumesFromPending) {
            $fopTask->pending_reason = null;
            $fopTask->save();
        }

        if (empty($technicians) && ! $fopTask->task_id) {
            return;
        }

        // Title dibuat polos — prefix "[Nama Team]" diisi oleh
        // FopTaskTeamService::rebuildTeamsForDate() setelah ini (bukan ditebak di sini).
        //
        // description CUMA dari issue — lihat komentar senada di
        // FopTaskController::store() soal kenapa fop_task->notes gak boleh ikut digabung.
        $taskData = [
            'customer_id' => $fopTask->customer_id,
            'pop_id' => $fopTask->pop_id,
            'task_type' => $fopTask->category->value,
            'title' => 'FOP: '.$fopTask->tugas,
            'description' => $fopTask->issue,
            'team_member_ids' => $technicians,
            'scheduled_at' => $fopTask->task_date,
            'conflict_override' => true,
        ];

        if ($resumesFromPending) {
            $taskData['status'] = TaskStatus::TERJADWAL->value;
            $taskData['pending_reason'] = null;
        }

        if (! $fopTask->task_id && ! empty($technicians)) {
            // createForFopTask(), bukan create(): Survey/PSB memakai
            // Task antrean yang sudah ada — lihat docblock-nya.
            $task = app(TaskService::class)->createForFopTask($fopTask, $taskData, $actor);
            $fopTask->task_id = $task->id;
            $fopTask->save();
        } elseif ($fopTask->task_id) {
            app(TaskService::class)->update($fopTask->task, $taskData, $actor);
        }
    }
}
