<?php

namespace App\Models;

use App\Services\Receipts\ReceiptLayoutService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengaturan Kwitansi editable (ADHOC-335) — kop, alamat, teks, tata letak
 * dan ukuran kertas kwitansi, GLOBAL untuk semua cabang.
 *
 * Insert-only (pola `CableOverageRate`): tiap simpan menambah baris baru,
 * yang berlaku = baris terbaru. "Kembalikan ke bawaan" juga baris baru berisi
 * default — bukan menghapus riwayat. Jangan dibaca langsung dari view; pakai
 * `ReceiptLayoutService::current()` yang melengkapi isi dari default.
 */
#[Fillable([
    'layout',
    'created_by',
])]
class ReceiptSetting extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'layout' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Service menyimpan hasil baca di memori (satu cetak borongan kolektor
        // = puluhan lembar). Baris baru dari jalur mana pun (controller,
        // tinker, test) wajib membuang cache itu, kalau tidak cetakan
        // berikutnya di proses yang sama masih memakai tata letak lama.
        static::saved(fn () => app(ReceiptLayoutService::class)->forget());
        static::deleted(fn () => app(ReceiptLayoutService::class)->forget());
    }

    public static function current(): ?self
    {
        return static::query()->latest('id')->first();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
