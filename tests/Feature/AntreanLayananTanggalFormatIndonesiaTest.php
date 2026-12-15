<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Pop;
use App\Support\IndonesianDate;
use Carbon\Carbon;
use Database\Seeders\ActionSeeder;
use Database\Seeders\CustomerRegistrationVerificationFeatureSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Gejala (permintaan user 2026-12-15): halaman grup menu "Antrean & Layanan"
 * menampilkan tanggal format luar — Antrean Survey & Verif & Pemasangan
 * "2026-12-23 14:30", kartu HP "23/12/26 14:30", Verifikasi Registrasi
 * "23 Desember 2026, 14.30 WIB". Keputusan user: seragam "23/12/2026" dan
 * "23/12/2026 14:30", periode "12/2026".
 *
 * Yang diubah cuma TEKS TAMPILAN. Nilai mesin (value input date, query string,
 * billing_period di DB) tetap Y-m-d / Y-m — itu dijaga test lain.
 */
class AntreanLayananTanggalFormatIndonesiaTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(CustomerRegistrationVerificationFeatureSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->pop = Pop::create([
            'code' => 'SMN-TGLID',
            'pop_code' => 'TGL',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Tanggal Test',
            'type' => 'cabang',
            'status' => 'active',
        ]);
    }

    private function makeCustomerCreatedAt(string $status, string $name, string $createdAt): Customer
    {
        $customer = Customer::create([
            'customer_code' => 'TGL-'.rand(10000, 99999),
            'full_name' => $name,
            'primary_phone' => '081234500009',
            'status' => $status,
            'pop_id' => $this->pop->id,
            'data_completeness_status' => 'draft',
            'registration_date' => now(),
        ]);

        $customer->forceFill(['created_at' => Carbon::parse($createdAt, 'Asia/Jakarta')])->saveQuietly();

        return $customer;
    }

    #[Test]
    public function helper_tanggal_tanggal_jam_dan_periode_berformat_dd_mm_yyyy(): void
    {
        $this->assertSame('23/12/2026', IndonesianDate::tanggal('2026-12-23'));
        $this->assertSame('23/12/2026 14:30', IndonesianDate::tanggalJam('2026-12-23 14:30:59'));
        $this->assertSame('12/2026', IndonesianDate::periode('2026-12'));
        $this->assertSame('01/2027', IndonesianDate::periode('2027-01'));
    }

    #[Test]
    public function helper_mengonversi_utc_ke_wib_dan_null_jadi_strip(): void
    {
        // 23 Des 20:00 UTC = 24 Des 03:00 WIB — tanggalnya ikut bergeser.
        $utc = Carbon::parse('2026-12-23 20:00:00', 'UTC');

        $this->assertSame('24/12/2026', IndonesianDate::tanggal($utc));
        $this->assertSame('24/12/2026 03:00', IndonesianDate::tanggalJam($utc));
        $this->assertSame('-', IndonesianDate::tanggal(null));
        $this->assertSame('-', IndonesianDate::tanggalJam(null));
        $this->assertSame('-', IndonesianDate::periode(null));
        $this->assertSame('-', IndonesianDate::periode(''));
    }

    #[Test]
    public function periode_bukan_format_y_m_dikembalikan_apa_adanya_tanpa_error(): void
    {
        // Data legacy/teks bebas tidak boleh bikin halaman 500 — helper ini
        // dipakai di puluhan view; tampil apa adanya lebih aman daripada crash.
        $this->assertSame('Semester 1', IndonesianDate::periode('Semester 1'));
        $this->assertSame('2026-13', IndonesianDate::periode('2026-13'));
        $this->assertSame('2026-12-01', IndonesianDate::periode('2026-12-01'));
    }

    #[Test]
    public function helper_lama_date_dan_datetime_ikut_format_dd_mm_yyyy(): void
    {
        // Tahap 3: date()/dateTime() dipakai ±80 titik (view, JSON timeline,
        // export Riwayat Tiket) — diseragamkan di sumbernya, bukan per titik.
        $this->assertSame('23/12/2026', IndonesianDate::date('2026-12-23 14:30:59'));
        $this->assertSame('23/12/2026 14:30', IndonesianDate::dateTime('2026-12-23 14:30:59'));
        $this->assertSame('23/12/2026 14:30:59', IndonesianDate::dateTimeWithSeconds('2026-12-23 14:30:59'));
        $this->assertSame('-', IndonesianDate::date(null));
        $this->assertSame('-', IndonesianDate::dateTime(null));
    }

    #[Test]
    public function antrean_survey_menampilkan_tanggal_daftar_dd_mm_yyyy(): void
    {
        $owner = $this->loginAsAdmin();
        $this->makeCustomerCreatedAt('waiting_survey', 'Pelanggan Survey Tanggal', '2026-12-23 14:30:00');

        $response = $this->actingAs($owner)->get(route('surveys.queue'));

        $response->assertOk();
        $response->assertSee('23/12/2026 14:30');
        $response->assertDontSee('2026-12-23 14:30');
        $response->assertDontSee('23/12/26 14:30');
    }

    #[Test]
    public function antrean_verif_pemasangan_tabel_dan_kartu_menampilkan_dd_mm_yyyy(): void
    {
        $owner = $this->loginAsAdmin();
        $this->makeCustomerCreatedAt('waiting_installation', 'Pelanggan Pasang Tanggal', '2026-12-23 14:30:00');

        $response = $this->actingAs($owner)->get(route('verifications.queue'));

        $response->assertOk();
        // Tabel (≥lg) + kartu (<lg) — dua-duanya wajib berformat baru.
        $this->assertSame(2, substr_count($response->getContent(), '23/12/2026 14:30'));
        $response->assertDontSee('2026-12-23 14:30');
        $response->assertDontSee('23/12/26 14:30');
    }

    #[Test]
    public function verifikasi_registrasi_menampilkan_dd_mm_yyyy_bukan_nama_bulan(): void
    {
        $owner = $this->loginAsAdmin();
        $this->makeCustomerCreatedAt('registered', 'Pelanggan Registrasi Tanggal', '2026-12-23 14:30:00');

        $response = $this->actingAs($owner)->get(route('customer-registration-verifications.index'));

        $response->assertOk();
        $response->assertSee('23/12/2026 14:30');
        $response->assertDontSee('23 Desember 2026');
    }
}
