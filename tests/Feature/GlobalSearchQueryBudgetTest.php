<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsGlobalSearchFixtures;
use Tests\TestCase;

/**
 * Kontrak performa Global Search (ADHOC-395, rancangan §4). Test ini sengaja
 * menghitung query: fitur yang dipicu per ketikan harus tetap murah walau
 * datanya membesar.
 */
class GlobalSearchQueryBudgetTest extends TestCase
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

    /**
     * @return list<string>
     */
    private function queriesFor(User $user, string $term): array
    {
        $this->searchAs($user, $term); // panaskan cache izin & scope (sudah di-cache di prod)

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->searchAs($user, $term);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return $queries;
    }

    #[Test]
    public function ketikan_umum_paling_banyak_tujuh_query(): void
    {
        $region = $this->makeRegion('Region Budget');
        for ($i = 1; $i <= 8; $i++) {
            $customer = $this->makeCustomer($region, ['full_name' => "Slamet Budget {$i}"]);
            $this->makeDevice($customer, ['pppoe_username' => "slamet{$i}"]);
        }
        $user = $this->userWithPermissions(self::ALL_GROUP_PERMISSIONS, $region);

        $queries = $this->queriesFor($user, 'slamet');

        $this->assertLessThanOrEqual(7, count($queries), implode("\n", $queries));
    }

    #[Test]
    public function nomor_tiket_hanya_menyentuh_tabel_tiket(): void
    {
        $region = $this->makeRegion('Region Tiket');
        $customer = $this->makeCustomer($region, ['full_name' => 'Pelapor Tiket']);
        $this->makeTicket($customer, 'TKT-20261214-000555', User::factory()->create());
        $user = $this->userWithPermissions(self::ALL_GROUP_PERMISSIONS, $region);

        $queries = $this->queriesFor($user, 'TKT-20261214');

        $this->assertCount(1, $queries, implode("\n", $queries));
        $this->assertStringContainsString('"tickets"', $queries[0]);
    }

    #[Test]
    public function hasil_per_grup_dibatasi_lima(): void
    {
        $region = $this->makeRegion('Region Lima');
        for ($i = 1; $i <= 9; $i++) {
            $this->makeCustomer($region, ['full_name' => "Sumarni Limit {$i}"]);
        }
        $user = $this->userWithPermissions(self::ALL_GROUP_PERMISSIONS, $region);

        $this->assertCount(5, $this->labelsOf($this->searchAs($user, 'sumarni'), 'customers'));
    }

    #[Test]
    public function ketikan_kurang_dari_tiga_karakter_tanpa_query(): void
    {
        $region = $this->makeRegion('Region Pendek');
        $user = $this->userWithPermissions(self::ALL_GROUP_PERMISSIONS, $region);

        DB::enableQueryLog();
        $groups = $this->searchAs($user, 'ab');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([], $groups);
        $this->assertSame([], $queries);
    }

    #[Test]
    public function hp_diketik_08_menemukan_nomor_tersimpan_62(): void
    {
        $region = $this->makeRegion('Region HP');
        $this->makeCustomer($region, ['full_name' => 'Pemilik HP 62', 'primary_phone' => '6281234567890']);
        $this->makeCustomer($region, ['full_name' => 'Pemilik HP 08', 'primary_phone' => '081299998888']);
        $user = $this->userWithPermissions(self::ALL_GROUP_PERMISSIONS, $region);

        $this->assertSame(['Pemilik HP 62'], $this->labelsOf($this->searchAs($user, '0812-3456-7890'), 'customers'));
        $this->assertSame(['Pemilik HP 08'], $this->labelsOf($this->searchAs($user, '+62 812 9999 8888'), 'customers'));
    }

    #[Test]
    public function inti_hp_pendek_tidak_memicu_pencarian_substring_hp(): void
    {
        $region = $this->makeRegion('Region HP Pendek');
        $this->makeCustomer($region, ['full_name' => 'Nomor Panjang', 'primary_phone' => '6281234567890']);
        $user = $this->userWithPermissions(self::ALL_GROUP_PERMISSIONS, $region);

        // `0812` → inti `812` (< 6 digit) akan cocok dengan ribuan nomor.
        $queries = $this->queriesFor($user, '0812');

        $this->assertSame([], array_filter($queries, fn (string $q): bool => str_contains($q, '"primary_phone" like')));
        $this->assertSame([], $this->labelsOf($this->searchAs($user, '0812'), 'customers'));
    }

    #[Test]
    public function nama_cocok_dari_kata_tengah_dan_urutan_bebas(): void
    {
        $region = $this->makeRegion('Region Nama');
        $this->makeCustomer($region, ['full_name' => 'Masudah Yuni Fitri']);
        $user = $this->userWithPermissions(self::ALL_GROUP_PERMISSIONS, $region);

        $this->assertSame(['Masudah Yuni Fitri'], $this->labelsOf($this->searchAs($user, 'fitri yuni'), 'customers'));
        $this->assertSame(['Masudah Yuni Fitri'], $this->labelsOf($this->searchAs($user, 'udah'), 'customers'));
    }

    #[Test]
    public function permintaan_ke_31_dalam_semenit_ditahan_throttle_bukan_error(): void
    {
        $region = $this->makeRegion('Region Throttle');
        $user = $this->userWithPermissions(self::ALL_GROUP_PERMISSIONS, $region);
        $this->actingAs($user);

        for ($i = 0; $i < 30; $i++) {
            $this->get(route('global-search.index', ['q' => 'abc']))->assertOk();
        }

        $this->get(route('global-search.index', ['q' => 'abc']))->assertStatus(429);
    }
}
