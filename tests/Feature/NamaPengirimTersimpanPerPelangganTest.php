<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Observers\PaymentObserver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsCollectorMonthlyScenario;
use Tests\TestCase;

/**
 * Nama Pengirim (Transfer/Kolektor) diingat per pelanggan supaya form bayar
 * berikutnya terisi otomatis (permintaan user 2026-12-15). Ingatan ditulis
 * `PaymentObserver` — satu titik untuk semua jalur masuk pembayaran.
 */
class NamaPengirimTersimpanPerPelangganTest extends TestCase
{
    use BuildsCollectorMonthlyScenario;
    use RefreshDatabase;

    private Pop $pop;

    private Customer $customer;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-15 10:00:00');
        $this->seedBase();
        $this->ownerUser();

        $this->pop = $this->makePop('Region Jetis');
        $this->customer = $this->makeCustomer($this->pop);
        $this->invoice = $this->makeInvoice($this->pop, '2026-09', 500000, customer: $this->customer);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bayar(string $method, ?string $sender, string $date = '2026-09-10', float $amount = 10000, string $status = 'valid'): Payment
    {
        $n = ++$this->seq;

        return Payment::create([
            'payment_number' => 'PAY-NP-'.$n,
            'invoice_id' => $this->invoice->id,
            'customer_id' => $this->customer->id,
            'pop_id' => $this->pop->id,
            'payment_date' => $date,
            'payment_method' => $method,
            'sender_name' => $sender,
            'amount' => $amount + $n,
            'payment_status' => $status,
        ]);
    }

    private function ingatan(): ?string
    {
        return $this->customer->fresh()->last_sender_name;
    }

    private function setIngatan(?string $name): void
    {
        $this->customer->forceFill(['last_sender_name' => $name])->saveQuietly();
    }

    #[Test]
    public function transfer_bersender_mengisi_ingatan_pelanggan(): void
    {
        $this->bayar('transfer', '  Ayu  ');

        $this->assertSame('Ayu', $this->ingatan());
    }

    #[Test]
    public function kolektor_bersender_mengisi_ingatan_pelanggan(): void
    {
        $this->bayar('kolektor', 'Pak Darto');

        $this->assertSame('Pak Darto', $this->ingatan());
    }

    #[Test]
    public function cash_tidak_mengubah_ingatan(): void
    {
        $this->setIngatan('Lama');

        $this->bayar('cash', 'Siapa Saja');

        $this->assertSame('Lama', $this->ingatan());
    }

    #[Test]
    public function sender_kosong_tidak_menghapus_ingatan(): void
    {
        $this->setIngatan('Lama');

        $this->bayar('transfer', '   ');
        $this->bayar('kolektor', null);

        $this->assertSame('Lama', $this->ingatan());
    }

    #[Test]
    public function pembayaran_ditolak_tidak_mengubah_ingatan(): void
    {
        $this->setIngatan('Lama');

        $this->bayar('transfer', 'Penipu', status: 'ditolak');

        $this->assertSame('Lama', $this->ingatan());
    }

    #[Test]
    public function edit_pembayaran_lama_tidak_menimpa_nama_lebih_baru(): void
    {
        $lama = $this->bayar('transfer', 'Awal', '2026-07-10');
        $this->bayar('transfer', 'Baru', '2026-08-10');

        $lama->update(['sender_name' => 'Revisi']);

        $this->assertSame('Baru', $this->ingatan());
    }

    #[Test]
    public function edit_pembayaran_terbaru_memperbarui_ingatan(): void
    {
        $this->bayar('transfer', 'Awal', '2026-07-10');
        $baru = $this->bayar('transfer', 'Baru', '2026-08-10');

        $baru->update(['sender_name' => 'Baru Dikoreksi']);

        $this->assertSame('Baru Dikoreksi', $this->ingatan());
    }

    /**
     * Jalur nyata: pembayaran selalu dibuat VALID, baru ditolak belakangan
     * lewat update. Nama dari transfer yang ditolak tak boleh tetap jadi
     * prefill — ingatan kembali ke pengirim valid sebelumnya.
     */
    #[Test]
    public function pembayaran_valid_lalu_ditolak_mengembalikan_ingatan_sebelumnya(): void
    {
        $this->bayar('transfer', 'Asli', '2026-08-10');
        $salah = $this->bayar('transfer', 'Penipu', '2026-09-10');
        $this->assertSame('Penipu', $this->ingatan());

        $salah->update(['payment_status' => 'ditolak']);

        $this->assertSame('Asli', $this->ingatan());
    }

    #[Test]
    public function pembayaran_kedua_di_hari_sama_memperbarui_ingatan(): void
    {
        $this->bayar('transfer', 'Pertama', '2026-09-10');
        $this->bayar('transfer', 'Kedua', '2026-09-10');

        $this->assertSame('Kedua', $this->ingatan());
    }

    #[Test]
    public function backfill_mengambil_sender_valid_terbaru(): void
    {
        $this->bayar('transfer', 'Lama', '2026-07-10');
        $this->bayar('kolektor', 'Terbaru', '2026-08-10');
        $this->bayar('transfer', 'Ditolak', '2026-08-20', status: 'ditolak');
        $this->bayar('cash', 'Cash', '2026-08-25');
        $this->setIngatan(null);

        PaymentObserver::backfillLastSenderNames();

        $this->assertSame('Terbaru', $this->ingatan());
    }
}
