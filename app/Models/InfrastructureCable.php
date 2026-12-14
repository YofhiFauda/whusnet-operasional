<?php

namespace App\Models;

use App\Enums\CableStatus;
use Database\Factories\InfrastructureCableFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ruas kabel infrastruktur (ADHOC-326): garis fisik dari ujung A (pemasok) ke
 * ujung B (penerima), mis. "ODP I1-1 → ODP-I1-2 · kabel DC-8C-I1-1-I1-2".
 *
 * Kabel BUKAN level pohon `network_nodes` — pohon tetap menjawab "siapa
 * menyuplai siapa" (kapasitas PON, area kerja), kabel menjawab "lewat kabel
 * fisik apa, sepanjang berapa, kondisinya bagaimana".
 *
 * Meter terpasang milik kabel ini sendiri (`infrastructure_balances` dengan
 * `location_key = cable:{id}`), bukan milik node ujung. Semua penulisan lewat
 * `InfrastructureCableService` — jangan `update()` status/ujung dari controller.
 */
#[Fillable([
    'pop_id',
    'code',
    'cable_item_id',
    'core_count',
    'end_a_node_id',
    'end_b_node_id',
    'design_length_m',
    'status',
    'notes',
    'created_by',
    'updated_by',
])]
class InfrastructureCable extends Model
{
    /** @use HasFactory<InfrastructureCableFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CableStatus::class,
            'core_count' => 'integer',
            'design_length_m' => 'decimal:2',
        ];
    }

    public function pop(): BelongsTo
    {
        return $this->belongsTo(Pop::class);
    }

    public function cableItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'cable_item_id');
    }

    public function endA(): BelongsTo
    {
        return $this->belongsTo(NetworkNode::class, 'end_a_node_id');
    }

    public function endB(): BelongsTo
    {
        return $this->belongsTo(NetworkNode::class, 'end_b_node_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function balances(): HasMany
    {
        return $this->hasMany(InfrastructureBalance::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    public function actions(): HasMany
    {
        return $this->hasMany(TaskInfrastructureAction::class);
    }

    /**
     * Filter Region scope: kabel milik Region yang boleh dilihat aktor. Pemanggil
     * WAJIB memutuskan akses penuh lewat `EffectiveAccessService::hasAllPopAccess()`
     * dulu — array kosong di sini berarti "tidak ada Region", bukan "semua".
     *
     * @param  list<int>  $popIds
     */
    public function scopeInPops(Builder $query, array $popIds): Builder
    {
        return $query->whereIn($this->qualifyColumn('pop_id'), $popIds);
    }

    /**
     * Meter terpasang sekarang = saldo lokasi kabel (DEPLOY − RETRIEVE/koreksi),
     * dijumlah lintas roll. Satu query; untuk daftar pakai `withSum`.
     */
    public function installedMeters(): float
    {
        return (float) $this->balances()->sum('qty');
    }

    /**
     * "250 m" / "12,5 m" — format meter tampilan Indonesia tanpa nol desimal.
     */
    public static function meters(float $meters): string
    {
        $text = number_format($meters, 2, ',', '.');

        return (str_ends_with($text, ',00') ? substr($text, 0, -3) : rtrim($text, '0')).' m';
    }

    /**
     * "ODP I1-1 → ODP-I1-2" — urutan selalu A (pemasok) lalu B (penerima).
     */
    public function routeLabel(): string
    {
        return ($this->endA?->code ?? '?').' → '.($this->endB?->code ?? '?');
    }
}
