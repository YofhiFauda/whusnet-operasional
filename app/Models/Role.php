<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuditLogs;
use App\Services\EffectiveAccessService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'guard_name', 'description', 'is_system', 'is_package_restricted'])]
class Role extends Model
{
    use RecordsAuditLogs;

    protected string $auditModule = 'Role Management';

    protected array $auditEvents = ['created', 'updated', 'deleted'];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_package_restricted' => 'boolean',
        ];
    }

    /**
     * Role code yang dihitung sebagai TEKNISI LAPANGAN — muncul di dropdown
     * assign task, dihitung beban kerjanya, boleh menerima custody barang, dan
     * dibatasi ke antrean survey/pemasangan miliknya sendiri.
     *
     * SATU-SATUNYA sumber jawaban "apakah role ini teknisi?". Jangan tulis
     * `where('code', 'teknisi')` baru di mana pun — pakai konstanta ini atau
     * `isTechnicianRole()`/`User::isTechnician()`/`User::scopeTechnicians()`.
     * Role baru yang juga turun ke lapangan cukup ditambah di sini. Lihat
     * docs/plan/warehouse/rancangan-teknisi-pic-gudang-cabang.md.
     */
    public const TECHNICIAN_CODES = ['teknisi', 'pic_gudang', 'pic_gudang_kolektor'];

    /**
     * Role code yang dihitung sebagai KOLEKTOR PENUH — pelanggan tugasan
     * (`customers.collector_id`), Worklist, kwitansi, setoran, induk agent.
     * `pic_gudang_kolektor` = satu orang teknisi + PIC gudang + kolektor
     * (ADHOC-386): role GLOBAL berdasarkan fungsi, bukan per orang/Region —
     * PIC gudang lain tetap `pic_gudang` tanpa akses kolektor.
     *
     * SATU-SATUNYA sumber jawaban "apakah role ini kolektor?". Jangan tulis
     * `hasRole('kolektor')`/`where('code', 'kolektor')` baru — dijaga
     * RoleIdentitasTidakHardcodeTest. docs/superpowers/specs/
     * 2026-12-15-pic-gudang-kolektor-design.md
     */
    public const COLLECTOR_CODES = ['kolektor', 'pic_gudang_kolektor'];

    /**
     * Role code yang tunduk aturan PIC gudang Region (penunjukan lewat
     * `warehouse_pop_pics`, batas issue/adjustment/stock request ke Region
     * penunjukan). SATU-SATUNYA sumber — jangan tulis `=== 'pic_gudang'` baru.
     */
    public const PIC_GUDANG_CODES = ['pic_gudang', 'pic_gudang_kolektor'];

    public function isFullAccessRole(): bool
    {
        return in_array($this->name, ['Owner', 'Admin', 'Admin Pusat'], true);
    }

    public function isTechnicianRole(): bool
    {
        return in_array($this->code, self::TECHNICIAN_CODES, true);
    }

    public function isCollectorRole(): bool
    {
        return in_array($this->code, self::COLLECTOR_CODES, true);
    }

    public function isPicGudangRole(): bool
    {
        return in_array($this->code, self::PIC_GUDANG_CODES, true);
    }

    /**
     * Apakah role ini role Owner (role tertinggi yang dilindungi sistem).
     */
    public function isOwner(): bool
    {
        return $this->code === 'owner';
    }

    /**
     * Apakah role ini tidak boleh dihapus dari sistem.
     */
    public function isProtected(): bool
    {
        $protected = config('rbac.protected_roles', ['owner']);

        return in_array($this->code, $protected, true);
    }

    /**
     * Apakah user tertentu berhak mengelola (edit/hapus/atur permission) role ini.
     *
     * Aturan (berbasis izin, bukan daftar role per jabatan):
     * 1. Role Owner hanya bisa dikelola oleh Owner — ini satu-satunya guard keras.
     * 2. Role lain: user boleh kalau punya izin `roles.update` (diberikan lewat matrix).
     *
     * Izin `roles.create`/`roles.delete` dicek di route & canBeCreatedBy().
     */
    public function canBeManagedBy(User $user): bool
    {
        // Role Owner hanya bisa dikelola oleh Owner (wildcard '*').
        if ($this->code === 'owner') {
            return app(EffectiveAccessService::class)->userCan($user, '*');
        }

        return app(EffectiveAccessService::class)->userCan($user, 'roles.update');
    }

    /**
     * Apakah user tertentu boleh membuat role baru: izin `roles.create` (atau `*`).
     */
    public static function canBeCreatedBy(User $user): bool
    {
        return app(EffectiveAccessService::class)->userCan($user, 'roles.create');
    }

    /**
     * Get the permissions associated with the role.
     */
    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }

    /**
     * Get the users associated with the role.
     */
    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function userScopes()
    {
        return $this->hasMany(UserRoleScope::class);
    }

    public function workflowTransitions()
    {
        return $this->belongsToMany(WorkflowTransitionPermission::class, 'role_workflow_transition');
    }

    /**
     * Get the workflow transition permissions associated with the role (via permissions pivot).
     */
    public function workflowTransitionPermissions()
    {
        return $this->belongsToMany(
            WorkflowTransitionPermission::class,
            'role_permissions',
            'role_id',
            'permission_id',
            'id',
            'permission_name'
        )->join('permissions', 'role_permissions.permission_id', '=', 'permissions.id')
            ->whereColumn('permissions.code', 'workflow_transition_permissions.permission_name');
    }
}
