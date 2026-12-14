<?php

namespace Tests\Feature;

use App\Enums\DeviceRetrievalReviewStatus;
use App\Models\TaskDeviceRetrieval;
use App\Services\PhotoThumbnailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsDeviceRetrievalReviewScenario;
use Tests\TestCase;

/**
 * Foto penarikan alat (disk privat `local`) tampil sebagai kotak kecil di 6
 * halaman. Thumbnail-nya harus mewarisi sifat privat aslinya: disimpan di
 * `local`, disajikan lewat controller yang sama (izin + Region scope), dan ikut
 * terhapus oleh retensi 30 hari (K5).
 *
 * docs/plan/kompress/rancangan-thumbnail-tampilan-foto.md
 */
class FotoPenarikanAlatThumbnailPrivatTest extends TestCase
{
    use BuildsDeviceRetrievalReviewScenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReviewScenario();
    }

    private function withRealPhoto(TaskDeviceRetrieval $attempt): TaskDeviceRetrieval
    {
        $image = imagecreatetruecolor(1600, 1200);
        ob_start();
        imagejpeg($image);
        Storage::disk('local')->put($attempt->condition_photo, (string) ob_get_clean());
        $this->assertTrue(PhotoThumbnailService::generate('local', $attempt->condition_photo));

        return $attempt;
    }

    #[Test]
    public function kotak_kecil_memuat_thumbnail_privat_lewat_controller_dengan_izin_yang_sama(): void
    {
        $attempt = $this->withRealPhoto($this->makeAttempts($this->customer, 1));
        $thumbPath = PhotoThumbnailService::thumbPath($attempt->condition_photo);

        Storage::disk('local')->assertExists($thumbPath);
        Storage::disk('public')->assertMissing($thumbPath);

        $this->assertStringContainsString('ukuran=thumb', $attempt->photoThumbUrl());
        $this->assertStringNotContainsString('ukuran=thumb', $attempt->photoUrl());

        $response = $this->actingAs($this->fop)->get($attempt->photoThumbUrl())->assertOk();
        $this->assertSame(Storage::disk('local')->get($thumbPath), $response->streamedContent());
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));

        // Klik/pratinjau tetap foto asli.
        $original = $this->actingAs($this->fop)->get($attempt->photoUrl())->assertOk();
        $this->assertSame(Storage::disk('local')->get($attempt->condition_photo), $original->streamedContent());

        // Izin tidak melunak lewat ?ukuran=thumb.
        $fopB = $this->makeScopedUser('fop', $this->popB);
        $this->actingAs($fopB)->get($attempt->photoThumbUrl())->assertForbidden();

        // Halaman Review memakai thumbnail di kotak, asli di pratinjau.
        $this->actingAs($this->fop)->get(route('device-retrieval-reviews.show', $this->customer))
            ->assertOk()
            ->assertSee('<img src="'.e($attempt->photoThumbUrl()).'"', false)
            ->assertSee(Js::from($attempt->photoUrl())->toHtml(), false);
    }

    #[Test]
    public function retensi_30_hari_ikut_menghapus_thumbnail(): void
    {
        $rejected = $this->withRealPhoto($this->makeAttempt($this->customer, DeviceRetrievalReviewStatus::DITOLAK));
        $rejected->update(['reviewed_at' => now()->subDays(31)]);

        $this->artisan('device-retrieval:prune-photos')->assertSuccessful();

        Storage::disk('local')->assertMissing($rejected->condition_photo);
        Storage::disk('local')->assertMissing(PhotoThumbnailService::thumbPath($rejected->condition_photo));
    }
}
