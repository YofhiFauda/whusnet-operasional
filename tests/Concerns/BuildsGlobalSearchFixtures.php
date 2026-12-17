<?php

namespace Tests\Concerns;

use App\Enums\ScopeType;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use App\Services\GlobalSearchService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaskFeatureSeeder;
use Database\Seeders\TicketFeatureSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Fixture Global Search (ADHOC-395). Data dokumen (tiket, task, tagihan,
 * pembayaran) disisipkan lewat DB::table: fitur ini murni BACA, yang diuji
 * adalah query pencarian + scope + izin, bukan alur pembuatan dokumen (yang
 * punya observer & service-nya sendiri dengan test masing-masing).
 */
trait BuildsGlobalSearchFixtures
{
    protected function seedRbac(): void
    {
        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(TaskFeatureSeeder::class); // `task.view.all` / `task.view.own`
        $this->seed(TicketFeatureSeeder::class); // `tickets.view`
        $this->seed(RolePermissionSeeder::class);
    }

    protected function makeRegion(string $name): Pop
    {
        return Pop::factory()->create(['name' => $name]);
    }

    /**
     * Role uji dengan izin persis + scope `selected_pop` ke satu Region
     * (atau `all_pop` kalau $pop null).
     *
     * @param  list<string>  $permissionCodes
     */
    protected function userWithPermissions(array $permissionCodes, ?Pop $pop): User
    {
        $code = 'uji_gs_'.uniqid();
        $role = Role::create(['code' => $code, 'name' => 'Role '.$code, 'is_system' => false]);
        $role->permissions()->attach(Permission::whereIn('code', $permissionCodes)->pluck('id'));
        $this->assertSame(count($permissionCodes), $role->permissions()->count(), 'Prasyarat: semua permission ada di tabel permissions.');

        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);

        if ($pop === null) {
            UserRoleScope::create(['user_id' => $user->id, 'role_id' => $role->id, 'scope_type' => ScopeType::ALL_POP]);
        } else {
            $scope = UserRoleScope::create(['user_id' => $user->id, 'role_id' => $role->id, 'scope_type' => ScopeType::SELECTED_POP]);
            UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $pop->id]);
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeCustomer(Pop $pop, array $attributes = []): Customer
    {
        return Customer::factory()->create(array_merge(['pop_id' => $pop->id], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeDevice(Customer $customer, array $attributes): void
    {
        DB::table('customer_devices')->insert(array_merge([
            'customer_id' => $customer->id,
            'device_type' => 'ont',
            'pppoe_password' => 'rahasia-pppoe',
            'wifi_password' => 'rahasia-wifi',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    protected function makeTicket(Customer $customer, string $number, User $creator): void
    {
        DB::table('tickets')->insert([
            'ticket_number' => $number,
            'type' => 'gangguan',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_name' => $customer->full_name,
            'detail_keluhan' => 'Uji global search',
            'priority' => 'normal',
            'created_by' => $creator->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function makeFopTask(Customer $customer, string $number): void
    {
        DB::table('fop_tasks')->insert([
            'task_number' => $number,
            'category' => 'MTN',
            'tugas' => $customer->cid.'_'.$customer->full_name,
            'issue' => 'Lemot',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function makeTask(Customer $customer, string $number, ?User $member = null): int
    {
        $taskId = DB::table('tasks')->insertGetId([
            'task_number' => $number,
            'pop_id' => $customer->pop_id,
            'customer_id' => $customer->id,
            'task_type' => 'MTN',
            'title' => 'Perbaikan '.$customer->full_name,
            'status' => 'terjadwal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($member) {
            DB::table('task_teams')->insert([
                'task_id' => $taskId,
                'user_id' => $member->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $taskId;
    }

    /**
     * Paket + layanan minimal hanya untuk memenuhi FK `invoices` — tidak relevan
     * bagi pencarian nomor tagihan.
     */
    protected function makeInvoice(Customer $customer, string $number): int
    {
        $packageId = DB::table('internet_packages')->insertGetId([
            'package_code' => 'GS-'.uniqid(),
            'name' => 'Paket Uji GS',
            'category' => 'Home',
            'package_group' => 'Uji',
            'bandwidth_label' => '20 Mbps',
            'monthly_price' => 150000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $serviceId = DB::table('customer_services')->insertGetId([
            'customer_id' => $customer->id,
            'internet_package_id' => $packageId,
            'package_name_snapshot' => 'Paket Uji GS',
            'monthly_price' => 150000,
            'total_monthly_bill' => 150000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('invoices')->insertGetId([
            'invoice_number' => $number,
            'invoice_type' => 'bulanan',
            'segment' => 'home',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $serviceId,
            'internet_package_id' => $packageId,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-01',
            'due_date' => '2026-12-15',
            'subtotal' => 150000,
            'total_amount' => 150000,
            'remaining_amount' => 150000,
            'invoice_status' => 'belum_dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function makePayment(Customer $customer, int $invoiceId, string $number): void
    {
        DB::table('payments')->insert([
            'payment_number' => $number,
            'invoice_id' => $invoiceId,
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'payment_date' => '2026-12-10',
            'payment_method' => 'cash',
            'amount' => 150000,
            'payment_status' => 'valid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return list<array{key: string, label: string, items: list<array{label: string, sublabel: string, url: string}>, more_url: ?string, timed_out: bool}>
     */
    protected function searchAs(User $user, string $term): array
    {
        return app(GlobalSearchService::class)->search($user, $term);
    }

    /**
     * @param  list<array{key: string, items: list<array{label: string}>}>  $groups
     * @return list<string>
     */
    protected function labelsOf(array $groups, string $key): array
    {
        foreach ($groups as $group) {
            if ($group['key'] === $key) {
                return array_column($group['items'], 'label');
            }
        }

        return [];
    }
}
