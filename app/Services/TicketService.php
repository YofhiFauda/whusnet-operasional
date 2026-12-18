<?php

namespace App\Services;

use App\Enums\FopTaskPriority;
use App\Enums\NotificationType;
use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\TicketHandler;
use App\Enums\TicketHandlingStatus;
use App\Enums\TicketHistoryAction;
use App\Events\TicketQueueUpdated;
use App\Exceptions\DuplicateTicketException;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\FopTask;
use App\Models\Pop;
use App\Models\Ticket;
use App\Models\TicketBatchMember;
use App\Models\TicketIssueCategory;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Notifications\AppPushNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * TicketService — pembuatan tiket internal perusahaan + mekanisme
 * Close/Escalate (docs/plan/RANCANGAN_WORKSHEET_TICKETING.MD).
 *
 * FopTask TIDAK LAGI auto-dibuat begitu tiket disubmit (beda dari versi lama
 * Sprint 8.3). Tiket lahir di tangan Helpdesk (`handler` = HELPDESK), dan
 * FopTask baru kebentuk kalau:
 *  1. Helpdesk/NOC eksplisit escalateToFop() — FopTask Draft, BELUM ada
 *     teknisi/Task eksekusi. FOP assign teknisi belakangan lewat /fop-tasks.
 *  2. FOP sendiri submit MTN/C-REQ langsung dari halaman Task FOP ($fopOrigin
 *     true) — FopTask langsung dibuat di titik create() ini juga, sekaligus
 *     pilih teknisi & jadwal di form yang sama ($assignment terisi) kalau
 *     ada → FopTask langsung Terjadwal + Task eksekusi langsung dibuat, gak
 *     perlu mampir Draft dulu. Otorisasi $fopOrigin/$assignment WAJIB dicek
 *     caller (TicketController) SEBELUM manggil create(), bukan di sini.
 */
class TicketService
{
    /**
     * @param  array  $data  Data tervalidasi dari TicketController::store()
     * @param  UploadedFile[]  $attachments
     * @param  array{technicians?: int[], task_date?: string|null}  $assignment  Cuma dihonor kalau $fopOrigin true
     * @param  bool  $fopOrigin  Submit langsung dari halaman Task FOP — lihat docblock kelas
     * @param  bool  $enforceDuplicateGuard  Tolak (409-worthy `RuntimeException`) kalau pelanggan
     *                                       masih punya tiket terbuka dan `$confirmedDuplicate`
     *                                       false. Default OFF — dashboard `/tickets/create` TIDAK
     *                                       berubah perilakunya. Diaktifkan cuma di endpoint QR →
     *                                       Portal (docs/plan/qr-code/
     *                                       analisa-unifikasi-qr-staff-portal.md §1.2) supaya staf
     *                                       yang scan berulang gak numpuk tiket duplikat ke
     *                                       Helpdesk — mengubah ini jadi default ON butuh review
     *                                       terpisah (banyak test dashboard sengaja bikin >1 tiket
     *                                       per pelanggan).
     * @param  bool  $confirmedDuplicate  Staf sudah lihat tiket lama & tetap pilih bikin baru.
     * @return array{ticket: Ticket, conflicts: array}
     */
    public function create(
        array $data,
        User $actor,
        array $attachments = [],
        array $assignment = [],
        bool $fopOrigin = false,
        bool $enforceDuplicateGuard = false,
        bool $confirmedDuplicate = false,
    ): array {
        $result = DB::transaction(function () use ($data, $actor, $attachments, $assignment, $fopOrigin, $enforceDuplicateGuard, $confirmedDuplicate) {
            $issueCategory = ! empty($data['issue_category_id'])
                ? TicketIssueCategory::find($data['issue_category_id'])
                : null;

            // Tiket BATCH / Wilayah Jaringan (kategori is_batch, mis. "ODP LOS", atau tiket manual Region)
            $isBatch = ($issueCategory?->is_batch || ! empty($data['pop_id'])) && empty($data['customer_id']);
            if ($isBatch) {
                return $this->createBatchTicket($data, $actor, $issueCategory, $attachments);
            }

            /** @var Customer $customer */
            $customer = Customer::query()
                ->applyUserScope($actor)
                // 'pop' WAJIB ikut — Customer::getDisplayIdAttribute() butuh
                // relasi ini buat resolve CID (lihat syncToFopTask() & bug CID
                // yang sama di docs/ticketing/business-logic.md §7).
                // 'village' dipakai snapshotCustomer() buat kolom
                // customer_village — tanpa eager load ini nilainya diam-diam
                // null (preventLazyLoading aktif di test).
                ->with(['internetPackage', 'customerDevice', 'pop', 'village'])
                ->whereKey($data['customer_id'])
                ->firstOrFail();

            // tickets.pop_id & fop_tasks butuh Region buat scoping — pelanggan tanpa
            // Region bakal bikin insert gagal dengan error FK yang gak kebaca user.
            if (! $customer->pop_id) {
                throw ValidationException::withMessages([
                    'customer_id' => 'Pelanggan ini belum punya Region — lengkapi dulu data pelanggannya sebelum buat tiket.',
                ]);
            }

            if ($enforceDuplicateGuard && ! $confirmedDuplicate) {
                $openTicket = $this->findOpenTicket($customer->id);

                if ($openTicket) {
                    throw new DuplicateTicketException($openTicket);
                }
            }

            $type = TaskType::from($data['type']);

            $ticket = new Ticket;
            $ticket->ticket_number = app(NumberSequenceService::class)->ticketNumber();
            $ticket->type = $type;
            $ticket->customer_id = $customer->id;
            $ticket->pop_id = $customer->pop_id;
            $this->snapshotCustomer($ticket, $customer);
            $ticket->reporter_phone = $data['reporter_phone'] ?? null;

            $ticket->issue_category_id = $issueCategory?->id;
            $ticket->detail_keluhan = $data['detail_keluhan'];
            $ticket->catatan_teknis = $data['catatan_teknis'] ?? null;
            $ticket->priority = $data['priority'];
            $ticket->created_by = $actor->id;
            $ticket->handler = TicketHandler::HELPDESK;
            $ticket->status = TicketHandlingStatus::OPEN;

            // Handling SLA — snapshot SEKALI di titik tiket lahir, anchor
            // created_at (lihat Ticket::slaDeadline()). Dihitung di sini
            // (bukan nunggu FopTask kebentuk) supaya tiket yang gak pernah
            // dieskalasi ke FOP (ditutup langsung Helpdesk/NOC) tetap punya
            // target SLA — lihat docs/plan/analisa-target-sla-ticketing.md.
            $ticket->sla_hours = $this->resolveSlaHours($type, $ticket->priority, $customer, $issueCategory);
            $ticket->sla_deadline_at = now()->addHours($ticket->sla_hours);
            $ticket->client_request_date = $data['client_request_date'] ?? null;

            $ticket->save();

            $conflicts = [];

            if ($fopOrigin) {
                $fopTask = $this->syncToFopTask($ticket, $customer, $actor, $assignment['task_date'] ?? null);

                $ticket->fop_task_id = $fopTask->id;
                $ticket->handler = TicketHandler::FOP;
                // Submit langsung dari halaman Task FOP — tiket lahir DAN
                // langsung diserahkan, jadi waktu lepas dari meja Ticketing =
                // waktu dibuat (lihat catatan `resolved_at` di escalateToFop()).
                $ticket->resolved_at = now();
                $ticket->save();

                if (! empty($assignment['technicians'])) {
                    $conflicts = $this->assignTechnicians($fopTask, $ticket, $assignment['technicians'], $actor);
                }
            }

            foreach ($attachments as $file) {
                $this->storeAttachment($ticket, $file, $actor);
            }

            $ticket->histories()->create([
                'action' => TicketHistoryAction::DIBUAT,
                'to_status' => $ticket->handler->value,
                'actor_id' => $actor->id,
                'happened_at' => now(),
            ]);

            if (class_exists(AuditLog::class)) {
                AuditLog::log($ticket, 'create', null, $ticket->fresh()->toArray());
            }

            return [
                'ticket' => $ticket->load(['customer', 'creator', 'fopTask.technicians', 'attachments', 'issueCategory']),
                'conflicts' => $conflicts,
            ];
        });

        // Dispatch SETELAH transaksi commit (bukan di dalam closure) — broadcast
        // gak boleh nembak kalau transaksinya rollback. toOthers() biar tab
        // sendiri yang barusan aksi gak refetch dobel (udah di-patch lokal).
        broadcast(new TicketQueueUpdated($result['ticket']->pop_id))->toOthers();

        return $result;
    }

    /**
     * Tiket BATCH — dipanggil dari create() kalau kategori issue-nya
     * `is_batch` dan form gak nunjuk `customer_id` (Search Customer Data
     * dipakai sebagai label bebas, mis. "ODP JTS 13 LOS", + Region dipilih
     * manual — revisi Worksheet Helpdesk poin 1-2/4). Sengaja method
     * TERPISAH, bukan dicabang di tengah create(): jalur pelanggan tunggal
     * di atas sudah padat (duplicate guard, sync FOP, assign teknisi) dan
     * SEMUA itu gak relevan buat tiket batch (belum ada satu pelanggan pun
     * yang dipastikan, escalate ke FOP baru bikin SATU FopTask perbaikan
     * ODP — bukan per pelanggan terdampak, lihat CLAUDE.md § Sinkronisasi
     * Ticket ↔ FopTask ↔ Task).
     *
     * Pelanggan terdampak dicatat belakangan lewat addBatchMember() (tombol
     * "Tambah" di List Task) — TIDAK diterima di titik create() ini, sesuai
     * alur revisi (tiket batch lahir dulu, anggota nyusul satu-satu).
     *
     * @return array{ticket: Ticket, conflicts: array}
     */
    private function createBatchTicket(array $data, User $actor, ?TicketIssueCategory $issueCategory, array $attachments): array
    {
        if (empty($data['pop_id'])) {
            throw ValidationException::withMessages([
                'pop_id' => 'Tiket kategori batch / non-pelanggan wajib pilih Region secara manual.',
            ]);
        }

        $label = trim((string) ($data['search_label'] ?? ''));

        if ($label === '') {
            throw ValidationException::withMessages([
                'search_label' => 'Isi label pencarian (mis. nama ODP yang terdampak) dulu.',
            ]);
        }

        $type = TaskType::from($data['type']);

        $ticket = new Ticket;
        $ticket->ticket_number = app(NumberSequenceService::class)->ticketNumber();
        $ticket->type = $type;
        $ticket->customer_id = null;
        $ticket->pop_id = $data['pop_id'];
        // Numpang kolom snapshot customer_name sebagai label bebas — BUKAN
        // kolom baru (lihat migration add_batch_and_reporter_fields_to_tickets_table).
        // Field snapshot lain (alamat/odp/paket/dst) sengaja dibiarkan null:
        // gak ada satu pelanggan yang direpresentasikan di sini.
        $ticket->customer_name = $label;
        $ticket->reporter_phone = $data['reporter_phone'] ?? null;
        $ticket->issue_category_id = $issueCategory?->id;
        $ticket->detail_keluhan = $data['detail_keluhan'];
        $ticket->catatan_teknis = $data['catatan_teknis'] ?? null;
        $ticket->priority = $data['priority'];
        $ticket->created_by = $actor->id;
        $ticket->handler = TicketHandler::HELPDESK;
        $ticket->status = TicketHandlingStatus::OPEN;

        $ticket->sla_hours = $this->resolveSlaHours($type, $ticket->priority, null, $issueCategory);
        $ticket->sla_deadline_at = now()->addHours($ticket->sla_hours);
        $ticket->client_request_date = $data['client_request_date'] ?? null;

        $ticket->save();

        foreach ($attachments as $file) {
            $this->storeAttachment($ticket, $file, $actor);
        }

        $ticket->histories()->create([
            'action' => TicketHistoryAction::DIBUAT,
            'to_status' => $ticket->handler->value,
            'actor_id' => $actor->id,
            'happened_at' => now(),
        ]);

        if (class_exists(AuditLog::class)) {
            AuditLog::log($ticket, 'create', null, $ticket->fresh()->toArray());
        }

        return [
            'ticket' => $ticket->load(['creator', 'fopTask.technicians', 'attachments', 'issueCategory', 'batchMembers']),
            'conflicts' => [],
        ];
    }

    /**
     * Tambah satu pelanggan terdampak ke tiket batch — tombol "Tambah" di
     * List Task (revisi Worksheet Helpdesk poin 4). Boleh dipanggil berkali-
     * kali selama tiket masih di tangan Helpdesk/NOC (assertTicketStillOpen()) —
     * dispatch aksi (Selesai/Assign NOC/Assign FOP) tetap di level tiket
     * parent, bukan per child, jadi menambah anggota TIDAK butuh tiket masih
     * "OPEN" secara ketat selain guard umum itu.
     */
    public function addBatchMember(Ticket $ticket, array $data, User $actor): TicketBatchMember
    {
        if (! $ticket->isBatch()) {
            throw ValidationException::withMessages([
                'target' => 'Cuma tiket kategori batch yang bisa ditambah pelanggan terdampak.',
            ]);
        }

        $this->assertActorOwnsTicket($ticket, $actor);

        $customer = ! empty($data['customer_id'])
            ? Customer::query()->applyUserScope($actor)->find($data['customer_id'])
            : null;

        // Pick CID auto-isi nama/HP dari data master (lihat pickBatchCustomer()
        // di create.blade.php), TAPI staf tetap boleh EDIT sebelum submit
        // (mis. nama panggilan yang beda dari KTP, atau HP yang beda dari
        // primary_phone) — input yang diketik WAJIB menang atas data master,
        // bukan sebaliknya. `customer_id` tetap kesimpen buat jejak link ke
        // pelanggan aslinya, cuma nama/HP yang ditampilkan bisa menyimpang.
        return $ticket->batchMembers()->create([
            'customer_id' => $customer?->id,
            'cid' => $customer?->display_id ?: ($customer?->cid ?: $customer?->customer_code),
            'customer_name' => ($data['customer_name'] ?? null) ?: $customer?->full_name,
            'phone' => ($data['phone'] ?? null) ?: $customer?->primary_phone,
            'added_by' => $actor->id,
        ]);
    }

    /**
     * Helpdesk/NOC selesaikan tiket sendiri, gak pernah nyampe FOP sama
     * sekali (Skenario A worksheet: Helpdesk bisa selesaikan konfigurasi
     * sendiri; juga dipakai NOC pas berhasil perbaiki tanpa lapangan).
     */
    public function close(Ticket $ticket, User $actor, ?string $reason = null): Ticket
    {
        $ticket = DB::transaction(function () use ($ticket, $actor, $reason) {
            // lockForUpdate() — dua request nyaris bareng (double-klik, atau
            // Helpdesk Close pas NOC Escalate di detik yang sama) WAJIB
            // antre di sini, bukan dua-duanya lolos guard di bawah sebelum
            // salah satu commit (TOCTOU). Baris kedua yang nunggu bakal baca
            // state TERBARU begitu lock lepas, jadi ketahan assertTicketStillOpen().
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            $this->assertActorOwnsTicket($ticket, $actor);
            $this->assertTicketStillOpen($ticket);

            $fromHandler = $ticket->handler->value;
            $ticket->status = TicketHandlingStatus::CLOSED;
            // `resolved_at` = kapan tiket LEPAS dari meja Ticketing. Di sini
            // artinya beneran selesai (Helpdesk/NOC nutup sendiri); jalur FOP
            // nulis kolom yang sama di escalateToFop() dengan arti "diserahkan".
            // Lihat docs/plan/analisa-halaman-history-ticketing.md §4.1.
            $ticket->resolved_at = now();
            $ticket->save();

            $ticket->histories()->create([
                'action' => TicketHistoryAction::DISELESAIKAN,
                'from_status' => $fromHandler,
                'to_status' => $fromHandler,
                'reason' => $reason,
                'actor_id' => $actor->id,
                'happened_at' => now(),
            ]);

            return $ticket->fresh();
        });

        broadcast(new TicketQueueUpdated($ticket->pop_id))->toOthers();

        // Notif ke pembuat tiket kalau yang menutup BUKAN dia sendiri (mis.
        // NOC yang nutup tiket yang tadinya dikirim Helpdesk). Helpdesk yang
        // nutup tiket bikinan sendiri gak perlu dikasih tau — dia yang aksi.
        $this->notifyCreatorIfDifferentActor($ticket, $actor, 'Tiket Diselesaikan: '.$ticket->ticket_number,
            "Tiket {$ticket->ticket_number} telah diselesaikan oleh {$actor->name}.".($reason ? " Catatan: {$reason}" : ''),
            NotificationType::SUCCESS
        );

        return $ticket;
    }

    /**
     * Ganti prioritas dari drawer Worksheet Helpdesk/NOC.
     *
     * Gerbangnya SAMA dengan Close/Escalate (pemegang tiket + masih open +
     * belum di FOP). Sesudah `handler=FOP`, prioritas sudah diwariskan ke
     * `fop_tasks.priority` (syncToFopTask()) — mengubah sisi tiket di titik itu
     * cuma bikin dua nilai yang menyimpang, jadi wajib lewat /fop-tasks.
     *
     * SLA: kategori ber-`sla_source = prioritas` menurunkan target dari
     * prioritas, jadi target dihitung ulang dari `created_at` (anchor yang sama
     * dengan create()). Kategori `paket` tidak bergantung prioritas — SLA-nya
     * tidak disentuh. Tiket lama tanpa `sla_deadline_at` juga dibiarkan null.
     */
    public function changePriority(Ticket $ticket, User $actor, FopTaskPriority $priority): Ticket
    {
        $ticket = DB::transaction(function () use ($ticket, $actor, $priority) {
            // lockForUpdate() — lihat penjelasan di close().
            $ticket = Ticket::with('issueCategory')->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            $this->assertActorOwnsTicket($ticket, $actor);
            $this->assertTicketStillOpen($ticket);

            $previous = $ticket->priority;

            if ($previous === $priority) {
                return $ticket;
            }

            $ticket->priority = $priority;

            if ($ticket->sla_deadline_at && $ticket->issueCategory?->sla_source === 'prioritas') {
                $ticket->sla_hours = $priority->slaHours();
                $ticket->sla_deadline_at = $ticket->created_at->copy()->addHours($ticket->sla_hours);
            }

            $ticket->save();

            $ticket->histories()->create([
                'action' => TicketHistoryAction::PRIORITAS_DIUBAH,
                // from/to_status SENGAJA kosong: kolom itu berisi handler
                // (helpdesk/noc/fop) dan dibaca laporan eskalasi NOC.
                'reason' => ($previous?->value ?? '—').' → '.$priority->value,
                'actor_id' => $actor->id,
                'happened_at' => now(),
            ]);

            return $ticket->fresh();
        });

        broadcast(new TicketQueueUpdated($ticket->pop_id))->toOthers();

        return $ticket;
    }

    /**
     * Helpdesk/NOC batalkan tiket sendiri, gak pernah nyampe FOP sama sekali —
     * kembaran close() tapi berakhir di bucket Dibatalkan, bukan Selesai.
     * Reason WAJIB (dicek di controller) — beda dari close() yang opsional,
     * karena membatalkan keluhan pelanggan tanpa alasan riskan buat audit.
     * Pembatalan tiket yang udah `handler=FOP` TETAP lewat modul FOP
     * (/fop-tasks, lihat FopTaskObserver) — bukan di sini, ditolak lewat
     * assertTicketStillOpen() sama seperti close/escalate/return.
     */
    public function cancel(Ticket $ticket, User $actor, ?string $reason): Ticket
    {
        $ticket = DB::transaction(function () use ($ticket, $actor, $reason) {
            // lockForUpdate() — lihat penjelasan di close().
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            $this->assertActorOwnsTicket($ticket, $actor);
            $this->assertTicketStillOpen($ticket);

            $fromHandler = $ticket->handler->value;
            $ticket->status = TicketHandlingStatus::CANCELLED;
            $ticket->save();

            $ticket->histories()->create([
                'action' => TicketHistoryAction::DIBATALKAN,
                'from_status' => $fromHandler,
                'to_status' => $fromHandler,
                'reason' => $reason,
                'actor_id' => $actor->id,
                'happened_at' => now(),
            ]);

            return $ticket->fresh();
        });

        broadcast(new TicketQueueUpdated($ticket->pop_id))->toOthers();

        $this->notifyCreatorIfDifferentActor($ticket, $actor, 'Tiket Dibatalkan: '.$ticket->ticket_number,
            "Tiket {$ticket->ticket_number} dibatalkan oleh {$actor->name}.".($reason ? " Alasan: {$reason}" : ''),
            NotificationType::ERROR
        );

        return $ticket;
    }

    /**
     * Helpdesk kirim tiket ke NOC (Skenario B worksheet) — belum ke FOP,
     * cuma pindah tangan penanganan internal.
     */
    public function escalateToNoc(Ticket $ticket, User $actor, ?string $reason = null): Ticket
    {
        $ticket = DB::transaction(function () use ($ticket, $actor, $reason) {
            // lockForUpdate() — lihat penjelasan di close().
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            $this->assertActorOwnsTicket($ticket, $actor);
            $this->assertTicketStillOpen($ticket);

            if ($ticket->handler !== TicketHandler::HELPDESK) {
                throw ValidationException::withMessages([
                    'target' => 'Cuma tiket yang masih di tangan Helpdesk yang bisa dikirim ke NOC.',
                ]);
            }

            $fromHandler = $ticket->handler->value;
            // Begitu dikirim ke NOC, tiket LANGSUNG berstatus diproses NOC.
            // Gak ada lagi window "Pending NOC" + aksi Oncheck (dihapus
            // 2026-07-29, ADHOC-06) — dulu tiket nyangkut di limbo sampai NOC
            // menekan Oncheck, padahal pada praktiknya assign = mulai kerja.
            // Helpdesk TETAP boleh act atas tiket ini (lihat holderRoles()).
            $ticket->handler = TicketHandler::NOC;
            $ticket->save();

            $ticket->histories()->create([
                'action' => TicketHistoryAction::DIESKALASI,
                'from_status' => $fromHandler,
                'to_status' => TicketHandler::NOC->value,
                'reason' => $reason,
                'actor_id' => $actor->id,
                'happened_at' => now(),
            ]);

            return $ticket->fresh();
        });

        broadcast(new TicketQueueUpdated($ticket->pop_id))->toOthers();

        // Tiket baru masuk antrean NOC — gak ada langkah "terima" (ADHOC-06),
        // jadi lonceng ini SATU-SATUNYA sinyal personal yang NOC dapat di luar
        // buka Worksheet manual. Broadcast TicketQueueUpdated di atas cuma
        // nyala kalau NOC pas lagi buka halaman Worksheet-nya juga.
        $this->notifyRoleUsersInPop('noc', $ticket->pop_id,
            'Tiket Masuk NOC: '.$ticket->ticket_number,
            "Tiket {$ticket->ticket_number} ({$ticket->customer_name}) dikirim {$actor->name} ke NOC.".($reason ? " Catatan: {$reason}" : ''),
            route('tickets.show', $ticket->id, false),
            push: in_array($ticket->priority, [FopTaskPriority::HIGH, FopTaskPriority::URGENT], true),
            pushTitle: 'Tiket Urgent: '.$ticket->ticket_number,
            pushMessage: "{$ticket->customer_name} butuh penanganan segera. Dikirim {$actor->name}.".($reason ? " Catatan: {$reason}" : '')
        );

        return $ticket;
    }

    /**
     * Helpdesk (Skenario C) atau NOC kirim tiket ke FOP — titik SATU-SATUNYA
     * di mana FopTask kebentuk buat tiket yang gak lewat halaman Task FOP.
     * Selalu Draft-unassigned, sama kayak perilaku auto-sync lama — FOP yang
     * nentuin penjadwalan teknisi belakangan lewat /fop-tasks.
     *
     * $recommendation (opsional, pemegang `tickets.recommend` — bawaan NOC):
     * teknisi + tanggal usulan yang disimpan di FopTask sebagai SARAN, FopTask
     * tetap Draft tanpa teknisi sampai FOP menyetujuinya
     * (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md).
     *
     * @param  array{technician_ids?: array<int|string>|null, task_date?: string|null}|null  $recommendation
     */
    public function escalateToFop(Ticket $ticket, User $actor, ?string $reason = null, ?array $recommendation = null): FopTask
    {
        $recommendation = app(FopTaskRecommendationService::class)->normalize($recommendation, $actor);

        $fopTask = DB::transaction(function () use ($ticket, $actor, $reason, $recommendation) {
            // lockForUpdate() — lihat penjelasan di close().
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            $this->assertActorOwnsTicket($ticket, $actor);
            $this->assertTicketStillOpen($ticket);

            // Tiket BATCH (kategori is_batch, mis. ODP LOS) gak punya
            // customer_id — cuma Parent-nya yang dikirim ke FOP, SATU FopTask
            // perbaikan buat semua pelanggan terdampak (child TETAP di
            // ticket_batch_members, gak pernah kepindah ke FopTask manapun).
            // `findOrFail(null)` bakal 404 kalau ini gak dicabang duluan.
            $customer = $ticket->customer_id
                ? Customer::query()->with('pop')->findOrFail($ticket->customer_id)
                : null;

            $fromHandler = $ticket->handler->value;
            $fopTask = $this->syncToFopTask($ticket, $customer, $actor);

            if ($recommendation !== null) {
                app(FopTaskRecommendationService::class)->attach($fopTask, $recommendation, $actor);
            }

            $ticket->fop_task_id = $fopTask->id;
            $ticket->handler = TicketHandler::FOP;
            // Titik ini = akhir keterlibatan Ticketing atas tiket ini, jadi
            // `resolved_at` diisi SEKALI di sini dan gak berubah lagi walau
            // task lapangannya nanti selesai/dibatalkan. History Ticketing
            // memang berhenti di "Assign FOP" — progres lapangan diukur di
            // modul FOP (SLA pengerjaan), bukan di sini.
            $ticket->resolved_at = now();
            $ticket->save();

            $ticket->histories()->create([
                'action' => TicketHistoryAction::DIESKALASI,
                'from_status' => $fromHandler,
                'to_status' => TicketHandler::FOP->value,
                'reason' => $reason,
                'actor_id' => $actor->id,
                'happened_at' => now(),
            ]);

            return $fopTask;
        });

        broadcast(new TicketQueueUpdated($fopTask->pop_id))->toOthers();

        // Titik ini terminal buat sisi Ticketing (handler=FOP) — FOP baru tau
        // ada kerjaan lewat lonceng ini atau buka /fop-tasks manual, gak ada
        // jalur lain lagi dari Ticketing.
        $hasRecommendation = $recommendation !== null;
        $this->notifyRoleUsersInPop('fop', $fopTask->pop_id,
            'FopTask Baru dari Tiket: '.$fopTask->task_number,
            "Tiket {$ticket->ticket_number} dikirim {$actor->name} ke FOP, jadi {$fopTask->task_number}. "
                .($hasRecommendation ? 'Ada rekomendasi teknisi dari NOC — mohon ditinjau.' : 'Perlu ditugaskan teknisi.'),
            $hasRecommendation
                ? route('fop-tasks.recommendation.show', $fopTask, false)
                : route('fop-tasks.index', [], false),
            push: in_array($ticket->priority, [FopTaskPriority::HIGH, FopTaskPriority::URGENT], true),
            pushTitle: 'Perlu Teknisi: '.$fopTask->task_number,
            pushMessage: "Eskalasi dari tiket {$ticket->ticket_number}. Segera tugaskan teknisi."
        );

        return $fopTask;
    }

    /**
     * NOC kembaliin tiket ke Helpdesk — jalur pemulihan salah kirim (Gap #7,
     * docs/plan/analisa-efektivitas-worksheet-ticketing.md). Cuma NOC yang
     * bisa "turun" — Helpdesk gak punya ke mana pun buat dikembaliin (dia
     * asal-usulnya), dan FOP terminal buat sisi Ticketing (lihat
     * assertTicketStillOpen()).
     */
    public function returnToHelpdesk(Ticket $ticket, User $actor, ?string $reason = null): Ticket
    {
        $ticket = DB::transaction(function () use ($ticket, $actor, $reason) {
            // lockForUpdate() — lihat penjelasan di close().
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            $this->assertActorOwnsTicket($ticket, $actor);
            $this->assertTicketStillOpen($ticket);

            if ($ticket->handler !== TicketHandler::NOC) {
                throw ValidationException::withMessages([
                    'target' => 'Cuma tiket yang lagi di tangan NOC yang bisa dikembalikan ke Helpdesk.',
                ]);
            }

            $fromHandler = $ticket->handler->value;
            $ticket->handler = TicketHandler::HELPDESK;
            $ticket->save();

            $ticket->histories()->create([
                'action' => TicketHistoryAction::DIKEMBALIKAN,
                'from_status' => $fromHandler,
                'to_status' => TicketHandler::HELPDESK->value,
                'reason' => $reason,
                'actor_id' => $actor->id,
                'happened_at' => now(),
            ]);

            return $ticket->fresh();
        });

        broadcast(new TicketQueueUpdated($ticket->pop_id))->toOthers();

        // Balik ke Helpdesk = salah kirim yang perlu ditindaklanjuti pengirim
        // aslinya secepatnya — notif personal ke created_by, bukan broadcast
        // role-wide (beda dari escalateToNoc/escalateToFop yang emang antrean
        // baru buat semua orang di role itu).
        $this->notifyCreatorIfDifferentActor($ticket, $actor, 'Tiket Dikembalikan ke Anda: '.$ticket->ticket_number,
            "Tiket {$ticket->ticket_number} dikembalikan NOC ke Helpdesk oleh {$actor->name}.".($reason ? " Alasan: {$reason}" : ''),
            NotificationType::WARNING
        );

        return $ticket;
    }

    /**
     * Cuma pihak yang lagi pegang tiket (atau pemegang `tickets.act_any`) yang
     * boleh close/escalate. Aturannya ada di Ticket::canBeHandledBy() —
     * SATU-SATUNYA sumbernya, jangan diduplikasi di sini.
     *
     * Tiket di tangan NOC dipegang BERSAMA `helpdesk` + `noc` (keputusan
     * ADHOC-06, 2026-07-29): Helpdesk yang mengirim tetap boleh
     * menyelesaikan/membatalkan tiketnya sendiri walau sudah diproses NOC.
     */
    private function assertActorOwnsTicket(Ticket $ticket, User $actor): void
    {
        if (! $ticket->canBeHandledBy($actor)) {
            throw ValidationException::withMessages([
                'target' => 'Tiket ini bukan di tangan Anda — cuma pihak yang lagi menangani yang bisa selesaikan/kirim tiket ini.',
            ]);
        }
    }

    private function assertTicketStillOpen(Ticket $ticket): void
    {
        if ($ticket->handler === TicketHandler::FOP) {
            throw ValidationException::withMessages([
                'target' => 'Tiket ini udah di FOP — Close/Escalate Ticketing gak berlaku lagi, lihat Task FOP.',
            ]);
        }

        if ($ticket->status === TicketHandlingStatus::CLOSED) {
            throw ValidationException::withMessages([
                'target' => 'Tiket ini udah selesai.',
            ]);
        }

        if ($ticket->status === TicketHandlingStatus::CANCELLED) {
            throw ValidationException::withMessages([
                'target' => 'Tiket ini udah dibatalkan.',
            ]);
        }
    }

    /**
     * Bikin FopTask category DEAC (Ambil Modem) dari tombol "Ambil Alat" di
     * List Putus Langganan (CustomerController::retrieveDevice()). Gak lewat
     * Ticket sama sekali (DEAC bukan tipe yang boleh diajukan lewat Ticketing —
     * lihat TaskType::ticketValues()), tapi tetap dibikin Draft-unassigned
     * kayak syncToFopTask() supaya alur eksekusinya (assign teknisi → Task →
     * report → review) SAMA PERSIS dengan MTN/C-REQ, bukan lagi
     * langsung tandai device_retrieved_at sekali klik. Nomor TFOP- diambil
     * dari NumberSequenceService, deret yang sama dengan jalur FOP lainnya
     * (lihat CLAUDE.md § Sinkronisasi Ticket ↔ FopTask ↔ Task). device_retrieved_at sendiri
     * baru keisi otomatis saat Task-nya selesai (lihat TaskService::complete()).
     *
     * `$origin` cuma mengisi pointer pendek di `notes` (aturan #6 CLAUDE.md):
     * jalur kedua pemanggil adalah Tolak di Review Penarikan Alat
     * (DeviceRetrievalReviewService::reject()) — deact diulang lewat task baru.
     */
    public function createDeviceRetrievalTask(Customer $customer, User $actor, string $origin = 'List Putus Langganan'): FopTask
    {
        return DB::transaction(function () use ($customer, $actor, $origin) {
            $fopTask = new FopTask;
            $fopTask->task_number = app(NumberSequenceService::class)->fopTaskNumber();
            $fopTask->task_date = now();
            $fopTask->category = TaskType::AMBIL_MODEM;
            $fopTask->tugas = $customer->display_id.'_'.$customer->full_name;
            $fopTask->village_id = $customer->village_id;
            $fopTask->pop_id = $customer->pop_id;
            $fopTask->customer_id = $customer->id;
            $fopTask->issue = 'Pengambilan alat pelanggan putus langganan.';
            $fopTask->notes = "Ambil Alat — diajukan oleh {$actor->name} dari {$origin}.";
            $fopTask->status = TaskStatus::DRAFT;
            $fopTask->priority = FopTaskPriority::MEDIUM;
            $fopTask->save();

            if (class_exists(AuditLog::class)) {
                AuditLog::log($fopTask, 'create', null, $fopTask->fresh()->toArray());
            }

            return $fopTask;
        });
    }

    /**
     * Penugasan teknisi langsung saat submit — SATU-SATUNYA jalur di mana
     * FopTask hasil Ticketing bisa lompat dari Draft langsung ke Terjadwal
     * tanpa mampir tabel /fop-tasks dulu. Logic-nya sengaja disalin dari
     * FopTaskController::store() (bukan dipanggil silang), karena titik
     * masuknya beda: di sana FopTask baru dibuat lewat form generik, di sini
     * lewat Ticket yang udah beres duluan (customer_id/pop_id/village_id
     * udah kefrozen dari snapshot, gak perlu divalidasi ulang).
     *
     * @param  int[]  $technicianIds
     * @return array Konflik team (kalau >1 teknisi) — dipakai controller buat flash session yang sama dengan /fop-tasks.
     */
    private function assignTechnicians(FopTask $fopTask, Ticket $ticket, array $technicianIds, User $actor): array
    {
        $fopTask->technicians()->sync($technicianIds);
        $fopTask->status = TaskStatus::TERJADWAL;
        $fopTask->save();

        // description CUMA dari detail_keluhan — JANGAN digabung sama
        // catatan_teknis. catatan_teknis udah punya rumah sendiri (tampil
        // proper di section "Detail Ticket", lihat history_detail.blade.php),
        // gabungin ke sini bikin dua sumber kebenaran + box "Issue / Keluhan"
        // teknisi kecampur asesmen NOC (sama alasan di FopTaskController::store()).
        $taskData = [
            'customer_id' => $fopTask->customer_id,
            'pop_id' => $fopTask->pop_id,
            'task_type' => $fopTask->category->value,
            'title' => 'FOP: '.$fopTask->tugas,
            'description' => $ticket->detail_keluhan,
            'team_member_ids' => $technicianIds,
            'scheduled_at' => $fopTask->task_date,
            'conflict_override' => true,
        ];

        $task = app(TaskService::class)->create($taskData, $actor);
        $fopTask->task_id = $task->id;
        $fopTask->save();

        $teamResult = app(FopTaskTeamService::class)->rebuildTeamsForDate(Carbon::parse($fopTask->task_date));

        return count($technicianIds) > 1 ? ($teamResult['conflicts'] ?? []) : [];
    }

    /**
     * Resolusi Handling SLA (jam) buat tiket — dua jalur, dipilih lewat
     * `TicketIssueCategory::sla_source` (mengaktifkan opsi "Prioritas" yang
     * sebelumnya cuma teks info di form, gak pernah dibaca backend, lihat
     * docs/plan/analisa-target-sla-ticketing.md §3):
     *   - 'prioritas' → FopTaskPriority::slaHours(), matrix tetap per level.
     *   - 'paket' (atau kategori kosong/legacy) → InternetPackage::getHandlingSla(),
     *     fallback TaskType::defaultHandlingSlaHours() kalau pelanggan gak
     *     punya paket / paket belum diatur di Master Timeline SLA.
     * Sengaja mirror persis logic `FopTask::booted()` buat jalur paket, biar
     * dua tempat itu gak diam-diam menyimpang.
     */
    private function resolveSlaHours(TaskType $type, FopTaskPriority $priority, ?Customer $customer, ?TicketIssueCategory $issueCategory): int
    {
        if ($issueCategory?->sla_source === 'prioritas') {
            return $priority->slaHours();
        }

        // Tiket batch gak punya satu pelanggan (lihat createBatchTicket()) —
        // fallback langsung ke default tipe, sla_source 'paket' gak ada
        // paket buat dijadikan acuan.
        return $customer?->internetPackage?->getHandlingSla($type) ?? $type->defaultHandlingSlaHours();
    }

    /**
     * Bekukan data pelanggan ke kolom ticket saat itu juga (lihat rationale
     * di migration 2026_07_24_000001). ODP: prioritaskan denormalisasi di
     * customers.odp_code, fallback ke customer_devices.odp kalau kosong —
     * sama persis urutan yang dipakai TicketController::customerPayload()
     * buat panel live-preview form (sengaja diduplikasi, bukan dipanggil
     * silang controller↔service).
     */
    private function snapshotCustomer(Ticket $ticket, Customer $customer): void
    {
        $device = $customer->customerDevice;

        $ticket->customer_name = $customer->full_name;
        $ticket->customer_address = $customer->address;
        // Desa ikut di-snapshot, BUKAN dibaca lewat relasi waktu ditampilkan —
        // pelanggan bisa pindah desa dan rekap bulan lalu gak boleh ikut berubah
        // (docs/plan/analisa-halaman-history-ticketing.md §4.2).
        $ticket->customer_village = $customer->village?->name;
        $ticket->customer_phone = $customer->primary_phone;
        $ticket->customer_odp = $customer->odp_code ?: $device?->odp;
        $ticket->customer_package = $customer->internetPackage?->name;
        $ticket->customer_device = $this->deviceSummary($device);
        $ticket->customer_latitude = $customer->latitude;
        $ticket->customer_longitude = $customer->longitude;
    }

    /**
     * Identitas perangkat di tiket = SERIAL NUMBER (keputusan produk
     * 2026-08-13). Teknisi lapangan mencocokkan alat dengan SN, bukan dengan
     * merek/tipe — "ZTE F609" ada di ratusan rumah, SN cuma satu.
     *
     * KONSEKUENSI YANG DISADARI: SN termasuk field sensitif yang di modul
     * Pelanggan dikunci `customers.detail.devices.view_sensitive`, sedangkan
     * nilai ini dibekukan ke `tickets.customer_device` dan terbaca oleh SEMUA
     * yang boleh membuka tiket (helpdesk/NOC/FOP). Jadi gate itu memang tidak
     * berlaku di Ticketing. Jangan "perbaiki" dengan diam-diam mengembalikan
     * brand/model — kalau kebijakan berubah, kembalikan utuh berikut gate-nya.
     */
    private function deviceSummary(?CustomerDevice $device): ?string
    {
        return $device?->serial_number ?: null;
    }

    /**
     * Bikin FopTask kembar dari tiket. Sengaja gak lewat FopTaskController::store()
     * — controller itu mewajibkan minimal 1 teknisi dan langsung bikin Task
     * eksekusi, sedangkan tiket dari perusahaan masuk sebagai antrean mentah
     * yang penugasannya jadi keputusan FOP (kecuali FOP sendiri yang submit
     * sambil langsung assign — lihat assignTechnicians()).
     */
    private function syncToFopTask(Ticket $ticket, ?Customer $customer, User $actor, ?string $taskDate = null): FopTask
    {
        $fopTask = new FopTask;
        $fopTask->task_number = app(NumberSequenceService::class)->fopTaskNumber();
        $fopTask->task_date = $taskDate ?? now();
        $fopTask->category = $ticket->type;
        // Format "{CID}_{Nama}" (mis. "C1X4ARQ000631_Masudah Yuni Fitri") —
        // konsisten sama identitas pelanggan yang dipakai di seluruh sistem
        // (CID/REQ ID, lihat docs/master/pop/business-logic.md), bukan label
        // tipe tiket generik kayak "Maintenance: ...".
        //
        // Tiket BATCH (kategori is_batch, mis. ODP LOS) gak punya customer —
        // cuma Parent-nya yang sampai sini (child tetap di
        // ticket_batch_members, gak ikut ke FopTask sama sekali, lihat
        // CLAUDE.md § Sinkronisasi Ticket ↔ FopTask ↔ Task). `tugas` numpang
        // label bebas yang udah di-snapshot ke `customer_name`, village_id/
        // customer_id dibiarkan null (nullable di skema fop_tasks).
        $fopTask->tugas = $customer
            ? $customer->display_id.'_'.$customer->full_name
            : $ticket->customer_name;
        $fopTask->village_id = $customer?->village_id;
        $fopTask->pop_id = $customer?->pop_id ?? $ticket->pop_id;
        // O-REQ/INFR di FOP cuma terima Region (FopTaskController::
        // store()/update()) — tiket boleh POP, jadi dinaikkan ke Region
        // induknya di sini; kalau dibiarkan, Edit task di FOP gagal validasi
        // pop_id. Tiket sendiri tetap menyimpan Region aslinya. Tiket Pusat gak
        // punya Region di atasnya: tetap Pusat, FOP pilih Region saat Edit.
        if (FopTaskInfrastructureScopeService::supportsCategory($ticket->type)) {
            $fopTask->pop_id = Pop::resolveCabangId($fopTask->pop_id);
        }
        $fopTask->customer_id = $customer?->id;
        $fopTask->issue = mb_substr($ticket->detail_keluhan, 0, 255);
        $fopTask->notes = $this->composeFopNotes($ticket, $actor);
        $fopTask->status = TaskStatus::DRAFT;
        $fopTask->priority = $ticket->priority;
        $fopTask->client_request_date = $ticket->client_request_date;
        // Warisi SLA yang udah disnapshot di titik tiket lahir (TicketService::
        // create()) — BUKAN biarin FopTask::booted() hitung ulang dari paket.
        // Clock-nya satu, gak reset di titik handoff Ticketing → FOP. Fallback
        // ke logic lama cuma buat tiket peninggalan sebelum kolom ini ada
        // (sla_hours null). Tiket batch gak punya paket buat diacu (customer
        // null) — fallback langsung ke default tipe.
        $fopTask->handling_sla_hours = $ticket->sla_hours
            ?? ($customer?->internetPackage?->getHandlingSla($ticket->type) ?? $ticket->type->defaultHandlingSlaHours());
        $fopTask->save();

        if (class_exists(AuditLog::class)) {
            AuditLog::log($fopTask, 'create', null, $fopTask->fresh()->toArray());
        }

        return $fopTask;
    }

    /**
     * Jejak asal-usul di FopTask — biar FOP yang cuma lihat /fop-tasks tetap
     * tahu tiket ini datang dari siapa tanpa harus buka modul Ticketing.
     *
     * SENGAJA cuma pointer pendek, BUKAN nyalin ulang catatan_teknis ke sini —
     * catatan teknis udah punya rumah sendiri yang bersih di `ticket->catatan_teknis`
     * (ditampilkan proper di halaman Detail Task, lihat history_detail.blade.php).
     * Nyalin ke sini bikin dua sumber kebenaran yang gampang menyimpang begitu
     * salah satunya diedit belakangan, dan bikin kolom `notes` jadi blob teks
     * campur aduk (metadata + isi), bukan catatan yang proper.
     */
    private function composeFopNotes(Ticket $ticket, User $actor): string
    {
        return "Ticket {$ticket->ticket_number} — dikirim oleh {$actor->name}.";
    }

    private function storeAttachment(Ticket $ticket, UploadedFile $file, User $actor): void
    {
        // Disk 'local' (privat), bukan 'public' — lampiran bisa memuat data
        // pelanggan, jadi aksesnya harus lewat TicketController::download()
        // yang ngecek permission + scope Region, bukan URL tebakan.
        $path = $file->store("tickets/{$ticket->id}", 'local');

        $ticket->attachments()->create([
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => $actor->id,
        ]);
    }

    /**
     * Tiket "terbuka" buat keperluan dedup (§1.2 dokumen di atas) —
     * approksimasi `Ticket::holderRoles()`: selama `handler` BUKAN FOP,
     * `status` kolom sendiri (TicketHandlingStatus) yang otoritatif. Begitu
     * `handler` FOP, kolom `status` sudah tidak dipakai lagi buat bucket
     * (lihat docblock `TicketHandlingStatus`) — jadi "terbuka" diturunkan
     * dari status FopTask-nya (bukan `selesai`/`dibatalkan`).
     */
    private function findOpenTicket(int $customerId): ?Ticket
    {
        return Ticket::query()
            ->where('customer_id', $customerId)
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->where('handler', '!=', TicketHandler::FOP->value)
                        ->where('status', TicketHandlingStatus::OPEN->value);
                })->orWhere(function ($q) {
                    $q->where('handler', TicketHandler::FOP->value)
                        ->whereHas('fopTask', fn ($f) => $f->whereNotIn('status', [
                            TaskStatus::SELESAI->value,
                            TaskStatus::DIBATALKAN->value,
                        ]));
                });
            })
            ->latest('id')
            ->first();
    }

    /**
     * Notif ke pembuat tiket asli (created_by), tapi cuma kalau BUKAN dia
     * sendiri yang barusan aksi — orang gak perlu dikasih tau soal aksinya
     * sendiri. Dipakai buat close/cancel/returnToHelpdesk, yang sifatnya
     * "kabar balik ke satu orang", beda dari escalateToNoc/escalateToFop
     * yang "antrean baru buat satu role" (lihat notifyRoleUsersInPop()).
     */
    private function notifyCreatorIfDifferentActor(Ticket $ticket, User $actor, string $title, string $message, NotificationType $type): void
    {
        $creator = $ticket->creator ?? User::find($ticket->created_by);

        if (! $creator || $creator->id === $actor->id) {
            return;
        }

        $creator->notify(new AppNotification(
            title: $title,
            message: $message,
            actionUrl: route('tickets.show', $ticket->id, false),
            type: $type
        ));
    }

    /**
     * Semua user berrole $roleCode yang punya akses ke Region $popId (lewat
     * EffectiveAccessService scope: all_pop, atau selected_pop/pop_tree yang
     * nyakup Region ini) — pola sama persis query "notify FOP users" di
     * TaskService::complete(), disalin bukan diekstrak jadi shared service
     * karena cuma dipakai internal 2 titik di kelas ini (lihat CLAUDE.md:
     * hindari abstraksi sebelum dibutuhkan).
     *
     * @return Collection<int, User>
     */
    private function usersWithRoleInPop(string $roleCode, int $popId): Collection
    {
        return User::whereHas('role', fn ($q) => $q->where('code', $roleCode))
            ->where(function ($query) use ($popId) {
                $query->whereHas('roleScopes', fn ($q) => $q->where('scope_type', ScopeType::ALL_POP->value))
                    ->orWhereHas('roleScopes', fn ($q) => $q->whereIn('scope_type', [ScopeType::SELECTED_POP->value, ScopeType::POP_TREE->value])
                        ->whereHas('targets', fn ($t) => $t->where('pop_id', $popId))
                    );
            })
            ->get();
    }

    /**
     * $push cuma dinyalakan pemanggil buat tiket prioritas HIGH/URGENT
     * (ADHOC-288 Tahap 6, event disetujui #1 "Tiket Gangguan Prioritas
     * High/Critical") — tiket LOW/MEDIUM tetap in-app saja, gak push.
     *
     * $pushTitle/$pushMessage OPSIONAL dan terpisah dari $title/$message —
     * push device cuma keliatan title+1 baris di lockscreen (beda dari
     * dropdown in-app yang punya actionUrl buat konteks), jadi butuh copy
     * lebih "to the point, langsung ngerti, langsung tahu harus ngapain"
     * tanpa klaim urgensi ke tiket LOW/MEDIUM yang justru gak pernah lewat
     * jalur ini (2026-11-09, copywriting review). Default ke $title/$message
     * kalau caller gak kirim — jangan sampai push kosong.
     */
    private function notifyRoleUsersInPop(string $roleCode, int $popId, string $title, string $message, string $actionUrl, bool $push = false, ?string $pushTitle = null, ?string $pushMessage = null): void
    {
        foreach ($this->usersWithRoleInPop($roleCode, $popId) as $user) {
            $user->notify(new AppNotification(
                title: $title,
                message: $message,
                actionUrl: $actionUrl,
                type: NotificationType::INFO
            ));

            if ($push) {
                $user->notify(new AppPushNotification($pushTitle ?? $title, $pushMessage ?? $message, $actionUrl));
            }
        }
    }
}
