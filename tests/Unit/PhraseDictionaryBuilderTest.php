<?php

namespace Tests\Unit;

use App\Support\PhraseDictionaryBuilder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PhraseDictionaryBuilderTest extends TestCase
{
    /**
     * @return array<int, array{text: string, author: int}>
     */
    private function docs(string $text, int $count, int $authors): array
    {
        $docs = [];
        for ($i = 0; $i < $count; $i++) {
            $docs[] = ['text' => $text, 'author' => $i % $authors];
        }

        return $docs;
    }

    private function phrases(array $docs): array
    {
        return array_column((new PhraseDictionaryBuilder)->build($docs), 0);
    }

    #[Test]
    public function frasa_umum_lolos_dengan_jumlah_dokumennya(): void
    {
        $result = (new PhraseDictionaryBuilder)->build($this->docs('lampu los merah', 12, 4));

        $this->assertContains(['lampu los merah', 12], $result);
        $this->assertContains(['lampu los', 12], $result);
    }

    #[Test]
    public function frasa_tidak_pernah_mengandung_angka_dan_tidak_melompati_angka(): void
    {
        $phrases = $this->phrases($this->docs('hubungi 081234567890 pak budi, ganti adaptor 12v', 20, 5));

        foreach ($phrases as $phrase) {
            $this->assertDoesNotMatchRegularExpression('/\d/', $phrase);
        }
        $this->assertNotContains('hubungi pak', $phrases);
        $this->assertNotContains('hubungi pak budi', $phrases);
        $this->assertContains('pak budi', $phrases); // lolos HANYA karena 20 dokumen/5 penulis di test ini
    }

    #[Test]
    public function kasus_tunggal_atau_penulis_sedikit_tidak_masuk_kamus(): void
    {
        // Muncul di 9 dokumen (< 10) — tidak lolos.
        $this->assertSame([], $this->phrases($this->docs('rumah ibu sulastri', 9, 9)));
        // 30 dokumen tapi cuma 2 penulis (< 3) — tidak lolos.
        $this->assertSame([], $this->phrases($this->docs('rumah ibu sulastri', 30, 2)));
    }

    #[Test]
    public function frasa_tidak_menyeberang_tanda_baca_dan_dihitung_sekali_per_dokumen(): void
    {
        $builder = new PhraseDictionaryBuilder;

        $phrases = $builder->phrasesOf('internet mati. lampu merah, lampu merah');

        $this->assertContains('internet mati', $phrases);
        $this->assertContains('lampu merah', $phrases);
        $this->assertNotContains('mati lampu', $phrases);
        $this->assertSame(count($phrases), count(array_unique($phrases)));
    }
}
