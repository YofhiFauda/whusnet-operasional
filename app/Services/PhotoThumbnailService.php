<?php

namespace App\Services;

use GdImage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Thumbnail foto untuk TAMPILAN KECIL (kotak 112–192 px di halaman Verifikasi,
 * Detail Pelanggan, Detail Task, dst.).
 *
 * Kenapa ada: halaman-halaman itu dulu memuat foto ukuran penuh (±900 KB hasil
 * kompres HP, foto lama 3–5 MB) lalu mengecilkannya lewat CSS. Browser tetap
 * mengunduh file utuh — Verifikasi Survey 2 foto = 1,8 MB / 9,3 detik di Slow 4G.
 * Thumbnail ±30–50 KB memotong itu ±18×. Foto asli TIDAK disentuh: lightbox /
 * pratinjau tetap memakai file asli supaya SN, angka OPM, tanda tangan masih
 * terbaca. docs/plan/kompress/rancangan-thumbnail-tampilan-foto.md
 *
 * Aturan yang sengaja dipegang:
 *  - Thumbnail tinggal di DISK YANG SAMA dengan aslinya, path turunan pasti
 *    `thumbs/{path asli}.jpg` (tanpa kolom DB). Disk sama = sifat aksesnya sama:
 *    foto privat (`local`, mis. foto penarikan alat) thumbnail-nya juga privat.
 *    Jangan pernah menulis thumbnail foto privat ke disk `public`.
 *  - Ekstensi asli dipertahankan di nama thumbnail (`a.png.jpg`) supaya `a.png`
 *    dan `a.jpg` di folder yang sama tidak berbagi satu thumbnail.
 *  - Gagal membuat thumbnail TIDAK BOLEH menggagalkan simpan laporan: cukup log,
 *    tampilan jatuh ke foto asli (lihat `foto_thumb()`).
 */
class PhotoThumbnailService
{
    public const FOLDER = 'thumbs';

    /** Sisi terpanjang (px). Keputusan user 2026-12-10: 480 px (±50 KB). */
    public const MAX_SIDE = 480;

    public const QUALITY = 80;

    /**
     * Perkiraan memori GD per piksel (truecolor 4 byte + overhead). Dipakai untuk
     * menilai muat-tidaknya foto terhadap memory_limit SEBELUM dibuka: kehabisan
     * memori = fatal error yang tidak bisa ditangkap try/catch, request simpan
     * laporan ikut mati. Lebih aman dilewati (tampilan jatuh ke foto asli).
     *
     * Dulu batasnya angka tetap 40 MP — foto kamera HP 6000×8000 (48 MP) di data
     * staging ikut dilewati padahal muat di memory_limit 512 MB (2026-12-10).
     */
    private const BYTES_PER_PIXEL = 5;

    /** Cadangan untuk isi file mentah, thumbnail, dan sisa request. */
    private const MEMORY_HEADROOM_BYTES = 48 * 1024 * 1024;

    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public static function thumbPath(string $path): string
    {
        return self::FOLDER.'/'.ltrim($path, '/').'.jpg';
    }

    public static function isThumbPath(string $path): bool
    {
        return str_starts_with(ltrim($path, '/'), self::FOLDER.'/');
    }

    public static function isImagePath(?string $path): bool
    {
        $extension = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));

        return in_array($extension, self::IMAGE_EXTENSIONS, true);
    }

    public static function exists(string $disk, ?string $path): bool
    {
        $path = trim((string) $path);

        return $path !== '' && Storage::disk($disk)->exists(self::thumbPath($path));
    }

    /**
     * Buat (atau buat ulang) thumbnail. Mengembalikan true kalau thumbnail ada
     * sesudahnya. Tidak pernah melempar exception.
     */
    public static function generate(string $disk, ?string $path): bool
    {
        $path = trim((string) $path);

        if ($path === '' || self::isThumbPath($path) || ! self::isImagePath($path)) {
            return false;
        }

        try {
            $storage = Storage::disk($disk);

            if (! $storage->exists($path)) {
                return false;
            }

            $absolutePath = $storage->path($path);
            $size = @getimagesize($absolutePath);

            if ($size === false) {
                Log::warning('Thumbnail foto dilewati: bukan gambar.', ['disk' => $disk, 'path' => $path]);

                return false;
            }

            if (! self::fitsInMemory($size[0], $size[1], self::memoryLimitBytes(), memory_get_usage())) {
                Log::warning('Thumbnail foto dilewati: tidak muat di memory_limit.', [
                    'disk' => $disk, 'path' => $path, 'dimensi' => $size[0].'x'.$size[1], 'memory_limit' => ini_get('memory_limit'),
                ]);

                return false;
            }

            $source = @imagecreatefromstring((string) $storage->get($path));

            if (! $source instanceof GdImage) {
                Log::warning('Thumbnail foto gagal: GD tidak bisa membaca file.', ['disk' => $disk, 'path' => $path]);

                return false;
            }

            // Perkecil DULU, baru putar sesuai EXIF: memutar foto 48 MP butuh
            // salinan penuh kedua (±240 MB) dan bisa menembus memory_limit;
            // memutar thumbnail 480 px nyaris gratis. Hasil visualnya sama.
            $thumbnail = self::resize($source);
            unset($source);
            $thumbnail = self::applyExifOrientation($thumbnail, $absolutePath, $size[2] ?? null);

            ob_start();
            imagejpeg($thumbnail, null, self::QUALITY);
            $bytes = (string) ob_get_clean();

            return $storage->put(self::thumbPath($path), $bytes);
        } catch (Throwable $e) {
            Log::warning('Thumbnail foto gagal dibuat.', ['disk' => $disk, 'path' => $path, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Apakah foto W×H muat dibuka GD dengan sisa memori sekarang.
     * memory_limit -1 (tanpa batas) = selalu muat.
     */
    public static function fitsInMemory(int $width, int $height, int $memoryLimitBytes, int $memoryUsedBytes): bool
    {
        if ($memoryLimitBytes < 0) {
            return true;
        }

        $needed = $width * $height * self::BYTES_PER_PIXEL + self::MEMORY_HEADROOM_BYTES;

        return $memoryUsedBytes + $needed <= $memoryLimitBytes;
    }

    private static function memoryLimitBytes(): int
    {
        $limit = trim((string) ini_get('memory_limit'));

        if ($limit === '' || $limit === '-1') {
            return -1;
        }

        $value = (int) $limit;

        return match (strtolower(substr($limit, -1))) {
            'g' => $value * 1024 ** 3,
            'm' => $value * 1024 ** 2,
            'k' => $value * 1024,
            default => $value,
        };
    }

    public static function delete(string $disk, ?string $path): void
    {
        $path = trim((string) $path);

        if ($path !== '') {
            Storage::disk($disk)->delete(self::thumbPath($path));
        }
    }

    /**
     * URL thumbnail foto disk `public`, atau null kalau thumbnail belum ada.
     *
     * `?v=` = waktu modifikasi thumbnail: nginx melayani /storage dengan
     * `Cache-Control: immutable` setahun. Kalau foto diganti dengan nama file
     * yang sama lalu thumbnail dibuat ulang, tanpa versi ini browser terus
     * menampilkan thumbnail lama.
     */
    public static function publicUrl(?string $path): ?string
    {
        $path = trim((string) $path);

        if ($path === '' || ! self::exists('public', $path)) {
            return null;
        }

        $thumbPath = self::thumbPath($path);

        return asset('storage/'.$thumbPath).'?v='.Storage::disk('public')->lastModified($thumbPath);
    }

    /**
     * Foto lama (sebelum kompres di HP, ADHOC-366) masih menyimpan arah putar di
     * EXIF. Browser menghormatinya, GD tidak — tanpa koreksi ini thumbnail tampil
     * miring padahal foto aslinya tegak saat dibuka.
     */
    private static function applyExifOrientation(GdImage $image, string $absolutePath, ?int $imageType): GdImage
    {
        if ($imageType !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($absolutePath);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private static function resize(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $thumbnail = imagecreatetruecolor($targetWidth, $targetHeight);

        // JPEG tidak punya transparansi: latar putih, bukan hitam, untuk PNG
        // tanda tangan / screenshot speedtest yang transparan.
        imagefill($thumbnail, 0, 0, imagecolorallocate($thumbnail, 255, 255, 255));
        imagecopyresampled($thumbnail, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $thumbnail;
    }
}
