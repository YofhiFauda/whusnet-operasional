<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master Kategori Upgrade/Downgrade — alasan pelanggan ganti paket, tabel
 * "Kategori" / grafik "PRESENTASE KATEGORI" di Laporan CS. Wajib dipilih di
 * form Request Upgrade/Downgrade DAN form Ganti Paket langsung; disimpan di
 * `package_change_requests.category_id`.
 */
#[Fillable(['name', 'sort_order', 'is_active'])]
class PackageChangeCategory extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function packageChangeRequests(): HasMany
    {
        return $this->hasMany(PackageChangeRequest::class, 'category_id');
    }

    /** Pemakai kategori — nama seragam untuk master CRUD (cek sebelum hapus). */
    public function usages(): HasMany
    {
        return $this->packageChangeRequests();
    }
}
