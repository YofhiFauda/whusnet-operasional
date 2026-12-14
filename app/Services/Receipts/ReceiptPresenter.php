<?php

namespace App\Services\Receipts;

use App\Enums\BalanceMutationSource;
use App\Enums\CollectorRole;
use App\Enums\CustomerBalanceMutationType;
use App\Enums\InvoiceType;
use App\Enums\ManualInvoiceCategory;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\Carbon;

/**
 * Satu sumber isi kwitansi untuk SEMUA bentuk cetakan.
 *
 * Sebelum kelas ini ada, tiga halaman cetak membaca `$payment` sendiri-sendiri:
 * struk thermal (`payments/receipt`), lembar A4 di detail pembayaran
 * (`payments/show`), dan kartu kolektor (`collector-worksheet/receipt-print`).
 * Akibatnya satu pembayaran yang sama tercetak dengan isi berbeda tergantung
 * dari halaman mana tombolnya ditekan — alamat & kolektor cuma ada di A4,
 * paket & periode cuma ada di thermal. Untuk dokumen yang diserahkan ke
 * pelanggan dan dipakai saat audit, perbedaan itu bukan selera tata letak.
 *
 * Aturannya: **bentuk boleh berbeda, isi tidak.** Tiap view merangkai kunci
 * yang sama dengan tata letaknya sendiri. Field baru ditambahkan DI SINI
 * supaya semua titik cetak ikut, bukan di salah satu view.
 *
 * `alamat_baris` dipertahankan (dipakai `PaymentReceiptResource`/JSON Portal
 * apa adanya, docs/api/api-portal-pelanggan/business-logic.md §3) walau
 * template kwitansi cetak (ADHOC-94) sudah tidak memakainya lagi — cetakan
 * sekarang menampilkan `alamat` satu baris utuh.
 *
 * Kelas ini sengaja tidak memformat HTML apa pun — cuma nilai siap tampil.
 *
 * @phpstan-type ReceiptData array{
 *     nomor: string,
 *     status: string,
 *     status_valid: bool,
 *     keterangan_cicilan: string|null,
 *     tanggal_bayar: string,
 *     tanggal_ditagih: string,
 *     jatuh_tempo: string,
 *     metode: string,
 *     pop: string,
 *     pelanggan: array{nama: string, cid: string, hp: string, alamat: string, alamat_baris: list<string>},
 *     invoice: array{ada: bool, nomor: string, periode: string, paket: string, total: string, sisa: string, lunas: bool},
 *     keterangan_item: string,
 *     dibayar: string,
 *     lebih_bayar: string|null,
 *     titip_saldo: string|null,
 *     penerima: string,
 *     penagih: string,
 *     catatan: string|null,
 *     dicetak: string
 * }
 */
class ReceiptPresenter
{
    /**
     * @return ReceiptData
     */
    public function for(Payment $payment): array
    {
        $customer = $payment->customer;
        $invoice = $payment->invoice;

        return [
            'nomor' => $payment->payment_number,

            // Status dibawa APA ADANYA beserta penandanya. Lembar A4 dulu
            // mencetaknya hijau tanpa syarat — pembayaran `ditolak` pun tampil
            // hijau di kwitansi yang mengaku "resmi".
            'status' => $payment->payment_status->label(),
            'status_valid' => $payment->payment_status === PaymentStatus::VALID,

            'keterangan_cicilan' => $this->keteranganCicilan($payment),

            'tanggal_bayar' => $payment->payment_date?->format('d/m/Y') ?: '-',
            // Kolektor menagih di tanggal yang bisa berbeda dari tanggal
            // pembayaran dibukukan; kalau tidak ada, jatuh ke tanggal bayar.
            'tanggal_ditagih' => $payment->collected_date?->format('d/m/Y')
                ?: ($payment->payment_date?->format('d/m/Y') ?: '-'),

            'jatuh_tempo' => $invoice?->due_date?->format('d/m/Y') ?: '-',

            // SALDO (ADHOC-92) diberi label sendiri — kwitansi tidak boleh
            // menyiratkan uang tunai/transfer masuk untuk pembayaran yang
            // sebenarnya dipotong dari saldo yang sudah ada.
            'metode' => PaymentMethod::tryFrom((string) $payment->payment_method)?->label()
                ?? strtoupper((string) $payment->payment_method),
            'pop' => $payment->pop->name ?? 'Kantor Pusat',

            'pelanggan' => [
                'nama' => $customer->full_name ?? '-',
                'cid' => $customer?->cid ?: ($customer?->customer_code ?: '-'),
                'hp' => $customer?->primary_phone ?: ($customer?->alternative_phone ?: '-'),
                'alamat' => $customer?->address ?: '-',
                'alamat_baris' => $this->pecahAlamat($customer?->address),
            ],

            'invoice' => [
                'ada' => (bool) $invoice,
                'nomor' => $invoice->invoice_number ?? '-',
                'periode' => $invoice?->billing_period ?: '-',
                'paket' => $invoice?->internetPackage->name ?? '-',
                'total' => $this->rupiah($invoice?->total_amount),
                'sisa' => $this->rupiah($invoice?->remaining_amount),
                'lunas' => $invoice ? (float) $invoice->remaining_amount <= 0 : false,
            ],

            'keterangan_item' => $this->keteranganItem($payment, $invoice),

            // Diskon tagihan (ADHOC-351) — T4: satu invoice bisa punya
            // beberapa kwitansi (cicilan), tapi diskonnya cuma berlaku untuk
            // tagihan, bukan per-cicilan. Baris ini HANYA dicetak di
            // kwitansi yang melunasi (`settles`) — cicilan ke-1..n-1 tidak,
            // supaya tidak menyiratkan potongan di tengah cicilan yang belum
            // lunas. `null` = baris tidak dicetak (diskon 0 → identik
            // kwitansi sebelum ADHOC-351, test regresi).
            'diskon' => $this->diskonKwitansi($payment, $invoice),
            // Bruto (sebelum diskon) — dicetak sebagai Sub Total saat baris
            // Diskon tampil, supaya Sub Total − Diskon = Total persis sama
            // dengan definisi bruto Laporan Bulanan (§4.7).
            'harga_tagihan' => $invoice ? $this->rupiah($this->hargaTagihanBruto($invoice)) : null,

            'dibayar' => $this->rupiah($payment->amount),
            // null, bukan "Rp 0" — baris lebih bayar memang tidak dicetak kalau
            // tidak ada kelebihan.
            'lebih_bayar' => (float) $payment->overpay_amount > 0
                ? $this->rupiah($payment->overpay_amount)
                : null,

            // "Titip saldo" (ADHOC-92 §4.2) — cuma dicetak untuk kredit sumber
            // `bayar_di_muka` (overpay invoice AWAL), BUKAN untuk kelebihan
            // bayar biasa/pemakaian saldo. Dibaca dari ledger, bukan
            // `overpay_amount` mentah, supaya baris ini tidak dobel dengan
            // `lebih_bayar` di atas untuk jenis invoice lain.
            'titip_saldo' => $this->titipSaldo($payment),

            'penerima' => $payment->receiver->name ?? '-',
            // Pembayaran lapangan teknisi diberi penanda "Teknisi" supaya kwitansi
            // tidak mengira orang itu kolektor (ADHOC-122, snapshot collected_by_role).
            'penagih' => $payment->collector?->name
                ? ($payment->collected_by_role === CollectorRole::TEKNISI->value ? 'Teknisi '.$payment->collector->name : $payment->collector->name)
                : 'Kasir Region '.($payment->pop->name ?? '-'),

            // Catatan kosong tetap null. Versi A4 dulu mengarang kalimat
            // "Tagihan Bulanan…" saat catatan kosong, sehingga kwitansi
            // menampilkan keterangan yang tidak pernah ditulis petugas mana pun.
            'catatan' => $payment->note ?: null,

            'dicetak' => now()->format('d/m/Y H:i'),
        ];
    }

    /**
     * Isi contoh untuk pratinjau Pengaturan Kwitansi (ADHOC-335). Sengaja
     * data karangan, BUKAN pembayaran asli: halaman pengaturan global tidak
     * terikat Region, jadi mengambil pembayaran nyata = membocorkan data
     * pelanggan lintas region ke siapa pun yang boleh mengatur kwitansi.
     * Baris Lebih Bayar & Titip Saldo diisi supaya labelnya ikut terlihat.
     *
     * @return ReceiptData
     */
    public static function sample(): array
    {
        return [
            'nomor' => 'PAY-TAG-20261101-000001-01',
            'status' => 'Valid',
            'status_valid' => true,
            'keterangan_cicilan' => 'Melunasi Tagihan',
            'tanggal_bayar' => now()->format('d/m/Y'),
            'tanggal_ditagih' => now()->format('d/m/Y'),
            'jatuh_tempo' => now()->startOfMonth()->addDays(9)->format('d/m/Y'),
            'metode' => 'Tunai',
            'pop' => 'Contoh Region',
            'pelanggan' => [
                'nama' => 'Nama Pelanggan Contoh',
                'cid' => 'C1X4ARQ000001',
                'hp' => '081200000000',
                'alamat' => 'Dsn. Contoh RT. 001/RW. 002, Desa Contoh, Kec. Contoh, Kabupaten Ponorogo',
                'alamat_baris' => ['Dsn. Contoh RT. 001/RW. 002, Desa Contoh', 'Kec. Contoh, Kabupaten Ponorogo'],
            ],
            'invoice' => [
                'ada' => true,
                'nomor' => 'TAG-20261101-000001',
                'periode' => now()->format('Y-m'),
                'paket' => 'Net150',
                'total' => 'Rp 166.500',
                'sisa' => 'Rp 0',
                'lunas' => true,
            ],
            'keterangan_item' => 'Pembayaran Layanan Internet Bulan '.now()->locale('id')->translatedFormat('F').' (Pelunasan)',
            'diskon' => 'Rp 10.000',
            'harga_tagihan' => 'Rp 176.500',
            'dibayar' => 'Rp 166.500',
            'lebih_bayar' => 'Rp 10.000',
            'titip_saldo' => 'Rp 50.000',
            'penerima' => 'Kasir Contoh',
            'penagih' => 'Kasir Region Contoh Region',
            'catatan' => null,
            'dicetak' => now()->format('d/m/Y H:i'),
        ];
    }

    /**
     * Baris Diskon (ADHOC-351, T4) — `null` = tidak dicetak. Dicetak hanya
     * kalau invoice-nya punya diskon > 0 DAN pembayaran ini melunasi tagihan
     * (`settles`). `installmentContext()` null (payment bukan VALID, atau
     * tanpa invoice) diperlakukan sebagai "bukan pelunasan" — konservatif,
     * jangan mencetak fakta keuangan dari payment yang statusnya sendiri
     * tidak pasti.
     */
    private function diskonKwitansi(Payment $payment, ?Invoice $invoice): ?string
    {
        if (! $invoice || (float) $invoice->discount <= 0) {
            return null;
        }

        $context = $payment->installmentContext();

        if (! $context || ! $context['settles']) {
            return null;
        }

        return '- '.$this->rupiah($invoice->discount);
    }

    /**
     * Bruto (sebelum diskon) — definisi SAMA dengan
     * `CollectorMonthlyReportService::brutoTagihan()` (§4.7): PPN dihitung
     * di atas subtotal PENUH, bukan `total_amount + discount` (cuma benar
     * kalau PPN = 0).
     */
    private function hargaTagihanBruto(Invoice $invoice): float
    {
        return (float) $invoice->subtotal * (1 + ((float) $invoice->ppn) / 100);
    }

    /**
     * "Melunasi Tagihan" vs "Cicilan Ke-N" — dipakai ketiga bentuk cetakan
     * supaya pembayaran sebagian tidak tercetak seolah pelunasan penuh.
     */
    private function keteranganCicilan(Payment $payment): ?string
    {
        $context = $payment->installmentContext();

        if (! $context) {
            return null;
        }

        return $context['settles'] ? 'Melunasi Tagihan' : 'Cicilan Ke-'.$context['number'];
    }

    /**
     * Keterangan item kwitansi dinamis per Jenis Tagihan:
     * - BULANAN (atau default): "Pembayaran Layanan Internet Bulan {NamaBulan}"
     * - AWAL: "Pembayaran Biaya Aktivasi Layanan"
     * - MANUAL:
     *     - Perbaikan: "Pembayaran Tagihan Perbaikan" (+ " ({description})" jika ada)
     *     - Pindah Lokasi: "Pembayaran Tagihan Pindah Lokasi" (+ " ({description})" jika ada)
     *     - Lainnya: "Pembayaran Tagihan {manual_subtype_name ?: description ?: 'Lainnya'}"
     *     - Umum: "Pembayaran Tagihan Manual"
     * - Tanpa invoice: "Pembayaran Saldo / Titip Bayar"
     *
     * Suffix cicilan/pelunasan ditempel supaya info itu tidak hilang dari satu-satunya
     * baris item kwitansi (ADHOC-94).
     */
    private function keteranganItem(Payment $payment, ?Invoice $invoice): string
    {
        $keterangan = $this->resolveBaseKeterangan($payment, $invoice);

        $context = $payment->installmentContext();

        if ($context) {
            $keterangan .= $context['settles'] ? ' (Pelunasan)' : ' (Cicilan Ke-'.$context['number'].')';
        }

        return $keterangan;
    }

    private function resolveBaseKeterangan(Payment $payment, ?Invoice $invoice): string
    {
        if (! $invoice) {
            return 'Pembayaran Saldo / Titip Bayar';
        }

        $type = $invoice->invoice_type;

        if ($type === InvoiceType::AWAL) {
            return 'Pembayaran Biaya Aktivasi Layanan';
        }

        if ($type === InvoiceType::MANUAL) {
            if ($invoice->manual_category === ManualInvoiceCategory::PERBAIKAN) {
                return $invoice->description
                    ? 'Pembayaran Tagihan Perbaikan ('.$invoice->description.')'
                    : 'Pembayaran Tagihan Perbaikan';
            }

            if ($invoice->manual_category === ManualInvoiceCategory::PINDAH_LOKASI) {
                return $invoice->description
                    ? 'Pembayaran Tagihan Pindah Lokasi ('.$invoice->description.')'
                    : 'Pembayaran Tagihan Pindah Lokasi';
            }

            if ($invoice->manual_category === ManualInvoiceCategory::LAINNYA) {
                $sub = $invoice->manual_subtype_name ?: ($invoice->description ?: 'Lainnya');

                return 'Pembayaran Tagihan '.$sub;
            }

            return $invoice->description
                ? 'Pembayaran Tagihan Manual ('.$invoice->description.')'
                : 'Pembayaran Tagihan Manual';
        }

        $bulan = $invoice->billing_period
            ? Carbon::createFromFormat('Y-m', $invoice->billing_period)->locale('id')->translatedFormat('F')
            : $payment->payment_date?->locale('id')->translatedFormat('F');

        return 'Pembayaran Layanan Internet Bulan '.($bulan ?: '-');
    }

    /**
     * Alamat panjang dipenggal jadi dua baris di titik yang masuk akal dibaca:
     * "…RT. 002/RW. 002, Joresan" / "Kec. Mlarak, Kabupaten Ponorogo".
     *
     * Ini murni PENYAJIAN — `customers.address` tetap satu kolom teks bebas.
     * Memecahnya jadi kolom desa/kecamatan/kota demi kerapian cetakan berarti
     * migrasi + menebak struktur ~1.900 alamat legacy yang formatnya tidak
     * seragam; salah tebak di dokumen alamat lebih mahal daripada satu baris
     * yang kepanjangan.
     *
     * Karena itu penggalan cuma dilakukan kalau ada penanda administratif yang
     * jelas (`Kec.`/`Kecamatan`). Tanpa penanda, alamat dibiarkan utuh satu
     * baris — membelah di koma sembarang bisa memisahkan "Jl. Veteran" dari
     * nomornya.
     *
     * @return list<string>
     */
    private function pecahAlamat(?string $alamat): array
    {
        $alamat = trim((string) $alamat);

        if ($alamat === '') {
            return ['-'];
        }

        // limit 2: kecamatan pertama yang ditemukan jadi awal baris kedua,
        // sisanya (kabupaten, provinsi) ikut di baris yang sama.
        $bagian = preg_split('/,\s*(?=Kec(?:\.|amatan)\s)/iu', $alamat, 2);

        return array_values(array_filter(array_map('trim', $bagian ?: [$alamat]), fn ($baris) => $baris !== ''));
    }

    /**
     * "Titip saldo: Rp450.000" — cuma untuk payment yang menghasilkan kredit
     * `bayar_di_muka` (ADHOC-92 §4.2, studi kasus AWAL 100k dibayar 550k).
     */
    private function titipSaldo(Payment $payment): ?string
    {
        $credit = $payment->balanceMutations
            ->first(fn ($mutation) => $mutation->type === CustomerBalanceMutationType::CREDIT
                && $mutation->source === BalanceMutationSource::BAYAR_DI_MUKA);

        return $credit ? $this->rupiah($credit->amount) : null;
    }

    private function rupiah(mixed $nilai): string
    {
        return 'Rp '.number_format((float) $nilai, 0, ',', '.');
    }
}
