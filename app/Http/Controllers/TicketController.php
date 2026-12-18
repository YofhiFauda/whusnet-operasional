<?php

namespace App\Http\Controllers;

use App\Enums\FopTaskPriority;
use App\Enums\TaskType;
use App\Enums\TicketHandler;
use App\Enums\TicketHandlingStatus;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\Pop;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketIssueCategory;
use App\Models\User;
use App\Services\ClientRequestDateService;
use App\Services\FopTaskRecommendationService;
use App\Services\SimilarTicketService;
use App\Services\TicketService;
use App\Support\IndonesianDate;
use App\Support\LikeSearch;
use App\Support\PhoneSearch;
use App\Support\UploadLimit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ticketing — tiket internal PERUSAHAAN (helpdesk/NOC/sales/admin/dll),
 * berbeda dari FopTask yang internal FOP. Tiket lahir di tangan Helpdesk —
 * FopTask BARU kebentuk kalau eksplisit dieskalasi ke FOP (lihat
 * TicketService::escalateToFop()), atau kalau FOP sendiri yang submit
 * langsung dari halaman Task FOP (lihat TicketService::create()).
 */
class TicketController extends Controller
{
    public function __construct(private readonly TicketService $ticketService) {}

    /**
     * Pilihan "jumlah per muat" Worksheet Helpdesk (panel Filter) — default
     * 10. Dimuat PER TAB, bukan digabung: dulu 30 tiket aktif terbaru semua
     * tab sekaligus, jadi tab yang ramai menenggelamkan tab lain dan tiket
     * ke-31 dst gak bisa dibuka sama sekali.
     */
    public const WORKSHEET_PAGE_SIZES = [10, 25, 50, 100];

    private const WORKSHEET_DEFAULT_PAGE_SIZE = 10;

    /**
     * Batas atas satu permintaan. Refresh realtime memuat ulang SEBANYAK yang
     * sudah dibuka user di tiap tab (bisa > 100 setelah beberapa kali
     * Selengkapnya), jadi batasnya di atas pilihan terbesar.
     */
    private const WORKSHEET_MAX_LIMIT = 500;

    private const WORKSHEET_TABS = ['helpdesk', 'noc', 'fop', 'selesai'];

    /**
     * Halaman form ticket baru — "Worksheet Helpdesk", pengganti pencatatan
     * manual Excel (docs/plan/RANCANGAN_WORKSHEET_TICKETING.MD). Dropdown
     * kategori dari Master Issue + panel kanan "List Task Ticketing" diisi
     * data awal server-side, auto-refresh lewat broadcast Reverb
     * (App\Events\TicketQueueUpdated, lihat worksheetJson()).
     */
    public function create(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('tickets.create'), 403);

        $issueCategories = TicketIssueCategory::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'default_priority', 'sla_source', 'is_batch'])
            ->map(fn (TicketIssueCategory $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'default_priority' => $c->default_priority->value,
                'sla_source' => $c->sla_source,
                'is_batch' => $c->is_batch,
            ])
            ->values()
            ->all();

        $allowedPops = Pop::forUser(auth()->user())
            ->where(function ($q) {
                $q->where('status', 'active')->orWhereNull('status');
            })
            ->with('parent:id,name,type,code,pop_code')
            ->orderByRaw("CASE WHEN type = 'pusat' THEN 1 WHEN type = 'cabang' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'pop_code', 'type', 'parent_id', 'status'])
            ->map(fn (Pop $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code ?? $p->pop_code,
                'type' => $p->type ?? 'cabang',
                'type_label' => match ($p->type) {
                    'pusat' => 'Pusat',
                    'cabang' => 'Region',
                    'mini_pop' => 'POP',
                    default => ucfirst(str_replace('_', ' ', (string) $p->type)),
                },
                'parent_id' => $p->parent_id,
                'parent_name' => $p->parent?->name,
                'parent_code' => $p->parent?->code ?? $p->parent?->pop_code,
            ])
            ->values();

        return view('tickets.create', [
            'typeOptions' => TaskType::ticketOptions(),
            'priorityOptions' => FopTaskPriority::cases(),
            'issueCategories' => $issueCategories,
            ...$this->worksheetInitialPayload(),
            'canViewSelesai' => auth()->user()->hasPermission('tickets.selesai.view'),
            'worksheetPageSizes' => self::WORKSHEET_PAGE_SIZES,
            'allowedPopIds' => $allowedPops->pluck('id'),
            // Selector Region manual hirarki — mendukung Pusat, Region, & POP
            'allowedPops' => $allowedPops,
            'prefillCustomer' => $this->resolvePrefillCustomer($request),
        ]);
    }

    /**
     * Prefill pelanggan dari scan QR (QrTicketController — Fungsi B,
     * docs/plan/qr-code/rancangan-qr-pelanggan-final.md §6.2). MURNI
     * kenyamanan pengisian form: pakai `customerPayload()` yang SAMA dengan
     * hasil lookup-customer biasa, supaya `selected` Alpine dapat bentuk
     * objek yang identik dan seluruh logic yang sudah ada (cek duplikat,
     * dst) langsung jalan tanpa modifikasi. `applyUserScope()` di sini
     * menutup jalur staf menebak `customer_id` pelanggan luar Region-nya lewat
     * query string — QrTicketController sudah memvalidasi scope juga
     * (defense in depth, sama seperti §6.2 dua lapis auth).
     */
    private function resolvePrefillCustomer(Request $request): ?array
    {
        $customerId = $request->query('customer_id');

        if (! $customerId) {
            return null;
        }

        $customer = Customer::query()
            ->applyUserScope()
            ->with(['pop:id,name', 'village:id,name', 'district:id,name', 'internetPackage', 'customerDevice'])
            ->find($customerId);

        return $customer ? $this->customerPayload($customer) : null;
    }

    /**
     * Endpoint data panel worksheet. Dua mode:
     *
     * - **Snapshot** (tanpa `tab`): halaman pertama SEMUA tab — dipanggil
     *   broadcast TicketQueueUpdated (Gap #3) & tiap filter berubah.
     *   `limits[tab]` = berapa yang dimuat per tab (refresh realtime minta
     *   sebanyak yang sudah dibuka user, biar hasil Selengkapnya gak hilang).
     *   Bentuk `tasks`/`done` sama persis dengan initialTasks/initialDoneTasks.
     * - **Selengkapnya** (`tab` + `offset` + `limit`): halaman berikutnya
     *   satu tab, dengan filter yang sama.
     *
     * Filter (semua di server, bukan di browser — browser cuma pegang yang
     * sudah dimuat): `from`/`to` (Y-m-d; `from` saja = satu tanggal; tab
     * aktif = tanggal DIBUAT, tab Selesai = tanggal SELESAI), `priority`,
     * `q` (cari).
     */
    public function worksheetJson(Request $request): JsonResponse
    {
        abort_unless(auth()->user()->hasPermission('tickets.create'), 403);

        $validated = $request->validate([
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'priority' => ['nullable', Rule::enum(FopTaskPriority::class)],
            'q' => ['nullable', 'string', 'max:100'],
            'tab' => ['nullable', Rule::in(self::WORKSHEET_TABS)],
            'offset' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::WORKSHEET_MAX_LIMIT],
            'limits' => ['nullable', 'array'],
            'limits.*' => ['integer', 'min:1', 'max:'.self::WORKSHEET_MAX_LIMIT],
        ]);

        $filters = [
            'range' => ! empty($validated['from'])
                ? [Carbon::parse($validated['from']), Carbon::parse($validated['to'] ?? $validated['from'])]
                : null,
            'priority' => $validated['priority'] ?? null,
            'q' => LikeSearch::sanitize((string) ($validated['q'] ?? '')),
        ];

        if (! empty($validated['tab'])) {
            [$items, $hasMore] = $this->worksheetTabPage(
                $validated['tab'],
                $filters,
                (int) ($validated['offset'] ?? 0),
                (int) ($validated['limit'] ?? self::WORKSHEET_DEFAULT_PAGE_SIZE),
            );

            return response()->json(['items' => $items, 'has_more' => $hasMore]);
        }

        return response()->json($this->worksheetSnapshot($filters, $validated['limits'] ?? []));
    }

    /**
     * Data awal halaman worksheet (tanpa filter, halaman pertama tiap tab).
     *
     * @return array{initialTasks: array, initialDoneTasks: array, initialHasMore: array<string, bool>}
     */
    private function worksheetInitialPayload(): array
    {
        $snapshot = $this->worksheetSnapshot(['range' => null, 'priority' => null, 'q' => ''], []);

        return [
            'initialTasks' => $snapshot['tasks'],
            'initialDoneTasks' => $snapshot['done'],
            'initialHasMore' => $snapshot['has_more'],
        ];
    }

    /**
     * Halaman pertama semua tab. `tasks` = gabungan tab aktif (Ticket/NOC/
     * FOP, dibedakan `handler` di browser), `done` = tab Selesai.
     *
     * @param  array{range: array{0: Carbon, 1: Carbon}|null, priority: ?string, q: string}  $filters
     * @param  array<string, int>  $limits
     * @return array{tasks: array, done: array, has_more: array<string, bool>}
     */
    private function worksheetSnapshot(array $filters, array $limits): array
    {
        $tasks = [];
        $done = [];
        $hasMore = [];

        foreach (self::WORKSHEET_TABS as $tab) {
            [$items, $hasMore[$tab]] = $this->worksheetTabPage(
                $tab,
                $filters,
                0,
                (int) ($limits[$tab] ?? self::WORKSHEET_DEFAULT_PAGE_SIZE),
            );

            if ($tab === 'selesai') {
                $done = $items;
            } else {
                array_push($tasks, ...$items);
            }
        }

        return ['tasks' => $tasks, 'done' => $done, 'has_more' => $hasMore];
    }

    /**
     * Satu halaman satu tab. `limit + 1` diambil supaya tahu masih ada
     * lanjutannya tanpa query count terpisah.
     *
     * @param  array{range: array{0: Carbon, 1: Carbon}|null, priority: ?string, q: string}  $filters
     * @return array{0: array<int, array<string, mixed>>, 1: bool}
     */
    private function worksheetTabPage(string $tab, array $filters, int $offset, int $limit): array
    {
        $query = $this->worksheetTabQuery($tab, $filters);

        if (! $query) {
            return [[], false];
        }

        $rows = $query->with(self::worksheetCardRelations())
            ->offset($offset)
            ->limit($limit + 1)
            ->get();

        return [
            $rows->take($limit)->map(fn (Ticket $ticket) => $this->worksheetCardPayload($ticket))->values()->all(),
            $rows->count() > $limit,
        ];
    }

    /**
     * Query satu tab worksheet, sudah termasuk filter & urutan.
     *
     * - Ticket/NOC/FOP: tiket aktif (`activeForWorksheet()`) per `handler`,
     *   filter Tanggal = tanggal DIBUAT, terbaru dulu.
     * - Selesai: `selesaiBetween()` (default hari ini), digerbangi permission
     *   Halaman Selesai (`tickets.selesai.view`) supaya tab ini gak jadi
     *   pintu belakang bagi role yang di Role Matrix tidak diberi halaman itu.
     *
     * `id` ikut diurutkan supaya offset stabil buat tiket yang dibuat di
     * detik yang sama.
     *
     * @param  array{range: array{0: Carbon, 1: Carbon}|null, priority: ?string, q: string}  $filters
     */
    private function worksheetTabQuery(string $tab, array $filters): ?Builder
    {
        $range = $filters['range'];

        if ($tab === 'selesai') {
            if (! auth()->user()->hasPermission('tickets.selesai.view')) {
                return null;
            }

            [$from, $to] = $range ?? [now(), now()];
            $query = Ticket::query()->applyUserScope()->selesaiBetween($from, $to)
                ->orderByDesc('updated_at');
        } else {
            $query = Ticket::query()->applyUserScope()->activeForWorksheet()
                ->where('handler', $tab)
                ->when($range, fn (Builder $q) => $q->whereBetween('created_at', [
                    $range[0]->copy()->startOfDay(),
                    $range[1]->copy()->endOfDay(),
                ]))
                ->orderByDesc('created_at');
        }

        return $query
            ->when($filters['priority'], fn (Builder $q, string $priority) => $q->where('priority', $priority))
            ->when($filters['q'] !== '', fn (Builder $q) => $this->applyWorksheetSearch($q, $filters['q']))
            ->orderByDesc('id');
    }

    /**
     * Cari tiket worksheet — kolom yang sama dengan yang tampil di kartu
     * (nomor, keluhan, nama/CID pelanggan, snapshot kontak & lokasi, Region,
     * kategori), supaya hasil server sama dengan yang dulu disaring browser.
     */
    private function applyWorksheetSearch(Builder $query, string $search): void
    {
        $like = "%{$search}%";

        $query->where(function (Builder $q) use ($like) {
            $q->where('ticket_number', 'like', $like)
                ->orWhere('detail_keluhan', 'like', $like)
                ->orWhere('customer_name', 'like', $like)
                ->orWhere('customer_phone', 'like', $like)
                ->orWhere('reporter_phone', 'like', $like)
                ->orWhere('customer_address', 'like', $like)
                ->orWhere('customer_odp', 'like', $like)
                ->orWhereHas('customer', fn (Builder $c) => $c->where('full_name', 'like', $like)
                    ->orWhere('cid', 'like', $like)
                    ->orWhere('customer_code', 'like', $like))
                ->orWhereHas('pop', fn (Builder $p) => $p->where('name', 'like', $like))
                ->orWhereHas('issueCategory', fn (Builder $c) => $c->where('name', 'like', $like));
        });
    }

    /**
     * Eager load kartu worksheet — dipakai antrean aktif & tab Selesai,
     * dua-duanya dirender worksheetCardPayload() yang sama.
     *
     * @return array<int, string>
     */
    private static function worksheetCardRelations(): array
    {
        return [
            // primary_phone/address/odp_code ikut di-select karena kartu &
            // tabel worksheet nampilin kontak + lokasi; tanpa itu nilainya
            // null dan diam-diam jatuh ke snapshot tiket.
            'customer:id,full_name,cid,customer_code,pop_id,status,distribution_id,primary_phone,address,odp_code',
            'customer.pop:id,name,cid_prefix',
            // 'pop' (bukan cuma 'customer.pop') — tiket batch gak punya
            // customer, Region-nya dipilih manual langsung di kolom pop_id.
            'pop:id,name',
            'issueCategory:id,name,is_batch,badge_color',
            'fopTask:id,task_number,status',
            'creator:id,name',
            'histories.actor:id,name',
            'batchMembers.customer.internetPackage',
            'batchMembers.customer.village',
            'batchMembers.addedBy',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function worksheetCardPayload(Ticket $ticket): array
    {
        $customer = $ticket->customer;

        return [
            'id' => $ticket->id,
            'code' => $ticket->ticket_number,
            'priority' => $ticket->priority->value,
            'title' => $ticket->issueCategory?->name ?? Str::limit($ticket->detail_keluhan, 60),
            'desc' => $ticket->detail_keluhan,
            'time' => $ticket->created_at->diffForHumans(),
            // `time` = relatif ("2 menit lalu"), `time_at` = jam absolut. Tabel
            // worksheet nampilin dua-duanya sebaris — relatif buat rasa urgensi,
            // absolut buat dicocokin sama log/chat pelanggan.
            'time_at' => $ticket->created_at->format('H:i:s'),
            'cid' => $customer?->display_id ?: ($customer?->cid ?: $customer?->customer_code) ?: '—',
            'customer_name' => $customer?->full_name ?? $ticket->customer_name ?? '—',
            // No. HP Pelapor (revisi Worksheet Helpdesk poin 3) — diisi staf
            // → itu yang tampil; kosong → fallback HP pelanggan (Ticket::contactPhone()).
            'customer_phone' => $ticket->contactPhone() ?? '—',
            // Kolom "Lokasi / Region / ODP" di tabel worksheet. Snapshot tiket
            // didahulukan (customer_odp/customer_address) — itu kondisi saat
            // tiket dibuat; data pelanggan bisa udah berubah sejak itu.
            'pop' => $ticket->pop?->name ?: ($customer?->pop?->name ?: '—'),
            'odp' => $ticket->customer_odp ?: ($customer?->odp_code ?: '—'),
            'address' => $ticket->customer_address ?: ($customer?->address ?: '—'),
            'issue_category' => $ticket->issueCategory?->name,
            // Warna badge dari color picker Master Issue. Null = worksheet
            // fallback ke tebakan kata kunci (issueBadgeClass()) — kategori
            // yang belum diberi warna tetap tampil seperti dulu.
            'issue_category_color' => $ticket->issueCategory?->badge_color,
            'issue_category_text_color' => $ticket->issueCategory?->badgeTextColor(),
            // Batch (revisi poin 4) — Parent/Child di List Task. `is_batch`
            // gerbang tombol "Tambah" + expand/collapse; `batch_members`
            // render baris child (CID/Nama/HP), lihat Ticket::batchMembers().
            // `batch_members_store_url` dirender SERVER-SIDE (route()) — klien
            // TIDAK boleh merakit path `/api/tickets/${id}/batch-members`
            // sendiri (lihat CLAUDE.md § Konvensi Kode, ADHOC-20).
            'is_batch' => $ticket->isBatch(),
            'batch_members_store_url' => route('tickets.batch-members.store', $ticket),
            'batch_members' => ($ticket->relationLoaded('batchMembers') || $ticket->batchMembers) ? $ticket->batchMembers->map(fn ($m) => [
                'id' => $m->id,
                'cid' => $m->cid ?: ($m->relationLoaded('customer') ? ($m->customer?->display_id ?: ($m->customer?->cid ?: ($m->customer?->customer_code ?: '—'))) : '—'),
                'customer_name' => $m->customer_name ?: ($m->relationLoaded('customer') ? ($m->customer?->full_name ?? '—') : '—'),
                'phone' => $m->phone ?: ($m->relationLoaded('customer') ? ($m->customer?->primary_phone ?? '—') : '—'),
                'package' => $m->relationLoaded('customer') && $m->customer?->relationLoaded('internetPackage') ? ($m->customer?->internetPackage?->name ?? '—') : '—',
                'address' => $m->relationLoaded('customer') ? ($m->customer?->address ?? ($m->customer?->relationLoaded('village') ? ($m->customer?->village?->name ?? '—') : '—')) : '—',
                'added_by' => $m->relationLoaded('addedBy') ? ($m->addedBy?->name ?? 'Sistem') : 'Sistem',
            ])->values()->all() : [],
            'status_label' => $ticket->statusLabel(),
            // Target SLA — worksheet cuma butuh label statis (precomputed,
            // ngikut refresh halaman/broadcast), bukan countdown live per
            // detik kayak <x-countdown-timer> di halaman Detail Tiket. Lihat
            // docs/plan/analisa-target-sla-ticketing.md.
            'sla_label' => $ticket->slaBadgeLabel(),
            'sla_badge_class' => $ticket->slaBadgeLabel() ? $ticket->slaBadgeClasses() : null,
            'bucket' => $ticket->bucket()->value,
            'handler' => $ticket->handler->value,
            'actions' => $ticket->actionFlagsFor(auth()->user()),
            // Atribusi "siapa ngapain" — Ticket::closedBy()/escalatedToNocBy()/
            // escalatedToFopBy() (dari ticket_histories, tanpa query baru,
            // relasi 'histories.actor' udah eager-loaded pemanggil).
            'created_by' => $ticket->creator?->name,
            'closed_by' => $ticket->closedBy()?->name,
            'escalated_noc_by' => $ticket->escalatedToNocBy()?->name,
            'escalated_fop_by' => $ticket->escalatedToFopBy()?->name,
            'returned_to_helpdesk_by' => $ticket->returnedToHelpdeskBy()?->name,
        ];
    }

    /**
     * Detail tiket buat **drawer kanan** di Worksheet Helpdesk & Worksheet NOC —
     * dua halaman kerja itu gak boleh melempar user ke halaman baru cuma buat
     * baca detail (navigasi penuh disisakan buat halaman arsip: Ticket Selesai,
     * Ticket Dibatalkan, History Ticketing).
     *
     * SENGAJA endpoint sendiri, BUKAN memperbesar worksheetCardPayload(): payload
     * kartu dimuat 30 baris sekaligus tiap load halaman, sedangkan riwayat +
     * lampiran cuma dibutuhin buat SATU tiket yang lagi dibuka.
     *
     * Gerbangnya sama dengan show(): `tickets.view` + Region scope.
     */
    public function detailJson(Ticket $ticket): JsonResponse
    {
        abort_unless(auth()->user()->hasPermission('tickets.view'), 403);
        $this->authorizeTicketScope($ticket);

        $ticket->load([
            'customer.pop',
            'customer.customerDevice',
            'creator',
            'pop',
            'issueCategory',
            'fopTask.technicians',
            'fopTask.statusHistories.changedByUser',
            'attachments.uploader',
            'histories.actor',
            'batchMembers.customer.internetPackage',
            'batchMembers.customer.pop',
            'batchMembers.addedBy',
        ]);

        $customer = $ticket->customer;

        return response()->json([
            'id' => $ticket->id,
            'code' => $ticket->ticket_number,
            'type' => $ticket->type->value,
            'type_label' => $ticket->type->value.' — '.$ticket->type->label(),
            'priority' => $ticket->priority?->value,
            // Target ubah prioritas dirender server (CLAUDE.md § Konvensi Kode,
            // PostTargetRenderedServerSideTest) — drawer tidak merakit path-nya.
            'priority_url' => route('tickets.priority', $ticket),
            'status_label' => $ticket->statusLabel(),
            'status_badge' => $ticket->statusBadgeClasses(),
            'handler_label' => $ticket->handler->label(),
            'created_by' => $ticket->creator?->name,
            'created_at' => IndonesianDate::dateTime($ticket->created_at),
            'resolved_at' => $ticket->resolved_at ? IndonesianDate::dateTime($ticket->resolved_at) : null,
            'solving_time' => $ticket->solvingTimeLabel(),
            // Target SLA (docs/plan/analisa-target-sla-ticketing.md) — drawer
            // detail worksheet cuma butuh angka mentah, live-ticking-nya
            // ditangani JS drawer sendiri (bukan <x-countdown-timer>, itu
            // Blade component gak bisa ditembak dari JSON fetch).
            'sla_deadline_at' => $ticket->slaDeadline()?->toIso8601String(),
            'sla_total_seconds' => $ticket->slaTotalSeconds(),
            'sla_label' => $ticket->slaBadgeLabel(),
            'sla_badge_class' => $ticket->slaBadgeLabel() ? $ticket->slaBadgeClasses() : null,
            'sla_is_live' => ! $ticket->resolved_at && $ticket->handler !== TicketHandler::FOP,
            'fop_task_number' => $ticket->fopTask?->task_number,
            // Tiket "Terputus" — pernah dieskalasi ke FOP tapi FopTask-nya udah
            // dihapus (fop_task_id nullOnDelete). WAJIB flag sendiri: begitu
            // relasinya hilang, `fop_task` DAN `fop_task_number` dua-duanya jadi
            // null, jadi drawer gak punya cara lain buat bedain "belum pernah ke
            // FOP" dari "task-nya udah gak ada".
            'fop_task_orphan' => $ticket->isOrphan(),
            'fop_task' => $ticket->fopTask ? [
                'id' => $ticket->fopTask->id,
                'number' => $ticket->fopTask->task_number,
                'can_view' => auth()->user()->hasPermission('fop_tasks.view'),
                'url' => route('fop-tasks.index'),
                'technicians' => $ticket->fopTask->technicians->pluck('name')->join(', '),
                'histories' => $ticket->fopTask->statusHistories->map(fn ($h) => [
                    'label' => $h->label(),
                    'changed_by' => $h->changedByUser?->name ?? 'Sistem',
                    'happened_at' => IndonesianDate::dateTime($h->changed_at),
                ])->all(),
            ] : null,
            'issue_category' => $ticket->issueCategory?->name,
            'is_batch' => $ticket->isBatch(),
            'batch_members_count' => $ticket->batchMembers->count(),
            'batch_members_store_url' => route('tickets.batch-members.store', $ticket),
            'batch_members' => $ticket->batchMembers->map(fn ($m) => [
                'id' => $m->id,
                'cid' => $m->cid ?: ($m->customer?->display_id ?: ($m->customer?->cid ?: '—')),
                'customer_name' => $m->customer_name ?: ($m->customer?->full_name ?? '—'),
                'phone' => $m->phone ?: ($m->customer?->primary_phone ?? '—'),
                'package' => $m->customer?->internetPackage?->name ?? '—',
                'address' => $m->customer?->address ?? '—',
                'added_by' => $m->addedBy?->name ?? 'Sistem',
                'created_at' => IndonesianDate::dateTime($m->created_at),
            ])->values()->all(),
            'customer' => [
                'name' => $customer?->full_name ?? $ticket->customer_name,
                'cid' => $customer?->display_id ?: ($customer?->cid ?: $customer?->customer_code),
                'phone' => $ticket->customer_phone ?: $customer?->primary_phone,
                'address' => $ticket->customer_address ?: $customer?->address,
                'village' => $ticket->customer_village,
                'package' => $ticket->customer_package,
                'device' => $ticket->customer_device,
                'odp' => $ticket->customer_odp,
                'pop' => $ticket->pop?->name ?: $customer?->pop?->name,
                'maps_url' => $ticket->customerMapsUrl(),
            ],
            'detail_keluhan' => $ticket->detail_keluhan,
            'catatan_teknis' => $ticket->catatan_teknis,
            'actions' => $ticket->actionFlagsFor(auth()->user()),
            'attachments' => $ticket->attachments->map(fn (TicketAttachment $attachment) => [
                'name' => $attachment->original_name,
                'size' => $attachment->humanSize(),
                'uploader' => $attachment->uploader?->name ?? 'Sistem',
                'is_image' => $attachment->isImage(),
                'url' => route('tickets.attachments.download', $attachment),
            ])->all(),
            'histories' => $ticket->histories->map(fn ($history) => [
                'label' => $history->action->label(),
                'badge' => $history->action->badgeClasses(),
                'actor' => $history->actor?->name ?? 'Sistem',
                'reason' => $history->reason,
                'happened_at' => IndonesianDate::dateTime($history->happened_at),
            ])->all(),
        ]);
    }

    /**
     * Partial status+handler buat live-refresh tanpa reload (dengar event
     * TicketQueueUpdated di tickets/show.blade.php). Query ulang dari DB
     * ($ticket->fresh()), BUKAN percaya payload event — event ini sengaja
     * gak bawa data tiket (lihat App\Events\TicketQueueUpdated), dan status
     * bisa sudah berubah lagi antara event terkirim & fetch ini jalan.
     */
    public function statusPanel(Ticket $ticket)
    {
        abort_unless(auth()->user()->hasPermission('tickets.view'), 403);
        $this->authorizeTicketScope($ticket);

        return view('tickets.partials._status-panel', ['ticket' => $ticket->fresh()]);
    }

    /**
     * Isi panel "Tiket serupa" — gerbang SAMA dengan show(): yang boleh buka
     * Detail tiket ini boleh lihat tiket serupanya (dari Region scope-nya sendiri).
     */
    public function similar(Ticket $ticket, SimilarTicketService $similarTickets)
    {
        abort_unless(auth()->user()->hasPermission('tickets.view'), 403);
        $this->authorizeTicketScope($ticket);

        return view('tickets.partials._similar-tickets', [
            'similarTickets' => $similarTickets->find($ticket, auth()->user()),
        ]);
    }

    public function show(Ticket $ticket)
    {
        abort_unless(auth()->user()->hasPermission('tickets.view'), 403);
        $this->authorizeTicketScope($ticket);

        $ticket->load([
            'customer.pop',
            'customer.village',
            'customer.district',
            'customer.city',
            'customer.internetPackage',
            'customer.customerDevice',
            'creator',
            'pop',
            'fopTask.technicians',
            'fopTask.statusHistories.changedByUser',
            'attachments.uploader',
            'histories.actor',
            'issueCategory',
            'batchMembers.customer.internetPackage',
            'batchMembers.customer.pop',
            'batchMembers.customer.village',
            'batchMembers.addedBy',
        ]);

        $user = auth()->user();
        $isOpen = $ticket->status === TicketHandlingStatus::OPEN;

        return view('tickets.show', [
            'ticket' => $ticket,
            'requestDateHistory' => app(ClientRequestDateService::class)->history($ticket, $ticket->fopTask),
            'requestDateUrl' => $isOpen && $this->canChangeRequestDate($ticket, $user)
                ? route('tickets.client-request-date', $ticket)
                : null,
        ]);
    }

    public function store(Request $request)
    {
        // OR fop_tasks.create: dipanggil juga dari form /fop-tasks (lihat
        // $fromFopTasksPage di bawah) — FOP sengaja lepas tickets.create,
        // guard di sini wajib ikut OR yang sama kayak route-nya.
        abort_unless(
            auth()->user()->hasPermission('tickets.create') || auth()->user()->hasPermission('fop_tasks.create'),
            403
        );

        // Mode batch (revisi Worksheet Helpdesk poin 1-2/4) ditentukan dari
        // KATEGORI, bukan dari ada/tidaknya customer_id di request — dicek
        // MENTAH sebelum validate() karena required/nullable customer_id vs
        // pop_id/search_label saling silang tergantung ini. Aman dibaca
        // sebelum divalidasi: cuma dipakai buat region rule, exists check
        // formal tetap ada di rule issue_category_id di bawah.
        $rawCategoryId = $request->input('issue_category_id');
        $hasCategory = $rawCategoryId && $rawCategoryId !== 'lainnya';
        $categoryIsBatch = $hasCategory && TicketIssueCategory::whereKey($rawCategoryId)->value('is_batch');
        $isBatch = $categoryIsBatch || (! $request->filled('customer_id') && $request->filled('pop_id'));

        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(TaskType::ticketValues())],
            'customer_id' => [Rule::requiredIf(! $isBatch), 'nullable', 'exists:customers,id'],
            // Search Customer Data dipakai sebagai label bebas (mis. "ODP JTS
            // 13 LOS") kalau kategorinya batch & gak match pelanggan manapun.
            'search_label' => [Rule::requiredIf($isBatch), 'nullable', 'string', 'max:255'],
            // Region manual (revisi poin 2) — wajib diisi kalau customer_id gak
            // ada yang dijadiin acuan. Semua tipe boleh Pusat/Region/POP
            // (O-REQ/INFR juga — keputusan user 2026-12-08); penyesuaian ke
            // Region buat FopTask O-REQ/INFR ada di TicketService::syncToFopTask().
            'pop_id' => [Rule::requiredIf($isBatch), 'nullable', 'exists:pops,id'],
            // No. HP Pelapor (revisi poin 3) — opsional di kedua mode.
            'reporter_phone' => ['nullable', 'string', 'max:30'],
            // Nullable — dropdown boleh "Lainnya (isi manual)", detail_keluhan
            // tetap satu-satunya sumber klasifikasi buat kasus itu (rancangan
            // bagian C RANCANGAN_MASTER_ISSUE_TICKETING.md).
            'issue_category_id' => ['nullable', 'integer', 'exists:ticket_issue_categories,id'],
            'detail_keluhan' => ['required', 'string', 'max:2000'],
            'catatan_teknis' => ['nullable', 'string', 'max:2000'],
            'priority' => ['required', 'string', Rule::enum(FopTaskPriority::class)],
            'client_request_date' => ['nullable', 'date', 'after_or_equal:today'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', UploadLimit::rule(), 'mimes:jpg,jpeg,png,webp,pdf'],
            // Cuma dipakai jalur FOP submit langsung dari halaman Task FOP —
            // dicek permission-nya di bawah, BUKAN cuma divalidasi di sini.
            'task_date' => ['nullable', 'date'],
            'technicians' => ['nullable', 'array'],
            'technicians.*' => ['exists:users,id'],
            'origin' => ['nullable', 'string', 'in:fop_tasks'],
        ], [
            'type.in' => 'Tipe ticket hanya boleh MTN, C-REQ, O-REQ, atau INFR REQ.',            'attachments.max' => 'Maksimal 5 lampiran per ticket.',
            'attachments.*.max' => 'Ukuran tiap lampiran maksimal '.UploadLimit::label().'.',
            'attachments.*.mimes' => 'Lampiran harus berupa gambar (jpg/png/webp) atau PDF.',
        ]);

        // Submit langsung dari halaman Task FOP — satu-satunya jalur non-FOP-
        // origin di mana FopTask masih boleh kebentuk di titik create() ini
        // juga (lihat TicketService docblock). Origin cuma dihonor buat aktor
        // yang emang berwenang bikin Task FOP — gak ada insentif nyata buat
        // spoofing (cuma ngubah tujuan redirect, bukan buka akses baru), tapi
        // tetap dikunci permission yang sama biar konsisten satu aturan.
        $fromFopTasksPage = $request->input('origin') === 'fop_tasks'
            && auth()->user()->hasPermission('fop_tasks.create');

        // Penugasan teknisi langsung cuma dihonor buat aktor yang emang
        // berwenang bikin/assign Task FOP (fop_tasks.create). Kalau bukan —
        // helpdesk/sales/dll yang submit dari /tickets/new biasa, atau
        // request yang di-craft manual — dua field ini DIABAIKAN diam-diam,
        // bukan ditolak 422/403, biar submit ticket normal tetap jalan.
        $assignment = [];
        if (! empty($validated['technicians']) && auth()->user()->hasPermission('fop_tasks.create')) {
            $assignment = [
                'technicians' => $validated['technicians'],
                'task_date' => $validated['task_date'] ?? null,
            ];
        }

        $result = $this->ticketService->create(
            $validated,
            auth()->user(),
            $request->file('attachments', []),
            $assignment,
            $fromFopTasksPage
        );

        $ticket = $result['ticket'];

        // Worksheet Helpdesk (rancangan bagian D) submit via fetch() JSON —
        // stay-on-page, BUKAN PRG redirect. Fallback non-JS (mis. form FOP di
        // /fop-tasks yang submit native POST) tetap lewat jalur di bawah,
        // gak kena region ini sama sekali karena gak kirim Accept: application/json.
        if ($request->wantsJson()) {
            return response()->json([
                'ticket' => $this->worksheetCardPayload($ticket->fresh([
                    'customer.pop', 'pop', 'issueCategory', 'fopTask', 'creator', 'histories.actor', 'batchMembers',
                ])) + ['fop_task_number' => $ticket->fopTask?->task_number],
            ], 201);
        }

        if ($fromFopTasksPage) {
            $message = $ticket->fopTask->task_id
                ? "Ticket {$ticket->ticket_number} dibuat, Task FOP {$ticket->fopTask->task_number} langsung dijadwalkan."
                : "Ticket {$ticket->ticket_number} dibuat, masuk ke Ticket Masuk — assign teknisi belakangan.";

            $redirect = redirect()->route('fop-tasks.index')->with('success', $message);

            if (! empty($result['conflicts'])) {
                $redirect = $redirect->with('fop_team_conflicts', $result['conflicts']);
            }

            return $redirect;
        }

        return redirect()
            ->route('tickets.show', $ticket)
            ->with('success', "Ticket {$ticket->ticket_number} terkirim ke Helpdesk. Selesaikan sendiri atau kirim ke NOC/FOP dari halaman detail.");
    }

    /**
     * Helpdesk/NOC selesaikan tiket sendiri — Skenario A worksheet (Helpdesk),
     * juga dipakai NOC pas berhasil perbaiki tanpa lapangan.
     */
    public function close(Request $request, Ticket $ticket): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()->hasPermission('tickets.update'), 403);
        $this->authorizeTicketScope($ticket);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->ticketService->close($ticket, auth()->user(), $validated['reason'] ?? null);
        } catch (ValidationException $e) {
            return $this->respondToTicketActionError($request, $e);
        }

        $message = "Ticket {$ticket->ticket_number} berhasil diselesaikan.";

        if ($request->wantsJson()) {
            return response()->json([
                'message' => $message,
                'ticket' => $this->worksheetCardPayload($ticket->fresh(['customer.pop', 'pop', 'issueCategory', 'fopTask', 'creator', 'histories.actor', 'batchMembers.customer.internetPackage', 'batchMembers.customer.village', 'batchMembers.addedBy'])),
            ]);
        }

        return redirect()->route('tickets.show', $ticket)->with('success', $message);
    }

    /**
     * Ganti prioritas dari drawer Worksheet Helpdesk/NOC. Gerbang pemegang
     * tiket + pra-FOP dicek di TicketService::changePriority().
     */
    public function changePriority(Request $request, Ticket $ticket): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()->hasPermission('tickets.update'), 403);
        $this->authorizeTicketScope($ticket);

        $validated = $request->validate([
            'priority' => ['required', 'string', Rule::enum(FopTaskPriority::class)],
        ]);

        try {
            $ticket = $this->ticketService->changePriority($ticket, auth()->user(), FopTaskPriority::from($validated['priority']));
        } catch (ValidationException $e) {
            return $this->respondToTicketActionError($request, $e);
        }

        $message = "Prioritas ticket {$ticket->ticket_number} menjadi {$ticket->priority->value}.";

        if ($request->wantsJson()) {
            return response()->json(['message' => $message, 'priority' => $ticket->priority->value]);
        }

        return redirect()->route('tickets.show', $ticket)->with('success', $message);
    }

    /**
     * Helpdesk kirim ke NOC (Skenario B), atau Helpdesk/NOC kirim ke FOP
     * (Skenario C worksheet + skenario NOC gagal perbaiki).
     */
    /**
     * Pelanggan minta ganti tanggal kunjungan.
     */
    public function changeClientRequestDate(Request $request, Ticket $ticket, ClientRequestDateService $service): RedirectResponse
    {
        $this->authorizeTicketScope($ticket);
        abort_unless($this->canChangeRequestDate($ticket, $request->user()), 403);
        abort_unless($ticket->status === TicketHandlingStatus::OPEN, 422, 'Ticket sudah ditutup atau dibatalkan.');

        $validated = $request->validate([
            'client_request_date' => ['required', 'date', 'after_or_equal:today'],
            'client_request_reason' => ['required', 'string', 'max:500'],
        ], [
            'client_request_reason.required' => 'Alasan ganti tanggal wajib diisi.',
        ]);

        $service->change($ticket, $validated['client_request_date'], $validated['client_request_reason']);

        return redirect()->route('tickets.show', $ticket)->with('success', 'Tanggal permintaan pelanggan diperbarui.');
    }

    /**
     * Sebelum FOP: pemegang tiket. Sesudah FOP: yang boleh mengubah Task FOP —
     * Ticketing sudah tidak memegang tiketnya.
     */
    private function canChangeRequestDate(Ticket $ticket, User $user): bool
    {
        return $ticket->handler === TicketHandler::FOP
            ? $user->hasPermission('fop_tasks.update')
            : $user->hasPermission('tickets.update') && $ticket->canBeHandledBy($user);
    }

    public function escalate(Request $request, Ticket $ticket): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()->hasPermission('tickets.update'), 403);
        $this->authorizeTicketScope($ticket);

        $validated = $request->validate([
            'target' => ['required', 'string', Rule::in(['noc', 'fop'])],
            'reason' => ['nullable', 'string', 'max:1000'],
            // Rekomendasi teknisi NOC — cuma bermakna untuk target=fop. Izin
            // (`tickets.recommend`) & kelayakan teknisi dicek di
            // FopTaskRecommendationService::normalize(), bukan di sini.
            'recommended_technicians' => ['nullable', 'array'],
            'recommended_technicians.*' => ['integer', 'exists:users,id'],
            'recommended_task_date' => ['nullable', 'date'],
        ]);

        try {
            if ($validated['target'] === TicketHandler::FOP->value) {
                $fopTask = $this->ticketService->escalateToFop($ticket, auth()->user(), $validated['reason'] ?? null, [
                    'technician_ids' => $validated['recommended_technicians'] ?? [],
                    'task_date' => $validated['recommended_task_date'] ?? null,
                ]);
                $message = "Ticket {$ticket->ticket_number} dikirim ke FOP, Task FOP {$fopTask->task_number} dibuat.";
            } else {
                $this->ticketService->escalateToNoc($ticket, auth()->user(), $validated['reason'] ?? null);
                $message = "Ticket {$ticket->ticket_number} dikirim ke NOC.";
            }
        } catch (ValidationException $e) {
            return $this->respondToTicketActionError($request, $e);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => $message,
                'ticket' => $this->worksheetCardPayload($ticket->fresh(['customer.pop', 'pop', 'issueCategory', 'fopTask', 'creator', 'histories.actor', 'batchMembers.customer.internetPackage', 'batchMembers.customer.village', 'batchMembers.addedBy'])),
            ]);
        }

        return redirect()->route('tickets.show', $ticket)->with('success', $message);
    }

    /**
     * Daftar teknisi aktif + beban task-nya pada tanggal usulan — isi picker
     * rekomendasi di dialog Assign FOP (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md).
     */
    public function recommendationTechnicians(Request $request): JsonResponse
    {
        $validated = $request->validate(['date' => ['required', 'date']]);

        return response()->json([
            'date' => Carbon::parse($validated['date'])->toDateString(),
            'technicians' => app(FopTaskRecommendationService::class)->technicianWorkload($validated['date']),
        ]);
    }

    /**
     * NOC kembaliin tiket ke Helpdesk — Gap #7 (docs/plan/analisa-efektivitas-worksheet-ticketing.md),
     * jalur pemulihan kalau NOC salah pencet/salah terima tiket sebelumnya.
     */
    public function returnToHelpdesk(Request $request, Ticket $ticket): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()->hasPermission('tickets.update'), 403);
        $this->authorizeTicketScope($ticket);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->ticketService->returnToHelpdesk($ticket, auth()->user(), $validated['reason'] ?? null);
        } catch (ValidationException $e) {
            return $this->respondToTicketActionError($request, $e);
        }

        $message = "Ticket {$ticket->ticket_number} dikembalikan ke Helpdesk.";

        if ($request->wantsJson()) {
            return response()->json([
                'message' => $message,
                'ticket' => $this->worksheetCardPayload($ticket->fresh(['customer.pop', 'pop', 'issueCategory', 'fopTask', 'creator', 'histories.actor', 'batchMembers.customer.internetPackage', 'batchMembers.customer.village', 'batchMembers.addedBy'])),
            ]);
        }

        return redirect()->route('tickets.show', $ticket)->with('success', $message);
    }

    /**
     * Helpdesk/NOC batalkan tiket yang masih ditangani sendiri (belum pernah
     * ke FOP). Reason wajib diisi — beda dari close() yang opsional, karena
     * membatalkan keluhan pelanggan tanpa alasan riskan buat audit. Tiket
     * yang udah `handler=FOP` TETAP dibatalkan lewat modul FOP (/fop-tasks),
     * ditolak di sini oleh TicketService::assertTicketStillOpen().
     */
    public function cancel(Request $request, Ticket $ticket): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()->hasPermission('tickets.cancel'), 403);
        $this->authorizeTicketScope($ticket);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $this->ticketService->cancel($ticket, auth()->user(), $validated['reason']);
        } catch (ValidationException $e) {
            return $this->respondToTicketActionError($request, $e);
        }

        $message = "Ticket {$ticket->ticket_number} dibatalkan.";

        if ($request->wantsJson()) {
            return response()->json([
                'message' => $message,
                'ticket' => $this->worksheetCardPayload($ticket->fresh(['customer.pop', 'pop', 'issueCategory', 'fopTask', 'creator', 'histories.actor', 'batchMembers.customer.internetPackage', 'batchMembers.customer.village', 'batchMembers.addedBy'])),
            ]);
        }

        return redirect()->route('tickets.show', $ticket)->with('success', $message);
    }

    /**
     * Tambah satu pelanggan terdampak ke tiket batch — tombol "Tambah" di
     * List Task (revisi Worksheet Helpdesk poin 4). Modal AJAX, BUKAN pola
     * halaman create (override sadar — lihat catatan di
     * docs/ticketing/business-logic.md): validasi gagal balik JSON 422 yang
     * dibaca modal langsung, gak numpang back()->withErrors() yang bisa
     * nutup modal & nampilin List kosong tanpa pesan (ADHOC-20).
     */
    public function storeBatchMember(Request $request, Ticket $ticket): JsonResponse
    {
        abort_unless(auth()->user()->hasPermission('tickets.create'), 403);
        $this->authorizeTicketScope($ticket);

        $validated = $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            // Wajib kalau customer_id gak dipilih dari lookup (input manual).
            'customer_name' => [Rule::requiredIf(empty($request->input('customer_id'))), 'nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        try {
            $member = $this->ticketService->addBatchMember($ticket, $validated, auth()->user());
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        }

        return response()->json([
            'member' => [
                'id' => $member->id,
                'cid' => $member->cid ?: ($member->customer?->display_id ?: ($member->customer?->cid ?: ($member->customer?->customer_code ?: '—'))),
                'customer_name' => $member->customer_name ?: ($member->customer?->full_name ?? '—'),
                'phone' => $member->phone ?: ($member->customer?->primary_phone ?? '—'),
                'package' => $member->customer?->internetPackage?->name ?? '—',
                'address' => $member->customer?->address ?? ($member->customer?->village?->name ?? '—'),
                'added_by' => $member->addedBy?->name ?? 'Sistem',
            ],
        ], 201);
    }

    private function respondToTicketActionError(Request $request, ValidationException $e): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        }

        return back()->withErrors($e->errors());
    }

    public function download(TicketAttachment $attachment): StreamedResponse
    {
        abort_unless(auth()->user()->hasPermission('tickets.view'), 403);
        $this->authorizeTicketScope($attachment->ticket);

        abort_unless(Storage::disk('local')->exists($attachment->file_path), 404);

        return Storage::disk('local')->response($attachment->file_path, $attachment->original_name);
    }

    /**
     * Lookup CID — memuat data pelanggan buat panel read-only di form ticket.
     */
    public function lookupCustomer(Request $request): JsonResponse
    {
        abort_unless(auth()->user()->hasPermission('tickets.create'), 403);

        $q = trim((string) $request->query('q', ''));

        if ($q === '') {
            return response()->json([]);
        }

        $customers = Customer::query()
            ->applyUserScope()
            ->with(['pop:id,name', 'village:id,name', 'district:id,name', 'internetPackage', 'customerDevice'])
            ->where(function ($query) use ($q) {
                $query->where('full_name', 'like', "%{$q}%")
                    ->orWhere('cid', 'like', "%{$q}%")
                    ->orWhere('customer_code', 'like', "%{$q}%")
                    ->orWhere('primary_phone', 'like', "%{$q}%")
                    ->orWhere('alternative_phone', 'like', "%{$q}%")
                    // HP tersimpan tidak seragam (62…/0…/+62…) — cocokkan inti nomor.
                    ->when(PhoneSearch::core($q), fn ($phoneQuery, string $core) => $phoneQuery
                        ->orWhere('primary_phone', 'like', "%{$core}%")
                        ->orWhere('alternative_phone', 'like', "%{$core}%"));
            })
            ->limit(10)
            ->get();

        return response()->json($customers->map(fn (Customer $c) => $this->customerPayload($c)));
    }

    /**
     * Tiket open (bucket Masuk/Diproses) milik satu customer — server-side,
     * TANPA kena cap panel worksheet. Gap #5 (docs/plan/analisa-efektivitas-worksheet-ticketing.md)
     * — sebelumnya deteksi duplikat cuma nyisir array `tasks` Alpine yang
     * kena cap 30, jadi tiket lama yang udah kegeser dari cap gak kedeteksi.
     * activeForWorksheet() PERSIS sama cakupannya sama bucket Masuk+Diproses
     * gabungan (lihat Ticket::scopeActiveForWorksheet() docblock).
     */
    public function duplicates(Request $request): JsonResponse
    {
        abort_unless(auth()->user()->hasPermission('tickets.create'), 403);

        $customerId = $request->query('customer_id');

        if (! $customerId) {
            return response()->json([]);
        }

        $tickets = Ticket::query()
            ->applyUserScope()
            ->where('customer_id', $customerId)
            ->activeForWorksheet()
            ->with('fopTask:id,status')
            ->get()
            ->map(fn (Ticket $ticket) => [
                'id' => $ticket->id,
                'code' => $ticket->ticket_number,
                'bucket' => $ticket->bucket()->value,
            ])
            ->values();

        return response()->json($tickets);
    }

    /**
     * Bentuk payload pelanggan sesuai panel di form Ticketing.
     */
    private function customerPayload(Customer $c): array
    {
        $device = $c->customerDevice;

        return [
            'id' => $c->id,
            'cid' => $c->display_id ?: ($c->cid ?: $c->customer_code),
            'label' => sprintf(
                '%s — %s',
                $c->display_id ?: ($c->cid ?: $c->customer_code),
                strtoupper((string) $c->full_name)
            ),
            'nama' => $c->full_name,
            'alamat' => $c->address,
            'no_hp' => $c->primary_phone,
            'pop' => $c->pop?->name,
            // Badge hasil cari pakai Desa + Kecamatan, bukan Region: nama
            // pelanggan kembar (Mulyono ×5) hampir selalu satu Region, jadi
            // Region gak membantu membedakan — lokasi desanya yang membantu.
            'desa' => $c->village?->name,
            'kecamatan' => $c->district?->name,
            'odp' => $c->odp_code ?: $device?->odp,
            'paket' => $c->internetPackage?->name,
            'perangkat' => $this->deviceSummary($device),
            'koordinat' => ($c->latitude && $c->longitude)
                ? "{$c->latitude}, {$c->longitude}"
                : null,
            'maps_url' => ($c->latitude && $c->longitude)
                ? "https://www.google.com/maps/search/?api=1&query={$c->latitude},{$c->longitude}"
                : null,
        ];
    }

    /**
     * Panel pratinjau form tiket menampilkan perangkat sebagai SERIAL NUMBER —
     * harus sama persis dengan yang dibekukan TicketService::deviceSummary()
     * ke `tickets.customer_device`, kalau tidak preview dan tiket jadinya beda.
     * Rationale & konsekuensi permission-nya ditulis di service itu.
     */
    private function deviceSummary(?CustomerDevice $device): ?string
    {
        return $device?->serial_number ?: null;
    }

    private function authorizeTicketScope(Ticket $ticket): void
    {
        abort_unless(
            Ticket::query()->applyUserScope()->whereKey($ticket->id)->exists(),
            403
        );
    }
}
