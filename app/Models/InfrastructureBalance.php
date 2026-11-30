<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stok QUANTITY/ROLL yang SAAT INI dideploy ke titik infrastruktur jaringan
 * (ODC/ODP/splitter). Kabel ikut sejak B1 analisa skala 10k (2026-11-25,
 * keputusan user membalik §16.4 #2): `lot_no` = kode roll, qty = meter. Proyeksi yang DITURUNKAN dari `inventory_transactions`
 * (tipe DEPLOY/RETRIEVE_INFRA), bukan sumber kebenaran sendiri. Jangan
 * pernah di-`update()` qty-nya langsung dari Controller — itu tugas Service
 * yang JUGA menulis baris ledger di transaksi yang sama.
 *
 * TERPISAH dari `inventory_balances` (yang khusus gudang `pusat`/`cabang` —
 * lihat `Pop::WAREHOUSE_TYPES`) karena `network_node_id` di sini tidak punya
 * batasan tipe POP sama sekali; mencampur keduanya berarti melonggarkan
 * guard gudang yang sudah ada, di luar cakupan ini (§3.6 design spec).
 *
 * TIDAK ADA konsep low-stock-alert di sini (beda dari `InventoryBalance`) —
 * tabel ini cuma "berapa barang ini yang sekarang dideploy di node ini".
 */
#[Fillable([
    'item_id',
    'lot_no',
    'network_node_id',
    'pop_id',
    'infrastructure_slot_id',
    'infrastructure_port_id',
    'infrastructure_cable_id',
    'location_key',
    'qty',
])]
class InfrastructureBalance extends Model
{
    /**
     * `location_key` SELALU diturunkan dari kolom lokasi — tidak pernah diisi
     * tangan — supaya unique key `(item_id, lot_no, location_key)` tidak bisa
     * dilewati baris yang lupa mengisinya (default '' akan saling tabrak).
     */
    protected static function booted(): void
    {
        static::saving(function (self $balance): void {
            $balance->location_key = self::locationKeyFor($balance->only([
                'network_node_id', 'pop_id', 'infrastructure_slot_id', 'infrastructure_port_id', 'infrastructure_cable_id',
            ]));
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'decimal:2',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function networkNode(): BelongsTo
    {
        return $this->belongsTo(NetworkNode::class);
    }

    /**
     * POP Cabang atau Mini POP tempat saldo qty non-kabel terpasang langsung.
     */
    public function pop(): BelongsTo
    {
        return $this->belongsTo(Pop::class);
    }

    // Nama kolom *_slot_id/*_port_id bersifat historis: kini berisi id node bertipe
    // Slot / PON / Port Switch di network_nodes (FK ke network_nodes.id).
    public function infrastructureSlot(): BelongsTo
    {
        return $this->belongsTo(NetworkNode::class, 'infrastructure_slot_id');
    }

    public function infrastructurePort(): BelongsTo
    {
        return $this->belongsTo(NetworkNode::class, 'infrastructure_port_id');
    }

    /**
     * Ruas kabel pemilik meter ini (ADHOC-326). Terisi = saldo milik kabel,
     * kolom lokasi node lainnya kosong.
     */
    public function infrastructureCable(): BelongsTo
    {
        return $this->belongsTo(InfrastructureCable::class);
    }

    /**
     * Kunci lokasi satu baris saldo ("port:12", "slot:7", "node:3", "pop:2"),
     * prioritas posisi terdalam — sama dengan urutan baca lokasi saldo di
     * Gudang/Peta. Ada karena unique key `(item_id, lot_no, location_key)`:
     * unique di atas empat kolom nullable TIDAK menolak dobel (NULL ≠ NULL di
     * MySQL/SQLite), padahal dobel itulah yang dulu bisa muncul saat dua
     * transaksi membuat baris saldo bersamaan.
     *
     * Kabel ("cable:5", ADHOC-326) didahulukan: meter yang dipasang lewat
     * ruas kabel milik kabel itu, bukan node tempat teknisi berdiri.
     *
     * @param  array{network_node_id?: ?int, pop_id?: ?int, infrastructure_slot_id?: ?int, infrastructure_port_id?: ?int, infrastructure_cable_id?: ?int}  $columns
     */
    public static function locationKeyFor(array $columns): string
    {
        return match (true) {
            ($columns['infrastructure_cable_id'] ?? null) !== null => 'cable:'.$columns['infrastructure_cable_id'],
            ($columns['infrastructure_port_id'] ?? null) !== null => 'port:'.$columns['infrastructure_port_id'],
            ($columns['infrastructure_slot_id'] ?? null) !== null => 'slot:'.$columns['infrastructure_slot_id'],
            ($columns['network_node_id'] ?? null) !== null => 'node:'.$columns['network_node_id'],
            ($columns['pop_id'] ?? null) !== null => 'pop:'.$columns['pop_id'],
            default => '',
        };
    }
}
