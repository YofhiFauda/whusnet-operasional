<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsDeviceRetrievalReviewScenario;
use Tests\TestCase;

/**
 * Bagian dari CariHpAwalanNolDiHalamanTagihanTiketDanAntreanTest yang butuh
 * skenario Review Penarikan Alat (seeder + percobaan DEAC). Dipisah karena
 * setUp trait skenario bertabrakan dengan setUp file induk.
 */
class CariHpAwalanNolDiReviewPenarikanAlatTest extends TestCase
{
    use BuildsDeviceRetrievalReviewScenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReviewScenario();
    }

    #[Test]
    public function antrean_review_penarikan_alat(): void
    {
        $this->customer->update(['primary_phone' => '6281234567890', 'customer_code' => 'RQ000301']);
        $this->makeAttempts($this->customer, 1);

        $this->actingAs($this->fop)
            ->get(route('device-retrieval-reviews.index', ['q' => '081234567890']))
            ->assertOk()
            ->assertSee('RQ000301');
    }
}
