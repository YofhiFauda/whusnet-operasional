<?php

namespace App\Http\Requests;

use App\Services\Receipts\ReceiptLayoutService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi Pengaturan Kwitansi (ADHOC-335) — dipakai simpan DAN pratinjau,
 * supaya yang terlihat di pratinjau tidak pernah lolos lebih longgar dari
 * yang boleh disimpan.
 *
 * Otorisasi lewat middleware route (`receipt_settings.view` untuk pratinjau,
 * `.update` untuk simpan), bukan di sini.
 *
 * Poin Perhatian dikirim sebagai textarea satu poin per baris
 * (`layout.perhatian.items_text`) lalu dipecah di `layout()`.
 */
class UpdateReceiptSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $fontSize = ['required', 'integer', 'min:6', 'max:40'];
        $label = ['nullable', 'string', 'max:60'];
        $flag = ['required', 'boolean'];

        $rules = [
            'layout' => ['required', 'array'],
            'layout.font_family' => ['required', Rule::in(array_keys(ReceiptLayoutService::FONT_FAMILIES))],

            'layout.paper.width' => ['required', 'numeric', 'gt:0'],
            'layout.paper.height' => ['required', 'numeric', 'gt:0'],
            'layout.paper.unit' => ['required', Rule::in(ReceiptLayoutService::PAPER_UNITS)],
            'layout.paper.padding_mm' => ['required', 'integer', 'min:0', 'max:30'],

            'layout.block_order' => ['required', 'array', 'size:'.count(ReceiptLayoutService::BLOCKS)],
            'layout.block_order.*' => ['required', 'distinct', Rule::in(ReceiptLayoutService::BLOCKS)],

            'layout.kop.visible' => $flag,
            'layout.kop.text' => ['required_if_accepted:layout.kop.visible', 'nullable', 'string', 'max:150'],
            'layout.kop.font_size' => $fontSize,

            'layout.alamat.visible' => $flag,
            'layout.alamat.text' => ['required_if_accepted:layout.alamat.visible', 'nullable', 'string', 'max:500'],
            'layout.alamat.font_size' => $fontSize,

            'layout.pelanggan.visible' => $flag,
            'layout.pelanggan.show_cid' => $flag,
            'layout.pelanggan.show_nama' => $flag,
            'layout.pelanggan.show_alamat' => $flag,
            'layout.pelanggan.nama_font_size' => $fontSize,
            'layout.pelanggan.font_size' => $fontSize,
            'layout.pelanggan.show_tanggal' => $flag,
            'layout.pelanggan.label_tanggal' => $label,
            'layout.pelanggan.show_jatuh_tempo' => $flag,
            'layout.pelanggan.label_jatuh_tempo' => $label,
            'layout.pelanggan.tanggal_font_size' => $fontSize,

            'layout.tabel.font_size' => $fontSize,
            'layout.tabel.total_font_size' => $fontSize,
            'layout.tabel.summary.sub_total.visible' => $flag,
            'layout.tabel.summary.sub_total.label' => $label,
            'layout.tabel.summary.dp.visible' => $flag,
            'layout.tabel.summary.dp.label' => $label,
            'layout.tabel.summary.lebih_bayar.label' => ['required', 'string', 'max:60'],
            'layout.tabel.summary.titip_saldo.label' => ['required', 'string', 'max:60'],
            'layout.tabel.summary.total.label' => ['required', 'string', 'max:60'],

            'layout.terima_kasih.visible' => $flag,
            'layout.terima_kasih.text' => ['required_if_accepted:layout.terima_kasih.visible', 'nullable', 'string', 'max:150'],
            'layout.terima_kasih.font_size' => $fontSize,
            'layout.terima_kasih.align' => ['required', Rule::in(['left', 'center', 'right'])],

            'layout.perhatian.visible' => $flag,
            'layout.perhatian.title' => ['nullable', 'string', 'max:60'],
            'layout.perhatian.items_text' => ['required_if_accepted:layout.perhatian.visible', 'nullable', 'string', 'max:2000'],
            'layout.perhatian.font_size' => $fontSize,
        ];

        foreach (ReceiptLayoutService::COLUMNS as $column) {
            $rules["layout.tabel.columns.{$column}.label"] = ['required', 'string', 'max:40'];
            // Kolom wajib (Keterangan, Total) tidak punya checkbox — service
            // memaksanya tampil apa pun yang dikirim.
            if (! in_array($column, ReceiptLayoutService::REQUIRED_COLUMNS, true)) {
                $rules["layout.tabel.columns.{$column}.visible"] = $flag;
            }
        }

        return $rules;
    }

    /**
     * Ukuran kertas dicek dalam inci setelah konversi satuan, supaya batas
     * yang sama berlaku untuk input inci maupun mm. Poin perhatian dibatasi
     * 10 baris — kertas NCR setengah lembar tak muat lebih.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $paper = $this->input('layout.paper', []);
                $unit = in_array($paper['unit'] ?? null, ReceiptLayoutService::PAPER_UNITS, true) ? $paper['unit'] : 'in';
                $min = ReceiptLayoutService::PAPER_MIN_IN;
                $max = ReceiptLayoutService::PAPER_MAX_IN;
                $range = $unit === 'mm'
                    ? round($min * 25.4).'–'.round($max * 25.4).' mm'
                    : "{$min}–{$max} inci";

                foreach (['width' => 'Lebar', 'height' => 'Tinggi'] as $side => $name) {
                    $value = $paper[$side] ?? null;
                    if (! is_numeric($value)) {
                        continue;
                    }
                    $inches = ReceiptLayoutService::toInches((float) $value, $unit);
                    if ($inches < $min || $inches > $max) {
                        $validator->errors()->add("layout.paper.{$side}", "{$name} kertas harus di antara {$range}.");
                    }
                }

                if (count($this->perhatianItems()) > 10) {
                    $validator->errors()->add('layout.perhatian.items_text', 'Poin perhatian maksimal 10 baris.');
                }
            },
        ];
    }

    /**
     * Layout siap disimpan — textarea perhatian dipecah per baris.
     *
     * @return array<string, mixed>
     */
    public function layout(): array
    {
        $layout = $this->validated('layout');
        $layout['perhatian']['items'] = $this->perhatianItems();
        unset($layout['perhatian']['items_text']);

        return $layout;
    }

    /**
     * @return list<string>
     */
    private function perhatianItems(): array
    {
        $lines = preg_split('/\R/u', (string) $this->input('layout.perhatian.items_text', '')) ?: [];

        return array_values(array_filter(array_map('trim', $lines), fn (string $line) => $line !== ''));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'layout.paper.width' => 'lebar kertas',
            'layout.paper.height' => 'tinggi kertas',
            'layout.paper.padding_mm' => 'margin kertas',
            'layout.kop.text' => 'teks kop',
            'layout.alamat.text' => 'alamat',
            'layout.terima_kasih.text' => 'teks terima kasih',
            'layout.perhatian.items_text' => 'poin perhatian',
            'layout.*.font_size' => 'ukuran huruf',
        ];
    }
}
