<?php

namespace Tests\Feature;

use App\Services\CustomerQrTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Bug ditemukan lewat uji browser 2026-12-16 (halaman pilihan QR): listener
 * submit global di layouts/app membaca `form.action` / `form.method` sebagai
 * PROPERTI. Di DOM, form yang punya field bernama `action` (QR chooser,
 * Detail Task, Audit Log, Reassign gudang) atau `method` (filter Laporan
 * Kolektor & Pembayaran) membuat properti itu menunjuk ke ELEMEN field-nya,
 * bukan string. Akibatnya `form.action.includes is not a function` dilempar,
 * listener berhenti sebelum `preventDefault()`, dan form terkirim TANPA dialog
 * "Yakin?" — termasuk aksi Reassign gudang yang mengubah data.
 *
 * Yang benar: baca lewat `getAttribute('action'|'method')`, dan kirim lewat
 * `HTMLFormElement.prototype.submit.call(form)` (field bernama `submit` juga
 * menimpa `form.submit`). Test ini menjaga agar akses properti rawan itu tak
 * kembali ke handler. Bukti perilaku di browser: uji Playwright di halaman
 * pilihan QR (dialog muncul, tanpa pageerror) — lihat docs/TASKS.md ADHOC-386.
 */
class DialogKonfirmasiFormBerFieldActionTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    /**
     * Efek samping perbaikan di atas: form pilihan QR (field `action`) dulu
     * "lolos" dialog karena TypeError. Form itu cuma MEMILIH tujuan (Bayar /
     * Lapor Tiket) — penyimpanan baru terjadi di halaman tujuan — jadi dialog
     * "yakin ingin menyimpan data ini?" di sana menyesatkan dan menambah satu
     * ketukan di lapangan. Wajib `no-confirm`.
     */
    #[Test]
    public function form_pilihan_qr_tidak_memunculkan_dialog_simpan(): void
    {
        config(['qr.secret' => 'test-qr-hmac-secret-dialog', 'qr.portal_base_url' => 'https://portal.test']);
        $this->bootAgentScenario();
        $pop = $this->makePop('DLG1');
        $kolektor = $this->makeUser('kolektor', $pop);
        $customer = $this->makeCustomer($pop, 'C-DLG-001', $kolektor);
        $this->makeInvoice($customer, 100000);

        $qr = app(CustomerQrTokenService::class);
        $token = $qr->issue($customer);
        $code = $token->token.'.'.$qr->signature((int) $customer->pop_id, $customer->customer_code, $token->token);

        $html = $this->actingAs($kolektor)
            ->get(route('qr.scan.choose', ['code' => $code]))
            ->assertOk()
            ->getContent();

        $action = preg_quote(route('qr.scan.choose.confirm', ['code' => $code]), '/');
        preg_match_all('/<form\b[^>]*action="'.$action.'"[^>]*>/', $html, $forms);

        $this->assertCount(2, $forms[0], 'Halaman pilihan QR mestinya punya 2 form (Bayar & Lapor Tiket).');
        foreach ($forms[0] as $form) {
            $this->assertMatchesRegularExpression('/class="[^"]*\bno-confirm\b/', $form, "Form pilihan QR tanpa no-confirm: {$form}");
        }
    }

    #[Test]
    public function handler_konfirmasi_global_tidak_membaca_properti_form_yang_bisa_tertimpa_field(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));

        $start = strpos($layout, "window.pageListen(document, 'submit'");
        $this->assertNotFalse($start, 'Listener submit global tidak ditemukan di layouts/app.');
        $end = strpos($layout, '</script>', $start);
        $handler = substr($layout, $start, $end - $start);

        foreach (['form.action', 'form.method', 'form.submit()'] as $rawan) {
            $this->assertStringNotContainsString(
                $rawan,
                $handler,
                "Handler konfirmasi memakai `{$rawan}` — tertimpa kalau form punya field bernama sama. Pakai getAttribute()/HTMLFormElement.prototype.submit.call(form)."
            );
        }
    }
}
