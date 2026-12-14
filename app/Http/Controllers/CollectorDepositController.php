<?php

namespace App\Http\Controllers;

use App\Models\CollectorDeposit;
use App\Models\User;
use App\Services\CollectorBalanceService;
use App\Services\CollectorDepositService;
use App\Support\ReasonValidationRule;
use App\Support\RupiahInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Setoran Kolektor — empat aksi, empat pemilik kewenangan yang berbeda:
 *
 *   store()            → KOLEKTOR menyetorkan seluruh saldonya. Rute tanpa
 *                         parameter, kolektor = auth()->user(), sama alasannya
 *                         dengan rute bayar (§9): id kolektor tak boleh
 *                         datang dari klien.
 *   storeForCollector() → ADMIN menyetor atas nama kolektor yang tak bisa
 *                         mengakses Worklist-nya sendiri (HP rusak, cuti
 *                         mendadak, dst) — dari Worksheet Admin.
 *   verify()            → ADMIN menghitung uang fisik & menutup setoran.
 *   writeOff()           → OWNER mengakui kerugian atas selisih yang tak
 *                         tertagih.
 *
 * Guard-guard uangnya ada di CollectorDepositService, bukan di sini — supaya
 * tak ada jalur masuk lain yang bisa melewatinya.
 *
 * docs/plan/kolektor/analisa-alur-kolektor-2.0.md §11, §14.2.
 */
class CollectorDepositController extends Controller
{
    public function __construct(
        private readonly CollectorDepositService $deposits,
        private readonly CollectorBalanceService $balance,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $collector = $request->user();

        // Teknisi ikut menyetor saldo pembayaran yang dia catat
        // (rancangan-pembayaran-teknisi §7) — jalur setoran sama persis.
        // Agent juga — setorannya ke kolektor induk, bukan admin (service).
        abort_unless($collector->isFieldCollector() || $collector->isTechnician(), 403, 'Hanya kolektor, agent, atau teknisi yang bisa menyetorkan hasil tagihan.');

        $validated = $request->validate([
            'idempotency_key' => 'nullable|string|max:191',
        ]);

        // Teknisi tidak punya Worklist; kembali ke halaman inputnya.
        $backRoute = $collector->isTechnician() && ! $collector->isFieldCollector()
            ? 'technician-payments.index'
            : 'collector-worklist.index';

        try {
            $deposit = $this->deposits->submit($collector, $validated['idempotency_key'] ?? null);
        } catch (\Throwable $e) {
            return redirect()
                ->route($backRoute)
                ->withErrors(['deposit' => $e->getMessage()]);
        }

        return redirect()
            ->route($backRoute)
            ->with('success', "Setoran {$deposit->deposit_number} terkirim. Menunggu verifikasi ".($deposit->isAgentDeposit() ? 'kolektor induk' : 'admin').' — saldo Anda kembali nol.');
    }

    /** Admin menyetor seluruh saldo Teknisi dari Worksheet Admin. */
    public function storeForTechnician(Request $request, User $technician): RedirectResponse
    {
        abort_unless($technician->isTechnician(), 404);
        abort_unless(
            $this->balance->isVisibleTo($technician, $request->user()),
            403,
            'Posisi kas teknisi ini memuat Region di luar scope Anda.'
        );

        $validated = $request->validate([
            'idempotency_key' => 'nullable|string|max:191',
        ]);

        $destination = ['technician' => $technician->id, 'tab' => 'setor'];

        try {
            $deposit = $this->deposits->submit(
                $technician,
                $validated['idempotency_key'] ?? null,
                $request->user(),
            );
        } catch (\Throwable $e) {
            return redirect()
                ->route('collector-worksheet.technicians.show', $destination)
                ->withErrors(['deposit' => $e->getMessage()]);
        }

        return redirect()
            ->route('collector-worksheet.technicians.show', $destination)
            ->with('success', "Setoran {$deposit->deposit_number} tercatat atas nama {$technician->name}. Menunggu verifikasi admin.");
    }

    /**
     * Admin menyetor SELURUH saldo kolektor `$collector` atas namanya —
     * dari Worksheet Admin, bukan Worklist Kolektor. Satu-satunya alasan ini
     * ada: kolektor yang bersangkutan sedang tak bisa membuka aplikasinya
     * sendiri. Kalau dia bisa, dia yang harus menyetor sendiri lewat
     * `store()` — jalur ini bukan pintas buat admin yang malas menunggu.
     *
     * Setoran yang lahir dari sini tetap `collector_id = $collector->id`
     * (saldo nol adalah saldo DIA, bukan admin) dan tetap berstatus
     * MENUNGGU_VERIFIKASI seperti biasa — admin yang sama TETAP boleh
     * memverifikasinya sendiri sesudahnya (`assertVerifierIsNotDepositor`
     * cuma membandingkan `verifier` dengan `collector_id`, bukan dengan
     * siapa yang menyetor). Itu relaksasi yang disengaja untuk kasus
     * kolektor lumpuh akses — jejak siapa yang benar-benar menekan tombol
     * tetap utuh di audit log (`CollectorDepositService::submit()`), jadi
     * Owner/atasan tetap bisa mengaudit kalau satu admin menyetor DAN
     * memverifikasi sendiri berkali-kali.
     */
    public function storeForCollector(Request $request, User $collector): RedirectResponse
    {
        abort_unless($collector->hasRole('kolektor'), 404, 'User ini bukan kolektor.');

        // Guard Region sama persis dengan yang menggerbang halaman
        // Worksheet-nya (CollectorWorksheetController::show()) — admin yang
        // tak berhak MEMBUKA kas kolektor ini jelas tak berhak MENYETOR atas
        // namanya juga.
        abort_unless(
            $this->balance->isVisibleTo($collector, $request->user()),
            403,
            'Kolektor ini menagih di Region di luar scope Anda.'
        );

        $validated = $request->validate([
            'idempotency_key' => 'nullable|string|max:191',
        ]);

        try {
            $deposit = $this->deposits->submit(
                $collector,
                $validated['idempotency_key'] ?? null,
                $request->user(),
            );
        } catch (\Throwable $e) {
            return redirect()
                ->route('collector-worksheet.show', ['collector' => $collector->id, 'tab' => 'pembayaran'])
                ->withErrors(['deposit' => $e->getMessage()]);
        }

        return redirect()
            ->route('collector-worksheet.show', ['collector' => $collector->id, 'tab' => 'setoran'])
            ->with('success', "Setoran {$deposit->deposit_number} tercatat atas nama {$collector->name}. Saldonya kembali nol — tinggal diverifikasi.");
    }

    /**
     * Admin menyetor seluruh saldo AGENT atas namanya — pasangan
     * storeForCollector() untuk agent yang tak bisa membuka aplikasinya.
     * Setorannya tetap ke kolektor induk (CollectorDepositService::submit()
     * mengisi recipient_id), dan kolektor itulah yang menghitung uangnya.
     *
     * Kolektor induk sendiri DITOLAK walau memegang permission-nya: dia
     * penerima setoran ini — menyetor lalu menghitung sendiri menghapus
     * satu-satunya pemeriksa di antara agent dan kolektor.
     */
    public function storeForAgent(Request $request, User $agent): RedirectResponse
    {
        abort_unless($agent->isAgent(), 404, 'User ini bukan agent.');
        abort_if((int) $agent->parent_collector_id === $request->user()->id, 403, 'Kolektor induk tidak boleh menyetor atas nama agentnya sendiri.');
        abort_unless(
            $this->balance->isVisibleTo($agent, $request->user()),
            403,
            'Agent ini menagih di Region di luar scope Anda.'
        );

        $validated = $request->validate([
            'idempotency_key' => 'nullable|string|max:191',
        ]);

        try {
            $deposit = $this->deposits->submit($agent, $validated['idempotency_key'] ?? null, $request->user());
        } catch (\Throwable $e) {
            return redirect()
                ->route('agent-worksheet.show', ['agent' => $agent->id])
                ->withErrors(['deposit' => $e->getMessage()]);
        }

        return redirect()
            ->route('agent-worksheet.show', ['agent' => $agent->id, 'tab' => 'setoran'])
            ->with('success', "Setoran {$deposit->deposit_number} tercatat atas nama {$agent->name}. Menunggu dihitung kolektor induk.");
    }

    public function verify(Request $request, CollectorDeposit $deposit): RedirectResponse
    {
        // Admin menghitung uang fisik lalu mengetik `1.250.000`. Titik ribuan
        // wajib dinormalkan di sini juga — nominal setoran yang salah baca
        // melahirkan "selisih" palsu yang harus ditagihkan ke kolektor.
        $request->merge(RupiahInput::parseKeys(
            $request->only(['declared_amount', 'settlement_amount']),
            'declared_amount',
            'settlement_amount',
        ));

        $validated = $request->validate([
            'declared_amount' => 'required|numeric|min:0',
            'settles_deposit_id' => 'nullable|integer|exists:collector_deposits,id',
            'settlement_amount' => 'nullable|numeric|min:0',
            'note' => 'nullable|string|max:1000',
        ]);

        $settles = $validated['settles_deposit_id'] ?? null
            ? CollectorDeposit::findOrFail($validated['settles_deposit_id'])
            : null;

        try {
            $this->deposits->verify(
                $deposit,
                $request->user(),
                (float) $validated['declared_amount'],
                $settles,
                (float) ($validated['settlement_amount'] ?? 0),
                $validated['note'] ?? null,
            );
        } catch (\Throwable $e) {
            return $this->backToWorksheet($deposit)->withErrors(['deposit' => $e->getMessage()]);
        }

        return $this->backToWorksheet($deposit)
            ->with('success', "Setoran {$deposit->deposit_number} selesai diperiksa.");
    }

    public function writeOff(Request $request, CollectorDeposit $deposit): RedirectResponse
    {
        $validated = $request->validate([
            'write_off_reason' => ReasonValidationRule::required(1000),
        ]);

        try {
            $this->deposits->writeOff($deposit, $request->user(), $validated['write_off_reason']);
        } catch (\Throwable $e) {
            return $this->backToWorksheet($deposit)->withErrors(['deposit' => $e->getMessage()]);
        }

        return $this->backToWorksheet($deposit)
            ->with('success', "Selisih setoran {$deposit->deposit_number} dihapus buku.");
    }

    /**
     * Batalkan verifikasi setoran yang salah hitung (rancangan-agent-penagih
     * §7.2). Siapa & kapan boleh ditegakkan CollectorDepositService::unverify().
     */
    public function unverify(Request $request, CollectorDeposit $deposit): RedirectResponse
    {
        $validated = $request->validate([
            'unverify_reason' => ReasonValidationRule::required(1000),
        ]);

        try {
            $this->deposits->unverify($deposit, $request->user(), $validated['unverify_reason']);
        } catch (\Throwable $e) {
            return $this->backToWorksheet($deposit)->withErrors(['deposit' => $e->getMessage()]);
        }

        return $this->backToWorksheet($deposit)
            ->with('success', "Verifikasi setoran {$deposit->deposit_number} dibatalkan — silakan hitung ulang.");
    }

    private function backToWorksheet(CollectorDeposit $deposit): RedirectResponse
    {
        if ($deposit->isAgentDeposit()) {
            return redirect()->route('agent-worksheet.show', [
                'agent' => $deposit->collector_id,
                'tab' => 'setoran',
            ]);
        }

        if ($deposit->collector?->isTechnician()) {
            return redirect()->route('collector-worksheet.technicians.show', [
                'technician' => $deposit->collector_id,
                'tab' => 'setor',
            ]);
        }

        return redirect()->route('collector-worksheet.show', [
            'collector' => $deposit->collector_id,
            'tab' => 'setoran',
        ]);
    }
}
