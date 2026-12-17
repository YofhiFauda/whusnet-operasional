<?php

namespace Tests\Unit;

use App\Support\GlobalSearchInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Routing bentuk ketikan Global Search (ADHOC-395, rancangan §5). Kalau baris
 * di sini salah, ketikan nomor dokumen menyapu banyak tabel sekaligus.
 */
class GlobalSearchInputRoutingTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function kinds(): array
    {
        return [
            'nomor tiket' => ['TKT-20261214-000001', GlobalSearchInput::KIND_TICKET],
            'nomor tiket huruf kecil' => ['tkt-2026', GlobalSearchInput::KIND_TICKET],
            'nomor task FOP' => ['TFOP-20261214-000001', GlobalSearchInput::KIND_FOP_TASK],
            'nomor task' => ['TASK-20261214-000001', GlobalSearchInput::KIND_TASK],
            'nomor pembayaran' => ['PAY-TAG-20261201-000001', GlobalSearchInput::KIND_PAYMENT],
            'nomor invoice TAG' => ['TAG-20261201-000001', GlobalSearchInput::KIND_INVOICE],
            'nomor invoice ACT' => ['ACT-2026', GlobalSearchInput::KIND_INVOICE],
            'MAC lengkap' => ['AA:BB:CC:DD:EE:FF', GlobalSearchInput::KIND_MAC],
            'MAC potongan strip' => ['aa-bb-cc', GlobalSearchInput::KIND_MAC],
            'HP 08' => ['081234567890', GlobalSearchInput::KIND_PHONE],
            'HP +62 berspasi' => ['+62 812-3456-7890', GlobalSearchInput::KIND_PHONE],
            'CID' => ['C1X4ARQ000631', GlobalSearchInput::KIND_CODE],
            'SN berdigit' => ['ZTEG12345', GlobalSearchInput::KIND_CODE],
            'nama satu kata' => ['budi', GlobalSearchInput::KIND_NAME],
            'nama dua kata' => ['yuni fitri', GlobalSearchInput::KIND_NAME],
            'nama usaha berdigit berspasi' => ['Toko 99 Jaya', GlobalSearchInput::KIND_NAME],
        ];
    }

    #[Test]
    #[DataProvider('kinds')]
    public function ketikan_diarahkan_ke_bentuk_yang_benar(string $raw, string $expectedKind): void
    {
        $this->assertSame($expectedKind, GlobalSearchInput::parse($raw)?->kind);
    }

    #[Test]
    public function nomor_task_fop_tidak_tertelan_aturan_task(): void
    {
        $this->assertSame(GlobalSearchInput::KIND_FOP_TASK, GlobalSearchInput::parse('TFOP-2026')->kind);
        $this->assertSame(GlobalSearchInput::KIND_TASK, GlobalSearchInput::parse('TASK-2026')->kind);
    }

    #[Test]
    public function ketikan_kurang_dari_tiga_karakter_tidak_menghasilkan_pencarian(): void
    {
        $this->assertNull(GlobalSearchInput::parse('ab'));
        $this->assertNull(GlobalSearchInput::parse('   a  '));
        $this->assertNull(GlobalSearchInput::parse(''));
    }

    #[Test]
    public function wildcard_persen_dibuang_supaya_tidak_mencocokkan_semua_baris(): void
    {
        $this->assertNull(GlobalSearchInput::parse('%%%'));
        $this->assertSame('budi', GlobalSearchInput::parse('%budi%')->term);
    }

    #[Test]
    public function hp_membawa_inti_nomor_untuk_pencarian_toleran(): void
    {
        $input = GlobalSearchInput::parse('0812-3456-7890');

        $this->assertSame('81234567890', $input->phoneCore);
    }

    #[Test]
    public function ketikan_dipotong_di_panjang_maksimum(): void
    {
        $input = GlobalSearchInput::parse(str_repeat('a', 200));

        $this->assertSame(GlobalSearchInput::MAX_LENGTH, mb_strlen($input->term));
    }

    #[Test]
    public function kata_nama_dibatasi_empat_dan_kata_satu_huruf_dibuang(): void
    {
        $input = GlobalSearchInput::parse('a budi sri yuni fitri ani');

        $this->assertSame(['budi', 'sri', 'yuni', 'fitri'], $input->nameWords());
    }
}
