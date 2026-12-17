<?php

namespace Tests\Unit;

use App\Support\PhraseSuggester;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Kasus SAMA dengan uji logika JS `phraseSuggest().compute()` — kalau salah
 * satu berubah perilaku, test ini (atau uji JS-nya) harus ikut diperbarui.
 */
class PhraseSuggesterTest extends TestCase
{
    private const DICTIONARY = [
        ['lampu los merah', 30], ['lampu los', 30], ['internet mati total', 12], ['internet mati', 40],
        ['ganti adaptor ont', 15], ['ganti patchcord', 20], ['adaptor ont rusak', 10],
    ];

    public static function cases(): array
    {
        return [
            'lanjut kata setengah jadi' => ['Internet mati, lampu los mer', 'ah'],
            'seri jumlah → frasa lebih panjang' => ['lampu ', 'los merah'],
            'jumlah terbanyak menang' => ['internet ', 'mati'],
            'konteks dua kata' => ['internet mati ', 'total'],
            'awal kata kedua' => ['ganti ad', 'aptor ont'],
            'kata berangka tepat sebelum → diam' => ['ganti 12 ad', ''],
            'tanpa kata utuh → diam' => ['int', ''],
            'frasa sudah lengkap → diam' => ['lampu los merah', ''],
            'kata berangka di konteks jauh → pakai konteks pendek' => ['ganti 12v adaptor ', 'ont rusak'],
        ];
    }

    #[Test]
    #[DataProvider('cases')]
    public function saran_sama_dengan_versi_browser(string $typed, string $expected): void
    {
        $this->assertSame($expected, (new PhraseSuggester(self::DICTIONARY))->suggest($typed));
    }

    #[Test]
    public function kamus_kosong_tidak_memberi_saran(): void
    {
        $this->assertSame('', (new PhraseSuggester([]))->suggest('lampu '));
    }
}
