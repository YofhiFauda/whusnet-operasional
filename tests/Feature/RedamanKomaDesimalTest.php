<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\CustomerTechnicalDetail;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Services\InventoryIssueService;
use App\Services\InventoryReceiveService;
use App\Services\InventoryTransferService;
use App\Support\RedamanInput;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\ItemCategorySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WarehouseFeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uji end-user 2026-12-09: teknisi mengetik Redaman Awal `-19,5` (koma
 * desimal Indonesia). Field divalidasi `string`, kolom `decimal(5,2)` →
 * MySQL menolak, Aktivasi Pemasangan gagal total dan teknisi melihat SQL
 * error mentah. Sekarang dinormalkan di server (RedamanInput) dan ketikan
 * yang bukan angka ditolak validator dengan pesan biasa.
 */
class RedamanKomaDesimalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(WarehouseFeatureSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(ItemCategorySeeder::class);
    }

    #[Test]
    public function redaman_awal_berkoma_tersimpan_sebagai_angka_saat_aktivasi_pemasangan(): void
    {
        [$customer, $technician, $pusat, $pop] = $this->pemasanganBerjalan();

        $this->actingAs($technician)
            ->post(route('customers.installation.pemasangan', $customer->id), $this->payload($technician, $pusat, $pop) + [
                'initial_attenuation' => '-19,5',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        $this->assertSame(-19.5, (float) CustomerTechnicalDetail::where('customer_id', $customer->id)->value('initial_attenuation'));
    }

    #[Test]
    public function redaman_awal_bukan_angka_ditolak_validator_bukan_sql_error(): void
    {
        [$customer, $technician, $pusat, $pop] = $this->pemasanganBerjalan();

        $this->actingAs($technician)
            ->post(route('customers.installation.pemasangan', $customer->id), $this->payload($technician, $pusat, $pop) + [
                'initial_attenuation' => 'sekitar -19',
            ])
            ->assertSessionHasErrors('initial_attenuation')
            ->assertSessionMissing('error');

        $this->assertNull(CustomerTechnicalDetail::where('customer_id', $customer->id)->value('initial_attenuation'));
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function ketikanRedaman(): array
    {
        return [
            'koma Indonesia' => ['-19,5', '-19.5'],
            'titik' => ['-19.5', '-19.5'],
            'bulat' => ['-19', '-19'],
            'dengan satuan dBm' => ['-19,5 dBm', '-19.5'],
            'minus unicode' => ["\u{2212}19,5", '-19.5'],
            'spasi tepi' => ['  -21,30  ', '-21.30'],
            'teks bebas tidak ditebak' => ['sekitar -19', 'sekitar -19'],
            'dua koma tidak ditebak' => ['1,2,3', '1,2,3'],
            'kosong apa adanya' => ['', ''],
            'null apa adanya' => [null, null],
        ];
    }

    #[Test]
    #[DataProvider('ketikanRedaman')]
    public function normalisasi_ketikan_redaman(mixed $ketikan, mixed $hasil): void
    {
        $this->assertSame($hasil, RedamanInput::parse($ketikan));
    }

    /**
     * @return array{0: Customer, 1: User, 2: Pop, 3: Pop}
     */
    private function pemasanganBerjalan(): array
    {
        $pusat = Pop::create(['code' => 'PUSAT-RDM', 'pop_code' => 'PRD', 'registration_prefix' => 'C', 'cid_prefix' => 'F', 'name' => 'Pusat Redaman', 'type' => 'pusat', 'status' => 'active']);
        $pop = Pop::create(['code' => 'CABANG-RDM', 'pop_code' => 'CRD', 'registration_prefix' => 'C', 'cid_prefix' => 'G', 'name' => 'Cabang Redaman', 'type' => 'cabang', 'status' => 'active']);

        $technician = User::factory()->create();
        $role = Role::where('name', 'Teknisi')->firstOrFail();
        $technician->role_id = $role->id;
        $technician->save();
        $technician->load('role');
        $technician->roleScopes()->create(['role_id' => $role->id, 'scope_type' => ScopeType::ALL_POP]);

        $customer = Customer::create([
            'customer_code' => 'TEST-RDM-001', 'full_name' => 'Pelanggan Redaman', 'primary_phone' => '0812340009',
            'status' => 'installation_in_progress', 'pop_id' => $pop->id, 'data_completeness_status' => 'draft', 'registration_date' => now(),
        ]);
        $customer->installations()->create([
            'installation_status' => 'in_progress', 'started_at' => now(), 'start_time' => now()->toTimeString(),
            'scheduled_date' => now()->format('Y-m-d'), 'scheduled_time' => '09:00', 'technician_id' => $technician->id,
        ]);

        $task = Task::create([
            'task_number' => 'TASK-TEST-RDM-001', 'customer_id' => $customer->id, 'pop_id' => $pop->id,
            'task_type' => TaskType::PEMASANGAN->value, 'title' => 'Pemasangan Redaman', 'status' => TaskStatus::IN_PROGRESS->value,
            'started_at' => now(), 'created_by' => $technician->id, 'updated_by' => $technician->id,
        ]);
        $task->teamMembers()->create(['user_id' => $technician->id, 'role_in_task' => 'lead']);

        return [$customer, $technician, $pusat, $pop];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $technician, Pop $pusat, Pop $cabang): array
    {
        $catAktif = ItemCategory::where('equipment_class', 'aktif')->firstOrFail();
        $ont = Item::create([
            'code' => 'ONT-RDM-'.uniqid(), 'name' => 'ONT Redaman', 'item_category_id' => $catAktif->id,
            'unit' => 'unit', 'tracking_type' => 'serialized', 'ownership_mode' => 'installable',
        ]);
        $sn = 'ZTERDM-'.uniqid();
        $admin = User::factory()->create();
        [$serial] = app(InventoryReceiveService::class)->receiveSerialized($pusat, $ont, [$sn], 250000, $admin);
        $transfer = app(InventoryTransferService::class)->createTransfer($pusat, $cabang, [['item_id' => $ont->id, 'serial_numbers' => [$sn]]], $admin);
        app(InventoryTransferService::class)->receiveTransfer($transfer, [$sn], [], $admin);
        app(InventoryIssueService::class)->issue($cabang, $technician, [['item_id' => $ont->id, 'serial_numbers' => [$sn]]], $admin);

        return [
            'device_type' => 'ont',
            'connection_mode' => 'pppoe',
            'wifi_ssid' => 'WHUSNET_RDM_TEST',
            'wifi_password' => 'password123',
            'selected_inventory_serial_id' => $serial->refresh()->id,
            'odp_number' => 'ODP-01',
            'odp_port' => '1',
            'installation_photo' => UploadedFile::fake()->image('installation.jpg'),
        ];
    }
}
