<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Customer;
use App\Models\CustomerService as CustomerServiceModel;
use App\Models\Invoice;
use App\Models\RevenueCategory;
use App\Models\RevenueSubcategory;
use App\Support\Money;
use Carbon\Carbon;

/**
 * Perhitungan nominal Tagihan Awal (PSB).
 *
 * Sengaja dipisah dari controller: form verifikasi mengirim field prorate,
 * subtotal, ppn, dan total sebagai input `readonly` yang dihitung JavaScript.
 * Readonly cuma penghalang UI — siapa pun yang bisa POST bisa mengirim nominal
 * apa saja. Server WAJIB menghitung ulang dan mengabaikan angka kiriman;
 * kiriman klien statusnya cuma preview.
 *
 * Sistem lama (lihat ALUR-PEMBAYARAN.md) juga menghitung prorata di server
 * (`GetTagihanAwal()`), tapi TOTALBIAYA-nya dijumlah di klien — celah yang
 * sama. Jangan diwariskan.
 */
class InitialInvoiceService
{
    public function __construct(private readonly InvoiceNumberGenerator $numbers) {}

    /**
     * Hitung rincian tagihan awal dari data layanan + tanggal terbit.
     *
     * Bulan aktivasi ditagih prorata dengan konvensi legacy: hari aktivasi
     * TIDAK ditagih (`jumlah_hari_bulan - tanggal_aktivasi`), sama seperti
     * helper `GetTagihanAwal()` di sistem lama. Hari pemasangan digratiskan.
     * Pembulatannya juga mengikuti legacy (`round`, bukan `floor`) supaya
     * nominal tagihan awal hasil migrasi bisa dicocokkan angka per angka.
     *
     * Kasus aktivasi di hari terakhir bulan menghasilkan 0 hari sisa. Keputusan
     * bisnis 2026-07-21: yang ditagih bukan nol dan bukan 1 hari (cabang legacy
     * "besok sudah tanggal 1"), tapi SEBULAN PENUH. Konsekuensinya ada tebing di
     * ujung bulan — aktif 30 Juli bayar 1 hari, aktif 31 Juli bayar penuh. Itu
     * disengaja; jangan "dirapikan" jadi 1 hari tanpa keputusan bisnis baru.
     *
     * PPN disimpan sebagai PERSEN di `invoices.ppn` — `invoices/show.blade.php`
     * merender ulang nominalnya dari persen itu. Menyimpan nominal di kolom
     * tersebut bikin detail tagihan menampilkan "PPN 16500%".
     *
     * Materai masuk lewat `other_fee`. Ditagih sekali di tagihan awal dan
     * TIDAK pernah ikut tagihan bulanan — `GenerateMonthlyInvoicesCommand`
     * menghitung nominalnya murni dari `monthly_price`, jadi kolom ini tidak
     * boleh disalin ke `customer_services.other_fee` (kolom bernama sama di
     * tabel itu artinya beda: biaya di luar standar yang melekat ke layanan).
     *
     * `prorate_amount_override` adalah SATU-SATUNYA nominal turunan yang boleh
     * ditimpa admin — dipakai untuk kasus nego harga / koreksi pembulatan yang
     * tidak tertangkap rumus prorata standar. Semua nominal lain (subtotal,
     * ppn, total) tetap dihitung ulang penuh di server dan mengabaikan kiriman
     * klien, sesuai keputusan lama di kelas ini. Kalau override kosong/null,
     * fallback ke hasil hitung otomatis.
     *
     * `$modemSaleAmount` adalah nominal "Beli dari Gudang" (ownership modem
     * sewa/beli) — dilempar dari controller instalasi (Task 4) sebagai
     * parameter, BUKAN dibaca ulang dari `CustomerInstallation` di sini. Service
     * ini sengaja tidak tahu apa-apa soal entitas instalasi; ia hanya menerima
     * nominal jadi, sama seperti `extra_cable_fee` dkk.
     *
     * `$modemSaleDescription` (rancangan 2026-10-31, `docs/plan/warehouse/
     * rancangan-modem-terjual-visibilitas-dan-rekonsiliasi.md` §3) — teks
     * siap pakai (mis. "Pembelian modem ZTE F670L · SN ABC123") yang
     * ditempelkan ke baris "Jual Modem" di invoice. Dibangun pemanggil dari
     * `InventorySerial`/`Item`, bukan di sini — service ini tetap tidak tahu
     * soal entitas inventory. Ikut masuk ke array balikan supaya snapshot
     * `customers.pending_initial_invoice` (jalur BD) membawanya tanpa query
     * ulang SN saat `verify()`.
     *
     * `$modemSaleId` — FK `inventory_serial_sales.id` (rancangan 2026-10-31
     * §5), ditulis ke `invoice_items.inventory_serial_sale_id` oleh
     * `issue()`. Penaut pasti dipakai laporan rekonsiliasi "SN terjual belum
     * ditagih" — tanpa ini laporan hanya bisa menebak lewat pelanggan +
     * subkategori, yang meleset kalau satu pelanggan beli modem dua kali.
     *
     * @param  array{extra_installation_fee?: mixed, extra_cable_fee?: mixed, extra_pole_fee?: mixed, other_fee?: mixed, prorate_amount_override?: mixed}  $fees
     * @return array{prorate_amount: float, prorate_days: int, days_in_month: int, subtotal: float, discount: float, ppn: float, ppn_amount: float, extra_installation_fee: float, extra_cable_fee: float, extra_pole_fee: float, other_fee: float, modem_sale_amount: float, modem_sale_description: ?string, modem_sale_id: ?int, total_amount: float, next_month_amount: float}
     */
    public function calculate(CustomerServiceModel $service, string $issueDate, array $fees = [], float $modemSaleAmount = 0.0, ?string $modemSaleDescription = null, ?int $modemSaleId = null): array
    {
        $issue = Carbon::parse($issueDate);
        $daysInMonth = $issue->daysInMonth;

        // Hari aktivasi tidak ditagih (konvensi legacy). Aktivasi di hari
        // terakhir bulan menyisakan 0 hari — dibulatkan ke sebulan penuh,
        // bukan digratiskan. Lihat docblock di atas.
        $prorateDays = $daysInMonth - $issue->day;
        if ($prorateDays <= 0) {
            $prorateDays = $daysInMonth;
        }

        $basePrice = (float) $service->monthly_price;
        $prorateAmount = round(($prorateDays / $daysInMonth) * $basePrice);

        $prorateOverride = $fees['prorate_amount_override'] ?? null;
        if ($prorateOverride !== null && $prorateOverride !== '') {
            $prorateAmount = Money::atLeastZero($prorateOverride);
        }

        $installationFee = Money::atLeastZero($fees['extra_installation_fee'] ?? 0);
        $cableFee = Money::atLeastZero($fees['extra_cable_fee'] ?? 0);
        $poleFee = Money::atLeastZero($fees['extra_pole_fee'] ?? 0);
        $otherFee = Money::atLeastZero($fees['other_fee'] ?? 0);
        $modemSale = Money::atLeastZero($modemSaleAmount);

        // Enam komponen dijumlahkan sekaligus di ranah sen. Rantai penjumlahan
        // float menumpuk galat, dan angka inilah yang dicetak di kwitansi
        // pertama pelanggan — nominal yang tak sama dengan jumlah rinciannya
        // adalah dokumen yang tidak bisa dipertanggungjawabkan.
        $subtotal = Money::sum([$prorateAmount, $installationFee, $cableFee, $poleFee, $otherFee, $modemSale]);
        $discount = Money::atLeastZero($service->discount ?? 0);
        // PPN itu PERSEN, bukan rupiah — tidak lewat Money.
        $ppnRate = max(0, (float) ($service->ppn ?? 0));

        $afterDiscount = Money::atLeastZero(Money::sub($subtotal, $discount));
        $ppnAmount = Money::of($afterDiscount * ($ppnRate / 100));

        // Nominal bulan berikutnya, dipakai kwitansi untuk menjawab pertanyaan
        // pelanggan yang paling sering ("bulan depan bayar berapa?") tanpa admin
        // perlu menghitung. Rumusnya sengaja dijaga identik dengan
        // GenerateMonthlyInvoicesCommand: harga paket - diskon, lalu PPN persen.
        // Tanpa prorata dan tanpa materai — keduanya hanya ada di tagihan awal.
        $nextMonthAfterDiscount = Money::atLeastZero(Money::sub($basePrice, $discount));
        $nextMonthAmount = Money::add($nextMonthAfterDiscount, $nextMonthAfterDiscount * ($ppnRate / 100));

        return [
            'prorate_amount' => $prorateAmount,
            'prorate_days' => $prorateDays,
            'days_in_month' => $daysInMonth,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'ppn' => $ppnRate,
            'ppn_amount' => $ppnAmount,
            'extra_installation_fee' => $installationFee,
            'extra_cable_fee' => $cableFee,
            'extra_pole_fee' => $poleFee,
            'other_fee' => $otherFee,
            'modem_sale_amount' => $modemSale,
            'modem_sale_description' => $modemSale > 0 ? $modemSaleDescription : null,
            'modem_sale_id' => $modemSale > 0 ? $modemSaleId : null,
            'total_amount' => Money::add($afterDiscount, $ppnAmount),
            'next_month_amount' => $nextMonthAmount,
        ];
    }

    /**
     * Menerbitkan Invoice AWAL dari hasil `calculate()` di atas.
     *
     * Diekstrak dari `CustomerVerificationController::finalVerify()` supaya
     * bisa dipanggil dari DUA titik yang beda tanpa duplikasi rumus
     * nomor/baris invoice:
     * - CS (`finalVerify()`) — kategori non-Bisnis, terbit LANGSUNG.
     * - BD (`BusinessDevelopmentVerificationController::verify()`) —
     *   kategori Bisnis, terbit TERTUNDA (lihat
     *   `customers.pending_initial_invoice`) sampai BD juga menyetujui.
     *   `$billing` & `$issueDateStr` di jalur ini adalah snapshot yang
     *   dititipkan CS, BUKAN dihitung ulang — supaya nominal yang sudah
     *   dikonfirmasi CS ke pelanggan tidak bergeser walau harga
     *   paket/diskon berubah di antara dua titik waktu itu.
     *
     * `$modemSaleAmount` dilempar ULANG di sini (bukan cuma dibaca dari
     * `$billing['modem_sale_amount']`) supaya jalur BD (`$billing` snapshot
     * yang dititipkan CS, lihat docblock di atas) tetap bisa melampirkan baris
     * "Jual Modem" tanpa snapshot-nya wajib sudah memuat key itu — nilainya
     * disuntik ke salinan `$billing` sebelum dilempar ke `lineSpecs()`. Kalau
     * `$billing['subtotal']` sudah dihitung lewat `calculate()` dengan
     * `$modemSaleAmount` yang SAMA, invarian subtotal di `InvoiceItemBuilder`
     * tetap terjaga; kalau beda, builder akan menolak menulis.
     *
     * `$modemSaleDescription`/`$modemSaleId` default `null` berarti "pakai
     * yang sudah ada di snapshot" (`$billing['modem_sale_description']` /
     * `['modem_sale_id']`, diisi `calculate()`) — pemanggil cukup kirim ulang
     * kalau mau menimpa. Rancangan 2026-10-31 §3/§5: keterangan modem
     * (merek/model/SN) dan penaut `inventory_serial_sale_id` ikut tercatat
     * di baris invoice, bukan cuma nominal polos.
     *
     * @param  array{prorate_amount: float, subtotal: float, discount: float, ppn: float, extra_installation_fee: float, extra_cable_fee: float, extra_pole_fee: float, other_fee: float, modem_sale_description?: ?string, modem_sale_id?: ?int, total_amount: float}  $billing
     */
    public function issue(Customer $customer, CustomerServiceModel $service, array $billing, string $issueDateStr, int $createdByUserId, float $modemSaleAmount = 0.0, ?string $modemSaleDescription = null, ?int $modemSaleId = null): Invoice
    {
        $issueDate = Carbon::parse($issueDateStr);
        $billingPeriod = $issueDate->format('Y-m');
        $dueDate = $issueDate->format('Y-m-d');

        $invoice = Invoice::create([
            // Dipanggil DI DALAM transaksi — kedua pemanggil (`CustomerVerificationController::
            // finalVerify()`, `BusinessDevelopmentVerificationController::verify()`) sudah
            // membungkus ini dengan `DB::transaction()`/`DB::beginTransaction()`, jadi
            // `lockForUpdate()` di generator bermakna.
            'invoice_number' => $this->numbers->nextFor(InvoiceType::AWAL, null, $issueDateStr),
            'invoice_type' => InvoiceType::AWAL->value,
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $service->internet_package_id,
            'billing_period' => $billingPeriod,
            'issue_date' => $issueDateStr,
            'due_date' => $dueDate,
            'subtotal' => $billing['subtotal'],
            'discount' => $billing['discount'],
            'ppn' => $billing['ppn'],
            'prorate_amount' => $billing['prorate_amount'],
            'extra_installation_fee' => $billing['extra_installation_fee'],
            'extra_cable_fee' => $billing['extra_cable_fee'],
            'extra_pole_fee' => $billing['extra_pole_fee'],
            'other_fee' => $billing['other_fee'],
            'total_amount' => $billing['total_amount'],
            'remaining_amount' => $billing['total_amount'],
            'paid_amount' => 0,
            'invoice_status' => InvoiceStatus::BELUM_DIBAYAR->value,
            'created_by' => $createdByUserId,
        ]);

        // Rincian baris per kategori pendapatan (ADHOC-60) — builder menolak
        // menulis kalau jumlah barisnya tidak sama dengan subtotal, jadi
        // ketimpangan rumus ketahuan di sini, bukan diam-diam masuk laporan.
        $lineBilling = $billing;
        $lineBilling['modem_sale_amount'] = $modemSaleAmount;
        $lineBilling['modem_sale_description'] = $modemSaleDescription ?? ($billing['modem_sale_description'] ?? null);
        $lineBilling['modem_sale_id'] = $modemSaleId ?? ($billing['modem_sale_id'] ?? null);
        app(InvoiceItemBuilder::class)->rebuildFor($invoice, $this->lineSpecs($lineBilling));

        return $invoice;
    }

    /**
     * Menyuntikkan nominal "Biaya Instalasi" yang divalidasi BD ke snapshot
     * `calculate()` yang sudah disimpan CS (`customers.pending_initial_invoice`),
     * lalu menghitung ulang `subtotal`/`ppn_amount`/`total_amount` — dipakai
     * `BusinessDevelopmentVerificationController::verify()` supaya Invoice
     * Awal kategori Bisnis terbit sebagai **SATU invoice** yang mencatat
     * biaya yang diverifikasi CS *dan* biaya yang divalidasi BD sekaligus
     * (bukan dua invoice terpisah — koreksi 2026-09-16, sebelumnya BD
     * menerbitkan invoice INSIDENTAL kedua lewat `InstallationFeeInvoiceService`,
     * hasilnya satu pelanggan punya dua tagihan nyangkut di satu aktivasi).
     *
     * Aman digabung DI SINI karena Invoice Awal BELUM PERNAH terbit sebelum
     * titik ini (§3.1 business-logic.md) — beda dari
     * `CustomerAcquisitionController::updateInstallationFee()` (fallback buat
     * pelanggan yang Invoice Awal-nya SUDAH terbit lama & mungkin sudah
     * lunas), yang WAJIB tetap pakai invoice terpisah supaya tidak menimpa
     * tagihan yang sudah ada.
     *
     * `modem_sale_amount` (ownership modem sewa/beli, 2026-10-09, task 4
     * koreksi) — kalau sudah ada di `$billing` (dititipkan CS lewat
     * `calculate()` di `finalVerify()`, lihat docblock situ), diikutkan lagi
     * ke rekomputasi `subtotal` di sini, PERSIS cara `calculate()`
     * menjumlahkannya. Sebelum koreksi ini method ini cuma menjumlah lima
     * suku (tanpa modem) — kategori Bisnis yang pilih "Beli dari Gudang" jadi
     * SN-nya kejual (ownership CUSTOMER, `InventorySerialSale` tercatat,
     * custody kepotong) TAPI baris tagihannya ikut lenyap dari subtotal di
     * sini (silent, invoice tetap terbit tanpa error) — modem keluar gudang
     * tanpa pernah ditagih. Default `?? 0` kalau key-nya belum ada
     * (pemanggil lama yang belum tahu soal ownership modem).
     *
     * @param  array{prorate_amount: float, subtotal: float, discount: float, ppn: float, extra_cable_fee: float, extra_pole_fee: float, other_fee: float, modem_sale_amount?: float, total_amount: float}  $billing
     * @return array{prorate_amount: float, subtotal: float, discount: float, ppn: float, extra_installation_fee: float, extra_cable_fee: float, extra_pole_fee: float, other_fee: float, modem_sale_amount?: float, total_amount: float}
     */
    public function withInstallationFee(array $billing, float $installationFee): array
    {
        $billing['extra_installation_fee'] = Money::atLeastZero($installationFee);

        // Enam suku — sama persis yang dijumlahkan di calculate() — cuma
        // extra_installation_fee-nya sekarang bukan 0 lagi.
        $billing['subtotal'] = Money::sum([
            $billing['prorate_amount'],
            $billing['extra_installation_fee'],
            $billing['extra_cable_fee'],
            $billing['extra_pole_fee'],
            $billing['other_fee'],
            $billing['modem_sale_amount'] ?? 0,
        ]);

        $afterDiscount = Money::atLeastZero(Money::sub($billing['subtotal'], $billing['discount']));
        $ppnAmount = Money::of($afterDiscount * ($billing['ppn'] / 100));

        $billing['ppn_amount'] = $ppnAmount;
        $billing['total_amount'] = Money::add($afterDiscount, $ppnAmount);

        return $billing;
    }

    /**
     * Rincian tagihan awal sebagai baris kategori pendapatan (ADHOC-60), siap
     * diserahkan ke `InvoiceItemBuilder`.
     *
     * Dipisah dari `calculate()` supaya bisa diuji tanpa menjalankan seluruh
     * alur verifikasi aktivasi, dan supaya controller tetap tipis — perakitan
     * baris adalah keputusan bisnis, bukan urusan controller.
     *
     * Enam komponen di sini SAMA PERSIS dengan enam suku yang dijumlahkan jadi
     * `subtotal` di `calculate()`. Kalau salah satunya ditambah/dikurangi di
     * sana, daftar ini harus ikut berubah — `InvoiceItemBuilder` akan menolak
     * menulis kalau jumlahnya tidak sama dengan subtotal, jadi ketimpangannya
     * ketahuan saat itu juga, bukan diam-diam masuk laporan.
     *
     * Materai/biaya lain masuk kategori `lainnya` dengan nama ketikan, karena
     * kategori itu memang tidak punya sub kategori master.
     *
     * Baris "Jual Modem" (ownership sewa/beli) numpang sub kategori
     * `jasa_perbaikan` yang sudah ada — bukan kategori baru — karena nominalnya
     * sama sifatnya dengan `tambah_kabel`/`tambah_tiang`: biaya tambahan
     * sekali-jalan di luar langganan & instalasi standar. `amount` default 0
     * kalau key-nya tidak ada (pemanggil lama yang belum tahu soal ownership
     * modem) — `InvoiceItemBuilder::rebuildFor()` sudah otomatis skip baris
     * bernominal 0, jadi tidak perlu guard tambahan di sini.
     *
     * `description` baris ini dibaca dari `modem_sale_description` (rancangan
     * 2026-10-31 §3) — teks siap pakai "Pembelian modem {merek model} · SN
     * {serial}". `null` kalau pemanggil lama belum mengirim key itu, atau
     * kalau baris ini memang nol (lihat `calculate()`). `inventory_serial_sale_id`
     * (§5) dibaca dari `modem_sale_id`, penaut pasti ke `inventory_serial_sales`
     * dipakai laporan rekonsiliasi.
     *
     * @param  array{prorate_amount: float, extra_installation_fee: float, extra_cable_fee: float, extra_pole_fee: float, other_fee: float, extra_cable_description?: ?string, modem_sale_amount?: float, modem_sale_description?: ?string, modem_sale_id?: ?int}  $billing
     * @return list<array{category_code: string, subcategory_code?: string|null, custom_name?: string|null, description?: string|null, inventory_serial_sale_id?: int|null, amount: mixed}>
     */
    public function lineSpecs(array $billing): array
    {
        return [
            [
                'category_code' => RevenueCategory::CODE_JASA_LAYANAN_INTERNET,
                'subcategory_code' => RevenueSubcategory::CODE_PRORATA,
                'description' => 'Langganan prorata bulan aktivasi',
                'amount' => $billing['prorate_amount'],
            ],
            [
                'category_code' => RevenueCategory::CODE_JASA_INSTALASI,
                'subcategory_code' => RevenueSubcategory::CODE_BIAYA_AKTIVASI,
                'description' => null,
                'amount' => $billing['extra_installation_fee'],
            ],
            [
                'category_code' => RevenueCategory::CODE_JASA_PERBAIKAN,
                'subcategory_code' => 'tambah_kabel',
                // Dasar hitungan over kabel (ADHOC-334) dirakit pemanggil lewat
                // CableOverageService dan dititipkan di $billing — ikut
                // snapshot pending_initial_invoice jalur BD tanpa hitung ulang.
                'description' => $billing['extra_cable_description'] ?? 'Tambahan kabel saat pemasangan',
                'amount' => $billing['extra_cable_fee'],
            ],
            [
                'category_code' => RevenueCategory::CODE_JASA_PERBAIKAN,
                'subcategory_code' => 'tambah_tiang',
                'description' => 'Tambahan tiang saat pemasangan',
                'amount' => $billing['extra_pole_fee'],
            ],
            [
                'category_code' => RevenueCategory::CODE_LAINNYA,
                'custom_name' => 'Materai / Biaya Lain',
                'description' => null,
                'amount' => $billing['other_fee'],
            ],
            [
                'category_code' => RevenueCategory::CODE_JASA_PERBAIKAN,
                'subcategory_code' => 'jual_modem',
                'description' => $billing['modem_sale_description'] ?? null,
                'inventory_serial_sale_id' => $billing['modem_sale_id'] ?? null,
                'amount' => $billing['modem_sale_amount'] ?? 0,
            ],
        ];
    }
}
