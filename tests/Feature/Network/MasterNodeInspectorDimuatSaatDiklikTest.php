<?php

namespace Tests\Feature\Network;

use App\Models\Customer;
use App\Models\NetworkNode;
use App\Models\NetworkNodePort;
use App\Models\NetworkNodeType;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use App\Services\EffectiveAccessService;
use App\Services\NetworkPortAssignmentService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\NetworkNodeTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * P4 analisa penyederhanaan infrastruktur skala 10k: index Master Node dulu
 * merender blok inspector (grid port + penghuni + aset) untuk SEMUA perangkat
 * sekaligus, jadi memuat seluruh port & pelanggan scope walau user cuma
 * melihat satu node. Sekarang inspector dirender server hanya untuk node
 * terpilih; perangkat lain diambil saat diklik lewat `network.nodes.inspector`.
 */
class MasterNodeInspectorDimuatSaatDiklikTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabang;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([FeatureSeeder::class, ActionSeeder::class, RoleSeeder::class,
            PermissionSeeder::class, NetworkNodeTypeSeeder::class, RolePermissionSeeder::class]);
        $this->owner = User::factory()->create(['role_id' => Role::where('code', 'owner')->firstOrFail()->id]);
        $this->cabang = Pop::factory()->create(['type' => 'cabang', 'name' => 'Cabang Lazy']);
    }

    private function switchWithCustomers(Pop $pop, string $code, int $customers): NetworkNode
    {
        $node = NetworkNode::create(['node_type_id' => NetworkNodeType::where('code', 'odp')->value('id'),
            'anchor_pop_id' => $pop->id, 'parent_id' => null, 'code' => $code, 'name' => "Nama {$code}", 'status' => 'active']);
        for ($number = 1; $number <= $customers; $number++) {
            $port = NetworkNodePort::create(['network_node_id' => $node->id, 'number' => $number, 'is_used' => false]);
            $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => "Pelanggan {$code}-{$number}"]);
            app(NetworkPortAssignmentService::class)->assignCustomer($port, $customer, $this->owner);
        }

        return $node;
    }

    #[Test]
    public function index_hanya_merender_inspector_node_terpilih(): void
    {
        $first = $this->switchWithCustomers($this->cabang, 'ODP-LAZY-A', 2);
        $second = $this->switchWithCustomers($this->cabang, 'ODP-LAZY-B', 2);

        $response = $this->actingAs($this->owner)->get(route('network.nodes.index', ['node' => $first->id]))->assertOk();
        $html = $response->getContent();

        $this->assertSame([$first->id], $response->viewData('inspectorNodes')->pluck('id')->all());
        $this->assertStringContainsString('Pelanggan ODP-LAZY-A-1', $html);
        $this->assertStringNotContainsString('Pelanggan ODP-LAZY-B-1', $html);
        $this->assertStringNotContainsString('id="inspector-node-'.$second->id.'"', $html);
        // Node lain tetap ada di pohon, dengan URL inspector dirender server.
        $this->assertSame(route('network.nodes.inspector', $second), $response->viewData('inspectorUrls')[$second->id]);
        $this->assertStringContainsString('ODP-LAZY-B', $html);
    }

    #[Test]
    public function inspector_perangkat_dimuat_lewat_endpoint_dan_query_tidak_ikut_jumlah_port(): void
    {
        $this->switchWithCustomers($this->cabang, 'ODP-LAZY-PILIH', 1);
        $other = $this->switchWithCustomers($this->cabang, 'ODP-LAZY-LAIN', 2);

        $this->actingAs($this->owner)->get(route('network.nodes.inspector', $other))
            ->assertOk()
            ->assertSee('id="inspector-node-'.$other->id.'"', false)
            ->assertSee('Pelanggan ODP-LAZY-LAIN-2')
            ->assertSee(route('network.nodes.move', $other), false);

        $countIndexQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->owner)->get(route('network.nodes.index', ['node' => NetworkNode::where('code', 'ODP-LAZY-PILIH')->value('id')]))->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        $baseline = $countIndexQueries();
        // Port + pelanggan di node yang TIDAK dibuka tidak boleh menambah query index.
        $this->switchWithCustomers($this->cabang, 'ODP-LAZY-BESAR', 12);
        $this->assertLessThanOrEqual($baseline + 2, $countIndexQueries());
    }

    #[Test]
    public function inspector_node_di_luar_scope_atau_posisi_404(): void
    {
        $cabangLain = Pop::factory()->create(['type' => 'cabang', 'name' => 'Cabang Lain Lazy']);
        $mine = $this->switchWithCustomers($this->cabang, 'ODP-LAZY-MILIK', 1);
        $foreign = $this->switchWithCustomers($cabangLain, 'ODP-LAZY-ASING', 1);

        $user = User::factory()->create(['role_id' => Role::where('code', 'fop')->firstOrFail()->id]);
        $scope = UserRoleScope::create(['user_id' => $user->id, 'role_id' => $user->role_id, 'scope_type' => 'selected_pop']);
        UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $this->cabang->id]);
        app(EffectiveAccessService::class)->clearCache($user);

        $this->actingAs($user)->get(route('network.nodes.inspector', $mine))->assertOk()->assertSee('Pelanggan ODP-LAZY-MILIK-1');
        $this->actingAs($user)->get(route('network.nodes.inspector', $foreign))->assertNotFound();
    }
}
