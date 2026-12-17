<?php

namespace Tests\Unit;

use App\Support\PhoneSearch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PhoneSearchTest extends TestCase
{
    /**
     * @return array<string, array{string, ?string}>
     */
    public static function cases(): array
    {
        return [
            'awalan 0' => ['081234567890', '81234567890'],
            'awalan 62' => ['6281234567890', '81234567890'],
            'awalan +62' => ['+6281234567890', '81234567890'],
            'tanpa awalan' => ['81234567890', '81234567890'],
            'spasi & strip' => ['+62 812-3456 7890', '81234567890'],
            'titik & kurung' => ['(0812) 3456.7890', '81234567890'],
            '62 di tengah bukan awalan' => ['0812620000', '812620000'],
            'terlalu pendek' => ['0812', null],
            'ada huruf' => ['Testing110 Bisnis', null],
            'kode pelanggan' => ['C1X4ARQ000631', null],
            'plus di tengah' => ['0812+345678', null],
            'kosong' => ['', null],
        ];
    }

    #[Test]
    #[DataProvider('cases')]
    public function inti_nomor_hp(string $term, ?string $expected): void
    {
        $this->assertSame($expected, PhoneSearch::core($term));
    }
}
