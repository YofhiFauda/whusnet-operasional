<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerDocument;
use App\Models\Pop;
use App\Services\FileUploadService;
use App\Services\PhotoThumbnailService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Keluhan user 2026-12-09/10: Detail Pelanggan, Verifikasi (verifications/{id}/admin)
 * dll. terasa lemot. Akarnya: kotak foto 128–192 px memuat file ASLI (±900 KB hasil
 * kompres HP, foto lama 3–5 MB) lalu dikecilkan CSS — 2 foto = 1,8 MB / 9,3 dtk di
 * Slow 4G. Sekarang kotak kecil memuat thumbnail 480 px; klik/pratinjau tetap asli.
 *
 * docs/plan/kompress/rancangan-thumbnail-tampilan-foto.md
 */
class FotoTampilanKecilMemakaiThumbnailTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->pop = Pop::create([
            'code' => 'THB',
            'pop_code' => 'THB',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Thumbnail',
            'type' => 'cabang',
            'status' => 'active',
        ]);
    }

    private function makeCustomer(string $status = 'verification_admin'): Customer
    {
        return Customer::create([
            'customer_code' => 'THB-'.fake()->unique()->numerify('####'),
            'full_name' => 'Pelanggan Thumbnail',
            'primary_phone' => '081200009999',
            'status' => $status,
            'pop_id' => $this->pop->id,
            'data_completeness_status' => 'draft',
            'registration_date' => now(),
        ]);
    }

    private function bigPhoto(string $name = 'odp.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 2048, 1536);
    }

    /**
     * JPEG dengan EXIF Orientation=6 (kamera dipegang tegak, piksel disimpan
     * melintang) — bentuk foto lama sebelum kompres HP ADHOC-366.
     */
    private function jpegWithOrientation(int $width, int $height, int $orientation): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        $tiff = 'II*'."\0".pack('V', 8)
            .pack('v', 1)
            .pack('vvVv', 0x0112, 3, 1, $orientation)."\0\0"
            .pack('V', 0);
        $app1 = "Exif\0\0".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
    }

    #[Test]
    public function upload_foto_langsung_membuat_thumbnail_480px_jpeg_yang_jauh_lebih_kecil(): void
    {
        $path = FileUploadService::uploadSurveyPhoto($this->bigPhoto(), $this->makeCustomer(), 'odp');

        $thumbPath = PhotoThumbnailService::thumbPath($path);
        Storage::disk('public')->assertExists($thumbPath);
        $this->assertSame('thumbs/'.$path.'.jpg', $thumbPath);

        $info = getimagesizefromstring(Storage::disk('public')->get($thumbPath));
        $this->assertSame([480, 360], [$info[0], $info[1]]);
        $this->assertSame('image/jpeg', $info['mime']);
        $this->assertLessThan(Storage::disk('public')->size($path), Storage::disk('public')->size($thumbPath));
    }

    #[Test]
    public function foto_rusak_atau_pdf_tidak_menggagalkan_upload_dan_tidak_dibuatkan_thumbnail(): void
    {
        $customer = $this->makeCustomer();

        $broken = FileUploadService::uploadSurveyPhoto(UploadedFile::fake()->createWithContent('odp.jpg', 'bukan gambar'), $customer, 'odp');
        $pdf = FileUploadService::uploadCustomerRegistrationDoc(UploadedFile::fake()->createWithContent('fab.pdf', '%PDF-1.7'), $customer, 'fab');

        Storage::disk('public')->assertExists($broken);
        Storage::disk('public')->assertExists($pdf);
        Storage::disk('public')->assertMissing(PhotoThumbnailService::thumbPath($broken));
        Storage::disk('public')->assertMissing(PhotoThumbnailService::thumbPath($pdf));

        // Tampilan jatuh ke foto asli, bukan gambar rusak/kosong.
        $this->assertSame(asset('storage/'.$broken), foto_thumb($broken));
    }

    #[Test]
    public function foto_lama_ber_exif_orientation_thumbnailnya_tegak(): void
    {
        Storage::disk('public')->put('legacy-tegak.jpg', $this->jpegWithOrientation(400, 200, 6));
        $this->assertSame(6, exif_read_data(Storage::disk('public')->path('legacy-tegak.jpg'))['Orientation'] ?? null, 'fixture EXIF tidak terbaca');

        $this->assertTrue(PhotoThumbnailService::generate('public', 'legacy-tegak.jpg'));

        $info = getimagesizefromstring(Storage::disk('public')->get(PhotoThumbnailService::thumbPath('legacy-tegak.jpg')));
        $this->assertSame([200, 400], [$info[0], $info[1]]);
    }

    /**
     * Staging 2026-12-10: foto kamera HP 6000×8000 (48 MP) gagal dibuatkan
     * thumbnail karena batas tetap 40 MP, padahal memory_limit 512 MB cukup.
     * Batas sekarang dinilai dari memory_limit sebenarnya.
     */
    #[Test]
    public function foto_48_megapiksel_muat_di_memory_limit_512m_tapi_tidak_di_128m(): void
    {
        $mb = 1024 * 1024;

        $this->assertTrue(PhotoThumbnailService::fitsInMemory(6000, 8000, 512 * $mb, 30 * $mb));
        $this->assertFalse(PhotoThumbnailService::fitsInMemory(6000, 8000, 128 * $mb, 30 * $mb));
        $this->assertTrue(PhotoThumbnailService::fitsInMemory(6000, 8000, -1, 30 * $mb));
    }

    #[Test]
    public function foto_besar_ber_exif_diperkecil_dulu_baru_diputar(): void
    {
        Storage::disk('public')->put('legacy-besar.jpg', $this->jpegWithOrientation(1200, 600, 6));

        $this->assertTrue(PhotoThumbnailService::generate('public', 'legacy-besar.jpg'));

        $info = getimagesizefromstring(Storage::disk('public')->get(PhotoThumbnailService::thumbPath('legacy-besar.jpg')));
        $this->assertSame([240, 480], [$info[0], $info[1]]);
    }

    #[Test]
    public function helper_foto_thumb_jatuh_ke_asli_dan_tidak_menampilkan_thumbnail_yatim(): void
    {
        Storage::disk('public')->put('surveys/odp/tanpa-thumb.jpg', 'x');
        $this->assertSame(asset('storage/surveys/odp/tanpa-thumb.jpg'), foto_thumb('surveys/odp/tanpa-thumb.jpg'));

        $path = FileUploadService::uploadSurveyPhoto($this->bigPhoto(), $this->makeCustomer(), 'odp');
        $this->assertStringStartsWith(asset('storage/thumbs/'.$path.'.jpg').'?v=', foto_thumb($path));

        // Asli dihapus, thumbnail tertinggal: jangan tampilkan foto yang sudah tidak ada.
        Storage::disk('public')->delete($path);
        $this->assertNull(foto_thumb($path));
        $this->assertNull(foto_thumb(null));
    }

    #[Test]
    public function halaman_verifikasi_memuat_thumbnail_tapi_lightbox_tetap_foto_asli(): void
    {
        $customer = $this->makeCustomer();
        $odp = FileUploadService::uploadSurveyPhoto($this->bigPhoto(), $customer, 'odp');
        $house = FileUploadService::uploadSurveyPhoto($this->bigPhoto('rumah.jpg'), $customer, 'house');
        $customer->surveys()->create(['survey_status' => 'completed', 'started_at' => now(), 'survey_photo' => $odp, 'house_photo' => $house]);

        $this->loginAsAdmin();
        $response = $this->get(route('customers.verification.admin', $customer))->assertOk();

        foreach ([$odp, $house] as $path) {
            $response->assertSee('<img src="'.foto_thumb($path).'" loading="lazy" decoding="async"', false);
            $response->assertSee("openPhotoLightbox('".asset('storage/'.$path)."'", false);
            $response->assertDontSee('<img src="'.asset('storage/'.$path).'"', false);
        }
    }

    #[Test]
    public function detail_pelanggan_tab_dokumen_memuat_thumbnail_dan_pratinjau_tetap_asli(): void
    {
        $customer = $this->makeCustomer('active');
        $odp = FileUploadService::uploadSurveyPhoto($this->bigPhoto(), $customer, 'odp');
        $customer->surveys()->create(['survey_status' => 'completed', 'started_at' => now(), 'survey_photo' => $odp]);
        $user = $this->loginAsAdmin();
        $document = CustomerDocument::create([
            'customer_id' => $customer->id,
            'document_type' => 'rumah',
            'file_path' => FileUploadService::uploadCustomerRegistrationDoc($this->bigPhoto('rumah.jpg'), $customer, 'rumah'),
            'uploaded_by' => $user->id,
        ]);

        $response = $this->get(route('customers.show', $customer->id))->assertOk();

        // Grid foto lapangan: kotak = thumbnail, tombol pratinjau = asli.
        $response->assertSee('<img src="'.foto_thumb($odp).'" loading="lazy"', false);
        $response->assertSee('data-url="'.asset('storage/'.$odp).'"', false);
        // Kartu dokumen: kotak = URL thumbnail controller, pratinjau = URL asli.
        $response->assertSee('<img src="'.e($document->thumbUrl()).'" loading="lazy"', false);
        $response->assertSee('data-url="'.route('customers.documents.show', $document->id).'"', false);
    }

    #[Test]
    public function controller_dokumen_menyajikan_thumbnail_dengan_cache_dan_asli_tanpa_cache(): void
    {
        $customer = $this->makeCustomer('active');
        $user = $this->loginAsAdmin();
        $path = FileUploadService::uploadCustomerRegistrationDoc($this->bigPhoto('rumah.jpg'), $customer, 'rumah');
        $document = CustomerDocument::create(['customer_id' => $customer->id, 'document_type' => 'rumah', 'file_path' => $path, 'uploaded_by' => $user->id]);

        $thumb = $this->get($document->thumbUrl())->assertOk();
        $this->assertSame(Storage::disk('public')->get(PhotoThumbnailService::thumbPath($path)), $thumb->streamedContent());
        $this->assertStringContainsString('max-age=604800', (string) $thumb->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $thumb->headers->get('Cache-Control'));

        $original = $this->get(route('customers.documents.show', $document->id))->assertOk();
        $this->assertSame(Storage::disk('public')->get($path), $original->streamedContent());
        $this->assertStringNotContainsString('max-age=604800', (string) $original->headers->get('Cache-Control'));

        // Belum ada thumbnail (dokumen lama) → tetap tampil: jatuh ke asli.
        Storage::disk('public')->delete(PhotoThumbnailService::thumbPath($path));
        $this->assertSame(Storage::disk('public')->get($path), $this->get($document->thumbUrl())->assertOk()->streamedContent());
    }

    #[Test]
    public function perintah_backfill_membuat_thumbnail_foto_lama_idempoten_dan_tidak_membocorkan_foto_privat(): void
    {
        $jpeg = $this->jpegWithOrientation(1200, 900, 1);
        Storage::disk('public')->put('d481de7dcd43872310db5a3d80bf07e7.jpg', $jpeg);          // legacy hash di akar
        Storage::disk('public')->put('installations/ttd/ttd_X.png', $jpeg);
        Storage::disk('public')->put('device-retrieval/sisa-public.jpg', $jpeg);              // privat yang belum dipindah
        Storage::disk('local')->put('device-retrieval/kondisi-alat_X.jpg', $jpeg);
        Storage::disk('local')->put('tickets/1/lampiran.jpg', $jpeg);                         // bukan cakupan

        $this->artisan('photos:thumbnails', ['--dry-run' => true])
            ->expectsOutputToContain('[dry-run] akan dibuat: 3')
            ->assertSuccessful();
        Storage::disk('public')->assertMissing(PhotoThumbnailService::thumbPath('d481de7dcd43872310db5a3d80bf07e7.jpg'));

        $this->artisan('photos:thumbnails')->expectsOutputToContain('Dibuat: 3')->assertSuccessful();

        Storage::disk('public')->assertExists(PhotoThumbnailService::thumbPath('d481de7dcd43872310db5a3d80bf07e7.jpg'));
        Storage::disk('public')->assertExists(PhotoThumbnailService::thumbPath('installations/ttd/ttd_X.png'));
        Storage::disk('local')->assertExists(PhotoThumbnailService::thumbPath('device-retrieval/kondisi-alat_X.jpg'));
        Storage::disk('public')->assertMissing(PhotoThumbnailService::thumbPath('device-retrieval/sisa-public.jpg'));
        Storage::disk('public')->assertMissing(PhotoThumbnailService::thumbPath('device-retrieval/kondisi-alat_X.jpg'));
        Storage::disk('local')->assertMissing(PhotoThumbnailService::thumbPath('tickets/1/lampiran.jpg'));

        $this->artisan('photos:thumbnails')->expectsOutputToContain('Dibuat: 0 · sudah ada: 3')->assertSuccessful();
    }

    /**
     * Prod 2026-12-11: `docker exec` tanpa `-t` (tanpa TTY) membuat progress bar
     * tercetak ulang sebagai baris baru tiap detik — layar banjir. Tanpa TTY
     * keluarannya baris ringkas berpersen, bukan bar.
     */
    #[Test]
    public function tanpa_tty_progres_dicetak_baris_ringkas_bukan_bar(): void
    {
        foreach (range(1, 3) as $i) {
            Storage::disk('public')->put("legacy-{$i}.jpg", $this->jpegWithOrientation(100, 100, 1));
        }

        $this->artisan('photos:thumbnails')
            ->expectsOutputToContain('Memproses 3 foto')
            ->expectsOutputToContain('3/3 (100%)')
            ->doesntExpectOutputToContain('[▓')
            ->assertSuccessful();
    }
}
