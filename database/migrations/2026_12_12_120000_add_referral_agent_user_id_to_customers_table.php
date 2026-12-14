<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satu Master Agent (docs/plan/kolektor/rancangan-satu-master-agent.md):
     * akun agent penagih (user role `agent`) jadi satu-satunya identitas
     * agent. Referral pelanggan pindah dari master `agents` (tanpa login,
     * dikelola Busdev) ke akun itu lewat tautan `agents.user_id`.
     *
     * Kolom BARU, bukan memakai ulang `agent_id`: kolom lama FK ke tabel
     * `agents`, mengganti artinya di tempat membuat data lama dan baru tak
     * bisa dibedakan saat dibaca. `agent_id` + tabel `agents` baru di-drop di
     * rilis berikutnya, setelah hasil pindahan di prod diverifikasi.
     *
     * Query ditulis inline dengan DB (tanpa model `Agent`) supaya migrasi ini
     * tetap bisa dijalankan di DB baru setelah model itu dihapus.
     */
    public function up(): void
    {
        // Cek DULU sebelum menambah kolom: di MySQL DDL tak ikut rollback, jadi
        // kalau kolom ditambah lalu migrasi gagal, `migrate` ulang tersandung
        // "kolom sudah ada" dan admin terjebak.
        $this->assertNoUnlinkedReferral();

        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('referral_agent_user_id')->nullable()->after('agent_id')
                ->constrained('users')->nullOnDelete();
        });

        DB::table('customers')
            ->whereNotNull('agent_id')
            ->update([
                'referral_agent_user_id' => DB::raw('(SELECT agents.user_id FROM agents WHERE agents.id = customers.agent_id)'),
            ]);
    }

    private function assertNoUnlinkedReferral(): void
    {
        if (! Schema::hasTable('agents')) {
            return;
        }

        // Master tanpa akun yang masih punya pelanggan referral: SENGAJA
        // menggagalkan migrasi. Melewatinya = referral pelanggan itu hilang
        // diam-diam (laporan & komisi agent salah tanpa ada yang tahu).
        // Penanganannya keputusan manusia: buat/tautkan akun agent di
        // menu Users, lalu ulangi migrate. Cek dulu sebelum deploy:
        // `php artisan app:cek-referral-agent-tanpa-akun`.
        $unlinked = DB::table('customers')
            ->join('agents', 'agents.id', '=', 'customers.agent_id')
            ->whereNull('agents.user_id')
            ->groupBy('agents.id', 'agents.code', 'agents.name')
            ->orderBy('agents.code')
            ->get(['agents.code', 'agents.name', DB::raw('count(*) as total')]);

        if ($unlinked->isNotEmpty()) {
            $list = $unlinked->map(fn ($row) => "{$row->code} — {$row->name} ({$row->total} pelanggan)")->implode('; ');

            throw new RuntimeException(
                "Referral pelanggan menunjuk Master Agent tanpa akun agent penagih: {$list}. "
                .'Buat/tautkan akun agent-nya di menu Users, lalu ulangi migrate.'
            );
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referral_agent_user_id');
        });
    }
};
