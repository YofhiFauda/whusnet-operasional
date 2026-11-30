<?php

namespace Tests\Unit;

use App\Support\BladeIndentationStripper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pemangkas indentasi template Blade (audit Lighthouse 2026-11-24, ±186 KB
 * spasi di HTML List Pelanggan). Yang diuji terutama BATAS AMAN-nya: apa yang
 * tidak boleh disentuh.
 */
class BladeIndentationStripperTest extends TestCase
{
    public function test_indentasi_tag_direktif_echo_dan_atribut_dibuang_newline_dipertahankan(): void
    {
        $template = "<div>\n    <span>\n        {{ \$name }}\n    </span>\n    @if(\$x)\n        <b\n            class=\"a\"\n            x-cloak\n            :foo=\"bar\"\n        >ok</b>\n    @endif\n</div>";

        $this->assertSame(
            // Sisa SATU spasi per baris disengaja — lihat catatan di strip():
            // PHP menelan newline setelah tag penutup PHP; spasi ini pemisah atributnya.
            "<div>\n <span>\n {{ \$name }}\n </span>\n @if(\$x)\n <b\n class=\"a\"\n x-cloak\n :foo=\"bar\"\n >ok</b>\n @endif\n</div>",
            BladeIndentationStripper::strip($template)
        );
    }

    /** @return array<string, array{0: string}> */
    public static function blokTerlindung(): array
    {
        return [
            'pre' => ["<pre>\n    kode\n        menjorok\n</pre>"],
            'textarea' => ["<textarea name=\"n\">\n    isi awal\n</textarea>"],
            'script' => ["<script>\n    const t = `\n        baris menjorok\n    `;\n</script>"],
            'style' => ["<style>\n    .a { color: red; }\n</style>"],
            'verbatim' => ["@verbatim\n    {{ alpine }}\n@endverbatim"],
            'php block' => ["@php\n    \$x = <<<EOT\n        teks\n        EOT;\n@endphp"],
        ];
    }

    #[DataProvider('blokTerlindung')]
    public function test_blok_terlindung_tidak_disentuh(string $block): void
    {
        // Indentasi SEBELUM blok jadi satu spasi (aturan umum); ISI blok utuh.
        $this->assertSame("<div>\n ".$block."\n</div>", BladeIndentationStripper::strip("<div>\n    ".$block."\n</div>"));
    }

    public function test_baris_teks_bebas_tidak_disentuh(): void
    {
        // Isi atribut multi-baris (mis. teks pesan WhatsApp) — spasinya bisa
        // bermakna, jadi baris yang bukan tag/direktif/atribut dibiarkan.
        $template = "<a data-message=\"Halo Bapak\n    Tagihan bulan ini\n    Rp 150.000\">x</a>";

        $this->assertSame($template, BladeIndentationStripper::strip($template));
    }

    public function test_hasil_regex_gagal_memakai_template_asli(): void
    {
        $this->assertSame('', BladeIndentationStripper::strip(''));
        $this->assertSame("tanpa indentasi\n", BladeIndentationStripper::strip("tanpa indentasi\n"));
    }
}
