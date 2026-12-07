<?php

namespace Tests\Feature;

use App\Enums\WorkflowTransition;
use App\Models\Customer;
use App\Models\Pop;
use App\Models\RegistrationCancelCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regresi 2026-12-07: Kategori Cancel dulu cuma bisa diisi CS belakangan dari
 * Laporan CS — penolak (Verifikasi Registrasi, Survey, Pemasangan, Verifikasi
 * Admin) hanya menulis alasan teks, jadi CS harus menebak ulang kategorinya.
 * Kini kategori WAJIB dipilih di tiap form tolak, satu daftar master aktif.
 */
class KategoriCancelDipilihSaatMenolakTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function jalurTolak(): array
    {
        return [
            'verifikasi registrasi' => ['put', 'customer-registration-verifications.reject', WorkflowTransition::REGISTERED->value],
            'batal survey' => ['post', 'customers.survey.cancel', WorkflowTransition::WAITING_SURVEY->value],
            'batal pemasangan' => ['post', 'customers.installation.cancel', WorkflowTransition::WAITING_INSTALLATION->value],
            'tolak verifikasi admin' => ['post', 'customers.verification.reject', WorkflowTransition::VERIFICATION_ADMIN->value],
        ];
    }

    private function customer(string $status): Customer
    {
        return Customer::factory()->create([
            'pop_id' => Pop::factory()->create(['type' => 'cabang'])->id,
            'status' => $status,
        ]);
    }

    #[Test]
    #[DataProvider('jalurTolak')]
    public function tolak_tanpa_kategori_cancel_ditolak_dan_status_tidak_berubah(string $method, string $route, string $status): void
    {
        $this->loginAsAdmin();
        $customer = $this->customer($status);

        $this->{$method}(route($route, $customer), ['reason' => 'Lokasi di luar jangkauan ODP'])
            ->assertSessionHasErrors('cancel_category_id');

        $customer->refresh();
        $this->assertSame($status, $customer->status);
        $this->assertNull($customer->cancel_category_id);
    }

    #[Test]
    #[DataProvider('jalurTolak')]
    public function kategori_cancel_nonaktif_tidak_bisa_dipilih_saat_menolak(string $method, string $route, string $status): void
    {
        $this->loginAsAdmin();
        $customer = $this->customer($status);
        $nonaktif = RegistrationCancelCategory::query()->active()->firstOrFail();
        $nonaktif->update(['is_active' => false]);

        $this->{$method}(route($route, $customer), ['reason' => 'Lokasi di luar jangkauan ODP', 'cancel_category_id' => $nonaktif->id])
            ->assertSessionHasErrors('cancel_category_id');

        $this->assertSame($status, $customer->fresh()->status);
    }

    #[Test]
    #[DataProvider('jalurTolak')]
    public function kategori_cancel_yang_dipilih_saat_menolak_tersimpan_dan_masuk_laporan_cs(string $method, string $route, string $status): void
    {
        Carbon::setTestNow('2026-10-15 09:00:00');
        $this->loginAsAdmin();
        $customer = $this->customer($status);
        $kategori = RegistrationCancelCategory::query()->active()->ordered()->firstOrFail();

        $this->{$method}(route($route, $customer), ['reason' => 'Lokasi di luar jangkauan ODP', 'cancel_category_id' => $kategori->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $customer->refresh();
        $this->assertSame(WorkflowTransition::REJECTED->value, $customer->status);
        $this->assertSame($kategori->id, $customer->cancel_category_id);

        // Laporan CS langsung terkategori — tanpa CS mengisi ulang, dan baris
        // ini tidak lagi menampilkan dropdown isian.
        $this->get(route('reports.cs.index', ['period' => '2026-10']))
            ->assertOk()
            ->assertViewHas('report', fn (array $r) => $r['failed']['by_cancel_category'][$kategori->name] === 1
                && ($r['failed']['by_cancel_category']['Belum Dikategorikan'] ?? 0) === 0)
            ->assertDontSee(route('reports.cs.cancel-category', $customer->id), false);
    }

    #[Test]
    public function laporan_cs_hanya_menampilkan_isian_kategori_untuk_baris_lama_yang_belum_dikategorikan(): void
    {
        $this->loginAsAdmin();
        $attributes = ['status' => WorkflowTransition::REJECTED->value, 'registration_date' => '2026-10-01 08:00:00', 'rejected_at' => '2026-10-05 08:00:00'];
        $lama = $this->customer(WorkflowTransition::REJECTED->value);
        $lama->forceFill($attributes)->save();
        $baru = $this->customer(WorkflowTransition::REJECTED->value);
        $baru->forceFill($attributes + ['cancel_category_id' => RegistrationCancelCategory::query()->active()->value('id')])->save();

        $this->get(route('reports.cs.index', ['period' => '2026-10']))
            ->assertOk()
            ->assertSee(route('reports.cs.cancel-category', $lama->id), false)
            ->assertDontSee(route('reports.cs.cancel-category', $baru->id), false);
    }

    #[Test]
    public function form_tolak_menampilkan_dropdown_kategori_cancel_master_aktif(): void
    {
        $this->loginAsAdmin();
        $aktif = RegistrationCancelCategory::query()->active()->ordered()->firstOrFail();
        $nonaktif = RegistrationCancelCategory::query()->active()->whereKeyNot($aktif->id)->firstOrFail();
        $nonaktif->update(['is_active' => false]);
        $registered = $this->customer(WorkflowTransition::REGISTERED->value);

        foreach ([
            route('customer-registration-verifications.show', $registered),
            // Detail Pelanggan: modal Batal Survey (tab Survey) & Batal Pemasangan (tab Pemasangan).
            route('customers.show', $this->customer(WorkflowTransition::WAITING_SURVEY->value)),
            route('customers.show', $this->customer(WorkflowTransition::WAITING_INSTALLATION->value)),
            route('verifications.queue'),
            route('surveys.queue'),
        ] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('name="cancel_category_id"', false)
                ->assertSee('>'.e($aktif->name).'</option>', false)
                ->assertDontSee('>'.e($nonaktif->name).'</option>', false);
        }
    }
}
