<?php

namespace App\Support;

use App\Models\User;

/**
 * Channel realtime yang BOLEH didengar badge sidebar & halaman Monitoring
 * Isolir untuk user ini — satu sumber untuk keduanya.
 *
 * Kenapa perlu: antrean Isolir mendengar tiga channel milik fitur berbeda,
 * masing-masing dengan gate sendiri di routes/channels.php:
 *   - isolation-cases.{pop} → customers.isolir_queue.view (gate halaman ini)
 *   - customers-list.{pop}  → customers.view
 *   - invoices.{pop}        → invoices.view
 * Dulu ketiganya di-subscribe hanya karena user punya izin Isolir ⇒ role
 * seperti Customer Service (Isolir tanpa invoices.view) kena 403 ×jumlah Region
 * di SETIAP halaman (badge ada di layout) — audit Coolify 2026-11-24: ±16%
 * request /broadcasting/auth gagal. Channel yang tak diizinkan sekarang
 * tidak di-subscribe sama sekali; perubahan lewat jalur itu tetap terlihat
 * saat navigasi berikutnya (angka badge dihitung ulang server).
 *
 * Gate di sini WAJIB sama dengan routes/channels.php — dijaga
 * RealtimeChannelSesuaiIzinRoleTest.
 */
class IsolirQueueRealtimeChannels
{
    /**
     * @return array<string, string> prefix channel => nama event (dengan titik di depan)
     */
    public static function for(User $user): array
    {
        if (! $user->hasPermission('customers.isolir_queue.view')) {
            return [];
        }

        $channels = ['isolation-cases' => '.IsolationCaseQueueChanged'];

        if ($user->hasPermission('customers.view')) {
            $channels['customers-list'] = '.CustomerVerificationStatusChanged';
        }

        if ($user->hasPermission('invoices.view')) {
            $channels['invoices'] = '.InvoiceStatusUpdated';
        }

        return $channels;
    }
}
