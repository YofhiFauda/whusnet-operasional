<?php

namespace Tests\Concerns;

use App\Enums\ScopeType;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Testing\TestResponse;

/**
 * Bahan baku skenario Agent Penagih (docs/plan/kolektor/rancangan-agent-penagih.md):
 * Region, user ber-role + scope, agent dengan kolektor induk, pelanggan + tagihan.
 *
 * Dipakai bersama oleh seluruh test agent supaya tiap file tak menyalin
 * fixture yang sama — salinan yang menyimpang diam-diam membuat test lulus
 * di satu file dan merah di file lain karena alasan yang bukan bug.
 */
trait BuildsAgentScenario
{
    protected InternetPackage $agentScenarioPackage;

    protected function bootAgentScenario(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->agentScenarioPackage = InternetPackage::query()->firstOrFail();
    }

    protected function makePop(string $code): Pop
    {
        return Pop::create([
            'code' => 'Region-'.$code,
            'pop_code' => $code,
            'registration_prefix' => 'C'.substr($code, -1),
            'cid_prefix' => 'D'.substr($code, -1),
            'name' => 'Region '.$code,
            'type' => 'cabang',
            'status' => 'active',
        ]);
    }

    protected function makeUser(string $roleCode, ?Pop $pop, array $attributes = []): User
    {
        $role = Role::where('code', $roleCode)->firstOrFail();
        $user = User::factory()->create(array_merge(['role_id' => $role->id, 'status' => 'active'], $attributes));

        if ($pop) {
            $scope = UserRoleScope::create([
                'user_id' => $user->id,
                'role_id' => $role->id,
                'scope_type' => ScopeType::SELECTED_POP,
            ]);
            UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $pop->id]);
            $user->pops()->attach($pop->id);
        }

        return $user;
    }

    protected function makeAgent(User $kolektor, Pop $pop): User
    {
        $agent = $this->makeUser('agent', $pop);
        $agent->forceFill(['parent_collector_id' => $kolektor->id])->save();

        return $agent->fresh();
    }

    protected function makeCustomer(Pop $pop, string $code, ?User $kolektor = null, ?User $agent = null): Customer
    {
        $customer = Customer::create([
            'customer_code' => $code,
            'full_name' => 'Pelanggan '.$code,
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'data_completeness_status' => 'siap_billing',
            'pop_id' => $pop->id,
            'internet_package_id' => $this->agentScenarioPackage->id,
            'address' => 'Jl. '.$code,
            'collector_id' => $kolektor?->id,
        ]);

        if ($agent) {
            $customer->forceFill(['collecting_agent_id' => $agent->id])->saveQuietly();
        }

        CustomerAddress::create([
            'customer_id' => $customer->id,
            'full_address' => 'Jl. '.$code,
            'village' => 'Desa Test',
            'district' => 'Kecamatan Test',
            'city' => 'Kota Test',
            'province' => 'Jawa Timur',
        ]);

        return $customer->fresh();
    }

    protected function makeInvoice(Customer $customer, float $total, string $period = '2026-06'): Invoice
    {
        $service = CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $this->agentScenarioPackage->id,
            'package_name_snapshot' => $this->agentScenarioPackage->name,
            'monthly_price' => $total,
            'discount' => 0,
            'ppn' => 0,
            'total_monthly_bill' => $total,
            'activation_date' => '2026-06-01',
            'due_date' => '2026-06-15',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        return Invoice::create([
            'invoice_number' => 'INV-'.$customer->customer_code.'-'.$period,
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $this->agentScenarioPackage->id,
            'billing_period' => $period,
            'issue_date' => $period.'-01',
            'due_date' => $period.'-15',
            'subtotal' => $total,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => $total,
            'paid_amount' => 0,
            'remaining_amount' => $total,
            'invoice_status' => 'belum_dibayar',
        ]);
    }

    /**
     * Pembayaran tunai yang ditagih `$collector`, ditanam langsung — untuk
     * test yang cuma butuh "penagih ini memegang uang", bukan jalur bayarnya.
     */
    protected function makeCollectedPayment(User $collector, Invoice $invoice, float $amount): Payment
    {
        return Payment::create([
            'payment_number' => 'PAY-'.$invoice->invoice_number.'-'.$collector->id,
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'pop_id' => $invoice->pop_id,
            'payment_date' => now()->toDateString(),
            'collected_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'amount' => $amount,
            'received_by' => $collector->id,
            'collected_by' => $collector->id,
            'payment_status' => 'valid',
        ]);
    }

    /** Penagih (agent/kolektor) mencatat satu pembayaran tunai lewat Worklist. */
    protected function payViaWorklist(User $collector, Invoice $invoice, float $amount): TestResponse
    {
        return $this->actingAs($collector)->postJson(route('collector-worklist.pay'), [
            'idempotency_key' => 'pay-'.$collector->id.'-'.$invoice->id.'-'.$amount,
            'rows' => [
                ['invoice_id' => $invoice->id, 'amount' => $amount, 'payment_method' => 'cash', 'collected_date' => now()->toDateString()],
            ],
        ]);
    }
}
