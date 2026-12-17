<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Helpers\FormatHelper;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\FopTask;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\GlobalSearchInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Global Search topbar (ADHOC-395). Rancangan + kontrak performa:
 * docs/plan/rancangan-global-search.md — baca §4 sebelum menambah grup/kolom.
 *
 * Aturan yang TIDAK boleh dilonggarkan di sini (masing-masing ada test-nya):
 * - Grup cuma di-query kalau user punya izin halaman TUJUAN-nya (bukan izin
 *   `global_search.*` tersendiri — itu bisa membuka lebih luas dari Detail).
 * - Setiap grup lewat Region scope (`applyUserScope`, deny-by-default).
 * - Maks 5 baris per grup, kolom secukupnya, tanpa whereHas/JOIN/eager load/
 *   count(*). Substring (`%x%`) cuma di `customers.full_name` dan inti HP.
 * - Bentuk ketikan diputuskan dulu oleh GlobalSearchInput; nomor dokumen
 *   hanya menyentuh tabel dokumennya.
 */
class GlobalSearchService
{
    public const LIMIT_PER_GROUP = 5;

    /**
     * Batas waktu per query (ms) di MySQL. Query yang melewatinya dihentikan
     * server (error 3024) dan grupnya tampil "persempit kata kunci" — lebih baik
     * satu grup kosong daripada satu ketikan menahan worker PHP-FPM.
     */
    public const QUERY_TIME_LIMIT_MS = 300;

    private const MYSQL_TIMEOUT_ERROR = 3024;

    /**
     * Grup mana yang di-query untuk tiap bentuk ketikan (§5). Urutan = urutan tampil.
     */
    private const GROUPS_BY_KIND = [
        GlobalSearchInput::KIND_TICKET => ['tickets'],
        GlobalSearchInput::KIND_FOP_TASK => ['fop_tasks'],
        GlobalSearchInput::KIND_TASK => ['tasks'],
        GlobalSearchInput::KIND_PAYMENT => ['payments'],
        GlobalSearchInput::KIND_INVOICE => ['invoices'],
        GlobalSearchInput::KIND_MAC => ['devices'],
        // PPPoE username ISP sering berupa angka/nomor HP, jadi Perangkat ikut.
        GlobalSearchInput::KIND_PHONE => ['customers', 'devices'],
        GlobalSearchInput::KIND_CODE => ['customers', 'devices'],
        GlobalSearchInput::KIND_NAME => ['customers', 'devices'],
    ];

    private const GROUP_LABELS = [
        'customers' => 'Pelanggan',
        'devices' => 'Perangkat',
        'invoices' => 'Tagihan',
        'payments' => 'Pembayaran',
        'tickets' => 'Tiket',
        'fop_tasks' => 'Task FOP',
        'tasks' => 'Task',
    ];

    /**
     * @return list<array{key: string, label: string, items: list<array{label: string, sublabel: string, url: string}>, more_url: ?string, timed_out: bool}>
     */
    public function search(User $user, string $raw): array
    {
        $input = GlobalSearchInput::parse($raw);

        if ($input === null) {
            return [];
        }

        $groupKeys = array_values(array_filter(
            self::GROUPS_BY_KIND[$input->kind],
            fn (string $key): bool => $this->canSearchGroup($user, $key),
        ));

        if ($groupKeys === []) {
            return [];
        }

        return $this->withQueryTimeLimit(function () use ($groupKeys, $user, $input): array {
            $groups = [];

            foreach ($groupKeys as $key) {
                $timedOut = false;
                $items = [];

                try {
                    $items = $this->searchGroup($key, $user, $input);
                } catch (QueryException $e) {
                    if (! $this->isTimeout($e)) {
                        throw $e;
                    }
                    $timedOut = true;
                }

                if ($items === [] && ! $timedOut) {
                    continue;
                }

                $groups[] = [
                    'key' => $key,
                    'label' => self::GROUP_LABELS[$key],
                    'items' => $items,
                    'more_url' => $this->moreUrl($key, $user, $input),
                    'timed_out' => $timedOut,
                ];
            }

            return $groups;
        });
    }

    /**
     * Izin = izin halaman tujuan hasil grup itu. Perangkat butuh izin yang
     * MEMBUKA kolom PPPoE/SN/MAC di tab Perangkat Detail pelanggan (§3.1):
     * mencari SN lalu dapat nama pelanggan = membuka hubungan SN↔pelanggan.
     */
    private function canSearchGroup(User $user, string $key): bool
    {
        return match ($key) {
            'customers' => $user->hasPermission('customers.detail.view'),
            'devices' => $user->hasPermission('customers.detail.view')
                && $user->hasPermission('customers.detail.devices.view'),
            'invoices' => $user->hasPermission('invoices.view'),
            'payments' => $user->hasPermission('payments.view'),
            'tickets' => $user->hasPermission('tickets.view'),
            'fop_tasks' => $user->hasPermission('fop_tasks.view'),
            'tasks' => $user->hasPermission('task.view.all') || $user->hasPermission('task.view.own'),
            default => false,
        };
    }

    /**
     * @return list<array{label: string, sublabel: string, url: string}>
     */
    private function searchGroup(string $key, User $user, GlobalSearchInput $input): array
    {
        return match ($key) {
            'customers' => $this->searchCustomers($user, $input),
            'devices' => $this->searchDevices($user, $input),
            'invoices' => $this->searchInvoices($user, $input),
            'payments' => $this->searchPayments($user, $input),
            'tickets' => $this->searchTickets($user, $input),
            'fop_tasks' => $this->searchFopTasks($user, $input),
            'tasks' => $this->searchTasks($user, $input),
        };
    }

    private function searchCustomers(User $user, GlobalSearchInput $input): array
    {
        $query = Customer::query()
            ->applyUserScope($user)
            ->select(['id', 'full_name', 'cid', 'customer_code', 'primary_phone']);

        if ($input->kind === GlobalSearchInput::KIND_NAME) {
            $words = $input->nameWords();
            if ($words === []) {
                return [];
            }
            foreach ($words as $word) {
                $query->where('full_name', 'like', "%{$word}%");
            }
        } else {
            $term = $input->term;
            $query->where(function (Builder $q) use ($term, $input) {
                $q->where('cid', 'like', "{$term}%")
                    ->orWhere('customer_code', 'like', "{$term}%");

                // HP: inti nomor (PhoneSearch) supaya `0812…` menemukan `62812…`.
                // Satu-satunya substring selain nama — syarat inti ≥ 6 digit
                // sudah dijaga PhoneSearch::core().
                if ($input->phoneCore !== null) {
                    $q->orWhere('primary_phone', 'like', "%{$input->phoneCore}%");
                }
            });
        }

        return $query->limit(self::LIMIT_PER_GROUP)->get()
            ->map(fn (Customer $customer): array => [
                'label' => $customer->full_name,
                'sublabel' => $this->joinParts([$customer->cid ?: $customer->customer_code, $customer->primary_phone]),
                'url' => route('customers.show', $customer),
            ])
            ->all();
    }

    /**
     * Password PPPoE/WiFi dan port OLT TIDAK PERNAH dicari maupun dipilih —
     * kredensial bukan identitas (§3.1).
     */
    private function searchDevices(User $user, GlobalSearchInput $input): array
    {
        $term = $input->term;

        $columns = match ($input->kind) {
            GlobalSearchInput::KIND_MAC => ['mac_address'],
            GlobalSearchInput::KIND_NAME => ['pppoe_username'],
            default => ['pppoe_username', 'serial_number'],
        };

        // Subquery IN (bukan whereHas/JOIN): scope pelanggan tetap satu sumber,
        // `applyUserScope` Customer, dan MySQL menjalankannya sebagai semi-join.
        $devices = CustomerDevice::query()
            ->select(['customer_id', 'pppoe_username', 'serial_number', 'mac_address'])
            ->whereIn('customer_id', Customer::query()->applyUserScope($user)->select('id'))
            ->where(function (Builder $q) use ($columns, $term) {
                foreach ($columns as $column) {
                    $q->orWhere($column, 'like', "{$term}%");
                }
            })
            ->limit(self::LIMIT_PER_GROUP)
            ->get();

        $customers = $this->customersById($devices->pluck('customer_id'));

        return $devices
            ->filter(fn (CustomerDevice $device): bool => $customers->has($device->customer_id))
            ->map(function (CustomerDevice $device) use ($customers): array {
                $customer = $customers->get($device->customer_id);

                return [
                    'label' => $customer->full_name,
                    'sublabel' => $this->joinParts([
                        $device->pppoe_username ? 'PPPoE '.$device->pppoe_username : null,
                        $device->serial_number ? 'SN '.$device->serial_number : null,
                        $device->mac_address ? 'MAC '.$device->mac_address : null,
                    ]),
                    'url' => route('customers.show', $customer),
                ];
            })
            ->values()
            ->all();
    }

    private function searchInvoices(User $user, GlobalSearchInput $input): array
    {
        $invoices = Invoice::query()
            ->applyUserScope($user)
            ->select(['id', 'invoice_number', 'customer_id', 'billing_period', 'invoice_status'])
            ->where('invoice_number', 'like', "{$input->term}%")
            ->limit(self::LIMIT_PER_GROUP)
            ->get();

        $names = $this->customersById($invoices->pluck('customer_id'));

        return $invoices->map(fn (Invoice $invoice): array => [
            'label' => $invoice->invoice_number,
            'sublabel' => $this->joinParts([
                $names->get($invoice->customer_id)?->full_name,
                $this->period($invoice->billing_period),
                $invoice->invoice_status?->label(),
            ]),
            'url' => route('invoices.show', $invoice),
        ])->all();
    }

    private function searchPayments(User $user, GlobalSearchInput $input): array
    {
        $payments = Payment::query()
            ->applyUserScope($user)
            ->select(['id', 'payment_number', 'customer_id', 'amount', 'payment_date'])
            ->where('payment_number', 'like', "{$input->term}%")
            ->limit(self::LIMIT_PER_GROUP)
            ->get();

        $names = $this->customersById($payments->pluck('customer_id'));

        return $payments->map(fn (Payment $payment): array => [
            'label' => $payment->payment_number,
            'sublabel' => $this->joinParts([
                $names->get($payment->customer_id)?->full_name,
                FormatHelper::rupiah($payment->amount),
                FormatHelper::tanggal($payment->payment_date),
            ]),
            'url' => route('payments.show', $payment),
        ])->all();
    }

    /**
     * Nama pelanggan dari snapshot tiket (`customer_name`) — tanpa query kedua.
     */
    private function searchTickets(User $user, GlobalSearchInput $input): array
    {
        return Ticket::query()
            ->applyUserScope($user)
            ->select(['id', 'ticket_number', 'customer_name', 'created_at'])
            ->where('ticket_number', 'like', "{$input->term}%")
            ->limit(self::LIMIT_PER_GROUP)
            ->get()
            ->map(fn (Ticket $ticket): array => [
                'label' => $ticket->ticket_number,
                'sublabel' => $this->joinParts([$ticket->customer_name, FormatHelper::tanggal($ticket->created_at)]),
                'url' => route('tickets.show', $ticket),
            ])
            ->all();
    }

    /**
     * Task FOP tidak punya halaman Detail sendiri — hasil membuka daftar Task
     * FOP yang tersaring nomornya (izin `fop_tasks.view` sudah dicek).
     * `tugas` = "{CID}_{nama}" (CLAUDE.md aturan sinkronisasi no. 5).
     */
    private function searchFopTasks(User $user, GlobalSearchInput $input): array
    {
        return FopTask::query()
            ->applyUserScope($user)
            ->select(['id', 'task_number', 'tugas'])
            ->where('task_number', 'like', "{$input->term}%")
            ->limit(self::LIMIT_PER_GROUP)
            ->get()
            ->map(fn (FopTask $fopTask): array => [
                'label' => $fopTask->task_number,
                'sublabel' => (string) $fopTask->tugas,
                'url' => route('fop-tasks.index', ['search' => $fopTask->task_number]),
            ])
            ->all();
    }

    /**
     * Sama dengan TaskPolicy::view(): `task.view.all` = semua task dalam Region
     * scope; hanya `task.view.own` = task yang user-nya anggota tim.
     */
    private function searchTasks(User $user, GlobalSearchInput $input): array
    {
        $query = Task::query()
            ->select(['id', 'task_number', 'title', 'status'])
            ->where('task_number', 'like', "{$input->term}%");

        if ($user->hasPermission('task.view.all')) {
            $query->applyUserScope($user);
        } else {
            $query->whereIn('id', DB::table('task_teams')->select('task_id')->where('user_id', $user->id));
        }

        return $query->limit(self::LIMIT_PER_GROUP)->get()
            ->map(fn (Task $task): array => [
                'label' => $task->task_number,
                'sublabel' => $this->joinParts([$task->title, $task->status instanceof TaskStatus ? $task->status->label() : null]),
                'url' => route('tasks.show', $task),
            ])
            ->all();
    }

    /**
     * Tautan "Lihat semua" hanya ke List yang SUDAH menerima `?search=` dan
     * hanya kalau user boleh membuka List itu.
     */
    private function moreUrl(string $key, User $user, GlobalSearchInput $input): ?string
    {
        return match ($key) {
            'customers' => $user->hasPermission('customers.view')
                ? route('customers.index', ['search' => $input->term]) : null,
            'invoices' => route('invoices.index', ['search' => $input->term]),
            'payments' => route('payments.index', ['search' => $input->term]),
            'fop_tasks' => route('fop-tasks.index', ['search' => $input->term]),
            default => null,
        };
    }

    /**
     * Nama pelanggan untuk ≤ 5 baris hasil: satu lookup primary key, bukan
     * eager load relasi.
     *
     * @param  Collection<int, mixed>  $ids
     * @return Collection<int, Customer>
     */
    private function customersById(Collection $ids): Collection
    {
        $ids = $ids->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return Customer::query()->whereIn('id', $ids)->get(['id', 'full_name'])->keyBy('id');
    }

    /**
     * `max_execution_time` sesi MySQL hanya berlaku untuk SELECT — persis yang
     * dibutuhkan. Nilai lama dikembalikan supaya query lain di request yang sama
     * (dan koneksi persisten) tidak ikut terbatas. SQLite (test) tidak punya
     * padanannya: dilewati.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withQueryTimeLimit(callable $callback): mixed
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return $callback();
        }

        $previous = (int) DB::selectOne('SELECT @@SESSION.max_execution_time AS value')->value;
        DB::statement('SET SESSION max_execution_time = '.self::QUERY_TIME_LIMIT_MS);

        try {
            return $callback();
        } finally {
            DB::statement('SET SESSION max_execution_time = '.$previous);
        }
    }

    private function isTimeout(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === self::MYSQL_TIMEOUT_ERROR;
    }

    /** `2026-06` → `06/2026` (format tampilan ADHOC-381). */
    private function period(?string $billingPeriod): ?string
    {
        if (! $billingPeriod || ! preg_match('/^(\d{4})-(\d{2})$/', $billingPeriod, $m)) {
            return $billingPeriod;
        }

        return "{$m[2]}/{$m[1]}";
    }

    /**
     * @param  list<?string>  $parts
     */
    private function joinParts(array $parts): string
    {
        return implode(' · ', array_filter($parts, fn (?string $part): bool => $part !== null && $part !== ''));
    }
}
