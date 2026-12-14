<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\ReceiptSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\Receipts\ReceiptLayoutService;
use App\Services\Receipts\ReceiptPaperSize;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Kwitansi editable (ADHOC-335) — kop, alamat, teks, tata letak & ukuran
 * kertas diatur lewat Pengaturan Kwitansi, global untuk semua region.
 *
 * Gejala yang dijaga: (1) tanpa pengaturan kwitansi tetap identik dengan
 * template lama; (2) pengaturan tersimpan benar-benar sampai ke cetakan &
 * ukuran PDF Portal; (3) teks pengaturan tidak bisa menyuntik HTML ke
 * kwitansi Portal; (4) kolom nominal tidak bisa dihilangkan; (5) simpan =
 * baris riwayat baru, bukan menimpa.
 */
class KwitansiEditableTest extends TestCase
{
    use RefreshDatabase;

    protected InternetPackage $package;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->package = InternetPackage::query()->firstOrFail();
    }

    #[Test]
    public function tanpa_pengaturan_kwitansi_memakai_tampilan_bawaan(): void
    {
        $this->loginAsAdmin();
        $payment = $this->createPayment();

        $this->get(route('payments.receipt', $payment->id))
            ->assertOk()
            ->assertSee('WHUSNET by CONNEXA DIGITAL NETWORK', false)
            ->assertSee('Konfirmasi Pembayaran Hub 0817585853', false)
            ->assertSee('size: 9.5in 5.5in;', false)
            ->assertSee('padding: 4mm 4mm', false);
    }

    #[Test]
    public function pengaturan_tersimpan_dipakai_kwitansi_cetak(): void
    {
        $this->loginAsAdmin();
        $payment = $this->createPayment();

        $payload = $this->payload([
            'kop' => ['text' => 'ISP CONTOH SEJAHTERA'],
            'alamat' => ['text' => "Jl. Baru No. 1\nTlp. 0800"],
            'paper' => ['width' => '210', 'height' => '140', 'unit' => 'mm', 'padding_mm' => '6'],
            'tabel' => ['columns' => ['paket' => ['visible' => '0']]],
            'perhatian' => ['items_text' => "Poin baru satu\n\nPoin baru dua"],
        ]);

        $this->put(route('master.kwitansi.update'), $payload)
            ->assertRedirect(route('master.kwitansi.index'))
            ->assertSessionHasNoErrors();

        $response = $this->get(route('payments.receipt', $payment->id))->assertOk();
        $response->assertSee('ISP CONTOH SEJAHTERA', false)
            ->assertDontSee('WHUSNET by CONNEXA DIGITAL NETWORK', false)
            ->assertSee('Jl. Baru No. 1<br />', false)
            ->assertSee('size: 210mm 140mm;', false)
            ->assertSee('padding: 6mm 6mm', false)
            ->assertSee('<li>Poin baru satu</li>', false)
            ->assertSee('<li>Poin baru dua</li>', false)
            ->assertDontSee('Konfirmasi Pembayaran Hub 0817585853', false)
            ->assertDontSee('>Paket</th>', false);

        // Baris kosong di textarea tidak jadi poin kosong.
        $this->assertSame(['Poin baru satu', 'Poin baru dua'], ReceiptSetting::current()->layout['perhatian']['items']);

        // PDF Portal memakai sumber angka yang sama (dompdf, point).
        $this->assertEqualsWithDelta(210 / 25.4 * 72, ReceiptPaperSize::widthPt(), 0.01);
        $this->assertEqualsWithDelta(140 / 25.4 * 72, ReceiptPaperSize::heightPt(), 0.01);
    }

    #[Test]
    public function teks_pengaturan_tidak_bisa_menyuntik_html_ke_kwitansi(): void
    {
        $this->loginAsAdmin();
        $payment = $this->createPayment();

        $this->put(route('master.kwitansi.update'), $this->payload([
            'kop' => ['text' => '<script>alert(1)</script>'],
            'alamat' => ['text' => '<img src=x onerror=alert(1)>'],
        ]))->assertSessionHasNoErrors();

        $this->get(route('payments.receipt', $payment->id))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<img src=x', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    #[Test]
    public function kolom_keterangan_dan_total_tidak_bisa_disembunyikan(): void
    {
        $this->loginAsAdmin();
        $payment = $this->createPayment();

        $this->put(route('master.kwitansi.update'), $this->payload([
            'tabel' => ['columns' => [
                'keterangan' => ['visible' => '0'],
                'total' => ['visible' => '0'],
                'no' => ['visible' => '0'],
                'paket' => ['visible' => '0'],
                'harga' => ['visible' => '0'],
            ]],
        ]))->assertSessionHasNoErrors();

        $columns = ReceiptSetting::current()->layout['tabel']['columns'];
        $this->assertTrue($columns['keterangan']['visible']);
        $this->assertTrue($columns['total']['visible']);
        $this->assertFalse($columns['harga']['visible']);

        $this->get(route('payments.receipt', $payment->id))
            ->assertOk()
            ->assertSee('>Keterangan</th>', false)
            ->assertSee('>Total</th>', false)
            ->assertDontSee('>Harga</th>', false)
            ->assertSee('Rp 75.000', false);
    }

    #[Test]
    public function urutan_blok_diikuti_kwitansi(): void
    {
        $this->loginAsAdmin();
        $payment = $this->createPayment();

        $this->put(route('master.kwitansi.update'), $this->payload([
            'block_order' => ['perhatian', 'tabel', 'pelanggan', 'kop', 'alamat', 'terima_kasih'],
        ]))->assertSessionHasNoErrors();

        $this->get(route('payments.receipt', $payment->id))
            ->assertOk()
            ->assertSeeInOrder(['Lakukan pembayaran sebelum jatuh tempo', 'Pembayaran Layanan Internet', 'Customer Kwitansi Editable', 'WHUSNET by CONNEXA'], false);
    }

    #[Test]
    public function isian_tidak_valid_ditolak_tanpa_menyimpan(): void
    {
        $this->loginAsAdmin();

        $this->from(route('master.kwitansi.index'))
            ->put(route('master.kwitansi.update'), $this->payload([
                'paper' => ['width' => '30', 'unit' => 'in'],
                'kop' => ['font_size' => '99'],
                'block_order' => ['kop', 'kop', 'alamat', 'pelanggan', 'tabel', 'perhatian'],
                'perhatian' => ['items_text' => implode("\n", range(1, 11))],
            ]))
            ->assertRedirect(route('master.kwitansi.index'))
            ->assertSessionHasErrors([
                'layout.paper.width',
                'layout.kop.font_size',
                'layout.block_order.0',
                'layout.perhatian.items_text',
            ]);

        $this->assertSame(0, ReceiptSetting::count());
    }

    #[Test]
    public function pratinjau_merender_tanpa_menyimpan(): void
    {
        $this->loginAsAdmin();

        $this->post(route('master.kwitansi.preview'), $this->payload(['kop' => ['text' => 'KOP PRATINJAU']]))
            ->assertOk()
            ->assertSee('KOP PRATINJAU', false)
            ->assertSee('Nama Pelanggan Contoh', false);

        $this->postJson(route('master.kwitansi.preview'), $this->payload(['paper' => ['width' => '0.5']]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('layout.paper.width');

        $this->assertSame(0, ReceiptSetting::count());
    }

    #[Test]
    public function simpan_dan_reset_menambah_riwayat_bukan_menimpa(): void
    {
        $this->loginAsAdmin();
        $payment = $this->createPayment();

        $this->put(route('master.kwitansi.update'), $this->payload(['kop' => ['text' => 'KOP SEMENTARA']]))
            ->assertSessionHasNoErrors();
        $this->post(route('master.kwitansi.reset'))->assertRedirect(route('master.kwitansi.index'));

        $this->assertSame(2, ReceiptSetting::count());
        $this->assertSame('KOP SEMENTARA', ReceiptSetting::query()->oldest('id')->first()->layout['kop']['text']);

        $this->get(route('payments.receipt', $payment->id))
            ->assertOk()
            ->assertSee('WHUSNET by CONNEXA DIGITAL NETWORK', false)
            ->assertDontSee('KOP SEMENTARA', false);

        $this->get(route('master.kwitansi.index'))->assertOk()->assertSee('Riwayat Perubahan', false);
    }

    #[Test]
    public function halaman_pengaturan_dijaga_permission(): void
    {
        $teknisi = User::factory()->create([
            'status' => 'active',
            'role_id' => Role::where('code', 'teknisi')->firstOrFail()->id,
        ]);
        $this->actingAs($teknisi);

        $this->get(route('master.kwitansi.index'))->assertForbidden();
        $this->post(route('master.kwitansi.preview'), $this->payload())->assertForbidden();
        $this->put(route('master.kwitansi.update'), $this->payload())->assertForbidden();
        $this->post(route('master.kwitansi.reset'))->assertForbidden();
        $this->assertSame(0, ReceiptSetting::count());

        $admin = User::factory()->create([
            'status' => 'active',
            'role_id' => Role::where('code', 'admin')->firstOrFail()->id,
        ]);
        $this->actingAs($admin);
        $this->get(route('master.kwitansi.index'))->assertOk();
        $this->put(route('master.kwitansi.update'), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(1, ReceiptSetting::count());
    }

    /**
     * Payload form lengkap (bentuk yang dikirim halaman pengaturan) dari
     * default, ditimpa `$overrides`.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{layout: array<string, mixed>}
     */
    private function payload(array $overrides = []): array
    {
        $layout = ReceiptLayoutService::defaults();
        $layout['perhatian']['items_text'] = implode("\n", $layout['perhatian']['items']);
        unset($layout['perhatian']['items']);

        $toForm = function (array $values) use (&$toForm): array {
            foreach ($values as $key => $value) {
                $values[$key] = match (true) {
                    is_bool($value) => $value ? '1' : '0',
                    is_array($value) => $toForm($value),
                    default => (string) $value,
                };
            }

            return $values;
        };

        $layout = $toForm($layout);
        $order = $overrides['block_order'] ?? null;
        unset($overrides['block_order']);
        $layout = array_replace_recursive($layout, $overrides);
        if ($order !== null) {
            $layout['block_order'] = $order;
        }

        return ['layout' => $layout];
    }

    private function createPayment(): Payment
    {
        $pop = Pop::create([
            'code' => 'POP-KW-EDIT',
            'pop_code' => 'KWE',
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region Kwitansi Editable',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'customer_code' => 'C-KW-EDIT-1',
            'full_name' => 'Customer Kwitansi Editable',
            'primary_phone' => '081234567890',
            'registration_date' => '2026-06-01',
            'status' => 'active',
            'data_completeness_status' => 'siap_billing',
            'pop_id' => $pop->id,
            'internet_package_id' => $this->package->id,
            'address' => 'Jl. Kwitansi Editable',
        ]);

        $service = CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $this->package->id,
            'package_name_snapshot' => 'Paket Test 20 Mbps',
            'download_speed_snapshot' => '20 Mbps',
            'upload_speed_snapshot' => '10 Mbps',
            'monthly_price' => 150000,
            'discount' => 0,
            'ppn' => 0,
            'total_monthly_bill' => 150000,
            'activation_date' => '2026-06-01',
            'due_date' => '2026-06-15',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        $invoice = Invoice::create([
            'invoice_number' => 'TAG-20260601-990001',
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $this->package->id,
            'billing_period' => '2026-06',
            'issue_date' => '2026-06-01',
            'due_date' => '2026-06-15',
            'subtotal' => 150000,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => 150000,
            'paid_amount' => 75000,
            'remaining_amount' => 75000,
            'invoice_status' => 'sebagian',
        ]);

        return Payment::create([
            'payment_number' => 'PAY-TAG-20260601-990001-01',
            'invoice_id' => $invoice->id,
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'payment_date' => '2026-06-13',
            'payment_method' => 'cash',
            'amount' => 75000,
            'received_by' => null,
            'payment_status' => 'valid',
        ]);
    }
}
