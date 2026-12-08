<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerInstallation;
use App\Models\CustomerSurvey;
use App\Models\CustomerTechnicalDetail;
use App\Models\Pop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Gejala (laporan user 2026-12-08, pelanggan Wiwin Widiyanti I1X13ARQ000029):
 * formulir pendaftaran & foto TTD dari aplikasi lama sudah ada filenya, tapi
 * halaman Detail pelanggan cuma menampilkan "Foto Bukti Speed Test".
 *
 * Akar: importer menaruh FOTOFORMULIR/FOTOTTDFORMULIR hanya ke
 * `customer_technical_details.form_photo/signed_form_photo` — kolom yang tidak
 * dibaca halaman mana pun. Kartu foto aplikasi baru membaca
 * `customer_installations.contract_photo/signature_photo`. FOTORUMAH juga
 * salah tempat: masuk `customer_surveys.survey_photo` (kartu "Foto ODP"),
 * bukan `house_photo` (kartu "Foto Rumah Pelanggan").
 */
class FotoLegacyMasukKolomAplikasiBaruTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function impor_legacy_mengisi_foto_kontrak_dan_ttd_di_data_pemasangan(): void
    {
        $this->seed();
        Pop::create([
            'code' => 'PST',
            'pop_code' => 'PST',
            'name' => 'Pusat',
            'type' => 'pusat',
            'status' => 'active',
            'registration_prefix' => 'RQ',
            'cid_prefix' => 'P',
        ]);

        $this->artisan('app:import-legacy-sql', [
            'file' => 'tests/fixtures/legacy-mini.sql',
            '--branch-code' => 'C',
            '--branch-name' => 'Jetis',
            '--pusat-code' => 'PST',
        ])->assertExitCode(0);

        // Baris laporan_pemasangan_wifi RQ000006 / PE000004 di fixture.
        $customer = Customer::where('old_customer_id', 'PE000004')->firstOrFail();
        $installation = $customer->installations()->latest('id')->firstOrFail();

        $this->assertSame('47f781eb2020ef35d13cd0dbf7203e44.jpeg', $installation->installation_photo);
        $this->assertSame('ec93829ced40df93224314eeb63f65bb.jpeg', $installation->contract_photo, 'FOTOFORMULIR harus jadi Foto Kontrak.');
        $this->assertSame('d873734bd7c68fe76967f7e6a8b111dc.jpeg', $installation->signature_photo, 'FOTOTTDFORMULIR harus jadi Foto TTD Pelanggan.');
    }

    #[Test]
    public function backfill_memindahkan_foto_legacy_ke_kolom_yang_ditampilkan(): void
    {
        $customer = Customer::factory()->create();
        $survey = CustomerSurvey::create(['customer_id' => $customer->id, 'survey_photo' => 'aaa111.jpeg']);
        $installation = CustomerInstallation::create(['customer_id' => $customer->id]);
        CustomerTechnicalDetail::create([
            'customer_id' => $customer->id,
            'form_photo' => 'formulir.jpeg',
            'signed_form_photo' => 'ttd.jpeg',
        ]);

        $this->artisan('legacy:sync-photo-fields')->assertExitCode(0);

        $survey->refresh();
        $this->assertSame('aaa111.jpeg', $survey->house_photo);
        $this->assertNull($survey->survey_photo, 'Foto rumah lama jangan tetap tampil sebagai "Foto ODP".');

        $installation->refresh();
        $this->assertSame('formulir.jpeg', $installation->contract_photo);
        $this->assertSame('ttd.jpeg', $installation->signature_photo);
    }

    #[Test]
    public function backfill_tidak_menimpa_foto_hasil_upload_aplikasi_baru(): void
    {
        $customer = Customer::factory()->create();
        // Upload aplikasi baru selalu punya folder (FileUploadService); nama
        // hash telanjang = ciri khas data legacy.
        $survey = CustomerSurvey::create([
            'customer_id' => $customer->id,
            'survey_photo' => 'surveys/odp.jpg',
        ]);
        $installation = CustomerInstallation::create([
            'customer_id' => $customer->id,
            'contract_photo' => 'installations/kontrak.jpg',
            'signature_photo' => 'installations/ttd.jpg',
        ]);
        CustomerTechnicalDetail::create([
            'customer_id' => $customer->id,
            'form_photo' => 'formulir.jpeg',
            'signed_form_photo' => 'ttd.jpeg',
        ]);

        $this->artisan('legacy:sync-photo-fields')->assertExitCode(0);

        $this->assertSame('surveys/odp.jpg', $survey->refresh()->survey_photo);
        $this->assertNull($survey->house_photo);
        $this->assertSame('installations/kontrak.jpg', $installation->refresh()->contract_photo);
        $this->assertSame('installations/ttd.jpg', $installation->signature_photo);
    }

    #[Test]
    public function halaman_detail_menampilkan_foto_kontrak_dan_ttd(): void
    {
        $this->loginAsAdmin();
        Storage::fake('public');
        Storage::disk('public')->put('formulir-legacy.jpeg', 'x');
        Storage::disk('public')->put('ttd-legacy.jpeg', 'x');

        $customer = Customer::factory()->create();
        CustomerInstallation::create([
            'customer_id' => $customer->id,
            'contract_photo' => 'formulir-legacy.jpeg',
            'signature_photo' => 'ttd-legacy.jpeg',
        ]);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('FOTO KONTRAK')
            ->assertSee('storage/formulir-legacy.jpeg', false)
            ->assertSee('storage/ttd-legacy.jpeg', false);
    }

    #[Test]
    public function backfill_dry_run_tidak_mengubah_data(): void
    {
        $customer = Customer::factory()->create();
        $survey = CustomerSurvey::create(['customer_id' => $customer->id, 'survey_photo' => 'aaa111.jpeg']);
        $installation = CustomerInstallation::create(['customer_id' => $customer->id]);
        CustomerTechnicalDetail::create(['customer_id' => $customer->id, 'form_photo' => 'formulir.jpeg']);

        $this->artisan('legacy:sync-photo-fields', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame('aaa111.jpeg', $survey->refresh()->survey_photo);
        $this->assertNull($survey->house_photo);
        $this->assertNull($installation->refresh()->contract_photo);
    }
}
