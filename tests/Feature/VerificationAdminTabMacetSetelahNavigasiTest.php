<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Pop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Gejala: tab Survey di Verifikasi Admin tidak mau pindah setelah lewat Detail
 * Pelanggan. hx-boost menjalankan ulang script halaman di dokumen yang sama;
 * `const`/`let` di level teratas melempar "already declared", seluruh script
 * batal, dan `switchTab` milik halaman sebelumnya yang terpakai.
 */
class VerificationAdminTabMacetSetelahNavigasiTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function script_halaman_verifikasi_admin_aman_dijalankan_ulang(): void
    {
        $this->loginAsAdmin();
        $pop = Pop::create([
            'name' => 'Region A', 'code' => 'POP-A', 'type' => 'branch',
            'address' => 'Alamat', 'status' => 'active',
        ]);
        $customer = Customer::factory()->create(['pop_id' => $pop->id, 'status' => 'waiting_acc']);

        $html = $this->get(route('customers.verification.admin', $customer))->assertOk()->getContent();

        preg_match_all('/<script>(.*?)<\/script>/s', $html, $matches);
        $script = collect($matches[1])->first(fn (string $body) => str_contains($body, 'function switchTab'));

        $this->assertNotNull($script);
        // Level teratas script halaman = indentasi paling banyak 4 spasi.
        $this->assertDoesNotMatchRegularExpression('/^ {0,4}(const|let|class) /m', $script);
    }
}
