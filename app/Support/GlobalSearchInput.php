<?php

namespace App\Support;

/**
 * Mengenali BENTUK ketikan Global Search sebelum menyentuh database.
 *
 * Inilah penjaga performa terbesar Global Search (ADHOC-395, rancangan
 * docs/plan/rancangan-global-search.md §5): ketikan yang polanya dikenali
 * (nomor dokumen, MAC, HP) cuma dicarikan ke SATU tabel lewat index. Tanpa
 * kelas ini setiap ketikan menyapu tujuh tabel sekaligus — dan Global Search
 * dipicu per ketikan oleh semua role dari semua halaman.
 *
 * Urutan cek = dari yang paling spesifik. Nomor dokumen dicek lebih dulu supaya
 * `TASK-20261214-000001` (berdigit, tanpa spasi) tidak jatuh ke aturan generik
 * "kode".
 */
final class GlobalSearchInput
{
    public const KIND_TICKET = 'ticket';

    public const KIND_FOP_TASK = 'fop_task';

    public const KIND_TASK = 'task';

    public const KIND_PAYMENT = 'payment';

    public const KIND_INVOICE = 'invoice';

    public const KIND_PHONE = 'phone';

    public const KIND_MAC = 'mac';

    public const KIND_CODE = 'code';

    public const KIND_NAME = 'name';

    /** Batasan §4 no. 1 — di bawah ini tidak ada query sama sekali. */
    public const MIN_LENGTH = 3;

    /** Ketikan lebih panjang dari ini dipotong; tidak ada identitas sepanjang ini. */
    public const MAX_LENGTH = 64;

    /**
     * Prefix invoice dari NumberSequenceService::invoiceNumber() (`ACT`/`TAG`/
     * `MTN`/`OTH`/`REL`). Tambah prefix baru di sana ⇒ tambahkan juga di sini,
     * kalau tidak nomornya jatuh ke aturan "kode" dan tetap ketemu, tapi lewat
     * grup Pelanggan + Perangkat yang tidak relevan.
     */
    private const INVOICE_PREFIXES = ['ACT', 'TAG', 'MTN', 'OTH', 'REL'];

    private function __construct(
        public readonly string $kind,
        public readonly string $term,
        public readonly ?string $phoneCore = null,
    ) {}

    /**
     * Null = ketikan terlalu pendek / kosong setelah dibersihkan ⇒ jangan query.
     */
    public static function parse(string $raw): ?self
    {
        // `%` dibuang (wildcard SQL: `%%%` cocok dengan semua baris). `_` SENGAJA
        // dipertahankan — PPPoE username sering memakainya (`budi_rt02`); sebagai
        // wildcard satu karakter ia cuma bisa menambah sedikit kecocokan, yang
        // tetap dipotong limit 5 per grup.
        $term = trim(str_replace(['%', '\\'], '', mb_substr($raw, 0, self::MAX_LENGTH)));

        if (mb_strlen($term) < self::MIN_LENGTH) {
            return null;
        }

        $upper = mb_strtoupper($term);

        $documentKind = match (true) {
            str_starts_with($upper, 'TKT-') => self::KIND_TICKET,
            str_starts_with($upper, 'TFOP-') => self::KIND_FOP_TASK,
            str_starts_with($upper, 'TASK-') => self::KIND_TASK,
            str_starts_with($upper, 'PAY-') => self::KIND_PAYMENT,
            (bool) preg_match('/^('.implode('|', self::INVOICE_PREFIXES).')-\d/', $upper) => self::KIND_INVOICE,
            default => null,
        };

        if ($documentKind !== null) {
            return new self($documentKind, $upper);
        }

        // MAC (lengkap atau potongan depan): `AA:BB:CC`, `aa-bb-cc-dd-ee-ff`.
        if (preg_match('/^[0-9A-F]{2}([:-][0-9A-F]{2})+[:-]?$/i', $term)) {
            return new self(self::KIND_MAC, $upper);
        }

        $phoneCore = PhoneSearch::core($term);
        if ($phoneCore !== null) {
            return new self(self::KIND_PHONE, $term, $phoneCore);
        }

        if (preg_match('/\d/', $term) && ! preg_match('/\s/', $term)) {
            return new self(self::KIND_CODE, $term);
        }

        return new self(self::KIND_NAME, $term);
    }

    /**
     * Kata-kata nama (AND, urutan bebas) — pola yang sama dengan List Pelanggan
     * (`RendersCustomerList`): kata < 2 huruf dibuang, maksimal 4 kata.
     *
     * @return list<string>
     */
    public function nameWords(): array
    {
        $words = array_values(array_filter(
            preg_split('/\s+/', str_replace('_', '', $this->term)) ?: [],
            fn (string $word): bool => mb_strlen($word) >= 2,
        ));

        return array_slice($words, 0, 4);
    }
}
