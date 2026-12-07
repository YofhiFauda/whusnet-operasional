<?php

namespace App\Http\Controllers;

use App\Enums\ScopeType;
use App\Enums\UserStatus;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Services\AgentAssignmentService;
use App\Services\CollectorBalanceService;
use App\Services\EffectiveAccessService;
use App\Services\RoleAssignmentFeatureService;
use App\Services\UserScopeManagementService;
use App\Support\LikeSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $search = LikeSearch::sanitize((string) $request->query('search', ''));
        $roleId = $request->query('role_id', '');
        $status = trim((string) $request->query('status', ''));
        $popId = $request->query('pop_id', '');

        $query = User::query()->with(['role', 'pops'])->withCount('pops');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($roleId !== '') {
            $query->where('role_id', $roleId);
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($popId !== '') {
            $query->whereHas('pops', function ($builder) use ($popId): void {
                $builder->whereKey($popId);
            });
        }

        $users = $query->orderBy('name')->paginate(15)->withQueryString();

        $roles = Role::orderBy('name')->get();
        $pops = Pop::orderBy('name')->get();

        $summaryQuery = User::query();
        if ($search !== '') {
            $summaryQuery->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }
        if ($roleId !== '') {
            $summaryQuery->where('role_id', $roleId);
        }
        if ($status !== '') {
            $summaryQuery->where('status', $status);
        }
        if ($popId !== '') {
            $summaryQuery->whereHas('pops', function ($builder) use ($popId): void {
                $builder->whereKey($popId);
            });
        }

        $summaryUsers = $summaryQuery->with(['role', 'pops'])->get();
        $totalUsers = $summaryUsers->count();
        $fullAccessUsers = $summaryUsers->filter(fn (User $user) => $user->hasFullAccess())->count();
        $withPopUsers = $summaryUsers->filter(fn (User $user) => $user->pops->isNotEmpty())->count();
        $withoutPopUsers = $summaryUsers->filter(fn (User $user) => $user->pops->isEmpty())->count();

        return view('users.index', compact(
            'users',
            'roles',
            'pops',
            'search',
            'roleId',
            'status',
            'popId',
            'totalUsers',
            'fullAccessUsers',
            'withPopUsers',
            'withoutPopUsers'
        ));
    }

    public function create()
    {
        $roles = Role::orderBy('name')->get();
        $popTree = $this->buildPopTree();
        [$collectors, $referralAgents] = $this->agentFormOptions(null);

        return view('users.create', compact('roles', 'popTree', 'collectors', 'referralAgents'));
    }

    public function store(Request $request, UserScopeManagementService $scopeService)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'status' => ['required', Rule::enum(UserStatus::class)],
            'role_id' => ['required', 'exists:roles,id'],
            'scope_type' => ['required', Rule::in(['all_pop', 'selected_pop'])],
            'pop_ids' => ['nullable', 'array'],
            'pop_ids.*' => ['exists:pops,id'],
            'is_pengajuan_barang_approver' => ['nullable', 'boolean'],
            'parent_collector_id' => ['nullable', 'integer', 'exists:users,id'],
            'referral_agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'password' => ['required', Password::min(8)->mixedCase()->numbers()->symbols(), 'confirmed'],
        ], [
            'name.required' => 'Nama user wajib diisi.',
            'email.required' => 'Email user wajib diisi.',
            'email.email' => 'Format email user tidak valid.',
            'email.unique' => 'Email user sudah digunakan.',
            'status.required' => 'Status user wajib dipilih.',
            'status.enum' => 'Status user tidak valid. Pilih aktif atau nonaktif.',
            'role_id.required' => 'Role user wajib dipilih.',
            'role_id.exists' => 'Role user yang dipilih tidak valid.',
            'scope_type.required' => 'Scope wilayah data wajib dipilih.',
            'scope_type.in' => 'Tipe scope tidak valid. Pilih Seluruh POP, Cabang POP, atau Distribusi POP.',
            'pop_ids.array' => 'Format POP yang dipilih tidak valid.',
            'pop_ids.*.exists' => 'Salah satu POP yang dipilih tidak ditemukan.',
            'password.required' => 'Password user wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'password.min' => 'Password user minimal 8 karakter.',
            'password.mixed' => 'Password user wajib kombinasi huruf besar dan huruf kecil.',
            'password.numbers' => 'Password user wajib mengandung minimal 1 angka.',
            'password.symbols' => 'Password user wajib mengandung minimal 1 simbol (!@#$% dst).',
        ]);

        $validator->after(function ($validator) use ($request) {
            if ($request->role_id && $request->scope_type) {
                $role = Role::find($request->role_id);
                if ($role) {
                    $scopeType = $request->scope_type;

                    if ($role->code === 'owner' && $scopeType !== 'all_pop') {
                        $validator->errors()->add('scope_type', 'Role Owner wajib menggunakan scope Seluruh POP.');
                    } elseif ($role->code === 'atasan' && $scopeType !== 'all_pop') {
                        $validator->errors()->add('scope_type', 'Role Atasan wajib menggunakan scope Seluruh POP.');
                    } elseif ($role->code === 'pop_admin' && $scopeType !== 'selected_pop') {
                        $validator->errors()->add('scope_type', 'Role Admin POP wajib menggunakan scope Cabang POP.');
                    }

                    if ($scopeType === 'selected_pop' && empty($request->pop_ids)) {
                        $validator->errors()->add('pop_ids', 'Minimal 1 POP target wajib dipilih untuk scope ini.');
                    }
                }
            }

            if ($request->role_id) {
                $targetRole = Role::find($request->role_id);
                if ($targetRole && ! app(EffectiveAccessService::class)->canGrantRole($request->user(), $targetRole)) {
                    $validator->errors()->add('role_id', $this->grantRoleDeniedMessage($targetRole));
                }
            }

            $this->validateAgentFields($validator, $request, null);
        });

        $validated = $validator->validate();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'status' => $validated['status'],
            'role_id' => $validated['role_id'],
            'is_pengajuan_barang_approver' => $request->boolean('is_pengajuan_barang_approver'),
            'parent_collector_id' => $this->parentCollectorIdFor($validated),
            'password' => Hash::make($validated['password']),
        ]);

        $scopeService->syncUserRoleScope($user, $validated['scope_type'], $validated['pop_ids'] ?? []);
        $this->linkReferralAgent($user, $validated);

        AuditLog::create([
            'user_id' => auth()->id(),
            'module' => 'User Management',
            'action' => 'create',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'new_values' => $user->only(['name', 'email', 'phone', 'status', 'role_id', 'is_pengajuan_barang_approver']),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        return redirect()->route('users.index')->with('success', 'User berhasil ditambahkan.');
    }

    public function edit(User $user)
    {
        $roles = Role::orderBy('name')->get();
        $popTree = $this->buildPopTree();
        [$collectors, $referralAgents] = $this->agentFormOptions($user);

        return view('users.edit', compact('user', 'roles', 'popTree', 'collectors', 'referralAgents'));
    }

    public function update(Request $request, User $user, UserScopeManagementService $scopeService)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'status' => ['required', Rule::enum(UserStatus::class)],
            'role_id' => ['required', 'exists:roles,id'],
            'scope_type' => ['required', Rule::in(['all_pop', 'selected_pop'])],
            'pop_ids' => ['nullable', 'array'],
            'pop_ids.*' => ['exists:pops,id'],
            'is_pengajuan_barang_approver' => ['nullable', 'boolean'],
            'parent_collector_id' => ['nullable', 'integer', 'exists:users,id'],
            'referral_agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'password' => ['nullable', Password::min(8)->mixedCase()->numbers()->symbols(), 'confirmed'],
        ], [
            'name.required' => 'Nama user wajib diisi.',
            'email.required' => 'Email user wajib diisi.',
            'email.email' => 'Format email user tidak valid.',
            'email.unique' => 'Email user sudah digunakan.',
            'status.required' => 'Status user wajib dipilih.',
            'status.enum' => 'Status user tidak valid. Pilih aktif atau nonaktif.',
            'role_id.required' => 'Role user wajib dipilih.',
            'role_id.exists' => 'Role user yang dipilih tidak valid.',
            'scope_type.required' => 'Scope wilayah data wajib dipilih.',
            'scope_type.in' => 'Tipe scope tidak valid. Pilih Seluruh POP, Cabang POP, atau Distribusi POP.',
            'pop_ids.array' => 'Format POP yang dipilih tidak valid.',
            'pop_ids.*.exists' => 'Salah satu POP yang dipilih tidak ditemukan.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'password.min' => 'Password user minimal 8 karakter.',
            'password.mixed' => 'Password user wajib kombinasi huruf besar dan huruf kecil.',
            'password.numbers' => 'Password user wajib mengandung minimal 1 angka.',
            'password.symbols' => 'Password user wajib mengandung minimal 1 simbol (!@#$% dst).',
        ]);

        $validator->after(function ($validator) use ($request, $user) {
            if ($request->role_id && $request->scope_type) {
                $role = Role::find($request->role_id);
                if ($role) {
                    $scopeType = $request->scope_type;

                    if ($role->code === 'owner' && $scopeType !== 'all_pop') {
                        $validator->errors()->add('scope_type', 'Role Owner wajib menggunakan scope Seluruh POP.');
                    } elseif ($role->code === 'atasan' && $scopeType !== 'all_pop') {
                        $validator->errors()->add('scope_type', 'Role Atasan wajib menggunakan scope Seluruh POP.');
                    } elseif ($role->code === 'pop_admin' && $scopeType !== 'selected_pop') {
                        $validator->errors()->add('scope_type', 'Role Admin POP wajib menggunakan scope Cabang POP.');
                    }

                    if ($scopeType === 'selected_pop' && empty($request->pop_ids)) {
                        $validator->errors()->add('pop_ids', 'Minimal 1 POP target wajib dipilih untuk scope ini.');
                    }
                }
            }

            // Eskalasi role (lihat EffectiveAccessService::canGrantRole): role LAMA user
            // juga dicek — kalau tidak, actor berizin terbatas bisa mengedit Owner
            // dan menurunkannya ke role yang dia pegang sendiri.
            $actor = $request->user();
            if ($request->role_id) {
                $targetRole = Role::find($request->role_id);
                if ($targetRole && ! app(EffectiveAccessService::class)->canGrantRole($actor, $targetRole)) {
                    $validator->errors()->add('role_id', $this->grantRoleDeniedMessage($targetRole));
                }
            }
            if ($user->role && ! app(EffectiveAccessService::class)->canGrantRole($actor, $user->role)) {
                $validator->errors()->add('role_id', 'User ini punya role dengan izin yang melebihi milik Anda — tidak bisa Anda ubah.');
            }

            // Kelompok I5, docs/plan/warehouse/rancangan-teknisi-pic-gudang-cabang.md
            // §5.3.3 arah 2: scope gak boleh diubah sampai keluar dari cabang
            // yang sudah dia PIC-i (warehouse_pop_pics) — penunjukan PIC
            // adalah keputusan operasional, gak boleh hilang diam-diam gara-
            // gara form scope diedit. all_pop selalu aman (mencakup semua).
            if ($request->scope_type === 'selected_pop') {
                $picPopIds = $user->picGudangPops()->pluck('pops.id');
                $requestedPopIds = collect($request->pop_ids ?? [])->map(fn ($id) => (int) $id);
                $missingPopIds = $picPopIds->diff($requestedPopIds);

                if ($missingPopIds->isNotEmpty()) {
                    $missingNames = Pop::whereIn('id', $missingPopIds)->pluck('name')->implode(', ');
                    $validator->errors()->add(
                        'scope_type',
                        "User ini masih jadi PIC Gudang cabang {$missingNames} — lepas/pindahkan dulu penunjukan PIC-nya lewat halaman Kelola PIC Gudang sebelum mengubah scope ini."
                    );
                }
            }

            // Guard 3 (docs/plan/analisa-billing-tagihan-pembayaran-kolektor.md
            // §B-3, §B-7 no. 6): kolektor yang masih memegang pelanggan tak
            // boleh dinonaktifkan begitu saja — `collector_id` pakai
            // nullOnDelete, tak ada cascade otomatis kalau statusnya berubah,
            // jadi worklist-nya akan tampak "lenyap" tanpa jejak kalau ini
            // tak ditahan di sini. Reassign dulu lewat layar "Atur Kolektor".
            $this->validateAgentFields($validator, $request, $user);

            // Kolektor yang masih membawahi agent aktif tak boleh lenyap:
            // agent-agent itu kehilangan satu-satunya tujuan setor.
            if ($request->status === UserStatus::INACTIVE->value && $user->hasRole('kolektor')) {
                $activeAgents = $user->agents()->where('status', UserStatus::ACTIVE->value)->count();
                if ($activeAgents > 0) {
                    $validator->errors()->add(
                        'status',
                        "Kolektor ini masih membawahi {$activeAgents} agent aktif. Pindahkan induk agent-agent itu dulu sebelum menonaktifkan."
                    );
                }
            }

            // Guard uang yang sama berlaku untuk agent: dia memegang kas
            // seperti kolektor, hanya tujuan setornya yang berbeda.
            if ($request->status === UserStatus::INACTIVE->value && $user->isFieldCollector()) {
                $assignedCount = Customer::where($user->isAgent() ? 'collecting_agent_id' : 'collector_id', $user->id)->count();
                if ($assignedCount > 0) {
                    $validator->errors()->add(
                        'status',
                        "Kolektor ini masih memegang {$assignedCount} pelanggan. Pindahkan/lepas dulu lewat layar Atur Kolektor sebelum menonaktifkan."
                    );
                }

                // Guard uang (kolektor-2.0 §11.7): kolektor yang masih pegang
                // kas atau masih punya kurang setor tak boleh dinonaktifkan.
                // Tanpa ini, kolektor bertunggakan tinggal di-nonaktifkan dan
                // angkanya lenyap dari semua daftar — padahal itu uang
                // perusahaan yang belum kembali. Jalan keluar satu-satunya
                // tetap: disetorkan/dilunasi, atau dihapus buku oleh Owner.
                $balanceService = app(CollectorBalanceService::class);

                $balance = $balanceService->balance($user);
                if ($balance > 0) {
                    $validator->errors()->add(
                        'status',
                        'Kolektor ini masih memegang saldo Rp'.number_format($balance, 0, ',', '.').' yang belum disetorkan. Setorkan & verifikasi dulu sebelum menonaktifkan.'
                    );
                }

                $shortfall = $balanceService->outstandingShortfall($user);
                if ($shortfall > 0) {
                    $validator->errors()->add(
                        'status',
                        'Kolektor ini masih punya kurang setor Rp'.number_format($shortfall, 0, ',', '.').'. Lunasi lewat setoran berikutnya atau minta Owner menghapus bukunya dulu.'
                    );
                }
            }
        });

        $validated = $validator->validate();

        $oldValues = $user->only(['name', 'email', 'phone', 'status', 'role_id', 'is_pengajuan_barang_approver']);

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'status' => $validated['status'],
            'role_id' => $validated['role_id'],
            'is_pengajuan_barang_approver' => $request->boolean('is_pengajuan_barang_approver'),
            'parent_collector_id' => $this->parentCollectorIdFor($validated),
        ]);

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        // Ganti induk (sudah lolos parentChangeBlocker) ⇒ pelanggan agent
        // dilepas: pelanggan itu milik kolektor LAMA.
        $parentChanged = $user->isDirty('parent_collector_id') && $user->getOriginal('parent_collector_id') !== null;

        $user->save();
        $scopeService->syncUserRoleScope($user, $validated['scope_type'], $validated['pop_ids'] ?? []);
        $this->linkReferralAgent($user, $validated);

        if ($parentChanged) {
            app(AgentAssignmentService::class)->releaseAll($user);
        }

        AuditLog::create([
            'user_id' => auth()->id(),
            'module' => 'User Management',
            'action' => 'update',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'old_values' => $oldValues,
            'new_values' => $user->only(['name', 'email', 'phone', 'status', 'role_id', 'is_pengajuan_barang_approver']),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        return redirect()->route('users.index')->with('success', 'User berhasil diperbarui.');
    }

    /**
     * Field khusus role `agent` (rancangan-agent-penagih.md §5.1):
     * kolektor induk wajib & harus kolektor aktif; master referral tak boleh
     * dipakai dua akun; induk tak boleh diganti selama agent memegang uang.
     */
    private function validateAgentFields(\Illuminate\Validation\Validator $validator, Request $request, ?User $user): void
    {
        $role = $request->role_id ? Role::find($request->role_id) : null;
        if ($role?->code !== 'agent') {
            return;
        }

        if (! $request->parent_collector_id) {
            $validator->errors()->add('parent_collector_id', 'Agent wajib punya kolektor induk — ke kolektor itulah dia menyetor.');

            return;
        }

        $parent = User::find($request->parent_collector_id);
        if (! $parent || ! $parent->hasRole('kolektor') || $parent->status !== UserStatus::ACTIVE) {
            $validator->errors()->add('parent_collector_id', 'Kolektor induk harus user aktif ber-role Kolektor.');
        }

        if ($request->referral_agent_id) {
            $linkedTo = Agent::whereKey($request->referral_agent_id)->value('user_id');
            if ($linkedTo !== null && (int) $linkedTo !== $user?->id) {
                $validator->errors()->add('referral_agent_id', 'Data agent referral ini sudah tertaut ke akun lain.');
            }
        }

        if ($user && $user->getOriginal('parent_collector_id') !== null
            && (int) $user->parent_collector_id !== (int) $request->parent_collector_id) {
            $blocker = app(AgentAssignmentService::class)->parentChangeBlocker($user);
            if ($blocker) {
                $validator->errors()->add('parent_collector_id', $blocker.' Selesaikan dulu sebelum memindah kolektor induk.');
            }
        }
    }

    /**
     * Pilihan dropdown khusus role agent: kolektor aktif (calon induk) dan
     * master referral yang belum tertaut ke akun lain.
     *
     * @return array{0: Collection, 1: Collection}
     */
    private function agentFormOptions(?User $user): array
    {
        $collectors = User::whereHas('role', fn ($q) => $q->where('code', 'kolektor'))
            ->where('status', UserStatus::ACTIVE->value)
            ->orderBy('name')
            ->get(['id', 'name']);

        $referralAgents = Agent::query()
            ->where(fn ($q) => $q->whereNull('user_id')->when($user, fn ($q) => $q->orWhere('user_id', $user->id)))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'user_id']);

        return [$collectors, $referralAgents];
    }

    /** Induk hanya disimpan untuk role agent; role lain selalu NULL. */
    private function parentCollectorIdFor(array $validated): ?int
    {
        $isAgent = Role::whereKey($validated['role_id'])->value('code') === 'agent';

        return $isAgent ? (int) $validated['parent_collector_id'] : null;
    }

    /**
     * Tautkan master referral BD ke akun ini (satu orang, satu identitas).
     * Tautan lama akun ini ke master lain dilepas supaya relasi tetap 1:1.
     */
    private function linkReferralAgent(User $user, array $validated): void
    {
        $referralId = $validated['referral_agent_id'] ?? null;
        if (! $referralId || ! $user->isAgent()) {
            return;
        }

        Agent::where('user_id', $user->id)->whereKeyNot($referralId)->update(['user_id' => null]);
        Agent::whereKey($referralId)->update(['user_id' => $user->id]);
    }

    public function previewAccess(Request $request)
    {
        $roleId = $request->input('role_id');
        $scopeType = $request->input('scope_type');
        $popIds = $request->input('pop_ids', []);

        if (! $roleId) {
            return response()->json(['error' => 'Role tidak dipilih'], 400);
        }

        $role = Role::with(['permissions.feature', 'permissions.action'])->find($roleId);
        if (! $role) {
            return response()->json(['error' => 'Role tidak valid'], 400);
        }

        $featuresSummary = [];
        $sensitiveActions = [];

        foreach ($role->permissions as $permission) {
            $featureName = $permission->feature->name ?? 'Global';
            $actionName = $permission->name ?? $permission->action->name ?? '';
            $actionCode = $permission->action->code ?? '';

            if (! isset($featuresSummary[$featureName])) {
                $featuresSummary[$featureName] = [];
            }
            $featuresSummary[$featureName][] = ucfirst($actionName);

            if (in_array($actionCode, ['view_sensitive', 'update_sensitive', 'delete', 'cancel', 'reject', 'void'])) {
                $sensitiveActions[] = "Dapat melakukan $actionName pada data $featureName";
            }
        }

        $formattedFeatures = [];
        if ($role->code === 'owner' || $role->name === 'Owner') {
            $formattedFeatures[] = 'Semua Fitur (Akses Penuh / Full Access)';
            $sensitiveActions[] = 'Dapat melakukan SEMUA tindakan sensitif (Bypass Akses)';
        } else {
            foreach ($featuresSummary as $feature => $actions) {
                $actionsStr = implode(', ', array_unique($actions));
                $formattedFeatures[] = "$feature ($actionsStr)";
            }
            if (empty($formattedFeatures)) {
                $formattedFeatures[] = 'Belum ada hak akses (Permission) yang diatur untuk jabatan ini. Silakan atur di menu Role & Permission.';
            }
        }

        $popNames = [];
        if (in_array($scopeType, ['selected_pop', 'pop_tree']) && ! empty($popIds)) {
            $popNames = Pop::whereIn('id', $popIds)->pluck('name')->toArray();
        }

        return response()->json([
            'role_name' => $role->name,
            'is_system' => $role->is_system,
            'scope_type' => $scopeType,
            'scope_label' => ScopeType::tryFrom($scopeType)?->label() ?? $scopeType,
            'pops' => $popNames,
            'features' => $formattedFeatures,
            'sensitive_actions' => array_unique($sensitiveActions),
        ]);
    }

    /**
     * Pesan penolakan penetapan role. Menyebut kode izin "Tetapkan Role" yang kurang
     * supaya admin bisa langsung tahu izin mana yang harus dicentang di matrix — pesan
     * generik dulu tidak menjelaskan apa yang kurang. Kalau izinnya belum ada di DB
     * (seeder belum jalan), pesan menyebutkannya juga.
     */
    private function grantRoleDeniedMessage(Role $targetRole): string
    {
        $code = RoleAssignmentFeatureService::permissionCodeFor($targetRole);
        $exists = Permission::where('code', $code)->exists();

        $message = 'Role ini punya izin yang belum Anda miliki — Anda tidak bisa menetapkannya.';
        $message .= $exists
            ? " Butuh izin: {$code}"
            : " Izin {$code} belum ada di database (jalankan seeder RoleAssignmentFeatureSeeder).";

        return $message;
    }

    /**
     * Build a hierarchical POP tree for the view.
     * Root POPs (parent_id = null) with up to 2 levels of children eager-loaded.
     */
    private function buildPopTree()
    {
        return Pop::with(['children' => function ($q) {
            $q->orderBy('name')->with(['children' => function ($q2) {
                $q2->orderBy('name');
            }]);
        }])
            ->whereNull('parent_id')
            ->orderBy('name')
            ->get();
    }
}
