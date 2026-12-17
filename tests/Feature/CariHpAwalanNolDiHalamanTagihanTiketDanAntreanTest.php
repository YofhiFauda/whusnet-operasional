<?php

namespace Tests\Feature;

use App\Enums\CReqVerificationStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Task;
use App\Models\TaskCreqDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Lanjutan CariPelangganDenganHpAwalanNolMenemukanDataBerawalan62Test untuk
 * halaman selain List Pelanggan (Fitur A tahap 2,
 * docs/plan/rancangan-algoritma-bantu-risiko-rendah.md §2.3).
 *
 * Gejalanya sama di tiap halaman: HP tersimpan `62812…` (format legacy mayoritas),
 * staf mengetik `0812…`, hasilnya kosong. Tiap test memakai pasangan yang sama,
 * yaitu tersimpan 62 lalu diketik 0. Assert memakai kode/ID, bukan HP yang dicari,
 * karena kata kunci ikut tampil lagi di kotak pencarian.
 */
class CariHpAwalanNolDiHalamanTagihanTiketDanAntreanTest extends TestCase
{
    use RefreshDatabase;

    private const TERSIMPAN = '6281234567890';

    private const DIKETIK = '081234567890';

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pop = Pop::firstOrCreate(['pop_code' => 'C'], [
            'code' => 'C', 'name' => 'Jetis', 'type' => 'cabang', 'status' => 'active',
            'registration_prefix' => 'RQ', 'cid_prefix' => 'C',
        ]);
        $this->loginAsAdmin();
    }

    private function customer(string $status = 'active', array $attr = []): Customer
    {
        return Customer::factory()->create(array_merge([
            'pop_id' => $this->pop->id,
            'status' => $status,
            'customer_code' => 'RQ000201',
            'full_name' => 'Pelanggan Uji HP',
            'primary_phone' => self::TERSIMPAN,
        ], $attr));
    }

    private function service(Customer $customer): CustomerService
    {
        $package = InternetPackage::create([
            'package_code' => 'PKG-HP', 'name' => 'Paket Uji HP', 'category' => 'Home',
            'package_group' => 'Net', 'bandwidth_label' => '10 Mbps',
            'monthly_price' => 100000, 'is_active' => true,
        ]);

        return CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $package->id,
            'package_name_snapshot' => $package->name,
            'monthly_price' => 100000,
            'total_monthly_bill' => 100000,
            'service_status' => 'active',
        ]);
    }

    private function invoice(Customer $customer, string $status = 'belum_dibayar'): Invoice
    {
        $service = $this->service($customer);
        $lunas = $status === 'lunas';

        return Invoice::create([
            'invoice_number' => 'INV-HP-0001',
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $this->pop->id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $service->internet_package_id,
            'billing_period' => '2026-12',
            'issue_date' => now()->format('Y-m-d'),
            'due_date' => now()->addDays(10)->format('Y-m-d'),
            'subtotal' => 100000,
            'total_amount' => 100000,
            'paid_amount' => $lunas ? 100000 : 0,
            'remaining_amount' => $lunas ? 0 : 100000,
            'invoice_status' => $status,
        ]);
    }

    #[Test]
    public function halaman_tagihan(): void
    {
        $this->invoice($this->customer());

        $this->get('/invoices?search='.self::DIKETIK)->assertOk()->assertSee('INV-HP-0001');
    }

    #[Test]
    public function halaman_pembayaran(): void
    {
        $customer = $this->customer();
        $invoice = $this->invoice($customer, 'lunas');
        Payment::create([
            'payment_number' => 'PAY-HP-0001',
            'invoice_id' => $invoice->id,
            'customer_id' => $customer->id,
            'pop_id' => $this->pop->id,
            'payment_date' => now(),
            'amount' => 100000,
            'payment_method' => 'cash',
            'payment_status' => 'valid',
        ]);

        $this->get('/payments?search='.self::DIKETIK)->assertOk()->assertSee('PAY-HP-0001');
    }

    #[Test]
    public function cari_pelanggan_saat_buat_tiket(): void
    {
        $customer = $this->customer();

        $this->getJson(route('tickets.lookup-customer', ['q' => self::DIKETIK]))
            ->assertOk()
            ->assertJsonFragment(['id' => $customer->id]);
    }

    #[Test]
    public function cari_pelanggan_saat_buat_tiket_lewat_hp_alternatif(): void
    {
        $customer = $this->customer('active', [
            'primary_phone' => '6289900000000',
            'alternative_phone' => self::TERSIMPAN,
        ]);

        $this->getJson(route('tickets.lookup-customer', ['q' => self::DIKETIK]))
            ->assertOk()
            ->assertJsonFragment(['id' => $customer->id]);
    }

    #[Test]
    public function cari_pelanggan_di_modal_task_fop(): void
    {
        $customer = $this->customer();

        $this->getJson(route('tasks.search-customers', ['q' => self::DIKETIK]))
            ->assertOk()
            ->assertJsonFragment(['id' => $customer->id]);
    }

    #[Test]
    public function pilih_pelanggan_request_ganti_paket(): void
    {
        $this->service($this->customer());

        $this->get(route('package-change-requests.pick-customer', ['q' => self::DIKETIK]))
            ->assertOk()
            ->assertSee('Pelanggan Uji HP');
    }

    #[Test]
    public function antrean_survey(): void
    {
        $this->customer('waiting_survey');

        $this->get(route('surveys.queue', ['search' => self::DIKETIK]))
            ->assertOk()
            ->assertSee('Pelanggan Uji HP');
    }

    #[Test]
    public function antrean_verifikasi_pemasangan(): void
    {
        $this->customer('waiting_installation');

        $this->get(route('verifications.queue', ['search' => self::DIKETIK]))
            ->assertOk()
            ->assertSee('Pelanggan Uji HP');
    }

    #[Test]
    public function antrean_verifikasi_biaya_creq(): void
    {
        $customer = $this->customer();
        $task = Task::create([
            'task_number' => 'TASK-HP-0001',
            'customer_id' => $customer->id,
            'pop_id' => $this->pop->id,
            'task_type' => TaskType::CREQ->value,
            'title' => 'Customer Request Uji HP',
            'status' => TaskStatus::SELESAI->value,
            'completed_at' => now(),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);
        TaskCreqDetail::create([
            'task_id' => $task->id,
            'category' => 'lainnya',
            'category_custom_name' => 'Pasang Repeater',
            'is_billable' => true,
            'billing_note' => 'Pasang repeater tambahan.',
            'verification_status' => CReqVerificationStatus::PENDING->value,
        ]);

        $this->get(route('tasks.creq-billing.index', ['q' => self::DIKETIK]))
            ->assertOk()
            ->assertSee('TASK-HP-0001');
    }

    #[Test]
    public function retur_alat_dari_pelanggan_putus_di_gudang(): void
    {
        $this->customer('terminated');

        $this->get(route('warehouse.returns.from-customer.create', ['q' => self::DIKETIK]))
            ->assertOk()
            ->assertSee('RQ000201');
    }

    #[Test]
    public function antrean_verifikasi_pendaftaran(): void
    {
        $this->customer('registered');

        $this->get(route('customer-registration-verifications.index', ['search' => self::DIKETIK]))
            ->assertOk()
            ->assertSee('RQ000201');
    }
}
