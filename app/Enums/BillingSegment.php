<?php

namespace App\Enums;

use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\PackageCategory;
use Illuminate\Http\Request;

/**
 * Segmen laporan keuangan: Home (non-Bisnis) vs Bisnis.
 *
 * SATU definisi "Bisnis" di seluruh sistem: kategori paket yang diberi role
 * validator Biaya Instalasi di Master Kategori Paket
 * (`package_categories.installation_fee_approval_role_id` terisi,
 * `PackageCategory::scopeBisnis()`). Definisi yang sama dipakai List Pelanggan
 * Bisnis, antrean Verifikasi BD, dan `/customer-acquisitions` — jangan tulis
 * ulang di tempat lain. BUKAN `customers.customer_type`: kolom itu bisa tidak
 * sinkron dengan paket, sedangkan yang menentukan tagihan adalah paketnya.
 *
 * Home = semua yang bukan Bisnis (keputusan user 2026-12-07), supaya
 * Home + Bisnis = total laporan lama — tidak ada tagihan yang hilang dari
 * kedua laporan.
 *
 * Segmen DIBEKUKAN di tagihan saat terbit (`invoices.segment`, diisi
 * `InvoiceObserver::creating()`), bukan dihitung ulang dari paket pelanggan
 * saat laporan dibuka. Pindah paket hanya memengaruhi tagihan periode
 * berikutnya — rincian alasannya di
 * docs/plan/rancangan-laporan-segmen-bisnis.md.
 */
enum BillingSegment: string
{
    case HOME = 'home';
    case BISNIS = 'bisnis';

    public function label(): string
    {
        return match ($this) {
            self::HOME => 'Home',
            self::BISNIS => 'Bisnis',
        };
    }

    /**
     * Segmen dari id paket internet. Paket tanpa kategori, kategori yang
     * tidak ada di Master Kategori Paket, atau paket yang tidak ditemukan →
     * Home (bukan Bisnis = Home).
     */
    public static function forPackageId(?int $packageId): self
    {
        if (! $packageId) {
            return self::HOME;
        }

        $categoryName = InternetPackage::query()->whereKey($packageId)->value('category');

        if (! $categoryName) {
            return self::HOME;
        }

        return PackageCategory::query()->bisnis()->where('name', $categoryName)->exists()
            ? self::BISNIS
            : self::HOME;
    }

    /**
     * Segmen tagihan yang akan terbit = segmen paket yang tercetak di tagihan
     * itu. `invoices.internet_package_id` NOT NULL di DB, jadi tidak perlu
     * jalur cadangan ke paket layanan/pelanggan — semua jalur pembuat tagihan
     * (bulanan, AWAL, manual, denda putus, impor) wajib mengisinya.
     */
    public static function forInvoice(Invoice $invoice): self
    {
        return self::forPackageId($invoice->internet_package_id ? (int) $invoice->internet_package_id : null);
    }

    /**
     * Segmen halaman laporan yang sedang dibuka. Route Bisnis membawa
     * `->defaults('segment', 'bisnis')`; route `/reports/*` lama tidak
     * membawa apa-apa = Home. Nilai dari route, BUKAN query string — kalau
     * dari query string, `/reports/invoices?segment=bisnis` akan membuka
     * laporan Bisnis dengan permission laporan Home.
     */
    public static function fromRoute(Request $request): self
    {
        return self::tryFrom((string) $request->route('segment')) ?? self::HOME;
    }

    /**
     * Permission halaman laporan untuk segmen ini. Bisnis punya feature
     * sendiri (`business_report`), bukan numpang permission laporan Home —
     * aturan repo: tiap halaman punya permission sendiri.
     *
     * @param  string  $homePermission  permission halaman Home yang setara
     * @param  'view'|'export'  $action
     */
    public function permission(string $homePermission, string $action = 'view'): string
    {
        return match ($this) {
            self::HOME => $homePermission,
            self::BISNIS => 'business_report.'.$action,
        };
    }

    /**
     * Nama route laporan untuk segmen ini. Dua pintu, satu controller:
     * Home = `/reports/*` yang sudah ada, Bisnis = `/business-development/reports/*`.
     * View memakai ini supaya form filter & tombol export tidak pernah
     * menyeberang ke laporan segmen lain.
     */
    public function routeName(string $suffix): string
    {
        return match ($this) {
            self::HOME => 'reports.'.$suffix,
            self::BISNIS => 'business-development.reports.'.$suffix,
        };
    }
}
