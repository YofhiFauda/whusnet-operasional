<?php

namespace App\Console\Commands\Operational;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Cek pra-deploy Satu Master Agent (rancangan-satu-master-agent.md §5.2):
 * daftar Master Agent tanpa akun agent penagih yang masih punya pelanggan
 * referral. Daftar yang sama membuat migrasi
 * `add_referral_agent_user_id_to_customers_table` gagal, jadi jalankan ini
 * dulu supaya kegagalannya tidak baru ketahuan saat `migrate` di prod.
 *
 * Query sengaja diduplikasi dari migrasi: migrasi tidak boleh bergantung pada
 * class aplikasi (harus tetap jalan setelah perintah ini dihapus).
 */
class CekReferralAgentTanpaAkunCommand extends Command
{
    protected $signature = 'app:cek-referral-agent-tanpa-akun';

    protected $description = 'Daftar Master Agent tanpa akun agent penagih yang masih punya pelanggan referral (baca-saja)';

    public function handle(): int
    {
        $rows = DB::table('customers')
            ->join('agents', 'agents.id', '=', 'customers.agent_id')
            ->whereNull('agents.user_id')
            ->groupBy('agents.id', 'agents.code', 'agents.name')
            ->orderBy('agents.code')
            ->get(['agents.code', 'agents.name', DB::raw('count(*) as total')]);

        if ($rows->isEmpty()) {
            $this->info('Aman: semua referral pelanggan menunjuk Master Agent yang sudah tertaut ke akun agent.');

            return self::SUCCESS;
        }

        $this->error('Master Agent berikut belum punya akun agent penagih. Buat/tautkan akunnya di menu Users sebelum migrate.');
        $this->table(['Kode', 'Nama', 'Jumlah Pelanggan'], $rows->map(fn ($row) => [$row->code, $row->name, $row->total])->all());

        return self::FAILURE;
    }
}
