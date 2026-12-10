<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Distribution;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Kasus Siman prod 2026-12-10: CID hasil migrasi salah (Anang Kurniawan
 * `D2X6ARQ000011`, aslinya `D2X6CRQ001364`). Dibetulkan lewat
 * `app:customer-cid-fix` dari peta review manual.
 */
class CidSalahMigrasiDikoreksiLewatPetaTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabang;

    private Pop $d1;

    private Pop $d2;

    private Distribution $x6a;

    private Distribution $x6b;

    private Distribution $x6c;

    private string $mapPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cabang = Pop::factory()->create([
            'name' => 'Siman', 'pop_code' => 'D', 'cid_prefix' => 'D', 'registration_prefix' => 'RQ', 'type' => 'cabang',
        ]);
        $this->d1 = Pop::factory()->create([
            'name' => 'D1', 'pop_code' => 'D1', 'cid_prefix' => 'D', 'registration_prefix' => 'RQ', 'type' => 'mini_pop', 'parent_id' => $this->cabang->id,
        ]);
        $this->d2 = Pop::factory()->create([
            'name' => 'D2', 'pop_code' => 'D2', 'cid_prefix' => 'D', 'registration_prefix' => 'RQ', 'type' => 'mini_pop', 'parent_id' => $this->cabang->id,
        ]);
        $this->x6a = Distribution::create(['pop_id' => $this->cabang->id, 'code' => 'X6A', 'name' => 'Distribusi 6A']);
        $this->x6b = Distribution::create(['pop_id' => $this->cabang->id, 'code' => 'X6B', 'name' => 'Distribusi 6B']);
        $this->x6c = Distribution::create(['pop_id' => $this->cabang->id, 'code' => 'X6C', 'name' => 'Distribusi 6C']);

        $this->mapPath = tempnam(sys_get_temp_dir(), 'cidmap').'.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->mapPath);

        parent::tearDown();
    }

    private function pelanggan(string $nama, string $cid, string $kode, ?Pop $miniPop, ?Distribution $dist, string $status = 'active'): Customer
    {
        $customer = Customer::factory()->create([
            'pop_id' => $this->cabang->id,
            'full_name' => $nama,
            'status' => $status,
            'customer_code' => $kode,
            'mini_pop_id' => $miniPop?->id,
            'distribution_id' => $dist?->id,
        ]);
        // CID salah ditulis langsung — meniru data migrasi lama.
        Customer::query()->whereKey($customer->id)->update(['cid' => $cid]);

        return $customer->fresh();
    }

    /** @param array<string, string> $map */
    private function peta(array $map): string
    {
        file_put_contents($this->mapPath, json_encode($map));

        return $this->mapPath;
    }

    #[Test]
    public function dry_run_tidak_menulis_apa_pun(): void
    {
        $anang = $this->pelanggan('Anang Kurniawan', 'D2X6ARQ000011', 'RQ000011', $this->d2, $this->x6a);

        $this->artisan('app:customer-cid-fix', ['map' => $this->peta(['D2X6ARQ000011' => 'D2X6CRQ001364']), '--pop-name' => 'Siman'])
            ->assertSuccessful();

        $this->assertSame('D2X6ARQ000011', $anang->fresh()->cid);
        $this->assertSame('RQ000011', $anang->fresh()->customer_code);
    }

    #[Test]
    public function apply_membetulkan_req_id_distribusi_dan_cid_dengan_jejak_audit(): void
    {
        $actor = User::factory()->create();
        $anang = $this->pelanggan('Anang Kurniawan', 'D2X6ARQ000011', 'RQ000011', $this->d2, $this->x6a);

        $this->artisan('app:customer-cid-fix', [
            'map' => $this->peta(['D2X6ARQ000011' => 'D2X6CRQ001364']),
            '--pop-name' => 'Siman', '--apply' => true, '--actor-id' => $actor->id,
        ])->assertSuccessful();

        $fresh = $anang->fresh();
        $this->assertSame('D2X6CRQ001364', $fresh->cid);
        $this->assertSame('RQ001364', $fresh->customer_code);
        $this->assertSame($this->d2->id, $fresh->mini_pop_id);
        $this->assertSame($this->x6c->id, $fresh->distribution_id);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Customer::class,
            'auditable_id' => $anang->id,
            'user_id' => $actor->id,
        ]);
    }

    #[Test]
    public function rantai_dijalankan_berurutan_walau_urutan_peta_terbalik(): void
    {
        $actor = User::factory()->create();
        // Mulyono Kauman tercatat dengan CID salah; CID benarnya sedang
        // dipakai Mulyono (lain orang) yang juga salah CID.
        $kauman = $this->pelanggan('Mulyono Kauman', 'D2X1ERQ000040', 'RQ000040', $this->d2, $this->x6a);
        $mulyono = $this->pelanggan('Mulyono', 'D2X6CRQ001345', 'RQ001345', $this->d2, $this->x6c);

        $this->artisan('app:customer-cid-fix', [
            'map' => $this->peta([
                'D2X1ERQ000040' => 'D2X6CRQ001345',
                'D2X6CRQ001345' => 'D1X6BRQ000274',
            ]),
            '--pop-name' => 'Siman', '--apply' => true, '--actor-id' => $actor->id,
        ])->assertSuccessful();

        $this->assertSame('D2X6CRQ001345', $kauman->fresh()->cid);
        $this->assertSame('RQ001345', $kauman->fresh()->customer_code);
        $this->assertSame('D1X6BRQ000274', $mulyono->fresh()->cid);
        $this->assertSame('RQ000274', $mulyono->fresh()->customer_code);
        $this->assertSame($this->d1->id, $mulyono->fresh()->mini_pop_id);
    }

    #[Test]
    public function tanpa_mini_pop_dan_distribusi_untuk_cid_segmen_nol(): void
    {
        $actor = User::factory()->create();
        $suwarni = $this->pelanggan('Suwarni', 'D20RQ000034', 'RQ000034', $this->d2, null);

        $this->artisan('app:customer-cid-fix', [
            'map' => $this->peta(['D20RQ000034' => 'D00RQ000937']),
            '--pop-name' => 'Siman', '--apply' => true, '--actor-id' => $actor->id,
        ])->assertSuccessful();

        $fresh = $suwarni->fresh();
        $this->assertSame('D00RQ000937', $fresh->cid);
        $this->assertNull($fresh->mini_pop_id);
        $this->assertNull($fresh->distribution_id);
    }

    #[Test]
    public function req_id_tujuan_milik_pelanggan_di_luar_peta_ditolak_dan_tidak_ada_yang_ditulis(): void
    {
        $actor = User::factory()->create();
        $anang = $this->pelanggan('Anang Kurniawan', 'D2X6ARQ000011', 'RQ000011', $this->d2, $this->x6a);
        $bambang = $this->pelanggan('Bambang', 'D2X11ARQ000015', 'RQ000015', $this->d2, $this->x6a);
        $this->pelanggan('Orang Lain', 'D2X6CRQ001350', 'RQ001350', $this->d2, $this->x6c);

        $this->artisan('app:customer-cid-fix', [
            'map' => $this->peta([
                'D2X6ARQ000011' => 'D2X6CRQ001364',
                'D2X11ARQ000015' => 'D2X6CRQ001350',
            ]),
            '--pop-name' => 'Siman', '--apply' => true, '--actor-id' => $actor->id,
        ])->assertFailed();

        // Baris yang valid pun tidak ditulis: semua atau tidak sama sekali.
        $this->assertSame('D2X6ARQ000011', $anang->fresh()->cid);
        $this->assertSame('D2X11ARQ000015', $bambang->fresh()->cid);
    }

    #[Test]
    public function cid_salah_dicari_persis_bukan_lewat_suffix_req_id(): void
    {
        $actor = User::factory()->create();
        // REQ ID di CID salah kebetulan milik pelanggan sah lain.
        $william = $this->pelanggan('William Dwi Putra', 'D1X6ARQ000040', 'RQ000040', $this->d1, $this->x6a);

        $this->artisan('app:customer-cid-fix', [
            'map' => $this->peta(['D2X1ERQ000040' => 'D2X6CRQ001345']),
            '--pop-name' => 'Siman', '--apply' => true, '--actor-id' => $actor->id,
        ])->assertFailed();

        $this->assertSame('D1X6ARQ000040', $william->fresh()->cid);
    }

    #[Test]
    public function distribusi_di_luar_cabang_ditolak_sebelum_menulis(): void
    {
        $actor = User::factory()->create();
        $lain = Pop::factory()->create(['pop_code' => 'I', 'cid_prefix' => 'I', 'type' => 'cabang']);
        // X6C cuma ada di cabang lain — sistem akan melepasnya saat disimpan.
        $this->x6c->update(['pop_id' => $lain->id]);
        $anang = $this->pelanggan('Anang Kurniawan', 'D2X6ARQ000011', 'RQ000011', $this->d2, $this->x6a);

        $this->artisan('app:customer-cid-fix', [
            'map' => $this->peta(['D2X6ARQ000011' => 'D2X6CRQ001364']),
            '--pop-name' => 'Siman', '--apply' => true, '--actor-id' => $actor->id,
        ])->assertFailed();

        $this->assertSame('D2X6ARQ000011', $anang->fresh()->cid);
    }

    #[Test]
    public function apply_tanpa_actor_ditolak(): void
    {
        $anang = $this->pelanggan('Anang Kurniawan', 'D2X6ARQ000011', 'RQ000011', $this->d2, $this->x6a);

        $this->artisan('app:customer-cid-fix', [
            'map' => $this->peta(['D2X6ARQ000011' => 'D2X6CRQ001364']),
            '--pop-name' => 'Siman', '--apply' => true,
        ])->assertFailed();

        $this->assertSame('D2X6ARQ000011', $anang->fresh()->cid);
    }
}
