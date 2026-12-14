<?php

namespace App\Services;

use App\Enums\DepositStatus;
use App\Enums\NotificationType;
use App\Models\CollectorDeposit;
use App\Models\Customer;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assign / lepas pelanggan ke agent penagih (rancangan-agent-penagih.md §5.2).
 *
 * SATU-SATUNYA tempat guard assign agent. Dipanggil dari dua jalur —
 * Worksheet Agent (kolektor) dan Detail Kolektor (admin, cadangan kalau
 * kolektornya kesulitan, keputusan user U5). Jangan menyalin guard ke
 * controller: dua jalur tulis dengan dua salinan guard adalah cara tercepat
 * salah satunya ketinggalan (pelajaran assign kolektor, business-logic §8).
 */
class AgentAssignmentService
{
    public function __construct(private readonly EffectiveAccessService $access) {}

    /**
     * All-or-nothing: gagal satu pelanggan ⇒ seluruh batch ditolak dengan
     * alasan per pelanggan, supaya kolektor tak mengira separuhnya masuk.
     *
     * @param  array<int, int>  $customerIds
     * @return Collection<int, Customer>
     *
     * @throws ValidationException
     */
    public function assign(User $agent, array $customerIds, User $actor): Collection
    {
        $this->assertActorMayManage($agent, $actor);

        $customers = DB::transaction(function () use ($agent, $customerIds, $actor) {
            $customers = Customer::query()
                ->whereIn('id', $customerIds)
                ->lockForUpdate()
                ->get();

            // Pelanggan yang tak ada / di luar scope pelaku dihitung sebagai
            // kegagalan, bukan disaring diam-diam — "3 dari 5 masuk" tanpa
            // penjelasan adalah persis kebingungan yang mau dicegah.
            $visibleIds = Customer::query()->applyUserScope($actor)->whereIn('id', $customerIds)->pluck('id')->all();

            $hasAllPop = $this->access->hasAllPopAccess($agent);
            $agentPopIds = $hasAllPop ? [] : $this->access->getAllowedPopIds($agent);

            $failures = [];
            if ($customers->count() !== count(array_unique($customerIds))) {
                $failures[] = 'Sebagian pelanggan tidak ditemukan.';
            }

            foreach ($customers as $customer) {
                $failures = array_merge($failures, $this->customerFailures($customer, $agent, $visibleIds, $hasAllPop, $agentPopIds));
            }

            if ($failures !== []) {
                throw ValidationException::withMessages([
                    'customer_ids' => implode(' ', $failures).' Assign dibatalkan untuk seluruh pelanggan yang dipilih.',
                ]);
            }

            foreach ($customers as $customer) {
                $customer->update(['collecting_agent_id' => $agent->id]);
            }

            return $customers;
        });

        $this->notifyAgent($agent, true, $customers);

        return $customers;
    }

    public function release(User $agent, Customer $customer, User $actor): void
    {
        $this->assertActorMayManage($agent, $actor);

        if ((int) $customer->collecting_agent_id !== $agent->id) {
            throw ValidationException::withMessages([
                'customer_ids' => "{$customer->full_name} tidak dipegang agent {$agent->name}.",
            ]);
        }

        $customer->update(['collecting_agent_id' => null]);

        $this->notifyAgent($agent, false, collect([$customer]));
    }

    /**
     * Alasan agent BELUM boleh pindah kolektor induk, atau null kalau boleh.
     *
     * Selama agent masih memegang uang — saldo belum disetor, setoran yang
     * belum diverifikasi induk lama, atau setoran terverifikasi yang belum
     * diteruskan induk lama ke admin — mengganti induk membuat uang itu
     * mendarat di kolektor yang salah (rancangan-agent-penagih.md §10.3).
     */
    public function parentChangeBlocker(User $agent): ?string
    {
        $balance = app(CollectorBalanceService::class)->balance($agent);
        if ($balance > 0) {
            return 'Agent ini masih memegang saldo Rp'.number_format($balance, 0, ',', '.').' yang belum disetor ke kolektor induknya.';
        }

        $openDeposits = CollectorDeposit::query()
            ->fromAgents()
            ->where('collector_id', $agent->id)
            ->where(fn ($q) => $q
                ->where('status', DepositStatus::MENUNGGU_VERIFIKASI->value)
                ->orWhereNull('forwarded_deposit_id'))
            ->exists();

        if ($openDeposits) {
            return 'Setoran agent ini belum selesai diverifikasi atau belum diteruskan kolektor induknya ke admin.';
        }

        return null;
    }

    /**
     * Lepas seluruh pelanggan agent — dipakai saat induknya berganti:
     * pelanggan itu milik kolektor LAMA, bukan kolektor baru.
     */
    public function releaseAll(User $agent): int
    {
        return Customer::where('collecting_agent_id', $agent->id)->get()
            ->each(fn (Customer $customer) => $customer->update(['collecting_agent_id' => null]))
            ->count();
    }

    /**
     * Kolektor hanya boleh mengatur agent miliknya sendiri. Admin (bukan
     * kolektor) boleh agent kolektor mana pun — batasnya Region scope
     * pelanggan, dicek per pelanggan.
     */
    private function assertActorMayManage(User $agent, User $actor): void
    {
        if (! $agent->isAgent() || ! $agent->parent_collector_id) {
            throw ValidationException::withMessages([
                'customer_ids' => "{$agent->name} bukan agent yang punya kolektor induk.",
            ]);
        }

        if ($actor->hasRole('kolektor') && $actor->id !== (int) $agent->parent_collector_id) {
            throw ValidationException::withMessages([
                'customer_ids' => "Agent {$agent->name} bukan agent Anda.",
            ]);
        }
    }

    /**
     * @param  array<int, int>  $visibleIds
     * @param  array<int, int>  $agentPopIds
     * @return array<int, string>
     */
    private function customerFailures(Customer $customer, User $agent, array $visibleIds, bool $hasAllPop, array $agentPopIds): array
    {
        $name = $customer->full_name;

        if (! in_array($customer->id, $visibleIds, true)) {
            return ["{$name}: di luar cakupan region Anda."];
        }

        // Pelanggan harus sudah dipegang kolektor induk agent. Kalau tidak,
        // uang yang ditagih agent tak punya kolektor yang bertanggung jawab
        // menerimanya.
        if ((int) $customer->collector_id !== (int) $agent->parent_collector_id) {
            return ["{$name}: bukan pelanggan kolektor induk agent ini."];
        }

        if (! $hasAllPop && ! in_array((int) $customer->pop_id, $agentPopIds, true)) {
            return ["{$name}: regionnya di luar akses agent {$agent->name}."];
        }

        return [];
    }

    /**
     * Rute agent berubah — wajib tahu sebelum berangkat (pola yang sama
     * dengan notifikasi assign kolektor). Dikirim sesudah commit; gagal kirim
     * tak boleh membatalkan assign.
     *
     * @param  Collection<int, Customer>  $customers
     */
    private function notifyAgent(User $agent, bool $assigned, Collection $customers): void
    {
        $count = $customers->count();
        $subject = $count === 1 ? $customers->first()->full_name : "{$count} pelanggan";

        try {
            $agent->notify(new AppNotification(
                title: $assigned ? 'Rute bertambah' : 'Rute berkurang',
                message: $assigned
                    ? "{$subject} masuk ke rute penagihan Anda."
                    : "{$subject} dikeluarkan dari rute penagihan Anda — jangan ditagih lagi.",
                actionUrl: route('collector-worklist.index', [], false),
                type: $assigned ? NotificationType::INFO : NotificationType::WARNING
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
