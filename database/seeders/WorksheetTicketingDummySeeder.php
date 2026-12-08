<?php

namespace Database\Seeders;

use App\Enums\TaskStatus;
use App\Models\Customer;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketIssueCategory;
use App\Models\User;
use App\Services\TaskService;
use App\Services\TicketService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * DATA CONTOH — mengisi SEMUA tab Worksheet Helpdesk (Ticket, NOC, FOP,
 * Selesai) + Halaman Dibatalkan, termasuk tiket beberapa hari ke belakang
 * buat mencoba filter Tanggal. TIDAK dipanggil dari `DatabaseSeeder::run()`:
 *
 *   php artisan db:seed --class=WorksheetTicketingDummySeeder
 *
 * Semua tiket ditandai awalan `[DUMMY-WS]` di `detail_keluhan` supaya gampang
 * dikenali. Dijalankan ulang = NAMBAH data (tidak menghapus yang lama) —
 * menghapus tiket berarti menyentuh riwayat Ticket/FopTask/Task, sengaja
 * tidak diotomatiskan.
 *
 * Semua transisi lewat service ASLI (TicketService create/escalate/close/
 * cancel, TaskService start/complete) — bukan insert manual — supaya
 * riwayat, resolved_at, SLA, FopTask & Task konsisten dengan alur produksi.
 * Waktu lampau dibuat dengan Carbon::setTestNow(), WAJIB direset di finally.
 */
class WorksheetTicketingDummySeeder extends Seeder
{
    public const MARKER = '[DUMMY-WS]';

    private TicketService $tickets;

    private TaskService $tasks;

    private User $helpdesk;

    private User $noc;

    /** @var Collection<int, User> */
    private Collection $technicians;

    /** @var Collection<int, Customer> */
    private Collection $customers;

    private ?Pop $cabang;

    private ?TicketIssueCategory $batchCategory;

    private int $customerCursor = 0;

    /** @var array<string, int> */
    private array $made = [];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('WorksheetTicketingDummySeeder cuma data contoh — JANGAN dijalankan di production.');

            return;
        }

        $this->tickets = app(TicketService::class);
        $this->tasks = app(TaskService::class);

        if (! $this->loadPools()) {
            return;
        }

        // Semua momen dihitung dari jam ASLI saat seeder mulai — bukan dari
        // now() di tengah jalan, yang sudah ikut setTestNow() blok sebelumnya
        // (bug versi pertama: "hari ini" bergeser jadi 3 hari lalu).
        $realNow = Carbon::now();

        try {
            // ── 2 hari lalu & kemarin: buat coba filter Tanggal ──
            $this->at($realNow->copy()->subDays(2)->setTime(9, 15), function () {
                $this->open('MTN', 'Internet putus sejak pagi, lampu LOS merah', 'High');
                $this->toNoc('C-REQ', 'Minta pindah titik modem ke ruang depan', 'low');
            });
            $this->at($realNow->copy()->subDay()->setTime(10, 30), function () {
                $this->open('MTN', 'Koneksi lambat di jam malam', 'Medium');
                $this->closed('MTN', 'Wifi tidak muncul, sudah dibantu reset ONT', 'Medium', 'Restart ONT jarak jauh, normal');
                $this->toFop('MTN', 'Kabel drop putus kena pohon tumbang', 'Urgent');
            });

            // ── Hari ini ──
            $this->at($realNow->copy()->setTime(8, 0), function () {
                // Tab Ticket (masih di Helpdesk)
                $this->open('MTN', 'Internet mati total, modem sudah direstart', 'Urgent');
                $this->open('C-REQ', 'Minta ganti password wifi', 'low');
                $this->open('MTN', 'Sering putus-putus tiap 10 menit', 'High');
                $this->openNetwork('O-REQ', 'Router kantor cabang perlu dicek', 'Medium');
                $this->openNetwork('INFR REQ', 'Tiang ODP miring kena truk', 'High');
                $this->openBatch('ODP LOS, beberapa pelanggan sekitar terdampak');

                // Tab NOC
                $this->toNoc('MTN', 'Ping RTO ke gateway, perlu cek OLT', 'High');
                $this->toNoc('MTN', 'Redaman tinggi -28 dBm', 'Medium');
                $this->toNoc('C-REQ', 'Minta upgrade bandwidth sementara', 'low');

                // Tab FOP (diserahkan ke FOP, belum selesai)
                $this->toFop('MTN', 'Kabel FO putus di tiang depan rumah', 'Urgent');
                $this->toFop('C-REQ', 'Relokasi modem ke lantai 2', 'Medium');
                $this->toFopScheduled('MTN', 'Konektor rusak, perlu ganti patchcord', 'High');

                // Tab Selesai (selesai hari ini)
                $this->closed('MTN', 'Lupa bayar, internet terisolir — sudah dibuka', 'Medium', 'Pembayaran masuk, isolir dibuka');
                $this->closedByNoc('MTN', 'Lambat, ternyata channel wifi bentrok', 'low', 'Channel wifi dipindah, normal');
                $this->fopCompleted('MTN', 'Adaptor ONT mati, perlu ganti', 'High');
                $this->fopCompleted('C-REQ', 'Pasang kabel LAN tambahan', 'Medium');

                // Halaman Dibatalkan
                $this->cancelled('MTN', 'Laporan dobel, sudah ada tiket lain', 'low');
            });
        } finally {
            Carbon::setTestNow();
        }

        foreach ($this->made as $label => $count) {
            $this->command?->info(sprintf('%-28s %d', $label, $count));
        }
    }

    private function loadPools(): bool
    {
        $byRole = fn (string $code) => User::query()
            ->where('role_id', Role::where('code', $code)->value('id'))
            ->where('status', 'active');

        $this->helpdesk = $byRole('helpdesk')->first() ?? User::query()->orderBy('id')->firstOrFail();
        $this->noc = $byRole('noc')->first() ?? $this->helpdesk;
        // Teknisi yang sedang mengerjakan task lain gak bisa memulai task baru
        // (TaskService::start()) — tiket "Selesai (FOP)" bakal gagal dibuat.
        $busyIds = Task::query()
            ->where('status', TaskStatus::IN_PROGRESS->value)
            ->with('teamMembers:id,task_id,user_id')
            ->get()
            ->flatMap(fn (Task $t) => $t->teamMembers->pluck('user_id'))
            ->unique();
        $this->technicians = $byRole('teknisi')->whereNotIn('id', $busyIds)->limit(2)->get();

        $this->customers = Customer::query()
            ->whereNotNull('pop_id')
            ->where('status', 'active')
            ->inRandomOrder()
            ->limit(25)
            ->get();

        $this->cabang = Pop::query()->where('type', 'cabang')->orderBy('id')->first();
        $this->batchCategory = TicketIssueCategory::query()->where('is_batch', true)->where('is_active', true)->first();

        if ($this->customers->isEmpty() || ! $this->cabang) {
            $this->command?->error('Butuh minimal 1 pelanggan aktif ber-POP dan 1 POP Cabang.');

            return false;
        }

        $this->command?->info("Helpdesk: {$this->helpdesk->name} · NOC: {$this->noc->name} · Teknisi: ".$this->technicians->pluck('name')->implode(', '));

        return true;
    }

    private function at(Carbon $moment, callable $fn): void
    {
        Carbon::setTestNow($moment);
        $fn();
    }

    private function nextCustomer(): Customer
    {
        return $this->customers[$this->customerCursor++ % $this->customers->count()];
    }

    private function make(string $type, string $detail, string $priority, array $extra = [], array $assignment = [], bool $fopOrigin = false): ?Ticket
    {
        $data = array_merge([
            'type' => $type,
            'customer_id' => $this->nextCustomer()->id,
            'detail_keluhan' => self::MARKER.' '.$detail,
            'priority' => $priority,
        ], $extra);

        try {
            return $this->tickets->create($data, $this->helpdesk, [], $assignment, $fopOrigin)['ticket'];
        } catch (Throwable $e) {
            $this->command?->warn("Lewati \"{$detail}\": {$e->getMessage()}");

            return null;
        }
    }

    private function count(string $label): void
    {
        $this->made[$label] = ($this->made[$label] ?? 0) + 1;
    }

    private function open(string $type, string $detail, string $priority): void
    {
        if ($this->make($type, $detail, $priority)) {
            $this->count('Ticket (Helpdesk)');
        }
    }

    /** O-REQ/INFR tanpa pelanggan: label bebas + POP Cabang manual. */
    private function openNetwork(string $type, string $detail, string $priority): void
    {
        $ticket = $this->make($type, $detail, $priority, [
            'customer_id' => null,
            'search_label' => 'Lokasi jaringan '.$this->cabang->name,
            'pop_id' => $this->cabang->id,
        ]);

        if ($ticket) {
            $this->count('Ticket (Helpdesk)');
        }
    }

    private function openBatch(string $detail): void
    {
        if (! $this->batchCategory) {
            return;
        }

        $ticket = $this->make('MTN', $detail, 'High', [
            'customer_id' => null,
            'issue_category_id' => $this->batchCategory->id,
            'search_label' => 'ODP '.$this->cabang->name.' 07 LOS',
            'pop_id' => $this->cabang->id,
        ]);

        if (! $ticket) {
            return;
        }

        foreach ([$this->nextCustomer(), $this->nextCustomer()] as $customer) {
            $this->tickets->addBatchMember($ticket, ['customer_id' => $customer->id], $this->helpdesk);
        }
        $this->count('Ticket (Helpdesk)');
    }

    private function toNoc(string $type, string $detail, string $priority): void
    {
        $ticket = $this->make($type, $detail, $priority);
        if ($ticket) {
            $this->tickets->escalateToNoc($ticket, $this->helpdesk, 'Perlu pengecekan jaringan dari NOC');
            $this->count('NOC');
        }
    }

    private function toFop(string $type, string $detail, string $priority): void
    {
        $ticket = $this->make($type, $detail, $priority);
        if ($ticket) {
            $this->tickets->escalateToFop($ticket, $this->helpdesk, 'Butuh teknisi ke lokasi');
            $this->count('FOP (draft)');
        }
    }

    private function toFopScheduled(string $type, string $detail, string $priority): void
    {
        if ($this->technicians->isEmpty()) {
            $this->toFop($type, $detail, $priority);

            return;
        }

        if ($this->make($type, $detail, $priority, [], $this->assignment(), true)) {
            $this->count('FOP (terjadwal)');
        }
    }

    private function closed(string $type, string $detail, string $priority, string $reason): void
    {
        $ticket = $this->make($type, $detail, $priority);
        if ($ticket) {
            $this->tickets->close($ticket, $this->helpdesk, $reason);
            $this->count('Selesai (Helpdesk)');
        }
    }

    private function closedByNoc(string $type, string $detail, string $priority, string $reason): void
    {
        $ticket = $this->make($type, $detail, $priority);
        if ($ticket) {
            $this->tickets->escalateToNoc($ticket, $this->helpdesk, 'Cek konfigurasi');
            $this->tickets->close($ticket->fresh(), $this->noc, $reason);
            $this->count('Selesai (NOC)');
        }
    }

    /** Tiket FOP → teknisi mulai → selesai (TaskService start/complete). */
    private function fopCompleted(string $type, string $detail, string $priority): void
    {
        if ($this->technicians->isEmpty()) {
            return;
        }

        $ticket = $this->make($type, $detail, $priority, [], $this->assignment(), true);
        $task = $ticket?->fresh('fopTask')->fopTask?->task_id ? Task::find($ticket->fopTask->task_id) : null;

        if (! $task) {
            return;
        }

        $resumeAt = now()->copy();

        try {
            $tech = $this->technicians->first();
            $this->tasks->start($task, $tech);
            Carbon::setTestNow($resumeAt->copy()->addHours(2));
            $this->tasks->complete($task->fresh(), $tech);
            $this->count('Selesai (FOP)');
        } catch (Throwable $e) {
            $this->command?->warn("Task {$task->task_number} gagal diselesaikan: {$e->getMessage()}");
        } finally {
            Carbon::setTestNow($resumeAt);
        }
    }

    private function cancelled(string $type, string $detail, string $priority): void
    {
        $ticket = $this->make($type, $detail, $priority);
        if ($ticket) {
            $this->tickets->cancel($ticket, $this->helpdesk, 'Tiket dobel');
            $this->count('Dibatalkan');
        }
    }

    /** @return array{technicians: array<int, int>, task_date: string} */
    private function assignment(): array
    {
        return [
            'technicians' => $this->technicians->pluck('id')->all(),
            'task_date' => now()->toDateTimeString(),
        ];
    }
}
