<?php

namespace App\Services;

use App\Enums\InventoryTransactionType;
use App\Enums\RollStatus;
use App\Enums\SerialStatus;
use App\Enums\TrackingType;
use App\Enums\TransferStatus;
use App\Models\BranchInventorySale;
use App\Models\InventoryBalance;
use App\Models\InventoryRoll;
use App\Models\InventorySerial;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransfer;
use App\Models\Item;
use App\Models\Pop;
use App\Models\User;
use App\Support\InventoryLedgerClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * TRANSFER Pusat→Region — dua fase (§3.6 rancangan-ui.md, §29.5 doc analisa
 * pertama): `createTransfer()` (dispatch, Pusat) lalu `receiveTransfer()`
 * (confirm, Region). Header `InventoryTransfer` MUTABLE nampung status
 * `in_transit`→`received`/`received_partial`; baris `inventory_transactions`
 * yang ditulis dua fase ini immutable & independen (lihat docblock
 * `InventoryTransfer`/migration `create_inventory_transactions_table`).
 *
 * Stok Pusat berkurang SAAT DISPATCH (barang udah fisik keluar gudang), stok
 * Region bertambah SAAT CONFIRM (bukan pas dispatch — kalau ada mismatch/
 * hilang di jalan, gak boleh keburu nambah stok Region yang ternyata gak
 * beneran nyampe).
 */
class InventoryTransferService
{
    /**
     * @param  list<array{item_id:int, qty?:float, lot_no?:?string, entered_pack_qty?:?float, serial_numbers?:list<string>}>  $lines
     */
    public function createTransfer(Pop $fromPusat, Pop $toCabang, array $lines, ?User $actor = null, bool $marketing = false, ?CarbonImmutable $transactionAt = null): InventoryTransfer
    {
        if (! $fromPusat->isPusat()) {
            throw new InvalidArgumentException("Transfer cuma boleh dikirim DARI Gudang Pusat — {$fromPusat->name} bertipe '{$fromPusat->type}'.");
        }

        if (! $toCabang->isCabang()) {
            throw new InvalidArgumentException("Transfer cuma boleh dikirim KE Gudang Region — {$toCabang->name} bertipe '{$toCabang->type}'.");
        }

        if (! $marketing) {
            $this->assertNoNonOperationalItems($lines);
        }

        return $this->dispatchStockTransfer($fromPusat, $toCabang, $lines, $actor, $marketing, $transactionAt);
    }

    /**
     * Transfer stok biasa Region ke Pusat. Berbeda dari pengiriman retur
     * modem (RTR) yang wajib melewati pemeriksaan kondisi khusus.
     *
     * @param  list<array{item_id:int, qty?:float, lot_no?:?string, serial_numbers?:list<string>, roll_codes?:list<string>}>  $lines
     */
    public function createReverseTransfer(Pop $fromCabang, Pop $toPusat, array $lines, ?User $actor = null, ?CarbonImmutable $transactionAt = null): InventoryTransfer
    {
        if (! $fromCabang->isCabang() || ! $toPusat->isPusat()) {
            throw new InvalidArgumentException('Transfer balik stok biasa harus dari Gudang Region ke Gudang Pusat.');
        }

        $this->assertNoNonOperationalItems($lines);

        return $this->dispatchStockTransfer($fromCabang, $toPusat, $lines, $actor, false, $transactionAt);
    }

    private function assertNoNonOperationalItems(array $lines): void
    {
        foreach ($lines as $line) {
            if (Item::findOrFail($line['item_id'])->isNonOperational()) {
                throw new InvalidArgumentException('Barang nonoperasional dipindahkan melalui permintaan Pusat ke Region.');
            }
        }
    }

    /**
     * @param  list<array{item_id:int, serial_numbers:list<string>}>  $lines
     */
    public function createBranchSaleTransfer(Pop $fromCabang, Pop $toCabang, array $lines, User $actor): InventoryTransfer
    {
        if (! $fromCabang->isCabang() || ! $toCabang->isCabang() || $fromCabang->id === $toCabang->id) {
            throw new InvalidArgumentException('Jual beli SN harus terjadi antara dua Region berbeda.');
        }
        foreach ($lines as $line) {
            if (Item::findOrFail($line['item_id'])->tracking_type !== TrackingType::SERIALIZED) {
                throw new InvalidArgumentException('Hanya barang ber-SN per unit yang dapat dijual antar Region.');
            }
        }

        return $this->dispatchStockTransfer($fromCabang, $toCabang, $lines, $actor);
    }

    /**
     * @param  list<array{item_id:int, qty?:float, lot_no?:?string, entered_pack_qty?:?float, serial_numbers?:list<string>, roll_codes?:list<string>}>  $lines
     */
    private function dispatchStockTransfer(Pop $fromPusat, Pop $toCabang, array $lines, ?User $actor, bool $marketing = false, ?CarbonImmutable $transactionAt = null): InventoryTransfer
    {
        // Tanggal Transaksi opsional (InventoryLedgerClock) cuma berlaku untuk
        // fase KIRIM. Konfirmasi terima di Region tetap memakai waktu
        // konfirmasinya sendiri — itu kejadian terpisah oleh orang lain.
        return InventoryLedgerClock::during($transactionAt, fn () => $this->dispatchStockTransferNow($fromPusat, $toCabang, $lines, $actor, $marketing));
    }

    /**
     * @param  list<array{item_id:int, qty?:float, lot_no?:?string, entered_pack_qty?:?float, serial_numbers?:list<string>, roll_codes?:list<string>}>  $lines
     */
    private function dispatchStockTransferNow(Pop $fromPusat, Pop $toCabang, array $lines, ?User $actor, bool $marketing): InventoryTransfer
    {
        if ($lines === []) {
            throw new InvalidArgumentException('Transfer wajib py minimal 1 baris barang.');
        }

        // Urutkan per item_id — cegah deadlock lock-ordering (lihat catatan
        // sama di InventoryReceiveService::receiveBatch()).
        usort($lines, fn ($a, $b) => $a['item_id'] <=> $b['item_id']);

        return DB::transaction(function () use ($fromPusat, $toCabang, $lines, $actor, $marketing) {
            // `created_at` header ikut Tanggal Transaksi supaya daftar Transfer
            // menampilkan tanggal yang sama dengan baris ledger kirimnya.
            $transfer = new InventoryTransfer([
                'reference_number' => app(NumberSequenceService::class)->ledgerNumber('TRF'),
                'from_pop_id' => $fromPusat->id,
                'to_pop_id' => $toCabang->id,
                'status' => TransferStatus::IN_TRANSIT,
                'created_by' => $actor?->id,
            ]);
            $transfer->created_at = InventoryLedgerClock::now();
            $transfer->save();

            foreach ($lines as $line) {
                $item = Item::findOrFail($line['item_id']);

                match ($item->tracking_type) {
                    TrackingType::SERIALIZED => $this->dispatchSerialized($transfer, $fromPusat, $item, $line['serial_numbers'] ?? [], $actor),
                    TrackingType::ROLL => $this->dispatchRoll($transfer, $fromPusat, $item, $line['roll_codes'] ?? [], $actor),
                    default => $this->dispatchQuantity($transfer, $fromPusat, $item, (float) ($line['qty'] ?? 0), $line['lot_no'] ?? null, $actor, $marketing, isset($line['entered_pack_qty']) ? (float) $line['entered_pack_qty'] : null),
                };
            }

            return $transfer;
        });
    }

    private function dispatchSerialized(InventoryTransfer $transfer, Pop $fromPusat, Item $item, array $serialNumbers, ?User $actor): void
    {
        if ($serialNumbers === []) {
            throw new InvalidArgumentException("Item {$item->name} SERIALIZED — daftar serial number wajib diisi.");
        }

        foreach ($serialNumbers as $serialNumber) {
            // lockForUpdate() — cegah 2 transfer/issue bersamaan ngambil SN
            // fisik yang sama (lihat catatan sama di InventoryIssueService).
            $serial = InventorySerial::query()
                ->where('item_id', $item->id)
                ->where('serial_number', $serialNumber)
                ->where('status', SerialStatus::AVAILABLE->value)
                ->where('current_pop_id', $fromPusat->id)
                ->lockForUpdate()
                ->first();

            if (! $serial) {
                throw new InvalidArgumentException("SN {$serialNumber} tidak tersedia di {$fromPusat->name} (sudah dipakai/dipindah/salah lokasi).");
            }

            $serial->update([
                'status' => SerialStatus::TRANSFERRED,
                'current_pop_id' => null,
            ]);

            InventoryTransaction::create([
                'type' => InventoryTransactionType::TRANSFER,
                'reference_number' => $transfer->reference_number,
                'inventory_transfer_id' => $transfer->id,
                'item_id' => $item->id,
                'serial_id' => $serial->id,
                'qty' => 1,
                'unit_price_snapshot' => InventoryTransaction::query()
                    ->where('serial_id', $serial->id)
                    ->whereNotNull('unit_price_snapshot')
                    ->latest('id')
                    ->value('unit_price_snapshot') ?? $this->resolveLastCost($item, null),
                'from_pop_id' => $fromPusat->id,
                'created_by' => $actor?->id,
            ]);
        }
    }

    /**
     * Dispatch roll kabel — mirror `dispatchSerialized()`: lock 1 roll,
     * transisi AVAILABLE→TRANSFERRED, `current_pop_id=null`. Qty ledger =
     * `length_remaining` roll SAAT dispatch (roll baru dari Receive biasanya
     * = `length_total`, tapi roll yang sempat dipotong sebagian sebelum
     * ditransfer balik ke gudang bawa sisa meternya).
     */
    private function dispatchRoll(InventoryTransfer $transfer, Pop $fromPusat, Item $item, array $rollCodes, ?User $actor): void
    {
        if ($rollCodes === []) {
            throw new InvalidArgumentException("Item {$item->name} ROLL — daftar roll ID wajib diisi.");
        }

        foreach ($rollCodes as $rollCode) {
            $roll = InventoryRoll::query()
                ->where('item_id', $item->id)
                ->where('roll_code', $rollCode)
                ->where('status', RollStatus::AVAILABLE->value)
                ->where('current_pop_id', $fromPusat->id)
                ->lockForUpdate()
                ->first();

            if (! $roll) {
                throw new InvalidArgumentException("Roll {$rollCode} tidak tersedia di {$fromPusat->name} (sudah dipakai/dipindah/salah lokasi).");
            }

            $roll->update([
                'status' => RollStatus::TRANSFERRED,
                'current_pop_id' => null,
            ]);

            InventoryTransaction::create([
                'type' => InventoryTransactionType::TRANSFER,
                'reference_number' => $transfer->reference_number,
                'inventory_transfer_id' => $transfer->id,
                'item_id' => $item->id,
                'roll_id' => $roll->id,
                'qty' => $roll->length_remaining,
                'unit_price_snapshot' => $roll->unit_price_snapshot,
                'from_pop_id' => $fromPusat->id,
                'created_by' => $actor?->id,
            ]);
        }
    }

    private function dispatchQuantity(InventoryTransfer $transfer, Pop $fromPusat, Item $item, float $qty, ?string $lotNo, ?User $actor, bool $marketing = false, ?float $enteredPackQty = null): void
    {
        if ($qty <= 0) {
            throw new InvalidArgumentException("Qty transfer {$item->name} harus lebih besar dari nol.");
        }

        // Sama alasan `InventoryIssueService::issueQuantity()` — lotNo datang
        // dari row spesifik yang diklik di panel "Stok Tersedia", bukan
        // diketik bebas (ADHOC-75).
        $lotNo = $lotNo ?? '';

        $balance = InventoryBalance::query()
            ->where('pop_id', $fromPusat->id)
            ->where('item_id', $item->id)
            ->where('lot_no', $lotNo)
            ->lockForUpdate()
            ->first();

        if (! $balance || $balance->qty < $qty) {
            $available = $balance?->qty ?? 0;
            throw new InvalidArgumentException("Stok {$item->name} di {$fromPusat->name} tidak cukup: diminta {$qty}, tersedia {$available}.");
        }

        $balance->decrement('qty', $qty);

        InventoryTransaction::create([
            'type' => InventoryTransactionType::TRANSFER,
            'reference_number' => $transfer->reference_number,
            'inventory_transfer_id' => $transfer->id,
            'item_id' => $item->id,
            'lot_no' => $lotNo === '' ? null : $lotNo,
            'qty' => $qty,
            'entered_pack_qty' => $enteredPackQty,
            'unit_price_snapshot' => $marketing ? null : $this->resolveLastCost($item, $lotNo === '' ? null : $lotNo),
            'from_pop_id' => $fromPusat->id,
            'created_by' => $actor?->id,
        ]);
    }

    /**
     * Region konfirmasi terima. `$confirmedSerialNumbers` = SN yang FISIK
     * cocok diterima (subset dari yang dikirim — sisanya otomatis dianggap
     * mismatch/hilang, TETAP berstatus TRANSFERRED, gak nyasar jadi AVAILABLE
     * di Region begitu saja). `$confirmedQuantities` = qty aktual diterima
     * per item (+lot kalau QUANTITY punya 2 lot aktif), format
     * `[item_id => qty]` buat non-lot atau `[item_id => [lot_no => qty]]`
     * kalau item itu py lot di dispatch.
     *
     * Partial diperbolehkan (§2.3 rancangan-ui.md) — TIDAK block seluruh
     * transfer, cuma ditandai `RECEIVED_PARTIAL`.
     *
     * @param  list<string>  $confirmedSerialNumbers
     * @param  array<int, float|array<string, float>>  $confirmedQuantities
     * @param  list<string>  $confirmedRollCodes
     */
    public function receiveTransfer(
        InventoryTransfer $transfer,
        array $confirmedSerialNumbers,
        array $confirmedQuantities,
        User $actor,
        array $confirmedRollCodes = [],
    ): InventoryTransfer {
        return DB::transaction(function () use ($transfer, $confirmedSerialNumbers, $confirmedQuantities, $actor, $confirmedRollCodes) {
            // Re-fetch + lockForUpdate() DI DALAM transaction, cek status
            // dari hasil fetch ini (bukan parameter $transfer yang bisa
            // stale) — dobel-klik "Terima"/2 request bersamaan sebelumnya
            // bisa dua-duanya lolos cek isInTransit() lalu dua-duanya
            // ngekredit stok Region (ketauan audit 2026-09-02).
            $transfer = InventoryTransfer::query()->lockForUpdate()->findOrFail($transfer->id);

            if (! $transfer->isInTransit()) {
                throw new InvalidArgumentException("Transfer {$transfer->reference_number} sudah dikonfirmasi sebelumnya ({$transfer->status->label()}).");
            }

            $isForward = $transfer->fromPop?->isPusat() && $transfer->toPop?->isCabang();
            $isReverse = $transfer->fromPop?->isCabang() && $transfer->toPop?->isPusat();
            $branchSale = BranchInventorySale::query()->with('lines')
                ->where('inventory_transfer_id', $transfer->id)->first();
            $isBranchSale = $branchSale !== null
                && $transfer->fromPop?->isCabang()
                && $transfer->toPop?->isCabang();

            if (str_starts_with($transfer->reference_number, 'RTR-') || (! $isForward && ! $isReverse && ! $isBranchSale)) {
                throw new InvalidArgumentException('Pengiriman retur dikonfirmasi per SN lewat halaman Retur ke Pusat.');
            }

            $dispatchLines = $transfer->transactions()->whereNotNull('from_pop_id')->with(['serial', 'roll', 'item'])->get();
            $confirmedLines = $transfer->transactions()->whereNotNull('to_pop_id')->get();
            $isPartial = false;

            foreach ($dispatchLines as $line) {
                $previouslyReceived = $confirmedLines->filter(fn (InventoryTransaction $receipt) => $receipt->source_inventory_transaction_id === $line->id
                    || ($receipt->source_inventory_transaction_id === null
                        && $receipt->item_id === $line->item_id
                        && $receipt->serial_id === $line->serial_id
                        && $receipt->roll_id === $line->roll_id
                        && ($receipt->lot_no ?? '') === ($line->lot_no ?? '')))
                    ->sum(fn (InventoryTransaction $receipt) => (float) $receipt->qty);
                $remainingQty = round((float) $line->qty - $previouslyReceived, 2);
                if ($remainingQty < 0) {
                    throw new InvalidArgumentException("Transfer {$transfer->reference_number} memiliki penerimaan melebihi jumlah kirim.");
                }

                if ($line->serial_id !== null) {
                    $matched = in_array($line->serial->serial_number, $confirmedSerialNumbers, true);

                    if ($remainingQty === 0.0) {
                        if ($matched) {
                            throw new InvalidArgumentException("SN {$line->serial->serial_number} sudah diterima sebelumnya.");
                        }

                        continue;
                    }

                    if (! $matched) {
                        $isPartial = true;

                        continue;
                    }

                    $line->serial->update([
                        'status' => SerialStatus::AVAILABLE,
                        'current_pop_id' => $transfer->to_pop_id,
                    ]);

                    InventoryTransaction::create([
                        'type' => InventoryTransactionType::TRANSFER,
                        'reference_number' => $transfer->reference_number,
                        'inventory_transfer_id' => $transfer->id,
                        'item_id' => $line->item_id,
                        'serial_id' => $line->serial_id,
                        'source_inventory_transaction_id' => $line->id,
                        'qty' => 1,
                        'unit_price_snapshot' => $isBranchSale
                            ? $branchSale->lines->firstWhere('inventory_serial_id', $line->serial_id)?->sale_price
                            : $line->unit_price_snapshot,
                        'to_pop_id' => $transfer->to_pop_id,
                        'created_by' => $actor->id,
                    ]);

                    continue;
                }

                if ($line->roll_id !== null) {
                    $matched = in_array($line->roll->roll_code, $confirmedRollCodes, true);

                    if ($remainingQty === 0.0) {
                        if ($matched) {
                            throw new InvalidArgumentException("Roll {$line->roll->roll_code} sudah diterima sebelumnya.");
                        }

                        continue;
                    }

                    if (! $matched) {
                        $isPartial = true;

                        continue;
                    }

                    $line->roll->update([
                        'status' => RollStatus::AVAILABLE,
                        'current_pop_id' => $transfer->to_pop_id,
                    ]);

                    InventoryTransaction::create([
                        'type' => InventoryTransactionType::TRANSFER,
                        'reference_number' => $transfer->reference_number,
                        'inventory_transfer_id' => $transfer->id,
                        'item_id' => $line->item_id,
                        'roll_id' => $line->roll_id,
                        'source_inventory_transaction_id' => $line->id,
                        'qty' => $line->qty,
                        'unit_price_snapshot' => $line->unit_price_snapshot,
                        'to_pop_id' => $transfer->to_pop_id,
                        'created_by' => $actor->id,
                    ]);

                    continue;
                }

                $lotNo = $line->lot_no ?? '';
                $confirmedForItem = isset($confirmedQuantities['_lines'])
                    ? ($confirmedQuantities['_lines'][$line->id] ?? 0)
                    : ($confirmedQuantities[$line->item_id] ?? 0);
                $confirmedQty = is_array($confirmedForItem) ? (float) ($confirmedForItem[$lotNo] ?? 0) : (float) $confirmedForItem;

                if ($confirmedQty > $remainingQty) {
                    throw new InvalidArgumentException("Qty diterima ({$confirmedQty}) buat item #{$line->item_id} melebihi sisa transfer ({$remainingQty}).");
                }

                // Negatif itu input rusak (bug form/typo), bukan "0 diterima"
                // — sebelumnya diserap diam-diam jadi skip via `<= 0` di
                // bawah, gak ada error apa pun ke admin (ketauan audit
                // 2026-09-02). 0 TETAP sah (memang belum ada yang diterima
                // buat baris ini, jalur partial receive normal).
                if ($confirmedQty < 0) {
                    throw new InvalidArgumentException("Qty diterima buat item #{$line->item_id} tidak boleh negatif ({$confirmedQty}).");
                }

                if ($confirmedQty < $remainingQty) {
                    $isPartial = true;
                }

                if ($confirmedQty <= 0) {
                    continue;
                }

                $balance = InventoryBalance::query()
                    ->firstOrCreate(
                        ['pop_id' => $transfer->to_pop_id, 'item_id' => $line->item_id, 'lot_no' => $lotNo],
                        ['qty' => 0]
                    );
                $balance->increment('qty', $confirmedQty);

                // Partial receive (receive_mode=partial + confirmed_quantities)
                // MASIH ADA di controller — `$confirmedQty` di sini sudah dalam
                // pcs untuk kedua mode (full maupun partial), karena Controller
                // yang mengonversi input Pack staf ke pcs sebelum masuk sini.
                // entered_pack_qty SELALU diturunkan balik dari qty pcs yang
                // dikonfirmasi ÷ pack_size — berlaku sama buat jalur "Terima
                // Semua" maupun partial, bukan dibaca mentah dari request
                // (lih. docs/superpowers/specs/
                // 2026-11-01-pack-pcs-conversion-design.md).
                $enteredPackQty = $line->item->pack_size
                    ? round($confirmedQty / $line->item->pack_size, 2)
                    : null;

                InventoryTransaction::create([
                    'type' => InventoryTransactionType::TRANSFER,
                    'reference_number' => $transfer->reference_number,
                    'inventory_transfer_id' => $transfer->id,
                    'item_id' => $line->item_id,
                    'lot_no' => $lotNo === '' ? null : $lotNo,
                    'source_inventory_transaction_id' => $line->id,
                    'qty' => $confirmedQty,
                    'entered_pack_qty' => $enteredPackQty,
                    'unit_price_snapshot' => $line->unit_price_snapshot,
                    'to_pop_id' => $transfer->to_pop_id,
                    'created_by' => $actor->id,
                ]);
            }

            $transfer->update([
                'status' => $isPartial ? TransferStatus::RECEIVED_PARTIAL : TransferStatus::RECEIVED,
                'received_by' => $actor->id,
                'received_at' => now(),
            ]);

            return $transfer->fresh();
        });
    }

    /**
     * Tutup seluruh sisa transfer yang dipastikan hilang. Dispatch telah
     * mengurangi stok pengirim, sehingga baris rugi tidak boleh memiliki
     * from_pop_id/to_pop_id yang akan mengubah saldo gudang kedua kalinya.
     */
    public function closeMissingTransfer(InventoryTransfer $transfer, string $reason, string $evidenceFilePath, User $actor): InventoryTransfer
    {
        if (blank($reason) || blank($evidenceFilePath)) {
            throw new InvalidArgumentException('Alasan dan bukti kehilangan transfer wajib diisi.');
        }

        return DB::transaction(function () use ($transfer, $reason, $evidenceFilePath, $actor) {
            $transfer = InventoryTransfer::query()->lockForUpdate()->findOrFail($transfer->id);

            if (! $transfer->isInTransit() || ! str_starts_with($transfer->reference_number, 'TRF-')) {
                throw new InvalidArgumentException('Hanya sisa transfer stok biasa yang masih terbuka dapat ditutup sebagai hilang.');
            }

            $dispatchLines = $transfer->transactions()->whereNotNull('from_pop_id')->get();
            $receivedLines = $transfer->transactions()->whereNotNull('to_pop_id')->get();
            $hasMissing = false;

            foreach ($dispatchLines as $line) {
                $received = $receivedLines
                    ->filter(fn (InventoryTransaction $receipt) => $receipt->source_inventory_transaction_id === $line->id
                        || ($receipt->source_inventory_transaction_id === null
                            && $receipt->item_id === $line->item_id
                            && $receipt->serial_id === $line->serial_id
                            && $receipt->roll_id === $line->roll_id
                            && ($receipt->lot_no ?? '') === ($line->lot_no ?? '')))
                    ->sum(fn (InventoryTransaction $receipt) => (float) $receipt->qty);
                $missingQty = round((float) $line->qty - $received, 2);

                if ($missingQty < 0) {
                    throw new InvalidArgumentException('Penerimaan transfer melebihi jumlah yang dikirim.');
                }

                if ($missingQty <= 0) {
                    continue;
                }

                $hasMissing = true;

                if ($line->serial_id !== null) {
                    $serial = InventorySerial::query()->lockForUpdate()->findOrFail($line->serial_id);
                    if ($serial->status !== SerialStatus::TRANSFERRED) {
                        throw new InvalidArgumentException("SN {$serial->serial_number} tidak lagi dalam perjalanan.");
                    }
                    $serial->update(['status' => SerialStatus::LOST]);
                }

                if ($line->roll_id !== null) {
                    $roll = InventoryRoll::query()->lockForUpdate()->findOrFail($line->roll_id);
                    if ($roll->status !== RollStatus::TRANSFERRED) {
                        throw new InvalidArgumentException("Roll {$roll->roll_code} tidak lagi dalam perjalanan.");
                    }
                    $roll->update(['status' => RollStatus::LOST]);
                }

                InventoryTransaction::create([
                    'type' => InventoryTransactionType::ADJUSTMENT,
                    'reference_number' => app(NumberSequenceService::class)->ledgerNumber('ADJ'),
                    'inventory_transfer_id' => $transfer->id,
                    'source_inventory_transaction_id' => $line->id,
                    'item_id' => $line->item_id,
                    'lot_no' => $line->lot_no,
                    'serial_id' => $line->serial_id,
                    'roll_id' => $line->roll_id,
                    'qty' => -$missingQty,
                    'unit_price_snapshot' => $line->unit_price_snapshot,
                    'reason' => 'lost_in_transfer',
                    'notes' => $reason,
                    'evidence_file_path' => $evidenceFilePath,
                    'resulting_status' => 'lost',
                    'created_by' => $actor->id,
                ]);
            }

            if (! $hasMissing) {
                throw new InvalidArgumentException('Tidak ada sisa kiriman yang dapat ditutup sebagai hilang.');
            }

            $transfer->update(['status' => TransferStatus::CLOSED_LOST]);

            return $transfer->fresh();
        });
    }

    /**
     * Harga terakhir tercatat buat item ini (+lot kalau diisi) — "last-**purchase**-cost",
     * dibaca dari ledger, BUKAN tabel harga terpisah (§16.4/§29.8). Null kalau
     * belum pernah ada histori harga (mis. admin lupa isi saat RECEIVE) —
     * dibiarkan null, bukan dipaksa 0 yang menyesatkan.
     *
     * DIFILTER `type = RECEIVE` — sebelumnya `latest('id')` tanpa filter type
     * bisa kebaca snapshot dari RETURN/TRANSFER_CUSTODY (custody teknisi
     * balik/pindah tangan, ikut bawa harga LAMA dari saat pertama di-issue)
     * yang kebetulan baris ledger-nya lebih baru dari RECEIVE terakhir yang
     * beneran nyatet harga baru — jadinya "harga terakhir" malah nunjukin
     * harga LEBIH LAMA daripada RECEIVE yang lebih baru (ketauan audit
     * 2026-09-02). RECEIVE satu-satunya titik "beli beneran", jadi
     * satu-satunya sumber valid buat "biaya pembelian terakhir".
     */
    private function resolveLastCost(Item $item, ?string $lotNo): ?float
    {
        // `$lotNo` SELALU jadi filter (bukan "null = skip filter") — sama
        // bug & alasan persis `InventoryIssueService::resolveLastCost()`,
        // baca docblock di sana (ADHOC-75, 2026-09-16).
        $price = InventoryTransaction::query()
            ->where('item_id', $item->id)
            ->where('type', InventoryTransactionType::RECEIVE->value)
            ->whereNotNull('unit_price_snapshot')
            ->where('lot_no', $lotNo)
            ->latest('id')
            ->value('unit_price_snapshot');

        return $price !== null ? (float) $price : null;
    }
}
