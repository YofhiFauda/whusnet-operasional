<?php

namespace App\Services;

use App\Models\Customer;
use App\Support\DeviceRetrievalPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class FileUploadService
{
    /**
     * Dapatkan pengenal unik pelanggan (CID / Customer Code / Request ID).
     * Contoh output: C00RQ00012, RQ00012
     */
    public static function getCustomerIdentifier(?Customer $customer): string
    {
        if (! $customer) {
            return 'UNKNOWN';
        }

        return trim((string) ($customer->cid ?: ($customer->customer_code ?: ($customer->old_request_id ?: ($customer->old_customer_id ?: sprintf('RQ%05d', $customer->id))))));
    }

    /**
     * Dapatkan nama bersih pelanggan untuk penamaan file.
     * Contoh output: Budi Santoso
     */
    public static function getCustomerName(?Customer $customer): string
    {
        if (! $customer) {
            return 'Pelanggan';
        }

        $name = trim(preg_replace('/[^A-Za-z0-9 _-]/', '', $customer->full_name ?? 'Pelanggan'));

        return $name !== '' ? $name : 'Pelanggan';
    }

    /**
     * 2. Registrasi Pelanggan
     * Aturan folder: registrations/{type}
     * Contoh format: rumah_C00RQ00012_Budi Santoso.jpg
     */
    public static function uploadCustomerRegistrationDoc(UploadedFile $file, Customer $customer, string $type): string
    {
        $customerId = self::getCustomerIdentifier($customer);
        $customerName = self::getCustomerName($customer);
        $ext = $file->getClientOriginalExtension();

        if ($type === 'rumah') {
            $folder = 'surveys/rumah';
            $baseName = "rumah_{$customerId}_{$customerName}";
        } elseif ($type === 'kontrak') {
            $folder = 'installations/kontrak';
            $baseName = "kontrak_{$customerId}_{$customerName}";
        } else {
            $folder = "registrations/{$type}";
            $baseName = "{$type}_{$customerId}_{$customerName}";
        }

        $fileName = self::getUniqueFileName($folder, $baseName, $ext);

        return self::store($file, $folder, $fileName, 'public');
    }

    /**
     * 3. Laporan Hasil Survey
     * Aturan folder:
     * - surveys/rumah = rumah_C00RQ00012_Budi Santoso.jpg
     * - surveys/odp   = odp_C00RQ00012_Budi Santoso.jpg
     */
    public static function uploadSurveyPhoto(UploadedFile $file, Customer $customer, string $photoType): string
    {
        $customerId = self::getCustomerIdentifier($customer);
        $customerName = self::getCustomerName($customer);
        $ext = $file->getClientOriginalExtension();

        if (in_array(strtolower($photoType), ['house', 'rumah'], true)) {
            $folder = 'surveys/rumah';
            $prefix = 'rumah';
        } else {
            $folder = 'surveys/odp';
            $prefix = 'odp';
        }

        $baseName = "{$prefix}_{$customerId}_{$customerName}";
        $fileName = self::getUniqueFileName($folder, $baseName, $ext);

        return self::store($file, $folder, $fileName, 'public');
    }

    /**
     * 4. Laporan Hasil Pemasangan (PSB)
     * Aturan folder:
     * - installations/pemasangan = pemasangan_C00RQ00012_Budi Santoso.jpg
     * - installations/kontrak    = kontrak_C00RQ00012_Budi Santoso.jpg
     * - installations/ttd        = ttd_C00RQ00012_Budi Santoso.jpg
     * - installations/speedtests = speedtest_C00RQ00012_Budi Santoso.jpg
     */
    public static function uploadInstallationPhoto(UploadedFile $file, Customer $customer, string $photoType): string
    {
        $customerId = self::getCustomerIdentifier($customer);
        $customerName = self::getCustomerName($customer);
        $ext = $file->getClientOriginalExtension();

        $folder = match (strtolower($photoType)) {
            'kontrak', 'contract' => 'installations/kontrak',
            'ttd', 'signature' => 'installations/ttd',
            'speedtest', 'speedtests' => 'installations/speedtests',
            default => 'installations/pemasangan',
        };

        $prefix = match (strtolower($photoType)) {
            'kontrak', 'contract' => 'kontrak',
            'ttd', 'signature' => 'ttd',
            'speedtest', 'speedtests' => 'speedtest',
            default => 'pemasangan',
        };

        $baseName = "{$prefix}_{$customerId}_{$customerName}";
        $fileName = self::getUniqueFileName($folder, $baseName, $ext);

        return self::store($file, $folder, $fileName, 'public');
    }

    /**
     * 5. Laporan Maintenance
     * Aturan folder:
     * - maintenance/opm       = opm_C00RQ00012_Budi Santoso.jpg
     * - maintenance/speedtest = speedtest_C00RQ00012_Budi Santoso.jpg
     */
    public static function uploadMaintenancePhoto(UploadedFile $file, ?Customer $customer, string $photoType): string
    {
        $customerId = self::getCustomerIdentifier($customer);
        $customerName = self::getCustomerName($customer);
        $ext = $file->getClientOriginalExtension();

        if (strtolower($photoType) === 'opm') {
            $folder = 'maintenance/opm';
            $prefix = 'opm';
        } else {
            $folder = 'maintenance/speedtest';
            $prefix = 'speedtest';
        }

        $baseName = "{$prefix}_{$customerId}_{$customerName}";
        $fileName = self::getUniqueFileName($folder, $baseName, $ext);

        return self::store($file, $folder, $fileName, 'public');
    }

    /**
     * Foto kondisi modem hasil pengambilan alat (task DEAC, ADHOC-86) dan
     * modem diantar pelanggan (ADHOC-88). Folder: device-retrieval/.
     *
     * Disimpan di disk PRIVAT `local` (bukan `public`): fotonya memuat rumah /
     * lokasi pelanggan, dan nama file memuat CID + nama — dulu URL publiknya
     * bisa ditebak dan dibuka tanpa login. Disajikan lewat
     * DeviceRetrievalPhotoController. Lihat App\Support\DeviceRetrievalPhoto.
     */
    public static function uploadDeviceRetrievalPhoto(UploadedFile $file, ?Customer $customer): string
    {
        $customerId = self::getCustomerIdentifier($customer);
        $customerName = self::getCustomerName($customer);
        $ext = $file->getClientOriginalExtension();

        $folder = DeviceRetrievalPhoto::FOLDER;
        $baseName = "kondisi-alat_{$customerId}_{$customerName}";

        // Cek KEDUA disk, bukan cuma `local`: file lama yang belum dipindah
        // command one-off masih di `public` dengan nama yang sama — tanpa ini
        // nama baru bisa bentrok lalu tertimpa saat file lama dipindah.
        $fileName = "{$baseName}.{$ext}";
        $counter = 2;
        while (DeviceRetrievalPhoto::exists("{$folder}/{$fileName}")) {
            $fileName = "{$baseName}_{$counter}.{$ext}";
            $counter++;
        }

        return self::store($file, $folder, $fileName, DeviceRetrievalPhoto::DISK);
    }

    /**
     * Foto bukti rute kabel melintang jalan (ADHOC-205). `bukti` = saat
     * Pemasangan, `penarikan` = saat Deact. Disimpan per kejadian, jadi nama
     * file membawa jenisnya supaya bisa dibedakan saat audit.
     */
    public static function uploadCableCrossingPhoto(UploadedFile $file, ?Customer $customer, string $photoType): string
    {
        $customerId = self::getCustomerIdentifier($customer);
        $customerName = self::getCustomerName($customer);
        $ext = $file->getClientOriginalExtension();

        $folder = 'cable-crossings';
        $prefix = $photoType === 'penarikan' ? 'penarikan' : 'bukti';
        $baseName = "kabel-melintang-{$prefix}_{$customerId}_{$customerName}";
        $fileName = self::getUniqueFileName($folder, $baseName, $ext);

        return self::store($file, $folder, $fileName, 'public');
    }

    /**
     * 6. Bukti Transfer Pembayaran
     * Aturan folder: payments/{id_pelanggan}/{awal|bulanan}
     * Contoh format:
     * - pembayaran-awal_02-06-2026_RQ00012_Budi Santoso.jpg
     * - bulan_02-07-2026_RQ00012_Budi Santoso.jpg
     */
    public static function uploadPaymentProof(UploadedFile $file, ?Customer $customer, ?string $invoiceType, string $paymentDate): string
    {
        $customerId = self::getCustomerIdentifier($customer);
        $customerName = self::getCustomerName($customer);
        $ext = $file->getClientOriginalExtension();

        // Gunakan format DD-MM-YYYY agar aman di OS filesystem (menghindari subfolder tak sengaja akibat karakter '/')
        $timestamp = strtotime($paymentDate);
        $dateStr = $timestamp ? date('d-m-Y', $timestamp) : date('d-m-Y');

        $type = strtolower((string) ($invoiceType ?: 'bulanan'));
        if ($type === 'awal') {
            $category = 'awal';
            $prefix = 'pembayaran-awal';
        } else {
            $category = 'bulanan';
            $prefix = 'bulan';
        }

        $folder = "payments/{$customerId}/{$category}";
        $baseName = "{$prefix}_{$dateStr}_{$customerId}_{$customerName}";
        $fileName = self::getUniqueFileName($folder, $baseName, $ext);

        return self::store($file, $folder, $fileName, 'public');
    }

    /**
     * 7. Bukti Fisik Klaim Kerugian Gudang (Fase 2 Prioritas 1,
     * kontrol-anti-manipulasi.md §2) — foto kondisi barang rusak, BAP
     * kehilangan, atau foto stock opname. Beda dari method lain di file ini:
     * gak terikat `Customer` (klaim gudang berbasis Item/Region/teknisi, bukan
     * pelanggan) — makanya nama file pakai timestamp+random, bukan
     * identitas pelanggan.
     * Aturan folder: warehouse/evidence/{type} (type: lost/damaged/opname)
     */
    public static function uploadWarehouseEvidence(UploadedFile $file, string $type): string
    {
        $ext = $file->getClientOriginalExtension();
        $folder = 'warehouse/evidence/'.strtolower($type);
        $baseName = strtolower($type).'_'.now()->format('Ymd_His');

        $fileName = self::getUniqueFileName($folder, $baseName, $ext);

        return self::store($file, $folder, $fileName, 'public');
    }

    /**
     * Simpan file lalu langsung buatkan thumbnail tampilan (disk yang sama).
     *
     * Satu titik untuk SEMUA jalur upload foto: thumbnail dibuat saat simpan,
     * bukan saat halaman dibuka — kunjungan pertama verifikator tidak menanggung
     * resize, dan thumbnail disajikan statis. Gagal bikin thumbnail tidak
     * menggagalkan simpan (PhotoThumbnailService tidak pernah melempar);
     * tampilan jatuh ke foto asli. PDF/non-gambar dilewati.
     */
    private static function store(UploadedFile $file, string $folder, string $fileName, string $disk): string
    {
        $path = $file->storeAs($folder, $fileName, $disk);

        if ($path) {
            PhotoThumbnailService::generate($disk, $path);
        }

        return $path;
    }

    /**
     * Pastikan nama file unik di folder storage disk public jika sudah ada file berformat sama.
     */
    private static function getUniqueFileName(string $folder, string $baseName, string $ext): string
    {
        $fileName = "{$baseName}.{$ext}";
        $counter = 2;

        while (Storage::disk('public')->exists("{$folder}/{$fileName}")) {
            $fileName = "{$baseName}_{$counter}.{$ext}";
            $counter++;
        }

        return $fileName;
    }
}
