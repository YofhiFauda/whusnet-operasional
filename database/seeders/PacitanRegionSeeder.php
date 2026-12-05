<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\District;
use App\Models\Village;
use Illuminate\Database\Seeder;

class PacitanRegionSeeder extends Seeder
{
    /**
     * Master wilayah Kabupaten Pacitan (12 kecamatan, 166 desa + 5 kelurahan).
     *
     * Nama dan jumlah: Lampiran Permendagri 137/2017 (Jawa Timur, Kab. Pacitan,
     * kode 35.01). Ejaan mengikuti dokumen itu (Jetiskidul, Tanjunglor, Pagerkidul,
     * Pagerlor). Permendagri 72/2019 & 58/2021 belum dicek ulang untuk Pacitan.
     *
     * Kode pos per desa:
     * - Kecamatan Pacitan (25 kelurahan/desa): dari nomor.net
     *   https://www.nomor.net/_kodepos.php?_i=desa-kodepos&daerah=Kecamatan-Kab.-Pacitan&jobs=Pacitan&asc=000011111&sby=000000&no1=2&prov=Pacitan
     * - 11 kecamatan lain: satu kode per kecamatan, sama untuk semua desanya di
     *   nomor.net (https://www.nomor.net/_kodepos.php?_i=desa-kodepos&daerah=Kab.&jobs=Pacitan&perhal=1000&urut=&asc=000101&sby=000000&no1=2).
     * Dokumen Permendagri tidak memuat kode pos.
     *
     * "Ketro Harjo" ada di daftar nomor.net, tetapi tidak ada di Permendagri
     * (Tulakan 16 desa) — tidak dimasukkan. "Slagi" BUKAN desa: dusun di Desa
     * Tanjungsari (konfirmasi user); tulisan Excel "Slagi" dikoreksi lewat
     * `wilayah_fixes` di config onboarding.
     */
    public function run(): void
    {
        $city = retry(5, function () {
            return City::query()->firstOrCreate(['name' => 'Pacitan']);
        }, 100);

        foreach ($this->districts() as $districtName => $villages) {
            $districtModel = retry(5, function () use ($city, $districtName) {
                return District::query()->firstOrCreate([
                    'city_id' => $city->id,
                    'name' => $districtName,
                ]);
            }, 100);

            foreach ($villages as $villageName => $postalCode) {
                retry(5, function () use ($districtModel, $villageName, $postalCode) {
                    Village::query()->updateOrCreate([
                        'district_id' => $districtModel->id,
                        'name' => $villageName,
                    ], [
                        'postal_code' => $postalCode,
                    ]);
                }, 100);
            }
        }
    }

    /**
     * @return array<string, array<string, string>> kecamatan => [desa/kelurahan => kode pos]
     */
    private function districts(): array
    {
        return [
            'Arjosari' => $this->withPostal('63581', [
                'Arjosari', 'Borang', 'Gayuhan', 'Gegeran', 'Gembong', 'Gunungsari', 'Jatimalang', 'Jetiskidul',
                'Karanggede', 'Karangrejo', 'Kedungbendo', 'Mangunharjo', 'Mlati', 'Pagutan', 'Sedayu', 'Temon', 'Tremas',
            ]),
            'Bandar' => $this->withPostal('63583', [
                'Bandar', 'Bangunsari', 'Jeruk', 'Kledung', 'Ngunut', 'Petungsinarang', 'Tumpuk', 'Watupatok',
            ]),
            'Donorojo' => $this->withPostal('63554', [
                'Belah', 'Cemeng', 'Donorojo', 'Gedompol', 'Gendaran', 'Kalak', 'Klepu', 'Sawahan', 'Sekar', 'Sendang',
                'Sukodono', 'Widoro',
            ]),
            'Kebonagung' => $this->withPostal('63561', [
                'Banjarjo', 'Gawang', 'Gembuk', 'Kalipelus', 'Karanganyar', 'Karangnongko', 'Katipugal', 'Kebonagung',
                'Ketepung', 'Ketro', 'Klesem', 'Mantren', 'Plumbungan', 'Punjung', 'Purwoasri', 'Sanggrahan', 'Sidomulyo',
                'Wonogondo', 'Worawari',
            ]),
            'Nawangan' => $this->withPostal('63584', [
                'Gondang', 'Jetis Lor', 'Mujing', 'Nawangan', 'Ngromo', 'Pakis Baru', 'Penggung', 'Sempu', 'Tokawi',
            ]),
            'Ngadirojo' => $this->withPostal('63572', [
                'Bodag', 'Bogoharjo', 'Cangkring', 'Cokrokembang', 'Hadiluwih', 'Hadiwarno', 'Ngadirojo', 'Nogosari',
                'Pagerejo', 'Sidomulyo', 'Tanjunglor', 'Tanjungpuro', 'Wiyoro', 'Wonoasri', 'Wonodadi Kulon',
                'Wonodadi Wetan', 'Wonokarto', 'Wonosobo',
            ]),
            'Pacitan' => [
                // Kelurahan
                'Baleharjo' => '63511',
                'Pacitan' => '63512',
                'Pucangsewu' => '63513',
                'Sidoharjo' => '63514',
                'Ploso' => '63515',
                // Desa
                'Arjowinangun' => '63516',
                'Menadi' => '63517',
                'Bangunsari' => '63518',
                'Banjarsari' => '63518',
                'Bolosingo' => '63518',
                'Kayen' => '63518',
                'Kembang' => '63518',
                'Mentoro' => '63518',
                'Nanggungan' => '63518',
                'Ponggok' => '63518',
                'Purworejo' => '63518',
                'Sambong' => '63518',
                'Sedeng' => '63518',
                'Semanten' => '63518',
                'Sirnoboyo' => '63518',
                'Sukoharjo' => '63518',
                'Sumberharjo' => '63518',
                'Tambakrejo' => '63518',
                'Tanjungsari' => '63518',
                'Widoro' => '63518',
            ],
            'Pringkuku' => $this->withPostal('63552', [
                'Candi', 'Dadapan', 'Dersono', 'Glinggangan', 'Jlubang', 'Ngadirejan', 'Pelem', 'Poko', 'Pringkuku',
                'Sobo', 'Sugihwaras', 'Tamanasri', 'Watukarung',
            ]),
            'Punung' => $this->withPostal('63553', [
                'Bomo', 'Gondosari', 'Kebonsari', 'Kendal', 'Mantren', 'Mendolo Kidul', 'Mendolo Lor', 'Piton', 'Ploso',
                'Punung', 'Sooka', 'Tinatar', 'Wareng',
            ]),
            'Sudimoro' => $this->withPostal('63573', [
                'Gunungrejo', 'Karangmulyo', 'Ketanggung', 'Klepu', 'Pagerkidul', 'Pagerlor', 'Sembowo', 'Sudimoro',
                'Sukorejo', 'Sumberejo',
            ]),
            'Tegalombo' => $this->withPostal('63582', [
                'Gedangan', 'Gemaharjo', 'Kasihan', 'Kebondalem', 'Kemuning', 'Ngreco', 'Ploso', 'Pucangombo', 'Tahunan',
                'Tahunan Baru', 'Tegalombo',
            ]),
            'Tulakan' => $this->withPostal('63571', [
                'Bubakan', 'Bungur', 'Gasang', 'Jatigunung', 'Jetak', 'Kalikuning', 'Ketro', 'Kluwih',
                'Losari', 'Ngile', 'Nglaran', 'Ngumbul', 'Padi', 'Tulakan', 'Wonoanti', 'Wonosidi',
            ]),
        ];
    }

    /**
     * Kecamatan yang hanya punya satu kode pos di sumber: semua desanya memakai kode itu.
     *
     * @param  list<string>  $villages
     * @return array<string, string>
     */
    private function withPostal(string $postalCode, array $villages): array
    {
        return array_fill_keys($villages, $postalCode);
    }
}
