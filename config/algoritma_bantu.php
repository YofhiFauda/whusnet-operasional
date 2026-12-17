<?php

/*
 * Ambang fitur algoritma bantu gelombang 4 (docs/plan/rancangan-algoritma-bantu-gelombang-4.md).
 *
 * Nilai bawaan = tebakan awal. Setel dari hasil `php artisan algoritma-bantu:evaluasi`
 * yang dijalankan di data production (read-only, hanya angka agregat) — jangan
 * ditebak ulang tanpa angka.
 *
 * Ambang PRIVASI Saran Kata (≥ 10 dokumen, ≥ 3 penulis, tanpa angka) SENGAJA
 * tidak ada di sini: itu aturan keras di `PhraseDictionaryBuilder`, bukan
 * kenop penyetelan kualitas.
 */
return [
    'similar_tickets' => [
        // Skor kemiripan minimum (0..1). Naik = lebih tepat tapi lebih sering kosong.
        'min_score' => (float) env('ALGO_SIMILAR_MIN_SCORE', 0.35),
        // Jendela kandidat tiket selesai, dalam hari.
        'window_days' => (int) env('ALGO_SIMILAR_WINDOW_DAYS', 60),
    ],

    'load_forecast' => [
        // Panjang riwayat pola per hari-dalam-minggu, dalam minggu.
        'weeks' => (int) env('ALGO_FORECAST_WEEKS', 8),
        // Pita rentang perkiraan (persentil bawah/atas per hari). Lebih lebar =
        // lebih sering kena tapi kurang informatif. Pilih dari backtest.
        'low_percentile' => (int) env('ALGO_FORECAST_LOW_PCT', 25),
        'high_percentile' => (int) env('ALGO_FORECAST_HIGH_PCT', 75),
    ],
];
