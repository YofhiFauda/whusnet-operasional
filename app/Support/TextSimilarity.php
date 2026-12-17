<?php

namespace App\Support;

/**
 * TF-IDF + cosine similarity untuk teks pendek bahasa Indonesia lapangan
 * (keluhan tiket). Dipakai panel Tiket Serupa
 * (rancangan-algoritma-bantu-gelombang-4.md §2.3). Kelas murni, tanpa query.
 *
 * Normalisasi sengaja sederhana dan bisa dibaca: huruf kecil, buang angka &
 * tanda baca, buang stopword pendek, samakan beberapa ejaan lapangan. Tanpa
 * stemming — "mati"/"mematikan" jarang muncul bersamaan di keluhan, dan
 * stemmer bahasa Indonesia butuh kamus besar (dependency baru).
 */
class TextSimilarity
{
    /** Kata yang tidak membedakan keluhan satu dengan lainnya. */
    private const STOPWORDS = [
        'yang', 'dan', 'di', 'ke', 'dari', 'ini', 'itu', 'ada', 'tidak', 'sudah', 'udah', 'belum',
        'pak', 'bu', 'mas', 'mbak', 'bapak', 'ibu', 'kak', 'dengan', 'untuk', 'pada', 'juga',
        'saya', 'kami', 'nya', 'karena', 'tapi', 'atau', 'jadi', 'sejak', 'mohon', 'tolong',
        'minta', 'masih', 'lagi', 'sama', 'bisa', 'akan', 'agar', 'supaya', 'dalam', 'oleh',
        'the', 'pelanggan', 'customer', 'rumah',
    ];

    /** Ejaan lapangan yang maknanya sama → satu bentuk. */
    private const SYNONYMS = [
        'lost' => 'los',
        'inet' => 'internet',
        'ont' => 'modem', 'onu' => 'modem', 'router' => 'modem',
        'lemot' => 'lambat', 'lelet' => 'lambat',
        'gk' => 'tidak', 'ga' => 'tidak', 'gak' => 'tidak', 'nggak' => 'tidak', 'tdk' => 'tidak',
        'off' => 'mati', 'down' => 'mati',
    ];
    // "wi-fi"/"wi fi" disatukan jadi "wifi" di tokens() SEBELUM tanda baca dibuang.

    /**
     * @return array<int, string>
     */
    public function tokens(?string $text): array
    {
        $text = mb_strtolower((string) $text);
        $text = str_replace(['wi-fi', 'wi fi'], 'wifi', $text);
        $text = preg_replace('/[^a-z\s]+/u', ' ', $text) ?? '';

        $tokens = [];
        foreach (preg_split('/\s+/', trim($text)) ?: [] as $word) {
            $word = self::SYNONYMS[$word] ?? $word;
            if (mb_strlen($word) < 2 || in_array($word, self::STOPWORDS, true)) {
                continue;
            }
            $tokens[] = $word;
        }

        return $tokens;
    }

    /**
     * Skor kemiripan dokumen `$query` terhadap tiap kandidat, 0..1.
     * IDF dihitung atas kandidat + query sendiri (korpus kecil, ≤ ±300 dokumen).
     *
     * @param  array<int|string, string|null>  $candidates  key bebas → teks
     * @return array<int|string, float> key yang sama → skor (urut menurun)
     */
    public function rank(?string $query, array $candidates): array
    {
        $queryTokens = $this->tokens($query);
        if ($queryTokens === [] || $candidates === []) {
            return [];
        }

        $docs = array_map(fn ($text) => $this->tokens($text), $candidates);
        $idf = $this->idf([...array_values($docs), $queryTokens]);
        $queryVector = $this->vector($queryTokens, $idf);

        $scores = [];
        foreach ($docs as $key => $tokens) {
            $scores[$key] = $this->cosine($queryVector, $this->vector($tokens, $idf));
        }

        arsort($scores);

        return $scores;
    }

    /**
     * @param  array<int, array<int, string>>  $documents
     * @return array<string, float>
     */
    private function idf(array $documents): array
    {
        $documentFrequency = [];
        foreach ($documents as $tokens) {
            foreach (array_unique($tokens) as $token) {
                $documentFrequency[$token] = ($documentFrequency[$token] ?? 0) + 1;
            }
        }

        $total = count($documents);

        // IDF terhaluskan (+1) supaya kata yang muncul di semua dokumen tidak
        // jadi bobot 0 persis, dan pembagi tidak pernah nol.
        return array_map(fn (int $df) => log(($total + 1) / ($df + 1)) + 1, $documentFrequency);
    }

    /**
     * @param  array<int, string>  $tokens
     * @param  array<string, float>  $idf
     * @return array<string, float>
     */
    private function vector(array $tokens, array $idf): array
    {
        $vector = [];
        foreach (array_count_values($tokens) as $token => $count) {
            $vector[$token] = $count * ($idf[$token] ?? 1.0);
        }

        return $vector;
    }

    /**
     * @param  array<string, float>  $a
     * @param  array<string, float>  $b
     */
    private function cosine(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.0;
        }

        $dot = 0.0;
        foreach ($a as $token => $weight) {
            $dot += $weight * ($b[$token] ?? 0.0);
        }

        $norm = sqrt(array_sum(array_map(fn ($w) => $w * $w, $a))) * sqrt(array_sum(array_map(fn ($w) => $w * $w, $b)));

        return $norm > 0 ? $dot / $norm : 0.0;
    }
}
