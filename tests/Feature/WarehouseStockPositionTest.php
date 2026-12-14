<?php

namespace Tests\Feature;

use App\Enums\ItemCondition;
use App\Enums\SerialStatus;
use App\Models\InventorySerial;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Services\InventoryIssueService;
use App\Services\InventoryReceiveService;
use App\Services\InventoryTransferService;
use App\Services\WarehouseStockPositionService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\ItemCategorySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WarehouseFeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Analisa UI/UX gudang Fase 3 — ringkasan "Posisi Stok" per item. Memastikan
 * total, per gudang, dipegang teknisi, dan bermasalah dihitung dari sumber
 * yang benar, dan TIDAK melebar keluar scope Region.
 */
class WarehouseStockPositionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Pop $pusat;

    private Pop $cabangA;

    private Pop $cabangB;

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

        $this->pusat = Pop::create(['code' => 'WSP-PUSAT', 'pop_code' => 'WSPP', 'registration_prefix' => 'C', 'cid_prefix' => 'D', 'name' => 'Pusat Posisi', 'type' => 'pusat', 'status' => 'active']);
        $this->cabangA = Pop::create(['code' => 'WSP-A', 'pop_code' => 'WSPA', 'registration_prefix' => 'C', 'cid_prefix' => 'D', 'name' => 'Region Posisi A', 'type' => 'cabang', 'status' => 'active']);
        $this->cabangB = Pop::create(['code' => 'WSP-B', 'pop_code' => 'WSPB', 'registration_prefix' => 'C', 'cid_prefix' => 'D', 'name' => 'Region Posisi B', 'type' => 'cabang', 'status' => 'active']);

        $category = ItemCategory::where('code', 'kabel_dropcore')->firstOrFail();
        $this->kabel = Item::create(['code' => 'WSP-KABEL', 'name' => 'Kabel Posisi', 'item_category_id' => $category->id, 'unit' => 'meter', 'tracking_type' => 'quantity']);

        // Pusat terima 300. Region A dapat 100, region B dapat 50 → pusat sisa 150.
        app(InventoryReceiveService::class)->receiveQuantity($this->pusat, $this->kabel, 300, 5000, $this->owner);
        $this->transferKe($this->cabangA, 100);
        $this->transferKe($this->cabangB, 50);
    }

    #[Test]
    public function total_menjumlah_semua_gudang_dalam_scope(): void
    {
        $rows = $this->summary(collect([$this->pusat->id, $this->cabangA->id, $this->cabangB->id]));

        $row = $rows->firstWhere(fn ($r) => $r['item']->id === $this->kabel->id);
        $this->assertNotNull($row);
        $this->assertSame(300.0, $row['total']);
        $this->assertCount(3, $row['per_pop']);
    }

    #[Test]
    public function scope_membatasi_total_hanya_ke_gudang_yang_boleh_dilihat(): void
    {
        // Aktor cuma punya Region A dalam scope → total TIDAK boleh ikut 300 gudang lain.
        $rows = $this->summary(collect([$this->cabangA->id]));

        $row = $rows->firstWhere(fn ($r) => $r['item']->id === $this->kabel->id);
        $this->assertSame(100.0, $row['total']);
        $this->assertCount(1, $row['per_pop']);
        $this->assertSame($this->cabangA->id, $row['per_pop']->first()['pop_id']);
    }

    #[Test]
    public function filter_gudang_di_luar_scope_tidak_membocorkan_data(): void
    {
        $rows = app(WarehouseStockPositionService::class)->summarize(
            collect([$this->cabangA->id]),
            popFilter: $this->pusat->id,
        );

        $this->assertCount(0, $rows);
    }

    #[Test]
    public function dipegang_teknisi_dihitung_terpisah_dari_stok_gudang(): void
    {
        $teknisi = User::factory()->create();
        app(InventoryIssueService::class)->issue($this->cabangA, $teknisi, [
            ['item_id' => $this->kabel->id, 'qty' => 30],
        ], $this->owner);

        $row = $this->summary(collect([$this->cabangA->id]))->firstWhere(fn ($r) => $r['item']->id === $this->kabel->id);

        $this->assertSame(70.0, $row['total'], 'sisa di gudang setelah issue');
        $this->assertSame(30.0, $row['held'], 'yang dipegang teknisi');
    }

    #[Test]
    public function unit_bermasalah_muncul_di_kolom_karantina(): void
    {
        $modem = Item::create(['code' => 'WSP-MODEM', 'name' => 'Modem Posisi', 'item_category_id' => $this->kabel->item_category_id, 'unit' => 'pcs', 'tracking_type' => 'serialized']);
        // Receive serialized hanya boleh di Gudang Pusat (region terima lewat transfer).
        app(InventoryReceiveService::class)->receiveSerialized($this->pusat, $modem, ['WSPQ00001', 'WSPQ00002', 'WSPQ00003'], 350000, $this->owner);
        InventorySerial::where('serial_number', 'WSPQ00002')->update(['status' => SerialStatus::QUARANTINE->value]);

        $row = $this->summary(collect([$this->pusat->id]))->firstWhere(fn ($r) => $r['item']->id === $modem->id);

        $this->assertSame(2.0, $row['total'], 'unit karantina tidak dihitung sebagai tersedia');
        $this->assertSame(1.0, $row['problem']);
    }

    #[Test]
    public function rincian_lot_quantity_tersimpan_per_gudang(): void
    {
        $row = $this->summary(collect([$this->cabangA->id]))->firstWhere(fn ($r) => $r['item']->id === $this->kabel->id);
        $lots = $row['per_pop']->first()['lots'];

        $this->assertNotEmpty($lots);
        $this->assertSame(100.0, collect($lots)->sum('qty'));
    }

    /**
     * Analisa §U3 — "Dipegang" harus menyebut siapa pemegangnya, bukan cuma angka.
     */
    #[Test]
    public function pemegang_menyebut_nama_teknisi_dan_jumlahnya(): void
    {
        $teknisi = User::factory()->create(['name' => 'Teknisi Uji Pegang']);
        app(InventoryIssueService::class)->issue($this->cabangA, $teknisi, [
            ['item_id' => $this->kabel->id, 'qty' => 30],
        ], $this->owner);

        $row = $this->summary(collect([$this->cabangA->id]))->firstWhere(fn ($r) => $r['item']->id === $this->kabel->id);

        $this->assertCount(1, $row['holders']);
        $this->assertSame('Teknisi Uji Pegang', $row['holders']->first()['name']);
        $this->assertSame(30.0, $row['holders']->first()['qty']);
    }

    /**
     * Analisa §V4 — penginput transaksi terakhir harus tampil, bukan cuma di ledger.
     */
    #[Test]
    public function transaksi_terakhir_menyebut_penginput_dan_referensi(): void
    {
        $row = $this->summary(collect([$this->pusat->id, $this->cabangA->id, $this->cabangB->id]))
            ->firstWhere(fn ($r) => $r['item']->id === $this->kabel->id);

        $this->assertNotNull($row['last_activity']);
        $this->assertSame($this->owner->name, $row['last_activity']['by']);
        $this->assertNotEmpty($row['last_activity']['type']);
        $this->assertNotEmpty($row['last_activity']['ref']);
    }

    /**
     * Analisa §U1 — kolom In Transit: barang yang transfernya belum dikonfirmasi
     * terhitung terpisah dari stok gudang.
     */
    #[Test]
    public function in_transit_menghitung_transfer_belum_dikonfirmasi(): void
    {
        // Transfer 40 ke region B TANPA receiveTransfer → tetap in-transit.
        app(InventoryTransferService::class)->createTransfer($this->pusat, $this->cabangB, [['item_id' => $this->kabel->id, 'qty' => 40]], $this->owner);

        $row = $this->summary(collect([$this->pusat->id, $this->cabangA->id, $this->cabangB->id]))
            ->firstWhere(fn ($r) => $r['item']->id === $this->kabel->id);

        $this->assertSame(40.0, $row['in_transit']);
    }

    #[Test]
    public function in_transit_setelah_penerimaan_parsial_hanya_menghitung_sisa(): void
    {
        $transfer = app(InventoryTransferService::class)->createTransfer($this->pusat, $this->cabangB, [['item_id' => $this->kabel->id, 'qty' => 40]], $this->owner);
        app(InventoryTransferService::class)->receiveTransfer($transfer, [], [$this->kabel->id => 30], $this->owner);

        $row = $this->summary(collect([$this->pusat->id, $this->cabangA->id, $this->cabangB->id]))
            ->firstWhere(fn ($r) => $r['item']->id === $this->kabel->id);

        $this->assertSame(10.0, $row['in_transit']);
    }

    /**
     * Analisa §U5 (keputusan user 2026-10-07) — HANYA SN punya kondisi asli.
     * Quantity & roll: "Tidak ada rincian kondisi" (tidak punya alur retur yang
     * bisa mengubah kondisinya, beda dari SN).
     */
    #[Test]
    public function kondisi_sn_dijumlah_per_status_sedangkan_quantity_dan_roll_tidak_dilacak(): void
    {
        $modem = Item::create(['code' => 'WSP-COND', 'name' => 'Modem Kondisi Posisi', 'item_category_id' => $this->kabel->item_category_id, 'unit' => 'pcs', 'tracking_type' => 'serialized']);
        app(InventoryReceiveService::class)->receiveSerialized($this->pusat, $modem, ['WSPC1', 'WSPC2', 'WSPC3'], 350000, $this->owner);
        InventorySerial::where('serial_number', 'WSPC2')->update(['condition' => ItemCondition::USED_GOOD->value]);

        $rows = $this->summary(collect([$this->pusat->id]));

        $modemRow = $rows->firstWhere(fn ($r) => $r['item']->id === $modem->id);
        $this->assertNotNull($modemRow['condition_summary']);
        $newCount = $modemRow['condition_summary']->firstWhere('condition', ItemCondition::NEW);
        $usedCount = $modemRow['condition_summary']->firstWhere('condition', ItemCondition::USED_GOOD);
        $this->assertSame(2, $newCount['count']);
        $this->assertSame(1, $usedCount['count']);

        $kabelRow = $rows->firstWhere(fn ($r) => $r['item']->id === $this->kabel->id);
        $this->assertNull($kabelRow['condition_summary']);
    }

    #[Test]
    public function ringkasan_memisahkan_empat_kondisi_serial(): void
    {
        $modem = Item::create(['code' => 'WSP-FOUR', 'name' => 'Modem Empat Kondisi', 'item_category_id' => $this->kabel->item_category_id, 'unit' => 'pcs', 'tracking_type' => 'serialized']);
        app(InventoryReceiveService::class)->receiveSerialized($this->pusat, $modem, ['WSPF1', 'WSPF2', 'WSPF3', 'WSPF4'], 350000, $this->owner);

        InventorySerial::where('serial_number', 'WSPF2')->update(['condition' => ItemCondition::USED_GOOD->value]);
        InventorySerial::where('serial_number', 'WSPF3')->update(['condition' => ItemCondition::USED_GOOD->value, 'condition_checked_at' => now()]);
        InventorySerial::where('serial_number', 'WSPF4')->update(['condition' => ItemCondition::USED_DAMAGED->value]);

        $row = $this->summary(collect([$this->pusat->id]))->firstWhere(fn ($row) => $row['item']->id === $modem->id);
        $conditions = $row['condition_summary'];

        $this->assertSame(4, $conditions->count());
        $this->assertSame(1, $conditions->firstWhere('condition', ItemCondition::NEW)['count']);
        $this->assertSame(1, $conditions->first(fn ($entry) => $entry['condition'] === ItemCondition::USED_GOOD && ! $entry['checked'])['count']);
        $this->assertSame(1, $conditions->first(fn ($entry) => $entry['condition'] === ItemCondition::USED_GOOD && $entry['checked'])['count']);
        $this->assertSame(1, $conditions->firstWhere('condition', ItemCondition::USED_DAMAGED)['count']);

        $response = $this->actingAs($this->owner)->get(route('warehouse.stock.index', ['view' => 'papan', 'pop_id' => $this->pusat->id]));
        $response->assertOk()
            ->assertSee('1 Bekas Belum Dicek')
            ->assertSee('1 Bekas Sudah Dicek')
            ->assertSee('1 Bekas Rusak');
    }

    #[Test]
    public function papan_menampilkan_kondisi_sn_dan_label_tanpa_rincian_untuk_quantity(): void
    {
        $modem = Item::create(['code' => 'WSP-CONDPAGE', 'name' => 'Modem Kondisi Halaman', 'item_category_id' => $this->kabel->item_category_id, 'unit' => 'pcs', 'tracking_type' => 'serialized']);
        app(InventoryReceiveService::class)->receiveSerialized($this->pusat, $modem, ['WSPCP1'], 350000, $this->owner);

        $response = $this->actingAs($this->owner)->get(route('warehouse.stock.index', ['view' => 'papan', 'pop_id' => $this->pusat->id]));

        $response->assertOk()
            ->assertSee('Kondisi')
            ->assertSee('Tidak ada rincian kondisi')
            ->assertSee('1 Baru', false);
    }

    #[Test]
    public function available_by_pop_and_item_publik_dan_sama_dengan_ringkasan(): void
    {
        $popIds = collect([$this->pusat->id, $this->cabangA->id, $this->cabangB->id]);
        $service = app(WarehouseStockPositionService::class);

        $available = $service->availableByPopAndItem($popIds);
        $row = $service->summarize($popIds)->firstWhere(fn ($r) => $r['item']->id === $this->kabel->id);

        $this->assertArrayHasKey($this->kabel->id, $available);
        foreach ($row['per_pop'] as $entry) {
            $this->assertSame($entry['qty'], $available[$this->kabel->id][$entry['pop_id']]['qty']);
        }
        $this->assertCount(count($row['per_pop']), $available[$this->kabel->id]);
    }

    #[Test]
    public function condition_by_pop_and_item_memisah_kondisi_per_gudang(): void
    {
        $modem = Item::create(['code' => 'WSP-CBP', 'name' => 'Modem Per Gudang', 'item_category_id' => $this->kabel->item_category_id, 'unit' => 'pcs', 'tracking_type' => 'serialized']);
        app(InventoryReceiveService::class)->receiveSerialized($this->pusat, $modem, ['WSPG1', 'WSPG2', 'WSPG4'], 350000, $this->owner);
        // Receive hanya boleh di pusat; pindahkan satu SN ke region A langsung (cukup untuk query posisi).
        app(InventoryReceiveService::class)->receiveSerialized($this->pusat, $modem, ['WSPG3'], 350000, $this->owner);
        InventorySerial::where('serial_number', 'WSPG3')->update(['current_pop_id' => $this->cabangA->id]);
        InventorySerial::where('serial_number', 'WSPG2')->update(['condition' => ItemCondition::USED_DAMAGED->value]);
        // SN non-AVAILABLE tidak boleh ikut terhitung.
        InventorySerial::where('serial_number', 'WSPG1')->update(['status' => SerialStatus::ISSUED->value]);

        $result = app(WarehouseStockPositionService::class)
            ->conditionByPopAndItem(collect([$this->pusat->id, $this->cabangA->id]));

        $pusat = $result->get("{$this->pusat->id}-{$modem->id}");
        $this->assertSame(1, $pusat->firstWhere('condition', ItemCondition::NEW)['count']);
        $this->assertSame(1, $pusat->firstWhere('condition', ItemCondition::USED_DAMAGED)['count']);
        $this->assertSame(2, $pusat->sum('count'));

        $a = $result->get("{$this->cabangA->id}-{$modem->id}");
        $this->assertSame(1, $a->firstWhere('condition', ItemCondition::NEW)['count']);
        $this->assertNull($result->get("{$this->cabangB->id}-{$modem->id}"));
    }

    private function summary(Collection $popIds): Collection
    {
        return app(WarehouseStockPositionService::class)->summarize($popIds);
    }

    private function transferKe(Pop $tujuan, int $qty): void
    {
        $transfer = app(InventoryTransferService::class)->createTransfer($this->pusat, $tujuan, [['item_id' => $this->kabel->id, 'qty' => $qty]], $this->owner);
        app(InventoryTransferService::class)->receiveTransfer($transfer, [], [$this->kabel->id => $qty], $this->owner);
    }
}
