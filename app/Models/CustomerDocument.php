<?php

namespace App\Models;

use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'customer_id',
    'document_type',
    'file_path',
    'uploaded_by',
])]
class CustomerDocument extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function typeLabel(): string
    {
        return $this->document_type->label();
    }

    public function isImage(): bool
    {
        return in_array(strtolower(pathinfo($this->file_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true);
    }

    /**
     * URL thumbnail (lewat controller yang sama — cek permission + Region scope)
     * untuk kartu kecil di tab Dokumen. Pratinjau/unduh tetap URL asli.
     * `v` = sidik path supaya controller boleh memberi cache browser tanpa
     * risiko foto pengganti tertahan cache lama.
     */
    public function thumbUrl(): string
    {
        return route('customers.documents.show', [
            'document' => $this->id,
            'ukuran' => 'thumb',
            'v' => substr(md5((string) $this->file_path), 0, 10),
        ]);
    }
}
