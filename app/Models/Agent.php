<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuditLogs;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master data mitra Agent untuk REFERRAL — Business Development memilih agent
 * ini saat mendaftarkan pelanggan (Skema 3, 2026-09-12).
 *
 * Sejak 2026-12-07 orang yang sama juga bisa punya akun penagih (role
 * `agent`), ditautkan lewat `user_id`. Master ini tetap sumber dropdown
 * referral; tugas menagih dicatat di akun user-nya, bukan di sini
 * (rancangan-agent-penagih.md §1.2).
 */
#[Fillable(['code', 'name', 'phone', 'is_active', 'user_id'])]
class Agent extends Model
{
    use RecordsAuditLogs;

    protected string $auditModule = 'Master Agent';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /**
     * Akun penagih orang ini (kalau ada).
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
