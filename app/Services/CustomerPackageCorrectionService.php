<?php

namespace App\Services;

use App\Enums\BillingSegment;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\CustomerService;
use App\Models\Invoice;
use App\Models\RevenueCategory;
use App\Models\RevenueSubcategory;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Koreksi paket dari Edit Pelanggan — keputusan user 2026-12-04.
 *
 * KENAPA ADA: rekonsiliasi cabang migrasi (Caruban/Siman/Slahung) tidak
 * kunjung tuntas karena tiap cabang beda, sementara satu-satunya jalur ubah
 * harga setelah tagihan terbit adalah Ganti Paket (`CustomerPackageService::
 * change()`) yang memperlakukan perubahan sebagai PINDAH PAKET SUNGGUHAN →
 * prorata + Tagihan Upgrade Paket + deposit. Untuk paket yang salah sejak
 * migrasi itu justru merusak tagihan (rancangan-tagihan-cabang-migrasi.md
 * A1, "koreksi data ≠ ubah paket").
 *
 * Maka dua jalur, dua aturan:
 * - **Edit Pelanggan** (class ini) = koreksi data. Tidak pernah prorata.
 *   Tagihan BULANAN yang terbit tapi BELUM DIBAYAR SAMA SEKALI — periode
 *   berapa pun, termasuk piutang lama (pilihan user) — dihitung ulang
 *   sebulan penuh dari `customer_services` saat ini, rumus persis
 *   `GenerateMonthlyInvoicesCommand`. Nomor tagihan tetap.
 * - **Ganti Paket** di tab Paket & Layanan = pindah paket sungguhan, tetap
 *   prorata. Jangan arahkan class ini ke sana atau sebaliknya.
 *
 * Yang SENGAJA tidak disentuh:
 * - Tagihan yang sudah menerima uang (sebagian/lunas) — nominalnya sudah
 *   terkunci di pembayaran, kwitansi, setoran kolektor, laporan kas.
 *   Dikembalikan ke pemanggil sebagai daftar "dilewati" supaya admin
 *   menanganinya manual, bukan diam-diam dibiarkan.
 * - Tagihan AWAL — isinya prorata pasang + biaya sekali-bayar, rumusnya beda.
 * - BATAL / TAK_TERTAGIH — bukan tagihan hidup.
 *
 * Tidak menulis `customer_package_changes`: ini bukan pindah paket, jadi
 * prorata Ganti Paket berikutnya harus melihat paket hasil koreksi sebagai
 * paket sejak awal periode — persis yang terjadi kalau jejaknya tidak ada.
 * Jejak perubahan nominal tercatat otomatis oleh `RecordsAuditLogs` di
 * model Invoice (event `updated`).
 *
 * CATATAN hak akses: CLAUDE.md menyebut Helpdesk tak boleh ubah nominal
 * tagihan terbit. User memutuskan (2026-12-04) siapa pun yang boleh Edit
 * Pelanggan boleh memicu koreksi ini — tanpa permission baru. Kalau aturan
 * itu nanti ditegakkan lagi, gerbangnya di pemanggil (CustomerController).
 */
class CustomerPackageCorrectionService
{
    public function __construct(
        private readonly InvoiceItemBuilder $itemBuilder,
    ) {}

    /**
     * Wajib dipanggil di dalam transaksi pemanggil, SETELAH `customer_services`
     * memuat paket + harga baru.
     *
     * @return array{synced: Collection<int, Invoice>, skipped: Collection<int, Invoice>}
     */
    public function syncIssuedInvoices(CustomerService $service): array
    {
        $invoices = Invoice::query()
            ->where('customer_service_id', $service->id)
            ->where('invoice_type', InvoiceType::BULANAN->value)
            ->whereIn('invoice_status', Invoice::OUTSTANDING_STATUSES)
            ->orderBy('billing_period')
            // Kunci dulu: payment yang masuk bersamaan (recalculateFromPayments)
            // tidak boleh membaca total lama lalu menimpa total baru.
            ->lockForUpdate()
            ->get();

        // "Belum dibayar sama sekali" = tidak ada uang masuk. paid_amount
        // dibaca, bukan cuma status, supaya baris lama yang statusnya tidak
        // sinkron dengan nominalnya tetap dianggap berbayar.
        [$unpaid, $partiallyPaid] = $invoices->partition(
            fn (Invoice $invoice) => $invoice->invoice_status === InvoiceStatus::BELUM_DIBAYAR
                && Money::isZero($invoice->paid_amount)
        );

        $paid = Invoice::query()
            ->where('customer_service_id', $service->id)
            ->where('invoice_type', InvoiceType::BULANAN->value)
            ->where('invoice_status', InvoiceStatus::LUNAS->value)
            ->orderBy('billing_period')
            ->get();

        $subtotal = Money::of($service->monthly_price);
        $discount = Money::of($service->discount ?? 0);
        $ppnPercent = (float) ($service->ppn ?? 0);
        // Rumus sama persis dengan GenerateMonthlyInvoicesCommand — tagihan
        // hasil koreksi harus identik dengan tagihan yang terbit seandainya
        // paketnya sudah benar saat generate.
        $afterDiscount = max(0, $subtotal - $discount);
        $total = Money::of($afterDiscount + round($afterDiscount * ($ppnPercent / 100), 2));

        $synced = collect();

        foreach ($unpaid as $invoice) {
            $unchanged = $invoice->internet_package_id === $service->internet_package_id
                && Money::equals($invoice->subtotal, $subtotal)
                && Money::equals($invoice->discount ?? 0, $discount)
                && Money::equals($invoice->ppn ?? 0, $ppnPercent)
                && Money::equals($invoice->total_amount, $total);

            if ($unchanged) {
                continue;
            }

            $invoice->forceFill([
                'internet_package_id' => $service->internet_package_id,
                // Segmen laporan ikut paket hasil koreksi. Ini SATU-SATUNYA
                // jalur yang boleh mengubah segmen tagihan terbit: koreksi =
                // "seolah paketnya sudah benar saat generate" (docblock kelas),
                // jadi segmennya pun harus segmen paket yang benar. Ganti
                // Paket sungguhan (CustomerPackageService) TIDAK mengubah
                // segmen — keputusan user 2026-12-07, pindah paket berlaku
                // untuk periode berikutnya.
                'segment' => BillingSegment::forPackageId($service->internet_package_id),
                'subtotal' => $subtotal,
                'discount' => $discount,
                'ppn' => $ppnPercent,
                'total_amount' => $total,
            ])->save();

            $this->itemBuilder->rebuildFor($invoice, [[
                'category_code' => RevenueCategory::CODE_JASA_LAYANAN_INTERNET,
                'subcategory_code' => RevenueSubcategory::CODE_LANGGANAN_BULANAN,
                'description' => mb_strimwidth(
                    "Langganan {$invoice->billing_period} {$service->package_name_snapshot} (koreksi paket)",
                    0, 255, '…'
                ),
                'amount' => $subtotal,
            ]]);

            // Sisa & status diturunkan dari pembayaran valid — satu rumus
            // dengan semua jalur lain, sekaligus broadcast InvoiceStatusUpdated.
            $invoice->recalculateFromPayments();

            $synced->push($invoice);
        }

        // Tagihan berbayar yang kebetulan sudah sesuai paket & harga baru
        // tidak perlu diperingatkan — cuma yang benar-benar menyimpang.
        $skipped = $partiallyPaid->concat($paid)
            ->reject(fn (Invoice $invoice) => $invoice->internet_package_id === $service->internet_package_id
                && Money::equals($invoice->total_amount, $total))
            ->sortBy('billing_period')
            ->values();

        return [
            'synced' => $synced,
            'skipped' => $skipped,
        ];
    }
}
