<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\ManualInvoiceCategory;
use App\Helpers\FormatHelper;
use App\Models\Customer;
use App\Models\CustomerPackageChange;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\RevenueCategory;
use App\Models\RevenueSubcategory;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Ganti paket internet pelanggan aktif — upgrade/downgrade (ADHOC-68).
 *
 * ATURAN BERLAKU (ADHOC-333, 2026-11-28): docs/plan/billing/upgrade-downgrade/revisi-skema-upgrade-downgrade.md.
 * Ringkas: harga harian = harga paket / hari sebulan; hari ganti paket masih
 * paket lama; tagihan periode ini LUNAS → tidak disentuh, selisih upgrade =
 * Tagihan "Upgrade Paket" (TAG-…), kelebihan downgrade = deposit; BELUM lunas →
 * dihitung ulang di tagihan itu; tagihan Upgrade Paket belum lunas → ganti paket
 * diblok. Rumus di bawah ini (ADHOC-68 awal) tetap berlaku untuk mode
 * pascabayar.
 *
 * Tagihan BULAN DEPAN yang sudah terbit (ADHOC-346, 2026-12-01) ikut diproses
 * dengan prinsip yang sama, sebulan penuh paket baru — lihat
 * advancePeriodInvoices(). Tagihan bulan berjalan yang BELUM terbit tetap
 * tidak diprorate (usulan terbitkan otomatis ditolak user).
 *
 * Rumus tunggal (docs/plan/billing/upgrade-downgrade/analisa-upgrade-downgrade-paket.md §1/§3):
 *
 *     total_invoice_periode = max(0, subtotal_paket - discount) x (1 + ppn%)
 *     sisa_tagih            = max(0, total_invoice_periode - sudah_dibayar)
 *     deposit_baru          = max(0, sudah_dibayar - total_invoice_periode)
 *
 * `subtotal_paket` dijumlah per-segmen hari (n segmen kalau paket diganti
 * berkali-kali dalam satu periode) — lihat buildSegments(). Diskon & PPN
 * TIDAK diprorate, dikenakan sekali dari nilai `customer_service` terbaru.
 *
 * `customer_services.other_fee` SENGAJA TIDAK ikut ditagih di sini —
 * konsisten dengan fix 2026-09-14 (`CustomerController::store()`, CID
 * C1X4ARQ000004): kolom itu bukan komponen tagihan bulanan berulang, cuma
 * dipakai sekali di Tagihan Awal, dan `GenerateMonthlyInvoicesCommand` juga
 * tidak pernah membacanya. Draft rancangan awal ADHOC-68 sempat menyimpulkan
 * sebaliknya ("sama seperti `total_monthly_bill` sekarang") berdasarkan
 * `CustomerPackageService::change()` versi LAMA yang ternyata belum ikut
 * dibenerin di fix 09-14 — kesimpulan itu salah, jangan diulang.
 */
class CustomerPackageService
{
    public function __construct(
        private readonly CustomerBalanceService $balanceService,
        private readonly InvoiceItemBuilder $itemBuilder,
        private readonly InitialInvoiceService $initialInvoiceService,
        private readonly ManualCategoryInvoiceService $manualInvoices,
        private readonly InvoiceNumberGenerator $invoiceNumbers,
    ) {}

    /**
     * @throws InvalidArgumentException paket baru sama dengan yang berjalan
     * @throws RuntimeException layanan belum ada, atau upgrade diblok tunggakan
     */
    public function change(Customer $customer, InternetPackage $newPackage): CustomerService
    {
        $service = $customer->customerService;

        if (! $service) {
            throw new RuntimeException('Pelanggan belum punya layanan aktif — pakai form edit pelanggan untuk memilih paket pertama kali.');
        }

        if ($service->internet_package_id === $newPackage->id) {
            throw new InvalidArgumentException('Paket baru sama dengan paket yang sedang berjalan.');
        }

        $this->assertAdditionalDevicesWithinLimit($customer, $newPackage);

        $isUpgrade = (float) $newPackage->monthly_price > (float) $service->monthly_price;
        $currentPeriod = now()->format('Y-m');

        return DB::transaction(function () use ($customer, $service, $newPackage, $isUpgrade, $currentPeriod) {
            // Upgrade wajib lunasi tunggakan periode SEBELUMNYA dulu (§2.9).
            // Downgrade selalu boleh jalan — mengurangi beban tagihan pelanggan
            // ke depan, tidak ada alasan bisnis untuk diblok.
            if ($isUpgrade) {
                $this->assertNoOutstandingPreviousPeriod($customer);
            }

            $this->assertNoOpenPackageChangeSurcharge($service);

            $oldPackageId = $service->internet_package_id;
            $oldMonthlyPrice = (float) $service->monthly_price;

            // Invoice periode berjalan milik layanan ini dikunci dulu — race
            // dengan payment yang masuk bersamaan (recalculateFromPayments di
            // ujung method ini) harus konsisten satu sama lain.
            $invoice = Invoice::query()
                ->where('customer_service_id', $service->id)
                ->where('billing_period', $currentPeriod)
                ->whereIn('invoice_type', Invoice::SUBSCRIPTION_TYPES)
                ->where('invoice_status', '!=', InvoiceStatus::BATAL->value)
                ->lockForUpdate()
                ->first();

            $advanceInvoices = $this->advancePeriodInvoices($service, $currentPeriod, lock: true);

            $this->applyPackageToService($service, $newPackage);
            $customer->update(['internet_package_id' => $newPackage->id]);

            // Belum ada invoice periode berjalan (belum lewat tanggal generate,
            // atau baru aktivasi) — bulan berjalan tidak diprorate, efeknya
            // murni ke periode berikutnya, persis perilaku lama. Usulan
            // "terbitkan tagihan bulan berjalan otomatis lalu prorata" DITOLAK
            // user 2026-12-01 (berisiko bagi CS) — jangan ditambahkan diam-diam.
            // Tagihan BULAN DEPAN yang sudah terbit tetap diproses di bawah.
            if (! $invoice && $advanceInvoices->isEmpty()) {
                return $service->fresh();
            }

            $this->applyPackageChangeToInvoices(
                $customer, $service, $invoice, $advanceInvoices, $currentPeriod,
                $oldPackageId, $oldMonthlyPrice, $newPackage,
            );

            return $service->fresh();
        });
    }

    /**
     * `total_monthly_bill` SENGAJA TIDAK ikutkan `other_fee` (konsisten
     * dengan fix 2026-09-14 di `CustomerController::store()`) —
     * `other_fee` bukan komponen tagihan bulanan berulang, cuma dipakai
     * sekali di Tagihan Awal. `GenerateMonthlyInvoicesCommand` juga tidak
     * pernah membaca kolom ini. Versi lama method ini sempat menambahkannya
     * lagi di sini (bug regresi terhadap fix 09-14) — jangan diulang.
     */
    private function applyPackageToService(CustomerService $service, InternetPackage $newPackage): void
    {
        $downLabel = $newPackage->download_speed_mbps !== null ? $newPackage->download_speed_mbps.' Mbps' : null;
        $upLabel = $newPackage->upload_speed_mbps !== null ? $newPackage->upload_speed_mbps.' Mbps' : null;

        $monthlyPrice = (float) $newPackage->monthly_price;
        $discount = (float) ($service->discount ?? 0);
        $ppnPercent = (float) ($service->ppn ?? 0);

        $discountedPrice = Money::atLeastZero(Money::sub($monthlyPrice, $discount));
        $totalBill = $discountedPrice * (1 + $ppnPercent / 100);

        $service->update([
            'internet_package_id' => $newPackage->id,
            'package_name_snapshot' => $newPackage->name,
            'download_speed_snapshot' => $downLabel,
            'upload_speed_snapshot' => $upLabel,
            'monthly_price' => $monthlyPrice,
            'total_monthly_bill' => $totalBill,
        ]);
    }

    /**
     * Ganti paket (upgrade MAUPUN downgrade) diblok kalau jumlah perangkat
     * tambahan (AP/STB, dll. — `CustomerAdditionalDevice`) pelanggan melebihi
     * `max_additional_devices` paket baru. Downgrade adalah kasus utama di
     * sini karena limit paket yang lebih murah biasanya lebih kecil — guard
     * ini SENGAJA dipanggil di luar blok `if ($isUpgrade)` di atas.
     *
     * Public karena dipakai ulang di dua jalur LAIN yang juga bisa mengubah
     * `customer_services.internet_package_id` tanpa lewat `change()` di atas:
     * `CustomerController::update()` (form Edit Pelanggan) dan
     * `CustomerVerificationEditService::updatePackage()` (koreksi paket dari
     * layar Verifikasi). Jangan duplikasi logic ini — satu sumber kebenaran.
     */
    public function assertAdditionalDevicesWithinLimit(Customer $customer, InternetPackage $newPackage): void
    {
        $count = $customer->additionalDevices()->active()->count();

        if ($count > $newPackage->max_additional_devices) {
            throw new RuntimeException(
                "Ganti paket diblok — pelanggan punya {$count} perangkat tambahan, ".
                "melebihi batas {$newPackage->max_additional_devices} di paket \"{$newPackage->name}\". ".
                'Hapus perangkat tambahan dulu sebelum ganti paket.'
            );
        }
    }

    /**
     * Upgrade diblok kalau ada invoice `belum_dibayar`/`sebagian` di periode
     * SEBELUM bulan berjalan. Tunggakan periode berjalan sendiri (yang justru
     * sedang diproses ulang oleh prorate) bukan blocker — lihat §2.9.
     */
    private function assertNoOutstandingPreviousPeriod(Customer $customer): void
    {
        $piutang = Invoice::query()
            ->where('customer_id', $customer->id)
            ->piutang()
            ->orderBy('billing_period')
            ->first();

        if ($piutang) {
            throw new RuntimeException(
                "Upgrade paket diblok — pelanggan masih punya tunggakan {$piutang->invoice_number} ".
                "periode {$piutang->billing_period}. Lunasi dulu sebelum upgrade."
            );
        }
    }

    /**
     * Jendela hari yang di-tagih invoice periode berjalan ini + PEMBAGI
     * harga harian.
     *
     * BULANAN → sebulan kalender penuh (`billing_period`). AWAL → cuma dari
     * sehari SETELAH aktivasi sampai akhir bulan (hari aktivasi digratiskan,
     * konvensi legacy yang sama dipakai `InitialInvoiceService::calculate()`)
     * — hari sebelum aktivasi tidak pernah dipakai, jadi tidak boleh ditagih.
     *
     * Elemen ke-3 (pembagi) SELALU jumlah hari kalender bulan itu, juga untuk
     * AWAL — persis `InitialInvoiceService` (`prorateDays / daysInMonth ×
     * harga`). Dulu untuk AWAL pembaginya panjang jendela (mis. 3 hari),
     * jadi 3 hari ditagih harga paket SEBULAN penuh: kasus I00RQ000401
     * (2026-11-27) upgrade 138rb→150rb di hari aktivasi jadi 150.000/3×3 =
     * 150.000, sisa tagih 136.200 — padahal harusnya 150.000/30×3 = 15.000,
     * sisa 1.200. Rumus user (Skema-downgrade-dan-upgrade.md): harga harian =
     * harga paket / hari sebulan, tanpa pengecualian invoice AWAL. Jangan
     * dibalikin ke panjang jendela.
     *
     * @return array{0: Carbon, 1: Carbon, 2: int}
     */
    private function resolvePeriodWindow(Invoice $invoice): array
    {
        if ($invoice->invoice_type?->value !== InvoiceType::AWAL->value) {
            $start = Carbon::parse($invoice->billing_period.'-01')->startOfDay();
            $end = $start->copy()->endOfMonth()->startOfDay();

            return [$start, $end, $start->daysInMonth];
        }

        $issue = Carbon::parse($invoice->issue_date)->startOfDay();
        $daysInMonth = $issue->daysInMonth;
        $prorateDays = $daysInMonth - $issue->day;

        if ($prorateDays <= 0) {
            // Aktivasi di hari terakhir bulan — ditagih sebulan penuh (lihat
            // InitialInvoiceService), jadi jendelanya balik ke sebulan penuh.
            $start = $issue->copy()->startOfMonth();
        } else {
            $start = $issue->copy()->addDay();
        }

        $end = $issue->copy()->endOfMonth()->startOfDay();

        return [$start, $end, $daysInMonth];
    }

    /**
     * Nominal satu segmen prorata = harga paket / hari sebulan × hari,
     * DIBULATKAN ke rupiah — satu-satunya tempat rumus segmen dihitung
     * (total, jejak `prorate_*_amount`, pratinjau).
     *
     * Keputusan user 2026-12-01 (I1X13ARQ000001, TAG-20261201-001461:
     * 22.262.903,23): sen dari pembagian /31 memaksa kasir mengetik ",23" dan
     * salah ketik desimal ditolak. Dibulatkan per segmen (bukan totalnya)
     * supaya rincian per paket di tagihan/pratinjau tetap menjumlah persis ke
     * total. Sama dengan `InitialInvoiceService::calculate()` (`round()`).
     */
    private function segmentAmount(float $monthlyPrice, int $daysInPeriod, int $days): float
    {
        if ($days <= 0 || $daysInPeriod <= 0) {
            return 0.0;
        }

        return (float) round(($monthlyPrice / $daysInPeriod) * $days);
    }

    /**
     * Hari pertama paket baru ditagih = SEHARI SETELAH tanggal ganti paket.
     *
     * Rumus user (docs/plan/billing/upgrade-downgrade/revisi-skema-upgrade-downgrade.md,
     * 2026-11-28): upgrade tgl 27/11 → paket lama dipakai 27 hari (1–27),
     * paket baru cuma sisa hari bulan itu (28–30) → 4.600×27 + 5.000×3 =
     * 139.200. Hari ganti paket sendiri masih dihitung paket lama. Dulu hari
     * efektif = hari ganti paket itu sendiri (lama 26 hari, baru 4 hari) —
     * jangan dibalikin.
     *
     * Ganti paket di hari terakhir periode → tanggal efektif jatuh SESUDAH
     * `$periodEnd`, jadi segmen paket baru 0 hari: periode ini utuh paket
     * lama, harga baru berlaku mulai tagihan berikutnya. Invoice AWAL yang
     * jendelanya mulai sehari setelah aktivasi: ganti paket di hari aktivasi
     * → efektif = awal jendela (paket lama 0 hari).
     */
    private function resolveEffectiveDate(Carbon $periodStart, Carbon $periodEnd): Carbon
    {
        $effectiveDate = Carbon::tomorrow()->startOfDay();

        if ($effectiveDate->lt($periodStart)) {
            return $periodStart->copy();
        }

        if ($effectiveDate->gt($periodEnd)) {
            return $periodEnd->copy()->addDay();
        }

        return $effectiveDate;
    }

    /**
     * Ganti paket diblok (upgrade MAUPUN downgrade) selama masih ada Tagihan
     * "Upgrade Paket" (TAG-…) milik layanan ini yang belum lunas — keputusan user
     * 2026-11-28: ganti paket lagi wajib melunasi tagihan ganti paket
     * sebelumnya dulu. Tanpa guard ini selisih kedua dihitung terhadap tagihan
     * yang belum dibayar, dan pelanggan bisa menumpuk tagihan + deposit sekaligus.
     *
     * Dikenali lewat `customer_package_changes.surcharge_invoice_id`, BUKAN
     * teks `manual_subtype_name` — Tagihan Manual "Lainnya" buatan admin boleh saja
     * bernama mirip dan tidak boleh ikut memblok.
     *
     * Tagihan ACT/TAG periode berjalan yang belum dibayar SENGAJA tidak
     * memblok: itu jalur pascabayar (dihitung ulang di tagihan itu sendiri).
     */
    private function assertNoOpenPackageChangeSurcharge(CustomerService $service): void
    {
        $open = Invoice::query()
            ->whereIn('id', CustomerPackageChange::query()
                ->where('customer_service_id', $service->id)
                ->whereNotNull('surcharge_invoice_id')
                ->select('surcharge_invoice_id'))
            ->whereIn('invoice_status', [InvoiceStatus::BELUM_DIBAYAR->value, InvoiceStatus::SEBAGIAN->value])
            ->orderBy('id')
            ->first();

        if ($open) {
            throw new RuntimeException(
                "Ganti paket diblok — tagihan {$open->invoice_number} (selisih upgrade paket, sisa ".
                FormatHelper::rupiah($open->remaining_amount).') belum lunas. Lunasi dulu sebelum upgrade/downgrade lagi.'
            );
        }
    }

    /**
     * SATU-SATUNYA tempat rumus ganti paket dihitung — dipakai `change()`
     * (menulis DB) dan `previewChange()` (read-only) supaya pratinjau tidak
     * pernah menyimpang dari yang benar-benar disimpan. Dulu dua method itu
     * menyalin rumus masing-masing dan wajib "disamakan manual".
     *
     * Dua mode (keputusan user 2026-11-28, revisi-skema-upgrade-downgrade.md):
     *
     * - PRABAYAR — tagihan periode berjalan sudah LUNAS. Tagihan ACT/TAG itu
     *   TIDAK disentuh; yang dihitung cuma selisih total periode SETELAH ganti
     *   paket terhadap total periode SEBELUM ganti paket (`$prevSegments`,
     *   state riwayat tanpa perubahan ini). Selisih positif → Tagihan Upgrade Paket,
     *   negatif → deposit. Biaya aktivasi ada di kedua sisi sehingga saling
     *   hapus — pelanggan tidak pernah ditagih biaya aktivasi lagi.
     * - PASCABAYAR — belum dibayar / baru sebagian. Tagihan itu sendiri
     *   dihitung ulang (perilaku lama), sisa = total baru − yang sudah dibayar.
     *
     * @return array{
     *   days_in_period: int,
     *   effective_date: Carbon,
     *   days_new_used: int,
     *   segments: list<array{price: float, start: Carbon, end: Carbon, days: int, package_id: int}>,
     *   local_old: array{package_id: int, price: float, days: int},
     *   subtotal_paket: float,
     *   prev_subtotal_paket: float,
     *   modem_sale_amount: float,
     *   modem_sale_description: ?string,
     *   modem_sale_id: ?int,
     *   one_time_fees: float,
     *   discount: float,
     *   ppn_percent: float,
     *   total_invoice_periode: float,
     *   is_prepaid: bool,
     *   previously_paid: float,
     *   sisa_tagih: float,
     *   deposit_baru: float,
     * }
     */
    private function calculateChange(
        CustomerService $service,
        Invoice $invoice,
        string $currentPeriod,
        int $oldPackageId,
        float $oldMonthlyPrice,
        InternetPackage $newPackage,
    ): array {
        [$periodStart, $periodEnd, $daysInPeriod] = $this->resolvePeriodWindow($invoice);

        $effectiveDate = $this->resolveEffectiveDate($periodStart, $periodEnd);
        $daysNewUsed = $effectiveDate->gt($periodEnd) ? 0 : (int) $effectiveDate->diffInDays($periodEnd) + 1;

        $history = CustomerPackageChange::query()
            ->where('customer_service_id', $service->id)
            ->where('billing_period', $currentPeriod)
            ->orderBy('effective_date')
            ->orderBy('id')
            ->get();

        [$segments, $localOld] = $this->buildSegments(
            $history, $periodStart, $periodEnd, $oldPackageId, $oldMonthlyPrice, $effectiveDate, $newPackage,
        );

        // State periode SEBELUM perubahan ini: paket yang sedang berjalan
        // diteruskan sampai akhir periode (tanggal efektif = sesudah periode,
        // segmen paket baru 0 hari).
        [$prevSegments] = $this->buildSegments(
            $history, $periodStart, $periodEnd, $oldPackageId, $oldMonthlyPrice, $periodEnd->copy()->addDay(), $newPackage,
        );

        $sumSegments = fn (array $list) => Money::sum(array_map(
            fn (array $segment) => $this->segmentAmount($segment['price'], $daysInPeriod, $segment['days']),
            $list,
        ));

        $subtotalPaket = $sumSegments($segments);
        $prevSubtotalPaket = $sumSegments($prevSegments);

        // Biaya sekali-bayar yang sudah melekat di invoice AWAL (instalasi,
        // kabel, tiang, materai) TIDAK ikut diprorate — cuma porsi paket
        // internet yang berubah. Untuk invoice BULANAN, semua kolom ini nol.
        //
        // "Jual Modem" (ownership modem sewa/beli) WAJIB ikut di sini walau
        // tidak punya kolom di `invoices` — nominalnya cuma hidup di baris
        // `invoice_items`, jadi dibaca dari baris itu SEBELUM dibangun ulang.
        // Tanpa ini subtotal & daftar baris sama-sama kehilangan nominal modem
        // (invarian builder tetap lolos karena keduanya kompak salah), baris
        // "Jual Modem" lenyap, dan kalau invoice sudah lunas selisihnya malah
        // dikreditkan balik sebagai "deposit downgrade" — padahal modemnya
        // tetap milik pelanggan.
        $modemSaleAmount = $this->existingModemSaleAmount($invoice);

        $oneTimeFees = Money::sum([
            $invoice->extra_installation_fee ?? 0,
            $invoice->extra_cable_fee ?? 0,
            $invoice->extra_pole_fee ?? 0,
            $invoice->other_fee ?? 0,
            $modemSaleAmount,
        ]);

        $discount = (float) ($service->discount ?? 0);
        $ppnPercent = (float) ($service->ppn ?? 0);

        $totalFor = fn (float $paket) => Money::of(
            Money::atLeastZero(Money::sub(Money::add($paket, $oneTimeFees), $discount)) * (1 + $ppnPercent / 100)
        );

        $totalInvoicePeriode = $totalFor($subtotalPaket);
        $isPrepaid = $invoice->invoice_status === InvoiceStatus::LUNAS;

        // Prabayar: "yang sudah dibayar" = total periode sebelum ganti paket
        // (tagihan lunas + tagihan Upgrade Paket sebelumnya yang juga sudah lunas,
        // dijamin assertNoOpenPackageChangeSurcharge()). Pascabayar: uang yang
        // benar-benar sudah masuk ke tagihan ini.
        $previouslyPaid = $isPrepaid ? $totalFor($prevSubtotalPaket) : (float) $invoice->paid_amount;

        return [
            'days_in_period' => $daysInPeriod,
            'effective_date' => $effectiveDate,
            'days_new_used' => $daysNewUsed,
            'segments' => $segments,
            'local_old' => $localOld,
            'subtotal_paket' => $subtotalPaket,
            'prev_subtotal_paket' => $prevSubtotalPaket,
            'modem_sale_amount' => $modemSaleAmount,
            'modem_sale_description' => $this->existingModemSaleDescription($invoice),
            'modem_sale_id' => $this->existingModemSaleId($invoice),
            'one_time_fees' => $oneTimeFees,
            'discount' => $discount,
            'ppn_percent' => $ppnPercent,
            'total_invoice_periode' => $totalInvoicePeriode,
            'is_prepaid' => $isPrepaid,
            'previously_paid' => $previouslyPaid,
            'sisa_tagih' => Money::atLeastZero(Money::sub($totalInvoicePeriode, $previouslyPaid)),
            'deposit_baru' => Money::atLeastZero(Money::sub($previouslyPaid, $totalInvoicePeriode)),
        ];
    }

    /**
     * Terapkan ganti paket ke tagihan bulan berjalan (kalau ada) DAN tiap
     * tagihan bulan depan yang sudah terbit (ADHOC-346), lalu simpan jejak
     * `customer_package_changes` — satu baris per tagihan yang kena.
     *
     * Selisih upgrade dari semua tagihan LUNAS digabung ke SATU Tagihan
     * "Upgrade Paket" (aturan 6 — blokir selama belum lunas — tetap satu
     * tagihan, bukan n tagihan yang harus dilunasi satu per satu). Karena
     * itu tagihannya baru diterbitkan SETELAH semua periode dihitung, dan
     * baris jejak baru ditulis sesudahnya supaya `surcharge_invoice_id`-nya
     * langsung terisi.
     *
     * @param  Collection<int, Invoice>  $advanceInvoices
     */
    private function applyPackageChangeToInvoices(
        Customer $customer,
        CustomerService $service,
        ?Invoice $invoice,
        Collection $advanceInvoices,
        string $currentPeriod,
        int $oldPackageId,
        float $oldMonthlyPrice,
        InternetPackage $newPackage,
    ): void {
        $rows = [];
        $surchargeParts = [];

        if ($invoice) {
            [$row, $part, $changeLabel, $effectiveDate] = $this->applyCurrentPeriodChange(
                $customer, $service, $invoice, $currentPeriod, $oldPackageId, $oldMonthlyPrice, $newPackage,
            );
            $rows[] = $row;
            if ($part !== null) {
                $surchargeParts[] = $part;
            }
        } else {
            // Tanpa tagihan bulan berjalan, tanggal efektif tetap aturan 2
            // (besok) — cuma dipakai untuk keterangan & jejak; bulan depan
            // selalu sebulan penuh paket baru.
            $effectiveDate = Carbon::tomorrow()->startOfDay();
            $changeLabel = $this->packageChangeLabel(InternetPackage::find($oldPackageId), $oldMonthlyPrice, $newPackage, $effectiveDate);
        }

        foreach ($advanceInvoices as $advanceInvoice) {
            [$row, $part] = $this->applyAdvancePeriodChange(
                $customer, $service, $advanceInvoice, $oldPackageId, $oldMonthlyPrice, $newPackage, $effectiveDate, $changeLabel,
            );
            $rows[] = $row;
            if ($part !== null) {
                $surchargeParts[] = $part;
            }
        }

        $surchargeInvoiceId = $surchargeParts === []
            ? null
            : $this->issueSurchargeInvoice($customer, $surchargeParts, $changeLabel)->id;

        foreach ($rows as $row) {
            $hasSurcharge = $row['_has_surcharge'];
            unset($row['_has_surcharge']);

            CustomerPackageChange::create($row + [
                'surcharge_invoice_id' => $hasSurcharge ? $surchargeInvoiceId : null,
            ]);
        }
    }

    /**
     * Hasil `calculateChange()` untuk tagihan bulan berjalan (aturan 4/5).
     * Kembalian: baris jejak, bagian Tagihan Upgrade Paket (null kalau tidak
     * ada selisih), label paket lama → baru, tanggal efektif.
     *
     * @return array{0: array<string, mixed>, 1: ?array{period: string, amount: float, description: string}, 2: string, 3: Carbon}
     */
    private function applyCurrentPeriodChange(
        Customer $customer,
        CustomerService $service,
        Invoice $invoice,
        string $currentPeriod,
        int $oldPackageId,
        float $oldMonthlyPrice,
        InternetPackage $newPackage,
    ): array {
        $calc = $this->calculateChange($service, $invoice, $currentPeriod, $oldPackageId, $oldMonthlyPrice, $newPackage);

        $daysInPeriod = $calc['days_in_period'];
        $effectiveDate = $calc['effective_date'];
        $daysNewUsed = $calc['days_new_used'];
        $localOld = $calc['local_old'];
        $totalInvoicePeriode = $calc['total_invoice_periode'];
        $previouslyPaid = $calc['previously_paid'];

        $oldPackage = InternetPackage::find($localOld['package_id']);
        $changeLabel = $this->packageChangeLabel($oldPackage, $localOld['price'], $newPackage, $effectiveDate);

        $surchargePart = null;
        $depositMutationId = null;

        if ($calc['is_prepaid']) {
            // Tagihan ACT/TAG sudah lunas → TIDAK disentuh sama sekali.
            if (Money::greaterThan($calc['sisa_tagih'], 0)) {
                $segments = $this->segmentsDescription($calc['segments'], $daysInPeriod);
                $surchargePart = [
                    'period' => $currentPeriod,
                    'amount' => Money::of($calc['sisa_tagih']),
                    'description' => "Prorata periode {$currentPeriod}: {$segments} = "
                        .FormatHelper::rupiah($calc['subtotal_paket']).'; sudah dibayar untuk paket periode ini '
                        .FormatHelper::rupiah($calc['prev_subtotal_paket'])
                        .' → selisih '.FormatHelper::rupiah($calc['sisa_tagih']).'.',
                ];
            } elseif (Money::greaterThan($calc['deposit_baru'], 0)) {
                $depositMutationId = $this->balanceService->creditWithoutPayment(
                    $customer,
                    $calc['deposit_baru'],
                    $invoice->pop_id,
                    "Deposit downgrade {$changeLabel} — periode {$currentPeriod}, tagihan {$invoice->invoice_number} sudah lunas",
                )->id;
            }
        } else {
            $invoice->subtotal = Money::add($calc['subtotal_paket'], $calc['one_time_fees']);
            $invoice->internet_package_id = $newPackage->id;
            $invoice->total_amount = $totalInvoicePeriode;
            $invoice->save();

            $this->rebuildInvoiceItems(
                $invoice,
                $calc['subtotal_paket'],
                $currentPeriod,
                $calc['modem_sale_amount'],
                $calc['modem_sale_description'],
                $calc['modem_sale_id'],
                $this->segmentsDescription($calc['segments'], $daysInPeriod, $changeLabel),
            );

            $invoice->recalculateFromPayments();

            if (Money::greaterThan($calc['deposit_baru'], 0)) {
                $depositMutationId = $this->balanceService->creditWithoutPayment(
                    $customer,
                    $calc['deposit_baru'],
                    $invoice->pop_id,
                    "Deposit downgrade {$changeLabel} — periode {$currentPeriod}, tagihan {$invoice->invoice_number}",
                )->id;
            }
        }

        $row = [
            'customer_id' => $customer->id,
            'customer_service_id' => $service->id,
            'old_internet_package_id' => $localOld['package_id'],
            'new_internet_package_id' => $newPackage->id,
            'old_monthly_price' => $localOld['price'],
            'new_monthly_price' => (float) $newPackage->monthly_price,
            'billing_period' => $currentPeriod,
            'is_advance_period' => false,
            'effective_date' => $effectiveDate->toDateString(),
            'days_in_period' => $daysInPeriod,
            'days_old_used' => $localOld['days'],
            'days_new_used' => $daysNewUsed,
            'prorate_old_amount' => $this->segmentAmount($localOld['price'], $daysInPeriod, $localOld['days']),
            'prorate_new_amount' => $this->segmentAmount((float) $newPackage->monthly_price, $daysInPeriod, $daysNewUsed),
            'total_recomputed' => $totalInvoicePeriode,
            'previously_paid' => $previouslyPaid,
            'resulting_invoice_id' => $invoice->id,
            'deposit_mutation_id' => $depositMutationId,
            'created_by' => auth()->id(),
            '_has_surcharge' => $surchargePart !== null,
        ];

        return [$row, $surchargePart, $changeLabel, $effectiveDate];
    }

    /**
     * Tagihan AWAL/BULANAN periode SESUDAH bulan berjalan yang sudah terbit
     * (pelanggan bayar di muka, atau generate periode depan) — ADHOC-346.
     * Dulu tidak pernah dilihat ganti paket: upgrade membiarkan bulan depan
     * yang sudah lunas tetap harga lama (selisih tak pernah tertagih —
     * generator juga melewati periode yang tagihannya sudah ada), downgrade
     * tidak memberi deposit. BATAL & TAK_TERTAGIH bukan tagihan hidup.
     *
     * @return Collection<int, Invoice>
     */
    private function advancePeriodInvoices(CustomerService $service, string $currentPeriod, bool $lock = false): Collection
    {
        return Invoice::query()
            ->where('customer_service_id', $service->id)
            ->where('billing_period', '>', $currentPeriod)
            ->whereIn('invoice_type', Invoice::SUBSCRIPTION_TYPES)
            ->whereNotIn('invoice_status', [InvoiceStatus::BATAL->value, InvoiceStatus::TAK_TERTAGIH->value])
            ->orderBy('billing_period')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();
    }

    /**
     * Rumus satu tagihan bulan depan — aturan 7 + prinsip aturan 4/5
     * (revisi-skema-upgrade-downgrade.md, "Tagihan Bulan Depan yang Sudah
     * Terbit"). Bulan depan selalu SEBULAN PENUH paket baru: hari efektif
     * (besok) pasti sebelum periode itu mulai, jadi tidak ada prorata.
     *
     * "Sudah dibayar" untuk tagihan LUNAS = uang yang benar-benar masuk untuk
     * periode itu: `total_recomputed` jejak ganti paket TERAKHIR untuk tagihan
     * ini (tagihan + Tagihan Upgrade Paket yang dijamin sudah lunas oleh
     * assertNoOpenPackageChangeSurcharge(), atau dikurangi deposit downgrade),
     * kalau belum pernah ada jejak → `total_amount` tagihan itu.
     *
     * SENGAJA bukan "harga paket yang berjalan" seperti aturan 4 bulan
     * berjalan: data sebelum ADHOC-346 punya pelanggan yang sudah upgrade
     * tapi tagihan bulan depannya tetap harga lama TANPA jejak. Memakai harga
     * paket berjalan di situ memberi deposit downgrade dari uang yang tidak
     * pernah dibayar (review 2026-12-01). Dipakai `change()` dan
     * `previewChange()` — satu rumus.
     *
     * @return array{invoice: Invoice, billing_period: string, days_in_period: int, is_prepaid: bool, total_tagihan: float, total_baru: float, previously_paid: float, sisa_tagih: float, deposit_baru: float}
     */
    private function calculateAdvancePeriod(CustomerService $service, Invoice $invoice, InternetPackage $newPackage): array
    {
        $discount = (float) ($service->discount ?? 0);
        $ppnPercent = (float) ($service->ppn ?? 0);

        $totalBaru = Money::of(
            Money::atLeastZero(Money::sub((float) $newPackage->monthly_price, $discount)) * (1 + $ppnPercent / 100)
        );
        $isPrepaid = $invoice->invoice_status === InvoiceStatus::LUNAS;

        if ($isPrepaid) {
            $lastRecomputed = CustomerPackageChange::query()
                ->where('resulting_invoice_id', $invoice->id)
                ->latest('id')
                ->value('total_recomputed');

            $previouslyPaid = (float) ($lastRecomputed ?? $invoice->total_amount);
        } else {
            $previouslyPaid = (float) $invoice->paid_amount;
        }

        return [
            'invoice' => $invoice,
            'billing_period' => $invoice->billing_period,
            'days_in_period' => Carbon::parse($invoice->billing_period.'-01')->daysInMonth,
            'is_prepaid' => $isPrepaid,
            'total_tagihan' => (float) $invoice->total_amount,
            'total_baru' => $totalBaru,
            'previously_paid' => $previouslyPaid,
            'sisa_tagih' => Money::atLeastZero(Money::sub($totalBaru, $previouslyPaid)),
            'deposit_baru' => Money::atLeastZero(Money::sub($previouslyPaid, $totalBaru)),
        ];
    }

    /**
     * Terapkan `calculateAdvancePeriod()` ke satu tagihan bulan depan.
     * LUNAS → tagihan tidak disentuh (selisih → Tagihan Upgrade Paket,
     * kelebihan → deposit). Belum lunas → dihitung ulang ke harga paket baru.
     *
     * Baris jejaknya memakai tanggal efektif ASLI (sebelum periode itu
     * mulai) — `buildSegments()` menjepitnya ke awal periode, jadi kalau
     * paket diganti lagi saat bulan itu jadi bulan berjalan, prorata tetap
     * benar (paket baru sebulan penuh sejak hari pertama).
     *
     * @return array{0: array<string, mixed>, 1: ?array{period: string, amount: float, description: string}}
     */
    private function applyAdvancePeriodChange(
        Customer $customer,
        CustomerService $service,
        Invoice $invoice,
        int $oldPackageId,
        float $oldMonthlyPrice,
        InternetPackage $newPackage,
        Carbon $effectiveDate,
        string $changeLabel,
    ): array {
        $calc = $this->calculateAdvancePeriod($service, $invoice, $newPackage);
        $period = $calc['billing_period'];
        $newPrice = (float) $newPackage->monthly_price;

        $surchargePart = null;
        $depositMutationId = null;

        if ($calc['is_prepaid']) {
            if (Money::greaterThan($calc['sisa_tagih'], 0)) {
                $surchargePart = [
                    'period' => $period,
                    'amount' => Money::of($calc['sisa_tagih']),
                    'description' => "Periode {$period} (tagihan {$invoice->invoice_number} sudah dibayar di muka): "
                        ."{$newPackage->name} sebulan penuh ".FormatHelper::rupiah($calc['total_baru'])
                        .'; sudah dibayar '.FormatHelper::rupiah($calc['previously_paid'])
                        .' → selisih '.FormatHelper::rupiah($calc['sisa_tagih']).'.',
                ];
            } elseif (Money::greaterThan($calc['deposit_baru'], 0)) {
                $depositMutationId = $this->balanceService->creditWithoutPayment(
                    $customer,
                    $calc['deposit_baru'],
                    $invoice->pop_id,
                    "Deposit downgrade {$changeLabel} — periode {$period}, tagihan {$invoice->invoice_number} sudah dibayar di muka",
                )->id;
            }
        } else {
            $invoice->subtotal = $newPrice;
            $invoice->internet_package_id = $newPackage->id;
            $invoice->total_amount = $calc['total_baru'];
            $invoice->save();

            $this->rebuildInvoiceItems(
                $invoice,
                $newPrice,
                $period,
                packageDescription: "Langganan {$period} {$newPackage->name} sebulan penuh (ganti paket {$changeLabel})",
            );

            $invoice->recalculateFromPayments();

            if (Money::greaterThan($calc['deposit_baru'], 0)) {
                $depositMutationId = $this->balanceService->creditWithoutPayment(
                    $customer,
                    $calc['deposit_baru'],
                    $invoice->pop_id,
                    "Deposit downgrade {$changeLabel} — periode {$period}, tagihan {$invoice->invoice_number}",
                )->id;
            }
        }

        $row = [
            'customer_id' => $customer->id,
            'customer_service_id' => $service->id,
            'old_internet_package_id' => $oldPackageId,
            'new_internet_package_id' => $newPackage->id,
            'old_monthly_price' => $oldMonthlyPrice,
            'new_monthly_price' => $newPrice,
            'billing_period' => $period,
            'is_advance_period' => true,
            'effective_date' => $effectiveDate->toDateString(),
            'days_in_period' => $calc['days_in_period'],
            'days_old_used' => 0,
            'days_new_used' => $calc['days_in_period'],
            'prorate_old_amount' => 0,
            'prorate_new_amount' => Money::of($newPrice),
            'total_recomputed' => $calc['total_baru'],
            'previously_paid' => $calc['previously_paid'],
            'resulting_invoice_id' => $invoice->id,
            'deposit_mutation_id' => $depositMutationId,
            'created_by' => auth()->id(),
            '_has_surcharge' => $surchargePart !== null,
        ];

        return [$row, $surchargePart];
    }

    /**
     * Tagihan "Upgrade Paket" untuk selisih upgrade dari tagihan yang sudah
     * lunas — bulan berjalan (aturan 4) dan/atau bulan depan yang sudah
     * dibayar di muka (ADHOC-346), SATU tagihan per aksi ganti paket dengan
     * satu baris rincian per periode. Lewat `ManualCategoryInvoiceService`
     * (jalur Tagihan Manual yang sama dengan form /invoices/create) supaya
     * kolom manual & kwitansinya identik. Nomornya `TAG-…` (deret Tagihan
     * Bulanan, keputusan user 2026-11-28 — awalnya `OTH-…`), lihat
     * `InvoiceNumberGenerator::nextForPackageChange()`.
     *
     * Barisnya kategori Jasa Layanan Internet / Prorata — pendapatan ini
     * memang langganan internet, bukan "lain-lain"; laporan per kategori
     * pendapatan tetap benar. Keterangan paket lama → baru + harga paket
     * ditulis di `description` tagihan (rincian lengkap) dan baris item.
     *
     * @param  non-empty-list<array{period: string, amount: float, description: string}>  $parts
     */
    private function issueSurchargeInvoice(Customer $customer, array $parts, string $changeLabel): Invoice
    {
        $amount = Money::sum(array_column($parts, 'amount'));

        $description = "Upgrade paket {$changeLabel}. ".implode(' ', array_column($parts, 'description'));
        if (count($parts) > 1) {
            $description .= ' Total selisih '.FormatHelper::rupiah($amount).'.';
        }

        $surcharge = $this->manualInvoices->issue(
            $customer,
            ManualInvoiceCategory::LAINNYA,
            'Upgrade Paket',
            $description,
            $amount,
            auth()->id(),
            $this->invoiceNumbers->nextForPackageChange(now()->toDateString()),
        );

        $this->itemBuilder->rebuildFor($surcharge, array_map(fn (array $part) => [
            'category_code' => RevenueCategory::CODE_JASA_LAYANAN_INTERNET,
            'subcategory_code' => RevenueSubcategory::CODE_PRORATA,
            'description' => mb_strimwidth("Selisih upgrade {$changeLabel} — periode {$part['period']}", 0, 255, '…'),
            'amount' => $part['amount'],
        ], $parts));

        return $surcharge;
    }

    /**
     * "Net138 (Rp 138.000/bln) → Net150 (Rp 150.000/bln), efektif 29/11/2026"
     * — keterangan paket lama → baru + harga paket (permintaan user
     * 2026-11-28), dipakai di tagihan Upgrade Paket, baris item, dan keterangan deposit.
     */
    private function packageChangeLabel(?InternetPackage $oldPackage, float $oldPrice, InternetPackage $newPackage, Carbon $effectiveDate): string
    {
        $oldName = $oldPackage?->name ?? 'Paket lama';

        return "{$oldName} (".FormatHelper::rupiah($oldPrice).'/bln) → '
            ."{$newPackage->name} (".FormatHelper::rupiah($newPackage->monthly_price).'/bln), efektif '
            .$effectiveDate->format('d/m/Y');
    }

    /**
     * "Net138 27 hr × Rp 4.600 + Net150 3 hr × Rp 5.000" — rincian hari per
     * paket. Segmen 0 hari dilewati.
     *
     * @param  list<array{price: float, days: int, package_id: int}>  $segments
     */
    private function segmentsDescription(array $segments, int $daysInPeriod, ?string $suffix = null): string
    {
        $names = InternetPackage::query()
            ->whereIn('id', array_unique(array_column($segments, 'package_id')))
            ->pluck('name', 'id');

        $parts = [];
        foreach ($segments as $segment) {
            if ($segment['days'] <= 0) {
                continue;
            }

            $parts[] = ($names[$segment['package_id']] ?? 'Paket').' '.$segment['days'].' hr × '
                .FormatHelper::rupiah($segment['price'] / $daysInPeriod);
        }

        $text = implode(' + ', $parts);

        return $suffix ? "{$text} (ganti paket {$suffix})" : $text;
    }

    /**
     * Tulis ulang `invoice_items` supaya rincian tagihan ikut nyambung
     * dengan `subtotal` baru hasil prorate — tanpa ini, Detail Tagihan &
     * kwitansi tetap nampilin baris nominal lama walau totalnya sudah
     * berubah (`InvoiceItemBuilder::assertMatchesSubtotal()` bakal langsung
     * ketauan kalau jumlahnya menyimpang, jadi baris ini WAJIB persis sama
     * dengan `$invoice->subtotal` yang baru saja di-set).
     *
     * BULANAN cuma satu baris (langganan). AWAL pakai `InitialInvoiceService::lineSpecs()`
     * yang sama dipakai saat invoice ini pertama kali terbit — biaya sekali-bayar
     * (instalasi/kabel/tiang/materai) diambil dari kolom invoice yang sudah ada,
     * cuma porsi `prorate_amount`-nya yang diganti dengan `$subtotalPaket` baru.
     * Nominal "Jual Modem" tidak punya kolom invoice, jadi dioper dari
     * `existingModemSaleAmount()` yang dibaca sebelum baris lama dihapus.
     * Keterangannya (merek/model/SN, rancangan 2026-10-31 §3) ikut dioper
     * lewat `existingModemSaleDescription()` dengan alasan yang sama —
     * tanpa ini, ganti paket menimpa baris "Jual Modem" jadi `description`
     * kosong walau invoice-nya pertama kali terbit dengan keterangan lengkap.
     *
     * `$packageDescription` = rincian hari per paket + paket lama → baru +
     * harga (permintaan user 2026-11-28) — menggantikan teks generik baris
     * langganan, supaya Detail Tagihan jelas kenapa nominalnya berubah.
     */
    private function rebuildInvoiceItems(Invoice $invoice, float $subtotalPaket, string $billingPeriod, float $modemSaleAmount = 0.0, ?string $modemSaleDescription = null, ?int $modemSaleId = null, ?string $packageDescription = null): void
    {
        $packageDescription = $packageDescription !== null ? mb_strimwidth($packageDescription, 0, 255, '…') : null;

        if ($invoice->invoice_type?->value === InvoiceType::AWAL->value) {
            $billing = [
                'prorate_amount' => $subtotalPaket,
                'extra_installation_fee' => (float) ($invoice->extra_installation_fee ?? 0),
                'extra_cable_fee' => (float) ($invoice->extra_cable_fee ?? 0),
                'extra_pole_fee' => (float) ($invoice->extra_pole_fee ?? 0),
                'other_fee' => (float) ($invoice->other_fee ?? 0),
                'modem_sale_amount' => $modemSaleAmount,
                'modem_sale_description' => $modemSaleDescription,
                'modem_sale_id' => $modemSaleId,
            ];

            $lines = $this->initialInvoiceService->lineSpecs($billing);
            if ($packageDescription !== null) {
                // Baris pertama lineSpecs() = prorata paket (lihat InitialInvoiceService).
                $lines[0]['description'] = $packageDescription;
            }

            $this->itemBuilder->rebuildFor($invoice, $lines);

            return;
        }

        $this->itemBuilder->rebuildFor($invoice, [[
            'category_code' => RevenueCategory::CODE_JASA_LAYANAN_INTERNET,
            'subcategory_code' => RevenueSubcategory::CODE_LANGGANAN_BULANAN,
            'description' => $packageDescription ?? "Langganan {$billingPeriod} (prorata ganti paket)",
            'amount' => $subtotalPaket,
        ]]);
    }

    /**
     * Nominal baris "Jual Modem" yang SAAT INI ditagih invoice ini.
     *
     * Sumbernya baris `invoice_items` invoice itu sendiri — bukan
     * `inventory_serial_sales`, karena ledger penjualan bisa berisi banyak
     * baris per pelanggan (tukar modem dsb.) dan tidak terikat ke invoice
     * tertentu. Hanya AWAL yang pernah membawa baris ini; BULANAN selalu 0.
     */
    private function existingModemSaleAmount(Invoice $invoice): float
    {
        if ($invoice->invoice_type?->value !== InvoiceType::AWAL->value) {
            return 0.0;
        }

        return Money::sum(
            $invoice->items()
                ->whereHas('subcategory', fn ($query) => $query->where('code', 'jual_modem'))
                ->pluck('amount')
                ->all()
        );
    }

    /**
     * Keterangan baris "Jual Modem" yang SAAT INI tertulis di invoice ini —
     * pasangan `existingModemSaleAmount()` di atas, alasan sama (rancangan
     * 2026-10-31 §3): baris dihapus-tulis-ulang tiap ganti paket, jadi
     * keterangannya harus dibaca sebelum baris lama hilang.
     */
    private function existingModemSaleDescription(Invoice $invoice): ?string
    {
        if ($invoice->invoice_type?->value !== InvoiceType::AWAL->value) {
            return null;
        }

        return $invoice->items()
            ->whereHas('subcategory', fn ($query) => $query->where('code', 'jual_modem'))
            ->value('description');
    }

    /**
     * Penaut `inventory_serial_sale_id` yang SAAT INI tertulis di invoice ini
     * (rancangan 2026-10-31 §5) — pasangan `existingModemSaleAmount()` /
     * `existingModemSaleDescription()` di atas, alasan sama: harus dibaca
     * sebelum baris lama dihapus, atau laporan rekonsiliasi kehilangan
     * penautnya tiap kali pelanggan ganti paket.
     */
    private function existingModemSaleId(Invoice $invoice): ?int
    {
        if ($invoice->invoice_type?->value !== InvoiceType::AWAL->value) {
            return null;
        }

        return $invoice->items()
            ->whereHas('subcategory', fn ($query) => $query->where('code', 'jual_modem'))
            ->value('inventory_serial_sale_id');
    }

    /**
     * Rekonstruksi seluruh segmen paket dalam periode ini dari riwayat
     * `customer_package_changes` + segmen baru yang baru terjadi — dipakai
     * jumlah total (§2.8, n-segmen), BUKAN cuma "paket sekarang vs sebelumnya".
     *
     * `package_id` per segmen SENGAJA ikut disimpan walau
     * `recomputeInvoiceForPackageChange()` cuma pakai `price`/`days` — dipakai
     * `previewChange()` buat kasih label nama paket di breakdown pratinjau
     * (lihat docs/plan/billing/upgrade-downgrade/Skema-downgrade-dan-upgrade.md).
     *
     * @param  Collection<int, CustomerPackageChange>  $history
     * @return array{0: list<array{price: float, start: Carbon, end: Carbon, days: int, package_id: int}>, 1: array{package_id: int, price: float, days: int}}
     */
    private function buildSegments(
        Collection $history,
        Carbon $periodStart,
        Carbon $periodEnd,
        int $oldPackageId,
        float $oldMonthlyPrice,
        Carbon $effectiveDate,
        InternetPackage $newPackage,
    ): array {
        $segments = [];

        // Baris jejak tagihan bulan depan (ADHOC-346, `is_advance_period`)
        // menyimpan tanggal efektif ASLI yang jatuh SEBELUM periode ini mulai.
        // Tanpa dijepit ke awal periode, segmen paket itu ikut menghitung
        // hari-hari bulan sebelumnya.
        $effectiveOf = function (CustomerPackageChange $change) use ($periodStart): Carbon {
            $date = Carbon::parse($change->effective_date)->startOfDay();

            return $date->lt($periodStart) ? $periodStart->copy() : $date;
        };

        $addSegment = function (float $price, Carbon $start, Carbon $end, int $packageId) use (&$segments) {
            $days = $end->gte($start) ? $start->diffInDays($end) + 1 : 0;
            $segments[] = ['price' => $price, 'start' => $start, 'end' => $end, 'days' => $days, 'package_id' => $packageId];
        };

        if ($history->isEmpty()) {
            $localOldStart = $periodStart;
            $localOldPackageId = $oldPackageId;
            $localOldPrice = $oldMonthlyPrice;
        } else {
            $first = $history->first();
            $addSegment((float) $first->old_monthly_price, $periodStart, $effectiveOf($first)->subDay(), $first->old_internet_package_id);

            for ($i = 0; $i < $history->count() - 1; $i++) {
                $current = $history[$i];
                $next = $history[$i + 1];
                $addSegment(
                    (float) $current->new_monthly_price,
                    $effectiveOf($current),
                    $effectiveOf($next)->subDay(),
                    $current->new_internet_package_id,
                );
            }

            $last = $history->last();
            $localOldStart = $effectiveOf($last);
            $localOldPackageId = $last->new_internet_package_id;
            $localOldPrice = (float) $last->new_monthly_price;
        }

        // Segmen lokal paket yang baru saja "ditutup" oleh perubahan ini.
        $addSegment($localOldPrice, $localOldStart, $effectiveDate->copy()->subDay(), $localOldPackageId);
        $localOldDays = $effectiveDate->copy()->subDay()->gte($localOldStart)
            ? $localOldStart->diffInDays($effectiveDate->copy()->subDay()) + 1
            : 0;

        // Segmen paket baru, dari hari efektif sampai akhir periode.
        $addSegment((float) $newPackage->monthly_price, $effectiveDate, $periodEnd, $newPackage->id);

        return [$segments, [
            'package_id' => $localOldPackageId,
            'price' => $localOldPrice,
            'days' => $localOldDays,
        ]];
    }

    /**
     * Pratinjau breakdown prorate TANPA menulis apa pun ke DB — dipakai
     * form "Ganti Paket" buat nunjukin rincian "Prorate Paket Lama + Prorate
     * Paket Baru" SEBELUM admin klik Simpan (laporan user 2026-11-02).
     *
     * Rumusnya dari `calculateChange()` yang SAMA dengan `change()` — dulu
     * disalin terpisah dan wajib disamakan manual. Guard tagihan Upgrade Paket terbuka ikut
     * dijalankan supaya pratinjau langsung menampilkan alasan blokirnya.
     *
     * `is_prepaid` true → tagihan periode ini sudah lunas dan tidak disentuh:
     * `sisa_tagih` terbit sebagai Tagihan "Upgrade Paket" (TAG-…), `deposit_baru`
     * jadi saldo. `previously_paid` = total periode sebelum ganti paket.
     *
     * `advance_periods` = tagihan bulan depan yang sudah terbit & ikut kena
     * (ADHOC-346); `surcharge_total` = total Tagihan Upgrade Paket yang akan
     * terbit dari SEMUA periode (bulan berjalan + bulan depan).
     *
     * @return array{
     *   advance_periods: list<array{billing_period: string, invoice_number: string, is_prepaid: bool, total_tagihan: float, total_baru: float, previously_paid: float, sisa_tagih: float, deposit_baru: float}>,
     *   advance_deposit_total: float,
     *   surcharge_total: float,
     *   has_current_invoice: bool,
     *   is_upgrade: bool,
     *   is_prepaid: bool,
     *   billing_period: string,
     *   invoice_number: ?string,
     *   days_in_period: int,
     *   segments: list<array{package_name: string, days: int, monthly_price: float, amount: float}>,
     *   subtotal_paket: float,
     *   one_time_fees: float,
     *   discount: float,
     *   ppn_percent: float,
     *   total_invoice_periode: ?float,
     *   previously_paid: float,
     *   paket_sudah_dibayar: ?float,
     *   sisa_tagih: ?float,
     *   deposit_baru: ?float,
     * }
     */
    public function previewChange(Customer $customer, InternetPackage $newPackage): array
    {
        $service = $customer->customerService;

        if (! $service) {
            throw new RuntimeException('Pelanggan belum punya layanan aktif.');
        }

        $this->assertNoOpenPackageChangeSurcharge($service);

        $isUpgrade = (float) $newPackage->monthly_price > (float) $service->monthly_price;
        $currentPeriod = now()->format('Y-m');

        $invoice = Invoice::query()
            ->where('customer_service_id', $service->id)
            ->where('billing_period', $currentPeriod)
            ->whereIn('invoice_type', Invoice::SUBSCRIPTION_TYPES)
            ->where('invoice_status', '!=', InvoiceStatus::BATAL->value)
            ->first();

        // Tagihan bulan depan yang sudah terbit (ADHOC-346) — rumus yang
        // SAMA dengan change(), tanpa lock & tanpa menulis.
        $advance = $this->advancePeriodInvoices($service, $currentPeriod)
            ->map(fn (Invoice $advanceInvoice) => $this->calculateAdvancePeriod(
                $service, $advanceInvoice, $newPackage,
            ))
            ->values();

        $advanceOut = [
            'advance_periods' => $advance->map(fn (array $calc) => [
                'billing_period' => $calc['billing_period'],
                'invoice_number' => $calc['invoice']->invoice_number,
                'is_prepaid' => $calc['is_prepaid'],
                'total_tagihan' => $calc['total_tagihan'],
                'total_baru' => $calc['total_baru'],
                'previously_paid' => $calc['previously_paid'],
                'sisa_tagih' => $calc['sisa_tagih'],
                'deposit_baru' => $calc['deposit_baru'],
            ])->all(),
            'advance_deposit_total' => Money::sum($advance->pluck('deposit_baru')->all()),
        ];
        $advanceSurcharge = Money::sum($advance->where('is_prepaid', true)->pluck('sisa_tagih')->all());

        if (! $invoice) {
            return $advanceOut + [
                // Total Tagihan "Upgrade Paket" yang akan terbit (semua periode).
                'surcharge_total' => $advanceSurcharge,
                'has_current_invoice' => false,
                'is_upgrade' => $isUpgrade,
                'is_prepaid' => false,
                'billing_period' => $currentPeriod,
                'invoice_number' => null,
                'days_in_period' => 0,
                'segments' => [],
                'subtotal_paket' => 0.0,
                'one_time_fees' => 0.0,
                'discount' => (float) ($service->discount ?? 0),
                'ppn_percent' => (float) ($service->ppn ?? 0),
                'total_invoice_periode' => null,
                'previously_paid' => 0.0,
                'paket_sudah_dibayar' => null,
                'sisa_tagih' => null,
                'deposit_baru' => null,
            ];
        }

        $calc = $this->calculateChange(
            $service, $invoice, $currentPeriod,
            $service->internet_package_id, (float) $service->monthly_price, $newPackage,
        );

        $daysInPeriod = $calc['days_in_period'];
        $packageNames = InternetPackage::query()
            ->whereIn('id', array_unique(array_column($calc['segments'], 'package_id')))
            ->pluck('name', 'id');

        $segmentsOut = array_values(array_filter(array_map(function (array $segment) use ($daysInPeriod, $packageNames) {
            if ($segment['days'] <= 0) {
                return null;
            }

            return [
                'package_name' => $packageNames[$segment['package_id']] ?? 'Paket tidak diketahui',
                'days' => $segment['days'],
                'monthly_price' => $segment['price'],
                'amount' => $this->segmentAmount($segment['price'], $daysInPeriod, $segment['days']),
            ];
        }, $calc['segments'])));

        return $advanceOut + [
            'surcharge_total' => Money::add($calc['is_prepaid'] ? $calc['sisa_tagih'] : 0, $advanceSurcharge),
            'has_current_invoice' => true,
            'is_upgrade' => $isUpgrade,
            'is_prepaid' => $calc['is_prepaid'],
            'billing_period' => $currentPeriod,
            'invoice_number' => $invoice->invoice_number,
            'days_in_period' => $daysInPeriod,
            'segments' => $segmentsOut,
            'subtotal_paket' => $calc['subtotal_paket'],
            'one_time_fees' => $calc['one_time_fees'],
            'discount' => $calc['discount'],
            'ppn_percent' => $calc['ppn_percent'],
            'total_invoice_periode' => $calc['total_invoice_periode'],
            'previously_paid' => $calc['previously_paid'],
            // Porsi PAKET yang sudah dibayar (prabayar) — biar admin lihat asal
            // selisih: total paket baru − ini = tagihan Upgrade Paket / deposit.
            'paket_sudah_dibayar' => $calc['is_prepaid'] ? $calc['prev_subtotal_paket'] : null,
            'sisa_tagih' => $calc['sisa_tagih'],
            'deposit_baru' => $calc['deposit_baru'],
        ];
    }
}
