<?php

namespace Tests\Feature;

use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Services\PhraseSuggestionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsCashLedgerScenario;
use Tests\TestCase;

/**
 * Saran Kata (rancangan-algoritma-bantu-gelombang-4.md §5): kamus dibangun dari
 * keluhan tiket nyata, tetapi frasa pribadi (satu kasus, sedikit penulis,
 * berangka) tidak pernah keluar ke browser.
 */
class KamusSaranKataTidakMemuatFrasaBerangkaAtauKasusTunggalTest extends TestCase
{
    use BuildsCashLedgerScenario;
    use RefreshDatabase;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->bootCashLedgerScenario('SKA');
    }

    #[Test]
    public function command_membangun_kamus_hanya_dari_frasa_umum(): void
    {
        $penulis = [$this->createUser('helpdesk', $this->pop), $this->createUser('helpdesk', $this->pop), $this->createUser('helpdesk', $this->pop)];

        for ($i = 0; $i < 12; $i++) {
            $this->tiket('Internet mati, lampu LOS merah sejak pagi', $penulis[$i % 3]);
        }
        // Kasus tunggal dengan nama & HP pelanggan.
        $this->tiket('Rumah ibu sulastri belakang masjid, hubungi 081299998888', $penulis[0]);
        // Sering tapi satu penulis saja.
        for ($i = 0; $i < 15; $i++) {
            $this->tiket('pelanggan pak darmo minta pindah jalur', $penulis[1]);
        }

        $this->artisan('phrase-suggestions:build')->assertSuccessful();

        $data = json_decode(Storage::disk('local')->get('phrase-suggestions/keluhan.json'), true);
        $phrases = array_column($data['phrases'], 0);

        $this->assertContains('lampu los merah', $phrases);
        $this->assertContains('internet mati', $phrases);
        $this->assertNotContains('ibu sulastri', $phrases);
        $this->assertNotContains('pak darmo', $phrases);
        foreach ($phrases as $phrase) {
            $this->assertDoesNotMatchRegularExpression('/\d/', $phrase);
        }
    }

    #[Test]
    public function kamus_kurang_dari_50_frasa_dikirim_kosong(): void
    {
        $this->simpanKamus(49);

        $this->actingAs($this->createUser('helpdesk', $this->pop))
            ->getJson(route('phrase-suggestions.show', 'keluhan'))
            ->assertOk()
            ->assertExactJson(['phrases' => []]);
    }

    #[Test]
    public function kamus_cukup_dikirim_ke_pengisi_form_dan_ditolak_untuk_yang_tidak_berhak(): void
    {
        $this->simpanKamus(60);

        $helpdesk = $this->createUser('helpdesk', $this->pop);
        $this->assertTrue($helpdesk->hasPermission('tickets.create'));

        $this->actingAs($helpdesk)
            ->getJson(route('phrase-suggestions.show', 'keluhan'))
            ->assertOk()
            ->assertJsonCount(60, 'phrases');

        $kolektor = $this->kolektor;
        $this->assertFalse($kolektor->hasPermission('tickets.create'));
        $this->actingAs($kolektor)
            ->getJson(route('phrase-suggestions.show', 'keluhan'))
            ->assertForbidden();

        $this->actingAs($helpdesk)->get('/phrase-suggestions/lainnya')->assertNotFound();
    }

    #[Test]
    public function form_buat_tiket_memakai_saran_kata(): void
    {
        $this->actingAs($this->createUser('helpdesk', $this->pop))
            ->get(route('tickets.create'))
            ->assertOk()
            ->assertSee('data-phrase-suggest="keluhan"', false)
            ->assertSee('window.phraseSuggest', false);
    }

    private function simpanKamus(int $jumlah): void
    {
        $phrases = [];
        for ($i = 0; $i < $jumlah; $i++) {
            $phrases[] = ['frasa umum '.str_repeat('a', $i + 1), 10];
        }

        Storage::disk('local')->put(
            app(PhraseSuggestionService::class)->path('keluhan'),
            json_encode(['built_at' => now()->toIso8601String(), 'phrases' => $phrases])
        );
    }

    private function tiket(string $keluhan, User $penulis): void
    {
        $this->urut++;
        $customer = Customer::create([
            'customer_code' => 'SK-'.$this->urut,
            'full_name' => 'Pelanggan SK '.$this->urut,
            'primary_phone' => '0812300'.$this->urut,
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'pop_id' => $this->pop->id,
        ]);

        Ticket::create([
            'ticket_number' => sprintf('TKT-SK-%06d', $this->urut),
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $customer->id,
            'pop_id' => $this->pop->id,
            'detail_keluhan' => $keluhan,
            'priority' => 'High',
            'handler' => 'helpdesk',
            'status' => 'open',
            'created_by' => $penulis->id,
        ]);
    }
}
