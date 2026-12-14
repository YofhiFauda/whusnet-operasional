<?php

namespace Tests\Feature;

use App\Models\InventoryTransaction;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Services\InventoryIssueService;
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
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Fase 2 Gudang, Prioritas 2 — Laporan Gudang, tab Pergerakan Barang
 * (fase-2-adaptasi-wms.md P2). Agregat RECEIVE/TRANSFER/ISSUE per gudang
 * per periode — data mentahnya dari `inventory_transactions`, atribusi Region
 * penuh akurat (beda dari tab Kerugian, lihat `WarehouseReportAdjustmentSummaryTest`).
 */
class WarehouseReportMovementSummaryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Pop $pusat;

    private Pop $cabang;

    private Item $kabel;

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

        $ownerRole = Role::where('code', 'owner')->firstOrFail();
        $this->owner = User::factory()->create(['role_id' => $ownerRole->id]);

        $this->pusat = Pop::create(['code' => 'RPT-PUSAT', 'pop_code' => 'RPTP', 'registration_prefix' => 'C', 'cid_prefix' => 'D', 'name' => 'Pusat Report Test', 'type' => 'pusat', 'status' => 'active']);
        $this->cabang = Pop::create(['code' => 'RPT-CABANG', 'pop_code' => 'RPTC', 'registration_prefix' => 'C', 'cid_prefix' => 'D', 'name' => 'Region Report Test', 'type' => 'cabang', 'status' => 'active']);

        $category = ItemCategory::where('code', 'kabel_dropcore')->firstOrFail();
        $this->kabel = Item::create(['code' => 'RPT-KABEL', 'name' => 'Kabel Report Test', 'item_category_id' => $category->id, 'unit' => 'meter', 'tracking_type' => 'quantity']);
    }

    #[Test]
    public function agregat_movement_benar_per_gudang_di_bulan_berjalan(): void
    {
        app(InventoryReceiveService::class)->receiveQuantity($this->pusat, $this->kabel, 100, 5000, $this->owner);

        $transfer = app(InventoryTransferService::class)->createTransfer($this->pusat, $this->cabang, [['item_id' => $this->kabel->id, 'qty' => 40]], $this->owner);
        app(InventoryTransferService::class)->receiveTransfer($transfer, [], [$this->kabel->id => 40], $this->owner);

        $technician = User::factory()->create();
        app(InventoryIssueService::class)->issue($this->cabang, $technician, [['item_id' => $this->kabel->id, 'qty' => 10]], $this->owner);

        $response = $this->actingAs($this->owner)->get(route('warehouse.reports.index'));
        $response->assertOk();

        $movementRows = collect($response->viewData('movementRows'));
        $pusatRow = $movementRows->firstWhere(fn ($r) => $r['pop']->id === $this->pusat->id);
        $cabangRow = $movementRows->firstWhere(fn ($r) => $r['pop']->id === $this->cabang->id);

        $this->assertEquals(100.0, $pusatRow['receive']);
        $this->assertEquals(40.0, $pusatRow['transfer_out']);
        $this->assertEquals(0.0, $pusatRow['transfer_in']);

        $this->assertEquals(40.0, $cabangRow['transfer_in']);
        $this->assertEquals(10.0, $cabangRow['issue']);
        $this->assertEquals(0.0, $cabangRow['receive'], 'Region gak pernah RECEIVE langsung dari distributor');
        $pusatItem = $pusatRow['items']->firstWhere('item_id', $this->kabel->id);
        $cabangItem = $cabangRow['items']->firstWhere('item_id', $this->kabel->id);
        $this->assertEquals(60.0, $pusatItem['stok_akhir_qty']);
        $this->assertEquals(300000.0, $pusatItem['stok_akhir_nilai']);
        $this->assertEquals(30.0, $cabangItem['stok_akhir_qty']);
        $this->assertEquals(150000.0, $cabangItem['stok_akhir_nilai']);
    }

    #[Test]
    public function query_ledger_laporan_tidak_bertambah_linear_per_item_serial_dan_quantity(): void
    {
        $category = ItemCategory::where('equipment_class', 'aktif')->firstOrFail();
        $items = [];
        $counting = false;
        $ledgerQueries = 0;

        DB::listen(function ($query) use (&$counting, &$ledgerQueries): void {
            if ($counting && str_contains($query->sql, 'inventory_transactions')) {
                $ledgerQueries++;
            }
        });

        for ($i = 1; $i <= 4; $i++) {
            $item = Item::create([
                'code' => "RPT-MODEM-{$i}",
                'name' => "Modem Report {$i}",
                'item_category_id' => $category->id,
                'unit' => 'unit',
                'tracking_type' => 'serialized',
                'ownership_mode' => 'installable',
            ]);
            app(InventoryReceiveService::class)->receiveSerialized(
                $this->pusat, $item, ["RPT-SN-{$i}"], 100000 + $i, $this->owner
            );
            $items[] = $item;

            if ($i === 1) {
                $counting = true;
                $first = $this->actingAs($this->owner)->get(route('warehouse.reports.index'));
                $first->assertOk();
                $firstQueryCount = $ledgerQueries;
                $ledgerQueries = 0;
                $counting = false;
            }
        }

        $quantityItems = [];
        for ($i = 1; $i <= 3; $i++) {
            $item = Item::create([
                'code' => "RPT-QTY-{$i}",
                'name' => "Quantity Report {$i}",
                'item_category_id' => $this->kabel->item_category_id,
                'unit' => 'unit',
                'tracking_type' => 'quantity',
            ]);
            app(InventoryReceiveService::class)->receiveQuantity($this->pusat, $item, 10, 1000 + $i, $this->owner);
            $quantityItems[] = $item;
        }

        $counting = true;
        $response = $this->actingAs($this->owner)->get(route('warehouse.reports.index'));
        $counting = false;
        $response->assertOk();

        $this->assertLessThanOrEqual($firstQueryCount + 8, $ledgerQueries);

        $pusat = collect($response->viewData('movementRows'))
            ->firstWhere(fn ($row) => $row['pop']->id === $this->pusat->id);
        foreach ($items as $item) {
            $row = $pusat['items']->firstWhere('item_id', $item->id);
            $this->assertEquals(1.0, $row['stok_akhir_qty']);
            $this->assertEquals(100000 + (int) substr($item->code, -1), $row['stok_akhir_nilai']);
        }
        foreach ($quantityItems as $item) {
            $row = $pusat['items']->firstWhere('item_id', $item->id);
            $this->assertEquals(10.0, $row['stok_akhir_qty']);
            $this->assertEquals(10 * (1000 + (int) substr($item->code, -1)), $row['stok_akhir_nilai']);
        }
    }

    #[Test]
    public function transaksi_di_luar_periode_tidak_ikut_teragregasi(): void
    {
        app(InventoryReceiveService::class)->receiveQuantity($this->pusat, $this->kabel, 100, 5000, $this->owner);

        // Backdate ke bulan lalu — pola query-builder update() sengaja gak
        // ke-tangkep InventoryTransactionObserver (dokumentasi limitation-nya
        // sendiri), dipakai di sini murni buat setup fixture test, bukan
        // simulasi bug produksi.
        InventoryTransaction::query()->update(['created_at' => now()->subMonth()]);

        $response = $this->actingAs($this->owner)->get(route('warehouse.reports.index', ['period' => now()->format('Y-m')]));

        $movementRows = collect($response->viewData('movementRows'));
        $pusatRow = $movementRows->firstWhere(fn ($row) => $row['pop']->id === $this->pusat->id);
        $itemRow = $pusatRow['items']->firstWhere('item_id', $this->kabel->id);

        $this->assertEquals(0.0, $pusatRow['receive'], 'Transaksi bulan lalu bukan barang masuk periode ini');
        $this->assertEquals(100.0, $itemRow['stok_awal_qty'], 'Barang idle tetap tercatat sebagai stok awal');
        $this->assertEquals(100.0, $itemRow['stok_akhir_qty'], 'Barang idle tetap tercatat sebagai stok akhir');
    }

    #[Test]
    public function gudang_tanpa_pergerakan_tidak_muncul_sebagai_baris_nol(): void
    {
        $sepi = Pop::create(['code' => 'RPT-SEPI', 'pop_code' => 'RPTS', 'registration_prefix' => 'C', 'cid_prefix' => 'D', 'name' => 'Gudang Sepi Report Test', 'type' => 'cabang', 'status' => 'active']);

        $response = $this->actingAs($this->owner)->get(route('warehouse.reports.index'));

        $movementRows = collect($response->viewData('movementRows'));
        $this->assertFalse($movementRows->contains(fn ($r) => $r['pop']->id === $sepi->id));
    }

    #[Test]
    public function filter_pop_id_cuma_nampilin_gudang_terpilih(): void
    {
        app(InventoryReceiveService::class)->receiveQuantity($this->pusat, $this->kabel, 100, 5000, $this->owner);

        $transfer = app(InventoryTransferService::class)->createTransfer($this->pusat, $this->cabang, [['item_id' => $this->kabel->id, 'qty' => 40]], $this->owner);
        app(InventoryTransferService::class)->receiveTransfer($transfer, [], [$this->kabel->id => 40], $this->owner);

        $response = $this->actingAs($this->owner)->get(route('warehouse.reports.index', ['pop_id' => $this->cabang->id]));

        $movementRows = collect($response->viewData('movementRows'));
        $this->assertTrue($movementRows->contains(fn ($r) => $r['pop']->id === $this->cabang->id));
        $this->assertFalse($movementRows->contains(fn ($r) => $r['pop']->id === $this->pusat->id));
    }

    #[Test]
    public function pop_admin_cuma_lihat_gudang_dalam_scope(): void
    {
        app(InventoryReceiveService::class)->receiveQuantity($this->pusat, $this->kabel, 100, 5000, $this->owner);
        $transfer = app(InventoryTransferService::class)->createTransfer($this->pusat, $this->cabang, [['item_id' => $this->kabel->id, 'qty' => 40]], $this->owner);
        app(InventoryTransferService::class)->receiveTransfer($transfer, [], [$this->kabel->id => 40], $this->owner);

        $popAdminRole = Role::where('code', 'pop_admin')->firstOrFail();
        $popAdmin = User::factory()->create(['role_id' => $popAdminRole->id]);
        $scope = UserRoleScope::create(['user_id' => $popAdmin->id, 'role_id' => $popAdminRole->id, 'scope_type' => 'selected_pop']);
        $scope->targets()->create(['pop_id' => $this->cabang->id]);

        $response = $this->actingAs($popAdmin)->get(route('warehouse.reports.index'));
        $response->assertOk();

        $movementRows = collect($response->viewData('movementRows'));
        $this->assertTrue($movementRows->contains(fn ($r) => $r['pop']->id === $this->cabang->id));
        $this->assertFalse($movementRows->contains(fn ($r) => $r['pop']->id === $this->pusat->id));
    }

    #[Test]
    public function teknisi_tanpa_permission_ditolak(): void
    {
        $teknisiRole = Role::where('code', 'teknisi')->firstOrFail();
        $teknisi = User::factory()->create(['role_id' => $teknisiRole->id]);

        $this->actingAs($teknisi)->get(route('warehouse.reports.index'))->assertForbidden();
    }
}
