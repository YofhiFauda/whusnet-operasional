<?php

namespace App\Models;

use App\Enums\CReqCategory;
use App\Enums\FopTaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\TechnicianRecommendationStatus;
use App\Traits\HasPopScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

#[Fillable([
    'task_number',
    'task_date',
    'category',
    'task_id',
    'tugas',
    'village_id',
    'pop_id',
    'scope_pop_id',
    'scope_network_node_id',
    'scope_infrastructure_slot_id',
    'scope_infrastructure_port_id',
    'scope_infrastructure_cable_id',
    'scope_snapshot',
    'infra_plan_action_type',
    'customer_id',
    'issue',
    'notes',
    'status',
    'priority',
    'pending_reason',
    'client_request_date',
    'cancelled_at',
    'cancel_reason',
    'team_id',
    'handling_sla_hours',
    'sla_breach_notified_at',
    'recommendation_status',
    'recommended_technician_ids',
    'recommended_task_date',
    'recommended_by',
    'recommended_at',
    'recommendation_reviewed_by',
    'recommendation_reviewed_at',
    'recommendation_reject_reason',
])]
class FopTask extends Model
{
    use HasPopScope;

    protected function casts(): array
    {
        return [
            'task_date' => 'datetime',
            'client_request_date' => 'date',
            'cancelled_at' => 'datetime',
            'sla_breach_notified_at' => 'datetime',
            'status' => TaskStatus::class,
            'priority' => FopTaskPriority::class,
            'category' => TaskType::class,
            'scope_pop_id' => 'integer',
            'scope_network_node_id' => 'integer',
            'scope_infrastructure_slot_id' => 'integer',
            'scope_infrastructure_port_id' => 'integer',
            'scope_infrastructure_cable_id' => 'integer',
            'scope_snapshot' => 'array',
            'recommendation_status' => TechnicianRecommendationStatus::class,
            'recommended_technician_ids' => 'array',
            'recommended_task_date' => 'date',
            'recommended_at' => 'datetime',
            'recommendation_reviewed_at' => 'datetime',
        ];
    }

    /**
     * Kabel yang dijadwalkan FOP (ADHOC-326). Akar scope kolom `scope_*`
     * tetap diisi = leluhur bersama kedua ujung, jadi aturan area kerja lama
     * tidak berubah; kolom ini cuma memberi tahu teknisi kabel mana.
     */
    public function scopeCable(): BelongsTo
    {
        return $this->belongsTo(InfrastructureCable::class, 'scope_infrastructure_cable_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $fopTask) {
            if ($fopTask->handling_sla_hours !== null) {
                return;
            }

            $package = $fopTask->customer?->internetPackage;

            $fopTask->handling_sla_hours = $package
                ? $package->getHandlingSla($fopTask->category)
                : $fopTask->category->defaultHandlingSlaHours();
        });

        // task_date berubah (reschedule) → deadline SLA ikut geser
        // (slaDeadline()), jadi flag dedup CheckFopTaskSlaBreach wajib reset
        // biar breach di jadwal BARU tetap kena-notif, bukan diam-diam
        // ke-skip gara-gara udah pernah notif buat jadwal lama.
        static::updating(function (self $fopTask) {
            if ($fopTask->isDirty(['task_date', 'client_request_date']) && $fopTask->sla_breach_notified_at !== null) {
                $fopTask->sla_breach_notified_at = null;
            }
        });
    }

    /**
     * Get the village/area associated with the FOP task.
     */
    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }

    /**
     * Get the POP / Cabang associated with the FOP task.
     */
    public function pop(): BelongsTo
    {
        return $this->belongsTo(Pop::class);
    }

    /**
     * Get the customer associated with the FOP task (optional).
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the technicians assigned to this FOP task.
     */
    public function technicians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'fop_task_user', 'fop_task_id', 'user_id')
            ->withTimestamps();
    }

    /**
     * Get the Technician Task associated with this FOP Task.
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * Get the daily team this FOP task belongs to.
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(FopTaskTeam::class, 'team_id');
    }

    /**
     * NOC yang menyertakan rekomendasi teknisi saat Assign FOP
     * (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md).
     */
    public function recommender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recommended_by');
    }

    public function recommendationReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recommendation_reviewed_by');
    }

    /**
     * Rekomendasi yang masih menunggu keputusan FOP. Hanya bermakna selama
     * FopTask masih Draft tanpa teknisi — begitu keluar dari Draft lewat jalur
     * lain, FopTaskObserver menutupnya otomatis.
     */
    public function hasPendingRecommendation(): bool
    {
        return $this->recommendation_status === TechnicianRecommendationStatus::MENUNGGU;
    }

    /**
     * User teknisi yang direkomendasikan, urut sesuai pilihan NOC. Id yang
     * usernya sudah dihapus tidak ikut (kolomnya JSON, tanpa FK).
     *
     * @return Collection<int, User>
     */
    public function recommendedTechnicians(): Collection
    {
        $ids = array_map('intval', $this->recommended_technician_ids ?? []);
        if ($ids === []) {
            return collect();
        }

        $users = User::whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $users->get($id))->filter()->values();
    }

    /**
     * Ticket asal (kalau tiket ini hasil auto-sync dari Ticketing — lihat
     * TicketService::syncToFopTask()). Null buat FopTask yang dibuat langsung
     * dari /fop-tasks tanpa lewat Ticketing, termasuk category MTN/C-REQ yang
     * dibuat manual oleh FOP.
     */
    public function ticket(): HasOne
    {
        return $this->hasOne(Ticket::class, 'fop_task_id');
    }

    /**
     * Nasib keputusan customer (approve/pending/reject) buat tiket kategori
     * Survey/Pemasangan — murni overlay INFORMASIONAL, gak pernah dipakai buat
     * nentuin bucket `status` utama (`FopTask.status` selalu `Selesai` begitu
     * `Task.status=selesai`, independen dari ini — lihat `TaskObserver::resolveTarget()`).
     * Keputusan sebenarnya tetap di halaman Verif & Pemasangan
     * (`CustomerVerificationController`), bukan di modul FopTask ini.
     *
     * @return 'pending'|'approved'|'rejected'|null null kalau task_type bukan Survey/Pemasangan atau belum ada Task terkait
     */
    public function verificationStatus(): ?string
    {
        if (! in_array($this->category, [TaskType::SURVEY, TaskType::PEMASANGAN], true)) {
            return null;
        }

        return $this->task?->fop_review_status;
    }

    /**
     * Riwayat transisi status realtime (Task 9) — ditulis oleh `TaskObserver`
     * tiap kali `Task` eksekusi terkait berubah status. Dipakai buat badge
     * status granular (mis. "Lapor Nanti" vs "Pending (Reschedule)") yang
     * gak bisa dibedain dari kolom `fop_tasks.status` mentah (cuma 4 nilai).
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(FopTaskStatusHistory::class)->orderByDesc('changed_at');
    }

    /**
     * Material yang tercatat pada task ini — estimasi (survey) + terpakai
     * (pemasangan). Ditulis lewat TaskMaterialService.
     */
    public function materials(): HasMany
    {
        return $this->hasMany(TaskMaterial::class);
    }

    /**
     * Alat kerja yang perlu dibawa — checklist, bukan konsumsi. Lihat
     * TaskWorkTool untuk alasan tabelnya dipisah dari materials().
     */
    public function workTools(): HasMany
    {
        return $this->hasMany(TaskWorkTool::class);
    }

    /**
     * Unit SERIALIZED (modem/ONT/router) yang terpasang lewat task ini —
     * sumber "Perangkat Aktif" di analisa FOP (ADHOC-54, gabung dengan
     * `materials()` buat "Material Pasif" — rancangan-ui.md §3.4). SENGAJA
     * terpisah dari `materials()`, bukan disatukan ke `task_materials`.
     */
    public function inventorySerials(): HasMany
    {
        return $this->hasMany(InventorySerial::class);
    }

    public function inventoryTransactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    /**
     * Batas waktu wajib mulai ditangani (Master Timeline SLA) dalam jam.
     * Pakai snapshot handling_sla_hours (di-freeze saat tiket dibuat, resolve
     * dari paket internet customer saat itu). Fallback ke default global
     * kalau snapshot belum ada (data lama sebelum kolom ini ditambahkan).
     */
    protected function handlingSlaHours(): int
    {
        return $this->handling_sla_hours ?? $this->category->defaultHandlingSlaHours();
    }

    /**
     * Deadline SLA — single source of truth: papan FOP, notifikasi breach,
     * dashboard, dan antrean verifikasi semua bertanya ke sini.
     *
     * 1. Ada tanggal permintaan pelanggan → SLA MULAI di tanggal itu, selama
     *    SLA tipenya (requestDateDeadline()), semua tipe, sudah dijadwalkan
     *    atau belum. Menjadwalkan belakangan TIDAK menggeser titik mulainya.
     * 2. Sudah dijadwalkan → batas task teknisinya (SURVEY: akhir hari jadwal;
     *    lainnya: jadwal + `task.sla_minutes` yang di-snapshot).
     * 3. Belum dijadwalkan → Master Timeline: SURVEY dari registrasi, PSB dari
     *    survey selesai, lainnya dari `task_date`.
     */
    public function slaDeadline(): Carbon
    {
        if ($this->usesClientRequestDeadline()) {
            return self::requestDateDeadline($this->client_request_date, $this->handlingSlaHours());
        }

        if ($this->task?->scheduled_at) {
            $scheduledAt = Carbon::parse($this->task->scheduled_at);

            return $this->category === TaskType::SURVEY
                ? $scheduledAt->endOfDay()
                : $scheduledAt->addMinutes($this->scheduledSlaMinutes());
        }

        if ($this->category === TaskType::SURVEY && $this->customer) {
            return Carbon::parse($this->customer->created_at)->addHours($this->handlingSlaHours());
        }

        if ($this->category === TaskType::PEMASANGAN && $this->customer) {
            $ref = $this->customer->surveyCompletedAt() ?? $this->customer->updated_at;

            return Carbon::parse($ref)->addHours($this->handlingSlaHours());
        }

        return Carbon::parse($this->task_date)->addHours($this->handlingSlaHours());
    }

    /**
     * Lama SLA dalam hari penuh untuk janji bertanggal. Dibulatkan ke atas,
     * minimal 1: pelanggan menyebut tanggal, bukan jam — SLA 4 jam yang dihitung
     * mentah dari tengah malam akan "telat" jam 04:00.
     */
    public static function requestSlaDays(int $slaHours): int
    {
        return max(1, (int) ceil($slaHours / 24));
    }

    /**
     * SLA mulai di tanggal permintaan, selama SLA tipenya, habis di penghujung
     * hari. Dipakai juga untuk pelanggan yang belum punya FopTask (dashboard &
     * antrean verifikasi) supaya batasnya tidak berubah begitu task-nya lahir.
     */
    public static function requestDateDeadline(Carbon $requestDate, int $slaHours): Carbon
    {
        return $requestDate->copy()->addDays(self::requestSlaDays($slaHours) - 1)->endOfDay();
    }

    /**
     * Total durasi SLA (detik) — dipakai buat progress bar countdown.
     */
    public function slaTotalSeconds(): int
    {
        // Jendelanya hari penuh (lihat requestDateDeadline()), bukan jam mentah.
        if ($this->usesClientRequestDeadline()) {
            return self::requestSlaDays($this->handlingSlaHours()) * 86400;
        }

        if (! $this->task?->scheduled_at) {
            return $this->handlingSlaHours() * 3600;
        }

        // SURVEY terjadwal berbatas akhir hari — jendelanya satu hari.
        return $this->category === TaskType::SURVEY ? 86400 : $this->scheduledSlaMinutes() * 60;
    }

    /**
     * Snapshot di task, bukan angka enum terkini — task yang dibuat sebelum
     * batas diubah tetap dinilai dengan batas lamanya.
     */
    private function scheduledSlaMinutes(): int
    {
        return $this->task?->sla_minutes ?? $this->category->slaMinutes();
    }

    /**
     * True kalau deadline task ini ditentukan tanggal permintaan pelanggan.
     *
     * SATU-SATUNYA gerbang untuk perilaku "request client": dipakai barengan
     * oleh slaDeadline(), slaTotalSeconds(), tampilan papan FOP, dan
     * FopTaskController::autoSyncAndCalculatePriority(). Jangan duplikasi
     * kondisinya di tempat lain — kalau timer dan badge prioritas menghitung
     * dari syarat yang beda, satu task bisa nampilin dua kebenaran sekaligus.
     */
    public function usesClientRequestDeadline(): bool
    {
        return $this->client_request_date !== null;
    }

    /**
     * Jadwal eksekusi jatuh setelah masa SLA janji pelanggan habis. Hanya
     * penanda — penjadwalannya tidak diblokir (keputusan user 2026-12-08).
     */
    public function isScheduledPastClientDate(): bool
    {
        return $this->client_request_date !== null
            && $this->task?->scheduled_at !== null
            && $this->task->scheduled_at->greaterThan($this->slaDeadline());
    }

    /**
     * True selama tanggal request pelanggan masih di masa depan — task belum
     * boleh dihitung telat, dan di papan FOP ditampilkan sebagai badge
     * "Dijadwalkan", bukan countdown.
     */
    public function isScheduledForFutureClientDate(): bool
    {
        return $this->usesClientRequestDeadline()
            && $this->client_request_date->isAfter(Carbon::now()->startOfDay());
    }

    /**
     * Isi argumen `openEditModal(...)` di papan /fop-tasks (baris tabel &
     * kartu mobile) — HANYA kolom yang dibaca modal Edit.
     *
     * Dulu `json_encode($task)` menyerialkan model utuh berikut SEMUA relasi
     * yang di-eager-load index() (statusHistories, technicians, village, task,
     * customer.tasks …) ⇒ ±6 KB per task, dirender dua kali (tabel + kartu)
     * — ±240 KB HTML dari 20 baris (audit Lighthouse 2026-11-24). Kolom
     * diambil lewat attributesToArray() supaya format tanggal/enum persis
     * sama dengan json_encode() lama yang dibaca JS. Tambah kolom di sini
     * kalau modal Edit mulai membaca field baru.
     *
     * @return array<string, mixed>
     */
    public function editModalPayload(): array
    {
        $payload = array_intersect_key($this->attributesToArray(), array_flip([
            'id', 'task_number', 'task_date', 'category', 'tugas', 'customer_id', 'village_id',
            'pop_id', 'issue', 'notes', 'status', 'priority', 'pending_reason',
            'client_request_date', 'scope_snapshot',
            'infra_plan_action_type',
        ]));

        // Tanggal polos: serialisasi bawaan ber-zona UTC bisa mundur sehari di
        // browser dan terbaca sebagai "tanggal diganti".
        $payload['client_request_date'] = $this->client_request_date?->toDateString();
        // Dipakai peringatan "jadwal lewat batas" di modal Edit.
        $payload['client_request_sla_days'] = self::requestSlaDays($this->handlingSlaHours());
        // Tiket (MTN/C-REQ dari Ticketing) sudah di-select ramping di index().
        $payload['ticket'] = $this->relationLoaded('ticket') ? $this->ticket?->toArray() : null;
        // Kabel yang dijadwalkan (ADHOC-326) — cukup id + label, bukan model penuh.
        $cable = $this->relationLoaded('scopeCable') ? $this->scopeCable : null;
        $payload['scope_cable'] = $cable === null ? null : [
            'id' => $cable->id,
            'label' => "{$cable->code} · {$cable->routeLabel()}",
        ];

        return $payload;
    }

    /**
     * Resolusi jenis pemakaian / pekerjaan untuk badge laporan (PSB, MTN, C-REQ, dll).
     *
     * @return array{type: string, detail: ?string, label: string}
     */
    public function resolveUsageBadge(?bool $isModemInstall = null): array
    {
        $category = $this->category;
        $categoryValue = $category instanceof TaskType ? $category->value : (string) $category;

        $type = match ($categoryValue) {
            TaskType::PEMASANGAN->value => 'PSB',
            TaskType::MAINTENANCE->value => 'MTN',
            TaskType::CREQ->value => 'C-REQ',
            TaskType::AMBIL_MODEM->value => 'DEAC',
            TaskType::SURVEY->value => 'SURVEY',
            TaskType::INFR->value => 'INFR',
            TaskType::OREQ->value => 'O-REQ',
            default => $categoryValue ?: 'PSB',
        };

        $detail = null;

        if ($categoryValue === TaskType::CREQ->value) {
            $creqDetail = null;
            if ($this->relationLoaded('task') && $this->task) {
                if ($this->task->relationLoaded('creqDetail')) {
                    $creqDetail = $this->task->creqDetail;
                } elseif (! $this->task->preventsLazyLoading) {
                    $creqDetail = $this->task->creqDetail;
                }
            } elseif (! $this->relationLoaded('task') && ! $this->preventsLazyLoading) {
                $creqDetail = $this->task?->creqDetail;
            }

            if ($creqDetail?->category) {
                $detail = match ($creqDetail->category) {
                    CReqCategory::PINDAH_LOKASI => 'Pindah Lokasi',
                    CReqCategory::PINDAH_KABEL => 'Pindah Kabel',
                    CReqCategory::TAMBAH_MODEM => $isModemInstall ? 'Ganti Modem' : 'Tambah Modem',
                    CReqCategory::MIGRASI => 'Migrasi',
                    CReqCategory::LAINNYA => $creqDetail->category_custom_name ?: 'Lainnya',
                    default => $creqDetail->category->label(),
                };
            } elseif (! empty($this->tugas)) {
                $tugasLower = strtolower($this->tugas);
                if (str_contains($tugasLower, 'pindah lokasi')) {
                    $detail = 'Pindah Lokasi';
                } elseif (str_contains($tugasLower, 'migrasi')) {
                    $detail = 'Migrasi';
                } elseif (str_contains($tugasLower, 'ganti modem')) {
                    $detail = 'Ganti Modem';
                } elseif (str_contains($tugasLower, 'pindah kabel')) {
                    $detail = 'Pindah Kabel';
                } elseif (str_contains($tugasLower, 'tambah modem')) {
                    $detail = 'Tambah Modem';
                }
            }
        } elseif ($categoryValue === TaskType::MAINTENANCE->value) {
            if ($isModemInstall === true) {
                $detail = 'Ganti Modem';
            } elseif (! empty($this->tugas) && str_contains(strtolower($this->tugas), 'ganti modem')) {
                $detail = 'Ganti Modem';
            }
        }

        $formattedLabel = $detail ? "{$type} — {$detail}" : $type;

        return [
            'type' => $type,
            'detail' => $detail,
            'label' => $formattedLabel,
        ];
    }

    /**
     * Resolusi aman dari objek nullable FopTask.
     *
     * @return array{type: string, detail: ?string, label: string}
     */
    public static function resolveUsageBadgeForTask(?self $fopTask, ?bool $isModemInstall = null): array
    {
        if ($fopTask === null) {
            return [
                'type' => 'PSB',
                'detail' => null,
                'label' => 'PSB',
            ];
        }

        return $fopTask->resolveUsageBadge($isModemInstall);
    }
}
