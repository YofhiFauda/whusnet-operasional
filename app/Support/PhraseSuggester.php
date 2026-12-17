<?php

namespace App\Support;

/**
 * Kembaran PHP dari `phraseSuggest().compute()` di
 * `resources/views/components/phrase-suggest.blade.php`. Dipakai HANYA oleh
 * alat ukur `algoritma-bantu:evaluasi` untuk mensimulasikan orang mengetik,
 * supaya kualitas saran bisa dinilai di data production tanpa browser.
 *
 * WAJIB sama perilakunya dengan versi JS — kalau salah satu diubah, ubah
 * keduanya (penjaga: PhraseSuggesterTest memakai kasus yang sama dengan uji
 * logika JS).
 */
class PhraseSuggester
{
    /** @var array<string, array<int, array{words: array<int, string>, count: int}>> frasa per kata pertama */
    private array $byFirstWord = [];

    /**
     * @param  array<int, array{0: string, 1: int}>  $phrases  keluaran PhraseDictionaryBuilder
     */
    public function __construct(array $phrases)
    {
        foreach ($phrases as $p) {
            $words = explode(' ', $p[0]);
            $this->byFirstWord[$words[0]][] = ['words' => $words, 'count' => (int) $p[1]];
        }
    }

    public function suggest(string $value): string
    {
        if ($this->byFirstWord === []) {
            return '';
        }

        $segments = preg_split('/[.,;:!?\n\r()\/]/', mb_strtolower(mb_substr($value, -120)));
        $segment = (string) end($segments);
        $words = array_values(array_filter(preg_split('/\s+/', trim($segment)) ?: [], fn ($w) => $w !== ''));
        $partial = preg_match('/\s$/', $segment) ? '' : (string) (array_pop($words) ?? '');

        if ($partial !== '' && ! preg_match('/^[a-z-]+$/', $partial)) {
            return '';
        }

        for ($k = min(3, count($words)); $k >= 1; $k--) {
            $context = array_slice($words, count($words) - $k);
            // Kata berangka/simbol di konteks panjang → coba konteks lebih pendek
            // (yang tidak memuat kata itu), bukan berhenti total.
            foreach ($context as $word) {
                if (! preg_match('/^[a-z]+(-[a-z]+)?$/', $word)) {
                    continue 2;
                }
            }

            $best = null;
            foreach ($this->byFirstWord[$context[0]] ?? [] as $phrase) {
                if (count($phrase['words']) <= $k || ! str_starts_with($phrase['words'][$k], $partial)) {
                    continue;
                }
                if (array_slice($phrase['words'], 0, $k) !== $context) {
                    continue;
                }
                if ($best === null || $phrase['count'] > $best['count']
                    || ($phrase['count'] === $best['count'] && count($phrase['words']) > count($best['words']))) {
                    $best = $phrase;
                }
            }

            if ($best !== null) {
                $rest = substr(implode(' ', array_slice($best['words'], $k)), strlen($partial));
                if (trim($rest) !== '') {
                    return $rest;
                }
            }
        }

        return '';
    }
}
