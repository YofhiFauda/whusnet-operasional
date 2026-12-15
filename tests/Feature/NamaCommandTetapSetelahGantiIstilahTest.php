<?php

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regresi ADHOC-377 (ganti istilah Cabang → Region, Mini POP → POP).
 *
 * Nama command & opsi artisan itu KODE, bukan label: dipakai di runbook,
 * riwayat terminal, skrip deploy. Penggantian istilah massal sempat mengubah
 * `--mini-pop-map`/`--mini-pop-code` jadi `--POP-map`/`--POP-code` padahal
 * `option()` di dalamnya masih membaca nama lama — command langsung gagal
 * "option does not exist" — dan `distributions:backfill-pop-to-cabang` jadi
 * `...-to-region` sementara docs tetap menyebut nama lama.
 */
class NamaCommandTetapSetelahGantiIstilahTest extends TestCase
{
    #[Test]
    public function nama_command_dan_opsi_identifier_lama_tetap_terdaftar(): void
    {
        $commands = $this->app->make(Kernel::class)->all();

        $this->assertArrayHasKey('distributions:backfill-pop-to-cabang', $commands);

        $this->assertTrue(
            $commands['app:import-legacy-sql']->getDefinition()->hasOption('mini-pop-map'),
            'app:import-legacy-sql harus tetap punya opsi --mini-pop-map.'
        );

        $this->assertTrue(
            $commands['app:customer-onboard-verifikasi-excel']->getDefinition()->hasOption('mini-pop-code'),
            'app:customer-onboard-verifikasi-excel harus tetap punya opsi --mini-pop-code.'
        );
    }
}
