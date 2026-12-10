<?php

namespace App\Console\Commands\Operational;

use App\Models\Customer;
use App\Models\Distribution;
use App\Models\Pop;
use App\Models\User;
use App\Services\CustomerCidService;
use App\Services\NetworkAssignmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CustomerCidFixFromMapCommand extends Command
{
    /**
     * Koreksi CID pelanggan hasil migrasi yang salah, dari peta hasil review
     * manual `{"CID salah": "CID benar"}` (kasus Siman prod 2026-12-10:
     * Anang Kurniawan tercatat `D2X6ARQ000011`, aslinya `D2X6CRQ001364`).
     *
     * Kenapa command, bukan tinker per pelanggan:
     * - CID BUKAN kolom bebas — dihitung dari Cabang + Mini POP + Distribusi +
     *   REQ ID (`CustomerCidService`). Yang salah biasanya REQ ID
     *   (`customer_code`, unik per `pop_id`) DAN segmen jaringannya. Menimpa
     *   kolom `cid` saja bikin CID kembali salah begitu jaringannya disimpan
     *   ulang dari Edit/modal. Command ini mengoreksi bahan-bahannya, lalu
     *   MEMBUKTIKAN rumus menghasilkan CID target persis.
     * - Peta bisa berantai: CID benar milik A = CID salah yang sedang dipakai
     *   B (Siman: `D2X1ERQ000040 → D2X6CRQ001345` dan `D2X6CRQ001345 →
     *   D1X6BRQ000274`). Urutan salah = bentrok unique `(pop_id,
     *   customer_code)`. Diurutkan otomatis; rantai melingkar (tukar dua
     *   arah) ditolak, karena butuh nilai sementara yang harus diputuskan
     *   manusia.
     *
     * Pelanggan sumber dicari lewat CID salah PERSIS — bukan suffix "RQ…":
     * REQ ID di CID salah sering kebetulan milik pelanggan lain yang sah
     * (`D2X1ERQ000040` vs William Dwi Putra `D1X6ARQ000040`), jadi suffix
     * bisa menyasar orang yang salah.
     *
     * Default dry-run. `--apply` hanya jalan kalau dry-run bersih (nol
     * error), dan semua baris ditulis dalam SATU transaksi: satu gagal =
     * tidak ada yang berubah. Jejak audit lewat RecordsAuditLogs (CID,
     * customer_code, Mini POP, Distribusi lama/baru) atas nama `--actor-id`.
     *
     * Username PPPoE SENGAJA tidak diubah (ADHOC-107 K2) — harus sama persis
     * dengan Mikrotik; daftar akhir dipakai NOC menyesuaikannya manual.
     */
    protected $signature = 'app:customer-cid-fix
                        {map : Path JSON {"CID salah": "CID benar"} (relatif ke base_path, atau absolut)}
                        {--pop-id= : ID Cabang}
                        {--pop-name= : Nama Cabang, alternatif --pop-id}
                        {--actor-id= : User id pelaku (dicatat di audit log), wajib kalau --apply}
                        {--apply : Tulis ke database. Tanpa flag ini cuma dry-run}';

    // php artisan app:customer-cid-fix docs/database/excel/paket-internet/siman-cid-fixes.json --pop-name=Siman
    protected $description = 'Koreksi CID salah hasil migrasi dari peta {CID salah: CID benar} — REQ ID, Mini POP, Distribusi ikut dibetulkan (dry-run default)';

    public function handle(): int
    {
        $pop = $this->resolveCabang();
        if (! $pop) {
            $this->error('Cabang tidak ditemukan. Isi --pop-id atau --pop-name (tipe cabang).');

            return self::FAILURE;
        }

        $map = $this->loadMap((string) $this->argument('map'));
        if ($map === null) {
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

        [$plans, $errors] = $this->buildPlans($pop, $map);

        if ($errors === []) {
            [$plans, $cycleError] = $this->orderPlans($plans);
            if ($cycleError !== null) {
                $errors[] = $cycleError;
            }
        }

        $this->table(
            ['#', 'Customer ID', 'Nama', 'Status', 'CID salah', 'CID benar', 'REQ ID', 'Mini POP', 'Distribusi'],
            array_map(fn (array $p, int $i) => [
                $i + 1,
                $p['customer']->id,
                $p['customer']->full_name,
                $p['customer']->status,
                $p['from'],
                $p['to'],
                $p['customer']->customer_code.' → '.$p['req_id'],
                $this->label($p['customer']->mini_pop_id, $p['mini_pop_id']),
                $this->label($p['customer']->distribution_id, $p['distribution_id']),
            ], $plans, array_keys($plans)),
        );

        if ($errors !== []) {
            $this->newLine();
            $this->error(count($errors).' baris bermasalah — TIDAK ADA yang ditulis. Betulkan peta/data lalu jalankan ulang:');
            foreach ($errors as $error) {
                $this->line(' - '.$error);
            }

            return self::FAILURE;
        }

        if (! $apply) {
            $this->newLine();
            $this->info(count($plans).' pelanggan siap dikoreksi. Cek Nama di tabel — pastikan orangnya benar — lalu jalankan ulang dengan --apply --actor-id=ID.');

            return self::SUCCESS;
        }

        Auth::setUser($actor);

        try {
            DB::transaction(function () use ($plans): void {
                foreach ($plans as $plan) {
                    $this->applyPlan($plan);
                }
            });
        } catch (RuntimeException $e) {
            $this->error('Dibatalkan, tidak ada yang ditulis: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info(count($plans).' CID dikoreksi.');
        $this->warn('Username PPPoE TIDAK diubah otomatis — sesuaikan di Mikrotik lalu di Edit Pelanggan. Ganti juga CID lama di config reconcile (manual_overrides/keep_cids/manual_terminate_cids).');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $map
     * @return array{0: list<array{customer: Customer, from: string, to: string, req_id: string, mini_pop_id: ?int, distribution_id: ?int}>, 1: list<string>}
     */
    private function buildPlans(Pop $pop, array $map): array
    {
        $plans = [];
        $errors = [];
        $miniPops = Pop::query()->where('type', 'mini_pop')->where('parent_id', $pop->id)->get(['id', 'pop_code', 'cid_prefix']);
        $regPrefix = preg_quote(trim((string) $pop->registration_prefix) ?: 'RQ', '/');

        foreach ($map as $from => $to) {
            $prefix = (string) $pop->cid_prefix;
            if (! str_starts_with($to, $prefix) || ! preg_match('/('.$regPrefix.'\d+)$/', $to, $m)) {
                $errors[] = "{$from} → {$to}: CID benar tidak berformat {$prefix}…{$pop->registration_prefix}NNNNNN Cabang ini";

                continue;
            }
            $reqId = $m[1];
            $middle = substr($to, strlen($prefix), strlen($to) - strlen($prefix) - strlen($reqId));

            $sources = Customer::query()->where('pop_id', $pop->id)->where('cid', $from)->get();
            if ($sources->count() !== 1) {
                $errors[] = $sources->isEmpty()
                    ? "{$from}: tidak ada pelanggan dengan CID ini di Cabang {$pop->name}"
                    : "{$from}: {$sources->count()} pelanggan memakai CID ini — ambigu, betulkan manual";

                continue;
            }
            $customer = $sources->first();

            [$miniPopId, $distCode] = $this->splitNetworkSegments($middle, $miniPops, $prefix);
            if ($distCode === null) {
                $errors[] = "{$from} → {$to}: segmen \"{$middle}\" tidak cocok dengan Mini POP mana pun di Cabang {$pop->name}";

                continue;
            }

            $distributionId = null;
            if ($distCode !== '0') {
                $distributionId = $this->resolveDistribution($pop, $miniPops->pluck('id')->all(), $customer, $distCode);
                if ($distributionId === null) {
                    $errors[] = "{$from} → {$to}: Distribusi {$distCode} tidak ditemukan di Cabang {$pop->name}";

                    continue;
                }
            }

            $plans[] = [
                'customer' => $customer,
                'from' => $from,
                'to' => $to,
                'req_id' => $reqId,
                'mini_pop_id' => $miniPopId,
                'distribution_id' => $distributionId,
            ];
        }

        // Validasi per baris yang butuh seluruh rencana (rantai) — setelah
        // semua sumber diketahui.
        $sourceIds = array_map(fn (array $p) => $p['customer']->id, $plans);
        foreach ($plans as $plan) {
            $customer = $plan['customer'];

            $holder = Customer::query()
                ->where('pop_id', $pop->id)
                ->where('id', '!=', $customer->id)
                ->where(fn ($q) => $q->where('customer_code', $plan['req_id'])->orWhere('cid', $plan['to']))
                ->first();
            if ($holder && ! in_array($holder->id, $sourceIds, true)) {
                $errors[] = "{$plan['from']} → {$plan['to']}: REQ ID/CID tujuan sudah dipakai {$holder->full_name} (ID {$holder->id}, CID {$holder->cid}) yang tidak ada di peta — bereskan pelanggan itu dulu";

                continue;
            }

            $error = $this->simulate($pop, $plan);
            if ($error !== null) {
                $errors[] = "{$plan['from']} → {$plan['to']}: {$error}";
            }
        }

        return [$plans, $errors];
    }

    /**
     * Pisah "2X6C" → Mini POP D2 + Distribusi X6C; "00" → tanpa Mini POP +
     * tanpa Distribusi. Segmen Mini POP = pop_code dikurangi cid_prefix
     * (rumus sama dengan Pop::resolveMiniPopSegment()); yang terpanjang
     * menang supaya "D10" tidak terbaca Mini POP "D1" kalau ada "D10".
     *
     * @param  Collection<int, Pop>  $miniPops
     * @return array{0: ?int, 1: ?string} distCode null = segmen tidak dikenali
     */
    private function splitNetworkSegments(string $middle, $miniPops, string $prefix): array
    {
        $best = null;
        foreach ($miniPops as $miniPop) {
            $code = trim((string) $miniPop->pop_code);
            if (! str_starts_with($code, $prefix)) {
                continue;
            }
            $segment = substr($code, strlen($prefix));
            if ($segment !== '' && str_starts_with($middle, $segment) && strlen($middle) > strlen($segment)
                && ($best === null || strlen($segment) > strlen($best[1]))) {
                $best = [$miniPop->id, $segment];
            }
        }

        if ($best !== null) {
            return [$best[0], substr($middle, strlen($best[1]))];
        }

        if (str_starts_with($middle, '0') && strlen($middle) > 1) {
            return [null, substr($middle, 1)];
        }

        return [null, null];
    }

    /**
     * Distribusi pelanggan sekarang dipertahankan kalau kodenya sudah benar;
     * kalau tidak, cari kode itu milik Cabang (ADHOC-312: Distribusi anak
     * Cabang), lalu milik Mini POP-nya (data legacy belum di-backfill).
     *
     * @param  list<int>  $miniPopIds
     */
    private function resolveDistribution(Pop $pop, array $miniPopIds, Customer $customer, string $code): ?int
    {
        if ($customer->distribution_id
            && Distribution::query()->whereKey($customer->distribution_id)->where('code', $code)->exists()) {
            return (int) $customer->distribution_id;
        }

        return Distribution::query()->where('code', $code)->where('pop_id', $pop->id)->value('id')
            ?? Distribution::query()->where('code', $code)->whereIn('pop_id', $miniPopIds)->value('id');
    }

    /**
     * Uji kering rencana di salinan model: apa yang akan dilakukan
     * CustomerObserver::updating() (Mini POP/Distribusi di luar hierarki
     * Cabang DILEPAS begitu kolom jaringan berubah), lalu rumus CID satu
     * pintu — hasilnya wajib sama persis dengan CID target.
     */
    private function simulate(Pop $pop, array $plan): ?string
    {
        $clone = $plan['customer']->replicate();
        $clone->customer_code = $plan['req_id'];
        $clone->mini_pop_id = $plan['mini_pop_id'];
        $clone->distribution_id = $plan['distribution_id'];

        $networkChanging = (int) $plan['customer']->mini_pop_id !== (int) $plan['mini_pop_id']
            || (int) $plan['customer']->distribution_id !== (int) $plan['distribution_id'];

        if ($networkChanging) {
            if ($clone->mini_pop_id && ! NetworkAssignmentService::miniPopBelongsToPop($clone->mini_pop_id, $pop->id)) {
                return 'Mini POP tujuan bukan anak Cabang ini — akan dilepas sistem';
            }
            if ($clone->distribution_id && ! NetworkAssignmentService::distributionBelongsToPop($clone->distribution_id, $pop->id)) {
                $code = Distribution::query()->whereKey($clone->distribution_id)->value('code');

                return "Distribusi {$code} (id {$clone->distribution_id}) bukan milik Cabang {$pop->name} — sistem akan melepasnya saat disimpan dan CID jadi tanpa segmen Distribusi. Pindahkan Distribusi itu ke Cabang (Master Distribusi) dulu";
            }
        }

        $resolved = CustomerCidService::resolve($clone);
        if ($resolved !== $plan['to']) {
            return 'rumus CID menghasilkan '.($resolved ?? '(kosong — cid_prefix Cabang belum diisi)').', bukan CID target';
        }

        return null;
    }

    /**
     * Rencana yang REQ ID/CID tujuannya masih dipegang sumber rencana lain
     * dijalankan SETELAH rencana itu. Rantai melingkar ditolak.
     *
     * @param  list<array<string, mixed>>  $plans
     * @return array{0: list<array<string, mixed>>, 1: ?string}
     */
    private function orderPlans(array $plans): array
    {
        $ordered = [];
        $pending = $plans;

        while ($pending !== []) {
            $progress = false;
            foreach ($pending as $key => $plan) {
                $blocked = false;
                foreach ($pending as $otherKey => $other) {
                    if ($otherKey !== $key
                        && ($other['customer']->customer_code === $plan['req_id'] || $other['customer']->cid === $plan['to'])) {
                        $blocked = true;
                        break;
                    }
                }
                if (! $blocked) {
                    $ordered[] = $plan;
                    unset($pending[$key]);
                    $progress = true;
                }
            }

            if (! $progress) {
                $cids = implode(', ', array_map(fn ($p) => $p['from'], $pending));

                return [array_merge($ordered, array_values($pending)), "rantai melingkar (saling tukar) antara {$cids} — betulkan manual lewat nilai sementara"];
            }
        }

        return [$ordered, null];
    }

    private function applyPlan(array $plan): void
    {
        $customer = $plan['customer']->fresh();
        $customer->customer_code = $plan['req_id'];
        $customer->mini_pop_id = $plan['mini_pop_id'];
        $customer->distribution_id = $plan['distribution_id'];
        // Ditulis eksplisit juga: observer cuma menghitung ulang CID kalau
        // kolom jaringan berubah, dan tidak sama sekali untuk status tanpa
        // CID aktif. simulate() sudah membuktikan rumus = target.
        $customer->cid = $plan['to'];
        $customer->save();

        $saved = $customer->fresh();
        if ($saved->cid !== $plan['to'] || $saved->customer_code !== $plan['req_id']) {
            throw new RuntimeException("{$plan['from']}: setelah disimpan CID jadi {$saved->cid}, bukan {$plan['to']}");
        }
    }

    private function label(?int $old, ?int $new): string
    {
        return (int) $old === (int) $new ? 'tetap' : ($old ?? '-').' → '.($new ?? '-');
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

    /**
     * @return array<string, string>|null
     */
    private function loadMap(string $path): ?array
    {
        $fullPath = str_starts_with($path, '/') ? $path : base_path($path);
        if (! file_exists($fullPath)) {
            $this->error("File peta tidak ditemukan: {$fullPath}");

            return null;
        }

        $data = json_decode((string) file_get_contents($fullPath), true);
        if (! is_array($data) || $data === []) {
            $this->error('File peta harus JSON objek {"CID salah": "CID benar"} dan tidak kosong.');

            return null;
        }

        $map = [];
        foreach ($data as $from => $to) {
            if (str_starts_with((string) $from, '_')) {
                continue; // kunci catatan, mis. "_catatan"
            }
            $map[strtoupper(trim((string) $from))] = strtoupper(trim((string) $to));
        }

        return $map;
    }
}
