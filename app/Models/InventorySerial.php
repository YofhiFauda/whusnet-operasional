<?php

namespace App\Models;

use App\Enums\DeviceOwnership;
use App\Enums\ItemCondition;
use App\Enums\OwnershipMode;
use App\Enums\SerialStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Satu baris per unit fisik barang SERIALIZED (modem, ONT, router, OTDR).
 * `status` SATU-SATUNYA acuan (`SerialStatus`) — jangan bikin status lain di
 * tempat lain (§16.6 warehouse_inventory_asset_traceability_analysis_advanced).
 *
 * `current_pop_id`/`current_technician_id`/`customer_id` — cuma SATU yang
 * relevan tergantung `status`. Konsistensinya ditegakkan Service (Fase
 * berikutnya), BUKAN model ini atau DB constraint.
 *
 * `customer_id` cuma NUNJUK ke pelanggan buat traceability — device fisik
 * (SN modem, dst) tetap `customer_technical_details` sebagai sumber
 * kebenaran instalasi (§29.3 analisa pertama), TIDAK disalin ke sini.
 */
#[Fillable([
    'item_id',
    'serial_number',
    'mac_address',
    'status',
    'condition',
    'condition_checked_at',
    'condition_checked_by',
    'ownership',
    'current_pop_id',
    'current_network_node_id',
    'current_mini_pop_id',
    'current_infrastructure_pop_id',
    'current_infrastructure_slot_id',
    'current_infrastructure_port_id',
    'current_technician_id',
    'issued_from_pop_id',
    'customer_id',
    'fop_task_id',
    'installed_at',
    'expired_at',
])]
class InventorySerial extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SerialStatus::class,
            'condition' => ItemCondition::class,
            'ownership' => DeviceOwnership::class,
            'condition_checked_at' => 'datetime',
            'installed_at' => 'datetime',
            'expired_at' => 'datetime',
            'current_network_node_id' => 'integer',
            'current_mini_pop_id' => 'integer',
            'current_infrastructure_pop_id' => 'integer',
            'current_infrastructure_slot_id' => 'integer',
            'current_infrastructure_port_id' => 'integer',
        ];
    }

    /**
     * Mini POP tempat SN ini DEPLOYED langsung (tanpa OLT/Switch tujuan).
     * Bukan `currentPop` — itu Gudang (§16.1).
     */
    public function currentMiniPop(): BelongsTo
    {
        return $this->belongsTo(Pop::class, 'current_mini_pop_id');
    }

    public function currentInfrastructurePop(): BelongsTo
    {
        return $this->belongsTo(Pop::class, 'current_infrastructure_pop_id');
    }

    // Nama kolom *_slot_id/*_port_id bersifat historis: kini berisi id node bertipe
    // Slot / PON / Port Switch di network_nodes (FK ke network_nodes.id).
    public function currentInfrastructureSlot(): BelongsTo
    {
        return $this->belongsTo(NetworkNode::class, 'current_infrastructure_slot_id');
    }

    public function currentInfrastructurePort(): BelongsTo
    {
        return $this->belongsTo(NetworkNode::class, 'current_infrastructure_port_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Teks siap pakai buat baris "Jual Modem" di invoice (rancangan
     * 2026-10-31, `docs/plan/warehouse/
     * rancangan-modem-terjual-visibilitas-dan-rekonsiliasi.md` §3) — satu
     * sumber format dipakai `CustomerVerificationController::finalVerify()`
     * dan jalur C-REQ/MTN, supaya keterangan modem konsisten di mana pun
     * baris ini terbit. Merek/model dari `Item` (bukan kolom di SN ini
     * sendiri); kalau item-nya belum di-load, relasi di-load otomatis.
     */
    public function modemSaleDescription(): string
    {
        $this->loadMissing('item');
        $label = trim(($this->item?->brand ?? '').' '.($this->item?->model ?? ''));
        $label = $label !== '' ? $label : ($this->item?->name ?? 'Modem');

        return "Pembelian modem {$label} · SN {$this->serial_number}";
    }

    public function currentPop(): BelongsTo
    {
        return $this->belongsTo(Pop::class, 'current_pop_id');
    }

    public function currentNetworkNode(): BelongsTo
    {
        return $this->belongsTo(NetworkNode::class, 'current_network_node_id');
    }

    public function currentTechnician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_technician_id');
    }

    /**
     * Gudang cabang asal ISSUE terakhir — dipakai scoping POP halaman Custody
     * (§2.6 rancangan-ui.md). Beda dari `currentPop` ("lokasi sekarang kalau
     * lagi di gudang") — kolom ini gak pernah null-balik begitu pernah
     * diissue, walau SN-nya sekarang udah pindah ke custody/terpasang.
     */
    public function issuedFromPop(): BelongsTo
    {
        return $this->belongsTo(Pop::class, 'issued_from_pop_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function fopTask(): BelongsTo
    {
        return $this->belongsTo(FopTask::class);
    }

    public function retrievalLogs(): HasMany
    {
        return $this->hasMany(DeviceRetrievalLog::class, 'serial_id');
    }

    public function latestRetrievalLog(): HasOne
    {
        return $this->hasOne(DeviceRetrievalLog::class, 'serial_id')->latestOfMany('retrieved_at');
    }

    public function conditionCheckedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'condition_checked_by');
    }

    /**
     * Kondisi baru lolos langsung. Kondisi bekas baik perlu pemeriksaan,
     * sedangkan kondisi rusak selalu ditolak walau sudah diperiksa.
     */
    public function isClearedForIssue(): bool
    {
        return $this->condition !== ItemCondition::USED_DAMAGED
            && (($this->condition ?? ItemCondition::NEW) === ItemCondition::NEW || $this->condition_checked_at !== null);
    }

    /**
     * Khusus Jual Beli antar Cabang: beda dari isClearedForIssue(), barang
     * rusak BOLEH dijual asal sudah diperiksa fisik (condition_checked_at
     * terisi) — pembeli (Cabang lain) tahu kondisinya lewat badge kondisi.
     * Jangan dipakai di luar alur Jual Beli (Issue/InventoryService tetap
     * pakai isClearedForIssue() yang menolak barang rusak total).
     */
    public function isClearedForBranchSale(): bool
    {
        return ($this->condition ?? ItemCondition::NEW) === ItemCondition::NEW
            || $this->condition_checked_at !== null;
    }

    public function scopeStatus($query, SerialStatus $status)
    {
        return $query->where('status', $status->value);
    }

    /**
     * Sinyal "sudah lewat waktu dipegang teknisi, belum dikembalikan/
     * dipasang" (laporan user 2026-11-05 — auto-expire 24 jam/ganti hari).
     * SENGAJA bukan status terminal (lihat docblock migration
     * `add_expired_at_for_technician_custody_auto_expire`) — `status` tetap
     * `ISSUED`, install/deploy/Reassign-return SEMUA tetap jalan normal
     * walau SN ini sudah ditandai overdue.
     */
    public function isExpired(): bool
    {
        return $this->expired_at !== null;
    }

    /**
     * Predikat doang — BUKAN enforcement. Guard transisi sungguhan (nolak
     * `INSTALLED` buat selain `OwnershipMode::INSTALLABLE`) wajib ditulis di
     * Service pas Fase Service, bukan cuma dicek di sini lalu diabaikan.
     * Lihat §16.2 warehouse_inventory_asset_traceability_analysis_advanced.
     */
    public function isEligibleForInstall(): bool
    {
        return $this->item?->ownership_mode === OwnershipMode::INSTALLABLE;
    }
}
