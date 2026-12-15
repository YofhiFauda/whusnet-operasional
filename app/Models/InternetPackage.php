<?php

namespace App\Models;

use App\Enums\TaskType;
use App\Models\Concerns\RecordsAuditLogs;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable([
    'package_code',
    'old_package_id',
    'name',
    'category',
    'package_group',
    'bandwidth_label',
    'download_speed_mbps',
    'upload_speed_mbps',
    'contention_ratio',
    'monthly_price',
    'ppn',
    'discount_default',
    'total_price',
    'modem',
    'features',
    'max_users',
    'max_additional_devices',
    'ip_address_type',
    'contract_period_months',
    'installation_fee',
    'installation_fee_label',
    'profile',
    'technical_profile',
    'terms',
    'description',
    'is_active',
])]
class InternetPackage extends Model
{
    use RecordsAuditLogs;

    protected string $auditModule = 'Master Paket';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'download_speed_mbps' => 'decimal:2',
            'upload_speed_mbps' => 'decimal:2',
            'contention_ratio' => 'integer',
            'monthly_price' => 'decimal:2',
            'ppn' => 'decimal:2',
            'discount_default' => 'decimal:2',
            'total_price' => 'decimal:2',
            'features' => 'array',
            'max_users' => 'integer',
            'max_additional_devices' => 'integer',
            'contract_period_months' => 'integer',
            'installation_fee' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Daftar paket yang boleh ditampilkan/dipilih untuk user tertentu
     * (Skema 1 — Restriksi Paket per Role, 2026-09-12). Role ber-
     * `is_package_restricted = true` (mis. Sales, Teknisi) cuma boleh
     * lihat paket yang ada di `restricted_packages`; role lain tetap lihat
     * semua paket aktif seperti sebelumnya. Dipakai di SEMUA titik dropdown
     * paket pada form Customer — jangan query InternetPackage mentah lagi
     * di titik-titik itu.
     */
    public function scopeAvailableFor($query, ?User $user)
    {
        $query->active();

        // Restriksi baru berlaku begitu Business Development benar-benar
        // mengisi minimal satu paket ke `restricted_packages`. Selama daftar
        // itu masih kosong (belum sempat diatur), ambigu — sama seperti
        // getAllowedPopIds() untuk ALL_POP (lihat CLAUDE.md § Region Scope) —
        // jadi fail-open (tampilkan semua paket aktif) daripada mengunci
        // total role Sales/Teknisi dari registrasi pelanggan.
        if ($user?->role?->is_package_restricted) {
            $allowedIds = RestrictedPackage::query()->pluck('package_id');
            if ($allowedIds->isNotEmpty()) {
                $query->whereIn('id', $allowedIds);
            }
        }

        return $query;
    }

    public function slaSettings(): HasMany
    {
        return $this->hasMany(PackageSlaSetting::class);
    }

    /**
     * Batas waktu wajib mulai ditangani (Master Timeline), dalam jam, untuk
     * jenis tiket tertentu. Fallback ke TaskType::defaultHandlingSlaHours()
     * kalau paket ini belum diatur admin di Master Timeline SLA.
     */
    public function getHandlingSla(TaskType $type): int
    {
        $setting = $this->relationLoaded('slaSettings')
            ? $this->slaSettings->firstWhere('task_type', $type)
            : $this->slaSettings()->where('task_type', $type->value)->first();

        if ($setting && $setting->is_active) {
            return $setting->sla_hours;
        }

        return $type->defaultHandlingSlaHours();
    }

    public function calculateTotalPrice(): float
    {
        $price = (float) $this->monthly_price;

        if ((float) $this->discount_default > 0) {
            $price -= $price * ((float) $this->discount_default / 100);
        }

        if ((float) $this->ppn > 0) {
            $price += $price * ((float) $this->ppn / 100);
        }

        return round($price, 2);
    }

    /**
     * Label paket untuk tampilan: "KODE - Nama", atau cukup "Nama" kalau
     * kodenya kosong / sama dengan namanya. Banyak paket (mis. "Net150 Khusus")
     * kodenya = namanya, dulu tampil dobel "Net150 Khusus - Net150 Khusus"
     * di list, Quick Hub, modal Ganti Paket, dan Detail Pelanggan
     * (screenshot user 2026-11-28). Satu sumber — jangan rakit
     * `package_code . ' - ' . name` lagi di view.
     */
    public function getDisplayLabelAttribute(): string
    {
        $code = trim((string) $this->package_code);

        if ($code === '' || strcasecmp($code, trim((string) $this->name)) === 0) {
            return (string) $this->name;
        }

        return "{$code} - {$this->name}";
    }

    /**
     * Kecepatan untuk tampilan: "35 Mbps", "12,5 Mbps", "1 Gbps".
     *
     * Sumber utama `download_speed_mbps` (angka), BUKAN `bandwidth_label`:
     * isi label itu teks bebas yang tidak seragam ("Up To 35 Mbps",
     * "70 Mbps 1:8", "-", "Custom") — tampil mentah di dropdown malah bikin
     * user makin bingung. Label cuma dipakai sebagai cadangan untuk paket
     * legacy yang angkanya kosong. Null = kecepatan tidak diketahui; jangan
     * tampilkan "0 Mbps".
     */
    public function getSpeedLabelAttribute(): ?string
    {
        $mbps = (float) $this->download_speed_mbps;

        if ($mbps <= 0 && preg_match('/(\d+(?:[.,]\d+)?)\s*(mbps|gbps)/i', (string) $this->bandwidth_label, $match)) {
            $mbps = (float) str_replace(',', '.', $match[1]) * (strtolower($match[2]) === 'gbps' ? 1000 : 1);
        }

        // < 1 Mbps = hampir pasti salah satuan dari impor legacy (dev
        // 2026-12-15: "Corporate 100 Mbps" tersimpan 0,10 Mbps, "Hemat"
        // 0,01) — kosongkan daripada menampilkan angka yang menyesatkan
        // di sebelah nama paket yang menyebut kecepatan berbeda.
        if ($mbps < 1) {
            return null;
        }

        [$value, $unit] = $mbps >= 1000 ? [$mbps / 1000, 'Gbps'] : [$mbps, 'Mbps'];

        return rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',').' '.$unit;
    }

    /**
     * Teks satu opsi dropdown paket: "Net138 · 35 Mbps · Rp 138.000/bln".
     *
     * Urutan sengaja kode → kecepatan → harga: kecepatan yang paling dicari
     * user ada di tengah, tidak tenggelam di ujung. Kecepatan dilewati kalau
     * tidak diketahui atau sudah tertulis di nama paketnya sendiri (mis.
     * "Home 50 Mbps") supaya tidak dobel. Satu sumber untuk semua dropdown
     * paket — lihat komponen `x-package-options`.
     */
    public function getOptionLabelAttribute(): string
    {
        $label = $this->display_label;
        $speed = $this->speed_label;

        if ($speed !== null && stripos($label, $speed) !== false) {
            $speed = null;
        }

        return implode(' · ', array_filter([$label, $speed, $this->monthly_price_formatted.'/bln']));
    }

    /**
     * Kelompokkan paket untuk <optgroup>: kunci = nama kategori tanpa awalan
     * "Paket " (mis. "Home Broadband"), urut `package_categories.sort_order`;
     * isi tiap kelompok urut harga termurah.
     *
     * Dulu dropdown cuma `orderBy('name')` sehingga paket rumah, bisnis, UKM,
     * dan dedicated tercampur alfabetis (Dedicated100, Net138, NetBLite110,
     * NetP110, ...). Kategori yang tidak ada di master (data legacy) ditaruh
     * di belakang; kategori kosong masuk "Lainnya".
     *
     * @param  Collection<int, self>  $packages
     * @return Collection<string, Collection<int, self>>
     */
    public static function groupForSelect(Collection $packages): Collection
    {
        $categoryOrder = PackageCategory::query()->ordered()->pluck('name')->flip();
        $rank = fn (string $category): array => [$categoryOrder[$category] ?? PHP_INT_MAX, $category === '' ? 1 : 0, $category];

        return $packages
            ->groupBy(fn (self $package): string => trim((string) $package->category))
            ->sortKeysUsing(fn (string $a, string $b): int => $rank($a) <=> $rank($b))
            ->mapWithKeys(fn (Collection $group, string $category): array => [
                ($category === '' ? 'Lainnya' : preg_replace('/^Paket\s+/i', '', $category)) => $group->sortBy([
                    fn (self $a, self $b): int => (float) $a->monthly_price <=> (float) $b->monthly_price,
                    fn (self $a, self $b): int => strcasecmp((string) $a->name, (string) $b->name),
                ])->values(),
            ]);
    }

    public function getMonthlyPriceFormattedAttribute(): string
    {
        return 'Rp '.number_format((float) $this->monthly_price, 0, ',', '.');
    }

    public function getTotalPriceFormattedAttribute(): string
    {
        return 'Rp '.number_format((float) $this->total_price, 0, ',', '.');
    }

    public function getInstallationFeeFormattedAttribute(): string
    {
        if ($this->installation_fee === null) {
            return $this->installation_fee_label ?? '-';
        }

        return 'Rp '.number_format((float) $this->installation_fee, 0, ',', '.');
    }
}
