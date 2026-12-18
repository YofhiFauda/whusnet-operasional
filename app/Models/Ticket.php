<?php

namespace App\Models;

use App\Enums\FopTaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\TicketBucket;
use App\Enums\TicketHandler;
use App\Enums\TicketHandlingStatus;
use App\Enums\TicketHistoryAction;
use App\Traits\HasPopScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Ticket — tiket internal PERUSAHAAN (helpdesk/NOC/sales/admin), beda dari
 * FopTask yang internal FOP. Tiket adalah *permintaan*; FopTask adalah
 * *penugasan* — TAPI BEDA dari versi lama modul ini, FopTask sekarang TIDAK
 * lagi auto-dibuat saat tiket disubmit. Tiket mulai di tangan Helpdesk
 * (`handler` = HELPDESK), dan cuma nyampe FOP (FopTask kebentuk) kalau
 * eksplisit dieskalasi — lihat TicketService::create()/escalateToFop().
 *
 * Berlaku buat tipe MTN, C-REQ, O-REQ & INFR REQ — lihat TaskType::ticketValues().
 */
#[Fillable([
    'ticket_number',
    'type',
    'issue_category_id',
    'customer_id',
    'pop_id',
    'customer_name',
    'customer_address',
    'customer_village',
    'customer_phone',
    'reporter_phone',
    'customer_odp',
    'customer_package',
    'customer_device',
    'customer_latitude',
    'customer_longitude',
    'detail_keluhan',
    'catatan_teknis',
    'priority',
    'created_by',
    'fop_task_id',
    'handler',
    'status',
    'resolved_at',
    'sla_hours',
    'sla_deadline_at',
    'client_request_date',
])]
class Ticket extends Model
{
    use HasPopScope;

    protected function casts(): array
    {
        return [
            'type' => TaskType::class,
            'priority' => FopTaskPriority::class,
            'customer_latitude' => 'decimal:7',
            'customer_longitude' => 'decimal:7',
            'handler' => TicketHandler::class,
            'status' => TicketHandlingStatus::class,
            'resolved_at' => 'datetime',
            'sla_deadline_at' => 'datetime',
            'client_request_date' => 'date',
        ];
    }

    /**
     * Tiket "Terputus" — pernah dieskalasi ke FOP tapi FopTask-nya udah dihapus
     * FOP (`fop_task_id` nullOnDelete). Beda dari tiket yang MEMANG belum pernah
     * ke FOP, makanya pembedanya `handler`, bukan cuma cek null `fop_task_id`.
     *
     * bucket() menjatuhkan kasus ini ke `dibatalkan` (biar submenu arsip tetap
     * nemu), TAPI di halaman History dia wajib dilabeli sendiri — kalau ikut
     * kehitung pembatalan, angka "berapa tiket dibatalkan" jadi salah.
     */
    public function isOrphan(): bool
    {
        return $this->handler === TicketHandler::FOP && $this->fop_task_id === null;
    }

    /**
     * Lama tiket berada di meja Ticketing, dalam menit — `resolved_at` −
     * `created_at`.
     *
     * `resolved_at` = kapan tiket LEPAS dari Ticketing, dan itu punya dua arti
     * tergantung jalurnya (lihat docs/plan/analisa-halaman-history-ticketing.md §4.1):
     *   - ditutup Helpdesk/NOC → beneran selesai
     *   - diserahkan ke FOP    → waktu penyerahan; progres lapangan setelahnya
     *                            TIDAK mengubah nilai ini
     *
     * null (BUKAN 0) kalau belum ada titik lepas itu — mis. tiket masih
     * dikerjakan, atau dibatalkan (dibatalkan bukan diselesaikan). Nol dan
     * "tidak ada" dua hal berbeda waktu dirata-rata di halaman History.
     */
    public function resolutionMinutes(): ?int
    {
        if (! $this->resolved_at) {
            return null;
        }

        return (int) $this->created_at->diffInMinutes($this->resolved_at);
    }

    /**
     * Durasi format H:MM:SS — meniru kolom SOLVING TIME di sheet lama yang
     * digantikan halaman History (docs/plan/analisa-halaman-history-ticketing.md §5).
     *
     * Dihitung dari DETIK, bukan dari resolutionMinutes(): tiket yang ditangani
     * di bawah satu menit (sering, mis. Helpdesk langsung selesaikan atau
     * langsung lempar ke FOP) tampil "0:00:00" kalau dibulatkan ke menit —
     * kelihatan seperti data rusak.
     */
    public function solvingTimeLabel(): ?string
    {
        if (! $this->resolved_at) {
            return null;
        }

        $seconds = (int) $this->created_at->diffInSeconds($this->resolved_at);

        return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    /**
     * Handling SLA — batas waktu wajib mulai ditangani, dihitung dari
     * `created_at` tiket (anchor tunggal, karena Ticketing cuma bikin tipe
     * MTN, C-REQ, O-REQ & INFR REQ — lihat TaskType::ticketValues() — dan
     * Master Timeline SLA buat keempatnya anchor-nya `created_at` sendiri, bukan tanggal
     * lain kayak SURVEY/PEMASANGAN). `sla_deadline_at` di-snapshot sekali
     * saat tiket dibuat (TicketService::create()) — null buat tiket lama
     * sebelum kolom ini ada.
     *
     * SATU-SATUNYA sumber deadline dipakai baik selama tiket di Ticketing
     * MAUPUN setelah dieskalasi ke FOP — `TicketService::syncToFopTask()`
     * mewariskan `sla_hours` yang sama ke `fop_tasks.handling_sla_hours`,
     * jadi clock-nya gak reset di titik handoff. Lihat
     * docs/plan/analisa-target-sla-ticketing.md.
     */
    public function slaDeadline(): ?Carbon
    {
        return $this->sla_deadline_at;
    }

    public function slaTotalSeconds(): ?int
    {
        return $this->sla_hours ? $this->sla_hours * 3600 : null;
    }

    /**
     * Telat atau enggak, dihitung sampai `resolved_at` (tiket udah lepas
     * dari Ticketing, baik ditutup maupun diserahkan ke FOP) — atau `now()`
     * kalau masih berjalan. null kalau tiket ini gak punya SLA (data lama).
     */
    public function isSlaBreached(): bool
    {
        if (! $this->sla_deadline_at) {
            return false;
        }

        return ($this->resolved_at ?? now())->greaterThan($this->sla_deadline_at);
    }

    /**
     * Padanan SQL `isSlaBreached()` untuk MENGHITUNG banyak tiket tanpa
     * menghidrasinya — dipakai SLA Health Index dashboard FOP, yang dulu
     * memuat semua tiket terbuka jadi model lalu memfilter di PHP (7.876 tiket
     * di data 50k, ±300 ms TTFB). Aturannya WAJIB identik dengan
     * isSlaBreached() di atas — ubah keduanya bersamaan; kesetaraannya dikunci
     * TicketSlaBreachedScopeSamaDenganMethodTest.
     */
    public function scopeSlaBreached(Builder $query): void
    {
        $query->whereNotNull('sla_deadline_at')
            ->where(function (Builder $q) {
                $q->where(fn (Builder $selesai) => $selesai->whereNotNull('resolved_at')
                    ->whereColumn('resolved_at', '>', 'sla_deadline_at'))
                    ->orWhere(fn (Builder $berjalan) => $berjalan->whereNull('resolved_at')
                        ->where('sla_deadline_at', '<', now()));
            });
    }

    /**
     * Label badge SLA — dipakai worksheet (server-precomputed, refresh
     * ngikut reload/broadcast, BUKAN countdown detik-per-detik kayak
     * `<x-countdown-timer>` di halaman Detail Tiket) dan halaman arsip
     * (Selesai/Dibatalkan/History) buat tiket yang udah resolved.
     */
    public function slaBadgeLabel(): ?string
    {
        if (! $this->sla_deadline_at) {
            return null;
        }

        $reference = $this->resolved_at ?? now();
        $diffMinutes = (int) $reference->diffInMinutes($this->sla_deadline_at, false);

        if ($diffMinutes >= 0) {
            $verb = $this->resolved_at ? 'Selesai' : 'Sisa';

            return sprintf('%s %dj %02dm', $verb, intdiv($diffMinutes, 60), $diffMinutes % 60);
        }

        $late = abs($diffMinutes);

        return sprintf('%s %dj %02dm', $this->resolved_at ? 'Lewat SLA' : 'TERLAMBAT', intdiv($late, 60), $late % 60);
    }

    public function slaBadgeClasses(): string
    {
        if ($this->isSlaBreached()) {
            return 'bg-rose-50 dark:bg-rose-900/20 border-rose-200 dark:border-rose-800/50 text-rose-700 dark:text-rose-400';
        }

        if (! $this->sla_deadline_at || ! $this->sla_hours) {
            return 'bg-slate-50 dark:bg-slate-800/50 border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400';
        }

        // Sama ambang warna dengan `<x-countdown-timer>` (>50% hijau, 25-50%
        // kuning, <25% merah) — biar badge statis di worksheet/arsip gak
        // pernah nampilin narasi beda dari countdown live di halaman Detail.
        $reference = $this->resolved_at ?? now();
        $remainSeconds = (int) $reference->diffInSeconds($this->sla_deadline_at, false);
        $percentage = ($remainSeconds / ($this->sla_hours * 3600)) * 100;

        return match (true) {
            $percentage > 50 => 'bg-emerald-50 dark:bg-emerald-900/20 border-emerald-200 dark:border-emerald-800/50 text-emerald-700 dark:text-emerald-400',
            $percentage > 25 => 'bg-amber-50 dark:bg-amber-900/20 border-amber-200 dark:border-amber-800/50 text-amber-700 dark:text-amber-400',
            default => 'bg-rose-50 dark:bg-rose-900/20 border-rose-200 dark:border-rose-800/50 text-rose-700 dark:text-rose-400',
        };
    }

    /**
     * Link Google Maps dari koordinat snapshot — null kalau salah satu
     * kosong (pelanggan belum punya titik koordinat saat ticket dibuat).
     */
    public function customerMapsUrl(): ?string
    {
        if (! $this->customer_latitude || ! $this->customer_longitude) {
            return null;
        }

        return "https://www.google.com/maps/search/?api=1&query={$this->customer_latitude},{$this->customer_longitude}";
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function pop(): BelongsTo
    {
        return $this->belongsTo(Pop::class);
    }

    public function issueCategory(): BelongsTo
    {
        return $this->belongsTo(TicketIssueCategory::class, 'issue_category_id');
    }

    /**
     * Pengirim tiket — ini yang tampil sebagai "Assign by" di UI.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fopTask(): BelongsTo
    {
        return $this->belongsTo(FopTask::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }

    /**
     * Pelanggan terdampak (tiket batch, mis. ODP LOS) — lihat
     * TicketBatchMember docblock. Kosong buat tiket normal (non-batch).
     */
    public function batchMembers(): HasMany
    {
        return $this->hasMany(TicketBatchMember::class);
    }

    /**
     * Tiket ini "batch" (Parent, support banyak pelanggan lewat
     * batchMembers()) kalau kategori issue-nya dicentang `is_batch` di Master
     * Issue. Tiket lama/kategori kosong selalu false — jangan disimpulkan
     * dari `customer_id` null doang (itu konsekuensi, bukan sumber kebenaran).
     */
    public function isBatch(): bool
    {
        return (bool) $this->issueCategory?->is_batch;
    }

    /**
     * No. HP yang tampil di List Task — `reporter_phone` (No. HP Pelapor)
     * kalau diisi staf, fallback ke HP pelanggan (data master atau snapshot)
     * kalau kosong. Lihat revisi Worksheet Helpdesk poin 3.
     */
    public function contactPhone(): ?string
    {
        return $this->reporter_phone ?: ($this->customer?->primary_phone ?? $this->customer_phone);
    }

    /**
     * Riwayat sisi Ticketing. Kembaran FopTask::statusHistories() — satu
     * pembatalan nulis ke dua-duanya (lihat FopTaskObserver).
     */
    public function histories(): HasMany
    {
        return $this->hasMany(TicketHistory::class)->orderByDesc('happened_at');
    }

    /**
     * Saring tiket per bucket submenu Ticketing. Dua rezim, tergantung `handler`:
     *  - handler=FOP  → turunan FopTask.status (existing, sama kayak sebelumnya).
     *  - handler=HELPDESK/NOC → belum pernah ke FOP, turunan `status`/`handler`
     *    kolom sendiri (lihat bucket()).
     *
     * `handler=FOP` + `fop_task_id` null = FopTask-nya udah dihapus FOP
     * (orphan/"Terputus", nullOnDelete) — beda dari tiket yang MEMANG belum
     * pernah dieskalasi, makanya pembeda dua kasus null itu pakai `handler`,
     * BUKAN `fop_task_id` doang.
     */
    public function scopeInBucket(Builder $query, TicketBucket $bucket): Builder
    {
        return $query->where(function (Builder $q) use ($bucket) {
            $q->where(function (Builder $fopQ) use ($bucket) {
                $fopQ->where('handler', TicketHandler::FOP->value)
                    ->whereHas('fopTask', fn (Builder $f) => $f->whereIn('status', $bucket->statusValues()));
            });

            if ($bucket->includesOrphans()) {
                $q->orWhere(function (Builder $orphanQ) {
                    $orphanQ->where('handler', TicketHandler::FOP->value)->whereNull('fop_task_id');
                });
            }

            if ($bucket === TicketBucket::SELESAI) {
                $q->orWhere(function (Builder $internalQ) {
                    $internalQ->whereIn('handler', [TicketHandler::HELPDESK->value, TicketHandler::NOC->value])
                        ->where('status', TicketHandlingStatus::CLOSED->value);
                });
            }

            if ($bucket === TicketBucket::DIBATALKAN) {
                $q->orWhere(function (Builder $internalQ) {
                    $internalQ->whereIn('handler', [TicketHandler::HELPDESK->value, TicketHandler::NOC->value])
                        ->where('status', TicketHandlingStatus::CANCELLED->value);
                });
            }

            if ($bucket === TicketBucket::MASUK) {
                $q->orWhere(function (Builder $internalQ) {
                    $internalQ->where('handler', TicketHandler::HELPDESK->value)
                        ->where('status', TicketHandlingStatus::OPEN->value);
                });
            }

            if ($bucket === TicketBucket::DIPROSES) {
                $q->orWhere(function (Builder $internalQ) {
                    $internalQ->where('handler', TicketHandler::NOC->value)
                        ->where('status', TicketHandlingStatus::OPEN->value);
                });
            }
        });
    }

    /**
     * Tiket bucket Selesai yang selesainya jatuh di rentang `$from`–`$to`
     * (inklusif, per hari) — isi tab "Selesai" Worksheet Helpdesk (default
     * hari ini, atau rentang filter Tanggal). Bucket-nya SAMA dengan Halaman
     * Selesai (`inBucket(SELESAI)`); yang ditambah cuma batas tanggal.
     *
     * Kapan "selesai" beda per jalur: tiket Helpdesk/NOC pakai `resolved_at`
     * (diisi close()). Tiket FOP TIDAK bisa pakai `resolved_at` — kolom itu
     * di jalur FOP berarti "kapan diserahkan ke FOP" (lihat escalateToFop()),
     * jadi tiket yang diserahkan hari ini tapi baru beres minggu depan bakal
     * salah masuk. Patokannya `tasks.completed_at` task teknisi.
     */
    public function scopeSelesaiBetween(Builder $query, Carbon $from, Carbon $to): Builder
    {
        $range = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];

        return $query->inBucket(TicketBucket::SELESAI)
            ->where(function (Builder $q) use ($range) {
                $q->where(function (Builder $internal) use ($range) {
                    $internal->whereIn('handler', [TicketHandler::HELPDESK->value, TicketHandler::NOC->value])
                        ->whereBetween('resolved_at', $range);
                })->orWhere(function (Builder $fop) use ($range) {
                    $fop->where('handler', TicketHandler::FOP->value)
                        ->whereHas('fopTask.task', fn (Builder $t) => $t->whereBetween('completed_at', $range));
                });
            });
    }

    /**
     * Tiket yang masih "aktif" buat panel worksheet (List Task Ticketing) —
     * exclude Selesai & Dibatalkan dari akar query, BUKAN cuma disaring tab
     * client-side. Helpdesk/NOC fokus cuma ke kerjaan yang masih jalan;
     * tiket yang udah kelar cari lewat /tickets/selesai atau /tickets/dibatalkan.
     */
    public function scopeActiveForWorksheet(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where(function (Builder $internal) {
                $internal->whereIn('handler', [TicketHandler::HELPDESK->value, TicketHandler::NOC->value])
                    ->where('status', TicketHandlingStatus::OPEN->value);
            })->orWhere(function (Builder $fop) {
                $fop->where('handler', TicketHandler::FOP->value)
                    ->whereHas('fopTask', fn (Builder $f) => $f->whereNotIn('status', [
                        TaskStatus::SELESAI->value,
                        TaskStatus::DIBATALKAN->value,
                    ]));
            });
        });
    }

    /**
     * Bucket submenu tiket ini — versi single-instance dari `scopeInBucket()`
     * (gak query ulang, tinggal cocokin status yang udah di-load). Dipakai
     * buat aksen visual di daftar inbox; gunakan `fopTask` yang udah
     * eager-loaded, JANGAN dipanggil di loop tanpa eager load atau kena N+1.
     */
    public function bucket(): TicketBucket
    {
        if ($this->handler === TicketHandler::FOP) {
            $status = $this->fopTask?->status;

            if (! $status) {
                return TicketBucket::DIBATALKAN;
            }

            foreach (TicketBucket::cases() as $bucket) {
                if (in_array($status, $bucket->statuses(), true)) {
                    return $bucket;
                }
            }

            return TicketBucket::DIBATALKAN;
        }

        if ($this->status === TicketHandlingStatus::CLOSED) {
            return TicketBucket::SELESAI;
        }

        if ($this->status === TicketHandlingStatus::CANCELLED) {
            return TicketBucket::DIBATALKAN;
        }

        return $this->handler === TicketHandler::NOC ? TicketBucket::DIPROSES : TicketBucket::MASUK;
    }

    /**
     * Role yang sah bertindak atas tiket ini SEKARANG — satu-satunya sumber
     * dipakai TicketService::assertActorOwnsTicket() (real authz) DAN
     * actionFlagsFor() (UI gate), biar dua-duanya konsisten.
     *
     * Tiket di tangan NOC dipegang BERSAMA `helpdesk` + `noc` (ADHOC-06,
     * 2026-07-29). Dulu kepemilikan itu bergantung window "Pending NOC"
     * (`noc_checked_at` null = berdua, terisi = NOC saja); window itu dihapus
     * bareng aksi Oncheck NOC, dan kepemilikan bersamanya dipertahankan
     * permanen — Helpdesk yang mengirim tiket tetap boleh menutup/membatalkan
     * tiketnya sendiri walau NOC sedang memprosesnya.
     *
     * SENGAJA cuma role operasional pemegang tiket (helpdesk/noc). Role
     * full-access (owner) sudah lolos lewat `hasFullAccess()` di pemanggil
     * (assertActorOwnsTicket()/actionFlagsFor()) — jangan ditaruh di sini
     * juga, dobel jalur otorisasi buat hal yang sama.
     *
     * Role lain (admin, atasan, pop_admin, dst) TIDAK didaftar hardcode di
     * sini walau mereka punya permission `tickets.*` — permission cuma
     * gerbang FITUR ("boleh akses modul Ticketing"), bukan gerbang
     * KEPEMILIKAN tiket tertentu. Kalau suatu saat role di luar
     * helpdesk/noc/owner memang perlu bisa act di tiket siapa pun (bukan
     * cuma yang dia pegang), itu keputusan produk yang harus lewat
     * permission baru yang eksplisit (mis. `tickets.act_any`) dan dicek di
     * pemanggil — BUKAN nambah nama role di array ini. Nambah role di sini
     * = keputusan otorisasi nyelip di luar matrix permission dinamis
     * (`features` × `actions`), dan riskan salah ketik role code (pernah
     * kejadian: `admin_pop` di sini padahal role code aslinya `pop_admin`,
     * jadi gak pernah match — mati diam-diam).
     *
     * @return string[]
     */
    public function holderRoles(): array
    {
        return match ($this->handler) {
            TicketHandler::HELPDESK => ['helpdesk'],
            TicketHandler::NOC => ['helpdesk', 'noc'],
            TicketHandler::FOP => [],
        };
    }

    /**
     * Gerbang KEPEMILIKAN, dipakai bareng actionFlagsFor() (tombol) dan
     * TicketService::assertActorOwnsTicket() (otorisasi asli). Lolos kalau:
     * full-access, pemegang tiket (holderRoles()), atau punya
     * `tickets.act_any` dari Role Matrix.
     *
     * `act_any` berhenti di FOP: `handler=FOP` terminal buat sisi Ticketing,
     * termasuk untuk tambah pelanggan terdampak yang tidak lewat
     * assertTicketStillOpen().
     */
    public function canBeHandledBy(User $user): bool
    {
        if ($user->hasFullAccess()) {
            return true;
        }

        if (collect($this->holderRoles())->contains(fn ($role) => $user->hasRole($role))) {
            return true;
        }

        return $this->handler !== TicketHandler::FOP && $user->hasPermission('tickets.act_any');
    }

    /**
     * Status FopTask kalau tiket udah nyampe FOP (`handler` = FOP). null
     * kalau belum pernah ke FOP SAMA SEKALI, ATAU udah tapi FopTask-nya
     * kehapus (orphan) — dua kasus itu dibedain lewat `handler`, bukan cuma
     * cek null di sini (lihat statusLabel()/bucket()).
     *
     * SENGAJA dinamai `resolveStatus()`, BUKAN `status()` — `status` udah
     * jadi nama kolom (`TicketHandlingStatus`), method zero-argument bernama
     * sama bakal ketiban logika relasi Eloquent kalau suatu saat konflik.
     * Riwayat masalah yang sama pernah beneran kejadian (500 di /tickets/masuk).
     */
    public function resolveStatus(): ?TaskStatus
    {
        return $this->handler === TicketHandler::FOP ? $this->fopTask?->status : null;
    }

    /**
     * Label status buat UI — dua rezim sama kayak bucket()/scopeInBucket().
     */
    public function statusLabel(): string
    {
        if ($this->handler === TicketHandler::FOP) {
            $status = $this->resolveStatus();

            return $status ? $status->label() : 'Terputus';
        }

        if ($this->status === TicketHandlingStatus::CLOSED) {
            return 'Selesai ('.$this->handler->label().')';
        }

        if ($this->status === TicketHandlingStatus::CANCELLED) {
            return 'Dibatalkan ('.$this->handler->label().')';
        }

        // Label "Pending NOC" & "OnCheck NOC" dihapus (ADHOC-06) — tiket yang
        // dikirim ke NOC langsung "Diproses NOC", gak ada state antara.
        if ($this->handler === TicketHandler::NOC) {
            return 'Diproses NOC';
        }

        return 'Ditangani '.$this->handler->label();
    }

    public function statusBadgeClasses(): string
    {
        if ($this->handler === TicketHandler::FOP) {
            $status = $this->resolveStatus();

            return $status ? $status->displayBadgeClasses() : 'bg-slate-100 dark:bg-slate-700/50 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-700';
        }

        if ($this->status === TicketHandlingStatus::CLOSED) {
            return 'bg-emerald-50 dark:bg-emerald-900/20 border-emerald-200 dark:border-emerald-800/50 text-emerald-700 dark:text-emerald-400';
        }

        if ($this->status === TicketHandlingStatus::CANCELLED) {
            return 'bg-slate-50 dark:bg-slate-800/50 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400';
        }

        return $this->handler === TicketHandler::NOC
            ? 'bg-amber-50 dark:bg-amber-900/20 border-amber-200 dark:border-amber-800/50 text-amber-700 dark:text-amber-400'
            : 'bg-sky-50 dark:bg-sky-900/20 border-sky-200 dark:border-sky-800/50 text-sky-700 dark:text-sky-400';
    }

    /**
     * Atribusi "siapa ngapain" — dibuat siapa (creator(), udah ada), diselesaikan
     * siapa, dikirim ke NOC siapa, dikirim ke FOP siapa. Diturunkan dari
     * `histories` yang UDAH eager-loaded (orderByDesc happened_at bawaan
     * relasi), BUKAN query baru — pemanggil WAJIB eager-load 'histories.actor'
     * dulu, sama kayak aturan bucket()/fopTask di atas.
     */
    public function closedBy(): ?User
    {
        return $this->histories->firstWhere('action', TicketHistoryAction::DISELESAIKAN)?->actor;
    }

    /**
     * Siapa yang dulu meng-Oncheck tiket ini, buat tiket LAMA saja. Aksi
     * Oncheck NOC sudah dihapus (ADHOC-06, 2026-07-29) sehingga baris riwayat
     * `dicek_noc` tidak pernah lahir lagi — method ini dipertahankan supaya
     * riwayat tiket lama tetap terbaca utuh, bukan buat alur baru.
     */
    public function checkedBy(): ?User
    {
        return $this->histories->firstWhere('action', TicketHistoryAction::DICEK_NOC)?->actor;
    }

    /**
     * Siapa yang membatalkan tiket. Sisi Ticketing (`TicketService::cancel()`)
     * dan sisi FOP (`FopTaskObserver`) sama-sama menulis action `dibatalkan`,
     * jadi satu pencarian ini menutup dua jalur.
     */
    public function cancelledBy(): ?User
    {
        return $this->histories->firstWhere('action', TicketHistoryAction::DIBATALKAN)?->actor;
    }

    public function escalatedToNocBy(): ?User
    {
        return $this->histories
            ->first(fn (TicketHistory $h) => $h->action === TicketHistoryAction::DIESKALASI && $h->to_status === TicketHandler::NOC->value)
            ?->actor;
    }

    public function escalatedToFopBy(): ?User
    {
        return $this->histories
            ->first(fn (TicketHistory $h) => $h->action === TicketHistoryAction::DIESKALASI && $h->to_status === TicketHandler::FOP->value)
            ?->actor;
    }

    /**
     * Siapa yang ngembaliin tiket ke Helpdesk (Gap #7 — jalur pemulihan salah
     * kirim, docs/plan/analisa-efektivitas-worksheet-ticketing.md). Cuma
     * relevan kalau tiket PERNAH balik dari NOC ke Helpdesk lagi.
     */
    public function returnedToHelpdeskBy(): ?User
    {
        return $this->histories->firstWhere('action', TicketHistoryAction::DIKEMBALIKAN)?->actor;
    }

    /**
     * Flag tombol Selesaikan Sendiri/Kirim ke NOC/Kirim ke FOP/Kembalikan ke
     * Helpdesk — SATU-SATUNYA sumber buat UI (worksheet panel, index bucket,
     * halaman detail). Cuma gerbang tampilan; otorisasi sungguhan tetap di
     * TicketService::assertActorOwnsTicket()/assertTicketStillOpen().
     *
     * can_return_to_helpdesk cuma buat NOC — Helpdesk gak punya "turun"
     * lagi (dia asal-usulnya), dan FOP udah terminal buat sisi Ticketing
     * (assertTicketStillOpen() nolak semua aksi begitu handler=FOP, gak ada
     * "kembali dari FOP" lewat Ticketing — pembatalan FOP tetap lewat
     * /fop-tasks, lihat CLAUDE.md § Sinkronisasi Ticket ↔ FopTask).
     *
     * @return array{can_close: bool, can_escalate_noc: bool, can_escalate_fop: bool, can_return_to_helpdesk: bool, can_cancel: bool}
     */
    public function actionFlagsFor(User $user): array
    {
        $canAct = $this->handler !== TicketHandler::FOP
            && $this->status === TicketHandlingStatus::OPEN
            && ($user->hasPermission('tickets.update') || $user->hasFullAccess())
            && $this->canBeHandledBy($user);

        // `can_oncheck_noc` dihapus bareng aksi Oncheck NOC (ADHOC-06) —
        // tiket yang dikirim ke NOC langsung berstatus diproses, gak ada lagi
        // langkah "terima dulu". Jangan dihidupkan lagi tanpa mengembalikan
        // window Pending NOC utuh (kolom + guard + label + halaman).
        return [
            'can_close' => $canAct,
            'can_escalate_noc' => $canAct && $this->handler === TicketHandler::HELPDESK,
            'can_escalate_fop' => $canAct,
            'can_return_to_helpdesk' => $canAct && $this->handler === TicketHandler::NOC,
            'can_cancel' => $canAct && ($user->hasPermission('tickets.cancel') || $user->hasFullAccess()),
            // Gerbang sama dengan Close/Escalate — TicketService::changePriority().
            'can_change_priority' => $canAct,
        ];
    }
}
