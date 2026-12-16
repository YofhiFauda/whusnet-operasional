<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Models\InventoryBalance;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Pop;
use App\Models\Role;
use App\Models\TechnicianCustody;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use App\Models\WarehousePopPic;
use App\Services\InventoryAdjustmentService;
use App\Services\InventoryIssueService;
use App\Services\StockRequestService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ADHOC-386 — role `pic_gudang_kolektor` tetap PIC gudang: semua batas &
 * hak PIC (penunjukan, issue ke diri sendiri, batas Region penunjukan) berlaku
 * persis seperti `pic_gudang`. Dulu batas itu ditulis `code === 'pic_gudang'`,
 * jadi role gabungan lolos batas Region dan ditolak ambil barang sendiri.
 */
class PicGudangKolektorAturanPicGudangTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function cabang(string $code): Pop
    {
        return Pop::create(['code' => $code, 'pop_code' => $code, 'registration_prefix' => 'C', 'cid_prefix' => 'D', 'name' => 'Region '.$code, 'type' => 'cabang', 'status' => 'active']);
    }

    private function scopedUser(string $roleCode, ?Pop $pop): User
    {
        $role = Role::where('code', $roleCode)->firstOrFail();
        $user = User::factory()->create(['status' => 'active', 'role_id' => $role->id]);
        $scope = UserRoleScope::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => $pop ? ScopeType::SELECTED_POP : ScopeType::ALL_POP,
        ]);
        if ($pop) {
            UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $pop->id]);
        }

        return $user;
    }

    private function gabunganPicOf(Pop $picPop, bool $allPop = false): User
    {
        $user = $this->scopedUser('pic_gudang_kolektor', $allPop ? null : $picPop);
        WarehousePopPic::create(['pop_id' => $picPop->id, 'user_id' => $user->id]);

        return $user;
    }

    private function kabelDenganStok(Pop $pop, string $code): Item
    {
        $item = Item::create([
            'code' => $code, 'name' => 'Kabel '.$code, 'unit' => 'meter', 'tracking_type' => 'quantity',
            'item_category_id' => ItemCategory::where('code', 'kabel_dropcore')->firstOrFail()->id,
        ]);
        InventoryBalance::create(['pop_id' => $pop->id, 'item_id' => $item->id, 'lot_no' => '', 'qty' => 100]);

        return $item;
    }

    #[Test]
    public function bisa_ditunjuk_pic_lewat_kelola_pic_gudang(): void
    {
        $pop = $this->cabang('GPA');
        $actor = $this->scopedUser('admin_gudang', $pop);
        $calon = $this->scopedUser('pic_gudang_kolektor', $pop);

        $this->actingAs($actor)
            ->post(route('warehouse.pic-gudang.store'), ['pop_id' => $pop->id, 'user_id' => $calon->id])
            ->assertSessionDoesntHaveErrors()
            ->assertSessionMissing('error');

        $this->assertTrue(WarehousePopPic::where('pop_id', $pop->id)->where('user_id', $calon->id)->exists());
    }

    #[Test]
    public function boleh_issue_ke_diri_sendiri_dari_region_penunjukan(): void
    {
        $pop = $this->cabang('GPB');
        $gabungan = $this->gabunganPicOf($pop);
        $item = $this->kabelDenganStok($pop, 'GAB-K1');

        app(InventoryIssueService::class)->issue($pop, $gabungan, [['item_id' => $item->id, 'qty' => 10]], $gabungan);

        $this->assertTrue(TechnicianCustody::where('technician_id', $gabungan->id)->where('item_id', $item->id)->exists());
    }

    #[Test]
    public function issue_barang_dari_region_lain_ditolak(): void
    {
        $popPic = $this->cabang('GPC');
        $popLain = $this->cabang('GPD');
        $gabungan = $this->gabunganPicOf($popPic);
        $teknisi = $this->scopedUser('teknisi', $popLain);
        $item = $this->kabelDenganStok($popLain, 'GAB-K2');

        $this->expectException(InvalidArgumentException::class);

        app(InventoryIssueService::class)->issue($popLain, $teknisi, [['item_id' => $item->id, 'qty' => 5]], $gabungan);
    }

    #[Test]
    public function stock_request_region_lain_ditolak(): void
    {
        $popPic = $this->cabang('GPE');
        $popLain = $this->cabang('GPF');
        $gabungan = $this->gabunganPicOf($popPic);
        $item = $this->kabelDenganStok($popLain, 'GAB-K3');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('bukan gudang yang Anda kelola sebagai PIC Gudang');

        app(StockRequestService::class)->create($popLain, [['item_id' => $item->id, 'qty' => 5]], $gabungan);
    }

    #[Test]
    public function adjustment_saldo_region_lain_ditolak(): void
    {
        $popPic = $this->cabang('GPG');
        $popLain = $this->cabang('GPH');
        $gabungan = $this->gabunganPicOf($popPic);
        $item = $this->kabelDenganStok($popLain, 'GAB-K4');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('bukan gudang yang Anda kelola sebagai PIC Gudang');

        app(InventoryAdjustmentService::class)->adjustPopBalance($popLain, $item->id, -1, 'rusak', $gabungan);
    }

    #[Test]
    public function scope_all_pop_tetap_pic_hanya_region_penunjukan(): void
    {
        $popPic = $this->cabang('GPI');
        $popLain = $this->cabang('GPJ');
        $gabungan = $this->gabunganPicOf($popPic, allPop: true);
        $teknisi = $this->scopedUser('teknisi', $popLain);
        $item = $this->kabelDenganStok($popLain, 'GAB-K5');

        $this->assertTrue($gabungan->isPicGudangOf($popPic));
        $this->assertFalse($gabungan->isPicGudangOf($popLain));

        $this->expectException(InvalidArgumentException::class);

        app(InventoryIssueService::class)->issue($popLain, $teknisi, [['item_id' => $item->id, 'qty' => 5]], $gabungan);
    }

    #[Test]
    public function muncul_di_daftar_teknisi_untuk_task_dan_issue_gudang(): void
    {
        $pop = $this->cabang('GPK');
        $gabungan = $this->gabunganPicOf($pop);

        $this->assertContains($gabungan->id, User::query()->technicians()->pluck('id')->all());
    }
}
