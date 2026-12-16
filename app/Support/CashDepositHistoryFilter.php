<?php

namespace App\Support;

use App\Enums\CashDepositStatus;
use App\Models\CashDeposit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Throwable;

/**
 * Filter tab Riwayat Setoran Kas — dipakai DUA halaman (permintaan user
 * 2026-12-16, audit per periode):
 *   - Worksheet Admin → tab "Riwayat Setoran Kas" (pandangan PENYETOR, tanpa
 *     filter penyetor: isinya memang cuma setoran miliknya sendiri);
 *   - Setoran Kas → tab "Riwayat" (pandangan PEMERIKSA, plus filter penyetor).
 *
 * Satu kelas supaya arti "periode" di kedua halaman mustahil berbeda —
 * admin dan Owner yang mencocokkan angka bulan yang sama harus melihat baris
 * yang sama.
 *
 * Periode = TANGGAL SETOR (`submitted_at`), bukan tanggal diperiksa: audit
 * bertanya "uang yang diserahkan bulan ini", dan setoran yang baru diperiksa
 * bulan depan tetap milik bulan penyerahannya.
 *
 * Rentang tanggal (`dari`/`sampai`) mengalahkan `bulan`. Tanpa keduanya,
 * default bulan berjalan — riwayat tanpa batas waktu cuma memindahkan masalah
 * "menumpuk" ke halaman lain.
 */
final class CashDepositHistoryFilter
{
    private function __construct(
        public readonly string $bulan,
        public readonly ?CarbonImmutable $dari,
        public readonly ?CarbonImmutable $sampai,
        public readonly ?CashDepositStatus $hasil,
        public readonly ?int $penyetorId,
        public readonly string $nomor,
    ) {}

    public static function fromRequest(Request $request, bool $allowDepositorFilter): self
    {
        $bulan = (string) $request->query('bulan', '');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
            $bulan = now()->format('Y-m');
        }

        $hasil = CashDepositStatus::tryFrom((string) $request->query('hasil', ''));
        if ($hasil === CashDepositStatus::SALDO_AWAL) {
            $hasil = null;
        }

        $penyetor = $allowDepositorFilter ? (int) $request->query('penyetor', 0) : 0;

        $dari = self::parseDate($request->query('dari'));
        $sampai = self::parseDate($request->query('sampai'));
        if ($dari && $sampai && $dari->greaterThan($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        return new self(
            bulan: $bulan,
            dari: $dari,
            sampai: $sampai,
            hasil: $hasil,
            penyetorId: $penyetor > 0 ? $penyetor : null,
            nomor: LikeSearch::sanitize(trim((string) $request->query('nomor', ''))),
        );
    }

    public function usesDateRange(): bool
    {
        return $this->dari !== null || $this->sampai !== null;
    }

    /**
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}
     */
    public function bounds(): array
    {
        if ($this->usesDateRange()) {
            return [$this->dari?->startOfDay(), $this->sampai?->endOfDay()];
        }

        $start = CarbonImmutable::createFromFormat('Y-m-d', $this->bulan.'-01')->startOfMonth();

        return [$start, $start->endOfMonth()];
    }

    /**
     * @param  Builder<CashDeposit>  $query
     * @return Builder<CashDeposit>
     */
    public function apply(Builder $query): Builder
    {
        [$start, $end] = $this->bounds();

        return $query
            ->when($start, fn (Builder $q) => $q->where('submitted_at', '>=', $start))
            ->when($end, fn (Builder $q) => $q->where('submitted_at', '<=', $end))
            ->when($this->hasil, fn (Builder $q) => $q->where('status', $this->hasil->value))
            ->when($this->penyetorId, fn (Builder $q) => $q->where('depositor_id', $this->penyetorId))
            ->when($this->nomor !== '', fn (Builder $q) => $q->where('deposit_number', 'like', '%'.$this->nomor.'%'));
    }

    /**
     * Rekap periode terfilter — SELURUH baris, bukan cuma halaman yang tampil.
     *
     * "Diterima" = `declared_amount` setoran yang sudah diperiksa (uang fisik
     * yang dihitung pemeriksa). "Tercatat sistem" sengaja tidak dijumlah di
     * sini: ia turunan dari relasi per setoran, dan menghitungnya untuk
     * seluruh periode berarti memuat semua sumber uang — itu pekerjaan baris
     * per baris, bukan rekap.
     *
     * @param  Builder<CashDeposit>  $filtered  query yang SUDAH lewat apply()
     * @return array{jumlah: int, menunggu: int, diterima: float, bermasalah: int}
     */
    public function summarize(Builder $filtered): array
    {
        $statusCounts = (clone $filtered)
            ->reorder()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total);

        $diterima = Money::sum(
            (clone $filtered)
                ->where('status', '!=', CashDepositStatus::MENUNGGU_VERIFIKASI->value)
                ->pluck('declared_amount')
        );

        return [
            'jumlah' => (int) $statusCounts->sum(),
            'menunggu' => $statusCounts->get(CashDepositStatus::MENUNGGU_VERIFIKASI->value, 0),
            'diterima' => (float) $diterima,
            // Yang patut dilihat duluan saat audit: hasil periksa tak cocok.
            'bermasalah' => $statusCounts->get(CashDepositStatus::SELISIH_KURANG->value, 0)
                + $statusCounts->get(CashDepositStatus::SELISIH_LEBIH->value, 0)
                + $statusCounts->get(CashDepositStatus::DIHAPUS_BUKU->value, 0),
        ];
    }

    public function periodLabel(): string
    {
        [$start, $end] = $this->bounds();

        if (! $this->usesDateRange()) {
            return $start->locale('id')->translatedFormat('F Y');
        }

        return ($start ? $start->format('d/m/Y') : 'awal').' – '.($end ? $end->format('d/m/Y') : 'sekarang');
    }

    /**
     * Pilihan "Hasil periksa" — seluruh status kecuali sentinel titik nol.
     *
     * @return array<string, string>
     */
    public static function hasilOptions(): array
    {
        return collect(CashDepositStatus::cases())
            ->reject(fn (CashDepositStatus $status) => $status === CashDepositStatus::SALDO_AWAL)
            ->mapWithKeys(fn (CashDepositStatus $status) => [$status->value => $status->label()])
            ->all();
    }

    private static function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (Throwable) {
            return null;
        }

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
