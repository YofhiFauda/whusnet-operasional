<?php

namespace Database\Seeders;

use App\Enums\PackageChangeRequestStatus;
use App\Enums\WorkflowTransition;
use App\Models\Customer;
use App\Models\CustomerAcquisition;
use App\Models\CustomerDevice;
use App\Models\CustomerService;
use App\Models\CustomerTerminationReason;
use App\Models\InternetPackage;
use App\Models\PackageChangeCategory;
use App\Models\PackageChangeRequest;
use App\Models\Pop;
use App\Models\RegistrationCancelCategory;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Data DEMO Laporan CS — angka disalin dari `Report-CS 2026.xlsx`, supaya
 * halaman /reports/cs bisa dibandingkan berdampingan dengan Excel:
 * - Sheet "Report Monthly July 2026", "Report August 2026", "Report
 *   September 2026", "Report October 2026" → periode 2026-07 s/d 2026-10
 *   (mode Bulanan). Sheet April–Juni TIDAK ditanam: bulannya sudah diisi
 *   dari sheet Semester 1, dan angka per region di sheet bulanan April–Juni
 *   berbeda dengan sheet Semester (mis. Mei Siman 36 vs 34) — satu DB tak
 *   bisa cocok ke dua-duanya.
 * - Sheet "Report Semester 1"   → 2026 Semester I (mode Semester).
 *
 * Penanda demo: `customers.customer_code` berawalan `CSX-`, paket berkode
 * `CSX-…` (non-aktif, tidak muncul di dropdown), user demo ber-email
 * `@csx.demo`. Seeder IDEMPOTEN — data CSX lama dihapus dulu, lalu ditanam
 * ulang. Region dicari berdasarkan NAMA persis Excel (Siman, Jetis, …) dan
 * dibuat kalau belum ada; di DB yang sudah berisi pelanggan sungguhan di Region
 * itu, angka laporan = data asli + data demo. Untuk perbandingan bersih,
 * jalankan di DB kosong/terpisah.
 *
 * Model events dimatikan (withoutEvents): observer pelanggan akan membuat
 * akuisisi/notifikasi/audit tambahan yang mengacaukan angka demo.
 *
 * Asumsi yang tidak tertulis eksplisit di Excel (lihat juga test
 * CsReportSamaDenganExcelTest):
 * - Bulanan: PSB vs "Terpasang" diselaraskan lewat tanggal registrasi
 *   (lihat MONTHLY).
 * - Agu & Okt: pie "DOWNGRADE by OLT" punya satu irisan 1 client tanpa
 *   label → ditaruh di Ngreco.
 * - Upgrade/downgrade: Excel tidak menyebut paket asal → upgrade dari paket
 *   Rp50.000, downgrade dari paket Rp500.000.
 * - Semester: grafik alasan putus berjumlah 443 dari 444 → 1 "Tanpa Alasan".
 * - Semester: alat sudah diambil 258 + belum 132 = 390 dari 444 → sisa 54
 *   ditandai "dibebaskan" (retrieval_waived_at).
 * - Semester: bulan reaktivasi tidak ada di Excel → disebar Jan–Jun.
 *
 * Jalankan: php artisan db:seed --class=CsReportExcelSeeder
 */
class CsReportExcelSeeder extends Seeder
{
    private const MARK = 'CSX-';

    /** Pembagian paket Semester I per bulan (ribuan Rp => jumlah) — dihitung supaya jumlah & omzet tiap bulan = Excel. */
    private const SEMESTER_PACKAGES = [
        1 => [0 => 2, 110 => 17, 111 => 2, 115 => 8, 120 => 4, 138 => 36, 150 => 24, 165 => 8, 198 => 6, 200 => 1, 330 => 1, 425 => 1, 433 => 1],
        2 => [0 => 1, 100 => 1, 110 => 17, 111 => 8, 115 => 7, 120 => 1, 138 => 46, 150 => 36, 165 => 7, 198 => 11, 330 => 1, 400 => 1],
        3 => [0 => 2, 100 => 4, 110 => 24, 111 => 4, 115 => 7, 120 => 4, 138 => 25, 150 => 17, 165 => 4, 198 => 3, 330 => 2],
        4 => [0 => 2, 63 => 1, 100 => 3, 110 => 21, 111 => 10, 115 => 3, 120 => 2, 138 => 53, 143 => 1, 150 => 40, 165 => 12, 198 => 12],
        5 => [0 => 2, 90 => 1, 100 => 5, 110 => 23, 111 => 9, 115 => 10, 120 => 4, 138 => 52, 150 => 43, 165 => 16, 198 => 11, 330 => 3, 5500 => 1],
        6 => [0 => 1, 100 => 1, 110 => 40, 111 => 9, 115 => 6, 120 => 2, 138 => 41, 150 => 21, 165 => 5, 198 => 1, 1190 => 1],
    ];

    /** Sheet Semester B126:N136 — pemasangan per region per bulan. */
    private const SEMESTER_INSTALL = [
        'Whusnet' => [24, 24, 11, 34, 39, 31],
        'Sumberejo' => [11, 10, 4, 20, 3, 7],
        'Jetis' => [23, 34, 20, 28, 27, 19],
        'Siman' => [20, 28, 15, 27, 34, 26],
        'Slahung' => [6, 5, 8, 11, 6, 3],
        'Temon' => [0, 10, 0, 5, 8, 2],
        'Ngreco' => [9, 7, 18, 10, 18, 13],
        'Pacitan' => [9, 3, 12, 6, 21, 12],
        'Caruban' => [9, 15, 8, 17, 17, 9],
        'Sambit' => [0, 1, 0, 2, 7, 6],
    ];

    /** Sheet Semester B375:N385 — putus langganan per region per bulan. */
    private const SEMESTER_DEACT = [
        'Whusnet' => [12, 18, 7, 30, 15, 11],
        'Sumberejo' => [19, 9, 3, 3, 2, 7],
        'Jetis' => [18, 9, 11, 8, 12, 8],
        'Siman' => [16, 10, 5, 22, 12, 16],
        'Slahung' => [46, 8, 2, 14, 7, 6],
        'Temon' => [4, 2, 1, 1, 3, 2],
        'Ngreco' => [0, 0, 0, 1, 0, 3],
        'Pacitan' => [13, 1, 12, 7, 11, 5],
        'Caruban' => [1, 0, 0, 2, 2, 2],
        'Sambit' => [2, 1, 0, 1, 1, 0],
    ];

    /** Grafik "Deactivation by Reason" Semester (total 443). */
    private const SEMESTER_REASONS = [
        'Tidak Aktif / Relokasi' => 91,
        'Kompetitor / Harga' => 37,
        'Faktor Eksternal' => 15,
        'Finansial / Pembayaran' => 263,
        'Kualitas Jaringan / Teknis' => 32,
        'Kualitas Jaringan / Teknis, Kompetitor / Harga' => 1,
        'Tidak memberikan alasan' => 2,
        'Lain-lain' => 2,
    ];

    /** Sheet Semester I352:K361 — reactivation per region. */
    private const SEMESTER_REACTIVATION = [
        'Whusnet' => 14, 'Sumberejo' => 8, 'Jetis' => 9, 'Siman' => 9, 'Slahung' => 7, 'Temon' => 1, 'Pacitan' => 10,
    ];

    /**
     * Sheet bulanan Juli–Oktober 2026 — satu spec per sheet, ditanam oleh
     * monthlySheet(). Sumber tiap angka: sel (PSB, OLT, paket, total) atau
     * label grafik (kategori putus/cancel, pie upgrade/downgrade, adoption).
     *
     * `psb_prior`: PSB bulan ini yang REGISTRASINYA di bulan lain — dipakai
     * supaya "Terpasang" (registrasi bulan itu yang sudah aktif) dan "PSB"
     * (akuisisi bulan itu) sama-sama cocok Excel. Rantainya:
     * - Jul: PSB 165, terpasang 163 → 2 registrasi sebelum Juli.
     * - Agu: PSB 166, terpasang 169 → 3 registrasi Agustus baru PSB September.
     * - Sep: PSB 135 = 120 registrasi Sep + 3 registrasi Agu + 12 sebelum Juli;
     *   terpasang 122 = 120 + 2 registrasi Sep yang PSB Oktober.
     * - Okt: PSB 121, terpasang 119 → 2 registrasi September.
     */
    private const MONTHLY = [
        [
            'period' => '2026-07',
            'psb_olt' => ['Pacitan' => 13, 'Jetis' => 23, 'Whusnet' => 28, 'Sumberejo' => 5, 'Ngreco' => 5, 'Caruban' => 20, 'Siman' => 40, 'Slahung' => 7, 'Temon' => 5, 'Pacitan Kota' => 19],
            'psb_source' => ['cs' => 87, 'aan' => 38, 'dedy' => 40],
            'psb_price' => [110000 => 38, 115000 => 11, 120000 => 3, 138000 => 47, 150000 => 42, 165000 => 10, 198000 => 12, 0 => 2],
            'psb_prior' => [['2025-12-15 09:00:00', 2]],
            'not_installed' => [
                ['Siman', 'Moh Azmi Maulana', 'Masih memerlukan backbone'],
                ['Pacitan Kota', 'Tulus', 'Minta pasang hari senin/minggu depan, karena masih diluar kota'],
                ['Pacitan Kota', 'Eko Suyanto', 'Minta aktivasi setelah wifi lama sudah diputus'],
                ['Pacitan', 'Sarmini', 'Masih mau berunding dengan suami'],
                ['Pacitan', 'Rindi Antika', 'Minta pasang Minggu depan'],
                ['Caruban', 'Taufik Nur Hidayat', 'Perlu backbone terlebih dahulu'],
            ],
            'cancelled' => ['Tidak Tercover' => 5, 'Paket UMKM' => 1, 'Biaya Tambahan' => 4, 'Kompetitor/Pasang Provider Lain' => 2, 'Faktor Eksternal' => 1, 'Instalasi Belum Siap' => 1],
            'deact_olt' => ['Siman' => 14, 'Jetis' => 23, 'Pacitan' => 15, 'Sumberejo' => 2, 'Slahung' => 10, 'Caruban' => 3, 'Whusnet' => 14, 'Temon' => 3],
            'deact_reason' => ['Kompetitor / Harga' => 8, 'Tidak Aktif / Relokasi' => 8, 'Finansial / Pembayaran' => 63, 'Faktor Eksternal' => 1, 'Kualitas Jaringan / Teknis' => 4],
            'revenue_loss' => 11062200,
            'retrieved' => 24,
            'reactivation_olt' => ['Sumberejo' => 3, 'Jetis' => 1, 'Pacitan' => 1, 'Siman' => 1, 'Whusnet' => 1],
            'recovered' => 820000,
            'upgrade_olt' => ['Siman' => 3, 'Jetis' => 2],
            'downgrade_olt' => ['Pacitan' => 1, 'Siman' => 6, 'Jetis' => 7, 'Whusnet' => 3],
            'change_category' => ['Finansial' => 9, 'Mau Putus' => 2, 'Pemakaian Sedikit' => 6, 'Pemakaian Banyak' => 5],
            'adoption' => ['110K/12Mbps' => 1, '138K/35Mbps' => 3, '111K/25Mbps' => 10, '150K/45Mbps' => 5, '225K/300Mbps' => 1, '198K/100Mbps' => 1, '110K/25Mbps' => 1],
        ],
        [
            'period' => '2026-08',
            'psb_olt' => ['Pacitan' => 9, 'Jetis' => 12, 'Whusnet' => 23, 'Sumberejo' => 2, 'Ngreco' => 4, 'Caruban' => 12, 'Siman' => 34, 'Slahung' => 7, 'Sambit' => 2, 'Temon' => 4, 'Pacitan Kota' => 57],
            'psb_source' => ['cs' => 78, 'aan' => 43, 'dedy' => 45],
            'psb_price' => [75000 => 1, 110000 => 71, 115000 => 7, 120000 => 3, 123000 => 1, 138000 => 42, 150000 => 23, 165000 => 8, 198000 => 8, 277500 => 1, 0 => 1],
            'psb_prior' => [],
            'not_installed' => [
                ['Pacitan Kota', 'Nadira Agullya Zuniar 2', 'Masih memerlukan backbone'],
                ['Ngreco', 'Agus Alfian', 'Belum ada router'],
                ['Ngreco', 'Tunadi', 'Belum ada router'],
                ['Ngreco', 'Wahyudi', 'Belum ada router'],
                ['Pacitan', 'Sucipto', 'Masih memerlukan backbone'],
                // Excel: "Belum terpasang 6" tapi daftarnya cuma 5 nama.
                ['Pacitan Kota', 'Calon Pelanggan (tanpa nama di Excel)', null],
            ],
            'cancelled' => ['Kompetitor/Pasang Provider Lain' => 2, 'Biaya Tambahan' => 2, 'Instalasi Belum Siap' => 1, 'Tidak Merespon' => 1, 'Faktor Eksternal' => 2, 'Tidak Tercover' => 1],
            'deact_olt' => ['Siman' => 15, 'Jetis' => 13, 'Pacitan' => 6, 'Sumberejo' => 8, 'Slahung' => 9, 'Sambit' => 1, 'Whusnet' => 22, 'Temon' => 3],
            'deact_reason' => ['Kompetitor / Harga' => 16, 'Tidak Aktif / Relokasi' => 15, 'Finansial / Pembayaran' => 44, 'Lain-lain' => 1, 'Faktor Eksternal' => 1],
            'revenue_loss' => 10305900,
            'retrieved' => 38,
            'reactivation_olt' => ['Whusnet' => 1, 'Jetis' => 1, 'Pacitan' => 2],
            'recovered' => 535000,
            'upgrade_olt' => ['Whusnet' => 1, 'Jetis' => 1, 'Siman' => 2],
            // Pie punya 1 irisan tanpa label → Ngreco (asumsi, sama seperti Oktober).
            'downgrade_olt' => ['Sumberejo' => 2, 'Siman' => 3, 'Whusnet' => 7, 'Jetis' => 8, 'Caruban' => 2, 'Slahung' => 1, 'Ngreco' => 1],
            'change_category' => ['Pemakaian Sedikit' => 7, 'Finansial' => 14, 'Kompetitor' => 1, 'Mau Putus' => 2, 'Pemakaian Banyak' => 4],
            'adoption' => ['110K/25Mbps' => 9, '198K/100Mbps' => 1, '138K/35Mbps' => 6, '111K/25Mbps' => 6, '115K/10Mbps' => 1, '150K/45Mbps' => 3, '165K/70Mbps' => 2],
        ],
        [
            'period' => '2026-09',
            'psb_olt' => ['Pacitan' => 11, 'Jetis' => 18, 'Whusnet' => 30, 'Sumberejo' => 5, 'Ngreco' => 6, 'Caruban' => 9, 'Siman' => 21, 'Slahung' => 4, 'Sambit' => 1, 'Pacitan Kota' => 30],
            'psb_source' => ['cs' => 76, 'aan' => 30, 'dedy' => 29],
            'psb_price' => [63000 => 1, 110000 => 47, 115000 => 4, 123000 => 1, 138000 => 38, 150000 => 24, 165000 => 10, 198000 => 6, 0 => 4],
            'psb_prior' => [['2026-08-20 09:00:00', 3], ['2025-12-15 09:00:00', 12]],
            'not_installed' => [
                ['Siman', 'Yudha Eka P S', 'Req. Aktivasi bulan Desember'],
                ['Pacitan Kota', 'Dian Oktaviana', 'Menunggu selesai backbone'],
                ['Pacitan Kota', 'Imron Yahya', 'Menunggu selesai backbone'],
                ['Pacitan Kota', 'Ferdiansyah', 'Menunggu selesai backbone'],
                ['Pacitan Kota', 'Supriyadi', 'Menunggu selesai backbone'],
                ['Pacitan Kota', 'Winarti', 'Menunggu selesai backbone'],
                ['Pacitan Kota', 'Suryaningsih', 'Menunggu selesai backbone'],
                ['Pacitan Kota', 'Andi Siswanto', 'Menunggu selesai backbone'],
                ['Pacitan Kota', 'Pepi Eka Pratiwi Agus Safitri', 'Menunggu selesai backbone'],
                ['Pacitan Kota', 'Widianto', 'Menunggu selesai backbone'],
                ['Pacitan Kota', 'Harian Tina Mbawati', 'Menunggu selesai backbone'],
                ['Pacitan Kota', 'Muhammad Imam Fatkhur', 'Menunggu selesai backbone'],
                ['Pacitan Kota', 'Punjul Cahyon', 'Menunggu selesai backbone'],
            ],
            'cancelled' => ['Kompetitor/Pasang Provider Lain' => 4, 'Faktor Eksternal' => 7, 'Biaya Tambahan' => 1, 'Tidak Tercover' => 2, 'Pemasangan Lama' => 1],
            'deact_olt' => ['Siman' => 24, 'Jetis' => 12, 'Pacitan' => 7, 'Sumberejo' => 3, 'Slahung' => 5, 'Whusnet' => 42, 'Temon' => 1],
            'deact_reason' => ['Kompetitor / Harga' => 39, 'Tidak Aktif / Relokasi' => 30, 'Faktor Eksternal' => 1, 'Finansial / Pembayaran' => 24],
            'revenue_loss' => 12623600,
            'retrieved' => 53,
            'reactivation_olt' => ['Slahung' => 2, 'Whusnet' => 1, 'Pacitan' => 2, 'Jetis' => 2, 'Siman' => 1],
            'recovered' => 1116000,
            'upgrade_olt' => ['Whusnet' => 2, 'Pacitan' => 2, 'Sumberejo' => 1, 'Jetis' => 1, 'Siman' => 2],
            'downgrade_olt' => ['Ngreco' => 1, 'Sawoo' => 1, 'Pacitan' => 2, 'Sumberejo' => 4, 'Slahung' => 1, 'Siman' => 4, 'Whusnet' => 4, 'Jetis' => 5],
            'change_category' => ['Finansial' => 8, 'Pemakaian Sedikit' => 12, 'Kualitas Jaringan' => 1, 'Pemakaian Banyak' => 9],
            'adoption' => ['110K/25Mbps' => 12, '138K/35Mbps' => 5, '120K/25Mbps' => 1, '111K/25Mbps' => 5, '150K/45Mbps' => 5, '138K/45Mbps' => 1, '198K/100Mbps' => 1],
        ],
        [
            'period' => '2026-10',
            'psb_olt' => ['Pacitan Kota' => 43, 'Siman' => 21, 'Whusnet' => 19, 'Jetis' => 15, 'Pacitan' => 7, 'Slahung' => 6, 'Caruban' => 5, 'Sumberejo' => 3, 'Ngreco' => 2],
            'psb_source' => ['cs' => 69, 'aan' => 27, 'dedy' => 25],
            'psb_price' => [110000 => 51, 115000 => 1, 120000 => 1, 138000 => 34, 150000 => 22, 165000 => 4, 198000 => 6, 0 => 2],
            'psb_prior' => [['2026-09-25 09:00:00', 2]],
            'not_installed' => [
                ['Pacitan Kota', 'Syaifudin', 'Masih memerlukan backbone'],
                ['Pacitan Kota', 'Anjar Trinoviyanto', 'Pending, jarak jalan dengan rumah jauh, tidak ada tiang sama sekali'],
                ['Pacitan Kota', 'Catur Purwati', 'Rumah kosong dan nomor tidak bisa di hubungi'],
                ['Jetis', 'Johan Nopi', 'Menunggu konfirmasi dari clientnya langsung'],
                ['Pacitan Kota', 'Dendi Kusuma Wijaya', 'Masih memerlukan backbone'],
                ['Pacitan Kota', 'Trisnawati', 'Rumah kosong dan nomor tidak bisa di hubungi'],
                ['Pacitan Kota', 'Nur Hidayati', 'Masih memerlukan backbone'],
                ['Ngreco', 'Gaga Saputra', 'Belum ada router'],
                ['Pacitan Kota', 'Zaenal Arifin', 'Dalam antrean'],
                ['Pacitan Kota', 'Ditta Wulandari', 'Dalam antrean'],
                ['Pacitan Kota', 'Hariyadi Albar', 'Dalam antrean'],
                ['Pacitan', 'Sarwanto', 'Dalam antrean'],
                ['Pacitan Kota', 'Dian Anggraini', 'Dalam antrean'],
            ],
            'cancelled' => ['Pemasangan Lama' => 1, 'Kompetitor/Pasang Provider Lain' => 2, 'Tidak Tercover' => 1, 'Biaya Tambahan' => 3, 'Faktor Eksternal' => 1],
            'deact_olt' => ['Whusnet' => 27, 'Jetis' => 15, 'Siman' => 11, 'Pacitan' => 5, 'Sumberejo' => 5, 'Temon' => 5, 'Caruban' => 3, 'Slahung' => 2],
            'deact_reason' => ['Finansial / Pembayaran' => 42, 'Tidak Aktif / Relokasi' => 13, 'Kompetitor / Harga' => 11, 'Kualitas Jaringan / Teknis' => 5, 'Tidak memberikan alasan' => 1, 'Lain-lain' => 1],
            'revenue_loss' => 10305900,
            'retrieved' => 35,
            'reactivation_olt' => ['Siman' => 1, 'Jetis' => 1],
            'recovered' => 535000,
            'upgrade_olt' => ['Siman' => 1, 'Slahung' => 2],
            // Pie punya 1 irisan tanpa label → Ngreco (asumsi).
            'downgrade_olt' => ['Whusnet' => 22, 'Jetis' => 11, 'Caruban' => 3, 'Pacitan' => 3, 'Siman' => 1, 'Ngreco' => 1],
            'change_category' => ['Klaim Promo' => 17, 'Finansial' => 15, 'Pemakaian Sedikit' => 7, 'Pemakaian Banyak' => 3, 'Mau Putus' => 2],
            'adoption' => ['111K/25Mbps' => 3, '115K/25Mbps' => 3, '198K/100Mbps' => 2, '110K/25Mbps' => 13, '138K/35Mbps' => 3, '115K/100Mbps' => 17, '150K/45Mbps' => 3],
        ],
    ];

    /** @var array<string, array<string, int>> */
    private array $categoryIds = [];

    /** @var array<string, Pop> */
    private array $pops = [];

    /** @var array<string, InternetPackage> */
    private array $packages = [];

    /** @var array<string, CustomerTerminationReason> */
    private array $reasons = [];

    private User $salesAan;

    private User $salesDedy;

    private User $csUser;

    private int $sequence = 0;

    public function run(): void
    {
        Model::withoutEvents(fn () => DB::transaction(function () {
            $this->cleanup();
            $this->masters();
            foreach (self::MONTHLY as $spec) {
                $this->monthlySheet($spec);
            }
            $this->semesterOne();
        }));

        $this->command?->info('CsReportExcelSeeder: data demo Juli–Oktober 2026 & Semester I 2026 siap — buka /reports/cs.');
    }

    private function cleanup(): void
    {
        $ids = Customer::query()->where('customer_code', 'like', self::MARK.'%')->pluck('id');

        foreach ($ids->chunk(500) as $chunk) {
            PackageChangeRequest::query()->whereIn('customer_id', $chunk)->delete();
            DB::table('customer_status_logs')->whereIn('customer_id', $chunk)->delete();
            CustomerAcquisition::query()->whereIn('customer_id', $chunk)->delete();
            CustomerDevice::query()->whereIn('customer_id', $chunk)->delete();
            CustomerService::query()->whereIn('customer_id', $chunk)->delete();
            Customer::query()->whereIn('id', $chunk)->delete();
        }
    }

    private function masters(): void
    {
        $names = ['Pacitan', 'Jetis', 'Whusnet', 'Sumberejo', 'Ngreco', 'Caruban', 'Siman', 'Slahung', 'Pacitan Kota', 'Temon', 'Sambit', 'Sawoo'];
        foreach ($names as $name) {
            $this->pops[$name] = Pop::query()->where('name', $name)->first()
                ?? Pop::create([
                    'code' => self::MARK.Str::upper(Str::slug($name)),
                    'name' => $name,
                    'type' => 'cabang',
                    'status' => 'active',
                ]);
        }

        $reasonNames = array_merge(
            array_keys(self::SEMESTER_REASONS),
            ['Kompetitor / Harga', 'Finansial / Pembayaran', 'Tidak Aktif / Relokasi', 'Kualitas Jaringan / Teknis', 'Tidak memberikan alasan', 'Lain-lain'],
        );
        foreach (array_unique($reasonNames) as $name) {
            $this->reasons[$name] = CustomerTerminationReason::query()->firstOrCreate(['name' => $name], ['is_active' => true]);
        }

        $salesRole = Role::where('code', 'sales')->first();
        $csRole = Role::where('code', 'customer_service')->first() ?? $salesRole;
        $this->salesAan = $this->demoUser('Sales Aan', 'sales-aan', $salesRole);
        $this->salesDedy = $this->demoUser('Sales Dedy', 'sales-dedy', $salesRole);
        $this->csUser = $this->demoUser('CS Lisvi (Demo)', 'cs-lisvi', $csRole);
    }

    private function demoUser(string $name, string $slug, ?Role $role): User
    {
        return User::query()->firstOrCreate(
            ['email' => $slug.'@csx.demo'],
            ['name' => $name, 'password' => Hash::make(Str::random(32)), 'status' => 'active', 'role_id' => $role?->id],
        );
    }

    /** Paket demo per label; harga dalam rupiah. Non-aktif supaya tidak muncul di form. */
    private function package(string $label, int $price): InternetPackage
    {
        return $this->packages[$label] ??= InternetPackage::query()->firstOrCreate(
            ['package_code' => self::MARK.Str::upper(Str::slug($label))],
            [
                'name' => $label,
                'category' => 'Paket Rumahan',
                'package_group' => 'Demo Laporan CS',
                'bandwidth_label' => '-',
                'monthly_price' => $price,
                'is_active' => false,
            ],
        );
    }

    private function pricePackage(int $price): InternetPackage
    {
        return $price === 0
            ? $this->package('Gratis', 0)
            : $this->package('Net'.($price % 1000 === 0 ? intdiv($price, 1000) : $price), $price);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function customer(string $pop, array $attributes, InternetPackage $package, ?float $bill = null): Customer
    {
        $this->sequence++;

        $customer = Customer::create(array_merge([
            'customer_code' => self::MARK.str_pad((string) $this->sequence, 5, '0', STR_PAD_LEFT),
            'full_name' => 'Pelanggan Demo '.$this->sequence,
            'primary_phone' => '0812'.str_pad((string) $this->sequence, 8, '0', STR_PAD_LEFT),
            'pop_id' => $this->pops[$pop]->id,
            'internet_package_id' => $package->id,
            'status' => WorkflowTransition::ACTIVE->value,
            'registration_date' => '2025-06-01 09:00:00',
        ], $attributes));

        CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $package->id,
            'package_name_snapshot' => $package->name,
            'monthly_price' => (float) $package->monthly_price,
            'total_monthly_bill' => $bill ?? (float) $package->monthly_price,
            'service_status' => 'aktif',
        ]);

        return $customer;
    }

    private function statusLog(Customer $customer, string $from, string $to, Carbon|string $at, ?string $note = null): void
    {
        DB::table('customer_status_logs')->insert([
            'customer_id' => $customer->id,
            'from_status' => $from,
            'to_status' => $to,
            'changed_by' => $this->csUser->id,
            'note' => $note,
            'created_at' => $at,
        ]);
    }

    /**
     * ['A' => 2, 'B' => 1] → ['A', 'A', 'B'].
     *
     * @param  array<string|int, int>  $counts
     * @return list<string|int>
     */
    private function expand(array $counts): array
    {
        $out = [];
        foreach ($counts as $key => $count) {
            array_push($out, ...array_fill(0, $count, $key));
        }

        return $out;
    }

    /**
     * Pecah total rupiah ke $n bagian bulat yang jumlahnya persis $total.
     *
     * @return list<int>
     */
    private function split(int $total, int $n): array
    {
        $base = intdiv($total, $n);
        $parts = array_fill(0, $n, $base);
        $parts[$n - 1] += $total - $base * $n;

        return $parts;
    }

    private function day(int $year, int $month, int $index): Carbon
    {
        return Carbon::create($year, $month, ($index % 28) + 1, 9, 0, 0);
    }

    // ── Sheet bulanan (Juli–Oktober 2026) ─────────────────────────────────

    /**
     * @param  array<string, mixed>  $spec  satu elemen MONTHLY
     */
    private function monthlySheet(array $spec): void
    {
        [$year, $month] = array_map('intval', explode('-', $spec['period']));
        $label = self::monthLabel($month);

        // DATA PSB — sumber, OLT, paket; sebagian registrasinya di bulan lain (psb_prior).
        $olts = $this->expand($spec['psb_olt']);
        $sources = $this->expand($spec['psb_source']);
        $prices = $this->expand($spec['psb_price']);
        $registrationDates = [];
        foreach ($spec['psb_prior'] as [$date, $count]) {
            array_push($registrationDates, ...array_fill(0, $count, $date));
        }

        foreach ($olts as $i => $olt) {
            $customer = $this->customer($olt, [
                'full_name' => 'PSB '.$label.' '.($i + 1),
                'registration_date' => $registrationDates[$i] ?? $this->day($year, $month, $i)->toDateTimeString(),
                'sales_user_id' => match ($sources[$i]) {
                    'aan' => $this->salesAan->id,
                    'dedy' => $this->salesDedy->id,
                    default => null,
                },
            ], $this->pricePackage($prices[$i]));

            CustomerAcquisition::create([
                'customer_id' => $customer->id,
                'periode' => $spec['period'],
                'verified_at' => $this->day($year, $month, $i)->addHours(5),
            ]);
        }

        // Registrasi yang belum terpasang (nama & catatan dari daftar "Leads" Excel) —
        // masuk hitungan Registration Completed; blok Leads sendiri tidak ditampilkan.
        foreach ($spec['not_installed'] as $i => [$olt, $name, $reason]) {
            $customer = $this->customer($olt, [
                'full_name' => $name,
                'status' => WorkflowTransition::WAITING_INSTALLATION->value,
                'registration_date' => $this->day($year, $month, $i + 3)->toDateTimeString(),
            ], $this->pricePackage(110000));
            $this->statusLog($customer, 'registered', 'waiting_installation', $this->day($year, $month, $i + 4), $reason);
        }

        // REGISTRATION — Cancelled + kategori.
        $cancelOlts = array_keys($spec['psb_olt']);
        foreach ($this->expand($spec['cancelled']) as $i => $category) {
            $at = $this->day($year, $month, $i + 10);
            $customer = $this->customer($cancelOlts[$i % count($cancelOlts)], [
                'full_name' => 'Registrasi Batal '.$label.' '.($i + 1),
                'status' => WorkflowTransition::REJECTED->value,
                'registration_date' => $at->copy()->subDay()->toDateTimeString(),
                'rejected_at' => $at,
                'cancel_category_id' => $this->masterId(RegistrationCancelCategory::class, $category),
            ], $this->pricePackage(110000));
            $this->statusLog($customer, 'registered', 'rejected', $at, $category);
        }

        // DEACTIVATION + DISMANTLING — OLT, kategori, Revenue Loss, alat sudah/belum diambil.
        $deactOlts = $this->expand($spec['deact_olt']);
        $deactReasons = $this->expand($spec['deact_reason']);
        $bills = $this->split($spec['revenue_loss'], count($deactOlts));
        foreach ($deactOlts as $i => $olt) {
            $this->terminated($olt, $this->day($year, $month, $i), $this->reasons[$deactReasons[$i]]->id, $bills[$i], $i < $spec['retrieved'] ? 'retrieved' : 'not_retrieved', 'Putus '.$label.' '.($i + 1));
        }

        // REACTIVATION — OLT + Recovered Revenue.
        $reactivationOlts = $this->expand($spec['reactivation_olt']);
        $recovered = $this->split($spec['recovered'], count($reactivationOlts));
        foreach ($reactivationOlts as $i => $olt) {
            $customer = $this->customer($olt, ['full_name' => 'Reaktivasi '.$label.' '.($i + 1)], $this->pricePackage(138000), $recovered[$i]);
            $this->statusLog($customer, 'terminated', 'active', $this->day($year, $month, 14 + $i), 'Langganan Lagi');
        }

        // UPGRADE / DOWNGRADE — arah ditentukan harga: upgrade berangkat dari
        // paket Rp50.000, downgrade dari paket Rp500.000; paket tujuan = PACKAGE ADOPTION.
        $from = ['upgrade' => $this->package('Paket Awal 50K', 50000), 'downgrade' => $this->package('Paket Awal 500K', 500000)];
        $changes = array_merge(
            array_map(fn ($olt) => ['upgrade', $olt], $this->expand($spec['upgrade_olt'])),
            array_map(fn ($olt) => ['downgrade', $olt], $this->expand($spec['downgrade_olt'])),
        );
        $targets = $this->expand($spec['adoption']);
        $categories = $this->expand($spec['change_category']);

        foreach ($changes as $i => [$direction, $olt]) {
            $to = $this->package($targets[$i], ((int) $targets[$i]) * 1000);
            $customer = $this->customer($olt, ['full_name' => 'Ganti Paket '.$label.' '.($i + 1)], $to);
            $at = $this->day($year, $month, $i);

            PackageChangeRequest::create([
                'customer_id' => $customer->id,
                'customer_service_id' => $customer->customerService()->value('id'),
                'pop_id' => $customer->pop_id,
                'from_package_id' => $from[$direction]->id,
                'to_package_id' => $to->id,
                'from_monthly_price' => $from[$direction]->monthly_price,
                'to_monthly_price' => $to->monthly_price,
                'category_id' => $this->masterId(PackageChangeCategory::class, $categories[$i]),
                'status' => PackageChangeRequestStatus::DIEKSEKUSI,
                'requested_by' => $this->csUser->id,
                'requested_at' => $at->copy()->subDay(),
                'handled_by' => $this->csUser->id,
                'handled_at' => $at,
            ]);
        }
    }

    /**
     * Id kategori master berdasarkan nama; dibuat kalau belum ada (DB yang
     * kategorinya sudah diubah user tetap bisa ditanami data demo).
     *
     * @param  class-string<RegistrationCancelCategory|PackageChangeCategory>  $model
     */
    private function masterId(string $model, string $name): int
    {
        return $this->categoryIds[$model][$name] ??= $model::query()->firstOrCreate(['name' => $name], ['sort_order' => 99, 'is_active' => true])->id;
    }

    private static function monthLabel(int $month): string
    {
        return ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$month];
    }

    private function terminated(string $olt, Carbon $at, ?int $reasonId, int $bill, string $retrieval, string $name): void
    {
        $customer = $this->customer($olt, [
            'full_name' => $name,
            'status' => WorkflowTransition::TERMINATED->value,
            'terminated_at' => $at,
            'termination_reason_id' => $reasonId,
        ], $this->pricePackage(138000), $bill);

        CustomerDevice::create([
            'customer_id' => $customer->id,
            'device_type' => 'ONT',
            'device_retrieved_at' => $retrieval === 'retrieved' ? $at->copy()->addDays(3) : null,
            'retrieval_waived_at' => $retrieval === 'waived' ? $at->copy()->addDays(3) : null,
        ]);
    }

    // ── Sheet "Report Semester 1" (Januari–Juni 2026) ──────────────────────

    private function semesterOne(): void
    {
        // INSTALLATION 812 — region × bulan, paket per bulan (omzet tiap bulan = Excel).
        foreach (range(1, 6) as $month) {
            $branches = $this->expand(array_map(fn ($perMonth) => $perMonth[$month - 1], self::SEMESTER_INSTALL));
            $prices = $this->expand(self::SEMESTER_PACKAGES[$month]);

            foreach ($branches as $i => $branch) {
                $at = $this->day(2026, $month, $i);
                $customer = $this->customer($branch, [
                    'full_name' => 'PSB '.$month.'-'.($i + 1),
                    'registration_date' => $at->copy()->subDay()->toDateTimeString(),
                ], $this->pricePackage($prices[$i] * 1000));

                CustomerAcquisition::create([
                    'customer_id' => $customer->id,
                    'periode' => sprintf('2026-%02d', $month),
                    'verified_at' => $at,
                ]);
            }
        }

        // DEACTIVATION 444 — region × bulan, alasan (443 + 1 tanpa alasan),
        // Revenue Loss Rp26.928.400, alat 258 sudah / 132 belum / 54 dibebaskan.
        $reasons = $this->expand(self::SEMESTER_REASONS);
        $reasons[] = null;
        $retrievals = $this->expand(['retrieved' => 258, 'not_retrieved' => 132, 'waived' => 54]);
        $bills = $this->split(26928400, 444);
        $n = 0;
        foreach (range(1, 6) as $month) {
            $branches = $this->expand(array_map(fn ($perMonth) => $perMonth[$month - 1], self::SEMESTER_DEACT));
            foreach ($branches as $i => $branch) {
                $reason = $reasons[$n];
                $this->terminated($branch, $this->day(2026, $month, $i), $reason === null ? null : $this->reasons[$reason]->id, $bills[$n], $retrievals[$n], 'Putus '.$month.'-'.($i + 1));
                $n++;
            }
        }

        // REACTIVATION 58 per region (bulan disebar).
        $i = 0;
        foreach ($this->expand(self::SEMESTER_REACTIVATION) as $branch) {
            $customer = $this->customer($branch, ['full_name' => 'Reaktivasi '.($i + 1)], $this->pricePackage(138000));
            $this->statusLog($customer, 'terminated', 'active', $this->day(2026, ($i % 6) + 1, $i), 'Langganan Lagi');
            $i++;
        }
    }
}
