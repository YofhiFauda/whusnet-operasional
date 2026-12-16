<?php

namespace App\Services;

use App\Enums\BillingSegment;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentPeriodType;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PeriodClosing;
use App\Models\Pop;
use App\Models\User;
use App\Support\BookPeriod;
use App\Support\Money;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Laporan Bulanan Admin Collector (ADHOC-90) — pengganti spreadsheet manual
 * `docs/plan/billing/LAPORAN ADMIN COLLECTOR 2026_DIAH.xlsx`.
 *
 * Satu baris = satu Region region/pusat; POP dilipat ke induknya. Empat blok:
 * Tagihan, Piutang Bulan Lalu, Pelanggan, Uang Diterima.
 *
 * SEMUA rumus kolom ada di sini dan cuma di sini. Judul kolom di template
 * lama ambigu ("JuliTerkiri", "dimuka"), jadi rumus ini adalah tafsiran yang
 * harus dicocokkan dengan angka Excel — kalau berubah, cukup ubah satu tempat.
 * Definisi lengkap: docs/billing-pembayaran/README.md § Laporan Bulanan Admin Collector.
 *
 * Dua basis yang sengaja dicampur, jangan diratakan:
 *  - Blok 1–3 = basis TAGIHAN (invoice), dihitung "per akhir bulan P": bayar
 *    yang dihitung hanya `payment_date` < awal bulan berikutnya, supaya hasil
 *    hitung ulang periode lama sama dengan snapshot yang dibekukan saat tutup.
 *  - Blok 4 = basis KAS (`payment_date` di dalam P), sama seperti
 *    `/reports/payments` — uang piutang yang baru dibayar bulan ini masuk bulan ini.
 */
class CollectorMonthlyReportService
{
    /**
     * Batas bawah/atas setengah-terbuka [awal, awal bulan berikutnya) sebagai
     * string tanggal polos. Sengaja BUKAN Carbon/endOfDay: kolom `payment_date`
     * bertipe date, dan di sqlite nilainya bisa tersimpan 'Y-m-d' atau
     * 'Y-m-d 00:00:00' — perbandingan string dengan batas 'Y-m-d' benar untuk
     * keduanya, sedangkan `<= '2026-08-31 23:59:59'` atau `< '2026-08-01 00:00:00'`
     * salah menggolongkan tanggal yang persis di batas.
     *
     * @return array{0: string, 1: string}
     */
    public static function bounds(string $period): array
    {
        $start = self::parsePeriod($period);

        return [$start->toDateString(), $start->copy()->addMonth()->toDateString()];
    }

    /**
     * Payment dianggap sah PER TANGGAL `$asOf`: VALID, atau dikembalikan
     * (`ditolak`) pada/sesudah `$asOf`.
     *
     * Kenapa bukan `payment_status = valid` saja: sejak tutup buku permanen,
     * pembayaran bulan terkunci yang dikembalikan belakangan TIDAK boleh
     * menggeser angka bulan itu — di bulan itu uangnya memang (salah) tercatat
     * diterima. Pengembaliannya dibukukan di bulan terjadinya, sebagai kolom
     * `dikembalikan` Blok 4. Tanpa filter ini hitung-ulang bulan lama menyimpang
     * dari snapshot dan piutang pembuka bulan berikutnya tak lagi nyambung
     * dengan penutupan bulan sebelumnya.
     *
     * Baris legacy `ditolak` tanpa `rejected_at` → tidak pernah dihitung.
     */
    private static function countedAsOf(string $asOf, string $table = ''): Closure
    {
        $col = fn (string $column) => $table === '' ? $column : "{$table}.{$column}";

        return fn ($q) => $q->where($col('payment_status'), PaymentStatus::VALID->value)
            ->orWhere(fn ($reversed) => $reversed
                ->where($col('payment_status'), PaymentStatus::DITOLAK->value)
                ->where($col('rejected_at'), '>=', $asOf));
    }

    /**
     * Invoice yang BUKAN sedang dihapus buku pada tanggal `$asOf` (awal periode):
     * belum pernah dihapus buku, dihapus buku pada/sesudah `$asOf`, atau sudah
     * dipulihkan sebelum `$asOf`. Pola sama `countedAsOf()` — "sah per tanggal".
     *
     * Kenapa: hapus buku periode terkunci yang dikembalikan belakangan (opsi A2,
     * ADHOC-105) tidak boleh menggeser angka bulan hapus bukunya — di bulan itu
     * hapus bukunya memang berlaku (`tak_tertagih` memakai syarat sejenis:
     * `write_off_reversed_at` null atau `>=` awal bulan berikutnya). Pemulihannya
     * dibukukan di bulan terjadinya (kolom `tak_tertagih_dipulihkan`). Hapus buku
     * yang dibatalkan di periode berjalan mengosongkan kolomnya, jadi tidak
     * pernah ikut hitungan ini.
     *
     * Ditulis eksplisit, BUKAN `whereNot()`: `written_off_at` NULL (invoice
     * biasa) membuat NOT(NULL) bernilai NULL di SQL dan barisnya ikut terbuang.
     */
    private static function notWrittenOffAsOf(string $asOf, string $table = ''): Closure
    {
        $col = fn (string $column) => $table === '' ? $column : "{$table}.{$column}";

        return fn ($q) => $q->whereNull($col('written_off_at'))
            ->orWhere($col('written_off_at'), '>=', $asOf)
            ->orWhere(fn ($reversed) => $reversed
                ->whereNotNull($col('write_off_reversed_at'))
                ->where($col('write_off_reversed_at'), '<', $asOf));
    }

    /**
     * Segmen (Home/Bisnis) untuk query yang SUDAH join `invoices` dengan alias
     * `$alias`. Dipakai juga untuk LEFT JOIN: pembayaran tanpa tagihan
     * (`$alias.id` NULL) dihitung Home — Home = semua yang bukan Bisnis, supaya
     * Home + Bisnis = total laporan sebelum dipisah (BillingSegment).
     */
    private static function invoiceInSegment(BillingSegment $segment, string $alias): Closure
    {
        return $segment === BillingSegment::BISNIS
            ? fn ($q) => $q->where("{$alias}.segment", BillingSegment::BISNIS->value)
            : fn ($q) => $q->whereNull("{$alias}.id")->orWhere("{$alias}.segment", BillingSegment::HOME->value);
    }

    /**
     * Segmen untuk query yang cuma membaca `payments` (tanpa join invoices):
     * ikut segmen tagihan yang dibayarnya lewat subquery korelasi. Home =
     * TIDAK membayar tagihan Bisnis (termasuk pembayaran tanpa tagihan) —
     * sama persis dengan `invoiceInSegment()` di atas.
     */
    private static function paymentInSegment(BillingSegment $segment, string $paymentTable = 'payments'): Closure
    {
        $bisnisInvoice = fn ($q) => $q->select(DB::raw(1))
            ->from('invoices as seg_i')
            ->whereColumn('seg_i.id', "{$paymentTable}.invoice_id")
            ->where('seg_i.segment', BillingSegment::BISNIS->value);

        return $segment === BillingSegment::BISNIS
            ? fn ($q) => $q->whereExists($bisnisInvoice)
            : fn ($q) => $q->whereNotExists($bisnisInvoice);
    }

    public static function parsePeriod(string $period): Carbon
    {
        $start = Carbon::createFromFormat('!Y-m', $period);

        if ($start === false || $start->format('Y-m') !== $period) {
            throw ValidationException::withMessages(['period' => 'Format periode harus YYYY-MM.']);
        }

        return $start->startOfMonth();
    }

    /**
     * Region region/pusat yang boleh dilihat user — satu baris laporan tiap Region.
     * POP tidak jadi baris sendiri (dilipat ke induknya di `figures()`).
     *
     * @return Collection<int, Pop>
     */
    public function branchesFor(User $user, ?int $popId = null): Collection
    {
        return Pop::query()
            ->forUser($user)
            ->whereIn('type', ['pusat', 'cabang'])
            ->when($popId, fn ($q) => $q->whereKey($popId))
            ->orderBy('id')
            ->get();
    }

    /**
     * pop_id → id Region region tempatnya dilipat. POP → induknya; Region
     * lain → dirinya sendiri.
     *
     * @return array<int, int>
     */
    public function branchMap(): array
    {
        return Pop::query()->get(['id', 'type', 'parent_id'])
            ->mapWithKeys(fn (Pop $pop) => [
                $pop->id => ($pop->type === 'mini_pop' && $pop->parent_id) ? (int) $pop->parent_id : (int) $pop->id,
            ])
            ->all();
    }

    /**
     * @return array<string, array<string, float|int>>
     */
    public static function emptyFigures(): array
    {
        return [
            'tagihan' => ['tagihan_terbit' => 0.0, 'dimuka' => 0.0, 'bayar_dimuka_diterima' => 0.0, 'diskon' => 0.0, 'bulanan' => 0.0, 'total_pembayaran' => 0.0, 'piutang' => 0.0],
            // `tak_tertagih_dipulihkan` = pengurang tak tertagih: hapus buku
            // periode terkunci yang di-Kembalikan bulan ini (lihat
            // notWrittenOffAsOf()). Snapshot lama belum punya kunci ini —
            // pembaca wajib `?? 0`.
            'piutang_lalu' => ['pembuka' => 0.0, 'sudah_dibayar' => 0.0, 'belum_dibayar' => 0.0, 'tak_tertagih' => 0.0, 'tak_tertagih_dipulihkan' => 0.0],
            'pelanggan' => ['total' => 0, 'dimuka' => 0, 'bayar_dimuka' => 0, 'sudah_bayar' => 0, 'belum_bayar' => 0],
            // `dikembalikan` = pengurang: pembayaran bulan terkunci yang
            // di-Kembalikan bulan ini (lihat countedAsOf()). Snapshot lama
            // belum punya kunci ini — pembaca wajib `?? 0`.
            'uang_diterima' => ['bulanan' => 0.0, 'piutang' => 0.0, 'lebih_bayar' => 0.0, 'aktivasi' => 0.0, 'lainnya' => 0.0, 'dikembalikan' => 0.0, 'total' => 0.0],
        ];
    }

    /** Persentase; 0 (bukan #DIV/0! seperti Excel) kalau pembagi 0. */
    public static function percentage(mixed $bagian, mixed $total): float
    {
        if (Money::isZero($total)) {
            return 0.0;
        }

        return round((float) $bagian / (float) $total * 100, 1);
    }

    /**
     * Hitung LIVE dari invoices + payments untuk beberapa Region region sekaligus.
     *
     * Satu segmen per panggilan (Home = `/reports/collector-monthly`, Bisnis =
     * `/business-development/reports/collector-monthly`). Default Home karena
     * halaman lama = laporan Home sejak pemisahan segmen; angka gabungan tidak
     * lagi ditampilkan di mana pun (Home + Bisnis = gabungan).
     *
     * @param  list<int>  $branchIds
     * @return array<int, array<string, array<string, float|int>>> keyed by id Region region
     */
    public function figures(string $period, array $branchIds, BillingSegment $segment = BillingSegment::HOME): array
    {
        [$start, $nextStart] = self::bounds($period);

        $map = $this->branchMap();
        $popIds = array_keys(array_filter($map, fn (int $branch) => in_array($branch, $branchIds, true)));

        $figures = array_fill_keys($branchIds, self::emptyFigures());

        if ($popIds === []) {
            return $figures;
        }

        $this->fillTagihanDanPelanggan($figures, $map, $popIds, $period, $nextStart, $segment);
        $this->fillPiutangLalu($figures, $map, $popIds, $period, $start, $nextStart, $segment);
        $this->fillUangDiterima($figures, $map, $popIds, $period, $start, $nextStart, $segment);
        $this->fillBayarDimuka($figures, $map, $popIds, $start, $nextStart, $segment);

        // Total Pembayaran = penutup persamaan Tagihan Terbit = Bulanan(tunai)
        // + Dimuka(saldo) + Diskon + Piutang. Dihitung di sini, bukan per
        // baris invoice — sama saja secara matematis (penjumlahan komutatif),
        // tapi satu titik lebih gampang diaudit daripada diam-diam nambah di
        // loop.
        foreach ($branchIds as $id) {
            $t = &$figures[$id]['tagihan'];
            $t['total_pembayaran'] = Money::sum([$t['bulanan'], $t['dimuka'], $t['diskon']]);
        }
        unset($t);

        return $figures;
    }

    /**
     * Blok 1 (Tagihan) + Blok 3 (Pelanggan): keduanya turunan invoice bulanan
     * periode P, dihitung per invoice supaya klasifikasi pelanggan konsisten
     * dengan nominalnya.
     *
     * Definisi (klarifikasi user 2026-09-22, menggantikan tafsiran admin-vs-
     * kolektor sebelumnya):
     *  - `tagihan_terbit` — total tagihan BULANAN yang diterbitkan periode P
     *    (dulu bernama kolom "Terkini" di template, gampang disalahartikan
     *    sebagai "sekarang"; nama internal & label UI diganti).
     *  - `bulanan` — bagian yang SUDAH DIBAYAR TUNAI (metode apa pun KECUALI
     *    `saldo`) — gabungan admin & kolektor, tak lagi dipecah.
     *  - `dimuka` — bagian yang dibayar dari SALDO PELANGGAN untuk invoice
     *    bulan ini. Label UI: Dibayar dari Saldo. Uang fisiknya diterima pada
     *    bulan pembayaran sumber, bukan pada bulan saldo dipakai.
     *  - `bayar_dimuka_diterima` — nominal penuh transaksi bertanda bayar
     *    beberapa bulan di muka, berdasarkan bulan penerimaan kas; tidak
     *    ditambahkan lagi ke Total Pembayaran invoice.
     *  - `total_pembayaran` — bulanan + dimuka + diskon (dihitung di
     *    `figures()` setelah loop ini).
     *  - Pelanggan: bucket `dimuka` = lunas SELURUHNYA lewat saldo;
     *    `bayar_dimuka` = jumlah pelanggan unik yang membayar di muka pada P.
     *
     * @param  array<int, array<string, array<string, float|int>>>  $figures
     * @param  array<int, int>  $map
     * @param  list<int>  $popIds
     */
    private function fillTagihanDanPelanggan(array &$figures, array $map, array $popIds, string $period, string $nextStart, BillingSegment $segment): void
    {
        $rows = DB::table('invoices as i')
            ->leftJoinSub($this->paidPerInvoiceByMethod(null, $nextStart, $period, $popIds, $segment), 'p', 'p.invoice_id', '=', 'i.id')
            ->where('i.billing_period', $period)
            ->where('i.invoice_type', InvoiceType::BULANAN->value)
            ->where('i.invoice_status', '!=', InvoiceStatus::BATAL->value)
            ->where('i.segment', $segment->value)
            ->whereIn('i.pop_id', $popIds)
            ->get(['i.pop_id', 'i.customer_id', 'i.total_amount', 'i.discount', 'i.subtotal', 'i.ppn', 'p.cash_paid', 'p.saldo_paid']);

        $customers = [];

        foreach ($rows as $row) {
            $branch = $map[$row->pop_id];
            $t = &$figures[$branch]['tagihan'];
            $c = &$figures[$branch]['pelanggan'];

            $cashPaid = Money::of($row->cash_paid ?? 0);
            $saldoPaid = Money::of($row->saldo_paid ?? 0);
            $paid = Money::add($cashPaid, $saldoPaid);
            $remaining = Money::atLeastZero(Money::sub($row->total_amount, $paid));

            $t['tagihan_terbit'] = Money::add($t['tagihan_terbit'], $this->brutoTagihan($row->subtotal, $row->ppn));
            $t['diskon'] = Money::add($t['diskon'], $this->brutoDiskon($row->discount ?? 0, $row->ppn));
            $t['bulanan'] = Money::add($t['bulanan'], $cashPaid);
            $t['dimuka'] = Money::add($t['dimuka'], $saldoPaid);
            $t['piutang'] = Money::add($t['piutang'], $remaining);

            // Satu pelanggan dihitung sekali walau (lewat data legacy) punya
            // dua invoice bulanan di periode yang sama.
            if (isset($customers[$branch][$row->customer_id])) {
                continue;
            }
            $customers[$branch][$row->customer_id] = true;

            $c['total']++;

            if (Money::greaterThan($remaining, 0)) {
                $c['belum_bayar']++;
            } elseif (Money::greaterThan($saldoPaid, 0) && Money::isZero($cashPaid)) {
                $c['dimuka']++;
            } else {
                $c['sudah_bayar']++;
            }
        }

        unset($t, $c);
    }

    /**
     * Blok 2 (Piutang Bulan Lalu): invoice `billing_period` < P yang masih
     * punya sisa pada AWAL bulan P. Pembuka dihitung ulang dari payment
     * (`payment_date` < awal P), bukan dibaca dari snapshot bulan sebelumnya —
     * jadi periode pertama yang belum pernah ditutup pun tetap benar.
     *
     * @param  array<int, array<string, array<string, float|int>>>  $figures
     * @param  array<int, int>  $map
     * @param  list<int>  $popIds
     */
    private function fillPiutangLalu(array &$figures, array $map, array $popIds, string $period, string $start, string $nextStart, BillingSegment $segment): void
    {
        $before = DB::table('payments')
            ->where(self::countedAsOf($start))
            ->where('payment_date', '<', $start)
            ->groupBy('invoice_id')
            ->select('invoice_id', DB::raw('SUM(amount) AS paid_before'));

        $during = DB::table('payments')
            ->where(self::countedAsOf($nextStart))
            ->where('payment_date', '>=', $start)
            ->where('payment_date', '<', $nextStart)
            ->groupBy('invoice_id')
            ->select('invoice_id', DB::raw('SUM(amount) AS paid_during'));

        $rows = DB::table('invoices as i')
            ->leftJoinSub($before, 'b', 'b.invoice_id', '=', 'i.id')
            ->leftJoinSub($during, 'd', 'd.invoice_id', '=', 'i.id')
            ->where('i.billing_period', '<', $period)
            ->where('i.invoice_status', '!=', InvoiceStatus::BATAL->value)
            ->where('i.segment', $segment->value)
            // Sudah dihapus buku SEBELUM awal P (dan belum dipulihkan sebelum
            // awal P) → bukan piutang pembuka P lagi.
            ->where(self::notWrittenOffAsOf($start, 'i'))
            ->whereIn('i.pop_id', $popIds)
            ->get(['i.pop_id', 'i.total_amount', 'b.paid_before', 'd.paid_during']);

        foreach ($rows as $row) {
            $opening = Money::atLeastZero(Money::sub($row->total_amount, $row->paid_before ?? 0));

            if (Money::isZero($opening)) {
                continue;
            }

            $paidDuring = Money::min($opening, Money::of($row->paid_during ?? 0));
            $block = &$figures[$map[$row->pop_id]]['piutang_lalu'];

            $block['pembuka'] = Money::add($block['pembuka'], $opening);
            $block['sudah_dibayar'] = Money::add($block['sudah_dibayar'], $paidDuring);
            $block['belum_dibayar'] = Money::add($block['belum_dibayar'], Money::sub($opening, $paidDuring));
        }

        unset($block);

        $writeOffs = DB::table('invoices')
            ->where('written_off_at', '>=', $start)
            ->where('written_off_at', '<', $nextStart)
            // Sah per akhir P: pemulihan bulan-bulan berikutnya tak menggeser P.
            ->where(fn ($q) => $q->whereNull('write_off_reversed_at')->orWhere('write_off_reversed_at', '>=', $nextStart))
            ->where('segment', $segment->value)
            ->whereIn('pop_id', $popIds)
            ->selectRaw('pop_id, SUM(written_off_amount) AS amount')
            ->groupBy('pop_id')
            ->get();

        foreach ($writeOffs as $row) {
            $block = &$figures[$map[$row->pop_id]]['piutang_lalu'];
            $block['tak_tertagih'] = Money::add($block['tak_tertagih'], $row->amount);
        }

        unset($block);

        // Pemulihan di P atas hapus buku bertanggal SEBELUM P (periode yang
        // sudah tutup buku) — pengurang di bulan terjadinya, laporan bulan
        // hapus bukunya tidak berubah. Sisa piutangnya kembali masuk pembuka
        // bulan berikutnya (lihat notWrittenOffAsOf()).
        $recoveries = DB::table('invoices')
            ->where('write_off_reversed_at', '>=', $start)
            ->where('write_off_reversed_at', '<', $nextStart)
            ->where('written_off_at', '<', $start)
            ->where('segment', $segment->value)
            ->whereIn('pop_id', $popIds)
            ->selectRaw('pop_id, SUM(written_off_amount) AS amount')
            ->groupBy('pop_id')
            ->get();

        foreach ($recoveries as $row) {
            $block = &$figures[$map[$row->pop_id]]['piutang_lalu'];
            $block['tak_tertagih_dipulihkan'] = Money::add($block['tak_tertagih_dipulihkan'], $row->amount);
        }

        unset($block);
    }

    /**
     * Blok 4 (Uang Diterima): basis kas, semua payment VALID ber-`payment_date`
     * di dalam P, digolongkan menurut invoice yang dibayarnya.
     *
     * Invoice bulanan bertagihan periode SESUDAH P (bayar di muka sebulan
     * lebih awal) masuk kolom Bulanan — uangnya untuk langganan, bukan piutang.
     * `Lebih Bayar` = `overpay_amount` (uang di atas sisa tagihan) dan ikut
     * `Total`. Bagian `amount` yang berasal dari saldo pelanggan dikeluarkan
     * dari kas baru; total kas mengikuti Payment::physicalAmount().
     *
     * @param  array<int, array<string, array<string, float|int>>>  $figures
     * @param  array<int, int>  $map
     * @param  list<int>  $popIds
     */
    private function fillUangDiterima(array &$figures, array $map, array $popIds, string $period, string $start, string $nextStart, BillingSegment $segment): void
    {
        $rows = DB::table('payments as pay')
            ->leftJoin('invoices as i', 'i.id', '=', 'pay.invoice_id')
            ->where(self::countedAsOf($nextStart, 'pay'))
            ->where(self::invoiceInSegment($segment, 'i'))
            ->where('pay.payment_date', '>=', $start)
            ->where('pay.payment_date', '<', $nextStart)
            ->whereIn('pay.pop_id', $popIds)
            ->groupBy('pay.pop_id', 'i.invoice_type', 'i.billing_period')
            ->get([
                'pay.pop_id',
                'i.invoice_type',
                'i.billing_period',
                DB::raw('SUM(pay.amount - COALESCE(pay.balance_used_amount, 0)) AS amount'),
                DB::raw('SUM(COALESCE(pay.overpay_amount, 0)) AS overpay'),
            ]);

        foreach ($rows as $row) {
            $block = &$figures[$map[$row->pop_id]]['uang_diterima'];

            $kolom = match ($row->invoice_type) {
                InvoiceType::AWAL->value => 'aktivasi',
                InvoiceType::BULANAN->value => ($row->billing_period !== null && $row->billing_period < $period) ? 'piutang' : 'bulanan',
                default => 'lainnya',
            };

            $block[$kolom] = Money::add($block[$kolom], $row->amount);
            $block['lebih_bayar'] = Money::add($block['lebih_bayar'], $row->overpay);
        }

        unset($block);

        // Pengembalian di bulan P atas pembayaran bertanggal SEBELUM P (bulan
        // yang sudah tutup buku). Pengembalian pembayaran bertanggal P sendiri
        // tidak masuk sini — pembayaran itu sudah tidak terhitung di atas.
        $reversals = DB::table('payments')
            ->where('payment_status', PaymentStatus::DITOLAK->value)
            ->where('rejected_at', '>=', $start)
            ->where('rejected_at', '<', $nextStart)
            ->where('payment_date', '<', $start)
            ->where(self::paymentInSegment($segment))
            ->whereIn('pop_id', $popIds)
            ->groupBy('pop_id')
            ->get(['pop_id', DB::raw('SUM(amount - COALESCE(balance_used_amount, 0) + COALESCE(overpay_amount, 0)) AS amount')]);

        foreach ($reversals as $row) {
            $block = &$figures[$map[$row->pop_id]]['uang_diterima'];
            $block['dikembalikan'] = Money::add($block['dikembalikan'], $row->amount);
        }

        unset($block);

        foreach ($figures as &$perPop) {
            $b = &$perPop['uang_diterima'];
            $b['total'] = Money::sub(
                Money::sum([$b['bulanan'], $b['piutang'], $b['lebih_bayar'], $b['aktivasi'], $b['lainnya']]),
                $b['dikembalikan'],
            );
        }

        unset($perPop, $b);
    }

    /**
     * Pembayaran yang sengaja menutup beberapa bulan dihitung pada bulan uang
     * diterima. Nominal penuh adalah kas baru, sedangkan jumlah pelanggan
     * didedup per region walau ada lebih dari satu transaksi.
     *
     * @param  array<int, array<string, array<string, float|int>>>  $figures
     * @param  array<int, int>  $map
     * @param  list<int>  $popIds
     */
    private function fillBayarDimuka(array &$figures, array $map, array $popIds, string $start, string $nextStart, BillingSegment $segment): void
    {
        $payments = Payment::query()
            ->where(self::countedAsOf($nextStart))
            ->where(self::paymentInSegment($segment))
            ->where('is_advance_payment', true)
            ->where('payment_date', '>=', $start)
            ->where('payment_date', '<', $nextStart)
            ->whereIn('pop_id', $popIds)
            ->get(['id', 'pop_id', 'customer_id', 'amount', 'balance_used_amount', 'overpay_amount']);

        $counted = [];

        foreach ($payments as $payment) {
            $branch = $map[$payment->pop_id];
            $figures[$branch]['tagihan']['bayar_dimuka_diterima'] = Money::add(
                $figures[$branch]['tagihan']['bayar_dimuka_diterima'],
                $payment->physicalAmount(),
            );

            if ($payment->customer_id !== null && ! isset($counted[$branch][$payment->customer_id])) {
                $counted[$branch][$payment->customer_id] = true;
                $figures[$branch]['pelanggan']['bayar_dimuka']++;
            }
        }
    }

    /**
     * Subquery total bayar per invoice, dipecah tunai (metode apa pun kecuali
     * `saldo`) vs saldo pelanggan (`payment_method = 'saldo'`). Dibatasi sampai
     * awal bulan berikutnya — lihat catatan basis di docblock kelas.
     */
    private function paidPerInvoiceByMethod(?string $from, string $before, string $period, array $popIds, BillingSegment $segment): QueryBuilder
    {
        return DB::table('payments')
            ->join('invoices as target_i', 'target_i.id', '=', 'payments.invoice_id')
            ->where('target_i.billing_period', $period)
            ->where('target_i.invoice_type', InvoiceType::BULANAN->value)
            ->where('target_i.invoice_status', '!=', InvoiceStatus::BATAL->value)
            ->where('target_i.segment', $segment->value)
            ->whereIn('target_i.pop_id', $popIds)
            ->where(self::countedAsOf($before))
            ->when($from, fn ($q) => $q->where('payment_date', '>=', $from))
            ->where('payment_date', '<', $before)
            ->groupBy('invoice_id')
            ->select(
                'invoice_id',
                DB::raw('SUM(COALESCE(balance_used_amount, 0)) AS saldo_paid'),
                DB::raw('SUM(amount - COALESCE(balance_used_amount, 0)) AS cash_paid'),
            );
    }

    /**
     * Susun laporan untuk halaman & export: angka snapshot untuk Region yang
     * sudah ditutup, live untuk sisanya.
     *
     * `drift` = angka live sekarang beda dari snapshot (ada transaksi
     * bertanggal periode itu yang masuk SETELAH ditutup, mis. impor legacy).
     * Angka yang ditampilkan tetap snapshot — drift cuma peringatan.
     *
     * @param  Collection<int, Pop>  $branches
     * @return array{rows: list<array{pop: Pop, figures: array<string, array<string, float|int>>, closing: ?PeriodClosing, drift: bool}>, totals: array<string, array<string, float|int>>}
     */
    public function report(string $period, Collection $branches, BillingSegment $segment = BillingSegment::HOME): array
    {
        $ids = $branches->pluck('id')->map(fn ($id) => (int) $id)->all();
        $live = $this->figures($period, $ids, $segment);

        // Hanya snapshot segmen ini. Snapshot GABUNGAN lama (`segment` NULL,
        // dibekukan sebelum pemisahan segmen) sengaja tidak pernah dibaca:
        // angkanya Home+Bisnis, jadi menampilkannya di halaman Home = angka
        // Bisnis ikut terhitung lagi.
        $closings = PeriodClosing::query()
            ->where('period', $period)
            ->where('segment', $segment->value)
            ->whereIn('pop_id', $ids)
            ->get()
            ->keyBy('pop_id');

        $rows = [];
        $totals = self::emptyFigures();

        foreach ($branches as $pop) {
            $closing = $closings->get($pop->id);
            $figures = $closing ? $closing->figures : $live[$pop->id];

            $rows[] = [
                'pop' => $pop,
                'figures' => $figures,
                'closing' => $closing,
                'drift' => $closing !== null && $this->differs($closing->figures, $live[$pop->id]),
            ];

            foreach ($figures as $block => $columns) {
                foreach ($columns as $column => $value) {
                    $totals[$block][$column] = is_int($totals[$block][$column])
                        ? $totals[$block][$column] + (int) $value
                        : Money::add($totals[$block][$column], $value);
                }
            }
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * @param  array<string, array<string, float|int>>  $a
     * @param  array<string, array<string, float|int>>  $b
     */
    private function differs(array $a, array $b): bool
    {
        foreach ($b as $block => $columns) {
            foreach ($columns as $column => $value) {
                if (Money::cents($a[$block][$column] ?? 0) !== Money::cents($value)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Daftar valid (blok, kolom) yang punya rincian — dipakai controller
     * memvalidasi request sebelum memanggil `detail()`.
     *
     * @return array<string, list<string>>
     */
    public static function detailableColumns(): array
    {
        return [
            'tagihan' => ['tagihan_terbit', 'dimuka', 'bayar_dimuka_diterima', 'diskon',  'bulanan', 'piutang'],
            'piutang_lalu' => ['pembuka', 'sudah_dibayar', 'belum_dibayar', 'tak_tertagih', 'tak_tertagih_dipulihkan'],
            'pelanggan' => ['total', 'dimuka', 'bayar_dimuka', 'sudah_bayar',  'belum_bayar'],
            'uang_diterima' => ['bulanan', 'piutang', 'lebih_bayar', 'aktivasi', 'lainnya', 'dikembalikan', 'total'],
        ];
    }

    /**
     * Rincian baris di balik satu sel angka laporan — "siapa saja yang
     * membentuk angka ini". SELALU dihitung LIVE dari DB (bukan dari
     * snapshot `period_closings`, yang cuma simpan angka teragregasi) —
     * kalau Region sudah ditutup dan ada drift, rincian di sini mengikuti
     * kondisi data TERKINI, bukan yang dibekukan; controller menandai ini
     * ke pengguna via flag `live`.
     *
     * Bentuk baris konsisten lintas kolom supaya satu modal/tabel dipakai
     * ulang: pelanggan, akun (CID/kode), referensi (no. invoice/pembayaran),
     * tanggal, nominal, keterangan.
     *
     * @return list<array{pelanggan: string, akun: string, referensi: string, tanggal: ?string, nominal: float, keterangan: string}>
     */
    public function detail(string $period, int $branchPopId, string $block, string $column, BillingSegment $segment = BillingSegment::HOME): array
    {
        if (! in_array($column, self::detailableColumns()[$block] ?? [], true)) {
            throw new InvalidArgumentException("Kolom '{$column}' di blok '{$block}' tidak punya rincian.");
        }

        [$start, $nextStart] = self::bounds($period);
        $map = $this->branchMap();
        $popIds = array_keys(array_filter($map, fn (int $branch) => $branch === $branchPopId));

        if ($popIds === []) {
            return [];
        }

        if (($block === 'tagihan' && $column === 'bayar_dimuka_diterima') || ($block === 'pelanggan' && $column === 'bayar_dimuka')) {
            return $this->detailBayarDimuka($popIds, $start, $nextStart, $block === 'pelanggan', $segment);
        }

        return match ($block) {
            'tagihan' => $this->detailTagihan($popIds, $period, $nextStart, $column, $segment),
            'piutang_lalu' => $this->detailPiutangLalu($popIds, $period, $start, $nextStart, $column, $segment),
            'pelanggan' => $this->detailPelanggan($popIds, $period, $nextStart, $column, $segment),
            'uang_diterima' => $this->detailUangDiterima($popIds, $period, $start, $nextStart, $column, $segment),
            default => throw new InvalidArgumentException("Blok '{$block}' tidak dikenal."),
        };
    }

    /**
     * @param  list<int>  $popIds
     * @return list<array<string, mixed>>
     */
    private function detailBayarDimuka(array $popIds, string $start, string $nextStart, bool $perPelanggan, BillingSegment $segment): array
    {
        $payments = DB::table('payments as pay')
            ->join('customers as c', 'c.id', '=', 'pay.customer_id')
            ->where(self::countedAsOf($nextStart, 'pay'))
            ->where(self::paymentInSegment($segment, 'pay'))
            ->where('pay.is_advance_payment', true)
            ->where('pay.payment_date', '>=', $start)
            ->where('pay.payment_date', '<', $nextStart)
            ->whereIn('pay.pop_id', $popIds)
            ->orderBy('pay.payment_date')
            ->get(['pay.customer_id', 'pay.payment_number', 'pay.payment_date', 'pay.amount', 'pay.balance_used_amount', 'pay.overpay_amount', 'pay.sender_name', 'c.full_name', 'c.cid', 'c.customer_code']);

        $rows = [];

        foreach ($payments as $payment) {
            $nominal = Money::add(
                Money::sub($payment->amount, $payment->balance_used_amount),
                $payment->overpay_amount ?? 0,
            );
            $row = $this->row($payment->full_name, $payment->cid ?: $payment->customer_code, $payment->payment_number, $payment->payment_date, $nominal, 'Bayar beberapa bulan di muka', pengirim: $payment->sender_name);

            if (! $perPelanggan) {
                $rows[] = $row;
            } elseif (isset($rows[$payment->customer_id])) {
                $rows[$payment->customer_id]['nominal'] = Money::add($rows[$payment->customer_id]['nominal'], $nominal);
            } else {
                $rows[$payment->customer_id] = $row;
            }
        }

        return array_values($rows);
    }

    /**
     * Query dasar invoice BULANAN periode P (dipakai `figures()` DAN
     * `detail()` blok Tagihan/Pelanggan — satu definisi baris, dua cara
     * pakai) + join pelanggan untuk tampilan.
     *
     * @param  list<int>  $popIds
     * @return QueryBuilder
     */
    /**
     * `tagihan_terbit` BRUTO (sebelum diskon) — T1 (ADHOC-351,
     * docs/plan/billing/rancangan-diskon-tagihan.md §2 T1, §4.7). Format
     * Excel admin (`LAPORAN ADMIN COLLECTOR 2026_DIAH.xlsx`) menjumlah
     * `Total Pembayaran = Dimuka + Diskon + Bulanan` lalu `Piutang = Tagihan
     * − Total Pembayaran` — kalau `Tagihan` dibaca NET (sudah dipotong
     * diskon, seperti kode lama), diskon terhitung dua kali dan Total
     * Pembayaran bisa melebihi Tagihan Terbit.
     *
     * Bruto didefinisikan dari `subtotal` (bukan `total_amount + discount`,
     * yang hanya benar kalau PPN = 0): PPN tetap dihitung di atas subtotal
     * PENUH, jadi `subtotal × (1 + ppn%)`.
     */
    private function brutoTagihan(mixed $subtotal, mixed $ppn): float
    {
        return Money::of(((float) $subtotal) * (1 + ((float) $ppn) / 100));
    }

    /**
     * Kolom `diskon` laporan BUKAN `invoices.discount` mentah kalau PPN > 0
     * — PPN ikut turun bersama diskon, jadi kolom ini harus `discount × (1 +
     * ppn%)` supaya `Tagihan Terbit (bruto) − Diskon = total_amount` tetap
     * persis, sama seperti `brutoTagihan()`.
     */
    private function brutoDiskon(mixed $discount, mixed $ppn): float
    {
        return Money::of(((float) $discount) * (1 + ((float) $ppn) / 100));
    }

    private function tagihanRowsQuery(array $popIds, string $period, string $nextStart, BillingSegment $segment)
    {
        return DB::table('invoices as i')
            ->leftJoinSub($this->paidPerInvoiceByMethod(null, $nextStart, $period, $popIds, $segment), 'p', 'p.invoice_id', '=', 'i.id')
            ->join('customers as c', 'c.id', '=', 'i.customer_id')
            ->where('i.billing_period', $period)
            ->where('i.invoice_type', InvoiceType::BULANAN->value)
            ->where('i.invoice_status', '!=', InvoiceStatus::BATAL->value)
            ->where('i.segment', $segment->value)
            ->whereIn('i.pop_id', $popIds)
            ->select([
                'i.invoice_number', 'i.total_amount', 'i.discount', 'i.subtotal', 'i.ppn',
                'c.full_name', 'c.customer_code', 'c.cid',
                'p.cash_paid', 'p.saldo_paid',
            ]);
    }

    /**
     * @param  list<int>  $popIds
     * @return list<array{pelanggan: string, akun: string, referensi: string, tanggal: ?string, nominal: float, keterangan: string}>
     */
    private function detailTagihan(array $popIds, string $period, string $nextStart, string $column, BillingSegment $segment): array
    {
        // Bulanan & pemakaian saldo = transaksi pembayaran nyata (siapa bayar
        // berapa, kapan), sehingga rincian menunjukkan pembayaran per invoice.
        if (in_array($column, ['bulanan', 'dimuka'], true)) {
            $amountExpression = $column === 'dimuka' ? 'COALESCE(pay.balance_used_amount, 0)' : 'pay.amount - COALESCE(pay.balance_used_amount, 0)';

            $rows = DB::table('payments as pay')
                ->join('invoices as i', 'i.id', '=', 'pay.invoice_id')
                ->join('customers as c', 'c.id', '=', 'pay.customer_id')
                ->where('i.billing_period', $period)
                ->where('i.invoice_type', InvoiceType::BULANAN->value)
                ->where('i.invoice_status', '!=', InvoiceStatus::BATAL->value)
                ->where('i.segment', $segment->value)
                ->whereIn('i.pop_id', $popIds)
                ->where(self::countedAsOf($nextStart, 'pay'))
                ->where('pay.payment_date', '<', $nextStart)
                ->whereRaw("{$amountExpression} > 0")
                ->orderBy('pay.payment_date')
                ->get(['pay.id as payment_id', 'c.full_name', 'c.customer_code', 'c.cid', 'i.invoice_number', 'pay.payment_date', 'pay.amount', 'pay.balance_used_amount', 'pay.payment_method', 'pay.note', 'pay.sender_name']);

            // Klasifikasi (ADHOC-84 §8.2) — cuma baris ini yang benar-benar
            // transaksi payment (bukan agregat invoice), jadi cuma di sini
            // "Jenis" bermakna. Di-batch, bukan query per baris — modal ini
            // dipaginasi per-sel, bukan seluruh dataset.
            $paymentsById = Payment::query()
                ->with('invoice:id,billing_period,total_amount')
                ->whereIn('id', $rows->pluck('payment_id'))
                ->get()
                ->keyBy('id');

            return $rows
                ->map(fn ($r) => $this->row(
                    $r->full_name, $r->cid ?: $r->customer_code, $r->invoice_number, $r->payment_date, (float) ($column === 'dimuka' ? $r->balance_used_amount : Money::sub($r->amount, $r->balance_used_amount)),
                    trim(($r->payment_method ?? '').' '.($r->note ?? '')),
                    $paymentsById->get($r->payment_id)?->classification() ?? [],
                    $r->sender_name,
                ))
                ->all();
        }

        $rows = $this->tagihanRowsQuery($popIds, $period, $nextStart, $segment)->get();

        return match ($column) {
            'tagihan_terbit' => $rows
                ->map(fn ($r) => $this->row($r->full_name, $r->cid ?: $r->customer_code, $r->invoice_number, null, $this->brutoTagihan($r->subtotal, $r->ppn), 'Tagihan bulanan periode ini (bruto, sebelum diskon)'))
                ->all(),
            'diskon' => $rows->filter(fn ($r) => (float) $r->discount > 0)
                ->map(fn ($r) => $this->row($r->full_name, $r->cid ?: $r->customer_code, $r->invoice_number, null, $this->brutoDiskon($r->discount, $r->ppn), 'Diskon tagihan'))
                ->values()->all(),
            'piutang' => $rows
                ->map(fn ($r) => [$r, Money::atLeastZero(Money::sub($r->total_amount, Money::add($r->cash_paid ?? 0, $r->saldo_paid ?? 0)))])
                ->filter(fn ($pair) => Money::greaterThan($pair[1], 0))
                ->map(fn ($pair) => $this->row($pair[0]->full_name, $pair[0]->cid ?: $pair[0]->customer_code, $pair[0]->invoice_number, null, (float) $pair[1], 'Sisa tagihan belum dibayar'))
                ->values()->all(),
            default => [],
        };
    }

    /**
     * @param  list<int>  $popIds
     * @return list<array{pelanggan: string, akun: string, referensi: string, tanggal: ?string, nominal: float, keterangan: string}>
     */
    private function detailPiutangLalu(array $popIds, string $period, string $start, string $nextStart, string $column, BillingSegment $segment): array
    {
        if ($column === 'tak_tertagih') {
            return DB::table('invoices as i')
                ->join('customers as c', 'c.id', '=', 'i.customer_id')
                ->where('i.written_off_at', '>=', $start)
                ->where('i.written_off_at', '<', $nextStart)
                ->where(fn ($q) => $q->whereNull('i.write_off_reversed_at')->orWhere('i.write_off_reversed_at', '>=', $nextStart))
                ->where('i.segment', $segment->value)
                ->whereIn('i.pop_id', $popIds)
                ->orderBy('i.written_off_at')
                ->get(['c.full_name', 'c.customer_code', 'c.cid', 'i.invoice_number', 'i.written_off_at', 'i.written_off_amount', 'i.write_off_reason'])
                ->map(fn ($r) => $this->row($r->full_name, $r->cid ?: $r->customer_code, $r->invoice_number, $r->written_off_at, (float) $r->written_off_amount, (string) $r->write_off_reason))
                ->all();
        }

        if ($column === 'tak_tertagih_dipulihkan') {
            return DB::table('invoices as i')
                ->join('customers as c', 'c.id', '=', 'i.customer_id')
                ->where('i.write_off_reversed_at', '>=', $start)
                ->where('i.write_off_reversed_at', '<', $nextStart)
                ->where('i.written_off_at', '<', $start)
                ->where('i.segment', $segment->value)
                ->whereIn('i.pop_id', $popIds)
                ->orderBy('i.write_off_reversed_at')
                ->get(['c.full_name', 'c.customer_code', 'c.cid', 'i.invoice_number', 'i.write_off_reversed_at', 'i.written_off_amount', 'i.written_off_at'])
                ->map(fn ($r) => $this->row($r->full_name, $r->cid ?: $r->customer_code, $r->invoice_number, $r->write_off_reversed_at, (float) $r->written_off_amount, 'Hapus buku tgl '.Carbon::parse($r->written_off_at)->format('d/m/Y').' dipulihkan (Kembalikan)'))
                ->all();
        }

        $before = DB::table('payments')
            ->where(self::countedAsOf($start))
            ->where('payment_date', '<', $start)
            ->groupBy('invoice_id')
            ->select('invoice_id', DB::raw('SUM(amount) AS paid_before'));

        $rows = DB::table('invoices as i')
            ->leftJoinSub($before, 'b', 'b.invoice_id', '=', 'i.id')
            ->join('customers as c', 'c.id', '=', 'i.customer_id')
            ->where('i.billing_period', '<', $period)
            ->where('i.invoice_status', '!=', InvoiceStatus::BATAL->value)
            ->where('i.segment', $segment->value)
            ->where(self::notWrittenOffAsOf($start, 'i'))
            ->whereIn('i.pop_id', $popIds)
            ->get(['i.id', 'i.invoice_number', 'i.billing_period', 'i.total_amount', 'b.paid_before', 'c.full_name', 'c.customer_code', 'c.cid']);

        $openInvoiceIds = [];
        $result = [];

        foreach ($rows as $r) {
            $opening = Money::atLeastZero(Money::sub($r->total_amount, $r->paid_before ?? 0));
            if (Money::isZero($opening)) {
                continue;
            }
            $openInvoiceIds[$r->id] = ['row' => $r, 'opening' => $opening];
        }

        if ($column === 'pembuka' || $column === 'belum_dibayar') {
            $paidDuring = $openInvoiceIds === [] ? collect() : DB::table('payments')
                ->where(self::countedAsOf($nextStart))
                ->where('payment_date', '>=', $start)
                ->where('payment_date', '<', $nextStart)
                ->whereIn('invoice_id', array_keys($openInvoiceIds))
                ->groupBy('invoice_id')
                ->pluck(DB::raw('SUM(amount)'), 'invoice_id');

            foreach ($openInvoiceIds as $invoiceId => $entry) {
                $paid = Money::min($entry['opening'], Money::of($paidDuring[$invoiceId] ?? 0));
                $amount = $column === 'pembuka' ? $entry['opening'] : Money::sub($entry['opening'], $paid);

                if (Money::isZero($amount)) {
                    continue;
                }

                $r = $entry['row'];
                $result[] = $this->row($r->full_name, $r->cid ?: $r->customer_code, $r->invoice_number, null, (float) $amount, "Piutang periode {$r->billing_period}");
            }

            return $result;
        }

        // sudah_dibayar: transaksi pembayaran nyata bulan P atas invoice yang
        // AWALNYA piutang (opening > 0) — siapa yang melunasi tunggakan lamanya.
        if ($openInvoiceIds === []) {
            return [];
        }

        return DB::table('payments as pay')
            ->join('invoices as i', 'i.id', '=', 'pay.invoice_id')
            ->join('customers as c', 'c.id', '=', 'pay.customer_id')
            ->whereIn('pay.invoice_id', array_keys($openInvoiceIds))
            ->where(self::countedAsOf($nextStart, 'pay'))
            ->where('pay.payment_date', '>=', $start)
            ->where('pay.payment_date', '<', $nextStart)
            ->orderBy('pay.payment_date')
            ->get(['c.full_name', 'c.customer_code', 'c.cid', 'i.invoice_number', 'i.billing_period', 'pay.payment_date', 'pay.amount'])
            ->map(fn ($r) => $this->row($r->full_name, $r->cid ?: $r->customer_code, $r->invoice_number, $r->payment_date, (float) $r->amount, "Bayar piutang periode {$r->billing_period}"))
            ->all();
    }

    /**
     * @param  list<int>  $popIds
     * @return list<array{pelanggan: string, akun: string, referensi: string, tanggal: ?string, nominal: float, keterangan: string}>
     */
    private function detailPelanggan(array $popIds, string $period, string $nextStart, string $column, BillingSegment $segment): array
    {
        $rows = $this->tagihanRowsQuery($popIds, $period, $nextStart, $segment)->get();
        $seen = [];
        $result = [];

        foreach ($rows as $r) {
            // Satu baris per pelanggan — sinkron dengan dedup di
            // fillTagihanDanPelanggan() (invoice ganda di periode sama diabaikan).
            $key = $r->cid ?: $r->customer_code;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $cashPaid = Money::of($r->cash_paid ?? 0);
            $saldoPaid = Money::of($r->saldo_paid ?? 0);
            $remaining = Money::atLeastZero(Money::sub($r->total_amount, Money::add($cashPaid, $saldoPaid)));

            $bucket = match (true) {
                Money::greaterThan($remaining, 0) => 'belum_bayar',
                Money::greaterThan($saldoPaid, 0) && Money::isZero($cashPaid) => 'dimuka',
                default => 'sudah_bayar',
            };

            if ($column !== 'total' && $bucket !== $column) {
                continue;
            }

            $label = ['belum_bayar' => 'Belum bayar', 'dimuka' => 'Lunas dari saldo', 'sudah_bayar' => 'Sudah bayar'][$bucket];
            $nominal = $bucket === 'belum_bayar' ? (float) $remaining : (float) $r->total_amount;

            $result[] = $this->row($r->full_name, $key, $r->invoice_number, null, $nominal, $label);
        }

        return $result;
    }

    /**
     * @param  list<int>  $popIds
     * @return list<array{pelanggan: string, akun: string, referensi: string, tanggal: ?string, nominal: float, keterangan: string}>
     */
    private function detailUangDiterima(array $popIds, string $period, string $start, string $nextStart, string $column, BillingSegment $segment): array
    {
        // Pengembalian bulan P atas pembayaran bulan terkunci — sinkron dengan
        // `$reversals` di fillUangDiterima(). Di kolom Total tampil negatif
        // supaya jumlah rincian = angka Total.
        $reversals = DB::table('payments as pay')
            ->leftJoin('invoices as i', 'i.id', '=', 'pay.invoice_id')
            ->join('customers as c', 'c.id', '=', 'pay.customer_id')
            ->where(self::invoiceInSegment($segment, 'i'))
            ->where('pay.payment_status', PaymentStatus::DITOLAK->value)
            ->where('pay.rejected_at', '>=', $start)
            ->where('pay.rejected_at', '<', $nextStart)
            ->where('pay.payment_date', '<', $start)
            ->whereIn('pay.pop_id', $popIds)
            ->orderBy('pay.rejected_at')
            ->get(['c.full_name', 'c.customer_code', 'c.cid', 'i.invoice_number', 'pay.payment_number', 'pay.payment_date', 'pay.rejected_at', 'pay.amount', 'pay.balance_used_amount', 'pay.overpay_amount', 'pay.reject_reason', 'pay.sender_name'])
            ->map(fn ($r) => $this->row(
                $r->full_name,
                $r->cid ?: $r->customer_code,
                $r->invoice_number ?? $r->payment_number,
                $r->rejected_at,
                (float) Money::add(Money::sub($r->amount, $r->balance_used_amount ?? 0), $r->overpay_amount ?? 0),
                "Dikembalikan (bayar tgl {$r->payment_date}): ".($r->reject_reason ?? '-'),
                pengirim: $r->sender_name,
            ));

        if ($column === 'dikembalikan') {
            return $reversals->values()->all();
        }

        $query = DB::table('payments as pay')
            ->leftJoin('invoices as i', 'i.id', '=', 'pay.invoice_id')
            ->join('customers as c', 'c.id', '=', 'pay.customer_id')
            ->where(self::countedAsOf($nextStart, 'pay'))
            ->where(self::invoiceInSegment($segment, 'i'))
            ->where('pay.payment_date', '>=', $start)
            ->where('pay.payment_date', '<', $nextStart)
            ->whereIn('pay.pop_id', $popIds);

        if ($column === 'lebih_bayar') {
            return (clone $query)->where('pay.overpay_amount', '>', 0)
                ->orderBy('pay.payment_date')
                ->get(['c.full_name', 'c.customer_code', 'c.cid', 'i.invoice_number', 'pay.payment_date', 'pay.overpay_amount', 'pay.note', 'pay.sender_name'])
                ->map(fn ($r) => $this->row($r->full_name, $r->cid ?: $r->customer_code, $r->invoice_number ?? '-', $r->payment_date, (float) $r->overpay_amount, 'Lebih bayar', pengirim: $r->sender_name))
                ->all();
        }

        $rows = $query->orderBy('pay.payment_date')
            ->get(['c.full_name', 'c.customer_code', 'c.cid', 'i.invoice_number', 'i.invoice_type', 'i.billing_period', 'pay.payment_date', 'pay.amount', 'pay.balance_used_amount', 'pay.overpay_amount', 'pay.note', 'pay.sender_name']);

        return $rows->filter(function ($r) use ($column, $period) {
            $kolom = match ($r->invoice_type) {
                InvoiceType::AWAL->value => 'aktivasi',
                InvoiceType::BULANAN->value => ($r->billing_period !== null && $r->billing_period < $period) ? 'piutang' : 'bulanan',
                default => 'lainnya',
            };

            return $column === 'total' || $kolom === $column;
        })->map(fn ($r) => $this->row($r->full_name, $r->cid ?: $r->customer_code, $r->invoice_number ?? '-', $r->payment_date, (float) Money::add(Money::sub($r->amount, $r->balance_used_amount), $column === 'total' ? $r->overpay_amount : 0), (string) ($r->note ?? ''), pengirim: $r->sender_name))
            ->when($column === 'total', fn ($list) => $list->concat(
                $reversals->map(fn (array $row) => [...$row, 'nominal' => -$row['nominal']])
            ))
            ->values()->all();
    }

    /**
     * @param  list<PaymentPeriodType>  $jenis  Klasifikasi (ADHOC-84
     *                                          §8.2) — cuma diisi baris yang benar-benar
     *                                          transaksi payment; default kosong untuk baris
     *                                          agregat invoice (tak ada payment tunggal untuk
     *                                          diklasifikasikan).
     * @param  ?string  $pengirim  Nama Pengirim pembayaran (Transfer/Kolektor,
     *                             permintaan user 2026-12-15) — cuma baris yang
     *                             benar-benar transaksi bayar; baris agregat
     *                             tagihan/piutang null.
     * @return array{pelanggan: string, akun: string, referensi: string, tanggal: ?string, nominal: float, keterangan: string, jenis: list<PaymentPeriodType>, pengirim: ?string}
     */
    private function row(string $pelanggan, string $akun, string $referensi, ?string $tanggal, float $nominal, string $keterangan, array $jenis = [], ?string $pengirim = null): array
    {
        return [
            'pelanggan' => $pelanggan,
            'akun' => $akun,
            'referensi' => $referensi,
            'tanggal' => $tanggal,
            'nominal' => $nominal,
            'keterangan' => $keterangan,
            'jenis' => $jenis,
            'pengirim' => $pengirim !== null && trim($pengirim) !== '' ? trim($pengirim) : null,
        ];
    }

    /**
     * Bekukan angka laporan periode yang sudah lewat untuk SEMUA Region
     * pusat/region — dijalankan scheduler `billing:close-period` tiap tanggal 1.
     *
     * Ini cuma snapshot angka, BUKAN kuncinya: periode terkunci ditentukan
     * kalender (`BookPeriod::isLocked()`), jadi periode lama tetap terkunci
     * walau scheduler telat/gagal jalan. Idempoten — (Region, segmen) yang sudah
     * punya snapshot dilewati, tidak ditimpa (snapshot pertama = angka resmi).
     * Tidak ada buka ulang: kunci periode permanen.
     *
     * Satu snapshot per segmen (Home & Bisnis), karena tiap halaman laporan
     * cuma membaca snapshot segmennya sendiri (`report()`). Snapshot gabungan
     * lama (`segment` NULL) tidak menghalangi: periode yang dibekukan sebelum
     * pemisahan segmen tetap bisa dibekukan per segmen dengan menjalankan
     * command ini untuk periode itu.
     *
     * @return int jumlah Region yang baru dibekukan (minimal satu segmennya)
     */
    public function closePeriod(string $period): int
    {
        self::parsePeriod($period);

        if (! BookPeriod::isLocked($period)) {
            throw ValidationException::withMessages([
                'period' => 'Periode yang masih berjalan belum bisa ditutup. Tunggu bulan berganti.',
            ]);
        }

        $closed = 0;

        $branches = Pop::query()->whereIn('type', ['pusat', 'cabang'])->orderBy('id')->get();

        foreach ($branches as $branch) {
            $createdAny = false;

            foreach (BillingSegment::cases() as $segment) {
                $created = DB::transaction(function () use ($period, $branch, $segment): bool {
                    if (PeriodClosing::query()->where('period', $period)->where('pop_id', $branch->id)->where('segment', $segment->value)->lockForUpdate()->exists()) {
                        return false;
                    }

                    $closing = PeriodClosing::create([
                        'period' => $period,
                        'pop_id' => $branch->id,
                        'segment' => $segment->value,
                        'figures' => $this->figures($period, [$branch->id], $segment)[$branch->id],
                        'closed_by' => null,
                        'closed_at' => now(),
                    ]);

                    $this->audit($closing, 'periode_ditutup', ['period' => $period, 'pop_id' => $branch->id, 'segment' => $segment->value]);

                    return true;
                });

                $createdAny = $createdAny || $created;
            }

            $closed += (int) $createdAny;
        }

        return $closed;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function audit(PeriodClosing $closing, string $action, array $values): void
    {
        AuditLog::create([
            // Ditutup sistem (scheduler), bukan orang.
            'user_id' => null,
            'module' => 'laporan',
            'action' => $action,
            'auditable_type' => PeriodClosing::class,
            'auditable_id' => $closing->id,
            'new_values' => $values,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }
}
