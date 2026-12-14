<?php

namespace App\Http\Controllers;

use App\Enums\IsolationCaseStatus;
use App\Enums\IsolationPaymentClaimStatus;
use App\Enums\PaymentMethod;
use App\Models\BankAccount;
use App\Models\Invoice;
use App\Models\IsolationCase;
use App\Models\IsolationPaymentClaim;
use App\Services\IsolationPaymentClaimService;
use App\Support\RupiahInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Klaim Bayar NOC (docs/superpowers/specs/2026-11-30-klaim-bayar-noc-isolir-design.md).
 * Controller tipis — seluruh aturan di `IsolationPaymentClaimService`.
 * Kasus & klaim SELALU dicari lewat `applyUserScope()` (Region scope):
 * di luar scope = 404, bukan bocor keberadaannya.
 */
class IsolationPaymentClaimController extends Controller
{
    public function __construct(private readonly IsolationPaymentClaimService $service) {}

    public function index(Request $request): View
    {
        $status = $request->query('status', IsolationPaymentClaimStatus::MENUNGGU_VERIFIKASI->value);
        if ($status !== 'semua' && ! IsolationPaymentClaimStatus::tryFrom($status)) {
            $status = IsolationPaymentClaimStatus::MENUNGGU_VERIFIKASI->value;
        }

        $claims = IsolationPaymentClaim::query()
            ->applyUserScope()
            ->with(['customer:id,full_name,cid', 'pop:id,name', 'claimer:id,name', 'isolationCase:id,case_number'])
            ->when($status !== 'semua', fn ($q) => $q->where('status', $status))
            ->latest('claimed_at')
            ->paginate(25)
            ->withQueryString();

        $pendingCount = IsolationPaymentClaim::query()->applyUserScope()
            ->where('status', IsolationPaymentClaimStatus::MENUNGGU_VERIFIKASI->value)
            ->count();

        return view('isolir-payment-claims.index', compact('claims', 'status', 'pendingCount'));
    }

    public function create(int $isolationCase): View
    {
        $case = $this->findCase($isolationCase);
        abort_unless($case->status === IsolationCaseStatus::SUSPENDED, 404);

        $invoices = $this->service->openInvoices($case);

        $bankAccounts = BankAccount::query()->active()->orderBy('bank_name')->orderBy('account_number')->get();

        return view('isolir-payment-claims.create', [
            'case' => $case,
            'invoices' => $invoices,
            'outstanding' => (float) $invoices->sum('remaining_amount'),
            'bankAccounts' => $bankAccounts,
            'methods' => [PaymentMethod::CASH, PaymentMethod::TRANSFER],
        ]);
    }

    public function store(Request $request, int $isolationCase): RedirectResponse
    {
        $case = $this->findCase($isolationCase);

        // Nominal boleh datang bermasking "10.000" (fallback kalau JS tak jalan);
        // parser yang sama dengan PaymentController, bukan ditebak di view.
        $request->merge(['amount' => RupiahInput::parse($request->input('amount'))]);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', Rule::in([PaymentMethod::CASH->value, PaymentMethod::TRANSFER->value])],
            'bank_account_id' => [
                Rule::requiredIf($request->input('payment_method') === PaymentMethod::TRANSFER->value),
                'nullable',
                Rule::exists('bank_accounts', 'id')->where('is_active', true),
            ],
            'sender_name' => ['nullable', 'string', 'max:255'],
            'received_at' => ['required', 'date', 'before_or_equal:now'],
            // Transfer wajib bukti — admin memverifikasi dari mutasi rekening
            // berbekal bukti ini. Tunai boleh tanpa bukti (foto opsional).
            'proof' => [
                Rule::requiredIf($request->input('payment_method') === PaymentMethod::TRANSFER->value),
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,pdf',
                'max:5120',
            ],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'bank_account_id.required' => 'Rekening tujuan wajib dipilih untuk transfer.',
            'proof.required' => 'Bukti transfer wajib diunggah.',
            'received_at.before_or_equal' => 'Waktu terima tidak boleh di masa depan.',
        ]);

        $claim = $this->service->claim($case, $data, $request->file('proof'), $request->user());

        return redirect()
            ->route('isolir-payment-claims.show', $claim->id)
            ->with('success', "Klaim bayar dicatat dan layanan {$case->customer->full_name} diaktifkan kembali. Pembayaran menunggu verifikasi admin.");
    }

    public function show(int $claim): View
    {
        $claim = $this->findClaim($claim);
        $claim->load(['customer', 'pop', 'claimer', 'verifier', 'bankAccount', 'isolationCase.events.actor']);

        $invoices = Invoice::query()->whereIn('id', $claim->invoice_ids ?? [])->orderBy('due_date')->get();

        return view('isolir-payment-claims.show', compact('claim', 'invoices'));
    }

    public function proof(int $claim): StreamedResponse
    {
        $claim = $this->findClaim($claim);

        abort_unless(
            $claim->proof_path && Storage::disk(IsolationPaymentClaimService::PROOF_DISK)->exists($claim->proof_path),
            404
        );

        return Storage::disk(IsolationPaymentClaimService::PROOF_DISK)->response($claim->proof_path);
    }

    public function approve(Request $request, int $claim): RedirectResponse
    {
        $claim = $this->findClaim($claim);

        $this->service->approve($claim, $request->user());

        $message = 'Klaim disetujui — pembayaran tercatat sah dan tagihan dilunasi.';

        // Shortcut "Setujui" per baris di list (permintaan user 2026-11-30)
        // kembali ke list — aksi list-oriented (docs/PRG_REDIRECT_CONVENTION.md);
        // dari halaman Detail tetap ke Detail.
        if ($request->input('kembali') === 'index') {
            return redirect()->route('isolir-payment-claims.index')->with('success', $message);
        }

        return redirect()->route('isolir-payment-claims.show', $claim->id)->with('success', $message);
    }

    public function reject(Request $request, int $claim): RedirectResponse
    {
        $claim = $this->findClaim($claim);

        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $this->service->reject($claim, $request->user(), $data['rejection_reason']);

        return redirect()
            ->route('isolir-payment-claims.show', $claim->id)
            ->with('success', 'Klaim ditolak — tagihan tetap terbuka dan kasus kembali ke antrean Siap Isolir NOC.');
    }

    private function findCase(int $id): IsolationCase
    {
        return IsolationCase::query()->applyUserScope()->with('customer')->findOrFail($id);
    }

    private function findClaim(int $id): IsolationPaymentClaim
    {
        return IsolationPaymentClaim::query()->applyUserScope()->findOrFail($id);
    }
}
