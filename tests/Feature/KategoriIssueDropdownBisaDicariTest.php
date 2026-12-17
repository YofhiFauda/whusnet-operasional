<?php

namespace Tests\Feature;

use App\Models\TicketIssueCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Dropdown Kategori Issue di form Buat Tiket dulu <select> polos — daftar
 * kategori makin panjang, helpdesk harus gulir manual. Sekarang dibungkus
 * `x-select-search`: bisa diklik (daftar penuh) DAN diketik untuk mencari.
 *
 * Opsinya dirender Alpine `x-for` dari `issueCategories` (bukan Blade), jadi
 * yang dibuktikan di sini cuma struktur HTML-nya; perilaku klik/cari/reset
 * diuji di browser (select-search.js membaca ulang opsi tiap daftar dibuka).
 */
class KategoriIssueDropdownBisaDicariTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function select_kategori_issue_dibungkus_dropdown_yang_bisa_dicari(): void
    {
        $this->loginAsAdmin();
        TicketIssueCategory::create([
            'name' => 'ODP LOS Merah',
            'default_priority' => 'High',
            'sla_source' => 'prioritas',
            'is_active' => true,
        ]);

        $response = $this->get(route('tickets.create'));

        $response->assertOk();
        $response->assertSeeInOrder([
            'x-data="selectSearch(',
            // Label tampilan ikut dikosongkan saat resetForm() — x-model
            // mengubah select.value tanpa event `change`.
            'x-effect="issueCategoryId;',
            'x-model="issueCategoryId"',
            '-- Pilih Kategori Issue --',
            'x-for="c in issueCategories"',
        ], false);
        $response->assertSee('ODP LOS Merah', false);
    }
}
