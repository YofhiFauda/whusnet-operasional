<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Upload latar foto (Lapis 2, docs/plan/kompress/rancangan-kompresi-foto-sisi-perangkat.md §4).
 *
 * Foto dikirim SENDIRI ke staging selagi teknisi masih mengisi form, lalu
 * form hanya membawa token. Tujuannya: tombol Simpan tidak lagi menunggu
 * upload foto di sinyal lemah, dan foto yang sudah terkirim tidak perlu
 * diulang saat sinyal putus / gagal validasi.
 *
 * Tanpa tabel: token adalah payload terenkripsi (APP_KEY) yang membawa
 * pemilik, path, nama asli, MIME, dan kedaluwarsa. Tak bisa dipalsukan, dan
 * pemeriksaan cukup dekripsi + cek file — tidak ada baris DB yang harus
 * dibersihkan atau disinkronkan dengan isi disk.
 *
 * Disk `local` (privat): foto bukti bisa memuat data pelanggan, dan file
 * staging belum terikat ke pelanggan mana pun — tidak boleh punya URL publik.
 */
class StagedUploadService
{
    public const DISK = 'local';

    public const ROOT = 'staging';

    public const TTL_HOURS = 24;

    /** Batas file staging aktif per user — supaya endpoint tidak jadi tempat buang file. */
    public const MAX_ACTIVE_PER_USER = 50;

    public function hasQuota(User $user): bool
    {
        return count(Storage::disk(self::DISK)->files($this->folder($user))) < self::MAX_ACTIVE_PER_USER;
    }

    public function store(UploadedFile $file, User $user): string
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $path = $file->storeAs($this->folder($user), Str::uuid()->toString().'.'.$extension, self::DISK);

        return Crypt::encryptString(json_encode([
            'u' => $user->id,
            'p' => $path,
            'n' => $this->safeName($file->getClientOriginalName(), $extension),
            'm' => $file->getMimeType(),
            'e' => Carbon::now()->addHours(self::TTL_HOURS)->getTimestamp(),
        ]));
    }

    /**
     * Ubah token kembali jadi file — null bila token rusak, milik user lain,
     * kedaluwarsa, atau file-nya sudah tidak ada. Pemanggil memperlakukan
     * null sebagai "field kosong", sehingga validasi controller yang
     * memutuskan (wajib → ditolak dengan pesan biasa), bukan 500.
     *
     * Flag `test=true` pada UploadedFile DISENGAJA: file ini bukan hasil
     * upload request yang sedang berjalan, jadi `is_uploaded_file()` pasti
     * false dan `isValid()` akan menolaknya. Asal file aman — disk privat,
     * folder milik user ini, sudah divalidasi saat staging — dan controller
     * tetap memvalidasi ulang (image, ukuran).
     */
    public function resolve(string $token, User $user): ?UploadedFile
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        if (! is_array($payload) || (int) ($payload['u'] ?? 0) !== (int) $user->id) {
            return null;
        }

        if ((int) ($payload['e'] ?? 0) < Carbon::now()->getTimestamp()) {
            return null;
        }

        $path = (string) ($payload['p'] ?? '');
        if (! str_starts_with($path, $this->folder($user).'/') || str_contains($path, '..')) {
            return null;
        }

        $disk = Storage::disk(self::DISK);
        if (! $disk->exists($path)) {
            return null;
        }

        return new UploadedFile($disk->path($path), (string) ($payload['n'] ?? basename($path)), $payload['m'] ?? null, null, true);
    }

    /** Hapus file staging lebih tua dari batas usia. Mengembalikan jumlah file terhapus. */
    public function prune(Carbon $olderThan, bool $dryRun = false): int
    {
        $disk = Storage::disk(self::DISK);
        $removed = 0;

        foreach ($disk->allFiles(self::ROOT) as $path) {
            if ($disk->lastModified($path) >= $olderThan->getTimestamp()) {
                continue;
            }
            if (! $dryRun) {
                $disk->delete($path);
            }
            $removed++;
        }

        return $removed;
    }

    private function folder(User $user): string
    {
        return self::ROOT.'/'.$user->id;
    }

    /**
     * Nama asli dipakai `FileUploadService` hanya untuk ekstensinya
     * (`getClientOriginalExtension()`), tapi tetap dibersihkan supaya tidak
     * membawa path atau karakter aneh dari klien.
     */
    private function safeName(string $name, string $extension): string
    {
        $base = Str::of(pathinfo($name, PATHINFO_FILENAME))->limit(80, '')->replaceMatches('/[^\pL\pN _.-]/u', '')->trim()->value();

        return ($base !== '' ? $base : 'foto').'.'.$extension;
    }
}
