<?php

namespace Tests\Feature;

use App\Models\InventoryTransaction;
use App\Models\InventoryTransfer;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Pop;
use App\Models\Role;
use App\Models\TechnicianCustody;
use App\Models\User;
use App\Services\InventoryReceiveService;
use App\Services\InventoryTransferService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\ItemCategorySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WarehouseFeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Barang Masuk, Transfer & Serah Teknisi punya Tanggal Transaksi opsional
 * (2026-12-15): kosong/hari ini = waktu input; tanggal lampau = ledger dicatat
 * pada tanggal itu (23:59:59) supaya Riwayat & Laporan Stok per Tanggal ikut
 * tanggal tersebut, sementara waktu input asli tetap tersimpan di
 * `recorded_at`.
 */
class TanggalTransaksiGudangOpsionalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Pop $pusat;

    private Pop $cabang;

    private Item $kabel;

    private Item $modem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(WarehouseFeatureSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(ItemCategorySeeder::class);

        $this->travelTo('2026-12-15 10:00:00');

        $this->owner = User::factory()->create(['role_id' => Role::where('code', 'owner')->firstOrFail()->id]);
        $this->pusat = Pop::create(['code' => 'TT-PUSAT', 'pop_code' => 'TTP', 'registration_prefix' => 'C', 'cid_prefix' => 'D', 'name' => 'Gudang Pusat TT', 'type' => 'pusat', 'status' => 'active']);
        $this->cabang = Pop::create(['code' => 'TT-CABANG', 'pop_code' => 'TTC', 'registration_prefix' => 'C', 'cid_prefix' => 'D', 'name' => 'Region TT', 'type' => 'cabang', 'status' => 'active']);

        $this->kabel = Item::create(['code' => 'TT-KABEL', 'name' => 'Dropcore TT', 'item_category_id' => ItemCategory::where('code', 'kabel_dropcore')->firstOrFail()->id, 'unit' => 'meter', 'tracking_type' => 'quantity']);
        $this->modem = Item::create(['code' => 'TT-MODEM', 'name' => 'Modem TT', 'item_category_id' => ItemCategory::where('code', 'media_converter')->firstOrFail()->id, 'unit' => 'unit', 'tracking_type' => 'serialized']);
    }

    #[Test]
    public function barang_masuk_tanpa_tanggal_tercatat_hari_ini(): void
    {
        $this->actingAs($this->owner)->post(route('warehouse.receive.store'), [
            'pop_id' => $this->pusat->id,
            'lines' => [['item_id' => $this->kabel->id, 'qty' => 100, 'unit_price' => 5000]],
        ])->assertRedirect();

        $tx = InventoryTransaction::where('type', 'receive')->sole();
        $this->assertSame('2026-12-15 10:00:00', $tx->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-15 10:00:00', $tx->recorded_at->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function barang_masuk_dengan_tanggal_hari_ini_sama_dengan_tanpa_tanggal(): void
    {
        $this->actingAs($this->owner)->post(route('warehouse.receive.store'), [
            'pop_id' => $this->pusat->id,
            'transaction_date' => '2026-12-15',
            'lines' => [['item_id' => $this->kabel->id, 'qty' => 100, 'unit_price' => 5000]],
        ])->assertRedirect();

        $this->assertSame('2026-12-15 10:00:00', InventoryTransaction::where('type', 'receive')->sole()->created_at->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function barang_masuk_dengan_tanggal_lampau_tercatat_di_tanggal_itu_dan_waktu_input_asli_tetap_tersimpan(): void
    {
        $this->actingAs($this->owner)->post(route('warehouse.receive.store'), [
            'pop_id' => $this->pusat->id,
            'transaction_date' => '2026-12-01',
            'lines' => [
                ['item_id' => $this->kabel->id, 'qty' => 100, 'unit_price' => 5000],
                ['item_id' => $this->modem->id, 'serial_numbers' => "TT-SN-1\nTT-SN-2", 'unit_price' => 250000],
            ],
        ])->assertRedirect();

        $rows = InventoryTransaction::where('type', 'receive')->get();
        $this->assertCount(3, $rows);
        foreach ($rows as $tx) {
            $this->assertSame('2026-12-01 23:59:59', $tx->created_at->format('Y-m-d H:i:s'));
            $this->assertSame('2026-12-15 10:00:00', $tx->recorded_at->format('Y-m-d H:i:s'));
        }
    }

    #[Test]
    public function tanggal_masa_depan_ditolak_dan_tidak_ada_yang_tercatat(): void
    {
        $this->actingAs($this->owner)
            ->from(route('warehouse.receive.create'))
            ->post(route('warehouse.receive.store'), [
                'pop_id' => $this->pusat->id,
                'transaction_date' => '2026-12-16',
                'lines' => [['item_id' => $this->kabel->id, 'qty' => 100, 'unit_price' => 5000]],
            ])->assertRedirect(route('warehouse.receive.create'));

        $this->assertSame(0, InventoryTransaction::count());
    }

    #[Test]
    public function transfer_dengan_tanggal_lampau_mencatat_header_dan_baris_kirim_di_tanggal_itu(): void
    {
        app(InventoryReceiveService::class)->receiveQuantity($this->pusat, $this->kabel, 300, 5000, $this->owner);

        $this->actingAs($this->owner)->post(route('warehouse.transfers.store'), [
            'from_pop_id' => $this->pusat->id,
            'to_pop_id' => $this->cabang->id,
            'transaction_date' => '2026-12-10',
            'lines' => [['item_id' => $this->kabel->id, 'qty' => 50]],
        ])->assertRedirect();

        $transfer = InventoryTransfer::sole();
        $this->assertSame('2026-12-10 23:59:59', $transfer->created_at->format('Y-m-d H:i:s'));

        $dispatch = InventoryTransaction::where('inventory_transfer_id', $transfer->id)->get();
        $this->assertNotEmpty($dispatch);
        foreach ($dispatch as $tx) {
            $this->assertSame('2026-12-10 23:59:59', $tx->created_at->format('Y-m-d H:i:s'));
            $this->assertSame('2026-12-15 10:00:00', $tx->recorded_at->format('Y-m-d H:i:s'));
        }
    }

    #[Test]
    public function serah_teknisi_dengan_tanggal_lampau_mencatat_ledger_dan_custody_di_tanggal_itu(): void
    {
        $teknisi = User::factory()->create(['role_id' => Role::where('code', 'teknisi')->firstOrFail()->id]);
        app(InventoryReceiveService::class)->receiveQuantity($this->pusat, $this->kabel, 300, 5000, $this->owner);
        $transfer = app(InventoryTransferService::class)->createTransfer($this->pusat, $this->cabang, [
            ['item_id' => $this->kabel->id, 'qty' => 100],
        ], $this->owner);
        app(InventoryTransferService::class)->receiveTransfer($transfer, [], [$this->kabel->id => 100], $this->owner);

        $this->actingAs($this->owner)->post(route('warehouse.issues.store'), [
            'cabang_pop_id' => $this->cabang->id,
            'technician_id' => $teknisi->id,
            'transaction_date' => '2026-12-14',
            'lines' => [['item_id' => $this->kabel->id, 'qty' => 30]],
        ])->assertRedirect();

        $tx = InventoryTransaction::where('type', 'issue')->sole();
        $this->assertSame('2026-12-14 23:59:59', $tx->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-15 10:00:00', $tx->recorded_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-14 23:59:59', TechnicianCustody::where('technician_id', $teknisi->id)->sole()->issued_at->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function sn_tidak_boleh_dimundurkan_sebelum_mutasi_terakhirnya(): void
    {
        // SN baru diterima hari ini → tidak mungkin sudah ditransfer kemarin.
        app(InventoryReceiveService::class)->receiveSerialized($this->pusat, $this->modem, ['TT-SN-9'], 250000, $this->owner);

        $this->actingAs($this->owner)
            ->from(route('warehouse.transfers.create'))
            ->post(route('warehouse.transfers.store'), [
                'from_pop_id' => $this->pusat->id,
                'to_pop_id' => $this->cabang->id,
                'transaction_date' => '2026-12-14',
                'lines' => [['item_id' => $this->modem->id, 'serial_numbers' => 'TT-SN-9']],
            ])
            ->assertRedirect(route('warehouse.transfers.create'))
            ->assertSessionHas('error');

        $this->assertSame(0, InventoryTransfer::count());
        $this->assertSame(1, InventoryTransaction::count());

        // Jam ledger wajib kembali normal setelah gagal — transaksi berikutnya tanpa tanggal = sekarang.
        app(InventoryReceiveService::class)->receiveQuantity($this->pusat, $this->kabel, 10, 5000, $this->owner);
        $this->assertSame('2026-12-15 10:00:00', InventoryTransaction::where('type', 'receive')->latest('id')->first()->created_at->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function form_ketiga_halaman_menampilkan_tanggal_opsional_dan_ringkasannya(): void
    {
        foreach (['warehouse.receive.create', 'warehouse.transfers.create', 'warehouse.issues.create'] as $route) {
            $this->actingAs($this->owner)->get(route($route))
                ->assertOk()
                ->assertSee('name="transaction_date"', false)
                ->assertSee('max="2026-12-15"', false)
                ->assertSee('Kosongkan bila transaksi terjadi hari ini');
        }
    }
}
