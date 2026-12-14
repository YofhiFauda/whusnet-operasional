<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuditLogs;
use App\Services\EffectiveAccessService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

#[Fillable([
    'code',
    'pop_code',
    'registration_prefix',
    'cid_prefix',
    'name',
    'type',
    'parent_id',
    'uplink_node_id',
    'address',
    'village',
    'district',
    'city',
    'latitude',
    'longitude',
    'pic_name',
    'pic_phone',
    'status',
])]
class Pop extends Model
{
    use HasFactory, RecordsAuditLogs;

    protected string $auditModule = 'Region';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'uplink_node_id' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function distributions(): HasMany
    {
        return $this->hasMany(Distribution::class);
    }

    /**
     * Kode `type` yang boleh punya Anak Gudang (ADHOC-54). `mini_pop`
     * SENGAJA gak masuk — itu titik distribusi fisik (klaster ODC), bukan
     * kantor region berstaf yang butuh gudang+admin gudang sendiri. Lihat
     * docs/plan/warehouse/warehouse_inventory_asset_traceability_analysis.md §29.1.
     *
     * @var list<string>
     */
    public const WAREHOUSE_TYPES = ['pusat', 'cabang'];

    /**
     * Konstanta dulu, bukan query — dipakai Service pas nulis
     * `inventory_balances`/`inventory_transfers` buat MENOLAK mini_pop
     * sebagai gudang sebelum baris kesimpan, bukan sesudahnya.
     */
    public function isWarehouse(): bool
    {
        return in_array($this->type, self::WAREHOUSE_TYPES, true);
    }

    /**
     * `isPusat()`/`isCabang()` — dua dari `WAREHOUSE_TYPES` di atas, dipakai
     * titik yang butuh cek SATU sisi spesifik (mis. RECEIVE cuma boleh di
     * Pusat, ISSUE cuma boleh dari Region), beda dari `isWarehouse()` yang
     * cek "salah satu dari dua-duanya". Ditambah karena 3 Service (`InventoryReceiveService`,
     * `InventoryTransferService`, `InventoryIssueService`) sebelumnya
     * masing-masing nulis `$pop->type !== 'pusat'`/`'cabang'` sendiri-sendiri
     * — string literal gampang divergen/typo (ketauan audit 2026-09-02).
     */
    public function isPusat(): bool
    {
        return $this->type === 'pusat';
    }

    public function isCabang(): bool
    {
        return $this->type === 'cabang';
    }

    public function scopeWarehouse($query)
    {
        return $query->whereIn('type', self::WAREHOUSE_TYPES);
    }

    /**
     * Naik dari sebuah id Region (bisa POP) sampai ketemu Region bertipe
     * `cabang` — satu sumber kebenaran buat "dua Region ini satu Region atau
     * beda Region", dipakai guard lintas-region di `InventoryService`,
     * `NetworkPortAssignmentService`, dan `NetworkNode::resolvePop()`.
     *
     * BERHENTI di Region, JANGAN naik ke akar. Hierarki produksi tiga tingkat:
     * Pusat > Region > POP (`app:import-legacy-sql --pusat-code` memasang
     * `parent_id` Region ke Pusat). Versi lama naik sampai akar, jadi semua
     * Region terbaca sebagai Pusat dan guard lintas-region lolos diam-diam
     * (Jetis = Sandya). Dijaga `CabangResolutionUnderPusatTest`.
     *
     * Pusat (atau Region tanpa Region di atasnya) mengembalikan akarnya
     * sendiri — Pusat bukan bagian Region mana pun. Pohon Region dangkal, jadi
     * walk ini aman tanpa cache.
     */
    public static function resolveCabangId(?int $popId): ?int
    {
        if ($popId === null) {
            return null;
        }

        $pop = self::find($popId);

        if (! $pop) {
            return null;
        }

        $node = $pop;
        while ($node && ! $node->isCabang() && $node->parent_id) {
            $node = self::find($node->parent_id);
        }

        return $node?->id ?? $pop->id;
    }

    /**
     * @return HasMany<InventoryBalance, $this>
     */
    public function inventoryBalances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class);
    }

    /**
     * Get the parent Region.
     *
     * @return BelongsTo<Pop, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Pop::class, 'parent_id');
    }

    /**
     * Get the child Region.
     *
     * @return HasMany<Pop, $this>
     */
    public function uplinkNode(): BelongsTo
    {
        return $this->belongsTo(NetworkNode::class, 'uplink_node_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Pop::class, 'parent_id');
    }

    /**
     * Aset berserial DEPLOYED langsung di POP ini (tanpa OLT/Switch
     * tujuan) — pasangan `NetworkNode::deployedSerials()` (§16.1). Bukan stok
     * Gudang (`current_pop_id`).
     *
     * @return HasMany<InventorySerial, $this>
     */
    public function directlyDeployedSerials(): HasMany
    {
        return $this->hasMany(InventorySerial::class, 'current_infrastructure_pop_id');
    }

    public function deployedSerials(): HasMany
    {
        return $this->hasMany(InventorySerial::class, 'current_mini_pop_id');
    }

    public function userRoleScopeTargets(): HasMany
    {
        return $this->hasMany(UserRoleScopeTarget::class);
    }

    /**
     * Get identifier sequences for this Region.
     *
     * @return HasMany<PopSequence, $this>
     */
    public function sequences(): HasMany
    {
        return $this->hasMany(PopSequence::class);
    }

    /**
     * Get payments recorded under this Region.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Get the users assigned to this Region.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users()
    {
        return $this->belongsToMany(User::class, 'user_pops');
    }

    /**
     * User yang ditunjuk jadi PIC Gudang region ini (role `pic_gudang`,
     * `status = active`). SENGAJA bersumber dari tabel `warehouse_pop_pics`,
     * BUKAN dari scope Region user (`user_role_scopes`) — scope cuma menjawab
     * "data mana yang boleh dia lihat", sedangkan penunjukan PIC menjawab
     * "gudang mana yang dia urus". Teknisi keliling (scope `all_pop`) bisa
     * saja cuma PIC di 1 region; menyimpulkan dari scope akan salah.
     *
     * @return BelongsToMany<User, $this>
     */
    public function gudangPics(): BelongsToMany
    {
        // withPivot('id') — view "Kelola PIC Gudang per Region" butuh id
        // baris pivot buat tombol cabut penunjukan (WarehousePopPicController::destroy()).
        return $this->belongsToMany(User::class, 'warehouse_pop_pics')->withPivot('id')->where('status', 'active');
    }

    /**
     * Satu-satunya definisi "apakah region ini sudah punya PIC Gudang aktif?"
     * — dipakai buat membedakan hak Region Admin region ber-PIC vs region
     * belum ber-PIC (docs/plan/warehouse/rancangan-teknisi-pic-gudang-cabang.md §7.2).
     * Jangan ditulis ulang di controller/service lain.
     */
    public function hasActivePicGudang(): bool
    {
        return $this->gudangPics()->exists();
    }

    /**
     * Nama Penanggung Jawab (PIC) gudang / Region:
     * Prioritaskan user PIC Gudang aktif (tabel warehouse_pop_pics),
     * fallback ke field pic_name master Region jika belum ada penunjukan user.
     */
    public function getPicDisplayNameAttribute(): ?string
    {
        if ($this->relationLoaded('gudangPics')) {
            $names = $this->gudangPics->pluck('name')->filter()->values();
            if ($names->isNotEmpty()) {
                return $names->implode(', ');
            }
        } elseif ($this->hasActivePicGudang()) {
            return $this->gudangPics()->pluck('name')->implode(', ');
        }

        return $this->pic_name ?: null;
    }

    /**
     * Scope a query to only include Region accessible by the given user.
     *
     * @param  Builder  $query
     * @param  User|null  $user
     * @return Builder
     */
    public function scopeForUser($query, $user = null)
    {
        $user = $user ?? Auth::user();

        if (! $user) {
            return $query->whereRaw('1 = 0'); // return empty if no user
        }

        // Fase 5.5 — pakai EffectiveAccessService, BUKAN pivot user_pops via
        // whereHas('users'). Dua bug di versi lama:
        //  1. Jalur user_pops TIDAK paham pop_tree — user ber-scope pop_tree bisa
        //     lihat daftar Region yang salah di dropdown (kebocoran lintas region).
        //  2. Cek akses penuh memakai role NAME ('Owner'/'Admin'/'Admin Pusat')
        //     padahal seluruh repo pakai role CODE, dan 'Admin Pusat' tidak ada
        //     di RoleSeeder → cek itu praktis mati.
        // getAllowedPopIds() sudah resolve pop_tree DAN di-cache Redis;
        // hasAllPopAccess() menangani deny-by-default (scope kosong ≠ akses penuh).
        $access = app(EffectiveAccessService::class);

        if ($access->hasAllPopAccess($user)) {
            return $query; // akses semua Region — tanpa filter
        }

        // Scope kosong → whereIn('id', []) → tidak ada Region (deny-by-default).
        return $query->whereIn($this->getTable().'.id', $access->getAllowedPopIds($user));
    }

    /**
     * Generate a registration number (customer_code) for a new customer.
     *
     * Format: {registration_prefix}{######}
     * Example: RQ000001
     *
     * This code is PERMANENT — it stays linked to the customer for life
     * and becomes the base of the CID after activation.
     * When a customer is terminated, this bare "RQ######" portion is displayed in the UI.
     */
    public function generateRegistrationNumber(): string
    {
        if (! $this->cid_prefix) {
            throw new LogicException('Region cid_prefix belum dikonfigurasi.');
        }
        if (! $this->registration_prefix) {
            throw new LogicException('Region registration_prefix belum dikonfigurasi.');
        }

        $prefix = $this->registration_prefix;

        // Cek bentrok mencakup Region ini + POP di bawahnya (POP mewarisi
        // cid_prefix Region-nya), TIDAK lebih. Dulu `parent_id ?? id`: di
        // hierarki prod Pusat > Region > POP, parent_id sebuah Region = Pusat,
        // sehingga cek bentrok mencakup pelanggan SEMUA Region dan nomor yang
        // dipakai Region lain dilompati — Caruban (tertinggi RQ000385) memberi
        // pendaftar baru RQ000412, RQ000580, RQ000581 (prod 2026-12-14).
        // REQ ID unik PER Region (UNIQUE pop_id, customer_code); CID tetap
        // unik karena cid_prefix beda. Dijaga
        // `RegistrationNumberJumpsOverOtherRegionNumbersTest`.
        $branchPopId = self::resolveCabangId($this->id) ?? $this->id;

        $candidateCode = DB::transaction(function () use ($prefix, $branchPopId): string {
            $sequence = PopSequence::query()
                ->where('pop_id', $this->id)
                ->where('sequence_type', PopSequence::TYPE_REGISTRATION)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = PopSequence::create([
                    'pop_id' => $this->id,
                    'sequence_type' => PopSequence::TYPE_REGISTRATION,
                    'current_number' => 0,
                ]);
            }

            // Sinkronisasi counter: pastikan current_number >= nomor tertinggi
            // yang sudah ada di tabel customers untuk Region ini (menghindari collision
            // akibat data import/migrasi yang memiliki kode lebih tinggi dari counter).
            $prefixLen = strlen($prefix) + 1;
            $maxExistingNumber = Customer::where('pop_id', $this->id)
                ->where('customer_code', 'like', $prefix.'%')
                ->selectRaw("MAX(CAST(SUBSTRING(customer_code, {$prefixLen}) AS UNSIGNED)) as max_num")
                ->value('max_num') ?? 0;

            if ($maxExistingNumber >= $sequence->current_number) {
                $sequence->current_number = $maxExistingNumber;
            }

            // Loop sampai menemukan kode yang belum dipakai DI REGION INI
            do {
                $sequence->current_number++;
                $candidate = sprintf('%s%06d', $prefix, $sequence->current_number);
            } while (
                Customer::where('customer_code', $candidate)
                    ->where(function ($q) use ($branchPopId) {
                        $q->where('pop_id', $branchPopId)
                            ->orWhereHas('pop', fn ($pq) => $pq->where('parent_id', $branchPopId));
                    })
                    ->exists()
            );

            $sequence->save();

            return $candidate;
        });

        return $candidateCode;
    }

    /**
     * Extract the bare sequential registration ID from a customer_code.
     * Used for display when a customer is terminated.
     *
     * Example: "C00RQ000001" → "RQ000001"
     *
     * Strips the leading cid_prefix and "00" OLT placeholder, leaving only
     * the registration_prefix + 6-digit number which is the permanent identifier.
     */
    public function extractBareRegistrationId(string $customerCode): string
    {
        $prefix = $this->cid_prefix;
        if ($prefix !== '' && str_starts_with($customerCode, $prefix.'00')) {
            return substr($customerCode, strlen($prefix) + 2);
        }

        // Fallback: return as-is if format doesn't match.
        return $customerCode;
    }

    /**
     * Resolve the correct display identifier for a customer based on their status.
     *
     * Alur sesuai spesifikasi-pop-distribusi-cid.md:
     *
     *   Status pending/survey/installation/installed/terminated
     *     → REQ ID murni: "RQ######"
     *
     *   Status active/suspended + `customers.cid` SUDAH terisi
     *     → pakai CID tersimpan apa adanya: "{cid_prefix}{mini_pop}{dist_code}{req_id}"
     *       Contoh: D2X6CRQ001296 — termasuk CID legacy yang segmen distribusinya
     *       "XX" (C1XXRQ000011) karena distribusinya memang tidak diketahui.
     *
     *   Status active/suspended + CID belum pernah digenerate
     *     → Format default: "{cid_prefix}00{req_id}"
     *       Contoh: C00RQ001296
     */
    public function resolveDisplayId(Customer $customer): string
    {
        $status = strtolower((string) ($customer->status ?? ''));
        $reqId = $this->extractBareRegistrationId($customer->customer_code);

        // Status gagal/reject/putus hanya menampilkan REQ ID murni
        $bareStatuses = ['terminated', 'failed', 'rejected', 'putus', 'gagal'];
        if (in_array($status, $bareStatuses, true)) {
            return $reqId;
        }

        // CID tersimpan = identitas OTORITATIF pelanggan; kalau sudah ada,
        // itu yang ditampilkan.
        //
        // SENGAJA tidak lagi mensyaratkan `distribution_id` terisi. Dulu begitu,
        // dan akibatnya 331 pelanggan aktif hasil migrasi legacy — yang CID-nya
        // sudah ada (mis. C1XXRQ000011, segmen distribusi "XX" karena tidak
        // diketahui) tapi `distribution_id`-nya NULL — ditampilkan sebagai
        // "C00RQ000011": CID karangan yang tidak pernah ada di kenyataan, beda
        // dari nilai di kolom `cid`, dan tidak ketemu waktu dicari.
        if ($customer->cid) {
            return $customer->cid;
        }

        // Default untuk status lainnya (registrasi, pending, aktif, dsb)
        // Format default C00RQ######
        return sprintf('%s00%s', $this->cid_prefix, $reqId);
    }

    /**
     * Rumus CID — SATU-SATUNYA (ADHOC-107 K3). Jangan dipanggil langsung dari
     * controller; pakai CustomerCidService::resolve(), yang juga menegakkan
     * kapan CID boleh ada (status active/suspended).
     *
     * Format: {cid_prefix Region}{segmen POP}{kode Distribusi}{REQ ID}
     *   - segmen POP  = pop_code POP dikurangi cid_prefix-nya; '0' kalau belum ada
     *   - kode Distribusi  = distribution.code; '0' kalau belum ada
     * Contoh: tanpa POP & Distribusi `C00RQ000631`, POP C1 saja
     * `C10RQ000631`, POP C1 + Distribusi 4A `C14ARQ000631`.
     */
    public function generateComplexCid(Customer $customer, ?Distribution $distribution = null): string
    {
        $prefix = $this->cid_prefix;
        $oltNumber = $this->resolveMiniPopSegment($customer);
        // Default distribusi = "0" (belum di-assign distribusi manapun),
        // sesuai skema Skema 2/3 di ID_NUMBERING_RULES.md. Dulu "XX" —
        // diganti karena "XX" bukan bagian dari skema penomoran resmi,
        // cuma placeholder ad-hoc yang bikin CID default kelihatan seperti
        // segmen distribusi asli padahal belum pernah di-assign.
        $distCode = $distribution ? $distribution->code : '0';

        // Use the permanent registration identifier part only, e.g. "RQ000001".
        $reqId = $this->extractBareRegistrationId($customer->customer_code);

        return sprintf('%s%s%s%s', $prefix, $oltNumber, $distCode, $reqId);
    }

    /**
     * Generate the PPPOE username format for this customer.
     * Format: {CID}_{DESA}_{NAMA}
     */
    public function generatePppoeUsername(Customer $customer, ?Distribution $distribution = null): string
    {
        $cid = $this->generateComplexCid($customer, $distribution);
        $villageName = strtoupper(str_replace(' ', '', $customer->village?->name ?? 'UNK'));
        $customerName = strtoupper(str_replace(' ', '', $customer->full_name));

        return sprintf('%s_%s_%s', $cid, $villageName, $customerName);
    }

    /**
     * Segmen POP untuk CID — cuma dari POP yang di-assign ke
     * pelanggan (`customers.mini_pop_id`), '0' kalau belum ada.
     *
     * Fallback lama (pop_code Region, lalu `customer_technical_details.
     * olt_number`) DIHAPUS (ADHOC-107 K3, keputusan user 2026-09-28):
     * `olt_number` teks bebas dari laporan teknisi, tidak ikut dilepas saat
     * pindah Region, dan jadi sumber CID campuran (prefix region baru + nomor
     * OLT region lama). Default '0', bukan '1': "1" itu kode POP
     * sungguhan di Master Region (mis. "C1"/"D1").
     *
     * Dibaca lewat query by id, BUKAN relasi `$customer->miniPop`: dipanggil
     * dari CustomerObserver::updating() tepat saat mini_pop_id baru di-set
     * (relasi bisa basi), dan relasi lazy melempar LazyLoadingViolation
     * kalau pelanggannya bagian dari koleksi (preventLazyLoading di dev/test).
     */
    private function resolveMiniPopSegment(Customer $customer): string
    {
        $miniPop = $customer->mini_pop_id
            ? self::query()->whereKey($customer->mini_pop_id)->first(['pop_code', 'cid_prefix'])
            : null;

        if ($miniPop) {
            $miniPopCode = trim((string) $miniPop->pop_code);
            $miniCidPrefix = trim((string) ($miniPop->cid_prefix ?? $this->cid_prefix ?? ''));

            if ($miniPopCode !== '' && $miniCidPrefix !== '' && str_starts_with($miniPopCode, $miniCidPrefix)) {
                $segment = preg_replace('/[^A-Z0-9]/i', '', substr($miniPopCode, strlen($miniCidPrefix))) ?: '';
                if ($segment !== '') {
                    return $segment;
                }
            }
        }

        return '0';
    }

    /**
     * @deprecated Use generateRegistrationNumber() instead.
     * Kept for backward compatibility with legacy CID-type sequence calls.
     */
    public function generateCid(): string
    {
        if (! $this->cid_prefix) {
            throw new LogicException('Region cid_prefix belum dikonfigurasi.');
        }

        $nextNumber = DB::transaction(function (): int {
            $sequence = PopSequence::query()
                ->where('pop_id', $this->id)
                ->where('sequence_type', PopSequence::TYPE_CID)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = PopSequence::create([
                    'pop_id' => $this->id,
                    'sequence_type' => PopSequence::TYPE_CID,
                    'current_number' => 0,
                ]);
            }

            $sequence->current_number++;
            $sequence->save();

            return $sequence->current_number;
        });

        return sprintf('%s%06d', $this->cid_prefix, $nextNumber);
    }
}
