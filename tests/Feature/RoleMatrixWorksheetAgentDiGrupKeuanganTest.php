<?php

namespace Tests\Feature;

use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * `agent_worksheet` lupa didaftarkan di Role Matrix sehingga jatuh ke "Modul
 * Tambahan Lainnya" tanpa penjelasan, terpisah dari izin kolektor.
 */
class RoleMatrixWorksheetAgentDiGrupKeuanganTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function worksheet_agent_tampil_di_tab_tagihan_dan_keuangan_dengan_penjelasan(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->loginAsAdmin();

        $role = Role::where('code', 'kolektor')->firstOrFail();
        $html = $this->get(route('roles.matrix', $role))->assertOk()->getContent();

        $start = strpos($html, 'data-category-key="group_billing"');
        $this->assertNotFalse($start);
        $next = strpos($html, 'data-category-key="', $start + 1);
        $blok = $next === false ? substr($html, $start) : substr($html, $start, $next - $start);

        $this->assertStringContainsString('Worksheet Agent Penagih', $blok);
        $this->assertStringContainsString('Bagi pelanggan ke agent', $blok);
        $this->assertStringContainsString('Hitung uang fisik setoran agent', $blok);
    }
}
