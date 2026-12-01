<?php

namespace App\Http\Controllers;

use App\Models\Feature;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\EffectiveAccessService;
use App\Services\RoleAssignmentFeatureService;
use App\Services\RoleManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class RolePermissionController extends Controller
{
    /**
     * Helper: ambil user yang sedang login (sudah dijamin ada oleh middleware auth).
     */
    private function currentUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    /**
     * Daftar semua role beserta konteks akses user yang sedang login.
     */
    public function index(): View
    {
        $roles = Role::withCount('permissions', 'users')->orderBy('id')->get();
        $currentUser = $this->currentUser();

        return view('roles.index', compact('roles', 'currentUser'));
    }

    /**
     * Tampilkan matrix permission untuk role tertentu.
     * Hanya bisa diakses jika user berhak mengelola role tersebut.
     */
    public function matrix(Role $role): View|RedirectResponse
    {
        $currentUser = $this->currentUser();

        // Guard: cek apakah user berhak mengelola role ini
        if (! $role->canBeManagedBy($currentUser)) {
            abort(403, 'Anda tidak memiliki wewenang untuk mengatur permission role ini.');
        }

        // Owner memiliki akses penuh — tidak perlu matrix
        if ($role->isOwner()) {
            return redirect()->route('roles.index')
                ->with('info', 'Role Owner memiliki akses penuh ke seluruh fitur sistem. Permission-nya tidak dapat diubah.');
        }

        $features = Feature::getTree();
        $allPermissions = Permission::with('action')->get();
        $rolePermissions = $role->permissions->pluck('id')->toArray();

        // Matrix hanya menampilkan izin yang dipegang actor sendiri. Actor tidak bisa
        // memberi izin yang tidak dia punya (guard update()), jadi checkbox di luar
        // itu cuma memancing error saat Simpan. Owner (`*`) tetap melihat semuanya.
        $actorPermissionCodes = app(EffectiveAccessService::class)->getPermissions($currentUser);
        $hiddenRolePermissionIds = [];

        if (! in_array('*', $actorPermissionCodes, true)) {
            $visiblePermissions = $allPermissions->filter(
                fn (Permission $permission) => in_array($permission->code, $actorPermissionCodes, true)
            );

            // Izin yang SUDAH dimiliki role tapi di luar hak actor: tidak ditampilkan,
            // tapi tetap dikirim sebagai input tersembunyi supaya tidak ikut terhapus saat Simpan.
            $visiblePermissionIds = $visiblePermissions->pluck('id')->all();
            $hiddenRolePermissionIds = array_values(array_diff($rolePermissions, $visiblePermissionIds));

            $allPermissions = $visiblePermissions;
            $features = $this->pruneFeatureTree($features, $visiblePermissions->pluck('feature_id')->unique()->all());
        }

        $permissions = $allPermissions->groupBy('feature_id');

        return view('roles.matrix', compact('role', 'features', 'permissions', 'rolePermissions', 'hiddenRolePermissionIds', 'currentUser'));
    }

    /**
     * Buang feature yang tidak punya izin terlihat di subtree-nya, supaya matrix tidak
     * menampilkan kartu kosong. Feature induk tetap ada kalau ada anak yang terlihat.
     *
     * @param  Collection<int, Feature>  $features
     * @param  list<int>  $visibleFeatureIds
     * @return Collection<int, Feature>
     */
    private function pruneFeatureTree(Collection $features, array $visibleFeatureIds): Collection
    {
        // Lazy loading dimatikan di app ini: anak yang tidak di-eager-load (kedalaman
        // di luar getTree()) dianggap kosong, bukan di-query diam-diam.
        return $features
            ->map(function (Feature $feature) use ($visibleFeatureIds) {
                $children = $feature->relationLoaded('children') ? $feature->children : collect();
                $feature->setRelation('children', $this->pruneFeatureTree($children, $visibleFeatureIds));

                return $feature;
            })
            ->filter(fn (Feature $feature) => in_array($feature->id, $visibleFeatureIds, true) || $feature->children->isNotEmpty())
            ->values();
    }

    /**
     * Simpan perubahan permission untuk role (dari halaman matrix).
     */
    public function update(Request $request, Role $role, RoleManagementService $roleManagementService): RedirectResponse
    {
        $currentUser = $this->currentUser();

        // Guard 1: cek apakah user berhak mengelola role ini
        if (! $role->canBeManagedBy($currentUser)) {
            abort(403, 'Anda tidak memiliki wewenang untuk mengubah permission role ini.');
        }

        // Guard 2: role Owner tidak bisa diubah permission-nya — ia punya akses penuh
        if ($role->isOwner()) {
            return back()->with('error', 'Role Owner memiliki akses penuh. Permission-nya tidak dapat diubah.');
        }

        $request->validate([
            'permissions' => 'array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        // Guard 3: izin yang BARU ditambahkan ke role harus sudah dipegang actor sendiri.
        // Guard 1 cuma membatasi role mana yang boleh dikelola — tanpa ini, NOC yang
        // boleh mengelola role lain bisa memberi role itu izin yang NOC sendiri tidak punya.
        // Izin yang sudah ada tidak dicek ulang: kalau dicabut, itu bukan eskalasi.
        $oldPermissionIds = $role->permissions()->pluck('permissions.id')->all();
        // Set yang DIPERIKSA = set yang akan TERSIMPAN (termasuk `.view` induk hasil
        // auto-grant), bukan cuma input — `.view` itu juga izin yang diberikan.
        $requestedPermissionIds = $roleManagementService->withAutoViewGrants($request->input('permissions', []));
        // filter(): izin legacy tanpa `code` (skema lama) tidak punya kode yang bisa dicek.
        $addedPermissionCodes = Permission::whereIn('id', array_diff($requestedPermissionIds, $oldPermissionIds))
            ->pluck('code')
            ->filter()
            ->all();

        if (! app(EffectiveAccessService::class)->canGrantPermissionCodes($currentUser, $addedPermissionCodes)) {
            return back()->with('error', 'Matriks ini memuat izin yang belum Anda miliki sendiri — tidak bisa Anda berikan ke role lain.');
        }

        $roleManagementService->syncPermissions($role, $request->input('permissions', []));

        return redirect()->route('roles.index')
            ->with('success', "Permission role \"{$role->name}\" berhasil diperbarui.");
    }

    /**
     * Buat role baru. Hanya Owner yang dapat menambah role baru.
     */
    public function store(Request $request): RedirectResponse
    {
        $currentUser = $this->currentUser();

        // Hanya Owner yang boleh membuat role baru
        if (! Role::canBeCreatedBy($currentUser)) {
            abort(403, 'Hanya Owner yang dapat membuat role baru.');
        }

        $request->validate([
            'name' => 'required|string|max:255|unique:roles,name',
            'code' => ['required', 'string', 'max:50', 'unique:roles,code', 'regex:/^[a-z0-9_]+$/'],
            'description' => 'nullable|string|max:1000',
            'is_package_restricted' => 'nullable|boolean',
        ], [
            'code.regex' => 'Kode role hanya boleh menggunakan huruf kecil, angka, dan underscore.',
        ]);

        $role = Role::create([
            'name' => $request->name,
            'code' => $request->code,
            'description' => $request->description,
            'is_system' => false,
            // Restriksi Paket per Role (Skema 1, 2026-09-12) — lihat
            // InternetPackage::scopeAvailableFor(). Dulu cuma bisa diset
            // lewat seeder/tinker, sekarang Owner bisa toggle dari form ini.
            'is_package_restricted' => $request->boolean('is_package_restricted'),
        ]);

        // Izin "Tetapkan Role" untuk role baru — tanpa ini, tidak ada yang bisa
        // menetapkan role ini ke user lewat izin RBAC (lihat RoleAssignmentFeatureService).
        app(RoleAssignmentFeatureService::class)->syncRole($role);

        return redirect()->route('roles.index')
            ->with('success', "Role \"{$request->name}\" berhasil ditambahkan.");
    }

    /**
     * Update data role (nama, kode, deskripsi).
     */
    public function updateRole(Request $request, Role $role): RedirectResponse
    {
        $currentUser = $this->currentUser();

        // Guard: cek apakah user berhak mengelola role ini
        if (! $role->canBeManagedBy($currentUser)) {
            abort(403, 'Anda tidak memiliki wewenang untuk mengubah role ini.');
        }

        $request->validate([
            'name' => 'required|string|max:255|unique:roles,name,'.$role->id,
            'code' => ['required', 'string', 'max:50', 'unique:roles,code,'.$role->id, 'regex:/^[a-z0-9_]+$/'],
            'description' => 'nullable|string|max:1000',
            'is_package_restricted' => 'nullable|boolean',
        ], [
            'code.regex' => 'Kode role hanya boleh menggunakan huruf kecil, angka, dan underscore.',
        ]);

        // Kode role sistem (is_system = true) tidak boleh diubah oleh siapapun
        if ($role->is_system && $request->code !== $role->code) {
            return back()->with('error', 'Kode role sistem tidak boleh diubah.');
        }

        $previousCode = $role->code;
        $role->update([
            'name' => $request->name,
            'code' => $role->is_system ? $role->code : $request->code,
            'description' => $request->description,
            // Restriksi Paket per Role (Skema 1, 2026-09-12) — boleh diubah
            // walau role-nya is_system (Sales/Teknisi is_system=true, dan
            // justru dua role itu yang paling perlu di-toggle).
            'is_package_restricted' => $request->boolean('is_package_restricted'),
        ]);

        // Kode role berubah → feature & izin "Tetapkan Role" ikut di-rename.
        app(RoleAssignmentFeatureService::class)->syncRole($role->fresh(), $previousCode);

        return redirect()->route('roles.index')
            ->with('success', "Role \"{$role->name}\" berhasil diperbarui.");
    }

    /**
     * Hapus role.
     */
    public function destroy(Role $role): RedirectResponse
    {
        $currentUser = $this->currentUser();

        // Guard 1: cek apakah user berhak mengelola role ini
        if (! $role->canBeManagedBy($currentUser)) {
            abort(403, 'Anda tidak memiliki wewenang untuk menghapus role ini.');
        }

        // Guard 2: role yang dilindungi sistem tidak bisa dihapus siapapun
        if ($role->isProtected()) {
            return back()->with('error', "Role \"{$role->name}\" adalah role inti sistem dan tidak dapat dihapus.");
        }

        // Guard 3: tidak bisa hapus role yang masih dipakai user
        $userCount = $role->users()->count();
        if ($userCount > 0) {
            return back()->with('error', "Role \"{$role->name}\" tidak dapat dihapus karena masih digunakan oleh {$userCount} user.");
        }

        $roleName = $role->name;
        $roleCode = $role->code;
        $role->delete();
        app(RoleAssignmentFeatureService::class)->retireRole($roleCode);

        return redirect()->route('roles.index')
            ->with('success', "Role \"{$roleName}\" berhasil dihapus.");
    }
}
