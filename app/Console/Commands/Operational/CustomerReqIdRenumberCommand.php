<?php

namespace App\Console\Commands\Operational;

use App\Models\Customer;
use App\Models\FopTask;
use App\Models\Pop;
use App\Models\PopSequence;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CustomerReqIdRenumberCommand extends Command
{
    /**
     * Menomori ulang REQ ID (`customer_code`) pendaftar baru yang nomornya
     * melompat akibat bug generator lama (prod Caruban 2026-12-14: REQ ID
     * tertinggi hasil migrasi RQ000393, pendaftar baru dapat RQ000617,
     * RQ000832 … RQ000872 — nomor yang dipakai Region LAIN dilompati karena
     * cek bentrok dulu mencakup seluruh Region di bawah Pusat).
     *
     * Pelanggan yang nomornya di atas `--above` (REQ ID tertinggi yang sah)
     * diberi nomor `above+1, above+2, …` urut `created_at`, lalu counter
     * `pop_sequences` Region disetel ke nomor terakhir. Counter WAJIB ikut
     * disetel: generator cuma pernah MENAIKKAN counter, jadi tanpa langkah
     * ini pendaftar berikutnya tetap lanjut dari nomor lompatan.
     *
     * Hanya untuk pelanggan pra-aktivasi. Ditolak kalau sudah punya CID
     * (tercetak di PPPoE/kwitansi), tagihan/pembayaran, atau QR aktif (QR
     * menandatangani customer_code — nomor ganti = QR mati). Label
     * `fop_tasks.tugas` ("{display_id}_{nama}", CLAUDE.md § sinkronisasi
     * no. 5) ikut dibetulkan supaya papan FOP menampilkan identitas baru.
     *
     * Default dry-run. `--apply` satu transaksi: satu gagal = tidak ada yang
     * berubah. Jejak audit lewat RecordsAuditLogs atas nama `--actor-id`.
     */
    protected $signature = 'app:customer-req-id-renumber
                        {--pop-id= : ID Region}
                        {--pop-name= : Nama Region, alternatif --pop-id}
                        {--above= : REQ ID tertinggi yang SAH (angka), mis. 393. Pelanggan di atasnya dinomori ulang}
                        {--actor-id= : User id pelaku (dicatat di audit log), wajib kalau --apply}
                        {--apply : Tulis ke database. Tanpa flag ini cuma dry-run}';

    // php artisan app:customer-req-id-renumber --pop-name=Caruban --above=393
    protected $description = 'Nomori ulang REQ ID pendaftar baru yang melompat (bug generator lama) + setel counter Region (dry-run default)';

    public function handle(): int
    {
        $pop = $this->resolveCabang();
        if (! $pop) {
            $this->error('Region tidak ditemukan. Isi --pop-id atau --pop-name (tipe region).');

            return self::FAILURE;
        }

        $above = $this->option('above');
        if ($above === null || ! ctype_digit((string) $above)) {
            $this->error('--above wajib angka: REQ ID tertinggi yang sah, mis. --above=393.');

            return self::FAILURE;
        }
        $above = (int) $above;

        $prefix = (string) $pop->registration_prefix;
        if ($prefix === '') {
            $this->error("Region {$pop->name} belum punya registration_prefix.");

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $actor = null;
        if ($apply) {
            $actor = $this->option('actor-id') ? User::find($this->option('actor-id')) : null;
            if (! $actor) {
                $this->error('--apply butuh --actor-id yang valid (user id pelaku, dicatat di audit log).');

                return self::FAILURE;
            }
        }

        $this->info($apply ? 'MODE APPLY — perubahan akan ditulis ke database.' : 'MODE DRY-RUN — tidak ada perubahan ditulis.');

        [$plans, $errors] = $this->buildPlans($pop, $prefix, $above);

        if ($plans === [] && $errors === []) {
            $this->info("Tidak ada pelanggan {$pop->name} dengan REQ ID di atas {$prefix}".sprintf('%06d', $above).'.');
        }

        $this->table(
            ['#', 'Customer ID', 'Nama', 'Status', 'Daftar', 'REQ ID', 'Tugas FOP'],
            array_map(fn (array $p, int $i) => [
                $i + 1,
                $p['customer']->id,
                $p['customer']->full_name,
                $p['customer']->status,
                $p['customer']->created_at?->format('d/m/Y H:i'),
                $p['customer']->customer_code.' → '.$p['new_code'],
                $p['fop_task_count'],
            ], $plans, array_keys($plans)),
        );

        $last = $above + count($plans);
        $sequence = $this->sequence($pop);
        $this->line('Counter Region: '.($sequence?->current_number ?? '(belum ada)')." → {$last}");

        if ($errors !== []) {
            $this->newLine();
            $this->error(count($errors).' baris bermasalah — TIDAK ADA yang ditulis:');
            foreach ($errors as $error) {
                $this->line(' - '.$error);
            }

            return self::FAILURE;
        }

        if (! $apply) {
            $this->newLine();
            $this->info(count($plans).' pelanggan siap dinomori ulang. Cek nama & urutan, lalu jalankan ulang dengan --apply --actor-id=ID.');

            return self::SUCCESS;
        }

        Auth::setUser($actor);

        try {
            DB::transaction(function () use ($plans, $pop, $prefix, $last): void {
                foreach ($plans as $plan) {
                    $this->applyPlan($plan);
                }
                $this->setSequence($pop, $prefix, $last);
            });
        } catch (RuntimeException $e) {
            $this->error('Dibatalkan, tidak ada yang ditulis: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info(count($plans)." pelanggan dinomori ulang. Pendaftar berikutnya {$pop->name}: {$prefix}".sprintf('%06d', $last + 1).'.');

        return self::SUCCESS;
    }

    /**
     * @return array{0: list<array{customer: Customer, new_code: string, fop_task_count: int}>, 1: list<string>}
     */
    private function buildPlans(Pop $pop, string $prefix, int $above): array
    {
        $targets = $this->regionCustomers($pop)
            ->filter(fn (Customer $c) => ($n = $this->number($c->customer_code, $prefix)) !== null && $n > $above)
            ->sortBy([['created_at', 'asc'], ['id', 'asc']])
            ->values();

        $plans = [];
        $errors = [];
        $last = $above + $targets->count();

        foreach ($targets as $i => $customer) {
            $newCode = sprintf('%s%06d', $prefix, $above + $i + 1);
            $label = "{$customer->customer_code} {$customer->full_name} (ID {$customer->id})";

            // Nomor tujuan semuanya di rentang above+1..last. Kalau nomor LAMA
            // salah satu target sudah ada di rentang itu, urutan update bisa
            // bentrok unique (pop_id, customer_code) — keputusan manusia.
            if ($this->number($customer->customer_code, $prefix) <= $last) {
                $errors[] = "{$label}: nomor lamanya sudah di rentang tujuan ({$prefix}".sprintf('%06d', $above + 1)."–{$prefix}".sprintf('%06d', $last).') — cek --above';
            }
            if (filled($customer->cid)) {
                $errors[] = "{$label}: sudah punya CID {$customer->cid} (tercetak di PPPoE/kwitansi) — tidak boleh dinomori ulang lewat command ini";
            }
            if ($customer->invoices()->exists() || $customer->payments()->exists()) {
                $errors[] = "{$label}: sudah punya tagihan/pembayaran";
            }
            if ($customer->activeQrToken()->exists()) {
                $errors[] = "{$label}: punya QR aktif (menandatangani REQ ID lama) — cabut QR-nya dulu";
            }

            $plans[] = [
                'customer' => $customer,
                'new_code' => $newCode,
                'fop_task_count' => $this->fopTasksToRelabel($customer)->count(),
            ];
        }

        return [$plans, $errors];
    }

    /**
     * @param  array{customer: Customer, new_code: string, fop_task_count: int}  $plan
     */
    private function applyPlan(array $plan): void
    {
        $customer = $plan['customer']->fresh('pop');
        $fopTasks = $this->fopTasksToRelabel($customer);
        $oldPrefix = $customer->display_id.'_';

        $customer->customer_code = $plan['new_code'];
        $customer->save();

        $saved = $customer->fresh('pop');
        if ($saved->customer_code !== $plan['new_code'] || filled($saved->cid)) {
            throw new RuntimeException("Pelanggan ID {$customer->id}: setelah disimpan REQ ID {$saved->customer_code}, CID ".($saved->cid ?? '-'));
        }

        $newPrefix = $saved->display_id.'_';
        foreach ($fopTasks as $fopTask) {
            $fopTask->tugas = $newPrefix.substr($fopTask->tugas, strlen($oldPrefix));
            $fopTask->save();
        }
    }

    /**
     * Counter disetel PERSIS ke nomor terakhir (bisa turun) — beda dengan
     * generator yang sengaja cuma menaikkan. Dibuktikan ulang: tidak boleh
     * ada REQ ID di Region yang melebihinya.
     */
    private function setSequence(Pop $pop, string $prefix, int $last): void
    {
        $max = $this->regionCustomers($pop)
            ->map(fn (Customer $c) => $this->number($c->customer_code, $prefix))
            ->filter(fn (?int $n) => $n !== null)
            ->max() ?? 0;

        if ($max > $last) {
            throw new RuntimeException("masih ada REQ ID {$prefix}".sprintf('%06d', $max)." di atas nomor terakhir {$last}");
        }

        $sequence = PopSequence::query()
            ->where('pop_id', $pop->id)
            ->where('sequence_type', PopSequence::TYPE_REGISTRATION)
            ->lockForUpdate()
            ->first()
            ?? new PopSequence(['pop_id' => $pop->id, 'sequence_type' => PopSequence::TYPE_REGISTRATION]);

        $sequence->current_number = $last;
        $sequence->save();
    }

    /**
     * Pelanggan Region + POP di bawahnya — cakupan yang sama dengan cek
     * bentrok `Pop::generateRegistrationNumber()`.
     *
     * @return Collection<int, Customer>
     */
    private function regionCustomers(Pop $pop): Collection
    {
        return Customer::query()
            ->where(fn ($q) => $q->where('pop_id', $pop->id)
                ->orWhereHas('pop', fn ($pq) => $pq->where('parent_id', $pop->id)))
            ->with('pop')
            ->get();
    }

    /**
     * FopTask yang labelnya masih memakai identitas lama pelanggan.
     *
     * @return Collection<int, FopTask>
     */
    private function fopTasksToRelabel(Customer $customer): Collection
    {
        $oldPrefix = $customer->display_id.'_';

        return $customer->fopTasks()->get()
            ->filter(fn (FopTask $t) => str_starts_with((string) $t->tugas, $oldPrefix))
            ->values();
    }

    private function number(?string $code, string $prefix): ?int
    {
        return preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', (string) $code, $m) ? (int) $m[1] : null;
    }

    private function sequence(Pop $pop): ?PopSequence
    {
        return PopSequence::query()
            ->where('pop_id', $pop->id)
            ->where('sequence_type', PopSequence::TYPE_REGISTRATION)
            ->first();
    }

    private function resolveCabang(): ?Pop
    {
        $query = Pop::query()->where('type', 'cabang');

        if ($this->option('pop-id')) {
            return $query->whereKey($this->option('pop-id'))->first();
        }

        if ($this->option('pop-name')) {
            $matches = $query->where('name', $this->option('pop-name'))->get();

            return $matches->count() === 1 ? $matches->first() : null;
        }

        return null;
    }
}
