<?php

namespace App\Http\Controllers\BusinessDevelopment;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EffectiveAccessService;
use App\Support\LikeSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Daftar Agent — baca-saja (rancangan-satu-master-agent.md §5.5).
 *
 * Dulu "Master Agent": data mitra referral tanpa login yang dibuat Busdev
 * (Skema 3, 2026-09-12). Sejak 2026-12-12 akun agent penagih (user role
 * `agent`, dibuat admin di menu Users) adalah satu-satunya identitas agent,
 * jadi halaman ini hanya menampilkan akun itu + berapa pelanggan yang dia
 * bawa dan tagih. Tak ada jalur tulis di sini — kalau ada, data agent kembali
 * terbelah dua tempat.
 */
class AgentController extends Controller
{
    public function index(Request $request, EffectiveAccessService $access): View
    {
        $viewer = $request->user();
        $search = LikeSearch::sanitize((string) $request->query('search', ''));

        // Region scope (aturan RBAC: query pelanggan wajib scope). Array
        // kosong dari getAllowedPopIds() ambigu, jadi akses penuh hanya lewat
        // hasAllPopAccess(); selain itu kosong = tak ada Region = tak ada data.
        $allPop = $access->hasAllPopAccess($viewer);
        $popIds = $allPop ? [] : $access->getAllowedPopIds($viewer);

        $scopeAgents = function (Builder $query) use ($allPop, $popIds): void {
            $query->agentAccounts();
            if (! $allPop) {
                $query->whereHas('roleScopes.targets', fn ($q) => $q->whereIn('pop_id', $popIds));
            }
        };
        $scopeCustomers = fn ($query) => $allPop ? $query : $query->whereIn('pop_id', $popIds);

        $agents = User::query()
            ->where($scopeAgents)
            ->with(['parentCollector:id,name', 'roleScopes.targets.pop:id,name'])
            ->withCount([
                'referredCustomers' => $scopeCustomers,
                'collectedCustomers' => $scopeCustomers,
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $totalActive = User::query()->where($scopeAgents)->where('status', UserStatus::ACTIVE->value)->count();
        $totalInactive = User::query()->where($scopeAgents)->where('status', '!=', UserStatus::ACTIVE->value)->count();

        return view('business-development.agents.index', compact('agents', 'search', 'totalActive', 'totalInactive'));
    }
}
