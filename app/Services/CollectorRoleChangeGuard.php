<?php

namespace App\Services;

use App\Enums\DepositStatus;
use App\Enums\UserStatus;
use App\Models\CollectorDeposit;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;

/**
 * Penjaga ganti role penagih (ADHOC-386, menutup celah lama).
 *
 * Kepemilikan penagih tidak ikut role: `customers.collector_id` /
 * `collecting_agent_id` (nullOnDelete, tanpa cascade saat role berubah),
 * `users.parent_collector_id` agent, dan saldo `payments.collected_by` semua
 * terikat ke USER. Dulu role kolektor/agent bisa diganti bebas — pelanggan
 * hilang dari semua Worklist, agent kehilangan tujuan setor, dan uang yang
 * belum disetor tak tampil di halaman mana pun. Guard serupa sudah ada untuk
 * MENONAKTIFKAN kolektor (UserController), belum untuk ganti role.
 *
 * Saldo boleh ikut kalau role barunya teknisi: Worksheet Teknisi menampilkan
 * saldo per `collected_by` — simetris dengan pic_gudang → pic_gudang_kolektor
 * (keputusan user 2026-12-15 opsi b).
 */
class CollectorRoleChangeGuard
{
    public function __construct(private readonly CollectorBalanceService $balance) {}

    /**
     * @return list<string> pesan penolakan; kosong = boleh ganti
     */
    public function violations(User $user, Role $newRole): array
    {
        $oldRole = $user->role;
        if ($oldRole === null || $oldRole->id === $newRole->id) {
            return [];
        }

        $leavesCollector = $oldRole->isCollectorRole() && ! $newRole->isCollectorRole();
        $leavesAgent = $oldRole->code === 'agent' && $newRole->code !== 'agent';
        if (! $leavesCollector && ! $leavesAgent) {
            return [];
        }

        $messages = [];

        $assigned = Customer::where($leavesAgent ? 'collecting_agent_id' : 'collector_id', $user->id)->count();
        if ($assigned > 0) {
            $messages[] = "User ini masih memegang {$assigned} pelanggan tugasan. Pindahkan dulu lewat Atur Kolektor sebelum mengganti role.";
        }

        if ($leavesCollector) {
            $activeAgents = $user->agents()->where('status', UserStatus::ACTIVE->value)->count();
            if ($activeAgents > 0) {
                $messages[] = "User ini masih membawahi {$activeAgents} agent aktif. Pindahkan induk agent-agent itu dulu sebelum mengganti role.";
            }
        }

        if (! $newRole->isTechnicianRole() && $this->hasUnsettledMoney($user)) {
            $messages[] = 'User ini masih punya uang tagihan yang belum beres (saldo belum disetor / setoran menunggu verifikasi / selisih). Selesaikan dulu sebelum mengganti role.';
        }

        // Uang AGENT yang dipegang kolektor ini tidak ikut pindah ke Worksheet
        // Teknisi (yang cuma menjumlah payments.collected_by) dan cuma bisa
        // dihitung lewat Worksheet Agent milik KOLEKTOR — jadi tetap ditolak
        // walau role barunya teknisi. Agent yang sudah nonaktif lolos dari
        // guard "agent aktif" di atas, makanya dicek terpisah.
        if ($leavesCollector && $this->holdsAgentMoney($user)) {
            $messages[] = 'User ini masih memegang setoran agent yang belum dihitung atau belum diteruskan ke admin. Selesaikan dulu sebelum mengganti role.';
        }

        return $messages;
    }

    private function holdsAgentMoney(User $user): bool
    {
        return $this->balance->unforwardedAgentDepositsQuery($user)->exists()
            || CollectorDeposit::query()
                ->fromAgents()
                ->where('recipient_id', $user->id)
                ->where('status', DepositStatus::MENUNGGU_VERIFIKASI->value)
                ->exists();
    }

    private function hasUnsettledMoney(User $user): bool
    {
        return $this->balance->balance($user) > 0
            || $this->balance->openShortfallDeposits($user)->isNotEmpty()
            || CollectorDeposit::where('collector_id', $user->id)
                ->where('status', DepositStatus::MENUNGGU_VERIFIKASI->value)
                ->exists();
    }
}
