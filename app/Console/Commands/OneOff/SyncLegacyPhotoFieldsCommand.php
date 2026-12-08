<?php

namespace App\Console\Commands\OneOff;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sekali jalan untuk pelanggan yang SUDAH dimigrasi sebelum importer
 * diperbaiki (laporan user 2026-12-08, Wiwin Widiyanti I1X13ARQ000029):
 * foto legacy ada filenya, tapi tersimpan di kolom yang tidak dibaca
 * kartu foto aplikasi baru.
 *
 *   FOTORUMAH       customer_surveys.survey_photo ("Foto ODP")
 *                   → customer_surveys.house_photo ("Foto Rumah Pelanggan")
 *   FOTOFORMULIR    customer_technical_details.form_photo
 *                   → customer_installations.contract_photo ("Foto Kontrak")
 *   FOTOTTDFORMULIR customer_technical_details.signed_form_photo
 *                   → customer_installations.signature_photo ("Foto TTD Pelanggan")
 *
 * Penanda data legacy = nama file hash TANPA folder. Upload aplikasi baru
 * selalu lewat FileUploadService yang menaruh file di folder (`surveys/…`,
 * `installations/…`), jadi foto hasil kerja teknisi di aplikasi baru tidak
 * akan pernah tersentuh. Kolom tujuan yang sudah terisi juga tidak ditimpa —
 * idempoten, aman diulang.
 *
 * Pakai query builder, bukan Eloquent: ini koreksi letak kolom hasil migrasi
 * (nilainya sama persis), bukan perubahan data oleh pengguna — ribuan baris
 * audit "Data Teknis diubah" cuma jadi sampah di riwayat pelanggan.
 *
 * Importer (MigrateLegacyDataCommand) sudah langsung memetakan ke kolom yang
 * benar, jadi command ini tidak perlu dijalankan setelah impor ulang.
 */
#[Signature('legacy:sync-photo-fields {--dry-run : Tampilkan jumlah tanpa mengubah data}')]
#[Description('Pindahkan foto legacy (rumah, formulir, TTD) ke kolom yang ditampilkan aplikasi baru')]
class SyncLegacyPhotoFieldsCommand extends Command
{
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $housePhotos = $this->syncSurveyHousePhotos($dryRun);
        [$contractPhotos, $signaturePhotos] = $this->syncInstallationFormPhotos($dryRun);

        $prefix = $dryRun ? '[dry-run] akan diisi' : 'Diisi';
        $this->info("{$prefix}: foto rumah {$housePhotos}, foto kontrak {$contractPhotos}, foto TTD {$signaturePhotos}.");

        return self::SUCCESS;
    }

    private function syncSurveyHousePhotos(bool $dryRun): int
    {
        $query = DB::table('customer_surveys')
            ->where(fn ($q) => $q->whereNull('house_photo')->orWhere('house_photo', ''))
            ->whereNotNull('survey_photo')
            ->where('survey_photo', '<>', '')
            ->where('survey_photo', 'not like', '%/%');

        if ($dryRun) {
            return $query->count();
        }

        return $query->update([
            'house_photo' => DB::raw('survey_photo'),
            'survey_photo' => null,
        ]);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function syncInstallationFormPhotos(bool $dryRun): array
    {
        $contract = 0;
        $signature = 0;

        DB::table('customer_technical_details')
            ->where(fn ($q) => $q->where('form_photo', '<>', '')->orWhere('signed_form_photo', '<>', ''))
            ->select(['id', 'customer_id', 'form_photo', 'signed_form_photo'])
            ->chunkById(500, function ($details) use ($dryRun, &$contract, &$signature) {
                // Pemasangan terakhir = yang dibaca halaman Detail
                // ($latestInstallation = sortByDesc('id')).
                $latestInstallations = DB::table('customer_installations')
                    ->whereIn('customer_id', $details->pluck('customer_id'))
                    ->selectRaw('customer_id, MAX(id) as id')
                    ->groupBy('customer_id')
                    ->pluck('id', 'customer_id');

                $installations = DB::table('customer_installations')
                    ->whereIn('id', $latestInstallations->values())
                    ->get(['id', 'contract_photo', 'signature_photo'])
                    ->keyBy('id');

                foreach ($details as $detail) {
                    $installation = $installations->get($latestInstallations->get($detail->customer_id));
                    if (! $installation) {
                        continue;
                    }

                    $changes = [];
                    if ($this->isLegacyFile($detail->form_photo) && blank($installation->contract_photo)) {
                        $changes['contract_photo'] = $detail->form_photo;
                        $contract++;
                    }
                    if ($this->isLegacyFile($detail->signed_form_photo) && blank($installation->signature_photo)) {
                        $changes['signature_photo'] = $detail->signed_form_photo;
                        $signature++;
                    }

                    if ($changes !== [] && ! $dryRun) {
                        DB::table('customer_installations')->where('id', $installation->id)->update($changes);
                    }
                }
            });

        return [$contract, $signature];
    }

    private function isLegacyFile(?string $path): bool
    {
        $path = trim((string) $path);

        return $path !== '' && ! str_contains($path, '/');
    }
}
