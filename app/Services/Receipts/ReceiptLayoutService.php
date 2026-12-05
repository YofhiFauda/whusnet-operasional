<?php

namespace App\Services\Receipts;

use App\Models\ReceiptSetting;
use App\Models\User;

/**
 * Tata letak kwitansi yang bisa diedit lewat UI (ADHOC-335).
 *
 * Satu-satunya pintu baca/tulis pengaturan kwitansi. `ReceiptPresenter`
 * tetap memegang ISI (nama, nominal, tanggal — tidak bisa diedit); kelas ini
 * memegang BENTUK: teks tetap (kop, alamat, catatan), label, tampil/sembunyi,
 * urutan blok, ukuran huruf, dan ukuran kertas.
 *
 * Kenapa tidak menyimpan HTML/Blade bebas: Blade dari DB = eksekusi kode,
 * HTML bebas = celah XSS di Portal pelanggan. Semua teks di sini di-escape
 * saat dirender; angka divalidasi dalam batas aman.
 *
 * `current()` SELALU mengembalikan struktur lengkap: isi tersimpan
 * ditumpuk ke atas `defaults()`. Kunci baru yang ditambah belakangan
 * otomatis punya nilai, dan baris lama yang tidak lengkap tidak membuat
 * kwitansi tercetak kosong.
 *
 * Didaftarkan singleton (AppServiceProvider) dan menyimpan hasil baca di
 * memori — cetak borongan kolektor merender partial puluhan kali.
 * `ReceiptSetting::booted()` memanggil `forget()` tiap ada baris baru.
 *
 * @phpstan-type ReceiptLayout array<string, mixed>
 */
class ReceiptLayoutService
{
    /** Blok yang bisa diurutkan. Header pelanggan + tanggal = satu blok `pelanggan`. */
    public const BLOCKS = ['kop', 'alamat', 'pelanggan', 'tabel', 'terima_kasih', 'perhatian'];

    public const BLOCK_LABELS = [
        'kop' => 'Kop (Nama Perusahaan)',
        'alamat' => 'Alamat & Kontak',
        'pelanggan' => 'Data Pelanggan & Tanggal',
        'tabel' => 'Tabel Rincian Pembayaran',
        'terima_kasih' => 'Ucapan Terima Kasih',
        'perhatian' => 'Catatan Perhatian',
    ];

    /** Urutan kolom tabel tetap; yang bisa diubah cuma label & tampil/sembunyi. */
    public const COLUMNS = ['no', 'keterangan', 'paket', 'harga', 'total'];

    /** Kolom yang wajib tampil — tanpa keduanya kwitansi tak punya isi & nominal. */
    public const REQUIRED_COLUMNS = ['keterangan', 'total'];

    /**
     * Stack font aman untuk browser DAN dompdf (Portal). dompdf cuma punya
     * font inti Helvetica/Times/Courier — font lain diam-diam jatuh ke
     * default, jadi pilihan sengaja dibatasi ke tiga keluarga ini.
     */
    public const FONT_FAMILIES = [
        'sans' => 'Arial, Helvetica, sans-serif',
        'serif' => '"Times New Roman", Times, serif',
        'mono' => '"Courier New", Courier, monospace',
    ];

    public const FONT_LABELS = [
        'sans' => 'Sans-serif (Arial)',
        'serif' => 'Serif (Times New Roman)',
        'mono' => 'Monospace (Courier)',
    ];

    public const PAPER_UNITS = ['in', 'mm'];

    /** Batas kertas dalam inci (2in ≈ 51mm … 17in ≈ 432mm, A3 panjang). */
    public const PAPER_MIN_IN = 2.0;

    public const PAPER_MAX_IN = 17.0;

    /** @var ReceiptLayout|null */
    private ?array $cached = null;

    /**
     * Tampilan bawaan — SAMA PERSIS dengan template kwitansi sebelum
     * editable (ADHOC-94): kertas NCR 9,5×5,5 inci, kop WHUSNET, 4 poin
     * Perhatian. Mengubah nilai di sini mengubah kwitansi semua cabang yang
     * belum pernah menyimpan pengaturan.
     *
     * @return ReceiptLayout
     */
    public static function defaults(): array
    {
        return [
            'font_family' => 'sans',
            'paper' => [
                'width' => 9.5,
                'height' => 5.5,
                'unit' => 'in',
                'padding_mm' => 4,
            ],
            'block_order' => self::BLOCKS,
            'kop' => [
                'visible' => true,
                'text' => 'WHUSNET by CONNEXA DIGITAL NETWORK',
                'font_size' => 15,
            ],
            'alamat' => [
                'visible' => true,
                'text' => "Jl. Waseso Aji RT.01 RW.01 Doyong, Ngampel, Balong, Ponorogo 63461\nTlp. 081809130009",
                'font_size' => 12,
            ],
            'pelanggan' => [
                'visible' => true,
                'show_cid' => true,
                'show_nama' => true,
                'show_alamat' => true,
                'nama_font_size' => 16,
                'font_size' => 12,
                'show_tanggal' => true,
                'label_tanggal' => 'Tanggal :',
                'show_jatuh_tempo' => true,
                'label_jatuh_tempo' => 'Tgl. Jatuh tempo :',
                'tanggal_font_size' => 11,
            ],
            'tabel' => [
                'font_size' => 12,
                'total_font_size' => 14,
                'columns' => [
                    'no' => ['visible' => true, 'label' => 'No'],
                    'keterangan' => ['visible' => true, 'label' => 'Keterangan'],
                    'paket' => ['visible' => true, 'label' => 'Paket'],
                    'harga' => ['visible' => true, 'label' => 'Harga'],
                    'total' => ['visible' => true, 'label' => 'Total'],
                ],
                'summary' => [
                    'sub_total' => ['visible' => true, 'label' => 'Sub Total'],
                    'dp' => ['visible' => true, 'label' => 'DP'],
                    // Lebih Bayar / Titip Saldo / Diskon / Total: label saja.
                    // Baris-baris ini muncul mengikuti data, tidak boleh
                    // disembunyikan — itu fakta keuangan di kertas yang
                    // diserahkan ke pelanggan (ADHOC-351, sama alasan dengan
                    // Lebih Bayar/Titip Saldo).
                    'lebih_bayar' => ['label' => 'Lebih Bayar'],
                    'titip_saldo' => ['label' => 'Titip Saldo'],
                    'diskon' => ['label' => 'Diskon'],
                    'total' => ['label' => 'Total'],
                ],
            ],
            'terima_kasih' => [
                'visible' => true,
                'text' => 'Terima kasih',
                'font_size' => 12,
                'align' => 'right',
            ],
            'perhatian' => [
                'visible' => true,
                'title' => 'Perhatian :',
                'items' => [
                    'Lakukan pembayaran sebelum jatuh tempo agar koneksi tetap aktif.',
                    'Konfirmasi Pembayaran Hub 0817585853',
                    'Layanan Teknisi Gangguan Hub 0818415131 (24jam).',
                    'Nilai tagihan sudah termasuk PPN 11%',
                ],
                'font_size' => 10,
            ],
        ];
    }

    /**
     * @return ReceiptLayout
     */
    public function current(): array
    {
        return $this->cached ??= $this->normalize(ReceiptSetting::current()?->layout ?? []);
    }

    public function forget(): void
    {
        $this->cached = null;
    }

    /**
     * Simpan = baris baru (insert-only). Input sudah divalidasi
     * `UpdateReceiptSettingRequest`; tetap dinormalisasi supaya yang
     * tersimpan selalu struktur lengkap.
     *
     * @param  array<string, mixed>  $layout
     */
    public function save(array $layout, User $user): ReceiptSetting
    {
        return ReceiptSetting::create([
            'layout' => $this->normalize($layout),
            'created_by' => $user->id,
        ]);
    }

    /** "Kembalikan ke bawaan" — baris baru berisi default, riwayat tetap utuh. */
    public function reset(User $user): ReceiptSetting
    {
        return $this->save(self::defaults(), $user);
    }

    /**
     * Tumpuk input ke atas default, lalu rapikan kunci yang punya aturan
     * khusus (daftar, boolean, kolom wajib).
     *
     * @param  array<string, mixed>  $input
     * @return ReceiptLayout
     */
    public function normalize(array $input): array
    {
        $defaults = self::defaults();

        // Daftar (urutan blok & poin perhatian) diganti utuh, bukan
        // ditumpuk per indeks — array_replace_recursive akan menyisakan poin
        // lama kalau daftar baru lebih pendek.
        $order = $input['block_order'] ?? null;
        $items = $input['perhatian']['items'] ?? null;
        unset($input['block_order'], $input['perhatian']['items']);

        $layout = array_replace_recursive($defaults, $this->onlyKnownKeys($input, $defaults));

        $layout['block_order'] = $this->normalizeOrder(is_array($order) ? $order : $defaults['block_order']);
        $layout['perhatian']['items'] = is_array($items)
            ? array_values(array_filter(array_map(fn ($item) => trim((string) $item), $items), fn ($item) => $item !== ''))
            : $defaults['perhatian']['items'];

        if (! array_key_exists($layout['font_family'], self::FONT_FAMILIES)) {
            $layout['font_family'] = $defaults['font_family'];
        }
        if (! in_array($layout['paper']['unit'], self::PAPER_UNITS, true)) {
            $layout['paper']['unit'] = $defaults['paper']['unit'];
        }
        if (! in_array($layout['terima_kasih']['align'], ['left', 'center', 'right'], true)) {
            $layout['terima_kasih']['align'] = $defaults['terima_kasih']['align'];
        }

        foreach (self::REQUIRED_COLUMNS as $column) {
            $layout['tabel']['columns'][$column]['visible'] = true;
        }

        return $this->castTypes($layout, $defaults);
    }

    /**
     * Kunci yang tak dikenal dibuang — kolom JSON tidak boleh jadi tempat
     * sampah input bebas dari request.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function onlyKnownKeys(array $input, array $defaults): array
    {
        $result = [];
        foreach ($input as $key => $value) {
            if (! array_key_exists($key, $defaults)) {
                continue;
            }
            if (is_array($defaults[$key]) && ! array_is_list($defaults[$key])) {
                if (is_array($value)) {
                    $result[$key] = $this->onlyKnownKeys($value, $defaults[$key]);
                }

                continue;
            }
            if (is_array($value)) {
                continue;
            }
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * Input form datang sebagai string: checkbox "0"/"1", angka "15".
     * Disimpan bertipe sejati (bool/int/float/string mengikuti default)
     * supaya `@if` di view tidak tertipu string "0" dan angka yang dicetak
     * ke CSS tidak pernah berupa teks bebas.
     *
     * @param  array<string, mixed>  $layout
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function castTypes(array $layout, array $defaults): array
    {
        foreach ($defaults as $key => $default) {
            // array_key_exists, bukan `??`: label yang SENGAJA dikosongkan
            // (null dari ConvertEmptyStringsToNull) harus tetap kosong, bukan
            // diam-diam kembali ke teks bawaan.
            $value = array_key_exists($key, $layout) ? $layout[$key] : $default;
            $layout[$key] = match (true) {
                is_bool($default) => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                is_int($default) => is_numeric($value) ? (int) round((float) $value) : $default,
                is_float($default) => is_numeric($value) ? round((float) $value, 2) : $default,
                is_string($default) => $value === null ? '' : (is_scalar($value) ? (string) $value : $default),
                is_array($default) && ! array_is_list($default) && is_array($value) => $this->castTypes($value, $default),
                default => $value,
            };
        }

        return $layout;
    }

    /**
     * Urutan blok: hanya blok dikenal, tanpa dobel, dan blok yang lupa
     * disebut ditempel di akhir — blok tidak pernah hilang karena urutan.
     *
     * @param  array<int, mixed>  $order
     * @return list<string>
     */
    private function normalizeOrder(array $order): array
    {
        $clean = array_values(array_unique(array_filter(
            array_map('strval', $order),
            fn (string $block) => in_array($block, self::BLOCKS, true),
        )));

        return array_values(array_merge($clean, array_diff(self::BLOCKS, $clean)));
    }

    /**
     * Kolom tabel yang tampil, urut tetap.
     *
     * @param  ReceiptLayout  $layout
     * @return list<string>
     */
    public static function visibleColumns(array $layout): array
    {
        return array_values(array_filter(
            self::COLUMNS,
            fn (string $column) => (bool) $layout['tabel']['columns'][$column]['visible'],
        ));
    }

    public static function fontStack(array $layout): string
    {
        return self::FONT_FAMILIES[$layout['font_family']] ?? self::FONT_FAMILIES['sans'];
    }

    public static function toInches(float $value, string $unit): float
    {
        return $unit === 'mm' ? $value / 25.4 : $value;
    }
}
