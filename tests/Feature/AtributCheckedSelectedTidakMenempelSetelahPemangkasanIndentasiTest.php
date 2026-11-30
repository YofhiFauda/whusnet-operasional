<?php

namespace Tests\Feature;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Bug produksi 2026-11-30: Role Matrix tampil kosong semua (0 dari 263
 * checkbox tercentang) lalu Simpan menghapus seluruh izin role.
 *
 * Akar: BladeIndentationStripper membuang indentasi baris atribut. Direktif
 * seperti `@checked(...)` dikompilasi jadi `<?php ... ?>`, dan PHP SELALU
 * menelan satu newline tepat setelah `?>`. Dulu spasi indentasi baris
 * berikutnya jadi pemisah; setelah dipangkas, output menjadi
 * `checkeddata-feature-id="8"` — browser membacanya sebagai SATU atribut aneh,
 * bukan `checked`. Sama untuk @selected/@disabled/@if…@endif di dalam tag:
 * form edit tampil tanpa pilihan tersimpan lalu menimpanya saat disimpan.
 *
 * Test ini merender lewat Blade sungguhan (precompiler aktif) dan mem-parse
 * hasilnya dengan parser HTML — persis cara browser membaca atribut, bukan
 * mencocokkan teks.
 */
class AtributCheckedSelectedTidakMenempelSetelahPemangkasanIndentasiTest extends TestCase
{
    private function elemen(string $html, string $xpath): DOMElement
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<!doctype html><html><body>'.$html.'</body></html>');
        libxml_clear_errors();
        $node = (new DOMXPath($dom))->query($xpath)->item(0);
        $this->assertInstanceOf(DOMElement::class, $node, "Elemen {$xpath} tidak ditemukan di:\n{$html}");

        return $node;
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function polaTemplate(): array
    {
        return [
            '@checked lalu atribut' => [
                "<form>\n    <input type=\"checkbox\"\n           name=\"p[]\"\n           @checked(true)\n           data-id=\"8\">\n</form>",
                '//input',
                'checked',
            ],
            '@selected lalu atribut' => [
                "<select>\n    <option value=\"a\">A</option>\n    <option value=\"b\"\n            @selected(true)\n            data-x=\"1\">B</option>\n</select>",
                '//option[@value="b"]',
                'selected',
            ],
            '@disabled lalu atribut' => [
                "<div>\n    <button type=\"button\"\n            @disabled(true)\n            class=\"btn\">X</button>\n</div>",
                '//button',
                'disabled',
            ],
            '@if…@endif di dalam tag lalu atribut' => [
                "<div>\n    <input type=\"radio\"\n           @if(true) checked @endif\n           data-id=\"8\">\n</div>",
                '//input',
                'checked',
            ],
        ];
    }

    #[Test]
    #[DataProvider('polaTemplate')]
    public function atribut_boolean_tetap_terbaca_browser_dan_atribut_berikutnya_utuh(string $template, string $xpath, string $atribut): void
    {
        $html = Blade::render($template);
        $el = $this->elemen($html, $xpath);

        $this->assertTrue($el->hasAttribute($atribut), "Atribut `{$atribut}` hilang/menempel. HTML:\n{$html}");

        foreach (['data-id', 'data-x', 'class'] as $berikutnya) {
            if (str_contains($template, $berikutnya.'=')) {
                $this->assertTrue($el->hasAttribute($berikutnya), "Atribut `{$berikutnya}` rusak (menempel ke sebelumnya). HTML:\n{$html}");
            }
        }
    }
}
