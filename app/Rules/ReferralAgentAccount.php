<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Referral pelanggan wajib menunjuk akun agent penagih (user role `agent`),
 * rancangan-satu-master-agent.md §5.3. `exists:users,id` saja tidak cukup:
 * id kolektor/sales/admin juga lolos dan laporan per agent jadi kacau.
 *
 * `$currentValue` = referral yang sudah tersimpan di pelanggan (form Edit).
 * Nilai itu selalu diterima walau agent-nya sudah nonaktif atau rolenya
 * diganti — kalau ditolak, admin yang cuma mengubah alamat dipaksa
 * mengosongkan referral lama, dan riwayat siapa yang membawa pelanggan hilang.
 */
class ReferralAgentAccount implements ValidationRule
{
    public function __construct(private ?int $currentValue = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->currentValue !== null && (int) $value === $this->currentValue) {
            return;
        }

        if (! User::agentAccounts()->whereKey($value)->exists()) {
            $fail('Agent referral harus akun ber-role Agent.');
        }
    }
}
