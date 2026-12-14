<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Support\IsolirQueueRealtimeChannels;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regresi audit Coolify 2026-11-24: ±16% `POST /broadcasting/auth` produksi
 * berstatus 4xx. Halaman subscribe channel yang gate-nya (routes/channels.php)
 * tidak dipegang role pembukanya ⇒ 403 diam-diam + realtime mati:
 *   1. fop.{pop} digerbang `fop.dashboard` — nama ROUTE, bukan permission
 *      ⇒ semua role selain Owner ditolak. tasks.show juga selalu subscribe
 *      channel itu, termasuk untuk teknisi.
 *   2. Badge Monitoring Isolir (layout, SETIAP halaman) subscribe
 *      invoices.{pop}/customers-list.{pop} hanya berbekal izin Isolir.
 *   3. Detail Pelanggan subscribe invoices.{pop} hanya berbekal
 *      customers.detail.view.
 */
class RealtimeChannelSesuaiIzinRoleTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        // NullBroadcaster (phpunit.xml) selalu lolos — pakai reverb palsu
        // supaya callback channels.php benar-benar dievaluasi.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        Broadcast::purge('reverb');
        require base_path('routes/channels.php');

        $this->seed(DatabaseSeeder::class);

        foreach (Permission::all() as $permission) {
            if ($permission->code) {
                Gate::define($permission->code, fn ($user) => $user->hasPermission($permission->code));
            }
        }

        $this->pop = Pop::firstOrCreate(['pop_code' => 'RT'], [
            'code' => 'RT', 'name' => 'Region Realtime', 'type' => 'cabang', 'status' => 'active',
            'registration_prefix' => 'RRT', 'cid_prefix' => 'RT',
        ]);
    }

    private function userWithRole(string $roleCode): User
    {
        $role = Role::where('code', $roleCode)->firstOrFail();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $scope = $user->roleScopes()->create([
            'role_id' => $role->id,
            'scope_type' => ScopeType::SELECTED_POP->value,
        ]);
        $scope->targets()->create(['pop_id' => $this->pop->id]);

        return $user;
    }

    private function channelAuthStatus(User $user, string $channel): int
    {
        return $this->actingAs($user)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-'.$channel,
        ])->getStatusCode();
    }

    /** @return array<string, array{0: string}> */
    public static function roleSistem(): array
    {
        return collect(['owner', 'atasan', 'admin', 'noc', 'helpdesk', 'customer_service', 'fop', 'teknisi', 'pic_gudang', 'sales', 'business_development', 'pop_admin', 'admin_gudang', 'kolektor'])
            ->mapWithKeys(fn (string $code) => [$code => [$code]])
            ->all();
    }

    #[DataProvider('roleSistem')]
    public function test_channel_badge_isolir_selalu_lolos_otorisasi_untuk_tiap_role(string $roleCode): void
    {
        if (! Role::where('code', $roleCode)->exists()) {
            $this->markTestSkipped("Role {$roleCode} tidak ada di seeder.");
        }
        $user = $this->userWithRole($roleCode);
        $channels = IsolirQueueRealtimeChannels::for($user);

        if ($channels === []) {
            $this->assertFalse($user->hasPermission('customers.isolir_queue.view'), "Role {$roleCode}: punya izin Isolir tapi badge tak subscribe apa pun.");
        }

        foreach (array_keys($channels) as $prefix) {
            $this->assertSame(200, $this->channelAuthStatus($user, $prefix.'.'.$this->pop->id), "Role {$roleCode}: {$prefix}.{pop} di-subscribe badge Isolir tapi ditolak.");
        }
    }

    public function test_badge_isolir_tidak_subscribe_invoices_untuk_role_tanpa_invoices_view(): void
    {
        $role = Role::where('code', 'customer_service')->firstOrFail();
        $user = $this->userWithRole('customer_service');
        $this->assertTrue($user->hasPermission('customers.isolir_queue.view'), 'Prasyarat: CS punya izin Isolir.');
        $this->assertFalse($user->hasPermission('invoices.view'), "Prasyarat: {$role->name} tanpa invoices.view.");

        $channels = IsolirQueueRealtimeChannels::for($user);
        $this->assertArrayHasKey('isolation-cases', $channels);
        $this->assertArrayNotHasKey('invoices', $channels);

        $html = $this->actingAs($user)->get(route('customers.isolir-queue.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString("Echo.private('invoices.'", $html, 'Subscribe channel hard-code masih ada.');
        $this->assertStringContainsString('data-channels=', $html);
    }

    public function test_channel_fop_lolos_untuk_role_dengan_task_view_all_dan_ditolak_untuk_teknisi(): void
    {
        $fop = $this->userWithRole('fop');
        $this->assertTrue($fop->hasPermission('task.view.all'));
        $this->assertSame(200, $this->channelAuthStatus($fop, 'fop.'.$this->pop->id), 'FOP ditolak di channel dashboard-nya sendiri.');

        $teknisi = $this->userWithRole('teknisi');
        $this->assertSame(403, $this->channelAuthStatus($teknisi, 'fop.'.$this->pop->id), 'Payload fop.{pop} memuat task se-Region — bukan untuk task.view.own.');
    }

    public function test_detail_task_teknisi_mendengar_channel_pribadinya_bukan_channel_fop(): void
    {
        $teknisi = $this->userWithRole('teknisi');
        $fop = $this->userWithRole('fop');
        $task = Task::create([
            'task_number' => 'TASK-RT-0001',
            'pop_id' => $this->pop->id,
            'task_type' => TaskType::MAINTENANCE->value,
            'title' => 'Realtime channel',
            'status' => TaskStatus::TERJADWAL->value,
            'created_by' => $fop->id,
            'updated_by' => $fop->id,
        ]);
        $task->teamMembers()->create(['user_id' => $teknisi->id, 'role_in_task' => 'lead']);

        $teknisiHtml = $this->actingAs($teknisi)->get(route('tasks.show', $task))->assertOk()->getContent();
        $this->assertStringContainsString('const channelName = "teknisi.'.$teknisi->id.'"', $teknisiHtml);
        $this->assertSame(200, $this->channelAuthStatus($teknisi, 'teknisi.'.$teknisi->id));

        $fopHtml = $this->actingAs($fop)->get(route('tasks.show', $task))->assertOk()->getContent();
        $this->assertStringContainsString('const channelName = "fop.'.$this->pop->id.'"', $fopHtml);
    }

    public function test_detail_pelanggan_subscribe_invoices_hanya_bila_punya_invoices_view(): void
    {
        $customer = Customer::factory()->create(['pop_id' => $this->pop->id]);
        $needle = "pageEcho('invoices.".$this->pop->id."')";

        $sales = $this->userWithRole('sales');
        $this->assertTrue($sales->hasPermission('customers.detail.view'));
        $this->assertFalse($sales->hasPermission('invoices.view'));
        $this->assertStringNotContainsString($needle, $this->actingAs($sales)->get(route('customers.show', $customer))->assertOk()->getContent());

        $admin = $this->userWithRole('admin');
        $this->assertStringContainsString($needle, $this->actingAs($admin)->get(route('customers.show', $customer))->assertOk()->getContent());
        $this->assertSame(200, $this->channelAuthStatus($admin, 'invoices.'.$this->pop->id));
    }
}
