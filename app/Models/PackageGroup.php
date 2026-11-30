<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Master Group Paket — sub-kelompok di bawah `PackageCategory`.
 *
 * Seperti kategori, `internet_packages.package_group` menyimpan `name` group
 * ini apa adanya sebagai string (bukan FK). Mengganti `name` di sini TIDAK
 * mengubah paket yang sudah memakai nama lama.
 */
#[Fillable([
    'package_category_id',
    'name',
    'is_active',
    'sort_order',
])]
class PackageGroup extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PackageCategory::class, 'package_category_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Group aktif milik kategori bernama `$categoryName` — dipakai validasi
     * form paket (yang mengirim NAMA kategori, bukan id).
     */
    public static function existsForCategory(string $categoryName, string $groupName): bool
    {
        return static::active()
            ->where('name', $groupName)
            ->whereHas('category', fn ($query) => $query->where('name', $categoryName))
            ->exists();
    }
}
