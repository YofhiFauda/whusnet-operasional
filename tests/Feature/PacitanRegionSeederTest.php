<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\District;
use App\Models\Village;
use Database\Seeders\PacitanRegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PacitanRegionSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_seeder_membuat_12_kecamatan_dan_166_desa_5_kelurahan_sesuai_permendagri(): void
    {
        $this->seed(PacitanRegionSeeder::class);

        $city = City::where('name', 'Pacitan')->firstOrFail();

        $this->assertSame(12, District::where('city_id', $city->id)->count());
        // Permendagri 137/2017 (Jawa Timur): 166 desa + 5 kelurahan = 171 baris.
        $this->assertSame(171, Village::whereIn('district_id', District::where('city_id', $city->id)->pluck('id'))->count());
    }

    #[Test]
    public function test_kelurahan_dan_desa_kecamatan_pacitan_sesuai_sumber(): void
    {
        $this->seed(PacitanRegionSeeder::class);

        $pacitan = District::where('name', 'Pacitan')->firstOrFail();

        $this->assertSame(25, Village::where('district_id', $pacitan->id)->count());
        $this->assertDatabaseMissing('villages', ['name' => 'Slagi']);
        foreach (['Baleharjo', 'Pacitan', 'Ploso', 'Pucangsewu', 'Sidoharjo', 'Bangunsari', 'Widoro', 'Tanjungsari', 'Sedeng'] as $nama) {
            $this->assertDatabaseHas('villages', ['district_id' => $pacitan->id, 'name' => $nama]);
        }
    }

    #[Test]
    public function test_jumlah_desa_per_kecamatan_sesuai_sumber(): void
    {
        $this->seed(PacitanRegionSeeder::class);

        $expected = [
            'Arjosari' => 17, 'Bandar' => 8, 'Donorojo' => 12, 'Kebonagung' => 19, 'Nawangan' => 9, 'Ngadirojo' => 18,
            'Pacitan' => 25, 'Pringkuku' => 13, 'Punung' => 13, 'Sudimoro' => 10, 'Tegalombo' => 11, 'Tulakan' => 16,
        ];

        foreach ($expected as $nama => $jumlah) {
            $district = District::where('name', $nama)->firstOrFail();
            $this->assertSame($jumlah, Village::where('district_id', $district->id)->count(), "Kecamatan {$nama}");
        }
    }

    #[Test]
    public function test_kode_pos_kecamatan_lain_diisi_dan_kecamatan_pacitan_dikosongkan(): void
    {
        $this->seed(PacitanRegionSeeder::class);

        $tulakan = District::where('name', 'Tulakan')->firstOrFail();
        $this->assertSame(
            ['63571'],
            Village::where('district_id', $tulakan->id)->distinct()->pluck('postal_code')->all(),
        );

        $pacitan = District::where('name', 'Pacitan')->firstOrFail();
        $this->assertSame(0, Village::where('district_id', $pacitan->id)->whereNull('postal_code')->count());
        $this->assertDatabaseHas('villages', ['district_id' => $pacitan->id, 'name' => 'Baleharjo', 'postal_code' => '63511']);
        $this->assertDatabaseHas('villages', ['district_id' => $pacitan->id, 'name' => 'Pacitan', 'postal_code' => '63512']);
        $this->assertDatabaseHas('villages', ['district_id' => $pacitan->id, 'name' => 'Pucangsewu', 'postal_code' => '63513']);
        $this->assertDatabaseHas('villages', ['district_id' => $pacitan->id, 'name' => 'Sidoharjo', 'postal_code' => '63514']);
        $this->assertDatabaseHas('villages', ['district_id' => $pacitan->id, 'name' => 'Ploso', 'postal_code' => '63515']);
        $this->assertDatabaseHas('villages', ['district_id' => $pacitan->id, 'name' => 'Arjowinangun', 'postal_code' => '63516']);
        $this->assertDatabaseHas('villages', ['district_id' => $pacitan->id, 'name' => 'Menadi', 'postal_code' => '63517']);
        $this->assertDatabaseHas('villages', ['district_id' => $pacitan->id, 'name' => 'Tanjungsari', 'postal_code' => '63518']);
        $this->assertSame(
            ['63511', '63512', '63513', '63514', '63515', '63516', '63517', '63518'],
            Village::where('district_id', $pacitan->id)->distinct()->orderBy('postal_code')->pluck('postal_code')->all(),
        );
    }

    #[Test]
    public function test_seeder_idempoten_saat_dijalankan_ulang(): void
    {
        $this->seed(PacitanRegionSeeder::class);
        $this->seed(PacitanRegionSeeder::class);

        $this->assertSame(1, City::where('name', 'Pacitan')->count());
        $this->assertSame(12, District::count());
        $this->assertSame(171, Village::count());
    }
}
