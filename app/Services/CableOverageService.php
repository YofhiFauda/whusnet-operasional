<?php

namespace App\Services;

use App\Models\CableOverageRate;
use App\Models\CustomerInstallation;
use App\Support\Money;

/**
 * Over kabel saat aktivasi (ADHOC-334, docs/plan/billing/rancangan-over-kabel-aktivasi.md).
 *
 * SATU sumber rumus, dipakai halaman Verifikasi Admin (prefill + ringkasan),
 * `CustomerVerificationController::finalVerify()` (deskripsi baris tagihan),
 * dan tab BD (lewat snapshot). JS di form tidak menghitung ulang tarif —
 * kalau rumus ditulis dua kali, angka di layar dan di tagihan suatu hari
 * pasti beda.
 *
 * Patokan over = JATAH GRATIS di pengaturan, bukan estimasi survey. Estimasi
 * survey cuma perkiraan surveyor dan bukan acuan tagihan (penegasan user
 * 2026-11-28).
 *
 * Meter terpakai = `customer_installations.roll_meters_used` (potong roll)
 * SAJA — kabel melintang jalan sengaja tidak ikut (keputusan user K3).
 */
class CableOverageService
{
    /**
     * @return array{configured: bool, used_meters: ?float, free_meters: ?float, price_per_meter: ?float, over_meters: int, amount: float}
     */
    public function forInstallation(?CustomerInstallation $installation, ?CableOverageRate $rate = null): array
    {
        $rate ??= CableOverageRate::current();
        $usedMeters = $installation?->roll_meters_used !== null ? (float) $installation->roll_meters_used : null;

        $result = [
            'configured' => $rate !== null,
            'used_meters' => $usedMeters,
            'free_meters' => $rate ? (float) $rate->free_meters : null,
            'price_per_meter' => $rate ? (float) $rate->price_per_meter : null,
            'over_meters' => 0,
            'amount' => 0.0,
        ];

        if ($rate === null || $usedMeters === null) {
            return $result;
        }

        // Selisih dihitung dalam centimeter bulat, baru dibulatkan KE ATAS ke
        // meter utuh (keputusan user 2026-11-28: 35,5 m → 36 m). `ceil()`
        // langsung atas selisih float rawan: galat biner sekecil
        // 0,0000000001 di atas angka bulat sudah cukup menambah 1 meter
        // (= 1 × tarif) yang tidak pernah dipakai pelanggan.
        $overCentimeters = (int) round($usedMeters * 100) - (int) round((float) $rate->free_meters * 100);
        $overMeters = $overCentimeters > 0 ? intdiv($overCentimeters + 99, 100) : 0;

        $result['over_meters'] = $overMeters;
        $result['amount'] = Money::of($overMeters * (float) $rate->price_per_meter);

        return $result;
    }

    /**
     * Deskripsi baris tagihan `tambah_kabel` — dasar hitungan ikut tercetak
     * di tagihan/kwitansi supaya tetap terbaca walau tarif berubah kemudian.
     * `null` = pakai deskripsi bawaan ("Tambahan kabel saat pemasangan"):
     * tidak ada over terhitung, jadi nominal yang diisi admin murni manual.
     *
     * @param  array{configured: bool, used_meters: ?float, free_meters: ?float, price_per_meter: ?float, over_meters: int, amount: float}  $overage
     */
    public function description(array $overage, float $finalFee): ?string
    {
        if ($overage['over_meters'] <= 0) {
            return null;
        }

        $basis = '(terpakai '.$this->meters((float) $overage['used_meters']).', jatah '.$this->meters((float) $overage['free_meters']).')';

        if (Money::equals($finalFee, $overage['amount'])) {
            return "Over kabel {$overage['over_meters']} m × Rp ".number_format((float) $overage['price_per_meter'], 0, ',', '.')."/m {$basis}";
        }

        return "Over kabel {$overage['over_meters']} m {$basis} — nominal disesuaikan admin";
    }

    private function meters(float $meters): string
    {
        return rtrim(rtrim(number_format($meters, 2, ',', '.'), '0'), ',').' m';
    }
}
