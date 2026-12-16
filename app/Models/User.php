<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserStatus;
use App\Models\Concerns\RecordsAuditLogs;
use App\Services\EffectiveAccessService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use NotificationChannels\WebPush\HasPushSubscriptions;

#[Fillable(['name', 'email', 'password', 'phone', 'status', 'role_id', 'parent_collector_id', 'is_pengajuan_barang_approver'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable, RecordsAuditLogs;

    protected string $auditModule = 'User Management';

    protected array $auditEvents = ['deleted'];

    protected array $auditHidden = [
        'password',
        'remember_token',
        'email_verified_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'is_pengajuan_barang_approver' => 'boolean',
        ];
    }

    /**
     * Get the role associated with the user.
     */
    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function userPops(): HasMany
    {
        return $this->hasMany(UserPop::class);
    }

    public function roleScopes(): HasMany
    {
        return $this->hasMany(UserRoleScope::class);
    }

    /**
     * Custody barang QUANTITY/BATCH yang lagi dipegang user ini sebagai
     * teknisi (ADHOC-54). Cuma relasi query — FIFO consumption lintas baris
     * itu tugas `InventoryService::consumeFromCustody()` (Fase Service).
     */
    public function technicianCustodies(): HasMany
    {
        return $this->hasMany(TechnicianCustody::class, 'technician_id');
    }

    /**
     * Check if the user has a specific role by code.
     */
    public function hasRole(string|array $roles): bool
    {
        $roleCode = $this->role?->code;
        if (! $roleCode) {
            return false;
        }

        $rolesArray = is_array($roles) ? $roles : func_get_args();

        return in_array($roleCode, $rolesArray, true);
    }

    /**
     * Check if the user has a specific permission.
     */
    public function hasPermission(string $permission): bool
    {
        return app(EffectiveAccessService::class)->userCan($this, $permission);
    }

    /**
     * Check whether the user should be treated as a full-access admin.
     */
    public function hasFullAccess(): bool
    {
        return $this->hasPermission('*');
    }

    /**
     * Check whether the user is a technician role (termasuk `pic_gudang` —
     * lihat Role::TECHNICIAN_CODES).
     */
    public function isTechnician(): bool
    {
        return $this->hasRole(Role::TECHNICIAN_CODES);
    }

    /**
     * Query scope: user yang role-nya teknisi lapangan (Role::TECHNICIAN_CODES).
     * Pengganti `where('code', 'teknisi')` yang ditulis manual — pakai ini
     * supaya `pic_gudang` otomatis ikut di semua titik yang mencari teknisi.
     */
    public function scopeTechnicians(Builder $query): Builder
    {
        return $query->whereHas('role', fn ($q) => $q->whereIn('code', Role::TECHNICIAN_CODES));
    }

    /**
     * Query scope: akun agent penagih (role `agent`) — satu-satunya identitas
     * agent sejak 2026-12-12 (rancangan-satu-master-agent.md).
     */
    public function scopeAgentAccounts(Builder $query): Builder
    {
        return $query->whereHas('role', fn ($q) => $q->where('code', 'agent'));
    }

    /**
     * Region gudang yang jadi tanggung jawab user ini sebagai PIC (tabel
     * `warehouse_pop_pics`) — TERPISAH dari scope Region-nya (`roleScopes()`).
     * Lihat docs/plan/warehouse/rancangan-teknisi-pic-gudang-cabang.md §5.3.
     *
     * @return BelongsToMany<Pop, $this>
     */
    public function picGudangPops(): BelongsToMany
    {
        return $this->belongsToMany(Pop::class, 'warehouse_pop_pics');
    }

    public function isPicGudangOf(Pop $pop): bool
    {
        return $this->picGudangPops()->whereKey($pop->id)->exists();
    }

    /**
     * Kolektor induk agent ini (rancangan-agent-penagih.md §5.1). Satu agent
     * satu induk — kalau dua, tak jelas ke kolektor mana dia harus setor.
     *
     * @return BelongsTo<User, $this>
     */
    public function parentCollector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_collector_id');
    }

    /**
     * Agent-agent anak kolektor ini.
     *
     * @return HasMany<User, $this>
     */
    public function agents(): HasMany
    {
        return $this->hasMany(User::class, 'parent_collector_id');
    }

    /**
     * Master referral BD milik orang yang sama (`agents.user_id`).
     *
     * @return HasOne<Agent, $this>
     */
    public function agentProfile(): HasOne
    {
        return $this->hasOne(Agent::class, 'user_id');
    }

    public function isAgent(): bool
    {
        return $this->hasRole('agent');
    }

    /**
     * Penagih lapangan yang memakai Worklist: kolektor (termasuk role gabungan
     * `pic_gudang_kolektor`) atau agent. Halaman ADMIN untuk kolektor
     * (Worksheet, cetak kwitansi, bayar mewakili) memakai `isCollector()` —
     * agent tak punya halaman admin sendiri.
     */
    public function isFieldCollector(): bool
    {
        return $this->isCollector() || $this->isAgent();
    }

    /**
     * Kolektor penuh: pemegang pelanggan tugasan (`customers.collector_id`),
     * Worklist, kwitansi, setoran, induk agent. Lihat Role::COLLECTOR_CODES —
     * jangan tulis `hasRole('kolektor')` baru, role gabungan bakal ketinggalan.
     */
    public function isCollector(): bool
    {
        return $this->hasRole(Role::COLLECTOR_CODES);
    }

    /**
     * Role yang tunduk aturan PIC gudang (penunjukan `warehouse_pop_pics`).
     * Lihat Role::PIC_GUDANG_CODES.
     */
    public function isPicGudangRole(): bool
    {
        return $this->hasRole(Role::PIC_GUDANG_CODES);
    }

    /**
     * Teknisi yang mencatat bayar lewat JALUR TEKNISI (pelanggan se-Region
     * scope, tanpa penugasan, snapshot `teknisi`). Teknisi yang juga kolektor
     * (role `pic_gudang_kolektor`) TIDAK termasuk: dalam urusan bayar kolektor
     * menang — dia hanya menagih pelanggan tugasannya, satu jalur, satu saldo
     * (keputusan user ADHOC-386 opsi 1). Pakai ini, bukan `isTechnician()`,
     * di semua gerbang/daftar jalur bayar teknisi; konteks task & gudang
     * tetap `isTechnician()`.
     */
    public function isTechnicianPayer(): bool
    {
        return $this->isTechnician() && ! $this->isCollector();
    }

    /**
     * Query scope: user kolektor penuh (Role::COLLECTOR_CODES).
     */
    public function scopeCollectors(Builder $query): Builder
    {
        return $query->whereHas('role', fn ($q) => $q->whereIn('code', Role::COLLECTOR_CODES));
    }

    /**
     * Query scope: teknisi yang membayar lewat jalur teknisi — lihat
     * isTechnicianPayer().
     */
    public function scopeTechnicianPayers(Builder $query): Builder
    {
        return $query->whereHas('role', fn ($q) => $q
            ->whereIn('code', Role::TECHNICIAN_CODES)
            ->whereNotIn('code', Role::COLLECTOR_CODES));
    }

    /**
     * Get the Region assigned to the user.
     *
     * @return BelongsToMany<Pop, $this>
     */
    public function pops()
    {
        return $this->belongsToMany(Pop::class, 'user_pops');
    }

    /**
     * Pelanggan yang rutin ditagih user ini (kalau dia kolektor) — rute
     * permanen `customers.collector_id`, bukan snapshot per transaksi.
     *
     * @return HasMany<Customer, $this>
     */
    public function assignedCustomers()
    {
        return $this->hasMany(Customer::class, 'collector_id');
    }

    /**
     * Pelanggan yang dibawa (referral) akun agent ini —
     * `customers.referral_agent_user_id` (rancangan-satu-master-agent.md).
     *
     * @return HasMany<Customer, $this>
     */
    public function referredCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'referral_agent_user_id');
    }

    /**
     * Pelanggan yang ditagih akun agent ini — `customers.collecting_agent_id`.
     *
     * @return HasMany<Customer, $this>
     */
    public function collectedCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'collecting_agent_id');
    }

    /**
     * Unread notification count buat badge lonceng navbar — di-cache TTL
     * pendek karena query ini jalan di SETIAP page load (dropdown komponen
     * dipasang di layout utama, docs/plan/analisa-status-implementasi-
     * notifikasi.md §4 no. 1). TTL sengaja pendek (bukan di-invalidate manual
     * tiap ada notif baru masuk) — badge di klien udah nambah realtime lewat
     * Echo begitu notif baru nyampe (notification-dropdown.blade.php), jadi
     * angka cache di sini cuma dipakai buat initial render pas page load,
     * beda user/tab, gak perlu presisi ke-detik.
     */
    public function unreadNotificationsCountCached(): int
    {
        return Cache::remember(
            "user.{$this->id}.unread_notifications_count",
            20,
            fn () => $this->unreadNotifications()->count()
        );
    }

    /**
     * Dipanggil dari NotificationController::markAsRead/markAsUnread/
     * markAllAsRead — mark-read HARUS langsung kelihatan turun di badge tab
     * yang sama tanpa nunggu TTL 20 detik habis.
     */
    public function clearUnreadNotificationsCountCache(): void
    {
        Cache::forget("user.{$this->id}.unread_notifications_count");
    }
}
