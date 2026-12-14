<?php

namespace App\Http\Controllers;

use App\Enums\NotificationType;
use App\Enums\WorkflowTransition;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerAcquisition;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\BusinessDevelopmentVerificationQueue;
use App\Services\CustomerVerificationDetailService;
use App\Services\EffectiveAccessService;
use App\Services\InitialInvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Antrean "Menunggu Verifikasi BD" — pelanggan kategori Bisnis
 * (`package_categories.installation_fee_approval_role_id` terisi) yang
 * sudah lolos verifikasi CS (`CustomerVerificationController::finalVerify()`,
 * data teknis sudah kelar, prorata sudah dihitung) tapi BELUM resmi ACTIVE
 * DAN Invoice Awal-nya BELUM terbit — nyangkut di
 * `WorkflowTransition::WAITING_BUSINESS_DEVELOPMENT_VERIFICATION` sampai
 * Business Development (BD) mengisi "Biaya Instalasi" & menekan
 * "Verifikasi & Aktifkan" di sini.
 *
 * SATU aksi, DUA efek sekaligus (dikonfirmasi user, TANPA jalur tolak):
 *   1. Menerbitkan Invoice AWAL yang DITUNDA CS (`finalVerify()` cuma
 *      menitipkan snapshot hitungannya ke `customers.pending_initial_invoice`)
 *      — **SATU invoice** yang mencatat biaya yang diverifikasi CS *dan*
 *      biaya yang divalidasi BD sekaligus (`InitialInvoiceService::
 *      withInstallationFee()` menyuntikkan nominal BD ke snapshot CS SEBELUM
 *      `issue()` dipanggil). Koreksi 2026-09-16: sebelumnya di sini
 *      diterbitkan DUA invoice terpisah (Invoice Awal + Invoice Biaya
 *      Instalasi lewat `InstallationFeeInvoiceService`) — ditandai user
 *      sebagai bug ("kenapa muncul 2 tagihan pada 1 pelanggan"), niat
 *      aslinya memang SATU tagihan yang mencatat kedua komponen biaya.
 *      Aman digabung di sini karena Invoice Awal BELUM PERNAH terbit
 *      sebelum titik ini — beda dari `CustomerAcquisitionController::
 *      updateInstallationFee()` (fallback buat pelanggan yang Invoice
 *      Awal-nya SUDAH terbit lama & mungkin sudah lunas, di situ TETAP
 *      wajib invoice terpisah lewat `InstallationFeeInvoiceService`, JANGAN
 *      disatukan juga — beda kondisi, bukan inkonsistensi).
 *   2. Transisi status pelanggan ke ACTIVE — `CustomerObserver` otomatis
 *      membuat baris `CustomerAcquisition` (modul Busdev lama,
 *      `/customer-acquisitions`) tepat di titik ini, lalu baris itu
 *      LANGSUNG diisi nominal & invoice-nya (invoice yang SAMA dengan #1)
 *      di request yang sama (tidak pernah kosong/"Menunggu Validasi" di
 *      modul lama buat pelanggan yang lewat jalur ini).
 */
class BusinessDevelopmentVerificationController extends Controller
{
    public function index(Request $request, BusinessDevelopmentVerificationQueue $queue): View
    {
        $customers = $queue->forUser($request->user())
            ->with(['customerService.internetPackage', 'pop'])
            ->orderBy('updated_at')
            ->get();

        return view('business-development-verifications.index', compact('customers'));
    }

    public function show(Request $request, Customer $customer): View
    {
        $customer->loadMissing('customerService.internetPackage', 'pop');

        abort_unless($customer->status === WorkflowTransition::WAITING_BUSINESS_DEVELOPMENT_VERIFICATION->value, 404, 'Pelanggan ini tidak sedang menunggu verifikasi BD.');
        abort_unless($customer->canInstallationFeeBeValidatedBy($request->user()), 403, 'Anda tidak punya izin memverifikasi pelanggan kategori paket ini.');

        $access = app(EffectiveAccessService::class);
        $user = $request->user();
        if (! $access->hasAllPopAccess($user) && ! in_array($customer->pop_id, $access->getAllowedPopIds($user), true)) {
            abort(403, 'Pelanggan ini di luar Region scope Anda.');
        }

        // BUKAN halaman terpisah — reuse view `verifications.admin` yang
        // sama persis dipakai CS (`CustomerVerificationController::
        // showAdmin()`, tab Registrasi/Survey/Pemasangan/Pengujian
        // identik), cuma tab "Verifikasi"-nya sendiri yang region beda isi
        // (lihat `$isWaitingBdStage` di view) — diminta eksplisit user
        // biar BD bisa ninjau data teknis lengkap sebelum isi Biaya
        // Instalasi, bukan cuma form kosong.
        $detail = app(CustomerVerificationDetailService::class)->load($customer);

        return view('verifications.admin', array_merge(['customer' => $customer], $detail));
    }

    public function verify(Request $request, Customer $customer, InitialInvoiceService $initialInvoiceService): RedirectResponse
    {
        $customer->loadMissing('customerService.internetPackage', 'pop');

        abort_unless($customer->status === WorkflowTransition::WAITING_BUSINESS_DEVELOPMENT_VERIFICATION->value, 404, 'Pelanggan ini tidak sedang menunggu verifikasi BD.');
        abort_unless($customer->canInstallationFeeBeValidatedBy($request->user()), 403, 'Anda tidak punya izin memverifikasi pelanggan kategori paket ini.');

        $access = app(EffectiveAccessService::class);
        $user = $request->user();
        if (! $access->hasAllPopAccess($user) && ! in_array($customer->pop_id, $access->getAllowedPopIds($user), true)) {
            abort(403, 'Pelanggan ini di luar Region scope Anda.');
        }

        // Snapshot dititipkan CS di `finalVerify()` — kalau kosong berarti
        // data cacat (mis. dimanipulasi lewat tinker/migrasi), jangan
        // lanjut menerbitkan invoice dengan angka kosong/nol.
        abort_if(! $customer->pending_initial_invoice, 422, 'Data tagihan awal dari CS tidak ditemukan — hubungi CS untuk verifikasi ulang.');

        $validated = $request->validate([
            'installation_fee' => ['required', 'numeric', 'min:0.01'],
        ]);

        DB::transaction(function () use ($customer, $validated, $initialInvoiceService) {
            $pending = $customer->pending_initial_invoice;

            // Suntik nominal BD ke snapshot CS (biaya CS di snapshot masih 0,
            // lihat CustomerVerificationController::finalVerify()), lalu
            // terbitkan SATU invoice yang sudah mencatat kedua komponen —
            // bukan dihitung dari nol, angka CS-nya tetap yang sudah
            // dikonfirmasi ke pelanggan (lihat docblock kelas ini).
            $billing = $initialInvoiceService->withInstallationFee($pending['billing'], (float) $validated['installation_fee']);

            // Harga "Jual Modem" (ownership modem sewa/beli, 2026-10-09, task
            // 4 koreksi) — dibaca dari snapshot yang SAMA, bukan dihitung
            // ulang: `finalVerify()` sudah menitipkannya di
            // `$pending['billing']['modem_sale_amount']` (lewat
            // `calculate()`). Kategori Bisnis tidak dikecualikan dari "Beli
            // dari Gudang" — tidak ada alasan bisnis buat itu — jadi
            // nominalnya WAJIB ikut diteruskan ke `issue()`, kalau tidak
            // argumen defaultnya (0.0) menimpa `$billing['modem_sale_amount']`
            // di dalam `issue()` dan baris tagihannya lenyap diam-diam padahal
            // SN-nya sudah kejual (ownership CUSTOMER, custody kepotong).
            $modemSaleAmount = (float) ($pending['billing']['modem_sale_amount'] ?? 0);
            // Keterangan + penaut sale (rancangan 2026-10-31 §3/§5) — sama
            // snapshot, sama alasan: diteruskan EKSPLISIT, bukan cuma dibaca
            // otomatis dari `$billing` di dalam `issue()`, biar tujuannya
            // terbaca di titik panggil ini juga.
            $modemSaleDescription = $pending['billing']['modem_sale_description'] ?? null;
            $modemSaleId = $pending['billing']['modem_sale_id'] ?? null;

            $initialInvoice = $initialInvoiceService->issue(
                $customer,
                $customer->customerService,
                $billing,
                $pending['issue_date'],
                auth()->id(),
                $modemSaleAmount,
                $modemSaleDescription,
                $modemSaleId
            );

            $oldStatus = $customer->status;
            $customer->update([
                'status' => WorkflowTransition::ACTIVE->value,
                'pending_initial_invoice' => null,
            ]);

            // CustomerObserver::updated() barusan membuat baris
            // CustomerAcquisition (status berubah ke ACTIVE) — diisi
            // langsung di sini biar gak pernah nongol "Menunggu Validasi"
            // buat pelanggan yang lewat jalur gate ini.
            CustomerAcquisition::where('customer_id', $customer->id)
                ->latest()
                ->first()
                ?->update([
                    'installation_fee' => $validated['installation_fee'],
                    // Sama dengan initial_invoice_id — bukan invoice
                    // terpisah lagi, lihat docblock kelas ini.
                    'installation_fee_invoice_id' => $initialInvoice->id,
                ]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'module' => 'Data Pelanggan',
                'action' => 'activate_from_business_development_verification',
                'auditable_type' => Customer::class,
                'auditable_id' => $customer->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => [
                    'status' => WorkflowTransition::ACTIVE->value,
                    'installation_fee' => $validated['installation_fee'],
                    'initial_invoice_id' => $initialInvoice->id,
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);

            $creator = $customer->creator ?? ($customer->created_by ? User::find($customer->created_by) : null);
            if ($creator && $creator->id !== auth()->id()) {
                $creator->notify(new AppNotification(
                    title: 'Pelanggan Aktif: '.$customer->full_name,
                    message: "Pelanggan {$customer->full_name} resmi aktif — tagihan awal ({$initialInvoice->invoice_number}, termasuk Biaya Instalasi) sudah terbit.",
                    actionUrl: route('customers.show', $customer->id, false),
                    type: NotificationType::SUCCESS
                ));
            }
        });

        return redirect()
            ->route('business-development-verifications.index')
            ->with('success', "Pelanggan {$customer->full_name} berhasil diverifikasi, tagihan awal (termasuk Biaya Instalasi) terbit, pelanggan resmi aktif.");
    }
}
