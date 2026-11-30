<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\IsolationPaymentClaimStatus;
use App\Enums\PaymentMethod;
use App\Traits\HasPopScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Klaim bayar NOC (pelanggan isolir bayar di luar jam kerja admin). Belum
 * uang sah — lihat `IsolationPaymentClaimService`.
 */
#[Fillable([
    'isolation_case_id', 'customer_id', 'service_id', 'pop_id', 'amount', 'payment_method',
    'bank_account_id', 'sender_name', 'received_at', 'proof_path', 'notes', 'invoice_ids',
    'status', 'claimed_by', 'claimed_at', 'verified_by', 'verified_at', 'rejection_reason',
    'cancellation_reason', 'payment_ids', 'pending_slot',
])]
class IsolationPaymentClaim extends Model
{
    use HasPopScope;

    protected function casts(): array
    {
        return [
            'status' => IsolationPaymentClaimStatus::class,
            'payment_method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'received_at' => 'datetime',
            'claimed_at' => 'datetime',
            'verified_at' => 'datetime',
            'invoice_ids' => 'array',
            'payment_ids' => 'array',
        ];
    }

    /**
     * `pending_slot` cuma 1 selama menunggu verifikasi — guard unique "maks
     * satu klaim menunggu per kasus" (lihat migration).
     */
    public function syncPendingSlot(): void
    {
        $this->pending_slot = $this->status === IsolationPaymentClaimStatus::MENUNGGU_VERIFIKASI ? 1 : null;
    }

    public function isPending(): bool
    {
        return $this->status === IsolationPaymentClaimStatus::MENUNGGU_VERIFIKASI;
    }

    /**
     * Semua invoice snapshot klaim sudah tidak menyisakan tagihan (lunas,
     * batal, atau dihapus buku) — dibaca ulang dari DB, bukan dari relasi
     * yang mungkin basi di tengah transaksi approve.
     */
    public function allInvoicesSettled(): bool
    {
        $ids = $this->invoice_ids ?? [];

        if ($ids === []) {
            return true;
        }

        return ! Invoice::query()
            ->whereIn('id', $ids)
            ->whereNotIn('invoice_status', [InvoiceStatus::BATAL->value, InvoiceStatus::TAK_TERTAGIH->value])
            ->where('remaining_amount', '>', 0)
            ->exists();
    }

    public function isolationCase(): BelongsTo
    {
        return $this->belongsTo(IsolationCase::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class, 'service_id');
    }

    public function pop(): BelongsTo
    {
        return $this->belongsTo(Pop::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function claimer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
