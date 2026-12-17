<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsGlobalSearchFixtures;
use Tests\TestCase;

/**
 * Global Search lintas modul = jalan pintas kebocoran data kalau satu grup saja
 * lupa Region scope (ADHOC-395, rancangan §4 no. 11).
 */
class GlobalSearchRegionScopeTest extends TestCase
{
    use BuildsGlobalSearchFixtures, RefreshDatabase;

    private const ALL_GROUP_PERMISSIONS = [
        'customers.view', 'customers.detail.view', 'customers.detail.devices.view',
        'invoices.view', 'payments.view', 'tickets.view', 'fop_tasks.view', 'task.view.all',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
    }

    #[Test]
    public function user_region_a_tidak_melihat_data_region_b_di_grup_mana_pun(): void
    {
        $regionA = $this->makeRegion('Region A');
        $regionB = $this->makeRegion('Region B');
        $creator = User::factory()->create();

        $milikA = $this->makeCustomer($regionA, ['full_name' => 'Sutrisno Ambarawa', 'cid' => 'C1AAA000001']);
        $milikB = $this->makeCustomer($regionB, ['full_name' => 'Sutrisno Bojonegoro', 'cid' => 'C1BBB000001']);

        foreach ([[$milikA, 'A'], [$milikB, 'B']] as [$customer, $suffix]) {
            $this->makeDevice($customer, ['serial_number' => "ZTEG0000{$suffix}1", 'pppoe_username' => "sutrisno{$suffix}"]);
            $this->makeTicket($customer, "TKT-20261214-00000{$suffix}", $creator);
            $this->makeFopTask($customer, "TFOP-20261214-00000{$suffix}");
            $this->makeTask($customer, "TASK-20261214-00000{$suffix}");
            $invoiceId = $this->makeInvoice($customer, "TAG-20261201-00000{$suffix}");
            $this->makePayment($customer, $invoiceId, "PAY-TAG-20261201-00000{$suffix}");
        }

        $user = $this->userWithPermissions(self::ALL_GROUP_PERMISSIONS, $regionA);

        $this->assertSame(['Sutrisno Ambarawa'], $this->labelsOf($this->searchAs($user, 'sutrisno'), 'customers'));
        $this->assertSame(['Sutrisno Ambarawa'], $this->labelsOf($this->searchAs($user, 'ZTEG0000'), 'devices'));
        $this->assertSame(['TKT-20261214-00000A'], $this->labelsOf($this->searchAs($user, 'TKT-2026'), 'tickets'));
        $this->assertSame(['TFOP-20261214-00000A'], $this->labelsOf($this->searchAs($user, 'TFOP-2026'), 'fop_tasks'));
        $this->assertSame(['TASK-20261214-00000A'], $this->labelsOf($this->searchAs($user, 'TASK-2026'), 'tasks'));
        $this->assertSame(['TAG-20261201-00000A'], $this->labelsOf($this->searchAs($user, 'TAG-2026'), 'invoices'));
        $this->assertSame(['PAY-TAG-20261201-00000A'], $this->labelsOf($this->searchAs($user, 'PAY-TAG'), 'payments'));
    }

    #[Test]
    public function user_tanpa_baris_scope_tidak_mendapat_apa_pun(): void
    {
        // Array kosong dari getAllowedPopIds() BUKAN akses penuh (CLAUDE.md § Region Scope).
        $region = $this->makeRegion('Region Tanpa Scope');
        $this->makeCustomer($region, ['full_name' => 'Pelanggan Rahasia']);

        $role = Role::where('code', 'admin')->firstOrFail();
        $tanpaScope = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);

        $this->assertSame([], $this->searchAs($tanpaScope, 'rahasia'));
    }

    #[Test]
    public function endpoint_merender_url_detail_dari_server(): void
    {
        $region = $this->makeRegion('Region Endpoint');
        $customer = $this->makeCustomer($region, ['full_name' => 'Wagiman Endpoint']);
        $user = $this->userWithPermissions(self::ALL_GROUP_PERMISSIONS, $region);

        $this->actingAs($user)
            ->get(route('global-search.index', ['q' => 'wagiman']))
            ->assertOk()
            ->assertSee('Wagiman Endpoint')
            ->assertSee(route('customers.show', $customer), false)
            ->assertSee(route('customers.index', ['search' => 'wagiman']), false);
    }
}
