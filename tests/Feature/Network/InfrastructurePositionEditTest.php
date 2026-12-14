<?php

namespace Tests\Feature\Network;

use App\Models\AuditLog;
use App\Models\NetworkNode;
use App\Models\NetworkNodeType;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use App\Services\EffectiveAccessService;
use App\Services\InfrastructurePositionService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\NetworkNodeTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Edit satu form Slot / PON dari halaman Detail: nomor + kapasitas + Red Zone.
 * Nomor berubah => kode & nama turunan (termasuk subtree) ikut berubah.
 */
class InfrastructurePositionEditTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabang;

    private NetworkNode $device;

    private NetworkNode $slot;

    private NetworkNode $pon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([FeatureSeeder::class, ActionSeeder::class, RoleSeeder::class,
            PermissionSeeder::class, NetworkNodeTypeSeeder::class, RolePermissionSeeder::class]);
        $this->cabang = Pop::factory()->create(['type' => 'cabang']);
        $this->device = NetworkNode::create(['node_type_id' => NetworkNodeType::where('code', 'olt_chassis')->value('id'),
            'anchor_pop_id' => $this->cabang->id, 'code' => 'OLT-X', 'name' => 'OLT-X', 'status' => 'active', 'capacity' => 8]);
        $positions = app(InfrastructurePositionService::class);
        $this->slot = $positions->createSlot($this->device, 1, ['capacity' => 8]);
        $this->pon = $positions->createPort($this->slot, 1, ['capacity' => 64, 'red_zone_threshold' => 80]);
    }

    private function actor(string $role = 'fop'): User
    {
        $user = User::factory()->create(['role_id' => Role::where('code', $role)->firstOrFail()->id]);
        $scope = UserRoleScope::create(['user_id' => $user->id, 'role_id' => $user->role_id, 'scope_type' => 'selected_pop']);
        UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $this->cabang->id]);
        app(EffectiveAccessService::class)->clearCache($user);

        return $user;
    }

    #[Test]
    public function ubah_nomor_slot_menurunkan_ulang_kode_slot_dan_pon_di_dalamnya(): void
    {
        $this->actingAs($this->actor())
            ->patch(route('network.infrastructure-positions.update', $this->slot), ['number' => 3, 'capacity' => 16])
            ->assertRedirect(route('network.infrastructure-slots.show', $this->slot))
            ->assertSessionHasNoErrors();

        $slot = $this->slot->fresh();
        $this->assertSame(3, $slot->number);
        $this->assertSame('OLT-X-S3', $slot->code);
        $this->assertSame('Slot 3', $slot->name);
        $this->assertSame(16, $slot->capacity);
        $this->assertSame('OLT-X-S3-P1', $this->pon->fresh()->code);
        $this->assertDatabaseHas('audit_logs', ['action' => 'number_change', 'auditable_id' => $this->slot->id]);
    }

    #[Test]
    public function ubah_nomor_kapasitas_dan_red_zone_pon_sekaligus(): void
    {
        $this->actingAs($this->actor())
            ->patch(route('network.infrastructure-positions.update', $this->pon), ['number' => 5, 'capacity' => 128, 'red_zone_threshold' => 90])
            ->assertRedirect(route('network.infrastructure-ports.show', $this->pon))
            ->assertSessionHasNoErrors();

        $pon = $this->pon->fresh();
        $this->assertSame(5, $pon->number);
        $this->assertSame('OLT-X-S1-P5', $pon->code);
        $this->assertSame('PON 5', $pon->name);
        $this->assertSame(128, $pon->capacity);
        $this->assertSame(90, $pon->red_zone_threshold);
    }

    #[Test]
    public function nomor_bentrok_ditolak_dan_tidak_ada_yang_berubah(): void
    {
        $other = app(InfrastructurePositionService::class)->createSlot($this->device, 2, ['capacity' => 8]);

        $this->actingAs($this->actor())
            ->patch(route('network.infrastructure-positions.update', $this->slot), ['number' => 2, 'capacity' => 16])
            ->assertSessionHasErrors('number');

        $this->assertSame(1, $this->slot->fresh()->number);
        $this->assertSame(8, $this->slot->fresh()->capacity, 'Gagal validasi nomor tidak boleh menyimpan kapasitas.');
        $this->assertSame('OLT-X-S2', $other->fresh()->code);
    }

    #[Test]
    public function nomor_melebihi_kapasitas_perangkat_ditolak(): void
    {
        $this->actingAs($this->actor())
            ->patch(route('network.infrastructure-positions.update', $this->slot), ['number' => 9, 'capacity' => 8])
            ->assertSessionHasErrors('number');

        $this->assertSame(1, $this->slot->fresh()->number);
    }

    #[Test]
    public function kapasitas_di_bawah_nomor_port_tertinggi_ditolak(): void
    {
        $positions = app(InfrastructurePositionService::class);
        $positions->createPort($this->slot, 6);

        $this->actingAs($this->actor())
            ->patch(route('network.infrastructure-positions.update', $this->slot), ['number' => 1, 'capacity' => 4])
            ->assertSessionHasErrors('capacity');

        $this->assertSame(8, $this->slot->fresh()->capacity);
    }

    #[Test]
    public function aktor_cabang_lain_dan_tanpa_izin_ditolak(): void
    {
        $otherPop = Pop::factory()->create(['type' => 'cabang']);
        $outsider = User::factory()->create(['role_id' => Role::where('code', 'fop')->firstOrFail()->id]);
        $scope = UserRoleScope::create(['user_id' => $outsider->id, 'role_id' => $outsider->role_id, 'scope_type' => 'selected_pop']);
        UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $otherPop->id]);
        app(EffectiveAccessService::class)->clearCache($outsider);

        $payload = ['number' => 2, 'capacity' => 8];
        $this->actingAs($outsider)->patch(route('network.infrastructure-positions.update', $this->slot), $payload)->assertForbidden();
        $this->actingAs($this->actor('atasan'))->patch(route('network.infrastructure-positions.update', $this->slot), $payload)->assertForbidden();

        $this->assertSame(1, $this->slot->fresh()->number);
        $this->assertSame(0, AuditLog::where('action', 'number_change')->count());
    }

    #[Test]
    public function node_perangkat_bukan_posisi_dan_menghasilkan_404(): void
    {
        $this->actingAs($this->actor())
            ->patch(route('network.infrastructure-positions.update', $this->device), ['number' => 2])
            ->assertNotFound();
    }

    #[Test]
    public function hapus_slot_berisi_pon_ditolak_dan_slot_tetap_aktif(): void
    {
        $this->loginAsAdmin();
        $this
            ->delete(route('network.nodes.destroy', $this->slot))
            ->assertRedirect(route('network.nodes.index', ['node' => $this->slot->id]))
            ->assertSessionHas('error');

        $this->assertNotNull(NetworkNode::find($this->slot->id));
        $this->assertSame('active', $this->slot->fresh()->status);
        $this->assertNotNull(NetworkNode::find($this->pon->id));
    }

    #[Test]
    public function hapus_pon_kosong_berhasil_dan_kembali_ke_slot_induknya(): void
    {
        $this->loginAsAdmin();
        $this
            ->delete(route('network.nodes.destroy', $this->pon))
            ->assertRedirect(route('network.nodes.index', ['node' => $this->slot->id]))
            ->assertSessionHas('success');

        $this->assertNull(NetworkNode::find($this->pon->id));

        // Slot sekarang kosong → bisa dihapus, kembali ke perangkat.
        $this
            ->delete(route('network.nodes.destroy', $this->slot))
            ->assertRedirect(route('network.nodes.index', ['node' => $this->device->id]));
        $this->assertNull(NetworkNode::find($this->slot->id));
    }

    #[Test]
    public function panel_slot_dan_pon_menampilkan_edit_detail_hapus_dan_form_nomor(): void
    {
        $actor = $this->loginAsAdmin();

        foreach ([$this->slot, $this->pon] as $position) {
            $this->actingAs($actor)->get(route('network.nodes.panel', $position))
                ->assertOk()
                // Header sama dengan inspector OLT: breadcrumb, identitas, aksi.
                ->assertSee('data-position-path', false)
                ->assertSee('data-edit-node', false)
                ->assertSee('Manajemen Node — '.($position->isSlot() ? 'Slot' : 'PON'))
                ->assertSee($position->code)
                ->assertSee(route('network.nodes.destroy', $position), false)
                ->assertSee(route('network.infrastructure-positions.update', $position), false)
                ->assertSee('name="number"', false);
        }
    }

    #[Test]
    public function node_kosong_yang_pernah_dibuka_tetap_terhapus_bukan_dinonaktifkan(): void
    {
        // Gejala: "Node memiliki relasi dan telah dinonaktifkan" untuk OLT kosong.
        // Membuka halaman Detail menulis penanda "sudah dilihat"
        // (network_node_action_views) yang dulu dihitung sebagai relasi.
        $empty = NetworkNode::create(['node_type_id' => NetworkNodeType::where('code', 'olt_chassis')->value('id'),
            'anchor_pop_id' => $this->cabang->id, 'code' => 'OLT-KOSONG', 'name' => 'Kosong', 'status' => 'active']);

        $this->loginAsAdmin();
        $this->get(route('network.nodes.show', $empty))->assertOk();
        $this->assertDatabaseHas('network_node_action_views', ['network_node_id' => $empty->id]);

        $this->delete(route('network.nodes.destroy', $empty))
            ->assertSessionHas('success', 'Node kosong berhasil dihapus.');

        $this->assertNull(NetworkNode::find($empty->id));
        $this->assertDatabaseMissing('network_node_action_views', ['network_node_id' => $empty->id]);
    }

    #[Test]
    public function node_dengan_relasi_nyata_tetap_hanya_dinonaktifkan(): void
    {
        // OLT yang punya Slot dihalangi di controller; relasi nyata lain
        // (mis. dirujuk Region sebagai uplink) tetap jatuh ke nonaktif.
        $node = NetworkNode::create(['node_type_id' => NetworkNodeType::where('code', 'olt_chassis')->value('id'),
            'anchor_pop_id' => $this->cabang->id, 'code' => 'OLT-UPLINK', 'name' => 'Uplink', 'status' => 'active']);
        $this->cabang->forceFill(['uplink_node_id' => $node->id])->save();

        $this->loginAsAdmin();
        $this->get(route('network.nodes.show', $node))->assertOk();
        $this->delete(route('network.nodes.destroy', $node))
            ->assertSessionHas('success', 'Node memiliki relasi dan telah dinonaktifkan.');

        $this->assertSame('inactive', $node->fresh()->status);
    }

    #[Test]
    public function konfirmasi_hapus_node_memakai_modal_aplikasi_bukan_confirm_bawaan_browser(): void
    {
        $files = array_merge(
            glob(resource_path('views/network/nodes/*.blade.php')) ?: [],
            glob(resource_path('views/network/positions/*.blade.php')) ?: [],
        );
        foreach ($files as $file) {
            $this->assertStringNotContainsString('return confirm(', (string) file_get_contents($file), $file);
        }

        $this->loginAsAdmin();
        $this->get(route('network.nodes.show', $this->device))->assertOk()
            ->assertSee('window.confirmDelete(', false)
            ->assertDontSee('return confirm(', false);
        $this->get(route('network.nodes.panel', $this->slot))->assertOk()
            ->assertSee('window.confirmDelete(', false);
    }

    #[Test]
    public function form_edit_posisi_menyimpan_kode_manual_dan_mempertahankannya_saat_nomor_diganti(): void
    {
        $actor = $this->actor();
        $url = route('network.infrastructure-positions.update', $this->pon);

        $this->actingAs($actor)->patch($url, ['number' => 1, 'code' => 'pon-utara', 'capacity' => 64, 'red_zone_threshold' => 80])
            ->assertSessionHasNoErrors();
        $this->assertSame('PON-UTARA', $this->pon->fresh()->code);

        // Form mengirim balik kode yang sama saat user hanya mengganti nomor.
        $this->actingAs($actor)->patch($url, ['number' => 7, 'code' => 'PON-UTARA', 'capacity' => 64, 'red_zone_threshold' => 80])
            ->assertSessionHasNoErrors();
        $this->assertSame(7, $this->pon->fresh()->number);
        $this->assertSame('PON-UTARA', $this->pon->fresh()->code);

        // Kode otomatis yang dikirim balik tanpa diubah tetap ikut nomor baru.
        $this->actingAs($actor)->patch(route('network.infrastructure-positions.update', $this->slot), ['number' => 3, 'code' => 'OLT-X-S1', 'capacity' => 8])
            ->assertSessionHasNoErrors();
        $this->assertSame('OLT-X-S3', $this->slot->fresh()->code);
    }

    /**
     * Gejala user: simpan berhasil tapi "tidak ada yang berubah", karena label
     * Slot/PON selalu "PON {n}" walau nama atau Kode Titik sudah diganti.
     */
    #[Test]
    public function nama_dan_kode_titik_baru_terlihat_di_pohon_dan_panel(): void
    {
        $actor = $this->actor();
        $this->assertSame('PON 1', $this->pon->displayName());

        $this->actingAs($actor)->patch(route('network.nodes.update', $this->pon), ['name' => 'Jalur Utara', 'code' => 'PON-UTARA'])
            ->assertSessionHasNoErrors();

        $this->actingAs($actor)->getJson(route('network.nodes.children', $this->slot))->assertOk()
            ->assertJsonFragment(['label' => 'Jalur Utara · PON-UTARA']);
        $this->actingAs($actor)->get(route('network.nodes.panel', $this->pon))->assertOk()
            ->assertSee('Jalur Utara · PON-UTARA');
    }

    #[Test]
    public function edit_detail_nama_dan_status_slot_pon_tersimpan(): void
    {
        $this->actingAs($this->actor())
            ->patch(route('network.nodes.update', $this->pon), ['name' => 'PON uplink A', 'status' => 'inactive'])
            ->assertRedirect(route('network.nodes.show', $this->pon))
            ->assertSessionHasNoErrors();

        $pon = $this->pon->fresh();
        $this->assertSame('PON uplink A', $pon->name);
        $this->assertSame('inactive', $pon->status);
        $this->assertSame('OLT-X-S1-P1', $pon->code);
    }

    #[Test]
    public function halaman_detail_menampilkan_form_edit_untuk_yang_berizin(): void
    {
        $actor = $this->actor();

        $this->actingAs($actor)->get(route('network.infrastructure-slots.show', $this->slot))
            ->assertOk()->assertSee(route('network.infrastructure-positions.update', $this->slot), false);
        $this->actingAs($actor)->get(route('network.infrastructure-ports.show', $this->pon))
            ->assertOk()->assertSee(route('network.infrastructure-positions.update', $this->pon), false)
            ->assertSee('name="red_zone_threshold"', false);
    }
}
