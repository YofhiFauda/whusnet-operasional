<?php

namespace App\Console\Commands\Operational;

use App\Enums\DeviceAcquisitionSource;
use App\Enums\WorkflowTransition;
use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerDevice;
use App\Models\CustomerService;
use App\Models\District;
use App\Models\InternetPackage;
use App\Models\Person;
use App\Models\Pop;
use App\Models\User;
use App\Models\Village;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\SimpleExcel\SimpleExcelReader;
use Throwable;

/**
 * Onboarding pelanggan baru dari rekap "LAPORAN_VERIFIKASI" kolektor (kasus
 * pertama: Cabang Pacitan Kota, 2026-11-26) — BEDA dari
 * `CustomerPackageReconcileFromExcelCommand`: command itu MENGOREKSI
 * pelanggan yang SUDAH ADA di sistem, command ini MEMBUAT pelanggan BARU yang
 * belum pernah tersentuh sistem sama sekali (Cabang-nya sendiri sering belum
 * ada di Master POP). Dicek lewat tinker (2026-11-26): 0 Pop bernama
 * "Pacitan Kota", 0 Customer ber-CID "K1X19ARQ%" — rekap Excel ini SATU-
 * SATUNYA sumber data pelanggan tersebut, tidak ada SQL dump lama sebagai
 * acuan.
 *
 * Keputusan user (2026-11-26):
 * - CID di Excel dipakai APA ADANYA (bukan di-generate ulang lewat
 *   `CustomerCidService`) — CID itu sudah pernah di-assign manual/legacy.
 *   Konflik CID (dua orang beda pakai CID sama, atau satu CID "nyasar") WAJIB
 *   dikoreksi lewat `--config` (`name_cid_overrides`), BUKAN ditebak command
 *   ini. Baris yang CID-nya masih bentrok setelah override dilewati +
 *   dilaporkan, tidak pernah ditebak otomatis.
 * - Kecamatan/Desa dibuat APA ADANYA sesuai tulisan Excel, walau beberapa
 *   baris kolomnya tidak konsisten dengan alamat (mis. "Ponorogo"/"Jetis"
 *   padahal alamat lengkapnya "Kec. Pacitan, Kabupaten Pacitan") — bukan
 *   tugas command ini menebak wilayah yang benar.
 * - TIDAK membuat invoice/tagihan sama sekali (baik PSB maupun bulanan) —
 *   tujuan command ini CUMA memasukkan pelanggan ke daftar Pelanggan Aktif.
 *   Billing berikutnya berjalan normal lewat jadwal
 *   `billing:generate-monthly-invoices` begitu pelanggan ini punya
 *   `customer_service` aktif.
 * - Kolom SN PELANGGAN dicatat di `customer_devices.serial_number` (tab
 *   "Perangkat" Detail Pelanggan), BUKAN dicocokkan ke `inventory_serials` —
 *   modul Gudang/Inventory sengaja tidak disentuh command ini.
 * - Baris yang ternyata BUKAN pelanggan Cabang ini (CID-nya milik Cabang lain
 *   yang sudah ada — kolom KECAMATAN rekap kadang "nyasar" ke wilayah Cabang
 *   tetangga) dikeluarkan total lewat `exclude_names` di `--config`, BUKAN
 *   diimport lalu dibersihkan belakangan.
 * - Cabang baru WAJIB punya induk Pusat (`--pusat-code`, sama seperti
 *   `app:import-legacy-sql`) — tidak ada Cabang orphan tanpa `parent_id`.
 *
 * Idempotent: baris dengan CID yang SUDAH ada di `customers` dilewati
 * (dianggap sudah pernah diimport), aman dijalankan ulang.
 */
class CustomerOnboardFromVerifikasiExcelCommand extends Command
{
    protected $signature = 'app:customer-onboard-verifikasi-excel
                        {file : Path Excel sumber (relatif ke base_path, atau absolut)}
                        {--sheet=ALL DATA 2026 : Nama sheet yang dibaca}
                        {--pop-name= : Nama Cabang tujuan. Dibuat baru kalau belum ada (butuh --pop-code & --cid-prefix)}
                        {--pop-code= : Kode Cabang (unique code/pop_code), wajib kalau Cabang belum ada}
                        {--cid-prefix= : cid_prefix Cabang, wajib kalau Cabang belum ada}
                        {--pusat-code= : pop_code dari Pop type=pusat yang sudah ada, wajib kalau Cabang belum ada — Cabang baru jadi anak (parent_id) Pusat itu}
                        {--mini-pop-code= : Kode Mini POP di bawah Cabang (dibuat kalau belum ada)}
                        {--package-code= : package_code InternetPackage yang dipakai semua baris}
                        {--config= : Path JSON koreksi CID per nama baris (lihat docblock kelas)}
                        {--actor-id= : User id pelaku, dicatat sebagai created_by}
                        {--apply : Tulis perubahan ke database. Tanpa flag ini cuma dry-run}';

    protected $description = 'Onboarding pelanggan baru (Customer + CustomerService + CustomerDevice) dari rekap Excel verifikasi kolektor — TANPA membuat invoice (dry-run default)';

    public function handle(): int
    {
        $filePath = $this->argument('file');
        $fullPath = str_starts_with($filePath, '/') ? $filePath : base_path($filePath);
        if (! file_exists($fullPath)) {
            $this->error("File Excel tidak ditemukan: {$fullPath}");

            return self::FAILURE;
        }

        $package = InternetPackage::where('package_code', $this->option('package-code'))->first();
        if (! $package) {
            $this->error("InternetPackage dengan package_code '{$this->option('package-code')}' tidak ditemukan.");

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $actor = null;
        if ($apply) {
            $actorId = $this->option('actor-id');
            $actor = $actorId ? User::find((int) $actorId) : null;
            if (! $actor) {
                $this->error('--apply butuh --actor-id yang valid (dicatat sebagai created_by).');

                return self::FAILURE;
            }
        }

        [$nameCidOverrides, $excludeNames, $configError] = $this->loadConfig();
        if ($configError) {
            $this->error($configError);

            return self::FAILURE;
        }

        $cabang = $this->resolveOrPrepareCabang($apply);
        if (! $cabang) {
            return self::FAILURE;
        }

        $miniPop = $this->resolveOrPrepareMiniPop($cabang, $apply);
        if (! $miniPop) {
            return self::FAILURE;
        }

        $this->info($apply ? 'MODE APPLY — perubahan akan ditulis ke database.' : 'MODE DRY-RUN — tidak ada perubahan ditulis. Jalankan dengan --apply untuk eksekusi.');

        $created = [];
        $skipped = [];
        $seenCidsThisRun = [];

        foreach (SimpleExcelReader::create($fullPath)->fromSheetName((string) $this->option('sheet'))->getRows() as $row) {
            $row = array_combine(array_map('trim', array_keys($row)), array_values($row));

            $namaRaw = trim((string) ($row['NAMA'] ?? ''));
            if ($namaRaw === '') {
                continue;
            }

            if (in_array($namaRaw, $excludeNames, true)) {
                $skipped[] = [$namaRaw, trim((string) ($row['CID'] ?? '')), 'dikecualikan via config (exclude_names) — bukan pelanggan Cabang ini'];

                continue;
            }

            $cid = trim((string) ($row['CID'] ?? ''));
            if (isset($nameCidOverrides[$namaRaw])) {
                $cid = $nameCidOverrides[$namaRaw];
            }

            if ($cid === '') {
                $skipped[] = [$namaRaw, '-', 'CID kosong setelah koreksi config — tidak bisa diimport'];

                continue;
            }

            if (Customer::query()->where('cid', $cid)->exists()) {
                $skipped[] = [$namaRaw, $cid, 'CID sudah ada di sistem — dilewati (idempotent, kemungkinan sudah pernah diimport)'];

                continue;
            }

            if (isset($seenCidsThisRun[$cid]) && $seenCidsThisRun[$cid] !== $namaRaw) {
                $skipped[] = [$namaRaw, $cid, "CID ini di baris lain pada Excel yang sama dipakai nama berbeda ('{$seenCidsThisRun[$cid]}') — konflik belum diselesaikan di --config, dilewati"];

                continue;
            }
            if (isset($seenCidsThisRun[$cid])) {
                // Nama sama, CID sama — baris duplikat murni (revisi rekap),
                // baris pertama sudah diproses, lewati sisanya.
                continue;
            }
            $seenCidsThisRun[$cid] = $namaRaw;

            $fullName = $this->humanizeName($namaRaw);
            $alamat = trim((string) ($row['ALAMAT'] ?? ''));
            $kecamatan = trim((string) ($row['KECAMATAN'] ?? ''));
            $desa = trim((string) ($row['DESA ATAU KELUARAHAN'] ?? $row['DESA ATAU KELURAHAN'] ?? ''));
            $kabupaten = $this->extractKabupaten($alamat) ?: 'Pacitan';

            $activationDate = $this->resolveExcelDate($row['TANGGAL AKTIVASI'] ?? null) ?? now();

            $tagihan = (float) ($row['TAGIHAN'] ?? 0);
            $ppn = (float) ($row['PPN'] ?? 0);
            $totalTagihan = (float) ($row['TOTAL TAGIHAN'] ?? ($tagihan + $ppn));

            $plan = [
                'nama' => $fullName,
                'cid' => $cid,
                'desa' => $desa,
                'kecamatan' => $kecamatan,
                'kabupaten' => $kabupaten,
                'aktivasi' => $activationDate->toDateString(),
                'tagihan' => number_format($totalTagihan, 0, ',', '.'),
            ];

            if ($apply) {
                try {
                    DB::transaction(function () use (
                        $cabang, $miniPop, $package, $actor, $row, $fullName, $cid,
                        $alamat, $kecamatan, $desa, $kabupaten, $activationDate,
                        $tagihan, $ppn, $totalTagihan,
                    ) {
                        $this->createCustomer(
                            $cabang, $miniPop, $package, $actor, $row, $fullName, $cid,
                            $alamat, $kecamatan, $desa, $kabupaten, $activationDate,
                            $tagihan, $ppn, $totalTagihan,
                        );
                    });
                } catch (Throwable $e) {
                    $skipped[] = [$namaRaw, $cid, 'gagal diimport: '.$e->getMessage()];

                    continue;
                }
            }

            $created[] = $plan;
        }

        if ($created !== []) {
            $this->table(['Nama', 'CID', 'Desa', 'Kecamatan', 'Kabupaten', 'Aktivasi', 'Tagihan Bulanan'], array_map('array_values', $created));
        }

        if ($skipped !== []) {
            $this->newLine();
            $this->warn('Dilewati (butuh review manual):');
            $this->table(['Nama Excel', 'CID', 'Alasan'], $skipped);
        }

        $this->newLine();
        $this->info(sprintf(
            '%s: %d %s, %d dilewati.',
            $apply ? 'Selesai' : 'Dry-run selesai',
            count($created),
            $apply ? 'pelanggan dibuat' : 'siap diimport',
            count($skipped),
        ));

        return self::SUCCESS;
    }

    private function createCustomer(
        Pop $cabang,
        Pop $miniPop,
        InternetPackage $package,
        User $actor,
        array $row,
        string $fullName,
        string $cid,
        string $alamat,
        string $kecamatan,
        string $desa,
        string $kabupaten,
        Carbon $activationDate,
        float $tagihan,
        float $ppn,
        float $totalTagihan,
    ): void {
        $city = City::firstOrCreate(['name' => $kabupaten]);
        $district = $kecamatan !== ''
            ? District::firstOrCreate(['city_id' => $city->id, 'name' => $kecamatan])
            : null;
        $village = $district && $desa !== ''
            ? Village::firstOrCreate(['district_id' => $district->id, 'name' => $desa])
            : null;

        $person = Person::create([]);

        $customer = Customer::create([
            'person_id' => $person->id,
            'customer_code' => $cabang->generateRegistrationNumber(),
            'cid' => $cid,
            'full_name' => $fullName,
            'gender' => 'Laki-laki',
            'customer_type' => 'RUMAHAN',
            'primary_phone' => trim((string) ($row['NOMOR TELP'] ?? '')),
            'registration_date' => $activationDate->toDateString(),
            'pop_id' => $cabang->id,
            'mini_pop_id' => $miniPop->id,
            'status' => WorkflowTransition::ACTIVE->value,
            'address' => $alamat,
            'city_id' => $city->id,
            'district_id' => $district?->id,
            'village_id' => $village?->id,
            'internet_package_id' => $package->id,
            'created_by' => $actor->id,
        ]);

        $customer->updateQuietly(['data_completeness_status' => 'lengkap']);

        CustomerAddress::create([
            'customer_id' => $customer->id,
            'full_address' => $alamat,
            'city' => $kabupaten,
            'district' => $kecamatan,
            'village' => $desa,
            'city_id' => $city->id,
            'district_id' => $district?->id,
            'village_id' => $village?->id,
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'internet_package_id' => $package->id,
            'package_name_snapshot' => $package->name,
            'download_speed_snapshot' => $package->download_speed_mbps !== null ? $package->download_speed_mbps.' Mbps' : null,
            'upload_speed_snapshot' => $package->upload_speed_mbps !== null ? $package->upload_speed_mbps.' Mbps' : null,
            'monthly_price' => $tagihan,
            'discount' => 0,
            'ppn' => $ppn,
            'total_monthly_bill' => $totalTagihan,
            'activation_date' => $activationDate->toDateString(),
            'due_date' => $activationDate->copy()->addMonth()->toDateString(),
            'billing_cycle' => 'monthly',
            'service_status' => WorkflowTransition::ACTIVE->value,
            'billing_status' => 'active',
        ]);

        $alatRaw = trim((string) ($row['ALAT'] ?? ''));
        $acquisitionSource = mb_strtolower($alatRaw) === 'sewa' ? DeviceAcquisitionSource::SEWA : null;

        $noteParts = array_filter([
            trim((string) ($row['DID'] ?? '')) !== '' ? 'DID: '.trim((string) $row['DID']) : null,
            trim((string) ($row['PIC'] ?? '')) !== '' ? 'PIC: '.trim((string) $row['PIC']) : null,
            trim((string) ($row['DUKUH'] ?? '')) !== '' ? 'Dukuh: '.trim((string) $row['DUKUH']) : null,
            trim((string) ($row['RT/RW'] ?? '')) !== '' ? 'RT/RW: '.trim((string) $row['RT/RW']) : null,
            'Sumber: LAPORAN_VERIFIKASI (import '.now()->toDateString().')',
        ]);

        CustomerDevice::create([
            'customer_id' => $customer->id,
            'device_type' => CustomerDevice::LEGACY_DEVICE_TYPE,
            'serial_number' => trim((string) ($row['SN PELANGGAN'] ?? '')) ?: null,
            'acquisition_source' => $acquisitionSource,
            'technical_note' => implode(' | ', $noteParts),
        ]);
    }

    private function resolveOrPrepareCabang(bool $apply): ?Pop
    {
        $name = (string) $this->option('pop-name');
        if ($name === '') {
            $this->error('--pop-name wajib diisi.');

            return null;
        }

        $cabang = Pop::query()->where('type', 'cabang')->where('name', $name)->first();
        if ($cabang) {
            return $cabang;
        }

        $code = (string) $this->option('pop-code');
        $cidPrefix = (string) $this->option('cid-prefix');
        if ($code === '' || $cidPrefix === '') {
            $this->error("Cabang '{$name}' belum ada di Master POP — isi --pop-code dan --cid-prefix untuk membuatnya.");

            return null;
        }

        $pusatCode = (string) $this->option('pusat-code');
        if ($pusatCode === '') {
            $this->error("Cabang '{$name}' belum ada di Master POP — isi --pusat-code (pop_code Pop type=pusat yang sudah ada) supaya Cabang baru ini punya induk hierarki.");

            return null;
        }
        $pusat = Pop::query()->where('type', 'pusat')->where('pop_code', $pusatCode)->first();
        if (! $pusat) {
            $this->error("Pop type=pusat dengan pop_code '{$pusatCode}' tidak ditemukan — buat dulu lewat Master POP.");

            return null;
        }

        if (! $apply) {
            // Dry-run: pakai objek sementara (tidak disimpan) supaya preview tetap bisa jalan.
            return new Pop([
                'id' => 0,
                'code' => $code,
                'pop_code' => $code,
                'registration_prefix' => 'RQ',
                'cid_prefix' => $cidPrefix,
                'name' => $name,
                'type' => 'cabang',
                'parent_id' => $pusat->id,
                'status' => 'active',
            ]);
        }

        return Pop::create([
            'code' => $code,
            'pop_code' => $code,
            'registration_prefix' => 'RQ',
            'cid_prefix' => $cidPrefix,
            'name' => $name,
            'type' => 'cabang',
            'parent_id' => $pusat->id,
            'status' => 'active',
        ]);
    }

    private function resolveOrPrepareMiniPop(Pop $cabang, bool $apply): ?Pop
    {
        $code = (string) $this->option('mini-pop-code');
        if ($code === '') {
            $this->error('--mini-pop-code wajib diisi.');

            return null;
        }

        $miniPop = Pop::query()->where('type', 'mini_pop')->where('pop_code', $code)->first();
        if ($miniPop) {
            return $miniPop;
        }

        if (! $apply || $cabang->id === 0) {
            return new Pop([
                'id' => 0,
                'code' => $code,
                'pop_code' => $code,
                'registration_prefix' => $cabang->registration_prefix,
                'cid_prefix' => $cabang->cid_prefix,
                'name' => $code,
                'type' => 'mini_pop',
                'parent_id' => $cabang->id,
                'status' => 'active',
            ]);
        }

        return Pop::create([
            'code' => $code,
            'pop_code' => $code,
            'registration_prefix' => $cabang->registration_prefix,
            'cid_prefix' => $cabang->cid_prefix,
            'name' => $code,
            'type' => 'mini_pop',
            'parent_id' => $cabang->id,
            'status' => 'active',
        ]);
    }

    /**
     * @return array{0: array<string, string>, 1: list<string>, 2: ?string}
     */
    private function loadConfig(): array
    {
        $path = $this->option('config');
        if (! $path) {
            return [[], [], null];
        }

        $fullPath = str_starts_with($path, '/') ? $path : base_path($path);
        if (! file_exists($fullPath)) {
            return [[], [], "File config tidak ditemukan: {$fullPath}"];
        }

        $data = json_decode((string) file_get_contents($fullPath), true);
        if (! is_array($data)) {
            return [[], [], "File config bukan JSON valid: {$fullPath}"];
        }

        return [$data['name_cid_overrides'] ?? [], $data['exclude_names'] ?? [], null];
    }

    /**
     * "didik-febriono" -> "Didik Febriono".
     */
    private function humanizeName(string $raw): string
    {
        return ucwords(str_replace(['-', '_'], ' ', trim($raw)));
    }

    /**
     * Kolom tanggal Excel bisa datang dalam 3 bentuk tergantung format sel
     * aslinya: `DateTimeImmutable` (openspout auto-parse sel berformat
     * tanggal — kasus nyata file verifikasi Pacitan), serial numerik Excel
     * (basis 1899-12-30 — kasus sel berformat angka biasa), atau string
     * tanggal biasa. Ketiganya harus didukung, jangan asumsikan salah satu.
     */
    private function resolveExcelDate(mixed $value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance(Carbon::createFromInterface($value));
        }

        if (is_numeric($value) && (float) $value > 0) {
            return Carbon::create(1899, 12, 30)->addDays((int) $value);
        }

        if (is_string($value) && trim($value) !== '') {
            try {
                return Carbon::parse($value);
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    private function extractKabupaten(string $alamat): ?string
    {
        if (preg_match('/Kabupaten\s+([A-Za-z ]+)/u', $alamat, $m)) {
            return trim($m[1]);
        }

        return null;
    }
}
