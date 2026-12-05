<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Enums\NotificationType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Events\CollectorActivityUpdated;
use App\Models\BankAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\CustomerBalanceService;
use App\Services\FileUploadService;
use App\Services\InvoiceDiscountService;
use App\Services\PaymentService;
use App\Services\Receipts\ReceiptPresenter;
use App\Support\LikeSearch;
use App\Support\Money;
use App\Support\PerPage;
use App\Support\ReasonValidationRule;
use App\Support\RupiahInput;
use App\Support\SortRequest;
use App\Support\UploadLimit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaymentController extends Controller
{
    /**
     * Display a listing of payments with operational filters.
     */
    public function index(Request $request): View
    {
        $search = LikeSearch::sanitize((string) $request->query('search', ''));
        $popId = $request->query('pop_id', '');
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));
        $method = trim((string) $request->query('method', ''));
        $status = trim((string) $request->query('status', ''));
        $invoiceType = trim((string) $request->query('invoice_type', ''));
        $allowedMethods = array_column(PaymentMethod::cases(), 'value');
        $allowedStatuses = array_column(PaymentStatus::cases(), 'value');

        $query = Payment::query()
            ->applyUserScope()
            ->with(['invoice', 'customer', 'pop', 'receiver', 'collector', 'bankAccount', 'collectorDeposit', 'cashDeposit']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('payment_number', 'like', "%{$search}%")
                    ->orWhere('old_payment_id', 'like', "%{$search}%")
                    ->orWhere('old_transaction_id', 'like', "%{$search}%")
                    ->orWhere('bank_name', 'like', "%{$search}%")
                    ->orWhere('account_number', 'like', "%{$search}%")
                    ->orWhere('sender_name', 'like', "%{$search}%")
                    ->orWhere('note', 'like', "%{$search}%")
                    ->orWhereHas('invoice', function ($invoiceQuery) use ($search) {
                        $invoiceQuery->where('invoice_number', 'like', "%{$search}%")
                            ->orWhere('old_invoice_id', 'like', "%{$search}%")
                            ->orWhere('old_cost_id', 'like', "%{$search}%");
                    })
                    ->orWhereHas('customer', function ($customerQuery) use ($search) {
                        $customerQuery->where('full_name', 'like', "%{$search}%")
                            ->orWhere('customer_code', 'like', "%{$search}%")
                            ->orWhere('old_customer_id', 'like', "%{$search}%")
                            ->orWhere('cid', 'like', "%{$search}%")
                            ->orWhere('primary_phone', 'like', "%{$search}%");
                    });
            });
        }

        if ($popId !== '') {
            $query->where('pop_id', $popId);
        }

        // whereDate() membungkus kolom jadi DATE(payment_date) dan mematikan
        // index. Batas ditulis eksplisit startOfDay/endOfDay — lihat alasan
        // lengkapnya di CustomerReportController::index().
        if ($dateFrom !== '') {
            $query->where('payment_date', '>=', Carbon::parse($dateFrom)->startOfDay());
        }

        if ($dateTo !== '') {
            $query->where('payment_date', '<=', Carbon::parse($dateTo)->endOfDay());
        }

        if ($method !== '' && in_array($method, $allowedMethods, true)) {
            $query->where('payment_method', $method);
        }

        // Pembayaran yang dikembalikan (status `ditolak`) disembunyikan dari
        // daftar — transaksi salah yang sudah dibalik. Tetap bisa dibuka lewat
        // detail (notifikasi/audit) dan terhitung di Laporan Pembayaran.
        if ($status !== '' && in_array($status, $allowedStatuses, true)) {
            $query->where('payment_status', $status);
        } else {
            $query->where('payment_status', PaymentStatus::VALID->value);
        }

        if ($invoiceType !== '') {
            $query->whereHas('invoice', function ($invoiceQuery) use ($invoiceType) {
                $invoiceQuery->where('invoice_type', $invoiceType);
            });
        }

        // Sort header tabel. Kolom "Penerima/Kolektor" SENGAJA tidak dibuatkan
        // sort — nilainya dari 2 relasi berbeda (receiver ATAU collector,
        // salah satu), ambigu jadi satu kolom (keputusan user 2026-11-05).
        $activeSort = SortRequest::apply($request, $query, [
            'payment_number' => 'payment_number',
            'invoice' => fn ($q, $dir) => $q->orderBy(
                Invoice::select('invoice_number')->whereColumn('invoices.id', 'payments.invoice_id'), $dir
            ),
            'customer' => fn ($q, $dir) => $q->orderBy(
                Customer::select('full_name')->whereColumn('customers.id', 'payments.customer_id'), $dir
            ),
            'pop' => fn ($q, $dir) => $q->orderBy(
                Pop::select('name')->whereColumn('pops.id', 'payments.pop_id'), $dir
            ),
            'payment_date' => 'payment_date',
            'payment_method' => 'payment_method',
            'amount' => 'amount',
        ]);
        if ($activeSort === null) {
            $query->latest('payment_date')->latest('id');
        }

        $payments = $query->paginate(PerPage::resolve($request))->withQueryString();
        // Dropdown filter POP cuma buat pilih Cabang — Pusat & Mini POP bukan
        // satuan billing (permintaan user 2026-11-03).
        $pops = Pop::forUser()->where('type', 'cabang')->orderBy('name')->get();

        return view('payments.index', compact(
            'payments',
            'activeSort',
            'pops',
            'search',
            'popId',
            'dateFrom',
            'dateTo',
            'method',
            'status',
            'invoiceType',
            'allowedMethods',
            'allowedStatuses'
        ));
    }

    /**
     * Tab Khusus lebih bayar — daftar READ-ONLY pembayaran yang punya
     * `overpay_amount > 0`. SENGAJA bukan saldo/ledger (§D-5 tetap di luar
     * scope, lihat catatan di docs/plan/analisa-billing-tagihan-pembayaran-
     * kolektor.md): halaman ini murni menampilkan pembayaran mana yang
     * punya kelebihan uang, biar admin tahu ke mana harus menyelesaikannya
     * secara manual. Tidak ada aksi "pakai saldo" di sini.
     *
     * Reuse permission `payments.view` — ini sudut pandang lain dari data
     * yang sama, bukan modul/objek bisnis baru seperti Ticketing.
     */
    public function overpay(Request $request): View
    {
        $search = LikeSearch::sanitize((string) $request->query('search', ''));
        $popId = $request->query('pop_id', '');

        $query = Payment::query()
            ->applyUserScope()
            ->where('payment_status', PaymentStatus::VALID->value)
            ->where('overpay_amount', '>', 0)
            ->with(['invoice', 'customer', 'pop', 'receiver', 'collector', 'bankAccount'])
            ->latest('payment_date')
            ->latest('id');

        if ($search !== '') {
            $query->whereHas('customer', function ($customerQuery) use ($search) {
                $customerQuery->where('full_name', 'like', "%{$search}%")
                    ->orWhere('customer_code', 'like', "%{$search}%")
                    ->orWhere('cid', 'like', "%{$search}%");
            });
        }

        if ($popId !== '') {
            $query->where('pop_id', $popId);
        }

        $totalOverpay = (float) (clone $query)->sum('overpay_amount');
        $payments = $query->paginate(10)->withQueryString();
        $pops = Pop::forUser()->where('type', 'cabang')->orderBy('name')->get();

        return view('payments.overpay', compact('payments', 'pops', 'search', 'popId', 'totalOverpay'));
    }

    /**
     * Display a single payment detail.
     */
    public function show(Payment $payment): View
    {
        abort_unless(
            Payment::query()->applyUserScope()->whereKey($payment->id)->exists(),
            403,
            'Anda tidak memiliki akses ke pembayaran POP ini.'
        );

        $relations = ['invoice.customerService', 'invoice.internetPackage', 'customer', 'pop', 'receiver', 'collector', 'bankAccount', 'collectorDeposit', 'cashDeposit'];

        if (auth()->user()->hasPermission('audit_logs.view')) {
            $relations[] = 'auditLogs.user';
        }

        $payment->load($relations);
        $installmentContext = $payment->installmentContext();
        // Lembar cetak A4 di halaman ini memakai isi yang sama persis dengan
        // struk thermal & kartu kolektor — lihat ReceiptPresenter.
        $kwitansi = app(ReceiptPresenter::class)->for($payment);

        return view('payments.show', compact('payment', 'installmentContext', 'kwitansi'));
    }

    /**
     * Struk/kwitansi cetak untuk satu pembayaran.
     *
     * Dipakai tombol "Cetak Struk" di Modal Hub List Pelanggan dan dari detail
     * pembayaran. Scope POP dicek ulang di sini — struk memuat identitas dan
     * nominal pelanggan, jadi tidak boleh bisa dibuka lintas cabang cuma karena
     * ID pembayarannya ketebak.
     */
    public function receipt(Payment $payment): View
    {
        abort_unless(
            Payment::query()->applyUserScope()->whereKey($payment->id)->exists(),
            403,
            'Anda tidak memiliki akses ke pembayaran POP ini.'
        );

        $payment->load(['invoice.internetPackage', 'customer', 'pop', 'receiver', 'collector']);
        $installmentContext = $payment->installmentContext();
        $kwitansi = app(ReceiptPresenter::class)->for($payment);

        return view('payments.receipt', compact('payment', 'installmentContext', 'kwitansi'));
    }

    /**
     * Show payment input form for an invoice.
     */
    public function create(Invoice $invoice): View
    {
        $this->authorizeInvoiceAccess($invoice);

        $invoice->load(['customer', 'pop', 'customerService', 'internetPackage']);

        // Urutan cicilan yang AKAN dibuat kalau form ini disimpan. Cuma
        // pembayaran VALID yang dihitung — pembayaran ditolak tidak boleh
        // menggeser nomor cicilan, kalau tidak riwayat jadi bolong.
        $nextInstallmentNumber = $invoice->payments()
            ->where('payment_status', PaymentStatus::VALID->value)
            ->count() + 1;

        // Saldo pelanggan (dari sisa bayar/overpay sebelumnya) — dipakai
        // checklist "Pakai saldo pelanggan" di atas Catatan. 0 kalau invoice
        // tak terhubung pelanggan.
        $customerBalance = $invoice->customer
            ? app(CustomerBalanceService::class)->balance($invoice->customer)
            : 0.0;

        $bankAccounts = BankAccount::query()->active()->orderBy('bank_name')->orderBy('account_number')->get();

        // Peringatan piutang lama (ADHOC-84 §2.4) — non-blokir, server-side
        // (aturan CLAUDE.md "target aksi/data dirender server").
        $olderUnpaidInvoices = $invoice->olderUnpaidInvoices();

        // Diskon tagihan saat pembayaran (ADHOC-351) — field hanya dirender
        // kalau user berhak (K5) DAN tagihan eligible. Dihitung di sini,
        // bukan di Blade/JS, biar Form Bayar & Modal Bayar Cepat (JSON
        // InvoiceController::show()) selalu sepakat satu sumber.
        $discountEligibility = auth()->user()->hasPermission('invoices.update')
            ? app(InvoiceDiscountService::class)->eligibility($invoice)
            : ['eligible' => false, 'reason' => null, 'periode_terkunci' => false];

        return view('payments.create', compact('invoice', 'nextInstallmentNumber', 'customerBalance', 'bankAccounts', 'olderUnpaidInvoices', 'discountEligibility'));
    }

    /**
     * Store payment and update invoice paid/remaining amounts.
     */
    public function store(Request $request, Invoice $invoice): RedirectResponse|JsonResponse
    {
        $this->authorizeInvoiceAccess($invoice);

        if ($invoice->invoice_status === InvoiceStatus::LUNAS) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Tagihan ini sudah lunas.'], 422);
            }

            return redirect()
                ->route('invoices.show', $invoice->id)
                ->withErrors(['amount' => 'Tagihan ini sudah lunas.']);
        }

        if ($invoice->invoice_status === InvoiceStatus::BATAL) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Tagihan yang batal tidak dapat menerima pembayaran.'], 422);
            }

            return redirect()
                ->route('invoices.show', $invoice->id)
                ->withErrors(['amount' => 'Tagihan yang batal tidak dapat menerima pembayaran.']);
        }

        // Piutang yang sudah dihapus buku tidak menerima pembayaran sebelum
        // hapus bukunya dibatalkan — kalau tidak, uangnya masuk ke invoice
        // yang statusnya tak dihitung di laporan mana pun.
        if ($invoice->invoice_status === InvoiceStatus::TAK_TERTAGIH) {
            $pesan = 'Tagihan ini sudah dihapus buku (tak tertagih). Batalkan hapus buku dulu sebelum mencatat pembayaran.';

            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $pesan], 422);
            }

            return redirect()
                ->route('invoices.show', $invoice->id)
                ->withErrors(['amount' => $pesan]);
        }

        // Submit ulang dengan kunci yang sama TIDAK menyimpan payment kedua.
        // Dicek sebelum validasi, sama seperti jalur kolektor: pada submit
        // ulang tagihannya sudah lunas dari submit pertama, jadi validasi pasti
        // gagal dan pengguna menerima error untuk pembayaran yang sebenarnya
        // berhasil.
        $duplikat = $this->existingPaymentFor($request);

        if ($duplikat) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Pembayaran {$duplikat->payment_number} sudah tercatat sebelumnya — tidak diproses ulang.",
                    'payment' => [
                        'payment_number' => $duplikat->payment_number,
                        'amount' => (float) $duplikat->amount,
                    ],
                    'already_processed' => true,
                ]);
            }

            return redirect()
                ->route('invoices.show', $invoice->id)
                ->with('success', "Pembayaran {$duplikat->payment_number} sudah tercatat sebelumnya — tidak diproses ulang.");
        }

        // `150.000` yang diketik kasir = seratus lima puluh ribu, bukan 150,0.
        // Tanpa normalisasi ini titiknya dibaca sebagai desimal Inggris dan
        // pembayaran tercatat 1.000 kali lebih kecil TANPA satu pun error.
        $request->merge(['amount' => RupiahInput::parse($request->input('amount'))]);
        if ($request->filled('use_balance_amount')) {
            $request->merge(['use_balance_amount' => RupiahInput::parse($request->input('use_balance_amount'))]);
        }
        if ($request->filled('discount')) {
            $request->merge(['discount' => RupiahInput::parse($request->input('discount'))]);
        }

        if ((float) $request->input('amount') === 0.0 && (float) $request->input('use_balance_amount') > 0) {
            $request->merge(['payment_method' => PaymentMethod::CASH->value]);
        }

        // Diskon tagihan saat pembayaran (ADHOC-351, K5) — field ini hanya
        // milik pemegang `invoices.update`. Request yang tetap membawanya
        // tanpa permission ditolak di sini (403), bukan diam-diam diabaikan
        // — kalau tidak, admin yang tidak berhak bisa "mencoba" lewat request
        // mentah dan baru tahu gagal dari hasil, bukan dari larangan tegas.
        if (($request->filled('discount') || $request->filled('discount_reason')) && ! auth()->user()->hasPermission('invoices.update')) {
            abort(403, 'Anda tidak memiliki hak untuk memberi diskon tagihan.');
        }

        // Aturan bersama dengan update() (Edit Pembayaran, ADHOC-108) — lihat
        // paymentRules(). `amount` = TOTAL uang tunai/transfer/kolektor yang
        // diserahkan pelanggan (di luar saldo), tidak dibatasi sisa tagihan:
        // kalau amount+saldo melebihi sisa, kelebihannya otomatis dipisah
        // jadi overpay_amount di transaction PaymentService — admin tak
        // perlu hitung sendiri "sisa tagihan dikurangi total" (2026-08-04,
        // lihat docs/plan/analisa-billing-tagihan-pembayaran-kolektor.md §D-5).
        $validated = $request->validate($this->paymentRules(forUpdate: false, request: $request));

        $proofPath = null;
        if ($request->hasFile('proof_file')) {
            $invoice->loadMissing('customer');
            $proofPath = FileUploadService::uploadPaymentProof(
                $request->file('proof_file'),
                $invoice->customer,
                $invoice->invoice_type?->value,
                $validated['payment_date']
            );
        }

        try {
            $payment = app(PaymentService::class)->record($invoice, $validated, $proofPath);
        } catch (\InvalidArgumentException $e) {
            // PaymentObserver::rejectBurstDuplicate() menolak pembayaran kembar
            // dalam jendela 5 menit. Itu kondisi yang memang diantisipasi —
            // klik dobel — jadi tak pantas keluar sebagai 500. Ditolak lagi di
            // sini, tapi sebagai pesan validasi yang bisa dibaca admin.
            // Penolakan LAIN dari observer (mis. nominal ≤ 0) tetap dilempar.
            if (! str_contains($e->getMessage(), 'Duplicate payment detected')) {
                throw $e;
            }

            throw ValidationException::withMessages([
                'amount' => 'Pembayaran dengan tanggal dan nominal yang sama baru saja tercatat untuk tagihan ini.',
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // Dua request kembar tiba nyaris bersamaan: yang kalah balapan
            // ditolak indeks unique, bukan menyimpan payment kedua. Pengecekan
            // di awal method tidak cukup — di antara pengecekan dan penyimpanan
            // masih ada celah, dan indeks database inilah penjaga terakhirnya.
            $duplikat = $this->existingPaymentFor($request);

            // Tanpa kunci idempotensi tak ada yang bisa ditelusuri — lempar apa
            // adanya. Duplikat pada jalur itu ditahan
            // PaymentObserver::rejectBurstDuplicate() di atas, bukan di sini;
            // `payments_invoice_date_amount_unique` sudah DI-DROP 2026-08-03
            // karena ikut menolak cicilan yang sah.
            if (! $duplikat) {
                throw $e;
            }

            return $request->expectsJson()
                ? response()->json([
                    'success' => true,
                    'message' => "Pembayaran {$duplikat->payment_number} sudah tercatat sebelumnya — tidak diproses ulang.",
                    'already_processed' => true,
                ])
                : redirect()
                    ->route('invoices.show', $invoice->id)
                    ->with('success', "Pembayaran {$duplikat->payment_number} sudah tercatat sebelumnya — tidak diproses ulang.");
        }

        if ($request->expectsJson()) {
            $payment->invoice->refresh();

            return response()->json([
                'success' => true,
                'message' => "Pembayaran {$payment->payment_number} berhasil dicatat.",
                'payment' => [
                    'id' => $payment->id,
                    'payment_number' => $payment->payment_number,
                    'amount' => (float) $payment->amount,
                ],
                'invoice' => [
                    'id' => $payment->invoice->id,
                    'invoice_status' => $payment->invoice->invoice_status,
                    'paid_amount' => (float) $payment->invoice->paid_amount,
                    'remaining_amount' => (float) $payment->invoice->remaining_amount,
                ],
            ]);
        }

        return redirect()
            ->route('invoices.show', $invoice->id)
            ->with('success', "Pembayaran {$payment->payment_number} berhasil dicatat.");
    }

    /**
     * Pembayaran yang sudah pernah tersimpan dengan kunci idempotensi ini.
     *
     * Tanpa kunci (pemanggil lama / JSON tanpa form) selalu null — perilakunya
     * persis seperti sebelum penahan ini ada.
     */
    private function existingPaymentFor(Request $request): ?Payment
    {
        $key = trim((string) $request->input('idempotency_key'));

        if ($key === '') {
            return null;
        }

        return Payment::where('idempotency_key', $key)->first();
    }

    /**
     * Void/reject payment yang salah input. Invoice ikut terkoreksi otomatis
     * di transaksi yang sama lewat Invoice::recalculateFromPayments() —
     * `Payment.php` sudah lama mengantisipasi `payment_status → DITOLAK`
     * (audit action 'cancel'), tapi tanpa ini invoice akan tetap menghitung
     * payment yang sudah ditolak sebagai lunas. Jebakan laten yang sekarang
     * ditutup (docs/plan/analisa-billing-tagihan-pembayaran-kolektor.md
     * §A-6, §A-7 #7).
     */
    public function reject(Request $request, Payment $payment): RedirectResponse
    {
        abort_unless(
            Payment::query()->applyUserScope()->whereKey($payment->id)->exists(),
            403,
            'Anda tidak memiliki akses ke pembayaran POP ini.'
        );

        if ($payment->payment_status === PaymentStatus::DITOLAK) {
            return redirect()
                ->route('payments.show', $payment->id)
                ->withErrors(['reject_reason' => 'Pembayaran ini sudah dikembalikan sebelumnya.']);
        }

        // Batas koreksi = titik verifikasi setoran. Sebelum itu payment masih
        // sekadar catatan; sesudahnya uang fisiknya sudah dihitung dan
        // diserahterimakan dua pihak, dan setoran terverifikasi adalah dokumen
        // yang mereka sepakati. Menolak payment di dalamnya = mengubah dokumen
        // itu belakangan, yaitu persis cara jejak uang bisa dihapus diam-diam.
        //
        // Koreksi yang benar: pembayaran pembalik (bertanda + beralasan) yang
        // menerbitkan Kurang/Lebih Setor baru — setoran lama tak disentuh.
        $deposit = $payment->collectorDeposit;
        if ($deposit && $deposit->status->isVerified()) {
            return redirect()
                ->route('payments.show', $payment->id)
                ->withErrors([
                    'reject_reason' => "Pembayaran ini sudah masuk setoran {$deposit->deposit_number} yang berstatus {$deposit->status->label()}. Setoran terverifikasi tidak boleh diubah — pembayaran ini tidak bisa dikembalikan.",
                ]);
        }

        // Pembayaran bulan yang sudah tutup buku TETAP boleh dikembalikan —
        // transaksi salah harus bisa dibalik kapan pun ketahuannya. Buku lama
        // tidak disentuh: laporan menghitung pembayaran ini sah sampai
        // `rejected_at`, dan pengembaliannya jadi kolom "Dikembalikan" di
        // bulan berjalan (CollectorMonthlyReportService::countedAsOf()).
        $validated = $request->validate([
            'reject_reason' => ReasonValidationRule::required(1000),
        ]);

        DB::transaction(function () use ($payment, $validated) {
            $payment->update([
                'payment_status' => PaymentStatus::DITOLAK->value,
                'reject_reason' => $validated['reject_reason'],
                'rejected_at' => now(),
                'rejected_by' => auth()->id(),
            ]);

            $lockedInvoice = Invoice::query()
                ->whereKey($payment->invoice_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedInvoice->recalculateFromPayments();

            // Kredit saldo pelanggan yang lahir dari lebih bayar payment ini
            // ikut dibalik — kalau tidak, pelanggan tetap punya saldo aktif
            // dari uang yang ternyata tak pernah sah tercatat.
            app(CustomerBalanceService::class)->reverseCreditForPayment($payment);

            // G5 (ADHOC-92) — payment yang MEMAKAI saldo (manual atau
            // auto-pay) juga harus kembalikan saldonya kalau ditolak. Tanpa
            // ini, saldo yang sudah "dipakai" hilang permanen padahal
            // pembayarannya sendiri dibatalkan.
            if ((float) $payment->balance_used_amount > 0) {
                app(CustomerBalanceService::class)->reverseDebitForPayment($payment);
            }
        });

        // Notif ke yang mencatat setoran (kolektor lapangan kalau ada, kalau
        // gak staf yang input langsung) — sebelumnya penolakan gak ngasih tau
        // siapa pun, kolektor baru sadar pas ngecek worklist-nya sendiri
        // (docs/plan/analisa-status-implementasi-notifikasi.md §5).
        $this->notifyPaymentRecorderIfDifferentActor($payment, auth()->user(), $validated['reject_reason']);

        // Kalau yang ditolak adalah uang tagihan kolektor, SALDONYA TURUN.
        // Notifikasi mendarat di lonceng, tapi Worklist yang sedang terbuka
        // tetap memajang saldo lama — bentuknya persis "angka berubah tanpa
        // penjelasan" yang modul ini justru ada untuk mencegah.
        if ($payment->collected_by && $payment->pop_id) {
            $kolektor = User::find($payment->collected_by);

            if ($kolektor) {
                CollectorActivityUpdated::dispatch(
                    $kolektor,
                    (int) $payment->pop_id,
                    'pembayaran_ditolak',
                    1,
                    (float) $payment->amount,
                    $payment->payment_number,
                );
            }
        }

        return redirect()
            ->route('payments.show', $payment->id)
            ->with('success', "Pembayaran {$payment->payment_number} berhasil dikembalikan.");
    }

    private function notifyPaymentRecorderIfDifferentActor(Payment $payment, User $actor, string $reason): void
    {
        $recorderId = $payment->collected_by ?? $payment->received_by;
        $recorder = $recorderId ? User::find($recorderId) : null;

        if (! $recorder || $recorder->id === $actor->id) {
            return;
        }

        $recorder->notify(new AppNotification(
            title: 'Pembayaran Dikembalikan: '.$payment->payment_number,
            message: "Pembayaran {$payment->payment_number} yang Anda catat dikembalikan {$actor->name}. Alasan: {$reason}",
            actionUrl: route('payments.show', $payment->id, false),
            type: NotificationType::ERROR
        ));
    }

    /**
     * Halaman Edit Pembayaran (ADHOC-108) — bukan modal. Aturan CLAUDE.md
     * "aksi baru: 3 pola" — mutasi data (nulis ledger, validasi server
     * majemuk) wajib halaman tersendiri: `back()->withErrors()->withInput()`
     * kembali ke *referer*, dan modal di atas halaman List akan menutup diri
     * lalu menampilkan List kosong tanpa pesan error yang nyantol.
     */
    public function edit(Payment $payment): View|RedirectResponse
    {
        abort_unless(
            Payment::query()->applyUserScope()->whereKey($payment->id)->exists(),
            403,
            'Anda tidak memiliki akses ke pembayaran POP ini.'
        );

        $payment->load(['invoice', 'customer', 'bankAccount', 'collectorDeposit', 'cashDeposit']);

        // Satu sumber "boleh diedit?" (Payment::editBlockedReason()) — kalau
        // sudah terkunci, jangan render form yang toh akan ditolak service.
        if (($blockedReason = $payment->editBlockedReason()) !== null) {
            return redirect()
                ->route('payments.show', $payment->id)
                ->withErrors(['payment' => $blockedReason]);
        }

        $bankAccounts = BankAccount::query()->active()->orderBy('bank_name')->orderBy('account_number')->get();
        $collectors = User::query()
            ->whereHas('role', fn ($q) => $q->where('name', 'kolektor')->orWhere('code', 'kolektor'))
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        $customerBalance = $payment->customer
            ? app(CustomerBalanceService::class)->balance($payment->customer)
            : 0.0;

        // Sisa tagihan TANPA payment ini sendiri — sama rumus dengan
        // PaymentService::revise() (di sana dihitung ulang dengan lock,
        // di sini murni tampilan). Kalau payment ini dihapus, ini sisanya.
        $remainingWithoutThisPayment = Money::atLeastZero(Money::sub(
            $payment->invoice->total_amount,
            Money::of(
                $payment->invoice->payments()
                    ->where('payment_status', PaymentStatus::VALID->value)
                    ->where('id', '!=', $payment->id)
                    ->sum('amount')
            )
        ));

        // Nominal tunai awal form = kebalikan auto-split record()/revise():
        // amount (diterapkan) + overpay (lebih) − saldo dipakai = tunai yang
        // dulu diserahkan pelanggan di luar saldo.
        $initialTunaiAmount = Money::atLeastZero(Money::sub(
            Money::add($payment->amount, (float) ($payment->overpay_amount ?? 0)),
            (float) $payment->balance_used_amount
        ));

        // Payment yang tertaut setoran APA PUN (pending sekalipun): metode &
        // kolektor dibekukan di form — lihat PaymentService::revise() F3.4.
        $isFrozenToDeposit = $payment->collector_deposit_id !== null || $payment->cash_deposit_id !== null;

        return view('payments.edit', compact(
            'payment',
            'bankAccounts',
            'collectors',
            'customerBalance',
            'remainingWithoutThisPayment',
            'initialTunaiAmount',
            'isFrozenToDeposit'
        ));
    }

    /**
     * Aturan validasi BERSAMA `store()` (form Bayar) & `update()` (Edit
     * Pembayaran, ADHOC-108) — satu sumber, supaya field yang bisa diisi
     * saat bayar tidak diam-diam berbeda aturannya di form Edit. Payment
     * metode Saldo SENGAJA dikecualikan dari pilihan (K5) — itu cuma
     * dibuat sistem, tidak pernah dipilih manual dari form mana pun.
     *
     * @return array<string, mixed>
     */
    private function paymentRules(bool $forUpdate, ?Request $request = null): array
    {
        $rules = [
            'payment_date' => 'required|date|before_or_equal:today',
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)->except(PaymentMethod::SALDO)],
            'bank_account_id' => 'required_if:payment_method,transfer|nullable|integer|exists:bank_accounts,id',
            'sender_name' => 'nullable|string|max:150',
            'collected_by' => [
                'required_if:payment_method,kolektor',
                'nullable',
                'exists:users,id',
                function ($attribute, $value, $fail) {
                    if (! $value) {
                        return;
                    }

                    $collector = User::find($value);

                    if (! $collector || ! $collector->hasRole('kolektor')) {
                        $fail('User yang dipilih bukan kolektor.');
                    }
                },
            ],
            'use_balance_amount' => 'nullable|numeric|min:0',
            'is_advance_payment' => 'sometimes|boolean',
            'amount' => [
                'required',
                'numeric',
                'min:0',
                'max:99999999.99',
                function ($attribute, $value, $fail) use ($request) {
                    $amount = (float) $value;
                    $useBalance = (float) ($request?->input('use_balance_amount') ?? 0);
                    if (($amount + $useBalance) < 1) {
                        $fail('Nominal pembayaran wajib diisi minimal Rp 1 atau menggunakan Saldo Pelanggan.');
                    }
                },
            ],
            'proof_file' => 'nullable|file|mimes:jpg,jpeg,png,pdf|'.UploadLimit::rule(),
            'note' => 'required_if:payment_method,lainnya|nullable|string|max:1000',
        ];

        if ($forUpdate) {
            // K2 — alasan koreksi OPSIONAL (keputusan user 2026-09-28).
            $rules['reason'] = 'nullable|string|max:1000';
        } else {
            $rules['idempotency_key'] = 'nullable|string|max:191';

            // Diskon tagihan (ADHOC-351, K10) — SENGAJA cuma di store(), tidak
            // di update()/Edit Pembayaran: koreksi diskon lewat tolak lalu
            // bayar ulang, bukan field di form Edit.
            $rules['discount'] = 'nullable|numeric|min:0';
            $rules['discount_reason'] = 'nullable|string|max:255';
        }

        return $rules;
    }

    /**
     * Edit Pembayaran PENUH (ADHOC-108) — bukan cuma metode/tanggal seperti
     * jalur lama, nominal & saldo dipakai ikut bisa dikoreksi. Semua guard
     * (tutup buku, setoran terverifikasi, payment Saldo, invoice batal) ada
     * di `PaymentService::revise()`, dicek ulang DI BAWAH LOCK — method ini
     * cuma menyiapkan input & menyerahkan ke sana.
     */
    public function update(Request $request, Payment $payment): RedirectResponse|JsonResponse
    {
        abort_unless(
            Payment::query()->applyUserScope()->whereKey($payment->id)->exists(),
            403,
            'Anda tidak memiliki akses ke pembayaran POP ini.'
        );

        $payment->load(['collectorDeposit', 'cashDeposit', 'invoice', 'customer']);

        if (($blockedReason = $payment->editBlockedReason()) !== null) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $blockedReason], 422);
            }

            return redirect()
                ->route('payments.show', $payment->id)
                ->withErrors(['payment' => $blockedReason]);
        }

        // Sama alasannya dengan store(): kasir mengetik "150.000" = seratus
        // lima puluh ribu, bukan 150,0. use_balance_amount ikut dinormalkan
        // di sini (beda dari store() yang belum menormalkannya) — field ini
        // baru pertama kali WAJIB bisa diisi manusia lewat form Edit dengan
        // masking ribuan yang sama seperti Nominal Diterima.
        $request->merge(['amount' => RupiahInput::parse($request->input('amount'))]);
        if ($request->filled('use_balance_amount')) {
            $request->merge(['use_balance_amount' => RupiahInput::parse($request->input('use_balance_amount'))]);
        }

        if ((float) $request->input('amount') === 0.0 && (float) $request->input('use_balance_amount') > 0) {
            $request->merge(['payment_method' => PaymentMethod::CASH->value]);
        }

        $validated = $request->validate($this->paymentRules(forUpdate: true, request: $request));

        $proofPath = null;
        if ($request->hasFile('proof_file')) {
            $payment->loadMissing('customer', 'invoice');
            $proofPath = FileUploadService::uploadPaymentProof(
                $request->file('proof_file'),
                $payment->customer,
                $payment->invoice?->invoice_type?->value,
                $validated['payment_date']
            );
        }

        $oldAmount = (float) $payment->amount;
        $oldCollectedBy = $payment->collected_by;

        // ValidationException dari revise() (tutup buku, setoran
        // terverifikasi, saldo tak cukup, dst) SENGAJA tidak ditangkap di
        // sini — biar Laravel redirect back() ke halaman Edit (referer)
        // dengan error + input lama, pola PRG yang sama dengan store().
        $payment = app(PaymentService::class)->revise($payment, $validated, $proofPath);

        // Kolektor terkait (lama ATAU baru) & nominal berubah → Worklist
        // yang sedang terbuka tak memajang saldo lama (pola sama reject()).
        $affectedCollectorId = $payment->collected_by ?? $oldCollectedBy;
        if ($affectedCollectorId && $payment->pop_id && ! Money::equals($oldAmount, (float) $payment->amount)) {
            $kolektor = User::find($affectedCollectorId);

            if ($kolektor) {
                CollectorActivityUpdated::dispatch(
                    $kolektor,
                    (int) $payment->pop_id,
                    'pembayaran_dikoreksi',
                    1,
                    (float) $payment->amount,
                    $payment->payment_number,
                );
            }
        }

        if ($request->expectsJson()) {
            $payment->invoice->refresh();

            return response()->json([
                'success' => true,
                'message' => "Pembayaran {$payment->payment_number} berhasil diperbarui.",
                'payment' => [
                    'id' => $payment->id,
                    'payment_number' => $payment->payment_number,
                    'payment_method' => $payment->payment_method,
                    'payment_date' => $payment->payment_date?->format('Y-m-d'),
                    'amount' => (float) $payment->amount,
                    'bank_name' => $payment->bank_name,
                    'account_number' => $payment->account_number,
                    'sender_name' => $payment->sender_name,
                    'note' => $payment->note,
                ],
            ]);
        }

        return redirect()
            ->route('payments.show', $payment->id)
            ->with('success', "Pembayaran {$payment->payment_number} berhasil diperbarui.");
    }

    private function authorizeInvoiceAccess(Invoice $invoice): void
    {
        abort_unless(
            Invoice::query()->applyUserScope()->whereKey($invoice->id)->exists(),
            403,
            'Anda tidak memiliki akses ke tagihan POP ini.'
        );
    }
}
