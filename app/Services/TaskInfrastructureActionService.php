<?php

namespace App\Services;

use App\Enums\TaskType;
use App\Models\FopTask;
use App\Models\InfrastructureCable;
use App\Models\InventoryRoll;
use App\Models\InventorySerial;
use App\Models\Item;
use App\Models\NetworkNode;
use App\Models\NetworkNodePort;
use App\Models\Task;
use App\Models\TaskInfrastructureAction;
use App\Models\User;
use App\Support\InfrastructureCutover;
use App\Support\InfrastructureLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Satu jalur tulis aksi laporan O-REQ/INFR-REQ (baris aksi jamak DAN form
 * tunggal lama yang dikonversi controller ke baris). Setiap baris:
 *
 * 1. Lokasi kerja akhir ditentukan `InfrastructureReportLocationParser`
 *    (dropdown bertingkat) atau, untuk baris format lama, `network_node_id`
 *    — keduanya lalu wajib lolos irisan scope (aktor ∩ Cabang task ∩ subtree).
 * 2. SN lama, SN baru, port, dan target sambungan diperiksa terhadap
 *    lokasi/scope yang sama. Kabel (ADHOC-326) punya aksi sendiri
 *    (`cable_*`): lokasinya ujung A kabel, ujung B dicek setelah adopsi —
 *    isian "ujung sambungan" per laporan sudah dihapus.
 * 3. `action_key` + `mutation_hash` menjaga idempotensi; satu baris gagal =
 *    seluruh laporan rollback (pemanggil membungkus transaksi).
 *
 * O-REQ inspeksi nonjaringan boleh tanpa lokasi.
 */
class TaskInfrastructureActionService
{
    /** @var list<string> */
    private const COMMON_FIELDS = ['action_type', ...InfrastructureReportLocationParser::LEVELS, 'network_node_id'];

    /** Aksi per ruas kabel (ADHOC-326). */
    public const CABLE_ACTIONS = ['cable_install', 'cable_repair', 'cable_dismantle'];

    /**
     * Semua jenis tindakan laporan + label untuk FOP (rencana kerja,
     * ADHOC-330). Label HARUS sama dengan `actionNames` di
     * resources/js/task-infrastructure-report.js — FOP dan teknisi
     * menyebut tindakan yang sama dengan kata yang sama.
     *
     * @var array<string, string>
     */
    public const ACTION_LABELS = [
        'inspect' => 'Periksa lokasi',
        'install' => 'Pasang barang jaringan',
        'retrieve' => 'Cabut perangkat ber-SN',
        'replace' => 'Ganti perangkat ber-SN',
        'port_connect' => 'Sambung port antar node',
        'port_release' => 'Lepas sambungan port',
        'cable_install' => 'Pasang kabel',
        'cable_repair' => 'Perbaikan kabel',
        'cable_dismantle' => 'Bongkar kabel',
    ];

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly NetworkPortAssignmentService $ports,
        private readonly InfrastructureReportLocationParser $parser,
        private readonly InfrastructureLocationResolver $resolver,
        private readonly FopTaskInfrastructureScopeService $scopes,
        private readonly NetworkNodeAttentionService $attention,
        private readonly InfrastructureCableService $cables,
        private readonly InfrastructureMaterialService $materials,
    ) {}

    /** @param array<int, array<string, mixed>> $rows */
    public function record(Task $task, FopTask $fopTask, array $rows, iterable $technicians, User $actor): void
    {
        if (! in_array($task->task_type, [TaskType::OREQ, TaskType::INFR], true)) {
            throw new InvalidArgumentException('Aksi infrastruktur hanya untuk O-REQ/INFR-REQ.');
        }
        $seen = [];
        $installedDeviceIds = [];
        foreach ($rows as $row) {
            $key = $row['action_key'];
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['infra_actions' => 'Kunci aksi berulang dalam laporan.']);
            }
            $seen[$key] = true;
            $mutation = $this->mutationOf($row);
            $hash = hash('sha256', json_encode($mutation, JSON_THROW_ON_ERROR));
            $existing = TaskInfrastructureAction::query()->where('task_id', $task->id)
                ->where('action_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->mutation_hash !== $hash) {
                    throw ValidationException::withMessages(['infra_actions' => 'Mutasi aksi lama berubah. Buat aksi koreksi baru.']);
                }
                $existing->update(['result_note' => $row['result_note'] ?? null]);

                continue;
            }
            $this->validateActionFields($mutation);

            $cable = null;
            if (in_array($mutation['action_type'], self::CABLE_ACTIONS, true)) {
                // Lokasi kabel = ujung A (pemasok) dari master kabel, bukan
                // dropdown baris — teknisi tidak memilih ujung lagi. Dropdown
                // lokasi yang ikut terkirim (warisan lokasi kerja) diabaikan.
                $cable = InfrastructureCable::query()->with(['endA.nodeType', 'endB.nodeType'])->findOrFail($mutation['infrastructure_cable_id']);
                $location = $this->resolver->forNode($cable->endA);
                $this->scopes->assertLocationInTaskScope($fopTask, $location, $actor);
            } else {
                $location = $this->locationOf($fopTask, $mutation, $actor);
            }
            if ($location === null && ($mutation['action_type'] !== 'inspect' || $task->task_type === TaskType::INFR)) {
                throw ValidationException::withMessages(['infra_actions' => 'Lokasi kerja wajib dipilih untuk aksi ini.']);
            }

            $deviceNodeId = $location?->ancestorId(InfrastructureLocation::NODE);
            $action = TaskInfrastructureAction::create([
                'task_id' => $task->id, 'fop_task_id' => $fopTask->id,
                'action_key' => $key, 'action_type' => $mutation['action_type'],
                ...$this->workColumns($location),
                'device_network_node_id' => $deviceNodeId,
                'work_latitude' => $mutation['work_latitude'] ?? null,
                'work_longitude' => $mutation['work_longitude'] ?? null,
                'work_location_snapshot' => $location?->snapshot(),
                'infrastructure_cable_id' => $cable?->id,
                'mutation_hash' => $hash, 'mutation' => $mutation,
                'scope_snapshot' => $fopTask->scope_snapshot ?? $this->scopes->rootFor($fopTask)->snapshot(),
                'result_note' => $row['result_note'] ?? null,
                'performed_by' => $actor->id, 'performed_at' => now(),
            ]);
            $transactionIds = $cable !== null
                ? $this->applyCable($mutation, $cable, $location, $fopTask, $technicians, $actor, $key)
                : $this->apply($mutation, $location, $fopTask, $technicians, $actor);
            foreach ($transactionIds as $id) {
                $action->transactions()->attach($id);
            }
            if ($deviceNodeId !== null && in_array($mutation['action_type'], NetworkNodeAttentionService::ACTION_TYPES, true)) {
                $installedDeviceIds[$deviceNodeId] = true;
            }
        }

        foreach (array_keys($installedDeviceIds) as $installedDeviceId) {
            $device = NetworkNode::query()->findOrFail($installedDeviceId);
            DB::afterCommit(fn () => $this->attention->notifyInstalled($device, $task, $actor));
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function mutationOf(array $row): array
    {
        $int = static fn (string $field): ?int => isset($row[$field]) && $row[$field] !== '' ? (int) $row[$field] : null;
        $float = static fn (string $field): ?float => isset($row[$field]) && $row[$field] !== '' ? (float) $row[$field] : null;

        $location = [];
        foreach (InfrastructureReportLocationParser::LEVELS as $level) {
            $location[$level] = isset($row[$level]) && $row[$level] !== ''
                ? ($row[$level] === InfrastructureReportLocationParser::NONE ? InfrastructureReportLocationParser::NONE : (int) $row[$level])
                : null;
        }

        return array_filter([
            'action_type' => $row['action_type'],
            ...$location,
            'network_node_id' => $int('network_node_id'),
            'serial_id' => $int('serial_id'),
            'old_serial_id' => $int('old_serial_id'),
            'item_id' => $int('item_id'),
            'qty' => $float('qty'),
            'roll_id' => $int('roll_id'),
            'meters' => $float('meters'),
            ...$this->rollEntriesOf($row),
            'returns' => $this->returnEntriesOf($row),
            'port_id' => $int('port_id'),
            'target_node_id' => $int('target_node_id'),
            'target_port_id' => $int('target_port_id'),
            'infrastructure_cable_id' => $int('infrastructure_cable_id'),
            'work_latitude' => $float('work_latitude'),
            'work_longitude' => $float('work_longitude'),
        ], static fn ($value) => $value !== null);
    }

    /**
     * Banyak roll dalam satu baris kabel (ADHOC-332 K5): satu tarikan kabel
     * bisa menghabiskan lebih dari satu roll, tiap roll tetap satu transaksi
     * ledger sendiri. Form mengirim `rolls[j][roll_id|meters]`.
     *
     * Satu entri dinormalkan ke `roll_id`/`meters` (bentuk lama) supaya hash
     * mutasi laporan yang sudah tersimpan tidak berubah — kirim ulang laporan
     * lama tetap idempoten. Dua entri atau lebih → `rolls`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function rollEntriesOf(array $row): array
    {
        $entries = [];
        foreach ((array) ($row['rolls'] ?? []) as $entry) {
            $rollId = isset($entry['roll_id']) && $entry['roll_id'] !== '' ? (int) $entry['roll_id'] : null;
            $meters = isset($entry['meters']) && $entry['meters'] !== '' ? (float) $entry['meters'] : null;
            if ($rollId !== null || $meters !== null) {
                $entries[] = ['roll_id' => $rollId, 'meters' => $meters];
            }
        }
        if ($entries === []) {
            return [];
        }
        if (isset($row['roll_id']) && $row['roll_id'] !== '') {
            throw ValidationException::withMessages(['infra_actions' => 'Roll kabel dikirim dalam dua format sekaligus.']);
        }

        return count($entries) === 1 ? $entries[0] : ['rolls' => $entries];
    }

    /**
     * Meter kembali per roll saat bongkar kabel. Kolom dibiarkan kosong =
     * tidak ada yang kembali dari roll itu.
     *
     * @param  array<string, mixed>  $row
     * @return list<array{roll_id: int, meters: float}>|null
     */
    private function returnEntriesOf(array $row): ?array
    {
        $entries = [];
        foreach ((array) ($row['returns'] ?? []) as $entry) {
            if (isset($entry['roll_id'], $entry['meters']) && $entry['meters'] !== '') {
                $entries[] = ['roll_id' => (int) $entry['roll_id'], 'meters' => (float) $entry['meters']];
            }
        }

        return $entries === [] ? null : $entries;
    }

    /** @param array<string, mixed> $row */
    private function validateActionFields(array $row): void
    {
        $specific = match ($row['action_type']) {
            'inspect' => ['port_id'],
            // Roll kabel TIDAK lagi lewat Pasang barang (ADHOC-326): meter
            // kabel wajib punya identitas kabel → aksi `cable_install`.
            'install' => ['serial_id', 'item_id', 'qty'],
            'retrieve' => ['old_serial_id'],
            'replace' => ['old_serial_id', 'serial_id'],
            'port_connect' => ['port_id', 'target_node_id', 'target_port_id'],
            'port_release' => ['port_id'],
            'cable_install', 'cable_repair' => ['infrastructure_cable_id', 'roll_id', 'meters', 'rolls', 'work_latitude', 'work_longitude'],
            'cable_dismantle' => ['infrastructure_cable_id', 'returns', 'work_latitude', 'work_longitude'],
            default => throw ValidationException::withMessages(['infra_actions' => 'Jenis aksi tidak dikenal.']),
        };
        if ($row['action_type'] === 'install' && isset($row['roll_id'])) {
            throw ValidationException::withMessages(['infra_actions' => 'Kabel dari roll dicatat lewat tindakan "Pasang kabel" supaya meter tercatat di kabelnya.']);
        }
        if (array_diff(array_keys($row), [...self::COMMON_FIELDS, ...$specific]) !== []) {
            throw ValidationException::withMessages(['infra_actions' => 'Isian aksi tidak sesuai dengan jenis tindakan.']);
        }
        if (in_array($row['action_type'], ['retrieve', 'replace'], true) && ! isset($row['old_serial_id'])) {
            throw ValidationException::withMessages(['infra_actions' => 'SN lama wajib dipilih untuk cabut atau ganti.']);
        }
        if (in_array($row['action_type'], ['port_connect', 'port_release'], true) && ! isset($row['port_id'])) {
            throw ValidationException::withMessages(['infra_actions' => 'Port asal wajib dipilih.']);
        }
        if ($row['action_type'] === 'port_connect' && (! isset($row['target_node_id']) || ! isset($row['target_port_id']))) {
            throw ValidationException::withMessages(['infra_actions' => 'Node dan port tujuan wajib dipilih.']);
        }
        if (isset($row['qty']) !== isset($row['item_id']) || isset($row['meters']) !== isset($row['roll_id'])) {
            throw ValidationException::withMessages(['infra_actions' => 'Jumlah harus mengikuti barang qty atau roll yang dipilih.']);
        }
        if ($row['action_type'] === 'install' && count(array_intersect(['serial_id', 'item_id', 'roll_id'], array_keys($row))) !== 1) {
            throw ValidationException::withMessages(['infra_actions' => 'Pemasangan wajib memilih tepat satu barang.']);
        }
        if ($row['action_type'] === 'replace' && ! isset($row['serial_id'])) {
            throw ValidationException::withMessages(['infra_actions' => 'Ganti aset wajib memilih SN baru.']);
        }
        if (in_array($row['action_type'], self::CABLE_ACTIONS, true) && ! isset($row['infrastructure_cable_id'])) {
            throw ValidationException::withMessages(['infra_actions' => 'Pilih kabel yang dikerjakan.']);
        }
        if ($row['action_type'] === 'cable_install' && ! isset($row['roll_id']) && ! isset($row['rolls'])) {
            throw ValidationException::withMessages(['infra_actions' => 'Pasang kabel wajib memilih roll dan meter yang dipakai.']);
        }
        if (isset($row['rolls'])) {
            $rollIds = array_column($row['rolls'], 'roll_id');
            foreach ($row['rolls'] as $entry) {
                if ($entry['roll_id'] === null || ($entry['meters'] ?? 0) <= 0) {
                    throw ValidationException::withMessages(['infra_actions' => 'Tiap roll kabel wajib diisi berpasangan dengan meternya.']);
                }
            }
            if (count($rollIds) !== count(array_unique($rollIds))) {
                throw ValidationException::withMessages(['infra_actions' => 'Roll yang sama dicatat dua kali dalam satu tindakan kabel — gabungkan meternya.']);
            }
        }
        if (isset($row['returns'])) {
            $returnedRollIds = array_column($row['returns'], 'roll_id');
            if (count($returnedRollIds) !== count(array_unique($returnedRollIds)) || min(array_column($row['returns'], 'meters')) <= 0) {
                throw ValidationException::withMessages(['infra_actions' => 'Meter kembali diisi sekali per roll dan harus lebih dari nol.']);
            }
        }
        if (isset($row['work_latitude']) !== isset($row['work_longitude'])) {
            throw ValidationException::withMessages(['infra_actions' => 'Latitude dan longitude diisi berpasangan.']);
        }
        if (isset($row['work_latitude']) && (abs($row['work_latitude']) > 90 || abs($row['work_longitude']) > 180)) {
            throw ValidationException::withMessages(['infra_actions' => 'Koordinat tidak valid.']);
        }
    }

    /**
     * @param  array<string, mixed>  $mutation
     */
    private function locationOf(FopTask $fopTask, array $mutation, User $actor): ?InfrastructureLocation
    {
        if (InfrastructureReportLocationParser::hasLocationInput($mutation)) {
            if (isset($mutation['network_node_id'])) {
                throw ValidationException::withMessages(['infra_actions' => 'Pilih lokasi lewat dropdown bertingkat atau node lama, bukan keduanya.']);
            }

            return $this->parser->parse($fopTask, $mutation, $actor);
        }

        if (! isset($mutation['network_node_id'])) {
            return null;
        }

        // Format baris lama (satu node) — guard scope SAMA dengan dropdown.
        // Ditutup bersama jalur lama lain setelah cutover (§16.4 #4).
        InfrastructureCutover::assertLegacyWriteAllowed('infra_actions', 'Lokasi berupa titik jaringan tunggal');
        $node = NetworkNode::query()->lockForUpdate()->findOrFail($mutation['network_node_id']);
        $location = $this->resolver->forNode($node);
        $this->scopes->assertLocationInTaskScope($fopTask, $location, $actor);

        return $location;
    }

    /**
     * @return array{work_pop_id: ?int, network_node_id: ?int, work_infrastructure_slot_id: ?int, work_infrastructure_port_id: ?int}
     */
    private function workColumns(?InfrastructureLocation $location): array
    {
        return [
            'work_pop_id' => in_array($location?->kind, [InfrastructureLocation::POP, InfrastructureLocation::MINI_POP], true) ? $location->id : null,
            'network_node_id' => $location?->kind === InfrastructureLocation::NODE ? $location->id : null,
            'work_infrastructure_slot_id' => $location?->kind === InfrastructureLocation::SLOT ? $location->id : null,
            'work_infrastructure_port_id' => $location?->kind === InfrastructureLocation::PORT ? $location->id : null,
        ];
    }

    /**
     * Aksi ruas kabel (ADHOC-326). Meter roll tercatat sebagai saldo KABEL
     * (`consumeInfrastructureRoll(..., cable:)`), transaksi lokasinya ujung A.
     * Ujung B dicek terhadap area task SESUDAH adopsi: kabel A → B yang
     * menjadikan B anak A membawa B masuk area yang FOP pilih (pola sama
     * dengan Sambung Port ODP, ADHOC-325).
     *
     * @param  array<string, mixed>  $row
     * @return array<int, int>
     */
    private function applyCable(array $row, InfrastructureCable $cable, InfrastructureLocation $location, FopTask $fopTask, iterable $technicians, User $actor, string $actionKey): array
    {
        if ($row['action_type'] === 'cable_install') {
            $this->cables->install($cable, $actor);
        } elseif ($row['action_type'] === 'cable_repair') {
            $this->cables->repair($cable, $actor);
        } else {
            $this->cables->dismantle($cable, $actor);
        }

        $this->scopes->assertLocationInTaskScope($fopTask, $this->resolver->forNode($cable->endB()->firstOrFail()), $actor);

        // Bongkar: hanya meter yang dilaporkan kembali yang keluar dari kabel;
        // sisanya tetap tercatat di sana.
        if ($row['action_type'] === 'cable_dismantle') {
            return array_merge([], ...array_map(fn (array $entry): array => $this->materials->retrieveFromCable(
                $cable, $entry['roll_id'], $entry['meters'], $fopTask, $actor, $actionKey,
            ), $row['returns'] ?? []));
        }

        // Meter roll lama di kabel ini TIDAK disentuh: saldo kabel per roll
        // (`infrastructure_balances` lokasi `cable:{id}`) hanya ditambah, jadi
        // perbaikan/penambahan kabel tidak menghapus jejak roll sebelumnya.
        $entries = $row['rolls'] ?? (isset($row['roll_id']) ? [['roll_id' => $row['roll_id'], 'meters' => $row['meters'] ?? 0]] : []);

        return array_map(fn (array $entry): int => $this->inventory->consumeInfrastructureRoll(
            InventoryRoll::findOrFail($entry['roll_id']), $entry['meters'],
            $location, $technicians, $fopTask, $actor, cable: $cable,
        )->id, $entries);
    }

    /** @param array<string, mixed> $row
     * @return array<int, int>
     */
    private function apply(array $row, ?InfrastructureLocation $location, FopTask $fopTask, iterable $technicians, User $actor): array
    {
        $type = $row['action_type'];
        $node = $location?->kind === InfrastructureLocation::NODE ? NetworkNode::query()->with('nodeType')->findOrFail($location->id) : null;

        if ($type === 'inspect') {
            if (isset($row['port_id']) && NetworkNodePort::findOrFail($row['port_id'])->network_node_id !== $node?->id) {
                throw new InvalidArgumentException('Port pemeriksaan bukan milik node.');
            }

            return [];
        }
        if (in_array($type, ['port_connect', 'port_release'], true)) {
            if ($node === null) {
                throw ValidationException::withMessages(['infra_actions' => 'Sambung/lepas port ODP memerlukan lokasi node.']);
            }
            $port = NetworkNodePort::findOrFail($row['port_id'] ?? 0);
            if ($port->network_node_id !== $node->id) {
                throw new InvalidArgumentException('Port bukan milik node aksi.');
            }
            if ($type === 'port_connect') {
                $target = NetworkNode::query()->with('nodeType')->findOrFail($row['target_node_id'] ?? 0);
                if (self::canAdoptOdp($node, $target)) {
                    // ODP bertingkat (ADHOC-325): kabel dari port ODP A ke
                    // ODP B = B kini disuplai A, jadi induknya ikut pindah ke
                    // A. Dulu ditolak "Node tujuan harus anak langsung", dan
                    // Master Node juga melarang ODP di bawah ODP — kasus
                    // TASK-20261124-000327 tak bisa dicatat di area mana pun.
                    // Lewat `move()` supaya penjaga siklus, scope Cabang
                    // aktor, dan audit pindah node tetap satu jalur.
                    app(NetworkNodeService::class)->move($target, $node, null, $actor);
                    $target = NetworkNode::query()->with('nodeType')->findOrFail($target->id);
                }
                // Dicek SESUDAH pindah: ODP B di luar area (mis. area = ODP A)
                // masuk area karena kini anak A — itu yang FOP maksud saat
                // memilih "kerja di ODP A".
                $this->scopes->assertLocationInTaskScope($fopTask, $this->resolver->forNode($target), $actor);
                $targetPort = NetworkNodePort::findOrFail($row['target_port_id']);
                $this->ports->assignNode($port, $target, $actor, $targetPort);
            } else {
                if (! $port->activeAssignment()->exists()) {
                    throw new InvalidArgumentException('Port tidak sedang tersambung.');
                }
                $this->ports->release($port, $actor, 'Laporan '.$fopTask->task_number);
            }

            return [];
        }
        if (! in_array($type, ['install', 'retrieve', 'replace'], true) || $location === null) {
            throw new InvalidArgumentException('Jenis aksi infrastruktur tidak valid.');
        }

        $ids = [];
        if (in_array($type, ['retrieve', 'replace'], true)) {
            // SN lama wajib terpasang TEPAT di lokasi aksi — bukan di saudara
            // atau induknya (§10.4 poin 2).
            $ids[] = $this->inventory->retrieveSerialFromLocation(
                InventorySerial::findOrFail($row['old_serial_id'] ?? 0), $fopTask, $actor, expectedLocation: $location
            )->id;
        }
        if (in_array($type, ['install', 'replace'], true)) {
            if ($node?->nodeType?->code === 'olt_card') {
                // Sisa jalur kartu-sebagai-node. Pemilihan Slot (`olt_slots`) dibuang di
                // Task 14: Slot kini node sendiri, tidak ada lagi kartu yang "dipasang ke slot".
                if (! isset($row['serial_id'])) {
                    throw ValidationException::withMessages(['infra_actions' => 'Kartu OLT wajib memakai SN aset kartu.']);
                }
            }
            if (isset($row['serial_id'])) {
                $ids[] = $this->inventory->deploySerialAt(
                    InventorySerial::findOrFail($row['serial_id']), $location, $fopTask, $technicians, $actor
                )->id;
            } else {
                foreach ($this->inventory->deployQuantityAt(
                    $technicians, Item::findOrFail($row['item_id']), $row['qty'] ?? 0, $location, $fopTask, $actor
                ) as $lot) {
                    $ids[] = $lot['transaction_id'];
                }
            }
        }

        return $ids;
    }

    /**
     * Sambung port ODP → ODP yang belum jadi anaknya boleh memindah induk
     * tujuan bila: keduanya ODP, satu PON pemasok, tujuan bukan leluhur
     * asal (anti siklus), dan tujuan belum disuplai port lain. Syarat yang
     * sama ditampilkan sebagai calon tujuan di form laporan
     * (`InfrastructureLocationOptionsService::cascadeTargetsFor()`).
     */
    public static function canAdoptOdp(NetworkNode $source, NetworkNode $target): bool
    {
        if ($target->parent_id === $source->id || $target->id === $source->id) {
            return false;
        }
        if ($source->nodeType?->code !== 'odp' || $target->nodeType?->code !== 'odp') {
            return false;
        }
        $pon = $source->uplinkPon();
        if ($pon === null || $target->uplinkPon()?->id !== $pon->id) {
            return false;
        }

        // Siklus, "sudah disuplai port/kabel lain" — satu penjaga bersama
        // ruas kabel (ADHOC-326), bukan salinan kedua.
        return InfrastructureCableService::canAdopt($source, $target);
    }
}
