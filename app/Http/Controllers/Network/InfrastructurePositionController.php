<?php

namespace App\Http\Controllers\Network;

use App\Enums\InfrastructureRecordStatus;
use App\Enums\InfrastructureSlotKind;
use App\Enums\SerialStatus;
use App\Http\Controllers\Concerns\RedirectsToMasterNode;
use App\Http\Controllers\Controller;
use App\Models\InfrastructureConnection;
use App\Models\InventorySerial;
use App\Models\InventoryTransaction;
use App\Models\NetworkNode;
use App\Models\NetworkNodeType;
use App\Models\TaskInfrastructureAction;
use App\Services\EffectiveAccessService;
use App\Services\InfrastructureConnectionService;
use App\Services\InfrastructureLocationResolver;
use App\Services\InfrastructurePositionService;
use App\Services\PonCapacityService;
use App\Support\InfrastructureLocation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Detail & aksi kontekstual posisi kanonis (Task 10, §5 "Aksi tambah
 * mengikuti konteks"): perangkat → tambah Slot, Slot → tambah PON/Port,
 * PON → hubungkan ODP. Detail hanya baca (tanpa mutasi). Semua aksi tulis
 * redirect balik ke halaman Detail (PRG) dan memeriksa Region scope aktor
 * lewat rantai lokasi.
 *
 * `{slot}`/`{port}` adalah `NetworkNode` biasa sejak Task 2 (bukan lagi
 * tabel `infrastructure_slots`/`infrastructure_ports` yang sudah dihapus) —
 * route-model-binding implisit cuma mencocokkan `id`, jadi tipenya WAJIB
 * diverifikasi manual di sini (`isSlot()`/`isPort()`). Tanpa ini, memasukkan
 * id ODP/OLT biasa ke `/network/infrastructure-slots/{id}` akan lolos
 * binding dan baru gagal di tempat lain dengan pesan yang membingungkan —
 * harus 404 di titik masuk.
 */
class InfrastructurePositionController extends Controller
{
    use RedirectsToMasterNode;

    public function __construct(
        private readonly EffectiveAccessService $access,
        private readonly InfrastructureLocationResolver $resolver,
    ) {}

    public function showSlot(NetworkNode $slot): View
    {
        abort_unless($slot->isSlot(), 404);
        $location = $this->authorizeLocation($this->resolver->forSlot($slot));
        $slot->load('nodeType', 'parent');
        $connections = app(InfrastructureConnectionService::class);

        return view('network.positions.slot', [
            'slot' => $slot,
            'location' => $location,
            'ports' => $slot->positionPorts()->get()->map(fn (NetworkNode $port): array => [
                'port' => $port,
                'occupancy' => $port->isPon() ? null : $connections->occupancyOf($port)->label(),
            ]),
            'directAssets' => $this->directSerials('current_infrastructure_slot_id', $slot->id),
            'history' => $this->history('infrastructure_slot_id', $slot->id),
            'actions' => TaskInfrastructureAction::query()->where('work_infrastructure_slot_id', $slot->id)->with('technician')->latest('id')->limit(20)->get(),
            'canManage' => auth()->user()->hasPermission('network_nodes.update'),
        ]);
    }

    public function showPort(NetworkNode $port, PonCapacityService $capacity): View
    {
        abort_unless($port->isPort(), 404);
        $location = $this->authorizeLocation($this->resolver->forPort($port));
        $port->load('nodeType', 'parent.parent');
        $connections = $port->isPon()
            ? collect()
            : InfrastructureConnection::query()
                ->where(fn ($query) => $query->where('source_infrastructure_port_id', $port->id)->orWhere('target_infrastructure_port_id', $port->id))
                ->with('targetNode', 'targetPort.parent.parent', 'sourcePort.parent.parent')->orderByDesc('active_key')->latest('id')->get()
                ->filter(fn (InfrastructureConnection $connection): bool => $this->canAccessConnection($connection))->values();

        return view('network.positions.port', [
            'port' => $port,
            'location' => $location,
            'occupancy' => $port->isPon() ? null : app(InfrastructureConnectionService::class)->occupancyOf($port)->label(),
            // ODP->PON tidak lagi lewat sambungan (Task 9): kapasitas PON
            // murni dihitung dari ODP anak langsung (`parent_id`).
            'capacity' => $port->isPon() ? $capacity->summary($port) : null,
            'connections' => $connections,
            'directAssets' => $this->directSerials('current_infrastructure_port_id', $port->id),
            'history' => $this->history('infrastructure_port_id', $port->id),
            'actions' => TaskInfrastructureAction::query()->where('work_infrastructure_port_id', $port->id)->with('technician')->latest('id')->limit(20)->get(),
            'canManage' => auth()->user()->hasPermission('network_nodes.update'),
            // ODP = anak langsung PON (`parent_id`, rancangan §2.4). Hanya
            // anak PON INI — scope-nya ikut PON yang sudah lolos
            // `authorizeLocation()` di atas, tidak ada ODP region lain yang
            // bisa ikut tampil.
            // ODP bertingkat (ADHOC-325) ikut tampil: subtree lewat `path`,
            // urut jalur supaya ODP B tepat di bawah ODP A pemasoknya.
            'odps' => $port->isPon()
                ? NetworkNode::query()->odpsOfPon($port)->with('nodeType', 'parent')
                    ->withCount(['ports', 'ports as used_ports_count' => fn ($query) => $query->where('is_used', true)])
                    ->orderBy('path_label')->orderBy('code')->get()
                : collect(),
            'odpTypeId' => $port->isPon() ? NetworkNodeType::query()->where('code', 'odp')->where('is_active', true)->value('id') : null,
            'canCreateNode' => auth()->user()->hasPermission('network_nodes.create'),
        ]);
    }

    public function storeSlot(Request $request, NetworkNode $node, InfrastructurePositionService $positions): RedirectResponse
    {
        $this->authorizeLocation($this->resolver->forNode($node));
        // `code` = Kode Titik manual (opsional; kosong = otomatis dari induk).
        // Nama tetap diturunkan service; `label` kiriman tidak diterima.
        $validated = $request->validate([
            'number' => ['required', 'integer', 'min:1', 'max:999'],
            'code' => ['nullable', 'string', 'max:120'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'is_logical' => ['nullable', 'boolean'],
        ]);

        $this->domain(fn () => $positions->createSlot($node, (int) $validated['number'], [
            'code' => $validated['code'] ?? null,
            'capacity' => $validated['capacity'] ?? null,
            'is_logical' => (bool) ($validated['is_logical'] ?? false),
            'status' => InfrastructureRecordStatus::TERVERIFIKASI,
        ]), 'number');

        return $this->redirectToNodeContext($request, redirect()->route('network.nodes.show', $node)->with('success', "Slot {$validated['number']} ditambahkan."), $node->id);
    }

    public function updateDeviceCapacity(Request $request, NetworkNode $node, InfrastructurePositionService $positions): RedirectResponse
    {
        $this->authorizeLocation($this->resolver->forNode($node));
        $validated = $request->validate(['capacity' => ['required', 'integer', 'min:1', 'max:1000']]);
        $positions->updateDeviceCapacity($node, (int) $validated['capacity'], $request->user());

        return $this->redirectToNodeContext($request, redirect()->route('network.nodes.show', $node)->with('success', 'Kapasitas slot perangkat diperbarui.'));
    }

    public function updateSlotCapacity(Request $request, NetworkNode $slot, InfrastructurePositionService $positions): RedirectResponse
    {
        abort_unless($slot->isSlot(), 404);
        $this->authorizeLocation($this->resolver->forSlot($slot));
        $validated = $request->validate(['capacity' => ['required', 'integer', 'min:1', 'max:9999']]);
        $positions->updateSlotCapacity($slot, (int) $validated['capacity'], $request->user());

        return $this->redirectToNodeContext($request, redirect()->route('network.infrastructure-slots.show', $slot)->with('success', 'Kapasitas slot diperbarui.'));
    }

    /**
     * Edit satu form Slot/PON/Port Switch (nomor + kapasitas + Red Zone).
     * `{position}` = NetworkNode bertipe Slot atau Port; tipe diverifikasi
     * manual, scope Region lewat rantai lokasi (resolver).
     */
    public function updatePosition(Request $request, NetworkNode $position, InfrastructurePositionService $positions): RedirectResponse
    {
        abort_unless($position->isPosition(), 404);
        $this->authorizeLocation($position->isSlot() ? $this->resolver->forSlot($position) : $this->resolver->forPort($position));

        $hasCapacity = $position->isSlot() || $position->isPon();
        $validated = $request->validate([
            'number' => ['required', 'integer', 'min:1', 'max:999'],
            'code' => ['nullable', 'string', 'max:120'],
            'capacity' => [$hasCapacity ? 'required' : 'prohibited', 'integer', 'min:1', $position->isSlot() ? 'max:9999' : 'max:100000'],
            'red_zone_threshold' => [$position->isPon() ? 'required' : 'prohibited', 'integer', 'min:1', 'max:100'],
        ]);

        $positions->updatePosition($position, $validated, $request->user());

        $route = $position->isSlot() ? 'network.infrastructure-slots.show' : 'network.infrastructure-ports.show';

        return $this->redirectToNodeContext($request, redirect()->route($route, $position)->with('success', $position->refresh()->displayName().' diperbarui.'));
    }

    public function storePort(Request $request, NetworkNode $slot, InfrastructurePositionService $positions): RedirectResponse
    {
        abort_unless($slot->isSlot(), 404);
        $this->authorizeLocation($this->resolver->forSlot($slot));
        $isPon = $slot->slotKind() === InfrastructureSlotKind::OLT;
        $validated = $request->validate([
            'number' => ['required', 'integer', 'min:1', 'max:999'],
            'code' => ['nullable', 'string', 'max:120'],
            'capacity' => [$isPon ? 'nullable' : 'prohibited', 'integer', 'min:1', 'max:100000'],
            'red_zone_threshold' => [$isPon ? 'nullable' : 'prohibited', 'integer', 'min:1', 'max:100'],
        ]);

        $this->domain(fn () => $positions->createPort($slot, (int) $validated['number'], [
            'code' => $validated['code'] ?? null,
            'capacity' => isset($validated['capacity']) ? (int) $validated['capacity'] : null,
            'red_zone_threshold' => isset($validated['red_zone_threshold']) ? (int) $validated['red_zone_threshold'] : null,
            'status' => InfrastructureRecordStatus::TERVERIFIKASI,
        ]), 'number');

        return $this->redirectToNodeContext($request, redirect()->route('network.infrastructure-slots.show', $slot)->with('success', $slot->slotKind()->portKind()->label()." {$validated['number']} ditambahkan."), $slot->id);
    }

    /**
     * Sambungan non-pohon (§3 rancangan): HANYA Port Switch -> Port Switch /
     * node lain / label — ODP->PON sudah murni `parent_id` sejak Task 9, jadi
     * PON ditolak sebagai sumber oleh `InfrastructureConnectionService`
     * sendiri (satu sumber kebenaran, tidak diduplikasi jadi guard di sini).
     */
    public function connect(Request $request, NetworkNode $port, InfrastructureConnectionService $connections): RedirectResponse
    {
        abort_unless($port->isPort(), 404);
        $this->authorizeLocation($this->resolver->forPort($port));
        $validated = $request->validate([
            'target_network_node_id' => ['nullable', 'integer', Rule::exists('network_nodes', 'id')],
            'target_infrastructure_port_id' => ['nullable', 'integer', Rule::exists('network_nodes', 'id')],
            'target_label' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $target = isset($validated['target_network_node_id']) ? NetworkNode::findOrFail($validated['target_network_node_id']) : null;
        if ($target !== null) {
            $this->authorizeLocation($this->resolveOr422(fn () => $this->resolver->forNode($target), 'target_network_node_id'));
        }

        $targetPort = isset($validated['target_infrastructure_port_id']) ? NetworkNode::findOrFail($validated['target_infrastructure_port_id']) : null;
        if ($targetPort !== null) {
            // Id node yang bukan PON/Port Switch (atau belum tertambat) adalah
            // input salah dari klien → 422 berpesan, bukan 500 dari resolver.
            $this->authorizeLocation($this->resolveOr422(fn () => $this->resolver->forPort($targetPort), 'target_infrastructure_port_id'));
        }

        $this->domain(fn () => $connections->connect($port, $request->user(), targetNode: $target, targetPort: $targetPort,
            targetLabel: $validated['target_label'] ?? null, verified: true, notes: $validated['notes'] ?? null),
            'target_network_node_id');

        return redirect()->route('network.infrastructure-ports.show', $port)->with('success', 'Sambungan dicatat.');
    }

    public function verifyConnection(Request $request, InfrastructureConnection $connection, InfrastructureConnectionService $connections): RedirectResponse
    {
        abort_unless($this->canAccessConnection($connection), 403);
        $this->domain(fn () => $connections->verify($connection, $request->user()), 'connection');

        return redirect()->route('network.infrastructure-ports.show', $connection->source_infrastructure_port_id)->with('success', 'Sambungan diverifikasi.');
    }

    public function releaseConnection(Request $request, InfrastructureConnection $connection, InfrastructureConnectionService $connections): RedirectResponse
    {
        abort_unless($this->canAccessConnection($connection), 403);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->domain(fn () => $connections->release($connection, $request->user(), $validated['reason']), 'reason');

        return redirect()->route('network.infrastructure-ports.show', $connection->source_infrastructure_port_id)->with('success', 'Sambungan dilepas; histori tetap tersimpan.');
    }

    private function authorizeLocation(InfrastructureLocation $location): InfrastructureLocation
    {
        abort_unless($this->canAccessLocation($location), 403);

        return $location;
    }

    private function canAccessLocation(InfrastructureLocation $location): bool
    {
        $user = auth()->user();
        if ($this->access->hasAllPopAccess($user)) {
            return true;
        }

        $popId = $location->deepestPopId();

        return $popId !== null && in_array($popId, $this->access->getAllowedPopIds($user), true);
    }

    private function canAccessConnection(InfrastructureConnection $connection): bool
    {
        if (! $this->canAccessLocation($this->resolver->forPort($connection->sourcePort))) {
            return false;
        }
        if ($connection->targetNode !== null && ! $this->canAccessLocation($this->resolver->forNode($connection->targetNode))) {
            return false;
        }

        return $connection->targetPort === null || $this->canAccessLocation($this->resolver->forPort($connection->targetPort));
    }

    /**
     * @return Collection<int, InventorySerial>
     */
    private function directSerials(string $column, int $id)
    {
        return InventorySerial::query()->with('item')->where('status', SerialStatus::DEPLOYED->value)->where($column, $id)->orderBy('serial_number')->get();
    }

    /**
     * @return Collection<int, InventoryTransaction>
     */
    private function history(string $suffix, int $id)
    {
        return InventoryTransaction::query()
            ->where(fn ($query) => $query->where("to_{$suffix}", $id)->orWhere("from_{$suffix}", $id))
            ->with('item', 'serial', 'fopTask', 'createdBy')->latest('id')->limit(30)->get();
    }

    /**
     * @param  callable(): InfrastructureLocation  $resolve
     */
    private function resolveOr422(callable $resolve, string $field): InfrastructureLocation
    {
        try {
            return $resolve();
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }

    private function domain(callable $callback, string $field): mixed
    {
        try {
            return $callback();
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }
}
