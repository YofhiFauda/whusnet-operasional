<?php

namespace Tests\Unit;

use App\Support\TextSimilarity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TextSimilarityTest extends TestCase
{
    #[Test]
    public function normalisasi_membuang_angka_stopword_dan_menyamakan_ejaan(): void
    {
        $tokens = (new TextSimilarity)->tokens('Pak, internet MATI sejak pagi, lampu LOST merah. Wi-Fi gak bisa 081234567890');

        $this->assertSame(['internet', 'mati', 'pagi', 'lampu', 'los', 'merah', 'wifi'], $tokens);
    }

    #[Test]
    public function keluhan_mirip_mendapat_skor_tertinggi_dan_yang_tak_berhubungan_nol(): void
    {
        $scores = (new TextSimilarity)->rank('internet mati lampu los merah', [
            'a' => 'lampu LOS merah sejak pagi, internet mati',
            'b' => 'minta ganti password wifi',
            'c' => 'tagihan bulan ini dobel',
        ]);

        $this->assertSame('a', array_key_first($scores));
        $this->assertGreaterThan(0.5, $scores['a']);
        $this->assertSame(0.0, $scores['c']);
    }

    #[Test]
    public function query_tanpa_kata_bermakna_tidak_menghasilkan_apa_pun(): void
    {
        $similarity = new TextSimilarity;

        $this->assertSame([], $similarity->rank('pak 0812 345', ['a' => 'internet mati']));
        $this->assertSame([], $similarity->rank('internet mati', []));
    }
}
