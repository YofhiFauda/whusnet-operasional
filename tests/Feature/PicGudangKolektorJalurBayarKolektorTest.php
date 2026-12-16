<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Models\CollectorDeposit;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Services\CollectorBalanceService;
use App\Services\CustomerQrTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsAgentScenario;
use Tests\TestCase;

/**
 * ADHOC-386 keputusan user opsi (1): orang ber-role `pic_gudang_kolektor`
 * dalam urusan bayar MURNI KOLEKTOR — hanya pelanggan tugasannya, satu jalur,
 * satu saldo. Karena dia juga masuk Role::TECHNICIAN_CODES, semua gerbang
 * jalur teknisi yang dulu memakai `isTechnician()` akan salah menerimanya.
 */
class PicGudangKolektorJalurBayarKolektorTest extends TestCase
{
    use BuildsAgentScenario;
    use RefreshDatabase;

    private Pop $pop;

    private User $gabungan;

    private Customer $tugasan;

    private Customer $bukanTugasan;

    private Invoice $invoiceTugasan;

    private Invoice $invoiceBukanTugasan;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qr.secret' => 'test-qr-hmac-secret-gabungan', 'qr.portal_base_url' => 'https://portal.test']);
        $this->bootAgentScenario();

        $this->pop = $this->makePop('GBY1');
        $this->gabungan = $this->makeUser('pic_gudang_kolektor', $this->pop, ['name' => 'Budi Gabungan']);
        $this->tugasan = $this->makeCustomer($this->pop, 'C-TGS-001', $this->gabungan);
        $this->bukanTugasan = $this->makeCustomer($this->pop, 'C-LAIN-001');
        $this->invoiceTugasan = $this->makeInvoice($this->tugasan, 150000);
        $this->invoiceBukanTugasan = $this->makeInvoice($this->bukanTugasan, 150000);
    }

    private function scanCode(Customer $customer): string
    {
        $qr = app(CustomerQrTokenService::class);
        $token = $qr->issue($customer);

        return $token->token.'.'.$qr->signature((int) $customer->pop_id, $customer->customer_code, $token->token);
    }

    #[Test]
    public function worklist_tidak_redirect_ke_halaman_teknisi_dan_hanya_berisi_tugasan(): void
    {
        $this->actingAs($this->gabungan)->get(route('collector-worklist.index'))
            ->assertOk()
            ->assertSee('C-TGS-001')
            ->assertDontSee('C-LAIN-001');
    }

    #[Test]
    public function jalur_teknisi_menolak_dia(): void
    {
        $this->actingAs($this->gabungan)->get(route('technician-payments.index'))->assertForbidden();

        $this->actingAs($this->gabungan)->postJson(route('technician-payments.store'), [
            'idempotency_key' => 'gab-tek-001',
            'rows' => [['invoice_id' => $this->invoiceBukanTugasan->id, 'amount' => 150000, 'payment_method' => 'cash', 'collected_date' => now()->toDateString()]],
        ])->assertForbidden();

        $this->assertSame(0, Payment::where('invoice_id', $this->invoiceBukanTugasan->id)->count());

        $this->loginAsAdmin();
        $this->postJson(route('payment-batches.technicians.store', $this->gabungan->id), [
            'idempotency_key' => 'gab-admin-tek-001',
            'rows' => [['invoice_id' => $this->invoiceBukanTugasan->id, 'amount' => 150000, 'payment_method' => 'cash', 'collected_date' => now()->toDateString()]],
        ])->assertNotFound();
    }

    #[Test]
    public function qr_pelanggan_bukan_tugasan_tidak_eligible_bayar(): void
    {
        $code = $this->scanCode($this->bukanTugasan);

        // Hanya lapor tiket yang eligible → langsung ke portal tiket, tanpa chooser bayar.
        $response = $this->actingAs($this->gabungan)->get("/q1/{$code}");
        $response->assertRedirect();
        $this->assertStringStartsWith('https://portal.test/staff/tickets?code=', $response->headers->get('Location'));

        $this->actingAs($this->gabungan)
            ->post(route('qr.scan.choose.confirm', ['code' => $code]), ['action' => 'kolektor'])
            ->assertForbidden();
    }

    #[Test]
    public function qr_pelanggan_tugasan_masuk_portal_kolektor(): void
    {
        $code = $this->scanCode($this->tugasan);

        $response = $this->actingAs($this->gabungan)
            ->post(route('qr.scan.choose.confirm', ['code' => $code]), ['action' => 'kolektor']);

        $response->assertRedirect();
        $this->assertStringStartsWith('https://portal.test/staff/kolektor?code=', $response->headers->get('Location'));
    }

    #[Test]
    public function bayar_pelanggan_tugasan_tersnapshot_kolektor(): void
    {
        $this->payViaWorklist($this->gabungan, $this->invoiceTugasan, 150000)->assertOk();

        $this->assertDatabaseHas('payments', [
            'invoice_id' => $this->invoiceTugasan->id,
            'collected_by' => $this->gabungan->id,
            'collected_by_role' => 'kolektor',
        ]);
    }

    #[Test]
    public function tidak_muncul_di_daftar_teknisi_worksheet_admin(): void
    {
        $this->loginAsAdmin();

        $this->get(route('collector-worksheet.index'))
            ->assertOk()
            ->assertSee(route('collector-worksheet.show', $this->gabungan->id), false)
            ->assertDontSee(route('collector-worksheet.technicians.show', $this->gabungan->id), false);

        $this->get(route('collector-worksheet.technicians.show', $this->gabungan->id))->assertNotFound();
    }

    /** Review final: menu bayar di sidebar dulu digerbang isTechnician(). */
    #[Test]
    public function sidebar_menampilkan_worklist_kolektor_bukan_catat_pembayaran_teknisi(): void
    {
        $this->actingAs($this->gabungan)->get(route('collector-worklist.index'))
            ->assertOk()
            ->assertSee('href="'.route('collector-worklist.index').'"', false)
            ->assertDontSee('href="'.route('technician-payments.index').'"', false);
    }

    /** Review final: link "Setoran menunggu" di Worksheet Admin dulu ke halaman teknisi (404). */
    #[Test]
    public function setoran_menunggu_di_worksheet_admin_menuju_halaman_kolektor(): void
    {
        $this->makeCollectedPayment($this->gabungan, $this->invoiceTugasan, 150000);
        $this->actingAs($this->gabungan)
            ->post(route('collector-worklist.deposit'), ['idempotency_key' => 'gab-dep-link']);

        $this->loginAsAdmin();
        $this->get(route('collector-worksheet.index'))
            ->assertOk()
            ->assertSee(route('collector-worksheet.show', ['collector' => $this->gabungan->id, 'tab' => 'setoran']), false)
            ->assertDontSee(route('collector-worksheet.technicians.show', ['technician' => $this->gabungan->id, 'tab' => 'setor']), false);
    }

    #[Test]
    public function tidak_ikut_peringatan_belum_setor_teknisi(): void
    {
        $this->makeCollectedPayment($this->gabungan, $this->invoiceTugasan, 150000);

        $userIds = app(CollectorBalanceService::class)->technicianSettlementStatus()
            ->map(fn (array $row) => $row['user']->id)
            ->all();

        $this->assertNotContains($this->gabungan->id, $userIds);
    }

    #[Test]
    public function saldo_jalur_teknisi_sebelum_ganti_role_ikut_worksheet_kolektor(): void
    {
        // Dulu dia pic_gudang dan mencatat bayar lewat jalur teknisi.
        $orang = $this->makeUser('pic_gudang', $this->pop);
        $lama = $this->makeCollectedPayment($orang, $this->invoiceBukanTugasan, 150000);
        $lama->forceFill(['collected_by_role' => 'teknisi'])->saveQuietly();

        // Role diganti ke gabungan (keputusan user opsi b: boleh walau saldo ada).
        $orang->forceFill(['role_id' => Role::where('code', 'pic_gudang_kolektor')->value('id')])->save();
        $orang->refresh();

        $this->actingAs($orang)
            ->post(route('collector-worklist.deposit'), ['idempotency_key' => 'gab-dep-lama'])
            ->assertRedirect(route('collector-worklist.index'));

        $deposit = CollectorDeposit::where('collector_id', $orang->id)->firstOrFail();
        $this->assertSame($deposit->id, $lama->fresh()->collector_deposit_id);
        $this->assertSame('teknisi', $lama->fresh()->collected_by_role, 'Snapshot lama tak boleh berubah.');
        $this->assertSame(DepositStatus::MENUNGGU_VERIFIKASI, $deposit->status);
    }

    #[Test]
    public function setoran_menunggu_verifikasi_kembali_ke_worksheet_kolektor(): void
    {
        $this->makeCollectedPayment($this->gabungan, $this->invoiceTugasan, 150000);
        $this->actingAs($this->gabungan)
            ->post(route('collector-worklist.deposit'), ['idempotency_key' => 'gab-dep-001']);
        $deposit = CollectorDeposit::where('collector_id', $this->gabungan->id)->firstOrFail();

        $this->loginAsAdmin();
        $this->post(route('collector-deposits.verify', $deposit->id), ['declared_amount' => 150000])
            ->assertRedirect(route('collector-worksheet.show', ['collector' => $this->gabungan->id, 'tab' => 'setoran']));
    }
}
