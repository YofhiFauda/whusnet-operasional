<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Bug production 2026-12-02 & 2026-12-11: pencarian di antrean Verifikasi &
 * Pemasangan selalu 500 — `Unknown column 'id_number'`. Query pencarian
 * CustomerVerificationController::index() memakai `id_number`/`phone_number`,
 * kolom yang tidak pernah ada di `customers` (yang benar `identity_number` /
 * `primary_phone`, sama seperti antrean Survey).
 *
 * Batas test: sqlite memperlakukan identifier `"id_number"` yang tak dikenal
 * sebagai string literal, jadi di sini kode lama TIDAK 500 seperti di MySQL —
 * gejalanya jadi "cari NIK/HP tidak menemukan apa pun". Itu yang dibuktikan
 * merah di kode lama oleh test NIK & HP.
 */
class VerificationQueueSearchUnknownColumnTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->pop = Pop::create([
            'code' => 'SMN-VQSEARCH',
            'pop_code' => 'VQS',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Verifikasi Search Test',
            'type' => 'cabang',
            'status' => 'active',
        ]);
    }

    private function makeFopUser(): User
    {
        $role = Role::where('code', 'fop')->first();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $this->giveAllPopScope($user);

        return $user;
    }

    private function makeCustomer(string $name, string $identityNumber, string $phone): Customer
    {
        return Customer::create([
            'customer_code' => 'VQS-'.rand(10000, 99999),
            'full_name' => $name,
            'identity_number' => $identityNumber,
            'primary_phone' => $phone,
            'status' => 'waiting_installation',
            'pop_id' => $this->pop->id,
            'data_completeness_status' => 'draft',
            'registration_date' => now(),
        ]);
    }

    #[Test]
    public function cari_berdasarkan_nama_tidak_error_dan_menyaring_hasil(): void
    {
        $this->makeCustomer('Siti Maria Ulfa', '3502010101010001', '081200000001');
        $this->makeCustomer('Budi Santoso', '3502010101010002', '081200000002');

        $this->actingAs($this->makeFopUser())
            ->get(route('verifications.queue', ['search' => 'Siti Maria']))
            ->assertOk()
            ->assertSee('Siti Maria Ulfa')
            ->assertDontSee('Budi Santoso');
    }

    #[Test]
    public function cari_berdasarkan_nik_menemukan_pelanggan(): void
    {
        $this->makeCustomer('Siti Maria Ulfa', '3502010101010001', '081200000001');
        $this->makeCustomer('Budi Santoso', '3502010101010002', '081200000002');

        $this->actingAs($this->makeFopUser())
            ->get(route('verifications.queue', ['search' => '3502010101010002']))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertDontSee('Siti Maria Ulfa');
    }

    #[Test]
    public function cari_berdasarkan_nomor_hp_menemukan_pelanggan(): void
    {
        $this->makeCustomer('Siti Maria Ulfa', '3502010101010001', '081200000001');
        $this->makeCustomer('Budi Santoso', '3502010101010002', '081200000002');

        $this->actingAs($this->makeFopUser())
            ->get(route('verifications.queue', ['search' => '081200000001']))
            ->assertOk()
            ->assertSee('Siti Maria Ulfa')
            ->assertDontSee('Budi Santoso');
    }
}
