<?php

namespace App\Services;

use App\Enums\CableStatus;
use App\Enums\InventoryTransactionType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\AuditLog;
use App\Models\FopTask;
use App\Models\InfrastructureCable;
use App\Models\InventoryTransaction;
use App\Models\NetworkNode;
use App\Models\NetworkNodePort;
use App\Models\Task;
use App\Models\TaskInfrastructureAction;
use App\Models\TaskMemberRelease;
use App\Support\TaskAuditTimeline;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Jejak pekerjaan satu task untuk audit (ADHOC-336,
 * docs/plan/infrastruktur/rancangan-jejak-audit-riwayat-task-infra.md).
 *
 * Kenapa ada: Riwayat Task FOP dan Detail Task dulu menyusun tampilan
 * laporan sendiri-sendiri — Riwayat FOP tidak memuat tindakan infra sama
 * sekali, Detail Task cuma kenal 6 jenis tindakan & lokasi node. Auditor
 * tidak bisa menjawab "FOP minta apa, teknisi lapor apa, siapa, kapan, barang
 * mana". Satu penyusun ini dipakai KEDUA halaman + export Excel, supaya isinya
 * tidak menyimpang lagi.
 *
 * MURNI MEMBACA. Tidak ada penulis riwayat baru: semua sumber sudah ada
 * (fop_task_status_history, audit_logs Task & Master Kabel, ledger gudang,
 * task_infrastructure_actions). Pembagian penulis riwayat Ticket/FopTask
 * (CLAUDE.md) tidak tersentuh.
 *
 * Semua query menempel ke satu FopTask/Task yang sudah lolos otorisasi
 * halaman pemanggilnya — tidak ada query lintas Region.
 */
class TaskWorkTrailService
{
    /**
     * @return array{
     *     plan: ?array{area: ?string, action: ?string, cable: ?string},
     *     realization: ?array{locations: list<string>, actions: list<string>},
     *     deviations: list<string>,
     *     actions: list<array<string, mixed>>,
     *     transactions: list<array<string, mixed>>,
     *     timeline: list<array{at: Carbon, actor: string, event: string, detail: ?string}>
     * }
     */
    public function build(?FopTask $fopTask, ?Task $task): array
    {
        $task ??= $fopTask?->task;
        $fopTask ??= $task?->fopTask;

        $actionModels = $this->actionModels($task);
        $actions = $this->actionRows($actionModels);
        $transactions = $this->otherTransactions($fopTask, $actionModels);
        $isInfra = in_array($fopTask?->category ?? $task?->task_type, [TaskType::OREQ, TaskType::INFR], true);
        $reported = $task?->maintenanceReport !== null || $actionModels->isNotEmpty();

        return [
            'plan' => $isInfra ? $this->plan($fopTask) : null,
            'realization' => $isInfra && $reported ? $this->realization($actions) : null,
            'deviations' => $isInfra && $reported ? $this->deviations($fopTask, $actionModels) : [],
            'actions' => $actions,
            'transactions' => $transactions,
            'timeline' => $this->timeline($fopTask, $task, $actions, $transactions),
        ];
    }

    /** @return Collection<int, TaskInfrastructureAction> */
    private function actionModels(?Task $task): Collection
    {
        if ($task === null) {
            return collect();
        }

        return TaskInfrastructureAction::query()->where('task_id', $task->id)
            ->with(['node', 'technician:id,name', 'cable.endA:id,code,name', 'cable.endB:id,code,name',
                'transactions.serial:id,serial_number', 'transactions.item:id,name,unit', 'transactions.createdBy:id,name'])
            ->orderBy('id')->get();
    }

    /** @return array{area: ?string, action: ?string, cable: ?string} */
    private function plan(?FopTask $fopTask): array
    {
        if ($fopTask === null) {
            return ['area' => null, 'action' => null, 'cable' => null];
        }
        $cable = $fopTask->scope_infrastructure_cable_id !== null
            ? InfrastructureCable::query()->with(['endA:id,code,name', 'endB:id,code,name'])->find($fopTask->scope_infrastructure_cable_id)
            : null;

        return [
            'area' => $fopTask->scope_snapshot['breadcrumb'] ?? null,
            'action' => app(FopTaskInfrastructurePlanService::class)->label($fopTask),
            'cable' => $cable !== null ? $this->cableLabel($cable) : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $actions
     * @return array{locations: list<string>, actions: list<string>}
     */
    private function realization(array $actions): array
    {
        $counts = collect($actions)->countBy('label');

        return [
            'locations' => collect($actions)->map(fn (array $row) => $row['cable'] ?? $row['location'])->filter()->unique()->values()->all(),
            'actions' => $counts->map(fn (int $count, string $label) => $count > 1 ? "{$label} ×{$count}" : $label)->values()->all(),
        ];
    }

    /**
     * Penanda "berbeda dari rencana" — informasi, bukan kesalahan: laporan
     * memang boleh berbeda dari rencana (ADHOC-330). Lokasi di luar area
     * tidak dicek di sini karena server sudah menolaknya saat laporan dikirim.
     *
     * @param  Collection<int, TaskInfrastructureAction>  $actions
     * @return list<string>
     */
    private function deviations(?FopTask $fopTask, Collection $actions): array
    {
        if ($fopTask === null) {
            return [];
        }
        $notes = [];
        $planned = $fopTask->infra_plan_action_type;
        if ($planned !== null && ! $actions->contains('action_type', $planned)) {
            $label = TaskInfrastructureActionService::ACTION_LABELS[$planned] ?? $planned;
            $notes[] = $actions->isEmpty()
                ? "Rencana «{$label}», tapi laporan tanpa tindakan jaringan."
                : "Rencana «{$label}» tidak ada di laporan.";
        }
        $plannedCable = $fopTask->scope_infrastructure_cable_id;
        $cableActions = $actions->whereIn('action_type', TaskInfrastructureActionService::CABLE_ACTIONS);
        if ($plannedCable !== null && $cableActions->isNotEmpty() && ! $cableActions->contains('infrastructure_cable_id', $plannedCable)) {
            $notes[] = 'Kabel yang dikerjakan berbeda dari kabel rencana FOP.';
        }

        return $notes;
    }

    /**
     * @param  Collection<int, TaskInfrastructureAction>  $actions
     * @return list<array<string, mixed>>
     */
    private function actionRows(Collection $actions): array
    {
        if ($actions->isEmpty()) {
            return [];
        }
        $portIds = $actions->flatMap(fn (TaskInfrastructureAction $action) => [$action->mutation['port_id'] ?? null, $action->mutation['target_port_id'] ?? null])->filter()->unique();
        $ports = NetworkNodePort::query()->whereIn('id', $portIds)->get()->keyBy('id');
        $targets = NetworkNode::query()->whereIn('id', $actions->pluck('mutation.target_node_id')->filter()->unique())->get()->keyBy('id');
        $cableLogs = $this->cableStatusLogs($actions);

        return $actions->values()->map(function (TaskInfrastructureAction $action, int $index) use ($ports, $targets, $cableLogs) {
            $mutation = $action->mutation ?? [];
            $snapshot = $action->work_location_snapshot;
            $port = $ports->get($mutation['port_id'] ?? 0);
            $portText = null;
            if ($port !== null) {
                $portText = 'Port asal: '.$port->number;
                $target = $targets->get($mutation['target_node_id'] ?? 0);
                if ($target !== null) {
                    $targetPort = $ports->get($mutation['target_port_id'] ?? 0);
                    $portText .= ' → '.$target->breadcrumbLabel().($targetPort !== null ? ' · port '.$targetPort->number : '');
                }
            }
            $statusLog = $action->infrastructure_cable_id !== null
                ? $cableLogs->first(fn (AuditLog $log) => (int) $log->auditable_id === (int) $action->infrastructure_cable_id
                    && abs($log->created_at->diffInSeconds($action->performed_at)) <= 10)
                : null;

            return [
                'number' => $index + 1,
                'type' => $action->action_type,
                'label' => TaskInfrastructureActionService::ACTION_LABELS[$action->action_type] ?? $action->action_type,
                'technician' => $action->technician?->name ?? 'Teknisi',
                'performed_at' => $action->performed_at,
                // Snapshot = lokasi persis saat dilaporkan (node/Slot/PON/Region).
                // Tindakan lama tanpa snapshot → breadcrumb node sekarang.
                'location' => $snapshot['breadcrumb'] ?? $action->node?->breadcrumbLabel(),
                'location_legacy' => $snapshot === null && $action->node !== null,
                'cable' => $action->cable !== null ? $this->cableLabel($action->cable) : null,
                'cable_status' => $statusLog !== null ? $this->cableStatusText($statusLog) : null,
                'latitude' => $action->work_latitude,
                'longitude' => $action->work_longitude,
                'maps_url' => $action->work_latitude !== null && $action->work_longitude !== null
                    ? 'https://www.google.com/maps?q='.$action->work_latitude.','.$action->work_longitude : null,
                'port' => $portText,
                'note' => $action->result_note,
                'items' => $action->transactions->map(fn (InventoryTransaction $tx) => $this->transactionRow($tx))->values()->all(),
            ];
        })->all();
    }

    /**
     * Perubahan status kabel yang ditulis laporan task ini (bukan ubah status
     * manual dari Master Kabel). Dicocokkan ke tindakan lewat kabel + waktu.
     *
     * @param  Collection<int, TaskInfrastructureAction>  $actions
     * @return Collection<int, AuditLog>
     */
    private function cableStatusLogs(Collection $actions): Collection
    {
        $cableIds = $actions->pluck('infrastructure_cable_id')->filter()->unique();
        if ($cableIds->isEmpty() || $actions->every(fn (TaskInfrastructureAction $action) => $action->performed_at === null)) {
            return collect();
        }
        // Pakai objek Carbon aslinya (zona waktu aplikasi). createFromTimestamp()
        // default UTC → rentang query geser 7 jam dari kolom created_at.
        $times = $actions->pluck('performed_at')->filter()->sortBy(fn ($at) => $at->getTimestamp())->values();
        $from = $times->first()->copy()->subMinute();
        $until = $times->last()->copy()->addMinute();

        return AuditLog::query()->where('auditable_type', InfrastructureCable::class)
            ->whereIn('auditable_id', $cableIds)->where('action', 'status')
            ->whereBetween('created_at', [$from, $until])->get();
    }

    private function cableStatusText(AuditLog $log): string
    {
        $label = fn (?string $value) => $value !== null ? (CableStatus::tryFrom($value)?->label() ?? $value) : '—';

        return $label($log->old_values['status'] ?? null).' → '.$label($log->new_values['status'] ?? null);
    }

    private function cableLabel(InfrastructureCable $cable): string
    {
        $end = fn (?NetworkNode $node) => $node?->code ?: ($node?->name ?? '?');

        return "Kabel {$cable->code} ({$end($cable->endA)} → {$end($cable->endB)})";
    }

    /** @return array<string, mixed> */
    private function transactionRow(InventoryTransaction $tx): array
    {
        $unit = $tx->item?->unit;
        $qty = $tx->serial_id === null && $tx->qty !== null ? rtrim(rtrim((string) $tx->qty, '0'), '.') : null;

        return [
            'type' => $tx->type instanceof InventoryTransactionType ? $tx->type->label() : 'Perubahan barang',
            'item' => $tx->item?->name ?? 'Barang',
            'serial' => $tx->serial?->serial_number,
            'qty' => $qty,
            'unit' => $unit,
            // lot_no = kode roll untuk kabel (mis. DC-12C-20261107).
            'lot' => $tx->lot_no !== '' ? $tx->lot_no : null,
            'reference' => $tx->reference_number,
            'reason' => $tx->notes ?? $tx->reason,
            'actor' => $tx->createdBy?->name,
            'at' => $tx->created_at,
            'text' => trim(($tx->item?->name ?? 'Barang')
                .($tx->serial?->serial_number ? ' · SN '.$tx->serial->serial_number : '')
                .($tx->lot_no ? ' · '.$tx->lot_no : '')
                .($qty !== null ? ' · '.$qty.($unit ? ' '.$unit : '') : '')),
        ];
    }

    /**
     * Transaksi gudang task ini yang TIDAK menempel ke tindakan mana pun:
     * material umum, koreksi material, pencabutan lewat jalur koreksi.
     * Dulu koreksi tidak tampil di halaman mana pun.
     *
     * @param  Collection<int, TaskInfrastructureAction>  $actions
     * @return list<array<string, mixed>>
     */
    private function otherTransactions(?FopTask $fopTask, Collection $actions): array
    {
        if ($fopTask === null) {
            return [];
        }
        $linked = $actions->flatMap(fn (TaskInfrastructureAction $action) => $action->transactions->pluck('id'))->all();

        return InventoryTransaction::query()->where('fop_task_id', $fopTask->id)
            ->whereNotIn('id', $linked)
            ->with(['serial:id,serial_number', 'item:id,name,unit', 'createdBy:id,name'])
            ->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (InventoryTransaction $tx) => $this->transactionRow($tx))->all();
    }

    /**
     * Satu urutan waktu dari semua sumber — terbaru di atas.
     *
     * @param  list<array<string, mixed>>  $actions  hasil actionRows()
     * @param  list<array<string, mixed>>  $transactions  hasil otherTransactions()
     * @return list<array{at: Carbon, actor: string, event: string, detail: ?string}>
     */
    private function timeline(?FopTask $fopTask, ?Task $task, array $actions, array $transactions): array
    {
        $events = collect();
        $push = function ($at, ?string $actor, string $event, ?string $detail = null) use ($events): void {
            if ($at !== null) {
                $events->push(['at' => Carbon::parse($at), 'actor' => $actor ?: 'Sistem', 'event' => $event, 'detail' => $detail]);
            }
        };

        foreach ($fopTask?->statusHistories()->with('changedByUser:id,name')->get() ?? [] as $history) {
            $push($history->changed_at, $history->changedByUser?->name, 'Task FOP: '.$history->label(), $history->from_status ? 'dari '.(TaskStatus::tryFrom((string) $history->from_status)?->label() ?? $history->from_status) : null);
        }

        if ($task !== null) {
            $task->loadMissing(['auditLogs.user:id,name', 'completedBy:id,name', 'maintenanceReport']);
            foreach (TaskAuditTimeline::for($task) as $log) {
                [$event, $detail] = $this->taskLogEvent($log);
                $push($log->created_at, $log->user?->name, $event, $detail);
            }
            if ($task->started_via === 'qr_scan' && $task->started_at !== null) {
                $distance = $task->started_distance_meters !== null ? 'jarak '.round((float) $task->started_distance_meters).' m dari lokasi' : null;
                $push($task->started_at, null, 'Mulai kerja lewat scan QR', $distance);
            }
            // Siapa yang dilepas saat Pending (ADHOC-298 menyimpan jejaknya di
            // task_member_releases, dulu tidak tampil di riwayat mana pun).
            // Satu baris per kejadian pelepasan, bukan per teknisi.
            $releases = TaskMemberRelease::query()->where('task_id', $task->id)
                ->with(['user:id,name', 'releasedBy:id,name'])->orderBy('released_at')->get()
                ->groupBy(fn (TaskMemberRelease $release) => $release->released_at?->format('Y-m-d H:i:s').'|'.$release->source);
            foreach ($releases as $group) {
                $first = $group->first();
                $names = $group->map(fn (TaskMemberRelease $release) => ($release->user?->name ?? 'Teknisi').($release->role_in_task ? ' ('.$release->role_in_task.')' : ''))->implode(', ');
                $push($first->released_at, $first->releasedBy?->name, 'Tim dilepas', $names.($first->reason ? ' — '.$first->reason : ''));
            }

            $report = $task->maintenanceReport;
            if ($report !== null) {
                $push($report->created_at, $task->completedBy?->name, 'Laporan dikirim', null);
            }
        }

        foreach ($actions as $row) {
            $detail = collect([$row['cable'] ?? $row['location'], $row['cable_status'] ? 'Status kabel: '.$row['cable_status'] : null])->filter()->implode(' · ');
            $push($row['performed_at'], $row['technician'], 'Tindakan: '.$row['label'], $detail ?: null);
        }

        foreach ($transactions as $row) {
            $push($row['at'], $row['actor'], 'Barang: '.$row['type'], $row['text'].($row['reason'] ? ' — '.$row['reason'] : ''));
        }

        return $events->sortByDesc(fn (array $event) => $event['at']->getTimestamp())->values()->all();
    }

    /**
     * Penolakan FOP lewat TaskController::reject() hanya meng-update kolom
     * (dicatat trait sebagai `update`), jadi alasannya diambil dari new_values
     * baris itu — setiap penolakan punya barisnya sendiri walau kolom
     * `reject_reason` hanya menyimpan alasan terakhir.
     *
     * @return array{0: string, 1: ?string}
     */
    private function taskLogEvent(AuditLog $log): array
    {
        $new = (array) ($log->new_values ?? []);
        $review = $new['fop_review_status'] ?? null;
        // Penolakan ulang saat status review sudah `rejected` hanya mengubah
        // reject_reason (trait mencatat kolom yang berubah saja) — tetap penolakan.
        $rejected = $review === 'rejected' || ($review === null && array_key_exists('reject_reason', $new) && filled($new['reject_reason']));
        if ($log->action === 'rejected' || ($log->action === 'update' && $rejected)) {
            return ['Ditolak FOP', isset($new['reject_reason']) ? 'Alasan: '.$new['reject_reason'] : null];
        }
        if ($log->action === 'update' && $review === 'approved') {
            return ['Disetujui FOP', null];
        }
        $reason = $new['cancel_reason'] ?? $new['pending_reason'] ?? null;

        return ['Task: '.TaskAuditTimeline::label($log), $reason ? 'Alasan: '.$reason : null];
    }
}
