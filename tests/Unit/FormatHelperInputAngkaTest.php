<?php

namespace Tests\Unit;

use App\Helpers\FormatHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Nilai awal `<input type="number">` dari kolom decimal: "1000.00" tampil
 * "1000,00" di browser berlocale Indonesia (laporan user 2026-12-01, Master
 * Barang "Panjang per Roll"). Nol ekor dibuang, presisi asli dipertahankan.
 */
class FormatHelperInputAngkaTest extends TestCase
{
    public static function nilai(): array
    {
        return [
            'decimal bulat' => ['1000.00', '1000'],
            'satu desimal berarti' => ['12.50', '12.5'],
            'dua desimal berarti' => ['0.75', '0.75'],
            'nol' => ['0.00', '0'],
            'negatif redaman' => ['-19.50', '-19.5'],
            'negatif nol' => ['-0.00', '0'],
            'integer tanpa titik tidak disentuh' => ['100', '100'],
            'int php' => [50, '50'],
            'koordinat presisi 7 digit' => ['-7.8712345', '-7.8712345'],
            'null' => [null, ''],
            'kosong' => ['', ''],
        ];
    }

    #[Test]
    #[DataProvider('nilai')]
    public function nol_ekor_dibuang_tanpa_mengubah_nilai(mixed $masuk, string $keluar): void
    {
        $this->assertSame($keluar, FormatHelper::inputAngka($masuk));
    }
}
