<?php

namespace App\Services\Receipts;

/**
 * Ukuran fisik lembar kwitansi — SATU sumber angka untuk dua tempat yang
 * dulu gampang menyimpang kalau ditulis manual dua kali (koreksi 2026-09-26):
 * `payments/receipt.blade.php` (`@page` CSS, jalur cetak fisik staf) dan
 * `PortalPaymentController::receiptPdf()` (`->setPaper()`, dompdf). PDF
 * Portal SENGAJA disamakan persis dengan lembar fisik staf.
 *
 * Sejak ADHOC-335 angkanya bukan konstanta lagi: diedit lewat Pengaturan
 * Kwitansi (`ReceiptLayoutService`). Bawaannya tetap kertas NCR 2-ply
 * continuous form 1/2 part **9,5 × 5,5 inci** (lebar × tinggi, landscape,
 * dikonfirmasi user 2026-09-22). Kelas ini cuma menerjemahkan pengaturan ke
 * satuan yang dibutuhkan tiap pemakai (CSS, point dompdf).
 */
final class ReceiptPaperSize
{
    public static function widthPt(): float
    {
        return self::inches('width') * 72;
    }

    public static function heightPt(): float
    {
        return self::inches('height') * 72;
    }

    /** Nilai `size:` untuk `@page`, mis. "9.5in 5.5in". */
    public static function cssSize(): string
    {
        $paper = self::paper();

        return self::number($paper['width']).$paper['unit'].' '.self::number($paper['height']).$paper['unit'];
    }

    /** Jarak isi ke tepi kertas, mis. "4mm 4mm". */
    public static function paddingCss(): string
    {
        $padding = self::number(self::paper()['padding_mm']).'mm';

        return $padding.' '.$padding;
    }

    /**
     * @return array{width: float, height: float, unit: string, padding_mm: int}
     */
    private static function paper(): array
    {
        return app(ReceiptLayoutService::class)->current()['paper'];
    }

    private static function inches(string $side): float
    {
        $paper = self::paper();

        return ReceiptLayoutService::toInches((float) $paper[$side], $paper['unit']);
    }

    /** 9.50 → "9.5", 10.0 → "10" — CSS tak perlu nol di belakang. */
    private static function number(float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
