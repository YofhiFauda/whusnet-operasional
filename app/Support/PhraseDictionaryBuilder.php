<?php

namespace App\Support;

/**
 * Kamus frasa untuk Saran Kata (rancangan-algoritma-bantu-gelombang-4.md §5).
 * Kelas murni: menerima dokumen, mengembalikan daftar frasa 2–4 kata.
 *
 * ATURAN PRIVASI — inti fitur ini, jangan dilonggarkan (§5.4):
 *  1. Frasa TIDAK PERNAH mengandung angka. Kata yang memuat angka (HP, SN,
 *     nomor rumah, nominal) memutus rangkaian kata — frasa tidak "melompati"
 *     angka, jadi "hubungi 0812 pak budi" tidak bisa jadi "hubungi pak budi".
 *  2. Frasa hanya lolos kalau muncul di ≥ MIN_DOCUMENTS dokumen berbeda DAN
 *     ditulis ≥ MIN_AUTHORS user berbeda (gaya k-anonymity). Nama pelanggan,
 *     alamat, atau cerita satu kasus tidak pernah memenuhi dua syarat ini.
 *  3. Tanda baca kalimat (. , ; : ! ? baris baru) juga memutus rangkaian —
 *     frasa tidak menyeberang dari satu kalimat ke kalimat lain.
 *
 * Kamus ini data turunan: boleh dihapus dan dibangun ulang kapan saja.
 */
class PhraseDictionaryBuilder
{
    public const MIN_DOCUMENTS = 10;

    public const MIN_AUTHORS = 3;

    public const MIN_WORDS = 2;

    public const MAX_WORDS = 4;

    /** Batas ukuran kamus yang dikirim ke browser (±puluhan KB). */
    public const MAX_PHRASES = 2000;

    /**
     * @param  iterable<array{text: string|null, author: int|string|null}>  $documents
     * @return array<int, array{0: string, 1: int}> [frasa, jumlah dokumen], urut jumlah menurun
     */
    public function build(iterable $documents): array
    {
        $documentCount = [];
        $authors = [];

        foreach ($documents as $document) {
            $author = $document['author'] ?? null;

            foreach ($this->phrasesOf($document['text'] ?? null) as $phrase) {
                $documentCount[$phrase] = ($documentCount[$phrase] ?? 0) + 1;
                if ($author !== null) {
                    $authors[$phrase][(string) $author] = true;
                }
            }
        }

        $phrases = [];
        foreach ($documentCount as $phrase => $count) {
            if ($count >= self::MIN_DOCUMENTS && count($authors[$phrase] ?? []) >= self::MIN_AUTHORS) {
                $phrases[] = [(string) $phrase, $count];
            }
        }

        usort($phrases, fn (array $a, array $b) => [$b[1], $a[0]] <=> [$a[1], $b[0]]);

        return array_slice($phrases, 0, self::MAX_PHRASES);
    }

    /**
     * Frasa unik (per dokumen) dari satu teks.
     *
     * @return array<int, string>
     */
    public function phrasesOf(?string $text): array
    {
        $phrases = [];

        foreach ($this->runs($text) as $words) {
            $total = count($words);
            for ($start = 0; $start < $total; $start++) {
                for ($length = self::MIN_WORDS; $length <= self::MAX_WORDS && $start + $length <= $total; $length++) {
                    $phrases[implode(' ', array_slice($words, $start, $length))] = true;
                }
            }
        }

        return array_keys($phrases);
    }

    /**
     * Rangkaian kata huruf murni, dipotong di tanda baca kalimat dan di kata
     * yang memuat angka/simbol.
     *
     * @return array<int, array<int, string>>
     */
    private function runs(?string $text): array
    {
        $runs = [];

        foreach (preg_split('/[.,;:!?\n\r()\/]+/u', mb_strtolower((string) $text)) ?: [] as $sentence) {
            $current = [];
            foreach (preg_split('/\s+/u', trim($sentence)) ?: [] as $word) {
                $word = trim($word, "\"'`-");
                if ($word !== '' && preg_match('/^[a-z]+(-[a-z]+)?$/', $word)) {
                    $current[] = $word;

                    continue;
                }
                if (count($current) >= self::MIN_WORDS) {
                    $runs[] = $current;
                }
                $current = [];
            }
            if (count($current) >= self::MIN_WORDS) {
                $runs[] = $current;
            }
        }

        return $runs;
    }
}
