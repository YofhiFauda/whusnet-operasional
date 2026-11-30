<?php

namespace App\Models;

use App\Enums\PackageChangeRequestStatus;
use App\Traits\HasPopScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Request Upgrade/Downgrade paket — lihat `PackageChangeRequestService`.
 */
#[Fillable([
    'customer_id', 'customer_service_id', 'pop_id', 'from_package_id', 'to_package_id',
    'from_monthly_price', 'to_monthly_price', 'category_id', 'status', 'notes', 'requested_by', 'requested_at',
    'handled_by', 'handled_at', 'handling_note', 'customer_package_change_id', 'pending_slot',
])]
class PackageChangeRequest extends Model
{
    use HasPopScope;

    protected function casts(): array
    {
        return [
            'status' => PackageChangeRequestStatus::class,
            'from_monthly_price' => 'decimal:2',
            'to_monthly_price' => 'decimal:2',
            'requested_at' => 'datetime',
            'handled_at' => 'datetime',
        ];
    }

    /** `pending_slot` cuma 1 selama menunggu — guard unique satu request menunggu per pelanggan. */
    public function syncPendingSlot(): void
    {
        $this->pending_slot = $this->status === PackageChangeRequestStatus::MENUNGGU ? 1 : null;
    }

    public function isPending(): bool
    {
        return $this->status === PackageChangeRequestStatus::MENUNGGU;
    }

    public function isUpgrade(): bool
    {
        return (float) $this->to_monthly_price > (float) $this->from_monthly_price;
    }

    public function directionLabel(): string
    {
        return $this->isUpgrade() ? 'Upgrade' : 'Downgrade';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function customerService(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class);
    }

    public function pop(): BelongsTo
    {
        return $this->belongsTo(Pop::class);
    }

    public function fromPackage(): BelongsTo
    {
        return $this->belongsTo(InternetPackage::class, 'from_package_id');
    }

    public function toPackage(): BelongsTo
    {
        return $this->belongsTo(InternetPackage::class, 'to_package_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function packageChange(): BelongsTo
    {
        return $this->belongsTo(CustomerPackageChange::class, 'customer_package_change_id');
    }

    /** Alasan ganti paket (master Kategori Upgrade/Downgrade). */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PackageChangeCategory::class, 'category_id');
    }
}
