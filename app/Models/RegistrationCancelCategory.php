<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master Kategori Cancel Registrasi — grafik "Count of KATEGORI CANCEL" di
 * Laporan CS. Diisi CS BELAKANGAN dari halaman Laporan CS untuk pelanggan
 * berstatus `rejected` (bukan di tombol tolak: ada ±6 jalur penolakan di
 * modul berbeda dan penolaknya bukan CS). Dipakai di `customers.cancel_category_id`.
 */
#[Fillable(['name', 'sort_order', 'is_active'])]
class RegistrationCancelCategory extends Model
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

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class, 'cancel_category_id');
    }

    /** Pemakai kategori — nama seragam untuk master CRUD (cek sebelum hapus). */
    public function usages(): HasMany
    {
        return $this->customers();
    }
}
