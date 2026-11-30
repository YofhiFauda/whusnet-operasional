<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengaturan Over Kabel (ADHOC-334) — jatah kabel gratis + tarif per meter
 * kelebihan, GLOBAL untuk semua pelanggan (keputusan user K1).
 *
 * Insert-only: tiap perubahan menambah baris baru, yang berlaku = baris
 * terbaru. Jangan di-update di tempat — riwayat perubahan tarif hilang dan
 * tidak ada lagi jejak dasar hitungan kalau ada tagihan yang dipertanyakan.
 */
#[Fillable([
    'free_meters',
    'price_per_meter',
    'created_by',
])]
class CableOverageRate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'free_meters' => 'decimal:2',
            'price_per_meter' => 'decimal:2',
        ];
    }

    public static function current(): ?self
    {
        return static::query()->latest('id')->first();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
