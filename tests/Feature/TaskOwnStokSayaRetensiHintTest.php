<?php

namespace Tests\Feature;

use App\Enums\CustodyStatus;
use App\Enums\RollStatus;
use App\Models\InventoryRoll;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\TechnicianCustody;
use App\Models\User;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaskFeatureSeeder;
use Database\Seeders\WorkflowTransitionPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Info "barang di tangan kembali ke Gudang saat ganti hari" di Stok Saya
 * (/tasks-saya). Sengaja cuma teks di dalam drawer stok — tidak boleh muncul
 * sebagai badge/alert di kartu task, supaya tidak mengganggu kerja teknisi.
 * Teks hanya tampil kalau teknisi memang pegang stok.
 */
class TaskOwnStokSayaRetensiHintTest extends TestCase
{
    use RefreshDatabase;

    private const HINT = 'dikembalikan otomatis ke Gudang saat ganti hari';

    private function seedRbac(): void
    {
        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(TaskFeatureSeeder::class);
        $this->seed(WorkflowTransitionPermissionSeeder::class);

        foreach (Permission::all() as $permission) {
            if ($permission->code) {
                Gate::define($permission->code, fn ($user) => $user->hasPermission($permission->code));
            }
        }
    }

    private function teknisi(): User
    {
        $this->seedRbac();

        return User::factory()->create(['role_id' => Role::where('code', 'teknisi')->first()->id]);
    }

    #[Test]
    public function hint_tampil_saat_teknisi_pegang_roll(): void
    {
        $technician = $this->teknisi();
        $pop = Pop::create([
            'code' => 'SMN8', 'pop_code' => 'SMN8', 'registration_prefix' => 'C', 'cid_prefix' => 'D',
            'name' => 'Region Hint 8', 'type' => 'cabang', 'status' => 'active',
        ]);
        $category = ItemCategory::create([
            'code' => 'hint_roll_cat', 'name' => 'Kategori Hint Roll', 'default_unit' => 'meter',
            'equipment_class' => 'pasif', 'is_system' => false, 'is_active' => true,
        ]);
        $item = Item::create([
            'code' => 'HINT-ROLL', 'name' => 'Kabel Hint', 'unit' => 'meter',
            'item_category_id' => $category->id, 'tracking_type' => 'roll',
        ]);
        InventoryRoll::create([
            'item_id' => $item->id, 'roll_code' => 'ROLL-HINT-0001', 'length_total' => 100,
            'length_remaining' => 80, 'status' => RollStatus::ISSUED,
            'issued_from_pop_id' => $pop->id, 'current_technician_id' => $technician->id,
        ]);

        $this->actingAs($technician)->get(route('tasks.own'))
            ->assertOk()
            ->assertSee(self::HINT, false);
    }

    #[Test]
    public function hint_tampil_saat_teknisi_pegang_material_qty(): void
    {
        $technician = $this->teknisi();
        $pop = Pop::create([
            'code' => 'SMN9', 'pop_code' => 'SMN9', 'registration_prefix' => 'C', 'cid_prefix' => 'D',
            'name' => 'Region Hint 9', 'type' => 'cabang', 'status' => 'active',
        ]);
        $category = ItemCategory::create([
            'code' => 'hint_qty_cat', 'name' => 'Kategori Hint Qty', 'default_unit' => 'pcs',
            'equipment_class' => 'pasif', 'is_system' => false, 'is_active' => true,
        ]);
        $item = Item::create([
            'code' => 'HINT-QTY', 'name' => 'Sparepart Hint', 'unit' => 'pcs',
            'item_category_id' => $category->id, 'tracking_type' => 'quantity',
        ]);
        TechnicianCustody::create([
            'technician_id' => $technician->id, 'issued_from_pop_id' => $pop->id, 'item_id' => $item->id,
            'qty_remaining' => 5, 'status' => CustodyStatus::ISSUED, 'issued_at' => now(),
        ]);

        $this->actingAs($technician)->get(route('tasks.own'))
            ->assertOk()
            ->assertSee(self::HINT, false);
    }

    #[Test]
    public function hint_tidak_tampil_saat_teknisi_tidak_pegang_stok(): void
    {
        $technician = $this->teknisi();

        $this->actingAs($technician)->get(route('tasks.own'))
            ->assertOk()
            ->assertDontSee(self::HINT, false);
    }
}
