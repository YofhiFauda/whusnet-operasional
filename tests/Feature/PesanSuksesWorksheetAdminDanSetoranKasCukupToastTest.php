<?php

namespace Tests\Feature;

use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * Keluhan user 2026-12-16: "Setoran kas SETKAS-… selesai diperiksa." tampil
 * sebagai banner di atas halaman Worksheet Admin & Setoran Kas — padahal
 * layout sudah menampilkan `session('success')` sebagai toast global
 * (components/toast). Hasilnya pesan dobel: banner + toast.
 *
 * Pesan harus muncul TEPAT SEKALI di HTML (di skrip toast).
 */
class PesanSuksesWorksheetAdminDanSetoranKasCukupToastTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private const PESAN = 'Setoran kas SETKAS-2026-0003 selesai diperiksa.';

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootAgentScenario();
        $this->pop = $this->makePop('PST1');
    }

    private function assertPesanSekaliSebagaiToast(User $viewer, string $url): void
    {
        $html = $this->actingAs($viewer)
            ->withSession(['success' => self::PESAN])
            ->get($url)
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, self::PESAN), 'Pesan sukses tampil dobel (banner + toast) di '.$url);
        $this->assertStringContainsString("window.Toast.success('Berhasil', ".json_encode(self::PESAN), $html);
    }

    #[Test]
    public function halaman_setoran_kas(): void
    {
        $this->assertPesanSekaliSebagaiToast($this->makeUser('owner', $this->pop), route('cash-deposits.index'));
    }

    #[Test]
    public function halaman_worksheet_admin_daftar_detail_kolektor_dan_detail_teknisi(): void
    {
        $admin = $this->makeUser('admin', $this->pop);
        $kolektor = $this->makeUser('kolektor', $this->pop);
        $teknisi = $this->makeUser('teknisi', $this->pop);

        $this->assertPesanSekaliSebagaiToast($admin, route('collector-worksheet.index'));
        $this->assertPesanSekaliSebagaiToast($admin, route('collector-worksheet.show', $kolektor));
        $this->assertPesanSekaliSebagaiToast($admin, route('collector-worksheet.technicians.show', $teknisi));
    }

    /** Lanjutan atas persetujuan user: halaman lain dengan pola banner+toast yang sama. */
    #[Test]
    public function halaman_worksheet_agent_worklist_kolektor_bayar_teknisi_dan_profil(): void
    {
        $kolektor = $this->makeUser('kolektor', $this->pop);
        $agent = $this->makeAgent($kolektor, $this->pop);
        $teknisi = $this->makeUser('teknisi', $this->pop);

        $this->assertPesanSekaliSebagaiToast($kolektor, route('agent-worksheet.index'));
        $this->assertPesanSekaliSebagaiToast($kolektor, route('agent-worksheet.show', $agent));
        $this->assertPesanSekaliSebagaiToast($kolektor, route('collector-worklist.index'));
        $this->assertPesanSekaliSebagaiToast($teknisi, route('technician-payments.index'));
        $this->assertPesanSekaliSebagaiToast($kolektor, route('profile.show'));
    }
}
