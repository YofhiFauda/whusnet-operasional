<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerDevice;
use App\Models\CustomerService;
use App\Models\CustomerTerminationReason;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Pop;
use App\Models\User;
use App\Models\Village;
use App\Services\CustomerTerminationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Tests\TestCase;

class CustomerPackageReconcileFromExcelCommandTest extends TestCase
{
    use RefreshDatabase;

    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (file_exists($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    /**
     * @param  list<array{Nama: string, Paket: int, "paket ": string}>  $rows
     */
    private function writeExcelFixture(array $rows): string
    {
        $path = storage_path('framework/testing/reconcile-'.uniqid().'.xlsx');
        $this->tempFiles[] = $path;

        $writer = SimpleExcelWriter::create($path);
        foreach ($rows as $row) {
            $writer->addRow($row);
        }
        $writer->close();

        return $path;
    }

    private function writeConfigFixture(array $config): string
    {
        $path = storage_path('framework/testing/reconcile-config-'.uniqid().'.json');
        $this->tempFiles[] = $path;
        file_put_contents($path, json_encode($config));

        return $path;
    }

    private function makePackage(string $code, string $name, float $price): InternetPackage
    {
        return InternetPackage::create([
            'package_code' => $code,
            'name' => $name,
            'category' => 'Home',
            'package_group' => 'Basic',
            'bandwidth_label' => '10 Mbps',
            'download_speed_mbps' => 10,
            'upload_speed_mbps' => 10,
            'monthly_price' => $price,
        ]);
    }

    private function makeService(Customer $customer, ?InternetPackage $package, float $monthlyPrice): CustomerService
    {
        return CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $package?->id,
            'package_name_snapshot' => $package?->name ?? 'default',
            'monthly_price' => $monthlyPrice,
            'discount' => 0,
            'ppn' => 0,
            'total_monthly_bill' => $monthlyPrice,
            'billing_cycle' => 'monthly',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);
    }

    private function makeInvoice(Customer $customer, CustomerService $service, string $period, float $amount, string $status = 'belum_dibayar', float $paid = 0): Invoice
    {
        return Invoice::create([
            'invoice_number' => 'TAG-TEST-'.uniqid(),
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $service->internet_package_id,
            'billing_period' => $period,
            'issue_date' => $period.'-01',
            'due_date' => $period.'-10',
            'subtotal' => $amount,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => $amount,
            'paid_amount' => $paid,
            'remaining_amount' => $amount - $paid,
            'invoice_status' => $status,
        ]);
    }

    public function test_dry_run_tidak_mengubah_apa_pun(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('NetP110', '110K Up to 5M', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Imam Choirul Anam']);
        $service = $this->makeService($customer, $package, 90357);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Imam Choirul Anam', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id])
            ->assertSuccessful();

        $this->assertSame('90357.00', $service->refresh()->monthly_price);
    }

    public function test_apply_mengoreksi_harga_tanpa_mengganti_paket_yang_tier_nya_sudah_benar(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $samePackageDifferentName = $this->makePackage('110K-TIER', '110K Up to 5M', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Imam Choirul Anam']);
        $service = $this->makeService($customer, $samePackageDifferentName, 90357);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Imam Choirul Anam', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame('110000.00', $service->monthly_price);
        $this->assertSame($samePackageDifferentName->id, $service->internet_package_id);
    }

    public function test_apply_tidak_mengganti_paket_yang_harga_dan_speed_sama_walau_id_beda(): void
    {
        // Regresi temuan nyata: "Net198" dan "SPESIAL 200Mbps-198K" adalah
        // baris katalog BEDA (id beda) tapi harga+speed IDENTIK (198000,
        // 200 Mbps) — skema penamaan beda doang, bukan tier beda. Mengganti
        // id di sini cuma churn, bukan perbaikan.
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $specialNaming = InternetPackage::create([
            'package_code' => 'PK000027', 'name' => 'SPESIAL 200Mbps-198K', 'category' => 'Home',
            'package_group' => 'Basic', 'bandwidth_label' => '200 Mbps', 'download_speed_mbps' => 200,
            'upload_speed_mbps' => 200, 'monthly_price' => 198000,
        ]);
        $this->makePackage('Net198', 'Net198', 198000)->update(['download_speed_mbps' => 200]);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Soiman']);
        $service = $this->makeService($customer, $specialNaming, 198000);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Soiman', 'Paket' => 198000, 'paket ' => 'Net198'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->expectsOutputToContain('0 diubah')
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame('198000.00', $service->monthly_price);
        $this->assertSame($specialNaming->id, $service->internet_package_id);
    }

    public function test_apply_mengganti_paket_walau_harga_kebetulan_sama_tapi_speed_beda(): void
    {
        // Regresi temuan nyata: PK000002 "110K Up to 5M" (3 Mbps) dan NetP110
        // (25 Mbps) sama-sama 110000 — diskriminator harga-saja salah
        // nyimpulkan tier sudah benar padahal speed beda sama sekali.
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $wrongSpeedSamePrice = InternetPackage::create([
            'package_code' => 'PK000002', 'name' => '110K Up to 5M', 'category' => 'Home',
            'package_group' => 'Basic', 'bandwidth_label' => '3 Mbps', 'download_speed_mbps' => 3,
            'upload_speed_mbps' => 3, 'monthly_price' => 110000,
        ]);
        $correctPackage = $this->makePackage('NetP110', 'NetP110', 110000);
        $correctPackage->update(['download_speed_mbps' => 25]);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Tria Mustika Aji']);
        $service = $this->makeService($customer, $wrongSpeedSamePrice, 110000);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Tria Mustika Aji', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame('110000.00', $service->monthly_price);
        $this->assertSame($correctPackage->id, $service->internet_package_id);
    }

    public function test_apply_mensinkronkan_internet_package_id_di_tabel_customers(): void
    {
        // Regresi temuan nyata: `customers.internet_package_id` kolom SENDIRI,
        // duplikat dari `customer_services.internet_package_id` — List &
        // Detail Pelanggan baca dari kolom Customer ini. Lupa sync ini = UI
        // tetap kelihatan paket lama walau customer_service sudah benar.
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $wrongTierPackage = $this->makePackage('130K-TIER', '130K Up to 10M', 130000);
        $correctPackage = $this->makePackage('NetP110', '110K Up to 5M', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Imam Choirul Anam', 'internet_package_id' => $wrongTierPackage->id]);
        $this->makeService($customer, $wrongTierPackage, 90357);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Imam Choirul Anam', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame($correctPackage->id, $customer->refresh()->internet_package_id);
    }

    public function test_apply_mengganti_paket_yang_tier_nya_salah(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $wrongTierPackage = $this->makePackage('130K-TIER', '130K Up to 10M', 130000);
        $correctPackage = $this->makePackage('NetP110', '110K Up to 5M', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Imam Choirul Anam']);
        $service = $this->makeService($customer, $wrongTierPackage, 90357);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Imam Choirul Anam', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame('110000.00', $service->monthly_price);
        $this->assertSame($correctPackage->id, $service->internet_package_id);
    }

    public function test_apply_mengisi_paket_kosong(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $defaultPackage = $this->makePackage('PK000001', 'default', 0);
        $realPackage = $this->makePackage('NetP110', '110K Up to 5M', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Veri Toko']);
        $service = $this->makeService($customer, $defaultPackage, 0);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Veri Toko', 'Paket' => 111000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame('111000.00', $service->monthly_price);
        $this->assertSame($realPackage->id, $service->internet_package_id);
    }

    public function test_nama_ambigu_dilewati(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('Net150', 'Net150', 150000);
        $customerA = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Nyamin']);
        $customerB = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Nyamin']);
        $serviceA = $this->makeService($customerA, $package, 0);
        $serviceB = $this->makeService($customerB, $package, 0);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nyamin', 'Paket' => 150000, 'paket ' => 'Net150'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame('0.00', $serviceA->refresh()->monthly_price);
        $this->assertSame('0.00', $serviceB->refresh()->monthly_price);
    }

    public function test_cid_jadi_kunci_utama_walau_nama_di_excel_beda_dari_db(): void
    {
        // Kasus Caruban: CID di excel pasti, tapi nama ditulis kolektor beda
        // (typo/alias) dari full_name di DB. CID harus tetap match duluan,
        // bukan ikut ke jalur ambigu/"tidak ditemukan" nama.
        $pop = Pop::factory()->create(['name' => 'Caruban']);
        $package = $this->makePackage('NetP110', '110K Up to 5M', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Sulastri', 'cid' => 'I1X13ARQ000001']);
        $service = $this->makeService($customer, $package, 90357);

        $file = $this->writeExcelFixture([
            ['CID' => 'I1X13ARQ000001', 'Nama' => 'sulastri (nama beda tulis kolektor)', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->expectsOutputToContain('1 diubah')
            ->assertSuccessful();

        $this->assertSame('110000.00', $service->refresh()->monthly_price);
    }

    public function test_cid_tidak_ketemu_fallback_ke_nama(): void
    {
        $pop = Pop::factory()->create(['name' => 'Caruban']);
        $package = $this->makePackage('NetP110', '110K Up to 5M', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Agus Setiawan', 'cid' => 'I1X13ARQ000002']);
        $service = $this->makeService($customer, $package, 90357);

        $file = $this->writeExcelFixture([
            ['CID' => 'CID-SALAH-KETIK', 'Nama' => 'Agus Setiawan', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->expectsOutputToContain('1 diubah')
            ->assertSuccessful();

        $this->assertSame('110000.00', $service->refresh()->monthly_price);
    }

    public function test_cid_fallback_suffix_dipakai_kalau_prefix_beda_tapi_nomor_urut_sama(): void
    {
        // Kasus Siman: CID Excel pakai skema prefix LAMA (sebelum CID
        // regenerate ikut Region/POP/Distribusi sekarang), nomor urut
        // "RQ+NNNNNN" di buntutnya tetap sama persis dengan CID sistem
        // sekarang yang prefix-nya beda total.
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Tika Martianasari', 'cid' => 'D1X6BRQ000114']);
        $service = $this->makeService($customer, $package, 90357);

        $file = $this->writeExcelFixture([
            ['CID' => 'D00RQ000114', 'Nama' => 'Tika Martianasari', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->expectsOutputToContain('1 diubah')
            ->assertSuccessful();

        $this->assertSame('110000.00', $service->refresh()->monthly_price);
    }

    /**
     * Temuan Slahung 2026-12-12: nomor urut "RQ000083" dipakai ulang di banyak
     * Region (I1X13ARQ000083 Pop 2, K1X19ARQ000087 Pop 7, dst). Suffix HARUS
     * dicari dalam Pop yang sedang direkonsiliasi saja — pelanggan Region lain
     * dengan nomor urut sama TIDAK boleh tersentuh.
     */
    public function test_cid_fallback_suffix_tidak_menyentuh_pelanggan_pop_lain(): void
    {
        $pop = Pop::factory()->create(['name' => 'Slahung']);
        $otherPop = Pop::factory()->create(['name' => 'Caruban']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        $otherCustomer = Customer::factory()->create(['pop_id' => $otherPop->id, 'full_name' => 'Diyan Saputra', 'cid' => 'I1X13ARQ000083', 'status' => 'active']);
        $otherService = $this->makeService($otherCustomer, $package, 90000);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'E00RQ000083', 'Nama' => 'Diyan Saputra', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('90000.00', $otherService->refresh()->monthly_price);
        $this->assertSame('active', $otherCustomer->refresh()->status);
        $this->assertSame('I1X13ARQ000083', $otherCustomer->cid);
    }

    public function test_cid_fallback_suffix_ketemu_tapi_nama_gak_nyambung_ditolak(): void
    {
        // Suffix "RQ000027" kebetulan sama, tapi pemiliknya beneran beda
        // orang (CID Excel nyasar total, bukan cuma beda prefix skema) —
        // sanity check nama tetap wajib menolak, seperti CID exact-match.
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $package = $this->makePackage('NetP110', 'NetP110', 115000);
        $korbanSalahCid = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Miko Aprilianto', 'cid' => 'D00RQ000027']);
        $service = $this->makeService($korbanSalahCid, $package, 77903);

        $file = $this->writeExcelFixture([
            ['CID' => 'D20RQ000027', 'Nama' => 'Farid Wajdi Ardjono', 'Paket' => 115000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->expectsOutputToContain('1 dilewati')
            ->assertSuccessful();

        $this->assertSame('77903.00', $service->refresh()->monthly_price);
        $this->assertSame($package->id, $service->internet_package_id);
    }

    public function test_cid_fallback_suffix_ambigu_tidak_ditebak(): void
    {
        // Suffix sama jatuh ke 2 pelanggan berbeda (nomor urut sama,
        // kebetulan ada di 2 Region/POP beda prefix) — jangan ditebak
        // salah satu, biarkan gagal dan jatuh ke fallback nama di bawah.
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Kandidat Satu', 'cid' => 'D00RQ000500']);
        Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Kandidat Dua', 'cid' => 'D1X6BRQ000500']);

        $file = $this->writeExcelFixture([
            ['CID' => 'D20RQ000500', 'Nama' => 'Nama Yang Gak Ketemu', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->expectsOutputToContain('1 dilewati')
            ->assertSuccessful();
    }

    public function test_cid_ketemu_tapi_nama_gak_nyambung_ditolak_tidak_menimpa_pelanggan_lain(): void
    {
        // Regresi temuan nyata region Caruban: CID di Excel kolektor "nyasar"
        // (off-by-satu/beda segmen distribusi) ke pelanggan LAIN yang sama
        // sekali gak nyambung namanya ("suyanto peting" di Excel punya CID
        // yang di DB justru kepunyaan "Sudji Pendot"). Command TIDAK BOLEH
        // percaya CID buta — kalau nama gak nyambung sama sekali, harus
        // ditolak (dilewati), bukan nimpa harga/paket pelanggan yang salah.
        $pop = Pop::factory()->create(['name' => 'Caruban']);
        $package = $this->makePackage('NetP110', 'NetP110', 115000);
        $korbanSalahCid = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Sudji Pendot', 'cid' => 'I1X13ARQ000360']);
        $service = $this->makeService($korbanSalahCid, $package, 77903);

        $file = $this->writeExcelFixture([
            ['CID' => 'I1X13ARQ000360', 'Nama' => 'suyanto peting', 'Paket' => 115000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        // Harga/paket Sudji Pendot (korban CID nyasar) TIDAK boleh berubah
        // sama sekali — kalau ini gagal, berarti safety check-nya bolong dan
        // CID yang salah berhasil nimpa data pelanggan yang gak terkait.
        $this->assertSame('77903.00', $service->refresh()->monthly_price);
        $this->assertSame($package->id, $service->internet_package_id);
    }

    public function test_cid_tetap_dipercaya_walau_nama_beda_gaya_tulis_bukan_beda_orang(): void
    {
        // Regresi temuan nyata: "warung-hari-martono" (Excel, pakai strip)
        // vs "Warung Hari Martono" (DB, pakai spasi) itu PELANGGAN YANG
        // SAMA — beda gaya tulis kolektor doang, bukan CID nyasar. Safety
        // check CID jangan sampai menolak kasus beda format kayak ini.
        $pop = Pop::factory()->create(['name' => 'Caruban']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Warung Hari Martono', 'cid' => 'I1X13ARQ000376']);
        $service = $this->makeService($customer, $package, 90000);

        $file = $this->writeExcelFixture([
            ['CID' => 'I1X13ARQ000376', 'Nama' => 'warung-hari-martono', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame('110000.00', $service->refresh()->monthly_price);
    }

    public function test_name_alias_meloloskan_cid_yang_namanya_typo_parah(): void
    {
        // Regresi temuan nyata: "rizka ana" (Excel, typo/singkatan parah)
        // vs "Rizka Fitri Ana" (DB) — CID-nya BENAR pasangannya, tapi typo
        // separah ini gak lolos namaCocokLonggar() yang cuma toleransi beda
        // format/spasi. Reviewer manual yang mastiin lewat name_aliases.
        $pop = Pop::factory()->create(['name' => 'Caruban']);
        $package = $this->makePackage('NetP110', 'NetP110', 115000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Rizka Fitri Ana', 'cid' => 'I1X13ARQ000033']);
        $service = $this->makeService($customer, $package, 90000);

        $file = $this->writeExcelFixture([
            ['CID' => 'I1X13ARQ000033', 'Nama' => 'rizka ana', 'Paket' => 115000, 'paket ' => 'NetP110'],
        ]);
        $config = $this->writeConfigFixture([
            'name_aliases' => ['rizka ana' => 'Rizka Fitri Ana'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame('115000.00', $service->refresh()->monthly_price);
    }

    public function test_header_harga_dan_nama_paket_dipakai_kalau_ada(): void
    {
        // Regresi temuan nyata: region Sambit ganti header filenya jadi
        // "Harga"/"Nama Paket" (ikutin template Caruban) — kolom "Paket"
        // lama malah dipakai buat TEKS speed ("Up to 25 Mbps"), bukan
        // nominal lagi. Command harus baca "Harga", BUKAN "Paket", kalau
        // "Harga" ada — jangan diam-diam jatuh balik ke "Paket" yang
        // isinya udah bukan harga.
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('NetP110', 'NetP110', 111000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Veri Toko']);
        $service = $this->makeService($customer, $package, 90000);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Veri Toko', 'Paket' => 'Up to 25 Mbps', 'Harga' => 111000, 'Nama Paket' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame('111000.00', $service->refresh()->monthly_price);
    }

    public function test_header_dengan_trailing_space_tetap_terbaca(): void
    {
        // Regresi temuan nyata region Caruban: header excel aslinya "Nama
        // Paket " (ADA trailing space), bukan "Nama Paket" persis seperti
        // yang dicek command. Tanpa normalisasi trim di key kolom, lookup
        // array_key_exists('Nama Paket', $row) gagal diam-diam dan $kodeRaw
        // jadi kosong buat SEMUA baris — paket gak pernah kekoreksi walau
        // datanya ADA.
        $pop = Pop::factory()->create(['name' => 'Caruban']);
        $package = $this->makePackage('Net150', 'Net150', 150000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Sulastri']);
        $service = $this->makeService($customer, null, 0);

        $file = $this->writeExcelFixture([
            ['CID' => '', 'Nama' => 'Sulastri', 'Harga' => 150000, 'Paket' => ' Up to 45 Mbps', 'Nama Paket ' => 'Net150'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->expectsOutputToContain('1 diubah')
            ->assertSuccessful();

        $this->assertSame('150000.00', $service->refresh()->monthly_price);
        $this->assertSame($package->id, $service->internet_package_id);
    }

    public function test_fallback_kolom_paket_dipakai_kalau_nama_paket_isinya_teks_speed(): void
    {
        // Regresi temuan nyata region Siman: header `Nama Paket`/`Paket` di
        // file ini TERBALIK dari konvensi Caruban/Sambit — `Nama Paket`
        // isinya teks speed ("Up to 25 Mbps "), kode katalog asli justru di
        // `Paket` ("NetP110"). Command harus coba `Paket` sebagai kode
        // ALTERNATIF begitu `Nama Paket` gak dikenal katalog.
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $defaultPackage = $this->makePackage('PK000001', 'default', 0);
        $realPackage = $this->makePackage('NetP110', '110K Up to 5M', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Nilam Juliana']);
        $service = $this->makeService($customer, $defaultPackage, 0);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nilam Juliana', 'Harga' => 110000, 'Nama Paket' => 'Up to 25 Mbps ', 'Paket' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->expectsOutputToContain('1 diubah')
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame('110000.00', $service->monthly_price);
        $this->assertSame($realPackage->id, $service->internet_package_id);
    }

    public function test_fallback_kolom_paket_tidak_dipakai_kalau_harga_tidak_ada(): void
    {
        // Jangan sampai fallback ini kebawa ke file lama (Sambit) yang
        // kolom `Paket`-nya MEMANG dipakai buat nominal (tanpa `Harga`) —
        // fallback cuma aman kalau `Harga` ADA, supaya `Paket` di situ pasti
        // bukan field nominal.
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Imam Choirul Anam']);
        $service = $this->makeService($customer, $package, 90357);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Imam Choirul Anam', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame('110000.00', $service->refresh()->monthly_price);
    }

    public function test_cid_kosong_tetap_pakai_nama_seperti_sebelumnya(): void
    {
        // Backward-compat: Excel kolektor lama (Sambit) gak punya kolom CID
        // sama sekali — fixture ini sengaja gak kirim key 'CID'.
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('NetP110', '110K Up to 5M', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Imam Choirul Anam']);
        $service = $this->makeService($customer, $package, 90357);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Imam Choirul Anam', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->expectsOutputToContain('1 diubah')
            ->assertSuccessful();

        $this->assertSame('110000.00', $service->refresh()->monthly_price);
    }

    public function test_idempotent_jalan_dua_kali(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('NetP110', '110K Up to 5M', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Imam Choirul Anam']);
        $service = $this->makeService($customer, $package, 90357);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Imam Choirul Anam', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();
        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->expectsOutputToContain('0 diubah')
            ->assertSuccessful();

        $this->assertSame('110000.00', $service->refresh()->monthly_price);
    }

    public function test_config_alias_dan_skip_names_dipakai(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('Net150', 'Net150', 150000);
        $aliasedCustomer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Rini']);
        $aliasedService = $this->makeService($aliasedCustomer, $package, 0);
        $skippedCustomer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Smp 3 Sambit']);
        $skippedService = $this->makeService($skippedCustomer, null, 0);

        $config = $this->writeConfigFixture([
            'name_aliases' => ['Rini (migrasi)' => 'Rini'],
            'skip_names' => ['Smp 3 Sambit (migrasi)'],
        ]);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Rini (migrasi)', 'Paket' => 150000, 'paket ' => 'Net150'],
            ['Nama' => 'Smp 3 Sambit (migrasi)', 'Paket' => 999999, 'paket ' => '999M'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame('150000.00', $aliasedService->refresh()->monthly_price);
        $this->assertSame('0.00', $skippedService->refresh()->monthly_price);
    }

    public function test_pop_name_dipakai_kalau_pop_id_kosong(): void
    {
        $pop = Pop::factory()->create(['name' => 'Jetis']);
        $package = $this->makePackage('NetP110', '110K Up to 5M', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Budi Santoso']);
        $service = $this->makeService($customer, $package, 90357);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Budi Santoso', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-name' => 'Jetis', '--apply' => true])
            ->assertSuccessful();

        $this->assertSame('110000.00', $service->refresh()->monthly_price);
    }

    public function test_apply_mengoreksi_invoice_bulanan_belum_dibayar_yang_kebentuk_duluan_pakai_harga_lama(): void
    {
        // Regresi temuan nyata: `billing:generate-monthly-invoices` jalan
        // sendiri lewat scheduler, bisa bersamaan dengan command ini —
        // invoice BULANAN sempat kebentuk duluan pakai monthly_price yang
        // belum dibetulkan. Satu command ini harus ikut membetulkannya,
        // supaya end user tidak perlu jalanin command kedua.
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Imam Choirul Anam']);
        $service = $this->makeService($customer, $package, 90357);
        $invoice = $this->makeInvoice($customer, $service, '2026-11', 90357);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Imam Choirul Anam', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        $invoice->refresh();
        $this->assertSame('110000.00', $invoice->subtotal);
        $this->assertSame('110000.00', $invoice->total_amount);
        $this->assertSame(1, $invoice->items()->count());
    }

    public function test_apply_tidak_menyentuh_invoice_yang_sudah_dibayar_sebagian(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Imam Choirul Anam']);
        $service = $this->makeService($customer, $package, 90357);
        $invoice = $this->makeInvoice($customer, $service, '2026-11', 90357, 'sebagian', 50000);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Imam Choirul Anam', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame('90357.00', $invoice->refresh()->total_amount);
    }

    /**
     * `manual_overrides` (2026-11-02, migrasi skala besar) — nama yang gak
     * bisa dicocokkan otomatis dari Excel (ambigu/typo parah) tetap lewat
     * command ini via CID, jalur koreksi NON-PRORATE yang sama dengan baris
     * Excel — bukan lewat "Ganti Paket" UI (`CustomerPackageService::change()`)
     * yang bakal reprorate invoice periode berjalan kalau sudah terbit.
     */
    public function test_manual_override_mengoreksi_paket_dan_harga_lewat_cid(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $target = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Smp 3 Sambit', 'cid' => 'G00RQ000024']);
        $service = $this->makeService($customer, null, 46200);

        // Excel-nya sengaja gak punya baris buat pelanggan ini — ini persis
        // kasus yang perlu manual_overrides (nama ambigu/gak ketemu otomatis).
        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain Yang Gak Relevan', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_overrides' => ['G00RQ000024' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->expectsOutputToContain('1 diubah')
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame($target->id, $service->internet_package_id);
        $this->assertSame('110000.00', $service->monthly_price);
        $this->assertSame($target->id, $customer->fresh()->internet_package_id);
    }

    public function test_manual_override_membetulkan_invoice_stale_tanpa_prorate(): void
    {
        // Jebakan yang harus dihindari: `CustomerPackageService::change()`
        // (tombol "Ganti Paket") bakal MEMBLEND hari-lama+hari-baru kalau
        // invoice periode berjalan sudah terbit — benar untuk event ganti
        // paket sungguhan, SALAH untuk koreksi data migrasi (pelanggan gak
        // pernah beneran pakai paket lama yang salah itu). manual_overrides
        // harus timpa FULL ke harga target, bukan blend.
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $wrongPackage = $this->makePackage('SALAH-MIGRASI', 'Paket Salah Migrasi', 46200);
        $target = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Smp 3 Sambit', 'cid' => 'G00RQ000024']);
        $service = $this->makeService($customer, $wrongPackage, 46200);
        $invoice = $this->makeInvoice($customer, $service, now()->format('Y-m'), 46200);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain Yang Gak Relevan', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_overrides' => ['G00RQ000024' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->assertSuccessful();

        $invoice->refresh();
        // FULL 110000 — bukan blend proporsional hari lama (46200) + hari
        // baru (110000) seperti yang dihasilkan CustomerPackageService::change().
        $this->assertSame('110000.00', $invoice->total_amount);
        $this->assertSame($target->id, $invoice->internet_package_id);
    }

    public function test_manual_override_cid_tidak_ditemukan_dilewati(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        // Pelanggan lain yang sudah cocok, biar baris Excel-nya TIDAK ikut
        // ke "dilewati" — supaya hitungan "dilewati" isinya murni dari
        // manual_overrides yang CID-nya gak ketemu.
        $sudahCocok = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Sudah Cocok']);
        $this->makeService($sudahCocok, $package, 110000);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Sudah Cocok', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_overrides' => ['CID-TIDAK-ADA' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->expectsOutputToContain('1 dilewati')
            ->assertSuccessful();
    }

    public function test_manual_override_cid_prefix_beda_tapi_nomor_urut_sama_tetap_kepasang(): void
    {
        // Regresi nyata Siman 2026-12-04: config ditulis pakai CID lama
        // ('D00RQ000030'), sistem sudah regenerate prefix jadi
        // 'D1X6ARQ000030'. Match persis gagal diam-diam — override TIDAK
        // kepasang sama sekali (436 dari 862 manual_overrides Siman gagal
        // kena gara-gara ini). Harus tetap kepasang lewat fallback suffix
        // "RQ…", sama seperti baris Excel biasa.
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $target = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Agus Suyanto', 'cid' => 'D1X6BRQ000030']);
        $service = $this->makeService($customer, null, 46200);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain Yang Gak Relevan', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_overrides' => ['D00RQ000030' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->expectsOutputToContain('1 diubah')
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame($target->id, $service->internet_package_id);
        $this->assertSame('110000.00', $service->monthly_price);
    }

    public function test_manual_override_cid_suffix_ambigu_tidak_ditebak(): void
    {
        // Suffix sama jatuh ke 2 pelanggan (prefix beda) — jangan ditebak
        // salah satu, tetap dilewati dan dilaporkan, sama seperti baris Excel.
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Kandidat Satu', 'cid' => 'D00RQ000777']);
        Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Kandidat Dua', 'cid' => 'D1X6BRQ000777']);
        $sudahCocok = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Sudah Cocok']);
        $this->makeService($sudahCocok, $package, 110000);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Sudah Cocok', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_overrides' => ['D20RQ000777' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->expectsOutputToContain('1 dilewati')
            ->assertSuccessful();
    }

    public function test_manual_override_kode_paket_tidak_dikenal_dilewati(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Smp 3 Sambit', 'cid' => 'G00RQ000024']);
        $service = $this->makeService($customer, null, 46200);
        $sudahCocok = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Sudah Cocok']);
        $this->makeService($sudahCocok, $package, 110000);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Sudah Cocok', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_overrides' => ['G00RQ000024' => 'KodeGakAda'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->expectsOutputToContain('1 dilewati')
            ->assertSuccessful();

        $this->assertSame('46200.00', $service->refresh()->monthly_price);
    }

    /**
     * `--terminate-missing` (opt-in, default OFF) — pelanggan di Pop yang
     * sama tapi TIDAK ada baris Excel-nya dianggap sudah putus langganan
     * (Excel = sumber kebenaran terbaru). Status "modem belum diambil"
     * muncul otomatis lewat jalur terminate resmi, tanpa command kedua.
     */
    public function test_terminate_missing_memutus_pelanggan_yang_tidak_ada_di_excel(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('NetP110', '110K Up to 5M', 110000);
        $diExcel = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Imam Choirul Anam', 'status' => 'active']);
        $this->makeService($diExcel, $package, 90357);
        $tidakDiExcel = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Lama', 'status' => 'active']);
        $this->makeService($tidakDiExcel, $package, 90357);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Imam Choirul Anam', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('active', $diExcel->refresh()->status);
        $this->assertSame('terminated', $tidakDiExcel->refresh()->status);

        $reason = CustomerTerminationReason::where('name', 'Rekonsiliasi Data Excel')->first();
        $this->assertNotNull($reason);
        $this->assertSame($reason->id, $tidakDiExcel->termination_reason_id);
    }

    public function test_terminate_missing_tidak_memutus_nama_ambigu_atau_skip_names(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $package = $this->makePackage('Net150', 'Net150', 150000);
        $ambigu1 = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Nyamin', 'status' => 'active']);
        $ambigu2 = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Nyamin', 'status' => 'active']);
        $this->makeService($ambigu1, $package, 0);
        $this->makeService($ambigu2, $package, 0);
        $diskip = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Smp 3 Sambit', 'status' => 'active']);
        $this->makeService($diskip, null, 0);
        $actor = User::factory()->create();

        $config = $this->writeConfigFixture([
            'skip_names' => ['Smp 3 Sambit'],
        ]);
        $file = $this->writeExcelFixture([
            ['Nama' => 'Nyamin', 'Paket' => 150000, 'paket ' => 'Net150'],
            ['Nama' => 'Smp 3 Sambit', 'Paket' => 999999, 'paket ' => '999M'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('active', $ambigu1->refresh()->status);
        $this->assertSame('active', $ambigu2->refresh()->status);
        $this->assertSame('active', $diskip->refresh()->status);
    }

    public function test_terminate_missing_tidak_memutus_pelanggan_manual_override(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $target = $this->makePackage('NetP110', 'NetP110', 110000);
        $overrideCustomer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Smp 3 Sambit', 'cid' => 'G00RQ000024', 'status' => 'active']);
        $this->makeService($overrideCustomer, null, 46200);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain Yang Gak Relevan', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_overrides' => ['G00RQ000024' => 'NetP110'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('active', $overrideCustomer->refresh()->status);
    }

    public function test_terminate_missing_tidak_menyentuh_pelanggan_pop_lain(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $popLain = Pop::factory()->create(['name' => 'Jetis']);
        $diPopLain = Customer::factory()->create(['pop_id' => $popLain->id, 'full_name' => 'Pelanggan Pop Lain', 'status' => 'active']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('active', $diPopLain->refresh()->status);
    }

    public function test_terminate_missing_dry_run_tidak_menulis_db(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $tidakDiExcel = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Lama', 'status' => 'active']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => $actor->id,
        ])->assertSuccessful();

        $this->assertSame('active', $tidakDiExcel->refresh()->status);
        $this->assertNull(CustomerTerminationReason::where('name', 'Rekonsiliasi Data Excel')->first());
    }

    public function test_terminate_missing_tanpa_actor_id_gagal(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $tidakDiExcel = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Lama', 'status' => 'active']);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--apply' => true,
        ])->assertFailed();

        $this->assertSame('active', $tidakDiExcel->refresh()->status);
    }

    public function test_terminate_missing_actor_id_tidak_valid_gagal(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $tidakDiExcel = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Lama', 'status' => 'active']);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => 999999, '--apply' => true,
        ])->assertFailed();

        $this->assertSame('active', $tidakDiExcel->refresh()->status);
    }

    /**
     * Regresi 2026-11-23 (Siman): rekap kolektor disusun SEBELUM pasang baru
     * bulan berjalan, jadi 17 pelanggan yang aktif 3–19 Nov ikut diputus
     * `--terminate-missing` cuma karena belum sempat ditulis di Excel.
     */
    public function test_terminate_missing_tidak_memutus_pelanggan_yang_aktif_setelah_tanggal_rekap(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $package = $this->makePackage('Net165', 'Net165', 165000);
        $pasangBaru = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Samuri', 'status' => 'active']);
        $this->makeService($pasangBaru, $package, 165000)->update(['activation_date' => '2026-11-04']);
        $pelangganLama = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Lama', 'status' => 'active']);
        $this->makeService($pelangganLama, $package, 165000)->update(['activation_date' => '2025-01-10']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('active', $pasangBaru->refresh()->status, 'Pasang baru setelah rekap disusun tidak boleh diputus.');
        $this->assertSame('terminated', $pelangganLama->refresh()->status);
    }

    /**
     * Regresi 2026-11-23 (Siman): pelanggan yang ditagih di luar rekap
     * kolektor (mis. "Kos The Cozy" D1X6CRQ001247) tidak punya baris Excel —
     * `keep_cids` di config melindunginya dari `--terminate-missing`.
     */
    public function test_terminate_missing_tidak_memutus_pelanggan_di_keep_cids(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $dilindungi = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Duta Mahardika', 'cid' => 'D1X6CRQ001247', 'status' => 'active']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);
        $config = $this->writeConfigFixture([
            'keep_cids' => ['D1X6CRQ001247'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('active', $dilindungi->refresh()->status);
    }

    public function test_terminate_missing_tidak_memutus_pelanggan_di_keep_cids_walau_prefix_beda(): void
    {
        // Sama seperti manual_overrides/manual_terminate_cids: keep_cids
        // ditulis pakai CID lama, sistem sudah regenerate prefix-nya.
        // Perbandingan exact string gagal diam-diam dan pelanggannya malah
        // ikut diputus --terminate-missing walau admin sudah bilang jangan.
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $dilindungi = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Duta Mahardika', 'cid' => 'D1X6CRQ001247', 'status' => 'active']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);
        $config = $this->writeConfigFixture([
            'keep_cids' => ['D00RQ001247'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('active', $dilindungi->refresh()->status);
    }

    /**
     * Regresi 2026-11-23: pelanggan Bisnis ditagih di luar rekap kolektor
     * (Siman "Taman Jatimori"), "tidak ada di Excel" bukan bukti berhenti.
     */
    public function test_terminate_missing_tidak_memutus_pelanggan_bisnis(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $bisnis = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Taman Jatimori', 'customer_type' => 'BISNIS', 'status' => 'active']);
        $rumahan = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Lama', 'customer_type' => 'RUMAHAN', 'status' => 'active']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('active', $bisnis->refresh()->status);
        $this->assertSame('terminated', $rumahan->refresh()->status);
    }

    /**
     * Regresi 2026-11-23: baris "Devy Ratna Ariestasari" di Excel Siman
     * kolomnya bergeser (Harga = "pijeran") — dulu dibuang diam-diam, lalu
     * pelanggannya diputus `--terminate-missing` padahal ada di rekap.
     */
    public function test_baris_excel_rusak_tetap_dianggap_ada_dan_tidak_dikoreksi(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Devy Ratna Ariestasari', 'cid' => 'D1X6BRQ000070', 'status' => 'active']);
        $service = $this->makeService($customer, $package, 122500);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'D00RQ000070', 'Nama' => 'Devy Ratna Ariestasari ', 'Harga' => 'pijeran', 'Nama Paket' => '122500'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])
            ->expectsOutputToContain('baris Excel rusak')
            ->assertSuccessful();

        $this->assertSame('active', $customer->refresh()->status);
        $this->assertEquals(122500, (float) $service->refresh()->monthly_price, 'Harga dari baris rusak tidak boleh dipakai mengoreksi.');
    }

    /**
     * Regresi 2026-11-23: "Sulastri Doplang" tercatat di sheet DEAKTIVASI
     * tapi barisnya di sheet tagihan belum dicoret — dulu tetap aktif
     * karena cuma sheet pertama yang dibaca.
     */
    public function test_sheet_deaktivasi_memutus_pelanggan_walau_masih_ada_di_sheet_tagihan(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $package = $this->makePackage('Net165', 'Net165', 165000);
        $sulastri = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Sulastri Doplang', 'cid' => 'D1X6CRQ001203', 'status' => 'active']);
        $this->makeService($sulastri, $package, 165000);
        $cidNyasar = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Orang Lain Sama Sekali', 'cid' => 'D1X6CRQ001204', 'status' => 'active']);
        $actor = User::factory()->create();

        $path = storage_path('framework/testing/reconcile-'.uniqid().'.xlsx');
        $this->tempFiles[] = $path;
        $writer = SimpleExcelWriter::create($path);
        $writer->nameCurrentSheet('Tagihan pelanggan');
        $writer->addRow(['CID' => 'D1X6CRQ001203', 'Nama' => 'Sulastri Doplang', 'Harga' => 165000, 'Nama Paket' => 'Net165']);
        $writer->addNewSheetAndMakeItCurrent('DEAKTIVASI ');
        $writer->noHeaderRow();
        $writer->addRow([740, 'D1X6CRQ001203', 'Sulastri Doplang', 'Perumahan Amira']);
        $writer->addRow([741, 'connexa', 'D1X6CRQ001204', 'Nama Yang Gak Nyambung', '-']);
        $writer->close();

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $path, '--pop-id' => $pop->id, '--terminated-at' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])
            ->expectsOutputToContain('[DEAKTIVASI] D1X6CRQ001204')
            ->assertSuccessful();

        $this->assertSame('terminated', $sulastri->refresh()->status);
        $this->assertSame('active', $cidNyasar->refresh()->status, 'CID DEAKTIVASI yang namanya gak nyambung tidak boleh memutus pelanggan lain.');
    }

    public function test_terminate_missing_tanpa_rekap_date_gagal(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $tidakDiExcel = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Lama', 'status' => 'active']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--actor-id' => $actor->id, '--apply' => true,
        ])->assertFailed();

        $this->assertSame('active', $tidakDiExcel->refresh()->status);
    }

    public function test_tanpa_flag_terminate_missing_pelanggan_luar_excel_tidak_berubah(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $tidakDiExcel = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Lama', 'status' => 'active']);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame('active', $tidakDiExcel->refresh()->status);
    }

    /**
     * `manual_terminate_cids` (kasus Siman) — kebalikan `--terminate-missing`:
     * pelanggan DIPUTUS walau baris Excel-nya ADA, karena admin tahu dari
     * lapangan dia sudah berhenti (rekap kolektor basi, belum dicoret).
     */
    public function test_manual_terminate_cids_memutus_pelanggan_walau_ada_di_excel(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Yoyok Priyo Handoko', 'cid' => 'D1X6ARQ000997', 'status' => 'active']);
        $this->makeService($customer, $package, 110000);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'D1X6ARQ000997', 'Nama' => 'Yoyok Priyo Handoko', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_terminate_cids' => ['D1X6ARQ000997'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminated-at' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->expectsOutputToContain('1 diputus langganan')
            ->assertSuccessful();

        $this->assertSame('terminated', $customer->refresh()->status);
        $reason = CustomerTerminationReason::where('name', 'Rekonsiliasi Data Excel')->first();
        $this->assertNotNull($reason);
        $this->assertSame($reason->id, $customer->termination_reason_id);
    }

    public function test_manual_terminate_cids_dry_run_tidak_menulis_db(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Yoyok Priyo Handoko', 'cid' => 'D1X6ARQ000997', 'status' => 'active']);
        $this->makeService($customer, null, 110000);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_terminate_cids' => ['D1X6ARQ000997'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminated-at' => '2026-11-01', '--actor-id' => $actor->id,
        ])->expectsOutputToContain('1 diputus langganan')
            ->assertSuccessful();

        $this->assertSame('active', $customer->refresh()->status);
        $this->assertNull(CustomerTerminationReason::where('name', 'Rekonsiliasi Data Excel')->first());
    }

    /**
     * Temuan Slahung 2026-12-12: 7 CID di manual_terminate_cids tidak ada di DB
     * (sudah dicoret), tapi dulu selalu masuk tabel "Dilewati (butuh review)"
     * tiap run → pertanyaan yang sama berulang. Sekarang dianggap sudah putus.
     */
    public function test_manual_terminate_cids_tidak_ada_di_db_tidak_masuk_dilewati(): void
    {
        $pop = Pop::factory()->create(['name' => 'Slahung']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_terminate_cids' => ['E00RQ000083'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminated-at' => '2026-11-30', '--actor-id' => $actor->id,
        ])->expectsOutputToContain('dianggap sudah putus')
            ->doesntExpectOutputToContain('tidak ditemukan di Region yang dipilih')
            ->assertSuccessful();
    }

    public function test_manual_terminate_cids_sudah_terminated_tidak_diulang(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Sudah Putus', 'cid' => 'D1X6ARQ000998', 'status' => 'terminated']);
        $this->makeService($customer, null, 0);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_terminate_cids' => ['D1X6ARQ000998'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminated-at' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->expectsOutputToContain('0 diputus langganan')
            ->assertSuccessful();

        $this->assertSame('terminated', $customer->refresh()->status);
    }

    public function test_manual_terminate_cids_cid_prefix_beda_tapi_nomor_urut_sama_tetap_memutus(): void
    {
        // Sama seperti manual_overrides: config memutus CID lama
        // ('D00RQ000997'), sistem sudah regenerate prefix jadi
        // 'D1X6ARQ000997' — tetap harus memutus lewat fallback suffix.
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Yoyok Priyo Handoko', 'cid' => 'D1X6ARQ000997', 'status' => 'active']);
        $this->makeService($customer, $package, 110000);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'D1X6ARQ000997', 'Nama' => 'Yoyok Priyo Handoko', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_terminate_cids' => ['D00RQ000997'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminated-at' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->expectsOutputToContain('1 diputus langganan')
            ->assertSuccessful();

        $this->assertSame('terminated', $customer->refresh()->status);
    }

    public function test_manual_terminate_cids_cid_tidak_ditemukan_dilewati(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([]);
        $config = $this->writeConfigFixture([
            'manual_terminate_cids' => ['CID-TIDAK-ADA'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminated-at' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->expectsOutputToContain('dianggap sudah putus')
            ->doesntExpectOutputToContain('1 dilewati')
            ->assertSuccessful();
    }

    public function test_manual_terminate_cids_tanpa_actor_id_gagal(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Yoyok Priyo Handoko', 'cid' => 'D1X6ARQ000997', 'status' => 'active']);
        $this->makeService($customer, null, 110000);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_terminate_cids' => ['D1X6ARQ000997'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true,
        ])->assertFailed();

        $this->assertSame('active', $customer->refresh()->status);
    }

    public function test_terminate_missing_reason_tidak_duplikat_kalau_jalan_dua_kali(): void
    {
        $pop = Pop::factory()->create(['name' => 'Sambit']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);

        $customer1 = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Satu', 'status' => 'active']);
        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $customer2 = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Dua', 'status' => 'active']);
        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--rekap-date' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('terminated', $customer1->refresh()->status);
        $this->assertSame('terminated', $customer2->refresh()->status);
        $this->assertSame(1, CustomerTerminationReason::where('name', 'Rekonsiliasi Data Excel')->count());
    }

    /**
     * Regresi 2026-12-01 (dev DB Caruban/Siman): 129 pelanggan diputus
     * command ini mendapat `terminated_at` = JAM COMMAND DIJALANKAN — churn
     * Desember melonjak di Rapor Region padahal mereka putus sebelum rekap
     * November disusun. `--terminate-missing` = "tidak ada di rekap per
     * tanggal rekap", jadi tanggal putusnya = `--rekap-date`.
     */
    public function test_terminate_missing_mengisi_terminated_at_dengan_tanggal_rekap_bukan_waktu_command_jalan(): void
    {
        $this->travelTo('2026-12-01 08:55:00');
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $tidakDiExcel = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Lama', 'status' => 'active']);
        $this->makeService($tidakDiExcel, null, 100000);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--rekap-date' => '2026-11-20', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('terminated', $tidakDiExcel->refresh()->status);
        $this->assertSame('2026-11-20', $tidakDiExcel->terminated_at?->toDateString());
    }

    public function test_terminated_at_eksplisit_menang_atas_rekap_date(): void
    {
        $this->travelTo('2026-12-01 08:55:00');
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $tidakDiExcel = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Lama', 'status' => 'active']);
        $this->makeService($tidakDiExcel, null, 100000);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['Nama' => 'Nama Lain', 'Paket' => 50000, 'paket ' => 'TidakAda'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--terminate-missing' => true, '--rekap-date' => '2026-11-20',
            '--terminated-at' => '2026-11-05', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('2026-11-05', $tidakDiExcel->refresh()->terminated_at?->toDateString());
    }

    /**
     * manual_terminate_cids / sheet DEAKTIVASI tidak punya tanggal rekap.
     * Dulu diam-diam pakai "sekarang" — sekarang wajib eksplisit, gagal di
     * awal (sebelum ada yang diputus) kalau tidak diisi.
     */
    public function test_manual_terminate_tanpa_tanggal_putus_gagal_dan_tidak_memutus_siapa_pun(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Yoyok Priyo Handoko', 'cid' => 'D1X6ARQ000997', 'status' => 'active']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'D1X6ARQ000997', 'Nama' => 'Yoyok Priyo Handoko', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);
        $config = $this->writeConfigFixture(['manual_terminate_cids' => ['D1X6ARQ000997']]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--actor-id' => $actor->id, '--apply' => true,
        ])->expectsOutputToContain('--terminated-at')
            ->assertFailed();

        $this->assertSame('active', $customer->refresh()->status);
    }

    public function test_manual_terminate_memakai_terminated_at_dan_melewati_pelanggan_yang_aktif_setelahnya(): void
    {
        $this->travelTo('2026-12-01 08:55:00');
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $package = $this->makePackage('NetP110', 'NetP110', 110000);
        $lama = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Yoyok Priyo Handoko', 'cid' => 'D1X6ARQ000997', 'status' => 'active']);
        $this->makeService($lama, $package, 110000)->update(['activation_date' => '2025-01-10']);
        $baru = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pasang Baru', 'cid' => 'D1X6ARQ000998', 'status' => 'active']);
        $this->makeService($baru, $package, 110000)->update(['activation_date' => '2026-11-25']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'D1X6ARQ000997', 'Nama' => 'Yoyok Priyo Handoko', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);
        $config = $this->writeConfigFixture(['manual_terminate_cids' => ['D1X6ARQ000997', 'D1X6ARQ000998']]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminated-at' => '2026-11-10', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('2026-11-10', $lama->refresh()->terminated_at?->toDateString());
        $this->assertSame('active', $baru->refresh()->status, 'Aktif 25 Nov tidak mungkin putus 10 Nov — dilewati, bukan diputus dengan tanggal mustahil.');
    }

    public function test_terminated_at_di_masa_depan_ditolak(): void
    {
        $this->travelTo('2026-12-01 08:55:00');
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Yoyok Priyo Handoko', 'cid' => 'D1X6ARQ000997', 'status' => 'active']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'D1X6ARQ000997', 'Nama' => 'Yoyok Priyo Handoko', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);
        $config = $this->writeConfigFixture(['manual_terminate_cids' => ['D1X6ARQ000997']]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminated-at' => '2026-12-15', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertFailed();

        $this->assertSame('active', $customer->refresh()->status);
    }

    /**
     * Tiap pelanggan manual berhenti di tanggal berbeda — satu
     * `--terminated-at` untuk semua memaksa admin memukul rata. Config boleh
     * berbentuk peta CID → tanggal; tanpa --terminated-at pun jalan.
     */
    public function test_manual_terminate_cids_bentuk_peta_memakai_tanggal_per_cid(): void
    {
        $this->travelTo('2026-12-01 08:55:00');
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $a = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Yoyok Priyo Handoko', 'cid' => 'D1X6ARQ000997', 'status' => 'active']);
        $b = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Sulastri Doplang', 'cid' => 'D1X6CRQ001203', 'status' => 'active']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'D1X6ARQ000997', 'Nama' => 'Yoyok Priyo Handoko', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);
        $config = $this->writeConfigFixture(['manual_terminate_cids' => [
            'D1X6ARQ000997' => '2026-05-21',
            'D1X6CRQ001203' => '2026-10-03',
        ]]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('2026-05-21', $a->refresh()->terminated_at?->toDateString());
        $this->assertSame('2026-10-03', $b->refresh()->terminated_at?->toDateString());
    }

    public function test_tanggal_per_cid_menang_atas_terminated_at_global(): void
    {
        $this->travelTo('2026-12-01 08:55:00');
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $a = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Yoyok Priyo Handoko', 'cid' => 'D1X6ARQ000997', 'status' => 'active']);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'D1X6ARQ000997', 'Nama' => 'Yoyok Priyo Handoko', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);
        $config = $this->writeConfigFixture(['manual_terminate_cids' => ['D1X6ARQ000997' => '2026-05-21']]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminated-at' => '2026-11-01', '--actor-id' => $actor->id, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame('2026-05-21', $a->refresh()->terminated_at?->toDateString());
    }

    public function test_tanggal_per_cid_tidak_valid_atau_masa_depan_menggagalkan_command_sebelum_ada_yang_diputus(): void
    {
        $this->travelTo('2026-12-01 08:55:00');
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $a = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Yoyok Priyo Handoko', 'cid' => 'D1X6ARQ000997', 'status' => 'active']);
        $actor = User::factory()->create();
        $file = $this->writeExcelFixture([
            ['CID' => 'D1X6ARQ000997', 'Nama' => 'Yoyok Priyo Handoko', 'Paket' => 110000, 'paket ' => 'NetP110'],
        ]);

        foreach (['21/05/2026', '2026-12-31'] as $tanggalSalah) {
            $config = $this->writeConfigFixture(['manual_terminate_cids' => ['D1X6ARQ000997' => $tanggalSalah]]);

            $this->artisan('app:customer-package-reconcile-excel', [
                'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--actor-id' => $actor->id, '--apply' => true,
            ])->expectsOutputToContain('D1X6ARQ000997')
                ->assertFailed();

            $this->assertSame('active', $a->refresh()->status, "Tanggal {$tanggalSalah} harus ditolak.");
        }
    }

    /**
     * Jalur form Putus Langganan (CustomerTerminationController) tidak
     * berubah: tanpa tanggal efektif = sekarang.
     */
    public function test_service_terminate_tanpa_tanggal_efektif_tetap_sekarang(): void
    {
        $this->travelTo('2026-12-01 08:55:00');
        $customer = Customer::factory()->create(['status' => 'active']);
        $reason = CustomerTerminationReason::create(['name' => 'Pindah Rumah', 'default_penalty_amount' => 0, 'is_active' => true]);
        $actor = User::factory()->create();

        app(CustomerTerminationService::class)->terminate($customer, [
            'termination_reason_id' => $reason->id,
            'penalty_amount' => 0,
        ], $actor->id);

        $this->assertSame('2026-12-01 08:55:00', $customer->refresh()->terminated_at?->format('Y-m-d H:i:s'));
    }

    /**
     * Temuan nyata Slahung 2026-12-03: Excel tulis "NetP110" (kadang "Net
     * P110" pakai spasi) tapi harga 120000. Mode lama cocokkan kode persis →
     * pelanggan dapat NetP110 (110k) padahal ditagih 120k. Dengan
     * `package_by_excel_price`, paket = keluarga kode + harga → NetP110H.
     */
    public function test_package_by_excel_price_memilih_varian_keluarga_sesuai_harga(): void
    {
        $pop = Pop::factory()->create(['name' => 'Slahung']);
        $legacy = $this->makePackage('PK000002', 'Paket 120rb-25mbps', 120000);
        $this->makePackage('NetP110', 'NetP110', 110000);
        $this->makePackage('NetP110D', 'NetP110D', 100000);
        $netP110H = $this->makePackage('NetP110H', 'NetP110H', 120000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Ucik Widiyati']);
        $service = $this->makeService($customer, $legacy, 38710);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Ucik Widiyati', 'Harga' => 120000, 'Nama Paket' => 'Net P110'],
        ]);
        $config = $this->writeConfigFixture(['package_by_excel_price' => true]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame($netP110H->id, $service->internet_package_id);
        $this->assertSame('120000.00', $service->monthly_price);
    }

    public function test_package_by_excel_price_mengganti_paket_legacy_walau_harga_dan_speed_sama(): void
    {
        $pop = Pop::factory()->create(['name' => 'Slahung']);
        $legacy = $this->makePackage('PK000035', 'NEW 35 Mbps (138K)', 138000);
        $net138 = $this->makePackage('Net138', 'Net138', 138000);
        $this->makePackage('Net138B', 'Net138B', 138000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Lasmi Wates']);
        $service = $this->makeService($customer, $legacy, 138000);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Lasmi Wates', 'Harga' => 138000, 'Nama Paket' => 'Net138'],
        ]);
        $config = $this->writeConfigFixture(['package_by_excel_price' => true]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame($net138->id, $service->refresh()->internet_package_id);
    }

    public function test_package_by_excel_price_tanpa_varian_seharga_itu_dilaporkan_dan_tidak_disentuh(): void
    {
        $pop = Pop::factory()->create(['name' => 'Slahung']);
        $legacy = $this->makePackage('PK000010', '120K Up to 14M', 120000);
        $this->makePackage('Net138', 'Net138', 138000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Kuswadi']);
        $service = $this->makeService($customer, $legacy, 120000);

        $file = $this->writeExcelFixture([
            ['Nama' => 'Kuswadi', 'Harga' => 120000, 'Nama Paket' => 'Net 138'],
        ]);
        $config = $this->writeConfigFixture(['package_by_excel_price' => true]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->expectsOutputToContain("tidak ada varian paket 'Net138'")
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame($legacy->id, $service->internet_package_id);
        $this->assertSame('120000.00', $service->monthly_price);
    }

    /**
     * Temuan nyata Caruban NOV 2026: 26 baris Excel kolom "Nama Paket"-nya
     * kosong (cuma Harga). Dulu paket legacy yang salah ("100k Up to 10M"
     * hasil tabrakan kode PK000007 lintas region) dibiarkan — cuma harganya
     * yang dibetulkan. `empty_code_price_map` = peta harga → kode hasil review.
     */
    public function test_kode_paket_kosong_ditentukan_dari_harga_lewat_empty_code_price_map(): void
    {
        $pop = Pop::factory()->create(['name' => 'Caruban']);
        $legacy = $this->makePackage('PK000007', '100k Up to 10M', 100000);
        $netP110 = $this->makePackage('NetP110', 'NetP110', 110000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'cid' => 'I1X13ARQ000254', 'full_name' => 'Sutrisno']);
        $service = $this->makeService($customer, $legacy, 107581);

        $file = $this->writeExcelFixture([
            ['CID' => 'I1X13ARQ000254', 'Nama' => 'sutrisno', 'Harga' => 115000, 'Paket' => 'Up to 35 Mbps', 'Nama Paket ' => ''],
        ]);
        $config = $this->writeConfigFixture(['empty_code_price_map' => ['115000' => 'NetP110']]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame($netP110->id, $service->internet_package_id);
        $this->assertSame('115000.00', $service->monthly_price);
        $this->assertSame($netP110->id, $customer->refresh()->internet_package_id);
    }

    public function test_kode_paket_kosong_dan_harga_tidak_ada_di_peta_dilaporkan_paket_tidak_ditebak(): void
    {
        $pop = Pop::factory()->create(['name' => 'Caruban']);
        $legacy = $this->makePackage('PK000007', '100k Up to 10M', 100000);
        $this->makePackage('Net150', 'Net150', 150000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'cid' => 'I1X13ARQ000254', 'full_name' => 'Sutrisno']);
        $service = $this->makeService($customer, $legacy, 107581);

        $file = $this->writeExcelFixture([
            ['CID' => 'I1X13ARQ000254', 'Nama' => 'sutrisno', 'Harga' => 175000, 'Nama Paket' => ''],
        ]);
        $config = $this->writeConfigFixture(['empty_code_price_map' => ['150000' => 'Net150']]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->expectsOutputToContain('tidak ada di empty_code_price_map')
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame($legacy->id, $service->internet_package_id);
        $this->assertSame('107581.00', $service->monthly_price);
    }

    /**
     * Keputusan user 2026-12-03 (Siman): harga = patokan paket. Excel tulis
     * "Net165" di 138.000 — keluarga Net165 tidak punya varian 138.000, jadi
     * dipakai paket Home lain yang harganya persis (Net138), bukan dilaporkan.
     */
    public function test_package_by_price_fallback_memakai_paket_home_lain_seharga_excel(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $legacy = $this->makePackage('PK000031', 'SPL 50Mbps (138K)', 138000);
        $this->makePackage('Net165', 'Net165', 165000);
        $net138 = $this->makePackage('Net138', 'Net138', 138000);
        $this->makePackage('Net138B', 'Net138B', 138000);
        $this->makePackage('NetTC138', 'NetTC138', 138000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'cid' => 'D1X6ARQ000001', 'full_name' => 'Sutrisno']);
        $service = $this->makeService($customer, $legacy, 102194);

        $file = $this->writeExcelFixture([
            ['CID' => 'D1X6ARQ000001', 'Nama' => 'Sutrisno', 'Harga' => 138000, 'Nama Paket' => 'Up to 55 Mbps', 'Paket' => 'Net165'],
        ]);
        $config = $this->writeConfigFixture(['package_by_excel_price' => true, 'package_by_price_fallback' => true]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->assertSuccessful();

        $service->refresh();
        $this->assertSame($net138->id, $service->internet_package_id);
        $this->assertSame('138000.00', $service->monthly_price);
    }

    /**
     * Excel Siman: "Nama Paket" = teks speed, kode asli di kolom "Paket".
     * Mode harga dulu selalu memakai "Nama Paket" → keluarga kode hilang dan
     * NetP150 @150.000 jatuh ke Net150 (fallback harga), salah tier.
     */
    public function test_package_by_excel_price_memakai_kolom_paket_kalau_nama_paket_teks_speed(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $legacy = $this->makePackage('PK000026', 'NEW 45 Mbps (150K)', 150000);
        $this->makePackage('Net150', 'Net150', 150000);
        $netP150 = $this->makePackage('NetP150', 'NetP150', 150000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'cid' => 'D1X6ARQ000002', 'full_name' => 'Wahyuni']);
        $service = $this->makeService($customer, $legacy, 150000);

        $file = $this->writeExcelFixture([
            ['CID' => 'D1X6ARQ000002', 'Nama' => 'Wahyuni', 'Harga' => 150000, 'Nama Paket' => 'Up to 45 Mbps ', 'Paket' => 'NetP150'],
        ]);
        // typo_fix teks speed (config Siman asli) tidak boleh menang atas kode
        // asli di kolom Paket.
        $config = $this->writeConfigFixture([
            'package_by_excel_price' => true,
            'package_by_price_fallback' => true,
            'package_code_typo_fixes' => ['Up to 45 Mbps' => 'Net150'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame($netP150->id, $service->refresh()->internet_package_id);
    }

    public function test_package_by_price_fallback_harga_tanpa_paket_tetap_dilaporkan(): void
    {
        $pop = Pop::factory()->create(['name' => 'Siman']);
        $legacy = $this->makePackage('PK000031', 'SPL 50Mbps (138K)', 138000);
        $this->makePackage('Net138', 'Net138', 138000);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'cid' => 'D1X6ARQ000001', 'full_name' => 'Sutrisno']);
        $service = $this->makeService($customer, $legacy, 102194);

        $file = $this->writeExcelFixture([
            ['CID' => 'D1X6ARQ000001', 'Nama' => 'Sutrisno', 'Harga' => 144300, 'Nama Paket' => 'Up to 45 Mbps', 'Paket' => 'Net138'],
        ]);
        $config = $this->writeConfigFixture(['package_by_excel_price' => true, 'package_by_price_fallback' => true]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->expectsOutputToContain('Rp144.300')
            ->assertSuccessful();

        $this->assertSame($legacy->id, $service->refresh()->internet_package_id);
    }

    /**
     * Temuan nyata apply Caruban 2026-12-03: baris Excel kode kosong diberi
     * Net150 lewat empty_code_price_map, lalu manual_overrides (Net150 Khusus)
     * menimpanya — tiap run paket bolak-balik, dry-run tidak pernah "0 diubah".
     * Override = keputusan eksplisit, baris Excel CID itu tidak diproses lagi.
     */
    public function test_cid_di_manual_overrides_tidak_diproses_baris_excel_sehingga_idempotent(): void
    {
        $pop = Pop::factory()->create(['name' => 'Caruban']);
        $legacy = $this->makePackage('PK000007', '100k Up to 10M', 100000);
        $this->makePackage('Net150', 'Net150', 150000);
        $khusus = $this->makePackage('Net150 Khusus', 'Net150 Khusus', 150000);
        // Speed beda dari Net150 (seperti katalog asli) — kalau sama, guard
        // anti-churn harga+speed menyembunyikan bolak-baliknya.
        $khusus->update(['download_speed_mbps' => 30]);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'cid' => 'I1X13ARQ000366', 'full_name' => 'Purnaning']);
        $service = $this->makeService($customer, $legacy, 43548);

        $file = $this->writeExcelFixture([
            ['CID' => 'I1X13ARQ000366', 'Nama' => 'purnaning', 'Harga' => 150000, 'Nama Paket' => ''],
        ]);
        $config = $this->writeConfigFixture([
            'empty_code_price_map' => ['150000' => 'Net150'],
            'manual_overrides' => ['I1X13ARQ000366' => 'Net150 Khusus'],
        ]);
        $args = ['file' => $file, '--pop-id' => $pop->id, '--config' => $config];

        $this->artisan('app:customer-package-reconcile-excel', $args + ['--apply' => true])->assertSuccessful();
        $this->assertSame($khusus->id, $service->refresh()->internet_package_id);

        $this->artisan('app:customer-package-reconcile-excel', $args)
            ->expectsOutputToContain('0 diubah')
            ->assertSuccessful();
    }

    /**
     * Temuan nyata Caruban: Excel "suyanto peting" ditulis CID …000360, padahal
     * 360 milik Sudji Pendot; Suyanto Peting = …000359 (dikonfirmasi legacy).
     * `cid_fixes` (nama Excel → CID benar, hasil review) mengarahkan barisnya,
     * dan pelanggan pemilik CID yang salah tulis TIDAK tersentuh.
     */
    public function test_cid_fixes_mengarahkan_baris_excel_ke_cid_yang_benar(): void
    {
        $pop = Pop::factory()->create(['name' => 'Caruban']);
        $legacy = $this->makePackage('PK000007', '100k Up to 10M', 100000);
        $net150 = $this->makePackage('Net150', 'Net150', 150000);
        $sudji = Customer::factory()->create(['pop_id' => $pop->id, 'cid' => 'I1X13ARQ000360', 'full_name' => 'Sudji Pendot']);
        $suyanto = Customer::factory()->create(['pop_id' => $pop->id, 'cid' => 'I1X13ARQ000359', 'full_name' => 'Suyanto Peting']);
        $sudjiService = $this->makeService($sudji, $legacy, 77903);
        $suyantoService = $this->makeService($suyanto, $legacy, 77903);

        $file = $this->writeExcelFixture([
            ['CID' => 'I1X13ARQ000360', 'Nama' => 'suyanto peting', 'Harga' => 150000, 'Nama Paket' => 'Net150'],
        ]);
        $config = $this->writeConfigFixture(['cid_fixes' => ['suyanto peting' => 'I1X13ARQ000359']]);

        $this->artisan('app:customer-package-reconcile-excel', ['file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame($net150->id, $suyantoService->refresh()->internet_package_id);
        $this->assertSame('150000.00', $suyantoService->monthly_price);
        $this->assertSame($legacy->id, $sudjiService->refresh()->internet_package_id);
        $this->assertSame('77903.00', $sudjiService->monthly_price);
    }

    /**
     * Dump legacy minimal: pelanggan PE000001 kolom DESA kosong, desa aslinya
     * cuma ada lewat IDWILAYAH → tb_alamat (pola caru_db).
     */
    private function writeLegacySqlFixture(string $desaColumn = '', string $idWilayah = '3519090013', string $nama = 'sulastri-'): string
    {
        $path = storage_path('framework/testing/legacy-'.uniqid().'.sql');
        $this->tempFiles[] = $path;

        file_put_contents($path, <<<SQL
INSERT INTO `pengguna` (`IDPENGGUNA`, `NAMADEPAN`, `NAMABELAKANG`, `IDWILAYAH`, `KOTA`, `KEC`, `DESA`) VALUES
('PE000001', '{$nama}', '', '{$idWilayah}', 'KABUPATEN MADIUN', 'PILANGKENCENG', '{$desaColumn}');

INSERT INTO `prosedure_permintaan_wifi` (`KODEAPP`, `kategori_perangkat_jaringan`, `kode_kontrol_distribusi`, `IDPERMINTAAN`, `IDPENGGUNA`, `STATUS`) VALUES
('I', 1, 'X13A', 'RQ000001', 'PE000001', 'ACTIVE');

INSERT INTO `tb_alamat` (`IDWILAYAH`, `KOTA`, `KEC`, `DESA`, `CONCAT`) VALUES
('3519090013', 'KABUPATEN MADIUN', 'PILANGKENCENG', 'LUWORO', 'x'),
('3519090099', 'KABUPATEN MADIUN', 'PILANGKENCENG', 'DESA FIKTIF', 'x');
SQL);

        return $path;
    }

    /**
     * @return array{0: Pop, 1: Customer, 2: CustomerService, 3: Village, 4: Village}
     */
    private function makeCarubanCustomerWithWrongVillage(): array
    {
        $pop = Pop::factory()->create(['name' => 'Caruban']);
        $city = City::create(['name' => 'Kabupaten Madiun']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Pilangkenceng']);
        $wrong = Village::create(['district_id' => $district->id, 'name' => 'Pilangkenceng']);
        $luworo = Village::create(['district_id' => $district->id, 'name' => 'Luworo']);

        $customer = Customer::factory()->create([
            'pop_id' => $pop->id,
            'cid' => 'I1X13ARQ000001',
            'old_request_id' => 'RQ000001',
            'full_name' => 'Sulastri',
            'city_id' => $city->id,
            'district_id' => $district->id,
            'village_id' => $wrong->id,
        ]);
        CustomerAddress::create([
            'customer_id' => $customer->id,
            'city' => 'Kabupaten Madiun', 'district' => 'Pilangkenceng', 'village' => 'Pilangkenceng',
            'city_id' => $city->id, 'district_id' => $district->id, 'village_id' => $wrong->id,
        ]);
        $service = $this->makeService($customer, $this->makePackage('Net150', 'Net150', 150000), 150000);

        return [$pop, $customer, $service, $wrong, $luworo];
    }

    /**
     * Temuan nyata Caruban NOV 2026: 188 pelanggan desanya salah (182 terisi
     * nama kecamatan "Pilangkenceng") karena kolom DESA legacy kosong, padahal
     * IDWILAYAH-nya jelas menunjuk desa lewat tb_alamat. `--legacy-sql`
     * mengembalikan desa ke versi legacy — di customers DAN customer_addresses.
     */
    public function test_legacy_sql_mengoreksi_desa_sesuai_idwilayah_legacy(): void
    {
        [$pop, $customer, , , $luworo] = $this->makeCarubanCustomerWithWrongVillage();
        // Pelanggan kedua di Pop yang sama WAJIB ada: Laravel cuma menolak
        // lazy loading pada model hasil koleksi >1 baris. Dengan 1 pelanggan
        // test ini lolos, padahal apply di data Caruban asli (371 pelanggan)
        // meledak LazyLoadingViolationException [customerAddress] (2026-12-03).
        $other = Customer::factory()->create(['pop_id' => $pop->id, 'full_name' => 'Pelanggan Lain']);
        CustomerAddress::create(['customer_id' => $other->id, 'village' => 'Luworo']);
        $file = $this->writeExcelFixture([
            ['CID' => 'I1X13ARQ000001', 'Nama' => 'sulastri', 'Harga' => 150000, 'Nama Paket' => 'Net150'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--legacy-sql' => $this->writeLegacySqlFixture(), '--apply' => true,
        ])->assertSuccessful();

        $customer->refresh();
        $this->assertSame($luworo->id, $customer->village_id);
        $address = $customer->customerAddress()->first();
        $this->assertSame($luworo->id, $address->village_id);
        $this->assertSame('Luworo', $address->village);
    }

    public function test_legacy_sql_dry_run_tidak_mengubah_desa(): void
    {
        [$pop, $customer, , $wrong] = $this->makeCarubanCustomerWithWrongVillage();
        $file = $this->writeExcelFixture([
            ['CID' => 'I1X13ARQ000001', 'Nama' => 'sulastri', 'Harga' => 150000, 'Nama Paket' => 'Net150'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--legacy-sql' => $this->writeLegacySqlFixture(),
        ])->expectsOutputToContain('Luworo')->assertSuccessful();

        $this->assertSame($wrong->id, $customer->refresh()->village_id);
    }

    public function test_legacy_sql_desa_tidak_ada_di_master_wilayah_dilaporkan_tidak_dibuat(): void
    {
        [$pop, $customer, , $wrong] = $this->makeCarubanCustomerWithWrongVillage();
        $file = $this->writeExcelFixture([
            ['CID' => 'I1X13ARQ000001', 'Nama' => 'sulastri', 'Harga' => 150000, 'Nama Paket' => 'Net150'],
        ]);
        $villageCount = Village::count();

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--legacy-sql' => $this->writeLegacySqlFixture('', '3519090099'), '--apply' => true,
        ])->expectsOutputToContain('tidak ada di master wilayah')->assertSuccessful();

        $this->assertSame($wrong->id, $customer->refresh()->village_id);
        $this->assertSame($villageCount, Village::count());
    }

    public function test_legacy_sql_nama_db_beda_dari_legacy_dilaporkan_tidak_ditimpa(): void
    {
        [$pop, $customer] = $this->makeCarubanCustomerWithWrongVillage();
        $file = $this->writeExcelFixture([
            ['CID' => 'I1X13ARQ000001', 'Nama' => 'sulastri', 'Harga' => 150000, 'Nama Paket' => 'Net150'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--legacy-sql' => $this->writeLegacySqlFixture('', '3519090013', 'sulastri-wati'), '--apply' => true,
        ])->expectsOutputToContain('nama di sistem beda dari legacy')->assertSuccessful();

        $this->assertSame('Sulastri', $customer->refresh()->full_name);
    }

    /**
     * `reactivate_cids` (kasus Slahung 2026-12-12): pelanggan yang di legacy
     * PUTUS masuk migrasi sebagai `terminated` dengan `cid` NULL. CID NULL
     * bikin dia tidak pernah ketemu saat dicari per CID, padahal masih
     * ditagih di rekap kolektor. Config wajib bisa menemukannya lewat REQ ID
     * (`customer_code`) dan mengembalikannya ke `active` lewat state machine.
     */
    public function test_reactivate_cids_mengaktifkan_pelanggan_terminated_walau_cid_null(): void
    {
        Queue::fake();

        $pop = Pop::factory()->create(['name' => 'Slahung']);
        $package = $this->makePackage('NetP110H', 'NetP110H', 120000);
        $customer = Customer::factory()->create([
            'pop_id' => $pop->id,
            'full_name' => 'Yani Broto',
            'customer_code' => 'RQ000480',
            'cid' => null,
            'status' => 'terminated',
            'terminated_at' => '2025-12-18',
        ]);
        $this->makeService($customer, $package, 120000)->update([
            'service_status' => 'terminated',
            'billing_status' => 'inactive',
        ]);
        $device = CustomerDevice::create([
            'customer_id' => $customer->id,
            'device_type' => CustomerDevice::LEGACY_DEVICE_TYPE,
            'device_retrieved_at' => '2025-12-18 00:00:00',
        ]);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'E00RQ000999', 'Nama' => 'Nama Lain', 'Harga' => 120000, 'Nama Paket' => 'NetP110H'],
        ]);
        $config = $this->writeConfigFixture([
            'reactivate_cids' => ['E00RQ000480'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--actor-id' => $actor->id, '--apply' => true,
        ])->expectsOutputToContain('1 diaktifkan kembali')->assertSuccessful();

        $customer->refresh();
        $this->assertSame('active', $customer->status);
        $this->assertSame('E00RQ000480', $customer->cid);
        $this->assertSame('active', $customer->customerService->service_status);
        $this->assertSame('active', $customer->customerService->billing_status);
        $this->assertNull($device->refresh()->device_retrieved_at);
        $this->assertDatabaseHas('customer_status_logs', [
            'customer_id' => $customer->id,
            'to_status' => 'active',
        ]);
    }

    /**
     * State machine tidak punya jalur langsung WAITING_INSTALLATION → ACTIVE
     * (kasus Silvy Tri Rahmadani). Koreksi data migrasi harus menulis status
     * langsung + audit khusus, bukan memaksa rantai transisi palsu yang
     * membuat task/antrean yang tidak pernah terjadi.
     */
    public function test_reactivate_cids_mengoreksi_status_yang_tidak_punya_jalur_langsung_ke_active(): void
    {
        $pop = Pop::factory()->create(['name' => 'Slahung']);
        $package = $this->makePackage('NetP110H', 'NetP110H', 120000);
        $customer = Customer::factory()->create([
            'pop_id' => $pop->id,
            'full_name' => 'Silvy Tri Rahmadani',
            'customer_code' => 'RQ000779',
            'cid' => null,
            'status' => 'waiting_installation',
        ]);
        $this->makeService($customer, $package, 120000)->update([
            'service_status' => 'waiting_installation',
            'billing_status' => 'inactive',
        ]);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'E00RQ000999', 'Nama' => 'Nama Lain', 'Harga' => 120000, 'Nama Paket' => 'NetP110H'],
        ]);
        $config = $this->writeConfigFixture([
            'reactivate_cids' => ['E1X7ARQ000779'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--actor-id' => $actor->id, '--apply' => true,
        ])->expectsOutputToContain('Koreksi data migrasi')->assertSuccessful();

        $customer->refresh();
        $this->assertSame('active', $customer->status);
        $this->assertSame('E1X7ARQ000779', $customer->cid);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_id' => $customer->id,
            'action' => 'reactivate_migrated_stuck',
        ]);
    }

    public function test_reactivate_cids_dry_run_tidak_menulis_db(): void
    {
        $pop = Pop::factory()->create(['name' => 'Slahung']);
        $customer = Customer::factory()->create([
            'pop_id' => $pop->id,
            'full_name' => 'Yani Broto',
            'customer_code' => 'RQ000480',
            'cid' => null,
            'status' => 'terminated',
        ]);
        $this->makeService($customer, null, 120000);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'E00RQ000999', 'Nama' => 'Nama Lain', 'Harga' => 120000, 'Nama Paket' => 'NetP110H'],
        ]);
        $config = $this->writeConfigFixture([
            'reactivate_cids' => ['E00RQ000480'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--actor-id' => $actor->id,
        ])->assertSuccessful();

        $this->assertSame('terminated', $customer->refresh()->status);
        $this->assertNull($customer->cid);
    }

    public function test_cid_di_dua_daftar_terminate_dan_reactivate_ditolak(): void
    {
        $pop = Pop::factory()->create(['name' => 'Slahung']);
        $customer = Customer::factory()->create([
            'pop_id' => $pop->id,
            'full_name' => 'Yani Broto',
            'cid' => 'E00RQ000480',
            'status' => 'active',
        ]);
        $this->makeService($customer, null, 120000);
        $actor = User::factory()->create();

        $file = $this->writeExcelFixture([
            ['CID' => 'E00RQ000480', 'Nama' => 'Yani Broto', 'Harga' => 120000, 'Nama Paket' => 'NetP110H'],
        ]);
        $config = $this->writeConfigFixture([
            'manual_terminate_cids' => ['E00RQ000480'],
            'reactivate_cids' => ['E00RQ000480'],
        ]);

        $this->artisan('app:customer-package-reconcile-excel', [
            'file' => $file, '--pop-id' => $pop->id, '--config' => $config, '--terminated-at' => '2026-11-30', '--actor-id' => $actor->id, '--apply' => true,
        ])->expectsOutputToContain('tidak bisa diputus sekaligus diaktifkan')->assertFailed();

        $this->assertSame('active', $customer->refresh()->status);
    }
}
