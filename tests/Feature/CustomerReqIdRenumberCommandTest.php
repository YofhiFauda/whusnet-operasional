<?php

namespace Tests\Feature;

use App\Enums\TaskType;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\Customer;
use App\Models\District;
use App\Models\FopTask;
use App\Models\InternetPackage;
use App\Models\Pop;
use App\Models\PopSequence;
use App\Models\User;
use App\Models\Village;
use App\Services\FopTaskProvisioningService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Pembersihan sisa bug generator REQ ID (prod Caruban 2026-12-14): REQ ID
 * tertinggi sah RQ000393 (I1X13ARQ000393), tapi pendaftar baru terlanjur
 * dapat RQ000617, RQ000832, RQ000871 dan counter Region ikut 871.
 *
 * Bukti utama di test pertama: setelah command jalan, pendaftar BARU lewat
 * `POST /customers` dapat RQ000397 — bukan 872. Itu yang gagal kalau counter
 * tidak ikut disetel (generator cuma menaikkan counter).
 */
class CustomerReqIdRenumberCommandTest extends TestCase
{
    use RefreshDatabase;

    private Pop $caruban;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->admin = $this->loginAsAdmin();

        $pusat = Pop::create([
            'code' => 'CNX', 'pop_code' => 'CNX', 'name' => 'CONNEXA',
            'type' => 'pusat', 'status' => 'active',
        ]);
        $this->caruban = Pop::create([
            'code' => 'CRB', 'pop_code' => 'I', 'name' => 'Caruban',
            'registration_prefix' => 'RQ', 'cid_prefix' => 'I',
            'type' => 'cabang', 'status' => 'active', 'parent_id' => $pusat->id,
        ]);
        $siman = Pop::create([
            'code' => 'SMN', 'pop_code' => 'D', 'name' => 'Siman',
            'registration_prefix' => 'RQ', 'cid_prefix' => 'D',
            'type' => 'cabang', 'status' => 'active', 'parent_id' => $pusat->id,
        ]);

        // Legacy Caruban sah, sudah aktif ber-CID. Tertinggi RQ000393.
        foreach (range(390, 393) as $n) {
            Customer::factory()->create([
                'pop_id' => $this->caruban->id,
                'customer_code' => sprintf('RQ%06d', $n),
                'cid' => sprintf('I1X13ARQ%06d', $n),
                'status' => 'active',
                'created_at' => '2026-12-01 08:00:00',
            ]);
        }

        // Siman memegang nomor yang akan jadi tujuan Caruban — sah, beda Region.
        foreach (range(394, 400) as $n) {
            Customer::factory()->create(['pop_id' => $siman->id, 'customer_code' => sprintf('RQ%06d', $n), 'status' => 'active']);
        }

        // Counter Caruban terlanjur ikut nomor lompatan.
        PopSequence::create(['pop_id' => $this->caruban->id, 'sequence_type' => PopSequence::TYPE_REGISTRATION, 'current_number' => 871]);
    }

    #[Test]
    public function nomor_lompatan_dinomori_ulang_berurutan_dan_pendaftar_berikutnya_lanjut_dari_situ(): void
    {
        // Sengaja dibuat tidak urut nomor: urutan baru ikut created_at.
        $pandu = $this->jumped(871, 'Pandu Nur Widagdo', 'waiting_survey', '2026-12-14 08:59:26');
        $siti = $this->jumped(617, 'Siti Maria Ulfa', 'rejected', '2026-12-10 20:42:41');
        $sofyan = $this->jumped(832, 'Sofyan Juwan Pratama', 'waiting_acc', '2026-12-13 14:59:53');

        // Tugas survey dibentuk lewat jalur aslinya — label memakai identitas lama.
        $fopTask = app(FopTaskProvisioningService::class)->ensureForCustomer($pandu, TaskType::SURVEY);
        $this->assertSame('I00RQ000871_Pandu Nur Widagdo', $fopTask->tugas);

        // Dry-run tidak menulis apa pun.
        $this->artisan('app:customer-req-id-renumber', ['--pop-name' => 'Caruban', '--above' => 393])
            ->assertSuccessful();
        $this->assertSame('RQ000871', $pandu->fresh()->customer_code);
        $this->assertSame(871, $this->counter());

        $this->artisan('app:customer-req-id-renumber', [
            '--pop-name' => 'Caruban', '--above' => 393, '--apply' => true, '--actor-id' => $this->admin->id,
        ])->assertSuccessful();

        $this->assertSame('RQ000394', $siti->fresh()->customer_code);
        $this->assertSame('RQ000395', $sofyan->fresh()->customer_code);
        $this->assertSame('RQ000396', $pandu->fresh()->customer_code);
        $this->assertNull($pandu->fresh()->cid);
        $this->assertSame('I00RQ000396', $pandu->fresh()->display_id);
        $this->assertSame('I00RQ000396_Pandu Nur Widagdo', FopTask::find($fopTask->id)->tugas);
        $this->assertSame(396, $this->counter());

        // Legacy sah tidak tersentuh.
        $this->assertSame('I1X13ARQ000393', Customer::where('pop_id', $this->caruban->id)->where('customer_code', 'RQ000393')->value('cid'));

        // Jejak audit atas nama pelaku.
        $audit = AuditLog::where('auditable_type', Customer::class)->where('auditable_id', $pandu->id)->latest('id')->firstOrFail();
        $this->assertSame($this->admin->id, $audit->user_id);
        $this->assertSame('RQ000871', $audit->old_values['customer_code']);
        $this->assertSame('RQ000396', $audit->new_values['customer_code']);

        // Kedepannya: pendaftar baru lewat form asli lanjut dari 396.
        $this->assertSame('RQ000397', $this->register('Sanur')->customer_code);
    }

    #[Test]
    public function ditolak_utuh_kalau_salah_satu_sudah_punya_cid(): void
    {
        $ok = $this->jumped(832, 'Sofyan Juwan Pratama', 'waiting_acc', '2026-12-13 14:59:53');
        $this->jumped(871, 'Sudah Aktif', 'active', '2026-12-14 08:59:26', cid: 'I1X13ARQ000871');

        $this->artisan('app:customer-req-id-renumber', [
            '--pop-name' => 'Caruban', '--above' => 393, '--apply' => true, '--actor-id' => $this->admin->id,
        ])->assertFailed();

        // Satu bermasalah = tidak ada yang berubah, counter juga tidak.
        $this->assertSame('RQ000832', $ok->fresh()->customer_code);
        $this->assertSame(871, $this->counter());
    }

    private function jumped(int $number, string $name, string $status, string $createdAt, ?string $cid = null): Customer
    {
        return Customer::factory()->create([
            'pop_id' => $this->caruban->id,
            'customer_code' => sprintf('RQ%06d', $number),
            'full_name' => $name,
            'status' => $status,
            'cid' => $cid,
            'created_at' => $createdAt,
        ]);
    }

    private function counter(): int
    {
        return (int) PopSequence::where('pop_id', $this->caruban->id)
            ->where('sequence_type', PopSequence::TYPE_REGISTRATION)
            ->value('current_number');
    }

    private function register(string $name): Customer
    {
        $city = City::firstOrFail();
        $district = District::where('city_id', $city->id)->firstOrFail();
        $village = Village::where('district_id', $district->id)->firstOrFail();

        $this->post('/customers', [
            'full_name' => $name,
            'identity_number' => '3502181010900099',
            'gender' => 'Laki-laki',
            'primary_phone' => '081234567899',
            'registration_date' => '2026-12-15',
            'pop_id' => $this->caruban->id,
            'address' => 'Jl. Raya Caruban No. 9',
            'latitude' => '-7.5500000',
            'longitude' => '111.6500000',
            'city_id' => $city->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'internet_package_id' => InternetPackage::firstOrFail()->id,
            'contract_period_months' => 12,
            'tax_percent' => 11,
            'status' => 'registered',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Customer::where('full_name', $name)->firstOrFail();
    }
}
