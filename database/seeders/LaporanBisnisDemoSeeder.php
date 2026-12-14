<?php

namespace Database\Seeders;

use App\Enums\BillingSegment;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\PackageCategory;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data DEMO untuk melihat Laporan Home vs Bisnis
 * (Laporan Tagihan, Laporan Pembayaran, Laporan Bulanan Admin — ADHOC-354).
 *
 * TIDAK dipanggil DatabaseSeeder — jalankan manual:
 *   php artisan db:seed --class=LaporanBisnisDemoSeeder
 *
 * Sengaja dibuat di DUA Region demo sendiri ("Demo Laporan A/B"), bukan di
 * region asli: angka laporan region nyata tidak tercemar, dan seluruh data
 * demo bisa dihapus bersih dengan menjalankan seeder ini lagi (wipe dulu,
 * lalu isi ulang) atau `--class` yang sama setelah menghapus manual. Semua
 * baris demo diberi awalan `DEMO-` (kode pelanggan, nomor tagihan, nomor
 * pembayaran). Ditolak di production.
 *
 * Tagihan dibuat lewat `Invoice::create` supaya `InvoiceObserver` mengisi
 * `segment` dari paketnya — sama persis dengan jalur nyata, bukan segmen
 * yang ditulis tangan. Periode: 3 bulan terakhir sampai bulan berjalan,
 * dengan campuran lunas / sebagian / belum bayar / hapus buku / pembayaran
 * dikembalikan supaya setiap kolom laporan bulanan punya angka.
 */
class LaporanBisnisDemoSeeder extends Seeder
{
    private const PREFIX = 'DEMO-';

    private int $seq = 0;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('LaporanBisnisDemoSeeder ditolak di production: ini data demo.');
        }

        $owner = User::query()->where('role_id', Role::where('code', 'owner')->value('id'))->first();

        DB::transaction(function () use ($owner): void {
            $this->wipeDemoData();

            [$homePackage, $bisnisPackages] = $this->packages();
            $popA = $this->demoPop('A');
            $popB = $this->demoPop('B');

            // [pop, jumlah pelanggan Home, harga paket Bisnis per pelanggan]
            $plan = [
                [$popA, 4, [350000, 750000, 1500000]],
                [$popB, 3, [500000, 1200000]],
            ];

            $periods = [
                now()->subMonths(2)->format('Y-m'),
                now()->subMonth()->format('Y-m'),
                now()->format('Y-m'),
            ];

            $customers = [];
            foreach ($plan as [$pop, $homeCount, $bisnisPrices]) {
                for ($i = 0; $i < $homeCount; $i++) {
                    $customers[] = $this->customer($pop, $homePackage, (float) $homePackage->monthly_price, 'HOME');
                }
                foreach ($bisnisPrices as $i => $price) {
                    $customers[] = $this->customer($pop, $bisnisPackages[$i % count($bisnisPackages)], (float) $price, 'BIS');
                }
            }

            foreach ($customers as $index => [$customer, $service]) {
                foreach ($periods as $p => $period) {
                    $this->invoiceWithPayments($customer, $service, $period, $p, $index, $owner);
                }
            }

            $this->command?->info('LaporanBisnisDemoSeeder: '.count($customers).' pelanggan demo ('
                .Invoice::query()->where('invoice_number', 'like', self::PREFIX.'%')->segment(BillingSegment::HOME)->count().' tagihan Home, '
                .Invoice::query()->where('invoice_number', 'like', self::PREFIX.'%')->segment(BillingSegment::BISNIS)->count().' tagihan Bisnis) di Region Demo Laporan A & B.');
            $this->command?->info('Buka /reports/{invoices,payments,collector-monthly} (Home) dan /business-development/reports/{invoices,payments,collector-monthly} (Bisnis); filter Region = "Demo Laporan …" supaya tidak tercampur data asli.');
        });
    }

    /**
     * Paket Home = paket pertama yang bukan kategori Bisnis; paket Bisnis =
     * paket kategori Bisnis yang sudah ada. Kalau master belum punya
     * keduanya, dibuat paket/kategori DEMO (ikut terhapus saat wipe).
     *
     * @return array{0: InternetPackage, 1: list<InternetPackage>}
     */
    private function packages(): array
    {
        $bisnisNames = PackageCategory::query()->bisnis()->pluck('name');

        $home = InternetPackage::query()->whereNotIn('category', $bisnisNames)->orderBy('id')->first()
            ?? $this->demoPackage('HOME', 'DEMO Rumahan', 150000);

        $bisnis = InternetPackage::query()->whereIn('category', $bisnisNames)->orderBy('id')->limit(3)->get()->all();

        if ($bisnis === []) {
            $roleId = Role::where('code', 'business_development')->value('id');
            PackageCategory::create([
                'name' => 'DEMO Bisnis',
                'is_active' => true,
                'sort_order' => 99,
                'installation_fee_approval_role_id' => $roleId,
            ]);
            $bisnis = [$this->demoPackage('BIS', 'DEMO Bisnis', 750000)];
        }

        return [$home, $bisnis];
    }

    private function demoPackage(string $code, string $category, float $price): InternetPackage
    {
        return InternetPackage::create([
            'name' => 'Paket DEMO '.$code,
            'package_code' => self::PREFIX.$code,
            'category' => $category,
            'package_group' => 'Demo',
            'bandwidth_label' => '20 Mbps',
            'download_speed_mbps' => 20,
            'upload_speed_mbps' => 20,
            'monthly_price' => $price,
        ]);
    }

    private function demoPop(string $suffix): Pop
    {
        return Pop::create([
            'code' => self::PREFIX.'LAP-'.$suffix,
            'pop_code' => 'DL'.$suffix,
            'registration_prefix' => 'DL'.$suffix,
            'cid_prefix' => 'DL'.$suffix,
            'name' => 'Demo Laporan '.$suffix,
            'type' => 'cabang',
            'status' => 'active',
        ]);
    }

    /** @return array{0: Customer, 1: CustomerService} */
    private function customer(Pop $pop, InternetPackage $package, float $price, string $kind): array
    {
        $this->seq++;

        $customer = Customer::create([
            'customer_code' => self::PREFIX.$kind.'-'.str_pad((string) $this->seq, 3, '0', STR_PAD_LEFT),
            'full_name' => ($kind === 'BIS' ? 'PT Demo Bisnis ' : 'Demo Rumahan ').$this->seq,
            'primary_phone' => '0812000'.str_pad((string) $this->seq, 5, '0', STR_PAD_LEFT),
            'registration_date' => '2026-01-01',
            'status' => 'active',
            'data_completeness_status' => 'siap_billing',
            'pop_id' => $pop->id,
            'internet_package_id' => $package->id,
            'address' => 'Jl. Demo Laporan No. '.$this->seq,
        ]);

        $service = CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $package->id,
            'package_name_snapshot' => $package->name,
            'download_speed_snapshot' => '20 Mbps',
            'upload_speed_snapshot' => '20 Mbps',
            'monthly_price' => $price,
            'discount' => 0,
            'ppn' => 0,
            'total_monthly_bill' => $price,
            'activation_date' => '2026-01-01',
            'due_date' => '2026-01-10',
            'service_status' => 'aktif',
            'billing_status' => 'active',
        ]);

        return [$customer, $service];
    }

    /**
     * Satu tagihan bulanan + pembayarannya. Pola status sengaja bervariasi
     * per (pelanggan, bulan) supaya tiap kolom laporan bulanan terisi:
     *   - bulan tertua: lunas semua, kecuali tiap pelanggan ke-4 jadi piutang
     *     (dan pelanggan ke-8 dihapus buku → "tak tertagih");
     *   - bulan lalu: lunas / sebagian / belum bergantian, plus satu
     *     pembayaran yang dikembalikan (ditolak);
     *   - bulan berjalan: lunas / sebagian / belum bergantian, pembayaran
     *     hanya sampai kemarin.
     */
    private function invoiceWithPayments(Customer $customer, CustomerService $service, string $period, int $p, int $index, ?User $owner): void
    {
        $total = (float) $service->total_monthly_bill;

        $pola = match ($p) {
            0 => $index % 4 === 0 ? 'belum' : 'lunas',
            1 => ['lunas', 'sebagian', 'belum', 'lunas', 'dikembalikan'][$index % 5],
            default => ['lunas', 'sebagian', 'belum'][$index % 3],
        };

        $hapusBuku = $p === 0 && $index % 8 === 0;
        $dibayar = match ($pola) {
            'lunas', 'dikembalikan' => $total,
            'sebagian' => round($total / 2, -3),
            default => 0.0,
        };
        // Pembayaran yang dikembalikan tidak dihitung — tagihan balik jadi piutang.
        $efektif = $pola === 'dikembalikan' ? 0.0 : $dibayar;

        $invoice = Invoice::create([
            'invoice_number' => self::PREFIX.'INV-'.str_replace('-', '', $period).'-'.str_pad((string) $customer->id, 4, '0', STR_PAD_LEFT),
            'invoice_type' => 'bulanan',
            'customer_id' => $customer->id,
            'pop_id' => $customer->pop_id,
            'customer_service_id' => $service->id,
            'internet_package_id' => $service->internet_package_id,
            'billing_period' => $period,
            'issue_date' => $period.'-01',
            'due_date' => $period.'-10',
            'subtotal' => $total,
            'discount' => 0,
            'ppn' => 0,
            'total_amount' => $total,
            'paid_amount' => $efektif,
            'remaining_amount' => $total - $efektif,
            'invoice_status' => match (true) {
                $efektif >= $total => 'lunas',
                $efektif > 0 => 'sebagian',
                default => 'belum_dibayar',
            },
        ]);

        if ($dibayar > 0) {
            $day = min(3 + ($index % 20), $period === now()->format('Y-m') ? max(1, now()->day - 1) : 25);
            $date = $period.'-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT);

            Payment::create([
                'payment_number' => self::PREFIX.'PAY-'.str_pad((string) $invoice->id, 5, '0', STR_PAD_LEFT),
                'invoice_id' => $invoice->id,
                'customer_id' => $customer->id,
                'pop_id' => $customer->pop_id,
                'payment_date' => $date,
                'payment_method' => 'cash',
                'amount' => $dibayar,
                'received_by' => $owner?->id,
                'payment_status' => $pola === 'dikembalikan' ? 'ditolak' : 'valid',
                'reject_reason' => $pola === 'dikembalikan' ? 'Salah input kasir (demo)' : null,
                'rejected_at' => $pola === 'dikembalikan' ? now()->startOfMonth() : null,
                'rejected_by' => $pola === 'dikembalikan' ? $owner?->id : null,
            ]);
        }

        if ($hapusBuku && $efektif < $total) {
            $invoice->forceFill([
                'invoice_status' => 'tak_tertagih',
                'written_off_at' => now()->subDays(3),
                'written_off_by' => $owner?->id,
                'written_off_amount' => $total - $efektif,
                'write_off_reason' => 'Pelanggan pindah, tidak bisa dihubungi (demo)',
            ])->save();
        }
    }

    /** Hapus data demo lama (dan hanya itu) supaya seeder bisa diulang. */
    private function wipeDemoData(): void
    {
        $pops = DB::table('pops')->where('code', 'like', self::PREFIX.'LAP-%')->pluck('id');
        $customerIds = DB::table('customers')->where('customer_code', 'like', self::PREFIX.'%')->pluck('id');

        DB::table('payments')->whereIn('customer_id', $customerIds)->delete();
        DB::table('invoices')->whereIn('customer_id', $customerIds)->delete();
        DB::table('customer_services')->whereIn('customer_id', $customerIds)->delete();
        DB::table('customers')->whereIn('id', $customerIds)->delete();
        DB::table('period_closings')->whereIn('pop_id', $pops)->delete();
        DB::table('pops')->whereIn('id', $pops)->delete();
        DB::table('internet_packages')->where('package_code', 'like', self::PREFIX.'%')->delete();
        DB::table('package_categories')->where('name', 'DEMO Bisnis')->delete();
    }
}
