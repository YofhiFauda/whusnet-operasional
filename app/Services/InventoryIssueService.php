<?php

namespace App\Services;

use App\Enums\CustodyStatus;
use App\Enums\InventoryTransactionType;
use App\Enums\RollStatus;
use App\Enums\SerialStatus;
use App\Enums\TrackingType;
use App\Models\InventoryBalance;
use App\Models\InventoryRoll;
use App\Models\InventorySerial;
use App\Models\InventoryTransaction;
use App\Models\Item;
use App\Models\Pop;
use App\Models\TechnicianCustody;
use App\Models\User;
use App\Support\InventoryLedgerClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ISSUE — Gudang Region → custody Teknisi. Stok Region berkurang DI SINI,
 * bukan pas teknisi submit laporan pemakaian (§29.4 poin 2 doc analisa
 * pertama, §3.7 rancangan-ui.md — dua neraca beda: stok gudang vs custody
 * teknisi).
 *
 * SETIAP issue barang QUANTITY bikin baris `technician_custody` BARU —
 * gak digabung ke baris existing teknisi yang sama buat item yang sama,
 * biar FIFO consumption (`InventoryService::consumeFromCustody()`) bisa
 * jalan per-lot per-waktu-ambil (lihat docblock `TechnicianCustody`).
 */
class InventoryIssueService
{
    /**
     * @param  list<array{item_id:int, qty?:float, lot_no?:?string, entered_pack_qty?:?float, serial_numbers?:list<string>, roll_codes?:list<string>}>  $lines
     * @return list<InventoryTransaction>
     */
    public function issue(Pop $cabang, User $technician, array $lines, User $actor, ?CarbonImmutable $transactionAt = null): array
    {
        // Tanggal Transaksi opsional (InventoryLedgerClock) — ikut ke ledger
        // DAN `technician_custody.issued_at`, karena FIFO pemakaian material
        // diurutkan dari `issued_at`.
        return InventoryLedgerClock::during($transactionAt, fn () => $this->issueNow($cabang, $technician, $lines, $actor));
    }

    /**
     * @param  list<array{item_id:int, qty?:float, lot_no?:?string, entered_pack_qty?:?float, serial_numbers?:list<string>, roll_codes?:list<string>}>  $lines
     * @return list<InventoryTransaction>
     */
    private function issueNow(Pop $cabang, User $technician, array $lines, User $actor): array
    {
        if (! $cabang->isCabang()) {
            throw new InvalidArgumentException("Issue cuma boleh dari Gudang Region — {$cabang->name} bertipe '{$cabang->type}'.");
        }

        if ($lines === []) {
            throw new InvalidArgumentException('Issue wajib py minimal 1 baris barang.');
        }

        $this->assertIssueAllowed($cabang, $technician, $actor);

        // Urutkan per item_id — cegah deadlock lock-ordering (lihat catatan
        // sama di InventoryReceiveService::receiveBatch()).
        usort($lines, fn ($a, $b) => $a['item_id'] <=> $b['item_id']);

        return DB::transaction(function () use ($cabang, $technician, $lines, $actor) {
            $referenceNumber = app(NumberSequenceService::class)->ledgerNumber('ISS');
            $transactions = [];

            foreach ($lines as $line) {
                $item = Item::findOrFail($line['item_id']);
                if ($item->isNonOperational()) {
                    throw new InvalidArgumentException('Barang nonoperasional tidak dapat diserahkan ke custody teknisi.');
                }

                $transactions[] = match ($item->tracking_type) {
                    TrackingType::SERIALIZED => $this->issueSerialized($referenceNumber, $cabang, $technician, $item, $line['serial_numbers'] ?? [], $actor),
                    TrackingType::ROLL => $this->issueRoll($referenceNumber, $cabang, $technician, $item, $line['roll_codes'] ?? [], $actor),
                    default => $this->issueQuantity($referenceNumber, $cabang, $technician, $item, (float) ($line['qty'] ?? 0), $line['lot_no'] ?? null, $actor, isset($line['entered_pack_qty']) ? (float) $line['entered_pack_qty'] : null),
                };
            }

            return array_merge(...$transactions);
        });
    }

    /**
     * @return list<InventoryTransaction>
     */
    private function issueSerialized(string $referenceNumber, Pop $cabang, User $technician, Item $item, array $serialNumbers, User $actor): array
    {
        if ($serialNumbers === []) {
            throw new InvalidArgumentException("Item {$item->name} SERIALIZED — daftar serial number wajib diisi.");
        }

        $transactions = [];

        foreach ($serialNumbers as $serialNumber) {
            // lockForUpdate() — dua issue() bersamaan buat SN yang sama gak
            // boleh dua-duanya lolos cek AVAILABLE lalu dua-duanya nulis
            // ISSUED (ketauan audit 2026-09-02: qty path selalu lock,
            // serial path sebelumnya enggak — satu SN fisik bisa "ke-issue"
            // ke 2 teknisi kalau race).
            $serial = InventorySerial::query()
                ->where('item_id', $item->id)
                ->where('serial_number', $serialNumber)
                ->where('status', SerialStatus::AVAILABLE->value)
                ->where('current_pop_id', $cabang->id)
                ->lockForUpdate()
                ->first();

            if (! $serial) {
                throw new InvalidArgumentException("SN {$serialNumber} tidak tersedia di {$cabang->name}.");
            }

            // Gate kondisi (analisa-gap-kondisi-barang.md rancangan poin 4)
            // — SN bekas balik dari pelanggan (`used_good`/`used_damaged`)
            // yang BELUM dicek fisik gak boleh lolos Issue, walau statusnya
            // udah AVAILABLE lagi. Ditegakkan DI SINI (Service), bukan cuma
            // exclude dari dropdown UI, biar gak bisa dilewat lewat SN
            // manual/scan.
            if (! $serial->isClearedForIssue()) {
                throw new InvalidArgumentException("SN {$serialNumber} bekas balik dari pemakaian dan belum dicek fisik — lakukan aksi \"Sudah Dicek\" di Lacak Barang dulu sebelum diissue ulang.");
            }

            $serial->update([
                'status' => SerialStatus::ISSUED,
                'current_pop_id' => null,
                'current_technician_id' => $technician->id,
                'issued_from_pop_id' => $cabang->id,
                // Custody episode baru — reset sinyal overdue dari episode lama
                // (kalau SN ini pernah expired, direturn, lalu diissue ulang).
                'expired_at' => null,
            ]);

            $transactions[] = InventoryTransaction::create([
                'type' => InventoryTransactionType::ISSUE,
                'reference_number' => $referenceNumber,
                'item_id' => $item->id,
                'serial_id' => $serial->id,
                'qty' => 1,
                'unit_price_snapshot' => $this->resolveLastCost($item, null),
                'from_pop_id' => $cabang->id,
                'to_technician_id' => $technician->id,
                'created_by' => $actor->id,
            ]);
        }

        return $transactions;
    }

    /**
     * Issue roll kabel (App\Enums\TrackingType::ROLL) — pick roll UTUH yang
     * masih AVAILABLE di region, lock (sama alasan `issueSerialized()`: cegah
     * 2 issue bersamaan ngerebut roll fisik yang sama), transisi ke ISSUED.
     * Qty ledger = `length_remaining` roll SAAT diissue (biasanya =
     * `length_total`, roll baru belum pernah dipotong).
     *
     * @param  list<string>  $rollCodes
     * @return list<InventoryTransaction>
     */
    private function issueRoll(string $referenceNumber, Pop $cabang, User $technician, Item $item, array $rollCodes, User $actor): array
    {
        if ($rollCodes === []) {
            throw new InvalidArgumentException("Item {$item->name} ROLL — daftar roll ID wajib diisi.");
        }

        $transactions = [];

        foreach ($rollCodes as $rollCode) {
            $roll = InventoryRoll::query()
                ->where('item_id', $item->id)
                ->where('roll_code', $rollCode)
                ->where('status', RollStatus::AVAILABLE->value)
                ->where('current_pop_id', $cabang->id)
                ->lockForUpdate()
                ->first();

            if (! $roll) {
                throw new InvalidArgumentException("Roll {$rollCode} tidak tersedia di {$cabang->name}.");
            }

            $roll->update([
                'status' => RollStatus::ISSUED,
                'current_pop_id' => null,
                'current_technician_id' => $technician->id,
                'issued_from_pop_id' => $cabang->id,
                // Custody episode baru — reset sinyal overdue dari episode lama.
                'expired_at' => null,
            ]);

            $transactions[] = InventoryTransaction::create([
                'type' => InventoryTransactionType::ISSUE,
                'reference_number' => $referenceNumber,
                'item_id' => $item->id,
                'roll_id' => $roll->id,
                'qty' => $roll->length_remaining,
                'unit_price_snapshot' => $roll->unit_price_snapshot,
                'from_pop_id' => $cabang->id,
                'to_technician_id' => $technician->id,
                'created_by' => $actor->id,
            ]);
        }

        return $transactions;
    }

    /**
     * @return list<InventoryTransaction>
     */
    private function issueQuantity(string $referenceNumber, Pop $cabang, User $technician, Item $item, float $qty, ?string $lotNo, User $actor, ?float $enteredPackQty = null): array
    {
        if ($qty <= 0) {
            throw new InvalidArgumentException("Qty issue {$item->name} harus lebih besar dari nol.");
        }

        // `lotNo` datang dari row spesifik yang diklik staf di Kelola
        // Stok/panel "Stok Tersedia" (setiap lot QUANTITY tampil sebagai
        // baris terpisah sejak ADHOC-75) — bukan diketik bebas, jadi gak
        // perlu divalidasi terhadap tracking_type di sini. Lot yang salah/gak
        // ada otomatis kena guard "stok tidak cukup" di bawah.
        $lotNo = $lotNo ?? '';

        $balance = InventoryBalance::query()
            ->where('pop_id', $cabang->id)
            ->where('item_id', $item->id)
            ->where('lot_no', $lotNo)
            ->lockForUpdate()
            ->first();

        if (! $balance || $balance->qty < $qty) {
            $available = $balance?->qty ?? 0;
            throw new InvalidArgumentException("Stok {$item->name} di {$cabang->name} tidak cukup: diminta {$qty}, tersedia {$available}.");
        }

        $balance->decrement('qty', $qty);

        $unitPrice = $this->resolveLastCost($item, $lotNo === '' ? null : $lotNo);

        TechnicianCustody::create([
            'technician_id' => $technician->id,
            'issued_from_pop_id' => $cabang->id,
            'item_id' => $item->id,
            'lot_no' => $lotNo === '' ? null : $lotNo,
            'qty_remaining' => $qty,
            'unit_price_snapshot' => $unitPrice,
            'status' => CustodyStatus::ISSUED,
            'issued_at' => InventoryLedgerClock::now(),
        ]);

        return [InventoryTransaction::create([
            'type' => InventoryTransactionType::ISSUE,
            'reference_number' => $referenceNumber,
            'item_id' => $item->id,
            'lot_no' => $lotNo === '' ? null : $lotNo,
            'qty' => $qty,
            'entered_pack_qty' => $enteredPackQty,
            'unit_price_snapshot' => $unitPrice,
            'from_pop_id' => $cabang->id,
            'to_technician_id' => $technician->id,
            'created_by' => $actor->id,
        ])];
    }

    /**
     * Sama persis `InventoryTransferService::resolveLastCost()` (baca
     * docblock di sana buat alasan filter `type=RECEIVE`) — duplikasi sadar
     * (dua pemanggil, belum sepadan diabstraksi jadi service/trait baru —
     * YAGNI). Kalau nanti muncul pemanggil ketiga, baru pantas ditarik jadi
     * satu tempat.
     *
     * `$lotNo` SELALU jadi filter (bukan "null = skip filter" kayak
     * sebelumnya) — ketauan bug 2026-09-16 (ADHOC-75): begitu 1 barang
     * QUANTITY bisa py 2 lot aktif harga beda, "skip filter kalau null"
     * bikin issue dari lot Lama (`lot_no=''`→`null`) malah kebaca harga lot
     * Baru (RECEIVE TERAKHIR overall, bukan RECEIVE TERAKHIR ke lot itu).
     * Aman buat SERIALIZED (`resolveLastCost($item, null)` dari
     * `issueSerialized()`) karena RECEIVE serial emang gak pernah nulis
     * `lot_no` (selalu NULL by design) — filter `whereNull` di situ setara
     * "gak difilter" tanpa efek samping.
     */
    private function resolveLastCost(Item $item, ?string $lotNo): ?float
    {
        $price = InventoryTransaction::query()
            ->where('item_id', $item->id)
            ->where('type', InventoryTransactionType::RECEIVE->value)
            ->whereNotNull('unit_price_snapshot')
            ->where('lot_no', $lotNo)
            ->latest('id')
            ->value('unit_price_snapshot');

        return $price !== null ? (float) $price : null;
    }

    /**
     * Pembagian tugas PIC Gudang vs Region Admin (ADHOC-120,
     * docs/plan/warehouse/rancangan-teknisi-pic-gudang-cabang.md §7, §8
     * Kelompok H2). Berlaku dari SEMUA jalur masuk — jangan diduplikasi di
     * controller.
     *
     * 1. Issue ke diri sendiri DITOLAK, KECUALI pelakunya `pic_gudang` yang
     *    mengeluarkan dari gudang region penunjukannya sendiri (§7.3, direvisi
     *    keputusan user 2026-11-14 "Opsi B"). Alasannya lapangan: PIC juga
     *    teknisi yang dapat task FOP, dan menunggu Region Admin bikin barang
     *    telat. Kontrolnya pindah dari PENCEGAHAN ke PEMANTAUAN — transaksi
     *    self-issue (`created_by` = `to_technician_id`) muncul di Laporan
     *    Gudang bagian "Dikeluarkan untuk Diri Sendiri"
     *    (WarehouseReportController::buildSelfIssueRows()). Role lain tetap
     *    ditolak: buat mereka pengeluar = penerima tidak pernah masuk akal.
     * 2. `pop_admin` di region yang SUDAH punya PIC aktif cuma boleh issue ke
     *    salah satu PIC region itu (§7.1).
     * 3. `pic_gudang` cuma boleh issue dari gudang region yang jadi
     *    penunjukannya (`warehouse_pop_pics`) — PENTING buat PIC yang
     *    scope-nya `all_pop` (teknisi keliling): scope mengizinkan dia
     *    MELIHAT semua region, tapi hak TULIS gudang tetap dibatasi ke
     *    region penunjukannya saja (§5.3.6).
     */
    private function assertIssueAllowed(Pop $cabang, User $technician, User $actor): void
    {
        $actorRoleCode = $actor->role?->code;

        // Cek penunjukan PIC DULU, sebelum aturan "diri sendiri". Kalau urutannya
        // terbalik, PIC yang belum ditunjuk ke region mana pun (role sudah
        // `pic_gudang`, baris `warehouse_pop_pics` belum ada) dapat pesan
        // "tidak bisa untuk diri sendiri" — menyesatkan, padahal masalahnya
        // penunjukan (kejadian 2026-11-14).
        if ($actorRoleCode === 'pic_gudang' && ! $actor->isPicGudangOf($cabang)) {
            throw new InvalidArgumentException($actor->picGudangPops()->exists()
                ? "Region {$cabang->name} bukan gudang yang Anda kelola sebagai PIC Gudang."
                : 'Anda belum ditunjuk sebagai PIC Gudang region mana pun. Minta admin menunjuk Anda lewat menu Gudang › PIC Gudang.');
        }

        if ($actor->is($technician) && $actorRoleCode !== 'pic_gudang') {
            throw new InvalidArgumentException('Barang tidak bisa dikeluarkan untuk diri sendiri.');
        }

        if ($actorRoleCode === 'pop_admin' && $cabang->hasActivePicGudang()) {
            $picIds = $cabang->gudangPics()->pluck('users.id');
            if (! $picIds->contains($technician->id)) {
                throw new InvalidArgumentException(
                    "Gudang {$cabang->name} sudah punya PIC Gudang — Region Admin cuma boleh keluarkan barang untuk PIC Gudang region ini."
                );
            }
        }
    }
}
