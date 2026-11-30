<?php

namespace Tests\Unit;

use App\Models\InternetPackage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Label paket tampil dobel "Net150 Khusus - Net150 Khusus" (screenshot user
 * 2026-11-28) karena view merakit `package_code . ' - ' . name` sendiri-sendiri.
 * Satu sumber: `InternetPackage::display_label`.
 */
class InternetPackageDisplayLabelTest extends TestCase
{
    /**
     * @return array<string, array{0: ?string, 1: string, 2: string}>
     */
    public static function labelProvider(): array
    {
        return [
            'kode sama dengan nama' => ['Net150 Khusus', 'Net150 Khusus', 'Net150 Khusus'],
            'kode sama beda huruf besar & spasi' => [' net150 khusus ', 'Net150 Khusus', 'Net150 Khusus'],
            'kode kosong' => ['', 'Net150', 'Net150'],
            'kode null' => [null, 'Net150', 'Net150'],
            'kode beda dari nama' => ['PK000030', 'Net138', 'PK000030 - Net138'],
        ];
    }

    #[Test]
    #[DataProvider('labelProvider')]
    public function label_paket_tidak_dobel_kalau_kode_sama_dengan_nama(?string $code, string $name, string $expected): void
    {
        $package = new InternetPackage;
        $package->package_code = $code;
        $package->name = $name;

        $this->assertSame($expected, $package->display_label);
    }
}
