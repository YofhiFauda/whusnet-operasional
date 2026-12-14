<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerAcquisition;
use App\Models\Role;
use App\Models\User;
use App\Services\CsReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\SimpleExcel\SimpleExcelReader;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Satu Master Agent (rancangan-satu-master-agent.md §5.3): referral pelanggan
 * dipilih dari AKUN agent penagih, bukan lagi master `agents` milik Busdev.
 * Sebelumnya satu orang diinput dua kali (Busdev + admin) dan harus ditautkan
 * manual; dropdown yang membaca master lama tetap menampilkan orang yang
 * belum punya akun dan nama yang sudah basi.
 */
class ReferralAgentMemilihAkunAgentPenagihTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
    }

    private function busdev(): User
    {
        return User::factory()->create([
            'status' => 'active',
            'role_id' => Role::where('code', 'business_development')->value('id'),
        ]);
    }

    #[Test]
    public function dropdown_daftar_berisi_akun_agent_aktif(): void
    {
        $pop = $this->makePop('RAP1');
        $kolektor = $this->makeUser('kolektor', $pop, ['name' => 'Kolektor Induk Rap']);
        $aktif = $this->makeAgent($kolektor, $pop);
        $aktif->forceFill(['name' => 'Agent Aktif Rap'])->save();
        $nonaktif = $this->makeAgent($kolektor, $pop);
        $nonaktif->forceFill(['name' => 'Agent Nonaktif Rap', 'status' => 'inactive'])->save();

        $this->actingAs($this->busdev())
            ->get(route('customers.create'))
            ->assertOk()
            ->assertSee('name="referral_agent_user_id"', false)
            ->assertSee('Agent Aktif Rap — Kolektor: Kolektor Induk Rap')
            ->assertDontSee('Agent Nonaktif Rap');
    }

    /**
     * Fokus review 1+2: agent referral pelanggan lama sudah nonaktif atau
     * rolenya diganti. Edit tak boleh mengosongkan referral diam-diam, dan
     * simpan tanpa menyentuh field tak boleh gagal validasi.
     */
    #[Test]
    public function edit_mempertahankan_referral_agent_nonaktif(): void
    {
        $pop = $this->makePop('RAP2');
        $kolektor = $this->makeUser('kolektor', $pop);
        $lama = $this->makeAgent($kolektor, $pop);
        $lama->forceFill([
            'name' => 'Agent Lama Rap',
            'status' => 'inactive',
            'role_id' => Role::where('code', 'teknisi')->value('id'),
        ])->save();

        $customer = $this->makeCustomer($pop, 'RAP2-01');
        $customer->forceFill(['referral_agent_user_id' => $lama->id])->saveQuietly();

        $this->loginAsAdmin();

        $this->get(route('customers.edit', $customer))
            ->assertOk()
            ->assertSee('Agent Lama Rap');

        $this->put(route('customers.update', $customer), [
            'full_name' => $customer->full_name,
            'primary_phone' => $customer->primary_phone,
            'registration_date' => '2026-06-01',
            'pop_id' => $customer->pop_id,
            'status' => $customer->status,
            'referral_agent_user_id' => $lama->id,
        ])->assertSessionDoesntHaveErrors('referral_agent_user_id');

        $this->assertSame($lama->id, Customer::find($customer->id)->referral_agent_user_id);
    }

    #[Test]
    public function detail_menampilkan_nama_akun_agent(): void
    {
        $pop = $this->makePop('RAP4');
        $agent = $this->makeAgent($this->makeUser('kolektor', $pop), $pop);
        $agent->forceFill(['name' => 'Agent Detail Rap'])->save();
        $customer = $this->makeCustomer($pop, 'RAP4-01');
        $customer->forceFill(['referral_agent_user_id' => $agent->id])->saveQuietly();

        $this->loginAsAdmin();

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Agent Detail Rap');
    }

    /**
     * Riwayat Perubahan dulu menampilkan kolom baru mentah
     * ("Referral Agent User Id") dengan nilai angka ID — CS tak tahu agent mana.
     */
    #[Test]
    public function riwayat_perubahan_menampilkan_label_dan_nama_agent_referral(): void
    {
        $pop = $this->makePop('RAP7');
        $kolektor = $this->makeUser('kolektor', $pop);
        $lama = $this->makeAgent($kolektor, $pop);
        $lama->forceFill(['name' => 'Agent Riwayat Lama'])->save();
        $baru = $this->makeAgent($kolektor, $pop);
        $baru->forceFill(['name' => 'Agent Riwayat Baru'])->save();
        $customer = $this->makeCustomer($pop, 'RAP7-01');
        $customer->forceFill(['referral_agent_user_id' => $lama->id])->saveQuietly();

        $this->loginAsAdmin();
        $customer->fresh()->update(['referral_agent_user_id' => $baru->id]);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Agent (Referral)')
            ->assertSee('Agent Riwayat Lama')
            ->assertSee('Agent Riwayat Baru')
            ->assertDontSee('Referral Agent User Id');
    }

    /** Sama untuk ID Sales: dulu "Sales User Id" + angka ID mentah. */
    #[Test]
    public function riwayat_perubahan_menampilkan_label_dan_nama_sales(): void
    {
        $pop = $this->makePop('RAP8');
        $salesLama = $this->makeUser('sales', $pop, ['name' => 'Sales Riwayat Lama']);
        $salesBaru = $this->makeUser('sales', $pop, ['name' => 'Sales Riwayat Baru']);
        $customer = $this->makeCustomer($pop, 'RAP8-01');
        $customer->forceFill(['sales_user_id' => $salesLama->id])->saveQuietly();

        $this->loginAsAdmin();
        $customer->fresh()->update(['sales_user_id' => $salesBaru->id]);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('ID Sales')
            ->assertSee('Sales Riwayat Lama')
            ->assertSee('Sales Riwayat Baru')
            ->assertDontSee('Sales User Id');
    }

    #[Test]
    public function laporan_cs_sumber_dari_akun_agent(): void
    {
        $pop = $this->makePop('RAP5');
        $agent = $this->makeAgent($this->makeUser('kolektor', $pop), $pop);
        $agent->forceFill(['name' => 'Agent Sumber Rap'])->save();
        $customer = $this->makeCustomer($pop, 'RAP5-01');
        $customer->forceFill(['referral_agent_user_id' => $agent->id])->saveQuietly();
        CustomerAcquisition::updateOrCreate(
            ['customer_id' => $customer->id],
            ['periode' => '2026-11', 'verified_at' => '2026-11-10 10:00:00'],
        );

        $bySource = app(CsReportService::class)
            ->monthly($this->loginAsAdmin(), '2026-11', null)['psb']['by_source'];

        $this->assertSame(1, $bySource->get('Agent Sumber Rap'));
    }

    /**
     * Akun agent tak punya kode seperti master lama, jadi kolom ekspor
     * "ID Sales/ID Agent" memakai nama akunnya.
     */
    #[Test]
    public function ekspor_laporan_pelanggan_memuat_nama_akun_agent(): void
    {
        $pop = $this->makePop('RAP6');
        $agent = $this->makeAgent($this->makeUser('kolektor', $pop), $pop);
        $agent->forceFill(['name' => 'Agent Ekspor Rap'])->save();
        $customer = $this->makeCustomer($pop, 'RAP6-01');
        $customer->forceFill(['referral_agent_user_id' => $agent->id])->saveQuietly();

        $this->loginAsAdmin();
        $response = $this->get(route('reports.customers.export-xlsx', ['pop_id' => $pop->id]))->assertOk();

        $rows = SimpleExcelReader::create($response->baseResponse->getFile()->getPathname(), 'xlsx')->getRows()->toArray();
        $row = collect($rows)->firstWhere('Nama Lengkap', 'Pelanggan RAP6-01');

        $this->assertSame('Agent Ekspor Rap', $row['ID Sales/ID Agent']);
    }

    #[Test]
    public function edit_menolak_referral_ke_user_bukan_agent(): void
    {
        $pop = $this->makePop('RAP3');
        $kolektor = $this->makeUser('kolektor', $pop);
        $customer = $this->makeCustomer($pop, 'RAP3-01');

        $this->loginAsAdmin();

        $this->put(route('customers.update', $customer), [
            'full_name' => $customer->full_name,
            'primary_phone' => $customer->primary_phone,
            'registration_date' => '2026-06-01',
            'pop_id' => $customer->pop_id,
            'status' => $customer->status,
            'referral_agent_user_id' => $kolektor->id,
        ])->assertSessionHasErrors('referral_agent_user_id');

        $this->assertNull(Customer::find($customer->id)->referral_agent_user_id);
    }
}
