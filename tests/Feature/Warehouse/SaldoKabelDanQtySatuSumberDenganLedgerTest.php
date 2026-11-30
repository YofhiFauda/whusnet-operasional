<?php

namespace Tests\Feature\Warehouse;

use App\Enums\RollStatus;
use App\Models\FopTask;
use App\Models\InfrastructureBalance;
use App\Models\InfrastructureReconciliationRun;
use App\Models\InventoryRoll;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\NetworkNode;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Services\InfrastructureLocationResolver;
use App\Services\InfrastructureMaterialService;
use App\Services\InventoryService;
use Database\Seeders\NetworkNodeTypeSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * B1 + unique key analisa penyederhanaan infrastruktur skala 10k
 * (keputusan user 2026-11-25): kabel ikut punya saldo terpasang di
 * `infrastructure_balances`, satu baris per (item, lot, lokasi) dijaga
 * unique key, dan `infrastructure:reconcile-balances` membuktikan saldo =
 * hitung ulang ledger.
 */
class SaldoKabelDanQtySatuSumberDenganLedgerTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_11_25_100000_add_location_key_and_cable_balances_to_infrastructure_balances.php';

    private Pop $cabang;

    private User $technician;

    private FopTask $fopTask;

    private InventoryRoll $roll;

    private NetworkNode $odc;

    private NetworkNode $odp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([NetworkNodeTypeSeeder::class, RoleSeeder::class]);
        $this->cabang = Pop::factory()->create(['type' => 'cabang']);
        $this->technician = User::factory()->create(['role_id' => Role::where('code', 'owner')->firstOrFail()->id]);
        $task = Task::create([
            'task_number' => 'TASK-SALDO-0001', 'pop_id' => $this->cabang->id, 'task_type' => 'INFR REQ', 'title' => 'Tarik kabel',
            'status' => 'in_progress', 'created_by' => $this->technician->id, 'updated_by' => $this->technician->id,
        ]);
        $task->teamMembers()->create(['user_id' => $this->technician->id, 'role_in_task' => 'lead']);
        $this->fopTask = FopTask::create([
            'task_number' => 'TFOP-SALDO-0001', 'task_date' => now(), 'category' => 'INFR REQ', 'tugas' => 'Tarik kabel',
            'pop_id' => $this->cabang->id, 'issue' => 'Uji', 'status' => 'draft', 'priority' => 'Medium', 'task_id' => $task->id,
        ]);
        $category = ItemCategory::create(['code' => 'kabel_saldo_uji', 'name' => 'Kabel', 'default_unit' => 'meter']);
        $item = Item::create(['code' => 'FDR-SALDO', 'name' => 'Feeder Saldo', 'unit' => 'meter', 'item_category_id' => $category->id,
            'tracking_type' => 'roll', 'ownership_mode' => 'infrastructure_asset', 'meter_per_roll' => 100]);
        $this->roll = InventoryRoll::create([
            'item_id' => $item->id, 'roll_code' => 'ROLL-SALDO-1', 'status' => RollStatus::ISSUED,
            'current_technician_id' => $this->technician->id, 'issued_from_pop_id' => $this->cabang->id,
            'length_total' => 100, 'length_remaining' => 100, 'unit_price_snapshot' => 1500,
        ]);
        $this->odc = NetworkNode::factory()->create(['anchor_pop_id' => $this->cabang->id]);
        $this->odp = NetworkNode::factory()->create(['anchor_pop_id' => $this->cabang->id]);
    }

    /** Pasang 40 m di ODC, pindah 30 m ke ODP (koreksi), cabut 5 m: semua jenis gerakan ledger. */
    private function cableHistory(): void
    {
        $source = app(InventoryService::class)->deployRoll($this->roll, 40, $this->odc, [$this->technician], $this->fopTask, $this->technician);
        $materials = app(InfrastructureMaterialService::class);
        $materials->correct($source, app(InfrastructureLocationResolver::class)->forNode($this->odp), 30, $this->fopTask, $this->technician, 'Salah titik', 'saldo-correct-1');
        $materials->retrieve($source, 5, $this->fopTask, $this->technician, 'Rapikan', 'saldo-retrieve-1');
    }

    #[Test]
    public function rekonsiliasi_nol_selisih_setelah_pasang_koreksi_cabut_dan_mencatat_selisih_kalau_saldo_diubah_tangan(): void
    {
        $this->cableHistory();

        $this->assertSame(25.0, (float) InfrastructureBalance::query()->where('location_key', 'node:'.$this->odp->id)->value('qty'));
        $this->artisan('infrastructure:reconcile-balances')->assertSuccessful();
        $run = InfrastructureReconciliationRun::query()->latest('id')->firstOrFail();
        $this->assertSame('balance', $run->kind);
        $this->assertTrue($run->is_zero);

        // Diubah langsung (melewati service + ledger) → ketahuan, tidak diperbaiki diam-diam.
        DB::table('infrastructure_balances')->where('location_key', 'node:'.$this->odp->id)->update(['qty' => 99]);
        $this->artisan('infrastructure:reconcile-balances')->assertFailed();
        $run = InfrastructureReconciliationRun::query()->latest('id')->firstOrFail();
        $this->assertFalse($run->is_zero);
        $this->assertSame(1, $run->diff['count']);
        $this->assertSame(['ledger_qty' => 25, 'projection_qty' => 99], array_intersect_key($run->diff['rows'][0], array_flip(['ledger_qty', 'projection_qty'])));
        $this->assertEquals(99, DB::table('infrastructure_balances')->where('location_key', 'node:'.$this->odp->id)->value('qty'));
    }

    #[Test]
    public function satu_lokasi_satu_baris_saldo_dijaga_unique_key(): void
    {
        $columns = ['item_id' => $this->roll->item_id, 'lot_no' => 'X', 'network_node_id' => $this->odc->id, 'qty' => 1];
        InfrastructureBalance::create($columns);

        $this->expectException(UniqueConstraintViolationException::class);
        InfrastructureBalance::create($columns);
    }

    #[Test]
    public function migrasi_menggabung_baris_dobel_dan_mengisi_saldo_kabel_dari_ledger(): void
    {
        $this->cableHistory();
        $migration = require base_path(self::MIGRATION);
        $migration->down();

        // Keadaan sebelum B1: kabel tanpa saldo lokasi, dan dua baris qty dobel di satu lokasi.
        DB::table('infrastructure_balances')->delete();
        $qtyItem = Item::create(['code' => 'CLS-SALDO', 'name' => 'Closure', 'unit' => 'pcs', 'item_category_id' => $this->roll->item->item_category_id,
            'tracking_type' => 'quantity', 'ownership_mode' => 'infrastructure_asset']);
        foreach ([2, 3] as $qty) {
            DB::table('infrastructure_balances')->insert(['item_id' => $qtyItem->id, 'lot_no' => '', 'network_node_id' => $this->odc->id, 'qty' => $qty]);
        }

        $migration->up();

        $rows = InfrastructureBalance::query()->orderBy('id')->get()
            ->mapWithKeys(fn (InfrastructureBalance $balance): array => [$balance->item_id.'|'.$balance->lot_no.'|'.$balance->location_key => (float) $balance->qty])
            ->all();
        $this->assertEquals([
            $qtyItem->id.'||node:'.$this->odc->id => 5.0,
            // ODC: 40 dipasang lalu 40 dikoreksi keluar = 0 → tidak dibuatkan baris.
            $this->roll->item_id.'|ROLL-SALDO-1|node:'.$this->odp->id => 25.0,
        ], $rows);
    }
}
