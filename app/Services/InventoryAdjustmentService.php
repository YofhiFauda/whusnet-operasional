<?php

namespace App\Services;

use App\Enums\CustodyStatus;
use App\Enums\DeviceOwnership;
use App\Enums\InventoryTransactionType;
use App\Enums\ItemCondition;
use App\Enums\RollStatus;
use App\Enums\SerialStatus;
use App\Models\InventoryBalance;
use App\Models\InventoryRoll;
use App\Models\InventorySerial;
use App\Models\InventoryTransaction;
use App\Models\Item;
use App\Models\Pop;
use App\Models\TechnicianCustody;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Koreksi stok non-alur-normal: LOST/DAMAGED/SCRAPPED/opname. `$reason` WAJIB
 * diisi buat semuanya (kontrol-anti-manipulasi.md §1-2).
 *
 * TANPA gerbang approval bertingkat (`PENDING_APPROVAL` + threshold nominal)
 * — keputusan eksplisit user: masih rancangan awal, threshold nominal belum
 * bisa ditentukan tanpa data operasional riil. Monitoring buat sekarang
 * berbasis STATUS BARANG yang tercatat di ledger (visible di Dashboard HQ),
 * bukan gerbang pre-approval. Lihat kontrol-anti-manipulasi.md §1 (revisi).
 */
class InventoryAdjustmentService
{
    private function assertOperationalItem(int $itemId): void
    {
        if (Item::findOrFail($itemId)->isNonOperational()) {
            throw new InvalidArgumentException('Barang nonoperasional tidak memakai penyesuaian atau opsi selisih stok.');
        }
    }

    /**
     * Kategori `reason` terarah (Fase 2 P1, kontrol-anti-manipulasi.md §2) —
     * dropdown di UI, BUKAN enum baru (keputusan eksplisit di
     * fase-2-adaptasi-wms.md: "supaya bisa direkap terpisah, tanpa nambah
     * enum baru"). Cuma kategori KERUGIAN (`lost`, `damaged`) yang mewajibkan
     * bukti fisik — `quarantine` cuma status tahan sementara (bukan klaim
     * rugi), `shrinkage_on_return`/`stock_opname_diff` levelnya beda (custody
     * partial-return / opname saldo gudang, bukan barang yang HILANG dari
     * teknisi tertentu).
     */
    public const REASON_CATEGORIES = [
        'lost' => 'Hilang',
        'damaged' => 'Rusak',
        'quarantine' => 'Ditahan / Dicek Ulang (Quarantine)',
        'shrinkage_on_return' => 'Selisih Saat Return',
        'stock_opname_diff' => 'Selisih Stock Opname',
    ];

    /**
     * Kategori yang WAJIB bukti fisik — klaim kerugian nyata, beda dari
     * quarantine (status sementara) atau selisih administratif. Public —
     * dipakai juga `WarehouseDamagedStockController` buat filter tab
     * Custody di halaman "Barang Rusak".
     */
    public const EVIDENCE_REQUIRED_REASONS = ['lost', 'damaged'];

    /**
     * `$qtyDelta` SIGNED — negatif buat kerugian/susut, positif buat
     * penemuan lebih saat opname. SATU-SATUNYA transaction type yang qty-nya
     * boleh negatif (ADJUSTMENT gak punya from/to natural kayak tipe lain,
     * jadi arah perubahan ditulis langsung di angkanya — §18 doc analisa
     * pertama, contoh "ADJUSTMENT -2").
     */
    public function adjustPopBalance(Pop $pop, int $itemId, float $qtyDelta, string $reason, User $actor, ?string $lotNo = null, ?string $notes = null): InventoryTransaction
    {
        $this->assertOperationalItem($itemId);
        $this->assertReason($reason);

        // `InventoryBalance` docblock: pop_id gak boleh mini_pop, ditegakkan
        // "di titik penulisan (Service)" — sebelumnya cuma RECEIVE/TRANSFER/
        // ISSUE yang nurut, Adjustment kelewat (ketauan audit 2026-09-02).
        if (! $pop->isWarehouse()) {
            throw new InvalidArgumentException("Adjustment cuma boleh ke Gudang Pusat/Region — {$pop->name} bertipe '{$pop->type}'.");
        }

        if ($qtyDelta == 0.0) {
            throw new InvalidArgumentException('Qty adjustment tidak boleh nol — itu bukan koreksi apa pun.');
        }

        // Kelompok H8, docs/plan/warehouse/rancangan-teknisi-pic-gudang-cabang.md:
        // adjustment level SALDO Region (beda dari adjustCustody/adjustSerialStatus/
        // adjustRollStatus di bawah yang nempel ke custody teknisi sendiri,
        // gak terikat region mana pun) dibatasi ke region penunjukan PIC.
        if ($actor->role?->code === 'pic_gudang' && ! $actor->isPicGudangOf($pop)) {
            throw new InvalidArgumentException(
                "Gudang {$pop->name} bukan gudang yang Anda kelola sebagai PIC Gudang."
            );
        }

        $lotNo = $lotNo ?? '';

        return DB::transaction(function () use ($pop, $itemId, $qtyDelta, $reason, $actor, $lotNo, $notes) {
            $balance = InventoryBalance::query()
                ->where('pop_id', $pop->id)
                ->where('item_id', $itemId)
                ->where('lot_no', $lotNo)
                ->lockForUpdate()
                ->first();

            $currentQty = (float) ($balance?->qty ?? 0);

            if ($currentQty + $qtyDelta < 0) {
                throw new InvalidArgumentException("Adjustment bikin stok jadi negatif: {$currentQty} + ({$qtyDelta}) < 0.");
            }

            if (! $balance) {
                $balance = InventoryBalance::create(['pop_id' => $pop->id, 'item_id' => $itemId, 'lot_no' => $lotNo, 'qty' => 0]);
            }

            $balance->increment('qty', $qtyDelta);

            return InventoryTransaction::create([
                'type' => InventoryTransactionType::ADJUSTMENT,
                'reference_number' => app(NumberSequenceService::class)->ledgerNumber('ADJ'),
                'item_id' => $itemId,
                'lot_no' => $lotNo === '' ? null : $lotNo,
                'qty' => $qtyDelta,
                'to_pop_id' => $pop->id,
                'reason' => $reason,
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);
        });
    }

    /**
     * Adjustment di custody teknisi (mis. kabel hilang dari yang dia bawa,
     * bukan dari stok gudang). Sama aturan signed delta.
     *
     * `$reason` WAJIB salah satu `self::REASON_CATEGORIES` (bukan teks bebas
     * lagi, Fase 2 P1) — kalau kategorinya `lost`/`damaged`,
     * `$evidenceFilePath` WAJIB terisi (kontrol-anti-manipulasi.md §2: "tanpa
     * foto, klaim gak bisa disetujui — guard di Service, bukan validasi UI
     * doang").
     */
    public function adjustCustody(TechnicianCustody $custody, float $qtyDelta, string $reason, User $actor, ?string $notes = null, ?string $evidenceFilePath = null): InventoryTransaction
    {
        $this->assertReasonCategory($reason);
        $this->assertEvidenceIfRequired($reason, $evidenceFilePath);

        if ($qtyDelta == 0.0) {
            throw new InvalidArgumentException('Qty adjustment tidak boleh nol.');
        }

        return DB::transaction(function () use ($custody, $qtyDelta, $reason, $actor, $notes, $evidenceFilePath) {
            $custody = TechnicianCustody::query()->lockForUpdate()->findOrFail($custody->id);
            $newRemaining = (float) $custody->qty_remaining + $qtyDelta;

            if ($newRemaining < 0) {
                throw new InvalidArgumentException("Adjustment bikin sisa custody jadi negatif: {$custody->qty_remaining} + ({$qtyDelta}) < 0.");
            }

            // Kalau sisa jadi 0 → CONSUMED, gak peduli status asal. Tapi
            // kalau sisa jadi POSITIF ("ditemukan lagi" pas opname) padahal
            // status asalnya RETURNED/CONSUMED (terminal — CustodyStatus
            // sendiri artinya "sisa fisik udah balik ke gudang"/"udah abis"),
            // status HARUS ditarik balik ke PARTIALLY_USED — dibiarkan
            // RETURNED/CONSUMED dgn qty_remaining>0 itu kombinasi yang gak
            // boleh ada (ketauan audit 2026-09-02).
            $newStatus = match (true) {
                $newRemaining <= 0 => CustodyStatus::CONSUMED,
                in_array($custody->status, [CustodyStatus::RETURNED, CustodyStatus::CONSUMED], true) => CustodyStatus::PARTIALLY_USED,
                default => $custody->status,
            };

            $custody->update([
                'qty_remaining' => $newRemaining,
                'status' => $newStatus,
            ]);

            return InventoryTransaction::create([
                'type' => InventoryTransactionType::ADJUSTMENT,
                'reference_number' => app(NumberSequenceService::class)->ledgerNumber('ADJ'),
                'item_id' => $custody->item_id,
                'lot_no' => $custody->lot_no,
                'qty' => $qtyDelta,
                'from_technician_id' => $custody->technician_id,
                'reason' => $reason,
                'notes' => $notes,
                'evidence_file_path' => $evidenceFilePath,
                'created_by' => $actor->id,
            ]);
        });
    }

    /**
     * Ubah status unit SERIALIZED ke LOST/DAMAGED/SCRAPPED/QUARANTINE —
     * SENGAJA cuma 4 tujuan itu yang diterima, bukan status bebas (transisi
     * ke INSTALLED/AVAILABLE/ISSUED lewat jalur masing-masing, bukan sini).
     * Lokasi (`current_pop_id`/`current_technician_id`) SENGAJA TIDAK
     * disentuh — "terakhir ada di mana" itu info forensik berharga, jangan
     * dihapus cuma karena status berubah jadi rusak/hilang.
     *
     * `$evidenceFilePath` WAJIB terisi buat transisi ke LOST/DAMAGED/SCRAPPED
     * (Fase 2 P1, kontrol-anti-manipulasi.md §2) — ketiganya klaim kerugian
     * nyata (SCRAPPED = write-off final, harus ada dasar foto juga).
     * QUARANTINE TETAP boleh tanpa foto — itu status tahan sementara buat
     * dicek, bukan klaim rugi.
     */
    public function adjustSerialStatus(InventorySerial $serial, SerialStatus $newStatus, string $reason, User $actor, ?string $notes = null, ?string $evidenceFilePath = null): InventoryTransaction
    {
        $this->assertReason($reason);

        $allowed = [SerialStatus::LOST, SerialStatus::DAMAGED, SerialStatus::SCRAPPED, SerialStatus::QUARANTINE];

        if (! in_array($newStatus, $allowed, true)) {
            throw new InvalidArgumentException('adjustSerialStatus() cuma buat LOST/DAMAGED/SCRAPPED/QUARANTINE — transisi status lain lewat Service masing-masing.');
        }

        $evidenceRequiredStatuses = [SerialStatus::LOST, SerialStatus::DAMAGED, SerialStatus::SCRAPPED];
        if (in_array($newStatus, $evidenceRequiredStatuses, true) && blank($evidenceFilePath)) {
            throw new InvalidArgumentException("Transisi ke {$newStatus->label()} wajib disertai bukti fisik (foto kondisi barang / BAP kehilangan) — kontrol-anti-manipulasi.md §2.");
        }

        // SCRAPPED = write-off final, gak ada transisi keluar dari situ —
        // sebelumnya SN yang udah SCRAPPED bisa "diadjust lagi" jadi LOST,
        // bolak-balik status yang harusnya udah selesai (ketauan audit
        // 2026-09-02). Status sama juga ditolak, itu bukan koreksi apa pun.
        return DB::transaction(function () use ($serial, $newStatus, $reason, $actor, $notes, $evidenceFilePath) {
            $serial = InventorySerial::query()->lockForUpdate()->findOrFail($serial->id);

            if ($serial->status === SerialStatus::SCRAPPED) {
                throw new InvalidArgumentException("SN {$serial->serial_number} udah SCRAPPED (write-off final) — gak bisa diubah status lagi.");
            }

            if ($serial->status === $newStatus) {
                throw new InvalidArgumentException("SN {$serial->serial_number} udah berstatus {$newStatus->value} — gak ada perubahan buat dicatat.");
            }

            $updates = ['status' => $newStatus];

            // Serial yang lagi INSTALLED di pelanggan ditarik status lost/
            // damaged/scrapped/quarantine — `customer_id`/`fop_task_id`/
            // `installed_at` dikosongkan karena udah gak lagi BENERAN
            // terpasang di sana (beda dari current_pop_id/current_technician_id
            // yang SENGAJA dibiarkan di semua jalur lain sbg jejak "terakhir
            // ada di mana" — customer_id kalau dibiarkan nyangkut nyesatkan,
            // seolah masih aktif terpasang padahal statusnya udah bukan).
            if ($serial->status === SerialStatus::INSTALLED) {
                $updates['customer_id'] = null;
                $updates['fop_task_id'] = null;
                $updates['installed_at'] = null;
            }

            // SN yang DEPLOYED ke node infrastruktur ditarik status-nya: SN-nya
            // udah gak ada di node itu, pointer lokasinya harus ikut lepas
            // (sama logikanya dengan customer_id di atas, beda konsep lokasi).
            //
            // Node + Region-nya DISNAPSHOT dulu sebelum pointer dikosongkan —
            // kalau tidak, baris ADJUSTMENT gak punya lokasi asal sama sekali
            // (SN DEPLOYED selalu `current_pop_id = null` sejak deploySerial()),
            // jadi kerugian aset infrastruktur gak ketauan dari titik mana dan
            // gak muncul di riwayat Gudang yang memfilter per `from_pop_id`.
            // Region di-resolve SAAT transaksi (pola sama snapshot ledger
            // DEPLOY/RETRIEVE_INFRA) — node dipindah belakangan, histori tetap.
            //
            // Posisi kanonis (Task 6, §16.1): SN DEPLOYED bisa berada di Mini
            // Region, node, Slot, atau Port — semua kolom lokasi dilepas dan
            // posisi asal dicatat dengan FK yang sama di ledger.
            $fromNetworkNodePopId = null;
            $fromLocationColumns = [];

            if ($serial->status === SerialStatus::DEPLOYED) {
                $inventory = app(InventoryService::class);
                $fromLocation = $inventory->currentLocationOf($serial);
                $fromNetworkNodePopId = $fromLocation?->cabangId;
                $fromLocationColumns = $inventory->transactionLocationColumns('from', $fromLocation);
                $updates = [...$updates, ...$inventory->serialLocationColumns(null)];
            }

            $serial->update($updates);

            $unitCost = InventoryTransaction::query()
                ->where('serial_id', $serial->id)
                ->where('type', InventoryTransactionType::RECEIVE->value)
                ->whereNotNull('unit_price_snapshot')
                ->oldest('id')
                ->value('unit_price_snapshot');

            return InventoryTransaction::create([
                'type' => InventoryTransactionType::ADJUSTMENT,
                'reference_number' => app(NumberSequenceService::class)->ledgerNumber('ADJ'),
                'item_id' => $serial->item_id,
                'serial_id' => $serial->id,
                'qty' => -1,
                'unit_price_snapshot' => $unitCost,
                'from_pop_id' => $serial->current_pop_id ?? $fromNetworkNodePopId,
                'from_technician_id' => $serial->current_technician_id,
                ...$fromLocationColumns,
                'reason' => $reason,
                'notes' => $notes,
                'evidence_file_path' => $evidenceFilePath,
                'resulting_status' => $newStatus->value,
                'created_by' => $actor->id,
            ]);
        });
    }

    /**
     * Barang SN yang telah diperbaiki internal masuk kembali ke stok setelah
     * pemeriksaan fisik. Harga unit mengikuti perolehan fisik unit yang sama.
     */
    public function restoreRepairedSerial(InventorySerial $serial, string $reason, User $actor, string $evidenceFilePath): InventoryTransaction
    {
        $this->assertReason($reason);

        if (blank($evidenceFilePath)) {
            throw new InvalidArgumentException('Bukti pemeriksaan barang selesai diperbaiki wajib diunggah.');
        }

        return DB::transaction(function () use ($serial, $reason, $actor, $evidenceFilePath) {
            $serial = InventorySerial::query()->lockForUpdate()->findOrFail($serial->id);

            if (! in_array($serial->status, [SerialStatus::DAMAGED, SerialStatus::QUARANTINE], true)) {
                throw new InvalidArgumentException('Hanya barang rusak atau karantina yang dapat dinyatakan selesai diperbaiki.');
            }

            if ($serial->current_pop_id === null || $serial->current_technician_id !== null || ! $serial->currentPop?->isWarehouse()) {
                throw new InvalidArgumentException('Barang harus diperiksa secara fisik di Gudang sebelum kembali tersedia.');
            }

            if ($serial->ownership === DeviceOwnership::CUSTOMER) {
                throw new InvalidArgumentException('Barang milik pelanggan tidak boleh masuk kembali ke stok perusahaan.');
            }

            $source = InventoryTransaction::query()
                ->where('serial_id', $serial->id)
                ->where('type', InventoryTransactionType::ADJUSTMENT->value)
                ->whereIn('resulting_status', [SerialStatus::DAMAGED->value, SerialStatus::QUARANTINE->value])
                ->latest('id')
                ->first();

            $lastAvailableId = InventoryTransaction::query()
                ->where('serial_id', $serial->id)
                ->where('resulting_status', SerialStatus::AVAILABLE->value)
                ->max('id') ?? 0;
            $hasRecognizedDamage = InventoryTransaction::query()
                ->where('serial_id', $serial->id)
                ->where('type', InventoryTransactionType::ADJUSTMENT->value)
                ->where('resulting_status', SerialStatus::DAMAGED->value)
                ->where('id', '>', $lastAvailableId)
                ->exists();

            $cost = InventoryTransaction::query()
                ->where('serial_id', $serial->id)
                ->where('type', InventoryTransactionType::RECEIVE->value)
                ->whereNotNull('unit_price_snapshot')
                ->oldest('id')
                ->value('unit_price_snapshot');

            $cost ??= InventoryTransaction::query()
                ->where('serial_id', $serial->id)
                ->whereNotNull('unit_price_snapshot')
                ->oldest('id')
                ->value('unit_price_snapshot');

            $serial->update([
                'status' => SerialStatus::AVAILABLE,
                'condition' => ItemCondition::USED_GOOD,
                'condition_checked_at' => now(),
                'condition_checked_by' => $actor->id,
            ]);

            return InventoryTransaction::create([
                'type' => InventoryTransactionType::ADJUSTMENT,
                'reference_number' => app(NumberSequenceService::class)->ledgerNumber('ADJ'),
                'item_id' => $serial->item_id,
                'serial_id' => $serial->id,
                'qty' => 1,
                'unit_price_snapshot' => $cost,
                'to_pop_id' => $serial->current_pop_id,
                'reason' => $hasRecognizedDamage ? 'repaired' : 'inspection_cleared',
                'notes' => $reason,
                'evidence_file_path' => $evidenceFilePath,
                'resulting_status' => SerialStatus::AVAILABLE->value,
                'source_inventory_transaction_id' => $source?->id,
                'created_by' => $actor->id,
            ]);
        });
    }

    /**
     * Padanan `adjustSerialStatus()` buat roll kabel — SENGAJA cuma 4 tujuan
     * yang sama (LOST/DAMAGED/SCRAPPED/QUARANTINE), bukan DEPLETED (itu
     * transisi otomatis `InventoryService::consumeFromRoll()`, bukan koreksi
     * manual). `length_remaining` TIDAK diubah — kerugian dicatat lewat
     * status + evidence, bukan nge-nolkan sisa meter (beda dari
     * `adjustCustody()` yang qty-delta based, roll gak punya konsep itu).
     */
    public function adjustRollStatus(InventoryRoll $roll, RollStatus $newStatus, string $reason, User $actor, ?string $notes = null, ?string $evidenceFilePath = null): InventoryTransaction
    {
        $this->assertReason($reason);

        $allowed = [RollStatus::LOST, RollStatus::DAMAGED, RollStatus::SCRAPPED, RollStatus::QUARANTINE];

        if (! in_array($newStatus, $allowed, true)) {
            throw new InvalidArgumentException('adjustRollStatus() cuma buat LOST/DAMAGED/SCRAPPED/QUARANTINE — transisi status lain lewat Service masing-masing.');
        }

        $evidenceRequiredStatuses = [RollStatus::LOST, RollStatus::DAMAGED, RollStatus::SCRAPPED];
        if (in_array($newStatus, $evidenceRequiredStatuses, true) && blank($evidenceFilePath)) {
            throw new InvalidArgumentException("Transisi ke {$newStatus->label()} wajib disertai bukti fisik (foto kondisi barang / BAP kehilangan) — kontrol-anti-manipulasi.md §2.");
        }

        return DB::transaction(function () use ($roll, $newStatus, $reason, $actor, $notes, $evidenceFilePath) {
            $roll = InventoryRoll::query()->lockForUpdate()->findOrFail($roll->id);

            if ($roll->status === RollStatus::SCRAPPED) {
                throw new InvalidArgumentException("Roll {$roll->roll_code} udah SCRAPPED (write-off final) — gak bisa diubah status lagi.");
            }

            if ($roll->status === $newStatus) {
                throw new InvalidArgumentException("Roll {$roll->roll_code} udah berstatus {$newStatus->value} — gak ada perubahan buat dicatat.");
            }

            $roll->update(['status' => $newStatus]);

            return InventoryTransaction::create([
                'type' => InventoryTransactionType::ADJUSTMENT,
                'reference_number' => app(NumberSequenceService::class)->ledgerNumber('ADJ'),
                'item_id' => $roll->item_id,
                'roll_id' => $roll->id,
                'qty' => -$roll->length_remaining,
                'unit_price_snapshot' => $roll->unit_price_snapshot,
                'from_pop_id' => $roll->current_pop_id,
                'from_technician_id' => $roll->current_technician_id,
                'reason' => $reason,
                'notes' => $notes,
                'evidence_file_path' => $evidenceFilePath,
                'resulting_status' => $newStatus->value,
                'created_by' => $actor->id,
            ]);
        });
    }

    private function assertReason(string $reason): void
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Alasan adjustment wajib diisi — kontrol-anti-manipulasi.md §1-2.');
        }
    }

    /**
     * Versi terarah buat `adjustCustody()` (Fase 2 P1) — `$reason` harus
     * salah satu kode di `self::REASON_CATEGORIES`, bukan teks bebas lagi.
     * `adjustPopBalance()`/`adjustSerialStatus()` TETAP pakai `assertReason()`
     * biasa (di luar cakupan perubahan ini — lihat fase-2-adaptasi-wms.md P1).
     */
    private function assertReasonCategory(string $reason): void
    {
        if (! array_key_exists($reason, self::REASON_CATEGORIES)) {
            $valid = implode(', ', array_keys(self::REASON_CATEGORIES));
            throw new InvalidArgumentException("Kategori alasan '{$reason}' tidak dikenal — harus salah satu: {$valid}.");
        }
    }

    /**
     * Guard inti Fase 2 P1 (kontrol-anti-manipulasi.md §2) — ditegakkan di
     * SINI (Service), bukan cuma validasi UI, biar gak bisa dilewat lewat
     * request langsung ke endpoint.
     */
    private function assertEvidenceIfRequired(string $reason, ?string $evidenceFilePath): void
    {
        if (in_array($reason, self::EVIDENCE_REQUIRED_REASONS, true) && blank($evidenceFilePath)) {
            $label = self::REASON_CATEGORIES[$reason] ?? $reason;
            throw new InvalidArgumentException("Klaim '{$label}' wajib disertai bukti fisik (foto kondisi barang / BAP kehilangan) — kontrol-anti-manipulasi.md §2.");
        }
    }

    public function recordSerialStockOpname(InventorySerial $serial, Pop $pop, bool $isPresent, User $actor, string $reason, string $evidenceFilePath): InventoryTransaction
    {
        $this->assertReason($reason);
        if (blank($evidenceFilePath) || ! $pop->isWarehouse()) {
            throw new InvalidArgumentException('Opname unit membutuhkan gudang dan bukti pemeriksaan fisik.');
        }

        return DB::transaction(function () use ($serial, $pop, $isPresent, $actor, $reason, $evidenceFilePath) {
            $serial = InventorySerial::query()->lockForUpdate()->findOrFail($serial->id);
            if ($serial->current_pop_id !== $pop->id || $serial->status !== SerialStatus::AVAILABLE) {
                throw new InvalidArgumentException('SN harus berstatus tersedia di gudang yang diopname.');
            }

            $price = InventoryTransaction::query()
                ->where('serial_id', $serial->id)->whereNotNull('unit_price_snapshot')
                ->oldest('id')->value('unit_price_snapshot');
            $loss = $isPresent ? null : $this->adjustSerialStatus($serial, SerialStatus::LOST, 'lost', $actor, $reason, $evidenceFilePath);

            return InventoryTransaction::create([
                'type' => InventoryTransactionType::STOCK_OPNAME,
                'reference_number' => app(NumberSequenceService::class)->ledgerNumber('OPN'),
                'item_id' => $serial->item_id,
                'serial_id' => $serial->id,
                'qty' => $isPresent ? 1 : 0,
                'unit_price_snapshot' => $price,
                'to_pop_id' => $isPresent ? $pop->id : null,
                'source_inventory_transaction_id' => $loss?->id,
                'reason' => 'stock_opname_diff',
                'notes' => $reason,
                'evidence_file_path' => $evidenceFilePath,
                'resulting_status' => $isPresent ? SerialStatus::AVAILABLE->value : SerialStatus::LOST->value,
                'created_by' => $actor->id,
            ]);
        });
    }

    public function recordRollStockOpname(InventoryRoll $roll, Pop $pop, float $countedLength, User $actor, string $reason, string $evidenceFilePath): InventoryTransaction
    {
        $this->assertReason($reason);
        if (blank($evidenceFilePath) || ! $pop->isWarehouse()) {
            throw new InvalidArgumentException('Opname roll membutuhkan gudang dan bukti pemeriksaan fisik.');
        }

        return DB::transaction(function () use ($roll, $pop, $countedLength, $actor, $reason, $evidenceFilePath) {
            $roll = InventoryRoll::query()->lockForUpdate()->findOrFail($roll->id);
            if ($roll->current_pop_id !== $pop->id || $roll->status !== RollStatus::AVAILABLE) {
                throw new InvalidArgumentException('Roll harus berstatus tersedia di gudang yang diopname.');
            }
            if ($countedLength < 0 || $countedLength > (float) $roll->length_total) {
                throw new InvalidArgumentException('Panjang fisik roll harus antara nol dan panjang awal roll.');
            }

            $delta = round($countedLength - (float) $roll->length_remaining, 2);
            $correction = null;
            if ($countedLength <= 0) {
                $correction = $this->adjustRollStatus($roll, RollStatus::LOST, 'lost', $actor, $reason, $evidenceFilePath);
            } elseif ($delta != 0.0) {
                $correction = InventoryTransaction::create([
                    'type' => InventoryTransactionType::ADJUSTMENT,
                    'reference_number' => app(NumberSequenceService::class)->ledgerNumber('ADJ'),
                    'item_id' => $roll->item_id,
                    'roll_id' => $roll->id,
                    'qty' => $delta,
                    'unit_price_snapshot' => $roll->unit_price_snapshot,
                    'from_pop_id' => $delta < 0 ? $pop->id : null,
                    'to_pop_id' => $delta > 0 ? $pop->id : null,
                    'reason' => $delta < 0 ? 'lost' : 'stock_opname_diff',
                    'notes' => $reason,
                    'evidence_file_path' => $evidenceFilePath,
                    'created_by' => $actor->id,
                ]);
                $roll->update(['length_remaining' => $countedLength]);
            }

            return InventoryTransaction::create([
                'type' => InventoryTransactionType::STOCK_OPNAME,
                'reference_number' => app(NumberSequenceService::class)->ledgerNumber('OPN'),
                'item_id' => $roll->item_id,
                'roll_id' => $roll->id,
                'qty' => $countedLength,
                'unit_price_snapshot' => $roll->unit_price_snapshot,
                'to_pop_id' => $countedLength > 0 ? $pop->id : null,
                'source_inventory_transaction_id' => $correction?->id,
                'reason' => 'stock_opname_diff',
                'notes' => $reason,
                'evidence_file_path' => $evidenceFilePath,
                'resulting_status' => $countedLength > 0 ? RollStatus::AVAILABLE->value : RollStatus::LOST->value,
                'created_by' => $actor->id,
            ]);
        });
    }

    /**
     * Catat hasil Stock Opname (Fase 2 P1, gap #3 — kontrol-anti-manipulasi.md
     * §5). SATU-SATUNYA jalur yang boleh nulis ledger `qty` NOL: opname yang
     * hasilnya PAS (gak ada selisih) TETAP wajib tercatat — "supaya 'belum
     * pernah opname' vs 'baru saja opname hasilnya pas' tetap beda status
     * yang kelihatan di ledger" (§5). `adjustPopBalance()` sengaja menolak
     * delta nol (itu jalur koreksi manual, delta nol bukan koreksi apa pun)
     * — dua method ini beda tujuan, jangan digabung.
     *
     * `$countedQty` = hasil hitung fisik admin gudang (angka akhir, BUKAN
     * delta) — service yang hitung sendiri selisihnya terhadap saldo
     * sistem, operator gak perlu itung manual dulu sebelum input.
     *
     * Type ledger `STOCK_OPNAME` (bukan `ADJUSTMENT`) — biar "opname
     * terakhir per item per gudang" bisa di-query terpisah dari koreksi
     * rusak/hilang/susut biasa (`WarehouseStockController`).
     */
    public function recordStockOpname(Pop $pop, int $itemId, float $countedQty, User $actor, ?string $lotNo = null, ?string $notes = null): InventoryTransaction
    {
        $this->assertOperationalItem($itemId);
        if (! $pop->isWarehouse()) {
            throw new InvalidArgumentException("Stock Opname cuma boleh di Gudang Pusat/Region — {$pop->name} bertipe '{$pop->type}'.");
        }

        if ($countedQty < 0) {
            throw new InvalidArgumentException('Hasil hitung fisik tidak boleh negatif.');
        }

        // Kelompok H8 — sama aturan adjustPopBalance() di atas.
        if ($actor->role?->code === 'pic_gudang' && ! $actor->isPicGudangOf($pop)) {
            throw new InvalidArgumentException(
                "Gudang {$pop->name} bukan gudang yang Anda kelola sebagai PIC Gudang."
            );
        }

        $lotNo = $lotNo ?? '';

        return DB::transaction(function () use ($pop, $itemId, $countedQty, $actor, $lotNo, $notes) {
            $balance = InventoryBalance::query()
                ->where('pop_id', $pop->id)
                ->where('item_id', $itemId)
                ->where('lot_no', $lotNo)
                ->lockForUpdate()
                ->first();

            $currentQty = (float) ($balance?->qty ?? 0);
            $delta = $countedQty - $currentQty;

            if (! $balance) {
                $balance = InventoryBalance::create(['pop_id' => $pop->id, 'item_id' => $itemId, 'lot_no' => $lotNo, 'qty' => 0]);
            }

            $balance->update(['qty' => $countedQty]);

            return InventoryTransaction::create([
                'type' => InventoryTransactionType::STOCK_OPNAME,
                'reference_number' => app(NumberSequenceService::class)->ledgerNumber('OPN'),
                'item_id' => $itemId,
                'lot_no' => $lotNo === '' ? null : $lotNo,
                'qty' => $delta,
                'to_pop_id' => $pop->id,
                'reason' => 'stock_opname_diff',
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);
        });
    }
}
