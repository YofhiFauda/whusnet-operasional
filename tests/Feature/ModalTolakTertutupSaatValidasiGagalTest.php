<?php

namespace Tests\Feature;

use App\Enums\WorkflowTransition;
use App\Models\Customer;
use App\Models\Pop;
use App\Models\RegistrationCancelCategory;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regresi 2026-12-07: form tolak pelanggan ada di MODAL. Kalau server menolak
 * isiannya (mis. Kategori Cancel baru saja dinonaktifkan admin, alasan
 * kepanjangan), `back()->withErrors()` memuat ulang halaman dengan modal
 * TERTUTUP — pesan error ada di dalam modal yang tersembunyi, isian alasan
 * hilang, user mengira tolaknya berhasil padahal pelanggan tidak berubah.
 *
 * Yang diuji: alur nyata submit → redirect → halaman berikutnya. Modal harus
 * dirender terbuka oleh server, action-nya ke route tolak pelanggan yang
 * sama, alasan terisi lagi, dan pesan error terlihat.
 *
 * Batas test: tidak menjalankan JS/Alpine (mis. switchTab di Detail
 * Pelanggan) — yang dicek adalah markup yang dikirim server.
 */
class ModalTolakTertutupSaatValidasiGagalTest extends TestCase
{
    use RefreshDatabase;

    private const ALASAN = 'Lokasi di luar jangkauan ODP terdekat';

    private const PESAN_ERROR = 'Kategori Cancel tidak ditemukan atau sudah nonaktif.';

    /**
     * @return array<string, array{string, string, string, string, string, ?string}>
     *                                                                               [status, halaman, route tolak, id modal, penanda form, tab Detail Pelanggan]
     */
    public static function modalTolak(): array
    {
        return [
            'antrean verifikasi' => [WorkflowTransition::VERIFICATION_ADMIN->value, 'verifications.queue', 'customers.verification.reject', 'rejectModal', 'verification_reject', null],
            'halaman verifikasi admin' => [WorkflowTransition::VERIFICATION_ADMIN->value, 'customers.verification.admin', 'customers.verification.reject', 'rejectModal', 'verification_reject', null],
            'antrean survey' => [WorkflowTransition::WAITING_SURVEY->value, 'surveys.queue', 'customers.survey.cancel', 'cancel-survey-modal', 'survey_cancel', null],
            'detail pelanggan tab survey' => [WorkflowTransition::WAITING_SURVEY->value, 'customers.show', 'customers.survey.cancel', 'cancel-survey-modal', 'survey_cancel', 'survey'],
            'detail pelanggan tab pemasangan' => [WorkflowTransition::WAITING_INSTALLATION->value, 'customers.show', 'customers.installation.cancel', 'cancel-installation-modal', 'installation_cancel', 'pemasangan'],
        ];
    }

    #[Test]
    #[DataProvider('modalTolak')]
    public function modal_tolak_terbuka_lagi_dengan_error_dan_alasan_saat_server_menolak(
        string $status, string $halaman, string $routeTolak, string $modalId, string $penanda, ?string $tab
    ): void {
        $this->loginAsAdmin();
        $customer = Customer::factory()->create([
            'pop_id' => Pop::factory()->create(['type' => 'cabang'])->id,
            'status' => $status,
        ]);
        $nonaktif = RegistrationCancelCategory::query()->active()->firstOrFail();
        $nonaktif->update(['is_active' => false]);

        $urlHalaman = in_array($halaman, ['customers.verification.admin', 'customers.show'], true)
            ? route($halaman, $customer)
            : route($halaman);

        $this->from($urlHalaman)
            ->post(route($routeTolak, $customer), [
                'reason' => self::ALASAN,
                'cancel_category_id' => $nonaktif->id,
                '_reject_form' => $penanda,
                '_reject_customer' => $customer->id,
            ])
            // SENGAJA tanpa assertSessionHasErrors(): session app ini diserialisasi
            // JSON (config/session.php). Assertion session me-start() ulang store
            // in-memory test → error bag jadi objek, lalu request GET berikutnya
            // membangunnya ulang dari objek itu → bag KOSONG (artefak test; di
            // produksi tiap request membaca ulang dari handler). Bukti error ada:
            // pesan error yang harus tampil di modal, dicek di bawah.
            ->assertRedirect($urlHalaman);
        $this->assertSame($status, $customer->fresh()->status);

        $xpath = $this->dom($this->get($urlHalaman)->assertOk());

        $modal = $xpath->query("//*[@id='{$modalId}']")->item(0);
        $this->assertInstanceOf(DOMElement::class, $modal, "Modal #{$modalId} tidak ada di halaman.");
        $this->assertNotContains('hidden', preg_split('/\s+/', $modal->getAttribute('class')), "Modal #{$modalId} masih tertutup setelah validasi gagal.");

        $form = $xpath->query('.//form', $modal)->item(0);
        $this->assertSame(route($routeTolak, $customer), $form->getAttribute('action'), 'Action form tolak harus ke pelanggan yang sama.');
        $this->assertSame(self::ALASAN, trim($xpath->query(".//textarea[@name='reason']", $form)->item(0)->textContent), 'Alasan yang sudah diketik hilang.');
        $this->assertStringContainsString(self::PESAN_ERROR, $modal->textContent, 'Pesan error tidak terlihat di modal.');

        if ($tab !== null) {
            $router = $xpath->query('//*[@data-reopen-tab]')->item(0);
            $this->assertInstanceOf(DOMElement::class, $router, 'Detail Pelanggan tidak diarahkan ke tab berisi modal.');
            $this->assertSame($tab, $router->getAttribute('data-reopen-tab'));
        }
    }

    #[Test]
    public function form_tolak_verifikasi_registrasi_terbuka_lagi_saat_server_menolak(): void
    {
        $this->loginAsAdmin();
        $customer = Customer::factory()->create([
            'pop_id' => Pop::factory()->create(['type' => 'cabang'])->id,
            'status' => WorkflowTransition::REGISTERED->value,
        ]);
        $nonaktif = RegistrationCancelCategory::query()->active()->firstOrFail();
        $nonaktif->update(['is_active' => false]);
        $url = route('customer-registration-verifications.show', $customer);

        // Tanpa assertSessionHasErrors() — lihat alasan di test di atas.
        $this->from($url)
            ->put(route('customer-registration-verifications.reject', $customer), [
                'reason' => self::ALASAN,
                'cancel_category_id' => $nonaktif->id,
            ])
            ->assertRedirect($url);

        // Form tolak di halaman ini inline (x-collapse), bukan modal: dibuka
        // lewat state Alpine `rejectOpen` yang diisi server.
        $this->get($url)
            ->assertOk()
            ->assertSee('rejectOpen: true', false)
            ->assertSee(self::ALASAN)
            ->assertSee(self::PESAN_ERROR);
    }

    #[Test]
    public function modal_tolak_tetap_tertutup_kalau_yang_gagal_form_lain(): void
    {
        $this->loginAsAdmin();
        $customer = Customer::factory()->create([
            'pop_id' => Pop::factory()->create(['type' => 'cabang'])->id,
            'status' => WorkflowTransition::WAITING_SURVEY->value,
        ]);

        // Error validasi milik form lain (tanpa penanda tolak) tidak boleh
        // membuka modal tolak — nanti user disodori modal yang tidak dia buka.
        $xpath = $this->dom($this->withSession([
            'errors' => (new ViewErrorBag)->put('default', new MessageBag(['reason' => 'Alasan wajib diisi.'])),
            '_old_input' => ['reason' => 'isian form lain', '_reject_customer' => $customer->id],
        ])->get(route('surveys.queue'))->assertOk());

        $modal = $xpath->query("//*[@id='cancel-survey-modal']")->item(0);
        $this->assertContains('hidden', preg_split('/\s+/', $modal->getAttribute('class')));
    }

    private function dom(TestResponse $response): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        libxml_clear_errors();

        return new DOMXPath($dom);
    }
}
