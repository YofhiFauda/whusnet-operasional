<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;

/**
 * Master Kategori Cancel Registrasi — grafik "Count of KATEGORI CANCEL" di
 * Laporan CS. Dipakai di `customers.cancel_category_id`.
 *
 * Kategori DIPILIH SAAT MENOLAK (keputusan user 2026-12-07) di tiap form tolak:
 * Verifikasi Registrasi, Batal Survey, Batal Pemasangan, Tolak Verifikasi
 * Admin — satu daftar master yang sama untuk semua tahap. Dulu diisi CS
 * belakangan dari Laporan CS, padahal yang tahu kenapa pelanggan gagal adalah
 * penolaknya; CS jadi menebak ulang dari teks alasan. Laporan CS kini cuma
 * mengisi baris lama (sebelum aturan ini) yang belum punya kategori.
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

    /**
     * Validasi `cancel_category_id` di form tolak — wajib, hanya kategori
     * AKTIF (nonaktif = tidak boleh dipilih untuk penolakan baru).
     *
     * @return array{rules: array<string, list<mixed>>, messages: array<string, string>}
     */
    public static function rejectValidation(): array
    {
        return [
            'rules' => [
                'cancel_category_id' => ['required', 'integer', Rule::exists('registration_cancel_categories', 'id')->where('is_active', true)],
            ],
            'messages' => [
                'cancel_category_id.required' => 'Kategori Cancel wajib dipilih.',
                'cancel_category_id.integer' => 'Kategori Cancel tidak valid.',
                'cancel_category_id.exists' => 'Kategori Cancel tidak ditemukan atau sudah nonaktif.',
            ],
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
