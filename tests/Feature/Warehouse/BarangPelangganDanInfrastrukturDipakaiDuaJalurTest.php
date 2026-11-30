<?php

namespace Tests\Feature\Warehouse;

use App\Enums\OwnershipMode;
use App\Enums\RollStatus;
use App\Models\FopTask;
use App\Models\InfrastructureBalance;
use App\Models\InventoryRoll;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\NetworkNode;
use App\Models\Pop;
use App\Models\TechnicianCustody;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Gejala (user 2026-11-24): patch cord & aksesoris QTY dipakai di pelanggan
 * DAN di infrastruktur, tapi mode kepemilikan eksklusif membuat barang hilang
 * dari salah satu laporan. Mode `dual_use` ("Pelanggan & Infrastruktur")
 * harus lolos KEDUA jalur, sementara mode eksklusif tetap dijaga.
 */
class BarangPelangganDanInfrastrukturDipakaiDuaJalurTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabang;

    private User $technician;

    private NetworkNode $odp;

    private FopTask $fopTask;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cabang = Pop::factory()->create(['name' => 'Cabang Dua Jalur', 'type' => 'cabang']);
        $this->technician = User::factory()->create();
        $this->odp = NetworkNode::factory()->create(['anchor_pop_id' => $this->cabang->id, 'name' => 'ODP Dua Jalur']);
        $this->fopTask = FopTask::create([
            'task_number' => 'TFOP-DUAL-0001', 'task_date' => now(), 'category' => 'INFR REQ',
            'tugas' => 'Uji dua jalur', 'pop_id' => $this->cabang->id, 'issue' => 'Uji',
            'status' => 'draft', 'priority' => 'Medium',
        ]);
    }

    private function item(string $code, string $tracking, OwnershipMode $mode): Item
    {
        $category = ItemCategory::firstOrCreate(['code' => 'dual_uji'], ['name' => 'Dual Uji', 'default_unit' => 'pcs']);

        return Item::create([
            'code' => $code, 'name' => "Barang {$code}", 'unit' => $tracking === 'roll' ? 'meter' : 'pcs',
            'item_category_id' => $category->id, 'tracking_type' => $tracking, 'ownership_mode' => $mode->value,
            'meter_per_roll' => $tracking === 'roll' ? 100 : null,
        ]);
    }

    private function custody(Item $item, float $qty): TechnicianCustody
    {
        return TechnicianCustody::create([
            'technician_id' => $this->technician->id, 'issued_from_pop_id' => $this->cabang->id,
            'item_id' => $item->id, 'qty_remaining' => $qty, 'unit_price_snapshot' => 1000,
            'status' => 'issued', 'issued_at' => now(),
        ]);
    }

    private function roll(Item $item, string $code): InventoryRoll
    {
        return InventoryRoll::create([
            'item_id' => $item->id, 'roll_code' => $code, 'status' => RollStatus::ISSUED,
            'current_technician_id' => $this->technician->id, 'issued_from_pop_id' => $this->cabang->id,
            'length_total' => 100, 'length_remaining' => 100, 'unit_price_snapshot' => 100000,
        ]);
    }

    #[Test]
    public function patch_cord_dual_use_bisa_dipakai_ke_pelanggan_dan_dipasang_di_odp(): void
    {
        $patchCord = $this->item('PC-DUAL', 'quantity', OwnershipMode::DUAL_USE);
        $lot = $this->custody($patchCord, 10);
        $inventory = app(InventoryService::class);

        $inventory->consumeFromCustody([$this->technician], $patchCord, 3, $this->fopTask, null, $this->technician);
        $inventory->deployQuantity([$this->technician], $patchCord, 4, $this->odp, $this->fopTask, $this->technician);

        $this->assertEquals(3, $lot->refresh()->qty_remaining);
        $this->assertEquals(4, (float) InfrastructureBalance::where('item_id', $patchCord->id)
            ->where('network_node_id', $this->odp->id)->sum('qty'));
    }

    #[Test]
    public function roll_dual_use_bisa_dipotong_ke_pelanggan_dan_ke_titik_jaringan(): void
    {
        $kabel = $this->item('KBL-DUAL', 'roll', OwnershipMode::DUAL_USE);
        $roll = $this->roll($kabel, 'ROLL-DUAL-1');
        $inventory = app(InventoryService::class);

        $inventory->consumeFromRoll($roll, 30, [$this->technician], $this->fopTask, null, $this->technician);
        $inventory->deployRoll($roll->refresh(), 20, $this->odp, [$this->technician], $this->fopTask, $this->technician);

        $this->assertEquals(50, $roll->refresh()->length_remaining);
    }

    #[Test]
    public function mode_eksklusif_tetap_menolak_jalur_lawannya(): void
    {
        $inventory = app(InventoryService::class);

        $pelanggan = $this->item('PC-PLG', 'quantity', OwnershipMode::INSTALLABLE);
        $this->custody($pelanggan, 5);
        try {
            $inventory->deployQuantity([$this->technician], $pelanggan, 1, $this->odp, $this->fopTask, $this->technician);
            $this->fail('Barang khusus pelanggan tidak boleh dipasang di titik jaringan.');
        } catch (InvalidArgumentException) {
        }

        $infra = $this->item('KLOSUR-INF', 'quantity', OwnershipMode::INFRASTRUCTURE_ASSET);
        $this->custody($infra, 5);
        try {
            $inventory->consumeFromCustody([$this->technician], $infra, 1, $this->fopTask, null, $this->technician);
            $this->fail('Aset infrastruktur tidak boleh terpakai ke pelanggan.');
        } catch (InvalidArgumentException) {
        }

        $this->assertSame(0, InfrastructureBalance::count());
    }
}
