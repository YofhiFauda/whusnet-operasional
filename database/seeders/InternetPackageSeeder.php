<?php

namespace Database\Seeders;

use App\Models\InternetPackage;
use App\Models\PackageCategory;
use App\Models\PackageGroup;
use Illuminate\Database\Seeder;

class InternetPackageSeeder extends Seeder
{
    /**
     * Seed WHUSNET internet service package master data.
     */
    public function run(): void
    {
        $packages = $this->packages();

        $categories = collect($packages)->pluck('category')->unique()->values();
        foreach ($categories as $index => $categoryName) {
            PackageCategory::query()->firstOrCreate(
                ['name' => $categoryName],
                [
                    'is_active' => true,
                    'sort_order' => ($index + 1) * 10,
                ]
            );
        }

        // Group tiap paket juga didaftarkan ke master `package_groups`, supaya
        // paket seeder bisa disimpan ulang dari form Edit (validasi group
        // wajib terdaftar untuk kategorinya).
        foreach (collect($packages)->map(fn (array $p) => [$p['category'], $p['package_group']])->unique() as [$categoryName, $groupName]) {
            $category = PackageCategory::query()->where('name', $categoryName)->first();
            PackageGroup::query()->firstOrCreate(
                ['package_category_id' => $category->id, 'name' => $groupName],
                ['is_active' => true],
            );
        }

        foreach ($packages as $package) {
            InternetPackage::query()->updateOrCreate([
                'package_code' => $package['package_code'],
            ], $package);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function packages(): array
    {
        return [
            $this->home('Net138', 'Reguler Broadband Home Internet Only', '35 Mbps', 35, 138000, 'Singleband', [], null, 12, 'Gratis', 'Kontrak 12M'),
            $this->home('Net150', 'Reguler Broadband Home Internet Only', '45 Mbps', 45, 150000, 'Dualband', [], null, 8, 'Gratis', 'Kontrak 8M'),
            $this->home('Net165', 'Reguler Broadband Home Internet Only', '70 Mbps', 70, 165000, 'Dualband', [], null, 6, 'Gratis', 'Kontrak 6M'),
            $this->home('Net198', 'Reguler Broadband Home Internet Only', '200 Mbps', 200, 198000, 'Dualband Wifi6', ['CCTV 1CH'], 200000, 6, 'Gratis + 200rb jika ambil CCTV', 'Kontrak 6M'),

            $this->home('NetTC138', 'Broadband Internet + TV', '40 Mbps', 40, 138000, 'Singleband', ['IPTV'], 50000, 12, 'Rp 50.000', 'Kontrak 12'),
            $this->home('NetTC150', 'Broadband Internet + TV', '70 Mbps', 70, 150000, 'Dualband', ['IPTV'], 50000, 8, 'Rp 50.000', 'Kontrak 8'),
            $this->home('NetTC165', 'Broadband Internet + TV', '100 Mbps', 100, 165000, 'Dualband', ['IPTV'], 50000, 6, 'Rp 50.000', 'Kontrak 6'),
            $this->home('NetTC198', 'Broadband Internet + TV', '150 Mbps', 150, 198000, 'Dualband Wifi6', ['IPTV', 'CCTV 1CH'], 250000, 6, 'Rp 200.000 CCTV + Rp 50.000 IPTV', 'Kontrak 6'),

            // Speed dikoreksi dari 25/30 Mbps ke 35/40 Mbps (2026-11-02) —
            // cocok dengan kolom "Speed" rekap Excel Sambit Okt 2026 yang
            // KONSISTEN di seluruh baris berkode sama (17 baris NetP110 semua
            // 35, 7 baris NetP125 semua 40), bukan tebakan satu baris.
            $this->home('NetP110', 'Penawaran Khusus', '35 Mbps', 35, 110000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            $this->home('NetP125', 'Penawaran Khusus', '40 Mbps', 40, 125000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            // Ditambah 2026-11-21 (rekonsiliasi Region Siman) — kode katalog
            // baru. NetP150 BEDA dari Net150 yang udah ada walau harga/speed
            // kebetulan sama (150000/45Mbps) — dikonfirmasi user ini memang
            // 2 paket terpisah, bukan typo.
            $this->home('NetP130', 'Penawaran Khusus', '40 Mbps', 40, 130000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            $this->home('NetP150', 'Penawaran Khusus', '45 Mbps', 45, 150000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            // Ditambah 2026-11-23 (rekonsiliasi Region Caruban) — kode
            // katalog baru lagi. NetP150B BEDA dari NetP150 (sama harga
            // 150000, speed beda 50 vs 45 Mbps) — bukan typo, dikonfirmasi
            // dari kolom "Paket (Mbps)" excel.
            $this->home('NetP115', 'Penawaran Khusus', '25 Mbps', 25, 115000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            $this->home('NetP150B', 'Penawaran Khusus', '50 Mbps', 50, 150000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),

            $this->businessBroadband('NetSoLite75', '70 Mbps 1:8', 70, 8, 450000, ['Unlimited', '1 AP + 1 Router'], 'IP Private', 500000, 1),
            $this->businessBroadband('NetSoLite100', '100 Mbps 1:8', 100, 8, 550000, ['Unlimited', '1 AP + 1 Router'], 'IP Private', 500000, 1),
            $this->businessBroadband('NetSo100', '100 Mbps 1:4', 100, 4, 700000, ['Unlimited', '1 AP & 1 Router'], '1 Public Static', 250000, 1),
            $this->businessBroadband('NetSo200', '200 Mbps 1:4', 200, 4, 1350000, ['Unlimited', '1 AP & 1 Router'], '1 Public Static', 2500000, 1),
            $this->businessBroadband('NetSo300', '300 Mbps 1:4', 300, 4, 2150000, ['Unlimited', '1 AP & 1 Router'], '1 Public Static', 2500000, 1),
            $this->businessBroadband('NetSo500', '500 Mbps 1:4', 500, 4, 3200000, ['Unlimited', '2 AP & 1 Router'], '2 Public Static', 2500000, 2),
            $this->businessBroadband('NetSo1G', '1 Gbps 1:4', 1000, 4, 5900000, ['Unlimited', '3 AP & 1 Router'], '2 Public Static', 2500000, 3),

            // Net1200/Net1400 dipindah dari Home ke Bisnis Broadband (keputusan
            // user 2026-12-04) — kode & harga tetap, detail bisnis (contention
            // ratio, IP, biaya instalasi) belum dikonfirmasi jadi dibiarkan null
            // lewat package() langsung, bukan businessBroadband().
            // 2026-12-15: dipindah lagi ke kategori sendiri "Paket Custom by
            // Nego" (tetap bertipe Bisnis — role validator dipasang
            // CustomerAcquisitionFeatureSeeder). DB lama: migration
            // 2026_12_15_120000_move_net1200_net1400_to_custom_by_nego_category.
            $this->package('Net1200', 'Paket Custom by Nego', 'Custom by Nego', '400 Mbps', 400, 1200000),
            $this->package('Net1400', 'Paket Custom by Nego', 'Custom by Nego', '400 Mbps', 400, 1400000),

            $this->sme('NetBLite25', 'Up To 35 Mbps', 35, 200000, ['Login Portal', 'Bandwidth Management', '1 AP Wifi6'], 5, 150000, 1),
            $this->sme('NetBLite55', 'Up To 55 Mbps', 55, 250000, ['Login Portal', 'Bandwidth Management', '1 AP Wifi6'], 7, 150000, 1),
            $this->sme('NetBLite110', 'Up To 110 Mbps', 110, 390000, ['Login Portal', 'Bandwidth Management', '1 AP Wifi6 + 1 AP Wifi5'], 15, 250000, 2),
            $this->sme('NetBLite165', 'Up To 165 Mbps', 165, 490000, ['Login Portal', 'Bandwidth Management', '1 AP Wifi6 + 1 AP Wifi6'], 30, 250000, 2),
            $this->sme('NetBLite330', 'Up To 330 Mbps', 330, 690000, ['Login Portal', 'Bandwidth Management', '1 AP Wifi6 + 1 AP Wifi6'], 50, 250000, 2),
            $this->sme('NetBLite550', 'Up To 550 Mbps', 550, 980000, ['Login Portal', 'Bandwidth Management', '1 AP Wifi6 + 1 AP Wifi6'], 60, 250000, 2),

            $this->dedicated('Dedicated100', '100 Mbps', 100, 3500000, ['2 AP Wifi6 & 1 Router'], '1 IP Public', 2500000, 2),
            $this->dedicated('Dedicated250', '250 Mbps', 250, 6500000, ['2 AP Wifi6 & 1 Router'], '1 IP Public', 2500000, 2),
            $this->dedicated('Dedicated500', '500 Mbps', 500, 12000000, ['2 AP Wifi6 & 1 Router'], '2 IP Public', 2500000, 2),
            $this->dedicated('Dedicated1G', '1 Gbps', 1000, 23000000, ['2 AP Wifi6 & 1 Router'], '2 IP Public', 2500000, 2),

            $this->khusus('Net138 Khusus', 'Khusus Broadband Home Internet Only', '50 Mbps', 50, 138000, 'Singleband', [], null, 12, 'Gratis', 'Kontrak 12M'),
            $this->khusus('Net150 Khusus', 'Khusus Broadband Home Internet Only', '100 Mbps', 100, 150000, 'Dualband', [], null, 8, 'Gratis', 'Kontrak 8M'),
            $this->khusus('Net165 Khusus', 'Khusus Broadband Home Internet Only', '150 Mbps', 150, 165000, 'Dualband', [], null, 6, 'Gratis', 'Kontrak 6M'),
            $this->khusus('Net198 Khusus', 'Khusus Broadband Home Internet Only', '200 Mbps', 200, 198000, 'Dualband Wifi6', ['CCTV 1CH'], 200000, 6, 'Gratis + 200rb jika ambil CCTV', 'Kontrak 6M'),

            // Ditambah 2026-12-03 dari rekap harga baru user. Kode lama
            // (NetP110, NetP125, NetTC138/150/165/198, Net138/150/165/198)
            // dipakai beberapa harga berbeda di rekap — dikonfirmasi user
            // ITU PAKET TERPISAH per harga, bukan update harga paket lama,
            // jadi tiap kombinasi harga+speed baru dapat package_code
            // sendiri (suffix B, C, dst) supaya gak overwrite baris lama
            // (package_code = unique key di updateOrCreate di atas).
            // Baris "110.000 Up to 25Mbps" dikonfirmasi BUKAN typo dari
            // NetP110 lama (110.000/35Mbps) — dua paket beda, sengaja dobel
            // harga. Baris "115.000 Up to 25Mbps" dilewati karena identik
            // NetP115 yang sudah ada (duplikat rekap, bukan paket baru).
            $this->home('NetP110B', 'Penawaran Khusus', '25 Mbps', 25, 50000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            $this->home('NetP110C', 'Penawaran Khusus', '25 Mbps', 25, 55000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            $this->home('NetP110D', 'Penawaran Khusus', '25 Mbps', 25, 100000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            $this->home('NetP110E', 'Penawaran Khusus', '25 Mbps', 25, 110000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            $this->home('NetP110F', 'Penawaran Khusus', '25 Mbps', 25, 111000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            $this->home('NetP110G', 'Penawaran Khusus', '25 Mbps', 25, 112000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            // NetP110H (120.000) — rekap Slahung Nov 2026: Excel tulis 'NetP110'
            // di harga 120.000, dikonfirmasi user 2026-12-03 = varian sendiri.
            $this->home('NetP110H', 'Penawaran Khusus', '25 Mbps', 25, 120000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            // NetP110I (84.000) — rekap Slahung Nov 2026: 4 pelanggan ditagih
            // 84.000 (kode Excel '4'/kosong), dikonfirmasi user 2026-12-03.
            $this->home('NetP110I', 'Penawaran Khusus', '25 Mbps', 25, 84000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            $this->home('NetP125B', 'Penawaran Khusus', '30 Mbps', 30, 130000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            $this->home('NetP125C', 'Penawaran Khusus', '30 Mbps', 30, 133000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),
            $this->home('NetP125D', 'Penawaran Khusus', '30 Mbps', 30, 135000, null, [], null, null, '-', 'Khusus pelanggan lama, minimal langganan 6 bulan'),

            // Baris rekap "NetTC138 40Mbps / Net138 50Mbps" dkk nyebut 2
            // kode sekaligus di satu baris harga — dikonfirmasi user itu 2
            // paket terpisah yang kebetulan sama harga, bukan satu paket
            // dgn penamaan ganda. Yang sudah sama persis dgn baris existing
            // (NetTC138 138rb/40, NetTC150 150rb/70, NetTC165 165rb/100,
            // NetTC198 198rb/150, Net198 198rb/200) dilewati (duplikat).
            $this->home('Net138B', 'Reguler Broadband Home Internet Only', '50 Mbps', 50, 138000, 'Singleband', [], null, 12, 'Gratis', 'Kontrak 12M'),
            $this->home('NetTC138B', 'Broadband Internet + TV', '40 Mbps', 40, 144000, 'Singleband', ['IPTV'], 50000, 12, 'Rp 50.000', 'Kontrak 12'),
            $this->home('Net138C', 'Reguler Broadband Home Internet Only', '50 Mbps', 50, 144000, 'Singleband', [], null, 12, 'Gratis', 'Kontrak 12M'),
            $this->home('Net150B', 'Reguler Broadband Home Internet Only', '100 Mbps', 100, 150000, 'Dualband', [], null, 8, 'Gratis', 'Kontrak 8M'),
            $this->home('Net165B', 'Reguler Broadband Home Internet Only', '150 Mbps', 150, 165000, 'Dualband', [], null, 6, 'Gratis', 'Kontrak 6M'),
            // Net165C/D — rekap Slahung Nov 2026: Excel tulis 'Net165' di harga
            // 175.000 & 180.000, dikonfirmasi user 2026-12-03 = varian sendiri
            // (acuan harga, bukan bandwidth). Atribut ikut Net165 dasar.
            $this->home('Net165C', 'Reguler Broadband Home Internet Only', '70 Mbps', 70, 175000, 'Dualband', [], null, 6, 'Gratis', 'Kontrak 6M'),
            $this->home('Net165D', 'Reguler Broadband Home Internet Only', '70 Mbps', 70, 180000, 'Dualband', [], null, 6, 'Gratis', 'Kontrak 6M'),
            $this->home('NetTC198B', 'Broadband Internet + TV', '150 Mbps', 150, 200000, 'Dualband Wifi6', ['IPTV', 'CCTV 1CH'], 250000, 6, 'Rp 200.000 CCTV + Rp 50.000 IPTV', 'Kontrak 6'),
            $this->home('Net198B', 'Reguler Broadband Home Internet Only', '200 Mbps', 200, 200000, 'Dualband Wifi6', ['CCTV 1CH'], 200000, 6, 'Gratis + 200rb jika ambil CCTV', 'Kontrak 6M'),
            $this->home('NetTC198C', 'Broadband Internet + TV', '150 Mbps', 150, 212000, 'Dualband Wifi6', ['IPTV', 'CCTV 1CH'], 250000, 6, 'Rp 200.000 CCTV + Rp 50.000 IPTV', 'Kontrak 6'),
            $this->home('Net198C', 'Reguler Broadband Home Internet Only', '200 Mbps', 200, 212000, 'Dualband Wifi6', ['CCTV 1CH'], 200000, 6, 'Gratis + 200rb jika ambil CCTV', 'Kontrak 6M'),
            $this->home('NetTC198D', 'Broadband Internet + TV', '150 Mbps', 150, 220000, 'Dualband Wifi6', ['IPTV', 'CCTV 1CH'], 250000, 6, 'Rp 200.000 CCTV + Rp 50.000 IPTV', 'Kontrak 6'),
            $this->home('Net198D', 'Reguler Broadband Home Internet Only', '200 Mbps', 200, 220000, 'Dualband Wifi6', ['CCTV 1CH'], 200000, 6, 'Gratis + 200rb jika ambil CCTV', 'Kontrak 6M'),

            // Tier speed baru (250/300/350/400 Mbps) belum ada paket
            // sejenisnya — dikonfirmasi user ikut pola Reguler Home seperti
            // Net138/150/165/198 (tanpa modem/kontrak/biaya khusus karena
            // rekap gak kasih info itu).
            $this->home('Net250', 'Reguler Broadband Home Internet Only', '250 Mbps', 250, 250000, null, [], null, null, 'Gratis', ''),
            $this->home('Net250B', 'Reguler Broadband Home Internet Only', '250 Mbps', 250, 277500, null, [], null, null, 'Gratis', ''),
            $this->home('Net250C', 'Reguler Broadband Home Internet Only', '250 Mbps', 250, 290000, null, [], null, null, 'Gratis', ''),
            $this->home('Net300', 'Reguler Broadband Home Internet Only', '300 Mbps', 300, 300000, null, [], null, null, 'Gratis', ''),
            $this->home('Net300B', 'Reguler Broadband Home Internet Only', '300 Mbps', 300, 303500, null, [], null, null, 'Gratis', ''),
            $this->home('Net350', 'Reguler Broadband Home Internet Only', '350 Mbps', 350, 330000, null, [], null, null, 'Gratis', ''),
            $this->home('Net350B', 'Reguler Broadband Home Internet Only', '350 Mbps', 350, 333000, null, [], null, null, 'Gratis', ''),
            $this->home('Net350C', 'Reguler Broadband Home Internet Only', '350 Mbps', 350, 366000, null, [], null, null, 'Gratis', ''),
            $this->home('Net400', 'Reguler Broadband Home Internet Only', '400 Mbps', 400, 380000, null, [], null, null, 'Gratis', ''),
            $this->home('Net400B', 'Reguler Broadband Home Internet Only', '400 Mbps', 400, 400000, null, [], null, null, 'Gratis', ''),
            $this->home('Net400C', 'Reguler Broadband Home Internet Only', '400 Mbps', 400, 425000, null, [], null, null, 'Gratis', ''),
            $this->home('Net400D', 'Reguler Broadband Home Internet Only', '400 Mbps', 400, 450000, null, [], null, null, 'Gratis', ''),
            $this->home('Net400E', 'Reguler Broadband Home Internet Only', '400 Mbps', 400, 550000, null, [], null, null, 'Gratis', ''),

            // Harga rekap Siman Nov 2026 yang belum punya paket (keputusan
            // user 2026-12-03: "harga menjadi patokan untuk paket", nama =
            // Net + harga dibulatkan ke bawah per 10rb, varian B/C kalau
            // namanya sudah terpakai; bandwidth = kolom Speed Excel).
            // Mis. 122.100 = NetP110 × PPN 11% yang ditagih kolektor apa adanya.
            $this->home('Net120', 'Reguler Broadband Home Internet Only', '40 Mbps', 40, 122100, null, [], null, null, 'Gratis', ''),
            $this->home('Net120B', 'Reguler Broadband Home Internet Only', '40 Mbps', 40, 122200, null, [], null, null, 'Gratis', ''),
            $this->home('Net120C', 'Reguler Broadband Home Internet Only', '40 Mbps', 40, 122500, null, [], null, null, 'Gratis', ''),
            $this->home('Net140', 'Reguler Broadband Home Internet Only', '45 Mbps', 45, 144300, null, [], null, null, 'Gratis', ''),
            $this->home('Net140B', 'Reguler Broadband Home Internet Only', '45 Mbps', 45, 144500, null, [], null, null, 'Gratis', ''),
            $this->home('Net160', 'Reguler Broadband Home Internet Only', '55 Mbps', 55, 166500, null, [], null, null, 'Gratis', ''),
            // Net160B/Net220B — harga 166500 & 225000 ditambahkan user 2026-12-04.
            // Nama dasar (Net160/Net220) sudah terpakai untuk harga yang sama,
            // jadi pakai varian B sesuai skema penamaan sebelumnya.
            $this->home('Net160B', 'Reguler Broadband Home Internet Only', '55 Mbps', 55, 166500, null, [], null, null, 'Gratis', ''),
            $this->home('Net170', 'Reguler Broadband Home Internet Only', '55 Mbps', 55, 177000, null, [], null, null, 'Gratis', ''),
            $this->home('Net210', 'Reguler Broadband Home Internet Only', '75 Mbps', 75, 210900, null, [], null, null, 'Gratis', ''),
            $this->home('Net220', 'Reguler Broadband Home Internet Only', '110 Mbps', 110, 225000, null, [], null, null, 'Gratis', ''),
            $this->home('Net220B', 'Reguler Broadband Home Internet Only', '110 Mbps', 110, 225000, null, [], null, null, 'Gratis', ''),
        ];
    }

    /**
     * @param  array<int, string>  $features
     * @return array<string, mixed>
     */
    private function home(
        string $code,
        string $group,
        string $bandwidthLabel,
        int $downloadSpeed,
        int $monthlyPrice,
        ?string $modem,
        array $features,
        ?int $installationFee,
        ?int $contractMonths,
        string $installationFeeLabel,
        string $terms,
    ): array {
        return $this->package($code, 'Paket Home Broadband', $group, $bandwidthLabel, $downloadSpeed, $monthlyPrice, [
            'modem' => $modem,
            'features' => $features,
            'contract_period_months' => $contractMonths,
            'installation_fee' => $installationFee,
            'installation_fee_label' => $installationFeeLabel,
            'terms' => $terms,
        ]);
    }

    /**
     * @param  array<int, string>  $features
     * @return array<string, mixed>
     */
    private function businessBroadband(
        string $code,
        string $bandwidthLabel,
        int $downloadSpeed,
        int $contentionRatio,
        int $monthlyPrice,
        array $features,
        string $ipAddressType,
        int $installationFee,
        int $maxAdditionalDevices = 0,
    ): array {
        return $this->package($code, 'Paket Bisnis Broadband', 'Bisnis Broadband 1:4 & 1:8', $bandwidthLabel, $downloadSpeed, $monthlyPrice, [
            'contention_ratio' => $contentionRatio,
            'features' => $features,
            'ip_address_type' => $ipAddressType,
            'contract_period_months' => 12,
            'installation_fee' => $installationFee,
            'installation_fee_label' => 'Rp '.number_format($installationFee, 0, ',', '.'),
            'terms' => 'Masa kontrak 1 Tahun',
            'max_additional_devices' => $maxAdditionalDevices,
        ]);
    }

    /**
     * @param  array<int, string>  $features
     * @return array<string, mixed>
     */
    private function sme(
        string $code,
        string $bandwidthLabel,
        int $downloadSpeed,
        int $monthlyPrice,
        array $features,
        int $maxUsers,
        int $registrationFee,
        int $maxAdditionalDevices = 0,
    ): array {
        return $this->package($code, 'Paket Bisnis UKM', 'Cafe & Warung Kopi / UKM', $bandwidthLabel, $downloadSpeed, $monthlyPrice, [
            'features' => $features,
            'max_users' => $maxUsers,
            'installation_fee' => $registrationFee,
            'installation_fee_label' => 'Biaya Registrasi Rp '.number_format($registrationFee, 0, ',', '.'),
            'max_additional_devices' => $maxAdditionalDevices,
        ]);
    }

    /**
     * @param  array<int, string>  $features
     * @return array<string, mixed>
     */
    private function dedicated(
        string $code,
        string $bandwidthLabel,
        int $downloadSpeed,
        int $monthlyPrice,
        array $features,
        string $ipAddressType,
        int $installationFee,
        int $maxAdditionalDevices = 0,
    ): array {
        return $this->package($code, 'Paket Bisnis Dedicated', 'Internet Bisnis Dedicated', $bandwidthLabel, $downloadSpeed, $monthlyPrice, [
            'features' => $features,
            'ip_address_type' => $ipAddressType,
            'contract_period_months' => 12,
            'installation_fee' => $installationFee,
            'installation_fee_label' => 'Rp '.number_format($installationFee, 0, ',', '.'),
            'terms' => 'Masa kontrak 1 Tahun',
            'max_additional_devices' => $maxAdditionalDevices,
        ]);
    }

    private function khusus(
        string $code,
        string $group,
        string $bandwidthLabel,
        int $downloadSpeed,
        int $monthlyPrice,
        ?string $modem,
        array $features,
        ?int $installationFee,
        ?int $contractMonths,
        string $installationFeeLabel,
        string $terms,
    ): array {
        return $this->package($code, 'Paket Internet Khusus', $group, $bandwidthLabel, $downloadSpeed, $monthlyPrice, [
            'modem' => $modem,
            'features' => $features,
            'contract_period_months' => $contractMonths,
            'installation_fee' => $installationFee,
            'installation_fee_label' => $installationFeeLabel,
            'terms' => $terms,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function package(
        string $code,
        string $category,
        string $group,
        string $bandwidthLabel,
        int $downloadSpeed,
        int $monthlyPrice,
        array $overrides = [],
    ): array {
        return array_merge([
            'package_code' => $code,
            'name' => $code,
            'category' => $category,
            'package_group' => $group,
            'bandwidth_label' => $bandwidthLabel,
            'download_speed_mbps' => $downloadSpeed,
            'upload_speed_mbps' => null,
            'contention_ratio' => null,
            'monthly_price' => $monthlyPrice,
            'ppn' => 0,
            'discount_default' => 0,
            'total_price' => $monthlyPrice,
            'modem' => null,
            'features' => [],
            'max_users' => null,
            'ip_address_type' => null,
            'contract_period_months' => null,
            'installation_fee' => null,
            'installation_fee_label' => null,
            'profile' => null,
            'technical_profile' => null,
            'terms' => null,
            'description' => null,
            'is_active' => true,
        ], $overrides);
    }
}
