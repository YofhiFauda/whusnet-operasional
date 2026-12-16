<?php

namespace App\Services;

use App\Enums\DepositStatus;
use App\Enums\PaymentStatus;
use App\Models\CollectorDeposit;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Dua angka uang milik kolektor. JANGAN pernah dijumlahkan jadi satu.
 *
 *   1. **Saldo Belum Disetor** — uang tagihan yang masih di tangan kolektor.
 *      Wajib kembali 0 tiap kali dia setor ("tidak boleh ada saldo mengendap").
 *   2. **Kurang Setor** — kewajiban kolektor dari setoran yang uang fisiknya
 *      kurang dari yang tercatat. TIDAK ikut nol; justru harus terus terlihat
 *      sampai dilunasi atau dihapus buku.
 *
 * Kalau keduanya digabung, "saldo 0" jadi ambigu: beres, atau nombok 30rb yang
 * tak tercatat. Justru angka kedua itulah yang paling penting dilacak.
 *
 * Kedua angka DITURUNKAN dari data, tak ada kolom saldo yang di-increment.
 * Kolom seperti itu berhenti benar begitu satu payment di-reject, dan angka
 * uang yang bohong tak punya alarm.
 *
 * docs/plan/kolektor/analisa-alur-kolektor-2.0.md §11.1, §11.2.
 */
class CollectorBalanceService
{
    /**
     * Pembayaran yang sudah ditagih tapi belum ikut setoran mana pun.
     * Payment `ditolak` tak ikut — uangnya memang tak pernah sah, jadi
     * penolakan otomatis menurunkan saldo tanpa perlu kompensasi manual.
     *
     * @return Builder<Payment>
     */
    public function unsettledPaymentsQuery(User $collector): Builder
    {
        return Payment::query()
            ->where('collected_by', $collector->id)
            ->where('payment_status', PaymentStatus::VALID->value)
            ->whereNull('collector_deposit_id');
    }

    /**
     * Saldo Belum Disetor.
     *
     * `Payment::physicalAmount()` (ADHOC-92 G4, koreksi 2026-09-24):
     * `balance_used_amount` dikeluarkan — porsi `amount` yang dibayar dari
     * Saldo Pelanggan bukan uang fisik yang ada di tangan kolektor
     * (`use_balance_amount` manual). `overpay_amount` DIIKUTKAN — kelebihan
     * tunai yang ditagih kolektor (mis. pelanggan bayar beberapa bulan
     * sekaligus) tetap uang fisik di tangannya, wajib ikut disetor. Payment
     * method SALDO sendiri (auto-pay) tidak pernah muncul di query ini
     * karena `collected_by`-nya selalu null.
     */
    public function balance(User $collector): float
    {
        $own = Money::sum(
            $this->unsettledPaymentsQuery($collector)->get()->map(fn (Payment $p) => $p->physicalAmount())
        );

        // Uang setoran agent yang sudah dihitung kolektor = uang di tangan
        // kolektor, wajib ikut disetor ke admin (rancangan §5.3). Agent tak
        // punya agent, jadi untuk agent bagian ini selalu nol.
        $fromAgents = Money::sum(
            $this->unforwardedAgentDepositsQuery($collector)->get()
                ->map(fn (CollectorDeposit $deposit) => $deposit->physicalReceivedAmount())
        );

        return Money::add($own, $fromAgents);
    }

    /**
     * Setoran agent yang sudah dihitung `$collector` tapi uangnya belum ia
     * teruskan ke admin.
     *
     * Status ≠ MENUNGGU_VERIFIKASI, SEMUA status selesai ikut — termasuk
     * DIHAPUS_BUKU: hapus buku menutup kekurangan agent, tapi uang yang
     * memang diterima kolektor tetap ada di tangannya. Kalau status itu
     * dikecualikan, uangnya lenyap dari saldo kolektor tanpa jejak.
     *
     * @return Builder<CollectorDeposit>
     */
    public function unforwardedAgentDepositsQuery(User $collector): Builder
    {
        return CollectorDeposit::query()
            ->fromAgents()
            ->where('recipient_id', $collector->id)
            ->where('status', '!=', DepositStatus::MENUNGGU_VERIFIKASI->value)
            ->whereNull('forwarded_deposit_id');
    }

    /**
     * Setoran milik kolektor ini yang selisihnya masih terbuka.
     *
     * @return Collection<int, CollectorDeposit>
     */
    public function openShortfallDeposits(User $collector): Collection
    {
        return CollectorDeposit::query()
            ->where('collector_id', $collector->id)
            ->where('status', DepositStatus::SELISIH->value)
            ->orderBy('id')
            ->get()
            ->filter(fn (CollectorDeposit $deposit) => $deposit->outstandingShortfall() > 0)
            ->values();
    }

    /**
     * Status setor seluruh teknisi yang masih memegang uang pembayaran.
     *
     * "Belum setor" (PERINGATAN, bukan blokir — keputusan user 2026-10-05):
     * saldo > 0 dan (ada pembayaran yang `collected_date`-nya sebelum hari ini
     * ATAU sudah lewat `billing.technician_close_time`). Dengan begitu uang
     * yang dipegang semalam ikut tertandai walau jam tutup belum lewat.
     *
     * `$viewer` (opsional) membatasi hasil ke teknisi yang berbagi region dengan
     * viewer. Tanpa ini, admin region A ikut melihat saldo teknisi region B —
     * melanggar aturan Region scope. `null` = pemanggil sistem (mis. jadwal
     * pengingat) yang memang tanpa batas region.
     *
     * @return Collection<int, array{user: User, balance: float, oldest_collected_date: ?string, overdue: bool}>
     */
    public function technicianSettlementStatus(?User $viewer = null): Collection
    {
        $closeTime = (string) config('billing.technician_close_time', '23:59');
        $pastCloseTime = now()->format('H:i') >= $closeTime;
        $today = now()->toDateString();

        $technicians = User::query()->technicianPayers()->with('role')->get();

        if ($viewer !== null) {
            $technicians = $this->techniciansInViewerScope($viewer, $technicians);
        }

        if ($technicians->isEmpty()) {
            return collect();
        }

        // Agregasi DECIMAL per teknisi menjaga rumus physicalAmount() dan
        // tanggal tertua tanpa menghidrasi seluruh pembayaran tertunda.
        $unsettled = Payment::query()
            ->whereIn('collected_by', $technicians->pluck('id'))
            ->where('payment_status', PaymentStatus::VALID->value)
            ->whereNull('collector_deposit_id')
            ->selectRaw('collected_by, MIN(collected_date) as oldest_collected_date, SUM(amount - COALESCE(balance_used_amount, 0) + COALESCE(overpay_amount, 0)) as balance')
            ->groupBy('collected_by')
            ->toBase()
            ->get()
            ->keyBy('collected_by');

        return $technicians
            ->map(function (User $technician) use ($unsettled, $pastCloseTime, $today) {
                $summary = $unsettled->get($technician->id);
                $balance = Money::of($summary?->balance ?? 0);

                if (Money::isZero($balance)) {
                    return null;
                }

                $oldestDate = $summary?->oldest_collected_date;
                $oldestDate = $oldestDate ? (string) $oldestDate : null;
                $overdue = $pastCloseTime || ($oldestDate !== null && $oldestDate < $today);

                return [
                    'user' => $technician,
                    'balance' => $balance,
                    'oldest_collected_date' => $oldestDate,
                    'overdue' => $overdue,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * Teknisi yang berbagi region dengan viewer. Viewer ber-akses semua region
     * melihat semua. Teknisi ber-akses semua region selalu terlihat, karena dia
     * bekerja di region viewer juga.
     *
     * @param  Collection<int, User>  $technicians
     * @return Collection<int, User>
     */
    private function techniciansInViewerScope(User $viewer, Collection $technicians): Collection
    {
        $access = app(EffectiveAccessService::class);

        if ($access->hasAllPopAccess($viewer)) {
            return $technicians;
        }

        $viewerPops = $access->getAllowedPopIds($viewer);

        return $technicians->filter(function (User $technician) use ($access, $viewerPops) {
            if ($access->hasAllPopAccess($technician)) {
                return true;
            }

            return array_intersect($access->getAllowedPopIds($technician), $viewerPops) !== [];
        })->values();
    }

    /**
     * Total Kurang Setor yang belum ditutup.
     */
    public function outstandingShortfall(User $collector): float
    {
        // Penjumlahan terjadi di ranah sen: menjumlahkan banyak float yang
        // masing-masing sudah dibulatkan tetap menumpuk galat (terukur
        // −0,00000085 untuk 1.000 baris), dan angka inilah yang menentukan
        // seorang kolektor masih punya kewajiban atau tidak.
        return Money::sum(
            $this->openShortfallDeposits($collector)->map(fn (CollectorDeposit $deposit) => $deposit->outstandingShortfall())
        );
    }

    /**
     * Seluruh Region yang tersentuh jejak uang kolektor ini: pelanggan yang
     * dipegangnya, pembayaran yang dia tagih, dan setoran yang dia serahkan.
     *
     * Dipakai untuk memutuskan siapa boleh membuka halaman kas kolektor
     * (assertVisibleTo). Bukan dari `users.pops` atau scope role-nya: yang
     * relevan bukan "kolektor ini ditugaskan di mana", tapi "uang di halaman
     * ini berasal dari Region mana" — dua hal itu bisa berbeda setelah kolektor
     * dipindah region, dan yang bocor adalah uangnya, bukan penugasannya.
     *
     * @return array<int, int>
     */
    public function popFootprint(User $collector): array
    {
        $fromCustomers = Customer::query()
            // Agent memegang pelanggan lewat `collecting_agent_id`.
            ->where($collector->isAgent() ? 'collecting_agent_id' : 'collector_id', $collector->id)
            ->distinct()
            ->pluck('pop_id');

        $fromPayments = Payment::query()
            ->where('collected_by', $collector->id)
            ->distinct()
            ->pluck('pop_id');

        $fromDeposits = CollectorDeposit::query()
            ->where('collector_id', $collector->id)
            ->distinct()
            ->pluck('pop_id');

        return $fromCustomers
            ->merge($fromPayments)
            ->merge($fromDeposits)
            ->filter()
            ->unique()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Boleh atau tidak `$viewer` membuka halaman kas `$collector`.
     *
     * Aturannya SENGAJA all-or-nothing, bukan "tampilkan yang boleh saja":
     * halaman ini menyajikan ANGKA TOTAL (saldo, kurang setor, nilai setoran).
     * Total yang diam-diam disaring bukan sekadar menyembunyikan baris — ia
     * berbohong. Admin yang melihat "saldo Rp200rb" padahal sebenarnya Rp350rb
     * akan menghitung uang fisik dengan patokan yang salah.
     *
     * Konsisten dengan syarat verifikasi setoran (§14.2): kalau seorang admin
     * tak berwenang menutup setoran karena ada Region di luar jangkauannya, dia
     * juga tak berkepentingan membaca posisi kasnya.
     *
     * Kolektor tanpa jejak uang sama sekali (baru dibuat) boleh dibuka —
     * tak ada yang bisa bocor dari halaman kosong.
     */
    public function isVisibleTo(User $collector, User $viewer): bool
    {
        $access = app(EffectiveAccessService::class);

        if ($viewer->hasRole('owner', 'atasan') || $access->hasAllPopAccess($viewer)) {
            return true;
        }

        $footprint = $this->popFootprint($collector);

        if ($footprint === []) {
            return true;
        }

        $allowed = $access->getAllowedPopIds($viewer);

        return array_diff($footprint, $allowed) === [];
    }

    /**
     * Agent yang boleh tampil di daftar Worksheet Agent milik admin/owner.
     *
     * Tak cukup memakai isVisibleTo() saja: agent baru tanpa jejak uang lolos
     * isVisibleTo() untuk SEMUA admin (halaman kosong tak membocorkan apa pun),
     * tapi kalau ikut didaftarkan, admin region lain melihat nama agent region
     * ini. Untuk agent tanpa jejak, region ditentukan dari scope Region user agent
     * itu sendiri (diisi saat akunnya dibuat).
     *
     * @return Collection<int, User>
     */
    public function agentsVisibleTo(User $viewer): Collection
    {
        $access = app(EffectiveAccessService::class);
        $agents = User::query()
            ->whereHas('role', fn ($q) => $q->where('code', 'agent'))
            ->with('parentCollector:id,name', 'pops:id')
            ->orderBy('name')
            ->get();

        if ($viewer->hasRole('owner', 'atasan') || $access->hasAllPopAccess($viewer)) {
            return $agents;
        }

        $allowed = $access->getAllowedPopIds($viewer);

        return $agents->filter(function (User $agent) use ($allowed): bool {
            $footprint = $this->popFootprint($agent);

            if ($footprint !== []) {
                return array_diff($footprint, $allowed) === [];
            }

            return $agent->pops->pluck('id')->intersect($allowed)->isNotEmpty();
        })->values();
    }
}
