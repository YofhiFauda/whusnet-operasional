<?php

namespace App\Models;

use App\Enums\DepositStatus;
use App\Enums\PaymentStatus;
use App\Support\Money;
use App\Traits\HasPopScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu sesi serah-terima uang fisik kolektor → admin.
 *
 * Angka-angka di sini punya dua sifat berbeda dan jangan tertukar:
 *   - `computedAmount()` — TURUNAN, dihitung dari payment yang tertaut. Tak
 *     pernah disimpan.
 *   - `declared_amount` / `difference` — CATATAN HASIL VERIFIKASI, disimpan.
 *     Aman beku karena payment tak bisa keluar dari setoran terverifikasi.
 *
 * docs/plan/kolektor/analisa-alur-kolektor-2.0.md §11.
 */
class CollectorDeposit extends Model
{
    use HasPopScope;

    protected $fillable = [
        'deposit_number',
        'collector_id',
        'recipient_id',
        'forwarded_deposit_id',
        'pop_id',
        'status',
        'declared_amount',
        'difference',
        'settlement_amount',
        'settled_amount',
        'settles_deposit_id',
        'cash_deposit_id',
        'note',
        'submitted_at',
        'verified_by',
        'verified_at',
        'written_off_by',
        'written_off_at',
        'write_off_reason',
        'idempotency_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DepositStatus::class,
            'declared_amount' => 'decimal:2',
            'difference' => 'decimal:2',
            'settlement_amount' => 'decimal:2',
            'settled_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'written_off_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collector_id');
    }

    /**
     * Penerima setoran. NULL = admin (setoran kolektor, semua baris lama);
     * terisi = kolektor induk yang menerima setoran agent
     * (rancangan-agent-penagih.md §5.3).
     *
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /**
     * Setoran kolektor→admin yang membawa uang setoran agent ini ke atas.
     *
     * @return BelongsTo<CollectorDeposit, $this>
     */
    public function forwardedDeposit(): BelongsTo
    {
        return $this->belongsTo(self::class, 'forwarded_deposit_id');
    }

    /**
     * Setoran agent yang uangnya ikut diserahkan lewat setoran kolektor ini.
     *
     * @return HasMany<CollectorDeposit, $this>
     */
    public function forwardedAgentDeposits(): HasMany
    {
        return $this->hasMany(self::class, 'forwarded_deposit_id');
    }

    public function isAgentDeposit(): bool
    {
        return $this->recipient_id !== null;
    }

    /** Setoran ke admin — query yang menghitung kas/antrian admin WAJIB pakai ini. */
    public function scopeToAdmin(Builder $query): Builder
    {
        return $query->whereNull('recipient_id');
    }

    public function scopeFromAgents(Builder $query): Builder
    {
        return $query->whereNotNull('recipient_id');
    }

    /**
     * @return BelongsTo<Pop, $this>
     */
    public function pop(): BelongsTo
    {
        return $this->belongsTo(Pop::class, 'pop_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'collector_deposit_id');
    }

    /**
     * Setoran bermasalah yang dilunasi oleh setoran ini.
     *
     * @return BelongsTo<CollectorDeposit, $this>
     */
    public function settlesDeposit(): BelongsTo
    {
        return $this->belongsTo(self::class, 'settles_deposit_id');
    }

    /**
     * Σ payment VALID yang tertaut setoran ini — DIHITUNG, tidak disimpan.
     * Payment yang ditolak tak boleh ikut: uangnya memang tak pernah sah.
     */
    public function computedAmount(): float
    {
        // Setoran kolektor ke admin bisa MEMBAWA setoran agent yang sudah ia
        // hitung (rancangan-agent-penagih.md §5.3). Yang ikut adalah uang
        // FISIK yang diterima kolektor, bukan angka tercatat agent — kurang
        // setor agent tetap kewajiban agent, tak boleh muncul lagi sebagai
        // "selisih" kolektor di meja admin.
        $fromAgents = Money::sum(
            $this->forwardedAgentDeposits()->get()->map(fn (CollectorDeposit $deposit) => $deposit->physicalReceivedAmount())
        );

        // Payment::physicalAmount() (ADHOC-92 G4, koreksi 2026-09-24) —
        // sebelumnya cuma sum('amount'), jadi overpay tunai yang ditagih
        // kolektor (uang fisik beneran ada) tidak ikut computedAmount(),
        // membuat declared_amount (hasil hitung fisik verifier) selalu
        // tampak "Lebih Setor" palsu sebesar overpay itu — padahal kolektor
        // menyetor persis apa yang dia pegang.
        return Money::add($fromAgents, Money::sum(
            $this->payments()
                ->where('payment_status', PaymentStatus::VALID->value)
                ->get()
                ->map(fn (Payment $p) => $p->physicalAmount())
        ));
    }

    /**
     * Uang fisik yang diterima PENERIMA setoran ini (kolektor induk untuk
     * setoran agent). Rumusnya sama dengan cashReceivedByOffice(): lebih
     * setor dikembalikan saat itu juga, jadi tak ikut dipegang penerima.
     * Nama terpisah supaya pemanggil di jalur agent tak membaca "office".
     */
    /**
     * Kenapa verifikasi setoran ini TIDAK boleh dibatalkan — `null` = boleh
     * (rancangan-agent-penagih.md §7.2). Satu sumber untuk service
     * (diperiksa ulang di bawah kunci) dan tampilan (tombol hanya muncul bila
     * boleh), supaya keduanya tak pernah menyimpang.
     *
     * Prinsipnya: setoran baru final begitu uangnya PINDAH TANGAN lagi atau
     * dipakai catatan lain. Sebelum itu uangnya masih di tangan verifikator,
     * jadi membetulkan salah ketik tidak menghapus jejak siapa pun (audit,
     * notifikasi, dan riwayat tetap ada).
     */
    public function unverifyBlocker(): ?string
    {
        $undoable = [DepositStatus::TERVERIFIKASI, DepositStatus::SELISIH, DepositStatus::LEBIH_SETOR];

        if (! in_array($this->status, $undoable, true)) {
            return match ($this->status) {
                DepositStatus::MENUNGGU_VERIFIKASI => 'Setoran ini belum diverifikasi.',
                DepositStatus::DIHAPUS_BUKU => 'Selisih setoran ini sudah dihapus buku — kerugian sudah diakui dan tidak bisa dibuka lewat pembatalan verifikasi.',
                default => "Setoran berstatus {$this->status->label()} tidak bisa dibatalkan verifikasinya.",
            };
        }

        // Selisihnya sudah dicicil setoran lain: membatalkan di sini membuat
        // cicilan itu menempel ke hitungan yang tak lagi ada.
        if (Money::greaterThan($this->settled_amount ?? 0, 0)) {
            return 'Kurang setor ini sudah dicicil lewat setoran lain. Batalkan verifikasi setoran pelunasnya dulu.';
        }

        if ($this->isAgentDeposit() && $this->forwarded_deposit_id) {
            $forward = $this->forwardedDeposit?->deposit_number ?? '#'.$this->forwarded_deposit_id;

            return "Uang setoran ini sudah diteruskan kolektor ke kantor lewat setoran {$forward}. Pembatalan harus dari tingkat atas dulu.";
        }

        if (! $this->isAgentDeposit() && $this->cash_deposit_id) {
            return 'Uang setoran ini sudah masuk Setoran Kas admin dan tidak bisa dibatalkan verifikasinya.';
        }

        // Pelunasan yang dibawa setoran ini akan dibalik. Kalau setoran yang
        // dilunasi sudah dihapus buku, membaliknya menghidupkan lagi kewajiban
        // yang kerugiannya sudah diakui — itu keputusan Owner, bukan efek samping.
        if ($this->settles_deposit_id && $this->settlesDeposit?->status === DepositStatus::DIHAPUS_BUKU) {
            return "Setoran {$this->settlesDeposit->deposit_number} yang dilunasi setoran ini sudah dihapus buku.";
        }

        return null;
    }

    /**
     * Siapa boleh membatalkan — `null` = boleh. Verifikatornya sendiri, atau
     * pemegang `collector_worksheet.validate` (admin lain & Owner, keputusan
     * user 2026-12-07: berjaga-jaga kalau verifikatornya tidak masuk). Penyetor
     * TIDAK pernah boleh: kalau bisa, kolektor menghapus catatan kurang setor
     * miliknya sendiri. Guard Region ditegakkan service.
     */
    public function unverifyActorBlocker(User $actor): ?string
    {
        if ((int) $this->collector_id === $actor->id) {
            return 'Anda tidak boleh membatalkan verifikasi setoran Anda sendiri.';
        }

        if ((int) $this->verified_by !== $actor->id && ! $actor->hasPermission('collector_worksheet.validate')) {
            return 'Pembatalan verifikasi hanya boleh oleh yang memverifikasi, admin, atau Owner.';
        }

        return null;
    }

    public function physicalReceivedAmount(): float
    {
        return $this->cashReceivedByOffice();
    }

    /**
     * Setoran kas admin yang menyerap uang setoran ini — `null` selama uangnya
     * masih ada di tangan admin.
     *
     * @return BelongsTo<CashDeposit, $this>
     */
    public function cashDeposit(): BelongsTo
    {
        return $this->belongsTo(CashDeposit::class, 'cash_deposit_id');
    }

    /**
     * Uang yang benar-benar mendarat di kas kantor dari setoran ini.
     *
     * Yang dipakai `declared_amount` (uang fisik yang dihitung di meja), BUKAN
     * `computedAmount()`: yang berpindah ke brankas adalah lembaran uangnya,
     * bukan angka yang tercatat sistem. Kurang setor otomatis terpantul di sini
     * tanpa penyesuaian tambahan.
     *
     * Selisih POSITIF dikurangkan lagi karena kelebihan setor dikembalikan
     * fisik ke kolektor saat itu juga (§B-8 no. 6) — uang itu tak pernah
     * menjadi kas kantor. Kalau tidak dikurangkan, admin diminta menyetorkan
     * uang yang sudah dia kembalikan.
     *
     * docs/plan/kolektor/analisa-setoran-kas-admin.md §2.
     */
    public function cashReceivedByOffice(): float
    {
        $lebih = Money::atLeastZero($this->difference);

        return Money::atLeastZero(Money::sub($this->declared_amount, $lebih));
    }

    /**
     * Sisa kewajiban kolektor dari setoran ini.
     *
     * Cuma bermakna untuk `difference` NEGATIF (uang fisik kurang dari yang
     * tercatat). `difference` positif = lebih setor — itu bukan utang
     * kolektor, dan sengaja tidak diperlakukan sebagai piutang balik: uang
     * lebih dikembalikan fisik saat itu juga, sama seperti kembalian ke
     * pelanggan (§B-8 no. 6 yang masih berlaku).
     */
    public function outstandingShortfall(): float
    {
        if ($this->status !== DepositStatus::SELISIH) {
            return 0.0;
        }

        // Sisa kewajiban ini yang menentukan setoran masih muncul di daftar
        // "Kurang Setor" atau tidak. Galat float di sini berarti kolektor
        // dikejar sisa Rp0,000001 yang mustahil dilunasi.
        $shortfall = Money::atLeastZero(Money::sub(0, $this->difference));

        return Money::atLeastZero(Money::sub($shortfall, $this->settled_amount));
    }
}
